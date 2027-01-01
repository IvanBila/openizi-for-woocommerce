<?php
/**
 * Payment records.
 *
 * @package OpenIzi
 */

defined( 'ABSPATH' ) || exit;

// The records live in a custom table and must always be read fresh.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * One row per payment request, so that an order can have several.
 */
class OpenIzi_Store {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'openizi_payments';
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			operation_number varchar(40) NOT NULL,
			transaction_id varchar(64) NOT NULL DEFAULT '',
			environment varchar(10) NOT NULL,
			type char(1) NOT NULL,
			amount decimal(14,2) NOT NULL,
			phone_hash varchar(64) NOT NULL DEFAULT '',
			phone_mask varchar(12) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'pending',
			reason varchar(20) NOT NULL DEFAULT '',
			refund_status varchar(12) NOT NULL DEFAULT '',
			needs_review tinyint(1) NOT NULL DEFAULT 0,
			qr_code text NULL,
			reference_entity varchar(10) NOT NULL DEFAULT '',
			reference_number varchar(30) NOT NULL DEFAULT '',
			due_date varchar(10) NOT NULL DEFAULT '',
			checks int(10) unsigned NOT NULL DEFAULT 0,
			created_at bigint(20) unsigned NOT NULL,
			checked_at bigint(20) unsigned NOT NULL DEFAULT 0,
			next_check_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_number (operation_number),
			KEY order_id (order_id),
			KEY next_check_at (next_check_at),
			KEY phone_hash (phone_hash),
			KEY needs_review (needs_review)
			) {$collate};"
		);

		update_option( 'openizi_db_version', self::DB_VERSION );
	}

	/**
	 * Add a payment.
	 *
	 * @param array $data Column values.
	 * @return object|null The new row.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$data['created_at'] = time();

		return $wpdb->insert( self::table(), $data ) ? self::get( $wpdb->insert_id ) : null;
	}

	/**
	 * Change a payment.
	 *
	 * @param int   $id   Payment id.
	 * @param array $data Column values.
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		return false !== $wpdb->update( self::table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Find a payment by id.
	 *
	 * @param int $id Payment id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	/**
	 * Find a payment by its merchant reference.
	 *
	 * @param string $operation_number Merchant reference.
	 * @return object|null
	 */
	public static function find_by_operation( $operation_number ) {
		global $wpdb;
		$table = self::table();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE operation_number = %s", $operation_number ) );
	}

	/**
	 * Payments of an order, newest first.
	 *
	 * @param int $order_id Order id.
	 * @return object[]
	 */
	public static function for_order( $order_id ) {
		global $wpdb;
		$table = self::table();

		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_id = %d ORDER BY id DESC", $order_id ) );
	}

	/**
	 * Newest payment of an order.
	 *
	 * @param int $order_id Order id.
	 * @return object|null
	 */
	public static function latest( $order_id ) {
		$payments = self::for_order( $order_id );

		return $payments ? $payments[0] : null;
	}

	/**
	 * Whether a transaction id already belongs to a payment.
	 *
	 * @param string $transaction_id Bank transaction id.
	 * @return bool
	 */
	public static function has_transaction( $transaction_id ) {
		global $wpdb;
		$table = self::table();

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE transaction_id = %s LIMIT 1", $transaction_id ) );
	}

	/**
	 * When the last request reached a phone number, leaving out those the bank refused.
	 *
	 * @param string $phone_hash  Hashed phone number.
	 * @param string $environment Environment.
	 * @return int Unix time, or 0.
	 */
	public static function last_request_to( $phone_hash, $environment ) {
		global $wpdb;
		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created_at) FROM {$table} WHERE phone_hash = %s AND environment = %s AND status <> 'failed'", $phone_hash, $environment ) );
	}

	/**
	 * Payments whose next check is due.
	 *
	 * @param int $limit Maximum number of rows.
	 * @return object[]
	 */
	public static function due( $limit ) {
		global $wpdb;
		$table = self::table();

		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE next_check_at > 0 AND next_check_at <= %d ORDER BY next_check_at LIMIT %d", time(), $limit ) );
	}

	/**
	 * Orders with a payment that staff must look at.
	 *
	 * @param int $limit Maximum number of orders.
	 * @return int[]
	 */
	public static function orders_to_review( $limit = 10 ) {
		global $wpdb;
		$table = self::table();

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$table} WHERE needs_review = 1 ORDER BY order_id DESC LIMIT %d", $limit ) ) );
	}

	/**
	 * Claim the right to ask the bank about a payment, so that it is not asked too often.
	 *
	 * @param int $id      Payment id.
	 * @param int $seconds Minimum interval.
	 * @return bool
	 */
	public static function claim_check( $id, $seconds ) {
		global $wpdb;
		$table = self::table();

		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET checked_at = %d WHERE id = %d AND checked_at <= %d", time(), $id, time() - $seconds ) );
	}

	/**
	 * Take a named lock. The database releases it if PHP dies.
	 *
	 * @param string $name    Lock name.
	 * @param int    $timeout Seconds to wait.
	 * @return bool
	 */
	public static function lock( $name, $timeout ) {
		global $wpdb;

		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $name ), $timeout ) );
	}

	/**
	 * Release a named lock.
	 *
	 * @param string $name Lock name.
	 */
	public static function unlock( $name ) {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $name ) ) );
	}

	/**
	 * Lock name, unique to this site within the database server.
	 *
	 * @param string $name Lock name.
	 * @return string
	 */
	public static function lock_name( $name ) {
		return 'openizi_' . md5( DB_NAME . self::table() . $name );
	}
}
