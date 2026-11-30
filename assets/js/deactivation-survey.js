/**
 * Deactivation survey on the Plugins screen.
 *
 * Clicking "Deactivate" on this plugin's row opens a small dialog with
 * reasons. "Send and deactivate" posts the answer, then follows the
 * original deactivate link. "Skip and deactivate" follows it at once.
 * If anything fails, the link is followed anyway: the survey must
 * never stand between an administrator and deactivation.
 */
( function () {
	'use strict';

	var data = window.swlvSurvey;

	if ( ! data || 'function' !== typeof window.HTMLDialogElement ) {
		return;
	}

	var row = document.querySelector( 'tr[data-plugin="' + data.plugin + '"]' );
	var link = row ? row.querySelector( '.deactivate a' ) : null;

	if ( ! link ) {
		return;
	}

	var dialog = null;

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function leave() {
		window.location.href = link.href;
	}

	function build() {
		var i18n = data.i18n;

		dialog = el( 'dialog', {
			class: 'swlv-survey',
			'aria-labelledby': 'swlv-survey-title',
		} );

		var form = el( 'form', { method: 'dialog' } );

		form.appendChild( el( 'h2', { id: 'swlv-survey-title' }, i18n.title ) );
		form.appendChild( el( 'p', {}, i18n.intro ) );

		var list = el( 'fieldset', { class: 'swlv-survey__reasons' } );
		list.appendChild( el( 'legend', { class: 'screen-reader-text' }, i18n.title ) );

		Object.keys( data.reasons ).forEach( function ( key ) {
			var label = el( 'label' );
			var input = el( 'input', {
				type: 'radio',
				name: 'swlv-reason',
				value: key,
			} );
			label.appendChild( input );
			label.appendChild( document.createTextNode( ' ' + data.reasons[ key ] ) );
			list.appendChild( label );
		} );

		form.appendChild( list );

		var detailsLabel = el( 'label', { for: 'swlv-survey-details', class: 'swlv-survey__details-label' }, i18n.details );
		var details = el( 'textarea', {
			id: 'swlv-survey-details',
			rows: '3',
			maxlength: '1000',
			placeholder: i18n.placeholder,
		} );

		form.appendChild( detailsLabel );
		form.appendChild( details );
		form.appendChild( el( 'p', { class: 'description' }, i18n.privacy ) );

		var actions = el( 'div', { class: 'swlv-survey__actions' } );
		var submit = el( 'button', { type: 'button', class: 'button button-primary', disabled: 'disabled' }, i18n.submit );
		var skip = el( 'button', { type: 'button', class: 'button' }, i18n.skip );
		var cancel = el( 'button', { type: 'button', class: 'button-link swlv-survey__cancel' }, i18n.cancel );

		actions.appendChild( submit );
		actions.appendChild( skip );
		actions.appendChild( cancel );
		form.appendChild( actions );
		dialog.appendChild( form );
		document.body.appendChild( dialog );

		list.addEventListener( 'change', function () {
			submit.removeAttribute( 'disabled' );
		} );

		skip.addEventListener( 'click', leave );

		cancel.addEventListener( 'click', function () {
			dialog.close();
		} );

		submit.addEventListener( 'click', function () {
			var chosen = list.querySelector( 'input:checked' );

			if ( ! chosen ) {
				return;
			}

			submit.setAttribute( 'disabled', 'disabled' );
			skip.setAttribute( 'disabled', 'disabled' );
			submit.textContent = i18n.sending;

			var body = new window.URLSearchParams();
			body.append( 'action', data.action );
			body.append( 'nonce', data.nonce );
			body.append( 'reason', chosen.value );
			body.append( 'details', details.value );

			// Never wait more than a few seconds for the answer to go out.
			var timer = window.setTimeout( leave, 6000 );

			window
				.fetch( data.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body,
				} )
				.catch( function () {} )
				.then( function () {
					window.clearTimeout( timer );
					leave();
				} );
		} );
	}

	link.addEventListener( 'click', function ( event ) {
		// Let modified clicks (new tab and so on) behave as normal.
		if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		event.preventDefault();

		if ( ! dialog ) {
			build();
		}

		dialog.showModal();
	} );
} )();
