/**
 * Browser JavaScript monitoring initializer for Error Tracking for AppSignal.
 *
 * Initializes the locally bundled @appsignal/browser UMD SDK (window.AppsignalBrowser)
 * for uncaught errors, unhandled Promise rejections, automatic breadcrumbs, and
 * Core Web Vitals, and exposes lightweight helpers for themes and plugins.
 *
 * @package ErrorTrackingForAppSignal
 */

( function ( window ) {
	'use strict';

	var config = window.etfaFrontendConfig;
	var sdk = window.AppsignalBrowser;

	/**
	 * Safely normalizes an unknown thrown value into an Error instance.
	 *
	 * @param {*} value Caught error or message.
	 * @return {Error} Normalized Error object.
	 */
	function toError( value ) {
		if ( value instanceof Error ) {
			return value;
		}
		if ( typeof value === 'string' && value.length > 0 ) {
			return new Error( value );
		}
		if ( value && typeof value === 'object' && typeof value.message === 'string' ) {
			var wrapped = new Error( value.message );
			if ( typeof value.name === 'string' && value.name.length > 0 ) {
				wrapped.name = value.name;
			}
			return wrapped;
		}
		return new Error( 'Unknown browser error' );
	}

	// Always expose safe no-op helpers so themes/plugins can call them unconditionally.
	window.etfaCaptureError = function () {};
	window.etfaAddBreadcrumb = function () {};

	if (
		! config ||
		typeof config.key !== 'string' ||
		! config.key ||
		! sdk ||
		typeof sdk.init !== 'function'
	) {
		return;
	}

	var sentCount = 0;
	var maxErrors =
		typeof config.maxErrors === 'number' && config.maxErrors > 0 ? config.maxErrors : 5;
	var ignoredPatterns = Array.isArray( config.ignoredPatterns )
		? config.ignoredPatterns
				.map( function ( pattern ) {
					return typeof pattern === 'string' ? pattern.toLowerCase().trim() : '';
				} )
				.filter( function ( pattern ) {
					return pattern.length > 0;
				} )
		: [];

	/**
	 * Checks whether an incoming error matches any configured ignore pattern.
	 *
	 * @param {Object} event IncomingError object from @appsignal/browser.
	 * @return {boolean} True when the error should be dropped.
	 */
	function isIgnored( event ) {
		if ( ignoredPatterns.length === 0 || ! event ) {
			return false;
		}

		var haystack = [
			event.error_class || '',
			event.message || '',
			event.filename || '',
			event.stack || '',
		]
			.join( '\n' )
			.toLowerCase();

		for ( var i = 0; i < ignoredPatterns.length; i += 1 ) {
			if ( haystack.indexOf( ignoredPatterns[ i ] ) !== -1 ) {
				return true;
			}
		}

		return false;
	}

	var initOptions = {
		key: config.key,
		endpoint:
			typeof config.endpoint === 'string' && config.endpoint.length > 0
				? config.endpoint
				: 'https://appsignal-endpoint.net',
		active: true,
		beforeError: function ( event ) {
			if ( sentCount >= maxErrors ) {
				return null;
			}
			if ( isIgnored( event ) ) {
				return null;
			}
			sentCount += 1;
			return event;
		},
	};

	if ( typeof config.appVersion === 'string' && config.appVersion.length > 0 ) {
		initOptions.appVersion = config.appVersion;
	}

	if ( config.user && typeof config.user === 'object' && typeof config.user.id === 'string' ) {
		initOptions.user = {
			id: config.user.id,
		};
	}

	try {
		sdk.init( initOptions );

		if (
			typeof sdk.setRouteTemplate === 'function' &&
			typeof config.routeTemplate === 'string' &&
			config.routeTemplate.length > 0
		) {
			sdk.setRouteTemplate( config.routeTemplate );
		}

		if (
			typeof sdk.setTags === 'function' &&
			config.tags &&
			typeof config.tags === 'object'
		) {
			sdk.setTags( config.tags );
		}

		window.etfaCaptureError = function ( error, context ) {
			if ( typeof sdk.captureError !== 'function' ) {
				return;
			}
			try {
				sdk.captureError(
					toError( error ),
					context && typeof context === 'object' ? context : undefined
				);
			} catch ( _err ) {
				// Never throw from error reporting.
			}
		};

		window.etfaAddBreadcrumb = function ( category, message, data ) {
			if ( typeof sdk.addBreadcrumb !== 'function' ) {
				return;
			}
			try {
				sdk.addBreadcrumb( {
					category: String( category || 'wordpress' ),
					message: String( message || '' ),
					data: data && typeof data === 'object' ? data : undefined,
				} );
			} catch ( _err ) {
				// Never throw from breadcrumb recording.
			}
		};
	} catch ( _err ) {
		// Fail silently so monitoring initialization never disrupts the page.
	}
} )( window );
