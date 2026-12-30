<?php

/**
 * Tests for the labels of the search form fields.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3813
 */
class BBP_Tests_Common_Search_Form_Labels extends BBP_UnitTestCase {

	/**
	 * Search labels stay available to screen readers.
	 *
	 * @dataProvider data_search_forms
	 *
	 * @param string $template Template name after "form-".
	 * @param string $field_id ID of the search field.
	 *
	 * @return void
	 */
	public function test_search_label_is_not_removed_from_screen_readers( $template, $field_id ) {
		add_filter( 'bbp_allow_search', '__return_true' );

		ob_start();
		require BBP_PLUGIN_DIR . 'templates/default/bbpress/form-' . $template . '.php';
		$html = ob_get_clean();

		$this->assertStringContainsString( '<label class="screen-reader-text" for="' . $field_id . '">', $html );
		$this->assertStringContainsString( 'id="' . $field_id . '"', $html );
	}

	/**
	 * Data provider for the search forms.
	 *
	 * @return array[]
	 */
	public static function data_search_forms() {
		return array(
			array( 'search', 'bbp_search' ),
			array( 'forum-search', 'fs' ),
			array( 'topic-search', 'ts' ),
			array( 'reply-search', 'rs' ),
		);
	}
}
