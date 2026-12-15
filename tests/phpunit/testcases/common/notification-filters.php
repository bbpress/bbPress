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
	 * @covers ::bbp_get_subscription_mail_args
	 */
	public function test_only_cc_and_bcc_fields_supply_filtered_copies() {
		$keep = array(
			'Reply-To: forum@example.org',
			'X-Cc: reference@example.org',
			'Bcc-List: list@example.org',
			'X-Note: Bcc: text@example.org',
		);
		$filter = function() use ( $keep ) {
			return array_merge( $keep, array(
				"\tCc \t: one@example.org, Two <two@example.org>",
				' bCC: three@example.org',
			) );
		};

		add_filter( 'bbp_subscription_mail_headers', $filter );
		try {
			$mail = bbp_get_subscription_mail_args( array( 'removed@example.org' ) );
		} finally {
			remove_filter( 'bbp_subscription_mail_headers', $filter );
		}

		$this->assertSame( array( 'one@example.org', 'Two <two@example.org>', 'three@example.org' ), $mail['recipients'] );
		$this->assertSame( $keep, $mail['headers'] );
	}

	/**
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_reply_notifications_respect_filtered_recipients() {
		$content = $this->create_subscribed_content();
		foreach ( array( 'second@example.org', 'removed@example.org' ) as $address ) {
			$user_id = $this->factory->user->create( array( 'user_email' => $address ) );
			bbp_set_user_role( $user_id, bbp_get_participant_role() );
			bbp_add_user_topic_subscription( $user_id, $content['topic_id'] );
		}

		$filter_headers = function( $headers ) {
			$headers[] = 'Reply-To: replies@example.org';
			return implode( "\r\n", array_diff( $headers, array( 'Bcc: removed@example.org' ) ) );
		};
		$mails          = array();
		$pre_wp_mail    = function( $return, $atts ) use ( &$mails ) {
			$mails[] = $atts;

			// A failed first delivery must not prevent the next attempt
			return count( $mails ) > 1;
		};

		add_filter( 'bbp_subscription_mail_headers', $filter_headers );
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );
		try {
			bbp_notify_topic_subscribers( $content['reply_id'], $content['topic_id'], $content['forum_id'], array(), $content['author_id'] );
		} finally {
			remove_filter( 'bbp_subscription_mail_headers', $filter_headers );
			remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );
		}

		$first = get_userdata( $content['subscriber_id'] )->user_email;
		$this->assertEqualsCanonicalizing( array( $first, 'second@example.org' ), wp_list_pluck( $mails, 'to' ) );
		foreach ( $mails as $mail ) {
			$this->assertContains( 'Reply-To: replies@example.org', $mail['headers'] );
			$this->assertContains( bbp_get_email_header(), $mail['headers'] );

			// No Bcc field should survive, regardless of capitalization.
			$this->assertEmpty( preg_grep( '/^Bcc:/i', $mail['headers'] ) );
		}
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
