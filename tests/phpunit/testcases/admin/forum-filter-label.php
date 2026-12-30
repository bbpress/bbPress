<?php

/**
 * Tests for the forum filter on the Topics and Replies screens.
 *
 * @group admin
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3814
 */
class BBP_Tests_Admin_Forum_Filter_Label extends BBP_UnitTestCase {

	/**
	 * The forum dropdown has a label.
	 *
	 * @dataProvider data_list_tables
	 *
	 * @param string $class_name Admin class name.
	 * @param string $file       Admin file name.
	 *
	 * @return void
	 */
	public function test_forum_dropdown_has_a_label( $class_name, $file ) {
		require_once BBP_PLUGIN_DIR . 'includes/admin/' . $file;

		$admin = ( new ReflectionClass( $class_name ) )->newInstanceWithoutConstructor();

		ob_start();
		$admin->filter_dropdown();
		$html = ob_get_clean();

		$this->assertStringContainsString( '<label class="screen-reader-text" for="bbp_forum_id">Forum</label>', $html );
		$this->assertStringContainsString( '<select name="bbp_forum_id" id="bbp_forum_id"', $html );
	}

	/**
	 * Data provider for the two admin screens.
	 *
	 * @return array[]
	 */
	public static function data_list_tables() {
		return array(
			'topics'  => array( 'BBP_Topics_Admin', 'topics.php' ),
			'replies' => array( 'BBP_Replies_Admin', 'replies.php' ),
		);
	}
}
