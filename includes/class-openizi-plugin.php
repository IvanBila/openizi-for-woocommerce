<?php
/**
 * Plugin setup and settings access.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connects the plugin to WordPress and WooCommerce.
 */
class OpenIzi_Plugin {

	const GATEWAY_ID = 'openizi';
	const CHECK_HOOK = 'openizi_check_payments';

	/**
	 * Add the hooks.
	 */
	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'init', array( __CLASS__, 'load_translations' ) );
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'use_portuguese' ), 10, 2 );
		add_action( 'plugins_loaded', array( __CLASS__, 'load' ) );
	}

	/**
	 * Load the gateway once WooCommerce is there.
	 */
	public static function load() {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		require_once OPENIZI_PATH . 'includes/class-openizi-gateway.php';

		if ( OpenIzi_Store::DB_VERSION !== get_option( 'openizi_db_version' ) ) {
			OpenIzi_Store::install();
		}

		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'add_gateway' ) );
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'add_blocks_support' ) );
		add_action( 'rest_api_init', array( 'OpenIzi_Rest', 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'leave_payment_page' ), 5 );
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule_checks' ) );
		add_action( self::CHECK_HOOK, array( 'OpenIzi_Payments', 'check_due' ) );
		add_filter( 'woocommerce_cancel_unpaid_order', array( __CLASS__, 'keep_pending_order' ), 10, 2 );

		if ( is_admin() ) {
			OpenIzi_Admin::init();
		}
	}

	/**
	 * Declare support for order tables and the checkout block.
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', OPENIZI_FILE );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', OPENIZI_FILE );
		}
	}

	/**
	 * Load the translations shipped with the plugin.
	 */
	public static function load_translations() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The plugin is distributed outside WordPress.org.
		load_plugin_textdomain( 'openizi-for-woocommerce', false, dirname( plugin_basename( OPENIZI_FILE ) ) . '/languages' );
	}

	/**
	 * Use the pt_PT translation for the other Portuguese locales.
	 *
	 * @param string $file   Translation file.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function use_portuguese( $file, $domain ) {
		if ( 'openizi-for-woocommerce' === $domain && ! is_readable( $file ) && preg_match( '/-pt(_\w+)?\.mo$/', $file ) ) {
			return OPENIZI_PATH . 'languages/openizi-for-woocommerce-pt_PT.mo';
		}

		return $file;
	}

	/**
	 * Register the gateway.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function add_gateway( $gateways ) {
		$gateways[] = 'OpenIzi_Gateway';

		return $gateways;
	}

	/**
	 * Register the payment method of the checkout block.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Registry.
	 */
	public static function add_blocks_support( $registry ) {
		require_once OPENIZI_PATH . 'includes/class-openizi-blocks.php';
		self::register_assets();
		$registry->register( new OpenIzi_Blocks() );
	}

	/**
	 * Register the scripts and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'openizi', OPENIZI_URL . 'assets/css/openizi.css', array(), OPENIZI_VERSION );
		wp_register_script( 'openizi-checkout', OPENIZI_URL . 'assets/js/checkout.js', array( 'jquery' ), OPENIZI_VERSION, true );
		wp_register_script( 'openizi-blocks', OPENIZI_URL . 'assets/js/blocks.js', array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ), OPENIZI_VERSION, true );
		wp_register_script( 'openizi-qrcode', OPENIZI_URL . 'assets/js/qrcode.js', array(), OPENIZI_VERSION, true );
		wp_register_script( 'openizi-payment', OPENIZI_URL . 'assets/js/payment.js', array( 'openizi-qrcode' ), OPENIZI_VERSION, true );
	}

	/**
	 * Load the assets on the pages that need them.
	 */
	public static function enqueue_assets() {
		if ( ! is_checkout() && ! is_wc_endpoint_url( 'view-order' ) ) {
			return;
		}
		wp_enqueue_style( 'openizi' );
		if ( ! is_order_received_page() ) {
			wp_enqueue_script( 'openizi-checkout' );
		}
	}

	/**
	 * Send a customer who already paid from the payment page to the order.
	 */
	public static function leave_payment_page() {
		$order = is_checkout_pay_page() ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order key is the secret.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( $order && self::GATEWAY_ID === $order->get_payment_method() && $order->is_paid() && $order->key_is_valid( $key ) ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
	}

	/**
	 * Schedule the background check.
	 */
	public static function schedule_checks() {
		if ( ! as_has_scheduled_action( self::CHECK_HOOK ) ) {
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, self::CHECK_HOOK, array(), 'openizi', true );
		}
	}

	/**
	 * Stop the background check.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CHECK_HOOK );
		}
	}

	/**
	 * Keep WooCommerce from cancelling an order whose payment may still be confirmed.
	 *
	 * @param bool     $cancel Whether to cancel.
	 * @param WC_Order $order  Order.
	 * @return bool
	 */
	public static function keep_pending_order( $cancel, $order ) {
		if ( $cancel && self::GATEWAY_ID === $order->get_payment_method() ) {
			$payment = OpenIzi_Store::latest( $order->get_id() );
			if ( $payment && 'pending' === $payment->status && time() - $payment->created_at < DAY_IN_SECONDS ) {
				return false;
			}
		}

		return $cancel;
	}

	/**
	 * Read a setting.
	 *
	 * @param string $key     Setting.
	 * @param mixed  $initial Value when it was never saved.
	 * @return mixed
	 */
	public static function setting( $key, $initial = '' ) {
		$settings = get_option( 'woocommerce_' . self::GATEWAY_ID . '_settings' );

		return is_array( $settings ) && isset( $settings[ $key ] ) ? $settings[ $key ] : $initial;
	}

	/**
	 * Environment used for new payments.
	 *
	 * @return string
	 */
	public static function environment() {
		return OpenIzi_Client::PRODUCTION === self::setting( 'environment' ) ? OpenIzi_Client::PRODUCTION : OpenIzi_Client::SANDBOX;
	}

	/**
	 * Whether payments go to the sandbox simulator.
	 *
	 * @param string $environment Environment.
	 * @return bool
	 */
	public static function simulates( $environment ) {
		return OpenIzi_Client::SANDBOX === $environment && 'yes' === self::setting( 'simulate', 'yes' );
	}

	/**
	 * Read a credential. A constant in wp-config.php wins over the setting.
	 *
	 * @param string $environment Environment.
	 * @param string $name        Either subscription_key or contract_code.
	 * @return string
	 */
	public static function credential( $environment, $name ) {
		$constant = strtoupper( "openizi_{$environment}_{$name}" );

		return trim( (string) ( defined( $constant ) ? constant( $constant ) : self::setting( "{$environment}_{$name}" ) ) );
	}

	/**
	 * API client for an environment.
	 *
	 * @param string $environment Environment.
	 * @return OpenIzi_Client|null Null when the credentials are missing.
	 */
	public static function client( $environment ) {
		$key      = self::credential( $environment, 'subscription_key' );
		$contract = self::credential( $environment, 'contract_code' );
		if ( '' === $key || '' === $contract ) {
			return null;
		}

		$url = OpenIzi_Client::PRODUCTION === $environment ? self::setting( 'production_url', OpenIzi_Client::PRODUCTION_URL ) : OpenIzi_Client::SANDBOX_URL;

		/**
		 * Filters the API base URL, including /OpenPaymentBroker.
		 *
		 * @param string $url         Base URL.
		 * @param string $environment Either sandbox or production.
		 */
		return new OpenIzi_Client( apply_filters( 'openizi_base_url', $url, $environment ), $key, $contract );
	}

	/**
	 * Entity for service payment references.
	 *
	 * @return string Empty when it is not valid.
	 */
	public static function reference_entity() {
		$entity = trim( (string) self::setting( 'reference_entity' ) );

		return 5 === strlen( $entity ) ? $entity : '';
	}

	/**
	 * Days during which a reference can be paid.
	 *
	 * @return int
	 */
	public static function reference_days() {
		return max( 1, min( 90, absint( self::setting( 'reference_days', 3 ) ) ) );
	}

	/**
	 * Payment options that the shop offers.
	 *
	 * @return array Same format as OpenIzi_Methods::all().
	 */
	public static function methods() {
		$methods = array_intersect_key( OpenIzi_Methods::all(), array_flip( (array) self::setting( 'methods', array( OpenIzi_Methods::MPESA, OpenIzi_Methods::EMOLA ) ) ) );
		if ( '' === self::reference_entity() ) {
			unset( $methods[ OpenIzi_Methods::REFERENCE ] );
		}

		return $methods;
	}

	/**
	 * Describe the state of a payment to the customer.
	 *
	 * @param WC_Order    $order   Order.
	 * @param object|null $payment Latest payment of the order.
	 * @return array{state:string,title:string,message:string,hint:string,redirect:string,retry:string}
	 */
	public static function describe( WC_Order $order, $payment ) {
		$view = array(
			'state'    => 'failed',
			'title'    => $payment ? OpenIzi_Methods::title( $payment->type ) : '',
			'message'  => __( 'The payment was not completed.', 'openizi-for-woocommerce' ),
			'hint'     => '',
			'redirect' => '',
			'retry'    => $order->needs_payment() ? $order->get_checkout_payment_url() : '',
		);

		if ( $order->is_paid() || ( $payment && 'paid' === $payment->status ) ) {
			return array_merge(
				$view,
				array(
					'state'    => 'paid',
					'message'  => __( 'Payment confirmed. Thank you!', 'openizi-for-woocommerce' ),
					'redirect' => $order->get_checkout_order_received_url(),
					'retry'    => '',
				)
			);
		}

		if ( ! $payment || ! in_array( $payment->status, array( 'pending', 'unresolved' ), true ) ) {
			$messages = array(
				'01' => __( 'The request expired before it was confirmed.', 'openizi-for-woocommerce' ),
				'02' => __( 'The payment was declined. Check your balance and try again.', 'openizi-for-woocommerce' ),
				'03' => __( 'There was an error at the payment service. Please try again later.', 'openizi-for-woocommerce' ),
			);
			if ( $payment && isset( $messages[ $payment->reason ] ) ) {
				$view['message'] = $messages[ $payment->reason ];
			}

			return $view;
		}

		$view['state'] = 'waiting';

		if ( OpenIzi_Methods::REFERENCE === $payment->type ) {
			$view['message'] = __( 'Use these details to pay at an ATM or in your banking app.', 'openizi-for-woocommerce' );
			$view['retry']   = '';
		} elseif ( '' === $payment->transaction_id ) {
			$view['message'] = __( 'We could not confirm whether the payment request was sent.', 'openizi-for-woocommerce' );
			$view['hint']    = __( 'If you approved a request on your phone, do not pay again. We will check the payment and update your order.', 'openizi-for-woocommerce' );
		} elseif ( OpenIzi_Methods::SMARTIZI === $payment->type ) {
			$view['message'] = __( 'Scan the QR code with the SmartIZI app to pay.', 'openizi-for-woocommerce' );
		} else {
			$view['message'] = __( 'The payment confirmation request was sent successfully.', 'openizi-for-woocommerce' );
			/* translators: %s: masked phone number. */
			$view['hint'] = sprintf( __( 'Check the phone %s and enter your PIN to confirm.', 'openizi-for-woocommerce' ), $payment->phone_mask );
		}

		if ( OpenIzi_Methods::is_push( $payment->type ) && time() - $payment->created_at < OpenIzi_Payments::RETRY_AFTER ) {
			$view['retry'] = '';
		}

		return $view;
	}
}
