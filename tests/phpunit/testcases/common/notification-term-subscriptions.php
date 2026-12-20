<?php

/**
 * Tests for taxonomy subscription notifications.
 *
 * @group common
 * @group notifications
 */
class BBP_Tests_Common_Notification_Term_Subscriptions extends BBP_UnitTestCase {

	private $mail = array();
	private $subscriber_sources = array();

	public function setUp(): void {
		parent::setUp();

		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		remove_filter( 'bbp_forum_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10 );
		remove_filter( 'bbp_topic_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10 );

		parent::tearDown();
	}

	public function capture_mail( $return, $atts ) {
		$this->mail[] = $atts;

		return true;
	}

	public function capture_subscriber_sources( $user_ids, $post_id, $parent_id, $post_user_ids, $term_user_ids ) {
		$this->subscriber_sources = compact( 'post_user_ids', 'term_user_ids' );

		return $user_ids;
	}

	private function create_topic() {
		$author_id = $this->factory->user->create( array( 'role' => bbp_get_keymaster_role() ) );
		$forum_id  = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create(
			array(
				'post_author' => $author_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id )
			)
		);

		return compact( 'author_id', 'forum_id', 'topic_id' );
	}

	private function mail_headers() {
		return implode( "\n", (array) $this->mail[0]['headers'] );
	}

	private function create_reply( $topic_id, $forum_id ) {
		$author_id = $this->factory->user->create( array( 'role' => bbp_get_keymaster_role() ) );
		$reply_id  = $this->factory->reply->create(
			array(
				'post_author' => $author_id,
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id
				)
			)
		);

		return compact( 'author_id', 'reply_id' );
	}

	private function unsubscribe_query() {
		$matches = array();
		$this->assertSame( 1, preg_match( '/List-Unsubscribe: <([^>]+)>/', $this->mail_headers(), $matches ) );

		$query = array();
		wp_parse_str( wp_parse_url( $matches[1], PHP_URL_QUERY ), $query );

		return $query;
	}

	/**
	 * @covers ::bbp_get_subscription_recipients
	 */
	public function test_reply_recipients_use_the_topic_for_direct_and_filter_added_subscribers() {
		$content = $this->create_topic();
		$reply   = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$direct  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$added   = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_topic_subscription( $direct, $content['topic_id'] );
		bbp_add_user_subscription( $direct, $term_id, 'term' );

		$add_user = function ( $user_ids ) use ( $added ) {
			$user_ids[] = $added;

			return $user_ids;
		};

		add_filter( 'bbp_topic_subscription_user_ids', $add_user );
		try {
			$notification = bbp_get_topic_notification( $reply['reply_id'], $content['topic_id'], $content['forum_id'], $reply['author_id'] );
		} finally {
			remove_filter( 'bbp_topic_subscription_user_ids', $add_user );
		}

		$topic = array(
			'object_id'      => $content['topic_id'],
			'object_type'    => 'post',
			'object_subtype' => bbp_get_topic_post_type()
		);

		$this->assertSame( array( $direct, $added ), $notification['user_ids'] );
		$this->assertSame( array( $direct => $topic, $added => $topic ), $notification['subscriptions'] );
	}

	/**
	 * @covers ::bbp_get_topic_term_subscription_contexts
	 */
	public function test_email_object_subtype_follows_the_filtered_term() {
		$content     = $this->create_topic();
		$user_id     = $this->factory->user->create();
		$tag_id      = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );
		$category_id = $this->factory->term->create( array( 'taxonomy' => 'category' ) );

		wp_set_object_terms( $content['topic_id'], $tag_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_subscription( $user_id, $tag_id, 'term' );

		$replace_term = function ( $contexts ) use ( $user_id, $category_id ) {
			$contexts[ $user_id ]['object_id'] = $category_id;

			return $contexts;
		};

		add_filter( 'bbp_get_topic_term_subscription_contexts', $replace_term );
		try {
			$contexts = bbp_get_topic_term_subscription_contexts( $content['topic_id'], true );
		} finally {
			remove_filter( 'bbp_get_topic_term_subscription_contexts', $replace_term );
		}

		$this->assertSame( 'category', $contexts[ $user_id ]['object_subtype'] );
	}

