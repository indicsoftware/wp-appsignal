<?php
/**
 * WP-CLI commands for diagnostics and testing AppSignal connectivity.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

use RuntimeException;
use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides `wp appsignal status` and `wp appsignal test` WP-CLI commands.
 */
final class CLI {

	/**
	 * AppSignal HTTP client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Error handler.
	 *
	 * @var Error_Handler
	 */
	private $error_handler;

	/**
	 * Registers WP-CLI commands.
	 *
	 * @param Client        $client        AppSignal HTTP client.
	 * @param Error_Handler $error_handler Error handler.
	 */
	public static function register( Client $client, Error_Handler $error_handler ): void {
		if ( ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		$instance = new self( $client, $error_handler );
		WP_CLI::add_command( 'appsignal', $instance );
	}

	/**
	 * Constructor.
	 *
	 * @param Client        $client        AppSignal HTTP client.
	 * @param Error_Handler $error_handler Error handler.
	 */
	public function __construct( Client $client, Error_Handler $error_handler ) {
		$this->client        = $client;
		$this->error_handler = $error_handler;
	}

	/**
	 * Displays current AppSignal error tracking configuration and delivery status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp appsignal status
	 *
	 * @subcommand status
	 */
	public function status(): void {
		$settings      = Settings::all();
		$last_delivery = get_option( ETFA_LAST_DELIVERY_OPTION, null );

		WP_CLI::line( 'Error Tracking for AppSignal v' . ETFA_VERSION );
		WP_CLI::line( 'PHP Tracking Ready:      ' . ( Settings::is_php_tracking_ready() ? 'yes' : 'no' ) );
		WP_CLI::line( 'Frontend Tracking Ready: ' . ( Settings::is_frontend_tracking_ready() ? 'yes' : 'no' ) );
		WP_CLI::line( 'Key Type:                ' . (string) $settings['key_type'] );
		WP_CLI::line( 'API Key:                 ' . ( '' !== (string) $settings['api_key'] ? Settings::mask_key( (string) $settings['api_key'] ) : '(not set)' ) );
		WP_CLI::line( 'App Name:                ' . (string) $settings['app_name'] );
		WP_CLI::line( 'Environment:             ' . (string) $settings['environment'] );
		WP_CLI::line( 'Revision:                ' . ( '' !== (string) $settings['revision'] ? (string) $settings['revision'] : '(not set)' ) );

		if ( is_array( $last_delivery ) ) {
			WP_CLI::line(
				sprintf(
					'Last Delivery:           %s (HTTP %d) - %s',
					! empty( $last_delivery['sent'] ) ? 'OK' : 'FAILED',
					isset( $last_delivery['status_code'] ) ? (int) $last_delivery['status_code'] : 0,
					isset( $last_delivery['message'] ) ? (string) $last_delivery['message'] : ''
				)
			);
		}
	}

	/**
	 * Sends a test exception to AppSignal and reports the HTTP response.
	 *
	 * ## OPTIONS
	 *
	 * [--message=<message>]
	 * : Custom test exception message.
	 *
	 * ## EXAMPLES
	 *
	 *     wp appsignal test
	 *     wp appsignal test --message="Smoke test after deploy"
	 *
	 * @param list<string>          $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named options.
	 * @subcommand test
	 */
	public function test( array $args, array $assoc_args ): void {
		unset( $args );

		$message = isset( $assoc_args['message'] ) && '' !== trim( $assoc_args['message'] )
			? sanitize_text_field( $assoc_args['message'] )
			: 'WP-CLI test error from Error Tracking for AppSignal on ' . home_url();

		$result = $this->error_handler->capture_exception(
			new RuntimeException( $message ),
			array(
				'action'    => 'WP-CLI#appsignal_test',
				'namespace' => 'cli',
				'force'     => true,
				'tags'      => array(
					'test_error' => 'true',
				),
			)
		);

		if ( $result['sent'] ) {
			WP_CLI::success( $result['message'] );
			return;
		}

		WP_CLI::error( $result['message'] );
	}
}
