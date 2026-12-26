<?php

/**
 * BuddyPress notification tests.
 *
 * @group extend
 * @group buddypress
 * @group notifications
 */
class BBP_Tests_Extend_BuddyPress_Notifications extends BBP_UnitTestCase {

	private function format_multiple_reply_notification( $count ) {
		$user_id = $this->factory->user->create();
		bbp_set_user_role( $user_id, bbp_get_participant_role() );
		$this->set_current_user( $user_id );

		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'post_title'  => 'Plural Topic'
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'_bbp_forum_id' => $forum_id,
					'_bbp_topic_id' => $topic_id
				)
			)
		);

		return bbp_format_buddypress_notifications(
			'',
			$reply_id,
			0,
			$count,
			'object',
			'bbp_new_reply_' . $topic_id,
			bbp_get_component_name(),
			0
		);
	}

	/**
	 * @covers ::bbp_format_buddypress_notifications
	 */
	public function test_reply_notification_defaults_to_one_only_for_a_null_count() {
		$this->assertSame( 'You have 1 new reply to Plural Topic', $this->format_multiple_reply_notification( null )['text'] );
		$this->assertStringStartsWith( 'You have 0 ', $this->format_multiple_reply_notification( 0 )['text'] );
	}

	/**
	 * @covers ::bbp_format_buddypress_notifications
	 */
	public function test_multiple_reply_notification_uses_english_plural() {
		$this->assertSame( 'You have 2 new replies to Plural Topic', $this->format_multiple_reply_notification( 2 )['text'] );
	}

	/**
	 * @covers ::bbp_format_buddypress_notifications
	 */
	public function test_multiple_reply_notification_uses_locale_plural_form() {
		$filter = function( $translation, $single, $plural, $number, $domain ) {
			if ( ( 21 === $number ) && ( 'bbpress' === $domain ) ) {
				$translation = 'You have %1$d localized replies to %2$s';
			}

			return $translation;
		};

		add_filter( 'ngettext', $filter, 10, 5 );
		$text = $this->format_multiple_reply_notification( 21 )['text'];
		remove_filter( 'ngettext', $filter, 10 );

		$this->assertSame( 'You have 21 localized replies to Plural Topic', $text );
	}

	/**
	 * @dataProvider reply_notification_authors
	 * @covers ::bbp_buddypress_add_notification
	 */
	public function test_reply_notification_excludes_the_author_and_duplicates( $owns_topic, $owns_parent ) {
		$recipient = $this->factory->user->create();
		$author_id = $this->factory->user->create();
		$forum_id  = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_author' => $owns_topic ? $author_id : $recipient
		) );
		$reply_to = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_author' => $owns_parent ? $author_id : $recipient
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_author' => $author_id
		) );

		bbp_set_user_role( $recipient, bbp_get_participant_role() );
		bbp_set_user_role( $author_id, bbp_get_participant_role() );

		// Count attempts before BuddyPress filters out duplicates
		$attempts = new MockAction();
		add_filter( 'bp_after_notifications_add_notification_parse_args', array( $attempts, 'filter' ) );

		try {
			bbp_buddypress_add_notification( $reply_id, $topic_id, $forum_id, array(), $author_id, false, $reply_to );
		} finally {
			remove_filter( 'bp_after_notifications_add_notification_parse_args', array( $attempts, 'filter' ) );
		}

		$this->assertSame( 1, $attempts->get_call_count() );

		$rows = BP_Notifications_Notification::get( array(
			'item_id'          => $reply_id,
			'component_name'   => bbp_get_component_name(),
			'component_action' => 'bbp_new_reply_' . $topic_id
		) );
		$this->assertSame( array( $recipient ), wp_list_pluck( $rows, 'user_id' ) );
		$this->assertSame( array( $author_id ), wp_list_pluck( $rows, 'secondary_item_id' ) );
	}

	public function reply_notification_authors() {
		return array(
			'same recipient twice'         => array( false, false ),
			'author owns the topic'        => array( true, false ),
			'author owns the parent reply' => array( false, true )
		);
	}

	/**
	 * @covers ::bbp_buddypress_filter_reply_notification_user_ids
	 */
	public function test_reply_notification_requires_a_reply_topic_and_forum() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$post_id  = $this->factory->post->create( array( 'post_parent' => $forum_id ) );
		$user_ids = array( $user_id );
		bbp_set_user_role( $user_id, bbp_get_participant_role() );

		$this->assertSame( $user_ids, bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $reply_id, $topic_id ) );
		$this->assertSame( array(), bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $post_id, $topic_id ) );
		$this->assertSame( array(), bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $reply_id, $post_id ) );

		// Missing IDs must never select a different discussion from the current loop
		$old_reply_query = bbpress()->reply_query;
		$old_topic_query = bbpress()->topic_query;

		try {
			bbpress()->reply_query = (object) array( 'in_the_loop' => true, 'post' => get_post( $reply_id ) );
			bbpress()->topic_query = (object) array( 'in_the_loop' => true, 'post' => get_post( $topic_id ) );

			$this->assertSame( $reply_id, bbp_get_reply_id() );
			$this->assertSame( $topic_id, bbp_get_topic_id() );
			$this->assertSame( array(), bbp_buddypress_filter_reply_notification_user_ids( $user_ids, 0, $topic_id ) );
			$this->assertSame( array(), bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $reply_id, 0 ) );
		} finally {
			bbpress()->reply_query = $old_reply_query;
			bbpress()->topic_query = $old_topic_query;
		}

		// Resolve the current parent after a move
		wp_update_post( array( 'ID' => $topic_id, 'post_parent' => $post_id ) );
		$this->assertSame( $post_id, bbp_get_topic_forum_id( $topic_id ) );
		$this->assertSame( array(), bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $reply_id, $topic_id ) );
	}

	/**
	 * @covers ::bbp_buddypress_get_notification_user_id
	 */
	public function test_reply_notification_recipient_reuses_loaded_buddypress_rows() {
		$viewer_id = $this->factory->user->create();
		$other_id  = $this->factory->user->create();
		$profile   = $this->factory->user->create();
		$forum_id  = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$component = bbp_get_component_name();
		$old_loop  = buddypress()->notifications->query_loop ?? null;
		$old_user  = get_current_user_id();
		$this->set_current_user( $viewer_id );

		// Both users have a notification about the same reply
		$ids = array();
		foreach ( array( $viewer_id, $other_id ) as $user_id ) {
			$ids[ $user_id ] = bp_notifications_add_notification( array(
				'user_id'          => $user_id,
				'item_id'          => $reply_id,
				'component_name'   => $component,
				'component_action' => 'bbp_new_reply_' . $topic_id
			) );
		}

		// The displayed profile is neither the viewer nor the other recipient
		$old_profile                 = buddypress()->displayed_user;
		buddypress()->displayed_user = (object) array( 'id' => $profile );

		try {
			$this->assertSame( $profile, bp_displayed_user_id() );

			// The other user's active list row supplies its own recipient
			$this->assertTrue( bp_has_notifications( array( 'user_id' => $other_id, 'component_name' => $component ) ) );
			$this->assertTrue( bp_the_notifications() );
			bp_the_notification();

			$queries = get_num_queries();
			$this->assertSame( $other_id, bbp_buddypress_get_notification_user_id( $ids[ $other_id ] ) );
			$this->assertSame( $other_id, bbp_buddypress_get_notification_user_id( (string) $ids[ $other_id ] ) );
			$this->assertSame( $queries, get_num_queries() );

			// Rendering the toolbar inside that loop must match the notification ID
			bp_notifications_get_grouped_notifications_for_user( $viewer_id );
			$queries = get_num_queries();
			$this->assertSame( $viewer_id, bbp_buddypress_get_notification_user_id( $ids[ $viewer_id ] ) );
			$this->assertSame( $viewer_id, bbp_buddypress_get_notification_user_id( (string) $ids[ $viewer_id ] ) );
			$this->assertSame( $queries, get_num_queries() );

			// Outside the loop, the stored recipient still takes precedence
			$this->assertFalse( bp_the_notifications() );
			$this->assertSame( $other_id, bbp_buddypress_get_notification_user_id( $ids[ $other_id ] ) );

			// A deleted notification no longer has a recipient
			BP_Notifications_Notification::delete( array( 'id' => $ids[ $viewer_id ] ) );
			$this->assertSame( 0, bbp_buddypress_get_notification_user_id( $ids[ $viewer_id ] ) );
		} finally {
			buddypress()->displayed_user            = $old_profile;
			buddypress()->notifications->query_loop = $old_loop;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_buddypress_add_notification
	 */
	public function test_only_published_replies_notify_topic_authors() {
		$topic_author = $this->factory->user->create();
		$reply_author = $this->factory->user->create();
		$forum_id     = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'post_author' => $topic_author
			)
		);

		bbp_set_user_role( $topic_author, bbp_get_participant_role() );

		foreach ( array( bbp_get_public_status_id(), bbp_get_pending_status_id(), bbp_get_spam_status_id() ) as $status ) {
			$reply_id = $this->factory->reply->create(
				array(
					'post_parent' => $topic_id,
					'post_author' => $reply_author,
					'post_status' => $status,
					'reply_meta'  => array(
						'_bbp_forum_id' => $forum_id,
						'_bbp_topic_id' => $topic_id
					)
				)
			);

			bbp_buddypress_add_notification( $reply_id, $topic_id, $forum_id, array(), $reply_author, false, 0 );

			$notifications = BP_Notifications_Notification::get(
				array(
					'user_id'          => $topic_author,
					'item_id'          => $reply_id,
					'component_name'   => bbp_get_component_name(),
					'component_action' => 'bbp_new_reply_' . $topic_id
				)
			);

			$this->assertCount( bbp_get_public_status_id() === $status ? 1 : 0, $notifications );
		}
	}
}
