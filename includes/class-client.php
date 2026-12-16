<?php
/**
 * AppSignal Public Errors API HTTP client.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatches structured error payloads to AppSignal's Public Errors Endpoint via wp_remote_post().
 */
final class Client {

	/**
	 * Default AppSignal Public Errors API endpoint.
	 */
	public const DEFAULT_ENDPOINT = 'https://appsignal-endpoint.net/errors';

	/**
	 * Circuit breaker cooldown duration in seconds when AppSignal rejects requests (401/403/429).
	 */
	private const CIRCUIT_BREAKER_TTL = 120;

	/**
	 * Number of errors sent during the current PHP request.
	 *
	 * @var int
	 */
	private $sent_count = 0;

	/**
	 * Fingerprints already dispatched during the current PHP request.
	 *
	 * @var array<string, bool>
	 */
	private $fingerprints = array();

	/**
	 * Re-entrancy guard so errors inside the transport itself cannot trigger infinite loops.
	 *
	 * @var bool
	 */
	private $is_sending = false;

	/**
	 * Breadcrumbs collector.
	 *
	 * @var Breadcrumbs
	 */
	private $breadcrumbs;

	/**
	 * Constructor.
	 *
	 * @param Breadcrumbs $breadcrumbs Breadcrumbs instance.
	 */
	public function __construct( Breadcrumbs $breadcrumbs ) {
		$this->breadcrumbs = $breadcrumbs;
	}

	/**
	 * Builds and sends an error report to AppSignal.
	 *
	 * @param string               $error_name    Exception class or error type name.
	 * @param string               $error_message Human-readable error message.
	 * @param list<string>         $backtrace     Formatted stack trace lines.
	 * @param array<string, mixed> $context       Optional overrides: action, namespace, tags, params, environment, force.
	 * @return array{
	 *     sent: bool,
	 *     status_code: int,
	 *     message: string,
	 *     payload?: array<string, mixed>
	 * }
	 */
	public function send_error(
		string $error_name,
		string $error_message,
		array $backtrace = array(),
		array $context = array()
	): array {
		$force = ! empty( $context['force'] );

		if ( $this->is_sending ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped due to re-entrant error reporting.',
			);
		}

