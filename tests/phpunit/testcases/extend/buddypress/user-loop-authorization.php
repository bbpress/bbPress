<?php

/**
 * Tests group forum permissions during user loops.
 *
 * @group buddypress
 * @group groups
 * @group visibility
 */
class BBP_Tests_Extend_BuddyPress_User_Loop_Authorization extends BBP_UnitTestCase {
	protected $template_parts = array();

	public function capture_template_part( $templates, $slug, $name ) {
		$this->template_parts[] = $slug . '-' . $name;
		return $templates;
	}

	public function test_anonymous_group_access_does_not_use_the_loop_member() {
		$member = $this->factory->user->create();
		bbp_set_user_role( $member, bbp_get_participant_role() );
		$group = $this->bp_factory->group->create( array( 'creator_id' => $member ) );
		$forum = $this->factory->forum->create();
		$topic = $this->factory->topic->create(
			array(
				'post_parent' => $forum,
				'topic_meta'  => array( 'forum_id' => $forum ),
			)
		);
		$reply = $this->factory->reply->create(
			array(
				'post_parent' => $topic,
				'reply_meta'  => array(
					'forum_id' => $forum,
					'topic_id' => $topic,
				),
			)
		);
		bbp_add_forum_id_to_group( $group, $forum );
		bbp_add_group_id_to_forum( $forum, $group );
		$extension      = new BBP_Forums_Group_Extension();
		$old_query      = bbpress()->user_query;
		$old_visibility = get_option( '_bp_community_visibility', null );
		$this->set_current_user( 0 );
		add_filter( 'bbp_get_template_part', array( $this, 'capture_template_part' ), 10, 3 );

		try {
			foreach ( array( 'anyone', 'members' ) as $community ) {
				update_option( '_bp_community_visibility', array( 'global' => $community ) );
				foreach ( array( 'publish', 'private', 'hidden' ) as $visibility ) {
					wp_update_post(
						array(
							'ID'          => $forum,
							'post_status' => $visibility,
						)
					);
					bbpress()->user_query = $old_query;
					$expected             = $extension->user_can_view_group_forum( 0, $forum );
					$this->assertSame( ( 'anyone' === $community ) && ( 'publish' === $visibility ) ? null : false, $expected );
					$this->assertTrue( bbp_has_users( array( 'include' => array( $member ) ) ) );
					bbp_the_user();
					$this->assertSame( 0, bbp_get_current_user_id() );
					$this->assertSame( $expected, $extension->user_can_view_group_forum( 0, $forum ) );
					$this->assertSame( null === $expected, bbp_user_can_view_forum( array( 'forum_id' => $forum ) ) );
					$this->assertFalse( user_can( 0, 'read_forum', $forum ) );
					$this->assertFalse( user_can( 0, 'read_topic', $topic ) );
					$this->assertFalse( user_can( 0, 'read_reply', $reply ) );
					$query = new WP_Query(
						array(
							'post_type'      => 'topic',
							'post_status'    => 'publish',
							'posts_per_page' => -1,
						)
					);
					$this->assertSame( null === $expected, in_array( $topic, wp_list_pluck( $query->posts, 'ID' ), true ) );
					$this->template_parts = array();
					do_shortcode( '[bbp-single-reply id="' . $reply . '"]' );
					$this->assertSame( null === $expected, in_array( 'content-single-reply', $this->template_parts, true ) );
					$this->assertSame( 'publish' === $visibility ? null : true, $extension->user_can_view_group_forum( $member, $forum ) );
				}
			}
		} finally {
			remove_filter( 'bbp_get_template_part', array( $this, 'capture_template_part' ), 10 );
			bbpress()->user_query = $old_query;
			if ( null === $old_visibility ) {
				delete_option( '_bp_community_visibility' );
			} else {
				update_option( '_bp_community_visibility', $old_visibility );
			}
		}
	}
}
