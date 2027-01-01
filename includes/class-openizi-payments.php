<?php
/**
 * Payment lifecycle.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts, confirms, reconciles and refunds payments.
 *
 * An order is only completed by settle(), after the bank itself reported the payment as paid.
 */
class OpenIzi_Payments {

	/**
	 * Seconds during which a customer who was prompted cannot start another payment for the order.
	 */
	const RETRY_AFTER = 180;

	/**
	 * Seconds between two requests to the same phone number, imposed by the bank.
	 */
	const PHONE_INTERVAL = 60;

	/**
	 * Start a payment for an order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Payment type.
	 * @param string   $phone Normalised phone number, or an empty string.
	 * @return object|WP_Error Payment, or an error to show to the customer.
	 */
	public static function start( WC_Order $order, $type, $phone ) {
		$lock = 'order_' . $order->get_id();
		if ( ! OpenIzi_Store::lock( $lock, 0 ) ) {
			return new WP_Error( 'openizi_busy', __( 'This payment is already being processed. Please wait a moment.', 'openizi-for-woocommerce' ) );
		}

		try {
			$existing = self::find_reusable( $order, $type );

			return $existing ? $existing : self::request( $order, $type, $phone );
		} finally {
			OpenIzi_Store::unlock( $lock );
		}
	}

	/**
	 * Find an earlier payment that makes a new one unnecessary or unsafe.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Payment type the customer chose.
	 * @return object|null
	 */
	private static function find_reusable( WC_Order $order, $type ) {
		$cents = self::order_cents( $order );

		foreach ( OpenIzi_Store::for_order( $order->get_id() ) as $payment ) {
			if ( 'pending' === $payment->status ) {
				$payment = self::verify( $payment );
			}

			if ( 'paid' === $payment->status && '' === $payment->refund_status ) {
				return $payment;
			}

			if ( 'pending' !== $payment->status ) {
				continue;
			}

			// The customer may still approve the earlier prompt, and would then pay twice.
			if ( OpenIzi_Methods::is_push( $payment->type ) && time() - $payment->created_at < self::RETRY_AFTER ) {
				return $payment;
			}

			if ( OpenIzi_Methods::REFERENCE === $type && $type === $payment->type && OpenIzi_Util::to_cents( $payment->amount ) === $cents && $payment->due_date >= OpenIzi_Util::bank_date() ) {
				return $payment;
			}
		}//end foreach

		return null;
	}

	/**
	 * Record a new payment and send it to the bank.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Payment type.
	 * @param string   $phone Normalised phone number, or an empty string.
	 * @return object|WP_Error
	 */
	private static function request( WC_Order $order, $type, $phone ) {
		$environment = OpenIzi_Plugin::environment();
		$client      = OpenIzi_Plugin::client( $environment );
		$cents       = self::order_cents( $order );
		$generic     = new WP_Error( 'openizi_unavailable', __( 'This payment method is temporarily unavailable. Please choose another one.', 'openizi-for-woocommerce' ) );

		if ( ! $client || ! $cents || 'MZN' !== $order->get_currency() ) {
			return $generic;
		}

		$hash = '' === $phone ? '' : wp_hash( $phone );
		$lock = 'phone_' . $hash;
		if ( $hash && ! OpenIzi_Store::lock( $lock, 5 ) ) {
			return $generic;
		}

		try {
			$wait = $hash ? OpenIzi_Store::last_request_to( $hash, $environment ) + self::PHONE_INTERVAL - time() : 0;
			if ( $wait > 0 ) {
				return new WP_Error(
					'openizi_wait',
					/* translators: %d: number of seconds. */
					sprintf( __( 'A payment request was just sent to this number. Please try again in %d seconds.', 'openizi-for-woocommerce' ), $wait )
				);
			}

			$payment = OpenIzi_Store::create(
				array(
					'order_id'         => $order->get_id(),
					'operation_number' => $order->get_id() . 'X' . strtoupper( wp_generate_password( 10, false ) ),
					'environment'      => $environment,
					'type'             => $type,
					'amount'           => OpenIzi_Util::from_cents( $cents ),
					'phone_hash'       => $hash,
					'phone_mask'       => OpenIzi_Util::mask_phone( $phone ),
					'due_date'         => OpenIzi_Methods::REFERENCE === $type ? OpenIzi_Util::bank_date( OpenIzi_Plugin::reference_days() ) : '',
					'next_check_at'    => time() + 2 * MINUTE_IN_SECONDS,
				)
			);
		} finally {
			if ( $hash ) {
				OpenIzi_Store::unlock( $lock );
			}
		}//end try

		if ( ! $payment ) {
			OpenIzi_Util::log( 'critical', 'Could not save a payment for order ' . $order->get_id() );
			return $generic;
		}

		return self::send( $client, $order, $payment, $phone );
	}

