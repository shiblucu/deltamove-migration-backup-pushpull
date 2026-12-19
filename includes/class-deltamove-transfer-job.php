<?php
/**
 * Push this site to a connected site, or pull a connected site into this one.
 *
 * Always runs on the site where the button was pressed (usually the local
 * one), because a live server usually can't reach a local computer. It
 * drives jobs on both sides: the backup, the transfer in pieces, and the
 * restore, each of which is resumable on its own.
 *
 * Backups are read and written with plain PHP file functions.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Push and pull.
 */
class DeltaMove_Transfer_Job extends DeltaMove_Job {

	/** Seconds to keep trying when the other site can't be reached. */
	const WAIT = 300;

	/** Smallest piece of a backup sent in one request. */
	const MIN_CHUNK = 65536;

	/**
	 * Whether the last failed request probably failed because of its size.
	 *
	 * @var bool
	 */
	private $piece_too_big = false;

	/**
	 * Start a push or pull.
	 *
	 * @param string $remote_id Connected site id.
	 * @param string $direction push or pull.
	 * @param mixed  $parts     What to include; empty for the whole site.
	 * @param mixed  $exclude   Patterns of files to skip; null for the saved ones.
	 * @param bool   $changed   Send only files that differ from the receiving site's.
	 * @param bool   $media     On a pull without media, show missing media from the other site.
	 * @return DeltaMove_Transfer_Job
	 * @throws DeltaMove_Exception When the site isn't connected or this site is multisite.
	 */
	public static function start( $remote_id, $direction, $parts = null, $exclude = null, $changed = true, $media = false ) {
		$remote = DeltaMove_Connection::remote( $remote_id );
		if ( is_multisite() ) {
			throw new DeltaMove_Exception( esc_html__( 'Multisite networks are not supported yet.', 'deltamove-migration-backup-pushpull' ) );
		}
		DeltaMove_Job::assert_idle( 'pull' === $direction );
		return self::create(
			array(
				'direction'     => 'pull' === $direction ? 'pull' : 'push',
				'parts'         => DeltaMove_Parts::sanitize( $parts ),
				'exclude'       => null === $exclude ? DeltaMove_File_Scanner::saved_patterns() : DeltaMove_File_Scanner::sanitize_patterns( $exclude ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
				'remote_id'     => $remote['id'],
				'remote'        => $remote['url'],
				'changed_only'  => (bool) $changed,
				'remote_media'  => (bool) $media,
				'offline_since' => null,
			)
		);
	}

	/**
	 * Phases for this direction.
	 */
	protected function phases() {
		return 'push' === $this->state['direction']
			? array( 'check', 'export', 'upload', 'remote_restore', 'cleanup' )
			: array( 'check', 'remote_export', 'download', 'restore', 'cleanup' );
	}

	/**
	 * Overall progress.
	 */
	protected function progress() {
		$s     = $this->state;
		$phase = $this->phases()[ $s['phase'] ];
		$child = isset( $s['child_progress'] ) ? $s['child_progress'] : 0;
		switch ( $phase ) {
			case 'check':
				return 0;
			case 'export':
			case 'remote_export':
				return 1 + 0.34 * $child;
			case 'upload':
			case 'download':
				return 35 + 30 * $s['offset'] / max( 1, $s['size'] );
			case 'remote_restore':
			case 'restore':
				return 65 + 0.34 * $child;
			default:
				return 99;
		}
	}

	/* ---------------------------------------------------------------- check */

	/**
	 * Make sure the other site is reachable and compatible.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_check( $deadline ) {
		$this->message(
			sprintf(
				/* translators: %s: site address. */
				__( 'Connecting to %s', 'deltamove-migration-backup-pushpull' ),
				$this->state['remote']
			)
		);
		$info = $this->remote_call(
			function ( $client ) {
				return $client->info();
			}
		);
		if ( null === $info ) {
			return false;
		}
		if ( ! isset( $info['format'] ) || DeltaMove_Archive::FORMAT !== (int) $info['format'] ) {
			throw new DeltaMove_Exception( esc_html__( 'The two sites have incompatible DeltaMove versions. Install the same version on both sites.', 'deltamove-migration-backup-pushpull' ) );
		}
		if ( ! empty( $info['multisite'] ) ) {
			throw new DeltaMove_Exception( esc_html__( 'The other site is a multisite network, which is not supported yet.', 'deltamove-migration-backup-pushpull' ) );
		}
		if ( 'push' === $this->state['direction'] && ! empty( $info['busy'] ) ) {
			/* translators: 1: site address, 2: reason. */
			throw new DeltaMove_Exception( esc_html( sprintf( __( '%1$s is busy: %2$s', 'deltamove-migration-backup-pushpull' ), $this->state['remote'], $info['busy'] ) ) );
		}
		$this->state['remote_features'] = isset( $info['features'] ) ? array_values( array_filter( (array) $info['features'], 'is_string' ) ) : array();
		$this->state['remote_chunk']    = max( self::MIN_CHUNK, min( DeltaMove_Remote_API::MAX_CHUNK, isset( $info['chunk'] ) ? (int) $info['chunk'] : DeltaMove_Remote_API::MAX_CHUNK ) );
		$this->state['remote_uploads']  = isset( $info['uploads'] ) ? (string) $info['uploads'] : '';
		if ( ! isset( $this->state['compare'] ) ) {
			$this->state['compare'] = ! empty( $this->state['changed_only'] )
				&& array_diff( $this->parts(), array( 'database' ) )
				&& in_array( 'changed-only', $this->state['remote_features'], true );
		}

		if ( 'push' === $this->state['direction'] ) {
			$known = '';
			if ( $this->state['compare'] ) {
				$this->message( __( 'Comparing files with the other site', 'deltamove-migration-backup-pushpull' ) );
				$parts   = $this->parts();
				$exclude = $this->exclude();
				// Comparing only saves time. If the other site cannot answer,
				// send everything instead of holding up the transfer.
				try {
					$known = $this->remote_call(
						function ( $client ) use ( $parts, $exclude ) {
							return $client->fingerprints( $parts, $exclude );
						}
					);
				} catch ( DeltaMove_Retry_Exception $e ) {
					throw $e;
				} catch ( DeltaMove_Exception $e ) {
					$known = '';
				}
				if ( null === $known ) {
					$this->state['compare_tries'] = ( isset( $this->state['compare_tries'] ) ? (int) $this->state['compare_tries'] : 0 ) + 1;
					if ( $this->state['compare_tries'] < 3 ) {
						return false;
					}
					$known                        = '';
					$this->state['offline_since'] = null;
				}
				if ( '' === $known ) {
					$this->state['compare'] = false;
				}
			}
			$this->state['child'] = DeltaMove_Export_Job::start( $this->parts(), $this->exclude(), $known )->id();
			$this->message( __( 'Backing up this site', 'deltamove-migration-backup-pushpull' ) );
		} else {
			$this->message( __( 'Backing up the other site', 'deltamove-migration-backup-pushpull' ) );
		}
		return true;
	}

	/* ----------------------------------------------------------------- push */

	/**
	 * Back up this site.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_export( $deadline ) {
		$status = $this->step_child( $deadline );
		if ( 'done' !== $status['status'] ) {
			return false;
		}
		$this->note_unchanged( $status['result'] );
		$this->state['file']      = DeltaMove_Storage::dir() . '/' . $status['result']['name'];
		$this->state['size']      = filesize( $this->state['file'] );
		$this->state['offset']    = 0;
		$this->state['upload_id'] = bin2hex( random_bytes( 16 ) );
		$this->message( __( 'Sending backup to the other site', 'deltamove-migration-backup-pushpull' ) );
		return true;
	}

	/**
	 * Send the backup in pieces.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_upload( $deadline ) {
		$fh = fopen( $this->state['file'], 'rb' );
		if ( ! $fh ) {
			throw new DeltaMove_Exception( esc_html__( 'The backup to send has disappeared.', 'deltamove-migration-backup-pushpull' ) );
		}
		$name = 'push-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 8, false ) ) . '.' . DeltaMove_Storage::ARCHIVE_EXT;
		if ( ! empty( $this->state['upload_name'] ) ) {
			$name = $this->state['upload_name'];
		}
		$this->state['upload_name'] = $name;
		$done                       = false;

		while ( ! $done && microtime( true ) < $deadline ) {
			fseek( $fh, $this->state['offset'] );
			$data   = (string) fread( $fh, DeltaMove_Storage::memory_chunk( $this->state['remote_chunk'] ) );
			$offset = $this->state['offset'];
			$size   = $this->state['size'];
			$id     = $this->state['upload_id'];
			try {
				$result = $this->remote_call(
					function ( $client ) use ( $id, $name, $size, $offset, $data ) {
						return $client->upload( $id, $name, $size, $offset, $data );
					}
				);
			} catch ( DeltaMove_Retry_Exception $e ) {
				fclose( $fh );
				throw $e;
			} catch ( DeltaMove_Exception $e ) {
				// The web server in front of the other site accepts less than
				// PHP there does: try again with smaller pieces.
				if ( 413 !== $e->getCode() || ! $this->smaller_pieces() ) {
					fclose( $fh );
					throw $e;
				}
				continue;
			}
			unset( $data );
			if ( null === $result ) {
				if ( $this->piece_too_big ) {
					// A piece that times out may get through when smaller.
					$this->smaller_pieces( 4 * self::MIN_CHUNK );
				}
				break;
			}
			if ( ! isset( $result['offset'] ) ) {
				fclose( $fh );
				throw new DeltaMove_Exception( esc_html__( 'The other site sent an unreadable reply to an upload.', 'deltamove-migration-backup-pushpull' ) );
			}
			$this->state['offset'] = (int) $result['offset'];
			$this->message( $this->transfer_message( __( 'Sending backup to the other site', 'deltamove-migration-backup-pushpull' ) ) );
			if ( ! empty( $result['done'] ) ) {
				$this->state['remote_file'] = $result['name'];
				$done                       = true;
			}
		}
		fclose( $fh );
		if ( $done ) {
			$this->message( __( 'Restoring on the other site', 'deltamove-migration-backup-pushpull' ) );
		}
		return $done;
	}

	/**
	 * Restore the sent backup on the other site.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_remote_restore( $deadline ) {
		if ( empty( $this->state['remote_job'] ) ) {
			$file = $this->state['remote_file'];
			$job  = $this->remote_call(
				function ( $client ) use ( $file ) {
					return $client->start_import( $file );
				}
			);
			if ( null === $job ) {
				return false;
			}
			$this->state['remote_job'] = $job;
		}
		return $this->step_remote( __( 'Other site', 'deltamove-migration-backup-pushpull' ) );
	}

	/* ----------------------------------------------------------------- pull */

	/**
	 * Back up the other site.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_remote_export( $deadline ) {
		if ( empty( $this->state['remote_job'] ) ) {
			$parts = $this->parts();
			$known = '';
			if ( ! empty( $this->state['compare'] ) ) {
				$this->message( __( 'Comparing files with the other site', 'deltamove-migration-backup-pushpull' ) );
				$known = DeltaMove_File_Scanner::fingerprints( $parts, $this->exclude() );
				if ( strlen( $known ) > $this->state['remote_chunk'] ) {
					$known = ''; // Too big to send in one request; send everything.
				}
			}
			$job = $this->remote_call(
				function ( $client ) use ( $parts, $known ) {
					return $client->start_export( $parts, $this->exclude(), $known );
				}
			);
			if ( null === $job ) {
				return false;
			}
			$this->state['remote_job'] = $job;
		}
		if ( ! $this->step_remote( __( 'Other site', 'deltamove-migration-backup-pushpull' ) ) ) {
			return false;
		}
		$result = $this->state['remote_result'];
		$this->note_unchanged( $result );
		$this->state['file']        = DeltaMove_Storage::backup_path( $result['name'] );
		$this->state['remote_file'] = basename( $this->state['file'] );
		$this->state['size']        = (int) $result['size'];
		$this->state['offset']      = 0;
		$this->state['remote_job']  = null;
		// Room for the download and for restoring it afterwards.
		$problem = DeltaMove_Storage::space_problem( 2 * $this->state['size'] );
		if ( $problem ) {
			throw new DeltaMove_Exception( esc_html( $problem ) );
		}
		$this->message( __( 'Downloading backup from the other site', 'deltamove-migration-backup-pushpull' ) );
		return true;
	}

	/**
	 * Fetch the backup in pieces.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_download( $deadline ) {
		$part = $this->state['file'] . '.part';
		$fh   = fopen( $part, 0 === $this->state['offset'] ? 'wb' : 'cb' );
		if ( ! $fh ) {
			throw new DeltaMove_Exception( esc_html__( 'Could not save the download. Check that the uploads folder is writable.', 'deltamove-migration-backup-pushpull' ) );
		}
		// Drop anything written after the last confirmed piece.
		ftruncate( $fh, $this->state['offset'] );

		while ( $this->state['offset'] < $this->state['size'] && microtime( true ) < $deadline ) {
			$name   = $this->state['remote_file'];
			$offset = $this->state['offset'];
			$length = (int) min( DeltaMove_Storage::memory_chunk( $this->piece() ), $this->state['size'] - $offset );
			$data   = $this->remote_call(
				function ( $client ) use ( $name, $offset, $length ) {
					return $client->download( $name, $offset, $length );
				}
			);
			if ( null === $data ) {
				if ( $this->piece_too_big ) {
					// A piece that is cut short may arrive whole when smaller.
					$this->smaller_pieces( 4 * self::MIN_CHUNK );
				}
				break;
			}
			fseek( $fh, $offset );
			if ( fwrite( $fh, $data ) !== strlen( $data ) ) {
				fclose( $fh );
				throw new DeltaMove_Exception( esc_html( DeltaMove_Storage::write_failed( __( 'Saving the download failed.', 'deltamove-migration-backup-pushpull' ) ) ) );
			}
			$this->state['offset'] += strlen( $data );
			$this->message( $this->transfer_message( __( 'Downloading backup from the other site', 'deltamove-migration-backup-pushpull' ) ) );
		}
		fclose( $fh );
		if ( $this->state['offset'] < $this->state['size'] ) {
			return false;
		}

		$reader = new DeltaMove_Archive_Reader( $part );
		$reader->summary();
		$reader->close();
		if ( ! rename( $part, $this->state['file'] ) ) {
			throw new DeltaMove_Exception( esc_html__( 'Could not save the download.', 'deltamove-migration-backup-pushpull' ) );
		}
		$this->state['child'] = DeltaMove_Import_Job::start( $this->state['file'] )->id();
		$this->message( __( 'Restoring on this site', 'deltamove-migration-backup-pushpull' ) );
		return true;
	}

	/**
	 * Restore the downloaded backup here.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_restore( $deadline ) {
		$status = $this->step_child( $deadline );
		return 'done' === $status['status'];
	}

	/* -------------------------------------------------------------- cleanup */

	/**
	 * Remove the temporary backups on both sites.
	 *
	 * @param float $deadline Unix time.
	 */
	protected function run_cleanup( $deadline ) {
		$this->remove_temp_files();
		$this->state['media_loaded'] = false;
		if ( 'pull' === $this->state['direction'] ) {
			$show = ! in_array( 'media', $this->parts(), true ) && ! empty( $this->state['remote_media'] ) && ! empty( $this->state['remote_uploads'] );
			DeltaMove_Media::save( $show ? $this->state['remote_uploads'] : '' );
			$this->state['media_loaded'] = $show;
		}
		$this->state['result'] = array(
			'direction' => $this->state['direction'],
			'remote'    => $this->state['remote'],
			'parts'     => $this->parts(),
			'undo'      => 'pull' === $this->state['direction'] ? DeltaMove_Undo::info() : null,
		);
		if ( ! empty( $this->state['media_loaded'] ) ) {
			$this->state['result']['media'] = true;
		}
		if ( ! empty( $this->state['unchanged'] ) ) {
			$this->state['result']['unchanged']       = $this->state['unchanged'][0];
			$this->state['result']['unchanged_bytes'] = $this->state['unchanged'][1];
		}
		$this->message(
			'push' === $this->state['direction']
				? __( 'Push complete.', 'deltamove-migration-backup-pushpull' )
				: ( in_array( 'database', $this->parts(), true )
					? __( 'Pull complete. Log in with the username and password from the site you pulled.', 'deltamove-migration-backup-pushpull' )
					: __( 'Pull complete.', 'deltamove-migration-backup-pushpull' ) )
		);
		return true;
	}

	/**
	 * A lost connection pauses the transfer instead of ending it: everything
	 * is kept so it can be resumed or cleaned up later.
	 *
	 * @param Throwable $e Error.
	 */
	protected function fail( $e ) {
		if ( ! $e instanceof DeltaMove_Retry_Exception ) {
			parent::fail( $e );
			return;
		}
		$this->state['status']    = 'error';
		$this->state['resumable'] = true;
		$minutes                  = (int) ceil( self::wait() / 60 );
		$this->message(
			sprintf(
				/* translators: 1: site address, 2: how long, e.g. "5 minutes". */
				__( 'Could not reach %1$s for %2$s, so the transfer was paused. Resume it when the connection is back, or clean up to remove the unfinished transfer from both sites.', 'deltamove-migration-backup-pushpull' ),
				$this->state['remote'],
				/* translators: %d: number of minutes. */
				sprintf( _n( '%d minute', '%d minutes', $minutes, 'deltamove-migration-backup-pushpull' ), $minutes )
			)
		);
	}

	/**
	 * Seconds to keep trying before pausing.
	 */
	private static function wait() {
		/**
		 * Filters how long a push or pull keeps trying to reach the other site
		 * before it pauses.
		 *
		 * @param int $seconds Seconds. Default 300.
		 */
		return max( 10, (int) apply_filters( 'deltamove_reconnect_wait', self::WAIT ) );
	}

	/**
	 * Carry on with a transfer paused by a lost connection.
	 *
	 * @throws DeltaMove_Exception When it can't be resumed.
	 */
	public function resume() {
		if ( 'error' !== $this->state['status'] || empty( $this->state['resumable'] ) ) {
			throw new DeltaMove_Exception( esc_html__( 'This transfer cannot be resumed. Start it again.', 'deltamove-migration-backup-pushpull' ) );
		}
		$this->state['status']        = 'running';
		$this->state['resumable']     = false;
		$this->state['offline_since'] = null;
		$this->message( __( 'Resuming', 'deltamove-migration-backup-pushpull' ) );
		$this->save();
	}

	/**
	 * Fields the screen needs to show a countdown and offer Resume.
	 */
	protected function status_extra() {
		$left = null;
		if ( ! empty( $this->state['offline_since'] ) && 'running' === $this->state['status'] ) {
			$left = max( 0, self::wait() - ( time() - (int) $this->state['offline_since'] ) );
		}
		return array(
			'wait_left' => $left,
			'resumable' => ! empty( $this->state['resumable'] ),
			'direction' => $this->state['direction'],
			'remote'    => $this->state['remote'],
		);
	}

	/**
	 * Tidy up after an error.
	 */
	protected function on_fail() {
		foreach ( $this->on_discard( false ) as $warning ) {
			$this->log( $warning );
		}
	}

	/**
	 * Undo an unfinished transfer on both sites.
	 *
	 * @param bool $local_only Skip the other site.
	 * @return string[] Problems worth telling the user about.
	 */
	protected function on_discard( $local_only ) {
		$warnings = array();
		if ( ! $local_only ) {
			try {
				$client = $this->client();
				if ( ! empty( $this->state['remote_job'] ) ) {
					$client->discard_job( $this->state['remote_job'] );
				}
				if ( ! empty( $this->state['upload_id'] ) && empty( $this->state['remote_file'] ) ) {
					$client->discard_upload( $this->state['upload_id'] );
				}
				if ( ! empty( $this->state['remote_file'] ) ) {
					$client->delete( $this->state['remote_file'] );
				}
			} catch ( DeltaMove_Exception $e ) {
				$warnings[] = sprintf(
					/* translators: 1: site address, 2: error. */
					__( 'Could not clean up on %1$s (%2$s). Its unfinished files and tables are removed automatically after a day.', 'deltamove-migration-backup-pushpull' ),
					$this->state['remote'],
					$e->text()
				);
			}
		}
		if ( ! empty( $this->state['file'] ) ) {
			wp_delete_file( $this->state['file'] );
			wp_delete_file( $this->state['file'] . '.part' );
		}
		if ( ! empty( $this->state['child'] ) ) {
			try {
				DeltaMove_Job::load( $this->state['child'] )->discard( true );
			} catch ( DeltaMove_Exception $e ) {
				unset( $e ); // Already gone.
			}
		}
		return $warnings;
	}

	/**
	 * Delete this transfer's backup files, here and on the other site.
	 */
	private function remove_temp_files() {
		if ( ! empty( $this->state['file'] ) ) {
			wp_delete_file( $this->state['file'] );
			wp_delete_file( $this->state['file'] . '.part' );
		}
		if ( ! empty( $this->state['remote_file'] ) ) {
			$name = $this->state['remote_file'];
			try {
				$this->client()->delete( $name );
			} catch ( DeltaMove_Exception $e ) {
				/* translators: %s: file name. */
				$this->log( sprintf( __( 'Could not delete the temporary backup %s on the other site. You can delete it from its DeltaMove screen.', 'deltamove-migration-backup-pushpull' ), $name ) );
			}
		}
		if ( ! empty( $this->state['child'] ) ) {
			try {
				DeltaMove_Job::load( $this->state['child'] )->cleanup();
			} catch ( DeltaMove_Exception $e ) {
				return; // Already gone.
			}
		}
	}

	/* -------------------------------------------------------------- helpers */

	/**
	 * What this transfer includes. Jobs started before 0.6.0 include everything.
	 *
	 * @return string[]
	 */
	private function parts() {
		return isset( $this->state['parts'] ) ? $this->state['parts'] : DeltaMove_Parts::ALL;
	}

	/**
	 * Patterns of files to skip.
	 *
	 * @return string[]
	 */
	private function exclude() {
		return isset( $this->state['exclude'] ) ? $this->state['exclude'] : array();
	}

	/**
	 * Remember how many files were left out because the other site has them.
	 *
	 * @param array $result Backup result.
	 */
	private function note_unchanged( array $result ) {
		if ( ! empty( $result['unchanged'] ) ) {
			$this->state['unchanged'] = array( (int) $result['unchanged'], (int) $result['unchanged_bytes'] );
		}
	}

	/**
	 * Client for the connected site.
	 */
	private function client() {
		return new DeltaMove_Remote_Client(
			DeltaMove_Connection::remote( $this->state['remote_id'] ),
			isset( $this->state['remote_features'] ) ? (array) $this->state['remote_features'] : array()
		);
	}

	/**
	 * Bytes sent or fetched per request.
	 *
	 * @return int
	 */
	private function piece() {
		return isset( $this->state['remote_chunk'] ) ? (int) $this->state['remote_chunk'] : DeltaMove_Remote_API::MAX_CHUNK;
	}

	/**
	 * Halve the piece size, for a server or a line that can't take the current one.
	 *
	 * @param int $floor Smallest size to go down to.
	 * @return bool False when it is already as small as it gets.
	 */
	private function smaller_pieces( $floor = self::MIN_CHUNK ) {
		$now = $this->piece();
		if ( $now <= $floor ) {
			return false;
		}
		$this->state['remote_chunk'] = (int) max( $floor, $now >> 1 );
		return true;
	}

	/**
	 * Run a remote request, turning temporary failures into a retry later.
	 *
	 * @param callable $request Receives the client.
	 * @return mixed|null Result, or null when it should be tried again.
	 * @throws DeltaMove_Exception After too many failures in a row.
	 */
	private function remote_call( $request ) {
		$started             = time();
		$this->piece_too_big = false;
		try {
			$result                       = $request( $this->client() );
			$this->state['offline_since'] = null;
			return $result;
		} catch ( DeltaMove_Retry_Exception $e ) {
			// A slow failure is a timeout, and a reply cut short got through in
			// part: both point at the size of the piece. A quick failure means
			// the other site is simply not answering.
			$this->piece_too_big = time() - $started >= 30 || DeltaMove_Remote_Client::CUT_SHORT === $e->getCode();
			if ( empty( $this->state['offline_since'] ) ) {
				$this->state['offline_since'] = $started;
			}
			$left = self::wait() - ( time() - (int) $this->state['offline_since'] );
			if ( $left <= 0 ) {
				throw $e;
			}
			$this->message(
				sprintf(
					/* translators: %s: site address. */
					__( 'Lost the connection to %s. Waiting for it to come back.', 'deltamove-migration-backup-pushpull' ),
					$this->state['remote']
				)
			);
			DeltaMove_Storage::pause( (int) min( 5, $left ) );
			return null;
		}
	}

	/**
	 * Run one step of the job on the other site. Returns true when it is done.
	 *
	 * @param string $label Prefix for progress messages.
	 * @throws DeltaMove_Exception When the remote job fails.
	 */
	private function step_remote( $label ) {
		$job    = $this->state['remote_job'];
		$status = $this->remote_call(
			function ( $client ) use ( $job ) {
				return $client->step( $job );
			}
		);
		if ( null === $status ) {
			return false;
		}
		$this->state['child_progress'] = (int) $status['progress'];
		$this->message( $label . ': ' . $status['message'] );
		if ( 'error' === $status['status'] ) {
			throw new DeltaMove_Exception(
				esc_html(
					sprintf(
						/* translators: %s: error from the other site. */
						__( 'The other site reported: %s', 'deltamove-migration-backup-pushpull' ),
						$status['message']
					)
				)
			);
		}
		if ( 'done' !== $status['status'] ) {
			return false;
		}
		foreach ( (array) $status['log'] as $entry ) {
			$this->log( $label . ': ' . $entry );
		}
		$this->state['remote_result'] = $status['result'];
		return true;
	}

	/**
	 * Run the local child job for the rest of this step.
	 *
	 * @param float $deadline Unix time.
	 * @return array Child status.
	 * @throws DeltaMove_Exception When the child job fails.
	 */
	private function step_child( $deadline ) {
		$child                         = DeltaMove_Job::load( $this->state['child'] );
		$status                        = $child->step( max( 1, $deadline - microtime( true ) ) );
		$this->state['child_progress'] = (int) $status['progress'];
		$this->message( $status['message'] );
		if ( 'error' === $status['status'] ) {
			throw new DeltaMove_Exception( esc_html( $status['message'] ) );
		}
		if ( 'done' === $status['status'] ) {
			foreach ( (array) $status['log'] as $entry ) {
				$this->log( $entry );
			}
			$child->cleanup();
		}
		return $status;
	}

	/**
	 * "Label: 120 MB of 1.3 GB".
	 *
	 * @param string $label Label.
	 */
	private function transfer_message( $label ) {
		return sprintf(
			/* translators: 1: what is happening, 2: bytes done, 3: total bytes. */
			__( '%1$s: %2$s of %3$s', 'deltamove-migration-backup-pushpull' ),
			$label,
			size_format( $this->state['offset'], 1 ),
			size_format( $this->state['size'], 1 )
		);
	}
}
