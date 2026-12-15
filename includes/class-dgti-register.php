<?php
/**
 * WooCommerce > Tax invoices: the register of issued documents, period totals and CSV export.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register screen.
 */
class DGTI_Register {

	const PER_PAGE = 50;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_dgti_csv', array( __CLASS__, 'csv' ) );
	}

	/**
	 * Submenu under WooCommerce.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ), __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ), 'manage_woocommerce', 'dgti-register', array( __CLASS__, 'render' ) );
	}

	/**
	 * Default period: the current quarter (BAS quarters follow calendar quarters).
	 *
	 * @return array{0:string,1:string} Y-m-d from and to (inclusive), site time.
	 */
	public static function default_period() {
		$now   = current_datetime();
		$month = (int) $now->format( 'n' );
		$start = (int) ( floor( ( $month - 1 ) / 3 ) * 3 + 1 );
		$from  = $now->setDate( (int) $now->format( 'Y' ), $start, 1 );
		$to    = $from->modify( '+3 months' )->modify( '-1 day' );
		return array( $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) );
	}

	/**
	 * GMT bounds of a local date range.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d (inclusive).
	 * @return array{0:string,1:string}
	 */
	public static function bounds( $from, $to ) {
		$tz = wp_timezone();
		$a  = date_create_immutable( $from . ' 00:00:00', $tz );
		$b  = date_create_immutable( $to . ' 00:00:00', $tz );
		$a  = $a ? $a : date_create_immutable( 'now', $tz );
		$b  = $b ? $b->modify( '+1 day' ) : $a->modify( '+1 day' );
		$u  = new DateTimeZone( 'UTC' );
		return array( $a->setTimezone( $u )->format( 'Y-m-d H:i:s' ), $b->setTimezone( $u )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * A Y-m-d value from the request, or the fallback.
	 *
	 * @param string $value    Value.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private static function ymd( $value, $fallback ) {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : $fallback;
	}

	/**
	 * Read the filter from a nonced request; defaults when the nonce is missing or stale.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return array{from:string,to:string,type:string,paged:int}
	 */
	private static function filters( $nonce_action ) {
		list( $from, $to ) = self::default_period();
		$out               = array(
			'from'  => $from,
			'to'    => $to,
			'type'  => '',
			'paged' => 1,
		);
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), $nonce_action ) ) {
			return $out;
		}
		$out['from']  = self::ymd( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '', $from );
		$out['to']    = self::ymd( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '', $to );
		$type         = isset( $_GET['doc_type'] ) ? sanitize_key( wp_unslash( $_GET['doc_type'] ) ) : '';
		$out['type']  = in_array( $type, array( 'invoice', 'adjustment' ), true ) ? $type : '';
		$out['paged'] = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		if ( $out['to'] < $out['from'] ) {
			$out['to'] = $out['from'];
		}
		return $out;
	}

	/**
	 * Screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$f             = self::filters( 'dgti_register' );
		list( $a, $b ) = self::bounds( $f['from'], $f['to'] );
		$rows          = DGTI_Store::query( $a, $b, $f['type'], self::PER_PAGE + 1, ( $f['paged'] - 1 ) * self::PER_PAGE );
		$more          = count( $rows ) > self::PER_PAGE;
		$rows          = array_slice( $rows, 0, self::PER_PAGE );
		$sums          = DGTI_Store::sums( $a, $b );
		$net_gst       = $sums['invoice']['tax'] - $sums['adjustment']['tax'];
		$base          = admin_url( 'admin.php' );
		$nonce         = wp_create_nonce( 'dgti_register' );
		?>
		<div class="wrap dgti-register">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=dgti' ) ); ?>"><?php esc_html_e( 'Settings', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></a>
			<hr class="wp-header-end">

			<form method="get" action="<?php echo esc_url( $base ); ?>" class="dgti-filter">
				<input type="hidden" name="page" value="dgti-register">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
				<label><?php esc_html_e( 'From', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
				<label><?php esc_html_e( 'To', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
				<label><?php esc_html_e( 'Show', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?>
					<select name="doc_type">
						<option value=""><?php esc_html_e( 'All documents', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></option>
						<option value="invoice" <?php selected( $f['type'], 'invoice' ); ?>><?php esc_html_e( 'Invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></option>
						<option value="adjustment" <?php selected( $f['type'], 'adjustment' ); ?>><?php esc_html_e( 'Adjustment notes', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></option>
					</select>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></button>
				<a class="button" href="
				<?php
				echo esc_url(
					add_query_arg(
						array(
							'action'   => 'dgti_csv',
							'from'     => $f['from'],
							'to'       => $f['to'],
							'doc_type' => $f['type'],
							'_wpnonce' => wp_create_nonce( 'dgti_csv' ),
						),
						admin_url( 'admin-post.php' )
					)
				);
				?>
				"><?php esc_html_e( 'Export CSV', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></a>
			</form>

			<div class="dgti-sums">
				<div><span><?php esc_html_e( 'Invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></span><strong><?php echo esc_html( (string) $sums['invoice']['count'] ); ?></strong><em><?php echo esc_html( dgti_money( $sums['invoice']['inc'] ) ); ?></em></div>
				<div><span><?php esc_html_e( 'GST on invoices', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></span><strong><?php echo esc_html( dgti_money( $sums['invoice']['tax'] ) ); ?></strong></div>
				<div><span><?php esc_html_e( 'GST on adjustment notes', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></span><strong><?php echo esc_html( dgti_money( -1 * $sums['adjustment']['tax'] ) ); ?></strong><em>
				<?php
				/* translators: %d: number of adjustment notes. */
				echo esc_html( sprintf( _n( '%d note', '%d notes', $sums['adjustment']['count'], 'demfilz-gst-tax-invoices-for-woocommerce' ), $sums['adjustment']['count'] ) );
				?>
				</em></div>
				<div class="dgti-sum-net"><span><?php esc_html_e( 'Net GST on documents issued', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></span><strong><?php echo esc_html( dgti_money( $net_gst ) ); ?></strong></div>
			</div>
			<p class="description"><?php esc_html_e( 'Totals of the documents issued in the period, by date of issue. A helper for your BAS, not a replacement for your accounting records: it does not know about sales made outside this store.', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></p>

			<table class="widefat striped dgti-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Number', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Date of issue', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Order', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Customer', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'ABN', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th class="num"><?php esc_html_e( 'Excl. GST', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th class="num"><?php esc_html_e( 'GST', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
						<th class="num"><?php esc_html_e( 'Total', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8"><?php esc_html_e( 'No documents were issued in this period.', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $row ) :
					$sign  = 'adjustment' === $row->doc_type ? -1 : 1;
					$ts    = strtotime( $row->issued_gmt . ' UTC' );
					$order = wc_get_order( (int) $row->order_id );
					?>
					<tr>
						<td><a href="<?php echo esc_url( DGTI_Download::url( $row ) ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( $row->number ); ?></strong></a><?php echo 'adjustment' === $row->doc_type ? ' <span class="dgti-chip">' . esc_html__( 'Adjustment', 'demfilz-gst-tax-invoices-for-woocommerce' ) . '</span>' : ''; ?></td>
						<td><?php echo esc_html( $ts ? wp_date( get_option( 'date_format' ), $ts ) : '' ); ?></td>
						<td>
							<?php if ( $order ) : ?>
								<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
							<?php else : ?>
								#<?php echo esc_html( (string) $row->order_id ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $row->buyer ); ?></td>
						<td><?php echo esc_html( $row->buyer_abn ); ?></td>
						<td class="num"><?php echo esc_html( dgti_money( $sign * (float) $row->total_ex, $row->currency ) ); ?></td>
						<td class="num"><?php echo esc_html( dgti_money( $sign * (float) $row->total_tax, $row->currency ) ); ?></td>
						<td class="num"><?php echo esc_html( dgti_money( $sign * (float) $row->total_inc, $row->currency ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $f['paged'] > 1 || $more ) : ?>
				<p class="dgti-pages">
					<?php
					$args = array(
						'page'     => 'dgti-register',
						'from'     => $f['from'],
						'to'       => $f['to'],
						'doc_type' => $f['type'],
						'_wpnonce' => $nonce,
					);
					if ( $f['paged'] > 1 ) {
						printf( '<a class="button" href="%1$s">%2$s</a> ', esc_url( add_query_arg( array_merge( $args, array( 'paged' => $f['paged'] - 1 ) ), $base ) ), esc_html__( 'Newer', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
					}
					if ( $more ) {
						printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( add_query_arg( array_merge( $args, array( 'paged' => $f['paged'] + 1 ) ), $base ) ), esc_html__( 'Older', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
					}
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A CSV cell safe from spreadsheet formula injection.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function cell( $v ) {
		$v = (string) $v;
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	/**
	 * CSV export of the filtered register.
	 *
	 * @return void
	 */
	public static function csv() {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'dgti_csv' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=dgti-register' ) );
			exit;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'demfilz-gst-tax-invoices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$f             = self::filters( 'dgti_csv' );
		list( $a, $b ) = self::bounds( $f['from'], $f['to'] );
		$rows          = DGTI_Store::query( $a, $b, $f['type'] );
		$dec           = wc_get_price_decimals();
		$lines         = array();
		$lines[]       = array( 'Number', 'Type', 'Date of issue', 'Order', 'Customer', 'Customer ABN', 'Currency', 'Excl GST', 'GST', 'Total' );
		foreach ( $rows as $row ) {
			$sign    = 'adjustment' === $row->doc_type ? -1 : 1;
			$ts      = strtotime( $row->issued_gmt . ' UTC' );
			$lines[] = array(
				$row->number,
				'adjustment' === $row->doc_type ? 'Adjustment note' : 'Invoice',
				$ts ? wp_date( 'Y-m-d', $ts ) : '',
				$row->order_id,
				$row->buyer,
				$row->buyer_abn,
				$row->currency,
				number_format( $sign * (float) $row->total_ex, $dec, '.', '' ),
				number_format( $sign * (float) $row->total_tax, $dec, '.', '' ),
				number_format( $sign * (float) $row->total_inc, $dec, '.', '' ),
			);
		}
		$out = '';
		foreach ( $lines as $l ) {
			$cells = array();
			foreach ( $l as $c ) {
				$c       = self::cell( $c );
				$cells[] = '"' . str_replace( '"', '""', $c ) . '"';
			}
			$out .= implode( ',', $cells ) . "\r\n";
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="tax-invoices-' . $f['from'] . '-to-' . $f['to'] . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo "\xEF\xBB\xBF" . $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, cells quoted and formula-guarded.
		exit;
	}
}
