<?php

/**
 * Tests for the `bbp_*_reply_*()` template functions.
 *
 * @group replies
 * @group template
 * @group reply
 */
class BBP_Tests_Replies_Template_Reply extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_reply_id
	 * @covers ::bbp_get_reply_id
	 */
	public function test_bbp_get_reply_id() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_id = bbp_get_reply_id( $r );
		$this->assertSame( $r, $reply_id );

		$filtered_id = null;
		$filter      = function( $id ) use ( &$filtered_id ) {
			$filtered_id = $id;
			return $id;
		};
		add_filter( 'bbp_get_reply_id', $filter );
		try {
			$this->assertSame( $r, bbp_get_reply_id( (string) $r ) );
			$this->assertSame( (string) $r, $filtered_id );
		} finally {
			remove_filter( 'bbp_get_reply_id', $filter );
		}

		$previous_query       = bbpress()->reply_query;
		bbpress()->reply_query = (object) array( 'in_the_loop' => true, 'post' => get_post( $r ) );
		try {
			$this->assertSame( $r, bbp_get_reply_id() );
			$this->assertSame( 0, bbp_get_reply_id( array( $r ) ) );
			$this->assertNull( bbp_get_reply( array() ) );
		} finally {
			bbpress()->reply_query = $previous_query;
		}
	}

	/**
	 * @covers ::bbp_get_reply
	 */
	public function test_bbp_get_reply() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$forum_id = $this->factory->forum->create();

		$this->assertSame( $reply_id, bbp_get_reply( $reply_id )->ID );
		$this->assertSame( $reply_id, bbp_get_reply( get_post( $reply_id ) )->ID );
		$this->assertSame( $reply_id, bbp_get_reply( $reply_id, ARRAY_A )['ID'] );
		$this->assertTrue( in_array( $reply_id, bbp_get_reply( $reply_id, ARRAY_N ), true ) );
		$this->assertNull( bbp_get_reply( $forum_id ) );
		$this->assertNull( bbp_get_reply( array( $reply_id ) ) );
		$this->assertNull( bbp_get_reply( array() ) );
		$this->assertNull( bbp_get_reply( 'not-a-reply-id' ) );
	}

	/**
	 * @covers ::bbp_reply_permalink
	 * @covers ::bbp_get_reply_permalink
	 */
	public function test_bbp_get_reply_permalink() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_permalink = bbp_get_reply_permalink( $r );

		$this->expectOutputString( $reply_permalink );
		bbp_reply_permalink( $r );

		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/?reply=' . bbp_get_reply_id( $r ), $reply_permalink );
	}

	/**
	 * @covers ::bbp_get_reply_permalink
	 * @covers ::bbp_get_reply_url
	 * @ticket 3794
	 */
	public function test_bbp_get_reply_url_keeps_missing_topic_base_available_to_filter() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$repair   = function( $url ) {
			$this->assertFalse( $url );
			return 'https://mapped.example.org/topic/#post-1';
		};

		add_filter( 'bbp_get_topic_permalink', '__return_false' );
		try {
			$this->assertFalse( bbp_get_reply_url( $reply_id ) );
			add_filter( 'bbp_get_reply_url', $repair );
			$this->assertSame( 'https://mapped.example.org/topic/#post-1', bbp_get_reply_url( $reply_id ) );
			remove_filter( 'bbp_get_reply_url', $repair );
		} finally {
			remove_filter( 'bbp_get_topic_permalink', '__return_false' );
			remove_filter( 'bbp_get_reply_url', $repair );
		}

		add_filter( 'bbp_get_reply_permalink', '__return_false' );
		try {
			$this->assertFalse( bbp_get_reply_permalink( $reply_id ) );
		} finally {
			remove_filter( 'bbp_get_reply_permalink', '__return_false' );
		}
	}

	/**
	 * @covers ::bbp_reply_url
	 * @covers ::bbp_get_reply_url
	 *
	 * @ticket BBP2845
	 */
	public function test_bbp_get_reply_url() {
		$f = $this->factory->forum->create();

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create_many( 7, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Store the original reply pagination option value.
		$default_reply_page = bbp_get_replies_per_page();

		// Lower the reply pagination value to test without so many replies.
		update_option( '_bbp_replies_per_page', 3 );

		// Reply menu position is unaltered when bbp_show_lead_topic() true.
		add_filter( 'bbp_show_lead_topic', '__return_true' );

		// 1st reply is on the first page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '#post-' . bbp_get_reply_id( $r[0] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[0] ) );

		// 2nd reply is on the first page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '#post-' . bbp_get_reply_id( $r[1] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[1] ) );

		// 3rd reply is on the first page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '#post-' . bbp_get_reply_id( $r[2] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[2] ) );

		// 4th reply is on the second page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[3] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[3] ) );

		// 5th reply is on the second page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[4] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[4] ) );

		// 6th reply is on the second page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[5] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[5] ) );

		// 7th reply is on the third page, 3 replies and 1 topic per page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=3#post-' . bbp_get_reply_id( $r[6] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[6] ) );

		// Remove the filter for WordPress < 4.0 compatibility.
		remove_filter( 'bbp_show_lead_topic', '__return_true' );

		// Reply menu position is bumped by 1 when bbp_show_lead_topic() false.
		add_filter( 'bbp_show_lead_topic', '__return_false' );

		// 1st reply is on the first page, 2 replies and 1 topic per first page.
		$reply_url = bbp_get_topic_permalink( $t ) . '#post-' . bbp_get_reply_id( $r[0] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[0] ) );

		// 2nd reply is on the first page, 2 replies and 1 topic per first page.
		$reply_url = bbp_get_topic_permalink( $t ) . '#post-' . bbp_get_reply_id( $r[1] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[1] ) );

		// 3rd reply is on the second page, 2 replies and 1 topic per first page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[2] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[2] ) );

		// 4th reply is on the second page, 3 replies per subsequent page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[3] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[3] ) );

		// 5th reply is on the second page, 3 replies per subsequent page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=2#post-' . bbp_get_reply_id( $r[4] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[4] ) );

		// 6th reply is on the third page, 3 replies per subsequent page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=3#post-' . bbp_get_reply_id( $r[5] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[5] ) );

		// 7th reply is on the third page, 3 replies per subsequent page.
		$reply_url = bbp_get_topic_permalink( $t ) . '&paged=3#post-' . bbp_get_reply_id( $r[6] );
		$this->assertSame( $reply_url, bbp_get_reply_url( $r[6] ) );

		// Remove the filter for WordPress < 4.0 compatibility.
		remove_filter( 'bbp_show_lead_topic', '__return_false' );

		// Restore the original reply pagination option value.
		update_option( '_bbp_replies_per_page', $default_reply_page );
	}

	/**
	 * @covers ::bbp_reply_title
	 * @covers ::bbp_get_reply_title
	 */
	public function test_bbp_get_reply_title() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_title = bbp_get_reply_title( $r );
		$this->assertSame( 'Reply To: ' . bbp_get_topic_title( $t ), $reply_title );
	}

	/**
	 * @covers ::bbp_get_reply_title_fallback
	 */
	public function test_bbp_get_reply_title_fallback() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'post_title'  => 'What are you supposed to be, some kind of a cosmonaut?',
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_title = 'What are you supposed to be, some kind of a cosmonaut?';
		$reply_title_fallback = bbp_get_reply_title_fallback( $reply_title, $r );
		$this->assertSame( $reply_title , $reply_title_fallback );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_title = '';
		$reply_title_fallback = bbp_get_reply_title_fallback( $reply_title, $r );
		$this->assertSame( 'Reply To: ' . bbp_get_topic_title( $t ), $reply_title_fallback );
	}

	/**
	 * @covers ::bbp_get_reply_title_fallback
	 */
	public function test_pending_reply_title_identifies_its_topic_to_readers() {
		$author_id    = self::factory()->user->create();
		$other_id     = self::factory()->user->create();
		$moderator_id = self::factory()->user->create();
		bbp_set_user_role( $author_id, bbp_get_participant_role() );
		bbp_set_user_role( $other_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );

		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_title'  => 'Moderation test topic',
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_author' => $author_id,
			'post_parent' => $topic_id,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );

		$this->set_current_user( 0 );
		$this->assertSame( 'Reply', get_the_title( $reply_id ) );
		$this->set_current_user( $other_id );
		$this->assertSame( 'Reply', get_the_title( $reply_id ) );
		$this->set_current_user( $author_id );
		$this->assertSame( 'Reply To: Moderation test topic', get_the_title( $reply_id ) );
		$this->set_current_user( $moderator_id );
		$this->assertSame( 'Reply To: Moderation test topic', get_the_title( $reply_id ) );

		wp_update_post( array( 'ID' => $topic_id, 'post_status' => bbp_get_pending_status_id() ) );
		$this->set_current_user( $author_id );
		$this->assertSame( 'Reply', get_the_title( $reply_id ) );
		$this->set_current_user( $moderator_id );
		$this->assertSame( 'Reply To: Moderation test topic', get_the_title( $reply_id ) );

		wp_update_post( array( 'ID' => $topic_id, 'post_password' => 'secret' ) );
		$this->assertSame( 'Reply', get_the_title( $reply_id ) );

		wp_update_post( array( 'ID' => $topic_id, 'post_status' => bbp_get_public_status_id(), 'post_password' => '' ) );
		bbp_hide_forum( $forum_id );
		$this->set_current_user( $author_id );
		$this->assertSame( 'Reply', get_the_title( $reply_id ) );
		$this->set_current_user( $moderator_id );
		$this->assertSame( 'Reply To: Moderation test topic', get_the_title( $reply_id ) );
	}

	/**
	 * @covers ::bbp_reply_content
	 * @covers ::bbp_get_reply_content
	 */
	public function test_bbp_get_reply_content() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_content' => 'Content of Reply 1',
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		remove_all_filters( 'bbp_get_reply_content' );
		$reply_content = bbp_get_reply_content( $r );
		$this->assertSame( 'Content of Reply 1', $reply_content );
	}

	/**
	 * @covers ::bbp_reply_excerpt
	 * @covers ::bbp_get_reply_excerpt
	 */
	public function test_bbp_get_reply_excerpt() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent'   => $t,
			'post_content'  => 'I feel like the floor of a taxi cab.',
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		remove_all_filters( 'bbp_get_reply_content' );
		$reply_excerpt = bbp_get_reply_excerpt( $r, 22 );
		$this->assertSame( 'I feel like the floor&hellip;', $reply_excerpt );
	}

	/**
	 * @covers ::bbp_reply_post_date
	 * @covers ::bbp_get_reply_post_date
	 *
	 * @ticket BBP3427
	 */
	public function test_bbp_get_reply_post_date() {
		$f = $this->factory->forum->create();

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$now = time();
		$post_date = date( 'Y-m-d H:i:s', $now - 60 * 66 );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'post_date' => $post_date,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Configue our written date time, August 4, 2012 at 2:37 pm.
		$gmt = false;
		$date   = get_post_time( get_option( 'date_format' ), $gmt, $r, true );
		$time   = get_post_time( get_option( 'time_format' ), $gmt, $r, true );
		$result = sprintf( '%1$s at %2$s', $date, $time );

		// Output, string, August 4, 2012 at 2:37 pm.
		$this->expectOutputString( $result );
		bbp_reply_post_date( $r );

		// String, August 4, 2012 at 2:37 pm.
		$datetime = bbp_get_reply_post_date( $r, false, false );
		$this->assertSame( $result, $datetime );

		// Humanized string, 4 days, 4 hours ago.
		$datetime = bbp_get_reply_post_date( $r, true, false );
		$this->assertSame( '1 hour, 6 minutes ago', $datetime );

		// Humanized string using GMT formatted date, 4 days, 4 hours ago.
		$datetime = bbp_get_reply_post_date( $r, true, true );
		$this->assertSame( '1 hour, 6 minutes ago', $datetime );
	}

	/**
	 * @covers ::bbp_reply_post_date
	 * @covers ::bbp_get_reply_post_date
	 *
	 * @ticket BBP3427
	 */
	public function test_bbp_get_reply_post_date_with_custom_format() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta'  => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'post_date'   => '2012-08-04 14:37:00',
			'reply_meta'  => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$date   = get_post_time( 'Y-m-d', false, $r, true );
		$time   = get_post_time( get_option( 'time_format' ), false, $r, true );
		$result = sprintf( '%1$s at %2$s', $date, $time );

		$this->assertSame( '2012-08-04', $date );
		$this->assertSame( $result, bbp_get_reply_post_date( $r, false, false, 'Y-m-d' ) );
		$this->expectOutputString( $result );
		bbp_reply_post_date( $r, false, false, 'Y-m-d' );
	}

	/**
	 * @covers ::bbp_get_reply_post_date
	 */
	public function test_reply_post_date_handles_malformed_format_options() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$invalid  = function() {
			return array( 'invalid' );
		};

		add_filter( 'pre_option_date_format', $invalid );
		add_filter( 'pre_option_time_format', $invalid );

		try {
			$this->assertSame( ' at ', bbp_get_reply_post_date( $reply_id ) );
		} finally {
			remove_filter( 'pre_option_date_format', $invalid );
			remove_filter( 'pre_option_time_format', $invalid );
		}
	}

	/**
	 * @covers ::bbp_reply_topic_title
	 * @covers ::bbp_get_reply_topic_title
	 */
	public function test_bbp_get_reply_topic_title() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_topic_title = bbp_get_reply_topic_title( $r );
		$this->assertSame( bbp_get_topic_title( $t ), $reply_topic_title );
	}

	/**
	 * @covers ::bbp_reply_topic_id
	 * @covers ::bbp_get_reply_topic_id
	 */
	public function test_bbp_get_reply_topic_id() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_topic_id = bbp_get_reply_topic_id( $r );
		$this->assertSame( $t, $reply_topic_id );
	}

	/**
	 * @covers ::bbp_reply_forum_id
	 * @covers ::bbp_get_reply_forum_id
	 */
	public function test_bbp_get_reply_forum_id() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_forum_id = bbp_get_reply_forum_id( $r );
		$this->assertSame( $f, $reply_forum_id );
	}

	/**
	 * @covers ::bbp_reply_ancestor_id
	 * @covers ::bbp_get_reply_ancestor_id
	 */
	public function test_bbp_get_reply_ancestor_id() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r1 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$r2 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
				'reply_to' => $r1,
			),
		) );

		$reply_ancestor_id = bbp_get_reply_ancestor_id( $r2 );
		$this->assertSame( $r1, $reply_ancestor_id );
	}

	/**
	 * @covers ::bbp_reply_to
	 * @covers ::bbp_get_reply_to
	 */
	public function test_bbp_get_reply_to() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r1 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$r2 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
				'reply_to' => $r1,
			),
		) );

		$reply_to = bbp_get_reply_to( $r2 );
		$this->assertSame( $r1, $reply_to );
	}

	/**
	 * @covers ::bbp_reply_position
	 * @covers ::bbp_get_reply_position
	 *
	 * @ticket BBP2845
	 */
	public function test_bbp_get_reply_position() {
		$f = $this->factory->forum->create();

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create_many( 7, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Reply menu position is unaltered when bbp_show_lead_topic() true.
		add_filter( 'bbp_show_lead_topic', '__return_true' );

		$position = get_post_field( 'menu_order', $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position_raw( $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position( $r[3] );
		$this->assertSame( 4, $position );

		// Force a reply's 'menu_order' to 0.
		bbp_update_reply_position( $r[3], 0 );

		$position = get_post_field( 'menu_order', $r[3] );
		$this->assertSame( 0, $position );

		$position = bbp_get_reply_position_raw( $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position( $r[3] );
		$this->assertSame( 4, $position );

		// Remove the filter for WordPress < 4.0 compatibility.
		remove_filter( 'bbp_show_lead_topic', '__return_true' );

		// Reply menu position is bumped by 1 when bbp_show_lead_topic() false.
		add_filter( 'bbp_show_lead_topic', '__return_false' );

		$position = get_post_field( 'menu_order', $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position_raw( $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position( $r[3] );
		$this->assertSame( 5, $position );

		// Force a reply's 'menu_order' to 0.
		bbp_update_reply_position( $r[3], 0 );

		$position = get_post_field( 'menu_order', $r[3] );
		$this->assertSame( 0, $position );

		$position = bbp_get_reply_position_raw( $r[3] );
		$this->assertSame( 4, $position );

		$position = bbp_get_reply_position( $r[3] );
		$this->assertSame( 5, $position );

		// Remove the filter for WordPress < 4.0 compatibility.
		remove_filter( 'bbp_show_lead_topic', '__return_false' );
	}

	/**
	 * @covers ::bbp_reply_class
	 * @covers ::bbp_get_reply_class
	 *
	 * @ticket BBP3710
	 */
	public function test_bbp_get_reply_class() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$classes  = bbp_get_reply_class( $reply_id, array( 'extra-reply-class' ) );

		$this->assertStringContainsString( 'bbp-parent-topic-' . $topic_id, $classes );
		$this->assertStringContainsString( 'bbp-parent-forum-' . $forum_id, $classes );
		$this->assertStringContainsString( 'bbp-reply-position-', $classes );
		$this->assertStringContainsString( 'extra-reply-class', $classes );
		$this->expectOutputString( $classes );
		bbp_reply_class( $reply_id, array( 'extra-reply-class' ) );

		$second_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_ids       = $this->factory->reply->create_many( 2, array( 'post_parent' => $topic_id ) );
		$this->factory->reply->create( array( 'post_parent' => $second_topic_id ) );

		// Force an unstored position while another topic is current.
		bbp_update_reply_position( $reply_ids[1], 0 );
		bbpress()->current_topic_id = $second_topic_id;
		add_filter( 'bbp_is_single_topic', '__return_true' );
		add_filter( 'bbp_show_lead_topic', '__return_true' );

		$classes  = bbp_get_reply_class( $reply_ids[1] );
		$position = get_post_field( 'menu_order', $reply_ids[1] );

		remove_filter( 'bbp_show_lead_topic', '__return_true' );
		remove_filter( 'bbp_is_single_topic', '__return_true' );
		bbpress()->current_topic_id = 0;

		$this->assertStringContainsString( 'bbp-reply-position-3', $classes );
		$this->assertSame( 3, $position );
	}

	/**
	 * @covers ::bbp_get_reply_class
	 */
	public function test_bbp_get_reply_class_marks_moderators_without_marking_anonymous_authors() {
		$author_id     = $this->factory->user->create();
		$forum_id      = $this->factory->forum->create();
		$topic_id      = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id      = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_author' => $author_id ) );
		$anonymous_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_author' => 0 ) );
		$original_user = get_current_user_id();

		bbp_set_user_role( $author_id, bbp_get_participant_role() );
		$this->assertStringNotContainsString( 'forum-mod', bbp_get_reply_class( $reply_id ) );
		bbp_add_moderator( $forum_id, $author_id );

		try {
			$this->set_current_user( $author_id );
			$this->assertStringContainsString( 'forum-mod', bbp_get_reply_class( $reply_id ) );
			$this->assertStringNotContainsString( 'forum-mod', bbp_get_reply_class( $anonymous_id ) );
		} finally {
			$this->set_current_user( $original_user );
		}
	}

	/**
	 * @covers ::bbp_topic_pagination_count
	 * @covers ::bbp_get_topic_pagination_count
	 */
	public function test_bbp_get_topic_pagination_count() {
		$topic_id = $this->factory->topic->create();
		$this->factory->reply->create_many( 2, array( 'post_parent' => $topic_id ) );
		bbp_has_replies( array( 'post_type' => bbp_get_reply_post_type(), 'post_parent' => $topic_id ) );
		$count = bbp_get_topic_pagination_count();

		$this->assertStringContainsString( 'Viewing', $count );
		$this->assertStringContainsString( '2 total', $count );
		$this->expectOutputString( $count );
		bbp_topic_pagination_count();
	}

	/**
	 * @covers ::bbp_get_topic_pagination_count
	 */
	public function test_bbp_get_topic_pagination_count_without_reply_posts() {
		$bbp       = bbpress();
		$old_query = $bbp->reply_query;
		$bbp->reply_query = new WP_Query();
		add_filter( 'bbp_thread_replies', '__return_true' );

		try {
			$bbp->reply_query->posts = null;
			$this->assertStringContainsString( 'Viewing 0 reply threads', bbp_get_topic_pagination_count() );

			$bbp->reply_query->posts = array();
			$this->assertStringContainsString( 'Viewing 0 reply threads', bbp_get_topic_pagination_count() );
		} finally {
			remove_filter( 'bbp_thread_replies', '__return_true' );
			$bbp->reply_query = $old_query;
		}
	}
}
