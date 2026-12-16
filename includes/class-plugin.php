<?php
/**
 * Main plugin orchestrator and hook loader.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

use ErrorTrackingForAppSignal\Admin\Settings_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates plugin services and registers hooks cleanly.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Breadcrumbs collector.
	 *
	 * @var Breadcrumbs
	 */
	private $breadcrumbs;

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
	 * Frontend JS tracker.
	 *
	 * @var Frontend_Tracker
	 */
	private $frontend_tracker;

	/**
	 * Returns the singleton plugin instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->breadcrumbs      = new Breadcrumbs();
		$this->client           = new Client( $this->breadcrumbs );
		$this->error_handler    = new Error_Handler( $this->client );
		$this->frontend_tracker = new Frontend_Tracker();
	}

	/**
	 * Boots plugin modules and registers WordPress hooks.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Register error handlers and breadcrumbs only when configured and enabled.
		if ( Settings::is_php_tracking_ready() ) {
			$this->breadcrumbs->register_hooks();
			$this->error_handler->register();
		}

		// Allow third-party code to trigger manual reporting via action hooks.
		add_action( 'etfa_capture_exception', array( $this, 'handle_capture_exception_action' ), 10, 2 );
		add_action( 'etfa_add_breadcrumb', array( $this->breadcrumbs, 'add' ), 10, 4 );

		// Register optional browser JavaScript error tracking.
		$this->frontend_tracker->register_hooks();

		// Load admin-only UI and diagnostics behind is_admin().
		if ( is_admin() ) {
			$settings_page = new Settings_Page( $this->client, $this->error_handler );
			$settings_page->register_hooks();
		}

		// Register WP-CLI commands when running under WP-CLI.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			CLI::register( $this->client, $this->error_handler );
		}
	}

	/**
	 * Action hook callback for etfa_capture_exception.
	 *
	 * @param \Throwable           $exception Throwable to report.
	 * @param array<string, mixed> $context   Optional context overrides.
	 */
	public function handle_capture_exception_action( \Throwable $exception, array $context = array() ): void {
		$this->error_handler->capture_exception( $exception, $context );
	}

	/**
	 * Returns the breadcrumbs collector.
	 */
	public function breadcrumbs(): Breadcrumbs {
		return $this->breadcrumbs;
	}

	/**
	 * Returns the AppSignal HTTP client.
	 */
	public function client(): Client {
		return $this->client;
	}

	/**
	 * Returns the error handler.
	 */
	public function error_handler(): Error_Handler {
		return $this->error_handler;
	}
}
