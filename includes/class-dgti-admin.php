<?php
/**
 * Order screen box, orders list column, bulk actions and the staff actions behind them.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration.
 */
class DGTI_Admin {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'admin_post_dgti_issue', array( __CLASS__, 'handle_issue' ) );
		add_action( 'admin_post_dgti_email', array( __CLASS__, 'handle_email' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Orders list: HPOS screen and the posts screen.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column_hpos' ), 20, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column_posts' ), 20, 2 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_footer', array( __CLASS__, 'bulk_result' ) );
	}

	/**
	 * Styles and the logo picker script on this plugin's screens.
	 *
	 * @return void
	 */
	public static function assets() {
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		$orders = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		$mine   = in_array( $id, array( $orders, 'edit-shop_order', 'shop_order', 'woocommerce_page_wc-orders', 'woocommerce_page_dgti-register' ), true );
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which assets load.
		$is_set = 'woocommerce_page_wc-settings' === $id && 'dgti' === $tab;
		if ( ! $mine && ! $is_set ) {
			return;
		}
		wp_enqueue_style( 'dgti-admin', DGTI_URL . 'admin/css/admin.css', array(), DGTI_VERSION );
		if ( $is_set ) {
			wp_enqueue_media();
			wp_enqueue_script( 'dgti-admin', DGTI_URL . 'admin/js/admin.js', array( 'jquery' ), DGTI_VERSION, true );
			wp_localize_script(
				'dgti-admin',
				'dgtiAdminL10n',
				array(
					'choose' => __( 'Choose a logo', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'use'    => __( 'Use this image', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				)
			);
		}
	}

	/**
	 * Register the order box.
	 *
	 * @return void
	 */
	public static function meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'dgti-documents', __( 'Tax invoice', 'demfilz-gst-tax-invoices-for-woocommerce' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'default' );
	}

	/**
	 * Staff action URL (nonced GET; the order editor wraps boxes in its own form).
	 *
	 * @param string $action   dgti_issue | dgti_email.
	 * @param int    $order_id Order id.
	 * @return string
	 */
	public static function action_url( $action, $order_id ) {
		return add_query_arg(
			array(
				'action'   => $action,
				'order_id' => (int) $order_id,
				'_wpnonce' => wp_create_nonce( 'dgti_admin_' . $action ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Order box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (posts storage) or order (HPOS).
	 * @return void
	 */
	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$done = isset( $_GET['dgti_done'] ) ? sanitize_key( wp_unslash( $_GET['dgti_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Result message after a redirect.
		if ( 'issued' === $done || 'emailed' === $done || 'failed' === $done ) {
			$messages = array(
				'issued'  => __( 'Tax invoice issued.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'emailed' => __( 'Invoice emailed to the customer.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'failed'  => __( 'That did not work. See WooCommerce > Status > Logs.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			);
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', 'failed' === $done ? 'error' : 'success', esc_html( $messages[ $done ] ) );
		}
		$rows = DGTI_Store::for_order( $order->get_id() );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No tax invoice yet.', 'demfilz-gst-tax-invoices-for-woocommerce' ) . '</p>';
			$statuses = array();
			foreach ( DGTI_Settings::lst( 'triggers' ) as $s ) {
				$statuses[] = wc_get_order_status_name( $s );
			}
			if ( $statuses ) {
				/* translators: %s: list of order statuses. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Issued automatically at: %s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), implode( ', ', $statuses ) ) ) . '</p>';
			}
			if ( 'auto-draft' !== $order->get_status() && $order->get_id() && DGTI_Issuer::can_force( $order ) ) {
				printf( '<p><a class="button button-primary" href="%1$s">%2$s</a></p>', esc_url( self::action_url( 'dgti_issue', $order->get_id() ) ), esc_html__( 'Issue tax invoice now', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
			} elseif ( $order->get_id() && ! DGTI_Issuer::can_force( $order ) ) {
				echo '<p class="description">' . esc_html__( 'Orders that are cancelled, failed or refunded do not get a tax invoice.', 'demfilz-gst-tax-invoices-for-woocommerce' ) . '</p>';
			}
			return;
		}
		echo '<ul class="dgti-doc-list">';
		foreach ( $rows as $row ) {
			$d     = DGTI_Store::data( $row );
			$reg   = ! empty( $d['registered'] );
			$label = 'adjustment' === $row->doc_type ? DGTI_Strings::adjustment_heading( $reg ) : DGTI_Strings::invoice_heading( $reg );
			$ts    = strtotime( $row->issued_gmt . ' UTC' );
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener"><strong>%2$s</strong></a><br><span class="description">%3$s &middot; %4$s</span></li>',
				esc_url( DGTI_Download::url( $row ) ),
				esc_html( $label . ' ' . $row->number ),
				esc_html( $ts ? wp_date( get_option( 'date_format' ), $ts ) : '' ),
				esc_html( dgti_money( (float) $row->total_inc, $row->currency ) )
			);
		}
		echo '</ul>';
		$email = $order->get_billing_email();
		if ( $email ) {
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( self::action_url( 'dgti_email', $order->get_id() ) ), esc_html__( 'Email invoice to customer', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
		}
		$d      = DGTI_Store::data( $rows[0] );
		$cancel = DGTI_Store::find( 'adjustment', $order->get_id(), 0 );
		if ( $cancel && ! $order->has_status( 'cancelled' ) ) {
			/* translators: %s: adjustment note number. */
			echo '<p class="dgti-warn">' . esc_html( sprintf( __( 'Adjustment note %s reversed this invoice when the order was cancelled. The order is active again but has no current tax invoice.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $cancel->number ) ) . '</p>';
		}
		if ( ! empty( $d['unreconciled'] ) ) {
			/* translators: %s: amount. */
			echo '<p class="dgti-warn">' . esc_html( sprintf( __( 'The invoice lines differ from the amount charged by %s (an order line this plugin cannot read, or totals not recalculated). Check the invoice.', 'demfilz-gst-tax-invoices-for-woocommerce' ), dgti_money( (float) $d['unreconciled'], $rows[0]->currency ) ) ) . '</p>';
		} elseif ( isset( $d['totals']['inc'] ) && 'invoice' === $rows[0]->doc_type ) {
			$payments = array_sum( array_column( (array) ( $d['payments'] ?? array() ), 'amount' ) );
			$now      = dgti_round( (float) $order->get_total() + $payments );
			if ( abs( $now - (float) $d['totals']['inc'] ) >= 0.01 ) {
				echo '<p class="dgti-warn">' . esc_html__( 'This order was changed after its invoice was issued. The invoice keeps the amounts it was issued with; record a refund to issue an adjustment note.', 'demfilz-gst-tax-invoices-for-woocommerce' ) . '</p>';
			}
		}
	}

	/**
	 * Back to the order screen with a result.
	 *
	 * @param int    $order_id Order id.
	 * @param string $done     Result key.
	 * @return void
	 */
	private static function back( $order_id, $done ) {
		$order = wc_get_order( $order_id );
		$url   = $order ? $order->get_edit_order_url() : admin_url( 'admin.php?page=dgti-register' );
		wp_safe_redirect( add_query_arg( 'dgti_done', $done, $url ) );
		exit;
	}

	/**
	 * Issue the invoice by hand.
	 *
	 * @return void
	 */
	public static function handle_issue() {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'dgti_admin_dgti_issue' ) ) {
			wp_die( esc_html__( 'The link has expired. Go back, reload the order and try again.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $order_id );
		$row   = DGTI_Issuer::is_invoiceable( $order ) ? DGTI_Issuer::invoice( $order, true ) : null;
		self::back( $order_id, $row ? 'issued' : 'failed' );
	}

	/**
	 * Email the invoice through WooCommerce's "Order details" (customer invoice) email.
	 *
	 * @return void
	 */
	public static function handle_email() {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'dgti_admin_dgti_email' ) ) {
			wp_die( esc_html__( 'The link has expired. Go back, reload the order and try again.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! DGTI_Issuer::is_invoiceable( $order ) || ! DGTI_Issuer::invoice( $order, true ) ) {
			self::back( $order_id, 'failed' );
		}
		$emails = WC()->mailer()->get_emails();
		if ( empty( $emails['WC_Email_Customer_Invoice'] ) ) {
			self::back( $order_id, 'failed' );
		}
		DGTI_Emails::force( 'customer_invoice' );
		$sent  = false;
		$watch = function ( $result, $id ) use ( &$sent ) {
			if ( 'customer_invoice' === $id && $result ) {
				$sent = true;
			}
		};
		add_action( 'woocommerce_email_sent', $watch, 10, 2 );
		$emails['WC_Email_Customer_Invoice']->trigger( $order->get_id(), $order );
		remove_action( 'woocommerce_email_sent', $watch, 10 );
		if ( ! $sent ) {
			self::back( $order_id, 'failed' );
		}
		$order->add_order_note( __( 'Tax invoice emailed to the customer.', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
		self::back( $order_id, 'emailed' );
	}

	/**
	 * Add the column after the order status.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function column( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$out['dgti_invoice'] = __( 'Tax invoice', 'demfilz-gst-tax-invoices-for-woocommerce' );
			}
		}
		if ( ! isset( $out['dgti_invoice'] ) ) {
			$out['dgti_invoice'] = __( 'Tax invoice', 'demfilz-gst-tax-invoices-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * Column cell (HPOS).
	 *
	 * @param string   $col   Column.
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function column_hpos( $col, $order ) {
		if ( 'dgti_invoice' === $col && $order instanceof WC_Order ) {
			self::cell( $order->get_id() );
		}
	}

	/**
	 * Column cell (posts storage).
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Order id.
	 * @return void
	 */
	public static function column_posts( $col, $post_id ) {
		if ( 'dgti_invoice' === $col ) {
			self::cell( (int) $post_id );
		}
	}

	/**
	 * Cell content: the number as a download link, or a dash.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	private static function cell( $order_id ) {
		$row = DGTI_Store::find( 'invoice', $order_id );
		if ( ! $row ) {
			echo '<span class="dgti-none" aria-hidden="true">-</span>';
			return;
		}
		printf(
			'<a class="dgti-cell" href="%1$s" target="_blank" rel="noopener" aria-label="%3$s">%2$s</a>',
			esc_url( DGTI_Download::url( $row ) ),
			esc_html( $row->number ),
			/* translators: %s: invoice number. */
			esc_attr( sprintf( __( 'Download tax invoice %s', 'demfilz-gst-tax-invoices-for-woocommerce' ), $row->number ) )
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['dgti_download'] = __( 'Download tax invoices (PDF)', 'demfilz-gst-tax-invoices-for-woocommerce' );
		$actions['dgti_issue']    = __( 'Issue tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' );
		return $actions;
	}

	/**
	 * Run a bulk action. Core and WooCommerce have checked the list's bulk nonce before this filter runs.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Order ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ( 'dgti_download' !== $action && 'dgti_issue' !== $action ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$ids = array_slice( array_map( 'absint', (array) $ids ), 0, 200 );
		if ( 'dgti_issue' === $action ) {
			$n = 0;
			foreach ( $ids as $id ) {
				$order = wc_get_order( $id );
				// In bulk, unpaid (pending) orders are skipped as well: issue those one at a time.
				if ( DGTI_Issuer::can_force( $order ) && ! $order->has_status( 'pending' ) && DGTI_Issuer::invoice( $order, true ) ) {
					++$n;
				}
			}
			return add_query_arg( 'dgti_bulk_issued', $n, $redirect );
		}
		$rows = array();
		foreach ( $ids as $id ) {
			foreach ( DGTI_Store::for_order( $id ) as $row ) {
				$rows[] = $row;
			}
		}
		if ( ! $rows ) {
			return add_query_arg( 'dgti_bulk_issued', 'none', $redirect );
		}
		$pdf = DGTI_Pdf::render( $rows );
		if ( '' === $pdf ) {
			return add_query_arg( 'dgti_bulk_issued', 'failed', $redirect );
		}
		DGTI_Download::send( $pdf, 'tax-invoices-' . wp_date( 'Y-m-d-His' ) . '.pdf', false );
		return $redirect;
	}

	/**
	 * Result line after a bulk action, printed inline in the list's own wrap by script-free markup.
	 *
	 * @return void
	 */
	public static function bulk_result() {
		if ( ! isset( $_GET['dgti_bulk_issued'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Result message after a redirect.
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		$v = sanitize_key( wp_unslash( $_GET['dgti_bulk_issued'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Result message after a redirect.
		if ( 'none' === $v ) {
			$msg = __( 'None of the selected orders has a tax invoice yet.', 'demfilz-gst-tax-invoices-for-woocommerce' );
		} elseif ( 'failed' === $v ) {
			$msg = __( 'The PDF could not be created. See WooCommerce > Status > Logs.', 'demfilz-gst-tax-invoices-for-woocommerce' );
		} else {
			/* translators: %d: number of orders. */
			$msg = sprintf( _n( '%d order has its tax invoice.', '%d orders have their tax invoices.', (int) $v, 'demfilz-gst-tax-invoices-for-woocommerce' ), (int) $v );
		}
		printf( '<template id="dgti-bulk-result"><div class="notice notice-info inline is-dismissible dgti-bulk-result"><p>%s</p></div></template>', esc_html( $msg ) );
		wp_print_inline_script_tag( '(function(){var t=document.getElementById("dgti-bulk-result"),h=document.querySelector(".wrap .wp-header-end")||document.querySelector(".wrap h1");if(t&&h){h.insertAdjacentElement("afterend",t.content.firstElementChild);}})();' );
	}
}
