/**
 * Block checkout nudge.
 *
 * When a shopper logs in during the block checkout and their session is
 * pending verification, the Store API starts answering 403 with our
 * error code. This script watches for exactly that and routes the
 * shopper to the OTP screen.
 *
 * Pure convenience, not security: the server gate is the real layer.
 * If this never runs, the shopper sees a generic checkout error and the
 * gate redirects them on their next full navigation.
 */
( function () {
	'use strict';

	if ( typeof window.swlvNudge === 'undefined' || typeof window.fetch !== 'function' ) {
		return;
	}

	var cfg = window.swlvNudge;
	var redirected = false;
	var originalFetch = window.fetch;

	window.fetch = function () {
		var call = originalFetch.apply( this, arguments );

		call.then( function ( response ) {
			if ( redirected || ( response.status !== 401 && response.status !== 403 ) ) {
				return;
			}

			// Only react to our own error code in the body. Redirecting on
			// the bare status would fire on nonce failures, cart token
			// problems, and other plugins' errors, causing loops.
			response
				.clone()
				.json()
				.then( function ( body ) {
					var code = body && ( body.code || ( body.data && body.data.code ) );

					if ( code === cfg.errorCode && ! redirected ) {
						redirected = true;
						window.location.assign( cfg.screenUrl );
					}
				} )
				.catch( function () {
					// Not JSON: not ours.
				} );
		} );

		return call;
	};
} )();
