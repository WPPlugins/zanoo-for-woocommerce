<?php
/**
 * Bootstraps the plugin.
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin wiring, activation and privacy hooks.
 */
final class Zanoo_Plugin {

	/**
	 * Wires everything once WooCommerce is loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		Zanoo_Cart_Store::maybe_upgrade();
		Zanoo_Events::init();
		Zanoo_Rest::init();
		Zanoo_Attribution::init();
		Zanoo_Cart_Capture::init();
		Zanoo_Cart_Restore::init();
		Zanoo_Checkout_Optin::init();
		Zanoo_Chat_Button::init();
		Zanoo_Forms::init();
		if ( is_admin() ) {
			Zanoo_Admin::init();
		}

		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Activation: create the cart table and the daily cleanup.
	 *
	 * @return void
	 */
	public static function activate() {
		Zanoo_Cart_Store::install();
	}

	/**
	 * Deactivation: stop scheduled work (data stays until uninstall).
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'zanoo_daily_cleanup', array(), Zanoo_Events::GROUP );
			as_unschedule_all_actions( 'zanoo_send_cart', null, Zanoo_Events::GROUP );
			as_unschedule_all_actions( 'zanoo_send_optin', null, Zanoo_Events::GROUP );
		}
	}

	/**
	 * Shown when WooCommerce is not active.
	 *
	 * @return void
	 */
	public static function missing_woocommerce_notice() {
		// Plugins screen only: that is where WooCommerce gets installed.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Zanoo for WooCommerce needs WooCommerce. Install and activate WooCommerce to use it.', 'zanoo-for-woocommerce' ) . '</p></div>';
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy).
	 *
	 * @return void
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'We use Zanoo to send WhatsApp messages about your order and, if you agree, offers and reminders about items left in your cart.', 'zanoo-for-woocommerce' ) . '</p>'
			. '<p>' . esc_html__( 'When you enter your phone number at checkout, your name, email, phone number and cart contents may be saved and shared with Zanoo (zanoo.in) to send a reminder if you do not finish your order. Marketing messages are only sent if you tick the WhatsApp box. Reply STOP on WhatsApp at any time to stop messages.', 'zanoo-for-woocommerce' ) . '</p>'
			. '<p>' . esc_html__( 'Saved carts are deleted after 30 days. If you reach us through a contact form that asks for a phone number, the form details are shared with Zanoo so we can reply on WhatsApp.', 'zanoo-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Zanoo for WooCommerce', 'zanoo-for-woocommerce' ), wp_kses_post( $text ) );
	}

	/**
	 * Personal data eraser for saved carts.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['zanoo-carts'] = array(
			'eraser_friendly_name' => __( 'Zanoo saved carts', 'zanoo-for-woocommerce' ),
			'callback'             => static function ( $email ) {
				$removed = Zanoo_Cart_Store::erase_by_email( (string) $email );
				return array(
					'items_removed'  => $removed > 0,
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
}
