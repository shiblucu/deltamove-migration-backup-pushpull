<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes working files only. Backup files are the site owner's data and can
 * be large and hard to recreate, so they are kept in wp-content/uploads/deltamove-migration-backup-pushpull
 * unless the DELTAMOVE_DELETE_BACKUPS_ON_UNINSTALL constant is true.
 *
 * @package DeltaMove
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-exception.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-storage.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-db.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-job.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-import-job.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-deltamove-undo.php';

delete_option( 'deltamove_exclude' );
delete_option( 'deltamove_version' );
delete_option( 'deltamove_folder_renamed' );
delete_option( 'deltamove_clear_caches' );
delete_option( 'deltamove_media_source' );
wp_clear_scheduled_hook( 'deltamove_tidy' );
// Records of used request nonces (see DeltaMove_Connection::use_nonce()).
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'deltamove_nonce_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off cleanup of rows with generated names.

// The copy kept for undoing the last restore, including its old database tables.
try {
	DeltaMove_Undo::discard();
} catch ( Exception $e ) {
	unset( $e ); // Left for the site owner to delete.
}

if ( defined( 'DELTAMOVE_DELETE_BACKUPS_ON_UNINSTALL' ) && DELTAMOVE_DELETE_BACKUPS_ON_UNINSTALL ) {
	DeltaMove_Storage::rrmdir( DeltaMove_Storage::dir() );
	return;
}

DeltaMove_Storage::rrmdir( DeltaMove_Storage::jobs_dir() );
// Connection secrets and saved sites (nonces.php is from older versions).
foreach ( array( 'connection', 'remotes', 'nonces' ) as $deltamove_file ) {
	wp_delete_file( DeltaMove_Storage::dir() . '/' . $deltamove_file . '.php' );
}
foreach ( DeltaMove_Storage::entries( DeltaMove_Storage::dir(), '/^(connection|remotes)-[a-f0-9]{32}\.json(\.[a-f0-9]{12}\.tmp)?$/' ) as $deltamove_data ) {
	wp_delete_file( $deltamove_data );
}
foreach ( DeltaMove_Storage::entries( DeltaMove_Storage::dir(), '/\.part$/' ) as $deltamove_part ) {
	wp_delete_file( $deltamove_part );
}
