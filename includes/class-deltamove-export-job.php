<?php
/**
 * Creates a full-site backup: database plus everything in wp-content.
 *
 * Backups are read and written in pieces with plain PHP file functions:
 * WP_Filesystem has no seek/append/stream operations and would need whole
 * multi-GB files in memory.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

class DeltaMove_Export_Job extends DeltaMove_Job {

	/**
	 * @param string[]|null        $parts   What to include; null for the whole site.
	 * @param string|string[]|null $exclude Patterns of files to skip; null for the ones saved on the DeltaMove screen.
	 * @param string               $known   Fingerprints of files the receiving site already has, which are left out.
	 */
	public static function start( $parts = null, $exclude = null, $known = '' ) {
		if ( is_multisite() ) {
			throw new DeltaMove_Exception( esc_html__( 'Multisite networks are not supported yet.', 'deltamove-migration-backup-pushpull' ) );
		}
		$name = DeltaMove_Storage::new_backup_name();
		$job  = self::create(
			array(
				'parts'        => DeltaMove_Parts::sanitize( $parts ),
				'exclude'      => null === $exclude ? DeltaMove_File_Scanner::saved_patterns() : DeltaMove_File_Scanner::sanitize_patterns( $exclude ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
				'name'         => $name,
				'archive'      => DeltaMove_Storage::dir() . '/' . $name,
				'archive_size' => null,
				'records'      => 0,
			)
		);
		if ( '' !== $known && false === file_put_contents( $job->dir() . '/known.bin', $known ) ) {
			$job->discard( true );
			throw new DeltaMove_Exception( esc_html__( 'Could not save the list of files to compare.', 'deltamove-migration-backup-pushpull' ) );
		}
		return $job;
	}

	protected function phases() {
		return array( 'prepare', 'database', 'archive_database', 'files', 'finish' );
	}

	protected function progress() {
		$s = $this->state;
		switch ( $this->phases()[ $s['phase'] ] ) {
			case 'prepare':
				return 0;
			case 'database':
				return 2 + 28 * $s['db']['ti'] / max( 1, count( $s['db']['tables'] ) );
			case 'archive_database':
				return 30 + 5 * $s['db_pos'] / max( 1, $s['db_size'] );
			case 'files':
				return 35 + 64 * $s['bytes_done'] / max( 1, $s['manifest']['files']['bytes'] );
			default:
				return 99;
		}
	}

	protected function run_prepare( $deadline ) {
		global $wpdb, $wp_version;
		$parts   = $this->parts();
		$with_db = in_array( 'database', $parts, true );
		$tables  = $with_db ? DeltaMove_DB::tables( $wpdb->prefix ) : array();
		if ( $with_db && ! $tables ) {
			throw new DeltaMove_Exception( esc_html( sprintf( /* translators: %s: detail. */ __( 'No database tables found for prefix %s', 'deltamove-migration-backup-pushpull' ), $wpdb->prefix ) ) );
		}
		// Listing the files of a big site on a slow disk can take longer than
		// one request may, so it is done in steps like everything else.
		if ( ! isset( $this->state['scan'] ) ) {
			$this->state['scan'] = DeltaMove_File_Scanner::start( $parts, isset( $this->state['exclude'] ) ? $this->state['exclude'] : array() );
		}
		$known = is_file( $this->dir() . '/known.bin' ) ? (string) DeltaMove_Storage::read_file( $this->dir() . '/known.bin' ) : '';
		$done  = DeltaMove_File_Scanner::step( $this->state['scan'], $this->dir() . '/files.txt', $known, $deadline );
		unset( $known );
		if ( ! $done ) {
			$this->message(
				sprintf(
					/* translators: %s: number of files. */
					__( 'Scanning files: %s found', 'deltamove-migration-backup-pushpull' ),
					number_format_i18n( $this->state['scan']['files'] + $this->state['scan']['unchanged'] )
				)
			);
			return false;
		}
		$scan = $this->state['scan'];
		unset( $this->state['scan'] );
		wp_delete_file( $this->dir() . '/known.bin' );
		foreach ( $scan['skipped'] as $path ) {
			/* translators: %s: path relative to wp-content. */
			$this->log( sprintf( __( 'Skipped a file or folder that could not be read: %s', 'deltamove-migration-backup-pushpull' ), $path ) );
		}
		foreach ( $scan['links'] as $path ) {
			/* translators: %s: path relative to wp-content. */
			$this->log( sprintf( __( 'Included %s, a symlinked folder, as a normal folder.', 'deltamove-migration-backup-pushpull' ), $path ) );
		}

		$this->state['manifest']   = array(
			'format'         => DeltaMove_Archive::FORMAT,
			'plugin_version' => DELTAMOVE_VERSION,
			'created'        => gmdate( 'c' ),
			'parts'          => $parts,
			'site'           => array(
				'home'         => untrailingslashit( get_option( 'home' ) ),
				'siteurl'      => untrailingslashit( get_option( 'siteurl' ) ),
				'abspath'      => untrailingslashit( str_replace( '\\', '/', ABSPATH ) ),
				'content_dir'  => DeltaMove_Storage::content_dir(),
				'content_url'  => untrailingslashit( content_url() ),
				'uploads_dir'  => untrailingslashit( str_replace( '\\', '/', wp_upload_dir( null, false )['basedir'] ) ),
				'table_prefix' => $wpdb->prefix,
				'wp_version'   => $wp_version,
				'php_version'  => PHP_VERSION,
				'db_version'   => DeltaMove_DB::value( 'SELECT VERSION()' ),
				'multisite'    => is_multisite(),
				'template'     => get_option( 'template' ),
				'stylesheet'   => get_option( 'stylesheet' ),
				'plugins'      => array_values( (array) get_option( 'active_plugins', array() ) ),
			),
			'database'       => array( 'tables' => $tables ),
			'files'          => array(
				'count'     => $scan['files'],
				'bytes'     => $scan['bytes'],
				'unchanged' => $scan['unchanged'],
			),
		);
		$this->state['db']         = $with_db
			? DeltaMove_DB_Exporter::init( $this->dir() . '/database.sql', $tables )
			: array(
				'ti'     => 0,
				'tables' => array(),
			);
		$this->state['unchanged']  = array( $scan['unchanged'], $scan['unchanged_bytes'] );
		$this->state['db_pos']     = 0;
		$this->state['db_size']    = 0;
		$this->state['list_pos']   = 0;
		$this->state['file_pos']   = 0;
		$this->state['file_size']  = null;
		$this->state['bytes_done'] = 0;
		$this->message( $with_db ? __( 'Exporting database', 'deltamove-migration-backup-pushpull' ) : __( 'Adding files to backup', 'deltamove-migration-backup-pushpull' ) );
		return true;
	}

	protected function run_database( $deadline ) {
		if ( ! $this->has_database() ) {
			return true;
		}
		$done = DeltaMove_DB_Exporter::run( $this->state['db'], $deadline );
		if ( $done ) {
			$this->state['manifest']['database']['rows'] = $this->state['db']['rows'];
			$this->state['db_size']                      = filesize( $this->state['db']['sql_file'] );
			$this->message( __( 'Adding database to backup', 'deltamove-migration-backup-pushpull' ) );
		}
		return $done;
	}

	protected function run_archive_database( $deadline ) {
		if ( ! $this->has_database() ) {
			return true;
		}
		$writer = $this->writer();
		$fh     = fopen( $this->state['db']['sql_file'], 'rb' );
		fseek( $fh, $this->state['db_pos'] );
		$size = $this->state['db_size'];
		do {
			$data = (string) fread( $fh, DeltaMove_Archive::CHUNK );
			$writer->add( DeltaMove_Archive::TYPE_DB, 'database.sql', $data, $this->state['db_pos'], $size );
			$this->state['db_pos'] += strlen( $data );
			$this->commit( $writer );
		} while ( $this->state['db_pos'] < $size && microtime( true ) < $deadline );
		fclose( $fh );
		$writer->close();

		if ( $this->state['db_pos'] >= $size ) {
			@unlink( $this->state['db']['sql_file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A leftover temporary file is harmless.
			$this->message( __( 'Adding files to backup', 'deltamove-migration-backup-pushpull' ) );
			return true;
		}
		return false;
	}

	protected function run_files( $deadline ) {
		$writer  = $this->writer();
		$list_fh = fopen( $this->dir() . '/files.txt', 'rb' );
		$root    = DeltaMove_Storage::content_dir();
		fseek( $list_fh, $this->state['list_pos'] );

		while ( microtime( true ) < $deadline ) {
			$line = fgets( $list_fh );
			if ( false === $line ) {
				break;
			}
			list( $rel, , $mtime, $perms, $type ) = explode( "\t", rtrim( $line, "\n" ) );

			if ( 'D' === $type ) {
				$writer->add( DeltaMove_Archive::TYPE_DIR, $rel, '', 0, 0, 0, (int) $perms );
				$this->next_file( $list_fh, $writer );
				continue;
			}

			$path = $root . '/' . $rel;
			$fh   = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
			if ( ! $fh ) {
				$this->log( sprintf( /* translators: %s: detail. */ __( 'Skipped file that disappeared or became unreadable: %s', 'deltamove-migration-backup-pushpull' ), $rel ) );
				$this->next_file( $list_fh, $writer );
				continue;
			}
			if ( null === $this->state['file_size'] ) {
				// Use the size at the moment we start, in case the file changed since the scan.
				$this->state['file_size'] = filesize( $path );
			}
			$size = $this->state['file_size'];
			fseek( $fh, $this->state['file_pos'] );

			do {
				$want = min( DeltaMove_Archive::CHUNK, $size - $this->state['file_pos'] );
				$data = $want > 0 ? (string) fread( $fh, $want ) : '';
				if ( strlen( $data ) < $want ) {
					// The file shrank while being read; pad so the archive stays consistent.
					$this->log( sprintf( /* translators: %s: detail. */ __( 'File changed while being backed up: %s', 'deltamove-migration-backup-pushpull' ), $rel ) );
					$data .= str_repeat( "\0", $want - strlen( $data ) );
				}
				$writer->add( DeltaMove_Archive::TYPE_FILE, $rel, $data, $this->state['file_pos'], $size, (int) $mtime, (int) $perms );
				$this->state['file_pos']   += strlen( $data );
				$this->state['bytes_done'] += strlen( $data );
				$this->commit( $writer );
			} while ( $this->state['file_pos'] < $size && microtime( true ) < $deadline );
			fclose( $fh );

			if ( $this->state['file_pos'] < $size ) {
				break; // Out of time mid-file; resume from file_pos next step.
			}
			$this->next_file( $list_fh, $writer );
		}

		$done = false === fgets( $list_fh ) && feof( $list_fh );
		fclose( $list_fh );
		$writer->close();
		if ( $done ) {
			$this->message( __( 'Finishing backup', 'deltamove-migration-backup-pushpull' ) );
		}
		return $done;
	}

	protected function run_finish( $deadline ) {
		$writer                             = $this->writer();
		$this->state['manifest']['records'] = $writer->records();
		$writer->finish( $this->state['manifest'] );
		$writer->close();

		// Prove the archive reads back before calling it done.
		$reader  = new DeltaMove_Archive_Reader( $this->part() );
		$summary = $reader->summary();
		$reader->close();

		if ( ! @rename( $this->part(), $this->state['archive'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
			throw new DeltaMove_Exception( esc_html__( 'Could not finalize the backup file.', 'deltamove-migration-backup-pushpull' ) );
		}
		DeltaMove_Storage::make_private( $this->state['archive'] );
		@unlink( $this->dir() . '/files.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A leftover temporary file is harmless.
		$this->state['result'] = array(
			'name'    => $this->state['name'],
			'size'    => filesize( $this->state['archive'] ),
			'records' => $summary['records'],
			'tables'  => count( $this->state['manifest']['database']['tables'] ),
			'files'   => $this->state['manifest']['files']['count'],
			'parts'   => $this->parts(),
		);
		if ( ! empty( $this->state['unchanged'][0] ) ) {
			$this->state['result']['unchanged']       = $this->state['unchanged'][0];
			$this->state['result']['unchanged_bytes'] = $this->state['unchanged'][1];
		}
		$this->message( __( 'Backup complete', 'deltamove-migration-backup-pushpull' ) );
		return true;
	}

	protected function on_fail() {
		@unlink( $this->part() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A leftover temporary file is harmless.
	}

	/**
	 * What this backup includes. Jobs started before 0.6.0 include everything.
	 *
	 * @return string[]
	 */
	private function parts() {
		return isset( $this->state['parts'] ) ? $this->state['parts'] : DeltaMove_Parts::ALL;
	}

	private function has_database() {
		return in_array( 'database', $this->parts(), true );
	}

	private function part() {
		return $this->state['archive'] . '.part';
	}

	private function writer() {
		return new DeltaMove_Archive_Writer( $this->part(), $this->state['archive_size'], $this->state['records'] );
	}

	/**
	 * Remember the archive size after a complete record, so a resumed step
	 * can cut off anything written after it.
	 */
	private function commit( DeltaMove_Archive_Writer $writer ) {
		$this->state['archive_size'] = $writer->size();
		$this->state['records']      = $writer->records();
	}

	private function next_file( $list_fh, DeltaMove_Archive_Writer $writer ) {
		$this->state['list_pos']  = ftell( $list_fh );
		$this->state['file_pos']  = 0;
		$this->state['file_size'] = null;
		$this->commit( $writer );
	}
}
