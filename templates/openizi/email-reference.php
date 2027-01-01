<?php
/**
 * Reference details in HTML emails.
 *
 * @package OpenIzi
 * @version 1.0.0
 *
 * @var object $payment Payment.
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'How to pay', 'openizi-for-woocommerce' ); ?></h2>
<p><?php esc_html_e( 'Use these details to pay at an ATM or in your banking app.', 'openizi-for-woocommerce' ); ?></p>
<ul>
	<li><?php esc_html_e( 'Entity', 'openizi-for-woocommerce' ); ?>: <strong><?php echo esc_html( $payment->reference_entity ); ?></strong></li>
	<li><?php esc_html_e( 'Reference', 'openizi-for-woocommerce' ); ?>: <strong><?php echo esc_html( $payment->reference_number ); ?></strong></li>
	<li><?php esc_html_e( 'Amount', 'openizi-for-woocommerce' ); ?>: <strong><?php echo esc_html( $payment->amount ); ?> MZN</strong></li>
	<li><?php esc_html_e( 'Pay by', 'openizi-for-woocommerce' ); ?>: <strong><?php echo esc_html( $payment->due_date ); ?></strong></li>
</ul>