	/**
	 * Send a recorded payment to the bank.
	 *
	 * @param OpenIzi_Client $client  API client.
	 * @param WC_Order       $order   Order.
	 * @param object         $payment Payment.
	 * @param string         $phone   Normalised phone number, or an empty string.
	 * @return object|WP_Error
	 */
	private static function send( OpenIzi_Client $client, WC_Order $order, $payment, $phone ) {
		$title = OpenIzi_Methods::title( $payment->type );
		$data  = array(
			'operation_number' => $payment->operation_number,
			'type'             => $payment->type,
			'amount'           => $payment->amount,
			'phone'            => $phone,
			/* translators: %s: order number. */
			'description'      => sprintf( __( 'Order %s', 'openizi-for-woocommerce' ), $order->get_order_number() ),
			'callback_url'     => OpenIzi_Rest::notification_url(),
			'due_date'         => $payment->due_date,
			'entity'           => OpenIzi_Plugin::reference_entity(),
		);

		try {
			if ( OpenIzi_Methods::REFERENCE === $payment->type ) {
				$reference = $client->register_reference( $data );
				$changes   = array(
					'transaction_id'   => $reference['transaction_id'],
					'reference_entity' => $reference['entity'],
					'reference_number' => $reference['number'],
				);
			} else {
				$changes = $client->do_payment( $data, OpenIzi_Plugin::simulates( $payment->environment ) );
			}
		} catch ( OpenIzi_Exception $e ) {
			// An unanswered reference request is harmless: the customer never sees the reference.
			if ( $e->is_ambiguous() && OpenIzi_Methods::REFERENCE !== $payment->type ) {
				OpenIzi_Store::update( $payment->id, array( 'needs_review' => 1 ) );
				$order->add_order_note(
					/* translators: 1: payment option, 2: operation number. */
					sprintf( __( 'OpenIzi: the bank did not confirm whether it received the %1$s request (operation %2$s). The customer may have been charged. Check with the bank before asking for another payment.', 'openizi-for-woocommerce' ), $title, $payment->operation_number )
				);

				return OpenIzi_Store::get( $payment->id );
			}

			OpenIzi_Store::update(
				$payment->id,
				array(
					'status'        => 'failed',
					'reason'        => substr( $e->get_error_code(), 0, 20 ),
					'next_check_at' => 0,
				)
			);
			$order->add_order_note(
				/* translators: 1: payment option, 2: error code, 3: error message. */
				sprintf( __( 'OpenIzi: the %1$s request was refused. [%2$s] %3$s', 'openizi-for-woocommerce' ), $title, $e->get_error_code(), esc_html( $e->getMessage() ) )
			);

			return new WP_Error( 'openizi_refused', $e->get_customer_message() );
		}//end try

		OpenIzi_Store::update( $payment->id, $changes );
		$order->add_order_note(
			trim(
				/* translators: 1: payment option, 2: operation number, 3: masked phone number. */
				sprintf( __( 'OpenIzi: %1$s payment requested (operation %2$s). %3$s', 'openizi-for-woocommerce' ), $title, $payment->operation_number, $payment->phone_mask )
			)
		);

		return OpenIzi_Store::get( $payment->id );
	}

