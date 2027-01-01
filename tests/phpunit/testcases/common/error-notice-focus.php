<?php

/**
 * Tests for moving focus to form errors.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3817
 */
class BBP_Tests_Common_Error_Notice_Focus extends BBP_UnitTestCase {

	/**
	 * Errors are marked, and the script that focuses them is loaded.
	 *
	 * @return void
	 */
	public function test_errors_are_marked_and_their_script_is_enqueued() {
		$bbp         = bbpress();
		$old_errors  = $bbp->errors;
		$old_scripts = isset( $GLOBALS['wp_scripts'] ) ? $GLOBALS['wp_scripts'] : null;

		if ( ! class_exists( 'BBP_Default' ) ) {
			require BBP_PLUGIN_DIR . 'templates/default/bbpress-functions.php';
		}

		$theme = new BBP_Default();

		try {
			$bbp->errors           = new WP_Error();
			$GLOBALS['wp_scripts'] = null;

			$theme->enqueue_scripts();
			$this->assertFalse( wp_script_is( 'bbpress-notices', 'enqueued' ) );

			bbp_add_error( 'test', 'Test error' );

			ob_start();
			bbp_template_notices();
			$this->assertStringContainsString( 'data-bbp-errors', ob_get_clean() );

			$theme->enqueue_scripts();
			$this->assertTrue( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		} finally {
			$bbp->errors           = $old_errors;
			$GLOBALS['wp_scripts'] = $old_scripts;
		}
	}
}
