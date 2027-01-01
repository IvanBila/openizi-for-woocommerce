<?php
/**
 * Admin screens.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order actions and alerts for staff.
 */
class OpenIzi_Admin {

	/**
	 * Add the hooks.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . plugin_basename( OPENIZI_FILE ), array( __CLASS__, 'add_settings_link' ) );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'add_order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_openizi_check', array( __CLASS__, 'check' ) );
		add_action( 'woocommerce_order_action_openizi_reviewed', array( __CLASS__, 'mark_reviewed' ) );
		add_action( 'admin_notices', array( __CLASS__, 'show_reviews' ) );
	}

	/**
	 * Add a link to the settings in the plugin list.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function add_settings_link( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . OpenIzi_Plugin::GATEWAY_ID );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'openizi-for-woocommerce' ) . '</a>' );

		return $links;
	}

	/**
	 * Add the actions that apply to an order.
	 *
	 * @param array         $actions Actions.
	 * @param WC_Order|null $order   Order.
	 * @return array
	 */
	public static function add_order_actions( $actions, $order = null ) {
		foreach ( $order ? OpenIzi_Store::for_order( $order->get_id() ) : array() as $payment ) {
			if ( 'pending' === $payment->status && '' !== $payment->transaction_id ) {
				$actions['openizi_check'] = __( 'Check the OpenIzi payment now', 'openizi-for-woocommerce' );
			}
			if ( $payment->needs_review ) {
				$actions['openizi_reviewed'] = __( 'Mark OpenIzi payments as reviewed', 'openizi-for-woocommerce' );
			}
		}

		return $actions;
	}

	/**
	 * Ask the bank about the pending payments of an order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function check( $order ) {
		foreach ( OpenIzi_Store::for_order( $order->get_id() ) as $payment ) {
			OpenIzi_Payments::verify( $payment, '', 0 );
		}
	}

	/**
	 * Dismiss the alerts of an order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function mark_reviewed( $order ) {
		foreach ( OpenIzi_Store::for_order( $order->get_id() ) as $payment ) {
			if ( $payment->needs_review ) {
				OpenIzi_Store::update( $payment->id, array( 'needs_review' => 0 ) );
			}
		}
		/* translators: %s: user login. */
		$order->add_order_note( sprintf( __( 'OpenIzi: payments marked as reviewed by %s.', 'openizi-for-woocommerce' ), wp_get_current_user()->user_login ) );
	}

	/**
	 * List the orders whose payment needs attention.
	 */
	public static function show_reviews() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$links = array();
		foreach ( OpenIzi_Store::orders_to_review() as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$links[] = '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>';
			}
		}

		if ( $links ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'OpenIzi: these orders have a payment that needs your attention. See their notes.', 'openizi-for-woocommerce' ) . ' ' . wp_kses_post( implode( ', ', $links ) ) . '</p></div>';
		}
	}
}
