/**
 * Lean Cart Recovery: sends the checkout email (and name/phone) once it is valid, so the cart can be recovered.
 */
( function () {
	'use strict';

	var cfg = window.leanCartRecovery;
	var last = '';
	var timer;
	var pattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	if ( ! cfg || ! window.fetch ) {
		return;
	}

	function value( id ) {
		var el = document.getElementById( id );
		return el ? String( el.value ).trim() : '';
	}

	function send() {
		var data = {
			email: value( 'billing_email' ),
			first_name: value( 'billing_first_name' ),
			phone: value( 'billing_phone' )
		};
		var key = JSON.stringify( data );
		if ( ! pattern.test( data.email ) || key === last ) {
			return;
		}
		last = key;
		var body = new URLSearchParams( data );
		body.append( 'action', 'lean_cart_recovery_capture' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'lang', cfg.lang || '' );
		window.fetch( cfg.url, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function () {} );
	}

	function queue( event ) {
		if ( event && ( ! event.target || ! /^billing_(email|first_name|phone)$/.test( event.target.id ) ) ) {
			return;
		}
		window.clearTimeout( timer );
		timer = window.setTimeout( send, 800 );
	}

	document.addEventListener( 'change', queue, true );
	document.addEventListener( 'focusout', queue, true );
	window.addEventListener( 'load', function () {
		queue();
	} );
}() );
