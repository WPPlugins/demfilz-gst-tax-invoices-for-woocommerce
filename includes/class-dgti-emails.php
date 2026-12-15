<?php
/**
 * PDF attachments on WooCommerce emails.
 *
 * Files are written to a private folder under the system temp directory and removed by a daily
 * clean-up a day later, not straight after sending, so mail plugins that retry or queue a message
 * still find the attachment.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Email attachments.
 */
class DGTI_Emails {

	/**
	 * Email ids that must carry the invoice during this request (staff "Email invoice" action).
	 *
	 * @var string[]
	 */
	private static $forced = array();

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach' ), 10, 4 );
		add_action( 'dgti_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Emails offered in the settings.
	 *
	 * @return array<string,string> id => title.
	 */
	public static function choices() {
		$out = array();
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( $email instanceof WC_Email && $email->is_customer_email() ) {
					$out[ $email->id ] = $email->get_title();
				}
			}
		}
		return $out;
	}

	/**
	 * Make the next send of an email carry the invoice.
	 *
	 * @param string $email_id Email id.
	 * @return void
	 */
	public static function force( $email_id ) {
		self::$forced[] = $email_id;
	}

	/**
	 * Add the PDF to an email.
	 *
	 * @param array  $attachments Attachments.
	 * @param string $email_id    Email id.
	 * @param mixed  $obj         Email object (order for order emails).
	 * @param mixed  $email       WC_Email instance (WooCommerce 3.7+).
	 * @return array
	 */
	public static function attach( $attachments, $email_id, $obj, $email = null ) {
		$attachments = is_array( $attachments ) ? $attachments : array();
		// WooCommerce switches the refund email's id to this one while it sends a partial refund.
		$email_id = 'customer_partially_refunded_order' === $email_id ? 'customer_refunded_order' : (string) $email_id;
		$wanted   = in_array( $email_id, DGTI_Settings::lst( 'emails' ), true ) || in_array( $email_id, self::$forced, true );
		if ( ! $wanted || ! DGTI_Issuer::is_invoiceable( $obj ) ) {
			return $attachments;
		}
		try {
			$row = null;
			if ( 'customer_refunded_order' === $email_id ) {
				$refund = ( is_object( $email ) && isset( $email->refund ) && $email->refund instanceof WC_Order_Refund ) ? $email->refund : null;
				if ( $refund ) {
					$row = DGTI_Issuer::adjustment( $obj, $refund );
				}
			} else {
				$row = DGTI_Issuer::invoice( $obj, in_array( $email_id, self::$forced, true ) );
			}
			if ( $row ) {
				$file = self::write( $row );
				if ( '' !== $file ) {
					$attachments[] = $file;
				}
			}
		} catch ( \Throwable $e ) {
			// The email always goes; only the attachment is lost.
			dgti_log( 'Attachment skipped for ' . $email_id . ': ' . $e->getMessage() );
		}
		return $attachments;
	}

	/**
	 * Private folder for attachments.
	 *
	 * @return string With trailing slash.
	 */
	public static function dir() {
		return trailingslashit( get_temp_dir() ) . 'dgti-' . substr( wp_hash( 'dgti-attachments' ), 0, 12 ) . '/';
	}

	/**
	 * Filesystem for the temp folder.
	 *
	 * @return WP_Filesystem_Direct
	 */
	private static function fs() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new WP_Filesystem_Direct( null );
	}

	/**
	 * File name a document is sent and downloaded under.
	 *
	 * @param object $row Document row.
	 * @return string
	 */
	public static function filename( $row ) {
		$d    = DGTI_Store::data( $row );
		$reg  = ! empty( $d['registered'] );
		$head = 'adjustment' === $row->doc_type ? DGTI_Strings::adjustment_heading( $reg ) : DGTI_Strings::invoice_heading( $reg );
		return sanitize_file_name( $head . '-' . $row->number . '.pdf' );
	}

	/**
	 * Write a document to a fresh sub-folder and return its path ('' on failure).
	 *
	 * @param object $row Document row.
	 * @return string
	 */
	public static function write( $row ) {
		$pdf = DGTI_Pdf::render( array( $row ) );
		if ( '' === $pdf ) {
			return '';
		}
		$fs   = self::fs();
		$base = self::dir();
		if ( ! $fs->is_dir( $base ) && ! wp_mkdir_p( $base ) ) {
			return '';
		}
		$sub = $base . wp_generate_password( 16, false ) . '/';
		if ( ! wp_mkdir_p( $sub ) ) {
			return '';
		}
		$file = $sub . self::filename( $row );
		if ( ! $fs->put_contents( $file, $pdf, 0600 ) ) {
			return '';
		}
		return $file;
	}

	/**
	 * Remove attachment folders older than a day.
	 *
	 * @return void
	 */
	public static function cleanup() {
		$fs   = self::fs();
		$base = self::dir();
		if ( ! $fs->is_dir( $base ) ) {
			return;
		}
		foreach ( (array) $fs->dirlist( $base, false ) as $name => $info ) {
			if ( 'd' !== ( $info['type'] ?? '' ) ) {
				continue;
			}
			$path = $base . $name;
			if ( (int) $fs->mtime( $path ) < time() - DAY_IN_SECONDS ) {
				$fs->delete( $path, true );
			}
		}
	}
}
