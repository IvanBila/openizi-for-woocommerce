<?php
/**
 * WooCommerce payment gateway.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings, checkout form and payment page.
 */
class OpenIzi_Gateway extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = OpenIzi_Plugin::GATEWAY_ID;
		$this->method_title       = __( 'OpenIzi (Millennium bim)', 'openizi-for-woocommerce' );
		$this->method_description = __( 'M-Pesa, e-Mola, USSD IZI, SmartIZI and service payment references through the Millennium bim OpenIzi API.', 'openizi-for-woocommerce' );
		$this->has_fields         = true;
		$this->supports           = array( 'products', 'refunds' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'payment_page' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_reference' ), 10, 3 );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'                     => array(
				'title'   => __( 'Enable', 'openizi-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable OpenIzi payments', 'openizi-for-woocommerce' ),
				'default' => 'no',
			),
			'title'                       => array(
				'title'    => __( 'Title', 'openizi-for-woocommerce' ),
				'type'     => 'text',
				'default'  => __( 'Pay with Millennium bim', 'openizi-for-woocommerce' ),
				'desc_tip' => __( 'Name of the payment method at checkout.', 'openizi-for-woocommerce' ),
			),
			'description'                 => array(
				'title'    => __( 'Description', 'openizi-for-woocommerce' ),
				'type'     => 'textarea',
				'default'  => '',
				'desc_tip' => __( 'Optional text above the payment options.', 'openizi-for-woocommerce' ),
			),
			'methods'                     => array(
				'title'       => __( 'Payment options', 'openizi-for-woocommerce' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'options'     => wp_list_pluck( OpenIzi_Methods::all(), 'title' ),
				'default'     => array( OpenIzi_Methods::MPESA, OpenIzi_Methods::EMOLA ),
				'description' => __( 'Select only the options in your contract with the bank.', 'openizi-for-woocommerce' ),
			),
			'logo_url'                    => array(
				'title'       => __( 'Logo URL', 'openizi-for-woocommerce' ),
				'type'        => 'url',
				'default'     => '',
				'description' => __( 'White version of the official Millennium bim logo, supplied by the bank. Leave empty to show the name as text.', 'openizi-for-woocommerce' ),
			),
			'environment_title'           => array(
				'title'       => __( 'Connection', 'openizi-for-woocommerce' ),
				'type'        => 'title',
				/* translators: %s: URL. */
				'description' => sprintf( __( 'The bank sends payment notifications to %s. The site must be reachable from the internet over HTTPS.', 'openizi-for-woocommerce' ), '<code>' . esc_html( OpenIzi_Rest::notification_url() ) . '</code>' ),
			),
			'environment'                 => array(
				'title'   => __( 'Environment', 'openizi-for-woocommerce' ),
				'type'    => 'select',
				'default' => OpenIzi_Client::SANDBOX,
				'options' => array(
					OpenIzi_Client::SANDBOX    => __( 'Sandbox (test)', 'openizi-for-woocommerce' ),
					OpenIzi_Client::PRODUCTION => __( 'Production (real money)', 'openizi-for-woocommerce' ),
				),
			),
			'sandbox_subscription_key'    => $this->credential_field( __( 'Sandbox subscription key', 'openizi-for-woocommerce' ), OpenIzi_Client::SANDBOX, 'subscription_key' ),
			'sandbox_contract_code'       => $this->credential_field( __( 'Sandbox contract code', 'openizi-for-woocommerce' ), OpenIzi_Client::SANDBOX, 'contract_code' ),
			'simulate'                    => array(
				'title'       => __( 'Sandbox simulator', 'openizi-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Simulate payments in the sandbox', 'openizi-for-woocommerce' ),
				'default'     => 'yes',
				'description' => __( 'The order total decides the result: 250 or 500 fails, 300 or 400 is rejected and any other amount is paid.', 'openizi-for-woocommerce' ),
			),
			'production_subscription_key' => $this->credential_field( __( 'Production subscription key', 'openizi-for-woocommerce' ), OpenIzi_Client::PRODUCTION, 'subscription_key' ),
			'production_contract_code'    => $this->credential_field( __( 'Production contract code', 'openizi-for-woocommerce' ), OpenIzi_Client::PRODUCTION, 'contract_code' ),
			'production_url'              => array(
				'title'       => __( 'Production URL', 'openizi-for-woocommerce' ),
				'type'        => 'url',
				'default'     => OpenIzi_Client::PRODUCTION_URL,
				'description' => __( 'The integration manual does not state this address. Confirm it with the bank before going live.', 'openizi-for-woocommerce' ),
			),
			'reference_title'             => array(
				'title' => __( 'Service payment references', 'openizi-for-woocommerce' ),
				'type'  => 'title',
			),
			'reference_entity'            => array(
				'title'             => __( 'Entity', 'openizi-for-woocommerce' ),
				'type'              => 'text',
				'default'           => '',
				'description'       => __( '5 characters, given by the bank. References are only offered when it is filled in.', 'openizi-for-woocommerce' ),
				'custom_attributes' => array( 'maxlength' => 5 ),
			),
			'reference_days'              => array(
				'title'             => __( 'Days to pay', 'openizi-for-woocommerce' ),
				'type'              => 'number',
				'default'           => 3,
				'custom_attributes' => array(
					'min' => 1,
					'max' => 90,
				),
			),
		);
	}

	/**
	 * Settings field of a credential.
	 *
	 * @param string $title       Field title.
	 * @param string $environment Environment.
	 * @param string $name        Credential.
	 * @return array
	 */
	private function credential_field( $title, $environment, $name ) {
		$constant = strtoupper( "openizi_{$environment}_{$name}" );
		$field    = array(
			'title'             => $title,
			'type'              => 'password',
			'default'           => '',
			'custom_attributes' => array( 'autocomplete' => 'new-password' ),
		);
		if ( defined( $constant ) ) {
			/* translators: %s: constant name. */
			$field['description'] = sprintf( __( 'Set by %s in wp-config.php. This field is ignored.', 'openizi-for-woocommerce' ), '<code>' . $constant . '</code>' );
			$field['disabled']    = true;
		}

		return $field;
	}

	/**
	 * Whether the gateway still needs credentials.
	 *
	 * @return bool
	 */
	public function needs_setup() {
		return ! OpenIzi_Plugin::client( OpenIzi_Plugin::environment() );
	}

	/**
	 * Whether the gateway can be used at checkout.
	 *
	 * @return bool
	 */
	public function is_available() {
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		$currency = $order ? $order->get_currency() : get_woocommerce_currency();

		return parent::is_available() && 'MZN' === $currency && ! $this->needs_setup() && OpenIzi_Plugin::methods();
	}

	/**
	 * Settings page.
	 */
	public function admin_options() {
		if ( 'MZN' !== get_woocommerce_currency() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'OpenIzi only accepts meticais (MZN). It is hidden at checkout because the shop uses another currency.', 'openizi-for-woocommerce' ) . '</p></div>';
		}
		parent::admin_options();
	}

	/**
	 * Payment options at checkout.
	 */
	public function payment_fields() {
		// WooCommerce verified the nonce. This only keeps what the customer typed.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$phone = isset( $_POST['openizi_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['openizi_phone'] ) ) : '';
		$type  = isset( $_POST['openizi_method'] ) ? sanitize_key( wp_unslash( $_POST['openizi_method'] ) ) : '';
		// phpcs:enable

		if ( '' === $phone && WC()->customer ) {
			$phone = OpenIzi_Util::normalise_phone( WC()->customer->get_billing_phone() );
		}

		$methods = OpenIzi_Plugin::methods();
		$type    = strtoupper( $type );

		$this->render(
			'widget.php',
			array(
				'description' => $this->description,
				'logo_url'    => $this->get_option( 'logo_url' ),
				'methods'     => $methods,
				'selected'    => isset( $methods[ $type ] ) ? $type : (string) key( $methods ),
				'phone'       => $phone,
			)
		);
	}

	/**
	 * Check the payment option and phone number.
	 *
	 * @return bool
	 */
	public function validate_fields() {
		$input = $this->read_input();
		if ( is_wp_error( $input ) ) {
			wc_add_notice( $input->get_error_message(), 'error' );
			return false;
		}

		return true;
	}

	/**
	 * Read the payment option and phone number sent by the customer.
	 *
	 * @return array{0:string,1:string}|WP_Error Payment type and phone number.
	 */
	private function read_input() {
		// WooCommerce verifies the nonce before it calls the gateway.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$type  = isset( $_POST['openizi_method'] ) ? strtoupper( sanitize_key( wp_unslash( $_POST['openizi_method'] ) ) ) : '';
		$phone = isset( $_POST['openizi_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['openizi_phone'] ) ) : '';
		// phpcs:enable

		$methods = OpenIzi_Plugin::methods();
		if ( ! isset( $methods[ $type ] ) ) {
			return new WP_Error( 'openizi_method', __( 'Please choose a payment option.', 'openizi-for-woocommerce' ) );
		}

		$method = $methods[ $type ];
		if ( ! $method['phone'] ) {
			return array( $type, '' );
		}

		$phone = OpenIzi_Util::normalise_phone( $phone );
		if ( ! preg_match( '/^' . $method['pattern'] . '$/', $phone ) ) {
			/* translators: %s: payment option. */
			return new WP_Error( 'openizi_phone', sprintf( __( 'Please enter a valid phone number for %s, with 9 digits.', 'openizi-for-woocommerce' ), $method['title'] ) );
		}

		return array( $type, $phone );
	}

	/**
	 * Send the payment request.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$input   = $this->read_input();
		$payment = is_wp_error( $input ) ? $input : OpenIzi_Payments::start( wc_get_order( $order_id ), $input[0], $input[1] );

		if ( is_wp_error( $payment ) ) {
			wc_add_notice( $payment->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		$order = wc_get_order( $order_id );

		if ( 'paid' === $payment->status ) {
			return $this->redirect_to( $order->get_checkout_order_received_url() );
		}

		if ( OpenIzi_Methods::REFERENCE === $payment->type ) {
			if ( ! $order->has_status( 'on-hold' ) ) {
				$order->update_status( 'on-hold', __( 'OpenIzi: awaiting payment of the reference.', 'openizi-for-woocommerce' ) );
			}
			if ( WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return $this->redirect_to( $order->get_checkout_order_received_url() );
		}

		return $this->redirect_to( $order->get_checkout_payment_url( true ) );
	}

	/**
	 * Successful result for WooCommerce.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function redirect_to( $url ) {
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * Page where the customer waits for the confirmation.
	 *
	 * @param int $order_id Order id.
	 */
	public function payment_page( $order_id ) {
		$order   = wc_get_order( $order_id );
		$payment = OpenIzi_Store::latest( $order_id );
		$view    = OpenIzi_Plugin::describe( $order, $payment );

		wp_enqueue_script( 'openizi-payment' );
		wp_localize_script(
			'openizi-payment',
			'openiziPayment',
			array(
				'url'     => esc_url_raw( rest_url( OpenIzi_Rest::ROUTE . '/status' ) ),
				'orderId' => $order->get_id(),
				'key'     => $order->get_order_key(),
				'state'   => $view['state'],
			)
		);

		$this->render_panel( $payment, $view );
	}

	/**
	 * Reference details on the order received page.
	 *
	 * @param int $order_id Order id.
	 */
	public function thankyou_page( $order_id ) {
		$payment = OpenIzi_Store::latest( $order_id );
		if ( $payment && 'pending' === $payment->status && '' !== $payment->reference_number ) {
			$this->render_panel( $payment, OpenIzi_Plugin::describe( wc_get_order( $order_id ), $payment ) );
		}
	}

	/**
	 * Render the payment panel.
	 *
	 * @param object|null $payment Payment.
	 * @param array       $view    Result of OpenIzi_Plugin::describe().
	 */
	private function render_panel( $payment, array $view ) {
		$this->render(
			'panel.php',
			array(
				'logo_url' => $this->get_option( 'logo_url' ),
				'payment'  => $payment,
				'view'     => $view,
			)
		);
	}

	/**
	 * Reference details in the customer's email.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email is for the shop.
	 * @param bool     $plain_text    Whether the email is plain text.
	 */
	public function email_reference( $order, $sent_to_admin, $plain_text = false ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() || ! $order->has_status( 'on-hold' ) ) {
			return;
		}

		$payment = OpenIzi_Store::latest( $order->get_id() );
		if ( $payment && 'pending' === $payment->status && '' !== $payment->reference_number ) {
			$this->render( $plain_text ? 'email-reference-plain.php' : 'email-reference.php', array( 'payment' => $payment ) );
		}
	}

	/**
	 * Render a template. Themes can override it in woocommerce/openizi/.
	 *
	 * @param string $template Template file.
	 * @param array  $args     Template variables.
	 */
	private function render( $template, array $args ) {
		wc_get_template( 'openizi/' . $template, $args, '', OPENIZI_PATH . 'templates/' );
	}

	/**
	 * Whether an order can be refunded through the bank.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public function can_refund_order( $order ) {
		$payment = $order ? OpenIzi_Payments::find_paid( $order ) : null;

		return $payment && OpenIzi_Methods::REFERENCE !== $payment->type;
	}

	/**
	 * Refund an order. WooCommerce checks that the user may edit orders.
	 *
	 * @param int        $order_id Order id.
	 * @param float|null $amount   Amount.
	 * @param string     $reason   Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		return $order ? OpenIzi_Payments::refund( $order, (string) $amount ) : false;
	}
}
