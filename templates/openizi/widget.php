<?php
/**
 * Payment options at checkout.
 *
 * @package OpenIzi
 * @version 1.0.0
 *
 * @var string $description Optional text.
 * @var string $logo_url    Logo URL, or an empty string.
 * @var array  $methods     Options, see OpenIzi_Methods::all().
 * @var string $selected    Selected payment type.
 * @var string $phone       Phone number to show.
 */

defined( 'ABSPATH' ) || exit;

$openizi_current = $methods[ $selected ];

if ( $description ) {
	echo wp_kses_post( wpautop( $description ) );
}
?>
<fieldset class="openizi" data-openizi-widget>
	<legend class="screen-reader-text"><?php esc_html_e( 'Payment options', 'openizi-for-woocommerce' ); ?></legend>
	<?php wc_get_template( 'openizi/header.php', array( 'logo_url' => $logo_url ), '', OPENIZI_PATH . 'templates/' ); ?>

	<div class="openizi__methods">
		<?php foreach ( $methods as $openizi_type => $openizi_method ) : ?>
			<label class="openizi__method" for="openizi-method-<?php echo esc_attr( $openizi_type ); ?>">
				<input type="radio" name="openizi_method" id="openizi-method-<?php echo esc_attr( $openizi_type ); ?>" value="<?php echo esc_attr( $openizi_type ); ?>"
					data-title="<?php echo esc_attr( $openizi_method['title'] ); ?>"
					data-hint="<?php echo esc_attr( $openizi_method['hint'] ); ?>"
					data-phone="<?php echo $openizi_method['phone'] ? '1' : ''; ?>"
					<?php checked( $openizi_type, $selected ); ?>>
				<span class="openizi__row">
					<span class="openizi__icon openizi__icon--<?php echo esc_attr( $openizi_method['icon'] ); ?>" aria-hidden="true"></span>
					<span><?php echo esc_html( $openizi_method['title'] ); ?></span>
				</span>
			</label>
		<?php endforeach; ?>
	</div>

	<div class="openizi__card">
		<p class="openizi__title" data-openizi-title><?php echo esc_html( $openizi_current['title'] ); ?></p>
		<div data-openizi-phone <?php echo $openizi_current['phone'] ? '' : 'hidden'; ?>>
			<label for="openizi-phone"><?php esc_html_e( 'Phone number', 'openizi-for-woocommerce' ); ?></label>
			<input type="tel" class="openizi__input" name="openizi_phone" id="openizi-phone" value="<?php echo esc_attr( $phone ); ?>" inputmode="tel" autocomplete="tel-national" maxlength="17" placeholder="8x xxx xxxx">
		</div>
		<p class="openizi__hint" data-openizi-hint><?php echo esc_html( $openizi_current['hint'] ); ?></p>
	</div>
</fieldset>
