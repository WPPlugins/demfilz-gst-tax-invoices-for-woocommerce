<?php
/**
 * Plugin Name:       Demfilz GST Tax Invoices for WooCommerce
 * Plugin URI:        https://demfilz.com/gst-tax-invoices-for-woocommerce
 * Description:       Australian GST tax invoices and adjustment notes as PDFs: sequential numbers, seller and buyer ABN, GST per line, email attachments, My Account downloads and a GST register.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Demfilz
 * Author URI:        https://demfilz.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       demfilz-gst-tax-invoices-for-woocommerce
 * WC requires at least: 9.9
 * WC tested up to:   11.3
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

define( 'DGTI_VERSION', '1.0.0' );
define( 'DGTI_DB_VERSION', '2' );
define( 'DGTI_FILE', __FILE__ );
define( 'DGTI_PATH', plugin_dir_path( __FILE__ ) );
define( 'DGTI_URL', plugin_dir_url( __FILE__ ) );
define( 'DGTI_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declare compatibility with High-Performance Order Storage and the cart and checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DGTI_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', DGTI_FILE, true );
		}
	}
);

/**
 * Row under this plugin on the Plugins screen while WooCommerce is not active.
 *
 * @return void
 */
function dgti_requires_row() {
	global $wp_list_table;
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$cols = is_object( $wp_list_table ) && method_exists( $wp_list_table, 'get_column_count' ) ? (int) $wp_list_table->get_column_count() : 4;
	echo '<tr class="plugin-update-tr active"><td colspan="' . esc_attr( $cols ) . '" class="plugin-update colspanchange">';
	echo '<div class="update-message notice inline notice-error notice-alt"><p>';
	echo esc_html__( 'Demfilz GST Tax Invoices for WooCommerce requires WooCommerce to be installed and active.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	echo '</p></div></td></tr>';
}

/**
 * Create or update the documents table. Runs on activation and when the stored DB version is older.
 *
 * @return void
 */
function dgti_install() {
	require_once DGTI_PATH . 'includes/class-dgti-store.php';
	DGTI_Store::install();
}
register_activation_hook( __FILE__, 'dgti_install' );

/**
 * Remove the scheduled clean-up on deactivation. Data stays (invoices are business records).
 *
 * @return void
 */
function dgti_deactivate() {
	wp_clear_scheduled_hook( 'dgti_cleanup' );
}
register_deactivation_hook( __FILE__, 'dgti_deactivate' );

/**
 * Boot the plugin once all plugins are loaded, guarding for WooCommerce.
 *
 * @return void
 */
function dgti_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'after_plugin_row_' . DGTI_BASENAME, 'dgti_requires_row' );
		return;
	}

	require_once DGTI_PATH . 'includes/dgti-functions.php';
	require_once DGTI_PATH . 'includes/class-dgti-strings.php';
	require_once DGTI_PATH . 'includes/class-dgti-settings.php';
	require_once DGTI_PATH . 'includes/class-dgti-store.php';
	require_once DGTI_PATH . 'includes/class-dgti-document.php';
	require_once DGTI_PATH . 'includes/class-dgti-pdf.php';
	require_once DGTI_PATH . 'includes/class-dgti-issuer.php';
	require_once DGTI_PATH . 'includes/class-dgti-emails.php';
	require_once DGTI_PATH . 'includes/class-dgti-download.php';
	require_once DGTI_PATH . 'includes/class-dgti-admin.php';
	require_once DGTI_PATH . 'includes/class-dgti-register.php';
	require_once DGTI_PATH . 'includes/class-dgti-privacy.php';
	require_once DGTI_PATH . 'includes/class-dgti-plugin.php';

	DGTI_Plugin::instance();
}
add_action( 'plugins_loaded', 'dgti_boot' );
