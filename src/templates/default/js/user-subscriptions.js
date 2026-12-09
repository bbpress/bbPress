/**
 * Keep the subscription choices in sync with Everything.
 *
 * @package bbPress
 */

jQuery( function( $ ) {
	var $form       = $( '#user_subscriptions' ),
		$everything = $form.find( 'input[name="bbp_subscription_all"]' ),
		$choices    = $form.find( '.bbp-subscription-subtype' ),
		previous    = [];

	if ( ! $form.length ) {
		return;
	}

	$everything.on( 'change', function() {
		if ( this.checked ) {
			previous = $choices.map( function() {
				return this.checked;
			} ).get();

			$choices.prop( 'checked', true ).prop( 'disabled', true );
		} else {
			$choices.each( function( index ) {
				this.checked  = previous[ index ] || false;
				this.disabled = false;
			} );
		}
	} );

	if ( $everything.prop( 'checked' ) ) {
		$everything.trigger( 'change' );
	}
} );
