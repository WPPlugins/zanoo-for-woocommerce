<?php
/**
 * Plugin Name:          Zanoo for WooCommerce
 * Plugin URI:           https://zanoo.in/docs/connect-woocommerce
 * Description:          WhatsApp order updates, abandoned cart recovery and COD confirmation for WooCommerce, powered by Zanoo. Adds a WhatsApp opt-in at checkout, a chat button and form capture.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 * Author:               Zanoo
 * Author URI:           https://zanoo.in
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          zanoo-for-woocommerce
 *
 * @package ZanooForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'ZANOO_WC_VERSION', '1.0.0' );
define( 'ZANOO_WC_FILE', __FILE__ );
define( 'ZANOO_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZANOO_WC_URL', plugin_dir_url( __FILE__ ) );

// Overridable in wp-config.php for staging (never needed in production).
if ( ! defined( 'ZANOO_API_BASE' ) ) {
	define( 'ZANOO_API_BASE', 'https://api.zanoo.in' );
}
if ( ! defined( 'ZANOO_APP_URL' ) ) {
	define( 'ZANOO_APP_URL', 'https://app.zanoo.in' );
}

require_once ZANOO_WC_DIR . 'includes/class-zanoo-util.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-settings.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-connection.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-api-client.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-cart-store.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-events.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-rest.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-attribution.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-cart-capture.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-cart-restore.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-checkout-optin.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-chat-button.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-forms.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-admin.php';
require_once ZANOO_WC_DIR . 'includes/class-zanoo-plugin.php';

// HPOS (custom order tables) and the block-based cart and checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ZANOO_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ZANOO_WC_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Zanoo_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Zanoo_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Zanoo_Plugin', 'boot' ) );
