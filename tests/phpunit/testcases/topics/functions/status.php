<?php

/**
 * Tests for the topic component statuses and types functions.
 *
 * @group topics
 * @group functions
 * @group status
 */
class BBP_Tests_Topics_Functions_Status extends BBP_UnitTestCase {
	private $empty_query_hit = false;

	/**
	 * Simulate a failed reply-position query without a database error string.
	 */
	public function empty_reply_position_query( $query ) {
		if ( 0 === strpos( $query, 'SELECT ID, menu_order FROM ' ) ) {
			$this->empty_query_hit = true;
			return '';
		}
		return $query;
	}

	/**
	 * @covers ::bbp_get_topic_statuses
	 */
	public function test_bbp_get_topic_statuses() {
		$statuses = bbp_get_topic_statuses();

		$this->assertSame( array(
			bbp_get_public_status_id(),
			bbp_get_closed_status_id(),
			bbp_get_spam_status_id(),
			bbp_get_trash_status_id(),
			bbp_get_pending_status_id(),
		), array_keys( $statuses ) );
		$this->assertSame( array( 'Open', 'Closed', 'Spam', 'Trash', 'Pending' ), array_values( $statuses ) );
	}

	/**
	 * @covers ::bbp_get_topic_types
	 */
	public function test_bbp_get_topic_types() {
		$types = bbp_get_topic_types();

		$this->assertSame( array( 'unstick', 'stick', 'super' ), array_keys( $types ) );
		$this->assertSame( array( 'Normal', 'Sticky', 'Super Sticky' ), array_values( $types ) );
	}

	/**
	 * @covers ::bbp_get_topic_toggles
	 */
	public function test_bbp_get_topic_toggles() {
		$this->assertSame( array(
			'bbp_toggle_topic_close',
			'bbp_toggle_topic_stick',
			'bbp_toggle_topic_spam',
			'bbp_toggle_topic_trash',
			'bbp_toggle_topic_approve',
		), bbp_get_topic_toggles() );
	}

	/**
	 * @covers ::bbp_get_public_topic_statuses
	 * @covers ::bbp_get_non_public_topic_statuses
	 */
	public function test_bbp_get_topic_visibility_statuses() {
		$this->assertSame( array(
			bbp_get_public_status_id(),
			bbp_get_closed_status_id(),
		), bbp_get_public_topic_statuses() );
		$this->assertSame( array(
			bbp_get_trash_status_id(),
			bbp_get_spam_status_id(),
			bbp_get_pending_status_id(),
		), bbp_get_non_public_topic_statuses() );
	}

