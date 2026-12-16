/**
 * Admin settings screen interactions for Error Tracking for AppSignal.
 *
 * @package ErrorTrackingForAppSignal
 */

( function ( window, document ) {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var button = document.getElementById( 'etfa-send-test-error' );
		var resultBox = document.getElementById( 'etfa-test-error-result' );
		var config = window.etfaAdminSettings;

		if ( ! button || ! resultBox || ! config ) {
			return;
		}

		/**
		 * Updates the live status region with an accessible notice.
		 *
		 * @param {string} type    Notice variant: info | success | error.
		 * @param {string} message Text message to display.
		 */
		function setResult( type, message ) {
			resultBox.textContent = '';

			var notice = document.createElement( 'div' );
			notice.className = 'notice inline notice-' + type;

			var paragraph = document.createElement( 'p' );
			paragraph.textContent = message;
			notice.appendChild( paragraph );

			resultBox.appendChild( notice );
		}

		button.addEventListener( 'click', function () {
			button.disabled = true;
			setResult( 'info', config.i18n.sending );

			var body = new window.URLSearchParams();
			body.append( 'action', config.action );
			body.append( 'nonce', config.nonce );

			window.fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: body.toString(),
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( data ) {
					var message = data && data.data && data.data.message ? data.data.message : config.i18n.networkFail;
					setResult( data && data.success ? 'success' : 'error', message );
				} )
				.catch( function () {
					setResult( 'error', config.i18n.networkFail );
				} )
				.finally( function () {
					button.disabled = false;
				} );
		} );
	} );
} )( window, document );