	/**
	 * Ask the bank about a pending payment and act on the answer.
	 *
	 * @param object $payment        Payment.
	 * @param string $transaction_id Transaction id from a notification, used only when none is stored.
	 * @param int    $interval       Minimum seconds since the previous question.
	 * @return object The payment as it is now.
	 */
	public static function verify( $payment, $transaction_id = '', $interval = 8 ) {
		if ( 'pending' !== $payment->status ) {
			return $payment;
		}

		$untrusted = '' === $payment->transaction_id;
		if ( $untrusted && ( '' === $transaction_id || OpenIzi_Store::has_transaction( $transaction_id ) ) ) {
			return $payment;
		}

		if ( ! OpenIzi_Store::claim_check( $payment->id, $interval ) ) {
			return OpenIzi_Store::get( $payment->id );
		}

		$transaction_id = $untrusted ? $transaction_id : $payment->transaction_id;
		$answer         = self::ask( $payment, $transaction_id );
		if ( $answer ) {
			self::apply( $payment, $answer, $transaction_id, $untrusted );
		}

		return OpenIzi_Store::get( $payment->id );
	}

	/**
	 * Get the state of a payment from the bank.
	 *
	 * @param object $payment        Payment.
	 * @param string $transaction_id Bank transaction id.
	 * @return array|null Null when the bank gave no usable answer.
	 */
	private static function ask( $payment, $transaction_id ) {
		$client = OpenIzi_Plugin::client( $payment->environment );

		try {
			return $client ? $client->get_status( $transaction_id, $payment->operation_number ) : null;
		} catch ( OpenIzi_Exception $e ) {
			// Already logged. The payment stays pending and is checked again later.
			return null;
		}
	}

	/**
	 * Act on the state reported by the bank.
	 *
	 * @param object $payment        Payment.
	 * @param array  $answer         State from the bank.
	 * @param string $transaction_id Bank transaction id.
	 * @param bool   $untrusted      Whether the transaction id came from a notification.
	 */
	private static function apply( $payment, array $answer, $transaction_id, $untrusted ) {
		$matches = OpenIzi_Util::to_cents( $answer['amount'] ) === OpenIzi_Util::to_cents( $payment->amount ) && $answer['type'] === $payment->type;

		if ( 'P' === $answer['status'] && $matches ) {
			self::settle( $payment->id, $transaction_id );
			return;
		}

		// A transaction id that anyone could have sent may only ever confirm a payment.
		if ( $untrusted ) {
			OpenIzi_Util::log( 'warning', 'Ignored a notification that does not confirm operation ' . $payment->operation_number );
			return;
		}

		if ( 'P' === $answer['status'] ) {
			self::flag(
				$payment,
				'mismatch',
				/* translators: %s: operation number. */
				sprintf( __( 'OpenIzi: the bank reports operation %s as paid, but with a different amount or payment option. The order was not completed. Check it with the bank.', 'openizi-for-woocommerce' ), $payment->operation_number )
			);
		} elseif ( 'R' === $answer['status'] ) {
			$reasons = array(
				'01' => __( 'the request expired', 'openizi-for-woocommerce' ),
				'02' => __( 'the payment was declined', 'openizi-for-woocommerce' ),
				'03' => __( 'there was an error at the payment service', 'openizi-for-woocommerce' ),
			);
			$reason  = isset( $reasons[ $answer['rejection'] ] ) ? $reasons[ $answer['rejection'] ] : $reasons['02'];
			/* translators: 1: operation number, 2: reason. */
			self::close( $payment->id, 'rejected', $answer['rejection'], sprintf( __( 'OpenIzi: operation %1$s was not paid: %2$s.', 'openizi-for-woocommerce' ), $payment->operation_number, $reason ) );
		} elseif ( 'C' === $answer['status'] ) {
			/* translators: %s: operation number. */
			self::close( $payment->id, 'cancelled', '', sprintf( __( 'OpenIzi: operation %s was cancelled at the bank.', 'openizi-for-woocommerce' ), $payment->operation_number ) );
		}
	}

