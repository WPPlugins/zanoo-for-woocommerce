/* Zanoo for WooCommerce: saves the cart once a phone number is typed on the checkout,
   so a WhatsApp reminder can bring the shopper back. Works on the classic and the block
   checkout. No dependencies. */
(function () {
	'use strict';

	var config = window.zanooCheckout;
	if ( ! config || ! config.url || ! window.fetch ) {
		return;
	}

	var PHONE = '#billing_phone, #billing-phone, #shipping_phone, #shipping-phone';
	var EMAIL = '#billing_email, #email, #billing-email';
	var FIRST = '#billing_first_name, #billing-first_name, #shipping-first_name';
	var LAST = '#billing_last_name, #billing-last_name, #shipping-last_name';
	var COUNTRY = '#billing_country, #billing-country, #shipping-country';
	var CONSENT = '#zanoo_whatsapp_optin, input[type="checkbox"][id*="whatsapp-optin"]';
	var WATCHED = [ PHONE, EMAIL, FIRST, LAST, COUNTRY, CONSENT ].join( ', ' );
	var DELAY = 1500;

	var timer = null;
	var lastSent = '';

	function valueOf( selector ) {
		var nodes = document.querySelectorAll( selector );
		for ( var i = 0; i < nodes.length; i++ ) {
			if ( nodes[ i ].value && nodes[ i ].value.trim() ) {
				return nodes[ i ].value.trim();
			}
		}
		return '';
	}

	function consentGiven() {
		var nodes = document.querySelectorAll( CONSENT );
		for ( var i = 0; i < nodes.length; i++ ) {
			if ( nodes[ i ].checked ) {
				return true;
			}
		}
		return false;
	}

	function phoneLooksValid( value ) {
		var digits = value.replace( /\D/g, '' );
		return /^[+\d\s().\-]+$/.test( value ) && digits.length >= 7 && digits.length <= 15;
	}

	function collect() {
		return {
			phone: valueOf( PHONE ),
			email: valueOf( EMAIL ),
			first_name: valueOf( FIRST ),
			last_name: valueOf( LAST ),
			country: valueOf( COUNTRY ),
			consent: consentGiven() ? '1' : '0'
		};
	}

	function send( keepalive ) {
		timer = null;
		var data = collect();
		if ( ! phoneLooksValid( data.phone ) ) {
			return;
		}
		var key = JSON.stringify( data );
		if ( key === lastSent ) {
			return;
		}
		lastSent = key;
		var body = new URLSearchParams();
		body.append( 'security', config.nonce );
		Object.keys( data ).forEach( function ( name ) {
			body.append( name, data[ name ] );
		} );
		window.fetch( config.url, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
			keepalive: !! keepalive
		} ).catch( function () {
			lastSent = ''; // Try again on the next change.
		} );
	}

	function schedule() {
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( send, DELAY );
	}

	function onFieldEvent( event ) {
		var target = event.target;
		if ( target && target.matches && target.matches( WATCHED ) ) {
			schedule();
		}
	}

	document.addEventListener( 'input', onFieldEvent, true );
	document.addEventListener( 'change', onFieldEvent, true );
	// Leaving the page before the delay: send now.
	document.addEventListener( 'visibilitychange', function () {
		if ( 'hidden' === document.visibilityState && timer ) {
			clearTimeout( timer );
			send( true );
		}
	} );
	// Browser autofill or a returning customer: the phone may already be there.
	setTimeout( send, DELAY );
})();
