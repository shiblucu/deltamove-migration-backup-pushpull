<?php
/**
 * Carries settings, backups and connections over from MoveKit, the name this
 * plugin had before version 1.0.0, so sites that ran it keep everything.
 *
 * Folders and backups are renamed with plain PHP file functions.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-time upgrade from MoveKit 0.x.
 */
class DeltaMove_Upgrade {

	/** Option holding the version whose upgrade steps have run. */
	const OPTION = 'deltamove_version';

	/** The plugin's former option, hook and folder prefix. */
	const LEGACY = 'movekit';

	/**
	 * Run the steps once per new version. Cheap on every other request.
	 * Each step only acts when it finds what it carries over.
	 */
	public static function maybe_run() {
		if ( DELTAMOVE_VERSION === get_option( self::OPTION ) ) {
			return;
		}
		update_option( self::OPTION, DELTAMOVE_VERSION, true );
		try {
			self::from_movekit();
			self::from_content_folder();
		} catch ( Throwable $e ) {
			unset( $e ); // Leftovers from older versions are harmless; never break a page load over them.
		}
	}

	/**
	 * Move MoveKit's settings, backups and connections to DeltaMove's names.
	 * Nothing happens on a site that never had MoveKit.
	 */
	public static function from_movekit() {
		global $wpdb;
		$found = false;
		foreach ( array( 'exclude', 'media_source', 'clear_caches' ) as $name ) {
			$old = get_option( self::LEGACY . '_' . $name, null );
			if ( null === $old ) {
				continue;
			}
			$found = true;
			if ( 'clear_caches' !== $name && null === get_option( 'deltamove_' . $name, null ) ) {
				update_option( 'deltamove_' . $name, $old, false );
			}
			delete_option( self::LEGACY . '_' . $name );
		}
		$folders = self::legacy_folders();
		if ( ! $found && ! $folders ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off clean-up of rows with generated names.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::LEGACY . '_nonce_' ) . '%' ) );
		wp_clear_scheduled_hook( self::LEGACY . '_tidy' );

		foreach ( $folders as $source ) {
			self::move_folder( $source, DeltaMove_Storage::dir() );
		}
		self::drop_legacy_tables();
	}

	/**
	 * DeltaMove 1.0.0 kept backups in wp-content/deltamove-backups. They now
	 * live in the uploads folder, so move them there once.
	 */
	private static function from_content_folder() {
		$source = DeltaMove_Storage::content_dir() . '/deltamove-backups';
		if ( DeltaMove_Storage::dir() !== $source && is_dir( $source ) ) {
			self::move_folder( $source, DeltaMove_Storage::dir() );
		}
	}

	/**
	 * MoveKit's backup folders that still exist.
	 *
	 * @return string[]
	 */
	private static function legacy_folders() {
		$out     = array();
		$uploads = wp_upload_dir( null, false );
		foreach ( array( DeltaMove_Storage::content_dir(), empty( $uploads['basedir'] ) ? '' : untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ) ) as $base ) {
			if ( '' !== $base && is_dir( $base . '/' . self::LEGACY . '-backups' ) ) {
				$out[] = $base . '/' . self::LEGACY . '-backups';
			}
		}
		return $out;
	}

	/**
	 * Rename an older backups folder, or move its backups and connection
	 * files into the current one when both exist. Unfinished jobs and undo points belong to
	 * the old folder's temporary tables, so they are removed, not moved.
	 *
	 * @param string $source Older folder.
	 * @param string $target Current folder.
	 */
	private static function move_folder( $source, $target ) {
		foreach ( DeltaMove_Storage::entries( $source, '/^(jobs|undo-.*)$/', true ) as $dir ) {
			DeltaMove_Storage::rrmdir( $dir );
		}
		foreach ( DeltaMove_Storage::entries( $source, '/\.part$/' ) as $part ) {
			wp_delete_file( $part );
		}
		if ( ! is_dir( $target ) && @rename( $source, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Falls back to moving file by file.
			$source = $target;
		} elseif ( ! wp_mkdir_p( $target ) ) {
			return;
		}
		$ext = '.' . DeltaMove_Storage::ARCHIVE_EXT;
		foreach ( DeltaMove_Storage::entries( $source ) as $path ) {
			$name = basename( $path );
			if ( preg_match( '/^(.+)\.' . self::LEGACY . '$/', $name, $m ) ) {
				$name = $m[1] . $ext;
			}
			$keep = in_array( $name, array( 'connection.php', 'remotes.php' ), true ) || preg_match( '/^(connection|remotes)-[a-f0-9]{32}\.json$/', $name ) || substr( $name, -strlen( $ext ) ) === $ext;
			if ( $keep && $path !== $target . '/' . $name && ! file_exists( $target . '/' . $name ) ) {
				@rename( $path, $target . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that can't be moved stays where it was.
			}
		}
		if ( $source !== $target ) {
			// Only empty now, apart from its protection files.
			$left = DeltaMove_Storage::entries( $source, '/^(?!(index\.php|\.htaccess|web\.config)$)/' );
			if ( ! $left ) {
				DeltaMove_Storage::rrmdir( $source );
			}
		}
	}

	/**
	 * Drop the temporary and kept-for-undo tables MoveKit may have left.
	 */
	private static function drop_legacy_tables() {
		if ( null !== DeltaMove_DB::problem() ) {
			return;
		}
		try {
			foreach ( DeltaMove_DB::table_names() as $name ) {
				if ( preg_match( '/^_mv[kox]/', $name ) ) {
					DeltaMove_DB::query( 'DROP TABLE IF EXISTS ' . DeltaMove_DB::ident( $name ) );
				}
			}
		} catch ( DeltaMove_Exception $e ) {
			unset( $e ); // Harmless leftovers; the next upgrade does not retry.
		}
	}
}
