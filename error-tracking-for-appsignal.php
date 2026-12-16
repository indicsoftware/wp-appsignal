<?php
/**
 * Plugin Name:       Error Tracking for AppSignal
 * Plugin URI:        https://github.com/indicsoftware/wp-appsignal
 * Description:       Track PHP exceptions, fatal errors, runtime warnings, and browser JavaScript errors, breadcrumbs, and Core Web Vitals in AppSignal.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Akshat Kedia
 * Author URI:        https://github.com/akshatkedia
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       error-tracking-for-appsignal
 * Domain Path:       /languages
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ETFA_VERSION', '1.1.0' );
define( 'ETFA_PLUGIN_FILE', __FILE__ );
define( 'ETFA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ETFA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ETFA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'ETFA_OPTION_NAME', 'etfa_settings' );
define( 'ETFA_LAST_DELIVERY_OPTION', 'etfa_last_delivery' );
define( 'ETFA_CIRCUIT_BREAKER_TRANSIENT', 'etfa_circuit_breaker' );

/**
 * Autoload plugin classes under the ErrorTrackingForAppSignal namespace.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'ErrorTrackingForAppSignal\\';
		$length = strlen( $prefix );

		if ( 0 !== strncmp( $prefix, $class_name, $length ) ) {
			return;
		}

		$relative_class = substr( $class_name, $length );
		$parts          = explode( '\\', $relative_class );
		$file_class     = array_pop( $parts );
		$subdir         = '';

		if ( ! empty( $parts ) ) {
			$subdir = strtolower( implode( '/', $parts ) ) . '/';
		}

		$file_name = 'class-' . strtolower( str_replace( '_', '-', $file_class ) ) . '.php';
		$file_path = ETFA_PLUGIN_DIR . 'includes/' . $subdir . $file_name;

		if ( is_readable( $file_path ) ) {
			require_once $file_path;
		}
	}
);

require_once ETFA_PLUGIN_DIR . 'includes/functions.php';

/**
 * Plugin activation hook (registered at top-level per WordPress lifecycle guidelines).
 */
register_activation_hook(
	__FILE__,
	static function (): void {
		ErrorTrackingForAppSignal\Lifecycle::activate();
	}
);

/**
 * Plugin deactivation hook (registered at top-level per WordPress lifecycle guidelines).
 */
register_deactivation_hook(
	__FILE__,
	static function (): void {
		ErrorTrackingForAppSignal\Lifecycle::deactivate();
	}
);

/**
 * Boot the plugin once plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		ErrorTrackingForAppSignal\Plugin::instance()->boot();
	},
	1
);
