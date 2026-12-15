<?php
/**
 * WooCommerce > Settings > Tax invoices.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab.
 */
class DGTI_Settings_Page extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'dgti';
		$this->label = __( 'Tax invoices', 'demfilz-gst-tax-invoices-for-woocommerce' );
		parent::__construct();
		add_action( 'woocommerce_admin_field_dgti_logo', array( $this, 'field_logo' ) );
		add_action( 'woocommerce_admin_field_dgti_next', array( $this, 'field_next' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_dgti_next_number', array( $this, 'save_next' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_dgti_next_an', array( $this, 'save_next' ), 10, 3 );
		add_action( 'woocommerce_update_options_' . $this->id, array( $this, 'after_save' ), 20 );
	}

	/**
	 * Option id of one key inside dgti_settings.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function o( $key ) {
		return DGTI_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Tax classes for the GST-free list.
	 *
	 * @return array<string,string>
	 */
	private function tax_classes() {
		$out = array( 'standard' => __( 'Standard rate', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
		foreach ( WC_Tax::get_tax_classes() as $name ) {
			$out[ sanitize_title( $name ) ] = $name;
		}
		return $out;
	}

	/**
	 * Order statuses for the triggers.
	 *
	 * @return array<string,string>
	 */
	private function statuses() {
		$out = array();
		foreach ( wc_get_order_statuses() as $k => $v ) {
			$k = 0 === strpos( $k, 'wc-' ) ? substr( $k, 3 ) : $k;
			if ( in_array( $k, array( 'pending', 'cancelled', 'failed', 'refunded', 'checkout-draft' ), true ) ) {
				continue;
			}
			$out[ $k ] = $v;
		}
		return $out;
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	public function get_settings_for_default_section() {
		$d = DGTI_Settings::defaults();
		return array(
			array(
				'title' => __( 'Your business', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Printed at the top of every tax invoice. Each document keeps the details it was issued with, so later changes here do not alter documents already issued.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => 'dgti_business',
			),
			array(
				'title'       => __( 'Business name', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'          => $this->o( 'seller_name' ),
				'type'        => 'text',
				'default'     => $d['seller_name'],
				'placeholder' => get_bloginfo( 'name' ),
				'desc_tip'    => __( 'Legal or trading name. Empty = the site title.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'       => __( 'ABN', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'          => $this->o( 'seller_abn' ),
				'type'        => 'text',
				'default'     => $d['seller_abn'],
				'placeholder' => '12 345 678 901',
				'desc'        => __( 'Required on a tax invoice. Checked with the ABN check digits when you save.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Address', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'seller_address' ),
				'type'    => 'textarea',
				'default' => $d['seller_address'],
				'css'     => 'min-height:70px;',
			),
			array(
				'title'   => __( 'Phone', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'seller_phone' ),
				'type'    => 'text',
				'default' => $d['seller_phone'],
			),
			array(
				'title'   => __( 'Email', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'seller_email' ),
				'type'    => 'email',
				'default' => $d['seller_email'],
				'desc'    => __( 'Optional. Printed on the documents only.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Website', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'seller_website' ),
				'type'    => 'text',
				'default' => $d['seller_website'],
			),
			array(
				'title' => __( 'Logo', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => $this->o( 'logo_id' ),
				'type'  => 'dgti_logo',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dgti_business',
			),

			array(
				'title' => __( 'GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'This plugin prints what your store charged. Your tax settings and what you sell decide the GST; check them with your accountant.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => 'dgti_gst',
			),
			array(
				'title'    => __( 'Registered for GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'gst_registered' ),
				'type'     => 'checkbox',
				'default'  => $d['gst_registered'],
				'desc'     => __( 'The business is registered for GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'desc_tip' => __( 'Untick if it is not: documents are then headed "Invoice", show no GST and say that no GST has been charged.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'    => __( 'GST amounts come from', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'gst_source' ),
				'type'     => 'select',
				'default'  => $d['gst_source'],
				'options'  => array(
					'auto'  => __( 'Automatic: WooCommerce taxes when they are enabled, otherwise one eleventh', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'woo'   => __( 'WooCommerce tax lines', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'fixed' => __( 'One eleventh of each taxable price (prices include GST, taxes off in WooCommerce)', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				),
				'desc_tip' => __( 'Use "one eleventh" only when your prices already include 10% GST and WooCommerce taxes are switched off.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'    => __( 'GST-free tax classes', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'gst_free_classes' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'default'  => $d['gst_free_classes'],
				'options'  => $this->tax_classes(),
				'desc_tip' => __( 'One-eleventh mode only: products and fees in these tax classes are GST-free. Products with tax status "None" are always GST-free.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Shipping', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'shipping_taxable' ),
				'type'    => 'checkbox',
				'default' => $d['shipping_taxable'],
				'desc'    => __( 'Shipping includes GST (one-eleventh mode)', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Unit prices', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'price_display' ),
				'type'    => 'select',
				'default' => $d['price_display'],
				'options' => array(
					'inc' => __( 'Show unit prices including GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
					'ex'  => __( 'Show unit prices excluding GST', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				),
			),
			array(
				'title'       => __( 'Customer ABN meta key', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'          => $this->o( 'buyer_abn_meta' ),
				'type'        => 'text',
				'default'     => $d['buyer_abn_meta'],
				'placeholder' => '_billing_abn',
				'desc'        => __( 'The customer ABN is read from Demfilz ABN Validation automatically. If another plugin stores it, enter that order meta key.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dgti_gst',
			),

			array(
				'title' => __( 'Numbering and issuing', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Each order gets one invoice number, once. Numbers are never reused. Put {year} in a prefix to restart numbering each year.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => 'dgti_numbers',
			),
			array(
				'title'   => __( 'Invoice prefix', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'prefix' ),
				'type'    => 'text',
				'default' => $d['prefix'],
			),
			array(
				'title' => __( 'Next invoice number', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => 'dgti_next_number',
				'type'  => 'dgti_next',
				'doc'   => 'invoice',
			),
			array(
				'title'   => __( 'Adjustment note prefix', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'an_prefix' ),
				'type'    => 'text',
				'default' => $d['an_prefix'],
			),
			array(
				'title' => __( 'Next adjustment note number', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'    => 'dgti_next_an',
				'type'  => 'dgti_next',
				'doc'   => 'adjustment',
			),
			array(
				'title'             => __( 'Digits', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'                => $this->o( 'pad' ),
				'type'              => 'number',
				'default'           => $d['pad'],
				'custom_attributes' => array(
					'min' => 1,
					'max' => 12,
				),
				'desc_tip'          => __( 'Zero padding: 5 gives INV-00042.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'    => __( 'Issue the invoice when an order is', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'triggers' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'default'  => $d['triggers'],
				'options'  => $this->statuses(),
				'desc_tip' => __( 'On hold covers bank transfer orders, so the customer gets an invoice to pay. You can also issue an invoice by hand from the order screen.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'    => __( 'Attach to emails', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'emails' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'default'  => $d['emails'],
				'options'  => DGTI_Emails::choices(),
				'desc_tip' => __( 'The refunded order email carries the adjustment note of that refund.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dgti_numbers',
			),

			array(
				'title' => __( 'Document content', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'dgti_content',
			),
			array(
				'title'    => __( 'How to pay', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'payment_details' ),
				'type'     => 'textarea',
				'default'  => $d['payment_details'],
				'css'      => 'min-height:70px;',
				'desc_tip' => __( 'Bank account, BPAY or other payment details. Printed only while an invoice has a balance due.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Footer note', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'      => $this->o( 'footer' ),
				'type'    => 'textarea',
				'default' => $d['footer'],
				'css'     => 'min-height:60px;',
			),
			array(
				'title'         => __( 'Show', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'            => $this->o( 'show_sku' ),
				'type'          => 'checkbox',
				'default'       => $d['show_sku'],
				'desc'          => __( 'Product SKUs', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'checkboxgroup' => 'start',
			),
			array(
				'id'            => $this->o( 'show_ship_to' ),
				'type'          => 'checkbox',
				'default'       => $d['show_ship_to'],
				'desc'          => __( 'Delivery address when it differs from the billing address', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'checkboxgroup' => '',
			),
			array(
				'id'            => $this->o( 'show_email' ),
				'type'          => 'checkbox',
				'default'       => $d['show_email'],
				'desc'          => __( 'Customer email address', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'checkboxgroup' => '',
			),
			array(
				'id'            => $this->o( 'show_phone' ),
				'type'          => 'checkbox',
				'default'       => $d['show_phone'],
				'desc'          => __( 'Customer phone number', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'checkboxgroup' => 'end',
			),
			array(
				'title'    => __( 'Uninstall', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'id'       => $this->o( 'delete_data' ),
				'type'     => 'checkbox',
				'default'  => $d['delete_data'],
				'desc'     => __( 'Delete every issued document and these settings when the plugin is deleted', 'demfilz-gst-tax-invoices-for-woocommerce' ),
				'desc_tip' => __( 'Leave this off: businesses must generally keep tax records for five years.', 'demfilz-gst-tax-invoices-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dgti_content',
			),
		);
	}

	/**
	 * Logo picker field.
	 *
	 * @param array $field Field.
	 * @return void
	 */
	public function field_logo( $field ) {
		$id  = (int) DGTI_Settings::get( 'logo_id' );
		$src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		?>
		<tr>
			<th scope="row" class="titledesc"><label for="dgti-logo-id"><?php echo esc_html( $field['title'] ); ?></label></th>
			<td class="forminp dgti-logo-field">
				<input type="hidden" id="dgti-logo-id" name="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( (string) $id ); ?>">
				<div class="dgti-logo-preview">
					<?php if ( $src ) : ?>
						<img src="<?php echo esc_url( $src ); ?>" alt="">
					<?php endif; ?>
				</div>
				<button type="button" class="button dgti-logo-pick"><?php esc_html_e( 'Choose image', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></button>
				<button type="button" class="button-link dgti-logo-clear"<?php echo $id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></button>
				<p class="description"><?php esc_html_e( 'JPEG or PNG works best. Shown up to 55 mm wide and 20 mm high.', 'demfilz-gst-tax-invoices-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Next number field: shows the series and lets staff move it forward only.
	 *
	 * @param array $field Field.
	 * @return void
	 */
	public function field_next( $field ) {
		$type   = 'adjustment' === $field['doc'] ? 'adjustment' : 'invoice';
		$series = DGTI_Settings::series( $type );
		$next   = DGTI_Store::next_seq( $type, $series );
		?>
		<tr>
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo esc_html( $field['title'] ); ?></label></th>
			<td class="forminp">
				<input type="number" min="<?php echo esc_attr( (string) $next ); ?>" step="1" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>[value]" value="<?php echo esc_attr( (string) $next ); ?>" class="small-text dgti-next">
				<input type="hidden" name="<?php echo esc_attr( $field['id'] ); ?>[shown]" value="<?php echo esc_attr( (string) $next ); ?>">
				<p class="description">
					<?php
					/* translators: %s: example number. */
					echo esc_html( sprintf( __( 'The next one will be %s. It can move forward (to follow on from another system) but never back.', 'demfilz-gst-tax-invoices-for-woocommerce' ), DGTI_Store::format_number( $series, $next ) ) );
					?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save a next-number field into the floors option; return null so WooCommerce stores nothing.
	 *
	 * @param mixed $value     Sanitised value.
	 * @param array $option    Field.
	 * @param mixed $raw_value Raw value.
	 * @return null
	 */
	public function save_next( $value, $option, $raw_value ) {
		$type  = 'dgti_next_an' === $option['id'] ? 'adjustment' : 'invoice';
		$raw   = is_array( $raw_value ) ? $raw_value : array();
		$want  = isset( $raw['value'] ) ? (int) $raw['value'] : 0;
		$shown = isset( $raw['shown'] ) ? (int) $raw['shown'] : 0;
		// Only a number the user changed is applied (in after_save(), once a prefix changed in the
		// same save is stored); an untouched field never moves anything.
		if ( $want > 0 && $want !== $shown ) {
			$this->wanted_next[ $type ] = $want;
		}
		return null;
	}

	/**
	 * Next numbers posted in this save, applied after the settings are stored.
	 *
	 * @var array<string,int>
	 */
	private $wanted_next = array();

	/**
	 * Apply posted next numbers to the (possibly new) series.
	 *
	 * @return void
	 */
	private function apply_next() {
		foreach ( $this->wanted_next as $type => $wanted ) {
			if ( $wanted <= 0 ) {
				continue;
			}
			$series = DGTI_Settings::series( $type );
			if ( ! DGTI_Store::set_next( $type, $series, $wanted ) ) {
				WC_Admin_Settings::add_error( __( 'A next number cannot go back to a number already used or passed. It was left unchanged.', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
			}
		}
		$this->wanted_next = array();
	}

	/**
	 * Checks after saving.
	 *
	 * @return void
	 */
	public function after_save() {
		DGTI_Settings::flush();
		$all = get_option( DGTI_Settings::OPTION, array() );
		if ( is_array( $all ) ) {
			$all['logo_id'] = absint( $all['logo_id'] ?? 0 );
			$all['pad']     = max( 1, min( 12, (int) ( $all['pad'] ?? 5 ) ) );
			$abn            = dgti_abn_digits( (string) ( $all['seller_abn'] ?? '' ) );
			if ( '' !== $abn ) {
				$all['seller_abn'] = dgti_abn_format( $abn );
			}
			update_option( DGTI_Settings::OPTION, $all );
			DGTI_Settings::flush();
		}
		if ( DGTI_Settings::series( 'invoice' ) === DGTI_Settings::series( 'adjustment' ) ) {
			$all              = get_option( DGTI_Settings::OPTION, array() );
			$all['an_prefix'] = 'AN-' === (string) ( $all['prefix'] ?? '' ) ? 'ADJ-' : 'AN-';
			update_option( DGTI_Settings::OPTION, $all );
			DGTI_Settings::flush();
			/* translators: %s: the prefix used instead. */
			WC_Admin_Settings::add_error( sprintf( __( 'Adjustment notes need a prefix of their own, so their numbers never match an invoice number. The adjustment note prefix is now %s.', 'demfilz-gst-tax-invoices-for-woocommerce' ), $all['an_prefix'] ) );
		}
		$this->apply_next();
		$abn = (string) DGTI_Settings::get( 'seller_abn' );
		if ( '' !== $abn && ! dgti_abn_is_valid( $abn ) ) {
			WC_Admin_Settings::add_error( __( 'The ABN does not pass the ABN check digit test. Check it for a typo.', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
		} elseif ( '' === $abn && DGTI_Settings::registered() ) {
			WC_Admin_Settings::add_error( __( 'Add your ABN: a tax invoice must show it.', 'demfilz-gst-tax-invoices-for-woocommerce' ) );
		}
	}
}