	/**
	 * @covers ::bbp_get_stickies
	 */
	public function test_bbp_get_stickies() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->assertSame( array(), bbp_get_stickies( $forum_id ) );
		$this->assertTrue( bbp_stick_topic( $topic_id ) );
		$this->assertSame( array( $topic_id ), bbp_get_stickies( $forum_id ) );
		$this->assertSame( array(), bbp_get_stickies() );
	}

	/**
	 * @covers ::bbp_get_super_stickies
	 */
	public function test_bbp_get_super_stickies() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->assertSame( array(), bbp_get_super_stickies() );
		$this->assertTrue( bbp_stick_topic( $topic_id, true ) );
		$this->assertSame( array( $topic_id ), bbp_get_super_stickies() );
		$this->assertSame( array( $topic_id ), bbp_get_stickies() );
	}

	/**
	 * @covers ::bbp_close_topic
	 */
	public function test_bbp_close_topic() {
		$topic_id = $this->factory->topic->create();

		$this->assertSame( $topic_id, bbp_close_topic( $topic_id ) );
		$this->assertSame( bbp_get_closed_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_meta( $topic_id, '_bbp_status', true ) );
		$this->assertFalse( bbp_close_topic( $topic_id ) );
	}

	/**
	 * @covers ::bbp_open_topic
	 */
	public function test_bbp_open_topic() {
		$topic_id = $this->factory->topic->create();

		$this->assertFalse( bbp_open_topic( $topic_id ) );
		bbp_close_topic( $topic_id );
		$this->assertSame( $topic_id, bbp_open_topic( $topic_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_status', true ) );
	}

	/**
	 * @covers ::bbp_open_topic
	 */
	public function test_bbp_open_topic_ignores_malformed_previous_status() {
		$topic_id = $this->factory->topic->create();

		bbp_close_topic( $topic_id );
		update_post_meta( $topic_id, '_bbp_status', array( 'invalid' ) );

		$this->assertSame( $topic_id, bbp_open_topic( $topic_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
	}

	/**
	 * @covers ::bbp_close_topic
	 * @covers ::bbp_open_topic
	 * @covers ::bbp_spam_topic
	 * @covers ::bbp_unspam_topic
	 * @covers ::bbp_approve_topic
	 * @covers ::bbp_unapprove_topic
	 */
	public function test_topic_status_helpers_return_non_object_lookups() {
		$topic_id = $this->factory->topic->create();
		$functions = array(
			'bbp_close_topic',
			'bbp_open_topic',
			'bbp_spam_topic',
			'bbp_unspam_topic',
			'bbp_approve_topic',
			'bbp_unapprove_topic',
		);
		$result = array();
		$filter = function() use ( &$result ) {
			return $result;
		};

		add_filter( 'bbp_get_topic', $filter );
		try {
			foreach ( array( array(), array( 'custom' => 'topic' ) ) as $result ) {
				foreach ( $functions as $function ) {
					$this->assertSame( $result, $function( $topic_id ) );
				}
			}
		} finally {
			remove_filter( 'bbp_get_topic', $filter );
		}

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
	}

	/**
	 * @covers ::bbp_spam_topic
	 * @covers ::bbp_unspam_topic
	 */
	public function test_spam_and_unspam_topic_preserve_tags_and_quoted_content() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$topic_id = $this->factory->topic->create( array( 'post_content' => "A quoted 'topic'" ) );
		$taxonomy = bbp_get_topic_tag_tax_id();
		wp_set_object_terms( $topic_id, 'tagged', $taxonomy );

		$this->assertSame( $topic_id, bbp_spam_topic( $topic_id ) );
		$this->assertFalse( has_term( 'tagged', $taxonomy, $topic_id ) );
		$this->assertSame( "A quoted 'topic'", get_post_field( 'post_content', $topic_id ) );

		$this->assertSame( $topic_id, bbp_unspam_topic( $topic_id ) );
		$this->assertTrue( has_term( 'tagged', $taxonomy, $topic_id ) );
		$this->assertSame( "A quoted 'topic'", get_post_field( 'post_content', $topic_id ) );
	}

	/**
	 * @covers ::bbp_unspam_topic
	 */
	public function test_bbp_unspam_topic_ignores_malformed_previous_status() {
		$topic_id = $this->factory->topic->create();

		bbp_spam_topic( $topic_id );
		update_post_meta( $topic_id, '_bbp_spam_meta_status', array( 'invalid' ) );

		$this->assertSame( $topic_id, bbp_unspam_topic( $topic_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
	}

	/**
	 * @covers ::bbp_update_topic_reply_positions
	 * @ticket BBP3794
	 */
	public function test_reply_position_recount_skips_missing_query_results() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$position = (int) get_post_field( 'menu_order', $reply_id );

		add_filter( 'query', array( $this, 'empty_reply_position_query' ) );
		try {
			bbp_update_topic_reply_positions( $topic_id );
		} finally {
			remove_filter( 'query', array( $this, 'empty_reply_position_query' ) );
		}

		$this->assertTrue( $this->empty_query_hit );
		$this->assertSame( $position, (int) get_post_field( 'menu_order', $reply_id ) );
	}

	/**
	 * @covers ::bbp_update_topic_reply_positions
	 * @ticket BBP2732
	 */
	public function test_topic_spam_and_restore_reindex_replies_once_per_batch() {
		$topic_id = $this->factory->topic->create();
		$reply_ids = $this->factory->reply->create_many( 3, array( 'post_parent' => $topic_id ) );
		$queries = 0;
		$count_query = static function( $query ) use ( &$queries ) {
			if ( 0 === strpos( $query, 'SELECT ID, menu_order FROM ' ) ) {
				++$queries;
			}
			return $query;
		};

		add_filter( 'query', $count_query );
		try {
			bbp_spam_topic( $topic_id );
			$this->assertSame( 1, $queries );
			$this->assertSame( array( 0, 0, 0 ), array_map( 'intval', wp_list_pluck( array_map( 'get_post', $reply_ids ), 'menu_order' ) ) );

			$queries = 0;
			bbp_unspam_topic( $topic_id );
			$this->assertSame( 1, $queries );
			$this->assertSame( array( 1, 2, 3 ), array_map( 'intval', wp_list_pluck( array_map( 'get_post', $reply_ids ), 'menu_order' ) ) );
		} finally {
			remove_filter( 'query', $count_query );
		}
	}

	/**
	 * @covers ::bbp_close_topic
	 * @covers ::bbp_open_topic
	 */
	public function test_bbp_open_topic_restores_previous_pending_status() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_pending_status_id() ) );

		$this->assertSame( $topic_id, bbp_close_topic( $topic_id ) );
		$this->assertSame( bbp_get_pending_status_id(), get_post_meta( $topic_id, '_bbp_status', true ) );
		$this->assertSame( $topic_id, bbp_open_topic( $topic_id ) );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $topic_id ) );
	}

	/**
	 * @covers ::bbp_close_topic
	 * @covers ::bbp_open_topic
	 * @ticket BBP3583
	 */
	public function test_bbp_close_and_open_topic_without_revision_support() {
		$topic_id = $this->factory->topic->create();
		$post_type = bbp_get_topic_post_type();

		remove_post_type_support( $post_type, 'revisions' );

		try {
			$this->assertSame( $topic_id, bbp_close_topic( $topic_id ) );
			$this->assertSame( $topic_id, bbp_open_topic( $topic_id ) );
			$this->assertFalse( post_type_supports( $post_type, 'revisions' ) );
		} finally {
			add_post_type_support( $post_type, 'revisions' );
		}
	}

	/**
	 * @covers ::bbp_spam_topic
	 * @covers ::bbp_update_counts_on_transition_post_status
	 */
	public function test_bbp_spam_topic() {
		$f = $this->factory->forum->create();

		$now = time();
		$post_date_topic = date( 'Y-m-d H:i:s', $now - 60 * 60 * 100 );
		$post_date_reply = date( 'Y-m-d H:i:s', $now - 60 * 60 * 80 );

		$topic_time = '4 days, 4 hours ago';
		$reply_time = '3 days, 8 hours ago';

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'post_date' => $post_date_topic,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'post_date' => $post_date_reply,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Before topic is spammed
		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_forum_last_active_time( $f );
		$this->assertSame( $reply_time, $last_active_time );

		$count = bbp_get_topic_reply_count( $t, true, true );
		$this->assertSame( 2, $count );

		$count = bbp_get_topic_reply_count_hidden( $t, true, true );
		$this->assertSame( 0, $count );

		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_forum_last_active_time( $f );
		$this->assertSame( $reply_time, $last_active_time );

		// Do the spamming
		bbp_spam_topic( $t );

		// After topic is spammed
		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 0, $count );

		$count = bbp_get_forum_topic_count_hidden( $f, true, true );
		$this->assertSame( 1, $count );

		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 0, $count );

		$last_topic_id = bbp_get_forum_last_topic_id( $f );
		$this->assertSame( 0, $last_topic_id );

		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( 0, $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( 0, $last_active_id );

		$last_active_time = bbp_get_forum_last_active_time( $f );
		$this->assertSame( $topic_time, $last_active_time );

		$count = bbp_get_topic_reply_count( $t, true, true );
		$this->assertSame( 0, $count );

		$count = bbp_get_topic_reply_count_hidden( $t, true, true );
		$this->assertSame( 2, $count );

		$last_active_id = bbp_get_topic_last_active_id( $t );
		$this->assertSame( $t, $last_active_id );

		$last_active_time = bbp_get_topic_last_active_time( $t );
		$this->assertSame( $topic_time, $last_active_time );

		$topic_spam_status = get_post_status( $t );
		$this->assertSame( bbp_get_spam_status_id(), $topic_spam_status );

		$topic_meta_pre_spammed_replies = get_post_meta( $t, '_bbp_pre_spammed_replies', true );
		$this->assertEqualSets( array( $r[1], $r[0] ), $topic_meta_pre_spammed_replies );

		$topic_spam_meta_status = get_post_meta( $t, '_bbp_spam_meta_status', true );
		$this->assertSame( bbp_get_public_status_id(), $topic_spam_meta_status );
	}

	/**
	 * @covers ::bbp_update_counts_on_transition_post_status
	 */
	public function test_status_transitions_update_topic_counts_once() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_ids = $this->factory->topic->create_many( 2, array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		bbp_update_forum_topic_count( $forum_id );
		bbp_update_forum_topic_count_hidden( $forum_id );
		bbp_update_user_topic_count( $user_id, 2 );

		wp_trash_post( $topic_ids[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $user_id, true ) );

		bbp_spam_topic( $topic_ids[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $user_id, true ) );

		bbp_unspam_topic( $topic_ids[0] );
		wp_untrash_post( $topic_ids[0] );
		$this->assertSame( 2, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 2, bbp_get_user_topic_count( $user_id, true ) );

		bbp_close_topic( $topic_ids[0] );
		bbp_open_topic( $topic_ids[0] );
		$this->assertSame( 2, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 2, bbp_get_user_topic_count( $user_id, true ) );

		bbp_unapprove_topic( $topic_ids[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $user_id, true ) );

		bbp_spam_topic( $topic_ids[0] );
		bbp_unspam_topic( $topic_ids[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $user_id, true ) );

		bbp_approve_topic( $topic_ids[0] );
		$this->assertSame( 2, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 2, bbp_get_user_topic_count( $user_id, true ) );
	}

	/**
	 * @covers ::bbp_update_counts_on_transition_post_status
	 * @ticket BBP3678
	 */
	public function test_custom_non_public_status_updates_topic_and_forum_counts() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->reply->create( array(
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

		add_filter( 'bbp_get_non_public_topic_statuses', $add_archived );

		try {
			wp_update_post( array(
				'ID'          => $topic_id,
				'post_status' => 'archived',
			) );

			$this->assertSame( 0, bbp_get_forum_topic_count( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 0, bbp_get_user_topic_count( $user_id, true ) );

			wp_update_post( array(
				'ID'          => $topic_id,
				'post_status' => bbp_get_public_status_id(),
			) );

			$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
			$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_user_topic_count( $user_id, true ) );
		} finally {
			remove_filter( 'bbp_get_non_public_topic_statuses', $add_archived );
		}
	}

	/**
	 * @covers ::bbp_spam_topic_replies
	 */
	public function test_bbp_spam_topic_replies() {
		$f = $this->factory->forum->create();

		$now = time();
		$post_date_topic = date( 'Y-m-d H:i:s', $now - 60 * 60 * 100 );
		$post_date_reply = date( 'Y-m-d H:i:s', $now - 60 * 60 * 80 );

		$topic_time = '4 days, 4 hours ago';
		$reply_time = '3 days, 8 hours ago';

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'post_date' => $post_date_topic,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'post_date' => $post_date_reply,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		bbp_spam_topic_replies( $t );

		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 0, $count );

		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( $t, $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( $t, $last_active_id );

		// ToDo: Result should be topic time when a topic has no replies
	//	$last_active_time = bbp_get_forum_last_active_time( $f );
	//	$this->assertSame( $topic_time, $last_active_time );

		$count = bbp_get_topic_reply_count( $t, true, true );
		$this->assertSame( 0, $count );

		$count = bbp_get_topic_reply_count_hidden( $t, true, true );
		$this->assertSame( 2, $count );

		// ToDo: Result should be 0 when a topic has no replies
	//	$last_reply_id = bbp_get_topic_last_reply_id( $t );
	//	$this->assertSame( $t, $last_reply_id );

		$last_active_id = bbp_get_topic_last_active_id( $t );
		$this->assertSame( $t, $last_active_id );

		$last_active_time = bbp_get_topic_last_active_time( $t );
		$this->assertSame( $topic_time, $last_active_time );

		$topic_meta_pre_spammed_replies = get_post_meta( $t, '_bbp_pre_spammed_replies', true );
		$this->assertEqualSets( array( $r[1], $r[0] ), $topic_meta_pre_spammed_replies );

		foreach ( $r as $reply ) {
			$reply_status = get_post_status( $reply );
			$this->assertSame( bbp_get_trash_status_id(), $reply_status );

			$reply_meta_status = get_post_meta( $reply, '_wp_trash_meta_status', true );
			$this->assertSame( bbp_get_public_status_id(), $reply_meta_status );
		}
	}

	/**
	 * @covers ::bbp_unspam_topic
	 * @covers ::bbp_update_counts_on_transition_post_status
	 */
	public function test_bbp_unspam_topic() {
		$f = $this->factory->forum->create();

		$now = time();
		$post_date_topic = date( 'Y-m-d H:i:s', $now - 60 * 60 * 100 );
		$post_date_reply = date( 'Y-m-d H:i:s', $now - 60 * 60 * 80 );

		$topic_time = '4 days, 4 hours ago';
		$reply_time = '3 days, 8 hours ago';

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'post_date' => $post_date_topic,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'post_date' => $post_date_reply,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		bbp_spam_topic( $t );

		bbp_unspam_topic( $t );

		$topic_status = get_post_status( $t );
		$this->assertSame( bbp_get_public_status_id(), $topic_status );

		$this->assertEquals( '', get_post_meta( $t, '_bbp_pre_spammed_replies', true ) );
		$this->assertEquals( array(), get_post_meta( $t, '_bbp_pre_spammed_replies', false ) );

		$this->assertEquals( '', get_post_meta( $t, '_bbp_spam_meta_status', true ) );
		$this->assertEquals( array(), get_post_meta( $t, '_bbp_spam_meta_status', false ) );

		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 1, $count );

		$count = bbp_get_forum_topic_count_hidden( $f, true, true );
		$this->assertSame( 0, $count );

		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 2, $count );

		$last_topic_id = bbp_get_forum_last_topic_id( $f );
		$this->assertSame( $t, $last_topic_id );

		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_forum_last_active_time( $f );
		$this->assertSame( $reply_time, $last_active_time );

		$count = bbp_get_topic_reply_count( $t, true, true );
		$this->assertSame( 2, $count );

		$count = bbp_get_topic_reply_count_hidden( $t, true, true );
		$this->assertSame( 0, $count );

		$last_reply_id = bbp_get_topic_last_reply_id( $t );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_topic_last_active_id( $t );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_topic_last_active_time( $t );
		$this->assertSame( $reply_time, $last_active_time );
	}

	/**
	 * @covers ::bbp_update_counts_on_transition_post_status
	 * @ticket BBP3678
	 */
	public function test_repeated_topic_status_cascades_do_not_drift_forum_reply_count() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->reply->create_many( 2, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		for ( $i = 0; $i < 2; $i++ ) {
			bbp_spam_topic( $topic_id );
			$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );

			bbp_unspam_topic( $topic_id );
			$this->assertSame( 2, bbp_get_forum_reply_count( $forum_id, false, true ) );

			wp_trash_post( $topic_id );
			$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );

			wp_untrash_post( $topic_id );
			$this->assertSame( 2, bbp_get_forum_reply_count( $forum_id, false, true ) );
		}
	}

	/**
	 * @covers ::bbp_unspam_topic_replies
	 */
	public function test_bbp_unspam_topic_replies() {
		$f = $this->factory->forum->create();

		$now = time();
		$post_date_topic = date( 'Y-m-d H:i:s', $now - 60 * 60 * 100 );
		$post_date_reply = date( 'Y-m-d H:i:s', $now - 60 * 60 * 80 );

		$topic_time = '4 days, 4 hours ago';
		$reply_time = '3 days, 8 hours ago';

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'post_date' => $post_date_topic,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'post_date' => $post_date_reply,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		bbp_spam_topic_replies( $t );

		bbp_unspam_topic_replies( $t );

		$this->assertEquals( '', get_post_meta( $t, '_bbp_pre_spammed_replies', true ) );
		$this->assertEquals( array(), get_post_meta( $t, '_bbp_pre_spammed_replies', false ) );

		foreach ( $r as $reply ) {
			$reply_status = get_post_status( $reply );
			$this->assertSame( bbp_get_public_status_id(), $reply_status );

			$this->assertEquals( '', get_post_meta( $reply, '_wp_trash_meta_status', true ) );
			$this->assertEquals( array(), get_post_meta( $reply, '_wp_trash_meta_status', false ) );
		}

		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 2, $count );

		$last_reply_id = bbp_get_forum_last_reply_id( $f );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_forum_last_active_id( $f );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_forum_last_active_time( $f );
		$this->assertSame( $reply_time, $last_active_time );

		$count = bbp_get_topic_reply_count( $t, true, true );
		$this->assertSame( 2, $count );

		$count = bbp_get_topic_reply_count_hidden( $t, true, true );
		$this->assertSame( 0, $count );

		$last_reply_id = bbp_get_topic_last_reply_id( $t );
		$this->assertSame( $r[1], $last_reply_id );

		$last_active_id = bbp_get_topic_last_active_id( $t );
		$this->assertSame( $r[1], $last_active_id );

		$last_active_time = bbp_get_topic_last_active_time( $t );
		$this->assertSame( $reply_time, $last_active_time );
	}

	/**
	 * @covers ::bbp_stick_topic
	 */
	public function test_bbp_stick_topic() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->assertFalse( bbp_stick_topic( $forum_id ) );
		$this->assertTrue( bbp_stick_topic( $topic_id ) );
		$this->assertSame( array( $topic_id ), bbp_get_stickies( $forum_id ) );
		$this->assertTrue( bbp_stick_topic( $topic_id, true ) );
		$this->assertSame( array( $topic_id ), bbp_get_super_stickies() );
	}

	/**
	 * @covers ::bbp_approve_topic
	 */
	public function test_bbp_approve_topic() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_pending_status_id() ) );

		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( $topic_id, bbp_approve_topic( $topic_id ) );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		$this->assertFalse( bbp_approve_topic( $topic_id ) );
	}

	/**
	 * @covers ::bbp_approve_topic
	 */
	public function test_bbp_approve_topic_preserves_existing_gmt_date() {
		update_option( 'timezone_string', 'America/Chicago' );

		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_pending_status_id(), 'post_date' => '2025-11-02 01:30:00', 'post_date_gmt' => '2025-11-02 07:30:00' ) );

		$this->assertSame( $topic_id, bbp_approve_topic( $topic_id ) );
		$this->assertSame( '2025-11-02 01:30:00', get_post_field( 'post_date', $topic_id ) );
		$this->assertSame( '2025-11-02 07:30:00', get_post_field( 'post_date_gmt', $topic_id ) );
	}

	/**
	 * @covers ::bbp_unapprove_topic
	 */
	public function test_bbp_unapprove_topic() {
		$topic_id = $this->factory->topic->create();

		$this->assertSame( $topic_id, bbp_unapprove_topic( $topic_id ) );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $topic_id ) );
		$this->assertFalse( bbp_unapprove_topic( $topic_id ) );
	}

	/**
	 * @covers ::bbp_unstick_topic
	 */
	public function test_bbp_unstick_topic() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->assertTrue( bbp_unstick_topic( $topic_id ) );
		bbp_stick_topic( $topic_id );
		$this->assertTrue( bbp_unstick_topic( $topic_id ) );
		$this->assertSame( array(), bbp_get_stickies( $forum_id ) );
		bbp_stick_topic( $topic_id, true );
		$this->assertTrue( bbp_unstick_topic( $topic_id ) );
		$this->assertSame( array(), bbp_get_super_stickies() );
	}

	/**
	 * @covers ::bbp_unstick_topic
	 */
	public function test_bbp_unstick_topic_uses_strict_offset() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$this->assertTrue( bbp_stick_topic( $topic_id ) );
		$add_string_id = function ( $stickies, $id ) use ( $forum_id, $topic_id ) {
			if ( $forum_id === $id ) {
				array_unshift( $stickies, (string) $topic_id );
			}

			return $stickies;
		};
		add_filter( 'bbp_get_stickies', $add_string_id, 10, 2 );

		try {
			$this->assertTrue( bbp_unstick_topic( $topic_id ) );
			$this->assertSame( array( (string) $topic_id ), get_post_meta( $forum_id, '_bbp_sticky_topics', true ) );
		} finally {
			remove_filter( 'bbp_get_stickies', $add_string_id, 10 );
		}
	}

	/**
	 * @covers ::bbp_unstick_topic
	 */
	public function test_bbp_unstick_topic_accepts_named_filter_keys() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$this->assertTrue( bbp_stick_topic( $topic_id ) );

		$named_sticky = function ( $stickies, $id ) use ( $forum_id, $topic_id ) {
			if ( $forum_id === $id ) {
				return array( 'topic' => $topic_id );
			}

			return $stickies;
		};
		add_filter( 'bbp_get_stickies', $named_sticky, 10, 2 );

		try {
			$this->assertTrue( bbp_unstick_topic( $topic_id ) );
		} finally {
			remove_filter( 'bbp_get_stickies', $named_sticky, 10 );
		}

		$this->assertSame( array(), bbp_get_stickies( $forum_id ) );
	}
}
