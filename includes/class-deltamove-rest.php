<?php
/**
 * REST API routes behind the Migration screen (namespace deltamove/v1).
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles the plugin's REST routes.
 */
class DeltaMove_REST {

	const NS = 'deltamove/v1';

	/**
	 * Hook route registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		$admin = array( __CLASS__, 'can_manage' );
		$name  = '(?P<name>[A-Za-z0-9._-]+\.' . DeltaMove_Storage::ARCHIVE_EXT . ')';

		register_rest_route(
			self::NS,
			'/backups',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_backups' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_backup' ),
					'permission_callback' => $admin,
					'args'                => array(
						'parts'   => self::parts_arg(),
						'exclude' => self::exclude_arg(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/backups/' . $name,
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_backup' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/backups/' . $name . '/link',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'download_link' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/file/(?P<file>[A-Za-z0-9._-]+)',
			array(
				'methods'             => array( 'GET', 'HEAD' ),
				'callback'            => array( __CLASS__, 'file' ),
				'permission_callback' => '__return_true', // The signed, expiring link is checked in file().
			)
		);
		register_rest_route(
			self::NS,
			'/backups/' . $name . '/restore',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'restore_backup' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/uploads',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_chunk' ),
				'permission_callback' => $admin,
				'args'                => array(
					'upload_id' => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9]{32}$',
						'required' => true,
					),
					'name'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_file_name',
					),
					'total'     => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'offset'    => array(
						'type'     => 'integer',
						'minimum'  => 0,
						'required' => true,
					),
					'enc'       => array(
						'type' => 'string',
						'enum' => array( 'deflate' ),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/connection',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'connection' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/connection/regenerate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'regenerate_key' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/remotes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_remotes' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'add_remote' ),
					'permission_callback' => $admin,
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/remotes/(?P<id>[a-f0-9]{12})',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'remove_remote' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/remotes/(?P<id>[a-f0-9]{12})/(?P<direction>push|pull)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'transfer' ),
				'permission_callback' => $admin,
				'args'                => array(
					'parts'        => self::parts_arg(),
					'exclude'      => self::exclude_arg(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
					'changed_only' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'remote_media' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/backups/' . $name . '/preflight',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'restore_preflight' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/remotes/(?P<id>[a-f0-9]{12})/(?P<direction>push|pull)/preflight',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'transfer_preflight' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/media-source',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'media_stop' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/undo',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'undo_info' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'undo_run' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'undo_discard' ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/transfers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'paused_transfers' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/jobs/(?P<id>[a-f0-9]{16})/(?P<action>resume|discard)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'job_action' ),
				'permission_callback' => $admin,
			)
		);
		// Steps authenticate with the job's own secret token rather than the
		// login cookie, because a restore replaces the users table mid-way.
		register_rest_route(
			self::NS,
			'/jobs/(?P<id>[a-f0-9]{16})/step',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'step' ),
				'permission_callback' => array( __CLASS__, 'can_step' ),
				'args'                => array(
					'token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * The optional "parts" argument: what a backup, push or pull includes.
	 */
	public static function parts_arg() {
		return array(
			'type'     => 'array',
			'items'    => array(
				'type' => 'string',
				'enum' => DeltaMove_Parts::ALL,
			),
			'minItems' => 1,
			'required' => false,
		);
	}

	/**
	 * The optional "exclude" argument: patterns of files to skip, one per
	 * line. When given, it is also saved as the new default.
	 */
	public static function exclude_arg() {
		return array(
			'type'     => 'string',
			'required' => false,
		);
	}

	/**
	 * Save exclusion patterns sent from the DeltaMove screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string[]|null Patterns, or null when none were sent.
	 */
	private static function exclude_from( $request ) {
		if ( null === $request['exclude'] ) {
			return null;
		}
		$patterns = DeltaMove_File_Scanner::sanitize_patterns( $request['exclude'] );
		update_option( 'deltamove_exclude', $patterns, false );
		return $patterns;
	}

	/**
	 * Only administrators may manage backups.
	 */
	public static function can_manage() {
		return current_user_can( DeltaMove_Admin::CAP );
	}

