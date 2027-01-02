<?php

/**
 * Tests for the label of closed topics.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3818
 */
class BBP_Tests_Common_Closed_Topic_Label extends BBP_UnitTestCase {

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
	 * Closed topics say so in words, and open topics do not.
	 *
	 * @return void
	 */
	public function test_only_closed_topics_have_a_closed_label() {
		$forum_id = $this->factory->forum->create();
		$open     = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$closed   = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );

		bbp_close_topic( $closed );

		$rows = $this->render_topic_rows( $forum_id );

		$this->assertStringContainsString( 'bbp-topic-closed-label', $rows[ $closed ] );
		$this->assertStringNotContainsString( 'bbp-topic-closed-label', $rows[ $open ] );
	}
}
