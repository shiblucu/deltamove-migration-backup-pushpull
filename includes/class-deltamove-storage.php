<?php
/**
 * Locations of backups and job working folders, and their protection.
 *
 * Job state lives on disk rather than in the database, because a restore
 * replaces the database while the job is still running.
 *
 * Backups are streamed in pieces of a few MB with plain PHP file functions:
 * WP_Filesystem has no append/seek/stream operations and would have to hold
 * whole multi-GB files in memory.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storage paths and file helpers.
 */
class DeltaMove_Storage {

	const ARCHIVE_EXT = 'deltamove';

	/** Extension of backups made before the plugin was renamed (MoveKit 0.x). */
	const LEGACY_EXT = 'movekit';

	/** Name of DeltaMove's folder in uploads: the plugin's slug. */
	const FOLDER = 'deltamove-migration-backup-pushpull';

	/** The folder's name in uploads before version 1.0.2. */
	const LEGACY_FOLDER = 'deltamove-backups';

	/**
	 * Folder holding backups.
	 */
	public static function dir() {
		static $default = null;
		if ( null === $default ) {
			$uploads = wp_upload_dir( null, false );
			$default = untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . '/' . self::FOLDER;
		}
		/**
		 * Filters the folder where backups are stored.
		 *
		 * @param string $dir Absolute path.
		 */
		$dir = apply_filters( 'deltamove_storage_dir', $default );
		return rtrim( str_replace( '\\', '/', $dir ), '/' );
	}

	/**
	 * Where versions before 1.0.2 kept their folder in uploads.
	 *
	 * @return string
	 */
	public static function legacy_dir() {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . '/' . self::LEGACY_FOLDER;
	}

	/**
	 * The wp-content folder, the root of every backup, with forward slashes
	 * and no trailing slash.
	 *
	 * A full-site backup has to start from the content folder itself, and
	 * WordPress has no function that returns its path, so this is the one
	 * place that reads the WP_CONTENT_DIR constant, by name through
	 * constant() because it is always defined by WordPress core. Plugins,
	 * themes, uploads and must-use plugins are located with their own
	 * functions and constants.
	 *
	 * @return string
	 */
	public static function content_dir() {
		return untrailingslashit( wp_normalize_path( constant( 'WP_CONTENT_DIR' ) ) );
	}

	/**
	 * The folder plugins are installed in: the one holding DeltaMove.
	 *
	 * @return string
	 */
	public static function plugins_dir() {
		return untrailingslashit( wp_normalize_path( dirname( plugin_dir_path( DELTAMOVE_FILE ) ) ) );
	}

	/**
	 * The must-use plugins folder.
	 *
	 * @return string
	 */
	public static function mu_plugins_dir() {
		return untrailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
	}

	/**
	 * Folder holding job working folders.
	 */
	public static function jobs_dir() {
		return self::dir() . '/jobs';
	}

