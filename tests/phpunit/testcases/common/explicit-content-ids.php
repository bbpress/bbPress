<?php

/**
 * Tests that content conditionals reject IDs belonging to other post types.
 *
 * @group template
 */
class BBP_Tests_Common_Explicit_Content_IDs extends BBP_UnitTestCase {

	/**
	 * @dataProvider published_page_predicate_provider
	 */
	public function test_published_page_is_not_bbpress_content( $predicate ) {
		$page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_author' => 0,
			)
		);

		$this->assertSame( 'page', get_post_type( $page_id ) );
		$this->assertFalse( $predicate( $page_id ), $predicate . ' treated a Page as bbPress content.' );
	}

	/**
	 * @dataProvider published_page_predicate_provider
	 */
	public function test_unrelated_global_page_is_not_bbpress_content( $predicate ) {
		$page_id         = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$previous_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = get_post( $page_id );

		try {
			$this->assertSame( 'publish', get_post_status( 0 ) );
			$this->assertFalse( $predicate(), $predicate . ' used the unrelated global Page.' );
		} finally {
			$GLOBALS['post'] = $previous_post;
		}
	}

	public static function published_page_predicate_provider() {
		return array(
			'open forum'      => array( 'bbp_is_forum_open' ),
			'public forum'    => array( 'bbp_is_forum_public' ),
			'open topic'      => array( 'bbp_is_topic_open' ),
			'public topic'    => array( 'bbp_is_topic_public' ),
			'published topic' => array( 'bbp_is_topic_published' ),
			'anonymous topic' => array( 'bbp_is_topic_anonymous' ),
			'public reply'    => array( 'bbp_is_reply_public' ),
			'anonymous reply' => array( 'bbp_is_reply_anonymous' ),
		);
	}

	public function test_private_page_is_not_private_bbpress_content() {
		$page_id = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'private' ) );

		$this->assertSame( 'private', get_post_status( $page_id ) );
		$this->assertFalse( bbp_is_forum_private( $page_id ) );
		$this->assertFalse( bbp_is_topic_private( $page_id ) );
		$this->assertFalse( bbp_is_reply_private( $page_id ) );
	}

	public function test_non_forum_parent_remains_restricted() {
		$page_id = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'private' ) );
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $page_id ) );
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		$this->assertSame( $page_id, $forum_id );
		$this->assertTrue( bbp_is_forum_restricted( $forum_id ) );
		$this->assertTrue( bbp_is_forum_restricted_for_user( $forum_id ) );
	}

	public function test_page_with_forum_status_metadata_is_not_a_closed_forum() {
		$page_id = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_post_meta( $page_id, '_bbp_status', 'closed' );
		update_post_meta( $page_id, '_bbp_forum_type', 'category' );

		$this->assertFalse( bbp_is_forum_closed( $page_id ) );
		$this->assertFalse( bbp_is_forum_category( $page_id ) );
	}

	public function test_page_in_sticky_option_is_not_a_sticky_topic() {
		$page_id = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( '_bbp_super_sticky_topics', array( $page_id ) );

		$this->assertFalse( bbp_is_topic_sticky( $page_id ) );
		$this->assertFalse( bbp_is_topic_super_sticky( $page_id ) );
	}

	public function test_real_bbpress_content_still_matches_its_type() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		$this->assertTrue( bbp_is_forum_open( $forum_id ) );
		$this->assertTrue( bbp_is_forum_public( $forum_id ) );
		$this->assertTrue( bbp_is_topic_open( $topic_id ) );
		$this->assertTrue( bbp_is_topic_public( $topic_id ) );
		$this->assertTrue( bbp_is_topic_published( $topic_id ) );
		$this->assertTrue( bbp_is_reply_public( $reply_id ) );
		$this->assertTrue( bbp_is_reply_published( $reply_id ) );
	}

	public function test_other_bbpress_content_types_do_not_match() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		$this->assertFalse( bbp_is_forum_open( $topic_id ) );
		$this->assertFalse( bbp_is_topic_open( $forum_id ) );
		$this->assertFalse( bbp_is_topic_published( $reply_id ) );
		$this->assertFalse( bbp_is_reply_public( $topic_id ) );
	}

	public function test_anonymous_topic_keeps_its_author_in_the_reply_loop() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_author' => 0 ) );

		update_post_meta( $topic_id, '_bbp_anonymous_name', 'Guest Topic Author' );
		update_post_meta( $topic_id, '_bbp_anonymous_email', 'guest@example.org' );

		$this->assertTrue( bbp_has_replies( array(
			'post_type'   => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ),
			'post_parent' => $forum_id,
			'post__in'    => array( $topic_id ),
		) ) );
		$this->assertTrue( bbp_replies() );
		bbp_the_reply();
		$this->assertSame( $topic_id, bbp_get_reply_id() );
		$this->assertTrue( bbp_is_topic_anonymous( $topic_id ) );
		$this->assertTrue( bbp_is_reply_anonymous() );
		$this->assertSame( 'Guest Topic Author', bbp_get_reply_author_display_name() );
		$this->assertSame( 'guest@example.org', bbp_get_reply_author_email() );
		$this->assertFalse( bbp_replies() );
	}

	public function test_post_type_case_variants_keep_their_content_type() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$db       = bbp_db();

		foreach ( array( $forum_id, $topic_id, $reply_id ) as $post_id ) {
			$db->update( $db->posts, array( 'post_type' => strtoupper( get_post_type( $post_id ) ) ), array( 'ID' => $post_id ) );
			clean_post_cache( $post_id );
		}

		$this->assertTrue( bbp_is_forum( $forum_id ) );
		$this->assertTrue( bbp_is_forum_public( $forum_id ) );
		$this->assertTrue( bbp_is_topic( $topic_id ) );
		$this->assertTrue( bbp_is_topic_published( $topic_id ) );
		$this->assertTrue( bbp_is_reply( $reply_id ) );
		$this->assertTrue( bbp_is_reply_public( $reply_id ) );
	}

	public function test_conditional_filter_can_override_wrong_post_type() {
		$page_id = $this->factory->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$filter  = static function( $result, $post_id ) use ( $page_id ) {
			return ( $post_id === $page_id ) ? true : $result;
		};

		add_filter( 'bbp_is_topic_published', $filter, 10, 2 );

		try {
			$this->assertTrue( bbp_is_topic_published( $page_id ) );
		} finally {
			remove_filter( 'bbp_is_topic_published', $filter );
		}
	}
}
