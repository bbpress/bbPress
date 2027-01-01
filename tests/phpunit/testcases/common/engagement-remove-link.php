<?php

/**
 * Tests for the remove links of engagement lists.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3820
 */
class BBP_Tests_Common_Engagement_Remove_Link extends BBP_UnitTestCase {

	/**
	 * Render the topic loop template for every topic in a forum.
	 *
	 * @param int $forum_id Forum ID.
	 *
	 * @return array<int,string> Markup of each row, keyed by topic ID.
	 */
	private function render_topic_rows( $forum_id ) {
		$rows = array();

		bbp_has_topics( array( 'post_parent' => $forum_id, 'show_stickies' => false ) );

		while ( bbp_topics() ) {
			bbp_the_topic();

			ob_start();
			require BBP_PLUGIN_DIR . 'templates/default/bbpress/loop-single-topic.php';
			$rows[ bbp_get_topic_id() ] = ob_get_clean();
		}

		wp_reset_postdata();

		return $rows;
	}

	/**
	 * The remove symbol in engagement lists has a name in words.
	 *
	 * @dataProvider data_engagement_lists
	 *
	 * @param string $list Filter of the list page.
	 * @param string $add  Function that adds the engagement.
	 * @param string $name Expected name of the link.
	 *
	 * @return void
	 */
	public function test_remove_link_has_a_name( $list, $add, $name ) {
		$old_displayed = bbpress()->displayed_user;
		$user_id       = $this->factory->user->create();

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		add_filter( $list, '__return_true' );

		try {
			$forum_id = $this->factory->forum->create();
			$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );

			call_user_func( $add, $user_id, $topic_id );

			$rows = $this->render_topic_rows( $forum_id );

			$this->assertStringContainsString( '<span aria-hidden="true">&times;</span><span class="screen-reader-text">' . $name . '</span>', $rows[ $topic_id ] );
		} finally {
			bbpress()->displayed_user = $old_displayed;
		}
	}

	/**
	 * Data provider for the engagement lists.
	 *
	 * @return array[]
	 */
	public static function data_engagement_lists() {
		return array(
			array( 'bbp_is_favorites', 'bbp_add_user_favorite', 'Unfavorite' ),
			array( 'bbp_is_subscriptions', 'bbp_add_user_subscription', 'Unsubscribe' ),
		);
	}
}
