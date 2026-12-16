# Error Tracking for AppSignal

A lightweight, standards-compliant WordPress error tracking plugin for [AppSignal](https://www.appsignal.com/).

Uses AppSignal's official Public Errors API (`https://appsignal-endpoint.net/errors`) via WordPress's native HTTP API (`wp_remote_post()`), requiring no native PHP extensions or background daemon.

## Features

- **PHP Error & Exception Tracking**: Captures uncaught `Throwable` exceptions, fatal shutdown errors, configurable PHP runtime errors (`E_WARNING`, `E_NOTICE`, `E_DEPRECATED`), and `wp_mail_failed` errors.
- **WordPress Context & Breadcrumbs**: Automatically tags AppSignal namespaces (`web`, `admin`, `ajax`, `rest`, `cron`, `cli`), low-cardinality action names, and up to 20 WordPress lifecycle/HTTP breadcrumbs.
- **Privacy First**: Off by default until configured and enabled. Never captures raw `POST` bodies; scrubs sensitive keys (`password`, `token`, `nonce`, `secret`, `api_key`, etc.) recursively.
- **Performance Safe**: Per-request error deduplication, configurable per-request cap, short HTTP timeouts, non-autoloaded delivery diagnostics, and automatic 2-minute circuit-breaker backoff on HTTP 401/403/429.
- **Optional Browser JS Error Tracking**: Locally bundled vanilla JS tracker (`assets/js/frontend-tracker.js`) using a separate AppSignal Front-end API key.
- **Settings API + `wp-config.php` Constants + WP-CLI**.

## Installation & Configuration via WordPress Admin UI

1. Download or clone this repository into `wp-content/plugins/error-tracking-for-appsignal`.
2. Activate **Error Tracking for AppSignal** in **Plugins → Installed Plugins**.
3. Open **Settings → AppSignal** (or click the **Settings** action link on the Plugins screen).
4. Configure the plugin directly in the WordPress Admin UI:
   - **Connection & Authentication**: Toggle **Enable PHP Error Tracking**, select **Organization Push API Key** or **App-level / Front-end API Key**, enter your API key (stored masked, never echoed back in HTML), and set **Application Name**, **Environment**, and optional **Deployment Revision**.
   - **PHP Error Capture**: Choose which severities to capture (uncaught exceptions, fatal errors, warnings, notices, deprecations, `wp_mail()` failures), set **Max Errors Per Request**, and add **Ignored Error Patterns**.
   - **Privacy & Context**: Customize **Scrubbed Parameter Keys**, toggle **User Context** (non-PII user ID & primary role only), and toggle **WordPress Breadcrumbs**.
   - **Browser JavaScript Error Tracking (Optional)**: Enable the locally bundled JS tracker, enter a dedicated **Front-end API Key**, choose whether to track `wp-admin` JS errors, and cap errors per page view.
5. Click **Save Changes**, then click **Send Test Error to AppSignal** in the **Verify Connection** card to confirm AppSignal accepts reports from your site.

## Configuration via `wp-config.php` (Optional Overrides)

For Bedrock, CI/CD, or immutable environments, you can optionally define constants in `wp-config.php`. Any constant defined here overrides the database setting and displays as locked in **Settings → AppSignal**:

```php
define( 'ETFA_ENABLED', true );
define( 'ETFA_KEY_TYPE', 'organization' ); // 'organization' or 'app'
define( 'ETFA_API_KEY', 'your-appsignal-push-api-key' );
define( 'ETFA_APP_NAME', 'My WordPress Site' );
define( 'ETFA_ENVIRONMENT', wp_get_environment_type() );
define( 'ETFA_REVISION', 'a1b2c3d4' );

// Optional dedicated key for browser JavaScript error tracking:
define( 'ETFA_FRONTEND_API_KEY', 'your-appsignal-frontend-api-key' );
```

## Developer PHP API

Report handled exceptions or custom messages from themes and plugins:

```php
try {
	risky_operation();
} catch ( Throwable $e ) {
	if ( function_exists( 'etfa_capture_exception' ) ) {
		etfa_capture_exception(
			$e,
			array(
				'action' => 'Checkout#charge',
				'tags'   => array( 'gateway' => 'stripe' ),
			)
		);
	}
}

// Record a custom breadcrumb:
if ( function_exists( 'etfa_add_breadcrumb' ) ) {
	etfa_add_breadcrumb( 'checkout', 'validate_cart', 'Cart validated', array( 'items' => '3' ) );
}

// Report a custom message:
if ( function_exists( 'etfa_capture_message' ) ) {
	etfa_capture_message( 'Inventory sync returned empty response', 'SyncWarning' );
}
```

### Available Hooks & Filters

- `etfa_should_report_error( bool $should_send, array $payload ): bool`
- `etfa_before_send_payload( array $payload ): array`
- `etfa_scrub_keys( array $keys ): array`
- `etfa_max_errors_per_request( int $max_errors ): int`
- `etfa_endpoint_url( string $endpoint ): string`
- `etfa_http_request_args( array $args, array $payload ): array`
- `etfa_frontend_tracker_config( array $config ): array`
- `do_action( 'etfa_capture_exception', Throwable $e, array $context )`
- `do_action( 'etfa_add_breadcrumb', string $category, string $action, string $message, array $metadata )`

## Content Security Policy (CSP)

When Browser JavaScript Error Tracking is enabled, permit `https://appsignal-endpoint.net` in your `connect-src` directive:

```http
Content-Security-Policy: connect-src 'self' https://appsignal-endpoint.net;
```

## WP-CLI

```bash
wp appsignal status
wp appsignal test --message="Post-deploy verification"
```

## Static Analysis & Standards

```bash
composer install
composer run phpstan
composer run phpcs
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
