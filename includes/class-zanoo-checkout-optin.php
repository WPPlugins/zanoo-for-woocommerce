<?php
/**
 * The "Send me order updates on WhatsApp" checkbox on the checkout (classic and block
 * checkout), and what happens when an order is placed.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout opt-in.
 */
final class Zanoo_Checkout_Optin {

	const FIELD       = 'zanoo_whatsapp_optin';
	const BLOCK_FIELD = 'zanoo/whatsapp-optin';
	const META        = 'zanoo_whatsapp_optin';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( Zanoo_Settings::get( 'optin_enabled' ) && Zanoo_Connection::is_connected() ) {
			add_action( 'woocommerce_after_checkout_billing_form', array( __CLASS__, 'render_classic_field' ) );
			add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		}
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic_field' ), 20, 1 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic_order_processed' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ), 20, 1 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'show_in_admin' ) );
	}

	/**
	 * Whether the checkout page uses the Checkout block.
	 *
	 * @return bool
	 */
	public static function uses_block_checkout() {
		if ( ! function_exists( 'wc_get_page_id' ) || ! function_exists( 'has_block' ) ) {
			return false;
		}
		$page_id = wc_get_page_id( 'checkout' );
		return $page_id > 0 && has_block( 'woocommerce/checkout', $page_id );
	}

	/**
	 * Classic checkout: the checkbox under the billing fields (unticked: consent must be given).
	 *
	 * @param WC_Checkout $checkout Checkout.
	 * @return void
	 */
	public static function render_classic_field( $checkout ) {
		woocommerce_form_field(
			self::FIELD,
			array(
				'type'     => 'checkbox',
				'class'    => array( 'form-row-wide', 'zanoo-whatsapp-optin' ),
				'label'    => esc_html( Zanoo_Settings::optin_label() ),
				'required' => false,
			),
			$checkout instanceof WC_Checkout ? $checkout->get_value( self::FIELD ) : ''
		);
	}

	/**
	 * Block checkout: an additional checkout field (WooCommerce 8.9+).
	 *
	 * @return void
	 */
	public static function register_block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_FIELD,
				'label'    => Zanoo_Settings::optin_label(),
				'location' => 'order',
				'type'     => 'checkbox',
			)
		);
	}

	/**
	 * Classic checkout: stores the box on the order. The box is read only when the
	 * checkout's own nonce is valid (WooCommerce checks it too, before this hook).
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function save_classic_field( $order ) {
		if ( ! $order instanceof WC_Order || ! Zanoo_Settings::get( 'optin_enabled' ) || ! Zanoo_Connection::is_connected() ) {
			return;
		}
		$opted_in = false;
		if ( isset( $_POST['woocommerce-process-checkout-nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' ) ) {
			$opted_in = ! empty( $_POST[ self::FIELD ] );
		}
		$order->update_meta_data( self::META, $opted_in ? 'yes' : 'no' );
	}

	/**
	 * Classic checkout finished.
	 *
	 * @param int      $order_id    Order id.
	 * @param array    $posted_data Posted data.
	 * @param WC_Order $order       Order.
	 * @return void
	 */
	public static function classic_order_processed( $order_id, $posted_data, $order ) {
		self::order_placed( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * After any checkout: final order meta, mark the captured cart as ordered, tell Zanoo.
	 *
	 * @param WC_Order|false $order Order.
	 * @return void
	 */
	public static function order_placed( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		Zanoo_Attribution::write_order_meta( $order );
		$opted_in = self::order_opted_in( $order );
		if ( Zanoo_Settings::get( 'optin_enabled' ) && Zanoo_Connection::is_connected() ) {
			$order->update_meta_data( self::META, $opted_in ? 'yes' : 'no' );
		}
		$order->save();

		$phone = Zanoo_Util::clean_phone( $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone() );
		$token = Zanoo_Attribution::current_cart_token();
		if ( '' !== $token ) {
			$data = array( 'order_id' => $order->get_id() );
			if ( $opted_in ) {
				$data['consent'] = 1;
			}
			if ( '' !== $phone ) {
				$data['phone'] = $phone;
			}
			Zanoo_Cart_Store::upsert( $token, $data );
			Zanoo_Events::queue_cart( $token );
		}

		if ( $opted_in && '' !== $phone ) {
			Zanoo_Events::queue_optin( self::optin_payload( $order, $phone ) );
		}
		Zanoo_Attribution::forget();
	}

	/**
	 * Whether the shopper ticked the box (classic meta or block field).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function order_opted_in( $order ) {
		if ( 'yes' === $order->get_meta( self::META ) ) {
			return true;
		}
		foreach ( array( '_wc_other/' . self::BLOCK_FIELD, '_wc_additional/' . self::BLOCK_FIELD ) as $key ) {
			$value = $order->get_meta( $key );
			if ( true === $value || in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Body for POST …/storefront/{publicId}/opt-in after checkout.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $phone Cleaned phone.
	 * @return array
	 */
	public static function optin_payload( $order, $phone ) {
		$customer = array_filter(
			array(
				'email'     => (string) $order->get_billing_email(),
				'firstName' => (string) $order->get_billing_first_name(),
				'lastName'  => (string) $order->get_billing_last_name(),
			),
			'strlen'
		);
		$country  = $order->get_billing_country() ? $order->get_billing_country() : Zanoo_Events::store_country();
		$payload  = array(
			'phone'     => $phone,
			'consent'   => true,
			'marketing' => (bool) Zanoo_Settings::get( 'optin_marketing' ),
			'source'    => 'woo_checkout',
			'hp'        => '',
			'country'   => (string) $country,
			'store'     => home_url( '/' ),
			'order'     => array(
				'id'     => (string) $order->get_id(),
				'number' => (string) $order->get_order_number(),
			),
		);
		if ( $customer ) {
			$payload['customer'] = $customer;
		}
		$zr = (string) $order->get_meta( 'zanoo_zr' );
		if ( '' !== $zr ) {
			$payload['zr'] = $zr;
		}
		return $payload;
	}

	/**
	 * Shows the opt-in on the order screen.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function show_in_admin( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$value = $order->get_meta( self::META );
		if ( '' === $value ) {
			return;
		}
		printf(
			'<p><strong>%1$s</strong> %2$s</p>',
			esc_html__( 'WhatsApp updates:', 'zanoo-for-woocommerce' ),
			'yes' === $value ? esc_html__( 'Yes, opted in at checkout', 'zanoo-for-woocommerce' ) : esc_html__( 'Not opted in', 'zanoo-for-woocommerce' )
		);
	}
}
