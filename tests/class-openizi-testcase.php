<?php
/**
 * Shared helpers.
 */
abstract class OpenIzi_TestCase extends WP_UnitTestCase {

	/** @var Fake_Bank */
	protected $bank;

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_currency', 'MZN' );
		update_option(
			'woocommerce_openizi_settings',
			array(
				'enabled'                     => 'yes',
				'environment'                 => 'production',
				'production_subscription_key' => 'test-key',
				'production_contract_code'    => 'TEST',
				'sandbox_subscription_key'    => 'sandbox-key',
				'sandbox_contract_code'       => 'SANDBOX',
				'methods'                     => array( 'I', 'S', 'M', 'E', 'R' ),
				'reference_entity'            => '12345',
				'reference_days'              => '3',
			)
		);
		$this->bank = new Fake_Bank();
	}

	protected function setting( $key, $value ) {
		update_option( 'woocommerce_openizi_settings', array( $key => $value ) + get_option( 'woocommerce_openizi_settings' ) );
	}

	protected function order( $total = '150.50' ) {
		$order = wc_create_order();
		$order->set_currency( 'MZN' );
		$order->set_payment_method( 'openizi' );
		$order->set_total( $total );
		$order->save();

		return $order;
	}

	/** Start a payment that the bank accepts. */
	protected function start( $order, $type = 'M', $phone = '841234567' ) {
		$payment = OpenIzi_Payments::start( $order, $type, $phone );
		$this->assertIsObject( $payment );
		$this->assertNotWPError( $payment );

		return $payment;
	}

	protected function status( $status, $payment, array $extra = array() ) {
		return $extra + array(
			'paymentStatus' => $status,
			'amount'        => (float) $payment->amount,
			'paymentType'   => $payment->type,
		);
	}

	/** Ask the bank again, as if time had passed since the previous check. */
	protected function check( $payment ) {
		OpenIzi_Store::update( $payment->id, array( 'checked_at' => 0 ) );

		return OpenIzi_Payments::verify( $payment );
	}

	/** Start a payment and have the bank confirm it. */
	protected function pay( $order, $type = 'M', $phone = '841234567' ) {
		$payment = $this->start( $order, $type, $phone );
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$payment = $this->check( $payment );
		$this->assertSame( 'paid', $payment->status );

		return $payment;
	}

	/** Make a payment look older. */
	protected function age( $payment, $seconds ) {
		OpenIzi_Store::update(
			$payment->id,
			array(
				'created_at'    => time() - $seconds,
				'next_check_at' => time() - 1,
				'checked_at'    => 0,
			)
		);

		return OpenIzi_Store::get( $payment->id );
	}

	protected function post( $route, array $body ) {
		$request = new WP_REST_Request( 'POST', '/openizi/v1/' . $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	protected function notes( $order ) {
		return implode( "\n", wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
	}
}
