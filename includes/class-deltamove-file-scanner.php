<?php
/**
 * Lists the files under wp-content that go into a backup.
 *
 * Backups are read and written in pieces with plain PHP file functions:
 * WP_Filesystem has no seek/append/stream operations and would need whole
 * multi-GB files in memory.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

class DeltaMove_File_Scanner {

	/**
	 * Paths relative to wp-content that are never backed up or overwritten.
	 */
	public static function excluded_paths() {
		$storage = self::relative( DeltaMove_Storage::dir() );
		$plugin  = self::relative( plugin_dir_path( DELTAMOVE_FILE ) );
		$paths   = array(
			'cache',
			'upgrade',
			'upgrade-temp-backup',
			'object-cache.php',
			'advanced-cache.php',
			'ai1wm-backups',
			'updraft',
			'backups-dup-lite',
			'backups-dup-pro',
			'wpvividbackups',
			'backup-db',
			// Caches and logs that are rebuilt on their own.
			'et-cache',
			'litespeed',
			'wflogs',
			'debug.log',
			// WP Engine's own nightly database dump, unreadable to PHP there.
			'mysql.sql',
		);
		// Must-use plugins that hosts install and manage themselves.
		$mu_dir = DeltaMove_Storage::mu_plugins_dir();
		$mu_rel = self::relative( $mu_dir );
		if ( null !== $mu_rel ) {
			$host_mu = array(
				'wpengine-common',
				'wpe-wp-sign-on-plugin',
				'wpe-wp-sign-on-plugin.php',
				'wpengine-security-auditor.php',
				'wpe-cache-plugin',
				'wpe-cache-plugin.php',
				'force-strong-passwords',
				'slt-force-strong-passwords.php',
				'kinsta-mu-plugins',
				'kinsta-mu-plugins.php',
				'gd-system-plugin',
				'gd-system-plugin.php',
				'endurance-page-cache.php',
				'endurance-browser-cache.php',
			);
			// WP Engine's loader has a generic name, so check that it is theirs.
			$loader = $mu_dir . '/mu-plugin.php';
			if ( is_readable( $loader ) && false !== strpos( (string) DeltaMove_Storage::read_file( $loader ), 'wpengine' ) ) {
				$host_mu[] = 'mu-plugin.php';
			}
			foreach ( $host_mu as $name ) {
				$paths[] = $mu_rel . '/' . $name;
			}
		}
		if ( null !== $storage ) {
			$paths[] = $storage;
		}
		// The folder's name before 1.0.2, in case it could not be renamed.
		$legacy = self::relative( DeltaMove_Storage::legacy_dir() );
		if ( null !== $legacy ) {
			$paths[] = $legacy;
		}
		if ( null !== $plugin ) {
			$paths[] = $plugin;
		}
		return array_values( array_unique( apply_filters( 'deltamove_excluded_paths', $paths ) ) );
	}

	/**
	 * Names skipped wherever they appear: version control, build tools and
	 * operating system junk.
	 */
	const SKIPPED_NAMES = array( '.git', '.svn', '.hg', 'node_modules', '.DS_Store', 'Thumbs.db', 'desktop.ini' );

	public static function is_excluded( $rel, array $excluded ) {
		foreach ( $excluded as $ex ) {
			if ( $rel === $ex || 0 === strpos( $rel, $ex . '/' ) ) {
				return true;
			}
		}
		return in_array( basename( $rel ), self::SKIPPED_NAMES, true );
	}

	/**
	 * Clean up exclusion patterns typed by a person: one per line or comma.
	 *
	 * @param string|string[]|null $patterns Patterns.
	 * @return string[]
	 */
	public static function sanitize_patterns( $patterns ) {
		if ( is_string( $patterns ) ) {
			$patterns = preg_split( '/[\r\n,]+/', $patterns );
		}
		$out = array();
		foreach ( (array) $patterns as $p ) {
			$p = trim( str_replace( '\\', '/', (string) $p ) );
			$p = trim( preg_replace( '#/+#', '/', $p ), '/' );
			if ( '' !== $p && false === strpos( $p, '..' ) && strlen( $p ) <= 200 ) {
				$out[] = sanitize_text_field( $p );
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 100 );
	}

	/**
	 * Patterns saved on the DeltaMove screen.
	 *
	 * @return string[]
	 */
	public static function saved_patterns() {
		return self::sanitize_patterns( get_option( 'deltamove_exclude', array() ) );
	}

	/**
	 * Whether a path matches one of the patterns. A pattern without a slash
	 * matches a file or folder name anywhere (node_modules, *.zip); one with
	 * a slash matches from wp-content (uploads/2019, plugins/x/cache).
	 *
	 * @param string   $rel      Path relative to wp-content.
	 * @param string[] $patterns Patterns.
	 */
	public static function matches( $rel, array $patterns ) {
		$name = basename( $rel );
		foreach ( $patterns as $p ) {
			if ( false === strpos( $p, '/' ) ? fnmatch( $p, $name ) : ( fnmatch( $p, $rel ) || 0 === strpos( $rel, $p . '/' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Bytes in one file fingerprint. */
	const FINGERPRINT = 8;

	/** Most files a fingerprint list may describe. */
	const MAX_FINGERPRINTS = 300000;

	/**
	 * Short fingerprint of a file's path, size and modification time. A file
	 * DeltaMove copied keeps its time, so a match means it is unchanged.
	 *
	 * @param string $rel   Path relative to wp-content.
	 * @param int    $size  Bytes.
	 * @param int    $mtime Modification time.
	 * @return string Binary.
	 */
	public static function fingerprint( $rel, $size, $mtime ) {
		return substr( md5( $rel . "\t" . (int) $size . "\t" . (int) $mtime, true ), 0, self::FINGERPRINT );
	}

	/**
	 * Sorted fingerprints of the files this site has, so the site sending a
	 * push or pull can leave out the ones that are already here.
	 *
	 * @param string[] $parts    Parts to include.
	 * @param string[] $patterns Exclusion patterns.
	 * @return string Binary; empty when there are too many files to compare, or
	 *                listing them takes longer than one request should.
	 * @throws DeltaMove_Exception When the list can't be written.
	 */
	public static function fingerprints( array $parts, array $patterns ) {
		DeltaMove_Storage::ensure();
		wp_raise_memory_limit( 'admin' );
		$list = DeltaMove_Storage::dir() . '/fingerprints-' . bin2hex( random_bytes( 8 ) ) . '.part';
		$out  = array();
		try {
			// Comparing is optional: a slow disk must not hold up the transfer.
			$scan = self::scan( $list, $parts, $patterns, '', microtime( true ) + DeltaMove_Job::default_budget() );
			if ( null === $scan || $scan['files'] > self::MAX_FINGERPRINTS ) {
				return '';
			}
			$fh = fopen( $list, 'rb' );
			while ( $fh && false !== ( $line = fgets( $fh ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard fgets loop.
				$f = explode( "\t", rtrim( $line, "\n" ) );
				if ( 5 === count( $f ) && 'F' === $f[4] ) {
					$out[] = self::fingerprint( $f[0], $f[1], $f[2] );
				}
			}
			if ( $fh ) {
				fclose( $fh );
			}
		} finally {
			wp_delete_file( $list );
		}
		sort( $out, SORT_STRING );
		return implode( '', array_unique( $out ) );
	}

	/**
	 * Whether a fingerprint is in a sorted list from fingerprints().
	 *
	 * @param string $known       Sorted fingerprints.
	 * @param string $fingerprint Fingerprint to look for.
	 */
	public static function is_known( $known, $fingerprint ) {
		$lo = 0;
		$hi = intdiv( strlen( $known ), self::FINGERPRINT ) - 1;
		while ( $lo <= $hi ) {
			$mid = ( $lo + $hi ) >> 1;
			$cmp = strcmp( substr( $known, $mid * self::FINGERPRINT, self::FINGERPRINT ), $fingerprint );
			if ( 0 === $cmp ) {
				return true;
			}
			if ( $cmp < 0 ) {
				$lo = $mid + 1;
			} else {
				$hi = $mid - 1;
			}
		}
		return false;
	}

	/**
	 * Write the whole file list to $list_file in one go.
	 *
	 * @param string     $list_file Where to write the list.
	 * @param string[]   $parts     Parts to include (see DeltaMove_Parts).
	 * @param string[]   $patterns  Exclusion patterns (see matches()).
	 * @param string     $known     Fingerprints of files the receiving site already has; they are left out.
	 * @param float|null $deadline  Unix time to give up at, or null for no limit.
	 * @return array|null Totals (see start()), or null when the deadline passed first.
	 */
	public static function scan( $list_file, array $parts = DeltaMove_Parts::ALL, array $patterns = array(), $known = '', $deadline = null ) {
		$cursor = self::start( $parts, $patterns );
		return self::step( $cursor, $list_file, $known, $deadline ) ? $cursor : null;
	}

	/**
	 * Begin a scan that can be continued over several requests with step().
	 *
	 * @param string[] $parts    Parts to include (see DeltaMove_Parts).
	 * @param string[] $patterns Exclusion patterns (see matches()).
	 * @return array Cursor: where the scan is, and the totals so far (files,
	 *               bytes, skipped, links, unchanged, unchanged_bytes).
	 */
	public static function start( array $parts = DeltaMove_Parts::ALL, array $patterns = array() ) {
		$excluded = self::excluded_paths();
		$roots    = in_array( 'other', $parts, true ) ? array( '' ) : array();
		foreach ( DeltaMove_Parts::folders() as $part => $rel ) {
			if ( null === $rel ) {
				continue;
			}
			if ( ! in_array( $part, $parts, true ) ) {
				$excluded[] = $rel;
			} elseif ( ! $roots || '' !== $roots[0] ) {
				$roots[] = $rel;
			}
		}
		return array(
			'excluded'        => $excluded,
			'patterns'        => array_values( $patterns ),
			'roots'           => $roots,
			'stack'           => array(),
			'targets'         => array(),
			'written'         => 0,
			'files'           => 0,
			'bytes'           => 0,
			'skipped'         => array(),
			'links'           => array(),
			'unchanged'       => 0,
			'unchanged_bytes' => 0,
		);
	}

	/**
	 * Continue a scan: append "path\tsize\tmtime\tperms\ttype" lines to
	 * $list_file until every folder is listed or the deadline passes. Folders
	 * are walked in name order, depth first, so the list is the same however
	 * many requests it takes.
	 *
	 * @param array      $cursor    Cursor from start(); updated in place.
	 * @param string     $list_file Where to write the list.
	 * @param string     $known     Fingerprints of files the receiving site already has; they are left out.
	 * @param float|null $deadline  Unix time to stop at, or null for no limit.
	 * @return bool True when the scan is complete.
	 * @throws DeltaMove_Exception When the list can't be written.
	 */
	public static function step( array &$cursor, $list_file, $known = '', $deadline = null ) {
		$root = DeltaMove_Storage::content_dir();
		$out  = @fopen( $list_file, 'c+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
		if ( ! $out ) {
			throw new DeltaMove_Exception( esc_html__( 'Could not write the file list.', 'deltamove-migration-backup-pushpull' ) );
		}
		// Drop anything written after the last saved position by a request that died.
		ftruncate( $out, $cursor['written'] );
		fseek( $out, 0, SEEK_END );

		$known = (string) $known;
		$lists = array(); // Folder listings of the open folders, by depth.
		$tick  = 0;
		$done  = false;
		while ( true ) {
			$depth = count( $cursor['stack'] );
			if ( 0 === $depth ) {
				if ( ! $cursor['roots'] ) {
					$done = true;
					break;
				}
				$rel = array_shift( $cursor['roots'] );
				if ( ( '' === $rel || is_dir( $root . '/' . $rel ) ) && self::enter( $root, $rel, $cursor ) ) {
					$cursor['stack'][] = array( $rel, 0, 0 );
				}
				continue;
			}
			list( $rel_dir, $i, $kept ) = $cursor['stack'][ $depth - 1 ];
			if ( ! isset( $lists[ $depth ] ) ) {
				$lists[ $depth ] = self::listing( '' === $rel_dir ? $root : $root . '/' . $rel_dir );
				if ( null === $lists[ $depth ] ) {
					self::remember( $cursor['skipped'], $rel_dir );
					array_pop( $cursor['stack'] );
					unset( $lists[ $depth ] );
					continue;
				}
			}
			$entries = $lists[ $depth ];
			$count   = count( $entries );
			$child   = null;
			$timeout = false;
			for ( ; $i < $count; $i++ ) {
				++$tick;
				if ( null !== $deadline && 0 === $tick % 100 && microtime( true ) >= $deadline ) {
					$timeout = true;
					break;
				}
				$name = $entries[ $i ];
				$rel  = '' === $rel_dir ? $name : $rel_dir . '/' . $name;
				$path = $root . '/' . $rel;
				if ( self::is_excluded( $rel, $cursor['excluded'] ) || ( $cursor['patterns'] && self::matches( $rel, $cursor['patterns'] ) ) ) {
					continue;
				}
				if ( false !== strpbrk( $rel, "\t\n\r" ) ) {
					self::remember( $cursor['skipped'], $rel );
					continue;
				}
				if ( is_dir( $path ) ) {
					++$kept;
					$child = $rel;
					++$i;
					break;
				}
				if ( ! is_file( $path ) || ! is_readable( $path ) ) {
					self::remember( $cursor['skipped'], $rel );
					continue;
				}
				++$kept;
				$size  = filesize( $path );
				$mtime = filemtime( $path );
				if ( '' !== $known && self::is_known( $known, self::fingerprint( $rel, $size, $mtime ) ) ) {
					++$cursor['unchanged'];
					$cursor['unchanged_bytes'] += $size;
					continue;
				}
				self::write( $out, $rel . "\t" . $size . "\t" . $mtime . "\t" . ( fileperms( $path ) & 0777 ) . "\tF\n" );
				++$cursor['files'];
				$cursor['bytes'] += $size;
			}
			$cursor['stack'][ $depth - 1 ] = array( $rel_dir, $i, $kept );
			if ( $timeout ) {
				break;
			}
			if ( null !== $child ) {
				if ( self::enter( $root, $child, $cursor ) ) {
					if ( is_link( $root . '/' . $child ) ) {
						// Common for a theme or plugin being developed elsewhere.
						// Its contents are backed up as a normal folder.
						self::remember( $cursor['links'], $child );
					}
					$cursor['stack'][] = array( $child, 0, 0 );
				}
				continue;
			}
			if ( 0 === $kept && '' !== $rel_dir ) {
				self::write( $out, $rel_dir . "\t0\t0\t" . 0755 . "\tD\n" );
			}
			array_pop( $cursor['stack'] );
			unset( $lists[ $depth ] );
		}
		fflush( $out );
		$cursor['written'] = ftell( $out );
		fclose( $out );
		if ( $done ) {
			unset( $cursor['excluded'], $cursor['patterns'], $cursor['roots'], $cursor['stack'], $cursor['targets'], $cursor['written'] );
		}
		return $done;
	}

	/**
	 * Names in a folder, sorted, or null when it can't be read.
	 *
	 * @param string $abs Folder.
	 * @return string[]|null
	 */
	private static function listing( $abs ) {
		$dh = @opendir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
		if ( ! $dh ) {
			return null;
		}
		$entries = array();
		while ( false !== ( $name = readdir( $dh ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard readdir loop.
			if ( '.' !== $name && '..' !== $name ) {
				$entries[] = $name;
			}
		}
		closedir( $dh );
		sort( $entries, SORT_STRING );
		return $entries;
	}

	/**
	 * Whether to walk into a folder. A symlinked folder is refused when it
	 * leads back to a folder above it (a loop), to a folder inside wp-content
	 * (already listed under its own name), or to one already followed.
	 *
	 * @param string $root   wp-content.
	 * @param string $rel    Folder, relative to wp-content.
	 * @param array  $cursor Scan cursor; remembers the link targets followed.
	 * @return bool
	 */
	private static function enter( $root, $rel, array &$cursor ) {
		if ( '' === $rel || ! is_link( $root . '/' . $rel ) ) {
			return true;
		}
		$real = realpath( $root . '/' . $rel );
		if ( false === $real ) {
			return true; // Unreadable; reported when it is listed.
		}
		$real   = rtrim( str_replace( '\\', '/', $real ), '/' ) . '/';
		$home   = realpath( $root );
		$parent = realpath( dirname( $root . '/' . $rel ) );
		foreach ( array( $home, $parent ) as $i => $other ) {
			if ( false === $other ) {
				continue;
			}
			$other = rtrim( str_replace( '\\', '/', $other ), '/' ) . '/';
			// Inside wp-content, or a folder that contains the link itself.
			if ( ( 0 === $i && 0 === strpos( $real, $other ) ) || 0 === strpos( $other, $real ) ) {
				return false;
			}
		}
		if ( isset( $cursor['targets'][ $real ] ) ) {
			return false;
		}
		$cursor['targets'][ $real ] = 1;
		return true;
	}

	/**
	 * Add a path to a list shown in the log, which is kept short.
	 *
	 * @param string[] $paths List.
	 * @param string   $path  Path to add.
	 */
	private static function remember( array &$paths, $path ) {
		if ( count( $paths ) < 200 ) {
			$paths[] = $path;
		}
	}

	/**
	 * Write a line of the file list.
	 *
	 * @param resource $out  File list.
	 * @param string   $line Line.
	 * @throws DeltaMove_Exception When the disk is full.
	 */
	private static function write( $out, $line ) {
		if ( fwrite( $out, $line ) !== strlen( $line ) ) {
			throw new DeltaMove_Exception( esc_html( DeltaMove_Storage::write_failed( __( 'Could not write the file list.', 'deltamove-migration-backup-pushpull' ) ) ) );
		}
	}

	/**
	 * Path relative to wp-content, or null when outside it.
	 */
	public static function relative( $path ) {
		$root = DeltaMove_Storage::content_dir() . '/';
		$path = untrailingslashit( wp_normalize_path( (string) $path ) );
		return 0 === strpos( $path . '/', $root ) ? substr( $path, strlen( $root ) ) : null;
	}
}
