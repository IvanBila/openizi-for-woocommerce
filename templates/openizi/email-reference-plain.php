<?php
/**
 * Reference details in plain text emails.
 *
 * @package OpenIzi
 * @version 1.0.0
 *
 * @var object $payment Payment.
 */

defined( 'ABSPATH' ) || exit;

echo esc_html__( 'Use these details to pay at an ATM or in your banking app.', 'openizi-for-woocommerce' ) . "\n\n";
echo esc_html__( 'Entity', 'openizi-for-woocommerce' ) . ': ' . esc_html( $payment->reference_entity ) . "\n";
echo esc_html__( 'Reference', 'openizi-for-woocommerce' ) . ': ' . esc_html( $payment->reference_number ) . "\n";
echo esc_html__( 'Amount', 'openizi-for-woocommerce' ) . ': ' . esc_html( $payment->amount ) . " MZN\n";
echo esc_html__( 'Pay by', 'openizi-for-woocommerce' ) . ': ' . esc_html( $payment->due_date ) . "\n\n";
