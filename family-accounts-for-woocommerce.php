<?php
/**
 * Plugin Name:          Family Accounts for WooCommerce
 * Plugin URI:           https://github.com/Hamad-mirza/
 * Description:          Parents register their children, manage them on one page, and choose which child each order is for at checkout. Replaces WC Child Subscription Manager and WC Child Order Assignment.
 * Version:              2.4.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Muhammad Hamad
 * Author URI:           https://mrhammad.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          family-accounts-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 8.9
 * WC tested up to:      11.4
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'FAWC_VERSION' ) ) {
	return; // A second copy of the plugin is active.
}

define( 'FAWC_VERSION', '2.4.0' );
define( 'FAWC_MIN_WC', '8.9' );
define( 'FAWC_FILE', __FILE__ );
define( 'FAWC_PATH', plugin_dir_path( __FILE__ ) );
define( 'FAWC_URL', plugin_dir_url( __FILE__ ) );

require_once FAWC_PATH . 'includes/class-fawc-children.php';
require_once FAWC_PATH . 'includes/class-fawc-products.php';
require_once FAWC_PATH . 'includes/class-fawc-page.php';
require_once FAWC_PATH . 'includes/class-fawc-account.php';
require_once FAWC_PATH . 'includes/class-fawc-quick-add.php';
require_once FAWC_PATH . 'includes/class-fawc-orders.php';
require_once FAWC_PATH . 'includes/class-fawc-checkout.php';
require_once FAWC_PATH . 'includes/class-fawc-migration.php';
require_once FAWC_PATH . 'includes/class-fawc-admin.php';

// Works with High-Performance Order Storage and with the block-based cart and checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FAWC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FAWC_FILE, true );
		}
	}
);

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'family-accounts-for-woocommerce', false, dirname( plugin_basename( FAWC_FILE ) ) . '/languages' );
	},
	0
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'fawc_missing_wc_notice' );
			return;
		}

		FAWC_Children::init();
		FAWC_Page::init();
		FAWC_Account::init();
		FAWC_Quick_Add::init();
		FAWC_Orders::init();
		FAWC_Checkout::init();
		FAWC_Migration::init();

		if ( is_admin() ) {
			FAWC_Admin::init();
		}
	}
);

/**
 * Tell admins that WooCommerce is missing.
 */
function fawc_missing_wc_notice() {
	if ( current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Family Accounts for WooCommerce needs WooCommerce to be installed and active. It is switched off until then; no data has been changed.', 'family-accounts-for-woocommerce' ) . '</p></div>';
	}
}

register_activation_hook( __FILE__, array( 'FAWC_Migration', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FAWC_Migration', 'deactivate' ) );
