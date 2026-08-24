/**
 * Pre-account email verification popup for the register forms.
 *
 * Progressive enhancement only: if this script never runs, or any
 * request in it fails, the form is allowed through and the server
 * seeds the new session as pending, so the post-login gate challenges
 * it anyway. Nothing here is a security boundary.
 */
( function () {
	'use strict';

	if ( typeof window.swlvReg === 'undefined' ) {
		return;
	}

	var cfg = window.swlvReg;

	var FORM_SELECTORS = [
		'#registerform', // wp-login.php?action=register
		'form.woocommerce-form-register', // WooCommerce My Account
	];

	var EMAIL_SELECTORS = [ '#user_email', '#reg_email', 'input[type="email"]' ];

	function findEmailField( form ) {
		for ( var i = 0; i < EMAIL_SELECTORS.length; i++ ) {
			var field = form.querySelector( EMAIL_SELECTORS[ i ] );
			if ( field ) {
				return field;
			}
		}
		return null;
	}

	function post( action, data ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		body.set( '_ajax_nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.set( key, data[ key ] );
		} );

		return window
			.fetch( cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
			} )
			.then( function ( response ) {
				return response.json();
			} );
	}

	function buildModal() {
		var overlay = document.createElement( 'div' );
		overlay.style.cssText =
			'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;';

		var card = document.createElement( 'div' );
		card.style.cssText =
			'background:#fff;border-radius:8px;max-width:360px;width:100%;padding:28px;box-sizing:border-box;text-align:center;font-family:inherit;color:#1d2327;';
		card.setAttribute( 'role', 'dialog' );
		card.setAttribute( 'aria-modal', 'true' );
		card.setAttribute( 'aria-labelledby', 'swlv-reg-title' );

		card.innerHTML =
			'<h2 id="swlv-reg-title" style="font-size:18px;margin:0 0 10px;">' +
			cfg.i18n.title +
			'</h2>' +
			'<p data-swlv-msg role="status" aria-live="polite" style="font-size:13px;line-height:1.5;margin:0 0 16px;color:#50575e;"></p>' +
			'<input data-swlv-code type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="' +
			parseInt( cfg.codeLength, 10 ) +
			'" style="font-size:22px;letter-spacing:.35em;text-align:center;width:100%;padding:8px 0 8px .35em;border:1px solid #8c8f94;border-radius:4px;box-sizing:border-box;">' +
			'<button type="button" data-swlv-verify disabled style="display:block;width:100%;margin-top:14px;padding:9px;font-size:14px;font-weight:600;color:#fff;background:#2271b1;border:none;border-radius:4px;cursor:pointer;">' +
			cfg.i18n.verify +
			'</button>' +
			'<p style="margin:14px 0 0;font-size:13px;">' +
			'<button type="button" data-swlv-resend style="background:none;border:none;color:#2271b1;cursor:pointer;padding:0;text-decoration:underline;font-size:13px;">' +
			cfg.i18n.resend +
			'</button>' +
			' &nbsp; ' +
			'<button type="button" data-swlv-cancel style="background:none;border:none;color:#50575e;cursor:pointer;padding:0;text-decoration:underline;font-size:13px;">' +
			cfg.i18n.cancel +
			'</button>' +
			'</p>';

		overlay.appendChild( card );

		return overlay;
	}

	function errorMessage( code ) {
		var map = {
			invalid: cfg.i18n.invalid,
			expired: cfg.i18n.expired,
			locked: cfg.i18n.locked,
			throttled: cfg.i18n.throttled,
			send_failed: cfg.i18n.sendFailed,
			invalid_email: cfg.i18n.badEmail,
			invalid_token: cfg.i18n.expired,
		};

		return map[ code ] || cfg.i18n.sendFailed;
	}

	function attach( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( form.dataset.swlvVerified === '1' ) {
				return; // Verified: let the real submit through.
			}

			var emailField = findEmailField( form );
			if ( ! emailField || emailField.value.indexOf( '@' ) === -1 ) {
				return; // No usable email: native validation handles it.
			}

			event.preventDefault();

			var submitter = event.submitter || form.querySelector( '[type="submit"]' );
			var email = emailField.value;
			var token = '';

			var modal = buildModal();
			var msg = modal.querySelector( '[data-swlv-msg]' );
			var codeInput = modal.querySelector( '[data-swlv-code]' );
			var verifyBtn = modal.querySelector( '[data-swlv-verify]' );

			codeInput.setAttribute( 'aria-label', cfg.i18n.codeLabel );

			function close() {
				modal.remove();
			}

			function finish() {
				form.dataset.swlvVerified = '1';
				close();

				// form.submit() skips submit buttons, but WooCommerce
				// requires the register button's name in the POST body.
				if ( submitter && submitter.name ) {
					var carry = document.createElement( 'input' );
					carry.type = 'hidden';
					carry.name = submitter.name;
					carry.value = submitter.value || '1';
					form.appendChild( carry );
				}

				form.submit();
			}

			function send() {
				msg.textContent = cfg.i18n.sending;

				post( 'swlv_reg_send', { email: email } )
					.then( function ( result ) {
						if ( result && result.success ) {
							token = result.data.token;
							verifyBtn.disabled = false;
							msg.textContent = cfg.i18n.sent;
							codeInput.focus();
						} else {
							msg.textContent = errorMessage( result && result.data ? result.data.code : '' );
						}
					} )
					.catch( finish ); // Network trouble: fail open, the server fails closed.
			}

			verifyBtn.addEventListener( 'click', function () {
				if ( ! token ) {
					return;
				}

				post( 'swlv_reg_verify', { token: token, code: codeInput.value } )
					.then( function ( result ) {
						if ( result && result.success ) {
							finish();
						} else {
							msg.textContent = errorMessage( result && result.data ? result.data.code : '' );
							codeInput.value = '';
							codeInput.focus();
						}
					} )
					.catch( finish );
			} );

			modal.querySelector( '[data-swlv-resend]' ).addEventListener( 'click', send );
			modal.querySelector( '[data-swlv-cancel]' ).addEventListener( 'click', close );

			codeInput.addEventListener( 'keydown', function ( keyEvent ) {
				if ( keyEvent.key === 'Enter' ) {
					keyEvent.preventDefault();
					verifyBtn.click();
				}
			} );

			// Keep keyboard focus inside the dialog, and let Escape close
			// it the same way Cancel does.
			modal.addEventListener( 'keydown', function ( keyEvent ) {
				if ( keyEvent.key === 'Escape' ) {
					keyEvent.preventDefault();
					close();
					return;
				}

				if ( keyEvent.key !== 'Tab' ) {
					return;
				}

				var items = Array.prototype.filter.call(
					modal.querySelectorAll( 'input, button' ),
					function ( el ) {
						return ! el.disabled;
					}
				);

				if ( ! items.length ) {
					return;
				}

				var first = items[ 0 ];
				var last = items[ items.length - 1 ];

				if ( keyEvent.shiftKey && document.activeElement === first ) {
					keyEvent.preventDefault();
					last.focus();
				} else if ( ! keyEvent.shiftKey && document.activeElement === last ) {
					keyEvent.preventDefault();
					first.focus();
				}
			} );

			document.body.appendChild( modal );
			codeInput.focus();
			send();
		} );
	}

	function init() {
		FORM_SELECTORS.forEach( function ( selector ) {
			var form = document.querySelector( selector );
			if ( form ) {
				attach( form );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
