<?php

/**
 * Tests for restoring filters after subscription notifications.
 *
 * @group common
 * @group notifications
 */
class BBP_Tests_Common_Notification_Filters extends BBP_UnitTestCase {

	/** @covers ::bbp_get_mail_subscriptions_rewrite_id */
	public function test_shared_subscriptions_url_uses_front_end_permalinks() {
		$original = get_option( 'permalink_structure' );
		$default  = bbp_get_mail_subscriptions_rewrite_id();

		try {
			$this->set_permalink_structure( '' );
			$this->assertSame( home_url( '/?bbp_mail_subs=1' ), bbp_get_mail_subscriptions_url() );

			$this->set_permalink_structure( '/%postname%/' );
			bbPress::add_rewrite_tags();
			bbPress::add_rewrite_rules();
			bbp_maybe_flush_rewrite_rules();
			$url = bbp_get_mail_subscriptions_url();
			$this->assertSame( home_url( '/forums/subscriptions/' ), $url );
			WP_UnitTestCase::go_to( $url );
			$this->assertSame( '1', get_query_var( 'bbp_mail_subs' ) );
			$this->assertEmpty( get_query_var( bbp_get_user_subscriptions_rewrite_id() ) );
			$this->assertEmpty( get_query_var( bbp_get_mail_unsubscribe_rewrite_id() ) );

			bbpress()->mail_subs_id = 'club_subscriptions';
			$this->set_permalink_structure( '' );
			bbPress::add_rewrite_tags();
			$url = bbp_get_mail_subscriptions_url();
			$this->assertSame( home_url( '/?club_subscriptions=1' ), $url );
			WP_UnitTestCase::go_to( $url );
			$this->assertSame( '1', get_query_var( 'club_subscriptions' ) );

			$this->set_permalink_structure( '/index.php/%postname%' );
			bbPress::add_rewrite_tags();
			bbPress::add_rewrite_rules();
			bbp_maybe_flush_rewrite_rules();
			$url = bbp_get_mail_subscriptions_url();
			$this->assertSame( home_url( '/index.php/forums/subscriptions' ), $url );
			WP_UnitTestCase::go_to( $url );
			$this->assertSame( '1', get_query_var( 'club_subscriptions' ) );
		} finally {
			bbpress()->mail_subs_id = $default;
			remove_rewrite_tag( '%club_subscriptions%' );
			$this->set_permalink_structure( $original );
			bbPress::add_rewrite_rules();
		}
	}

	/**
	 * @covers ::bbp_get_mail_unsubscribe_rewrite_id
	 * @covers ::bbp_get_mail_route_url
	 */
	public function test_signed_links_resolve_with_plain_pretty_and_index_permalinks() {
		$original = get_option( 'permalink_structure' );
		$data     = $this->create_subscribed_content();

		try {
			foreach ( array( '', '/%postname%/', '/index.php/%postname%' ) as $structure ) {
				$this->set_permalink_structure( $structure );
				bbPress::add_rewrite_tags();
				bbPress::add_rewrite_rules();
				bbp_maybe_flush_rewrite_rules();

				$url = bbp_get_mail_unsubscribe_url( $data['subscriber_id'], $data['topic_id'] );
				WP_UnitTestCase::go_to( $url );
				$this->assertSame( '1', get_query_var( 'bbp_unsubscribe' ) );
				$this->assertEmpty( get_query_var( bbp_get_mail_subscriptions_rewrite_id() ) );
				$this->assertEmpty( get_query_var( bbp_get_user_subscriptions_rewrite_id() ) );
				$this->assertSame( $data['subscriber_id'], bbp_validate_subscription_unsubscribe_token( $_GET['bbp_subscription_token'], $data['topic_id'] ) );
			}
		} finally {
			$this->set_permalink_structure( $original );
			bbPress::add_rewrite_rules();
		}
	}

	/**
	 * @covers ::bbp_get_mail_subscriptions_slug
	 * @covers ::bbp_get_mail_unsubscribe_slug
	 * @covers ::bbp_get_mail_subscriptions_url
	 * @covers ::bbp_get_mail_unsubscribe_url
	 * @covers ::bbp_get_mail_rewrite_rule
	 */
	public function test_mail_slugs_control_email_links_independently_of_the_profile() {
		$original = get_option( 'permalink_structure' );
		$profile  = bbp_get_user_subscriptions_slug();
		$data     = $this->create_subscribed_content();
		$shared   = static function () {
			return 'community/manage';
		};
		$signed   = static function () {
			return 'community/leave';
		};

		add_filter( 'bbp_get_mail_subscriptions_slug', $shared );
		add_filter( 'bbp_get_mail_unsubscribe_slug',   $signed );

		try {
			$this->set_permalink_structure( '/%postname%/' );
			bbPress::add_rewrite_tags();
			bbPress::add_rewrite_rules();
			bbp_maybe_flush_rewrite_rules();

			$this->assertSame( $profile, bbp_get_user_subscriptions_slug() );
			$this->assertContains( 'community/manage', bbp_get_route_root_slugs() );
			$this->assertContains( 'community/leave', bbp_get_route_root_slugs() );

			$url = bbp_get_mail_subscriptions_url();
			$this->assertSame( home_url( '/community/manage/' ), $url );
			WP_UnitTestCase::go_to( $url );
			$this->assertSame( '1', get_query_var( bbp_get_mail_subscriptions_rewrite_id() ) );

			$url = bbp_get_mail_unsubscribe_url( $data['subscriber_id'], $data['topic_id'] );
			$this->assertSame( home_url( '/community/leave/' ), strtok( $url, '?' ) );
			WP_UnitTestCase::go_to( $url );
			$this->assertSame( '1', get_query_var( bbp_get_mail_unsubscribe_rewrite_id() ) );
			$this->assertSame( $data['subscriber_id'], bbp_validate_subscription_unsubscribe_token( $_GET['bbp_subscription_token'], $data['topic_id'] ) );
		} finally {
			remove_filter( 'bbp_get_mail_subscriptions_slug', $shared );
			remove_filter( 'bbp_get_mail_unsubscribe_slug',   $signed );
			$this->set_permalink_structure( $original );
			bbPress::add_rewrite_rules();
		}
	}