	/**
	 * @covers ::bbp_get_topic_term_subscription_contexts
	 */
	public function test_email_object_subtypes_skip_incomplete_or_malformed_filtered_objects() {
		$content = $this->create_topic();
		$items   = array(
			41 => array(),
			42 => array( 'object_type' => 'term', 'object_id' => array( 1 ) ),
			43 => array( 'object_type' => new stdClass(), 'object_id' => 1 )
		);
		$filter  = function () use ( $items ) {
			return $items;
		};

		add_filter( 'bbp_get_topic_term_subscription_contexts', $filter );
		try {
			$contexts = bbp_get_topic_term_subscription_contexts( $content['topic_id'], true );
		} finally {
			remove_filter( 'bbp_get_topic_term_subscription_contexts', $filter );
		}

		$this->assertSame( $items, $contexts );
	}

	/**
	 * @covers ::bbp_notify_subscription_recipients
	 */
	public function test_subscription_recipient_actions_wrap_each_batch() {
		$content = $this->create_topic();
		$reply   = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$direct  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$tagged  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_forum_subscription( $direct, $content['forum_id'] );
		bbp_add_user_topic_subscription( $direct, $content['topic_id'] );
		bbp_add_user_subscription( $direct, $term_id, 'term' );
		bbp_add_user_subscription( $tagged, $term_id, 'term' );

		$actions = array(
			'bbp_pre_notify_forum_subscribers',
			'bbp_post_notify_forum_subscribers',
			'bbp_pre_notify_subscribers',
			'bbp_post_notify_subscribers',
			'bbp_pre_notify_subscription_recipients',
			'bbp_post_notify_subscription_recipients'
		);
		$events  = array();
		$capture = function () use ( &$events ) {
			$events[] = array( current_action(), func_get_args() );
		};

		foreach ( $actions as $action ) {
			add_action( $action, $capture, 10, PHP_INT_MAX );
		}

		try {
			bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] );

