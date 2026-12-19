<?php
/**
 * REST routes another site calls during push and pull (deltamove/v1/remote/*).
 *
 * Every route requires a request signed with this site's connection secret.
 * Job steps use the token route in DeltaMove_REST.
 *
 * Backups are read and written with plain PHP file functions.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remote routes.
 */
class DeltaMove_Remote_API {

	/** Largest piece sent or fetched in one request. */
	const MAX_CHUNK = 8388608;

	/** Marks an argument sent base64url-encoded (see patterns()). */
	const ENCODED = 'b64.';

	/**
	 * What this version understands, told to the other site so it only uses
	 * what both sides support.
	 *
	 * - changed-only: sends and accepts lists of files to leave out (0.9.0).
	 * - uploads-url: tells where its uploads are served from (0.10.0).
	 * - encoded-args: accepts exclusion patterns base64url-encoded (0.11.0).
	 * - deflate: accepts pieces of a backup compressed (0.11.0).
	 *
	 * @return string[]
	 */
	public static function features() {
		$features = array( 'changed-only', 'uploads-url', 'encoded-args' );
		if ( function_exists( 'gzinflate' ) ) {
			$features[] = 'deflate';
		}
		return $features;
	}

	/**
	 * Exclusion patterns from a request, decoded when they were sent encoded.
	 *
	 * @param mixed $value The request's exclude argument.
	 * @return string[]
	 */
	public static function patterns( $value ) {
		if ( null === $value ) {
			return array();
		}
		$value = (string) $value;
		if ( 0 === strpos( $value, self::ENCODED ) ) {
			$value = (string) base64_decode( strtr( substr( $value, strlen( self::ENCODED ) ), '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See DeltaMove_Remote_Client::pack_patterns().
		}
		return DeltaMove_File_Scanner::sanitize_patterns( $value );
	}

	/**
	 * Hook route registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'allow_own_auth' ), 9999 );
	}

	/**
	 * Security plugins and "disable the REST API" settings refuse every REST
	 * request from someone who is not logged in. DeltaMove's site-to-site
	 * routes, job steps and temporary download links are never logged in:
	 * they prove themselves with a signature or a secret token, which their
	 * own permission checks still enforce. Let only those through.
	 *
	 * @param WP_Error|null|true $result Authentication result so far.
	 * @return WP_Error|null|true
	 */
	public static function allow_own_auth( $result ) {
		if ( ! is_wp_error( $result ) || is_user_logged_in() ) {
			return $result;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( preg_match( '#^/' . preg_quote( DeltaMove_REST::NS, '#' ) . '/(remote/|file/|jobs/[a-f0-9]{16}/step$)#', $route ) ) {
			return null;
		}
		return $result;
	}

	/**
	 * Keep host and CDN page caches (WP Engine, GoDaddy, Cloudflare rules) from
	 * storing DeltaMove replies, which are private and change with every request.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function no_cache( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . DeltaMove_REST::NS . '/' ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		}
		return $response;
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		$signed = array( 'DeltaMove_Connection', 'verify' );
		$name   = '(?P<name>[A-Za-z0-9._-]+\.' . DeltaMove_Storage::ARCHIVE_EXT . ')';
		$ns     = DeltaMove_REST::NS;

		register_rest_route(
			$ns,
			'/remote/info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'info' ),
				'permission_callback' => $signed,
			)
		);
		register_rest_route(
			$ns,
			'/remote/backups',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'start_export' ),
				'permission_callback' => $signed,
				'args'                => array(
					'parts'   => DeltaMove_REST::parts_arg(),
					'exclude' => DeltaMove_REST::exclude_arg(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
				),
			)
		);
		register_rest_route(
			$ns,
			'/remote/fingerprints',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'fingerprints' ),
				'permission_callback' => $signed,
				'args'                => array(
					'parts'   => DeltaMove_REST::parts_arg(),
					'exclude' => DeltaMove_REST::exclude_arg(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- File patterns to skip, not a posts query.
				),
			)
		);
		register_rest_route(
			$ns,
			'/remote/backups/' . $name,
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( 'DeltaMove_REST', 'delete_backup' ),
				'permission_callback' => $signed,
			)
		);
		register_rest_route(
			$ns,
			'/remote/backups/' . $name . '/restore',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'DeltaMove_REST', 'restore_backup' ),
				'permission_callback' => $signed,
			)
		);
		register_rest_route(
			$ns,
			'/remote/backups/' . $name . '/chunk',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'chunk' ),
				'permission_callback' => $signed,
				'args'                => array(
					'offset' => array(
						'type'     => 'integer',
						'minimum'  => 0,
						'required' => true,
					),
					'length' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'maximum'  => self::MAX_CHUNK,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/remote/jobs/(?P<id>[a-f0-9]{16})/discard',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'discard_job' ),
				'permission_callback' => $signed,
			)
		);
		register_rest_route(
			$ns,
			'/remote/uploads/(?P<upload_id>[a-f0-9]{32})',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'discard_upload' ),
				'permission_callback' => $signed,
			)
		);
		register_rest_route(
			$ns,
			'/remote/uploads',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload' ),
				'permission_callback' => $signed,
				'args'                => array(
					'upload_id' => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9]{32}$',
						'required' => true,
					),
					'name'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'enc'       => array(
						'type' => 'string',
						'enum' => array( 'deflate' ),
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
				),
			)
		);
	}

	/**
	 * GET remote/info
	 */
	public static function info() {
		global $wp_version;
		$busy = '';
		try {
			DeltaMove_Job::assert_idle( true );
		} catch ( DeltaMove_Exception $e ) {
			$busy = $e->text();
		}
		return rest_ensure_response(
			array(
				'busy'      => $busy,
				'url'       => home_url(),
				'plugin'    => DELTAMOVE_VERSION,
				'format'    => DeltaMove_Archive::FORMAT,
				'wp'        => $wp_version,
				'php'       => PHP_VERSION,
				'multisite' => is_multisite(),
				'chunk'     => self::upload_limit(),
				'features'  => self::features(),
				'uploads'   => untrailingslashit( wp_upload_dir( null, false )['baseurl'] ),
			)
		);
	}

	/**
	 * POST remote/backups
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function start_export( $request ) {
		return DeltaMove_REST::job_response(
			function () use ( $request ) {
				DeltaMove_Job::assert_idle( false );
				// The site that pulls decides what to skip, and sends the
				// fingerprints of the files it already has in the body.
				$known = (string) $request->get_body();
				if ( 0 !== strlen( $known ) % DeltaMove_File_Scanner::FINGERPRINT ) {
					$known = '';
				}
				return DeltaMove_Export_Job::start( $request['parts'], self::patterns( $request['exclude'] ), $known );
			}
		);
	}

	/**
	 * POST remote/fingerprints — raw bytes: the files this site has, so the
	 * site pushing to it can leave out the ones that are the same.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function fingerprints( $request ) {
		try {
			$data = DeltaMove_File_Scanner::fingerprints( DeltaMove_Parts::sanitize( $request['parts'] ), self::patterns( $request['exclude'] ) );
		} catch ( DeltaMove_Exception $e ) {
			return DeltaMove_REST::error( $e->text() );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		status_header( 200 );
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Length: ' . strlen( $data ) );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary data, not HTML.
		exit;
	}

	/**
	 * GET remote/backups/{name}/chunk — raw bytes.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function chunk( $request ) {
		try {
			$path = DeltaMove_Storage::backup_path( $request['name'] );
		} catch ( DeltaMove_Exception $e ) {
			return DeltaMove_REST::error( $e->text() );
		}
		if ( ! is_file( $path ) ) {
			return new WP_Error( 'deltamove_not_found', __( 'Backup not found.', 'deltamove-migration-backup-pushpull' ), array( 'status' => 404 ) );
		}
		$size   = filesize( $path );
		$offset = (int) $request['offset'];
		$length = min( (int) $request['length'], max( 0, $size - $offset ) );
		if ( $length < 1 ) {
			return DeltaMove_REST::error( __( 'Requested past the end of the backup.', 'deltamove-migration-backup-pushpull' ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		status_header( 200 );
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . $length );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-Accel-Buffering: no' );
		DeltaMove_Storage::stream( $path, $offset, $length );
		exit;
	}

	/**
	 * POST remote/uploads — raw bytes in the body.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function upload( $request ) {
		wp_raise_memory_limit( 'admin' );
		try {
			DeltaMove_Storage::ensure();
		} catch ( DeltaMove_Exception $e ) {
			return DeltaMove_REST::error( $e->text() );
		}
		$data = $request->get_body();
		if ( 'deflate' === $request['enc'] ) {
			// At most one piece: a crafted body can't inflate without limit.
			$data = function_exists( 'gzinflate' ) ? @gzinflate( $data, self::MAX_CHUNK ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
			if ( false === $data || strlen( $data ) > self::MAX_CHUNK ) {
				return DeltaMove_REST::error( __( 'A piece of the backup arrived damaged. Please try again.', 'deltamove-migration-backup-pushpull' ) );
			}
		}
		$tmp = DeltaMove_Storage::dir() . '/chunk-' . bin2hex( random_bytes( 8 ) ) . '.part';
		if ( false === file_put_contents( $tmp, $data ) ) {
			wp_delete_file( $tmp );
			return DeltaMove_REST::error( DeltaMove_Storage::write_failed( __( 'Could not save the upload.', 'deltamove-migration-backup-pushpull' ) ) );
		}
		try {
			// Room for the backup and for restoring it afterwards.
			$result = DeltaMove_Storage::receive_chunk( $request['upload_id'], $request['name'], (int) $request['total'], (int) $request['offset'], $tmp, 2 );
		} catch ( DeltaMove_Exception $e ) {
			$result = DeltaMove_REST::error( $e->text() );
		}
		wp_delete_file( $tmp );
		return rest_ensure_response( $result );
	}

	/**
	 * POST remote/jobs/{id}/discard
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function discard_job( $request ) {
		try {
			$warnings = DeltaMove_Job::load( $request['id'] )->discard( true );
		} catch ( DeltaMove_Exception $e ) {
			$warnings = array(); // Already gone.
		}
		return rest_ensure_response( array( 'warnings' => $warnings ) );
	}

	/**
	 * DELETE remote/uploads/{upload_id}
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function discard_upload( $request ) {
		wp_delete_file( DeltaMove_Storage::dir() . '/upload-' . $request['upload_id'] . '.part' );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Largest request body this server accepts, with room for overhead.
	 */
	public static function upload_limit() {
		$post = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
		if ( $post <= 0 ) {
			$post = self::MAX_CHUNK;
		}
		wp_raise_memory_limit( 'admin' );
		return DeltaMove_Storage::memory_chunk( (int) min( self::MAX_CHUNK, $post - 65536 ) );
	}
}
