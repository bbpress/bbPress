jQuery( function( $ ) {
	var mode = $( '#bbp-delivery-mode input' ),
		links = $( '#bbp-delivery-link input' ),
		personal = links.filter( '[value="personal"]' ),
		groupTo = $( '#bbp-delivery-group-to' ),
		background = $( '#bbp-delivery-background' ),
		summary = $( '#bbp-delivery-summary' ),
		example = $( '.bbp-email-example' ),
		to = $( '#bbp-example-to' ),
		recipient = $( '#bbp-test-recipient' ),
		test = $( '#bbp-test-delivery' ),
		result = $( '#bbp-test-result' ),
		locked = mode.is( ':disabled' );

	function refresh() {
		var selected = mode.filter( ':checked' ).val(),
			group = 'group' === selected,
			timing = background.is( ':checked' ) ? 'background' : 'immediate';

		if ( group && personal.is( ':checked' ) ) {
			links.filter( '[value="shared"]' ).prop( 'checked', true );
		}

		personal.prop( 'disabled', locked || group );
		groupTo.prop( 'disabled', locked || ! group );
		to.text( group ? ( groupTo.val().trim() || groupTo.attr( 'placeholder' ) ) : to.data( 'member' ) );
		example.find( '[data-link]' ).each( function() {
			$( this ).prop( 'hidden', $( this ).data( 'link' ) !== links.filter( ':checked' ).val() );
		} );
		summary.add( example ).find( '[data-mode]' ).each( function() {
			$( this ).prop( 'hidden', $( this ).data( 'mode' ) !== selected );
		} );
		summary.find( '[data-timing]' ).each( function() {
			$( this ).prop( 'hidden', $( this ).data( 'timing' ) !== timing );
		} );
	}

	mode.add( background ).add( links ).on( 'change', refresh );
	groupTo.on( 'input', refresh );
	refresh();

	recipient.on( 'input', function() {
		result.text( '' );
	} ).on( 'keydown', function( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			test.trigger( 'click' );
		}
	} );

	test.on( 'click', function() {
		if ( test.prop( 'disabled' ) || ! recipient[ 0 ].reportValidity() ) {
			return;
		}

		recipient.prop( 'readOnly', true );
		test.prop( 'disabled', true );
		result.text( '' );
		$.post( ajaxurl, {
			action: 'bbp_test_delivery',
			recipient: recipient.val(),
			_ajax_nonce: test.data( 'nonce' ),
			link: links.filter( ':checked' ).val()
		} ).done( function( response ) {
			result.text( response.data || test.data( 'error' ) );
		} ).fail( function() {
			result.text( test.data( 'error' ) );
		} ).always( function() {
			recipient.prop( 'readOnly', false );
			test.prop( 'disabled', false );
		} );
	} );
} );
