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
	 * The last page with one item names that item in the singular.
	 *
	 * @covers ::bbp_get_topic_pagination_count
	 *
	 * @dataProvider data_single_item_page
	 *
	 * @param bool   $lead_topic Whether the lead topic is shown apart from the replies.
	 * @param string $expected   Expected pagination text.
	 *
	 * @return void
	 */
	public function test_last_page_with_one_item( $lead_topic, $expected ) {
		add_filter( 'bbp_show_lead_topic', $lead_topic ? '__return_true' : '__return_false' );
		add_filter( 'bbp_thread_replies', '__return_false' );

		bbpress()->reply_query                 = new WP_Query();
		bbpress()->reply_query->paged          = 2;
		bbpress()->reply_query->posts_per_page = 10;
		bbpress()->reply_query->found_posts    = 11;
		bbpress()->reply_query->post_count     = 1;

		$this->assertSame( $expected, bbp_get_topic_pagination_count() );
	}

	/**
	 * Data provider for the single item page.
	 *
	 * @return array[]
	 */
	public function data_single_item_page() {
		return array(
			'replies only'     => array( true, 'Viewing reply 11 (of 11 total)' ),
			'topic as a post'  => array( false, 'Viewing post 11 (of 11 total)' ),
		);
	}
}
