<?php
/**
 * Captured carts, kept so a WhatsApp reminder link can rebuild the cart
 * (`{prefix}zanoo_carts`).
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart table access.
 */
final class Zanoo_Cart_Store {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'zanoo_db_version';
	const KEEP_DAYS         = 30;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'zanoo_carts';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token char(32) NOT NULL,
				contents longtext NOT NULL,
				currency varchar(8) NOT NULL DEFAULT '',
				subtotal decimal(19,4) NOT NULL DEFAULT 0,
				total decimal(19,4) NOT NULL DEFAULT 0,
				phone varchar(32) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				first_name varchar(100) NOT NULL DEFAULT '',
				last_name varchar(100) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT '',
				consent tinyint(1) NOT NULL DEFAULT 0,
				zr varchar(64) NOT NULL DEFAULT '',
				order_id bigint(20) unsigned DEFAULT NULL,
				sent_hash char(40) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY updated_at (updated_at)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Installs the table after an update that changed it.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * One cart by token.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function get( $token ) {
		global $wpdb;
		if ( ! Zanoo_Util::is_cart_token( $token ) ) {
			return null;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', $table, $token ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['contents'] = json_decode( (string) $row['contents'], true );
		if ( ! is_array( $row['contents'] ) ) {
			$row['contents'] = array();
		}
		return $row;
	}

	/**
	 * Inserts or updates a cart.
	 *
	 * @param string $token Token.
	 * @param array  $data  Columns (contents as an array).
	 * @return void
	 */
	public static function upsert( $token, array $data ) {
		global $wpdb;
		$allowed = array( 'contents', 'currency', 'subtotal', 'total', 'phone', 'email', 'first_name', 'last_name', 'country', 'consent', 'zr', 'order_id', 'sent_hash' );
		$row     = array_intersect_key( $data, array_flip( $allowed ) );
		if ( isset( $row['contents'] ) ) {
			$row['contents'] = wp_json_encode( $row['contents'] );
		}
		$now               = current_time( 'mysql', true );
		$row['updated_at'] = $now;

		if ( null === self::get( $token ) ) {
			$row['token']      = $token;
			$row['created_at'] = $now;
			if ( ! isset( $row['contents'] ) ) {
				$row['contents'] = '[]';
			}
			$wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return;
		}
		$wpdb->update( self::table(), $row, array( 'token' => $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Deletes carts not touched for KEEP_DAYS days and ordered carts after 7 days.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', $table, gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE order_id IS NOT NULL AND updated_at < %s', $table, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/**
	 * Erases carts of one email or phone (WordPress personal data eraser).
	 *
	 * @param string $email Email.
	 * @return int Rows removed.
	 */
	public static function erase_by_email( $email ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s', $table, $email ) );
	}

	/**
	 * Drops the table (uninstall).
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Own table on uninstall.
	}
}