	/**
	 * Record a confirmed payment and complete its order, once.
	 *
	 * @param int    $id             Payment id.
	 * @param string $transaction_id Bank transaction id.
	 */
	private static function settle( $id, $transaction_id ) {
		self::with_payment(
			$id,
			'pending',
			static function ( $payment, $order ) use ( $transaction_id ) {
				$review = 0;

				if ( ! $order ) {
					$review = 1;
					OpenIzi_Util::log( 'critical', 'Operation ' . $payment->operation_number . ' was paid, but its order no longer exists.' );
				} elseif ( $order->get_transaction_id() === $transaction_id && $order->is_paid() ) {
					// PHP died after completing the order and before recording it here.
					$review = 0;
				} elseif ( $order->is_paid() || $order->has_status( 'refunded' ) || self::has_other_paid( $payment ) ) {
					$review = 1;
					/* translators: %s: operation number. */
					$order->add_order_note( sprintf( __( 'OpenIzi: operation %s was also paid, but this order had already been paid. Refund the duplicate payment with the bank.', 'openizi-for-woocommerce' ), $payment->operation_number ) );
				} elseif ( self::order_cents( $order ) !== OpenIzi_Util::to_cents( $payment->amount ) ) {
					$review = 1;
					$order->set_payment_method( OpenIzi_Plugin::GATEWAY_ID );
					$order->set_transaction_id( $transaction_id );
					/* translators: 1: operation number, 2: amount. */
					$order->update_status( 'on-hold', sprintf( __( 'OpenIzi: operation %1$s was paid with %2$s MZN, but the order total has changed since.', 'openizi-for-woocommerce' ), $payment->operation_number, $payment->amount ) );
				} else {
					$order->set_payment_method( OpenIzi_Plugin::GATEWAY_ID );
					/* translators: 1: payment option, 2: operation number. */
					$order->add_order_note( sprintf( __( 'OpenIzi: %1$s payment confirmed by the bank (operation %2$s).', 'openizi-for-woocommerce' ), OpenIzi_Methods::title( $payment->type ), $payment->operation_number ) );
					$review = $order->payment_complete( $transaction_id ) ? 0 : 1;
				}//end if

				OpenIzi_Store::update(
					$payment->id,
					array(
						'status'         => 'paid',
						'transaction_id' => $transaction_id,
						'needs_review'   => $review,
						'reason'         => '',
						'next_check_at'  => 0,
					)
				);
			}
		);
	}

	/**
	 * Close a payment that will not be paid.
	 *
	 * @param int    $id     Payment id.
	 * @param string $status New status.
	 * @param string $reason Reason code.
	 * @param string $note   Order note.
	 */
	private static function close( $id, $status, $reason, $note ) {
		self::with_payment(
			$id,
			'pending',
			static function ( $payment, $order ) use ( $status, $reason, $note ) {
				OpenIzi_Store::update(
					$payment->id,
					array(
						'status'        => $status,
						'reason'        => $reason,
						'needs_review'  => 0,
						'next_check_at' => 0,
					)
				);

				if ( ! $order ) {
					return;
				}

				$latest  = OpenIzi_Store::latest( $order->get_id() );
				$current = $latest->id === $payment->id && OpenIzi_Plugin::GATEWAY_ID === $order->get_payment_method();

				if ( $current && $order->has_status( array( 'pending', 'on-hold' ) ) ) {
					// Cancelling gives back the stock that an on-hold order has taken.
					$order->update_status( $order->has_status( 'on-hold' ) ? 'cancelled' : 'failed', $note );
				} else {
					$order->add_order_note( $note );
				}
			}
		);
	}

