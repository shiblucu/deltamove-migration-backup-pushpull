<?php
/**
 * Plugin Name:       DeltaMove – Migration, Backup & Push/Pull
 * Plugin URI:        https://github.com/shiblucu/deltamove-migration-backup-pushpull
 * Description:       Back up, restore and migrate WordPress sites of any size, and push or pull a whole site between local and live sites, or between two live sites.
 * Version:           1.0.1
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Tawfiqur Rahman
 * Author URI:        https://tawfiq.me
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       deltamove-migration-backup-pushpull
 * Domain Path:       /languages
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

define( 'DELTAMOVE_VERSION', '1.0.1' );
define( 'DELTAMOVE_FILE', __FILE__ );
define( 'DELTAMOVE_DIR', plugin_dir_path( __FILE__ ) );
define( 'DELTAMOVE_URL', plugin_dir_url( __FILE__ ) );
define( 'DELTAMOVE_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'DeltaMove_' ) ) {
			return;
		}
		$file = DELTAMOVE_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		try {
			DeltaMove_Storage::ensure();
		} catch ( DeltaMove_Exception $e ) {
			unset( $e ); // The DeltaMove screen explains what is wrong with the folder.
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( DeltaMove_Undo::TIDY_HOOK );
	}
);
add_action( DeltaMove_Undo::TIDY_HOOK, array( 'DeltaMove_Undo', 'tidy' ) );

add_action( 'plugins_loaded', array( 'DeltaMove_Upgrade', 'maybe_run' ) );
DeltaMove_REST::init();
DeltaMove_Remote_API::init();
DeltaMove_Cache::init();
add_action( 'init', array( 'DeltaMove_Media', 'init' ) );
if ( is_admin() ) {
	DeltaMove_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'deltamove', 'DeltaMove_CLI' );
}
