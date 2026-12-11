/**
 * Open and close search forms on user profile lists.
 *
 * @package bbPress
 */

jQuery( function( $ ) {
	var $searches = $( '#bbpress-forums details.bbp-profile-search' );

	if ( ! $searches.length ) {
		return;
	}

	$searches.children( 'summary' ).on( 'click', function() {
		$( this.parentNode ).data( 'bbpFocusSearch', ! this.parentNode.open );
	} );

	$searches.on( 'toggle', function() {
		var $search = $( this );

		if ( this.open && $search.data( 'bbpFocusSearch' ) ) {
			$search.find( 'input[type="text"]' ).trigger( 'focus' );
		}

		$search.removeData( 'bbpFocusSearch' );
	} );

	$( document ).on( 'click', function( event ) {
		$searches.filter( '[open]' ).each( function() {
			if ( ! this.contains( event.target ) ) {
				this.open = false;
			}
		} );
	} );

	$( document ).on( 'keydown', function( event ) {
		if ( 27 !== event.which ) {
			return;
		}

		$searches.filter( '[open]' ).each( function() {
			if ( this.contains( document.activeElement ) ) {
				$( this ).children( 'summary' ).trigger( 'focus' );
			}

			this.open = false;
		} );
	} );
} );
