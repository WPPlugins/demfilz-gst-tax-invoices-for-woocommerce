<?php
/**
 * Plugin wiring.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class DGTI_Plugin {

	/**
	 * Instance.
	 *
	 * @var DGTI_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return DGTI_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		DGTI_Issuer::init();
		DGTI_Emails::init();
		DGTI_Download::init();
		DGTI_Privacy::init();
		if ( is_admin() ) {
			DGTI_Admin::init();
			DGTI_Register::init();
		}
		add_action( 'init', array( $this, 'on_init' ) );
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'settings_page' ) );
		add_filter( 'plugin_action_links_' . DGTI_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Table upgrades and the daily clean-up (scheduled on init, never earlier).
	 *
	 * @return void
	 */
	public function on_init() {
		DGTI_Store::maybe_install();
		if ( ! wp_next_scheduled( 'dgti_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dgti_cleanup' );
		}
	}

	/**
	 * Add the settings tab.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public function settings_page( $pages ) {
		require_once DGTI_PATH . 'includes/class-dgti-settings-page.php';
		$pages[] = new DGTI_Settings_Page();
		return $pages;
	}

	/**
	 * Settings and register links on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=dgti' ) ), esc_html__( 'Settings', 'demfilz-gst-tax-invoices-for-woocommerce' ) ),
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=dgti-register' ) ), esc_html__( 'Register', 'demfilz-gst-tax-invoices-for-woocommerce' ) )
		);
		return $links;
	}
}
