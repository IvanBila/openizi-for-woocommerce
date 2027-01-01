<?php

class OpenIzi_Payments_Test extends OpenIzi_TestCase {

	/** @dataProvider types */
	public function test_payment_is_completed_once_the_bank_confirms_it( $type, $phone ) {
		$order   = $this->order();
		$payment = $this->start( $order, $type, $phone );
		$this->assertTrue( wc_get_order( $order->get_id() )->needs_payment() );

		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $payment ), $this->status( 'P', $payment ) );
		$this->assertSame( 'pending', $this->check( $payment )->status );
		$this->assertSame( 'paid', $this->check( $payment )->status );

		$order = wc_get_order( $order->get_id() );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( $payment->transaction_id, $order->get_transaction_id() );
	}

	public function types() {
		return array(
			'IZI'       => array( 'I', '841234567' ),
			'SmartIZI'  => array( 'S', '' ),
			'M-Pesa'    => array( 'M', '851234567' ),
			'e-Mola'    => array( 'E', '871234567' ),
			'reference' => array( 'R', '' ),
		);
	}

	public function test_different_amount_or_type_does_not_complete_the_order() {
		foreach ( array( array( 'amount' => 1 ), array( 'paymentType' => 'E' ), array( 'amount' => null ) ) as $i => $difference ) {
			$order   = $this->order();
			$payment = $this->start( $order, 'M', '84123456' . $i );
			$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment, $difference ) );
			$payment = $this->check( $payment );
			$this->assertSame( 'pending', $payment->status );
			$this->assertSame( '1', $payment->needs_review );
			$this->assertFalse( wc_get_order( $order->get_id() )->is_paid() );
		}
	}

	public function test_rejection_lets_the_customer_try_again() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$this->bank->will( 'getPaymentStatus', $this->status( 'R', $payment, array( 'rejectionReason' => '02' ) ) );
		$payment = $this->check( $payment );
		$order   = wc_get_order( $order->get_id() );
		$this->assertSame( 'rejected', $payment->status );
		$this->assertSame( 'failed', $order->get_status() );
		$view = OpenIzi_Plugin::describe( $order, $payment );
		$this->assertSame( 'failed', $view['state'] );
		$this->assertNotEmpty( $view['retry'] );

		$this->assertSame( 'paid', $this->pay( $order, 'E', '861234567' )->status );
		$this->assertTrue( wc_get_order( $order->get_id() )->is_paid() );
	}

	public function test_cancelled_reference_cancels_the_order() {
		$order = $this->order();
		$order->update_status( 'on-hold' );
		$payment = $this->start( $order, 'R', '' );
		$this->bank->will( 'getPaymentStatus', $this->status( 'C', $payment ) );
		$this->assertSame( 'cancelled', $this->check( $payment )->status );
		$this->assertSame( 'cancelled', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_bank_is_not_asked_too_often() {
		$payment = $this->start( $this->order() );
		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $payment ) );
		OpenIzi_Payments::verify( $payment );
		OpenIzi_Payments::verify( $payment );
		$this->assertCount( 1, $this->bank->sent( 'getPaymentStatus' ) );
	}

	public function test_phone_number_can_be_used_once_a_minute() {
		$this->start( $this->order() );
		$error = OpenIzi_Payments::start( $this->order(), 'M', '841234567' );
		$this->assertSame( 'openizi_wait', $error->get_error_code() );
		$this->assertCount( 1, $this->bank->sent( 'doPayment' ) );
		$this->start( $this->order(), 'M', '841234568' );
	}

	public function test_double_submit_sends_one_request() {
		$order = $this->order();
		$first = $this->start( $order );
		$this->assertSame( $first->id, $this->start( $order )->id );
		$this->assertCount( 1, $this->bank->sent( 'doPayment' ) );
	}

	public function test_paid_order_is_not_charged_again() {
		$order = $this->order();
		$this->pay( $order );
		$this->assertSame( 'paid', $this->start( $order, 'E', '861234567' )->status );
		$this->assertCount( 1, $this->bank->sent( 'doPayment' ) );
	}

	public function test_locked_order_is_left_alone() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$other   = new mysqli();
		$host    = explode( ':', DB_HOST );
		$other->real_connect( $host[0], DB_USER, DB_PASSWORD, DB_NAME, isset( $host[1] ) ? (int) $host[1] : 3306 );
		$name = OpenIzi_Store::lock_name( 'order_' . $order->get_id() );
		$this->assertSame( '1', $other->query( "SELECT GET_LOCK('$name', 0)" )->fetch_row()[0] );

		$this->assertSame( 'openizi_busy', OpenIzi_Payments::start( $order, 'M', '841234567' )->get_error_code() );
		$this->assertSame( 'openizi_busy', OpenIzi_Payments::refund( $order, '150.50' )->get_error_code() );
		$other->close();

		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$this->assertSame( 'paid', $this->check( $payment )->status );
	}

	public function test_order_is_completed_once_when_two_checks_overlap() {
		$order     = $this->order();
		$payment   = $this->start( $order );
		$completed = 0;
		add_action(
			'woocommerce_payment_complete',
			static function () use ( &$completed ) {
				++$completed;
			}
		);
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ), $this->status( 'P', $payment ) );

		// A notification arrives while the first check waits for the bank.
		$nested                 = false;
		$this->bank->on_request = function ( $operation ) use ( &$nested, $payment ) {
			if ( 'getPaymentStatus' === $operation && ! $nested ) {
				$nested = true;
				$this->check( $payment );
			}
		};
		$this->check( $payment );
		$this->assertCount( 2, $this->bank->sent( 'getPaymentStatus' ) );
		$this->assertSame( 1, $completed );
	}

	public function test_second_payment_of_an_order_is_flagged() {
		$order = $this->order();
		$first = $this->age( $this->start( $order ), 600 );
		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $first ) );
		$second = $this->start( $order, 'E', '861234567' );
		$this->assertNotSame( $first->id, $second->id );

		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $second ), $this->status( 'P', $first ) );
		$this->assertSame( '0', $this->check( $second )->needs_review );
		$this->assertSame( '1', $this->check( $first )->needs_review );
		$this->assertSame( $second->transaction_id, wc_get_order( $order->get_id() )->get_transaction_id() );
		$this->assertStringContainsString( 'duplicate', $this->notes( $order ) );
	}

	public function test_changed_total_is_held_for_review() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$order->set_total( '999' );
		$order->save();
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		$this->assertSame( '1', $this->check( $payment )->needs_review );
		$this->assertSame( 'on-hold', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_background_check_completes_payments() {
		$order   = $this->order();
		$payment = $this->age( $this->start( $order ), 600 );
		$this->bank->will( 'getPaymentStatus', $this->status( 'P', $payment ) );
		do_action( OpenIzi_Plugin::CHECK_HOOK );
		$this->assertTrue( wc_get_order( $order->get_id() )->is_paid() );
		$this->assertSame( array(), OpenIzi_Store::due( 10 ) );
	}

	public function test_background_check_survives_an_outage() {
		$order   = $this->order();
		$payment = $this->age( $this->start( $order ), 600 );
		$this->bank->will( 'getPaymentStatus', 503 );
		OpenIzi_Payments::check_due();
		$payment = OpenIzi_Store::get( $payment->id );
		$this->assertSame( 'pending', $payment->status );
		$this->assertGreaterThan( time(), (int) $payment->next_check_at );
	}

	public function test_reference_expires_after_its_due_date() {
		$order = $this->order();
		$order->update_status( 'on-hold' );
		$payment = $this->start( $order, 'R', '' );
		$this->assertSame( '123456789', $payment->reference_number );
		$this->assertSame( OpenIzi_Util::bank_date( 3 ), $this->bank->sent( 'registerReference' )[0]['body']['dueDate'] );

		OpenIzi_Store::update( $payment->id, array( 'due_date' => OpenIzi_Util::bank_date( 0, time() - 3 * DAY_IN_SECONDS ) ) );
		$this->age( $payment, WEEK_IN_SECONDS );
		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $payment ) );
		OpenIzi_Payments::check_due();
		$this->assertSame( 'expired', OpenIzi_Store::get( $payment->id )->status );
		$this->assertSame( 'cancelled', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_payment_without_a_result_ends_unresolved() {
		$order   = $this->order();
		$payment = $this->age( $this->start( $order ), 2 * DAY_IN_SECONDS );
		$this->bank->will( 'getPaymentStatus', $this->status( 'N', $payment ), $this->status( 'N', $payment ) );
		OpenIzi_Payments::check_due();
		$this->assertSame( 'pending', OpenIzi_Store::get( $payment->id )->status );
		$this->assertSame( '1', OpenIzi_Store::get( $payment->id )->needs_review );
		$this->age( $payment, 9 * DAY_IN_SECONDS );
		OpenIzi_Payments::check_due();
		$this->assertSame( 'unresolved', OpenIzi_Store::get( $payment->id )->status );
	}

	public function test_woocommerce_does_not_cancel_an_order_being_paid() {
		$order = $this->order();
		$this->assertTrue( apply_filters( 'woocommerce_cancel_unpaid_order', true, $order ) );
		$payment = $this->start( $order );
		$this->assertFalse( apply_filters( 'woocommerce_cancel_unpaid_order', true, $order ) );
		$this->age( $payment, 2 * DAY_IN_SECONDS );
		$this->assertTrue( apply_filters( 'woocommerce_cancel_unpaid_order', true, $order ) );
	}

	public function test_refund_confirmed_by_the_bank() {
		$order   = $this->order();
		$payment = $this->pay( $order );
		$gateway = WC()->payment_gateways()->payment_gateways()['openizi'];
		$order   = wc_get_order( $order->get_id() );
		$this->assertTrue( $gateway->can_refund_order( $order ) );
		$this->assertWPError( $gateway->process_refund( $order->get_id(), '50.00' ) );
		$this->assertSame( array(), $this->bank->sent( 'cancelTransaction' ) );

		$this->assertTrue( $gateway->process_refund( $order->get_id(), '150.50' ) );
		$this->assertTrue( $gateway->process_refund( $order->get_id(), '150.50' ) );
		$sent = $this->bank->sent( 'cancelTransaction' );
		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( '"amount":150.50}', $sent[0]['raw'] );
		$this->assertSame( 'refunded', OpenIzi_Store::get( $payment->id )->refund_status );
	}

	public function test_pending_refund_is_recorded_when_the_bank_finishes() {
		$order   = $this->order();
		$payment = $this->pay( $order );
		$order   = wc_get_order( $order->get_id() );
		$this->bank->will( 'cancelTransaction', array( 'cancelation_devolution' => 'P' ) );
		$this->assertSame( 'openizi_refund_pending', OpenIzi_Payments::refund( $order, '150.50' )->get_error_code() );
		$this->assertSame( 'openizi_refund_pending', OpenIzi_Payments::refund( $order, '150.50' )->get_error_code() );
		$this->assertCount( 1, $this->bank->sent( 'cancelTransaction' ) );

		$this->age( $payment, 600 );
		$this->bank->will( 'getPaymentStatus', $this->status( 'C', $payment, array( 'cancelationDevolution' => 'P' ) ) );
		OpenIzi_Payments::check_due();
		$this->assertSame( '0.00', wc_format_decimal( wc_get_order( $order->get_id() )->get_total_refunded(), 2 ) );

		$this->age( $payment, 600 );
		$this->bank->will( 'getPaymentStatus', $this->status( 'C', $payment, array( 'cancelationDevolution' => 'S' ) ) );
		OpenIzi_Payments::check_due();
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( 'refunded', $order->get_status() );
		$this->assertSame( '150.50', wc_format_decimal( $order->get_total_refunded(), 2 ) );
	}

	public function test_refund_that_is_refused_or_unknown() {
		$order   = $this->order();
		$payment = $this->pay( $order );
		$order   = wc_get_order( $order->get_id() );

		$this->bank->will( 'cancelTransaction', Fake_Bank::error( '09.01', 'Not allowed' ) );
		$this->assertStringContainsString( '0901', OpenIzi_Payments::refund( $order, '150.50' )->get_error_message() );
		$this->assertSame( '', OpenIzi_Store::get( $payment->id )->refund_status );

		$this->bank->will( 'cancelTransaction', new WP_Error( 'timeout', 'Timed out' ) );
		$this->bank->will( 'getPaymentStatus', $this->status( 'C', $payment, array( 'cancelationDevolution' => 'N' ) ) );
		$this->assertWPError( OpenIzi_Payments::refund( $order, '150.50' ) );
		$this->assertSame( 'refused', OpenIzi_Store::get( $payment->id )->refund_status );
	}

	public function test_references_cannot_be_refunded() {
		$order = $this->order();
		$this->pay( $order, 'R', '' );
		$order = wc_get_order( $order->get_id() );
		$this->assertFalse( WC()->payment_gateways()->payment_gateways()['openizi']->can_refund_order( $order ) );
		$this->assertWPError( OpenIzi_Payments::refund( $order, '150.50' ) );
	}
}