	/**
	 * @covers ::bbp_get_subscription_unsubscribe_slug
	 * @covers ::bbp_get_subscription_unsubscribe_url
	 */
	public function test_existing_unsubscribe_filters_apply_once_to_both_getters() {
		$data = $this->create_subscribed_content();
		$slug = static function ( $value ) {
			return $value . '-custom';
		};
		$link = static function ( $url, $user_id, $object_id, $object_type ) {
			return $url . '#' . $object_type . '-' . $object_id . '-' . $user_id;
		};

		add_filter( 'bbp_get_subscription_unsubscribe_slug', $slug );
		add_filter( 'bbp_get_subscription_unsubscribe_url',  $link, 10, 4 );

		try {
			$this->assertSame( 'forums/unsubscribe-custom', bbp_get_mail_unsubscribe_slug() );
			$this->assertSame( 'forums/unsubscribe-custom', bbp_get_subscription_unsubscribe_slug() );

			$expected = 'post-' . $data['topic_id'] . '-' . $data['subscriber_id'];
			foreach ( array( 'bbp_get_mail_unsubscribe_url', 'bbp_get_subscription_unsubscribe_url' ) as $getter ) {
				$url = $getter( $data['subscriber_id'], $data['topic_id'] );
				$this->assertSame( $expected, wp_parse_url( $url, PHP_URL_FRAGMENT ) );
			}
		} finally {
			remove_filter( 'bbp_get_subscription_unsubscribe_slug', $slug );
			remove_filter( 'bbp_get_subscription_unsubscribe_url',  $link );
		}
	}

