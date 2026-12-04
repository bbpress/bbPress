<?php

/**
 * Tests for the reply component functions.
 *
 * @group replies
 * @group functions
 * @group status
 */
class BBP_Tests_Replies_Functions_Status extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_get_reply_statuses
	 */
	public function test_bbp_get_reply_statuses() {
		$statuses = array(
			bbp_get_public_status_id()  => _x( 'Publish', 'Publish the reply', 'bbpress' ),
			bbp_get_spam_status_id()    => _x( 'Spam', 'Spam the reply', 'bbpress' ),
			bbp_get_trash_status_id()   => _x( 'Trash', 'Trash the reply', 'bbpress' ),
			bbp_get_pending_status_id() => _x( 'Pending', 'Mark reply as pending', 'bbpress' ),
		);
		$this->assertSame( $statuses, bbp_get_reply_statuses() );

		$reply_id = 123;
		$filter   = function( $available, $id ) use ( $reply_id ) {
			$this->assertSame( $reply_id, $id );
			$available['archived'] = 'Archived';
			return $available;
		};
		add_filter( 'bbp_get_reply_statuses', $filter, 10, 2 );
		try {
			$statuses['archived'] = 'Archived';
			$this->assertSame( $statuses, bbp_get_reply_statuses( $reply_id ) );
		} finally {
			remove_filter( 'bbp_get_reply_statuses', $filter );
		}
	}

	/**
	 * @covers ::bbp_get_reply_toggles
	 */
	public function test_bbp_get_reply_toggles() {
		$toggles = array(
			'bbp_toggle_reply_spam',
			'bbp_toggle_reply_trash',
			'bbp_toggle_reply_approve',
		);
		$this->assertSame( $toggles, bbp_get_reply_toggles() );

		$reply_id = 123;
		$filter   = function( $available, $id ) use ( $reply_id ) {
			$this->assertSame( $reply_id, $id );
			$available[] = 'bbp_toggle_reply_archive';
			return $available;
		};
		add_filter( 'bbp_get_toggle_reply_actions', $filter, 10, 2 );
		try {
			$toggles[] = 'bbp_toggle_reply_archive';
			$this->assertSame( $toggles, bbp_get_reply_toggles( $reply_id ) );
		} finally {
			remove_filter( 'bbp_get_toggle_reply_actions', $filter );
		}
	}

	/**
	 * @covers ::bbp_get_public_reply_statuses
	 */
	public function test_bbp_get_public_reply_statuses() {
		$this->assertSame( array( bbp_get_public_status_id() ), bbp_get_public_reply_statuses() );

		$filter = function( $statuses ) {
			$statuses[] = 'archived';
			return $statuses;
		};
		add_filter( 'bbp_get_public_reply_statuses', $filter );
		try {
			$this->assertSame( array( bbp_get_public_status_id(), 'archived' ), bbp_get_public_reply_statuses() );
		} finally {
			remove_filter( 'bbp_get_public_reply_statuses', $filter );
		}
	}

	/**
	 * @covers ::bbp_get_non_public_reply_statuses
	 */
	public function test_bbp_get_non_public_reply_statuses() {
		$statuses = array(
			bbp_get_trash_status_id(),
			bbp_get_spam_status_id(),
			bbp_get_pending_status_id(),
		);
		$this->assertSame( $statuses, bbp_get_non_public_reply_statuses() );

		$filter = function( $available ) {
			$available[] = 'archived';
			return $available;
		};
		add_filter( 'bbp_get_non_public_reply_statuses', $filter );
		try {
			$statuses[] = 'archived';
			$this->assertSame( $statuses, bbp_get_non_public_reply_statuses() );
		} finally {
			remove_filter( 'bbp_get_non_public_reply_statuses', $filter );
		}
	}

	/**
	 * @covers ::bbp_spam_reply
	 */
	public function test_bbp_spam_reply() {

		// Create a forum
		$f = $this->factory->forum->create();

		// Create a topic
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			)
		) );

		// Create some replies
		$r = $this->factory->reply->create_many( 3, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			)
		) );

		bbp_spam_reply( $r[1] );

		$reply_post_status = bbp_get_reply_status( $r[1] );
		$this->assertSame( 'spam', $reply_post_status );

		$reply_spam_meta_status = get_post_meta( $r[1], '_bbp_spam_meta_status', true );
		$this->assertSame( 'publish', $reply_spam_meta_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '2', $topic_reply_count );
	}

	/**
	 * @covers ::bbp_spam_reply
	 * @covers ::bbp_unspam_reply
	 * @covers ::bbp_approve_reply
	 * @covers ::bbp_unapprove_reply
	 */
	public function test_reply_status_helpers_return_non_object_lookups() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$functions = array(
			'bbp_spam_reply',
			'bbp_unspam_reply',
			'bbp_approve_reply',
			'bbp_unapprove_reply',
		);
		$result = array();
		$filter = function() use ( &$result ) {
			return $result;
		};

		add_filter( 'bbp_get_reply', $filter );
		try {
			foreach ( array( array(), array( 'custom' => 'reply' ) ) as $result ) {
				foreach ( $functions as $function ) {
					$this->assertSame( $result, $function( $reply_id ) );
				}
			}
		} finally {
			remove_filter( 'bbp_get_reply', $filter );
		}

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
	}

	/**
	 * @covers ::bbp_update_counts_on_transition_post_status
	 */
	public function test_status_transitions_update_reply_counts_once() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_ids = $this->factory->reply->create_many( 2, array(
			'post_author' => $user_id,
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		bbp_update_topic_reply_count( $topic_id );
		bbp_update_topic_reply_count_hidden( $topic_id );
		bbp_update_forum_reply_count( $forum_id );
		bbp_update_forum_reply_count_hidden( $forum_id );
		bbp_update_user_reply_count( $user_id, 2 );

		wp_trash_post( $reply_ids[0] );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $user_id, true ) );

		bbp_spam_reply( $reply_ids[0] );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $user_id, true ) );

		bbp_unspam_reply( $reply_ids[0] );
		wp_untrash_post( $reply_ids[0] );
		$this->assertSame( 2, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 0, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 2, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 2, bbp_get_user_reply_count( $user_id, true ) );

		bbp_unapprove_reply( $reply_ids[0] );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $user_id, true ) );

		bbp_spam_reply( $reply_ids[0] );
		bbp_unspam_reply( $reply_ids[0] );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $user_id, true ) );

		bbp_approve_reply( $reply_ids[0] );
		$this->assertSame( 2, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 0, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 2, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 2, bbp_get_user_reply_count( $user_id, true ) );
	}

	/**
	 * @covers ::bbp_update_counts_on_transition_post_status
	 * @ticket BBP3678
	 */
	public function test_custom_non_public_status_updates_reply_counts() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_author' => $user_id,
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );
		$add_archived = function( $statuses ) {
			$statuses[] = 'archived';

			return $statuses;
		};

		add_filter( 'bbp_get_non_public_reply_statuses', $add_archived );

		try {
			wp_update_post( array(
				'ID'          => $reply_id,
				'post_status' => 'archived',
			) );

			$this->assertSame( 0, bbp_get_topic_reply_count( $topic_id, true ) );
			$this->assertSame( 1, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
			$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 0, bbp_get_user_reply_count( $user_id, true ) );

			wp_update_post( array(
				'ID'          => $reply_id,
				'post_status' => bbp_get_public_status_id(),
			) );

			$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
			$this->assertSame( 0, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_user_reply_count( $user_id, true ) );
		} finally {
			remove_filter( 'bbp_get_non_public_reply_statuses', $add_archived );
		}
	}

	/**
	 * @covers ::bbp_update_reply_walker
	 */
	public function test_deleting_hidden_reply_recounts_hidden_totals() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		bbp_spam_reply( $reply_id );
		wp_delete_post( $reply_id, true );

		$this->assertSame( 0, bbp_get_topic_reply_count_hidden( $topic_id, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
	}

	/**
	 * @covers ::bbp_unspam_reply
	 */
	public function test_bbp_unspam_reply() {

		// Create a forum
		$f = $this->factory->forum->create();

		// Create a topic
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			)
		) );

		// Create some replies
		$r = $this->factory->reply->create_many( 3, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			)
		) );

		bbp_spam_reply( $r[1] );

		$reply_post_status = bbp_get_reply_status( $r[1] );
		$this->assertSame( 'spam', $reply_post_status );

		$reply_spam_meta_status = get_post_meta( $r[1], '_bbp_spam_meta_status', true );
		$this->assertSame( 'publish', $reply_spam_meta_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '2', $topic_reply_count );

		bbp_unspam_reply( $r[1] );

		$reply_post_status = bbp_get_reply_status( $r[1] );
		$this->assertSame( 'publish', $reply_post_status );

		$reply_spam_meta_status = get_post_meta( $r[1], '_bbp_spam_meta_status', true );
		$this->assertSame( '', $reply_spam_meta_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '3', $topic_reply_count );
	}

	/**
	 * @covers ::bbp_unspam_reply
	 */
	public function test_bbp_unspam_reply_ignores_malformed_previous_status() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		bbp_spam_reply( $reply_id );
		update_post_meta( $reply_id, '_bbp_spam_meta_status', array( 'invalid' ) );

		$this->assertSame( $reply_id, bbp_unspam_reply( $reply_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
	}

	/**
	 * @covers ::bbp_approve_reply
	 */
	public function test_bbp_approve_reply() {

		// Create a forum.
		$f = $this->factory->forum->create();

		// Create a topic.
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		// Create some replies.
		$r1 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_post_status = bbp_get_reply_status( $r1 );
		$this->assertSame( 'publish', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '1', $topic_reply_count );

		$r2 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_post_status = bbp_get_reply_status( $r2 );
		$this->assertSame( 'pending', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '1', $topic_reply_count );

		bbp_approve_reply( $r2 );

		$reply_post_status = bbp_get_reply_status( $r2 );
		$this->assertSame( 'publish', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '2', $topic_reply_count );
	}

	/**
	 * @covers ::bbp_insert_reply
	 * @covers ::bbp_approve_reply
	 * @ticket BBP2732
	 */
	public function test_pending_reply_does_not_duplicate_published_positions() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$meta     = array( 'forum_id' => $forum_id, 'topic_id' => $topic_id );
		$first_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 10:00:00', 'reply_meta' => $meta ) );
		$pending  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id(), 'post_date' => '2025-01-01 11:00:00', 'reply_meta' => $meta ) );
		$last_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 12:00:00', 'reply_meta' => $meta ) );

		$this->assertSame( 1, (int) get_post_field( 'menu_order', $first_id ) );
		$this->assertSame( 0, (int) get_post_field( 'menu_order', $pending ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $last_id ) );
		bbp_get_reply_position( $pending );
		$this->assertSame( 0, (int) get_post_field( 'menu_order', $pending ) );

		$per_page = static function() {
			return 3;
		};
		add_filter( 'bbp_get_replies_per_page', $per_page );
		try {
			$this->assertStringNotContainsString( 'paged=2', bbp_get_reply_url( $last_id ) );
			bbp_approve_reply( $pending );
			$this->assertStringContainsString( 'paged=2', bbp_get_reply_url( $last_id ) );
		} finally {
			remove_filter( 'bbp_get_replies_per_page', $per_page );
		}

		$this->assertSame( 1, (int) get_post_field( 'menu_order', $first_id ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $pending ) );
		$this->assertSame( 3, (int) get_post_field( 'menu_order', $last_id ) );
	}

	/**
	 * @covers ::bbp_insert_reply
	 * @covers ::bbp_update_reply_positions_on_status_change
	 * @ticket BBP2732
	 */
	public function test_publishing_draft_reply_updates_published_positions() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$meta     = array( 'forum_id' => $forum_id, 'topic_id' => $topic_id );
		$first_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 10:00:00', 'reply_meta' => $meta ) );
		$draft_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => 'draft', 'post_date' => '2025-01-01 11:00:00', 'reply_meta' => $meta ) );
		$last_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 12:00:00', 'reply_meta' => $meta ) );

		$this->assertSame( 0, (int) get_post_field( 'menu_order', $draft_id ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $last_id ) );

		wp_update_post( array( 'ID' => $draft_id, 'post_status' => bbp_get_public_status_id(), 'post_date' => '2025-01-01 11:00:00', 'post_date_gmt' => '2025-01-01 11:00:00' ) );

		// WordPress dates a newly published draft at publication time.
		$this->assertSame( 1, (int) get_post_field( 'menu_order', $first_id ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $last_id ) );
		$this->assertSame( 3, (int) get_post_field( 'menu_order', $draft_id ) );
	}

	/**
	 * @covers ::bbp_unapprove_reply
	 * @covers ::bbp_approve_reply
	 * @covers ::bbp_update_reply_positions_on_status_change
	 * @ticket BBP2732
	 */
	public function test_unapproving_reply_compacts_public_positions() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$meta     = array( 'forum_id' => $forum_id, 'topic_id' => $topic_id );
		$first_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 10:00:00', 'reply_meta' => $meta ) );
		$middle   = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 11:00:00', 'reply_meta' => $meta ) );
		$last_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 12:00:00', 'reply_meta' => $meta ) );

		$per_page = static function() {
			return 3;
		};
		add_filter( 'bbp_get_replies_per_page', $per_page );
		try {
			$this->assertStringContainsString( 'paged=2', bbp_get_reply_url( $last_id ) );
			bbp_unapprove_reply( $middle );
			$this->assertSame( 0, (int) get_post_field( 'menu_order', $middle ) );
			$this->assertSame( 1, (int) get_post_field( 'menu_order', $first_id ) );
			$this->assertSame( 2, (int) get_post_field( 'menu_order', $last_id ) );
			$this->assertStringNotContainsString( 'paged=2', bbp_get_reply_url( $last_id ) );

			bbp_approve_reply( $middle );
			$this->assertSame( 2, (int) get_post_field( 'menu_order', $middle ) );
			$this->assertSame( 3, (int) get_post_field( 'menu_order', $last_id ) );
			$this->assertStringContainsString( 'paged=2', bbp_get_reply_url( $last_id ) );
		} finally {
			remove_filter( 'bbp_get_replies_per_page', $per_page );
		}
	}

	/**
	 * @covers ::bbp_get_reply_url
	 * @covers ::bbp_get_reply_position
	 * @ticket BBP2732
	 */
	public function test_public_reply_url_uses_view_all_position_for_moderators() {
		$topic_id = $this->factory->topic->create();
		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 10:00:00' ) );
		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id(), 'post_date' => '2025-01-01 11:00:00' ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 12:00:00' ) );
		$user_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$old_get  = $_GET;
		$old_user = get_current_user_id();
		$per_page = static function() {
			return 3;
		};

		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		add_filter( 'bbp_get_replies_per_page', $per_page );
		try {
			$this->assertStringNotContainsString( 'paged=2', bbp_get_reply_url( $reply_id ) );
			$this->set_current_user( $user_id );
			$_GET['view'] = 'all';
			$this->assertStringContainsString( 'paged=2', bbp_get_reply_url( $reply_id ) );
			$this->assertSame( 2, (int) get_post_field( 'menu_order', $reply_id ) );
		} finally {
			remove_filter( 'bbp_get_replies_per_page', $per_page );
			$_GET = $old_get;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_approve_reply
	 */
	public function test_bbp_approve_reply_preserves_existing_gmt_date() {
		update_option( 'timezone_string', 'America/Chicago' );

		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id(), 'post_date' => '2025-11-02 01:30:00', 'post_date_gmt' => '2025-11-02 07:30:00', 'reply_meta' => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ) ) );

		$this->assertSame( $reply_id, bbp_approve_reply( $reply_id ) );
		$this->assertSame( '2025-11-02 01:30:00', get_post_field( 'post_date', $reply_id ) );
		$this->assertSame( '2025-11-02 07:30:00', get_post_field( 'post_date_gmt', $reply_id ) );
	}

	/**
	 * @covers ::bbp_unapprove_reply
	 */
	public function test_bbp_unapprove_reply() {

		// Create a forum.
		$f = $this->factory->forum->create();

		// Create a topic.
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		// Create some replies.
		$r1 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_post_status = bbp_get_reply_status( $r1 );
		$this->assertSame( 'publish', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '1', $topic_reply_count );

		$r2 = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$reply_post_status = bbp_get_reply_status( $r2 );
		$this->assertSame( 'publish', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '2', $topic_reply_count );

		bbp_unapprove_reply( $r2 );

		$reply_post_status = bbp_get_reply_status( $r2 );
		$this->assertSame( 'pending', $reply_post_status );

		$topic_reply_count = bbp_get_topic_reply_count( $t );
		$this->assertSame( '1', $topic_reply_count );
	}
}
