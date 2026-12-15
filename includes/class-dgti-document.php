<?php
/**
 * Builds the frozen content of a tax invoice or adjustment note from an order or a refund.
 *
 * Every amount is rounded to the store's decimals per line, and the lines are reconciled to the
 * order's own totals so the printed rows always add up to what the customer was charged.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Snapshot builder.
 */
class DGTI_Document {

	const VERSION = 1;

	/**
	 * Largest rounding difference reconciled into a line, in currency units.
	 */
	const TOLERANCE = 0.1;

	/**
	 * Seller block from the current settings.
	 *
	 * @return array
	 */
	public static function seller() {
		$name = trim( (string) DGTI_Settings::get( 'seller_name' ) );
		return array(
			'name'            => '' !== $name ? $name : dgti_plain( get_bloginfo( 'name' ) ),
			'abn'             => dgti_abn_format( (string) DGTI_Settings::get( 'seller_abn' ) ),
			'address'         => trim( (string) DGTI_Settings::get( 'seller_address' ) ),
			'phone'           => trim( (string) DGTI_Settings::get( 'seller_phone' ) ),
			'email'           => trim( (string) DGTI_Settings::get( 'seller_email' ) ),
			'website'         => trim( (string) DGTI_Settings::get( 'seller_website' ) ),
			'registered'      => DGTI_Settings::registered(),
			'logo_id'         => (int) DGTI_Settings::get( 'logo_id' ),
			'payment_details' => trim( (string) DGTI_Settings::get( 'payment_details' ) ),
			'footer'          => trim( (string) DGTI_Settings::get( 'footer' ) ),
		);
	}

	/**
	 * The buyer's ABN for an order: Demfilz ABN Validation, then a custom meta key, then the filter.
	 *
	 * @param WC_Order $order Order.
	 * @return string Formatted ABN or ''.
	 */
	public static function buyer_abn( $order ) {
		$abn = (string) $order->get_meta( '_billing_abn' );
		$key = trim( (string) DGTI_Settings::get( 'buyer_abn_meta' ) );
		if ( '' === $abn && '' !== $key ) {
			$abn = (string) $order->get_meta( $key );
		}
		/**
		 * Filters the buyer ABN printed on an order's tax invoice.
		 *
		 * @param string   $abn   ABN as stored (any format), or ''.
		 * @param WC_Order $order Order.
		 */
		$abn = (string) apply_filters( 'dgti_buyer_abn', $abn, $order );
		return '' === trim( $abn ) ? '' : dgti_abn_format( $abn );
	}

	/**
	 * Address lines from WooCommerce's formatted address (HTML with <br/>).
	 *
	 * @param string $html Formatted address.
	 * @return string[]
	 */
	private static function address_lines( $html ) {
		$text  = preg_replace( '#<br\s*/?>#i', "\n", (string) $html );
		$lines = array_map( 'trim', explode( "\n", dgti_plain( $text ) ) );
		return array_values( array_filter( $lines, 'strlen' ) );
	}

	/**
	 * Buyer and delivery blocks.
	 *
	 * @param WC_Order $order Order.
	 * @return array{0:array,1:array}
	 */
	private static function parties( $order ) {
		$name    = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$company = trim( $order->get_billing_company() );
		$buyer   = array(
			'customer_id' => (int) $order->get_customer_id(),
			'name'        => $name,
			'company'     => $company,
			'display'     => '' !== $company ? $company : $name,
			'abn'         => self::buyer_abn( $order ),
			'lines'       => self::address_lines( $order->get_formatted_billing_address() ),
			'email'       => (string) $order->get_billing_email(),
			'phone'       => (string) $order->get_billing_phone(),
		);
		$ship    = array();
		if ( $order->has_shipping_address() ) {
			$lines = self::address_lines( $order->get_formatted_shipping_address() );
			if ( $lines && $lines !== $buyer['lines'] ) {
				$ship = $lines;
			}
		}
		return array( $buyer, $ship );
	}

