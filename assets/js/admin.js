jQuery( function ( $ ) {
	// Toggle taxonomy checklist visibility.
	$( '#wm-llm-include-taxonomies' ).on( 'change', function () {
		$( '#wm-llm-taxonomy-list' ).toggle( this.checked );
	} );

	// Toggle max-length field visibility when generate_full changes.
	$( '#wm-llm-generate-full' ).on( 'change', function () {
		$( '#wm-llm-full-max-length-row' ).toggle( this.checked );
	} );

	var $btn    = $( '#wm-llm-generate-btn' );
	var $status = $( '#wm-llm-generate-status' );

	$btn.on( 'click', function () {
		$btn.prop( 'disabled', true ).text( wmLlm.strings.generating );
		$status.removeClass( 'is-error is-success' ).text( '' );

		$.post( wmLlm.ajaxUrl, {
			action: 'wm_llm_generate_now',
			nonce:  wmLlm.nonce,
		} )
		.done( function ( response ) {
			if ( response.success ) {
				$status.addClass( 'is-success' ).text( wmLlm.strings.success );
			} else {
				$status.addClass( 'is-error' ).text( response.data.message || wmLlm.strings.error );
			}
		} )
		.fail( function () {
			$status.addClass( 'is-error' ).text( wmLlm.strings.error );
		} )
		.always( function () {
			$btn.prop( 'disabled', false ).text( wmLlm.strings.generate );
		} );
	} );
} );
