<?php

class OpenIzi_Rest_Test extends OpenIzi_TestCase {

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	public function test_forged_notification_does_not_complete_the_order() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $payment ) );
		$response = $this->post(
			'notification',
			array(
				'operationNumber'   => $payment->operation_number,
				'transactionID_NEP' => $payment->transaction_id,
				'paymentStatus'     => 'P',
				'status'            => 'OK',
				'amount'            => 150.5,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( wc_get_order( $order->get_id() )->is_paid() );
	}

	public function test_notification_is_confirmed_with_the_bank() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$body = array( 'operationNumber' => $payment->operation_number );
		$this->post( 'notification', $body );
		$this->post( 'notification', $body );
		$this->assertTrue( wc_get_order( $order->get_id() )->is_paid() );
		$this->assertCount( 1, $this->bank->sent( 'getPaymentStatus' ) );
	}

	public function test_notification_recovers_a_payment_with_unknown_outcome() {
		$order = $this->order();
		$this->bank->will( 'doPayment', new WP_Error( 'timeout', 'Timed out' ) );
		$payment = $this->start( $order );
		$body    = array(
			'operationNumber'   => $payment->operation_number,
			'transactionID_NEP' => 'FORGED000001',
		);

		// A transaction sent by a stranger may not reject the payment.
		$this->bank->will( 'getPaymentStatus', $this->status( 'R', $payment ) );
		$this->post( 'notification', $body );
		$payment = OpenIzi_Store::get( $payment->id );
		$this->assertSame( 'pending', $payment->status );
		$this->assertSame( '', $payment->transaction_id );

		OpenIzi_Store::update( $payment->id, array( 'checked_at' => 0 ) );
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$this->post( 'notification', array( 'transactionID_NEP' => 'NEPREAL00001' ) + $body );
		$this->assertSame( 'NEPREAL00001', wc_get_order( $order->get_id() )->get_transaction_id() );
	}

	public function test_transaction_of_another_order_is_not_accepted() {
		$paid  = $this->pay( $this->order() );
		$order = $this->order();
		$this->bank->will( 'doPayment', 502 );
		$payment = $this->start( $order, 'M', '851234567' );
		$before  = count( $this->bank->sent( 'getPaymentStatus' ) );
		$this->post(
			'notification',
			array(
				'operationNumber'   => $payment->operation_number,
				'transactionID_NEP' => $paid->transaction_id,
			)
		);
		$this->assertCount( $before, $this->bank->sent( 'getPaymentStatus' ) );
		$this->assertFalse( wc_get_order( $order->get_id() )->is_paid() );
	}

	public function test_unusable_notifications_are_ignored() {
		foreach ( array( array(), array( 'operationNumber' => 'nope' ), array( 'operationNumber' => array( 'x' ) ) ) as $body ) {
			$this->assertSame( array( 'received' => true ), $this->post( 'notification', $body )->get_data() );
		}
		$this->assertSame( array(), $this->bank->requests );
	}

	public function test_status_needs_the_order_key() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$body    = array(
			'order_id' => $order->get_id(),
			'key'      => 'wrong',
		);
		$this->assertSame( 401, $this->post( 'status', $body )->get_status() );
		$this->assertSame( array(), $this->bank->sent( 'getPaymentStatus' ) );

		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$view = $this->post( 'status', array( 'key' => $order->get_order_key() ) + $body )->get_data();
		$this->assertSame( 'paid', $view['state'] );
		$this->assertStringContainsString( 'order-received', $view['redirect'] );
	}
}
