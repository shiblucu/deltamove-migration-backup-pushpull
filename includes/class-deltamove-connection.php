<?php
/**
 * Connection keys for push and pull between sites.
 *
 * Secrets live in JSON data files in the protected backups folder, not in
 * the database: a restore replaces the database, and the connection has to
 * survive it on both sides. Each file has a random, unguessable name, and
 * the folder denies direct web access (.htaccess, web.config, index.php).
 *
 * Backups are read and written with plain PHP file functions.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * This site's connection key and the sites it is connected to.
 */
class DeltaMove_Connection {

	const KEY_PREFIX = 'deltamove1:';

	/** Prefix of keys shown before the plugin was renamed (MoveKit 0.x). */
	const LEGACY_KEY_PREFIX = 'movekit1:';

	/**
	 * This site's secret, created on first use.
	 *
	 * @return string 64 hex characters.
	 */
	public static function secret() {
		$data = self::read( 'connection' );
		if ( empty( $data['secret'] ) ) {
			$data = array(
				'secret'  => bin2hex( random_bytes( 32 ) ),
				'created' => time(),
			);
			self::write( 'connection', $data );
		}
		return $data['secret'];
	}

	/**
	 * Replace this site's secret, disconnecting every site that used the old key.
	 */
	public static function regenerate() {
		self::write(
			'connection',
			array(
				'secret'  => bin2hex( random_bytes( 32 ) ),
				'created' => time(),
			)
		);
	}

	/**
	 * The key to paste into another site: this site's REST address and secret.
	 */
	public static function key() {
		$payload = wp_json_encode(
			array(
				'u' => home_url(),
				'r' => rest_url(),
				's' => self::secret(),
			)
		);
		return self::KEY_PREFIX . rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Packs the URL and secret into one copyable string.
	}

