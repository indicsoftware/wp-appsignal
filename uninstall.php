<?php
/**
 * Uninstall routine for Error Tracking for AppSignal.
 *
 * Removes all plugin options and transients when the plugin is deleted from WordPress.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$etfa_options = array(
	'etfa_settings',
	'etfa_last_delivery',
);

$etfa_transients = array(
	'etfa_circuit_breaker',
);

if ( is_multisite() ) {
	$etfa_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $etfa_site_ids as $etfa_site_id ) {
		switch_to_blog( (int) $etfa_site_id );

		foreach ( $etfa_options as $etfa_option ) {
			delete_option( $etfa_option );
		}

		foreach ( $etfa_transients as $etfa_transient ) {
			delete_transient( $etfa_transient );
		}

		restore_current_blog();
	}
} else {
	foreach ( $etfa_options as $etfa_option ) {
		delete_option( $etfa_option );
	}

	foreach ( $etfa_transients as $etfa_transient ) {
		delete_transient( $etfa_transient );
	}
}