			// A background job must only include the recipients in this batch.
			bbp_deliver_subscriptions( $reply['reply_id'], array( $tagged ) );
		} finally {
			foreach ( $actions as $action ) {
				remove_action( $action, $capture );
			}
		}

		$forum = array(
			'object_id'      => $content['forum_id'],
			'object_type'    => 'post',
			'object_subtype' => bbp_get_forum_post_type()
		);
		$term  = array(
			'object_id'      => $term_id,
			'object_type'    => 'term',
			'object_subtype' => bbp_get_topic_tag_tax_id()
		);

		// The original actions preserve user list keys, including gaps after batching.
		$topic_args  = array( $content['topic_id'], $content['forum_id'], array( $direct, $tagged ) );
		$reply_args  = array( $reply['reply_id'], $content['topic_id'], array( 1 => $tagged ) );
		$topic_batch = array( $content['topic_id'], $content['forum_id'], array( $direct => $forum, $tagged => $term ) );
		$reply_batch = array( $reply['reply_id'], $content['topic_id'], array( $tagged => $term ) );

		$this->assertSame(
			array(
				array( 'bbp_pre_notify_forum_subscribers',        $topic_args  ),
				array( 'bbp_pre_notify_subscription_recipients',  $topic_batch ),
				array( 'bbp_post_notify_subscription_recipients', $topic_batch ),
				array( 'bbp_post_notify_forum_subscribers',       $topic_args  ),
				array( 'bbp_pre_notify_subscribers',              $reply_args  ),
				array( 'bbp_pre_notify_subscription_recipients',  $reply_batch ),
				array( 'bbp_post_notify_subscription_recipients', $reply_batch ),
				array( 'bbp_post_notify_subscribers',             $reply_args  )
			),
			$events
		);
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_subscribers_for_topic_terms
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_topic_tag_subscriber_receives_new_topic_notification() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create(
			array(
				'role'       => bbp_get_participant_role(),
				'user_email' => 'tag-subscriber@example.org'
			)
		);
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		update_option( '_bbp_enable_subscriptions', array( 'term:' . bbp_get_topic_tag_tax_id() ) );
		add_filter( 'bbp_forum_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10, 5 );

		$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'tag-subscriber@example.org', $this->mail[0]['to'] );
		$this->assertStringContainsString( "To reply, visit the above link and log in.\nReplies to this email will be ignored.", $this->mail[0]['message'] );
		$this->assertStringContainsString( 'subscribed to the topic tag: ' . get_term( $term_id )->name, $this->mail[0]['message'] );
		$this->assertStringContainsString( 'Unsubscribe from this subscription:', $this->mail[0]['message'] );
		$this->assertStringContainsString( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $this->mail_headers() );
		$this->assertSame( (string) $term_id, $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
		$this->assertSame( array(), $this->subscriber_sources['post_user_ids'] );
		$this->assertSame( array( $subscriber_id ), $this->subscriber_sources['term_user_ids'] );
	}

	/**
	 * @ticket BBP3792
	 *
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_disabling_forum_and_tag_emails_preserves_subscriptions() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_forum_subscription( $subscriber_id, $content['forum_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		$forum_type = 'subscriptions:post:' . bbp_get_forum_post_type();
		$tag_type   = 'subscriptions:term:' . bbp_get_topic_tag_tax_id();
		bbp_update_user_notification_preferences( $subscriber_id, array( $forum_type => false, $tag_type => false ) );

		$this->assertFalse( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		$this->assertCount( 0, $this->mail );
		$this->assertTrue( bbp_is_user_subscribed( $subscriber_id, $content['forum_id'] ) );
		$this->assertTrue( bbp_is_user_subscribed( $subscriber_id, $term_id, 'term' ) );

		bbp_update_user_notification_preferences( $subscriber_id, array( $forum_type => null, $tag_type => null ) );
		$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		$this->assertCount( 1, $this->mail );
	}

	/**
	 * @ticket BBP3792
	 *
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_disabling_topic_emails_suppresses_reply_delivery() {
		$content       = $this->create_topic();
		$reply         = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		bbp_add_user_topic_subscription( $subscriber_id, $content['topic_id'] );
		bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:post:' . bbp_get_topic_post_type() => false ) );

		$this->assertFalse( bbp_notify_topic_subscribers( $reply['reply_id'], $content['topic_id'], $content['forum_id'], array(), $reply['author_id'] ) );
		$this->assertCount( 0, $this->mail );
		$this->assertTrue( bbp_is_user_subscribed( $subscriber_id, $content['topic_id'] ) );
	}

	/**
	 * @ticket BBP3792
	 */
	public function test_tag_email_is_used_when_forum_emails_are_disabled() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_forum_subscription( $subscriber_id, $content['forum_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:post:' . bbp_get_forum_post_type() => false ) );

		$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( (string) $term_id, $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
	}

	/**
	 * @ticket BBP3792
	 */
	public function test_subscriber_filter_cannot_bypass_disabled_forum_emails() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$add_user      = function( $user_ids ) use ( $subscriber_id ) {
			$user_ids[] = $subscriber_id;
			return $user_ids;
		};

		bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:post:' . bbp_get_forum_post_type() => false ) );
		add_filter( 'bbp_forum_subscription_user_ids', $add_user );

		try {
			$this->assertFalse( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			$this->assertCount( 0, $this->mail );
		} finally {
			remove_filter( 'bbp_forum_subscription_user_ids', $add_user );
		}
	}

	/**
	 * @ticket BBP3792
	 */
	public function test_topic_email_is_used_when_tag_emails_are_disabled() {
		$content       = $this->create_topic();
		$reply         = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_topic_subscription( $subscriber_id, $content['topic_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:term:' . bbp_get_topic_tag_tax_id() => false ) );

		$this->assertTrue( bbp_notify_topic_subscribers( $reply['reply_id'], $content['topic_id'], $content['forum_id'], array(), $reply['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( (string) $content['topic_id'], $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'post', $this->unsubscribe_query()['object_type'] );
	}

	/**
	 * @ticket BBP3792
	 */
	public function test_tag_email_is_used_when_topic_emails_are_disabled() {
		$content       = $this->create_topic();
		$reply         = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_topic_subscription( $subscriber_id, $content['topic_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:post:' . bbp_get_topic_post_type() => false ) );

		$this->assertTrue( bbp_notify_topic_subscribers( $reply['reply_id'], $content['topic_id'], $content['forum_id'], array(), $reply['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( (string) $term_id, $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
	}

	/**
	 * @ticket BBP3792
	 */
	public function test_custom_taxonomy_email_is_used_when_tag_emails_are_disabled() {
		$taxonomy = 'bbp_test_notification_fallback';
		register_taxonomy( $taxonomy, bbp_get_topic_post_type(), array( 'bbp_subscriptions' => true ) );

		try {
			$content       = $this->create_topic();
			$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
			$tag_id        = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );
			$custom_id     = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );

			wp_set_object_terms( $content['topic_id'], $tag_id, bbp_get_topic_tag_tax_id() );
			wp_set_object_terms( $content['topic_id'], $custom_id, $taxonomy );
			bbp_add_user_subscription( $subscriber_id, $tag_id, 'term' );
			bbp_add_user_subscription( $subscriber_id, $custom_id, 'term' );
			bbp_update_user_notification_preferences( $subscriber_id, array( 'subscriptions:term:' . bbp_get_topic_tag_tax_id() => false ) );

			$notification = bbp_get_forum_notification( $content['topic_id'], $content['forum_id'], $content['author_id'] );
			$this->assertSame( $taxonomy, $notification['subscriptions'][ $subscriber_id ]['object_subtype'] );

			$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			$this->assertCount( 1, $this->mail );
			$this->assertSame( (string) $custom_id, $this->unsubscribe_query()['object_id'] );
			$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
			$this->assertEqualSets( array( $subscriber_id ), bbp_get_subscribers_for_topic_terms( $content['topic_id'] ) );
		} finally {
			unregister_taxonomy( $taxonomy );
		}
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_subscribers_for_topic_terms
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_topic_notification_deduplicates_forum_and_term_subscribers() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create(
			array(
				'role'       => bbp_get_participant_role(),
				'user_email' => 'shared-subscriber@example.org'
			)
		);
		$term_ids      = $this->factory->term->create_many(
			2,
			array( 'taxonomy' => bbp_get_topic_tag_tax_id() )
		);

		wp_set_object_terms( $content['topic_id'], $term_ids, bbp_get_topic_tag_tax_id() );
		bbp_add_user_forum_subscription( $subscriber_id, $content['forum_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_ids[0], 'term' );
		bbp_add_user_subscription( $subscriber_id, $term_ids[1], 'term' );
		add_filter( 'bbp_forum_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10, 5 );

		$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'shared-subscriber@example.org', $this->mail[0]['to'] );
		$this->assertStringContainsString( 'subscribed to the forum: ' . get_the_title( $content['forum_id'] ), $this->mail[0]['message'] );
		$this->assertSame( (string) $content['forum_id'], $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'post', $this->unsubscribe_query()['object_type'] );
		$this->assertSame( array( $subscriber_id ), $this->subscriber_sources['post_user_ids'] );
		$this->assertSame( array(), $this->subscriber_sources['term_user_ids'] );
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_topic_term_subscription_contexts
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_topic_notification_deduplicates_multiple_matching_terms() {
		$content       = $this->create_topic();
		$subscriber_id = $this->factory->user->create(
			array(
				'role'       => bbp_get_participant_role(),
				'user_email' => 'multiple-terms@example.org'
			)
		);
		$term_ids      = $this->factory->term->create_many(
			2,
			array( 'taxonomy' => bbp_get_topic_tag_tax_id() )
		);
		$term_queries  = 0;
		$count_queries = function( $user_ids, $object_id, $type ) use ( &$term_queries ) {
			if ( 'term' === $type ) {
				$term_queries++;
			}

			return $user_ids;
		};

		wp_set_object_terms( $content['topic_id'], $term_ids, bbp_get_topic_tag_tax_id() );
		bbp_add_user_subscription( $subscriber_id, $term_ids[0], 'term' );
		bbp_add_user_subscription( $subscriber_id, $term_ids[1], 'term' );
		update_option( '_bbp_enable_subscriptions', array( 'term:' . bbp_get_topic_tag_tax_id() ) );
		add_filter( 'bbp_get_subscribers', $count_queries, 10, 3 );

		try {
			$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
		} finally {
			remove_filter( 'bbp_get_subscribers', $count_queries, 10 );
		}

		$this->assertCount( 1, $this->mail );
		$this->assertSame( 2, $term_queries );
		$this->assertContains( (int) $this->unsubscribe_query()['object_id'], $term_ids );
		$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_topic_term_subscription_contexts
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_topic_notification_deduplicates_matching_taxonomies() {
		$taxonomy = 'bbp_test_notify_contexts';
		register_taxonomy(
			$taxonomy,
			bbp_get_topic_post_type(),
			array(
				'public'            => true,
				'bbp_subscriptions' => true
			)
		);

		try {
			$content       = $this->create_topic();
			$subscriber_id = $this->factory->user->create(
				array(
					'role'       => bbp_get_participant_role(),
					'user_email' => 'multiple-taxonomies@example.org'
				)
			);
			$tag_id        = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );
			$custom_id     = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );

			wp_set_object_terms( $content['topic_id'], $tag_id, bbp_get_topic_tag_tax_id() );
			wp_set_object_terms( $content['topic_id'], $custom_id, $taxonomy );
			bbp_add_user_subscription( $subscriber_id, $tag_id, 'term' );
			bbp_add_user_subscription( $subscriber_id, $custom_id, 'term' );
			update_option(
				'_bbp_enable_subscriptions',
				array(
					'term:' . bbp_get_topic_tag_tax_id(),
					'term:' . $taxonomy
				)
			);

			$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			$this->assertCount( 1, $this->mail );
			$this->assertContains( (int) $this->unsubscribe_query()['object_id'], array( $tag_id, $custom_id ) );
			$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
		} finally {
			unregister_taxonomy( $taxonomy );
		}
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_topic_term_subscription_contexts
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_topic_tag_subscriber_receives_new_reply_notification() {
		$content       = $this->create_topic();
		$reply         = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$subscriber_id = $this->factory->user->create(
			array(
				'role'       => bbp_get_participant_role(),
				'user_email' => 'tag-reply-subscriber@example.org'
			)
		);
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		update_option( '_bbp_enable_subscriptions', array( 'term:' . bbp_get_topic_tag_tax_id() ) );
		add_filter( 'bbp_topic_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10, 5 );

		$this->assertTrue( bbp_notify_topic_subscribers( $reply['reply_id'], $content['topic_id'], $content['forum_id'], array(), $reply['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'tag-reply-subscriber@example.org', $this->mail[0]['to'] );
		$this->assertStringContainsString( "To reply, visit the above link and log in.\nReplies to this email will be ignored.", $this->mail[0]['message'] );
		$this->assertStringContainsString( 'subscribed to the topic tag: ' . get_term( $term_id )->name, $this->mail[0]['message'] );
		$this->assertSame( (string) $term_id, $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
		$this->assertSame( array(), $this->subscriber_sources['post_user_ids'] );
		$this->assertSame( array( $subscriber_id ), $this->subscriber_sources['term_user_ids'] );
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_reply_notification_deduplicates_topic_and_term_subscribers() {
		$content       = $this->create_topic();
		$reply         = $this->create_reply( $content['topic_id'], $content['forum_id'] );
		$subscriber_id = $this->factory->user->create(
			array(
				'role'       => bbp_get_participant_role(),
				'user_email' => 'shared-reply-subscriber@example.org'
			)
		);
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $content['topic_id'], $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_topic_subscription( $subscriber_id, $content['topic_id'] );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		update_option(
			'_bbp_enable_subscriptions',
			array(
				'post:' . bbp_get_topic_post_type(),
				'term:' . bbp_get_topic_tag_tax_id()
			)
		);
		add_filter( 'bbp_topic_subscription_user_ids', array( $this, 'capture_subscriber_sources' ), 10, 5 );

		$this->assertTrue( bbp_notify_topic_subscribers( $reply['reply_id'], $content['topic_id'], $content['forum_id'], array(), $reply['author_id'] ) );
		$this->assertCount( 1, $this->mail );
		$this->assertSame( 'shared-reply-subscriber@example.org', $this->mail[0]['to'] );
		$this->assertStringContainsString( 'subscribed to the topic: ' . get_the_title( $content['topic_id'] ), $this->mail[0]['message'] );
		$this->assertSame( (string) $content['topic_id'], $this->unsubscribe_query()['object_id'] );
		$this->assertSame( 'post', $this->unsubscribe_query()['object_type'] );
		$this->assertSame( array( $subscriber_id ), $this->subscriber_sources['post_user_ids'] );
		$this->assertSame( array(), $this->subscriber_sources['term_user_ids'] );
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_get_topic_subscription_taxonomies
	 * @covers ::bbp_get_subscribers_for_topic_terms
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_custom_taxonomy_subscriber_receives_new_topic_notification() {
		$taxonomy = 'bbp_test_notify_subscriptions';
		register_taxonomy(
			$taxonomy,
			bbp_get_topic_post_type(),
			array(
				'public'            => true,
				'bbp_subscriptions' => true,
				'labels'            => array(
					'name'          => 'Subscription Things',
					'singular_name' => 'Subscription Thing'
				)
			)
		);

		try {
			$content       = $this->create_topic();
			$subscriber_id = $this->factory->user->create(
				array(
					'role'       => bbp_get_participant_role(),
					'user_email' => 'custom-subscriber@example.org'
				)
			);
			$term_id       = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );

			wp_set_object_terms( $content['topic_id'], $term_id, $taxonomy );
			bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
			update_option( '_bbp_enable_subscriptions', array( 'term:' . $taxonomy ) );

			$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			$this->assertCount( 1, $this->mail );
			$this->assertSame( 'custom-subscriber@example.org', $this->mail[0]['to'] );
			$this->assertStringContainsString( 'subscribed to the subscription thing: ' . get_term( $term_id )->name, $this->mail[0]['message'] );
			$this->assertSame( (string) $term_id, $this->unsubscribe_query()['object_id'] );
			$this->assertSame( 'term', $this->unsubscribe_query()['object_type'] );
		} finally {
			unregister_taxonomy( $taxonomy );
		}
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_topic_tag_subscriber_without_forum_access_is_not_notified() {
		$author_id = $this->factory->user->create( array( 'role' => bbp_get_keymaster_role() ) );
		$forum_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$topic_id  = $this->factory->topic->create(
			array(
				'post_author' => $author_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id )
			)
		);
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		wp_set_object_terms( $topic_id, $term_id, bbp_get_topic_tag_tax_id() );
		bbp_add_user_subscription( $subscriber_id, $term_id, 'term' );
		update_option( '_bbp_enable_subscriptions', array( 'term:' . bbp_get_topic_tag_tax_id() ) );

		$this->assertFalse( bbp_notify_forum_subscribers( $topic_id, $forum_id, array(), $author_id ) );
		$this->assertSame( array(), $this->mail );
	}
}
