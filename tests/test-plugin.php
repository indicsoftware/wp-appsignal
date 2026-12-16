<?php
/**
 * Integration and unit verification suite for Error Tracking for AppSignal.
 *
 * Can be executed inside a live WordPress runtime (such as WordPress Playground CLI
 * or WP-CLI `wp eval-file tests/test-plugin.php`).
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

use ErrorTrackingForAppSignal\Breadcrumbs;
use ErrorTrackingForAppSignal\Client;
use ErrorTrackingForAppSignal\Error_Handler;
use ErrorTrackingForAppSignal\Frontend_Tracker;
use ErrorTrackingForAppSignal\Plugin;
use ErrorTrackingForAppSignal\Scrub;
use ErrorTrackingForAppSignal\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "This test script must be executed inside WordPress (e.g. via WP-CLI or WordPress Playground).\n" );
	exit( 1 );
}

$etfa_test_failures = 0;
$etfa_test_passes   = 0;

/**
 * Simple assertion helper.
 *
 * @param bool   $condition Expected true condition.
 * @param string $label     Test description.
 */
function etfa_assert( bool $condition, string $label ): void {
	global $etfa_test_failures, $etfa_test_passes;

	if ( $condition ) {
		++$etfa_test_passes;
		echo "[PASS] {$label}\n";
		return;
	}

	++$etfa_test_failures;
	echo "[FAIL] {$label}\n";
}

// 1. Verify plugin constants and activation defaults.
etfa_assert( defined( 'ETFA_VERSION' ) && '1.1.0' === ETFA_VERSION, 'ETFA_VERSION is defined as 1.1.0' );
etfa_assert( false === Settings::is_php_tracking_ready(), 'PHP error tracking is disabled by default (Guideline 7)' );
etfa_assert( false === Settings::is_frontend_tracking_ready(), 'Browser JS tracking is disabled by default (Guideline 7)' );

// 2. Verify Settings sanitization and key preservation.
$sanitized = Settings::sanitize(
	array(
		'enabled'                => '1',
		'key_type'               => 'organization',
		'api_key'                => 'org-secret-push-key-123456',
		'app_name'               => 'My Test App',
		'environment'            => 'staging',
		'revision'               => 'abc123def',
		'capture_exceptions'     => '1',
		'capture_fatal_errors'   => '1',
		'capture_warnings'       => '1',
		'capture_notices'        => '',
		'max_errors_per_request' => '999', // Should clamp to 50.
		'ignored_patterns'       => "IgnoredException\nthird-party/noise.php",
		'frontend_enabled'       => '1',
		'frontend_api_key'       => 'fe-public-key-987654',
	)
);
update_option( ETFA_OPTION_NAME, $sanitized );
Settings::flush_cache();

etfa_assert( true === $sanitized['enabled'], 'Sanitize enables PHP tracking when checked' );
etfa_assert( 50 === $sanitized['max_errors_per_request'], 'Sanitize clamps max_errors_per_request to 50' );
etfa_assert( true === Settings::is_php_tracking_ready(), 'PHP tracking is ready after saving org key + app_name + environment' );
etfa_assert( true === Settings::is_frontend_tracking_ready(), 'Frontend JS tracking is ready after saving front-end key' );
etfa_assert( 'org-******************3456' === Settings::mask_key( 'org-secret-push-key-123456' ), 'API key masking preserves first/last 4 chars' );

// Leaving api_key blank preserves existing saved key.
$preserved = Settings::sanitize(
	array(
		'enabled'  => '1',
		'key_type' => 'organization',
		'api_key'  => '',
		'app_name' => 'My Test App',
	)
);
etfa_assert( 'org-secret-push-key-123456' === $preserved['api_key'], 'Blank API key submission preserves existing key' );

// 3. Verify Scrub utility.
$scrubbed = Scrub::map(
	array(
		'user_password' => 'supersecret',
		'api_key'       => 'secret123',
		'nested'        => array(
			'auth_token' => 'tok_live_999',
			'safe'       => 'hello',
		),
		'page'          => '2',
	)
);
etfa_assert( Scrub::REDACTED === $scrubbed['user_password'], 'Scrub redacts password keys' );
etfa_assert( Scrub::REDACTED === $scrubbed['api_key'], 'Scrub redacts api_key keys' );
etfa_assert( false !== strpos( $scrubbed['nested'], '[FILTERED]' ) && false === strpos( $scrubbed['nested'], 'tok_live_999' ), 'Scrub recursively redacts nested secrets' );
etfa_assert( '2' === $scrubbed['page'], 'Scrub keeps safe scalar values intact' );
etfa_assert( 'wp-content/plugins/demo.php' === Scrub::strip_abspath( ABSPATH . 'wp-content/plugins/demo.php' ), 'Scrub strips ABSPATH cleanly' );

