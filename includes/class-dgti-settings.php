<?php
/**
 * Settings: defaults and typed getters for the dgti_settings option.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings access.
 */
class DGTI_Settings {

	const OPTION = 'dgti_settings';

	/**
	 * Request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values. Plain strings only: no translation calls, so this is safe before init.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'seller_name'      => '',
			'seller_abn'       => '',
			'seller_address'   => '',
			'seller_phone'     => '',
			'seller_email'     => '',
			'seller_website'   => '',
			'gst_registered'   => 'yes',
			'logo_id'          => 0,
			'price_display'    => 'inc',
			'gst_source'       => 'auto',
			'gst_free_classes' => array(),
			'shipping_taxable' => 'yes',
			'prefix'           => 'INV-',
			'an_prefix'        => 'AN-',
			'pad'              => 5,
			'triggers'         => array( 'on-hold', 'processing', 'completed' ),
			'emails'           => array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_refunded_order' ),
			'payment_details'  => '',
			'footer'           => '',
			'show_sku'         => 'yes',
			'show_email'       => 'no',
			'show_phone'       => 'no',
			'show_ship_to'     => 'yes',
			'buyer_abn_meta'   => '',
			'delete_data'      => 'no',
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Forget the request cache (after a save, and in tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Yes/no setting as a boolean.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function yes( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * A list setting, always an array of strings.
	 *
	 * @param string $key Key.
	 * @return string[]
	 */
	public static function lst( $key ) {
		$v = self::get( $key );
		if ( is_string( $v ) ) {
			$v = '' === $v ? array() : array( $v );
		}
		return array_values( array_filter( array_map( 'strval', (array) $v ), 'strlen' ) );
	}

	/**
	 * Whether the seller is registered for GST.
	 *
	 * @return bool
	 */
	public static function registered() {
		return self::yes( 'gst_registered' );
	}

	/**
	 * Effective GST source: 'woo' (WooCommerce tax lines) or 'fixed' (one eleventh of taxable prices).
	 *
	 * @return string
	 */
	public static function gst_source() {
		$s = (string) self::get( 'gst_source' );
		if ( 'woo' === $s || 'fixed' === $s ) {
			return $s;
		}
		return wc_tax_enabled() ? 'woo' : 'fixed';
	}

	/**
	 * Zero padding for the sequence part of a number, 1 to 12.
	 *
	 * @return int
	 */
	public static function pad() {
		return max( 1, min( 12, (int) self::get( 'pad' ) ) );
	}

	/**
	 * The prefix of a series with the {year} token resolved for a given time.
	 *
	 * @param string $type      invoice|adjustment.
	 * @param int    $timestamp Unix time; 0 = now.
	 * @return string
	 */
	public static function series( $type, $timestamp = 0 ) {
		$prefix = 'adjustment' === $type ? (string) self::get( 'an_prefix' ) : (string) self::get( 'prefix' );
		$prefix = preg_replace( '/[^A-Za-z0-9\-\/_.{} ]/', '', $prefix );
		$year   = wp_date( 'Y', $timestamp ? $timestamp : time() );
		return substr( str_replace( '{year}', $year, $prefix ), 0, 40 );
	}
}
