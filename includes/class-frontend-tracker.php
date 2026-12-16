<?php
/**
 * Optional browser JavaScript error tracking loader.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the locally bundled browser error tracker when explicitly enabled.
 */
final class Frontend_Tracker {

	/**
	 * Script handle.
	 */
	public const SCRIPT_HANDLE = 'etfa-frontend-tracker';

	/**
	 * Registers frontend and optional admin enqueue hooks.
	 */
	public function register_hooks(): void {
		if ( ! Settings::is_frontend_tracking_ready() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ), 1 );

		if ( Settings::get( 'frontend_track_admin', false ) ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_tracker' ), 1 );
		}
	}

	/**
	 * Enqueues the locally bundled JS error tracker and passes sanitized config.
	 */
	public function enqueue_tracker(): void {
		$frontend_key = trim( (string) Settings::get( 'frontend_api_key', '' ) );
		if ( '' === $frontend_key ) {
			return;
		}

		/**
		 * Filters the AppSignal Public Errors Endpoint URL used by the browser tracker.
		 *
		 * @param string $endpoint Default AppSignal Public Errors Endpoint URL.
		 */
		$endpoint = (string) apply_filters( 'etfa_frontend_endpoint_url', Client::DEFAULT_ENDPOINT );

		$config = array(
			'endpoint'   => add_query_arg( array( 'api_key' => rawurlencode( $frontend_key ) ), $endpoint ),
			'namespace'  => is_admin() ? 'admin-frontend' : 'frontend',
			'action'     => Context::action_name(),
			'revision'   => trim( (string) Settings::get( 'revision', '' ) ),
			'maxErrors'  => (int) Settings::get( 'frontend_max_errors', 5 ),
			'tags'       => array(
				'wp_environment' => function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production',
			),
		);

		/**
		 * Filters the configuration object passed to the browser JS tracker.
		 *
		 * @param array<string, mixed> $config Configuration serialized into window.etfaFrontendConfig.
		 */
		$config = apply_filters( 'etfa_frontend_tracker_config', $config );

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			ETFA_PLUGIN_URL . 'assets/js/frontend-tracker.js',
			array(),
			ETFA_VERSION,
			array(
				'in_footer' => false,
				'strategy'  => 'defer',
			)
		);

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.etfaFrontendConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}
}
