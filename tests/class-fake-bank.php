<?php
/**
 * Stands in for the OpenIzi API. No test reaches the network.
 */
class Fake_Bank {

	/** @var array Requests received, as [ operation, body, raw body, headers ]. */
	public $requests = array();

	/** @var array Queued responses by operation. */
	private $queue = array();

	/** @var callable|null Runs when an operation is received. */
	public $on_request;

	public function __construct() {
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Queue an answer. An array is merged into a success, a WP_Error is a network failure and an integer an HTTP status.
	 */
	public function will( $operation, ...$answers ) {
		foreach ( $answers as $answer ) {
			$this->queue[ $operation ][] = $answer;
		}
	}

	public static function error( $code, $message = 'Error' ) {
		return array(
			'status'       => 'FU',
			'errorCode'    => $code,
			'errorMessage' => $message,
		);
	}

	public function sent( $operation ) {
		return array_values(
			array_filter(
				$this->requests,
				static function ( $request ) use ( $operation ) {
					return $request['operation'] === $operation;
				}
			)
		);
	}

	public function answer( $pre, $args, $url ) {
		if ( false === strpos( $url, 'OpenPaymentBroker' ) ) {
			return new WP_Error( 'blocked', 'No network in tests: ' . $url );
		}

		$operation        = basename( $url );
		$this->requests[] = array(
			'operation' => $operation,
			'url'       => $url,
			'body'      => json_decode( $args['body'], true ),
			'raw'       => $args['body'],
			'headers'   => $args['headers'],
		);

		if ( $this->on_request ) {
			call_user_func( $this->on_request, $operation );
		}

		$answer = empty( $this->queue[ $operation ] ) ? array() : array_shift( $this->queue[ $operation ] );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$code = is_int( $answer ) ? $answer : 200;
		$body = is_string( $answer ) ? $answer : wp_json_encode( (array) ( is_int( $answer ) ? array() : $answer ) + $this->success( $operation ) );

		return array(
			'headers'  => array(),
			'body'     => is_int( $answer ) ? '' : $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	private function success( $operation ) {
		static $number = 0;
		++$number;

		$success = array( 'status' => 'OK' );
		if ( 'getSession' === $operation ) {
			$success['sessionId'] = 'session-' . $number;
		} elseif ( 'cancelTransaction' === $operation ) {
			$success['cancelation_devolution'] = 'S';
		} elseif ( 'getPaymentStatus' !== $operation ) {
			$success['transactionID_NEP'] = 'NEP' . str_pad( (string) $number, 10, '0', STR_PAD_LEFT );
		}
		if ( 'registerReference' === $operation ) {
			$success['referenceEntity'] = '12345';
			$success['referenceNumber'] = '123456789';
		}

		return $success;
	}
}
