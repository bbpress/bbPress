<?php

/**
 * Tests for the field labels of the split topic and move reply forms.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3815
 */
class BBP_Tests_Common_Split_Move_Labels extends BBP_UnitTestCase {

	/**
	 * Every title field and topic dropdown has a label.
	 *
	 * @dataProvider data_forms
	 *
	 * @param string $template Template name after "form-".
	 * @param string $prefix   Field ID prefix.
	 *
	 * @return void
	 */
	public function test_title_field_and_topic_dropdown_are_labelled( $template, $prefix ) {
		$bbp             = bbpress();
		$old_topic_id    = $bbp->current_topic_id;
		$old_reply_id    = $bbp->current_reply_id;
		$old_topic_query = $bbp->topic_query;
		$old_user_id     = get_current_user_id();
		$old_get         = $_GET;

		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		$this->set_current_user( $user_id );

		$forum_id = $this->factory->forum->create();
		$meta     = array( 'forum_id' => $forum_id );
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => $meta ) );
		$this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => $meta ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'reply_meta' => $meta + array( 'topic_id' => $topic_id ) ) );

		$bbp->current_topic_id = $topic_id;
		$bbp->current_reply_id = $reply_id;
		$_GET['reply_id']      = $reply_id;

		if ( 'topic-split' === $template ) {
			add_filter( 'bbp_is_topic_split', '__return_true' );
			add_filter( 'bbp_is_topic_edit', '__return_true' );
		} else {
			add_filter( 'bbp_is_reply_move', '__return_true' );
			add_filter( 'bbp_is_reply_edit', '__return_true' );
		}

		ob_start();
		try {
			require BBP_PLUGIN_DIR . 'templates/default/bbpress/form-' . $template . '.php';
		} finally {
			$html                  = ob_get_clean();
			$bbp->current_topic_id = $old_topic_id;
			$bbp->current_reply_id = $old_reply_id;
			$bbp->topic_query      = $old_topic_query;
			$_GET                  = $old_get;
			$this->set_current_user( $old_user_id );
		}

		$this->assertStringContainsString( '<label for="' . $prefix . '_option_reply" id="' . $prefix . '_option_reply_label"', $html );
		$this->assertStringContainsString( 'id="' . $prefix . '_destination_title" aria-labelledby="' . $prefix . '_option_reply_label"', $html );
		$this->assertStringContainsString( '<label class="screen-reader-text" for="bbp_destination_topic">', $html );
		$this->assertStringContainsString( '<select name="bbp_destination_topic" id="bbp_destination_topic"', $html );
	}

	/**
	 * Data provider for the two forms.
	 *
	 * @return array[]
	 */
	public static function data_forms() {
		return array(
			'split topic' => array( 'topic-split', 'bbp_topic_split' ),
			'move reply'  => array( 'reply-move', 'bbp_reply_move' ),
		);
	}
}
