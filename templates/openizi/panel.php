<?php
/**
 * State of a payment: request sent, QR code, reference, paid or failed.
 *
 * @package OpenIzi
 * @version 1.0.0
 *
 * @var string      $logo_url Logo URL, or an empty string.
 * @var object|null $payment  Payment.
 * @var array       $view     State, see OpenIzi_Plugin::describe().
 */

defined( 'ABSPATH' ) || exit;

$openizi_waiting = 'waiting' === $view['state'];
$openizi_qr      = $openizi_waiting && $payment->qr_code ? $payment->qr_code : '';
$openizi_has_ref = $openizi_waiting && '' !== $payment->reference_number;
?>
<section class="openizi openizi--panel" data-openizi-panel data-state="<?php echo esc_attr( $view['state'] ); ?>">
	<?php wc_get_template( 'openizi/header.php', array( 'logo_url' => $logo_url ), '', OPENIZI_PATH . 'templates/' ); ?>

	<div class="openizi__card">
		<p class="openizi__title"><?php echo esc_html( $view['title'] ); ?></p>

		<?php if ( $openizi_qr ) : ?>
			<div class="openizi__qr" data-openizi-qr="<?php echo esc_attr( $openizi_qr ); ?>" data-label="<?php esc_attr_e( 'QR code for payment', 'openizi-for-woocommerce' ); ?>"></div>
		<?php elseif ( $openizi_has_ref ) : ?>
			<dl class="openizi__reference">
				<dt><?php esc_html_e( 'Entity', 'openizi-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $payment->reference_entity ); ?></dd>
				<dt><?php esc_html_e( 'Reference', 'openizi-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( trim( chunk_split( $payment->reference_number, 3, ' ' ) ) ); ?></dd>
				<dt><?php esc_html_e( 'Amount', 'openizi-for-woocommerce' ); ?></dt>
				<dd><?php echo wp_kses_post( wc_price( $payment->amount, array( 'currency' => 'MZN' ) ) ); ?></dd>
				<dt><?php esc_html_e( 'Pay by', 'openizi-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $payment->due_date . ' 12:00:00' ) ) ); ?></dd>
			</dl>
		<?php endif; ?>

		<span class="openizi__result" aria-hidden="true" <?php echo $openizi_qr || $openizi_has_ref ? 'hidden' : ''; ?> data-openizi-result></span>

		<div role="status">
			<p class="openizi__message" data-openizi-message><?php echo esc_html( $view['message'] ); ?></p>
			<p class="openizi__hint" data-openizi-hint><?php echo esc_html( $view['hint'] ); ?></p>
		</div>

		<?php if ( ! $openizi_has_ref ) : ?>
			<p class="openizi__waiting" data-openizi-waiting <?php echo $openizi_waiting ? '' : 'hidden'; ?>><?php esc_html_e( 'Waiting for confirmation…', 'openizi-for-woocommerce' ); ?></p>
			<a class="openizi__button" data-openizi-retry href="<?php echo esc_url( $view['retry'] ); ?>" <?php echo $view['retry'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Try again or pay another way', 'openizi-for-woocommerce' ); ?></a>
			<noscript><p class="openizi__hint"><?php esc_html_e( 'Reload this page to see whether the payment was confirmed.', 'openizi-for-woocommerce' ); ?></p></noscript>
		<?php endif; ?>
	</div>
</section>