// 4. Verify Breadcrumbs ring buffer limit (max 20).
$breadcrumbs = new Breadcrumbs();
for ( $i = 1; $i <= 25; $i++ ) {
	$breadcrumbs->add( 'test', 'step_' . $i, 'Message ' . $i, array( 'token' => 'secret' ) );
}
$all_crumbs = $breadcrumbs->all();
etfa_assert( 20 === count( $all_crumbs ), 'Breadcrumbs caps items at 20' );
etfa_assert( 'step_6' === $all_crumbs[0]['action'], 'Breadcrumbs drops oldest entries first (FIFO ring buffer)' );
etfa_assert( Scrub::REDACTED === $all_crumbs[0]['metadata']['token'], 'Breadcrumbs scrubs sensitive metadata' );

// 5. Verify Client endpoint construction and mocked HTTP delivery.
$client = new Client( $breadcrumbs );
$org_url = $client->build_endpoint_url();
etfa_assert(
	false !== strpos( $org_url, 'https://appsignal-endpoint.net/errors' )
	&& false !== strpos( $org_url, 'api_key=org-secret-push-key-123456' )
	&& false !== strpos( $org_url, 'name=My%20Test%20App' )
	&& false !== strpos( $org_url, 'environment=staging' ),
	'Org Push API key endpoint includes api_key, name, and environment'
);

$captured_requests = array();
$mock_http = static function ( $preempt, array $parsed_args, string $url ) use ( &$captured_requests ) {
	if ( false === strpos( $url, 'appsignal-endpoint.net/errors' ) ) {
		return $preempt;
	}

	$captured_requests[] = array(
		'url'  => $url,
		'args' => $parsed_args,
	);

	return array(
		'headers'  => array(),
		'body'     => 'ok',
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
};

add_filter( 'pre_http_request', $mock_http, 10, 3 );

$handler = new Error_Handler( $client );
$ex      = new RuntimeException( 'Database pool exhausted', 503 );
$res1    = $handler->capture_exception( $ex, array( 'tags' => array( 'component' => 'db' ) ) );
$res2    = $handler->capture_exception( $ex, array( 'tags' => array( 'component' => 'db' ) ) );

etfa_assert( true === $res1['sent'] && 200 === $res1['status_code'], 'First exception sends successfully to AppSignal endpoint' );
etfa_assert( false === $res2['sent'], 'Identical exception in same request is deduplicated' );
etfa_assert( 1 === count( $captured_requests ), 'Exactly 1 HTTP request was dispatched for duplicate errors' );

$decoded_payload = json_decode( (string) $captured_requests[0]['args']['body'], true );
etfa_assert( is_array( $decoded_payload ), 'Request body is valid JSON' );
etfa_assert( 'RuntimeException' === ( $decoded_payload['error']['name'] ?? '' ), 'Payload error.name matches exception class' );
etfa_assert( 'Database pool exhausted' === ( $decoded_payload['error']['message'] ?? '' ), 'Payload error.message matches exception message' );
etfa_assert( ! empty( $decoded_payload['error']['backtrace'] ), 'Payload includes non-empty backtrace' );
etfa_assert( 'php' === ( $decoded_payload['language'] ?? '' ), 'Payload language is php' );
etfa_assert( 'abc123def' === ( $decoded_payload['revision'] ?? '' ), 'Payload includes configured revision' );
etfa_assert( 20 === count( $decoded_payload['breadcrumbs'] ?? array() ), 'Payload includes recorded breadcrumbs' );
etfa_assert( '503' === ( $decoded_payload['tags']['error_code'] ?? '' ), 'Payload tags include non-zero exception code' );

// Ignored pattern check.
$ignored_res = $handler->capture_exception( new RuntimeException( 'Triggered IgnoredException in widget' ) );
etfa_assert( false === $ignored_res['sent'], 'Ignored error pattern suppresses sending' );

// Public helper function check.
$helper_res = etfa_capture_message( 'Manual alert message', 'CustomAlert' );
etfa_assert( true === $helper_res['sent'], 'Public helper etfa_capture_message dispatches error' );

remove_filter( 'pre_http_request', $mock_http, 10 );

// 6. Verify circuit breaker triggers on HTTP 401.
$mock_401 = static function ( $preempt, array $parsed_args, string $url ) {
	unset( $parsed_args );
	if ( false === strpos( $url, 'appsignal-endpoint.net/errors' ) ) {
		return $preempt;
	}
	return array(
		'headers'  => array(),
		'body'     => 'unauthorized',
		'response' => array(
			'code'    => 401,
			'message' => 'Unauthorized',
		),
		'cookies'  => array(),
		'filename' => null,
	);
};
add_filter( 'pre_http_request', $mock_401, 10, 3 );
$res_401     = $handler->capture_message( 'Auth failure probe', 'AuthProbe' );
$res_blocked = $handler->capture_message( 'Should be blocked by circuit breaker', 'BlockedProbe' );
remove_filter( 'pre_http_request', $mock_401, 10 );

etfa_assert( false === $res_401['sent'] && 401 === $res_401['status_code'], 'HTTP 401 returns failed status' );
etfa_assert( false !== get_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT ), 'HTTP 401 opens circuit breaker transient' );
etfa_assert( false === $res_blocked['sent'] && 0 === $res_blocked['status_code'], 'Circuit breaker blocks subsequent calls without HTTP request' );

