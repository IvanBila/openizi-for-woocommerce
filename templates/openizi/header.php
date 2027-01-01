<?php
/**
 * Brand header shared by the widget and the panel.
 *
 * @package OpenIzi
 * @version 1.0.0
 *
 * @var string $logo_url Logo URL, or an empty string.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="openizi__brand">
	<span><?php esc_html_e( 'Pay with', 'openizi-for-woocommerce' ); ?></span>
	<?php if ( $logo_url ) : ?>
		<img class="openizi__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Millennium bim">
	<?php else : ?>
		<span class="openizi__wordmark">Millennium <small>bim</small></span>
	<?php endif; ?>
</div>
