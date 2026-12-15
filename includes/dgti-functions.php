<?php
/**
 * Small helpers: ABN check digits, money and text for the PDF.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keep only the digits of an ABN.
 *
 * @param string $abn Raw value.
 * @return string
 */
function dgti_abn_digits( $abn ) {
	return preg_replace( '/\D+/', '', (string) $abn );
}

/**
 * Whether an ABN passes the Australian Business Register check digit test.
 *
 * Subtract 1 from the first digit, multiply each digit by its weight, and the sum must divide by 89.
 *
 * @param string $abn ABN in any format.
 * @return bool
 */
function dgti_abn_is_valid( $abn ) {
	$d = dgti_abn_digits( $abn );
	if ( 11 !== strlen( $d ) || '0' === $d[0] ) {
		return false;
	}
	$weights = array( 10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19 );
	$sum     = 0;
	for ( $i = 0; $i < 11; $i++ ) {
		$n    = (int) $d[ $i ] - ( 0 === $i ? 1 : 0 );
		$sum += $n * $weights[ $i ];
	}
	return 0 === $sum % 89;
}

/**
 * Format an ABN as 12 345 678 901. Anything that is not 11 digits comes back trimmed and unchanged.
 *
 * @param string $abn ABN.
 * @return string
 */
function dgti_abn_format( $abn ) {
	$d = dgti_abn_digits( $abn );
	if ( 11 !== strlen( $d ) ) {
		return trim( (string) $abn );
	}
	return substr( $d, 0, 2 ) . ' ' . substr( $d, 2, 3 ) . ' ' . substr( $d, 5, 3 ) . ' ' . substr( $d, 8, 3 );
}

/**
 * Round a money amount to the store's decimals.
 *
 * @param float $amount Amount.
 * @return float
 */
function dgti_round( $amount ) {
	return round( (float) $amount, wc_get_price_decimals() );
}

/**
 * Format money as plain text (no HTML) for the PDF, CSV and screens: -$1,234.50.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code; empty = store currency.
 * @return string
 */
function dgti_money( $amount, $currency = '' ) {
	$amount   = (float) $amount;
	$decimals = wc_get_price_decimals();
	$symbol   = html_entity_decode( get_woocommerce_currency_symbol( $currency ? $currency : get_woocommerce_currency() ), ENT_QUOTES, 'UTF-8' );
	$number   = number_format( abs( $amount ), $decimals, wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
	$neg      = $amount < 0 && abs( $amount ) >= pow( 10, -$decimals ) / 2;
	$pos      = get_option( 'woocommerce_currency_pos', 'left' );
	switch ( $pos ) {
		case 'right':
			$text = $number . $symbol;
			break;
		case 'left_space':
			$text = $symbol . ' ' . $number;
			break;
		case 'right_space':
			$text = $number . ' ' . $symbol;
			break;
		default:
			$text = $symbol . $number;
	}
	return ( $neg ? '-' : '' ) . $text;
}

/**
 * Turn any WordPress text (may hold HTML or entities) into plain UTF-8 text on one line or several.
 *
 * @param string $text Text.
 * @return string
 */
function dgti_plain( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	return trim( $text );
}

/**
 * Convert UTF-8 text to Windows-1252 for the PDF core fonts.
 *
 * Characters Windows-1252 cannot hold become their closest ASCII form where one is known, else "?".
 * Never returns false.
 *
 * @param string $text UTF-8 text.
 * @return string
 */
function dgti_cp1252( $text ) {
	$text = (string) $text;
	if ( '' === $text || ! preg_match( '/[\x80-\xFF]/', $text ) ) {
		return $text;
	}
	if ( ! preg_match( '//u', $text ) ) {
		// Not valid UTF-8: keep the ASCII part only.
		return preg_replace( '/[\x80-\xFF]/', '?', $text );
	}
	// A few common characters outside Windows-1252, mapped to readable ASCII first.
	$text = strtr(
		$text,
		array(
			"\u{2212}" => '-',
			"\u{2010}" => '-',
			"\u{2011}" => '-',
			"\u{00A0}" => ' ',
			"\u{202F}" => ' ',
			"\u{2009}" => ' ',
			"\u{2192}" => '->',
			"\u{2713}" => 'v',
		)
	);
	$out  = '';
	if ( function_exists( 'mb_convert_encoding' ) && function_exists( 'mb_substitute_character' ) ) {
		$prev = mb_substitute_character();
		mb_substitute_character( 0x3F );
		$out = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		mb_substitute_character( $prev );
		if ( is_string( $out ) && '' !== $out ) {
			return $out;
		}
	}
	// Fallback without mbstring: walk the code points by hand.
	$map   = array(
		0x20AC => 0x80,
		0x201A => 0x82,
		0x0192 => 0x83,
		0x201E => 0x84,
		0x2026 => 0x85,
		0x2020 => 0x86,
		0x2021 => 0x87,
		0x02C6 => 0x88,
		0x2030 => 0x89,
		0x0160 => 0x8A,
		0x2039 => 0x8B,
		0x0152 => 0x8C,
		0x017D => 0x8E,
		0x2018 => 0x91,
		0x2019 => 0x92,
		0x201C => 0x93,
		0x201D => 0x94,
		0x2022 => 0x95,
		0x2013 => 0x96,
		0x2014 => 0x97,
		0x02DC => 0x98,
		0x2122 => 0x99,
		0x0161 => 0x9A,
		0x203A => 0x9B,
		0x0153 => 0x9C,
		0x017E => 0x9E,
		0x0178 => 0x9F,
	);
	$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
	foreach ( (array) $chars as $ch ) {
		$cp = dgti_codepoint( $ch );
		if ( $cp < 0x80 ) {
			$out .= $ch;
		} elseif ( isset( $map[ $cp ] ) ) {
			$out .= chr( $map[ $cp ] );
		} elseif ( $cp >= 0xA0 && $cp <= 0xFF ) {
			$out .= chr( $cp );
		} else {
			$out .= '?';
		}
	}
	return $out;
}

/**
 * Code point of one UTF-8 character.
 *
 * @param string $ch One character.
 * @return int
 */
function dgti_codepoint( $ch ) {
	$b = array_values( (array) unpack( 'C*', $ch ) );
	$n = count( $b );
	if ( 1 === $n ) {
		return $b[0];
	}
	if ( 2 === $n ) {
		return ( ( $b[0] & 0x1F ) << 6 ) | ( $b[1] & 0x3F );
	}
	if ( 3 === $n ) {
		return ( ( $b[0] & 0x0F ) << 12 ) | ( ( $b[1] & 0x3F ) << 6 ) | ( $b[2] & 0x3F );
	}
	return ( ( $b[0] & 0x07 ) << 18 ) | ( ( $b[1] & 0x3F ) << 12 ) | ( ( $b[2] & 0x3F ) << 6 ) | ( $b[3] & 0x3F );
}

/**
 * Write a line to the WooCommerce log under this plugin's source.
 *
 * @param string $message Message.
 * @param string $level   Level.
 * @return void
 */
function dgti_log( $message, $level = 'error' ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->log( $level, $message, array( 'source' => 'demfilz-gst-tax-invoices' ) );
	}
}
