<?php
/**
 * The Migration admin screen and backup downloads.
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, page, assets and the download handler.
 */
class DeltaMove_Admin {

	const CAP  = 'manage_options';
	const SLUG = 'deltamove';

	/**
	 * Hook into the admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_deltamove_download', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_nopriv_deltamove_download', array( __CLASS__, 'download' ) );
		add_filter( 'plugin_action_links_' . DELTAMOVE_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the Migration menu item.
	 */
	public static function menu() {
		add_menu_page(
			'DeltaMove',
			'DeltaMove',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-migrate',
			80
		);
	}

	/**
	 * Add a "Backups" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ), esc_html__( 'Backups', 'deltamove-migration-backup-pushpull' ) )
		);
		return $links;
	}

	/**
	 * Load the screen's script and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'deltamove-admin', DELTAMOVE_URL . 'assets/admin.css', array(), DELTAMOVE_VERSION );
		wp_enqueue_script( 'deltamove-admin', DELTAMOVE_URL . 'assets/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), DELTAMOVE_VERSION, true );
		wp_set_script_translations( 'deltamove-admin', 'deltamove-migration-backup-pushpull', DELTAMOVE_DIR . 'languages' );
		$config = array(
			'restUrl'  => esc_url_raw( rest_url( DeltaMove_REST::NS . '/' ) ),
			'download' => admin_url( 'admin-post.php?action=deltamove_download&_wpnonce=' . wp_create_nonce( 'deltamove_download' ) . '&name=' ),
			'login'    => wp_login_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			'chunk'    => self::upload_chunk_size(),
			'deflate'  => function_exists( 'gzinflate' ),
			'parts'    => DeltaMove_Parts::labels(),
			'home'     => home_url(),
			'local'    => DeltaMove_Connection::is_local_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
		);
		wp_add_inline_script( 'deltamove-admin', 'window.DeltaMove = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Upload pieces must fit under the server's upload and POST limits.
	 */
	private static function upload_chunk_size() {
		return (int) max( 262144, min( 8388608, wp_max_upload_size() - 65536 ) );
	}

