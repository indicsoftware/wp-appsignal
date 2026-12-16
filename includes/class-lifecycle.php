<?php
/**
 * Plugin lifecycle management (activation and deactivation).
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation and deactivation hooks safely without side effects.
 */
final class Lifecycle {

	/**
	 * Runs on plugin activation.
	 *
	 * Seeds default options if none exist. Tracking remains disabled until
	 * the site administrator explicitly configures and enables it.
	 */
	public static function activate(): void {
		if ( false === get_option( ETFA_OPTION_NAME, false ) ) {
			add_option( ETFA_OPTION_NAME, Settings::defaults(), '', true );
		}
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * Clears transient circuit-breaker state while preserving saved settings
	 * so reactivating does not lose configuration.
	 */
	public static function deactivate(): void {
		delete_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT );
	}
}
