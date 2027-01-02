/**
 * Give keyboard focus to errors after a form is submitted.
 *
 * @package bbPress
 */

( function bbpNotices() {
	function bbpFocusErrors() {
		var errors = document.querySelector( '[data-bbp-errors]' );

		// Preserve focus if someone is already using the page
		if ( errors && document.body === document.activeElement ) {
			errors.focus();
		}
	}

	function bbpScheduleErrorFocus() {
		// Allow fragment scrolling to finish before focusing the notice
		window.setTimeout( bbpFocusErrors, 100 );
	}

	if ( 'complete' === document.readyState ) {
		bbpScheduleErrorFocus();
	} else {
		window.addEventListener( 'load', bbpScheduleErrorFocus, { once: true } );
	}
}() );
