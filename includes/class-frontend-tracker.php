<?php
/**
 * Optional browser JavaScript monitoring loader powered by @appsignal/browser.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the locally bundled @appsignal/browser UMD SDK and initializer when explicitly enabled.
 */
final class Frontend_Tracker {

	/**
	 * Locally bundled @appsignal/browser UMD script handle.
	 */
	public const SDK_HANDLE = 'etfa-appsignal-browser';

	/**
	 * Pinned @appsignal/browser UMD version bundled in assets/js/vendor/.
	 */
	public const SDK_VERSION = '1.0.0-beta.12';

	/**
	 * Wrapper initializer script handle.
	 */
	public const SCRIPT_HANDLE = 'etfa-frontend-tracker';

	/**
	 * Default AppSignal Browser ingestion endpoint origin.
	 */
	public const DEFAULT_ENDPOINT = 'https://appsignal-endpoint.net';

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
	 * Enqueues the locally bundled @appsignal/browser SDK and passes sanitized config.
	 */
	public function enqueue_tracker(): void {
		$frontend_key = trim( (string) Settings::get( 'frontend_api_key', '' ) );
		if ( '' === $frontend_key ) {
			return;
		}

		/**
		 * Filters the AppSignal Browser ingestion endpoint URL used by @appsignal/browser.
		 *
		 * @param string $endpoint Default AppSignal Browser ingestion origin.
		 */
		$endpoint = (string) apply_filters( 'etfa_frontend_endpoint_url', self::DEFAULT_ENDPOINT );

		$tags = array(
			'wp_environment' => function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production',
			'wp_context'     => is_admin() ? 'admin' : 'frontend',
		);

		$config = array(
			'key'             => $frontend_key,
			'endpoint'        => '' !== trim( $endpoint ) ? rtrim( trim( $endpoint ), '/' ) : self::DEFAULT_ENDPOINT,
			'appVersion'      => trim( (string) Settings::get( 'revision', '' ) ),
			'routeTemplate'   => Context::route_template(),
			'maxErrors'       => (int) Settings::get( 'frontend_max_errors', 5 ),
			'ignoredPatterns' => Settings::ignored_patterns(),
			'tags'            => $tags,
		);

		if ( Settings::get( 'include_user_context', false ) && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( $user instanceof \WP_User && $user->ID > 0 ) {
				$config['user'] = array(
					'id' => (string) $user->ID,
				);
				if ( ! empty( $user->roles ) ) {
					$config['tags']['user_role'] = (string) reset( $user->roles );
				}
			}
		}

		/**
		 * Filters the configuration object passed to the browser JS tracker.
		 *
		 * @param array<string, mixed> $config Configuration serialized into window.etfaFrontendConfig.
		 */
		$config = apply_filters( 'etfa_frontend_tracker_config', $config );

		// Load synchronously in <head> before theme/plugin scripts so early errors are never missed.
		wp_enqueue_script(
			self::SDK_HANDLE,
			ETFA_PLUGIN_URL . 'assets/js/vendor/appsignal-browser.umd.js',
			array(),
			self::SDK_VERSION,
			false
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			ETFA_PLUGIN_URL . 'assets/js/frontend-tracker.js',
			array( self::SDK_HANDLE ),
			ETFA_VERSION,
			false
		);

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.etfaFrontendConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}
}
