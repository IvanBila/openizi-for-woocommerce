<?php
/**
 * Payment options offered by OpenIzi.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Describes each payment option, keyed by the bank's payment type.
 */
class OpenIzi_Methods {

	const IZI       = 'I';
	const SMARTIZI  = 'S';
	const MPESA     = 'M';
	const EMOLA     = 'E';
	const REFERENCE = 'R';

	/**
	 * All options, in the order used by the bank's widget.
	 *
	 * @return array<string,array{title:string,icon:string,hint:string,phone:bool,pattern:string}>
	 */
	public static function all() {
		return array(
			self::IZI       => array(
				'title'   => __( 'Referência IZI', 'openizi-for-woocommerce' ),
				'icon'    => 'izi',
				'hint'    => __( 'The payment confirmation request will be sent to the IZI account of this number.', 'openizi-for-woocommerce' ),
				'phone'   => true,
				'pattern' => '8[2-7][0-9]{7}',
			),
			self::SMARTIZI  => array(
				'title'   => __( 'QRCode SmartIZI', 'openizi-for-woocommerce' ),
				'icon'    => 'qr',
				'hint'    => __( 'After placing the order, scan the QR code with the SmartIZI app.', 'openizi-for-woocommerce' ),
				'phone'   => false,
				'pattern' => '',
			),
			self::MPESA     => array(
				'title'   => __( 'M-Pesa', 'openizi-for-woocommerce' ),
				'icon'    => 'mpesa',
				'hint'    => __( 'The payment confirmation request will be sent to the M-Pesa account of this number.', 'openizi-for-woocommerce' ),
				'phone'   => true,
				'pattern' => '8[45][0-9]{7}',
			),
			self::EMOLA     => array(
				'title'   => __( 'e-Mola', 'openizi-for-woocommerce' ),
				'icon'    => 'emola',
				'hint'    => __( 'The payment confirmation request will be sent to the e-Mola account of this number.', 'openizi-for-woocommerce' ),
				'phone'   => true,
				'pattern' => '8[67][0-9]{7}',
			),
			self::REFERENCE => array(
				'title'   => __( 'Pagamento de Serviços', 'openizi-for-woocommerce' ),
				'icon'    => 'reference',
				'hint'    => __( 'After placing the order, you receive an entity and a reference to pay at an ATM or in your banking app.', 'openizi-for-woocommerce' ),
				'phone'   => false,
				'pattern' => '',
			),
		);
	}

	/**
	 * One option.
	 *
	 * @param string $type Payment type.
	 * @return array|null
	 */
	public static function get( $type ) {
		$all = self::all();

		return isset( $all[ $type ] ) ? $all[ $type ] : null;
	}

	/**
	 * Title of an option.
	 *
	 * @param string $type Payment type.
	 * @return string
	 */
	public static function title( $type ) {
		$method = self::get( $type );

		return $method ? $method['title'] : $type;
	}

	/**
	 * Whether the bank prompts the customer on their phone.
	 *
	 * @param string $type Payment type.
	 * @return bool
	 */
	public static function is_push( $type ) {
		$method = self::get( $type );

		return $method ? $method['phone'] : false;
	}
}