		if ( ! $force && ! Settings::is_php_tracking_ready() ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'AppSignal PHP error tracking is not enabled or configured.',
			);
		}

		if ( $force && '' === trim( (string) Settings::get( 'api_key', '' ) ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => __( 'An AppSignal API key is required before sending a test error.', 'error-tracking-for-appsignal' ),
			);
		}

		if ( ! $force && $this->is_circuit_open() ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped due to temporary AppSignal rate-limit or auth backoff.',
			);
		}

		if ( ! $force && $this->is_ignored( $error_name, $error_message, $backtrace ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped by ignored error patterns.',
			);
		}

		/**
		 * Filters the maximum number of errors reported during a single PHP request.
		 *
		 * @param int $max_errors Configured cap.
		 */
		$max_errors = (int) apply_filters(
			'etfa_max_errors_per_request',
			(int) Settings::get( 'max_errors_per_request', 5 )
		);

		if ( ! $force && $this->sent_count >= max( 1, $max_errors ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped: per-request error cap reached.',
			);
		}

		$fingerprint = md5( $error_name . '|' . $error_message . '|' . ( $backtrace[0] ?? '' ) );
		if ( ! $force && isset( $this->fingerprints[ $fingerprint ] ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped duplicate error within the same request.',
			);
		}

		$payload = $this->build_payload( $error_name, $error_message, $backtrace, $context );

		if ( ! $force ) {
			/**
			 * Filters whether an error payload should be sent to AppSignal.
			 *
			 * @param bool                 $should_send Whether to send the error.
			 * @param array<string, mixed> $payload     Prepared AppSignal error payload.
			 */
			$should_send = (bool) apply_filters( 'etfa_should_report_error', true, $payload );
			if ( ! $should_send ) {
				return array(
					'sent'        => false,
					'status_code' => 0,
					'message'     => 'Skipped by etfa_should_report_error filter.',
				);
			}
		}

		/**
		 * Filters the final AppSignal error payload before JSON encoding and transmission.
		 *
		 * @param array<string, mixed> $payload Prepared AppSignal error payload.
		 */
		$payload = apply_filters( 'etfa_before_send_payload', $payload );
		if ( ! is_array( $payload ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Skipped: payload filtered to non-array.',
			);
		}

		$url = $this->build_endpoint_url();
		if ( '' === $url ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => __( 'AppSignal configuration is incomplete (check API key, app name, and environment).', 'error-tracking-for-appsignal' ),
			);
		}

		$body = wp_json_encode( $payload );
		if ( ! is_string( $body ) ) {
			return array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => 'Failed to JSON-encode error payload.',
			);
		}

		$this->is_sending                 = true;
		$this->fingerprints[ $fingerprint ] = true;
		++$this->sent_count;

		try {
			$timeout = $force ? 5.0 : 2.5;

			/**
			 * Filters the wp_remote_post arguments used when contacting AppSignal.
			 *
			 * @param array<string, mixed> $args    HTTP request arguments.
			 * @param array<string, mixed> $payload Error payload.
			 */
			$request_args = apply_filters(
				'etfa_http_request_args',
				array(
					'timeout'     => $timeout,
					'redirection' => 2,
					'httpversion' => '1.1',
					'blocking'    => true,
					'headers'     => array(
						'Content-Type' => 'application/json; charset=utf-8',
						'User-Agent'   => 'ErrorTrackingForAppSignal-WordPress/' . ETFA_VERSION . '; PHP/' . PHP_VERSION,
					),
					'body'        => $body,
					'data_format' => 'body',
				),
				$payload
			);

			$response = wp_remote_post( $url, $request_args );
		} finally {
			$this->is_sending = false;
		}

		if ( is_wp_error( $response ) ) {
			$result = array(
				'sent'        => false,
				'status_code' => 0,
				'message'     => $response->get_error_message(),
			);
			$this->record_delivery_status( $result, $error_name );
			return $result;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$accepted    = $status_code >= 200 && $status_code < 300;

		if ( in_array( $status_code, array( 401, 403, 429 ), true ) ) {
			set_transient(
				ETFA_CIRCUIT_BREAKER_TRANSIENT,
				array(
					'status_code' => $status_code,
					'timestamp'   => time(),
				),
				self::CIRCUIT_BREAKER_TTL
			);
		} elseif ( $accepted ) {
			delete_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT );
		}

		$message = $accepted
			? sprintf(
				/* translators: %d: HTTP status code returned by AppSignal */
				__( 'Accepted by AppSignal (HTTP %d).', 'error-tracking-for-appsignal' ),
				$status_code
			)
			: sprintf(
				/* translators: 1: HTTP status code, 2: HTTP response message */
				__( 'AppSignal rejected the error report (HTTP %1$d: %2$s).', 'error-tracking-for-appsignal' ),
				$status_code,
				wp_remote_retrieve_response_message( $response )
			);

		$result = array(
			'sent'        => $accepted,
			'status_code' => $status_code,
			'message'     => $message,
			'payload'     => $payload,
		);

		$this->record_delivery_status( $result, $error_name );

		return $result;
	}

	/**
	 * Builds the AppSignal Public Errors Endpoint URL with required query parameters.
	 */
	public function build_endpoint_url(): string {
		$api_key = trim( (string) Settings::get( 'api_key', '' ) );
		if ( '' === $api_key ) {
			return '';
		}

		/**
		 * Filters the AppSignal Public Errors Endpoint URL.
		 *
		 * @param string $endpoint Default endpoint URL.
		 */
		$endpoint = (string) apply_filters( 'etfa_endpoint_url', self::DEFAULT_ENDPOINT );

		$query_args = array(
			'api_key' => rawurlencode( $api_key ),
		);

		if ( Settings::KEY_TYPE_ORG === Settings::get( 'key_type', Settings::KEY_TYPE_ORG ) ) {
			$app_name    = trim( (string) Settings::get( 'app_name', '' ) );
			$environment = trim( (string) Settings::get( 'environment', '' ) );

			if ( '' === $app_name || '' === $environment ) {
				return '';
			}

			$query_args['name']        = rawurlencode( $app_name );
			$query_args['environment'] = rawurlencode( $environment );
		}

		return add_query_arg( $query_args, $endpoint );
	}

	/**
	 * Builds a formatted AppSignal Public Errors JSON payload.
	 *
	 * @param string               $error_name    Exception class or error type.
	 * @param string               $error_message Error message.
	 * @param list<string>         $backtrace     Stack trace lines.
	 * @param array<string, mixed> $context       Optional overrides.
	 * @return array<string, mixed>
	 */
	public function build_payload(
		string $error_name,
		string $error_message,
		array $backtrace,
		array $context = array()
	): array {
		$namespace = isset( $context['namespace'] ) && is_string( $context['namespace'] ) && '' !== $context['namespace']
			? sanitize_text_field( $context['namespace'] )
			: Context::namespace_name();

		$action = isset( $context['action'] ) && is_string( $context['action'] ) && '' !== $context['action']
			? sanitize_text_field( $context['action'] )
			: Context::action_name();

		$extra_tags   = isset( $context['tags'] ) && is_array( $context['tags'] ) ? $context['tags'] : array();
		$extra_params = isset( $context['params'] ) && is_array( $context['params'] ) ? $context['params'] : array();
		$extra_env    = isset( $context['environment'] ) && is_array( $context['environment'] ) ? $context['environment'] : array();

		$environment = array_merge( Context::environment(), Scrub::map( $extra_env ) );

		$clean_backtrace = array();
		foreach ( array_slice( $backtrace, 0, 100 ) as $line ) {
			if ( is_string( $line ) && '' !== trim( $line ) ) {
				$clean_backtrace[] = Scrub::truncate( $line, 300 );
			}
		}

		$payload = array(
			'timestamp'   => time(),
			'namespace'   => Scrub::truncate( $namespace, 100 ),
			'action'      => Scrub::truncate( $action, 200 ),
			'language'    => 'php',
			'error'       => array(
				'name'      => Scrub::truncate( $error_name, 200 ),
				'message'   => Scrub::truncate( $error_message, 2000 ),
				'backtrace' => $clean_backtrace,
			),
			'environment' => $environment,
			'params'      => Context::params( $extra_params ),
			'tags'        => Context::tags( $extra_tags ),
		);

		$revision = trim( (string) Settings::get( 'revision', '' ) );
		if ( '' !== $revision ) {
			$payload['revision'] = Scrub::truncate( $revision, 100 );
		}

		$breadcrumbs = $this->breadcrumbs->all();
		if ( ! empty( $breadcrumbs ) ) {
			$payload['breadcrumbs'] = $breadcrumbs;
		}

		return $payload;
	}

	/**
	 * Checks whether the circuit breaker transient is active.
	 */
	private function is_circuit_open(): bool {
		return false !== get_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT );
	}

	/**
	 * Checks whether an error matches any configured ignore patterns.
	 *
	 * @param string       $error_name    Error class/type.
	 * @param string       $error_message Error message.
	 * @param list<string> $backtrace     Stack trace lines.
	 */
	private function is_ignored( string $error_name, string $error_message, array $backtrace ): bool {
		$patterns = Settings::ignored_patterns();
		if ( empty( $patterns ) ) {
			return false;
		}

		$haystack = strtolower( $error_name . "\n" . $error_message . "\n" . ( $backtrace[0] ?? '' ) );

		foreach ( $patterns as $pattern ) {
			if ( false !== strpos( $haystack, strtolower( $pattern ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stores the last delivery outcome in a non-autoloaded option for diagnostics.
	 *
	 * @param array{sent: bool, status_code: int, message: string} $result     Delivery result.
	 * @param string                                               $error_name Reported error name.
	 */
	private function record_delivery_status( array $result, string $error_name ): void {
		$record = array(
			'timestamp'   => time(),
			'sent'        => (bool) $result['sent'],
			'status_code' => (int) $result['status_code'],
			'message'     => Scrub::truncate( (string) $result['message'], 250 ),
			'error_name'  => Scrub::truncate( $error_name, 100 ),
		);

		// Explicitly non-autoloaded ('no' / false) per wp-performance autoload guidelines.
		update_option( ETFA_LAST_DELIVERY_OPTION, $record, false );
	}
}
