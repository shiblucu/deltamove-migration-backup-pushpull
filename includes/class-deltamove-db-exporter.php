<?php
/**
 * Dumps the site's tables to a SQL file in resumable batches.
 *
 * Every statement is written on a single line ending in ";\n" (the escaping
 * turns embedded newlines into \n), so the importer can replay the dump one
 * line at a time and resume from any byte offset.
 *
 * Backups are read and written in pieces with plain PHP file functions:
 * WP_Filesystem has no seek/append/stream operations and would need whole
 * multi-GB files in memory.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

class DeltaMove_DB_Exporter {

	const BATCH_ROWS    = 1000;
	const BATCH_BYTES   = 8388608;
	const MAX_STATEMENT = 524288;

	/**
	 * Initial state for a dump of $tables into $sql_file.
	 */
	public static function init( $sql_file, array $tables ) {
		return array(
			'sql_file' => $sql_file,
			'tables'   => array_values( $tables ),
			'ti'       => 0,
			'schema'   => false,
			'cursor'   => null,
			'offset'   => 0,
			'written'  => 0,
			'rows'     => 0,
		);
	}

	/**
	 * Export until done or $deadline (unix time). Returns true when finished.
	 */
	public static function run( array &$state, $deadline ) {
		DeltaMove_DB::session_setup();
		$fh = @fopen( $state['sql_file'], 'c+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
		if ( ! $fh ) {
			throw new DeltaMove_Exception( esc_html__( 'Could not write the database export file.', 'deltamove-migration-backup-pushpull' ) );
		}
		ftruncate( $fh, $state['written'] );
		fseek( $fh, 0, SEEK_END );

		$meta  = null;
		$count = count( $state['tables'] );
		while ( $state['ti'] < $count && microtime( true ) < $deadline ) {
			$table = $state['tables'][ $state['ti'] ];
			if ( null === $meta || $meta['table'] !== $table ) {
				$meta = self::table_meta( $table );
			}

			if ( ! $state['schema'] ) {
				$create = DeltaMove_DB::rows( 'SHOW CREATE TABLE ' . DeltaMove_DB::ident( $table ), ARRAY_N );
				$create = str_replace( array( "\r\n", "\n", "\r" ), ' ', $create[0][1] );
				self::write( $fh, 'DROP TABLE IF EXISTS ' . DeltaMove_DB::ident( $table ) . ";\n" );
				self::write( $fh, $create . ";\n" );
				$state['schema'] = true;
			}

			$written = self::export_batch( $fh, $meta, $state );
			if ( ! $written ) {
				++$state['ti'];
				$state['schema']  = false;
				$state['cursor']  = null;
				$state['offset']  = 0;
				$state['written'] = self::tell( $fh );
				continue;
			}
			$state['rows']   += $written;
			$state['written'] = self::tell( $fh );
		}
		fclose( $fh );
		return $state['ti'] >= count( $state['tables'] );
	}

	private static function table_meta( $table ) {
		$columns = DeltaMove_DB::columns( $table );
		$pk      = DeltaMove_DB::primary_key( $table );
		$names   = array();
		$binary  = array();
		$bits    = array();
		$select  = array();
		$large   = array();
		foreach ( $columns as $col ) {
			// Generated columns are computed by the server and refuse values.
			if ( preg_match( '/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', $col['Extra'] ) ) {
				continue;
			}
			$is_bit  = (bool) preg_match( '/^bit\b/i', $col['Type'] );
			$names[] = $col['Field'];
			$bits[]  = $is_bit;
			// BIT values arrive as text digits, so read them as numbers.
			$select[] = $is_bit ? DeltaMove_DB::ident( $col['Field'] ) . '+0 AS ' . DeltaMove_DB::ident( $col['Field'] ) : DeltaMove_DB::ident( $col['Field'] );
			$binary[] = ! $is_bit && DeltaMove_DB::is_binary_type( $col['Type'] );
			// Columns that can hold more than a few KB per row.
			if ( preg_match( '/^(tinytext|text|mediumtext|longtext|tinyblob|blob|mediumblob|longblob|json|varchar|varbinary)\b/i', $col['Type'] ) ) {
				$large[] = 'COALESCE(LENGTH(' . DeltaMove_DB::ident( $col['Field'] ) . '),0)';
			}
		}
		$key_index = array();
		foreach ( $pk as $c ) {
			$i = array_search( $c, $names, true );
			if ( false === $i ) {
				$key_index = array();
				break;
			}
			$key_index[] = $i;
		}
		return array(
			'table'     => $table,
			'names'     => $names,
			'binary'    => $binary,
			'bit'       => $bits,
			'select'    => implode( ',', $select ),
			'size'      => $large ? implode( '+', $large ) : '',
			'pk'        => $key_index ? $pk : array(),
			'key_index' => $key_index,
			'col_list'  => implode( ',', array_map( array( 'DeltaMove_DB', 'ident' ), $names ) ),
		);
	}

	/**
	 * Write the next batch of rows as INSERT statements. Row sizes are read
	 * first, so one batch never holds more than about 8 MB of data however
	 * large the rows are (page builder content). Tables with a primary key
	 * are read in key order from where the last batch stopped, which stays
	 * fast on large tables.
	 *
	 * @return int Rows written; 0 when the table is done.
	 */
	private static function export_batch( $fh, array $meta, array &$state ) {
		$from = ' FROM ' . DeltaMove_DB::ident( $meta['table'] );
		if ( $meta['pk'] ) {
			if ( null !== $state['cursor'] ) {
				$from .= ' WHERE ' . DeltaMove_DB::key_compare( $meta['pk'], (array) $state['cursor'], '>' );
			}
			$from .= ' ORDER BY ' . implode( ',', array_map( array( 'DeltaMove_DB', 'ident' ), $meta['pk'] ) );
			$skip  = '';
		} else {
			$skip = (int) $state['offset'] . ', ';
		}

		$limit = self::BATCH_ROWS;
		if ( '' !== $meta['size'] ) {
			$sizes = DeltaMove_DB::rows( 'SELECT ' . $meta['size'] . $from . ' LIMIT ' . $skip . self::BATCH_ROWS, ARRAY_N );
			if ( ! $sizes ) {
				return 0;
			}
			$limit = 0;
			$total = 0;
			foreach ( $sizes as $size ) {
				$total += (int) $size[0] + 64;
				if ( $limit && $total > self::BATCH_BYTES ) {
					break;
				}
				++$limit;
			}
			unset( $sizes );
		}

		$rows = DeltaMove_DB::rows( 'SELECT ' . $meta['select'] . $from . ' LIMIT ' . $skip . $limit, ARRAY_N );
		if ( ! $rows ) {
			return 0;
		}
		$prefix = 'INSERT INTO ' . DeltaMove_DB::ident( $meta['table'] ) . ' (' . $meta['col_list'] . ') VALUES ';
		$buf    = '';
		$last   = null;
		$count  = count( $rows );
		foreach ( $rows as $n => $row ) {
			$vals = array();
			foreach ( $row as $i => $v ) {
				if ( null === $v ) {
					$vals[] = 'NULL';
				} elseif ( $meta['bit'][ $i ] && ctype_digit( (string) $v ) ) {
					$vals[] = (string) $v;
				} elseif ( $meta['binary'][ $i ] ) {
					$vals[] = '' === $v ? "''" : '0x' . bin2hex( $v );
				} else {
					$vals[] = DeltaMove_DB::literal( $v );
				}
			}
			$tuple = '(' . implode( ',', $vals ) . ')';
			unset( $vals );
			if ( '' !== $buf && strlen( $buf ) + strlen( $tuple ) > self::MAX_STATEMENT ) {
				self::write( $fh, $prefix . $buf . ";\n" );
				$buf = '';
			}
			$buf .= ( '' === $buf ? '' : ',' ) . $tuple;
			$last = array();
			foreach ( $meta['key_index'] as $i ) {
				$last[] = $row[ $i ];
			}
			unset( $rows[ $n ] );
		}
		if ( '' !== $buf ) {
			self::write( $fh, $prefix . $buf . ";\n" );
		}
		if ( $meta['pk'] ) {
			$state['cursor'] = $last;
		} else {
			$state['offset'] += $count;
		}
		return $count;
	}

	private static function write( $fh, $bytes ) {
		if ( fwrite( $fh, $bytes ) !== strlen( $bytes ) ) {
			throw new DeltaMove_Exception( esc_html( DeltaMove_Storage::write_failed( __( 'Writing the database export failed.', 'deltamove-migration-backup-pushpull' ) ) ) );
		}
	}

	private static function tell( $fh ) {
		fflush( $fh );
		return ftell( $fh );
	}
}
