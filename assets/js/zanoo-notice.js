/* Zanoo for WooCommerce: remembers when the "connect your store" notice is dismissed. */
(function () {
	'use strict';

	var config = window.zanooNotice || {};

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.zanoo-connect-notice .notice-dismiss' ) : null;
		if ( ! button || ! config.ajaxUrl ) {
			return;
		}
		var body = new URLSearchParams();
		body.append( 'action', 'zanoo_dismiss_notice' );
		body.append( 'nonce', config.nonce || '' );
		fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } );
	} );
})();