	/**
	 * Decode a key pasted from another site.
	 *
	 * @param string $key Key.
	 * @return array url, rest, secret.
	 * @throws DeltaMove_Exception When the key is malformed.
	 */
	public static function parse_key( $key ) {
		$key = trim( (string) $key );
		if ( 0 === strpos( $key, self::LEGACY_KEY_PREFIX ) ) {
			// A key copied from a site that still showed the plugin's former name.
			$key = self::KEY_PREFIX . substr( $key, strlen( self::LEGACY_KEY_PREFIX ) );
		}
		if ( 0 !== strpos( $key, self::KEY_PREFIX ) ) {
			throw new DeltaMove_Exception( esc_html__( 'That is not a DeltaMove connection key. Copy it from the DeltaMove screen on the other site.', 'deltamove-migration-backup-pushpull' ) );
		}
		$raw   = base64_decode( strtr( substr( $key, strlen( self::KEY_PREFIX ) ), '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See key().
		$data  = $raw ? json_decode( $raw, true ) : null;
		$valid = is_array( $data )
			&& isset( $data['u'], $data['r'], $data['s'] )
			&& preg_match( '/^[a-f0-9]{64}$/', (string) $data['s'] );
		if ( ! $valid ) {
			throw new DeltaMove_Exception( esc_html__( 'The connection key is incomplete. Copy the whole key again.', 'deltamove-migration-backup-pushpull' ) );
		}
		$remote = array(
			'url'    => self::clean_url( $data['u'] ),
			'rest'   => self::clean_url( $data['r'] ),
			'secret' => $data['s'],
		);
		self::check_transport( $remote );
		return $remote;
	}

	/**
	 * A web address limited to http and https.
	 *
	 * @param string $url Address.
	 * @return string
	 * @throws DeltaMove_Exception When it is not a web address.
	 */
	public static function clean_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
		if ( ! preg_match( '#^https?://[^/?\#]+#i', $url ) ) {
			throw new DeltaMove_Exception( esc_html__( 'The connection key is incomplete. Copy the whole key again.', 'deltamove-migration-backup-pushpull' ) );
		}
		return $url;
	}

	/**
	 * Refuse plain http to a site on the internet, where someone on the
	 * network could tamper with what is transferred. Local development sites
	 * rarely have certificates, so they are allowed.
	 *
	 * @param array $remote url, rest.
	 * @throws DeltaMove_Exception When the connection would not be encrypted.
	 */
	public static function check_transport( array $remote ) {
		if ( 0 === stripos( $remote['rest'], 'https://' ) ) {
			return;
		}
		$host  = strtolower( (string) wp_parse_url( $remote['rest'], PHP_URL_HOST ) );
		$local = self::is_local_host( $host );
		/**
		 * Filters whether a connected site may be reached over plain http.
		 *
		 * @param bool   $allowed Whether it is allowed. True for local addresses.
		 * @param string $url     The other site's address.
		 */
		if ( ! apply_filters( 'deltamove_allow_http', $local, $remote['url'] ) ) {
			throw new DeltaMove_Exception(
				esc_html(
					sprintf(
						/* translators: %s: site address. */
						__( 'Push and pull need https for sites on the internet, and %s uses plain http, so the transfer could be read or changed by others on the way. On that site, turn on SSL (most hosts give a free certificate), set both addresses in Settings, then General, to start with https://, and copy its connection key again.', 'deltamove-migration-backup-pushpull' ),
						$remote['url']
					)
				)
			);
		}
	}

	/**
	 * Refuse keys that cannot work from here: this site's own key, or a
	 * local site's key pasted on a live server, which can't reach it.
	 *
	 * @param array $remote url, rest.
	 * @throws DeltaMove_Exception With what to do instead.
	 */
	public static function check_reachable( array $remote ) {
		if ( untrailingslashit( $remote['url'] ) === untrailingslashit( home_url() ) ) {
			throw new DeltaMove_Exception( esc_html__( 'That is this site\'s own key. Paste the key from the other site.', 'deltamove-migration-backup-pushpull' ) );
		}
		$local_key = self::is_local_host( (string) wp_parse_url( $remote['url'], PHP_URL_HOST ) );
		if ( $local_key && ! self::is_local_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			throw new DeltaMove_Exception( esc_html__( 'That key belongs to a local site, which this server can\'t reach. Copy this site\'s connection key instead, and paste it into DeltaMove on your local site.', 'deltamove-migration-backup-pushpull' ) );
		}
	}

	/**
	 * Whether a host name points at this computer or a private network.
	 *
	 * @param string $host Host name or IP address.
	 * @return bool
	 */
	public static function is_local_host( $host ) {
		$host = trim( $host, '[]' );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		if ( false === strpos( $host, '.' ) ) {
			return true; // localhost, or a Docker service name.
		}
		return (bool) preg_match( '/\.(local|localhost|test|example|invalid|lan|internal|home\.arpa|docker|lndo\.site|ddev\.site)$/', $host );
	}

	/**
	 * Saved remote sites, without their secrets.
	 *
	 * @return array[] id, url, added.
	 */
	public static function remotes() {
		$out = array();
		foreach ( self::read( 'remotes' ) as $id => $r ) {
			$out[] = array(
				'id'    => $id,
				'url'   => $r['url'],
				'added' => $r['added'],
			);
		}
		return $out;
	}

	/**
	 * A saved remote site, including its secret.
	 *
	 * @param string $id Remote id.
	 * @return array
	 * @throws DeltaMove_Exception When it is not saved.
	 */
	public static function remote( $id ) {
		$all = self::read( 'remotes' );
		if ( ! isset( $all[ $id ] ) ) {
			throw new DeltaMove_Exception( esc_html__( 'That connected site was removed.', 'deltamove-migration-backup-pushpull' ) );
		}
		return $all[ $id ] + array( 'id' => $id );
	}

	/**
	 * Save a remote site, replacing any earlier entry for the same address.
	 *
	 * @param array $remote url, rest, secret.
	 * @return string Remote id.
	 */
	public static function add_remote( array $remote ) {
		$all = self::read( 'remotes' );
		foreach ( $all as $id => $r ) {
			if ( untrailingslashit( $r['url'] ) === untrailingslashit( $remote['url'] ) ) {
				unset( $all[ $id ] );
			}
		}
		$id         = bin2hex( random_bytes( 6 ) );
		$all[ $id ] = array(
			'url'    => self::clean_url( $remote['url'] ),
			'rest'   => self::clean_url( $remote['rest'] ),
			'secret' => $remote['secret'],
			'added'  => time(),
		);
		self::write( 'remotes', $all );
		return $id;
	}

	/**
	 * Forget a remote site.
	 *
	 * @param string $id Remote id.
	 */
	public static function remove_remote( $id ) {
		$all = self::read( 'remotes' );
		unset( $all[ $id ] );
		self::write( 'remotes', $all );
	}

	/* ------------------------------------------------------- signatures */

	/**
	 * Signature headers, and the query parameters that carry the same values.
	 */
	const AUTH_PARAMS = array(
		'X-DeltaMove-Time'      => 'deltamove_t',
		'X-DeltaMove-Nonce'     => 'deltamove_n',
		'X-DeltaMove-Signature' => 'deltamove_s',
	);

	/**
	 * Headers that prove a request comes from a holder of $secret.
	 *
	 * @param string $secret Shared secret.
	 * @param string $method HTTP method.
	 * @param string $route  REST route, e.g. /deltamove/v1/remote/info.
	 * @param array  $query  Query parameters.
	 * @param string $body   Raw request body.
	 * @return array
	 */
	public static function sign( $secret, $method, $route, array $query, $body ) {
		$time  = (string) time();
		$nonce = bin2hex( random_bytes( 12 ) );
		return array(
			'X-DeltaMove-Time'      => $time,
			'X-DeltaMove-Nonce'     => $nonce,
			'X-DeltaMove-Signature' => self::signature( $secret, $method, $route, $query, $body, $time, $nonce ),
		);
	}

	/**
	 * Check a signed request against this site's secret.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function verify( $request ) {
		// Sign what was sent, not the parameters after WordPress sanitized them
		// (it turns "a,b" into an array for array arguments, for example).
		$query = array();
		parse_str( isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '', $query ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared byte for byte with the signature, never output or stored.
		unset( $query['rest_route'] );
		$auth = array();
		foreach ( self::AUTH_PARAMS as $header => $param ) {
			$auth[ $header ] = (string) $request->get_header( strtolower( str_replace( '-', '_', $header ) ) );
			if ( '' === $auth[ $header ] && isset( $query[ $param ] ) && is_string( $query[ $param ] ) ) {
				// Some hosts drop unknown headers; the same values also travel in the address.
				$auth[ $header ] = $query[ $param ];
			}
			unset( $query[ $param ] );
		}
		$time  = $auth['X-DeltaMove-Time'];
		$nonce = $auth['X-DeltaMove-Nonce'];
		$sig   = $auth['X-DeltaMove-Signature'];
		$deny  = function ( $why ) {
			return new WP_Error(
				'deltamove_forbidden',
				sprintf(
					/* translators: 1: site address, 2: technical reason. */
					__( 'The connection key was not accepted. Copy the current key from %1$s and connect again. (%2$s)', 'deltamove-migration-backup-pushpull' ),
					home_url(),
					$why
				),
				array( 'status' => 403 )
			);
		};
		if ( '' === $sig || ! ctype_digit( $time ) || ! preg_match( '/^[a-f0-9]{24}$/', $nonce ) ) {
			return new WP_Error(
				'deltamove_unsigned',
				sprintf(
					/* translators: %s: site address. */
					__( 'The request reached %s without its DeltaMove signature. A proxy, cache or security plugin in front of that site removed it. Ask the host to pass requests to /wp-json/deltamove/ through unchanged.', 'deltamove-migration-backup-pushpull' ),
					home_url()
				),
				array( 'status' => 403 )
			);
		}
		if ( abs( time() - (int) $time ) > 600 ) {
			return new WP_Error( 'deltamove_clock', __( 'The two sites\' clocks are more than 10 minutes apart. Check the date and time on both computers.', 'deltamove-migration-backup-pushpull' ), array( 'status' => 403 ) );
		}
		$expected = self::signature( self::secret(), $request->get_method(), $request->get_route(), $query, (string) $request->get_body(), $time, $nonce );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $deny( __( 'signature mismatch', 'deltamove-migration-backup-pushpull' ) );
		}
		try {
			$used = self::use_nonce( $nonce, (int) $time );
		} catch ( DeltaMove_Exception $e ) {
			return new WP_Error(
				'deltamove_storage',
				sprintf(
					/* translators: 1: site address, 2: error. */
					__( 'DeltaMove on %1$s could not record the request in its database: %2$s', 'deltamove-migration-backup-pushpull' ),
					home_url(),
					$e->text()
				),
				array( 'status' => 500 )
			);
		}
		if ( ! $used ) {
			return $deny( __( 'request received twice', 'deltamove-migration-backup-pushpull' ) );
		}
		return true;
	}

	/**
	 * HMAC over everything that matters in a request.
	 *
	 * @param string $secret Secret.
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $query  Query parameters.
	 * @param string $body   Body.
	 * @param string $time   Unix time.
	 * @param string $nonce  Random value.
	 * @return string
	 */
	private static function signature( $secret, $method, $route, array $query, $body, $time, $nonce ) {
		ksort( $query );
		$canonical = implode( "\n", array( strtoupper( $method ), '/' . ltrim( $route, '/' ), http_build_query( $query ), hash( 'sha256', $body ), $time, $nonce ) );
		return hash_hmac( 'sha256', $canonical, $secret );
	}

	/**
	 * Refuse a nonce that was already used, so a captured request can't be replayed.
	 *
	 * Kept in the options table, not a file: some hosts (WP Engine, for one)
	 * don't let PHP create files in wp-content during these requests. The
	 * unique option name makes the check and the record one atomic step.
	 *
	 * @param string $nonce Nonce.
	 * @param int    $time  Request time.
	 * @return bool False when already used.
	 * @throws DeltaMove_Exception When the database refuses the record.
	 */
	private static function use_nonce( $nonce, $time ) {
		global $wpdb;
		$prefix = 'deltamove_nonce_';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- An atomic insert-or-fail; the options API can't tell "already there" from "added", and these rows must never be cached.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( $prefix ) . '%',
				time() - 1200
			)
		);
		$added = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$prefix . $nonce,
				(string) $time
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		if ( false === $added ) {
			throw new DeltaMove_Exception( esc_html( $wpdb->last_error ) );
		}
		return 1 === (int) $added;
	}

	/* ------------------------------------------------------------ files */

	/**
	 * Path of a private data file, if it exists: "<name>-<32 random hex>.json".
	 * The random part is chosen when the file is first written and found
	 * again by listing the folder, so the name can't be guessed.
	 *
	 * @param string $name Base name.
	 * @return string|null
	 */
	private static function path( $name ) {
		$found = DeltaMove_Storage::entries( DeltaMove_Storage::dir(), '/^' . preg_quote( $name, '/' ) . '-[a-f0-9]{32}\.json$/' );
		return $found ? $found[0] : null;
	}

	/**
	 * Read a private data file. Moves a file from versions before 1.0.2
	 * ("<name>.php" with an exit line) to the current format.
	 *
	 * @param string $name Base name.
	 * @return array
	 */
	private static function read( $name ) {
		$file = self::path( $name );
		if ( null !== $file ) {
			$data = json_decode( (string) DeltaMove_Storage::read_file( $file ), true );
			return is_array( $data ) ? $data : array();
		}
		$legacy = DeltaMove_Storage::dir() . '/' . $name . '.php';
		if ( ! is_file( $legacy ) ) {
			return array();
		}
		// The JSON is on the line after the old file's one-line header.
		$raw  = (string) DeltaMove_Storage::read_file( $legacy );
		$eol  = strpos( $raw, "\n" );
		$data = json_decode( false === $eol ? '' : substr( $raw, $eol + 1 ), true );
		$data = is_array( $data ) ? $data : array();
		try {
			self::write( $name, $data );
			wp_delete_file( $legacy );
		} catch ( DeltaMove_Exception $e ) {
			// Keep using the old file until the folder is writable.
			unset( $e );
		}
		return $data;
	}

	/**
	 * Write a private data file atomically.
	 *
	 * @param string $name Base name.
	 * @param array  $data Data.
	 * @throws DeltaMove_Exception When it cannot be written.
	 */
	private static function write( $name, array $data ) {
		DeltaMove_Storage::ensure();
		$file = self::path( $name );
		if ( null === $file ) {
			$file = DeltaMove_Storage::dir() . '/' . $name . '-' . bin2hex( random_bytes( 16 ) ) . '.json';
		}
		$tmp = $file . '.' . bin2hex( random_bytes( 6 ) ) . '.tmp';
		if ( false === @file_put_contents( $tmp, wp_json_encode( $data ) ) || ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Reported below.
			$error = error_get_last();
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A leftover temporary file is harmless.
			throw new DeltaMove_Exception(
				esc_html(
					sprintf(
						/* translators: 1: file path, 2: PHP error message. */
						__( 'Could not save %1$s: %2$s', 'deltamove-migration-backup-pushpull' ),
						$file,
						$error ? $error['message'] : __( 'unknown error', 'deltamove-migration-backup-pushpull' )
					)
				)
			);
		}
		DeltaMove_Storage::chmod( $file, 0600 );
	}
}
