<?php
/**
 * WordPress Admin Settings Page using the Settings API.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal\Admin;

use ErrorTrackingForAppSignal\Client;
use ErrorTrackingForAppSignal\Error_Handler;
use ErrorTrackingForAppSignal\Settings;
use RuntimeException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and manages the Settings -> AppSignal screen and test connection handler.
 */
final class Settings_Page {

	/**
	 * Settings page slug.
	 */
	public const PAGE_SLUG = 'error-tracking-for-appsignal';

	/**
	 * Settings group name.
	 */
	public const OPTION_GROUP = 'etfa_settings_group';

	/**
	 * AJAX action for sending a test error.
	 */
	public const AJAX_TEST_ACTION = 'etfa_send_test_error';

	/**
	 * Nonce action for the test error AJAX endpoint.
	 */
	public const TEST_NONCE_ACTION = 'etfa_send_test_error_nonce';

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
	 * Constructor.
	 *
	 * @param Client        $client        AppSignal client instance.
	 * @param Error_Handler $error_handler Error handler instance.
	 */
	public function __construct( Client $client, Error_Handler $error_handler ) {
		$this->client        = $client;
		$this->error_handler = $error_handler;
	}

	/**
	 * Registers admin-only hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_TEST_ACTION, array( $this, 'handle_ajax_test_error' ) );
		add_filter( 'plugin_action_links_' . ETFA_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Adds the Settings -> AppSignal submenu page.
	 */
	public function register_menu(): void {
		add_options_page(
			__( 'Error Tracking for AppSignal', 'error-tracking-for-appsignal' ),
			__( 'AppSignal', 'error-tracking-for-appsignal' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Adds a Settings link on the Installed Plugins screen.
	 *
	 * @param list<string> $links Existing plugin action links.
	 * @return list<string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Settings', 'error-tracking-for-appsignal' )
			)
		);

		return $links;
	}

