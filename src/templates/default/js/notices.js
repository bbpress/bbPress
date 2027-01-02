/**
 * Give keyboard focus to errors, for example after a form is submitted.
 *
 * @package bbPress
 */

window.addEventListener( 'load', function () {

	// Wait one tick, so a browser that scrolls to a URL anchor does it first
	window.setTimeout( function () {
		var errors = document.querySelector( '[data-bbp-errors]' );

		// Do not pull focus away from someone who is already using the page
		if ( errors && document.body === document.activeElement ) {
			errors.focus();
		}
	}, 100 );
} );