	/**
	 * Create the storage folders and block direct web access to them.
	 *
	 * @throws DeltaMove_Exception When a folder cannot be created.
	 */
	public static function ensure() {
		foreach ( array( self::dir(), self::jobs_dir() ) as $dir ) {
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				/* translators: %s: folder path. */
				throw new DeltaMove_Exception( esc_html( sprintf( __( 'Could not create folder %s. Check that the uploads folder is writable.', 'deltamove-migration-backup-pushpull' ), $dir ) ) );
			}
			self::protect( $dir );
		}
	}

	/**
	 * Add files that stop web servers from serving the folder's contents.
	 *
	 * @param string $dir Folder.
	 */
	private static function protect( $dir ) {
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				// Some hosts refuse new .php or dot files here; the random file names still protect the backups.
				@file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Optional extra protection.
			}
		}
	}

	/**
	 * Backups in the storage folder, newest first.
	 *
	 * @return array[] Each with name, path, size, mtime.
	 */
	public static function list_backups() {
		$out = array();
		foreach ( self::entries( self::dir(), '/\\.' . self::ARCHIVE_EXT . '$/' ) as $path ) {
			$out[] = array(
				'name'  => basename( $path ),
				'path'  => $path,
				'size'  => filesize( $path ),
				'mtime' => filemtime( $path ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['mtime'] - $a['mtime'];
			}
		);
		return $out;
	}

	/**
	 * Resolve a backup name to a path inside the storage folder, refusing anything else.
	 *
	 * @param string $name File name.
	 * @throws DeltaMove_Exception When the name is not a valid backup name.
	 */
	public static function backup_path( $name ) {
		$name = basename( (string) $name );
		if ( ! preg_match( '/^[A-Za-z0-9._-]+\.' . self::ARCHIVE_EXT . '$/', $name ) ) {
			throw new DeltaMove_Exception( esc_html__( 'Invalid backup name.', 'deltamove-migration-backup-pushpull' ) );
		}
		return self::dir() . '/' . $name;
	}

	/**
	 * Make a backup readable only by the account PHP runs as, so other accounts
	 * on a shared server can't read the database inside it. Best effort: some
	 * hosts ignore it.
	 *
	 * @param string $path File.
	 */
	public static function make_private( $path ) {
		self::chmod( $path, 0600 );
	}

	/**
	 * Read a whole local file (job state, small data files) through
	 * WordPress's direct file system class. Never used for URLs: remote
	 * content goes through the WordPress HTTP API.
	 *
	 * @param string $path Local file.
	 * @return string|false Contents, or false when it can't be read.
	 */
	public static function read_file( $path ) {
		static $fs = null;
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		if ( null === $fs ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$fs = new WP_Filesystem_Direct( null );
		}
		return $fs->get_contents( $path );
	}

	/**
	 * Whether a PHP function can be called. Hosts disable some of them, and
	 * calling a disabled function is a fatal error since PHP 8.
	 *
	 * @param string $name Function name.
	 */
	public static function can( $name ) {
		static $known = array();
		if ( ! isset( $known[ $name ] ) ) {
			$known[ $name ] = function_exists( $name );
		}
		return $known[ $name ];
	}

	/**
	 * Change a file's permissions when the host allows it.
	 *
	 * @param string $path File.
	 * @param int    $mode Permissions.
	 */
	public static function chmod( $path, $mode ) {
		if ( self::can( 'chmod' ) ) {
			@chmod( $path, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort; some hosts ignore it.
		}
	}

	/**
	 * Set a file's modification time when the host allows it.
	 *
	 * @param string $path  File.
	 * @param int    $mtime Unix time.
	 */
	public static function touch( $path, $mtime ) {
		if ( $mtime > 0 && self::can( 'touch' ) ) {
			@touch( $path, $mtime ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Keeping the date is optional.
		}
	}

	/**
	 * Wait, on hosts that allow it.
	 *
	 * @param int $seconds Seconds.
	 */
	public static function pause( $seconds ) {
		if ( $seconds < 1 ) {
			return;
		}
		if ( self::can( 'sleep' ) ) {
			sleep( $seconds );
		} elseif ( self::can( 'usleep' ) ) {
			usleep( $seconds * 1000000 );
		}
	}

	/**
	 * Full paths of the entries of a folder whose names match, sorted by name.
	 * Used instead of glob(), which some hosts disable.
	 *
	 * @param string      $dir       Folder.
	 * @param string|null $pattern   Regular expression for the name, or null for every entry.
	 * @param bool        $dirs_only Only folders.
	 * @return string[]
	 */
	public static function entries( $dir, $pattern = null, $dirs_only = false ) {
		$names = is_dir( $dir ) ? @scandir( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unreadable folder has no entries.
		$out   = array();
		foreach ( (array) $names as $name ) {
			if ( ! is_string( $name ) || '.' === $name || '..' === $name || ( null !== $pattern && ! preg_match( $pattern, $name ) ) ) {
				continue;
			}
			if ( $dirs_only && ! is_dir( $dir . '/' . $name ) ) {
				continue;
			}
			$out[] = $dir . '/' . $name;
		}
		return $out;
	}

	/**
	 * Largest piece of a backup this request can hold in memory: PHP keeps
	 * several copies of a piece while sending or receiving it.
	 *
	 * @param int $max Upper limit in bytes.
	 * @return int At least 256 KB.
	 */
	public static function memory_chunk( $max ) {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 ) {
			$free = $limit - memory_get_usage( true );
			$max  = min( $max, (int) floor( $free / 6 ) );
		}
		return (int) max( 262144, $max );
	}

	/**
	 * What this server lacks to run DeltaMove, if anything.
	 *
	 * @return string|null
	 */
	public static function requirement_problem() {
		if ( PHP_INT_SIZE < 8 ) {
			return __( 'DeltaMove needs 64-bit PHP, and this server runs 32-bit PHP. Ask your host to switch to 64-bit PHP.', 'deltamove-migration-backup-pushpull' );
		}
		return DeltaMove_DB::problem();
	}

	/**
	 * A file name that is hard to guess, since nginx ignores .htaccess.
	 */
	public static function new_backup_name() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$slug = sanitize_file_name( $host ? $host : 'site' );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );
		if ( $port ) {
			$slug .= '-' . $port;
		}
		return sprintf( '%s-%s-%s.%s', $slug, gmdate( 'Ymd-His' ), strtolower( wp_generate_password( 16, false ) ), self::ARCHIVE_EXT );
	}

	/**
	 * Move a finished upload into the backups folder under a free name.
	 *
	 * @param string $part Uploaded file.
	 * @param string $name Original file name.
	 * @return string Stored file name.
	 * @throws DeltaMove_Exception When the file cannot be moved.
	 */
	public static function store_upload( $part, $name ) {
		$base = preg_replace( '/[^A-Za-z0-9._-]/', '-', preg_replace( '/\.(' . self::ARCHIVE_EXT . '|' . self::LEGACY_EXT . ')$/i', '', basename( (string) $name ) ) );
		$base = substr( ltrim( $base, '.' ), 0, 120 );
		// A random ending, so nobody can fetch the file by guessing its name.
		do {
			$final = ( '' === $base ? 'upload' : $base ) . '-' . strtolower( wp_generate_password( 16, false ) ) . '.' . self::ARCHIVE_EXT;
		} while ( file_exists( self::dir() . '/' . $final ) );
		if ( ! rename( $part, self::dir() . '/' . $final ) ) {
			throw new DeltaMove_Exception( esc_html__( 'Could not save the upload.', 'deltamove-migration-backup-pushpull' ) );
		}
		self::make_private( self::dir() . '/' . $final );
		return $final;
	}

	/**
	 * Add one piece to an upload in progress, and store the backup once all
	 * pieces are in. Pieces must arrive in order; when one doesn't match,
	 * the returned offset tells the sender where to continue from.
	 *
	 * @param string $upload_id 32 hex characters chosen by the sender.
	 * @param string $name      Original file name.
	 * @param int    $total     Full file size.
	 * @param int    $offset    Where this piece starts.
	 * @param string $src       File holding this piece.
	 * @param int    $room      Free space needed, as a multiple of the file size.
	 * @return array offset, and done + name once complete.
	 * @throws DeltaMove_Exception On invalid input, write failure or a damaged backup.
	 */
	public static function receive_chunk( $upload_id, $name, $total, $offset, $src, $room = 1 ) {
		$name = sanitize_file_name( $name );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $upload_id ) || $total < 1 || $offset < 0 ) {
			throw new DeltaMove_Exception( esc_html__( 'Invalid upload.', 'deltamove-migration-backup-pushpull' ) );
		}
		if ( ! preg_match( '/\.(' . self::ARCHIVE_EXT . '|' . self::LEGACY_EXT . ')$/i', $name ) ) {
			throw new DeltaMove_Exception( esc_html__( 'Choose a .deltamove backup file.', 'deltamove-migration-backup-pushpull' ) );
		}
		self::ensure();
		$part = self::dir() . '/upload-' . $upload_id . '.part';
		clearstatcache();
		$current = is_file( $part ) ? filesize( $part ) : 0;
		if ( $offset !== $current ) {
			return array( 'offset' => $current );
		}
		$problem = 0 === $offset ? self::space_problem( $total * $room ) : null;
		if ( $problem ) {
			throw new DeltaMove_Exception( esc_html( $problem ) );
		}
		if ( ! self::append_file( $src, $part ) ) {
			throw new DeltaMove_Exception( esc_html( DeltaMove_Storage::write_failed( __( 'Could not save the upload.', 'deltamove-migration-backup-pushpull' ) ) ) );
		}
		clearstatcache();
		$current = filesize( $part );
		if ( $current < $total ) {
			return array( 'offset' => $current );
		}
		if ( $current > $total ) {
			wp_delete_file( $part );
			throw new DeltaMove_Exception( esc_html__( 'The upload got mixed up. Please try again.', 'deltamove-migration-backup-pushpull' ) );
		}
		try {
			$reader = new DeltaMove_Archive_Reader( $part );
			$reader->summary();
			$reader->close();
		} catch ( DeltaMove_Exception $e ) {
			wp_delete_file( $part );
			throw $e;
		}
		return array(
			'offset' => $current,
			'done'   => true,
			'name'   => self::store_upload( $part, $name ),
		);
	}

	/**
	 * Append one file to another.
	 *
	 * @param string $src  File to read.
	 * @param string $dest File to append to.
	 * @return bool
	 */
	public static function append_file( $src, $dest ) {
		$in  = fopen( $src, 'rb' );
		$out = fopen( $dest, 'ab' );
		$ok  = $in && $out && false !== stream_copy_to_stream( $in, $out );
		if ( $in ) {
			fclose( $in );
		}
		if ( $out ) {
			fclose( $out );
		}
		return $ok;
	}

	/**
	 * Send part of a file to the browser in 1 MB pieces.
	 *
	 * @param string $path   File.
	 * @param int    $start  First byte.
	 * @param int    $length Number of bytes.
	 */
	public static function stream( $path, $start, $length ) {
		$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
		if ( ! $fh ) {
			return;
		}
		fseek( $fh, $start );
		while ( $length > 0 && ! feof( $fh ) && ! connection_aborted() ) {
			$buf = fread( $fh, min( 1048576, $length ) );
			if ( false === $buf || '' === $buf ) {
				break;
			}
			$length -= strlen( $buf );
			echo $buf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file download.
			flush();
		}
		fclose( $fh );
	}

	/**
	 * Whether the backups folder's disk lacks room for $bytes more, with a
	 * 10% margin. Some hosts hide the free space; then nothing is said.
	 *
	 * @param int $bytes Space needed.
	 * @return string|null What to tell the user, or null when there is room.
	 */
	public static function space_problem( $bytes ) {
		$dir  = is_dir( self::dir() ) ? self::dir() : dirname( self::dir() );
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Often disabled by hosts.
		$need = (int) ( $bytes * 1.1 );
		if ( false === $free || $free >= $need ) {
			return null;
		}
		return sprintf(
			/* translators: 1: space needed, 2: space free. */
			__( 'Not enough disk space: this needs about %1$s free, but the server has %2$s. Delete old backups or ask your host for more space.', 'deltamove-migration-backup-pushpull' ),
			size_format( $need, 1 ),
			size_format( $free, 1 )
		);
	}

	/**
	 * Explain a failed write. A write fails most often because the disk is
	 * full, so say how much room is left when the host lets PHP see it, and
	 * what to do about it.
	 *
	 * @param string $what What failed, as a full sentence.
	 * @return string What to tell the user. Not escaped.
	 */
	public static function write_failed( $what ) {
		$dir  = is_dir( self::dir() ) ? self::dir() : dirname( self::dir() );
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Often disabled by hosts.
		if ( false !== $free && $free < 64 * MB_IN_BYTES ) {
			return $what . ' ' . sprintf(
				/* translators: %s: free disk space, such as 12 MB. */
				__( 'The server is out of disk space: only %s is left. Delete old backups on the DeltaMove screen, or ask your host for more space, then try again.', 'deltamove-migration-backup-pushpull' ),
				size_format( $free, 1 )
			);
		}
		if ( false !== $free ) {
			return $what . ' ' . sprintf(
				/* translators: %s: free disk space, such as 3 GB. */
				__( 'The server reports %s of free disk space, so your hosting plan\'s storage or file limit (inodes) may be used up, or the folder may not be writable. Ask your host to check, then try again.', 'deltamove-migration-backup-pushpull' ),
				size_format( $free, 1 )
			);
		}
		return $what . ' ' . __( 'The disk is probably full, or your hosting plan\'s storage limit is used up. Delete old backups on the DeltaMove screen, or ask your host for more space, then try again.', 'deltamove-migration-backup-pushpull' );
	}

	/**
	 * Remove a folder and everything in it.
	 *
	 * @param string $dir Folder.
	 */
	public static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $f ) {
			if ( $f->isDir() && ! $f->isLink() ) {
				@rmdir( $f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort clean-up.
			} else {
				wp_delete_file( $f->getPathname() );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort clean-up.
	}
}
