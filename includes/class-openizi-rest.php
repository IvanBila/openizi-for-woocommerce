<?php
/**
 * REST endpoints.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Receives bank notifications and tells the payment page how a payment is going.
 */
class OpenIzi_Rest {

	const ROUTE = 'openizi/v1';

	/**
	 * Register the routes.
	 */
	public static function register() {
		register_rest_route(
			self::ROUTE,
			'/notification',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'notification' ),
				// The bank does not sign notifications. They are never trusted.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::ROUTE,
			'/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'has_order_key' ),
				'args'                => array(
					'order_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'key'      => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * URL that the bank notifies.
	 *
	 * @return string
	 */
	public static function notification_url() {
		/**
		 * Filters the notification URL, e.g. to use a tunnel during development.
		 *
		 * @param string $url URL.
		 */
		return apply_filters( 'openizi_notification_url', rest_url( self::ROUTE . '/notification' ) );
	}

	/**
	 * Handle a notification. It only tells us which payment to ask the bank about.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function notification( WP_REST_Request $request ) {
		$operation   = $request->get_param( 'operationNumber' );
		$transaction = $request->get_param( 'transactionID_NEP' );
		$payment     = is_scalar( $operation ) ? OpenIzi_Store::find_by_operation( (string) $operation ) : null;

		if ( $payment && 'pending' === $payment->status ) {
			$transaction = is_string( $transaction ) && preg_match( '/^[A-Za-z0-9-]{8,64}$/', $transaction ) ? $transaction : '';
			$payment     = OpenIzi_Payments::verify( $payment, $transaction, 3 );

			if ( 'pending' === $payment->status && $payment->next_check_at > time() + MINUTE_IN_SECONDS ) {
				OpenIzi_Store::update( $payment->id, array( 'next_check_at' => time() + MINUTE_IN_SECONDS ) );
			}
		}

		return new WP_REST_Response( array( 'received' => true ) );
	}

	/**
	 * Whether the request carries the secret key of the order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function has_order_key( WP_REST_Request $request ) {
		$order = wc_get_order( $request['order_id'] );

		return $order instanceof WC_Order && hash_equals( $order->get_order_key(), (string) $request['key'] );
	}

	/**
	 * State of the latest payment of an order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function status( WP_REST_Request $request ) {
		$payment = OpenIzi_Store::latest( $request['order_id'] );
		if ( $payment ) {
			OpenIzi_Payments::verify( $payment );
		}

		$order    = wc_get_order( $request['order_id'] );
		$response = new WP_REST_Response( OpenIzi_Plugin::describe( $order, OpenIzi_Store::latest( $order->get_id() ) ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
