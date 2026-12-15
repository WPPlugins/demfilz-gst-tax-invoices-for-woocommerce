<?php
/**
 * Downloading documents: staff, the customer who placed the order, and guests holding the order key.
 *
 * A customer can only download a document that already exists; nothing is issued by a download.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Downloads and My Account links.
 */
class DGTI_Download {

	const ACTION = 'dgti_pdf';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'my_orders_action' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_details_links' ), 20 );
	}

	/**
	 * Download URL of a document.
	 *
	 * @param object $row       Document row.
	 * @param string $order_key Order key for a guest link; '' for logged-in users.
	 * @return string
	 */
	public static function url( $row, $order_key = '' ) {
		$args = array(
			'action'   => self::ACTION,
			'doc'      => (int) $row->id,
			'_wpnonce' => wp_create_nonce( self::ACTION ),
		);
		if ( '' !== $order_key ) {
			$args['key'] = $order_key;
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Where to send someone whose link has expired: a page that prints fresh links.
	 *
	 * @return string
	 */
	private static function expired_target() {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			return admin_url( 'admin.php?page=dgti-register' );
		}
		if ( is_user_logged_in() ) {
			return wc_get_account_endpoint_url( 'orders' );
		}
		return home_url( '/' );
	}

	/**
	 * Whether the current visitor may download a document.
	 *
	 * @param object $row Document row.
	 * @param string $key Order key sent with the link.
	 * @return bool
	 */
	public static function can_download( $row, $key ) {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			return true;
		}
		$order = wc_get_order( (int) $row->order_id );
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			return false;
		}
		$user = get_current_user_id();
		if ( $user > 0 && (int) $order->get_customer_id() === $user ) {
			return true;
		}
		// The order key alone opens only guest orders, as on WooCommerce's order received page;
		// a registered customer's documents need that customer to be logged in.
		if ( '' !== $key && 0 === (int) $order->get_customer_id() && hash_equals( (string) $order->get_order_key(), $key ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Serve a document.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::ACTION ) ) {
			// Links age out (a page left open for days): send the visitor where fresh links are printed.
			wp_safe_redirect( self::expired_target() );
			exit;
		}
		$id  = isset( $_GET['doc'] ) ? absint( wp_unslash( $_GET['doc'] ) ) : 0;
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$row = $id ? DGTI_Store::get( $id ) : null;
		if ( ! $row || ! self::can_download( $row, $key ) ) {
			wp_die( esc_html__( 'This document is not available.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$pdf = DGTI_Pdf::render( array( $row ) );
		if ( '' === $pdf ) {
			wp_die( esc_html__( 'The PDF could not be created. The store has been told in its WooCommerce log.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 500 ) );
		}
		self::send( $pdf, DGTI_Emails::filename( $row ), true );
	}

	/**
	 * Send PDF bytes to the browser and stop.
	 *
	 * @param string $pdf      PDF bytes.
	 * @param string $filename File name.
	 * @param bool   $inline   Open in the browser rather than save.
	 * @return void
	 */
	public static function send( $pdf, $filename, $inline ) {
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF file, not HTML.
		exit;
	}

	/**
	 * "Tax invoice" button on My Account > Orders.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function my_orders_action( $actions, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}
		$row = DGTI_Store::find( 'invoice', $order->get_id() );
		if ( $row ) {
			$d                       = DGTI_Store::data( $row );
			$actions['dgti-invoice'] = array(
				'url'        => self::url( $row ),
				'name'       => DGTI_Strings::invoice_heading( ! empty( $d['registered'] ) ),
				/* translators: %s: invoice number. */
				'aria-label' => sprintf( __( 'Download tax invoice %s', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number ),
			);
		}
		return $actions;
	}

	/**
	 * Document links under the order table (View order and the order received page).
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function order_details_links( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$rows = DGTI_Store::for_order( $order->get_id() );
		if ( ! $rows ) {
			return;
		}
		$key = '';
		if ( (int) $order->get_customer_id() > 0 && (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}
		if ( 0 === (int) $order->get_customer_id() && ! current_user_can( 'edit_shop_orders' ) ) {
			// Only the order received page proves key ownership in this request; print guest links there only.
			$sent = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Compared with the order key, as WooCommerce does on this page.
			if ( ! is_order_received_page() || '' === $sent || ! hash_equals( (string) $order->get_order_key(), $sent ) ) {
				return;
			}
			$key = $sent;
		}
		echo '<section class="dgti-documents"><h2>' . esc_html__( 'Tax documents', 'demfilz-gst-tax-invoices-for-woocommerce' ) . '</h2><p class="dgti-document-links">';
		foreach ( $rows as $row ) {
			$d     = DGTI_Store::data( $row );
			$reg   = ! empty( $d['registered'] );
			$label = 'adjustment' === $row->doc_type ? DGTI_Strings::adjustment_heading( $reg ) : DGTI_Strings::invoice_heading( $reg );
			printf(
				'<a class="woocommerce-button button wp-element-button dgti-download" href="%1$s">%2$s</a> ',
				esc_url( self::url( $row, $key ) ),
				esc_html( $label . ' ' . $row->number )
			);
		}
		echo '</p></section>';
	}
}
