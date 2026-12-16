/**
 * Browser JavaScript error tracker for Error Tracking for AppSignal.
 *
 * Captures uncaught window errors and unhandled promise rejections and posts
 * structured payloads directly to AppSignal's Public Errors Endpoint using
 * a dedicated Front-end API key.
 *
 * @package ErrorTrackingForAppSignal
 */

( function ( window, document ) {
	'use strict';

	var config = window.etfaFrontendConfig;
	if ( ! config || typeof config.endpoint !== 'string' || ! config.endpoint ) {
		return;
	}

	var sentCount = 0;
	var maxErrors = typeof config.maxErrors === 'number' && config.maxErrors > 0 ? config.maxErrors : 5;
	var seenFingerprints = Object.create( null );
	var breadcrumbs = [];

	/**
	 * Records a bounded breadcrumb in memory.
	 *
	 * @param {string} category Breadcrumb category.
	 * @param {string} action   Short action label.
	 * @param {string} message  Optional detail.
	 */
	function addBreadcrumb( category, action, message ) {
		breadcrumbs.push( {
			timestamp: Math.floor( Date.now() / 1000 ),
			category: String( category || 'browser' ).slice( 0, 50 ),
			action: String( action || 'event' ).slice( 0, 100 ),
			message: String( message || '' ).slice( 0, 250 ),
			metadata: {},
		} );

		if ( breadcrumbs.length > 20 ) {
			breadcrumbs.shift();
		}
	}

	/**
	 * Parses a JS stack string into clean lines.
	 *
	 * @param {string} stack Stack trace string.
	 * @return {string[]} Array of stack lines.
	 */
	function parseStack( stack ) {
		if ( typeof stack !== 'string' || ! stack ) {
			return [];
		}

		return stack
			.split( /\r?\n/ )
			.map( function ( line ) {
				return line.trim();
			} )
			.filter( function ( line ) {
				return line.length > 0;
			} )
			.slice( 0, 50 );
	}

	/**
	 * Sends a formatted error payload to AppSignal's Public Errors Endpoint.
	 *
	 * @param {string}   name      Error class/name.
	 * @param {string}   message   Error message.
	 * @param {string[]} backtrace Stack trace lines.
	 */
	function sendError( name, message, backtrace ) {
		if ( sentCount >= maxErrors ) {
			return;
		}

		var safeName = String( name || 'Error' ).slice( 0, 200 );
		var safeMessage = String( message || 'Unknown browser error' ).slice( 0, 2000 );
		var firstLine = backtrace && backtrace.length > 0 ? backtrace[ 0 ] : '';
		var fingerprint = safeName + '|' + safeMessage + '|' + firstLine;

		if ( seenFingerprints[ fingerprint ] ) {
			return;
		}

		seenFingerprints[ fingerprint ] = true;
		sentCount += 1;

		var payload = {
			timestamp: Math.floor( Date.now() / 1000 ),
			namespace: String( config.namespace || 'frontend' ),
			action: String( config.action || window.location.pathname || '/' ),
			language: 'javascript',
			error: {
				name: safeName,
				message: safeMessage,
				backtrace: Array.isArray( backtrace ) ? backtrace : [],
			},
			environment: {
				agent: String( window.navigator && window.navigator.userAgent ? window.navigator.userAgent : '' ).slice( 0, 300 ),
				path: String( window.location && window.location.pathname ? window.location.pathname : '/' ).slice( 0, 200 ),
				origin: String( window.location && window.location.origin ? window.location.origin : '' ).slice( 0, 200 ),
			},
			tags: config.tags && typeof config.tags === 'object' ? config.tags : {},
			breadcrumbs: breadcrumbs.slice(),
		};

		if ( typeof config.revision === 'string' && config.revision.length > 0 ) {
			payload.revision = config.revision;
		}

		if ( typeof window.fetch === 'function' ) {
			try {
				window.fetch( config.endpoint, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
					},
					body: JSON.stringify( payload ),
					keepalive: true,
					mode: 'cors',
					credentials: 'omit',
				} ).catch( function () {
					// Fail silently so error reporting never causes recursive errors.
				} );
			} catch ( _err ) {
				// Ignore transport errors.
			}
		}
	}

	addBreadcrumb( 'navigation', 'pageview', window.location ? window.location.pathname : '/' );

	document.addEventListener( 'visibilitychange', function () {
		addBreadcrumb( 'lifecycle', 'visibilitychange', document.visibilityState || '' );
	} );

	window.addEventListener( 'error', function ( event ) {
		if ( ! event ) {
			return;
		}

		var err = event.error;
		var name = err && err.name ? err.name : 'Error';
		var message = ( err && err.message ) || event.message || 'Uncaught script error';
		var backtrace = err && err.stack ? parseStack( err.stack ) : [];

		if ( backtrace.length === 0 && event.filename ) {
			backtrace.push( event.filename + ':' + ( event.lineno || 0 ) + ':' + ( event.colno || 0 ) );
		}

		sendError( name, message, backtrace );
	} );

	window.addEventListener( 'unhandledrejection', function ( event ) {
		if ( ! event ) {
			return;
		}

		var reason = event.reason;
		var name = 'UnhandledRejection';
		var message = 'Unhandled Promise rejection';
		var backtrace = [];

		if ( reason instanceof Error ) {
			name = reason.name || name;
			message = reason.message || message;
			backtrace = parseStack( reason.stack );
		} else if ( typeof reason === 'string' ) {
			message = reason;
		} else if ( reason && typeof reason === 'object' && typeof reason.message === 'string' ) {
			message = reason.message;
		}

		sendError( name, message, backtrace );
	} );
} )( window, document );
