<?php

class OpenIzi_Client_Test extends OpenIzi_TestCase {

	public function test_request_format() {
		$order = $this->order( '19.99' );
		$this->start( $order );

		$session = $this->bank->sent( 'getSession' )[0];
		$this->assertSame( 'P', $session['body']['sessionType'] );
		$this->assertArrayNotHasKey( 'amount', $session['body'] );

		$request = $this->bank->sent( 'doPayment' )[0];
		$this->assertSame( 'https://openizi.millenniumbim.co.mz/OpenPaymentBroker/doPayment', $request['url'] );
		$this->assertSame( 'test-key', $request['headers']['Ocp-Apim-Subscription-Key'] );
		$this->assertStringContainsString( '"amount":19.99}', $request['raw'] );
		$this->assertSame( 'TEST', $request['body']['contract_code'] );
		$this->assertSame( OpenIzi_Util::bank_date(), $request['body']['todayDate'] );
		$this->assertSame( 'M', $request['body']['paymentType'] );
		$this->assertSame( '841234567', $request['body']['phoneNumber'] );
		$this->assertStringStartsWith( $order->get_id() . 'X', $request['body']['operationNumber'] );
		$this->assertStringContainsString( 'openizi/v1/notification', $request['body']['callbackUrl'] );
	}

	public function test_sandbox_uses_the_simulator() {
		$this->setting( 'environment', 'sandbox' );
		$this->start( $this->order() );
		$request = $this->bank->sent( 'doPaymentSandbox' )[0];
		$this->assertStringStartsWith( 'https://sbopenizi.', $request['url'] );
		$this->assertSame( 'SANDBOX', $request['body']['contract_code'] );
		$this->assertSame( array(), $this->bank->sent( 'doPayment' ) );
	}

	public function test_refused_session_is_replaced_once() {
		$this->bank->will( 'doPayment', Fake_Bank::error( '06.02' ) );
		$this->start( $this->order() );
		$sent = $this->bank->sent( 'doPayment' );
		$this->assertCount( 2, $sent );
		$this->assertNotSame( $sent[0]['body']['sessionId'], $sent[1]['body']['sessionId'] );

		$this->bank->will( 'doPayment', Fake_Bank::error( '06.02' ), Fake_Bank::error( '06.02' ) );
		$this->assertWPError( OpenIzi_Payments::start( $this->order(), 'E', '861234567' ) );
		$this->assertCount( 4, $this->bank->sent( 'doPayment' ) );
	}

	public function test_error_with_http_200_is_an_error() {
		$order = $this->order();
		$this->bank->will( 'doPayment', Fake_Bank::error( '04.02', 'Above the limit' ) );
		$error = OpenIzi_Payments::start( $order, 'M', '841234567' );
		$this->assertWPError( $error );
		$this->assertStringContainsString( 'maximum', $error->get_error_message() );
		$this->assertSame( 'failed', OpenIzi_Store::latest( $order->get_id() )->status );
		$this->assertStringContainsString( '[0402] Above the limit', $this->notes( $order ) );
		$this->assertTrue( wc_get_order( $order->get_id() )->needs_payment() );
	}

	public function test_failed_session_is_a_plain_failure() {
		$order = $this->order();
		$this->bank->will( 'getSession', new WP_Error( 'timeout', 'Timed out' ) );
		$this->assertWPError( OpenIzi_Payments::start( $order, 'M', '841234567' ) );
		$this->assertSame( 'failed', OpenIzi_Store::latest( $order->get_id() )->status );
	}

	/** @dataProvider unknown_outcomes */
	public function test_unknown_outcome_stays_pending_and_is_not_repeated( $answer ) {
		$order = $this->order();
		$this->bank->will( 'doPayment', $answer );
		$payment = $this->start( $order );
		$this->assertSame( 'pending', $payment->status );
		$this->assertSame( '1', $payment->needs_review );
		$this->assertCount( 1, $this->bank->sent( 'doPayment' ) );
		$this->assertSame( array( $order->get_id() ), OpenIzi_Store::orders_to_review() );

		// Trying again at once must not send a second prompt.
		$this->start( $order );
		$this->assertCount( 1, $this->bank->sent( 'doPayment' ) );
	}

	public function unknown_outcomes() {
		return array(
			'timeout'        => array( new WP_Error( 'timeout', 'Timed out' ) ),
			'http 502'       => array( 502 ),
			'not json'       => array( '<html>' ),
			'no transaction' => array( array( 'transactionID_NEP' => '' ) ),
		);
	}

	public function test_secrets_and_phone_numbers_are_not_stored() {
		$order   = $this->order();
		$payment = $this->start( $order );
		$stored  = wp_json_encode( $payment ) . $this->notes( $order );
		$this->assertStringNotContainsString( '841234567', $stored );
		$this->assertStringNotContainsString( 'test-key', $stored );
	}
}
