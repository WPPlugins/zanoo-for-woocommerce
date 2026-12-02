<?php
/**
 * Sends carts and opt-ins to Zanoo in the background (Action Scheduler), with retries.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Background sending and payload building.
 */
final class Zanoo_Events {

	const GROUP        = 'zanoo';
	const MAX_ATTEMPTS = 4;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'zanoo_send_cart', array( __CLASS__, 'run_send_cart' ), 10, 2 );
		add_action( 'zanoo_send_optin', array( __CLASS__, 'run_send_optin' ), 10, 2 );
		add_action( 'zanoo_daily_cleanup', array( 'Zanoo_Cart_Store', 'cleanup' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule_cleanup' ) );
	}

	/**
	 * Daily cleanup of old carts.
	 *
	 * @return void
	 */
	public static function schedule_cleanup() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( 'zanoo_daily_cleanup', array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'zanoo_daily_cleanup', array(), self::GROUP );
		}
	}

	/**
	 * Queues a cart send (once per cart while one is pending; the job reads the latest cart).
	 *
	 * @param string $token Cart token.
	 * @param int    $delay Seconds.
	 * @return void
	 */
	public static function queue_cart( $token, $delay = 0 ) {
		if ( ! Zanoo_Connection::is_connected() ) {
			return;
		}
		$args = array( 'token' => $token, 'attempt' => 1 );
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( 'zanoo_send_cart', $args, self::GROUP ) ) {
				as_schedule_single_action( time() + max( 0, (int) $delay ), 'zanoo_send_cart', $args, self::GROUP );
			}
			return;
		}
		self::run_send_cart( $token, 1 );
	}

	/**
	 * Queues an opt-in. The payload waits in a transient so personal data isn't kept in
	 * Action Scheduler's log.
	 *
	 * @param array $payload Opt-in payload.
	 * @return void
	 */
	public static function queue_optin( array $payload ) {
		if ( ! Zanoo_Connection::is_connected() ) {
			return;
		}
		$key = 'zanoo_optin_' . wp_generate_password( 20, false, false );
		set_transient( $key, $payload, 2 * DAY_IN_SECONDS );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'zanoo_send_optin', array( 'key' => $key, 'attempt' => 1 ), self::GROUP );
			return;
		}
		self::run_send_optin( $key, 1 );
	}

	/**
	 * Action: send one cart.
	 *
	 * @param string $token   Cart token.
	 * @param int    $attempt Attempt number.
	 * @return void
	 */
	public static function run_send_cart( $token, $attempt = 1 ) {
		$row = Zanoo_Cart_Store::get( $token );
		if ( ! $row || '' === $row['phone'] ) {
			return;
		}
		if ( ! $row['consent'] && ! Zanoo_Settings::get( 'cart_before_consent' ) ) {
			return;
		}
		$payload = self::cart_payload( $row, (bool) Zanoo_Settings::get( 'optin_marketing' ), home_url( '/' ), self::store_country() );
		$hash    = sha1( (string) wp_json_encode( $payload ) );
		if ( $hash === $row['sent_hash'] ) {
			return; // Nothing changed since the last send.
		}
		$result = Zanoo_Api_Client::post( 'cart', $payload );
		if ( $result['ok'] ) {
			Zanoo_Cart_Store::upsert( $token, array( 'sent_hash' => $hash ) );
			return;
		}
		self::retry( 'zanoo_send_cart', array( 'token' => $token ), $attempt, $result );
	}

	/**
	 * Action: send one opt-in.
	 *
	 * @param string $key     Transient key.
	 * @param int    $attempt Attempt number.
	 * @return void
	 */
	public static function run_send_optin( $key, $attempt = 1 ) {
		$payload = get_transient( $key );
		if ( ! is_array( $payload ) ) {
			return;
		}
		$result = Zanoo_Api_Client::post( 'opt-in', $payload );
		if ( $result['ok'] || ! $result['retry'] || $attempt >= self::MAX_ATTEMPTS ) {
			delete_transient( $key );
		}
		if ( ! $result['ok'] ) {
			self::retry( 'zanoo_send_optin', array( 'key' => $key ), $attempt, $result );
		}
	}

	/**
	 * Reschedules with backoff (1, 5, 30 minutes) when the failure is temporary.
	 *
	 * @param string $hook    Action.
	 * @param array  $args    Args without attempt.
	 * @param int    $attempt Attempt that failed.
	 * @param array  $result  Client result.
	 * @return void
	 */
	private static function retry( $hook, array $args, $attempt, array $result ) {
		if ( ! $result['retry'] || $attempt >= self::MAX_ATTEMPTS || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$delays          = array( 1 => 60, 2 => 300, 3 => 1800 );
		$args['attempt'] = $attempt + 1;
		as_schedule_single_action( time() + $delays[ $attempt ], $hook, $args, self::GROUP );
	}

	/**
	 * The store's country (ISO 3166-1 alpha-2), the default for numbers without a country code.
	 *
	 * @return string
	 */
	public static function store_country() {
		if ( function_exists( 'WC' ) && WC()->countries ) {
			return (string) WC()->countries->get_base_country();
		}
		return '';
	}

	/**
	 * Body for POST …/storefront/{publicId}/cart.
	 *
	 * @param array  $row            Cart row (contents decoded).
	 * @param bool   $marketing      Whether the checkbox text covers offers.
	 * @param string $home           Store home URL.
	 * @param string $store_country  Store country.
	 * @return array
	 */
	public static function cart_payload( array $row, $marketing, $home, $store_country ) {
		$items = array();
		foreach ( (array) $row['contents'] as $item ) {
			$entry = array(
				'title'    => (string) $item['title'],
				'quantity' => (int) $item['quantity'],
				'price'    => (float) $item['price'],
			);
			foreach ( array( 'variant', 'imageUrl', 'productUrl', 'sku' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$entry[ $key ] = (string) $item[ $key ];
				}
			}
			$entry['productId'] = (string) $item['product_id'];
			if ( ! empty( $item['variation_id'] ) ) {
				$entry['variantId'] = (string) $item['variation_id'];
			}
			$items[] = $entry;
		}

		$consent = (bool) (int) $row['consent'];
		$cart    = array(
			'token'       => (string) $row['token'],
			'recoveryUrl' => add_query_arg( 'zanoo_cart', $row['token'], $home ),
			'currency'    => (string) $row['currency'],
			'subtotal'    => round( (float) $row['subtotal'], 4 ),
			'total'       => round( (float) $row['total'], 4 ),
			'items'       => $items,
			'createdAt'   => Zanoo_Util::iso_time( strtotime( $row['created_at'] . ' UTC' ) ),
			'updatedAt'   => Zanoo_Util::iso_time( strtotime( $row['updated_at'] . ' UTC' ) ),
		);
		if ( ! empty( $row['order_id'] ) ) {
			$cart['completedOrderId'] = (string) $row['order_id'];
		}

		$payload = array(
			'phone'     => (string) $row['phone'],
			'consent'   => $consent,
			'marketing' => $consent && $marketing,
			'source'    => 'woo_checkout',
			'hp'        => '',
			'country'   => '' !== $row['country'] ? (string) $row['country'] : (string) $store_country,
			'store'     => $home,
			'cart'      => $cart,
		);
		$customer = array_filter(
			array(
				'email'     => (string) $row['email'],
				'firstName' => (string) $row['first_name'],
				'lastName'  => (string) $row['last_name'],
			),
			'strlen'
		);
		if ( $customer ) {
			$payload['customer'] = $customer;
		}
		if ( '' !== $row['zr'] ) {
			$payload['zr'] = (string) $row['zr'];
		}
		return $payload;
	}
}
