<?php
/**
 * Database access for exports, restores and URL replacement, through $wpdb.
 *
 * Table and column names come from the database itself and are quoted with
 * ident(); every value is escaped with esc_sql() or written as a hex literal
 * (see literal()). Statements are
 * built here rather than with $wpdb->prepare() because a restore replays
 * a database dump statement by statement, and a dump row can hold any
 * character, including "%".
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

class DeltaMove_DB {

	/**
	 * Why this site's database can't be used, or null when it can.
	 * DeltaMove copies MySQL and MariaDB databases; other engines, such as
	 * SQLite, are not supported.
	 *
	 * @return string|null
	 */
	public static function problem() {
		global $wpdb;
		$sqlite = ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || ( is_object( $wpdb ) && false !== stripos( get_class( $wpdb ), 'sqlite' ) );
		if ( $sqlite || ! is_object( $wpdb ) || empty( $wpdb->is_mysql ) ) {
			return __( 'DeltaMove works with MySQL and MariaDB databases. This site uses a different database (such as SQLite), so backups, restores, push and pull are not available here.', 'deltamove-migration-backup-pushpull' );
		}
		return null;
	}

	/**
	 * Stop when the database is not supported.
	 *
	 * @throws DeltaMove_Exception When it is not.
	 */
	private static function assert_supported() {
		$problem = self::problem();
		if ( null !== $problem ) {
			throw new DeltaMove_Exception( esc_html( $problem ) );
		}
	}

	public static function session_setup() {
		self::query( 'SET NAMES utf8mb4' );
		self::query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'" );
		self::query( 'SET SESSION foreign_key_checks = 0' );
		self::query( 'SET SESSION unique_checks = 0' );
	}

	/**
	 * Run a statement through $wpdb, throwing with the server's error on failure.
	 *
	 * @param string $sql Statement whose values were escaped with esc().
	 * @return int|bool What $wpdb->query() returned.
	 * @throws DeltaMove_Exception On a database error.
	 */
	public static function query( $sql ) {
		global $wpdb;
		self::assert_supported();
		self::before();
		$errors = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values are escaped with esc() and names quoted with ident(); see the file comment.
		$result = $wpdb->query( $sql );
		$wpdb->suppress_errors( $errors );
		self::after();
		if ( false === $result ) {
			self::fail( $sql );
		}
		return $result;
	}

	/**
	 * Rows of a query.
	 *
	 * @param string $sql    Query whose values were escaped with esc().
	 * @param string $output ARRAY_A for rows keyed by column, ARRAY_N for numeric rows.
	 * @return array[]
	 * @throws DeltaMove_Exception On a database error.
	 */
	public static function rows( $sql, $output = ARRAY_A ) {
		global $wpdb;
		self::assert_supported();
		self::before();
		$errors = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values are escaped with esc() and names quoted with ident(); see the file comment.
		$rows = $wpdb->get_results( $sql, ARRAY_N === $output ? ARRAY_N : ARRAY_A );
		$wpdb->suppress_errors( $errors );
		$failed = '' !== (string) $wpdb->last_error;
		// Don't keep a copy of the rows in $wpdb until its next query.
		$wpdb->flush();
		self::after();
		if ( $failed ) {
			self::fail( $sql );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Prepare $wpdb for one of DeltaMove's statements.
	 */
	private static function before() {
		add_filter( 'pre_get_table_charset', array( __CLASS__, 'exact_charset' ) );
	}

	/**
	 * Tidy up after one of DeltaMove's statements.
	 */
	private static function after() {
		global $wpdb;
		remove_filter( 'pre_get_table_charset', array( __CLASS__, 'exact_charset' ) );
		// With SAVEQUERIES on, $wpdb keeps every statement; a restore runs
		// thousands of large ones, which would use up the memory limit.
		if ( defined( 'SAVEQUERIES' ) && SAVEQUERIES && is_array( $wpdb->queries ) && $wpdb->queries ) {
			array_pop( $wpdb->queries );
		}
	}

	/**
	 * Filter used only while DeltaMove's own statements run: report table
	 * data as binary, so $wpdb passes it through unchanged.
	 *
	 * For any statement with non-ASCII text, $wpdb looks up the charset of
	 * each table it names (extra queries per table) and refuses the statement
	 * when its text is not valid in that charset. A restore copies rows exactly
	 * as they are stored on the source site, including the occasional
	 * invalid byte that older plugins saved, into tables it has just created
	 * with the source's own definitions. Refusing those rows would leave
	 * restores half done, so the check is skipped for these statements only.
	 *
	 * @param string|null $charset Charset found so far.
	 * @return string
	 */
	public static function exact_charset( $charset ) {
		unset( $charset );
		return 'binary';
	}

	/**
	 * Throw the database's error for a failed statement.
	 *
	 * @param string $sql Statement.
	 * @throws DeltaMove_Exception Always.
	 */
	private static function fail( $sql ) {
		global $wpdb;
		$error            = (string) $wpdb->last_error;
		$wpdb->last_query = ''; // Don't keep a large statement around for error handlers.
		if ( strlen( $sql ) > 1048576 && preg_match( '/max_allowed_packet|gone away/i', $error ) ) {
			throw new DeltaMove_Exception( esc_html( self::packet_message( strlen( $sql ) ) ) );
		}
		throw new DeltaMove_Exception( esc_html( sprintf( /* translators: 1: database error, 2: start of the query. */ __( 'Database error: %1$s (in: %2$s)', 'deltamove-migration-backup-pushpull' ), '' !== $error ? $error : __( 'unknown error', 'deltamove-migration-backup-pushpull' ), self::snippet( $sql ) ) ) );
	}

	/**
	 * Compare a row's key with values: "(a, b) > ('1', 'x')", or with "="
	 * an exact match on every key column.
	 *
	 * @param string[] $columns Key columns.
	 * @param array    $values  Values in the same order.
	 * @param string   $op      >, <= or =.
	 * @return string SQL condition.
	 */
	public static function key_compare( array $columns, array $values, $op ) {
		$cols = array_map( array( __CLASS__, 'ident' ), $columns );
		$vals = array();
		foreach ( array_values( $values ) as $v ) {
			$vals[] = self::literal( $v );
		}
		if ( '=' === $op ) {
			$parts = array();
			foreach ( $cols as $i => $c ) {
				$parts[] = "$c = {$vals[ $i ]}";
			}
			return implode( ' AND ', $parts );
		}
		if ( 1 === count( $cols ) ) {
			return "{$cols[0]} $op {$vals[0]}";
		}
		return '(' . implode( ', ', $cols ) . ") $op (" . implode( ', ', $vals ) . ')';
	}

	public static function value( $sql ) {
		$rows = self::rows( $sql, ARRAY_N );
		return isset( $rows[0][0] ) ? $rows[0][0] : null;
	}

	/**
	 * Escape a value for use inside single quotes, with esc_sql().
	 *
	 * esc_sql() swaps "%" for a placeholder that $wpdb->query() swaps back.
	 * The placeholder is removed here instead, because escaped values are also
	 * written to backup files, which are restored on other sites.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function esc( $value ) {
		global $wpdb;
		return $wpdb->remove_placeholder_escape( esc_sql( (string) $value ) );
	}

	/**
	 * A value as an SQL string literal. Text with characters outside ASCII is
	 * written as a utf8mb4 hex literal, which the server reads exactly like
	 * the quoted text and converts to the column's charset the same way.
	 * Statements then stay plain ASCII, so a row of any content, or any size,
	 * reaches the database byte for byte.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function literal( $value ) {
		$value = (string) $value;
		if ( '' !== $value && preg_match( '/[^\x00-\x7F]/', $value ) ) {
			return '_utf8mb4 0x' . bin2hex( $value );
		}
		return "'" . self::esc( $value ) . "'";
	}

	public static function ident( $name ) {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}

	public static function esc_like( $text ) {
		global $wpdb;
		return $wpdb->esc_like( $text );
	}

	/**
	 * Names of all base tables (not views) in the database.
	 *
	 * @return string[]
	 */
	public static function table_names() {
		$out = array();
		foreach ( self::rows( "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'", ARRAY_N ) as $row ) {
			$out[] = (string) $row[0];
		}
		return $out;
	}

	/**
	 * Base tables whose names start with $prefix.
	 */
	public static function tables( $prefix ) {
		$all = self::table_names();
		// Another WordPress site in the same database whose prefix starts with
		// this one (wp_ and wp_shop_) is not part of this site.
		$others = array();
		foreach ( $all as $name ) {
			if ( 0 === strpos( $name, $prefix ) && 'options' === substr( $name, -7 ) ) {
				$other = substr( $name, 0, -7 );
				if ( strlen( $other ) > strlen( $prefix ) && in_array( $other . 'posts', $all, true ) && in_array( $other . 'usermeta', $all, true ) ) {
					$others[] = $other;
				}
			}
		}
		$out = array();
		foreach ( $all as $name ) {
			if ( 0 !== strpos( $name, $prefix ) ) {
				continue;
			}
			foreach ( $others as $other ) {
				if ( 0 === strpos( $name, $other ) ) {
					continue 2;
				}
			}
			$out[] = $name;
		}
		sort( $out );
		return $out;
	}

	/**
	 * @return array[] Columns as Field/Type/Key/... from SHOW COLUMNS.
	 */
	public static function columns( $table ) {
		return self::rows( 'SHOW COLUMNS FROM ' . self::ident( $table ) );
	}

	/**
	 * Primary key column names, in key order.
	 */
	public static function primary_key( $table ) {
		$rows = self::rows( 'SHOW KEYS FROM ' . self::ident( $table ) . " WHERE Key_name = 'PRIMARY'" );
		usort(
			$rows,
			function ( $a, $b ) {
				return $a['Seq_in_index'] - $b['Seq_in_index'];
			}
		);
		return array_map(
			function ( $r ) {
				return $r['Column_name'];
			},
			$rows
		);
	}

	public static function is_integer_type( $type ) {
		return (bool) preg_match( '/^(tiny|small|medium|big)?int\b/i', $type );
	}

	public static function is_binary_type( $type ) {
		return (bool) preg_match( '/^(binary|varbinary|tinyblob|blob|mediumblob|longblob|bit)\b/i', $type );
	}

	public static function is_text_type( $type ) {
		return (bool) preg_match( '/^(char|varchar|tinytext|text|mediumtext|longtext)\b/i', $type );
	}

	/**
	 * Explain a statement the database refused for its size.
	 *
	 * @param int $needed Size of the statement in bytes.
	 * @return string
	 */
	private static function packet_message( $needed ) {
		$limit = 0;
		try {
			$limit = (int) self::value( 'SELECT @@max_allowed_packet' );
		} catch ( DeltaMove_Exception $e ) {
			unset( $e ); // The connection may be gone; the size is optional.
		}
		$need = size_format( (int) ( $needed * 1.25 ) + 1048576, 0 );
		if ( ! $limit ) {
			return sprintf(
				/* translators: 1: size of the data, 2: size to raise the limit to. */
				__( 'The database on this site refused a row of about %1$s because it is bigger than its max_allowed_packet setting. Raise max_allowed_packet to at least %2$s in the MySQL or MariaDB settings (ask your host if you cannot), then try again.', 'deltamove-migration-backup-pushpull' ),
				size_format( $needed, 1 ),
				$need
			);
		}
		return sprintf(
			/* translators: 1: size of the data, 2: the database's current limit, 3: size to raise the limit to. */
			__( 'The database on this site refused a row of about %1$s because it is bigger than its max_allowed_packet setting (%2$s). Raise max_allowed_packet to at least %3$s in the MySQL or MariaDB settings (ask your host if you cannot), then try again.', 'deltamove-migration-backup-pushpull' ),
			size_format( $needed, 1 ),
			size_format( $limit, 0 ),
			$need
		);
	}

	private static function snippet( $sql ) {
		$sql = preg_replace( '/\s+/', ' ', $sql );
		return strlen( $sql ) > 160 ? substr( $sql, 0, 160 ) . '...' : $sql;
	}
}
