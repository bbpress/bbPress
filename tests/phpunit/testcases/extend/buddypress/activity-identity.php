<?php

/**
 * Tests activity author identity independently of template users.
 *
 * @group buddypress
 * @group activity
 */
class BBP_Tests_Extend_BuddyPress_Activity_Identity extends BBP_UnitTestCase {
	public function test_missing_activity_author_does_not_resolve_to_template_users() {
		$viewer        = $this->factory->user->create();
		$listed        = $this->factory->user->create();
		$author        = $this->factory->user->create();
		$forum         = $this->factory->forum->create();
		$old_query     = bbpress()->user_query;
		$old_displayed = bbpress()->displayed_user;
		$activity      = bbpress()->extend->buddypress->activity;
		foreach ( array( $viewer, $listed, $author ) as $user_id ) {
			bbp_set_user_role( $user_id, bbp_get_participant_role() );
		}

		try {
			foreach ( array( 0, $viewer ) as $current ) {
				$this->set_current_user( $current );
				foreach ( array( false, true ) as $loop ) {
					bbpress()->user_query     = $old_query;
					bbpress()->displayed_user = get_userdata( $listed );
					if ( $loop ) {
						$this->assertTrue( bbp_has_users( array( 'include' => array( $listed ) ) ) );
						bbp_the_user();
					}
					$topic = bbp_insert_topic(
						array( 'post_author' => 0, 'post_parent' => $forum, 'post_title' => 'Anonymous topic' ),
						array( 'forum_id' => $forum )
					);
					$reply = bbp_insert_reply(
						array( 'post_author' => 0, 'post_parent' => $topic, 'post_title' => 'Anonymous reply' ),
						array( 'forum_id' => $forum, 'topic_id' => $topic )
					);
					$activity->topic_create( $topic, $forum, array(), 0 );
					$activity->reply_create( $reply, $topic, $forum, array(), 0 );
					$this->assertEmpty( get_post_meta( $topic, '_bbp_activity_id', true ) );
					$this->assertEmpty( get_post_meta( $reply, '_bbp_activity_id', true ) );
					wp_update_post( array( 'ID' => $topic, 'post_author' => $author ) );
					wp_update_post( array( 'ID' => $reply, 'post_author' => $author ) );
					$activity->topic_create( $topic, $forum, array(), $author );
					$activity->reply_create( $reply, $topic, $forum, array(), $author );
					foreach ( array( $topic, $reply ) as $post_id ) {
						$id = get_post_meta( $post_id, '_bbp_activity_id', true );
						$this->assertNotEmpty( $id );
						$entry = new BP_Activity_Activity( $id );
						$this->assertSame( $author, (int) $entry->user_id );
					}
				}
			}
		} finally {
			bbpress()->user_query     = $old_query;
			bbpress()->displayed_user = $old_displayed;
			$this->set_current_user( 0 );
		}
	}
}
