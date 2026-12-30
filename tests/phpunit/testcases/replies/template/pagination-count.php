<?php

/**
 * Tests for the topic pagination count text.
 *
 * @group replies
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3816
 */
class BBP_Tests_Replies_Template_Pagination_Count extends BBP_UnitTestCase {

	/**
	 * Single items use their position and multiple items keep their range.
	 *
	 * @covers ::bbp_get_topic_pagination_count
	 *
	 * @dataProvider data_pagination_counts
	 *
	 * @param bool   $lead_topic Whether the lead topic is shown apart from the replies.
	 * @param int    $count      Number of items on the final page.
	 * @param string $expected   Expected pagination text.
	 *
	 * @return void
	 */
	public function test_topic_pagination_count( $lead_topic, $count, $expected ) {
		$bbp       = bbpress();
		$old_query = $bbp->reply_query;
		$callback  = $lead_topic ? '__return_true' : '__return_false';

		add_filter( 'bbp_show_lead_topic', $callback );
		add_filter( 'bbp_thread_replies', '__return_false' );

		$bbp->reply_query                 = new WP_Query();
		$bbp->reply_query->paged          = 3;
		$bbp->reply_query->posts_per_page = 10;
		$bbp->reply_query->found_posts    = 20 + $count;
		$bbp->reply_query->post_count     = $count;

		try {
			$this->assertSame( $expected, bbp_get_topic_pagination_count() );
		} finally {
			remove_filter( 'bbp_show_lead_topic', $callback );
			remove_filter( 'bbp_thread_replies', '__return_false' );
			$bbp->reply_query = $old_query;
		}
	}

	/**
	 * Data provider for the last page of a topic.
	 *
	 * @return array[]
	 */
	public static function data_pagination_counts() {
		return array(
			'one reply' => array( true,  1, 'Viewing reply 21 (of 21 total)' ),
			'one post'  => array( false, 1, 'Viewing post 21 (of 21 total)' ),
			'replies'   => array( true,  2, 'Viewing 2 replies - 21 through 22 (of 22 total)' ),
			'posts'     => array( false, 2, 'Viewing 2 posts - 21 through 22 (of 22 total)' ),
		);
	}
}