	/**
	 * Run a callback for a payment while nothing else can change it or its order.
	 *
	 * @param int      $id       Payment id.
	 * @param string   $status   Status the payment must still have.
	 * @param callable $callback Receives the payment and its order, or false.
	 */
	private static function with_payment( $id, $status, $callback ) {
		$payment = OpenIzi_Store::get( $id );
		$lock    = 'order_' . $payment->order_id;
		if ( ! OpenIzi_Store::lock( $lock, 10 ) ) {
			// Another process is on it. Otherwise, the next check will be.
			return;
		}

		try {
			$payment = OpenIzi_Store::get( $id );
			if ( $status === $payment->status ) {
				$callback( $payment, wc_get_order( $payment->order_id ) );
			}
		} finally {
			OpenIzi_Store::unlock( $lock );
		}
	}

	/**
	 * Ask staff to look at a payment, leaving one note per reason.
	 *
	 * @param object $payment Payment.
	 * @param string $reason  Reason code.
	 * @param string $note    Order note.
	 */
	private static function flag( $payment, $reason, $note ) {
		if ( $reason === $payment->reason ) {
			return;
		}

		OpenIzi_Store::update(
			$payment->id,
			array(
				'needs_review' => 1,
				'reason'       => $reason,
			)
		);

		$order = wc_get_order( $payment->order_id );
		if ( $order ) {
			$order->add_order_note( $note );
		}
	}

	/**
	 * Check the payments that are due. Runs in the background.
	 */
	public static function check_due() {
		$started = time();

		foreach ( OpenIzi_Store::due( 20 ) as $payment ) {
			if ( time() - $started > 20 ) {
				// The rest is still due on the next run.
				break;
			}

			// Scheduled first, so that a payment that breaks the run does not block the others.
			OpenIzi_Store::update(
				$payment->id,
				array(
					'checks'        => $payment->checks + 1,
					'next_check_at' => time() + min( 5 * MINUTE_IN_SECONDS * pow( 2, min( $payment->checks, 7 ) ), 6 * HOUR_IN_SECONDS ),
				)
			);

			if ( 'paid' === $payment->status ) {
				self::check_refund( $payment );
			} else {
				self::check_pending( $payment );
			}
		}//end foreach
	}

	/**
	 * Background check of a pending payment.
	 *
	 * @param object $payment Payment.
	 */
	private static function check_pending( $payment ) {
		$answer = null;
		if ( '' !== $payment->transaction_id && OpenIzi_Store::claim_check( $payment->id, 0 ) ) {
			$answer = self::ask( $payment, $payment->transaction_id );
			if ( $answer ) {
				self::apply( $payment, $answer, $payment->transaction_id, false );
			}
		}

		$payment = OpenIzi_Store::get( $payment->id );
		if ( 'pending' !== $payment->status ) {
			return;
		}

		// Count from the last day a reference can be paid, with a day of margin.
		$is_reference = OpenIzi_Methods::REFERENCE === $payment->type;
		$deadline     = $is_reference ? strtotime( $payment->due_date . ' 23:59:59 +0200' ) : (int) $payment->created_at;
		$overdue      = time() - $deadline;

		if ( $overdue < DAY_IN_SECONDS ) {
			return;
		}

		if ( $is_reference && $answer && 'N' === $answer['status'] ) {
			/* translators: %s: operation number. */
			self::close( $payment->id, 'expired', '01', sprintf( __( 'OpenIzi: the reference of operation %s expired without being paid.', 'openizi-for-woocommerce' ), $payment->operation_number ) );
			return;
		}

		if ( 'mismatch' !== $payment->reason ) {
			self::flag(
				$payment,
				'unresolved',
				/* translators: %s: operation number. */
				sprintf( __( 'OpenIzi: the bank has not given a final result for operation %s. Check it with the bank.', 'openizi-for-woocommerce' ), $payment->operation_number )
			);
		}

		if ( $overdue > WEEK_IN_SECONDS ) {
			OpenIzi_Store::update(
				$payment->id,
				array(
					'status'        => 'unresolved',
					'next_check_at' => 0,
				)
			);
		}
	}

