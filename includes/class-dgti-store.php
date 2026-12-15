<?php
/**
 * Document storage: the documents table and the number allocation.
 *
 * Numbers are allocated by inserting MAX(seq) + 1 under a UNIQUE (doc_type, series, seq) key and
 * retrying on a duplicate, so two requests can never share a number, and a second UNIQUE key
 * (doc_type, order_id, refund_id) means one order never gets two invoices. Portable to MySQL and SQLite.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Table access.
 */
class DGTI_Store {

	const FLOORS = 'dgti_floors';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dgti_documents';
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_type varchar(12) NOT NULL DEFAULT 'invoice',
			series varchar(40) NOT NULL DEFAULT '',
			seq bigint(20) unsigned NOT NULL DEFAULT 0,
			number varchar(64) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			refund_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			buyer_email varchar(200) NOT NULL DEFAULT '',
			buyer varchar(200) NOT NULL DEFAULT '',
			buyer_abn varchar(20) NOT NULL DEFAULT '',
			currency varchar(8) NOT NULL DEFAULT '',
			total_ex decimal(19,4) NOT NULL DEFAULT 0,
			total_tax decimal(19,4) NOT NULL DEFAULT 0,
			total_inc decimal(19,4) NOT NULL DEFAULT 0,
			issued_gmt datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			data longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY doc (doc_type,order_id,refund_id),
			UNIQUE KEY seq (doc_type,series,seq),
			UNIQUE KEY number (number),
			KEY issued (issued_gmt),
			KEY customer (customer_id)
		) {$charset};";
		dbDelta( $sql );
		update_option( 'dgti_db_version', DGTI_DB_VERSION, false );
	}

	/**
	 * Install when the table is missing or older than this release.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( DGTI_DB_VERSION !== get_option( 'dgti_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Floor key for a series.
	 *
	 * @param string $type   Document type.
	 * @param string $series Series prefix.
	 * @return string
	 */
	private static function floor_key( $type, $series ) {
		return $type . '|' . $series;
	}

	/**
	 * Highest sequence used in a series.
	 *
	 * @param string $type   Document type.
	 * @param string $series Series prefix.
	 * @return int
	 */
	public static function max_seq( $type, $series ) {
		global $wpdb;
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i WHERE doc_type = %s AND series = %s', self::table(), $type, $series ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Allocation must read the live value.
		return (int) $max;
	}

	/**
	 * The next sequence a series will hand out.
	 *
	 * @param string $type   Document type.
	 * @param string $series Series prefix.
	 * @return int
	 */
	public static function next_seq( $type, $series ) {
		$floors = get_option( self::FLOORS, array() );
		$floor  = is_array( $floors ) && isset( $floors[ self::floor_key( $type, $series ) ] ) ? (int) $floors[ self::floor_key( $type, $series ) ] : 1;
		return max( self::max_seq( $type, $series ) + 1, $floor, 1 );
	}

	/**
	 * Move the next number of a series forward. Never backwards: numbers already handed out stay unique.
	 *
	 * @param string $type   Document type.
	 * @param string $series Series prefix.
	 * @param int    $next   Wanted next sequence.
	 * @return bool False when the value would go backwards.
	 */
	public static function set_next( $type, $series, $next ) {
		$next = (int) $next;
		if ( $next < self::next_seq( $type, $series ) ) {
			return false;
		}
		$floors = get_option( self::FLOORS, array() );
		$floors = is_array( $floors ) ? $floors : array();

		$floors[ self::floor_key( $type, $series ) ] = $next;
		update_option( self::FLOORS, $floors, false );
		return true;
	}

	/**
	 * Format a number.
	 *
	 * @param string $series Series prefix.
	 * @param int    $seq    Sequence.
	 * @return string
	 */
	public static function format_number( $series, $seq ) {
		return $series . str_pad( (string) (int) $seq, DGTI_Settings::pad(), '0', STR_PAD_LEFT );
	}

	/**
	 * Find the document for an order (and refund).
	 *
	 * @param string $type      Document type.
	 * @param int    $order_id  Order id.
	 * @param int    $refund_id Refund id (adjustment notes).
	 * @return object|null
	 */
	public static function find( $type, $order_id, $refund_id = 0 ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE doc_type = %s AND order_id = %d AND refund_id = %d', self::table(), $type, (int) $order_id, (int) $refund_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live document state.
		return $row ? $row : null;
	}

	/**
	 * Document by id.
	 *
	 * @param int $id Document id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live document state.
		return $row ? $row : null;
	}

	/**
	 * Every document of an order, invoice first.
	 *
	 * @param int $order_id Order id.
	 * @return object[]
	 */
	public static function for_order( $order_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY CASE WHEN doc_type = %s THEN 0 ELSE 1 END, id ASC', self::table(), (int) $order_id, 'invoice' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live document state.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert a document under the next free number of its series.
	 *
	 * @param string $type      invoice|adjustment.
	 * @param int    $order_id  Order id.
	 * @param int    $refund_id Refund id.
	 * @param array  $doc       Snapshot built by DGTI_Document.
	 * @return object|null The stored row (an existing one when another request got there first).
	 */
	public static function insert( $type, $order_id, $refund_id, array $doc ) {
		global $wpdb;
		$existing = self::find( $type, $order_id, $refund_id );
		if ( $existing ) {
			return $existing;
		}
		$now    = time();
		$series = DGTI_Settings::series( $type, $now );
		$json   = wp_json_encode( $doc );
		if ( ! is_string( $json ) ) {
			return null;
		}
		$last = 0;
		for ( $try = 0; $try < 10; $try++ ) {
			// Re-read each time: a duplicate means another request just took this number. When the
			// printed number itself clashes (another series formats to the same text), step past it.
			$seq    = max( self::next_seq( $type, $series ), $last + 1 );
			$last   = $seq;
			$number = self::format_number( $series, $seq );
			$prev   = $wpdb->suppress_errors( true );
			$ok     = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
				self::table(),
				array(
					'doc_type'    => $type,
					'series'      => $series,
					'seq'         => $seq,
					'number'      => $number,
					'order_id'    => (int) $order_id,
					'refund_id'   => (int) $refund_id,
					'customer_id' => (int) $doc['buyer']['customer_id'],
					'buyer_email' => self::cut( (string) $doc['buyer']['email'], 200 ),
					'buyer'       => self::cut( (string) $doc['buyer']['display'], 200 ),
					'buyer_abn'   => self::cut( (string) $doc['buyer']['abn'], 20 ),
					'currency'    => self::cut( (string) $doc['currency'], 8 ),
					'total_ex'    => (float) $doc['totals']['ex'],
					'total_tax'   => (float) $doc['totals']['gst'],
					'total_inc'   => (float) $doc['totals']['inc'],
					'issued_gmt'  => gmdate( 'Y-m-d H:i:s', $now ),
					'data'        => $json,
				),
				array( '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%s', '%s' )
			);
			$wpdb->suppress_errors( $prev );
			if ( $ok ) {
				return self::get( (int) $wpdb->insert_id );
			}
			$existing = self::find( $type, $order_id, $refund_id );
			if ( $existing ) {
				return $existing;
			}
		}
		dgti_log( sprintf( 'Could not allocate a %s number for order %d after 10 tries.', $type, $order_id ) );
		return null;
	}

	/**
	 * Cut UTF-8 text to a byte length without splitting a character (a half character makes wpdb
	 * refuse the whole row).
	 *
	 * @param string $text  Text.
	 * @param int    $bytes Maximum bytes.
	 * @return string
	 */
	public static function cut( $text, $bytes ) {
		if ( strlen( $text ) <= $bytes ) {
			return $text;
		}
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $text, 0, $bytes, 'UTF-8' );
		}
		$out = substr( $text, 0, $bytes );
		// Drop a trailing partial sequence.
		return preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', $out );
	}

	/**
	 * Decode a row's snapshot.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function data( $row ) {
		$d = json_decode( (string) $row->data, true );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Documents issued in a period, newest first.
	 *
	 * @param string $from_gmt From (inclusive), Y-m-d H:i:s GMT.
	 * @param string $to_gmt   To (exclusive), Y-m-d H:i:s GMT.
	 * @param string $type     '' = both types.
	 * @param int    $limit    Rows; 0 = all.
	 * @param int    $offset   Offset.
	 * @return object[]
	 */
	public static function query( $from_gmt, $to_gmt, $type = '', $limit = 0, $offset = 0 ) {
		global $wpdb;
		$limit = $limit > 0 ? (int) $limit : 1000000;
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Register view.
			$wpdb->prepare(
				'SELECT id, doc_type, number, order_id, refund_id, customer_id, buyer, buyer_abn, currency, total_ex, total_tax, total_inc, issued_gmt FROM %i WHERE issued_gmt >= %s AND issued_gmt < %s AND ( %s = \'\' OR doc_type = %s ) ORDER BY issued_gmt DESC, id DESC LIMIT %d OFFSET %d',
				self::table(),
				$from_gmt,
				$to_gmt,
				$type,
				$type,
				$limit,
				max( 0, (int) $offset )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count and sums for a period, per type.
	 *
	 * @param string $from_gmt From (inclusive).
	 * @param string $to_gmt   To (exclusive).
	 * @return array<string,array{count:int,ex:float,tax:float,inc:float}>
	 */
	public static function sums( $from_gmt, $to_gmt ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Register view.
			$wpdb->prepare(
				'SELECT doc_type, COUNT(*) AS n, SUM(total_ex) AS ex, SUM(total_tax) AS tax, SUM(total_inc) AS inc FROM %i WHERE issued_gmt >= %s AND issued_gmt < %s GROUP BY doc_type',
				self::table(),
				$from_gmt,
				$to_gmt
			)
		);
		$out  = array(
			'invoice'    => array(
				'count' => 0,
				'ex'    => 0.0,
				'tax'   => 0.0,
				'inc'   => 0.0,
			),
			'adjustment' => array(
				'count' => 0,
				'ex'    => 0.0,
				'tax'   => 0.0,
				'inc'   => 0.0,
			),
		);
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r->doc_type ] ) ) {
				$out[ $r->doc_type ] = array(
					'count' => (int) $r->n,
					'ex'    => (float) $r->ex,
					'tax'   => (float) $r->tax,
					'inc'   => (float) $r->inc,
				);
			}
		}
		return $out;
	}

	/**
	 * Documents of a customer (privacy export).
	 *
	 * @param int    $customer_id User id (0 = match by email only).
	 * @param string $email       Email.
	 * @return object[]
	 */
	public static function for_customer( $customer_id, $email ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, doc_type, number, order_id, buyer, buyer_abn, total_inc, issued_gmt FROM %i WHERE ( %d > 0 AND customer_id = %d ) OR ( %s <> \'\' AND buyer_email = %s ) ORDER BY id ASC', self::table(), (int) $customer_id, (int) $customer_id, (string) $email, (string) $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export.
		return is_array( $rows ) ? $rows : array();
	}
}
