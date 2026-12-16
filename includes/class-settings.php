<?php
/**
 * Settings repository, defaults, wp-config constant overrides, and sanitization.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin configuration stored in WordPress Options API with constant override support.
 */
final class Settings {

	/**
	 * Key type for AppSignal Front-end / App-level Push API key.
	 */
	public const KEY_TYPE_APP = 'app';

	/**
	 * Key type for AppSignal Organization-level Push API key (requires app name + environment).
	 */
	public const KEY_TYPE_ORG = 'organization';

	/**
	 * Cached merged settings for the current request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * Tracking is disabled by default so no external requests occur without
	 * explicit administrator configuration and opt-in.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'                   => false,
			'key_type'                  => self::KEY_TYPE_ORG,
			'api_key'                   => '',
			'app_name'                  => self::default_app_name(),
			'environment'               => self::default_environment(),
			'revision'                  => '',
			'capture_exceptions'        => true,
			'capture_fatal_errors'      => true,
			'capture_warnings'          => true,
			'capture_notices'           => false,
			'capture_deprecations'      => false,
			'capture_wp_mail_failed'    => true,
			'max_errors_per_request'    => 5,
			'ignored_patterns'          => '',
			'scrub_keys'                => implode(
				"\n",
				array(
					'password',
					'pass',
					'pwd',
					'secret',
					'token',
					'api_key',
					'apikey',
					'authorization',
					'cookie',
					'nonce',
					'_wpnonce',
					'credit_card',
					'card_number',
					'cvv',
					'ssn',
				)
			),
			'include_user_context'      => false,
			'track_breadcrumbs'         => true,
			'frontend_enabled'          => false,
			'frontend_api_key'          => '',
			'frontend_track_admin'      => false,
			'frontend_max_errors'       => 5,
		);
	}

	/**
	 * Returns merged settings (defaults <- DB option <- wp-config.php constants).
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$saved = get_option( ETFA_OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged = wp_parse_args( $saved, self::defaults() );

		// Apply wp-config.php / environment constant overrides when defined.
		if ( defined( 'ETFA_ENABLED' ) ) {
			$merged['enabled'] = (bool) ETFA_ENABLED;
		}

		if ( defined( 'ETFA_KEY_TYPE' ) && in_array( ETFA_KEY_TYPE, array( self::KEY_TYPE_APP, self::KEY_TYPE_ORG ), true ) ) {
			$merged['key_type'] = (string) ETFA_KEY_TYPE;
		}

		if ( defined( 'ETFA_API_KEY' ) && is_string( ETFA_API_KEY ) && '' !== trim( ETFA_API_KEY ) ) {
			$merged['api_key'] = trim( ETFA_API_KEY );
		}

		if ( defined( 'ETFA_APP_NAME' ) && is_string( ETFA_APP_NAME ) && '' !== trim( ETFA_APP_NAME ) ) {
			$merged['app_name'] = trim( ETFA_APP_NAME );
		}

		if ( defined( 'ETFA_ENVIRONMENT' ) && is_string( ETFA_ENVIRONMENT ) && '' !== trim( ETFA_ENVIRONMENT ) ) {
			$merged['environment'] = trim( ETFA_ENVIRONMENT );
		}

		if ( defined( 'ETFA_REVISION' ) && is_string( ETFA_REVISION ) && '' !== trim( ETFA_REVISION ) ) {
			$merged['revision'] = trim( ETFA_REVISION );
		}

		if ( defined( 'ETFA_FRONTEND_ENABLED' ) ) {
			$merged['frontend_enabled'] = (bool) ETFA_FRONTEND_ENABLED;
		}

		if ( defined( 'ETFA_FRONTEND_API_KEY' ) && is_string( ETFA_FRONTEND_API_KEY ) && '' !== trim( ETFA_FRONTEND_API_KEY ) ) {
			$merged['frontend_api_key'] = trim( ETFA_FRONTEND_API_KEY );
		}

		if ( defined( 'ETFA_FRONTEND_TRACK_ADMIN' ) ) {
			$merged['frontend_track_admin'] = (bool) ETFA_FRONTEND_TRACK_ADMIN;
		}

		self::$cache = $merged;

		return self::$cache;
	}

	/**
	 * Gets a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value if key does not exist.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Clears the in-memory settings cache (e.g. after updating options).
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Checks whether a setting is overridden by a PHP constant.
	 *
	 * @param string $key Setting key.
	 */
	public static function is_constant_defined( string $key ): bool {
		$map = array(
			'enabled'              => 'ETFA_ENABLED',
			'key_type'             => 'ETFA_KEY_TYPE',
			'api_key'              => 'ETFA_API_KEY',
			'app_name'             => 'ETFA_APP_NAME',
			'environment'          => 'ETFA_ENVIRONMENT',
			'revision'             => 'ETFA_REVISION',
			'frontend_enabled'     => 'ETFA_FRONTEND_ENABLED',
			'frontend_api_key'     => 'ETFA_FRONTEND_API_KEY',
			'frontend_track_admin' => 'ETFA_FRONTEND_TRACK_ADMIN',
		);

		if ( ! isset( $map[ $key ] ) ) {
			return false;
		}

		$const = $map[ $key ];
		if ( ! defined( $const ) ) {
			return false;
		}

		if ( in_array( $key, array( 'enabled', 'frontend_enabled', 'frontend_track_admin' ), true ) ) {
			return true;
		}

		$value = constant( $const );
		return is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Checks if server-side PHP error tracking is enabled and configured.
	 */
	public static function is_php_tracking_ready(): bool {
		$settings = self::all();

		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		if ( '' === trim( (string) $settings['api_key'] ) ) {
			return false;
		}

		if ( self::KEY_TYPE_ORG === $settings['key_type'] ) {
			if ( '' === trim( (string) $settings['app_name'] ) || '' === trim( (string) $settings['environment'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Checks if browser JS error tracking is enabled and configured.
	 */
	public static function is_frontend_tracking_ready(): bool {
		$settings = self::all();

		if ( empty( $settings['frontend_enabled'] ) ) {
			return false;
		}

		return '' !== trim( (string) $settings['frontend_api_key'] );
	}

	/**
	 * Returns the PHP error severity bitmask derived from current settings.
	 */
	public static function error_levels_bitmask(): int {
		$settings = self::all();
		$mask     = E_USER_ERROR | E_RECOVERABLE_ERROR;

		if ( ! empty( $settings['capture_warnings'] ) ) {
			$mask |= E_WARNING | E_USER_WARNING | E_CORE_WARNING | E_COMPILE_WARNING;
		}

		if ( ! empty( $settings['capture_notices'] ) ) {
			$mask |= E_NOTICE | E_USER_NOTICE;
		}

		if ( ! empty( $settings['capture_deprecations'] ) ) {
			$mask |= E_DEPRECATED | E_USER_DEPRECATED;
		}

		return $mask;
	}

	/**
	 * Returns normalized list of ignored error patterns (one per line).
	 *
	 * @return list<string>
	 */
	public static function ignored_patterns(): array {
		$raw = (string) self::get( 'ignored_patterns', '' );
		return self::split_lines( $raw );
	}

	/**
	 * Returns normalized lowercase list of parameter keys to scrub.
	 *
	 * @return list<string>
	 */
	public static function scrub_keys(): array {
		$raw  = (string) self::get( 'scrub_keys', '' );
		$keys = array_map( 'strtolower', self::split_lines( $raw ) );

		/**
		 * Filters the list of sensitive keys scrubbed from AppSignal error payloads.
		 *
		 * @param list<string> $keys Lowercase key substrings to redact.
		 */
		$filtered = apply_filters( 'etfa_scrub_keys', $keys );

		if ( ! is_array( $filtered ) ) {
			return $keys;
		}

		return array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $item ): string {
							return is_string( $item ) ? strtolower( trim( $item ) ) : '';
						},
						$filtered
					)
				)
			)
		);
	}

	/**
	 * Masks an API key for safe display in admin UI or CLI output.
	 *
	 * @param string $api_key Raw API key.
	 */
	public static function mask_key( string $api_key ): string {
		$trimmed = trim( $api_key );
		$length  = strlen( $trimmed );

		if ( 0 === $length ) {
			return '';
		}

		if ( $length <= 8 ) {
			return str_repeat( '*', $length );
		}

		return substr( $trimmed, 0, 4 ) . str_repeat( '*', max( 4, $length - 8 ) ) . substr( $trimmed, -4 );
	}

	/**
	 * Sanitizes settings submitted through the WordPress Settings API.
	 *
	 * @param mixed $input Raw option payload from Settings API.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$existing = get_option( ETFA_OPTION_NAME, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$defaults = self::defaults();
		$output   = array();

		$output['enabled'] = ! empty( $input['enabled'] );

		$key_type           = isset( $input['key_type'] ) ? sanitize_key( (string) $input['key_type'] ) : self::KEY_TYPE_ORG;
		$output['key_type'] = in_array( $key_type, array( self::KEY_TYPE_APP, self::KEY_TYPE_ORG ), true )
			? $key_type
			: self::KEY_TYPE_ORG;

		// Preserve saved API key when password field is left blank, unless explicitly cleared.
		if ( ! empty( $input['clear_api_key'] ) ) {
			$output['api_key'] = '';
		} elseif ( isset( $input['api_key'] ) && '' !== trim( (string) $input['api_key'] ) ) {
			$output['api_key'] = sanitize_text_field( (string) $input['api_key'] );
		} else {
			$output['api_key'] = isset( $existing['api_key'] ) ? (string) $existing['api_key'] : '';
		}

		$output['app_name'] = isset( $input['app_name'] )
			? sanitize_text_field( (string) $input['app_name'] )
			: (string) $defaults['app_name'];

		$env                   = isset( $input['environment'] ) ? sanitize_text_field( (string) $input['environment'] ) : '';
		$output['environment'] = '' !== $env ? $env : self::default_environment();

		$output['revision'] = isset( $input['revision'] )
			? sanitize_text_field( (string) $input['revision'] )
			: '';

		$output['capture_exceptions']     = ! empty( $input['capture_exceptions'] );
		$output['capture_fatal_errors']   = ! empty( $input['capture_fatal_errors'] );
		$output['capture_warnings']       = ! empty( $input['capture_warnings'] );
		$output['capture_notices']        = ! empty( $input['capture_notices'] );
		$output['capture_deprecations']   = ! empty( $input['capture_deprecations'] );
		$output['capture_wp_mail_failed'] = ! empty( $input['capture_wp_mail_failed'] );

		$max_errors                       = isset( $input['max_errors_per_request'] ) ? absint( $input['max_errors_per_request'] ) : 5;
		$output['max_errors_per_request'] = max( 1, min( 50, $max_errors ) );

		$output['ignored_patterns'] = isset( $input['ignored_patterns'] )
			? sanitize_textarea_field( (string) $input['ignored_patterns'] )
			: '';

		$output['scrub_keys'] = isset( $input['scrub_keys'] )
			? sanitize_textarea_field( (string) $input['scrub_keys'] )
			: (string) $defaults['scrub_keys'];

		$output['include_user_context'] = ! empty( $input['include_user_context'] );
		$output['track_breadcrumbs']    = ! empty( $input['track_breadcrumbs'] );

		$output['frontend_enabled'] = ! empty( $input['frontend_enabled'] );

		if ( ! empty( $input['clear_frontend_api_key'] ) ) {
			$output['frontend_api_key'] = '';
		} elseif ( isset( $input['frontend_api_key'] ) && '' !== trim( (string) $input['frontend_api_key'] ) ) {
			$output['frontend_api_key'] = sanitize_text_field( (string) $input['frontend_api_key'] );
		} else {
			$output['frontend_api_key'] = isset( $existing['frontend_api_key'] ) ? (string) $existing['frontend_api_key'] : '';
		}

		$output['frontend_track_admin'] = ! empty( $input['frontend_track_admin'] );

		$frontend_max                  = isset( $input['frontend_max_errors'] ) ? absint( $input['frontend_max_errors'] ) : 5;
		$output['frontend_max_errors'] = max( 1, min( 25, $frontend_max ) );

		// Reset circuit breaker when settings are updated.
		delete_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT );
		self::flush_cache();

		return $output;
	}

	/**
	 * Derives a sensible default AppSignal app name from the site title.
	 */
	private static function default_app_name(): string {
		$blog_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
		$blog_name = trim( wp_strip_all_tags( $blog_name ) );

		return '' !== $blog_name ? $blog_name : 'WordPress Site';
	}

	/**
	 * Derives the default environment from WordPress's environment type.
	 */
	private static function default_environment(): string {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			return (string) wp_get_environment_type();
		}

		return 'production';
	}

	/**
	 * Splits a multiline string into trimmed non-empty lines.
	 *
	 * @param string $raw Raw multiline string.
	 * @return list<string>
	 */
	private static function split_lines( string $raw ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$result = array();
		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( '' !== $trimmed ) {
				$result[] = $trimmed;
			}
		}

		return $result;
	}
}