	/**
	 * A step is allowed when the request carries the job's token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_step( $request ) {
		try {
			$job = DeltaMove_Job::load( $request['id'] );
		} catch ( DeltaMove_Exception $e ) {
			return new WP_Error( 'deltamove_no_job', $e->text(), array( 'status' => 404 ) );
		}
		if ( ! hash_equals( $job->token(), (string) $request['token'] ) ) {
			return new WP_Error( 'deltamove_forbidden', __( 'Not allowed.', 'deltamove-migration-backup-pushpull' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET /backups
	 */
	public static function list_backups() {
		$out = array();
		foreach ( DeltaMove_Storage::list_backups() as $b ) {
			$from  = '';
			$ok    = true;
			$parts = DeltaMove_Parts::ALL;
			try {
				$reader = new DeltaMove_Archive_Reader( $b['path'] );
				$m      = $reader->manifest();
				$reader->close();
				$from  = $m['site']['home'];
				$parts = DeltaMove_Parts::of( $m );
			} catch ( DeltaMove_Exception $e ) {
				$ok = false;
			}
			$out[] = array(
				'name'     => $b['name'],
				'size'     => $b['size'],
				'sizeText' => size_format( $b['size'], 1 ),
				'date'     => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $b['mtime'] ),
				'from'     => $from,
				'ok'       => $ok,
				'parts'    => $parts,
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /backups
	 *
	 * @param WP_REST_Request $request Request; optional parts.
	 */
	public static function create_backup( $request ) {
		return self::job_response(
			function () use ( $request ) {
				DeltaMove_Job::assert_idle( false );
				return DeltaMove_Export_Job::start( $request['parts'], self::exclude_from( $request ) );
			}
		);
	}

	/**
	 * POST /backups/{name}/restore
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function restore_backup( $request ) {
		return self::job_response(
			function () use ( $request ) {
				DeltaMove_Job::assert_idle( true );
				return DeltaMove_Import_Job::start( DeltaMove_Storage::backup_path( $request['name'] ) );
			}
		);
	}

	/**
	 * GET /backups/{name}/preflight — what to know before restoring.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function restore_preflight( $request ) {
		try {
			$check = DeltaMove_Import_Job::preflight( DeltaMove_Storage::backup_path( $request['name'] ) );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		$check['undo'] = (bool) DeltaMove_Undo::info();
		return rest_ensure_response( $check );
	}

	/**
	 * GET /remotes/{id}/(push|pull)/preflight — what to know before a transfer.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function transfer_preflight( $request ) {
		global $wp_version;
		try {
			$remote = DeltaMove_Connection::remote( $request['id'] );
			$info   = ( new DeltaMove_Remote_Client( $remote ) )->info();
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		$errors = array();
		if ( ! empty( $info['multisite'] ) ) {
			$errors[] = __( 'The other site is a multisite network, which is not supported yet.', 'deltamove-migration-backup-pushpull' );
		}
		$push = 'push' === $request['direction'];
		if ( $push && ! empty( $info['busy'] ) ) {
			/* translators: 1: site address, 2: reason. */
			$errors[] = sprintf( __( '%1$s is busy: %2$s', 'deltamove-migration-backup-pushpull' ), $remote['url'], $info['busy'] );
		}
		$here     = array(
			'wp_version'  => $wp_version,
			'php_version' => PHP_VERSION,
		);
		$there    = array(
			'wp_version'  => isset( $info['wp'] ) ? $info['wp'] : '',
			'php_version' => isset( $info['php'] ) ? $info['php'] : '',
		);
		$warnings = $push
			? DeltaMove_Import_Job::version_warnings( $here, $there['wp_version'], $there['php_version'], $remote['url'] )
			: DeltaMove_Import_Job::version_warnings( $there, $wp_version, PHP_VERSION );
		if ( $push && '0' === (string) get_option( 'blog_public' ) ) {
			$warnings[] = __( 'This site asks search engines not to index it. The other site keeps its own setting if it is a live site.', 'deltamove-migration-backup-pushpull' );
		}
		return rest_ensure_response(
			array(
				'errors'   => $errors,
				'warnings' => $warnings,
				'live'     => ! DeltaMove_Connection::is_local_host( (string) wp_parse_url( $remote['url'], PHP_URL_HOST ) ),
			)
		);
	}

