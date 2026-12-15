<?php
/**
 * FPDF subclass with this plugin's page footer. Required by DGTI_Pdf::render() after it has loaded
 * FPDF (the bundled copy, unless another plugin already loaded one).
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * FPDF with this plugin's footer.
 */
class DGTI_Fpdf extends FPDF {

	/**
	 * Footer text of the document on the current page.
	 *
	 * @var string
	 */
	public $dgti_footer = '';

	/**
	 * First page of the current document (several documents can share one PDF).
	 *
	 * @var int
	 */
	public $dgti_start = 1;

	/**
	 * Whether the file holds a single document (then pages read "x of y").
	 *
	 * @var bool
	 */
	public $dgti_single = true;

	/**
	 * Draw the page footer.
	 *
	 * @return void
	 */
	public function Footer() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FPDF API.
		$this->SetY( -12 );
		$this->SetFont( 'Helvetica', '', 7.5 );
		$this->SetTextColor( 100, 116, 139 );
		$page = $this->dgti_single
			? DGTI_Strings::label( 'page' ) . ' ' . $this->PageNo() . ' ' . DGTI_Strings::label( 'of' ) . ' {nb}'
			: DGTI_Strings::label( 'page' ) . ' ' . ( $this->PageNo() - $this->dgti_start + 1 );
		$this->Cell( 120, 5, dgti_cp1252( $this->dgti_footer ), 0, 0, 'L' );
		$this->Cell( 0, 5, dgti_cp1252( $page ), 0, 0, 'R' );
	}
}
