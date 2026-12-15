<?php

/**
 * Tests for restoring filters after subscription notifications.
 *
 * @group common
 * @group notifications
 */
class BBP_Tests_Common_Notification_Filters extends BBP_UnitTestCase {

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
}
