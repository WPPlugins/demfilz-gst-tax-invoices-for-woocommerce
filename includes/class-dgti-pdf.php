<?php
/**
 * PDF output of tax invoices and adjustment notes, drawn with the bundled FPDF library.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
class DGTI_Pdf {

	const LEFT   = 15.0;
	const RIGHT  = 195.0;
	const BOTTOM = 270.0;

	/**
	 * Current FPDF document.
	 *
	 * @var DGTI_Fpdf
	 */
	private $pdf;

	/**
	 * Snapshot being drawn.
	 *
	 * @var array
	 */
	private $d = array();

	/**
	 * Row of the document being drawn.
	 *
	 * @var object
	 */
	private $row;

	/**
	 * Table columns: key => [width, align].
	 *
	 * @var array
	 */
	private $cols = array();

	/**
	 * Render documents to PDF bytes. Returns '' on failure (logged), never throws.
	 *
	 * @param object[] $rows Document rows.
	 * @return string
	 */
	public static function render( array $rows ) {
		if ( ! $rows ) {
			return '';
		}
		try {
			// Loaded only when a PDF is made, so no other plugin's copy of FPDF can collide at boot.
			if ( ! class_exists( 'FPDF', false ) ) {
				require_once DGTI_PATH . 'vendor/fpdf/fpdf.php';
			}
			// FPDF numbers releases as decimals (1.84, 1.85, 1.86, 1.9), so compare them as numbers:
			// version_compare() would rank 1.9 below 1.85.
			if ( ! defined( 'FPDF::VERSION' ) || (float) constant( 'FPDF::VERSION' ) < 1.85 ) {
				dgti_log( 'PDF not built: another plugin loaded an FPDF older than 1.85, whose Output() works differently.' );
				return '';
			}
			require_once DGTI_PATH . 'includes/class-dgti-fpdf.php';
			$r = new self();
			return $r->build( $rows );
		} catch ( \Throwable $e ) {
			dgti_log( 'PDF could not be built: ' . $e->getMessage() );
			return '';
		}
	}

	/**
	 * Build the file.
	 *
	 * @param object[] $rows Rows.
	 * @return string
	 */
	private function build( array $rows ) {
		$this->pdf              = new DGTI_Fpdf( 'P', 'mm', 'A4' );
		$this->pdf->dgti_single = 1 === count( $rows );
		$this->pdf->SetMargins( self::LEFT, 15, 210 - self::RIGHT );
		$this->pdf->SetAutoPageBreak( false );
		$this->pdf->AliasNbPages();
		/**
		 * Filters whether page content is compressed (smaller files; off makes the text greppable).
		 *
		 * @param bool $compress Compress.
		 */
		$this->pdf->SetCompression( (bool) apply_filters( 'dgti_pdf_compress', true ) );
		$this->pdf->SetCreator( 'Demfilz GST Tax Invoices' );
		$first = $rows[0];
		$this->pdf->SetTitle( dgti_cp1252( (string) $first->number ) );
		$drawn = 0;
		foreach ( $rows as $row ) {
			$this->row = $row;
			$this->d   = DGTI_Store::data( $row );
			if ( ! $this->d ) {
				continue;
			}
			// AddPage() prints the previous page's footer first, so switch the footer after it.
			$this->pdf->AddPage();
			$this->pdf->dgti_footer = (string) $row->number . ( ! empty( $this->d['seller']['name'] ) ? '  |  ' . $this->d['seller']['name'] : '' );
			$this->pdf->dgti_start  = $this->pdf->PageNo();
			$this->pdf->SetAuthor( dgti_cp1252( (string) $this->d['seller']['name'] ) );
			$this->document();
			++$drawn;
		}
		if ( 0 === $drawn ) {
			dgti_log( 'PDF not built: no readable document in the request.' );
			return '';
		}
		return (string) $this->pdf->Output( 'S' );
	}

	/**
	 * Text for FPDF.
	 *
	 * @param string $s UTF-8 text.
	 * @return string
	 */
	private function t( $s ) {
		return dgti_cp1252( (string) $s );
	}

	/**
	 * Money in the document's currency.
	 *
	 * @param float $v Amount.
	 * @return string
	 */
	private function m( $v ) {
		return dgti_money( $v, isset( $this->d['currency'] ) ? $this->d['currency'] : '' );
	}

	/**
	 * Set font and colour.
	 *
	 * @param float  $size  Size in points.
	 * @param string $style '' | B | I.
	 * @param string $tone  ink | muted | accent.
	 * @return void
	 */
	private function font( $size, $style = '', $tone = 'ink' ) {
		$this->pdf->SetFont( 'Helvetica', $style, $size );
		if ( 'muted' === $tone ) {
			$this->pdf->SetTextColor( 100, 116, 139 );
		} elseif ( 'accent' === $tone ) {
			$this->pdf->SetTextColor( 21, 94, 117 );
		} elseif ( 'paid' === $tone ) {
			$this->pdf->SetTextColor( 21, 128, 61 );
		} else {
			$this->pdf->SetTextColor( 15, 23, 42 );
		}
	}

	/**
	 * Wrap text into lines that fit a width at the current font.
	 *
	 * @param string $text  Text (UTF-8, may hold newlines).
	 * @param float  $width Width in mm.
	 * @return string[] Lines already converted for FPDF.
	 */
	private function wrap( $text, $width ) {
		$out   = array();
		$width = max( 5.0, $width - 1.0 );
		foreach ( explode( "\n", (string) $text ) as $para ) {
			$para  = $this->t( trim( $para ) );
			$words = preg_split( '/ +/', $para );
			$line  = '';
			foreach ( (array) $words as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->pdf->GetStringWidth( $try ) <= $width ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$out[] = $line;
				}
				// A single word wider than the column is cut by characters.
				while ( $this->pdf->GetStringWidth( $word ) > $width ) {
					$cut = strlen( $word );
					while ( $cut > 1 && $this->pdf->GetStringWidth( substr( $word, 0, $cut ) ) > $width ) {
						--$cut;
					}
					$out[] = substr( $word, 0, $cut );
					$word  = substr( $word, $cut );
				}
				$line = $word;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Start a new page when the next block does not fit.
	 *
	 * @param float $height Height of the block.
	 * @param bool  $table  Whether to repeat the table header.
	 * @return void
	 */
	private function ensure( $height, $table = false ) {
		if ( $this->pdf->GetY() + $height <= self::BOTTOM ) {
			return;
		}
		$this->pdf->AddPage();
		$this->font( 9, 'B' );
		$this->pdf->Cell( 0, 6, $this->t( $this->heading() . ' ' . $this->row->number ), 0, 1, 'L' );
		$this->pdf->Ln( 2 );
		if ( $table ) {
			$this->table_head();
		}
	}

	/**
	 * Document heading.
	 *
	 * @return string
	 */
	private function heading() {
		$reg = ! empty( $this->d['registered'] );
		return 'adjustment' === $this->d['kind'] ? DGTI_Strings::adjustment_heading( $reg ) : DGTI_Strings::invoice_heading( $reg );
	}

	/**
	 * Live payment state of an invoice, read from the order at print time.
	 *
	 * @return array{known:bool,paid:float,balance:float,is_paid:bool}
	 */
	private function payment_state() {
		$state = array(
			'known'   => false,
			'paid'    => 0.0,
			'balance' => 0.0,
			'is_paid' => false,
		);
		if ( 'invoice' !== $this->d['kind'] ) {
			return $state;
		}
		$order = wc_get_order( (int) $this->row->order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			return $state;
		}
		$total    = (float) $this->d['totals']['inc'];
		$payments = array_sum( array_column( (array) $this->d['payments'], 'amount' ) );
		$open     = 'open' === $order->get_meta( '_dtaw_state' );
		$is_paid  = ! $open && null !== $order->get_date_paid() && ! $order->has_status( array( 'pending', 'on-hold', 'failed', 'cancelled' ) );
		/**
		 * Filters the payment methods whose orders count as unpaid until they are Completed.
		 * WooCommerce records a paid date when such an order reaches Processing, before any money arrives.
		 *
		 * @param string[] $methods Payment method ids.
		 */
		$late = (array) apply_filters( 'dgti_paid_on_completion_methods', array( 'cod' ) );
		if ( $is_paid && in_array( $order->get_payment_method(), $late, true ) && ! $order->has_status( 'completed' ) ) {
			$is_paid = false;
		}
		$paid = $is_paid ? $total : (float) $payments;
		/**
		 * Filters the amount shown as paid on a tax invoice.
		 *
		 * @param float    $paid  Amount paid.
		 * @param WC_Order $order Order.
		 * @param array    $doc   Invoice snapshot.
		 */
		$paid = (float) apply_filters( 'dgti_amount_paid', $paid, $order, $this->d );

		$state['known']   = true;
		$state['paid']    = dgti_round( $paid );
		$state['balance'] = dgti_round( max( 0, $total - $paid ) );
		$state['is_paid'] = $state['balance'] <= 0;
		return $state;
	}

	/**
	 * Draw one document.
	 *
	 * @return void
	 */
	private function document() {
		$state = $this->payment_state();
		$this->header_block( $state );
		$this->parties_block();
		if ( 'adjustment' === $this->d['kind'] ) {
			$this->adjustment_block();
		}
		$this->setup_columns();
		$this->table_head();
		foreach ( (array) $this->d['lines'] as $line ) {
			$this->table_row( $line );
		}
		$this->totals_block( $state );
		$this->notes_block( $state );
	}

	/**
	 * Logo, seller details, heading and the document facts.
	 *
	 * @param array $state Payment state.
	 * @return void
	 */
	private function header_block( array $state ) {
		$s   = (array) $this->d['seller'];
		$top = 15.0;
		$y   = $top;
		$h   = $this->logo( (int) ( $s['logo_id'] ?? 0 ), self::LEFT, $top );
		if ( $h > 0 ) {
			$y += $h + 3;
		}
		$this->pdf->SetXY( self::LEFT, $y );
		$this->font( 12, 'B' );
		foreach ( $this->wrap( (string) $s['name'], 100 ) as $l ) {
			$this->pdf->Cell( 100, 5.5, $l, 0, 2, 'L' );
		}
		$this->font( 8.5 );
		$bits = array();
		if ( '' !== (string) $s['address'] ) {
			$bits[] = (string) $s['address'];
		}
		if ( '' !== (string) $s['abn'] ) {
			$bits[] = DGTI_Strings::label( 'abn' ) . ' ' . $s['abn'];
		}
		$contact = array_filter( array( (string) $s['phone'], (string) $s['email'], (string) $s['website'] ), 'strlen' );
		if ( $contact ) {
			$bits[] = implode( '  ', $contact );
		}
		foreach ( $this->wrap( implode( "\n", $bits ), 100 ) as $l ) {
			$this->pdf->Cell( 100, 4.2, $l, 0, 2, 'L' );
		}
		$left_bottom = $this->pdf->GetY();

		// Right column.
		$x = 120.0;
		$w = self::RIGHT - $x;
		$this->pdf->SetXY( $x, $top );
		$this->font( 18, 'B', 'accent' );
		$this->pdf->Cell( $w, 9, $this->t( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $this->heading() ) : strtoupper( $this->heading() ) ), 0, 2, 'R' );
		if ( $state['known'] && $state['is_paid'] ) {
			$this->font( 11, 'B', 'paid' );
			$this->pdf->Cell( $w, 6, $this->t( DGTI_Strings::label( 'paid_stamp' ) ), 0, 2, 'R' );
		}
		$this->pdf->Ln( 1 );
		$o     = (array) $this->d['order'];
		$facts = array(
			array( DGTI_Strings::label( 'number' ), (string) $this->row->number ),
			array( DGTI_Strings::label( 'date' ), $this->date( $this->row->issued_gmt ) ),
			array( DGTI_Strings::label( 'order' ), '#' . $o['number'] ),
		);
		if ( 'invoice' === $this->d['kind'] && '' !== (string) $o['date'] ) {
			$facts[] = array( DGTI_Strings::label( 'order_date' ), $this->ymd( $o['date'] ) );
		}
		if ( '' !== (string) $o['po'] ) {
			$facts[] = array( DGTI_Strings::label( 'po' ), (string) $o['po'] );
		}
		if ( 'invoice' === $this->d['kind'] && '' !== (string) $o['due'] && ! ( $state['known'] && $state['is_paid'] ) ) {
			$facts[] = array( DGTI_Strings::label( 'due' ), $this->ymd( $o['due'] ) );
		}
		foreach ( $facts as $f ) {
			$this->pdf->SetX( $x );
			$this->font( 8.5, '', 'muted' );
			$this->pdf->Cell( $w * 0.45, 4.6, $this->t( $f[0] ), 0, 0, 'R' );
			$this->font( 8.5, 'B' );
			$this->pdf->Cell( $w * 0.55, 4.6, $this->t( $f[1] ), 0, 1, 'R' );
		}
		$this->pdf->SetY( max( $left_bottom, $this->pdf->GetY() ) + 5 );
		$this->pdf->SetDrawColor( 203, 213, 225 );
		$this->pdf->Line( self::LEFT, $this->pdf->GetY(), self::RIGHT, $this->pdf->GetY() );
		$this->pdf->Ln( 4 );
	}

	/**
	 * Bill to and ship to.
	 *
	 * @return void
	 */
	private function parties_block() {
		$b     = (array) $this->d['buyer'];
		$lines = (array) $b['lines'];
		if ( ! $lines && '' !== (string) $b['display'] ) {
			$lines = array( (string) $b['display'] );
		}
		if ( '' !== (string) $b['abn'] ) {
			$lines[] = DGTI_Strings::label( 'abn' ) . ' ' . $b['abn'];
		}
		if ( ! empty( $this->d['show_email'] ) && '' !== (string) $b['email'] ) {
			$lines[] = (string) $b['email'];
		}
		if ( ! empty( $this->d['show_phone'] ) && '' !== (string) $b['phone'] ) {
			$lines[] = (string) $b['phone'];
		}
		$ship = ! empty( $this->d['show_ship'] ) ? (array) $this->d['ship'] : array();
		$y0   = $this->pdf->GetY();
		$this->font( 8, 'B', 'muted' );
		$this->pdf->Cell( 90, 4.5, $this->t( strtoupper( DGTI_Strings::label( 'bill_to' ) ) ), 0, 2, 'L' );
		$this->font( 9 );
		foreach ( $lines as $i => $l ) {
			$this->font( 9, 0 === $i ? 'B' : '' );
			foreach ( $this->wrap( $l, 88 ) as $w ) {
				$this->pdf->Cell( 90, 4.4, $w, 0, 2, 'L' );
			}
		}
		$y1 = $this->pdf->GetY();
		if ( $ship ) {
			$this->pdf->SetXY( 110, $y0 );
			$this->font( 8, 'B', 'muted' );
			$this->pdf->Cell( 85, 4.5, $this->t( strtoupper( DGTI_Strings::label( 'ship_to' ) ) ), 0, 2, 'L' );
			foreach ( $ship as $i => $l ) {
				$this->font( 9, 0 === $i ? 'B' : '' );
				foreach ( $this->wrap( $l, 83 ) as $w ) {
					$this->pdf->Cell( 85, 4.4, $w, 0, 2, 'L' );
				}
			}
			$y1 = max( $y1, $this->pdf->GetY() );
		}
		$this->pdf->SetXY( self::LEFT, $y1 + 5 );
	}

	/**
	 * Whether the current document is the adjustment note issued when an invoiced order was cancelled
	 * (no money may have changed hands, so it must not speak of a refund).
	 *
	 * @return bool
	 */
	private function is_cancellation() {
		if ( 'adjustment' !== $this->d['kind'] ) {
			return false;
		}
		foreach ( (array) $this->d['lines'] as $l ) {
			if ( 'cancel' === ( $l['kind'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the adjustment note adjusts, and why.
	 *
	 * @return void
	 */
	private function adjustment_block() {
		$this->font( 9 );
		$reg  = ! empty( $this->d['registered'] );
		$text = DGTI_Strings::adjusts( (string) $this->d['adjusts'], $reg ) . "\n" . DGTI_Strings::effect( $reg );
		if ( '' !== (string) ( $this->d['reason'] ?? '' ) ) {
			$text .= "\n" . DGTI_Strings::label( 'reason' ) . ': ' . $this->d['reason'];
		}
		foreach ( $this->wrap( $text, 180 ) as $l ) {
			$this->pdf->Cell( 180, 4.6, $l, 0, 1, 'L' );
		}
		$this->pdf->Ln( 3 );
	}

	/**
	 * Column layout.
	 *
	 * @return void
	 */
	private function setup_columns() {
		$reg  = ! empty( $this->d['registered'] );
		$unit = $reg ? ( 'ex' === $this->d['price_display'] ? 'unit_ex' : 'unit_inc' ) : 'unit';
		if ( $reg ) {
			$this->cols = array(
				'desc' => array( 84.0, 'L', DGTI_Strings::label( 'description' ) ),
				'qty'  => array( 14.0, 'R', DGTI_Strings::label( 'qty' ) ),
				'unit' => array( 28.0, 'R', DGTI_Strings::label( $unit ) ),
				'gst'  => array( 24.0, 'R', DGTI_Strings::label( 'gst' ) ),
				'amt'  => array( 30.0, 'R', DGTI_Strings::label( 'amount_inc' ) ),
			);
		} else {
			$this->cols = array(
				'desc' => array( 110.0, 'L', DGTI_Strings::label( 'description' ) ),
				'qty'  => array( 14.0, 'R', DGTI_Strings::label( 'qty' ) ),
				'unit' => array( 26.0, 'R', DGTI_Strings::label( $unit ) ),
				'amt'  => array( 30.0, 'R', DGTI_Strings::label( 'amount' ) ),
			);
		}
	}

	/**
	 * Table header row.
	 *
	 * @return void
	 */
	private function table_head() {
		$this->font( 8, 'B' );
		$this->pdf->SetFillColor( 241, 245, 249 );
		$y = $this->pdf->GetY();
		$h = 0.0;
		foreach ( $this->cols as $c ) {
			$h = max( $h, count( $this->wrap( $c[2], $c[0] - 2 ) ) * 3.8 + 3 );
		}
		$x = self::LEFT;
		foreach ( $this->cols as $c ) {
			$this->pdf->Rect( $x, $y, $c[0], $h, 'F' );
			$lines = $this->wrap( $c[2], $c[0] - 2 );
			$ly    = $y + ( $h - count( $lines ) * 3.8 ) / 2;
			foreach ( $lines as $l ) {
				$this->pdf->SetXY( $x + 1, $ly );
				$this->pdf->Cell( $c[0] - 2, 3.8, $l, 0, 0, $c[1] );
				$ly += 3.8;
			}
			$x += $c[0];
		}
		$this->pdf->SetXY( self::LEFT, $y + $h + 1 );
	}

	/**
	 * Quantity without needless decimals.
	 *
	 * @param float $q Quantity.
	 * @return string
	 */
	private function qty( $q ) {
		$q = (float) $q;
		return floor( $q ) === $q ? number_format( $q, 0, '.', '' ) : rtrim( rtrim( number_format( $q, 3, '.', '' ), '0' ), '.' );
	}

	/**
	 * One table row.
	 *
	 * @param array $l Line.
	 * @return void
	 */
	private function table_row( array $l ) {
		$reg  = ! empty( $this->d['registered'] );
		$dw   = $this->cols['desc'][0] - 2;
		$name = (string) $l['name'] . ( ! empty( $l['free'] ) ? ' *' : '' );
		$this->font( 9 );
		$main = $this->wrap( $name, $dw );
		$this->font( 7.5 );
		$extra = array();
		foreach ( (array) $l['details'] as $det ) {
			$extra = array_merge( $extra, $this->wrap( $det, $dw ) );
		}
		if ( '' !== (string) $l['sku'] ) {
			$extra = array_merge( $extra, $this->wrap( DGTI_Strings::label( 'sku' ) . ': ' . $l['sku'], $dw ) );
		}
		$h = count( $main ) * 4.4 + count( $extra ) * 3.6 + 2.6;
		$this->ensure( $h, true );

		$y = $this->pdf->GetY();
		$x = self::LEFT;
		$this->font( 9 );
		$ly = $y + 1;
		foreach ( $main as $m ) {
			$this->pdf->SetXY( $x + 1, $ly );
			$this->pdf->Cell( $dw, 4.4, $m, 0, 0, 'L' );
			$ly += 4.4;
		}
		$this->font( 7.5, '', 'muted' );
		foreach ( $extra as $e ) {
			$this->pdf->SetXY( $x + 1, $ly );
			$this->pdf->Cell( $dw, 3.6, $e, 0, 0, 'L' );
			$ly += 3.6;
		}
		$x        += $this->cols['desc'][0];
		$qty       = (float) $l['qty'];
		$unit_base = ( $reg && 'ex' === $this->d['price_display'] ) ? (float) $l['ex'] : (float) $l['inc'];
		$unit      = 0.0 !== $qty ? $unit_base / $qty : $unit_base;
		$vals      = array(
			'qty'  => $this->qty( $qty ),
			'unit' => $this->m( $unit ),
			'gst'  => $this->m( (float) $l['gst'] ),
			'amt'  => $this->m( (float) $l['inc'] ),
		);
		$this->font( 9 );
		foreach ( array( 'qty', 'unit', 'gst', 'amt' ) as $k ) {
			if ( ! isset( $this->cols[ $k ] ) ) {
				continue;
			}
			$this->pdf->SetXY( $x + 1, $y + 1 );
			$this->pdf->Cell( $this->cols[ $k ][0] - 2, 4.4, $this->t( $vals[ $k ] ), 0, 0, 'R' );
			$x += $this->cols[ $k ][0];
		}
		$this->pdf->SetDrawColor( 226, 232, 240 );
		$this->pdf->Line( self::LEFT, $y + $h, self::RIGHT, $y + $h );
		$this->pdf->SetXY( self::LEFT, $y + $h );
	}

	/**
	 * Totals, payments and balance.
	 *
	 * @param array $state Payment state.
	 * @return void
	 */
	private function totals_block( array $state ) {
		$reg  = ! empty( $this->d['registered'] );
		$t    = (array) $this->d['totals'];
		$adj  = 'adjustment' === $this->d['kind'];
		$pre  = $this->is_cancellation() ? 'reduce_' : 'refund_';
		$rows = array();
		if ( $reg ) {
			$rows[] = array( DGTI_Strings::label( $adj ? $pre . 'ex' : 'total_ex' ), $this->m( $t['ex'] ), '' );
			$rows[] = array( DGTI_Strings::label( $adj ? 'refund_gst' : 'total_gst' ), $this->m( $t['gst'] ), '' );
			$rows[] = array( DGTI_Strings::label( $adj ? $pre . 'inc' : 'total_inc' ), $this->m( $t['inc'] ), 'B' );
		} else {
			$rows[] = array( DGTI_Strings::label( $adj ? $pre . 'total' : 'total' ), $this->m( $t['inc'] ), 'B' );
		}
		if ( ! $adj ) {
			foreach ( (array) $this->d['payments'] as $p ) {
				$rows[] = array( (string) $p['label'], $this->m( -1 * (float) $p['amount'] ), '' );
			}
			if ( $state['known'] ) {
				$rows[] = array( DGTI_Strings::label( 'paid' ), $this->m( $state['paid'] ), '' );
				$rows[] = array( DGTI_Strings::label( 'balance' ), $this->m( $state['balance'] ), 'B' );
			}
		}
		$this->ensure( count( $rows ) * 5.6 + 6 );
		$this->pdf->Ln( 3 );
		foreach ( $rows as $r ) {
			$this->pdf->SetX( 105 );
			$this->font( 9, $r[2], '' === $r[2] ? 'muted' : 'ink' );
			$this->pdf->Cell( 60, 5.6, $this->t( $r[0] ), 0, 0, 'R' );
			$this->font( 9, $r[2] );
			$this->pdf->Cell( 30, 5.6, $this->t( $r[1] ), 0, 1, 'R' );
		}
		$this->pdf->Ln( 4 );
	}

	/**
	 * GST statements, payment method, how to pay and the footer note.
	 *
	 * @param array $state Payment state.
	 * @return void
	 */
	private function notes_block( array $state ) {
		$reg   = ! empty( $this->d['registered'] );
		$notes = array();
		if ( ! $reg ) {
			$notes[] = array( DGTI_Strings::no_gst(), 'B' );
		} elseif ( ! empty( $this->d['all_taxable'] ) ) {
			if ( 'adjustment' !== $this->d['kind'] ) {
				$notes[] = array( DGTI_Strings::all_taxable(), 'B' );
			} else {
				$notes[] = array( $this->is_cancellation() ? DGTI_Strings::reduction_all_taxable() : DGTI_Strings::refund_all_taxable(), 'B' );
			}
		}
		if ( $reg && ! empty( $this->d['has_free'] ) ) {
			$notes[] = array( DGTI_Strings::gst_free_note(), '' );
		}
		$o = (array) $this->d['order'];
		if ( 'invoice' === $this->d['kind'] && '' !== (string) $o['payment'] ) {
			$notes[] = array( DGTI_Strings::label( 'payment' ) . ': ' . $o['payment'], '' );
		}
		$s = (array) $this->d['seller'];
		if ( 'invoice' === $this->d['kind'] && $state['known'] && $state['balance'] > 0 && '' !== (string) $s['payment_details'] ) {
			$notes[] = array( DGTI_Strings::label( 'how_to_pay' ), 'B' );
			$notes[] = array( (string) $s['payment_details'], '' );
		}
		if ( '' !== (string) $s['footer'] ) {
			$notes[] = array( '', '' );
			$notes[] = array( (string) $s['footer'], '' );
		}
		foreach ( $notes as $n ) {
			$this->font( 8.5, $n[1] );
			$lines = '' === $n[0] ? array( '' ) : $this->wrap( $n[0], 180 );
			foreach ( $lines as $l ) {
				$this->ensure( 4.4 );
				$this->pdf->Cell( 180, 4.4, $l, 0, 1, 'L' );
			}
		}
	}

	/**
	 * Draw the logo and return its height (0 when there is none or it cannot be read).
	 *
	 * @param int   $id Attachment id.
	 * @param float $x  X.
	 * @param float $y  Y.
	 * @return float
	 */
	private function logo( $id, $x, $y ) {
		if ( $id <= 0 ) {
			return 0.0;
		}
		$file = get_attached_file( $id );
		if ( ! $file || ! is_readable( $file ) ) {
			return 0.0;
		}
		$size = wp_getimagesize( $file );
		if ( ! $size || empty( $size[0] ) || empty( $size[1] ) ) {
			return 0.0;
		}
		$max_w = 55.0;
		$max_h = 20.0;
		$ratio = $size[0] / $size[1];
		$w     = $max_w;
		$h     = $w / $ratio;
		if ( $h > $max_h ) {
			$h = $max_h;
			$w = $h * $ratio;
		}
		try {
			$this->pdf->Image( $file, $x, $y, $w, $h );
			return $h;
		} catch ( \Throwable $e ) {
			// Interlaced or 16-bit PNG, WebP without GD support in FPDF, and the like: try GD.
			$tmp = self::gd_png( $file );
			if ( '' === $tmp ) {
				dgti_log( 'Logo skipped: ' . $e->getMessage(), 'warning' );
				return 0.0;
			}
			try {
				$this->pdf->Image( $tmp, $x, $y, $w, $h, 'PNG' );
				return $h;
			} catch ( \Throwable $e2 ) {
				dgti_log( 'Logo skipped: ' . $e2->getMessage(), 'warning' );
				return 0.0;
			} finally {
				wp_delete_file( $tmp );
			}
		}
	}

	/**
	 * Re-encode an image as a plain 8-bit, non-interlaced PNG through GD.
	 *
	 * @param string $file Source file.
	 * @return string Temporary file path, or '' when GD cannot read it.
	 */
	private static function gd_png( $file ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment file.
		if ( false === $bytes ) {
			return '';
		}
		$im = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- GD warns on unsupported data; the result is checked.
		if ( ! $im ) {
			return '';
		}
		$w   = imagesx( $im );
		$h   = imagesy( $im );
		$out = imagecreatetruecolor( $w, $h );
		$bg  = imagecolorallocate( $out, 255, 255, 255 );
		imagefilledrectangle( $out, 0, 0, $w, $h, $bg );
		imagecopy( $out, $im, 0, 0, 0, 0, $w, $h );
		imageinterlace( $out, false );
		$tmp = wp_tempnam( 'dgti-logo.png' );
		$ok  = imagepng( $out, $tmp );
		if ( ! $ok ) {
			wp_delete_file( $tmp );
			return '';
		}
		return $tmp;
	}

	/**
	 * Local date of a GMT timestamp column.
	 *
	 * @param string $gmt Y-m-d H:i:s GMT.
	 * @return string
	 */
	private function date( $gmt ) {
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? wp_date( get_option( 'date_format', 'j F Y' ), $ts ) : '';
	}

	/**
	 * Display a stored Y-m-d date.
	 *
	 * @param string $ymd Date.
	 * @return string
	 */
	private function ymd( $ymd ) {
		$dt = date_create_immutable( $ymd . ' 12:00:00', wp_timezone() );
		return $dt ? wp_date( get_option( 'date_format', 'j F Y' ), $dt->getTimestamp() ) : $ymd;
	}
}
