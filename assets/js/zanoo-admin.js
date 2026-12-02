/* Zanoo for WooCommerce: settings page helpers (disconnect confirm, live previews, re-check). */
(function () {
	'use strict';

	var strings = window.zanooAdmin || {};

	document.querySelectorAll( 'form[data-zanoo-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( strings.confirmDisconnect || 'Disconnect?' ) ) {
				event.preventDefault();
			}
		} );
	} );

	var recheck = document.querySelector( '[data-zanoo-recheck]' );
	if ( recheck && recheck.getAttribute( 'data-zanoo-recheck' ) ) {
		setTimeout( function () {
			window.location.href = recheck.href;
		}, parseInt( recheck.getAttribute( 'data-zanoo-recheck' ), 10 ) );
	}

	function byId( id ) {
		return document.getElementById( id );
	}

	var optinInput = byId( 'zanoo-optin-label' );
	var optinPreview = document.querySelector( '[data-zanoo-optin-preview]' );
	if ( optinInput && optinPreview ) {
		optinInput.addEventListener( 'input', function () {
			optinPreview.textContent = optinInput.value.trim() || optinInput.getAttribute( 'placeholder' );
		} );
	}

	var page = document.querySelector( '[data-zanoo-chat-preview]' );
	if ( ! page ) {
		return;
	}
	var button = page.querySelector( '.zanoo-preview__button' );
	var text = page.querySelector( '.zanoo-preview__text' );
	var color = byId( 'zanoo-chat-color' );
	var position = byId( 'zanoo-chat-position' );
	var label = byId( 'zanoo-chat-label' );
	var showLabel = byId( 'zanoo-chat-show-label' );

	function update() {
		if ( color ) {
			button.style.background = color.value;
		}
		if ( position ) {
			page.setAttribute( 'data-position', position.value );
		}
		if ( label ) {
			text.textContent = label.value.trim() || label.getAttribute( 'placeholder' );
		}
		if ( showLabel ) {
			text.hidden = ! showLabel.checked;
		}
	}
	[ color, position, label, showLabel ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', update );
			el.addEventListener( 'change', update );
		}
	} );
})();