	/**
	 * GET /undo — the restore that can be undone, if any.
	 */
	public static function undo_info() {
		$info = DeltaMove_Undo::info();
		if ( $info ) {
			$info['untilText'] = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $info['until'] );
		}
		// False rather than null: a null response has an empty body, which is not JSON.
		return rest_ensure_response( $info ? $info : false );
	}

	/**
	 * POST /undo — undo the last restore.
	 */
	public static function undo_run() {
		try {
			DeltaMove_Job::assert_idle( true );
			$result = DeltaMove_Undo::run();
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * DELETE /undo — keep the restore and free the space the old copy uses.
	 */
	public static function undo_discard() {
		DeltaMove_Undo::discard();
		return rest_ensure_response( true );
	}

	/**
	 * DELETE /media-source — stop showing missing media from the other site.
	 */
	public static function media_stop() {
		DeltaMove_Media::save( '' );
		return rest_ensure_response( true );
	}

	/**
	 * Stream a backup to someone holding a valid temporary link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|void
	 */
	public static function file( $request ) {
		$name = sanitize_file_name( (string) $request['file'] );
		if ( ! DeltaMove_Admin::link_valid( $name, (int) $request->get_param( 'deltamove_expires' ), (string) $request->get_param( 'deltamove_token' ) ) ) {
			return new WP_Error( 'deltamove_link_expired', __( 'This download link has expired. Make a new one on the DeltaMove screen.', 'deltamove-migration-backup-pushpull' ), array( 'status' => 403 ) );
		}
		DeltaMove_Admin::stream_backup( $name );
	}

	/**
	 * POST /backups/{name}/link — a temporary download link that needs no login.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function download_link( $request ) {
		try {
			$path = DeltaMove_Storage::backup_path( $request['name'] );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		if ( ! is_file( $path ) ) {
			return self::error( __( 'Backup not found.', 'deltamove-migration-backup-pushpull' ) );
		}
		return rest_ensure_response( DeltaMove_Admin::download_link( basename( $path ) ) );
	}

	/**
	 * DELETE /backups/{name}
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function delete_backup( $request ) {
		try {
			$path = DeltaMove_Storage::backup_path( $request['name'] );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		if ( is_file( $path ) && ! wp_delete_file_from_directory( $path, DeltaMove_Storage::dir() ) ) {
			return self::error( __( 'Could not delete the file. Check folder permissions.', 'deltamove-migration-backup-pushpull' ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /jobs/{id}/step
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function step( $request ) {
		$job = DeltaMove_Job::load( $request['id'] );
		// Short steps keep the progress bar moving and stay clear of proxy timeouts.
		return rest_ensure_response( $job->step( min( 8, DeltaMove_Job::default_budget() ) ) );
	}

	/**
	 * POST /uploads — receive one piece of an upload.
	 *
	 * Pieces arrive in order. If one goes missing, the reply's offset tells
	 * the browser where to continue from.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function upload_chunk( $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['chunk']['tmp_name'] ) || UPLOAD_ERR_OK !== $files['chunk']['error'] ) {
			return self::error(
				sprintf(
					/* translators: %d: PHP upload error code. */
					__( 'A piece of the upload was rejected by the server (error %d).', 'deltamove-migration-backup-pushpull' ),
					isset( $files['chunk']['error'] ) ? (int) $files['chunk']['error'] : -1
				)
			);
		}
		$src   = $files['chunk']['tmp_name'];
		$plain = null;
		try {
			if ( 'deflate' === $request['enc'] ) {
				// The browser compressed this piece (see admin.js). At most
				// one piece comes out: a crafted one can't inflate without limit.
				wp_raise_memory_limit( 'admin' );
				$data = function_exists( 'gzinflate' ) && filesize( $src ) <= 2 * DeltaMove_Remote_API::MAX_CHUNK ? @gzinflate( (string) file_get_contents( $src ), DeltaMove_Remote_API::MAX_CHUNK ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file; the result is checked below.
				if ( false === $data || strlen( $data ) > DeltaMove_Remote_API::MAX_CHUNK ) {
					return self::error( __( 'A piece of the upload arrived damaged. Please try again.', 'deltamove-migration-backup-pushpull' ) );
				}
				DeltaMove_Storage::ensure();
				$plain = DeltaMove_Storage::dir() . '/chunk-' . bin2hex( random_bytes( 8 ) ) . '.part';
				if ( false === file_put_contents( $plain, $data ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Backups are written in pieces with plain PHP file functions.
					wp_delete_file( $plain );
					return self::error( __( 'Could not save the upload. The disk may be full.', 'deltamove-migration-backup-pushpull' ) );
				}
				unset( $data );
				$src = $plain;
			}
			$result = DeltaMove_Storage::receive_chunk( $request['upload_id'], $request['name'], (int) $request['total'], (int) $request['offset'], $src );
		} catch ( DeltaMove_Exception $e ) {
			$result = self::error( $e->text() );
		}
		if ( null !== $plain ) {
			wp_delete_file( $plain );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * GET /connection — this site's connection key.
	 */
	public static function connection() {
		try {
			return rest_ensure_response( array( 'key' => DeltaMove_Connection::key() ) );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
	}

	/**
	 * POST /connection/regenerate — new key; sites using the old one are disconnected.
	 */
	public static function regenerate_key() {
		try {
			DeltaMove_Connection::regenerate();
			return self::connection();
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
	}

	/**
	 * GET /remotes
	 */
	public static function list_remotes() {
		$out = array();
		foreach ( DeltaMove_Connection::remotes() as $r ) {
			$r['addedText'] = wp_date( get_option( 'date_format' ), $r['added'] );
			$out[]          = $r;
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /remotes — connect a site by its key, after checking that the key works.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function add_remote( $request ) {
		try {
			$remote = DeltaMove_Connection::parse_key( $request['key'] );
			DeltaMove_Connection::check_reachable( $remote );
			$client = new DeltaMove_Remote_Client( $remote );
			$info   = $client->info();
			if ( ! isset( $info['format'], $info['url'] ) || DeltaMove_Archive::FORMAT !== (int) $info['format'] ) {
				return self::error( __( 'The two sites have incompatible DeltaMove versions. Install the same version on both sites.', 'deltamove-migration-backup-pushpull' ) );
			}
			$remote['url'] = DeltaMove_Connection::clean_url( $info['url'] );
			DeltaMove_Connection::add_remote( $remote );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		return self::list_remotes();
	}

	/**
	 * DELETE /remotes/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function remove_remote( $request ) {
		try {
			DeltaMove_Connection::remove_remote( $request['id'] );
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		return self::list_remotes();
	}

	/**
	 * POST /remotes/{id}/push and /remotes/{id}/pull
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function transfer( $request ) {
		return self::job_response(
			function () use ( $request ) {
				return DeltaMove_Transfer_Job::start( $request['id'], $request['direction'], $request['parts'], self::exclude_from( $request ), (bool) $request['changed_only'], (bool) $request['remote_media'] );
			}
		);
	}

	/**
	 * GET /transfers — pushes and pulls paused by a lost connection.
	 */
	public static function paused_transfers() {
		$out = array();
		foreach ( DeltaMove_Storage::entries( DeltaMove_Storage::jobs_dir(), null, true ) as $dir ) {
			try {
				$job = DeltaMove_Job::load( basename( $dir ) );
			} catch ( DeltaMove_Exception $e ) {
				continue;
			}
			$status = $job->status();
			if ( $job instanceof DeltaMove_Transfer_Job && ! empty( $status['resumable'] ) ) {
				$out[] = array(
					'job'       => $job->id(),
					'direction' => $status['direction'],
					'remote'    => $status['remote'],
					'progress'  => $status['progress'],
				);
			}
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /jobs/{id}/resume and /jobs/{id}/discard
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function job_action( $request ) {
		try {
			$job = DeltaMove_Job::load( $request['id'] );
			if ( 'discard' === $request['action'] ) {
				return rest_ensure_response( array( 'warnings' => $job->discard() ) );
			}
			if ( ! $job instanceof DeltaMove_Transfer_Job ) {
				return self::error( __( 'Only a push or pull can be resumed.', 'deltamove-migration-backup-pushpull' ) );
			}
			$job->resume();
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		return rest_ensure_response(
			array(
				'job'   => $job->id(),
				'token' => $job->token(),
			)
		);
	}

	/**
	 * Start a job and return its id and token.
	 *
	 * @param callable $start Returns an DeltaMove_Job.
	 */
	public static function job_response( $start ) {
		try {
			$job = $start();
		} catch ( DeltaMove_Exception $e ) {
			return self::error( $e->text() );
		}
		return rest_ensure_response(
			array(
				'job'   => $job->id(),
				'token' => $job->token(),
			)
		);
	}

	/**
	 * An error the screen shows as-is.
	 *
	 * @param string $message Message.
	 */
	public static function error( $message ) {
		return new WP_Error( 'deltamove_error', $message, array( 'status' => 400 ) );
	}
}
