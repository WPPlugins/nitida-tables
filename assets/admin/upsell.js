/* Nitida Tables: dismiss buttons of the Pro prompts. */
( function () {
	'use strict';
	var C = window.nitidaTablesUpsell || {};
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.tt-upsell-dismiss' ) : null;
		if ( ! btn ) { return; }
		var box = btn.closest( '[data-tt-upsell]' );
		if ( box ) { box.hidden = true; }
		var h = document.querySelector( '.tt-wrap h1' );
		if ( h ) { h.setAttribute( 'tabindex', '-1' ); h.focus( { preventScroll: true } ); }
		if ( ! C.ajaxUrl || ! window.fetch ) { return; }
		var body = new URLSearchParams();
		body.set( 'action', C.action );
		body.set( 'nonce', C.nonce );
		body.set( 'key', btn.getAttribute( 'data-key' ) || '' );
		window.fetch( C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function () {} );
	} );
}() );