	/**
	 * Render the Migration screen. The backups list is filled in by the script.
	 */
	public static function render() {
		$error = '';
		try {
			DeltaMove_Storage::ensure();
		} catch ( DeltaMove_Exception $e ) {
			$error = $e->text();
		}
		$problem = DeltaMove_Storage::requirement_problem();
		if ( $problem ) {
			$error = $problem;
		}
		$rel   = DeltaMove_File_Scanner::relative( DeltaMove_Storage::dir() );
		$local = DeltaMove_Connection::is_local_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$skip  = DeltaMove_File_Scanner::saved_patterns();
		?>
		<div class="wrap deltamove">
			<h1>DeltaMove</h1>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<div class="notice notice-info deltamove-undo" id="deltamove-undo" hidden></div>

			<?php if ( DeltaMove_Media::source() ) : ?>
				<div class="notice notice-info" id="deltamove-media-note">
					<p>
						<?php
						printf(
							/* translators: %s: site address. */
							esc_html__( 'Images and other uploads that are missing on this site are shown from %s. Nothing is downloaded.', 'deltamove-migration-backup-pushpull' ),
							'<code>' . esc_html( DeltaMove_Media::source() ) . '</code>'
						);
						?>
						<button type="button" class="button-link" id="deltamove-media-stop"><?php esc_html_e( 'Stop', 'deltamove-migration-backup-pushpull' ); ?></button>
					</p>
				</div>
			<?php endif; ?>

			<div class="deltamove-intro" id="deltamove-intro" hidden>
				<h2><?php esc_html_e( 'Two ways to move a site', 'deltamove-migration-backup-pushpull' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'With a backup file: create a backup here and download it. On the other site, install DeltaMove, upload the file and click Restore.', 'deltamove-migration-backup-pushpull' ); ?></li>
					<li><?php esc_html_e( 'Directly: install DeltaMove on the live site and copy its connection key. Paste the key under Connect a site on your local site, then click Push or Pull.', 'deltamove-migration-backup-pushpull' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'Either way, the site that receives the copy keeps its own address, and the site it replaces can be put back with Undo for a day.', 'deltamove-migration-backup-pushpull' ); ?></p>
			</div>

			<fieldset class="deltamove-parts" id="deltamove-parts">
				<legend><?php esc_html_e( 'What to include', 'deltamove-migration-backup-pushpull' ); ?></legend>
				<?php foreach ( DeltaMove_Parts::labels() as $part => $label ) : ?>
					<label><input type="checkbox" value="<?php echo esc_attr( $part ); ?>" checked> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
				<button type="button" class="button-link" id="deltamove-select-all"><?php esc_html_e( 'Select all', 'deltamove-migration-backup-pushpull' ); ?></button>
				<span class="description"><?php esc_html_e( 'Applies to backups, push and pull. Other files are everything else in wp-content, such as mu-plugins and languages.', 'deltamove-migration-backup-pushpull' ); ?></span>
				<details class="deltamove-skip"<?php echo $skip ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Skip files', 'deltamove-migration-backup-pushpull' ); ?></summary>
					<label for="deltamove-exclude"><?php esc_html_e( 'Files and folders to leave out, one per line:', 'deltamove-migration-backup-pushpull' ); ?></label>
					<textarea id="deltamove-exclude" class="code" rows="3" spellcheck="false" placeholder="*.zip&#10;uploads/2019"><?php echo esc_textarea( implode( "\n", $skip ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'A name such as *.zip or old-theme is skipped wherever it appears. A path such as uploads/2019 is counted from wp-content. Saved for next time. Caches, other backup plugins\' folders, .git and node_modules are always skipped.', 'deltamove-migration-backup-pushpull' ); ?></p>
				</details>
			</fieldset>

			<div class="deltamove-actions">
				<div class="deltamove-card">
					<h2><?php esc_html_e( 'Back up this site', 'deltamove-migration-backup-pushpull' ); ?></h2>
					<p><?php esc_html_e( 'Saves what is selected under What to include into one file you can download or restore on another site.', 'deltamove-migration-backup-pushpull' ); ?></p>
					<button type="button" class="button button-primary button-hero" id="deltamove-export"><?php esc_html_e( 'Create backup', 'deltamove-migration-backup-pushpull' ); ?></button>
				</div>
				<div class="deltamove-card">
					<h2><?php esc_html_e( 'Upload a backup', 'deltamove-migration-backup-pushpull' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: file extension. */
							esc_html__( 'Add a %s file from another site. Large files are sent in pieces, so upload limits don\'t matter.', 'deltamove-migration-backup-pushpull' ),
							'<code>.deltamove</code>'
						);
						?>
					</p>
					<button type="button" class="button button-hero" id="deltamove-choose"><?php esc_html_e( 'Choose file', 'deltamove-migration-backup-pushpull' ); ?></button>
					<input type="file" id="deltamove-file" accept=".deltamove,.movekit" hidden>
				</div>
			</div>

			<div class="deltamove-progress" id="deltamove-progress" hidden>
				<div class="deltamove-progress-head">
					<strong id="deltamove-progress-title"></strong>
					<span id="deltamove-progress-pct">0%</span>
				</div>
				<div class="deltamove-bar" id="deltamove-bar-track" role="progressbar" aria-labelledby="deltamove-progress-title" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="deltamove-bar-fill" id="deltamove-bar"></div></div>
				<p class="deltamove-progress-msg" id="deltamove-progress-msg"></p>
				<p class="deltamove-warn"><?php esc_html_e( 'Keep this page open until it finishes. If it closes, open DeltaMove again and it carries on.', 'deltamove-migration-backup-pushpull' ); ?></p>
			</div>
			<div class="screen-reader-text" id="deltamove-status" role="status" aria-live="polite"></div>

			<div class="deltamove-result" id="deltamove-result" tabindex="-1" hidden></div>

			<h2 class="deltamove-list-title"><?php esc_html_e( 'Backups', 'deltamove-migration-backup-pushpull' ); ?></h2>
			<table class="widefat striped deltamove-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'File', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><?php esc_html_e( 'From site', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><?php esc_html_e( 'Size', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><?php esc_html_e( 'Created', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'deltamove-migration-backup-pushpull' ); ?></span></th>
					</tr>
				</thead>
				<tbody id="deltamove-list"><tr><td colspan="5"><?php esc_html_e( 'Loading…', 'deltamove-migration-backup-pushpull' ); ?></td></tr></tbody>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: %s: folder where backups are stored. */
					esc_html__( 'Stored in %s. Restoring replaces this site\'s database and wp-content files; wp-config.php and WordPress core are kept. What was replaced is kept for a day, so you can undo the restore.', 'deltamove-migration-backup-pushpull' ),
					'<code>' . esc_html( null !== $rel ? 'wp-content/' . $rel : DeltaMove_Storage::dir() ) . '</code>'
				);
				?>
			</p>

			<h2 class="deltamove-list-title"><?php esc_html_e( 'Push and pull', 'deltamove-migration-backup-pushpull' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Copy a site straight to or from another site that has DeltaMove, without downloading files. Connect from the site that starts the transfer, usually your local site.', 'deltamove-migration-backup-pushpull' ); ?></p>
			<div class="deltamove-actions">
				<div class="deltamove-card">
					<h3><?php esc_html_e( 'Connect a site', 'deltamove-migration-backup-pushpull' ); ?></h3>
					<p><?php esc_html_e( 'Paste the connection key from the DeltaMove screen of the other site.', 'deltamove-migration-backup-pushpull' ); ?></p>
					<form id="deltamove-connect" class="deltamove-key-row">
						<label class="screen-reader-text" for="deltamove-connect-key"><?php esc_html_e( 'Connection key', 'deltamove-migration-backup-pushpull' ); ?></label>
						<input type="text" id="deltamove-connect-key" class="code" autocomplete="off" spellcheck="false" placeholder="deltamove1:…" required>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Connect', 'deltamove-migration-backup-pushpull' ); ?></button>
					</form>
				</div>
				<div class="deltamove-card">
					<h3><?php esc_html_e( 'This site\'s connection key', 'deltamove-migration-backup-pushpull' ); ?></h3>
					<p><?php esc_html_e( 'Paste this into another site to let it push to or pull from this site. Anyone with the key can replace or copy this site, so keep it private.', 'deltamove-migration-backup-pushpull' ); ?></p>
					<?php if ( $local ) : ?>
						<p class="deltamove-note"><?php esc_html_e( 'This is a local site, which a live site cannot reach. To move it, paste the live site\'s key under Connect a site here instead.', 'deltamove-migration-backup-pushpull' ); ?></p>
					<?php endif; ?>
					<div class="deltamove-key-row">
						<label class="screen-reader-text" for="deltamove-key"><?php esc_html_e( 'This site\'s connection key', 'deltamove-migration-backup-pushpull' ); ?></label>
						<input type="password" id="deltamove-key" class="code" readonly value="">
						<button type="button" class="button" id="deltamove-key-show"><?php esc_html_e( 'Show', 'deltamove-migration-backup-pushpull' ); ?></button>
						<button type="button" class="button" id="deltamove-key-copy"><?php esc_html_e( 'Copy', 'deltamove-migration-backup-pushpull' ); ?></button>
					</div>
					<p class="deltamove-key-foot">
						<button type="button" class="button-link deltamove-delete" id="deltamove-key-regenerate"><?php esc_html_e( 'Regenerate key', 'deltamove-migration-backup-pushpull' ); ?></button>
					</p>
				</div>
			</div>

			<table class="widefat striped deltamove-table deltamove-remotes">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Connected site', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><?php esc_html_e( 'Connected on', 'deltamove-migration-backup-pushpull' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'deltamove-migration-backup-pushpull' ); ?></span></th>
					</tr>
				</thead>
				<tbody id="deltamove-remotes"><tr><td colspan="3"><?php esc_html_e( 'Loading…', 'deltamove-migration-backup-pushpull' ); ?></td></tr></tbody>
			</table>
			<p class="deltamove-changed">
				<label><input type="checkbox" id="deltamove-changed-only" checked> <?php esc_html_e( 'Send only files that changed', 'deltamove-migration-backup-pushpull' ); ?></label>
				<span class="description"><?php esc_html_e( 'Files that are already the same on both sites are left out, so a second push or pull is much faster. The database is always sent in full.', 'deltamove-migration-backup-pushpull' ); ?></span>
			</p>
			<p class="deltamove-changed">
				<label><input type="checkbox" id="deltamove-remote-media"> <?php esc_html_e( 'Show missing media from the other site', 'deltamove-migration-backup-pushpull' ); ?></label>
				<span class="description"><?php esc_html_e( 'When you pull without Media, uploads are not copied. Instead this site shows them from the other site, so images still appear and nothing is downloaded. The browsers of your visitors then load those images from the other site.', 'deltamove-migration-backup-pushpull' ); ?></span>
			</p>
			<p class="description"><?php esc_html_e( 'Push replaces the other site with this one. Pull replaces this site with the other one. Each site keeps its own address, connection keys survive the transfer, and the replaced site can be put back with Undo for a day.', 'deltamove-migration-backup-pushpull' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Proof that a temporary download link was made here. Changing the
	 * connection key makes every link stop working.
	 *
	 * @param string $name    Backup file name.
	 * @param int    $expires Unix time the link stops working.
	 * @return string
	 */
	private static function link_token( $name, $expires ) {
		return hash_hmac( 'sha256', 'download|' . $name . '|' . (int) $expires, DeltaMove_Connection::secret() );
	}

	/**
	 * A download link that works without logging in, for a short time.
	 *
	 * @param string $name Backup file name.
	 * @return array url, expires.
	 */
	public static function download_link( $name ) {
		/**
		 * Filters how long a copied download link works, in seconds.
		 *
		 * @param int $seconds Default one hour.
		 */
		$expires = time() + max( 60, (int) apply_filters( 'deltamove_download_link_lifetime', HOUR_IN_SECONDS ) );
		return array(
			'url'     => add_query_arg(
				array(
					'deltamove_expires' => $expires,
					'deltamove_token'   => self::link_token( $name, $expires ),
				),
				rest_url( 'deltamove/v1/file/' . rawurlencode( $name ) )
			),
			'expires' => $expires,
		);
	}

	/**
	 * Stream a backup, with Range support so browsers can resume downloads.
	 */
	public static function download() {
		$name = isset( $_GET['name'] ) ? sanitize_file_name( wp_unslash( $_GET['name'] ) ) : '';
		if ( isset( $_GET['deltamove_token'] ) ) {
			// A temporary link made on the DeltaMove screen, for download managers
			// and other tools that have no login cookie. The token is the proof.
			$expires = isset( $_GET['deltamove_expires'] ) ? (int) $_GET['deltamove_expires'] : 0;
			$token   = sanitize_text_field( wp_unslash( $_GET['deltamove_token'] ) );
			if ( ! self::link_valid( $name, $expires, $token ) ) {
				wp_die( esc_html__( 'This download link has expired. Make a new one on the DeltaMove screen.', 'deltamove-migration-backup-pushpull' ), 403 );
			}
		} else {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to download backups.', 'deltamove-migration-backup-pushpull' ), 403 );
			}
			check_admin_referer( 'deltamove_download' );
		}
		self::stream_backup( $name );
	}

	/**
	 * Check a temporary link made by download_link().
	 *
	 * @param string $name    Backup file name.
	 * @param int    $expires Expiry the link carries.
	 * @param string $token   Token the link carries.
	 * @return bool
	 */
	public static function link_valid( $name, $expires, $token ) {
		return (int) $expires >= time() && hash_equals( self::link_token( $name, $expires ), (string) $token );
	}

	/**
	 * Send a backup file, honouring Range requests. Ends the request.
	 *
	 * @param string $name Backup file name.
	 */
	public static function stream_backup( $name ) {
		try {
			$path = DeltaMove_Storage::backup_path( $name );
		} catch ( DeltaMove_Exception $e ) {
			wp_die( esc_html( $e->text() ), 400 );
		}
		if ( ! is_file( $path ) ) {
			wp_die( esc_html__( 'Backup not found.', 'deltamove-migration-backup-pushpull' ), 404 );
		}

		$size  = filesize( $path );
		$start = 0;
		$end   = $size - 1;
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/bytes=(\d*)-(\d*)/', $range, $m ) ) {
			if ( '' !== $m[1] ) {
				$start = (int) $m[1];
				$end   = '' !== $m[2] ? min( (int) $m[2], $size - 1 ) : $size - 1;
			} elseif ( '' !== $m[2] ) {
				$start = max( 0, $size - (int) $m[2] );
			}
			if ( $start > $end || $start >= $size ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			status_header( 206 );
			header( "Content-Range: bytes $start-$end/$size" );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		// A multi-GB download can outlast max_execution_time on slow connections
		// and on Windows, where waiting on the network counts toward the limit.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Streaming a large backup file.
		}
		// Compression would make Content-Length wrong, and a browser would then
		// accept a cut-off file as finished.
		if ( function_exists( 'ini_set' ) ) {
			@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.IniSet.Risky,Squiz.PHP.DiscouragedFunctions.Discouraged -- Must not compress a binary stream; hosts may forbid it.
		}
		nocache_headers();
		header( 'Content-Encoding: identity' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		header( 'Accept-Ranges: bytes' );
		header( 'X-Accel-Buffering: no' );
		DeltaMove_Storage::stream( $path, $start, $end - $start + 1 );
		exit;
	}
}
