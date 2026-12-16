<?php
/**
 * WordPress request context builder for AppSignal error payloads.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts namespace, action, environment metadata, scrubbed params, and tags.
 */
final class Context {

	/**
	 * Determines the AppSignal namespace for the current WordPress execution context.
	 */
	public static function namespace_name(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return 'cron';
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return 'ajax';
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return 'admin';
		}

		return 'web';
	}

	/**
	 * Determines a stable, low-cardinality AppSignal action name for grouping errors.
	 */
	public static function action_name(): string {
		$method = self::request_method();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return 'WP-Cron';
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only action identifier for error grouping.
			$ajax_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : 'unknown';
			return 'AJAX#' . ( '' !== $ajax_action ? $ajax_action : 'unknown' );
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$route = self::request_path();
			return 'REST ' . $method . ' ' . $route;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			if ( function_exists( 'get_current_screen' ) ) {
				$screen = get_current_screen();
				if ( $screen && ! empty( $screen->id ) ) {
					return 'Admin#' . sanitize_key( $screen->id );
				}
			}

			global $pagenow;
			$page = is_string( $pagenow ) && '' !== $pagenow ? sanitize_file_name( $pagenow ) : 'index.php';
			return 'Admin#' . $page;
		}

		if ( function_exists( 'is_singular' ) && did_action( 'wp' ) > 0 ) {
			if ( is_front_page() ) {
				return 'Frontend#front_page';
			}
			if ( is_home() ) {
				return 'Frontend#home';
			}
			if ( is_singular() ) {
				$post_type = get_post_type();
				return 'Frontend#singular:' . ( is_string( $post_type ) && '' !== $post_type ? $post_type : 'post' );
			}
			if ( is_search() ) {
				return 'Frontend#search';
			}
			if ( is_404() ) {
				return 'Frontend#404';
			}
			if ( is_archive() ) {
				return 'Frontend#archive';
			}
		}

		return $method . ' ' . self::request_path();
	}

	/**
	 * Determines a normalized path-style route template for AppSignal Browser monitoring.
	 *
	 * Grouping browser errors and Web Vitals by route template prevents high-cardinality
	 * URLs (such as individual posts or pages) from splitting metrics across thousands of routes.
	 */
	public static function route_template(): string {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			if ( function_exists( 'get_current_screen' ) ) {
				$screen = get_current_screen();
				if ( $screen && ! empty( $screen->id ) ) {
					return '/wp-admin/' . sanitize_key( $screen->id );
				}
			}

			global $pagenow;
			$page = is_string( $pagenow ) && '' !== $pagenow ? sanitize_file_name( $pagenow ) : 'index.php';
			return '/wp-admin/' . $page;
		}

		if ( function_exists( 'is_singular' ) && did_action( 'wp' ) > 0 ) {
			if ( is_front_page() ) {
				return '/';
			}
			if ( is_home() ) {
				return '/blog';
			}
			if ( is_singular() ) {
				$post_type = get_post_type();
				return '/singular/' . ( is_string( $post_type ) && '' !== $post_type ? sanitize_key( $post_type ) : 'post' );
			}
			if ( is_search() ) {
				return '/search';
			}
			if ( is_404() ) {
				return '/404';
			}
			if ( is_tax() || is_category() || is_tag() ) {
				$term = get_queried_object();
				$tax  = ( is_object( $term ) && ! empty( $term->taxonomy ) && is_string( $term->taxonomy ) )
					? sanitize_key( $term->taxonomy )
					: 'taxonomy';
				return '/taxonomy/' . $tax;
			}
			if ( is_post_type_archive() ) {
				$post_type = get_query_var( 'post_type' );
				if ( is_array( $post_type ) ) {
					$post_type = reset( $post_type );
				}
				return '/archive/' . ( is_string( $post_type ) && '' !== $post_type ? sanitize_key( $post_type ) : 'post' );
			}
			if ( is_archive() ) {
				return '/archive';
			}
		}

		return self::request_path();
	}

	/**
	 * Builds runtime environment key-value metadata for AppSignal.
	 *
	 * @return array<string, string>
	 */
	public static function environment(): array {
		global $wp_version;

		$env = array(
			'php_version'     => PHP_VERSION,
			'php_sapi'        => PHP_SAPI,
			'wp_version'      => isset( $wp_version ) ? (string) $wp_version : 'unknown',
			'wp_environment'  => function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production',
			'plugin_version'  => ETFA_VERSION,
			'request_method'  => self::request_method(),
			'request_path'    => self::request_path(),
			'multisite'       => function_exists( 'is_multisite' ) && is_multisite() ? 'true' : 'false',
		);

		$host = self::server_value( 'HTTP_HOST' );
		if ( '' !== $host ) {
			$env['host'] = $host;
		}

		return Scrub::map( $env );
	}

	/**
	 * Builds scrubbed request query parameters (never captures raw POST bodies by default).
	 *
	 * @param array<string, mixed> $extra Optional explicit parameters provided by caller.
	 * @return array<string, string>
	 */
	public static function params( array $extra = array() ): array {
		$params = array();

		// Capture only query-string parameters (never raw $_POST bodies) to protect PII/secrets.
		$query_string = self::server_value( 'QUERY_STRING' );
		if ( '' !== $query_string ) {
			$parsed = array();
			parse_str( $query_string, $parsed );
			if ( is_array( $parsed ) ) {
				foreach ( $parsed as $key => $value ) {
					$params[ (string) $key ] = $value;
				}
			}
		}

		foreach ( $extra as $key => $value ) {
			$params[ (string) $key ] = $value;
		}

		return Scrub::map( $params );
	}

	/**
	 * Builds scrubbed tags for filtering errors inside AppSignal.
	 *
	 * @param array<string, mixed> $extra Optional caller-supplied tags.
	 * @return array<string, string>
	 */
	public static function tags( array $extra = array() ): array {
		global $wp_version;

		$tags = array(
			'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'wp_version'  => isset( $wp_version ) ? (string) $wp_version : 'unknown',
			'site_url'    => function_exists( 'home_url' ) ? (string) home_url() : '',
		);

		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_current_blog_id' ) ) {
			$tags['blog_id'] = (string) get_current_blog_id();
		}

		// Only attach non-PII user ID & primary role when explicitly opted in by admin.
		if ( Settings::get( 'include_user_context', false ) && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( $user instanceof \WP_User && $user->ID > 0 ) {
				$tags['user_id'] = (string) $user->ID;
				if ( ! empty( $user->roles ) && is_array( $user->roles ) ) {
					$tags['user_role'] = (string) reset( $user->roles );
				}
			}
		}

		foreach ( $extra as $key => $value ) {
			$tags[ (string) $key ] = $value;
		}

		return Scrub::map( $tags );
	}

	/**
	 * Returns sanitized HTTP request method or CLI.
	 */
	private static function request_method(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'CLI';
		}

		$method = strtoupper( self::server_value( 'REQUEST_METHOD' ) );
		return '' !== $method ? $method : 'GET';
	}

	/**
	 * Returns sanitized request path without query string.
	 */
	private static function request_path(): string {
		$uri = self::server_value( 'REQUEST_URI' );
		if ( '' === $uri ) {
			return '/';
		}

		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '/';
		}

		return Scrub::truncate( $path, 200 );
	}

	/**
	 * Safely reads a sanitized scalar value from $_SERVER.
	 *
	 * @param string $key Server variable name.
	 */
	private static function server_value( string $key ): string {
		if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
	}
}
