( function ( registry, settings, element ) {
	'use strict';

	var el = element.createElement;
	var data = settings.getSetting( 'openizi_data', null );
	if ( ! data ) {
		return;
	}

	var types = Object.keys( data.methods );

	function localPhone( value ) {
		return value.replace( /\D+/g, '' ).replace( /^(?:00)?258(?=\d{9}$)/, '' );
	}

	function Brand() {
		return el(
			'div',
			{ className: 'openizi__brand' },
			el( 'span', null, data.text.payWith ),
			data.logoUrl
				? el( 'img', { className: 'openizi__logo', src: data.logoUrl, alt: 'Millennium bim' } )
				: el( 'span', { className: 'openizi__wordmark' }, 'Millennium ', el( 'small', null, 'bim' ) )
		);
	}

	function Method( props ) {
		var id = 'openizi-method-' + props.type;
		return el(
			'label',
			{ className: 'openizi__method', htmlFor: id },
			el( 'input', {
				type: 'radio',
				name: 'openizi_method',
				id: id,
				value: props.type,
				checked: props.checked,
				onChange: props.onSelect,
			} ),
			el(
				'span',
				{ className: 'openizi__row' },
				el( 'span', { className: 'openizi__icon openizi__icon--' + props.method.icon, 'aria-hidden': true } ),
				el( 'span', null, props.method.title )
			)
		);
	}

	function Content( props ) {
		var billing = props.billing && props.billing.billingAddress ? props.billing.billingAddress.phone || '' : '';
		var typeState = element.useState( types[ 0 ] );
		var phoneState = element.useState( null );
		var type = typeState[ 0 ];
		var method = data.methods[ type ];
		var billingPhone = localPhone( billing );
		// Follows the billing phone until the customer types another one.
		var phone = phoneState[ 0 ] !== null ? phoneState[ 0 ] : /^8[2-7]\d{7}$/.test( billingPhone ) ? billingPhone : '';
		var onPaymentSetup = props.eventRegistration.onPaymentSetup;
		var responses = props.emitResponse.responseTypes;

		element.useEffect(
			function () {
				return onPaymentSetup( function () {
					var number = localPhone( phone );
					if ( method.phone && ! new RegExp( '^' + method.pattern + '$' ).test( number ) ) {
						return { type: responses.ERROR, message: data.text.invalidPhone.replace( '%s', method.title ) };
					}
					return {
						type: responses.SUCCESS,
						meta: { paymentMethodData: { openizi_method: type, openizi_phone: method.phone ? number : '' } },
					};
				} );
			},
			[ onPaymentSetup, responses, type, phone, method ]
		);

		return el(
			element.Fragment,
			null,
			data.description ? el( 'p', null, data.description ) : null,
			el(
				'div',
				{ className: 'openizi', role: 'group', 'aria-label': data.title },
				el( Brand ),
				el(
					'div',
					{ className: 'openizi__methods' },
					types.map( function ( key ) {
						return el( Method, {
							key: key,
							type: key,
							method: data.methods[ key ],
							checked: key === type,
							onSelect: function () {
								typeState[ 1 ]( key );
							},
						} );
					} )
				),
				el(
					'div',
					{ className: 'openizi__card' },
					el( 'p', { className: 'openizi__title' }, method.title ),
					method.phone
						? el(
								'div',
								null,
								el( 'label', { htmlFor: 'openizi-phone' }, data.text.phone ),
								el( 'input', {
									type: 'tel',
									className: 'openizi__input',
									id: 'openizi-phone',
									value: phone,
									inputMode: 'tel',
									autoComplete: 'tel-national',
									maxLength: 17,
									placeholder: '8x xxx xxxx',
									onChange: function ( event ) {
										phoneState[ 1 ]( event.target.value );
									},
								} )
						  )
						: null,
					el( 'p', { className: 'openizi__hint' }, method.hint )
				)
			)
		);
	}

	registry.registerPaymentMethod( {
		name: 'openizi',
		label: el( 'span', null, data.title ),
		ariaLabel: data.title,
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: function () {
			return types.length > 0;
		},
		supports: { features: data.supports },
	} );
} )( window.wc.wcBlocksRegistry, window.wc.wcSettings, window.wp.element );