	/**
	 * Create public content with a subscribed user.
	 *
	 * @return array Forum, topic, reply, author, and subscriber IDs.
	 */
	private function create_subscribed_content() {
		$subscriber_id = $this->factory->user->create();
		$author_id     = $this->factory->user->create();
		bbp_set_user_role( $subscriber_id, bbp_get_participant_role() );
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );

		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_author' => $author_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_author' => $author_id,
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);

		bbp_add_user_topic_subscription( $subscriber_id, $topic_id );
		bbp_add_user_forum_subscription( $subscriber_id, $forum_id );

		return compact( 'forum_id', 'topic_id', 'reply_id', 'author_id', 'subscriber_id' );
	}

	/**
	 * Strip formatting before decoding literal code in both notification bodies.
	 *
	 * @covers ::bbp_notify_forum_subscribers
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_subscription_emails_decode_code_samples_once() {
		$data     = $this->create_subscribed_content();
		$code     = '<code>&lt;div&gt;$item&#091;&#039;key&#039;] &amp;&amp; &amp;lt;</code>';
		$expected = "<div>\$item['key'] && &lt;";
		$links    = 'See the <a href="https://example.org/guide"><strong>guide</strong></a> or https://example.org/help.';
		$messages = array();
		$markup   = function ( $content ) {
			return str_replace( '<code>', '<code>Example: ', $content );
		};
		$text     = function ( $content ) use ( $expected ) {
			return str_replace( $expected, $expected . ' <end>', $content );
		};
		$capture  = function ( $return, $args ) use ( &$messages ) {
			$messages[] = $args['message'];
			return true;
		};

		wp_update_post( array( 'ID' => $data['topic_id'], 'post_content' => 'Topic: ' . $code . ' ' . $links ) );
		wp_update_post( array( 'ID' => $data['reply_id'], 'post_content' => 'Reply: ' . $code . ' ' . $links ) );

		add_filter( 'bbp_get_subscription_mail_content', $markup );
		add_filter( 'bbp_get_subscription_mail_content', $text, 40 );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_notify_forum_subscribers( $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			bbp_notify_topic_subscribers( $data['reply_id'], $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
		} finally {
			remove_filter( 'bbp_get_subscription_mail_content', $markup );
			remove_filter( 'bbp_get_subscription_mail_content', $text, 40 );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		$this->assertCount( 2, $messages );
		$this->assertStringContainsString( 'Topic: Example: ' . $expected . ' <end>', $messages[0] );
		$this->assertStringContainsString( 'Reply: Example: ' . $expected . ' <end>', $messages[1] );

		foreach ( $messages as $message ) {
			$this->assertStringContainsString( 'See the guide or https://example.org/help.', $message );
			$this->assertStringNotContainsString( 'https://example.org/guide', $message );
		}
	}

	/**
	 * Get the personal unsubscribe URL from a single notification.
	 */
	private function get_unsubscribe_url_from_headers( $headers ) {
		// Select the List-Unsubscribe URL and skip the List-Unsubscribe-Post instructions.
		$links = preg_grep( '/^List-Unsubscribe: /', $headers );
		$this->assertCount( 1, $links );

		return substr( reset( $links ), strlen( 'List-Unsubscribe: <' ), -1 );
	}

	/**
	 * @covers ::bbp_get_subscription_email_address
	 * @dataProvider subscription_email_addresses
	 */
	public function test_bbp_get_subscription_email_address( $recipient, $expected ) {
		$this->assertSame( $expected, bbp_get_subscription_email_address( $recipient ) );
	}

	/**
	 * Single recipients accepted by subscription mail, and malformed inputs.
	 */
	public static function subscription_email_addresses() {
		return array(
			'plain address'        => array( ' jane@example.org ', 'jane@example.org' ),
			'display name'         => array( 'Jane Smith <Jane+news@example.org>', 'Jane+news@example.org' ),
			'brackets alone'       => array( '<jane@example.org>', 'jane@example.org' ),
			'surrounding spaces'   => array( "Jane < jane@example.org >\t ", 'jane@example.org' ),
			'empty brackets'       => array( 'Jane <>', '' ),
			'invalid address'      => array( 'Jane <invalid>', '' ),
			'missing bracket'      => array( 'Jane <jane@example.org', '' ),
			'nested brackets'      => array( 'Jane <<jane@example.org>>', '' ),
			'two pairs'            => array( '<one@example.org> <two@example.org>', '' ),
			'trailing text'        => array( 'Jane <jane@example.org> extra', '' ),
			'comma separated'      => array( 'one@example.org, Jane <jane@example.org>', '' ),
			'line break in name'   => array( "Jane\nSmith <jane@example.org>", '' ),
			'trailing line break'  => array( "Jane <jane@example.org>\r\n", '' ),
			'non-string recipient' => array( array( 'jane@example.org' ), '' ),
		);
	}

	/**
	 * @covers ::bbp_get_subscription_mail_args
	 * @covers ::bbp_send_subscription_emails
	 */
	public function test_subscription_recipients_can_be_sent_in_separate_batches() {
		$addresses = array( 'One <one@example.org>', 'two@example.org', 'three@example.org' );
		$extra     = array(
			'ONE@example.org',
			'invalid',
			'a@example.org,b@example.org',
			'A <a@example.org>, B <b@example.org>',
			"A\nB <b@example.org>",
		);
		$mail      = bbp_get_subscription_mail_args( array_merge( $addresses, $extra ) );
		$sent      = array();
		$capture   = function( $return, $args ) use ( &$sent ) {
			$sent[] = $args['to'];
			return true;
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			foreach ( array_chunk( $mail['recipients'], 2 ) as $batch ) {
				$this->assertTrue( bbp_send_subscription_emails( $batch, 'Subject', 'Message', $mail['headers'] ) );
			}
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		$this->assertSame( $addresses, $sent );
	}

	/**
	 * @covers ::bbp_send_subscription_emails
	 */
	public function test_sender_only_filters_shared_recipient_headers() {
		$keep    = array(
			1      => 'Reply-To: forum@example.org',
			3      => 'X-Bcc: reference@example.org',
			'note' => 'X-Note: Cc: is part of this value',
		);
		$headers = array(
			0 => 'To: group@example.org',
			2 => "\tcC \t: copy@example.org",
			4 => 'bCc: logs@example.org',
			5 => "X-Note: first line\r\nBcc: extra@example.org",
		) + $keep;
		$mails   = array();
		$capture = function( $return, $args ) use ( &$mails ) {
			$mails[] = $args;
			return true;
		};

		$this->assertSame( $headers, bbp_parse_mail_headers( $headers ) );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			$addresses = array( 'one@example.org' );
			$this->assertTrue( bbp_send_subscription_emails( $addresses, 'Subject', 'Message', $headers ) );
			$this->assertFalse( bbp_send_subscription_emails( $addresses, 'Subject', 'Message', array( array( 'invalid' ) ) ) );
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		$this->assertCount( 1, $mails );
		$this->assertSame( $keep, $mails[0]['headers'] );
	}

	/**
	 * @covers ::bbp_notify_topic_subscribers
	 * @covers ::bbp_notify_forum_subscribers
	 * @covers ::bbp_send_subscription_emails
	 */
	public function test_shared_headers_do_not_copy_personalized_notifications() {
		$content = $this->create_subscribed_content();
		$second  = $this->factory->user->create();
		bbp_set_user_role( $second, bbp_get_participant_role() );
		bbp_add_user_forum_subscription( $second, $content['forum_id'] );
		bbp_add_user_topic_subscription( $second, $content['topic_id'] );

		$headers = function( $headers ) {
			$headers[] = 'Reply-To: replies@example.org';
			$headers[] = 'cC: copy@example.org';
			$headers[] = 'BCC: archive@example.org';
			$headers[] = 'To: shared@example.org';
			return implode( "\r\n", $headers );
		};
		$mails   = array();
		$capture = function( $return, $args ) use ( &$mails ) {
			$mails[] = $args;
			return true;
		};

		add_filter( 'bbp_subscription_mail_headers', $headers );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] );
			bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] );
		} finally {
			remove_filter( 'bbp_subscription_mail_headers', $headers );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		$this->assertCount( 4, $mails );
		$addresses = array( get_userdata( $content['subscriber_id'] )->user_email, get_userdata( $second )->user_email );
		foreach ( array( $content['forum_id'], $content['topic_id'] ) as $index => $object_id ) {
			$batch = array_slice( $mails, 2 * $index, 2 );
			$this->assertEqualsCanonicalizing( $addresses, wp_list_pluck( $batch, 'to' ) );
			foreach ( $batch as $mail ) {
				$user = get_user_by( 'email', $mail['to'] );
				$url  = $this->get_unsubscribe_url_from_headers( $mail['headers'] );
				wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );

				$this->assertContains( 'Reply-To: replies@example.org', $mail['headers'] );

				// No To, Cc, or Bcc field should survive, regardless of capitalization.
				$this->assertEmpty( preg_grep( '/^(?:to|cc|bcc):/i', $mail['headers'] ) );
				$this->assertSame( $user->ID, bbp_validate_subscription_unsubscribe_token( $query['bbp_subscription_token'], $object_id ) );
				$this->assertStringContainsString( $url, $mail['message'] );
			}
		}
	}

	/**
	 * @covers ::bbp_notify_forum_subscribers
	 * @covers ::bbp_send_subscription_emails
	 */
	public function test_named_subscriber_keeps_personal_link_when_another_recipient_is_suppressed() {
		$content = $this->create_subscribed_content();
		$skip_id = $this->factory->user->create();
		bbp_set_user_role( $skip_id, bbp_get_participant_role() );
		bbp_add_user_forum_subscription( $skip_id, $content['forum_id'] );

		$address = get_userdata( $content['subscriber_id'] )->user_email;
		$names   = function( $addresses ) use ( $address ) {
			return str_replace( $address, 'Jane <' . $address . '>', $addresses );
		};
		$seen    = array();
		$skip    = function( $email, $user_id ) use ( $skip_id, &$seen ) {
			$seen[] = $user_id;
			if ( $skip_id === $user_id ) {
				$email['to'] = '';
			}
			return $email;
		};
		$mails   = array();
		$capture = function( $return, $args ) use ( &$mails ) {
			$mails[] = $args;
			return true;
		};

		add_filter( 'bbp_get_email_addresses_from_user_ids', $names );
		add_filter( 'bbp_subscription_email', $skip, 10, 2 );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] );
		} finally {
			remove_filter( 'bbp_get_email_addresses_from_user_ids', $names );
			remove_filter( 'bbp_subscription_email', $skip, 10 );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}

		$this->assertEqualsCanonicalizing( array( $skip_id, $content['subscriber_id'] ), $seen );
		$this->assertCount( 1, $mails );
		$this->assertSame( 'Jane <' . $address . '>', $mails[0]['to'] );

		$url = $this->get_unsubscribe_url_from_headers( $mails[0]['headers'] );
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( $content['subscriber_id'], bbp_validate_subscription_unsubscribe_token( $query['bbp_subscription_token'], $content['forum_id'] ) );
	}

	/**
	 * @ticket BBP3785
	 *
	 * @covers ::bbp_notify_topic_subscribers
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_notifications_require_their_subscription_subtype() {
		$content = $this->create_subscribed_content();

		update_option( '_bbp_enable_subscriptions', array( 'post:' . bbp_get_forum_post_type() ) );
		$this->assertFalse( bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );

		update_option( '_bbp_enable_subscriptions', array( 'post:' . bbp_get_topic_post_type() ) );
		$this->assertFalse( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
	}

	/**
	 * Reply mail restores every filter after success and cancellation.
	 */
	public function test_reply_notification_restores_filters() {
		$content        = $this->create_subscribed_content();
		$hooks          = array( 'bbp_get_reply_content', 'bbp_get_topic_title', 'the_title' );
		$identity       = function( $value ) { return $value; };
		$cancel         = function() { return ''; };
		$cancel_subject = function() { return ''; };
		$send           = function() { return true; };

		foreach ( $hooks as $hook ) {
			add_filter( $hook, $identity );
		}
		add_filter( 'pre_wp_mail', $send );

		try {
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), 'before ' . $hook );
			}
			$this->assertTrue( bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}

			add_filter( 'bbp_subscription_mail_message', $cancel );
			$this->assertNull( bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}

			remove_filter( 'bbp_subscription_mail_message', $cancel );
			add_filter( 'bbp_subscription_mail_title', $cancel_subject );
			$this->assertNull( bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}
		} finally {
			remove_filter( 'bbp_subscription_mail_message', $cancel );
			remove_filter( 'bbp_subscription_mail_title', $cancel_subject );
			remove_filter( 'pre_wp_mail', $send );
			foreach ( $hooks as $hook ) {
				bbp_restore_all_filters( $hook );
				remove_filter( $hook, $identity );
			}
		}
	}

	/**
	 * Topic mail restores every filter after success and cancellation.
	 */
	public function test_topic_notification_restores_filters() {
		$content        = $this->create_subscribed_content();
		$hooks          = array( 'bbp_get_topic_content', 'bbp_get_topic_title', 'the_title' );
		$identity       = function( $value ) { return $value; };
		$cancel         = function() { return ''; };
		$cancel_subject = function() { return ''; };
		$send           = function() { return true; };

		foreach ( $hooks as $hook ) {
			add_filter( $hook, $identity );
		}
		add_filter( 'pre_wp_mail', $send );

		try {
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), 'before ' . $hook );
			}
			$this->assertTrue( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}

			add_filter( 'bbp_forum_subscription_mail_message', $cancel );
			$this->assertNull( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}

			remove_filter( 'bbp_forum_subscription_mail_message', $cancel );
			add_filter( 'bbp_forum_subscription_mail_title', $cancel_subject );
			$this->assertNull( bbp_notify_forum_subscribers( $content['topic_id'], $content['forum_id'], array(), $content['author_id'] ) );
			foreach ( $hooks as $hook ) {
				$this->assertSame( 10, has_filter( $hook, $identity ), $hook );
			}
		} finally {
			remove_filter( 'bbp_forum_subscription_mail_message', $cancel );
			remove_filter( 'bbp_forum_subscription_mail_title', $cancel_subject );
			remove_filter( 'pre_wp_mail', $send );
			foreach ( $hooks as $hook ) {
				bbp_restore_all_filters( $hook );
				remove_filter( $hook, $identity );
			}
		}
	}

	public static function subscription_delivery_timing() {
		return array(
			'immediate'  => array( false ),
			'background' => array( true ),
		);
	}

	/**
	 * @dataProvider subscription_delivery_timing
	 * @covers ::bbp_send_subscription_emails_in_groups
	 * @covers ::bbp_schedule_subscription_delivery
	 * @covers ::bbp_deliver_subscriptions
	 */
	public function test_subscription_delivery_modes( $background ) {
		$data    = $this->create_subscribed_content();
		$jobs    = array(
			array( $data['topic_id'], array( $data['subscriber_id'] ) ),
			array( $data['reply_id'], array( $data['subscriber_id'] ) ),
		);
		$emails  = array();
		$capture = function ( $return, $args ) use ( &$emails ) {
			$emails[] = $args;
			return true;
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			foreach ( array( 'group:none', 'group:shared', 'individual:none', 'individual:shared', 'individual:personal' ) as $choice ) {
				list( $mode, $link ) = explode( ':', $choice );
				$emails = array();
				update_option( '_bbp_subscription_delivery', array(
					'mode'       => $mode,
					'link'       => $link,
					'to'         => 'group@example.org',
					'background' => $background,
				) );

				bbp_notify_forum_subscribers( $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
				bbp_notify_topic_subscribers( $data['reply_id'], $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );

				if ( $background ) {
					$this->assertEmpty( $emails );
					foreach ( $jobs as $args ) {
						$this->assertNotFalse( wp_next_scheduled( 'bbp_deliver_subscriptions', $args ) );
						wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
						do_action_ref_array( 'bbp_deliver_subscriptions', $args );
					}
				}

				$this->assertCount( 2, $emails );

				foreach ( $emails as $email ) {
					$headers = implode( "\n", $email['headers'] );
					$this->assertSame( 1, substr_count( $email['message'], 'You are receiving this email' ) );
					$this->assertSame( 'shared' === $link, false !== strpos( $email['message'], bbp_get_mail_subscriptions_url() ) );
					$this->assertSame( 'personal' === $link, false !== strpos( $email['message'], 'bbp_subscription_token' ) );
					$this->assertSame( 'personal' === $link, false !== strpos( $headers, 'List-Unsubscribe: <' ) );
					if ( 'individual' === $mode ) {
						$this->assertSame( get_userdata( $data['subscriber_id'] )->user_email, $email['to'] );
						$this->assertStringNotContainsString( 'Bcc:', $headers );
					} else {
						$this->assertSame( 'group@example.org', $email['to'] );
						$this->assertStringContainsString( 'Bcc:', $headers );
						$this->assertStringNotContainsString( 'List-Unsubscribe', $headers );
						$this->assertStringNotContainsString( 'bbp_subscription_token', $email['message'] );
					}
				}
			}
		} finally {
			foreach ( $jobs as $args ) {
				wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
			}
			remove_filter( 'pre_wp_mail', $capture, 10 );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	public function test_site_health_detects_overdue_subscription_jobs_only() {
		$tests = apply_filters( 'site_status_tests', array() );
		$test  = $tests['direct']['bbp_subscription_delivery']['test'];
		$args  = array( 123, array( 234 ) );

		$this->assertTrue( is_callable( $test ) );
		wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'bbp_unrelated_job', $args );
		try {
			$this->assertSame( 'good', $test()['status'] );
			wp_schedule_single_event( time() - HOUR_IN_SECONDS, 'bbp_deliver_subscriptions', $args );
			$this->assertSame( 'recommended', $test()['status'] );
			wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'bbp_deliver_subscriptions', $args );
			$this->assertSame( 'good', $test()['status'] );
		} finally {
			wp_clear_scheduled_hook( 'bbp_unrelated_job', $args );
			wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
		}
	}

	/**
	 * @covers ::bbp_send_subscription_emails_individually
	 */
	public function test_prepared_subscription_emails_are_sent_individually() {
		$email   = array(
			'to'          => array( 'Jane <jane@example.org>', 'invalid', 'joe@example.org' ),
			'subject'     => 'Subject',
			'message'     => 'Prepared message',
			'headers'     => array( 'Reply-To: help@example.org', 'Cc: copy@example.org', 'Bcc: group@example.org' ),
			'attachments' => array( 'Example' => 'example.txt' ),
		);
		$mails   = array();
		$capture = static function ( $return, $args ) use ( &$mails ) {
			$mails[] = $args;
			return 1 === count( $mails );
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			$this->assertTrue( bbp_send_subscription_emails_individually( $email ) );
		} finally {
			remove_filter( 'pre_wp_mail', $capture );
		}

		$this->assertSame( array( 'Jane <jane@example.org>', 'joe@example.org' ), array_column( $mails, 'to' ) );
		foreach ( $mails as $mail ) {
			$this->assertSame( $email['subject'], $mail['subject'] );
			$this->assertSame( $email['message'], $mail['message'] );
			$this->assertSame( array( 'Reply-To: help@example.org' ), $mail['headers'] );
			$this->assertSame( $email['attachments'], $mail['attachments'] );
		}
	}

	/**
	 * @covers ::bbp_send_subscription_emails
	 * @covers ::bbp_send_subscription_emails_individually
	 */
	public function test_public_sender_resolves_empty_contexts_before_filtering_individual_emails() {
		$data    = $this->create_subscribed_content();
		$address = get_userdata( $data['subscriber_id'] )->user_email;
		$mails   = array();
		$seen    = array();

		$contexts  = static function ( $contexts, $addresses ) use ( &$seen, $data ) {
			$seen[] = array( $contexts, $addresses );

			$contexts[ $data['subscriber_id'] ] = array( 'object_id' => $data['topic_id'] );
			return $contexts;
		};
		$customize = static function ( $email, $user_id, $object_id, $object_type ) use ( &$seen ) {
			$seen[]               = array( $user_id, $object_id, $object_type );
			$email['to']          = array( 'alias@example.org' );
			$email['attachments'] = array( 'example.txt' );
			return $email;
		};
		$capture   = static function ( $return, $email ) use ( &$mails ) {
			$mails[] = $email;
			return true;
		};

		add_filter( 'bbp_get_subscription_email_contexts', $contexts, 10, 2 );
		add_filter( 'bbp_subscription_email', $customize, 10, 4 );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			$this->assertTrue( bbp_send_subscription_emails( array( $address ), 'Subject', 'Body' ) );
		} finally {
			remove_filter( 'bbp_get_subscription_email_contexts', $contexts );
			remove_filter( 'bbp_subscription_email', $customize );
			remove_filter( 'pre_wp_mail', $capture );
		}

		$this->assertSame( array(
			array( array(), array( $address ) ),
			array( $data['subscriber_id'], $data['topic_id'], 'post' ),
		), $seen );
		$this->assertCount( 1, $mails );
		$this->assertSame( array( 'alias@example.org' ), $mails[0]['to'] );
		$this->assertSame( array( 'example.txt' ), $mails[0]['attachments'] );
		$this->assertSame( 1, substr_count( $mails[0]['message'], 'bbp_subscription_token' ) );
	}

	public function test_direct_sender_keeps_recipients_individual_even_in_group_mode() {
		$emails  = array();
		$capture = function ( $return, $email ) use ( &$emails ) {
			$emails[] = $email;
			return true;
		};

		$addresses = array( 'one@example.org', 'two@example.org' );
		update_option( '_bbp_subscription_delivery', array( 'mode' => 'group', 'link' => 'shared', 'to' => 'group@example.org' ) );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_send_subscription_emails( $addresses, 'Subject', 'Message' );
			$this->assertSame( $addresses, array_column( $emails, 'to' ) );
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	public function test_scheduled_reply_sends_once_to_the_original_audience() {
		$data    = $this->create_subscribed_content();
		$args    = array( $data['reply_id'], array( $data['subscriber_id'] ) );
		$emails  = array();
		$capture = function ( $return, $email ) use ( &$emails ) {
			$emails[] = $email;
			return true;
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		update_option( '_bbp_subscription_delivery', array( 'mode' => 'individual', 'link' => 'personal', 'background' => true ) );
		try {
			bbp_notify_topic_subscribers( $data['reply_id'], $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			$this->assertEmpty( $emails );
			$this->assertNotFalse( wp_next_scheduled( 'bbp_deliver_subscriptions', $args ) );
			wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
			bbp_add_user_topic_subscription( $this->factory->user->create(), $data['topic_id'] );
			do_action_ref_array( 'bbp_deliver_subscriptions', $args );
			$this->assertCount( 1, $emails );
			$this->assertSame( get_userdata( $data['subscriber_id'] )->user_email, $emails[0]['to'] );
			$this->assertFalse( wp_next_scheduled( 'bbp_deliver_subscriptions', $args ) );
		} finally {
			wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
			remove_filter( 'pre_wp_mail', $capture, 10 );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	/** @covers ::bbp_deliver_subscriptions */
	public function test_subscription_delivery_rechecks_subscribers() {
		$data    = $this->create_subscribed_content();
		$args    = array( $data['topic_id'], array( $data['subscriber_id'] ) );
		$emails  = array();
		$capture = function ( $return, $email ) use ( &$emails ) {
			$emails[] = $email;
			return true;
		};

		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		update_option( '_bbp_subscription_delivery', array( 'background' => true ) );
		try {
			bbp_notify_forum_subscribers( $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			$this->assertNotFalse( wp_next_scheduled( 'bbp_deliver_subscriptions', $args ) );
			$this->assertEmpty( $emails );
			bbp_remove_user_subscription( $data['subscriber_id'], $data['forum_id'] );
			bbp_add_user_forum_subscription( $this->factory->user->create(), $data['forum_id'] );
			do_action_ref_array( 'bbp_deliver_subscriptions', $args );
			$this->assertEmpty( $emails );
		} finally {
			wp_clear_scheduled_hook( 'bbp_deliver_subscriptions', $args );
			remove_filter( 'pre_wp_mail', $capture, 10 );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	/** @covers ::bbp_send_subscription_emails_in_groups */
	public function test_subscription_delivery_protects_password_topics() {
		$data    = $this->create_subscribed_content();
		$emails  = array();
		$capture = function ( $return, $email ) use ( &$emails ) {
			$emails[] = $email;
			return true;
		};

		wp_update_post( array( 'ID' => $data['topic_id'], 'post_password' => 'protected' ) );
		update_option( '_bbp_subscription_delivery', array( 'mode' => 'group', 'link' => 'shared', 'to' => 'group@example.org' ) );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_notify_forum_subscribers( $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			bbp_notify_topic_subscribers( $data['reply_id'], $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			$this->assertCount( 2, $emails );
			foreach ( $emails as $email ) {
				$this->assertNotSame( 'group@example.org', $email['to'] );
				$this->assertStringNotContainsString( 'Bcc:', implode( "\n", $email['headers'] ) );
			}
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	/** @covers ::bbp_chunk_emails */
	public function test_subscription_delivery_counts_addresses_starting_with_punctuation() {
		$emails  = array();
		$capture = function ( $return, $email ) use ( &$emails ) {
			$emails[] = $email;
			return true;
		};

		update_option( '_bbp_subscription_delivery', array( 'mode' => 'group', 'link' => 'none', 'to' => 'group@example.org' ) );
		add_filter( 'bbp_get_bcc_chunk_limit', '__return_true' );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		try {
			bbp_send_subscription_emails_in_groups( bbp_get_subscription_delivery(), array( '+one@example.org', 'two@example.org' ), 'Subject', 'Body', array( bbp_get_email_header() ) );
			$this->assertCount( 2, $emails );
			foreach ( $emails as $email ) {
				$this->assertCount( 1, preg_grep( '/^Bcc:/', $email['headers'] ) );
			}
		} finally {
			remove_filter( 'pre_wp_mail', $capture, 10 );
			remove_filter( 'bbp_get_bcc_chunk_limit', '__return_true' );
			delete_option( '_bbp_subscription_delivery' );
		}
	}

	/** @covers ::bbp_get_subscription_delivery */
	public function test_subscription_delivery_defaults_survive_version_bump() {
		$old     = get_option( '_bbp_subscription_delivery' );
		$version = get_option( '_bbp_db_version' );
		try {
			delete_option( '_bbp_subscription_delivery' );
			update_option( '_bbp_db_version', 264 );
			$this->assertSame( 'group', bbp_get_subscription_delivery()['mode'] );
			$this->assertSame( 'none', bbp_get_subscription_delivery()['link'] );
			bbp_version_bump();
			$this->assertSame( 'group', bbp_get_subscription_delivery()['mode'] );
			delete_option( '_bbp_subscription_delivery' );
			delete_option( '_bbp_db_version' );
			bbp_version_bump();
			$this->assertSame( 'individual', bbp_get_subscription_delivery()['mode'] );
			$this->assertSame( 'personal', bbp_get_subscription_delivery()['link'] );
			$this->assertFalse( bbp_get_subscription_delivery()['background'] );
		} finally {
			update_option( '_bbp_db_version', $version );
			update_option( '_bbp_subscription_delivery', $old );
		}
	}

	/** @covers ::bbp_get_subscription_group_address */
	public function test_subscription_delivery_fallback_and_link_compatibility() {
		update_option( '_bbp_subscription_delivery', array( 'mode' => 'group', 'link' => 'personal' ) );
		$delivery = bbp_get_subscription_delivery();
		$this->assertSame( 'shared', $delivery['link'] );
		$this->assertSame( bbp_get_do_not_reply_address(), bbp_get_subscription_group_address( $delivery ) );
	}

	/** @covers ::bbp_get_subscription_email_parts */
	public function test_subscription_email_parts_are_independently_removable() {
		$data = $this->create_subscribed_content();
		$args = array( 'Body', array(), $data['subscriber_id'], $data['topic_id'], 'post', 'personal' );
		$hook = 'bbp_subscription_email_parts';

		try {
			remove_filter( $hook, 'bbp_add_subscription_email_receipt', 10 );
			$parts = call_user_func_array( 'bbp_get_subscription_email_parts', $args );
			$this->assertArrayNotHasKey( 'receipt', $parts['footer'] );
			$url = $this->get_unsubscribe_url_from_headers( $parts['headers'] );
			$this->assertStringContainsString( $url, $parts['message'] );

			add_filter( $hook, 'bbp_add_subscription_email_receipt', 10, 4 );
			remove_filter( $hook, 'bbp_add_subscription_email_unsubscribe', 20 );
			$parts = call_user_func_array( 'bbp_get_subscription_email_parts', $args );
			$this->assertArrayHasKey( 'receipt', $parts['footer'] );
			$this->assertSame( "Body\n\n" . $parts['footer']['receipt'], $parts['message'] );
			$this->assertSame( array(), $parts['headers'] );
		} finally {
			add_filter( $hook, 'bbp_add_subscription_email_receipt', 10, 4 );
			add_filter( $hook, 'bbp_add_subscription_email_unsubscribe', 20, 4 );
		}

		add_filter( 'bbp_is_subscriptions_active', '__return_false' );
		try {
			$parts = call_user_func_array( 'bbp_get_subscription_email_parts', $args );
			$this->assertSame( 'Body', $parts['message'] );
			$this->assertSame( array(), $parts['headers'] );
		} finally {
			remove_filter( 'bbp_is_subscriptions_active', '__return_false' );
		}
	}

	/** @covers ::bbp_get_subscription_email_parts */
	public function test_subscription_email_parts_keep_valid_footer_lines_and_custom_fields() {
		$filter = static function ( $parts ) {
			$parts['footer'] = array( 'First', array( 'Invalid' ), 'Last' );
			$parts['custom'] = 'Provider data';
			return $parts;
		};

		add_filter( 'bbp_subscription_email_parts', $filter, 30 );
		try {
			$parts = bbp_get_subscription_email_parts( 'Body', array(), 0, 0, 'post', 'none' );
		} finally {
			remove_filter( 'bbp_subscription_email_parts', $filter, 30 );
		}

		$this->assertSame( "Body\n\nFirst\n\nLast", $parts['message'] );
		$this->assertSame( 'Provider data', $parts['custom'] );
	}

	/** @covers ::bbp_dispatch_subscription_email */
	public function test_malformed_subscription_email_parts_skip_only_the_affected_message() {
		$data    = $this->create_subscribed_content();
		$other   = $this->factory->user->create( array( 'user_email' => 'other@example.org' ) );
		$emails  = array();
		$capture = static function ( $return, $args ) use ( &$emails ) {
			$emails[] = $args['to'];
			return true;
		};
		$filter  = static function ( $parts, $user_id ) use ( $other ) {
			if ( $other !== $user_id ) {
				$parts['message'] = array( 'Invalid' );
			}
			return $parts;
		};

		bbp_set_user_role( $other, bbp_get_participant_role() );
		bbp_add_user_topic_subscription( $other, $data['topic_id'] );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		add_filter( 'bbp_subscription_email_parts', $filter, 30, 2 );
		try {
			foreach ( array( 'group', 'individual' ) as $mode ) {
				update_option( '_bbp_subscription_delivery', array( 'mode' => $mode, 'link' => 'none', 'to' => 'group@example.org' ) );
				bbp_notify_topic_subscribers( $data['reply_id'], $data['topic_id'], $data['forum_id'], array(), $data['author_id'] );
			}
		} finally {
			remove_filter( 'bbp_subscription_email_parts', $filter, 30 );
			remove_filter( 'pre_wp_mail', $capture );
		}

		$this->assertSame( array( 'other@example.org' ), $emails );
	}

	/** @covers ::bbp_get_subscription_email_parts */
	public function test_subscription_provider_can_supply_a_receipt_and_a_single_unsubscribe_url() {
		$data     = $this->create_subscribed_content();
		$url      = 'https://example.org/unsubscribe/';
		$provider = function ( $parts, $user_id, $object_id, $object_type ) use ( $data, $url ) {
			$this->assertSame( $data['topic_id'], $object_id );
			$this->assertSame( 'post', $object_type );
			$parts['footer']['receipt'] = 'Provider receipt';
			$parts['unsubscribe_url']   = $url;
			return $parts;
		};

		add_filter( 'bbp_subscription_email_parts', $provider, 15, 4 );
		try {
			$parts = bbp_get_subscription_email_parts( 'Body', array(), $data['subscriber_id'], $data['topic_id'], 'post', 'personal' );
			$this->assertSame( $url, $this->get_unsubscribe_url_from_headers( $parts['headers'] ) );
			$this->assertSame( 1, substr_count( $parts['message'], $url ) );
			$this->assertStringContainsString( "Body\n\nProvider receipt\n\n", $parts['message'] );
			$this->assertStringNotContainsString( 'bbp_subscription_token', $parts['message'] );

			$parts = bbp_get_subscription_email_parts( 'Body', array(), 0, $data['topic_id'], 'post', 'personal' );
			$this->assertStringNotContainsString( $url, $parts['message'] );
			$this->assertSame( array(), $parts['headers'] );
		} finally {
			remove_filter( 'bbp_subscription_email_parts', $provider, 15 );
		}
	}

	/** @covers ::bbp_get_subscription_delivery */
	public function test_filtered_delivery_keeps_personal_links_out_of_groups() {
		$saved  = get_option( '_bbp_subscription_delivery' );
		$filter = function ( $delivery ) {
			$delivery['mode'] = 'group';
			$delivery['link'] = 'personal';
			$delivery['to']   = 'invalid';
			return $delivery;
		};

		add_filter( 'bbp_get_subscription_delivery', $filter );
		try {
			$delivery = bbp_get_subscription_delivery();
			$this->assertSame( 'shared', $delivery['link'] );
			$this->assertSame( '', $delivery['to'] );
			$this->assertSame( $saved, get_option( '_bbp_subscription_delivery' ) );
		} finally {
			remove_filter( 'bbp_get_subscription_delivery', $filter );
		}
	}
}
