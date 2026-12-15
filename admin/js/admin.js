/* Demfilz GST Tax Invoices: logo picker on the settings tab. */
( function ( $ ) {
	'use strict';

	var l10n = window.dgtiAdminL10n || {};
	var frame = null;

	$( document ).on( 'click', '.dgti-logo-pick', function ( e ) {
		e.preventDefault();
		var $cell = $( this ).closest( '.dgti-logo-field' );
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		frame = window.wp.media( {
			title: l10n.choose || '',
			button: { text: l10n.use || '' },
			library: { type: [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ] },
			multiple: false
		} );
		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			var url = ( file.sizes && file.sizes.medium ) ? file.sizes.medium.url : file.url;
			$cell.find( '#dgti-logo-id' ).val( file.id );
			$cell.find( '.dgti-logo-preview' ).empty().append( $( '<img alt="">' ).attr( 'src', url ) );
			$cell.find( '.dgti-logo-clear' ).prop( 'hidden', false );
		} );
		frame.open();
	} );

	$( document ).on( 'click', '.dgti-logo-clear', function ( e ) {
		e.preventDefault();
		var $cell = $( this ).closest( '.dgti-logo-field' );
		$cell.find( '#dgti-logo-id' ).val( '0' );
		$cell.find( '.dgti-logo-preview' ).empty();
		$( this ).prop( 'hidden', true );
	} );
}( jQuery ) );
