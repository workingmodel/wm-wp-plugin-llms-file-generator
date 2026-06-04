jQuery( function ( $ ) {
	// Toggle taxonomy checklist visibility.
	$( '#wm-llms-include-taxonomies' ).on( 'change', function () {
		$( '#wm-llms-taxonomy-list' ).toggle( this.checked );
	} );

	// Toggle max-length field visibility when generate_full changes.
	$( '#wm-llms-generate-full' ).on( 'change', function () {
		$( '#wm-llms-full-max-length-row' ).toggle( this.checked );
	} );

	var $btn    = $( '#wm-llms-generate-btn' );
	var $status = $( '#wm-llms-generate-status' );

	$btn.on( 'click', function () {
		$btn.prop( 'disabled', true ).text( wmLlms.strings.generating );
		$status.removeClass( 'is-error is-success' ).text( '' );

		$.post( wmLlms.ajaxUrl, {
			action: 'wm_llms_generate_now',
			nonce:  wmLlms.nonce,
		} )
		.done( function ( response ) {
			if ( response.success ) {
				$status.addClass( 'is-success' ).text( wmLlms.strings.success );
			} else {
				$status.addClass( 'is-error' ).text( response.data.message || wmLlms.strings.error );
			}
		} )
		.fail( function () {
			$status.addClass( 'is-error' ).text( wmLlms.strings.error );
		} )
		.always( function () {
			$btn.prop( 'disabled', false ).text( wmLlms.strings.generate );
		} );
	} );
} );
