<?php

/**
 * Tests authorization while iterating users.
 *
 * @group users
 * @group capabilities
 * @group visibility
 */
class BBP_Tests_Users_Loop_Authorization extends BBP_UnitTestCase {
	protected $old_user_query;
	protected $old_displayed_user;
	protected $keymaster;
	protected $moderator;
	protected $forum_moderator;
	protected $participant;
	protected $forums;
	protected $posts;

	public function setUp(): void {
		parent::setUp();
		$this->old_user_query     = bbpress()->user_query;
		$this->old_displayed_user = bbpress()->displayed_user;
		$this->keymaster          = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->moderator          = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->forum_moderator    = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->participant        = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->forums             = array();
		$this->posts              = array();
		bbp_set_user_role( $this->keymaster, bbp_get_keymaster_role() );
		bbp_set_user_role( $this->moderator, bbp_get_moderator_role() );
		bbp_set_user_role( $this->forum_moderator, bbp_get_participant_role() );
		bbp_set_user_role( $this->participant, bbp_get_participant_role() );
		$this->set_current_user( $this->keymaster );

		foreach ( array( 'public', 'private', 'hidden', 'other_hidden' ) as $visibility ) {
			$forum = $this->factory->forum->create();
			if ( 'private' === $visibility ) {
				bbp_privatize_forum( $forum );
			} elseif ( in_array( $visibility, array( 'hidden', 'other_hidden' ), true ) ) {
				bbp_hide_forum( $forum );
			}
			$topic                       = $this->factory->topic->create(
				array(
					'post_parent' => $forum,
					'topic_meta'  => array( 'forum_id' => $forum ),
				)
			);
			$reply                       = $this->factory->reply->create(
				array(
					'post_parent' => $topic,
					'reply_meta'  => array(
						'forum_id' => $forum,
						'topic_id' => $topic,
					),
				)
			);
			$this->forums[ $visibility ] = $forum;
			$this->posts[ $visibility ]  = array( $topic, $reply );
		}
		bbp_add_moderator( $this->forums['hidden'], $this->forum_moderator );
	}

	public function tearDown(): void {
		remove_filter( 'bbp_is_user_forum_moderator', array( $this, 'grant_forum_moderation' ), 10 );
		bbpress()->user_query     = $this->old_user_query;
		bbpress()->displayed_user = $this->old_displayed_user;
		$this->set_current_user( 0 );
		parent::tearDown();
	}

