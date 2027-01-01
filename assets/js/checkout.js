( function ( $ ) {
	'use strict';

	function sync() {
		document.querySelectorAll( '[data-openizi-widget]' ).forEach( function ( widget ) {
			var method = widget.querySelector( 'input[name="openizi_method"]:checked' );
			if ( ! method ) {
				return;
			}
			widget.querySelector( '[data-openizi-title]' ).textContent = method.dataset.title;
			widget.querySelector( '[data-openizi-hint]' ).textContent = method.dataset.hint;
			widget.querySelector( '[data-openizi-phone]' ).hidden = ! method.dataset.phone;
		} );
	}

	var copied = '';

	// Follows the billing phone until the customer types another one.
	function copyPhone() {
		var billing = document.getElementById( 'billing_phone' );
		var input = document.getElementById( 'openizi-phone' );
		if ( ! billing || ! input || ( input.value && input.value !== copied ) ) {
			return;
		}
		var digits = billing.value.replace( /\D+/g, '' ).replace( /^(?:00)?258(?=\d{9}$)/, '' );
		if ( /^8[2-7]\d{7}$/.test( digits ) ) {
			copied = digits;
			input.value = digits;
		}
	}

	$( document.body ).on( 'change', '#billing_phone', copyPhone );
	$( document.body ).on( 'updated_checkout', copyPhone );
	$( document.body ).on( 'change', 'input[name="openizi_method"]', sync );
	// WooCommerce redraws the payment methods and then restores what was filled in.
	$( document.body ).on( 'updated_checkout', sync );
	$( sync );
} )( jQuery );
