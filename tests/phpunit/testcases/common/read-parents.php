<?php

/**
 * Read capabilities for forum content with a parent.
 *
 * @group common
 * @group capabilities
 */
class BBP_Tests_Common_Read_Parents extends BBP_UnitTestCase {

	private function create_forum_user( $role ) {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		bbp_set_user_role( $user_id, $role );
		$this->assertSame( $role, bbp_get_user_role( $user_id ) );

		return $user_id;
	}

	/**
	 * Exercise the bbPress capabilities and the WordPress read_post mapping.
	 */
	private function assert_discussion_access( $expected, $user, $topic, $reply ) {
		$this->assertSame( $expected, user_can( $user, 'read_topic', $topic ) );
		$this->assertSame( $expected, user_can( $user, 'read_post', $topic ) );
		$this->assertSame( $expected, user_can( $user, 'read_reply', $reply ) );
		$this->assertSame( $expected, user_can( $user, 'read_post', $reply ) );
	}

	public function test_read_access_follows_the_forum_for_the_requested_user() {
		$author    = $this->create_forum_user( bbp_get_participant_role() );
		$moderator = $this->create_forum_user( bbp_get_participant_role() );
		$keymaster = $this->create_forum_user( bbp_get_keymaster_role() );
		$hidden    = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id(), 'post_author' => $keymaster ) );
		$child     = $this->factory->forum->create( array( 'post_parent' => $hidden ) );
		$topic     = $this->factory->topic->create( array( 'post_parent' => $child, 'post_author' => $author ) );
		$reply     = $this->factory->reply->create( array( 'post_parent' => $topic, 'post_author' => $author ) );

		bbp_add_moderator( $child, $moderator );
		$this->set_current_user( $keymaster );
		$this->assert_discussion_access( false, $author, $topic, $reply );
		$this->set_current_user( $author );
		$this->assert_discussion_access( true, $moderator, $topic, $reply );
		$this->assert_discussion_access( true, $keymaster, $topic, $reply );
	}

	public function test_public_reply_requires_access_to_a_non_public_topic() {
		$author = $this->create_forum_user( bbp_get_participant_role() );
		$reader = $this->create_forum_user( bbp_get_participant_role() );
		$forum  = $this->factory->forum->create();
		$topic  = $this->factory->topic->create( array( 'post_parent' => $forum, 'post_status' => bbp_get_pending_status_id(), 'post_author' => $author ) );
		$reply  = $this->factory->reply->create( array( 'post_parent' => $topic, 'post_author' => $reader, 'post_status' => bbp_get_public_status_id() ) );

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply ) );
		$this->set_current_user( $reader );
		$this->assert_discussion_access( false, $reader, $topic, $reply );
		$this->assert_discussion_access( true, $author, $topic, $reply );
	}

	public function test_only_keymasters_can_read_orphaned_content_for_repair() {
		$member    = $this->create_forum_user( bbp_get_participant_role() );
		$moderator = $this->create_forum_user( bbp_get_moderator_role() );
		$keymaster = $this->create_forum_user( bbp_get_keymaster_role() );

		$this->set_current_user( $member );
		$post = $this->factory->post->create();
		$this->assertTrue( current_user_can( 'read_post', $post ) );

		// Exercise a missing parent and a parent of the wrong type.
		foreach ( array( 0, $post ) as $parent ) {
			$topic = $this->factory->topic->create( array( 'post_parent' => $parent ) );
			$reply = $this->factory->reply->create( array( 'post_parent' => $parent, 'post_status' => bbp_get_public_status_id() ) );

			$this->assert_discussion_access( false, $member, $topic, $reply );
			$this->assert_discussion_access( false, $moderator, $topic, $reply );
			$this->assert_discussion_access( true, $keymaster, $topic, $reply );
		}
	}

	public function test_public_and_private_forums_preserve_legitimate_access() {
		$member = $this->create_forum_user( bbp_get_participant_role() );
		update_option( '_bbp_allow_anonymous', true );

		foreach ( array( bbp_get_public_status_id(), bbp_get_private_status_id() ) as $status ) {
			$this->set_current_user( 1 );
			$forum = $this->factory->forum->create( array( 'post_status' => $status ) );
			$topic = $this->factory->topic->create( array( 'post_parent' => $forum ) );
			$reply = $this->factory->reply->create( array( 'post_parent' => $topic ) );

			$this->set_current_user( $member );
			$this->assert_discussion_access( true, $member, $topic, $reply );
			$this->set_current_user( 0 );
			$this->assert_discussion_access( bbp_get_public_status_id() === $status, 0, $topic, $reply );
		}
	}

	private function editor_metadata( $id ) {
		$post            = $GLOBALS['post'] ?? null;
		$attachment      = get_post( $id, OBJECT, 'edit' );
		$GLOBALS['post'] = $attachment;
		$level           = ob_get_level();
		ob_start();

		try {
			do_action( 'add_meta_boxes_attachment', $GLOBALS['post'] );
			do_action( 'attachment_submitbox_misc_actions', $GLOBALS['post'] );
			$this->assertSame( $attachment, $GLOBALS['post'] );
			$this->assertSame( get_post( $id )->post_parent, $attachment->post_parent );
			return ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			$GLOBALS['post'] = $post;
		}
	}

	public function test_native_attachment_editor_follows_the_parent_read_permission() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$admin  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$author = $this->factory->user->create( array( 'role' => 'author' ) );
		bbp_set_user_role( $admin, bbp_get_keymaster_role() );
		bbp_set_user_role( $author, bbp_get_participant_role() );

		$this->set_current_user( $admin );
		$forum   = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$topic   = $this->factory->topic->create( array( 'post_parent' => $forum, 'post_title' => 'Restricted topic' ) );
		$private = $this->factory->post->create( array( 'post_status' => 'private', 'post_title' => 'Private parent' ) );

		$this->set_current_user( $author );
		$own     = wp_insert_attachment( array( 'post_parent' => $topic ), 'sample.pdf' );
		$control = wp_insert_attachment( array( 'post_parent' => $private ), 'control.pdf' );
		$this->assertTrue( current_user_can( 'edit_post', $own ) );
		$this->assertFalse( current_user_can( 'read_post', $topic ) );
		$this->assertFalse( current_user_can( 'read_post', $private ) );

		$html = $this->editor_metadata( $own );
		$this->assertStringContainsString( wp_get_attachment_url( $own ), $html );
		$this->assertSame( 10, has_action( 'attachment_submitbox_misc_actions', 'attachment_submitbox_metadata' ) );

		// Older WordPress releases print both titles without checking read_post.
		$reference = $this->editor_metadata( $control );
		$this->assertSame( substr_count( $reference, 'Private parent' ), substr_count( $html, 'Restricted topic' ) );

		$this->set_current_user( $admin );
		$this->assertStringContainsString( 'Restricted topic', $this->editor_metadata( $own ) );
	}
}
