<?php

class OpenIzi_Gateway_Test extends OpenIzi_TestCase {

	/** @var OpenIzi_Gateway */
	private $gateway;

	public function set_up() {
		parent::set_up();
		wc_load_cart();
		wc_clear_notices();
		$this->gateway = new OpenIzi_Gateway();
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	public function test_availability() {
		$this->assertTrue( $this->gateway->is_available() );
		update_option( 'woocommerce_currency', 'USD' );
		$this->assertFalse( $this->gateway->is_available() );
		update_option( 'woocommerce_currency', 'MZN' );
		$this->setting( 'production_subscription_key', '' );
		$this->assertFalse( $this->gateway->is_available() );
		$this->assertTrue( $this->gateway->needs_setup() );
	}

	public function test_references_need_an_entity() {
		$this->assertArrayHasKey( 'R', OpenIzi_Plugin::methods() );
		$this->setting( 'reference_entity', '' );
		$this->assertArrayNotHasKey( 'R', OpenIzi_Plugin::methods() );
	}

	/** @dataProvider inputs */
	public function test_validation( $type, $phone, $valid ) {
		$_POST = array(
			'openizi_method' => $type,
			'openizi_phone'  => $phone,
		);
		$this->assertSame( $valid, $this->gateway->validate_fields() );
		$this->assertCount( $valid ? 0 : 1, wc_get_notices( 'error' ) );
	}

	public function inputs() {
		return array(
			array( 'M', '84 123 4567', true ),
			array( 'M', '+258851234567', true ),
			array( 'M', '861234567', false ),
			array( 'E', '871234567', true ),
			array( 'E', '841234567', false ),
			array( 'I', '821234567', true ),
			array( 'S', '', true ),
			array( 'X', '841234567', false ),
			array( '', '', false ),
		);
	}

	public function test_push_payment_goes_to_the_payment_page() {
		$order  = $this->order();
		$_POST  = array(
			'openizi_method' => 'M',
			'openizi_phone'  => '841234567',
		);
		$result = $this->gateway->process_payment( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		$this->assertStringContainsString( 'order-pay', $result['redirect'] );

		ob_start();
		$this->gateway->payment_page( $order->get_id() );
		$page = ob_get_clean();
		$this->assertStringContainsString( 'data-state="waiting"', $page );
		$this->assertStringContainsString( '84*****67', $page );
	}

	public function test_reference_is_shown_and_emailed() {
		$order  = $this->order();
		$_POST  = array( 'openizi_method' => 'R' );
		$result = $this->gateway->process_payment( $order->get_id() );
		$this->assertStringContainsString( 'order-received', $result['redirect'] );
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( 'on-hold', $order->get_status() );

		ob_start();
		$this->gateway->thankyou_page( $order->get_id() );
		$this->assertStringContainsString( '123 456 789', ob_get_clean() );
		ob_start();
		$this->gateway->email_reference( $order, false, true );
		$this->assertStringContainsString( '123456789', ob_get_clean() );
		ob_start();
		$this->gateway->email_reference( $order, true );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_refused_payment_shows_an_error() {
		$order = $this->order();
		$_POST = array(
			'openizi_method' => 'M',
			'openizi_phone'  => '841234567',
		);
		$this->bank->will( 'doPayment', Fake_Bank::error( '01.32' ) );
		$this->assertSame( 'failure', $this->gateway->process_payment( $order->get_id() )['result'] );
		$this->assertCount( 1, wc_get_notices( 'error' ) );
	}

	public function test_widget_escapes_and_keeps_the_input() {
		$_POST = array(
			'openizi_method' => 'E',
			'openizi_phone'  => '86"><script>',
		);
		ob_start();
		$this->gateway->payment_fields();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '"><script>', $html );
		$this->assertMatchesRegularExpression( '/value="E"[^>]*checked/s', $html );
		$this->assertSame( 5, substr_count( $html, 'type="radio"' ) );
	}
}
