<?php
/**
 * Personal data export and erasure. Issued tax documents are business records the store must keep,
 * so the eraser leaves them in place and says why.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy tools.
 */
class DGTI_Privacy {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Demfilz GST Tax Invoices for WooCommerce', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				wp_kses_post( wpautop( __( 'When you buy from us we issue a tax invoice that records your name, company, billing address, ABN (if you gave one) and what you bought. We keep these documents for as long as tax law requires us to keep business records, even if you ask us to delete your account.', 'demfilz-gst-tax-invoices-for-woocommerce' ) ) )
			);
		}
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters['dgti'] = array(
			'exporter_friendly_name' => __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers['dgti'] = array(
			'eraser_friendly_name' => __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Documents of an email address.
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	private static function rows( $email ) {
		$user = get_user_by( 'email', $email );
		return DGTI_Store::for_customer( $user ? (int) $user->ID : 0, (string) $email );
	}

	/**
	 * Export.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$data = array();
		foreach ( self::rows( $email ) as $row ) {
			$data[] = array(
				'group_id'    => 'dgti-documents',
				'group_label' => __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'item_id'     => 'dgti-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Number', 'demfilz-gst-tax-invoices-for-woocommerce' ),
						'value' => $row->number,
					),
					array(
						'name'  => __( 'Order', 'demfilz-gst-tax-invoices-for-woocommerce' ),
						'value' => $row->order_id,
					),
					array(
						'name'  => __( 'Customer', 'demfilz-gst-tax-invoices-for-woocommerce' ),
						'value' => $row->buyer,
					),
					array(
						'name'  => __( 'ABN', 'demfilz-gst-tax-invoices-for-woocommerce' ),
						'value' => $row->buyer_abn,
					),
					array(
						'name'  => __( 'Total', 'demfilz-gst-tax-invoices-for-woocommerce' ),
						'value' => dgti_money( (float) $row->total_inc ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase: documents are retained.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$n = count( self::rows( $email ) );
		return array(
			'items_removed'  => false,
			'items_retained' => $n > 0,
			'messages'       => $n > 0 ? array(
				/* translators: %d: number of documents. */
				sprintf( _n( '%d tax document was kept: tax invoices and adjustment notes are business records the store must keep.', '%d tax documents were kept: tax invoices and adjustment notes are business records the store must keep.', $n, 'demfilz-gst-tax-invoices-for-woocommerce' ), $n ),
			) : array(),
			'done'           => true,
		);
	}
}