	protected function query_ids() {
		$query = new WP_Query(
			array(
				'post_type'      => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		$ids   = wp_list_pluck( $query->posts, 'ID' );
		sort( $ids );
		return $ids;
	}

	protected function start_loop( $user_id ) {
		$this->assertTrue( bbp_has_users( array( 'include' => array( $user_id ) ) ) );
		bbp_the_user();
		$this->assertSame( $user_id, bbp_get_user_id() );
	}

	public function test_queries_keep_visitor_permissions_during_privileged_user_loops() {
		foreach ( array( 0, $this->participant ) as $visitor ) {
			$this->set_current_user( $visitor );
			bbpress()->displayed_user = get_userdata( $this->keymaster );
			bbpress()->user_query     = $this->old_user_query;
			$expected                 = $this->query_ids();
			foreach ( $this->posts['public'] as $id ) {
				$this->assertContains( $id, $expected );
			}
			foreach ( $this->posts['hidden'] as $id ) {
				$this->assertNotContains( $id, $expected );
			}
			if ( 0 === $visitor ) {
				foreach ( $this->posts['private'] as $id ) {
					$this->assertNotContains( $id, $expected );
				}
			}
			foreach ( array( $this->keymaster, $this->moderator, $this->forum_moderator, $this->participant ) as $loop_user ) {
				$this->start_loop( $loop_user );
				$this->assertSame( $visitor, bbp_get_current_user_id() );
				$this->assertFalse( bbp_is_user_keymaster() );
				$this->assertContains( $this->forums['hidden'], bbp_exclude_forum_ids( 'array' ) );
				$this->assertFalse( bbp_user_can_view_forum( array( 'forum_id' => $this->forums['hidden'] ) ) );
				$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $this->forums['hidden'] ) ) );
				$this->assertSame( 0 !== $visitor, bbp_user_can_view_forum( array( 'forum_id' => $this->forums['private'] ) ) );
				$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $this->forums['private'] ) ) );
				$this->assertFalse( bbp_is_user_forum_moderator( 0, $this->forums['hidden'] ) );
				$this->assertSame( $expected, $this->query_ids() );
				$this->assertFalse( bbp_users() );
			}
		}
	}

	public function test_explicit_users_and_authorized_visitors_keep_their_access() {
		$this->set_current_user( 0 );
		$this->start_loop( $this->participant );
		$this->assertTrue( bbp_is_user_keymaster( $this->keymaster ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => $this->keymaster, 'forum_id' => $this->forums['hidden'] ) ) );
		$this->assertTrue( bbp_is_user_forum_moderator( $this->forum_moderator, $this->forums['hidden'] ) );
		$this->assertFalse( bbp_is_user_forum_moderator( $this->forum_moderator, $this->forums['other_hidden'] ) );
		$this->assertSame( array(), bbp_allow_forums_of_user( array_values( $this->forums ), $this->keymaster ) );
		$this->assertContains( $this->forums['other_hidden'], bbp_allow_forums_of_user( array_values( $this->forums ), $this->forum_moderator ) );

		foreach ( array( $this->keymaster, $this->moderator, $this->forum_moderator ) as $visitor ) {
			$this->set_current_user( $visitor );
			bbpress()->user_query = $this->old_user_query;
			$expected             = $this->query_ids();
			foreach ( $this->posts['hidden'] as $id ) {
				$this->assertContains( $id, $expected );
			}
			$this->start_loop( $this->participant );
			$this->assertSame( $expected, $this->query_ids() );
			$this->assertSame( $visitor === $this->keymaster, bbp_is_user_keymaster() );
		}
	}

	public function test_profile_view_all_keeps_the_visitors_moderation_permissions() {
		$old_get         = $_GET;
		$old_topic_query = bbpress()->topic_query;
		$old_reply_query = bbpress()->reply_query;
		foreach ( $this->posts as $ids ) {
			foreach ( $ids as $id ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_author' => $this->participant,
					)
				);
			}
		}
		$spam_topic = $this->factory->topic->create(
			array(
				'post_author' => $this->participant,
				'post_parent' => $this->forums['public'],
				'post_status' => bbp_get_spam_status_id(),
				'topic_meta'  => array( 'forum_id' => $this->forums['public'] ),
			)
		);

		try {
			foreach ( array( 0, $this->moderator, $this->keymaster ) as $visitor ) {
				$this->set_current_user( $visitor );
				bbpress()->displayed_user = get_userdata( $this->participant );
				foreach ( array( false, true ) as $view_all ) {
					$_GET['view']         = $view_all ? 'all' : '';
					bbpress()->user_query = $this->old_user_query;
					$allowed              = $view_all && ( 0 !== $visitor );
					$this->assertSame( $allowed, bbp_get_view_all() );
					$this->start_loop( $this->keymaster );
					$this->assertSame( $allowed, bbp_get_view_all() );
					$this->assertSame( $this->participant, bbp_get_displayed_user_id() );
					$this->assertTrue( bbp_get_user_topics_started() );
					$topic_ids = wp_list_pluck( bbpress()->topic_query->posts, 'ID' );
					$this->assertSame( $allowed, in_array( $spam_topic, $topic_ids, true ) );
					$this->assertSame( 0 !== $visitor, in_array( $this->posts['hidden'][0], $topic_ids, true ) );
					$this->assertTrue( bbp_get_user_replies_created() );
					$reply_ids = wp_list_pluck( bbpress()->reply_query->posts, 'ID' );
					$this->assertSame( 0 !== $visitor, in_array( $this->posts['hidden'][1], $reply_ids, true ) );
				}
			}
		} finally {
			$_GET                  = $old_get;
			bbpress()->topic_query = $old_topic_query;
			bbpress()->reply_query = $old_reply_query;
		}
	}

	public function grant_forum_moderation( $allowed, $user_id, $forum_id ) {
		return ( $user_id === $this->participant ) && ( $forum_id === $this->forums['hidden'] ) ? true : $allowed;
	}

	public function test_forum_moderation_filter_receives_the_visitor() {
		$this->set_current_user( $this->participant );
		add_filter( 'bbp_is_user_forum_moderator', array( $this, 'grant_forum_moderation' ), 10, 3 );
		$this->start_loop( $this->keymaster );
		$this->assertTrue( bbp_is_user_forum_moderator( 0, $this->forums['hidden'] ) );
		$this->assertFalse( bbp_is_user_forum_moderator( 0, $this->forums['other_hidden'] ) );
		$this->assertNotContains( $this->forums['hidden'], bbp_allow_forums_of_user( array_values( $this->forums ) ) );
		$this->assertContains( $this->forums['other_hidden'], bbp_allow_forums_of_user( array_values( $this->forums ) ) );
	}
}
