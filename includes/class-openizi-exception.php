<?php
/**
 * Typed API error.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * An OpenIzi call that did not succeed.
 */
class OpenIzi_Exception extends Exception {

	/**
	 * API operation that failed.
	 *
	 * @var string
	 */
	private $operation;

	/**
	 * Error code with the dot removed, e.g. 0602 or E213.
	 *
	 * @var string
	 */
	private $error_code;

	/**
	 * Whether the bank may have acted on the request despite the error.
	 *
	 * @var bool
	 */
	private $ambiguous;

	/**
	 * Constructor.
	 *
	 * @param string $operation  API operation.
	 * @param string $error_code Error code as returned by the bank, or an internal one.
	 * @param string $message    Technical message, for logs and order notes only.
	 * @param bool   $ambiguous  Whether the outcome is unknown.
	 */
	public function __construct( $operation, $error_code, $message, $ambiguous = false ) {
		parent::__construct( $message );
		$this->operation  = $operation;
		$this->error_code = str_replace( '.', '', (string) $error_code );
		$this->ambiguous  = $ambiguous;
	}

	/**
	 * API operation that failed.
	 *
	 * @return string
	 */
	public function get_operation() {
		return $this->operation;
	}

	/**
	 * Normalised error code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->error_code;
	}

	/**
	 * Whether the outcome of the call is unknown.
	 *
	 * @return bool
	 */
	public function is_ambiguous() {
		return $this->ambiguous;
	}

	/**
	 * Whether the bank refused the session, so that a new one is worth trying.
	 *
	 * @return bool
	 */
	public function is_session_error() {
		// 05.01 is what the API returns for a session it does not know.
		return '0501' === $this->error_code || 1 === preg_match( '/^06\d\d$/', $this->error_code );
	}

	/**
	 * Message that is safe and useful to show to the customer.
	 *
	 * @return string
	 */
	public function get_customer_message() {
		switch ( $this->error_code ) {
			case '0132':
				return __( 'A payment request was sent to this number less than a minute ago. Please wait 60 seconds and try again.', 'openizi-for-woocommerce' );
			case '0204':
				return __( 'This payment option is not available. Please choose another one.', 'openizi-for-woocommerce' );
			case '0401':
				return __( 'The amount is below the minimum allowed for this payment option.', 'openizi-for-woocommerce' );
			case '0402':
				return __( 'The amount is above the maximum allowed for this payment option.', 'openizi-for-woocommerce' );
		}

		return __( 'The payment request could not be sent. Please try again or choose another payment option.', 'openizi-for-woocommerce' );
	}
}
