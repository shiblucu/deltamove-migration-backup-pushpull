<?php
/**
 * Backups are read and written in pieces with plain PHP file functions:
 * WP_Filesystem has no seek/append/stream operations and would need whole
 * multi-GB files in memory.
 * phpcs:disable WordPress.WP.AlternativeFunctions
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * Appends records to an archive. Resumable: reopening with the size recorded
 * after the last complete record discards any half-written record.
 */
class DeltaMove_Archive_Writer {

	private $fh;
	private $path;
	private $records;

	public function __construct( $path, $resume_size = null, $records = 0 ) {
		$this->path    = $path;
		$this->records = (int) $records;
		if ( null === $resume_size ) {
			$this->fh = @fopen( $path, 'wb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
			if ( ! $this->fh ) {
				throw new DeltaMove_Exception( esc_html( sprintf( /* translators: %s: detail. */ __( 'Could not create backup file %s', 'deltamove-migration-backup-pushpull' ), $path ) ) );
			}
			$this->write( DeltaMove_Archive::MAGIC );
		} else {
			$this->fh = @fopen( $path, 'c+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The result is checked below.
			if ( ! $this->fh ) {
				throw new DeltaMove_Exception( esc_html( sprintf( /* translators: %s: detail. */ __( 'Could not reopen backup file %s', 'deltamove-migration-backup-pushpull' ), $path ) ) );
			}
			ftruncate( $this->fh, $resume_size );
			fseek( $this->fh, 0, SEEK_END );
		}
	}

	public function add( $type, $path, $data, $offset = 0, $filesize = null, $mtime = 0, $perms = 0 ) {
		$this->write( DeltaMove_Archive::encode( $type, $path, $data, $offset, $filesize, $mtime, $perms ) );
		++$this->records;
	}

	/**
	 * Write the manifest, end record and tail. The archive is complete after this.
	 */
	public function finish( array $manifest ) {
		$manifest_offset = $this->size();
		$this->add( DeltaMove_Archive::TYPE_MANIFEST, 'manifest.json', wp_json_encode( $manifest ) );
		$end_offset = $this->size();
		$end        = wp_json_encode(
			array(
				'records'         => $this->records + 1,
				'manifest_offset' => $manifest_offset,
			)
		);
		$this->write( DeltaMove_Archive::encode( DeltaMove_Archive::TYPE_END, '', $end ) );
		$this->write( pack( 'J', $end_offset ) . DeltaMove_Archive::TAIL_MAGIC );
		fflush( $this->fh );
	}

	public function size() {
		fflush( $this->fh );
		$stat = fstat( $this->fh );
		return $stat['size'];
	}

	public function records() {
		return $this->records;
	}

	public function close() {
		if ( $this->fh ) {
			fclose( $this->fh );
			$this->fh = null;
		}
	}

	private function write( $bytes ) {
		$len     = strlen( $bytes );
		$written = 0;
		while ( $written < $len ) {
			$n = fwrite( $this->fh, 0 === $written ? $bytes : substr( $bytes, $written ) );
			if ( false === $n || 0 === $n ) {
				throw new DeltaMove_Exception( esc_html( DeltaMove_Storage::write_failed( __( 'Writing the backup failed.', 'deltamove-migration-backup-pushpull' ) ) ) );
			}
			$written += $n;
		}
	}
}