	/**
	 * The payment that completed an order.
	 *
	 * @param WC_Order $order Order.
	 * @return object|null
	 */
	public static function find_paid( WC_Order $order ) {
		foreach ( OpenIzi_Store::for_order( $order->get_id() ) as $payment ) {
			if ( 'paid' === $payment->status && $payment->transaction_id === $order->get_transaction_id() ) {
				return $payment;
			}
		}

		return null;
	}

	/**
	 * Refund an order through the bank.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $amount Amount to refund.
	 * @return true|WP_Error True only when the bank confirmed the refund.
	 */
	public static function refund( WC_Order $order, $amount ) {
		$lock = 'order_' . $order->get_id();
		if ( ! OpenIzi_Store::lock( $lock, 0 ) ) {
			return new WP_Error( 'openizi_busy', __( 'This order is being processed. Try again in a moment.', 'openizi-for-woocommerce' ) );
		}

		try {
			$payment = self::find_paid( $order );
			if ( ! $payment || OpenIzi_Methods::REFERENCE === $payment->type ) {
				return new WP_Error( 'openizi_refund', __( 'This payment cannot be refunded through OpenIzi.', 'openizi-for-woocommerce' ) );
			}
			if ( OpenIzi_Util::to_cents( wc_format_decimal( $amount, 2 ) ) !== OpenIzi_Util::to_cents( $payment->amount ) ) {
				return new WP_Error(
					'openizi_refund',
					/* translators: %s: amount. */
					sprintf( __( 'OpenIzi only refunds the full amount of a payment (%s MZN). Make partial refunds manually.', 'openizi-for-woocommerce' ), $payment->amount )
				);
			}
			if ( 'refunded' === $payment->refund_status ) {
				return true;
			}

			return 'pending' === $payment->refund_status ? self::refund_pending_error() : self::request_refund( $order, $payment );
		} finally {
			OpenIzi_Store::unlock( $lock );
		}
	}

	/**
	 * Send a refund to the bank.
	 *
	 * @param WC_Order $order   Order.
	 * @param object   $payment Payment.
	 * @return true|WP_Error
	 */
	private static function request_refund( WC_Order $order, $payment ) {
		$client = OpenIzi_Plugin::client( $payment->environment );
		if ( ! $client ) {
			return new WP_Error( 'openizi_refund', __( 'The OpenIzi credentials for this payment are missing.', 'openizi-for-woocommerce' ) );
		}

		// Recorded first, so that the background check finishes the job if this request dies.
		OpenIzi_Store::update(
			$payment->id,
			array(
				'refund_status' => 'pending',
				'checks'        => 0,
				'next_check_at' => time() + 5 * MINUTE_IN_SECONDS,
			)
		);

		try {
			$result = $client->cancel( $payment->transaction_id, $payment->operation_number, $payment->amount );
		} catch ( OpenIzi_Exception $e ) {
			$already_cancelled = '0910' === $e->get_error_code();
			if ( ! $already_cancelled && ! $e->is_ambiguous() ) {
				OpenIzi_Store::update(
					$payment->id,
					array(
						'refund_status' => '',
						'next_check_at' => 0,
					)
				);

				return new WP_Error( 'openizi_refund', sprintf( '[%s] %s', $e->get_error_code(), $e->getMessage() ) );
			}

			$answer = self::ask( $payment, $payment->transaction_id );
			$result = $answer && 'C' === $answer['status'] ? $answer['refund'] : 'P';
		}

		$user = wp_get_current_user();
		$order->add_order_note(
			/* translators: 1: operation number, 2: user login. */
			sprintf( __( 'OpenIzi: refund of operation %1$s requested by %2$s.', 'openizi-for-woocommerce' ), $payment->operation_number, $user->exists() ? $user->user_login : 'system' )
		);

		if ( 'S' === $result ) {
			self::end_refund( $payment, 'refunded' );
			return true;
		}
		if ( 'N' === $result ) {
			self::end_refund( $payment, 'refused' );
			return new WP_Error( 'openizi_refund', __( 'The bank cancelled the payment without refunding it. Contact the bank.', 'openizi-for-woocommerce' ) );
		}

		return self::refund_pending_error();
	}

