<?php
/**
 * Public developer helper functions for themes and plugins.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports a caught Throwable to AppSignal.
 *
 * @param Throwable            $exception Exception or Error instance.
 * @param array<string, mixed> $context   Optional context overrides (action, namespace, tags, params, environment).
 * @return array{sent: bool, status_code: int, message: string, payload?: array<string, mixed>}
 */
function etfa_capture_exception( Throwable $exception, array $context = array() ): array {
	return ErrorTrackingForAppSignal\Plugin::instance()->error_handler()->capture_exception( $exception, $context );
}

/**
 * Reports a custom error message to AppSignal.
 *
 * @param string               $message Error message text.
 * @param string               $name    Error type/class name (default: WordPressError).
 * @param array<string, mixed> $context Optional context overrides (action, namespace, tags, params, environment).
 * @return array{sent: bool, status_code: int, message: string, payload?: array<string, mixed>}
 */
function etfa_capture_message( string $message, string $name = 'WordPressError', array $context = array() ): array {
	return ErrorTrackingForAppSignal\Plugin::instance()->error_handler()->capture_message( $message, $name, $context );
}

/**
 * Records a custom breadcrumb for the current PHP request.
 *
 * @param string               $category Breadcrumb category (e.g. "checkout", "api").
 * @param string               $action   Short action identifier.
 * @param string               $message  Optional detail message.
 * @param array<string, mixed> $metadata Optional metadata key-value pairs.
 */
function etfa_add_breadcrumb( string $category, string $action, string $message = '', array $metadata = array() ): void {
	ErrorTrackingForAppSignal\Plugin::instance()->breadcrumbs()->add( $category, $action, $message, $metadata );
}
