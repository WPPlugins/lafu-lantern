<?php
/**
 * Plugin Name:       LAFU Lantern – Dropshipping for AliExpress
 * Description:       Find AliExpress products, import them to WooCommerce with your own prices, keep price and stock in sync, send paid orders to AliExpress and show customers their tracking. Moves your products over from AliNext and AliDropship.
 * Version:           1.7.5
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            LAFU
 * Author URI:        https://lafu.fi
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lafu-lantern
 * Domain Path:       /languages
 * WC requires at least: 8.5
 * WC tested up to:   11.2
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

define( 'LAFU_LANTERN_VERSION', '1.7.5' );
define( 'LAFU_LANTERN_FILE', __FILE__ );
define( 'LAFU_LANTERN_DIR', __DIR__ );

require_once __DIR__ . '/includes/class-lafu-lantern-api.php';
require_once __DIR__ . '/includes/class-lafu-lantern-license.php';
require_once __DIR__ . '/includes/class-lafu-lantern-account.php';
require_once __DIR__ . '/includes/class-lafu-lantern-settings.php';
require_once __DIR__ . '/includes/class-lafu-lantern-pricing.php';
require_once __DIR__ . '/includes/class-lafu-lantern-tukes.php';
require_once __DIR__ . '/includes/class-lafu-lantern-importer.php';
require_once __DIR__ . '/includes/class-lafu-lantern-batch.php';
require_once __DIR__ . '/includes/class-lafu-lantern-sync.php';
require_once __DIR__ . '/includes/class-lafu-lantern-bulk.php';
require_once __DIR__ . '/includes/class-lafu-lantern-reprice.php';
require_once __DIR__ . '/includes/class-lafu-lantern-attributes.php';
require_once __DIR__ . '/includes/class-lafu-lantern-orders.php';
require_once __DIR__ . '/includes/class-lafu-lantern-carriers.php';
require_once __DIR__ . '/includes/class-lafu-lantern-tracking.php';
require_once __DIR__ . '/includes/class-lafu-lantern-shipment-tracking.php';
require_once __DIR__ . '/includes/class-lafu-lantern-storefront.php';
require_once __DIR__ . '/includes/migrators/interface-lafu-lantern-migrator.php';
require_once __DIR__ . '/includes/migrators/class-lafu-lantern-migrator-alinext.php';
require_once __DIR__ . '/includes/migrators/class-lafu-lantern-migrator-alidropship.php';
require_once __DIR__ . '/includes/class-lafu-lantern-migration.php';
require_once __DIR__ . '/includes/class-lafu-lantern-rest.php';
require_once __DIR__ . '/includes/class-lafu-lantern-extension.php';
require_once __DIR__ . '/includes/class-lafu-lantern-admin.php';
require_once __DIR__ . '/includes/class-lafu-lantern-product-tab.php';

register_activation_hook( __FILE__, array( 'Lafu_Lantern_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Lafu_Lantern_Sync', 'deactivate' ) );

add_action( 'before_woocommerce_init', 'lafu_lantern_declare_compatibility' );
add_action( 'plugins_loaded', 'lafu_lantern_boot', 20 );

/**
 * Tell WooCommerce the plugin works with order tables (HPOS) and the cart and checkout blocks.
 */
function lafu_lantern_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}

/**
 * Start the plugin once WooCommerce is loaded.
 */
function lafu_lantern_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	Lafu_Lantern_Account::init();
	Lafu_Lantern_Sync::init();
	Lafu_Lantern_Bulk::init();
	Lafu_Lantern_Reprice::init();
	Lafu_Lantern_Attributes::init();
	Lafu_Lantern_Orders::init();
	Lafu_Lantern_Tracking::init();
	Lafu_Lantern_Shipment_Tracking::init();
	Lafu_Lantern_Storefront::init();
	Lafu_Lantern_Rest::init();
	Lafu_Lantern_Extension::init();
	if ( is_admin() ) {
		Lafu_Lantern_Admin::init();
		Lafu_Lantern_Product_Tab::init();
	}
}
