/* Countdown and dismissal of the winter sale strip (class-sale-banner.php). */
( function () {
	var banner = document.querySelector( '.emcp-winter' );
	if ( ! banner ) return;
	var end = parseInt( banner.getAttribute( 'data-emcp-end' ), 10 );
	var timer;
	var remove = function () {
		clearInterval( timer );
		banner.remove();
	};
	var tick = function () {
		var left = end - Math.floor( Date.now() / 1000 );
		if ( left <= 0 ) {
			remove();
			return;
		}
		var parts = {
			d: Math.floor( left / 86400 ),
			h: Math.floor( left / 3600 ) % 24,
			m: Math.floor( left / 60 ) % 60,
			s: left % 60,
		};
		Object.keys( parts ).forEach( function ( k ) {
			banner.querySelector( '[data-emcp-t="' + k + '"]' ).textContent = String( parts[ k ] ).padStart( 2, '0' );
		} );
	};
	timer = setInterval( tick, 1000 );
	tick();
	banner.querySelector( '.emcp-winter__dismiss' ).addEventListener( 'click', function () {
		var body = new URLSearchParams( {
			action: 'emcp_tools_dismiss_sale_banner',
			nonce: banner.getAttribute( 'data-emcp-nonce' ),
		} );
		remove();
		fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } );
	} );
} )();
