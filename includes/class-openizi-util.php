<?php
/**
 * Helpers for money, phone numbers, dates and logs.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helpers.
 */
class OpenIzi_Util {

	/**
	 * Convert an amount to integer cents without using floating point.
	 *
	 * @param mixed $amount Amount as the bank or WooCommerce gives it.
	 * @return int|null Null when it is not a valid amount.
	 */
	public static function to_cents( $amount ) {
		if ( is_float( $amount ) ) {
			$amount = number_format( $amount, 2, '.', '' );
		}

		if ( ! is_scalar( $amount ) || ! preg_match( '/^(\d{1,12})(?:\.(\d+))?$/', trim( (string) $amount ), $parts ) ) {
			return null;
		}

		$decimals = isset( $parts[2] ) ? $parts[2] : '';
		if ( '' !== rtrim( substr( $decimals, 2 ), '0' ) ) {
			return null;
		}

		return (int) $parts[1] * 100 + (int) str_pad( substr( $decimals, 0, 2 ), 2, '0' );
	}

	/**
	 * Format cents as a decimal string with a dot.
	 *
	 * @param int $cents Amount in cents.
	 * @return string
	 */
	public static function from_cents( $cents ) {
		return sprintf( '%d.%02d', intdiv( $cents, 100 ), $cents % 100 );
	}

	/**
	 * Reduce a phone number to its 9 local digits.
	 *
	 * @param mixed $phone Phone number as typed.
	 * @return string Empty when it is not a Mozambican mobile number.
	 */
	public static function normalise_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', is_scalar( $phone ) ? (string) $phone : '' );
		$digits = preg_replace( '/^(?:00)?258(?=\d{9}$)/', '', $digits );

		return preg_match( '/^8[2-7]\d{7}$/', $digits ) ? $digits : '';
	}

	/**
	 * Hide the middle of a phone number.
	 *
	 * @param string $phone Normalised phone number.
	 * @return string
	 */
	public static function mask_phone( $phone ) {
		return '' === $phone ? '' : substr( $phone, 0, 2 ) . '*****' . substr( $phone, -2 );
	}

	/**
	 * Date at the bank, optionally some days ahead.
	 *
	 * @param int      $days      Days to add.
	 * @param int|null $timestamp Unix time, for tests. Defaults to now.
	 * @return string Date as yyyy-MM-dd.
	 */
	public static function bank_date( $days = 0, $timestamp = null ) {
		$date = new DateTimeImmutable( '@' . ( null === $timestamp ? time() : $timestamp ) );

		return $date->setTimezone( new DateTimeZone( 'Africa/Maputo' ) )->modify( '+' . absint( $days ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Write to the WooCommerce log. Never pass keys, sessions or full phone numbers.
	 *
	 * @param string $level   Log level.
	 * @param string $message Message.
	 */
	public static function log( $level, $message ) {
		wc_get_logger()->log( $level, $message, array( 'source' => 'openizi' ) );
	}
}