	/**
	 * Background check of a refund that the bank had not finished.
	 *
	 * @param object $payment Payment.
	 */
	private static function check_refund( $payment ) {
		$answer = 'pending' === $payment->refund_status ? self::ask( $payment, $payment->transaction_id ) : null;

		self::with_payment(
			$payment->id,
			'paid',
			static function ( $payment, $order ) use ( $answer ) {
				if ( 'pending' !== $payment->refund_status || ! $order ) {
					OpenIzi_Store::update( $payment->id, array( 'next_check_at' => 0 ) );
					return;
				}

				$state = $answer ? $answer['status'] . $answer['refund'] : '';

				if ( 'CS' === $state ) {
					$refund = wc_create_refund(
						array(
							'order_id'       => $order->get_id(),
							'amount'         => $order->get_remaining_refund_amount(),
							'reason'         => __( 'Refund confirmed by OpenIzi', 'openizi-for-woocommerce' ),
							'refund_payment' => false,
						)
					);
					self::end_refund( $payment, 'refunded', is_wp_error( $refund ) );
					$order->add_order_note( __( 'OpenIzi: the bank confirmed the refund. Restock the products manually if needed.', 'openizi-for-woocommerce' ) );
				} elseif ( 'CN' === $state ) {
					self::end_refund( $payment, 'refused' );
					$order->add_order_note( __( 'OpenIzi: the bank cancelled the payment without refunding it. Contact the bank.', 'openizi-for-woocommerce' ) );
				} elseif ( $answer && 'P' === $answer['status'] ) {
					self::end_refund( $payment, '' );
					$order->add_order_note( __( 'OpenIzi: the refund request did not reach the bank. The payment was not refunded. Try again.', 'openizi-for-woocommerce' ) );
				} elseif ( $payment->checks > 30 ) {
					// About a week of checks.
					self::end_refund( $payment, 'unresolved', true );
					$order->add_order_note( __( 'OpenIzi: the refund is still pending at the bank. Check it with the bank.', 'openizi-for-woocommerce' ) );
				}//end if
			}
		);
	}

	/**
	 * Record the end of a refund.
	 *
	 * @param object $payment Payment.
	 * @param string $status  Refund status.
	 * @param bool   $review  Whether staff must look at it.
	 */
	private static function end_refund( $payment, $status, $review = false ) {
		OpenIzi_Store::update(
			$payment->id,
			array(
				'refund_status' => $status,
				'next_check_at' => 0,
				'needs_review'  => $review || 'refused' === $status ? 1 : 0,
			)
		);
	}

	/**
	 * Error that keeps WooCommerce from recording a refund the bank has not finished.
	 *
	 * @return WP_Error
	 */
	private static function refund_pending_error() {
		return new WP_Error( 'openizi_refund_pending', __( 'The bank received the refund request but has not finished it. Do not repeat it: the order is marked as refunded automatically once the bank confirms.', 'openizi-for-woocommerce' ) );
	}

	/**
	 * Whether another payment already completed the order.
	 *
	 * @param object $payment Payment.
	 * @return bool
	 */
	private static function has_other_paid( $payment ) {
		foreach ( OpenIzi_Store::for_order( $payment->order_id ) as $other ) {
			if ( $other->id !== $payment->id && 'paid' === $other->status ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Order total in cents.
	 *
	 * @param WC_Order $order Order.
	 * @return int|null
	 */
	private static function order_cents( WC_Order $order ) {
		return OpenIzi_Util::to_cents( wc_format_decimal( $order->get_total(), 2 ) );
	}
}
