<?php
/**
 * PHP exception, error, fatal shutdown, and WordPress hook error handler.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures PHP exceptions, runtime errors, fatal shutdowns, and WordPress failures.
 */
final class Error_Handler {

	/**
	 * Fatal PHP error types captured during shutdown.
	 */
	private const FATAL_ERRORS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

	/**
	 * AppSignal HTTP client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Previously registered PHP exception handler, if any.
	 *
	 * @var callable|null
	 */
	private $previous_exception_handler = null;

	/**
	 * Previously registered PHP error handler, if any.
	 *
	 * @var callable|null
	 */
	private $previous_error_handler = null;

	/**
	 * Tracks whether handlers are currently registered.
	 *
	 * @var bool
	 */
	private $registered = false;

	/**
	 * Constructor.
	 *
	 * @param Client $client AppSignal client instance.
	 */
	public function __construct( Client $client ) {
		$this->client = $client;
	}

	/**
	 * Registers configured PHP and WordPress error handlers.
	 */
	public function register(): void {
		if ( $this->registered || ! Settings::is_php_tracking_ready() ) {
			return;
		}

		$this->registered = true;

		if ( Settings::get( 'capture_exceptions', true ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			$this->previous_exception_handler = set_exception_handler( array( $this, 'handle_exception' ) );
		}

		$bitmask = Settings::error_levels_bitmask();
		if ( $bitmask > 0 ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			$this->previous_error_handler = set_error_handler( array( $this, 'handle_error' ), $bitmask );
		}

		if ( Settings::get( 'capture_fatal_errors', true ) ) {
			register_shutdown_function( array( $this, 'handle_shutdown' ) );
		}

		if ( Settings::get( 'capture_wp_mail_failed', true ) ) {
			add_action( 'wp_mail_failed', array( $this, 'handle_wp_mail_failed' ), 10, 1 );
		}
	}

	/**
	 * Captures a Throwable manually or from the uncaught exception handler.
	 *
	 * @param Throwable            $exception Exception or Error instance.
	 * @param array<string, mixed> $context   Optional context overrides (action, namespace, tags, params, force).
	 * @return array{sent: bool, status_code: int, message: string, payload?: array<string, mixed>}
	 */
	public function capture_exception( Throwable $exception, array $context = array() ): array {
		$backtrace = self::format_throwable_backtrace( $exception );
		$tags      = isset( $context['tags'] ) && is_array( $context['tags'] ) ? $context['tags'] : array();

		if ( ! isset( $tags['error_code'] ) && 0 !== (int) $exception->getCode() ) {
			$tags['error_code'] = (string) $exception->getCode();
		}

		$context['tags'] = $tags;

		return $this->client->send_error(
			get_class( $exception ),
			$exception->getMessage(),
			$backtrace,
			$context
		);
	}

	/**
	 * Captures an arbitrary error message manually.
	 *
	 * @param string               $message Message text.
	 * @param string               $name    Error type name (default: WordPressError).
	 * @param array<string, mixed> $context Optional context overrides.
	 * @return array{sent: bool, status_code: int, message: string, payload?: array<string, mixed>}
	 */
	public function capture_message( string $message, string $name = 'WordPressError', array $context = array() ): array {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$raw_trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 35 );
		$backtrace = self::format_debug_backtrace( $raw_trace, 1 );

		return $this->client->send_error( $name, $message, $backtrace, $context );
	}

	/**
	 * Uncaught exception handler callback.
	 *
	 * @param Throwable $exception Uncaught exception or Error.
	 */
	public function handle_exception( Throwable $exception ): void {
		$this->capture_exception(
			$exception,
			array(
				'tags' => array(
					'handled' => 'false',
				),
			)
		);

		if ( is_callable( $this->previous_exception_handler ) ) {
			call_user_func( $this->previous_exception_handler, $exception );
			return;
		}

		// Restore and rethrow so PHP / WordPress fatal error handling continues naturally.
		restore_exception_handler();
		throw $exception;
	}

	/**
	 * PHP runtime error handler callback.
	 *
	 * Respects PHP's error_reporting() and @ suppression operator across PHP 7.4 and 8.x.
	 *
	 * @param int    $severity Error level constant.
	 * @param string $message  Error message.
	 * @param string $file     Source filename.
	 * @param int    $line     Source line number.
	 * @return bool False to allow PHP's normal error handler to continue.
	 */
	public function handle_error( int $severity, string $message, string $file = '', int $line = 0 ): bool {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
		$reporting = error_reporting();

		// Respect @ error suppression operator (PHP 7.4 sets 0; PHP 8+ leaves only fatal mask).
		if ( 0 === ( $reporting & $severity ) ) {
			return $this->chain_previous_error_handler( $severity, $message, $file, $line );
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$raw_trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 35 );
		$backtrace = self::format_debug_backtrace( $raw_trace, 1 );

		$location = '' !== $file ? Scrub::strip_abspath( $file ) . ':' . $line : '';
		if ( '' !== $location && ( empty( $backtrace ) || 0 !== strpos( $backtrace[0], $location ) ) ) {
			array_unshift( $backtrace, $location );
		}

		$this->client->send_error(
			self::severity_name( $severity ),
			$message,
			$backtrace,
			array(
				'tags' => array(
					'php_severity' => self::severity_name( $severity ),
				),
			)
		);

		return $this->chain_previous_error_handler( $severity, $message, $file, $line );
	}

