<?php
/**
 * OpenIzi API client.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * One method per API operation. Each call gets its own session.
 */
class OpenIzi_Client {

	const SANDBOX    = 'sandbox';
	const PRODUCTION = 'production';

	const SANDBOX_URL    = 'https://sbopenizi.millenniumbim.co.mz/OpenPaymentBroker';
	const PRODUCTION_URL = 'https://openizi.millenniumbim.co.mz/OpenPaymentBroker';

	/**
	 * Base URL, without a trailing slash.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Subscription key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Contract code.
	 *
	 * @var string
	 */
	private $contract;

	/**
	 * Constructor.
	 *
	 * @param string $base_url Base URL, including /OpenPaymentBroker.
	 * @param string $key      Subscription key.
	 * @param string $contract Contract code.
	 */
	public function __construct( $base_url, $key, $contract ) {
		$this->base_url = untrailingslashit( $base_url );
		$this->key      = $key;
		$this->contract = $contract;
	}

	/**
	 * Request a payment. Success means the request was accepted, not that it was paid.
	 *
	 * @param array $payment  Keys: operation_number, type, amount, phone, description, callback_url.
	 * @param bool  $simulate Use the sandbox simulator.
	 * @return array{transaction_id:string,qr_code:string}
	 * @throws OpenIzi_Exception When the request fails or its outcome is unknown.
	 */
	public function do_payment( array $payment, $simulate = false ) {
		$operation = $simulate ? 'doPaymentSandbox' : 'doPayment';
		$response  = $this->call(
			$operation,
			'P',
			array(
				'operationNumber' => $payment['operation_number'],
				'paymentType'     => $payment['type'],
				'phoneNumber'     => $payment['phone'],
				'description'     => $payment['description'],
				'callbackUrl'     => $payment['callback_url'],
			),
			$payment['amount']
		);

		if ( '' === $this->text( $response, 'transactionID_NEP' ) ) {
			throw new OpenIzi_Exception( $operation, 'no_transaction', 'The bank accepted the request without a transaction id.', true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return array(
			'transaction_id' => $this->text( $response, 'transactionID_NEP' ),
			'qr_code'        => $this->text( $response, 'qr_code' ),
		);
	}

	/**
	 * Create a service payment reference.
	 *
	 * @param array $payment Keys: operation_number, amount, description, callback_url, due_date, entity.
	 * @return array{transaction_id:string,entity:string,number:string}
	 * @throws OpenIzi_Exception When the request fails.
	 */
	public function register_reference( array $payment ) {
		$response = $this->call(
			'registerReference',
			'R',
			array(
				'operationNumber' => $payment['operation_number'],
				'dueDate'         => $payment['due_date'],
				'description'     => $payment['description'],
				'callbackUrl'     => $payment['callback_url'],
				'referenceEntity' => $payment['entity'],
			),
			$payment['amount']
		);

		$reference = array(
			'transaction_id' => $this->text( $response, 'transactionID_NEP' ),
			'entity'         => $this->text( $response, 'referenceEntity' ),
			'number'         => $this->text( $response, 'referenceNumber' ),
		);

		if ( in_array( '', $reference, true ) ) {
			throw new OpenIzi_Exception( 'registerReference', 'incomplete', 'The bank returned an incomplete reference.' );
		}

		return $reference;
	}

	/**
	 * Get the state of a payment.
	 *
	 * @param string $transaction_id   Bank transaction id.
	 * @param string $operation_number Merchant reference.
	 * @return array{status:string,amount:mixed,type:string,rejection:string,refund:string}
	 * @throws OpenIzi_Exception When the request fails.
	 */
	public function get_status( $transaction_id, $operation_number ) {
		$response = $this->call(
			'getPaymentStatus',
			'S',
			array(
				'transactionID_NEP' => $transaction_id,
				'operationNumber'   => $operation_number,
			)
		);

		return array(
			'status'    => $this->text( $response, 'paymentStatus' ),
			'amount'    => isset( $response['amount'] ) ? $response['amount'] : null,
			'type'      => $this->text( $response, 'paymentType' ),
			'rejection' => $this->text( $response, 'rejectionReason' ),
			'refund'    => $this->text( $response, 'cancelationDevolution' ),
		);
	}

	/**
	 * Cancel a payment, refunding it if it was paid.
	 *
	 * @param string $transaction_id   Bank transaction id.
	 * @param string $operation_number Merchant reference.
	 * @param string $amount           Original amount.
	 * @return string S = refunded, P = refund pending, N = not refunded.
	 * @throws OpenIzi_Exception When the request fails or its outcome is unknown.
	 */
	public function cancel( $transaction_id, $operation_number, $amount ) {
		$response = $this->call(
			'cancelTransaction',
			'C',
			array(
				'transactionID_NEP' => $transaction_id,
				'operationNumber'   => $operation_number,
			),
			$amount
		);

		return $this->text( $response, 'cancelation_devolution' );
	}

	/**
	 * Call an operation with a new session, trying once more if the bank refuses the session.
	 *
	 * @param string      $operation    API operation.
	 * @param string      $session_type Session type.
	 * @param array       $body         Request fields.
	 * @param string|null $amount       Amount, when the operation takes one.
	 * @return array
	 * @throws OpenIzi_Exception When the call fails.
	 */
	private function call( $operation, $session_type, array $body, $amount = null ) {
		for ( $attempt = 1; ; $attempt++ ) {
			$session = $this->request( 'getSession', array( 'sessionType' => $session_type ) );
			$id      = $this->text( $session, 'sessionId' );
			if ( '' === $id ) {
				throw new OpenIzi_Exception( 'getSession', 'no_session', 'The bank returned no session id.' );
			}

			try {
				return $this->request( $operation, $body + array( 'sessionId' => $id ), $amount );
			} catch ( OpenIzi_Exception $e ) {
				if ( $attempt > 1 || ! $e->is_session_error() ) {
					throw $e;
				}
			}
		}
	}

	/**
	 * Send one request.
	 *
	 * @param string      $operation API operation.
	 * @param array       $body      Request fields.
	 * @param string|null $amount    Amount as a decimal string.
	 * @return array
	 * @throws OpenIzi_Exception When the response is anything but a success.
	 */
	private function request( $operation, array $body, $amount = null ) {
		$body += array(
			'contract_code' => $this->contract,
			'todayDate'     => OpenIzi_Util::bank_date(),
		);
		$json  = wp_json_encode( $body );

		if ( null !== $amount ) {
			// Written as text, because encoding a float depends on serialize_precision.
			$json = substr( $json, 0, -1 ) . ',"amount":' . OpenIzi_Util::from_cents( (int) OpenIzi_Util::to_cents( $amount ) ) . '}';
		}

		$response = wp_remote_post(
			$this->base_url . '/' . $operation,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array(
					'Accept'                    => 'application/json',
					'Content-Type'              => 'application/json',
					'Ocp-Apim-Subscription-Key' => $this->key,
				),
				'body'        => $json,
			)
		);

		$error = $this->find_error( $operation, $response );
		if ( $error ) {
			OpenIzi_Util::log( 'error', sprintf( '%s failed: [%s] %s', $operation, $error->get_error_code(), $error->getMessage() ) );
			throw $error;
		}

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Find out whether a response is an error.
	 *
	 * @param string         $operation API operation.
	 * @param array|WP_Error $response  HTTP response.
	 * @return OpenIzi_Exception|null
	 */
	private function find_error( $operation, $response ) {
		// Nothing has been asked of the customer yet when getSession fails.
		$acts = 'getSession' !== $operation;

		if ( is_wp_error( $response ) ) {
			return new OpenIzi_Exception( $operation, 'http', $response->get_error_message(), $acts );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 500 || 408 === $code ) {
			return new OpenIzi_Exception( $operation, 'http', 'HTTP ' . $code, $acts );
		}

		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			return new OpenIzi_Exception( $operation, 'http', 'Unreadable response, HTTP ' . $code, $acts && $code < 400 );
		}

		// Business errors also return HTTP 200.
		if ( 200 !== $code || 'OK' !== $data['status'] ) {
			return new OpenIzi_Exception( $operation, $this->text( $data, 'errorCode' ), $this->text( $data, 'errorMessage' ) );
		}

		return null;
	}

	/**
	 * Read a text field.
	 *
	 * @param array  $data Response.
	 * @param string $key  Field.
	 * @return string
	 */
	private function text( array $data, $key ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
	}
}
