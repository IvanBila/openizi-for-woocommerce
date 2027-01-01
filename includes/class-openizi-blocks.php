<?php
/**
 * Checkout block support.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Gives the checkout block the script and data of the payment options.
 */
final class OpenIzi_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = OpenIzi_Plugin::GATEWAY_ID;

	/**
	 * Gateway.
	 *
	 * @var OpenIzi_Gateway
	 */
	private $gateway;

	/**
	 * Load the gateway.
	 */
	public function initialize() {
		// The instance that WooCommerce holds. A second one would add every hook twice.
		$this->gateway = WC()->payment_gateways()->payment_gateways()[ $this->name ];
	}

	/**
	 * Whether the payment method can be used.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) $this->gateway->is_available();
	}

	/**
	 * Scripts to load.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		return array( 'openizi-blocks' );
	}

	/**
	 * Data for the script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => $this->gateway->title,
			'description' => $this->gateway->description,
			'logoUrl'     => esc_url_raw( $this->gateway->get_option( 'logo_url' ) ),
			'methods'     => OpenIzi_Plugin::methods(),
			'supports'    => $this->gateway->supports,
			'text'        => array(
				'payWith'      => __( 'Pay with', 'openizi-for-woocommerce' ),
				'phone'        => __( 'Phone number', 'openizi-for-woocommerce' ),
				/* translators: %s: payment option. */
				'invalidPhone' => __( 'Please enter a valid phone number for %s, with 9 digits.', 'openizi-for-woocommerce' ),
			),
		);
	}
}