	/**
	 * Shutdown handler callback for capturing fatal PHP errors.
	 */
	public function handle_shutdown(): void {
		$last_error = error_get_last();
		if ( ! is_array( $last_error ) || ! isset( $last_error['type'] ) ) {
			return;
		}

		$severity = (int) $last_error['type'];
		if ( 0 === ( $severity & self::FATAL_ERRORS ) ) {
			return;
		}

		$file    = isset( $last_error['file'] ) ? (string) $last_error['file'] : '';
		$line    = isset( $last_error['line'] ) ? (int) $last_error['line'] : 0;
		$message = isset( $last_error['message'] ) ? (string) $last_error['message'] : 'Fatal PHP error';

		$backtrace = array();
		if ( '' !== $file ) {
			$backtrace[] = Scrub::strip_abspath( $file ) . ':' . $line;
		}

		$this->client->send_error(
			self::severity_name( $severity ),
			$message,
			$backtrace,
			array(
				'tags' => array(
					'fatal'        => 'true',
					'php_severity' => self::severity_name( $severity ),
				),
			)
		);
	}

	/**
	 * Captures WordPress mail delivery failures from the wp_mail_failed action.
	 *
	 * @param WP_Error $error Mail failure WP_Error instance.
	 */
	public function handle_wp_mail_failed( $error ): void {
		if ( ! ( $error instanceof WP_Error ) ) {
			return;
		}

		$data   = $error->get_error_data();
		$params = array();
		if ( is_array( $data ) && isset( $data['subject'] ) ) {
			$params['mail_subject'] = (string) $data['subject'];
		}

		$this->capture_message(
			$error->get_error_message(),
			'WPMailFailed',
			array(
				'params' => $params,
				'tags'   => array(
					'wp_error_code' => (string) $error->get_error_code(),
				),
			)
		);
	}

	/**
	 * Formats a Throwable's stack trace into AppSignal backtrace lines.
	 *
	 * @param Throwable $exception Throwable instance.
	 * @return list<string>
	 */
	public static function format_throwable_backtrace( Throwable $exception ): array {
		$lines = array();

		$file = $exception->getFile();
		$line = $exception->getLine();
		if ( '' !== $file ) {
			$lines[] = Scrub::strip_abspath( $file ) . ':' . $line;
		}

		foreach ( $exception->getTrace() as $frame ) {
			$lines[] = self::format_frame( $frame );
		}

		return $lines;
	}

	/**
	 * Formats a debug_backtrace() array into AppSignal backtrace lines.
	 *
	 * @param list<array<string, mixed>> $trace      Raw debug_backtrace frames.
	 * @param int                        $skip_count Initial frames to omit.
	 * @return list<string>
	 */
	public static function format_debug_backtrace( array $trace, int $skip_count = 0 ): array {
		$lines  = array();
		$frames = array_slice( $trace, max( 0, $skip_count ) );

		foreach ( $frames as $frame ) {
			$lines[] = self::format_frame( $frame );
		}

		return $lines;
	}

	/**
	 * Maps a PHP error constant to its canonical string name.
	 *
	 * @param int $severity PHP error level bit.
	 */
	public static function severity_name( int $severity ): string {
		$map = array(
			E_ERROR             => 'E_ERROR',
			E_WARNING           => 'E_WARNING',
			E_PARSE             => 'E_PARSE',
			E_NOTICE            => 'E_NOTICE',
			E_CORE_ERROR        => 'E_CORE_ERROR',
			E_CORE_WARNING      => 'E_CORE_WARNING',
			E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
			E_COMPILE_WARNING   => 'E_COMPILE_WARNING',
			E_USER_ERROR        => 'E_USER_ERROR',
			E_USER_WARNING      => 'E_USER_WARNING',
			E_USER_NOTICE       => 'E_USER_NOTICE',
			E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
			E_DEPRECATED        => 'E_DEPRECATED',
			E_USER_DEPRECATED   => 'E_USER_DEPRECATED',
		);

		if ( defined( 'E_STRICT' ) && E_STRICT === $severity ) {
			return 'E_STRICT';
		}

		return $map[ $severity ] ?? 'PHP_ERROR_' . $severity;
	}

	/**
	 * Formats a single stack frame in "relative/file.php:line:in `Class::method`" style.
	 *
	 * @param array<string, mixed> $frame Stack frame array.
	 */
	private static function format_frame( array $frame ): string {
		$file     = isset( $frame['file'] ) && is_string( $frame['file'] )
			? Scrub::strip_abspath( $frame['file'] )
			: '[internal]';
		$line     = isset( $frame['line'] ) ? (int) $frame['line'] : 0;
		$class    = isset( $frame['class'] ) && is_string( $frame['class'] ) ? $frame['class'] : '';
		$type     = isset( $frame['type'] ) && is_string( $frame['type'] ) ? $frame['type'] : '';
		$function = isset( $frame['function'] ) && is_string( $frame['function'] ) ? $frame['function'] : '';

		$callable = $class . $type . $function;
		$location = $line > 0 ? $file . ':' . $line : $file;

		if ( '' !== $callable ) {
			return $location . ":in `{$callable}`";
		}

		return $location;
	}

	/**
	 * Invokes the previously registered error handler if one existed.
	 *
	 * @param int    $severity Error level.
	 * @param string $message  Error message.
	 * @param string $file     Source filename.
	 * @param int    $line     Source line number.
	 */
	private function chain_previous_error_handler( int $severity, string $message, string $file, int $line ): bool {
		if ( is_callable( $this->previous_error_handler ) ) {
			return (bool) call_user_func( $this->previous_error_handler, $severity, $message, $file, $line );
		}

		return false;
	}
}