	/**
	 * Order facts printed in the header.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private static function order_facts( $order ) {
		$created = $order->get_date_created();
		$due     = (string) $order->get_meta( '_dtaw_due' );
		return array(
			'id'      => (int) $order->get_id(),
			'number'  => (string) $order->get_order_number(),
			'date'    => $created ? $created->date_i18n( 'Y-m-d' ) : '',
			'po'      => (string) $order->get_meta( '_dtaw_po' ),
			'due'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ? $due : '',
			'payment' => dgti_plain( $order->get_payment_method_title() ),
		);
	}

	/**
	 * Gift card and store credit payments recorded by Demfilz Gift Cards, plus the filter.
	 *
	 * These are payments, not price reductions: they do not change the GST of the sale.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int,array{label:string,amount:float}>
	 */
	public static function payments( $order ) {
		$out     = array();
		$applied = $order->get_meta( '_dgcw_applied' );
		if ( is_array( $applied ) ) {
			$gift   = 0.0;
			$credit = 0.0;
			foreach ( $applied as $entry ) {
				// Every entry not given back ("returned" is a 0/1 flag): taken ones, and pending ones that
				// already come off the order total until the card is debited. Matches Gift Cards' own
				// gross_total() = total + order_sum() + pending_sum().
				if ( ! is_array( $entry ) || ! empty( $entry['returned'] ) ) {
					continue;
				}
				$taken = (float) ( $entry['amount'] ?? 0 );
				if ( $taken <= 0 ) {
					continue;
				}
				if ( isset( $entry['type'] ) && 'credit' === $entry['type'] ) {
					$credit += $taken;
				} else {
					$gift += $taken;
				}
			}
			if ( $gift > 0 ) {
				$out[] = array(
					'label'  => __( 'Paid by gift card', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'amount' => dgti_round( $gift ),
				);
			}
			if ( $credit > 0 ) {
				$out[] = array(
					'label'  => __( 'Paid by store credit', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'amount' => dgti_round( $credit ),
				);
			}
		}
		/**
		 * Filters payments that were taken off the order total without being a discount
		 * (gift cards, store credit, deposits). Each entry: array( 'label' => string, 'amount' => float ).
		 *
		 * @param array    $out   Payments.
		 * @param WC_Order $order Order.
		 */
		$out = apply_filters( 'dgti_order_payments', $out, $order );
		$res = array();
		foreach ( (array) $out as $p ) {
			if ( is_array( $p ) && isset( $p['label'], $p['amount'] ) && (float) $p['amount'] > 0 ) {
				$res[] = array(
					'label'  => dgti_plain( $p['label'] ),
					'amount' => dgti_round( $p['amount'] ),
				);
			}
		}
		return $res;
	}

	/**
	 * Whether a product item is taxable in "one eleventh" mode.
	 *
	 * @param WC_Order_Item $item Item.
	 * @return bool
	 */
	private static function fixed_taxable( $item ) {
		$free_classes = DGTI_Settings::lst( 'gst_free_classes' );
		if ( $item instanceof WC_Order_Item_Shipping ) {
			return DGTI_Settings::yes( 'shipping_taxable' );
		}
		if ( $item instanceof WC_Order_Item_Fee ) {
			$class = (string) $item->get_tax_class();
			// The classic checkout stores a non-taxable cart fee as tax class "0" and leaves the status at "taxable".
			if ( 'taxable' !== $item->get_tax_status() || '0' === $class ) {
				return false;
			}
			return ! in_array( '' === $class ? 'standard' : $class, $free_classes, true );
		}
		if ( $item instanceof WC_Order_Item_Product ) {
			$product = $item->get_product();
			if ( $product && 'none' === $product->get_tax_status() ) {
				return false;
			}
			$class = (string) $item->get_tax_class();
			return ! in_array( '' === $class ? 'standard' : $class, $free_classes, true );
		}
		return true;
	}

	/**
	 * Description of an item, with its options (variation attributes, add-ons) on extra lines.
	 *
	 * @param WC_Order_Item $item Item.
	 * @return array{0:string,1:string[],2:string} Name, detail lines, SKU.
	 */
	private static function describe( $item ) {
		$name    = dgti_plain( $item->get_name() );
		$details = array();
		$sku     = '';
		if ( $item instanceof WC_Order_Item_Product ) {
			foreach ( $item->get_all_formatted_meta_data( '_' ) as $meta ) {
				$k = dgti_plain( $meta->display_key );
				$v = dgti_plain( $meta->display_value );
				if ( '' !== $k && '' !== $v ) {
					$details[] = $k . ': ' . $v;
				}
			}
			$product = $item->get_product();
			if ( $product && DGTI_Settings::yes( 'show_sku' ) ) {
				$sku = (string) $product->get_sku();
			}
		} elseif ( $item instanceof WC_Order_Item_Shipping ) {
			/* translators: %s: shipping method name. */
			$name = sprintf( __( 'Shipping: %s', 'demfilz-gst-tax-invoices-for-woocommerce' ), $name );
		}
		return array( $name, $details, $sku );
	}

	/**
	 * Lines of an order or refund.
	 *
	 * @param WC_Abstract_Order $source Order or refund.
	 * @param int               $sign   1 for an order, -1 for a refund (refund items are negative).
	 * @return array[]
	 */
	private static function lines( $source, $sign ) {
		$mode       = DGTI_Settings::gst_source();
		$registered = DGTI_Settings::registered();
		$lines      = array();
		foreach ( $source->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$qty  = $item instanceof WC_Order_Item_Product ? (float) $item->get_quantity() * $sign : 1.0;
			$ex   = (float) $item->get_total() * $sign;
			$tax  = (float) $item->get_total_tax() * $sign;
			$disc = 0.0;
			if ( $item instanceof WC_Order_Item_Product ) {
				$sub_inc = ( (float) $item->get_subtotal() + (float) $item->get_subtotal_tax() ) * $sign;
				$disc    = dgti_round( $sub_inc - ( $ex + $tax ) );
			}
			if ( ! $registered ) {
				$inc  = dgti_round( $ex + $tax );
				$gst  = 0.0;
				$net  = $inc;
				$free = false;
			} elseif ( 'fixed' === $mode ) {
				$inc  = dgti_round( $ex + $tax );
				$free = ! self::fixed_taxable( $item );
				$gst  = $free ? 0.0 : dgti_round( $inc / 11 );
				$net  = dgti_round( $inc - $gst );
			} else {
				$gst  = dgti_round( $tax );
				$net  = dgti_round( $ex );
				$inc  = dgti_round( $net + $gst );
				$free = 0.0 === $gst && 0.0 !== $net;
			}
			list( $name, $details, $sku ) = self::describe( $item );
			if ( $disc > 0 ) {
				/* translators: %s: discount amount including GST. */
				$details[] = sprintf( __( 'Discount of %s included', 'demfilz-gst-tax-invoices-for-woocommerce' ), dgti_money( $disc, $source->get_currency() ) );
			}
			$lines[] = array(
				'kind'    => $item->get_type(),
				'name'    => $name,
				'details' => $details,
				'sku'     => $sku,
				'qty'     => $qty,
				'ex'      => $net,
				'gst'     => $gst,
				'inc'     => $inc,
				'free'    => $free,
			);
		}
		return $lines;
	}

	/**
	 * Index of the line with the largest absolute value of a field.
	 *
	 * @param array[] $lines Lines.
	 * @param string  $field Field.
	 * @return int -1 when there is no line.
	 */
	private static function largest( array $lines, $field ) {
		$best = -1;
		$max  = -1.0;
		foreach ( $lines as $i => $l ) {
			if ( 'gst' === $field && ! empty( $l['free'] ) ) {
				continue;
			}
			if ( abs( (float) $l[ $field ] ) > $max ) {
				$max  = abs( (float) $l[ $field ] );
				$best = $i;
			}
		}
		return $best;
	}

	/**
	 * Absorb small rounding differences so the lines add up to the target totals exactly.
	 *
	 * @param array[]    $lines      Lines (by reference).
	 * @param float      $target_inc Total including GST the lines must reach.
	 * @param float|null $target_gst GST the lines must reach; null = no GST target.
	 * @return float Difference left over (0 when the lines now match the target exactly).
	 */
	private static function reconcile( array &$lines, $target_inc, $target_gst ) {
		if ( ! $lines ) {
			return dgti_round( $target_inc );
		}
		if ( null !== $target_gst ) {
			$diff = dgti_round( $target_gst - array_sum( array_column( $lines, 'gst' ) ) );
			$i    = self::largest( $lines, 'gst' );
			if ( 0.0 !== $diff && $i >= 0 && abs( $diff ) <= self::TOLERANCE ) {
				$lines[ $i ]['gst'] = dgti_round( $lines[ $i ]['gst'] + $diff );
				$lines[ $i ]['ex']  = dgti_round( $lines[ $i ]['inc'] - $lines[ $i ]['gst'] );
			}
		}
		$diff = dgti_round( $target_inc - array_sum( array_column( $lines, 'inc' ) ) );
		$i    = self::largest( $lines, 'inc' );
		if ( 0.0 !== $diff && $i >= 0 && abs( $diff ) <= self::TOLERANCE ) {
			$lines[ $i ]['inc'] = dgti_round( $lines[ $i ]['inc'] + $diff );
			$lines[ $i ]['ex']  = dgti_round( $lines[ $i ]['inc'] - $lines[ $i ]['gst'] );
		}
		return dgti_round( $target_inc - array_sum( array_column( $lines, 'inc' ) ) );
	}

	/**
	 * Log a difference reconciliation could not absorb (an item type this plugin does not read,
	 * an order edited without recalculating its totals).
	 *
	 * @param float  $left  Difference left.
	 * @param string $label Document description for the log.
	 * @return float The difference, for the snapshot.
	 */
	private static function note_unreconciled( $left, $label ) {
		if ( 0.0 !== $left ) {
			dgti_log( sprintf( '%s: printed lines differ from the amount charged by %s.', $label, dgti_money( $left ) ), 'warning' );
		}
		return $left;
	}

	/**
	 * Totals of the lines.
	 *
	 * @param array[] $lines Lines.
	 * @return array{ex:float,gst:float,inc:float}
	 */
	private static function totals( array $lines ) {
		return array(
			'ex'  => dgti_round( array_sum( array_column( $lines, 'ex' ) ) ),
			'gst' => dgti_round( array_sum( array_column( $lines, 'gst' ) ) ),
			'inc' => dgti_round( array_sum( array_column( $lines, 'inc' ) ) ),
		);
	}

	/**
	 * Flags about GST across the lines.
	 *
	 * @param array[] $lines      Lines.
	 * @param bool    $registered Seller registered.
	 * @return array{all_taxable:bool,has_free:bool}
	 */
	private static function flags( array $lines, $registered ) {
		$has_free = false;
		$taxable  = 0;
		foreach ( $lines as $l ) {
			if ( ! empty( $l['free'] ) ) {
				$has_free = true;
			} elseif ( 0.0 !== (float) $l['inc'] ) {
				++$taxable;
			}
		}
		return array(
			'all_taxable' => $registered && ! $has_free && $taxable > 0,
			'has_free'    => $registered && $has_free,
		);
	}

	/**
	 * Snapshot of an order's tax invoice.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function invoice( $order ) {
		$registered           = DGTI_Settings::registered();
		$lines                = self::lines( $order, 1 );
		$payments             = self::payments( $order );
		$target_inc           = dgti_round( (float) $order->get_total() + array_sum( array_column( $payments, 'amount' ) ) );
		$target_gst           = ( $registered && 'woo' === DGTI_Settings::gst_source() ) ? dgti_round( (float) $order->get_total_tax() ) : null;
		$left                 = self::note_unreconciled( self::reconcile( $lines, $target_inc, $target_gst ), 'Invoice for order ' . $order->get_id() );
		list( $buyer, $ship ) = self::parties( $order );
		return array_merge(
			array(
				'v'             => self::VERSION,
				'kind'          => 'invoice',
				'unreconciled'  => $left,
				'currency'      => $order->get_currency(),
				'registered'    => $registered,
				'price_display' => 'ex' === DGTI_Settings::get( 'price_display' ) ? 'ex' : 'inc',
				'gst_source'    => DGTI_Settings::gst_source(),
				'seller'        => self::seller(),
				'buyer'         => $buyer,
				'ship'          => $ship,
				'order'         => self::order_facts( $order ),
				'lines'         => $lines,
				'totals'        => self::totals( $lines ),
				'payments'      => $payments,
				'show_email'    => DGTI_Settings::yes( 'show_email' ),
				'show_phone'    => DGTI_Settings::yes( 'show_phone' ),
				'show_ship'     => DGTI_Settings::yes( 'show_ship_to' ),
			),
			self::flags( $lines, $registered )
		);
	}

	/**
	 * Snapshot of a refund's adjustment note. Amounts are positive: the decrease in price.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WC_Order_Refund $refund  Refund.
	 * @param object          $invoice The order's invoice row.
	 * @return array
	 */
	public static function adjustment( $order, $refund, $invoice ) {
		$registered = DGTI_Settings::registered();
		$lines      = self::lines( $refund, -1 );
		$amount     = dgti_round( (float) $refund->get_amount() );
		$inv        = DGTI_Store::data( $invoice );
		$inv_inc    = isset( $inv['totals']['inc'] ) ? (float) $inv['totals']['inc'] : 0.0;
		$inv_gst    = isset( $inv['totals']['gst'] ) ? (float) $inv['totals']['gst'] : 0.0;
		$listed     = dgti_round( array_sum( array_column( $lines, 'inc' ) ) );

		if ( ! $lines || abs( $amount - $listed ) > self::TOLERANCE ) {
			// An amount-only refund (or one only partly itemised): the rest is one line whose GST
			// follows the invoice's share of GST.
			$rest = dgti_round( $amount - $listed );
			$gst  = ( $registered && $inv_inc > 0 ) ? dgti_round( $rest * $inv_gst / $inv_inc ) : 0.0;
			$free = $registered && 0.0 === $gst && $inv_gst <= 0;

			$lines[] = array(
				'kind'    => 'refund',
				'name'    => __( 'Refund', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'details' => array(),
				'sku'     => '',
				'qty'     => 1.0,
				'ex'      => dgti_round( $rest - $gst ),
				'gst'     => $gst,
				'inc'     => $rest,
				'free'    => $free,
			);
		}
		$left = self::note_unreconciled( self::reconcile( $lines, $amount, null ), 'Adjustment note for refund ' . $refund->get_id() );
		return self::note_snapshot( $order, $invoice, $lines, dgti_plain( $refund->get_reason() ), $left );
	}

	/**
	 * Snapshot of the adjustment note for a cancelled (or failed) order that had a tax invoice:
	 * the whole amount not already adjusted by refunds, with GST in the invoice's proportion.
	 *
	 * @param WC_Order $order    Order.
	 * @param object   $invoice  The order's invoice row.
	 * @param float    $rest_inc Amount still to adjust, including GST.
	 * @param float    $rest_gst GST still to adjust.
	 * @return array
	 */
	public static function cancellation( $order, $invoice, $rest_inc, $rest_gst ) {
		$registered = DGTI_Settings::registered();
		$rest_gst   = $registered ? dgti_round( $rest_gst ) : 0.0;
		$lines      = array(
			array(
				'kind'    => 'cancel',
				'name'    => __( 'Order cancelled: the sale did not go ahead', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'details' => array(),
				'sku'     => '',
				'qty'     => 1.0,
				'ex'      => dgti_round( $rest_inc - $rest_gst ),
				'gst'     => $rest_gst,
				'inc'     => dgti_round( $rest_inc ),
				'free'    => $registered && 0.0 === $rest_gst,
			),
		);
		/* translators: %s: order status name. */
		$reason = sprintf( __( 'Order %s', 'demfilz-gst-tax-invoices-for-woocommerce' ), strtolower( wc_get_order_status_name( $order->get_status() ) ) );
		return self::note_snapshot( $order, $invoice, $lines, $reason, 0.0 );
	}

	/**
	 * Common part of an adjustment note snapshot.
	 *
	 * @param WC_Order $order   Order.
	 * @param object   $invoice Invoice row.
	 * @param array[]  $lines   Lines.
	 * @param string   $reason  Reason.
	 * @param float    $left    Unreconciled difference.
	 * @return array
	 */
	private static function note_snapshot( $order, $invoice, array $lines, $reason, $left ) {
		$registered           = DGTI_Settings::registered();
		list( $buyer, $ship ) = self::parties( $order );
		return array_merge(
			array(
				'v'             => self::VERSION,
				'kind'          => 'adjustment',
				'unreconciled'  => $left,
				'currency'      => $order->get_currency(),
				'registered'    => $registered,
				'price_display' => 'ex' === DGTI_Settings::get( 'price_display' ) ? 'ex' : 'inc',
				'gst_source'    => DGTI_Settings::gst_source(),
				'seller'        => self::seller(),
				'buyer'         => $buyer,
				'ship'          => array(),
				'order'         => self::order_facts( $order ),
				'lines'         => $lines,
				'totals'        => self::totals( $lines ),
				'payments'      => array(),
				'reason'        => $reason,
				'adjusts'       => (string) $invoice->number,
				'show_email'    => DGTI_Settings::yes( 'show_email' ),
				'show_phone'    => DGTI_Settings::yes( 'show_phone' ),
				'show_ship'     => false,
			),
			self::flags( $lines, $registered )
		);
	}
}
