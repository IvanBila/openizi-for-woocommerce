( function () {
	'use strict';

	var config = window.openiziPayment;
	var panel = document.querySelector( '[data-openizi-panel]' );
	if ( ! config || ! panel ) {
		return;
	}

	var started = Date.now();

	function find( name ) {
		return panel.querySelector( '[data-openizi-' + name + ']' );
	}

	function drawQrCode() {
		var box = find( 'qr' );
		if ( box ) {
			box.appendChild( window.openiziQrCode.createImage( box.dataset.openiziQr, box.dataset.label ) );
		}
	}

	function show( view ) {
		var waiting = view.state === 'waiting';
		var qr = find( 'qr' );

		panel.dataset.state = view.state;
		find( 'message' ).textContent = view.message;
		find( 'hint' ).textContent = view.hint;
		find( 'waiting' ).hidden = ! waiting;
		find( 'retry' ).hidden = ! view.retry;
		if ( view.retry ) {
			find( 'retry' ).href = view.retry;
		}
		if ( qr && ! waiting ) {
			qr.remove();
			find( 'result' ).hidden = false;
		}
		if ( view.redirect ) {
			setTimeout( function () {
				window.location.assign( view.redirect );
			}, 1500 );
		}
	}

	function schedule() {
		// Ask less often once it is clear that the customer is taking their time.
		setTimeout( check, Date.now() - started < 300000 ? 5000 : 20000 );
	}

	function check() {
		fetch( config.url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { order_id: config.orderId, key: config.key } ),
		} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}
				return response.json();
			} )
			.then( function ( view ) {
				show( view );
				if ( view.state === 'waiting' ) {
					schedule();
				}
			} )
			.catch( schedule );
	}

	drawQrCode();
	if ( config.state !== 'failed' ) {
		check();
	}
} )();