// 7. Verify Frontend Tracker enqueues locally bundled @appsignal/browser SDK and initializer with dedicated Front-end key (not server key).
$frontend = new Frontend_Tracker();
$frontend->enqueue_tracker();
etfa_assert( wp_script_is( Frontend_Tracker::SDK_HANDLE, 'enqueued' ), '@appsignal/browser UMD SDK script is enqueued when enabled' );
etfa_assert( wp_script_is( Frontend_Tracker::SCRIPT_HANDLE, 'enqueued' ), 'Frontend tracker initializer script is enqueued when enabled' );
$inline_scripts = wp_scripts()->get_data( Frontend_Tracker::SCRIPT_HANDLE, 'before' );
$inline_joined  = is_array( $inline_scripts ) ? implode( "\n", $inline_scripts ) : '';
etfa_assert( false !== strpos( $inline_joined, 'fe-public-key-987654' ), 'Frontend inline config contains dedicated Front-end API key' );
etfa_assert( false !== strpos( $inline_joined, 'https:\/\/appsignal-endpoint.net' ) || false !== strpos( $inline_joined, 'https://appsignal-endpoint.net' ), 'Frontend inline config sets AppSignal Browser ingestion endpoint' );
etfa_assert( false !== strpos( $inline_joined, '"routeTemplate"' ), 'Frontend inline config includes normalized routeTemplate' );
etfa_assert( false === strpos( $inline_joined, 'org-secret-push-key-123456' ), 'Frontend inline config NEVER exposes server Push API key' );

// 7b. Verify Settings API registration and admin page render without notices for admin user.
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
$settings_page = new \ErrorTrackingForAppSignal\Admin\Settings_Page( $client, $handler );
$settings_page->register_settings();
ob_start();
$settings_page->render_page();
$settings_html = (string) ob_get_clean();
etfa_assert( false !== strpos( $settings_html, 'Error Tracking for AppSignal' ), 'Admin settings page renders heading cleanly' );
etfa_assert( false !== strpos( $settings_html, 'etfa-send-test-error' ), 'Admin settings page renders Send Test Error button' );
etfa_assert( false === strpos( $settings_html, 'org-secret-push-key-123456' ), 'Admin settings page NEVER echoes raw saved API key in HTML' );

// 8. Verify uninstall.php cleans up all plugin options and transients.
define( 'WP_UNINSTALL_PLUGIN', ETFA_PLUGIN_BASENAME );
require ETFA_PLUGIN_DIR . 'uninstall.php';
etfa_assert( false === get_option( ETFA_OPTION_NAME, false ), 'uninstall.php deletes etfa_settings option' );
etfa_assert( false === get_option( ETFA_LAST_DELIVERY_OPTION, false ), 'uninstall.php deletes etfa_last_delivery option' );
etfa_assert( false === get_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT ), 'uninstall.php deletes circuit breaker transient' );

echo "\nSummary: {$etfa_test_passes} passed, {$etfa_test_failures} failed.\n";

if ( $etfa_test_failures > 0 ) {
	exit( 1 );
}