	/**
	 * Enqueues admin assets strictly on this plugin's own settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'etfa-admin-settings',
			ETFA_PLUGIN_URL . 'assets/css/admin-settings.css',
			array(),
			ETFA_VERSION
		);

		wp_enqueue_script(
			'etfa-admin-settings',
			ETFA_PLUGIN_URL . 'assets/js/admin-settings.js',
			array(),
			ETFA_VERSION,
			true
		);

		wp_add_inline_script(
			'etfa-admin-settings',
			'window.etfaAdminSettings = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'action'  => self::AJAX_TEST_ACTION,
					'nonce'   => wp_create_nonce( self::TEST_NONCE_ACTION ),
					'i18n'    => array(
						'sending'     => __( 'Sending test error to AppSignal...', 'error-tracking-for-appsignal' ),
						'networkFail' => __( 'Network error while attempting to send the test error.', 'error-tracking-for-appsignal' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Registers settings, sections, and fields via the WordPress Settings API.
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			ETFA_OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		// Section 1: Connection & Authentication.
		add_settings_section(
			'etfa_connection_section',
			__( 'Connection & Authentication', 'error-tracking-for-appsignal' ),
			array( $this, 'render_connection_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'etfa_enabled',
			__( 'Enable PHP Error Tracking', 'error-tracking-for-appsignal' ),
			array( $this, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section',
			array(
				'key'         => 'enabled',
				'label'       => __( 'Send captured PHP errors and exceptions to AppSignal', 'error-tracking-for-appsignal' ),
				'description' => __( 'No data is sent to AppSignal until you enable this option and enter valid credentials.', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_key_type',
			__( 'API Key Type', 'error-tracking-for-appsignal' ),
			array( $this, 'render_key_type_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section'
		);

		add_settings_field(
			'etfa_api_key',
			__( 'AppSignal API Key', 'error-tracking-for-appsignal' ),
			array( $this, 'render_secret_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section',
			array(
				'key'         => 'api_key',
				'clear_key'   => 'clear_api_key',
				'constant'    => 'ETFA_API_KEY',
				'description' => __( 'Find your Push API key or Front-end API key in AppSignal under App Settings -> Push & Deploy.', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_app_name',
			__( 'Application Name', 'error-tracking-for-appsignal' ),
			array( $this, 'render_text_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section',
			array(
				'key'         => 'app_name',
				'constant'    => 'ETFA_APP_NAME',
				'description' => __( 'Required for Organization-level Push API keys. Must match an existing application name in AppSignal.', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_environment',
			__( 'Environment', 'error-tracking-for-appsignal' ),
			array( $this, 'render_text_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section',
			array(
				'key'         => 'environment',
				'constant'    => 'ETFA_ENVIRONMENT',
				'description' => __( 'Required for Organization-level Push API keys (for example: production, staging, development). Defaults to wp_get_environment_type().', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_revision',
			__( 'Deployment Revision', 'error-tracking-for-appsignal' ),
			array( $this, 'render_text_field' ),
			self::PAGE_SLUG,
			'etfa_connection_section',
			array(
				'key'         => 'revision',
				'constant'    => 'ETFA_REVISION',
				'description' => __( 'Optional Git commit SHA or release tag to group errors by deployment.', 'error-tracking-for-appsignal' ),
			)
		);

		// Section 2: PHP Error Capture.
		add_settings_section(
			'etfa_capture_section',
			__( 'PHP Error Capture', 'error-tracking-for-appsignal' ),
			array( $this, 'render_capture_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'etfa_capture_levels',
			__( 'Captured Error Types', 'error-tracking-for-appsignal' ),
			array( $this, 'render_capture_levels_field' ),
			self::PAGE_SLUG,
			'etfa_capture_section'
		);

		add_settings_field(
			'etfa_max_errors_per_request',
			__( 'Max Errors Per Request', 'error-tracking-for-appsignal' ),
			array( $this, 'render_number_field' ),
			self::PAGE_SLUG,
			'etfa_capture_section',
			array(
				'key'         => 'max_errors_per_request',
				'min'         => 1,
				'max'         => 50,
				'description' => __( 'Caps outbound HTTP requests per PHP execution to prevent cascading slowdowns (1-50).', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_ignored_patterns',
			__( 'Ignored Error Patterns', 'error-tracking-for-appsignal' ),
			array( $this, 'render_textarea_field' ),
			self::PAGE_SLUG,
			'etfa_capture_section',
			array(
				'key'         => 'ignored_patterns',
				'rows'        => 4,
				'description' => __( 'One case-insensitive substring per line. Errors whose class, message, or top stack frame match any line are skipped.', 'error-tracking-for-appsignal' ),
			)
		);

		// Section 3: Privacy & Context.
		add_settings_section(
			'etfa_privacy_section',
			__( 'Privacy & Context', 'error-tracking-for-appsignal' ),
			array( $this, 'render_privacy_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'etfa_scrub_keys',
			__( 'Scrubbed Parameter Keys', 'error-tracking-for-appsignal' ),
			array( $this, 'render_textarea_field' ),
			self::PAGE_SLUG,
			'etfa_privacy_section',
			array(
				'key'         => 'scrub_keys',
				'rows'        => 5,
				'description' => __( 'One key substring per line. Matching keys in parameters, tags, and breadcrumbs are replaced with [FILTERED].', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_include_user_context',
			__( 'User Context', 'error-tracking-for-appsignal' ),
			array( $this, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'etfa_privacy_section',
			array(
				'key'         => 'include_user_context',
				'label'       => __( 'Attach logged-in user ID and primary role as tags (no email or IP address is ever sent)', 'error-tracking-for-appsignal' ),
				'description' => __( 'Disabled by default for data minimization.', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_track_breadcrumbs',
			__( 'WordPress Breadcrumbs', 'error-tracking-for-appsignal' ),
			array( $this, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'etfa_privacy_section',
			array(
				'key'         => 'track_breadcrumbs',
				'label'       => __( 'Collect lightweight WordPress lifecycle and failed HTTP request breadcrumbs', 'error-tracking-for-appsignal' ),
				'description' => '',
			)
		);

		// Section 4: Browser JavaScript Error Tracking.
		add_settings_section(
			'etfa_frontend_section',
			__( 'Browser JavaScript Error Tracking (Optional)', 'error-tracking-for-appsignal' ),
			array( $this, 'render_frontend_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'etfa_frontend_enabled',
			__( 'Enable Browser JS Monitoring', 'error-tracking-for-appsignal' ),
			array( $this, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'etfa_frontend_section',
			array(
				'key'         => 'frontend_enabled',
				'label'       => __( 'Load the locally bundled @appsignal/browser SDK in visitor browsers', 'error-tracking-for-appsignal' ),
				'description' => __( 'Collects uncaught JS errors, automatic breadcrumbs, and Core Web Vitals using your Front-end API key below. Never uses your server Push API key. Note: @appsignal/browser stores a random visitor ID in localStorage between visits, which your privacy notice should mention.', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_frontend_api_key',
			__( 'Front-end API Key', 'error-tracking-for-appsignal' ),
			array( $this, 'render_secret_field' ),
			self::PAGE_SLUG,
			'etfa_frontend_section',
			array(
				'key'         => 'frontend_api_key',
				'clear_key'   => 'clear_frontend_api_key',
				'constant'    => 'ETFA_FRONTEND_API_KEY',
				'description' => __( 'Public Front-end API key from AppSignal (Settings -> Push & Deploy -> Front-end error monitoring).', 'error-tracking-for-appsignal' ),
			)
		);

		add_settings_field(
			'etfa_frontend_track_admin',
			__( 'Track WP-Admin JS Errors', 'error-tracking-for-appsignal' ),
			array( $this, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'etfa_frontend_section',
			array(
				'key'         => 'frontend_track_admin',
				'label'       => __( 'Also load the browser JavaScript error tracker on wp-admin screens', 'error-tracking-for-appsignal' ),
				'description' => '',
			)
		);

		add_settings_field(
			'etfa_frontend_max_errors',
			__( 'Max JS Errors Per Page View', 'error-tracking-for-appsignal' ),
			array( $this, 'render_number_field' ),
			self::PAGE_SLUG,
			'etfa_frontend_section',
			array(
				'key'         => 'frontend_max_errors',
				'min'         => 1,
				'max'         => 25,
				'description' => __( 'Maximum number of browser errors sent per page load (1-25).', 'error-tracking-for-appsignal' ),
			)
		);
	}

	/**
	 * Renders the full settings page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'error-tracking-for-appsignal' ) );
		}

		$is_php_ready      = Settings::is_php_tracking_ready();
		$is_frontend_ready = Settings::is_frontend_tracking_ready();
		$last_delivery     = get_option( ETFA_LAST_DELIVERY_OPTION, null );
		$circuit_breaker   = get_transient( ETFA_CIRCUIT_BREAKER_TRANSIENT );
		?>
		<div class="wrap etfa-settings-wrap">
			<h1><?php esc_html_e( 'Error Tracking for AppSignal', 'error-tracking-for-appsignal' ); ?></h1>

			<div class="etfa-status-grid">
				<div class="etfa-card">
					<h2><?php esc_html_e( 'Status Summary', 'error-tracking-for-appsignal' ); ?></h2>
					<ul class="etfa-status-list">
						<li>
							<strong><?php esc_html_e( 'PHP Error Tracking:', 'error-tracking-for-appsignal' ); ?></strong>
							<?php if ( $is_php_ready ) : ?>
								<span class="etfa-badge etfa-badge-active"><?php esc_html_e( 'Active', 'error-tracking-for-appsignal' ); ?></span>
							<?php else : ?>
								<span class="etfa-badge etfa-badge-inactive"><?php esc_html_e( 'Inactive', 'error-tracking-for-appsignal' ); ?></span>
							<?php endif; ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Browser JS Tracking:', 'error-tracking-for-appsignal' ); ?></strong>
							<?php if ( $is_frontend_ready ) : ?>
								<span class="etfa-badge etfa-badge-active"><?php esc_html_e( 'Active', 'error-tracking-for-appsignal' ); ?></span>
							<?php else : ?>
								<span class="etfa-badge etfa-badge-inactive"><?php esc_html_e( 'Inactive', 'error-tracking-for-appsignal' ); ?></span>
							<?php endif; ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Environment:', 'error-tracking-for-appsignal' ); ?></strong>
							<code><?php echo esc_html( (string) Settings::get( 'environment', 'production' ) ); ?></code>
						</li>
						<li>
							<strong><?php esc_html_e( 'Runtime:', 'error-tracking-for-appsignal' ); ?></strong>
							<code><?php echo esc_html( 'PHP ' . PHP_VERSION . ' / WordPress ' . get_bloginfo( 'version' ) ); ?></code>
						</li>
					</ul>

					<?php if ( is_array( $circuit_breaker ) ) : ?>
						<div class="notice notice-warning inline">
							<p>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: HTTP status code that triggered backoff */
										__( 'Delivery temporarily paused for 2 minutes after AppSignal returned HTTP %d. Saving settings resets this backoff.', 'error-tracking-for-appsignal' ),
										isset( $circuit_breaker['status_code'] ) ? (int) $circuit_breaker['status_code'] : 0
									)
								);
								?>
							</p>
						</div>
					<?php endif; ?>

					<?php if ( is_array( $last_delivery ) ) : ?>
						<p class="etfa-last-delivery">
							<strong><?php esc_html_e( 'Last Delivery:', 'error-tracking-for-appsignal' ); ?></strong>
							<?php
							echo esc_html(
								sprintf(
									'%s — %s (%s)',
									isset( $last_delivery['error_name'] ) ? (string) $last_delivery['error_name'] : 'Error',
									isset( $last_delivery['message'] ) ? (string) $last_delivery['message'] : '',
									isset( $last_delivery['timestamp'] )
										? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last_delivery['timestamp'] )
										: ''
								)
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<div class="etfa-card">
					<h2><?php esc_html_e( 'Verify Connection', 'error-tracking-for-appsignal' ); ?></h2>
					<p>
						<?php esc_html_e( 'Save your settings first, then send a test exception to confirm AppSignal accepts reports from this site.', 'error-tracking-for-appsignal' ); ?>
					</p>
					<p>
						<button type="button" class="button button-secondary" id="etfa-send-test-error">
							<?php esc_html_e( 'Send Test Error to AppSignal', 'error-tracking-for-appsignal' ); ?>
						</button>
					</p>
					<div id="etfa-test-error-result" class="etfa-test-result" role="status" aria-live="polite"></div>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Handles the admin AJAX request to send a test exception to AppSignal.
	 */
	public function handle_ajax_test_error(): void {
		check_ajax_referer( self::TEST_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Insufficient permissions.', 'error-tracking-for-appsignal' ),
				),
				403
			);
		}

		$exception = new RuntimeException(
			'Test error from Error Tracking for AppSignal on ' . home_url()
		);

		$result = $this->error_handler->capture_exception(
			$exception,
			array(
				'action'    => 'Admin#etfa_connection_test',
				'namespace' => 'admin',
				'force'     => true,
				'tags'      => array(
					'test_error' => 'true',
				),
			)
		);

		if ( $result['sent'] ) {
			wp_send_json_success(
				array(
					'status_code' => $result['status_code'],
					'message'     => $result['message'],
				)
			);
		}

		wp_send_json_error(
			array(
				'status_code' => $result['status_code'],
				'message'     => $result['message'],
			),
			400
		);
	}

	/**
	 * Connection section intro text.
	 */
	public function render_connection_section_intro(): void {
		echo '<p>' . esc_html__( 'Configure how this site authenticates with AppSignal’s Public Errors Endpoint (https://appsignal-endpoint.net/errors). Credentials may also be defined in wp-config.php via ETFA_API_KEY, ETFA_APP_NAME, ETFA_ENVIRONMENT, and ETFA_REVISION.', 'error-tracking-for-appsignal' ) . '</p>';
	}

	/**
	 * PHP capture section intro text.
	 */
	public function render_capture_section_intro(): void {
		echo '<p>' . esc_html__( 'Choose which PHP exceptions, fatal errors, and runtime severities are reported to AppSignal.', 'error-tracking-for-appsignal' ) . '</p>';
	}

	/**
	 * Privacy section intro text.
	 */
	public function render_privacy_section_intro(): void {
		echo '<p>' . esc_html__( 'Raw POST request bodies, passwords, nonces, and tokens are never sent. Customize additional keys to redact below.', 'error-tracking-for-appsignal' ) . '</p>';
	}

	/**
	 * Frontend JS section intro text.
	 */
	public function render_frontend_section_intro(): void {
		echo '<p>' . esc_html__( 'Optionally capture browser JavaScript errors, unhandled Promise rejections, automatic breadcrumbs, and Core Web Vitals using the locally bundled @appsignal/browser SDK (browser namespace). May also be configured via ETFA_FRONTEND_ENABLED, ETFA_FRONTEND_API_KEY, and ETFA_FRONTEND_TRACK_ADMIN in wp-config.php. If your site uses a Content-Security-Policy header, allow https://appsignal-endpoint.net in connect-src.', 'error-tracking-for-appsignal' ) . '</p>';
	}

	/**
	 * Renders the API key type radio/select field.
	 */
	public function render_key_type_field(): void {
		$value    = (string) Settings::get( 'key_type', Settings::KEY_TYPE_ORG );
		$disabled = Settings::is_constant_defined( 'key_type' );
		?>
		<select name="<?php echo esc_attr( ETFA_OPTION_NAME . '[key_type]' ); ?>" id="etfa_key_type" <?php disabled( $disabled ); ?>>
			<option value="<?php echo esc_attr( Settings::KEY_TYPE_ORG ); ?>" <?php selected( $value, Settings::KEY_TYPE_ORG ); ?>>
				<?php esc_html_e( 'Organization Push API Key (requires App Name + Environment)', 'error-tracking-for-appsignal' ); ?>
			</option>
			<option value="<?php echo esc_attr( Settings::KEY_TYPE_APP ); ?>" <?php selected( $value, Settings::KEY_TYPE_APP ); ?>>
				<?php esc_html_e( 'App-level / Front-end API Key (scoped to one app)', 'error-tracking-for-appsignal' ); ?>
			</option>
		</select>
		<?php
		if ( $disabled ) {
			$this->render_constant_badge( 'ETFA_KEY_TYPE' );
		}
	}

	/**
	 * Renders a masked password field for API keys.
	 *
	 * @param array{key: string, clear_key: string, constant: string, description: string} $args Field args.
	 */
	public function render_secret_field( array $args ): void {
		$key          = $args['key'];
		$clear_key    = $args['clear_key'];
		$constant     = $args['constant'];
		$description  = $args['description'];
		$current      = (string) Settings::get( $key, '' );
		$is_constant  = Settings::is_constant_defined( $key );
		$masked_value = Settings::mask_key( $current );
		?>
		<input
			type="password"
			class="regular-text"
			id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
			name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
			value=""
			autocomplete="new-password"
			placeholder="<?php echo esc_attr( '' !== $masked_value ? $masked_value : __( 'Enter API key', 'error-tracking-for-appsignal' ) ); ?>"
			<?php disabled( $is_constant ); ?>
		/>
		<?php if ( $is_constant ) : ?>
			<?php $this->render_constant_badge( $constant ); ?>
		<?php elseif ( '' !== $masked_value ) : ?>
			<label class="etfa-inline-checkbox">
				<input type="checkbox" name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $clear_key . ']' ); ?>" value="1" />
				<?php esc_html_e( 'Clear saved key', 'error-tracking-for-appsignal' ); ?>
			</label>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: masked API key preview */
						__( 'A key is currently saved (%s). Leave blank to keep it unchanged.', 'error-tracking-for-appsignal' ),
						$masked_value
					)
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders a standard text input field.
	 *
	 * @param array{key: string, constant?: string, description?: string} $args Field args.
	 */
	public function render_text_field( array $args ): void {
		$key         = $args['key'];
		$constant    = $args['constant'] ?? '';
		$description = $args['description'] ?? '';
		$value       = (string) Settings::get( $key, '' );
		$is_constant = '' !== $constant && Settings::is_constant_defined( $key );
		?>
		<input
			type="text"
			class="regular-text"
			id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
			name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			<?php disabled( $is_constant ); ?>
		/>
		<?php
		if ( $is_constant ) {
			$this->render_constant_badge( $constant );
		}
		if ( '' !== $description ) :
			?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders a numeric input field.
	 *
	 * @param array{key: string, min: int, max: int, description?: string} $args Field args.
	 */
	public function render_number_field( array $args ): void {
		$key         = $args['key'];
		$value       = (int) Settings::get( $key, 5 );
		$description = $args['description'] ?? '';
		?>
		<input
			type="number"
			class="small-text"
			id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
			name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			min="<?php echo esc_attr( (string) $args['min'] ); ?>"
			max="<?php echo esc_attr( (string) $args['max'] ); ?>"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders a single checkbox field.
	 *
	 * @param array{key: string, label: string, description?: string} $args Field args.
	 */
	public function render_checkbox_field( array $args ): void {
		$key         = $args['key'];
		$checked     = (bool) Settings::get( $key, false );
		$is_constant = Settings::is_constant_defined( $key );
		$description = $args['description'] ?? '';
		?>
		<label for="<?php echo esc_attr( 'etfa_' . $key ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
				name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
				value="1"
				<?php checked( $checked ); ?>
				<?php disabled( $is_constant ); ?>
			/>
			<?php echo esc_html( $args['label'] ); ?>
		</label>
		<?php
		$constant_map = array(
			'enabled'              => 'ETFA_ENABLED',
			'frontend_enabled'     => 'ETFA_FRONTEND_ENABLED',
			'frontend_track_admin' => 'ETFA_FRONTEND_TRACK_ADMIN',
		);
		if ( $is_constant && isset( $constant_map[ $key ] ) ) {
			$this->render_constant_badge( $constant_map[ $key ] );
		}
		if ( '' !== $description ) :
			?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders the group of PHP error level checkboxes.
	 */
	public function render_capture_levels_field(): void {
		$levels = array(
			'capture_exceptions'     => __( 'Uncaught Exceptions & PHP Errors (Throwable)', 'error-tracking-for-appsignal' ),
			'capture_fatal_errors'   => __( 'Fatal Shutdown Errors (E_ERROR, E_PARSE, E_COMPILE_ERROR)', 'error-tracking-for-appsignal' ),
			'capture_warnings'       => __( 'Warnings (E_WARNING, E_USER_WARNING)', 'error-tracking-for-appsignal' ),
			'capture_notices'        => __( 'Notices (E_NOTICE, E_USER_NOTICE — can be noisy on legacy themes/plugins)', 'error-tracking-for-appsignal' ),
			'capture_deprecations'   => __( 'Deprecations (E_DEPRECATED, E_USER_DEPRECATED)', 'error-tracking-for-appsignal' ),
			'capture_wp_mail_failed' => __( 'WordPress wp_mail() delivery failures', 'error-tracking-for-appsignal' ),
		);

		echo '<fieldset>';
		foreach ( $levels as $key => $label ) {
			$checked = (bool) Settings::get( $key, false );
			?>
			<label class="etfa-checkbox-row" for="<?php echo esc_attr( 'etfa_' . $key ); ?>">
				<input
					type="checkbox"
					id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
					name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
					value="1"
					<?php checked( $checked ); ?>
				/>
				<?php echo esc_html( $label ); ?>
			</label>
			<?php
		}
		echo '</fieldset>';
	}

	/**
	 * Renders a textarea field.
	 *
	 * @param array{key: string, rows?: int, description?: string} $args Field args.
	 */
	public function render_textarea_field( array $args ): void {
		$key         = $args['key'];
		$rows        = $args['rows'] ?? 4;
		$value       = (string) Settings::get( $key, '' );
		$description = $args['description'] ?? '';
		?>
		<textarea
			class="large-text code"
			id="<?php echo esc_attr( 'etfa_' . $key ); ?>"
			name="<?php echo esc_attr( ETFA_OPTION_NAME . '[' . $key . ']' ); ?>"
			rows="<?php echo esc_attr( (string) $rows ); ?>"
		><?php echo esc_textarea( $value ); ?></textarea>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders a small indicator showing a setting is controlled by wp-config.php.
	 *
	 * @param string $constant Constant name.
	 */
	private function render_constant_badge( string $constant ): void {
		echo ' <span class="etfa-constant-badge">' . esc_html(
			sprintf(
				/* translators: %s: PHP constant name */
				__( 'Defined in %s', 'error-tracking-for-appsignal' ),
				$constant
			)
		) . '</span>';
	}
}
