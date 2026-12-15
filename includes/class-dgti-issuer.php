<?php
/**
 * When documents are issued: an order reaching a trigger status gets its tax invoice, and each refund
 * of an invoiced order gets an adjustment note.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issuing.
 */
class DGTI_Issuer {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status' ), 5, 4 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 5, 2 );
		add_action( 'woocommerce_refund_deleted', array( __CLASS__, 'on_refund_deleted' ), 10, 2 );
	}

	/**
	 * Statuses that never get an invoice, even when staff ask: the sale did not happen (or not yet
	 * in a form that can be invoiced).
	 *
	 * @return string[]
	 */
	public static function blocked_statuses() {
		return array( 'cancelled', 'failed', 'refunded', 'checkout-draft', 'trash' );
	}

	/**
	 * Whether staff may issue the invoice by hand at the order's current status.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_force( $order ) {
		return self::is_invoiceable( $order ) && ! in_array( $order->get_status(), self::blocked_statuses(), true );
	}

	/**
	 * Whether an order is a normal order this plugin invoices.
	 *
	 * @param mixed $order Order.
	 * @return bool
	 */
	public static function is_invoiceable( $order ) {
		// Id 0 = WooCommerce's email preview / "send test email" order, which must never take a number.
		return $order instanceof WC_Order && ! ( $order instanceof WC_Order_Refund ) && 'shop_order' === $order->get_type() && $order->get_id() > 0;
	}

	/**
	 * Whether the order's status is one that issues the invoice automatically.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function status_triggers( $order ) {
		$ok = in_array( $order->get_status(), DGTI_Settings::lst( 'triggers' ), true );
		/**
		 * Filters whether an order should be given its tax invoice now.
		 *
		 * @param bool     $ok    Whether the order's status is a trigger status.
		 * @param WC_Order $order Order.
		 */
		return (bool) apply_filters( 'dgti_should_issue', $ok, $order );
	}

	/**
	 * Status change handler.
	 *
	 * @param int      $order_id Order id.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 * @return void
	 */
	public static function on_status( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! self::is_invoiceable( $order ) ) {
			return;
		}
		if ( 'cancelled' === $to ) {
			self::cancellation( $order );
			return;
		}
		if ( self::status_triggers( $order ) ) {
			$cancel = DGTI_Store::find( 'adjustment', $order->get_id(), 0 );
			if ( $cancel && ! $order->get_meta( '_dgti_reinstated' ) ) {
				// Cancelled after its invoice, then brought back: the invoice and the cancellation note
				// cancel each other out, and an order keeps one invoice number. Say so once.
				$order->update_meta_data( '_dgti_reinstated', (string) $cancel->number );
				$order->save_meta_data();
				/* translators: %s: adjustment note number. */
				$order->add_order_note( sprintf( __( 'This order was cancelled after its tax invoice was issued, and adjustment note %s reversed that invoice. It is active again, but no new invoice is issued automatically: issue one for this sale outside the store, or create a new order.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $cancel->number ) );
				return;
			}
			self::invoice( $order );
		}
	}

	/**
	 * What is left of an order's invoice after its adjustment notes.
	 *
	 * @param object $invoice Invoice row.
	 * @return array{0:float,1:float} Amount including GST, GST.
	 */
	public static function remaining( $invoice ) {
		$inc = (float) $invoice->total_inc;
		$gst = (float) $invoice->total_tax;
		foreach ( DGTI_Store::for_order( (int) $invoice->order_id ) as $row ) {
			if ( 'adjustment' === $row->doc_type ) {
				$inc -= (float) $row->total_inc;
				$gst -= (float) $row->total_tax;
			}
		}
		return array( dgti_round( $inc ), dgti_round( $gst ) );
	}

	/**
	 * Adjustment note for an invoiced order that was cancelled: whatever refunds have not
	 * already adjusted. Keeps the register from counting GST on a sale that did not go ahead.
	 *
	 * @param WC_Order $order Order.
	 * @return object|null
	 */
	public static function cancellation( $order ) {
		$invoice = DGTI_Store::find( 'invoice', $order->get_id() );
		if ( ! $invoice || DGTI_Store::find( 'adjustment', $order->get_id(), 0 ) ) {
			return null;
		}
		list( $inc, $gst ) = self::remaining( $invoice );
		if ( $inc <= 0 ) {
			return null;
		}
		try {
			$doc = DGTI_Document::cancellation( $order, $invoice, $inc, max( 0, $gst ) );
		} catch ( \Throwable $e ) {
			dgti_log( sprintf( 'Cancellation note for order %d not issued: %s', $order->get_id(), $e->getMessage() ) );
			return null;
		}
		$row = DGTI_Store::insert( 'adjustment', $order->get_id(), 0, $doc );
		if ( $row ) {
			/* translators: 1: adjustment note number, 2: invoice number. */
			$order->add_order_note( sprintf( __( 'Order cancelled: adjustment note %1$s issued against tax invoice %2$s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number, $invoice->number ) );
		}
		return $row;
	}

	/**
	 * A refund was deleted after its adjustment note was issued. Notes are never withdrawn, so say so.
	 *
	 * @param int $refund_id Refund id.
	 * @param int $order_id  Order id.
	 * @return void
	 */
	public static function on_refund_deleted( $refund_id, $order_id ) {
		$row   = DGTI_Store::find( 'adjustment', (int) $order_id, (int) $refund_id );
		$order = wc_get_order( $order_id );
		if ( $row && $order instanceof WC_Order ) {
			/* translators: %s: adjustment note number. */
			$order->add_order_note( sprintf( __( 'A refund was deleted, but its adjustment note %s stays issued. If the refund did not happen, issue a new tax invoice for the difference outside this store.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number ) );
		}
	}

	/**
	 * The order's invoice, issued now when the order qualifies (or when forced by staff).
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $force Issue even when the status is not a trigger status.
	 * @return object|null Document row.
	 */
	public static function invoice( $order, $force = false ) {
		if ( ! self::is_invoiceable( $order ) ) {
			return null;
		}
		$row = DGTI_Store::find( 'invoice', $order->get_id() );
		if ( $row ) {
			return $row;
		}
		if ( $force ? ! self::can_force( $order ) : ! self::status_triggers( $order ) ) {
			return null;
		}
		try {
			$doc = DGTI_Document::invoice( $order );
		} catch ( \Throwable $e ) {
			dgti_log( sprintf( 'Invoice for order %d not issued: %s', $order->get_id(), $e->getMessage() ) );
			return null;
		}
		$row = DGTI_Store::insert( 'invoice', $order->get_id(), 0, $doc );
		if ( $row && (int) $row->order_id === (int) $order->get_id() && ! $order->get_meta( '_dgti_invoice' ) ) {
			$order->update_meta_data( '_dgti_invoice', (string) $row->number );
			$order->save_meta_data();
			/* translators: %s: invoice number. */
			$order->add_order_note( sprintf( __( 'Tax invoice %s issued.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number ) );
			/**
			 * Fires after a tax invoice is issued.
			 *
			 * @param object   $row   Document row.
			 * @param WC_Order $order Order.
			 */
			do_action( 'dgti_invoice_issued', $row, $order );

			// Refunds recorded before the invoice (an invoice issued late, or by hand for an older
			// order) get their adjustment notes now, so the register does not overstate GST.
			foreach ( array_reverse( $order->get_refunds() ) as $refund ) {
				self::adjustment( $order, $refund );
			}
		}
		return $row;
	}

	/**
	 * Refund handler.
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 * @return void
	 */
	public static function on_refund( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( self::is_invoiceable( $order ) && $refund instanceof WC_Order_Refund ) {
			self::adjustment( $order, $refund );
		}
	}

	/**
	 * The adjustment note of a refund; issued when the order already has a tax invoice.
	 *
	 * @param WC_Order        $order  Order.
	 * @param WC_Order_Refund $refund Refund.
	 * @return object|null
	 */
	public static function adjustment( $order, $refund ) {
		$row = DGTI_Store::find( 'adjustment', $order->get_id(), $refund->get_id() );
		if ( $row ) {
			return $row;
		}
		$invoice = DGTI_Store::find( 'invoice', $order->get_id() );
		if ( ! $invoice || (float) $refund->get_amount() <= 0 ) {
			return null;
		}
		list( $left ) = self::remaining( $invoice );
		if ( $left <= 0 ) {
			// Already fully adjusted (for example by the cancellation note): a second note would
			// take the GST below zero.
			/* translators: %s: invoice number. */
			$order->add_order_note( sprintf( __( 'No adjustment note for this refund: tax invoice %s is already fully adjusted.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $invoice->number ) );
			return null;
		}
		try {
			$doc = DGTI_Document::adjustment( $order, $refund, $invoice );
		} catch ( \Throwable $e ) {
			dgti_log( sprintf( 'Adjustment note for refund %d not issued: %s', $refund->get_id(), $e->getMessage() ) );
			return null;
		}
		$row = DGTI_Store::insert( 'adjustment', $order->get_id(), $refund->get_id(), $doc );
		if ( $row ) {
			/* translators: 1: adjustment note number, 2: invoice number. */
			$order->add_order_note( sprintf( __( 'Adjustment note %1$s issued against tax invoice %2$s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number, $invoice->number ) );
			/**
			 * Fires after an adjustment note is issued.
			 *
			 * @param object          $row    Document row.
			 * @param WC_Order        $order  Order.
			 * @param WC_Order_Refund $refund Refund.
			 */
			do_action( 'dgti_adjustment_issued', $row, $order, $refund );
		}
		return $row;
	}
}
