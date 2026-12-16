<?php
/**
 * Lightweight ring buffer for WordPress execution breadcrumbs.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects bounded breadcrumbs attached to AppSignal error reports.
 */
final class Breadcrumbs {

	/**
	 * Maximum breadcrumbs retained per PHP request (AppSignal supports up to 20).
	 */
	public const MAX_ITEMS = 20;

	/**
	 * Recorded breadcrumbs.
	 *
	 * @var list<array{
	 *     timestamp: int,
	 *     category: string,
	 *     action: string,
	 *     message: string,
	 *     metadata: array<string, string>
	 * }>
	 */
	private $items = array();

	/**
	 * Registers lightweight WordPress hooks to automatically capture useful breadcrumbs.
	 */
	public function register_hooks(): void {
		if ( ! Settings::get( 'track_breadcrumbs', true ) ) {
			return;
		}

		add_action( 'wp_loaded', array( $this, 'on_wp_loaded' ), 999 );
		add_action( 'template_redirect', array( $this, 'on_template_redirect' ), 999 );
		add_action( 'rest_api_init', array( $this, 'on_rest_api_init' ), 999 );
		add_action( 'http_api_debug', array( $this, 'on_http_api_debug' ), 10, 5 );
	}

	/**
	 * Adds a breadcrumb entry to the ring buffer.
	 *
	 * @param string               $category Breadcrumb category (e.g. "wordpress", "http", "database").
	 * @param string               $action   Short action identifier.
	 * @param string               $message  Optional human-readable detail.
	 * @param array<string, mixed> $metadata Optional key-value metadata (automatically scrubbed).
	 */
	public function add( string $category, string $action, string $message = '', array $metadata = array() ): void {
		$entry = array(
			'timestamp' => time(),
			'category'  => Scrub::truncate( sanitize_text_field( $category ), 50 ),
			'action'    => Scrub::truncate( sanitize_text_field( $action ), 100 ),
			'message'   => Scrub::truncate( sanitize_text_field( $message ), 250 ),
			'metadata'  => Scrub::map( $metadata, null, 15 ),
		);

		$this->items[] = $entry;

		if ( count( $this->items ) > self::MAX_ITEMS ) {
			array_shift( $this->items );
		}
	}

	/**
	 * Returns all captured breadcrumbs for the current request.
	 *
	 * @return list<array{
	 *     timestamp: int,
	 *     category: string,
	 *     action: string,
	 *     message: string,
	 *     metadata: array<string, string>
	 * }>
	 */
	public function all(): array {
		return $this->items;
	}

	/**
	 * Clears recorded breadcrumbs.
	 */
	public function clear(): void {
		$this->items = array();
	}

	/**
	 * Records wp_loaded lifecycle milestone.
	 */
	public function on_wp_loaded(): void {
		$this->add( 'wordpress', 'wp_loaded', 'WordPress environment loaded' );
	}

	/**
	 * Records template_redirect milestone.
	 */
	public function on_template_redirect(): void {
		$this->add( 'wordpress', 'template_redirect', 'Resolving frontend template' );
	}

	/**
	 * Records REST API initialization milestone.
	 */
	public function on_rest_api_init(): void {
		$this->add( 'wordpress', 'rest_api_init', 'WordPress REST API initialized' );
	}

	/**
	 * Records failed outbound WordPress HTTP API calls (skipping AppSignal endpoint itself).
	 *
	 * @param array<string, mixed>|\WP_Error $response    HTTP response or WP_Error.
	 * @param string                         $context     Debug context.
	 * @param string                         $transport   HTTP transport class.
	 * @param array<string, mixed>           $parsed_args Request arguments.
	 * @param string                         $url         Request URL.
	 */
	public function on_http_api_debug( $response, string $context, string $transport, array $parsed_args, string $url ): void {
		unset( $context, $transport );

		// Never record breadcrumbs for calls to AppSignal itself.
		if ( false !== strpos( $url, 'appsignal-endpoint.net' ) ) {
			return;
		}

		$method     = isset( $parsed_args['method'] ) ? strtoupper( (string) $parsed_args['method'] ) : 'GET';
		$parsed_url = wp_parse_url( $url );
		$safe_url   = '';
		if ( is_array( $parsed_url ) ) {
			$scheme   = isset( $parsed_url['scheme'] ) ? $parsed_url['scheme'] . '://' : '';
			$host     = isset( $parsed_url['host'] ) ? $parsed_url['host'] : '';
			$path     = isset( $parsed_url['path'] ) ? $parsed_url['path'] : '';
			$safe_url = $scheme . $host . $path;
		}

		if ( is_wp_error( $response ) ) {
			$this->add(
				'http',
				$method . ' ' . $safe_url,
				'HTTP request failed: ' . $response->get_error_message(),
				array(
					'error_code' => (string) $response->get_error_code(),
				)
			);
			return;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status >= 400 ) {
			$this->add(
				'http',
				$method . ' ' . $safe_url,
				'HTTP request returned error status',
				array(
					'status_code' => (string) $status,
				)
			);
		}
	}
}
