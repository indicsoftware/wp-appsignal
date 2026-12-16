=== Error Tracking for AppSignal ===
Contributors: akshatkedia
Tags: error-tracking, appsignal, monitoring, debugging, logging
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track PHP exceptions, fatal errors, warnings, and optional browser JavaScript errors in AppSignal directly from WordPress.

== Description ==

**Error Tracking for AppSignal** integrates WordPress with [AppSignal](https://www.appsignal.com/) using AppSignal's Public Errors API (`https://appsignal-endpoint.net/errors`) — no custom PHP extensions or external daemon required.

= Features =

* **PHP Exception & Fatal Error Capture**: Reports uncaught `Throwable` exceptions, fatal shutdown errors (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR`), configurable PHP warnings/notices/deprecations, and `wp_mail()` failures.
* **WordPress-Aware Grouping**: Automatically assigns AppSignal namespaces (`web`, `admin`, `ajax`, `rest`, `cron`, `cli`) and clean action names (templates, admin screens, AJAX actions, REST routes).
* **Lightweight Breadcrumbs**: Captures WordPress lifecycle milestones and failed outbound HTTP API calls (up to 20 breadcrumbs per request).
* **Privacy & Secret Scrubbing**: Disabled by default until explicitly enabled. Never sends raw `POST` bodies; automatically redacts sensitive keys (`password`, `token`, `nonce`, `secret`, `api_key`, etc.) and keeps user context off unless explicitly enabled.
* **Performance Guardrails**: Deduplicates identical errors per request, caps errors per PHP execution, uses short HTTP timeouts, and applies an automatic circuit breaker if AppSignal returns HTTP 401, 403, or 429.
* **Browser JavaScript Monitoring (`@appsignal/browser`)**: Locally bundled `@appsignal/browser` UMD SDK (MIT licensed, no third-party CDN) using a separate AppSignal Front-end API key to capture uncaught JS errors, unhandled Promise rejections, automatic breadcrumbs, Core Web Vitals, and WordPress route templates, plus `window.etfaCaptureError()` / `window.etfaAddBreadcrumb()` helpers for themes and plugins.
* **Environment Constants & WP-CLI**: Supports `wp-config.php` constants (`ETFA_ENABLED`, `ETFA_KEY_TYPE`, `ETFA_API_KEY`, `ETFA_APP_NAME`, `ETFA_ENVIRONMENT`, `ETFA_REVISION`, `ETFA_FRONTEND_ENABLED`, `ETFA_FRONTEND_API_KEY`, `ETFA_FRONTEND_TRACK_ADMIN`) plus `wp appsignal status` and `wp appsignal test`.
* **Developer API**: Manual reporting via `etfa_capture_exception()`, `etfa_capture_message()`, `etfa_add_breadcrumb()`, and filters (`etfa_should_report_error`, `etfa_before_send_payload`, `etfa_scrub_keys`).

= External Services & Privacy =

This plugin connects to the [AppSignal](https://www.appsignal.com/) Public Errors API (`https://appsignal-endpoint.net/errors`) **only after a site administrator explicitly enables tracking and provides valid AppSignal credentials**.

When enabled and an error occurs, the plugin sends a JSON payload containing:

* Error class/type, error message, and relative PHP stack trace (with `ABSPATH` stripped).
* WordPress request namespace, action name, HTTP method, request path, query parameters (with sensitive keys redacted), PHP/WordPress version, and optional deployment revision.
* Lightweight WordPress execution breadcrumbs (lifecycle hooks and failed HTTP calls).
* Optional logged-in user ID and primary role **only if** "Include User Context" is explicitly enabled in settings (emails and IP addresses are never sent).
* If Browser JavaScript Error Tracking is separately enabled, visitor browsers run the locally bundled `@appsignal/browser` SDK and send uncaught JS errors, stack traces, automatic breadcrumbs, Core Web Vitals, and route templates directly to `https://appsignal-endpoint.net` using the configured Front-end API key. `@appsignal/browser` stores a random visitor ID in `localStorage` between visits, which site owners should mention in their privacy notice.

Review AppSignal's legal policies before enabling:

* [AppSignal Terms of Service](https://www.appsignal.com/terms)
* [AppSignal Privacy Policy](https://www.appsignal.com/privacy)

= Development & Source Code =

All PHP, CSS, and plugin-authored JavaScript files are shipped in human-readable source form. The bundled third-party `@appsignal/browser` UMD build (`assets/js/vendor/appsignal-browser.umd.js`, version `1.0.0-beta.12`, MIT licensed) is sourced directly from the official [appsignal-browser](https://github.com/appsignal/appsignal-browser) repository.

== Installation ==

1. Upload the `error-tracking-for-appsignal` folder to `/wp-content/plugins/` or install via the WordPress Plugins screen.
2. Activate **Error Tracking for AppSignal**.
3. Navigate to **Settings -> AppSignal**.
4. Choose your API Key Type (Organization Push API Key or App-level / Front-end API Key), enter your AppSignal API key, enable PHP Error Tracking, and save changes.
5. Click **Send Test Error to AppSignal** to verify connectivity.

== Frequently Asked Questions ==

= Does this plugin send any data immediately upon activation? =

No. Error tracking is disabled by default. No outbound requests are sent to AppSignal until you enter credentials and explicitly enable tracking (or trigger a manual test error).

= Can I configure credentials in wp-config.php instead of the database? =

Yes. Define any of `ETFA_ENABLED`, `ETFA_KEY_TYPE`, `ETFA_API_KEY`, `ETFA_APP_NAME`, `ETFA_ENVIRONMENT`, `ETFA_REVISION`, `ETFA_FRONTEND_ENABLED`, `ETFA_FRONTEND_API_KEY`, or `ETFA_FRONTEND_TRACK_ADMIN` in `wp-config.php`. Settings defined via constants are shown as locked on the settings screen.

= Does Browser JavaScript Error Tracking expose my server Push API key? =

No. Browser JavaScript tracking requires its own dedicated AppSignal Front-end API key and never reads or outputs your server Push API key.

== Changelog ==

= 1.1.0 =
* Upgraded browser JavaScript monitoring to use the locally bundled official `@appsignal/browser` UMD SDK (`1.0.0-beta.12`) for errors, automatic breadcrumbs, Core Web Vitals, and WordPress route templates.
* Added `window.etfaCaptureError()` and `window.etfaAddBreadcrumb()` developer helpers for themes and plugins.
* Added `ETFA_FRONTEND_ENABLED` and `ETFA_FRONTEND_TRACK_ADMIN` `wp-config.php` constant overrides.

= 1.0.0 =
* Initial release with PHP exception/fatal/error tracking, WordPress context and breadcrumbs, sensitive parameter scrubbing, Settings API screen, optional locally bundled browser JS error tracking, developer hooks/functions, and WP-CLI diagnostics.

== Upgrade Notice ==

= 1.0.0 =
Initial release of Error Tracking for AppSignal.
