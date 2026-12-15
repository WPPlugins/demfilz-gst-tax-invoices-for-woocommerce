<?php
/**
 * Every label that carries tax meaning on the documents, kept in one place so it can be checked
 * against the Australian Taxation Office's guidance in a single read.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Document wording.
 */
class DGTI_Strings {

	/**
	 * Heading of an invoice.
	 *
	 * @param bool $registered Whether the seller is registered for GST.
	 * @return string
	 */
	public static function invoice_heading( $registered ) {
		return $registered
			? __( 'Tax invoice', 'demfilz-gst-tax-invoices-for-woocommerce' )
			: __( 'Invoice', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Heading of a refund document.
	 *
	 * @param bool $registered Whether the seller is registered for GST.
	 * @return string
	 */
	public static function adjustment_heading( $registered ) {
		return $registered
			? __( 'Adjustment note', 'demfilz-gst-tax-invoices-for-woocommerce' )
			: __( 'Credit note', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Statement printed when every line is taxable.
	 *
	 * @return string
	 */
	public static function all_taxable() {
		return __( 'Total price includes GST.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Statement on an adjustment note when every line is taxable.
	 *
	 * @return string
	 */
	public static function refund_all_taxable() {
		return __( 'The refund includes GST.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Statement on a cancellation adjustment note when every line is taxable (nothing may have been refunded).
	 *
	 * @return string
	 */
	public static function reduction_all_taxable() {
		return __( 'The price reduction includes GST.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * The effect of an adjustment note (GSTR 2013/2 paragraph 33). Every note this plugin issues reduces the price.
	 *
	 * @param bool $registered Seller registered for GST.
	 * @return string
	 */
	public static function effect( $registered ) {
		if ( $registered ) {
			return __( 'It reduces the price and the GST payable on that invoice by the amounts shown.', 'demfilz-gst-tax-invoices-for-woocommerce' );
		}
		return __( 'It reduces the price on that invoice by the amount shown.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Footnote marking GST-free lines.
	 *
	 * @return string
	 */
	public static function gst_free_note() {
		return __( '* GST-free item. No GST is included in its price.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Statement for a seller who is not registered for GST.
	 *
	 * @return string
	 */
	public static function no_gst() {
		return __( 'No GST has been charged. The supplier is not registered for GST.', 'demfilz-gst-tax-invoices-for-woocommerce' );
	}

	/**
	 * Statement on an adjustment note.
	 *
	 * @param string $invoice    Number of the invoice it adjusts.
	 * @param bool   $registered Seller registered for GST (an unregistered seller's invoice is not a tax invoice).
	 * @return string
	 */
	public static function adjusts( $invoice, $registered = true ) {
		if ( $registered ) {
			/* translators: %s: invoice number. */
			return sprintf( __( 'This note adjusts tax invoice %s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $invoice );
		}
		/* translators: %s: invoice number. */
		return sprintf( __( 'This note adjusts invoice %s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $invoice );
	}

	/**
	 * Column and total labels.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'abn'          => __( 'ABN', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'number'       => __( 'Number', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'date'         => __( 'Date of issue', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'order'        => __( 'Order', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'order_date'   => __( 'Order date', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'po'           => __( 'Purchase order', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'due'          => __( 'Due date', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'bill_to'      => __( 'Bill to', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'ship_to'      => __( 'Ship to', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'description'  => __( 'Description', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'qty'          => __( 'Qty', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'unit_inc'     => __( 'Unit price inc GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'unit_ex'      => __( 'Unit price ex GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'unit'         => __( 'Unit price', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'gst'          => __( 'GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'amount_inc'   => __( 'Amount inc GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'amount'       => __( 'Amount', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'total_ex'     => __( 'Total excluding GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'total_gst'    => __( 'GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'total_inc'    => __( 'Total including GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'total'        => __( 'Total', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'paid'         => __( 'Amount paid', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'balance'      => __( 'Balance due', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'payment'      => __( 'Payment method', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'how_to_pay'   => __( 'How to pay', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'paid_stamp'   => __( 'PAID', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'reason'       => __( 'Reason', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'refund_ex'    => __( 'Refund excluding GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'refund_gst'   => __( 'GST adjustment', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'refund_inc'   => __( 'Total refund including GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'refund_total' => __( 'Total refund', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'reduce_ex'    => __( 'Reduction excluding GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'reduce_inc'   => __( 'Total reduction including GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'reduce_total' => __( 'Total reduction', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'shipping'     => __( 'Shipping', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'discount'     => __( 'Discount', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'sku'          => __( 'SKU', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'page'         => __( 'Page', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'of'           => __( 'of', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'phone'        => __( 'Phone', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			'email'        => __( 'Email', 'demfilz-gst-tax-invoices-for-woocommerce' ),
		);
	}

	/**
	 * One label.
	 *
	 * @param string $key Key from labels().
	 * @return string
	 */
	public static function label( $key ) {
		$all = self::labels();
		return isset( $all[ $key ] ) ? $all[ $key ] : $key;
	}
}
