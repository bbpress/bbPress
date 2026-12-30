<?php

/**
 * Tests for visibility of the post rendered by a forum freshness link.
 *
 * @group forums
 * @group template
 * @group freshness
 */
class BBP_Tests_Forums_Template_Freshness_Visibility extends BBP_UnitTestCase {

	public $freshness_filter_args = array();

	public function set_up() {
		parent::set_up();

		$this->freshness_filter_args = array();

		// Keep repeated link comparisons independent of the current second.
		add_filter( 'bbp_get_time_since', array( $this, 'fixed_freshness_time' ) );
	}

	public function tear_down() {
		remove_filter( 'bbp_get_time_since', array( $this, 'fixed_freshness_time' ) );

		parent::tear_down();
	}

	public function fixed_freshness_time() {
		return '1 day ago';
	}

	/**
	 * @dataProvider rendered_activity_cases
	 * @covers ::bbp_get_forum_freshness_link
	 */
	public function test_freshness_checks_the_rendered_source_forum( $visibility, $inherited, $selection ) {
		$public_forum = $this->factory->forum->create();
		$restricted   = $this->factory->forum->create(
			array(
				'post_parent' => $public_forum,
				'post_status' => $visibility,
			)
		);
		$source_forum = $inherited ? $this->factory->forum->create( array( 'post_parent' => $restricted ) ) : $restricted;
		$public_topic = $this->create_topic( $public_forum, 'Public activity', 10 );
		$secret_topic = $this->create_topic( $source_forum, 'Restricted topic marker', 20 );
		$active_id    = $public_topic;
		$rendered_id  = $secret_topic;
		$reply_id     = 0;

		if ( 'topic' !== $selection ) {
			$active_id = $this->factory->reply->create(
				array(
					'post_parent' => $public_topic,
					'reply_meta'  => array(
						'forum_id' => $public_forum,
						'topic_id' => $public_topic,
					),
				)
			);
		}
		if ( 'reply' === $selection ) {
			$reply_id    = $this->factory->reply->create(
				array(
					'post_parent' => $secret_topic,
					'post_title'  => 'Restricted reply marker',
					'reply_meta'  => array(
						'forum_id' => $source_forum,
						'topic_id' => $secret_topic,
					),
				)
			);
			$rendered_id = $reply_id;
		}

		update_post_meta( $public_forum, '_bbp_last_active_id', $active_id );
		update_post_meta( $public_forum, '_bbp_last_topic_id', $secret_topic );
		update_post_meta( $public_forum, '_bbp_last_reply_id', $reply_id );
		update_post_meta( $public_forum, '_bbp_last_active_time', get_post_field( 'post_date', $active_id ) );

		$keymaster   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$participant = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$moderator   = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		bbp_set_user_role( $keymaster, bbp_get_keymaster_role() );
		bbp_add_moderator( $restricted, $moderator );

		wp_set_current_user( $keymaster );
		$allowed_link = bbp_get_forum_freshness_link( $public_forum );
		if ( 'reply-fallback' !== $selection ) {
			$this->assertStringContainsString( get_post_field( 'post_title', $rendered_id ), $allowed_link );
		}
		$this->assertStringContainsString( esc_url( bbp_get_topic_permalink( $secret_topic ) ), $allowed_link );
		$this->assertStringContainsString( '<a href=', $allowed_link );

		wp_set_current_user( 0 );
		add_filter( 'bbp_get_forum_freshness_link', array( $this, 'capture_freshness_filter' ), 20, 6 );
		try {
			$this->assertSame( '-', bbp_get_forum_freshness_link( $public_forum ) );
			$this->assertSame( array( array( '-', $public_forum, '', '', '', $active_id ) ), $this->freshness_filter_args );
		} finally {
			remove_filter( 'bbp_get_forum_freshness_link', array( $this, 'capture_freshness_filter' ), 20 );
		}

		// A user loop must not grant its displayed user's access to the visitor.
		$previous_query       = bbpress()->user_query;
		bbpress()->user_query = (object) array(
			'in_the_loop' => true,
			'user'        => get_userdata( $keymaster ),
		);
		try {
			$this->assertSame( '-', bbp_get_forum_freshness_link( $public_forum ) );
		} finally {
			bbpress()->user_query = $previous_query;
		}

		wp_set_current_user( $participant );
		$this->assertSame( 'private' === $visibility ? $allowed_link : '-', bbp_get_forum_freshness_link( $public_forum ) );

		wp_set_current_user( $moderator );
		$this->assertSame( $allowed_link, bbp_get_forum_freshness_link( $public_forum ) );
	}

	public static function rendered_activity_cases() {
		$cases = array();
		foreach ( array( 'private', 'hidden' ) as $visibility ) {
			foreach ( array( false, true ) as $inherited ) {
				foreach ( array( 'topic', 'reply', 'reply-fallback' ) as $selection ) {
					$cases[ $visibility . '-' . (int) $inherited . '-' . $selection ] = array( $visibility, $inherited, $selection );
				}
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider moderation_cases
	 * @covers ::bbp_get_forum_freshness_link
	 */
	public function test_topic_moderation_does_not_expose_restricted_freshness( $visibility, $restricted_first, $action ) {
		$keymaster = $this->factory->user->create( array( 'role' => 'administrator' ) );
		bbp_set_user_role( $keymaster, bbp_get_keymaster_role() );
		wp_set_current_user( $keymaster );
		$parent = $this->factory->forum->create();
		$first  = $this->factory->forum->create( array( 'post_parent' => $parent ) );
		$second = $this->factory->forum->create( array( 'post_parent' => $parent ) );
		$public = $restricted_first ? $second : $first;
		$secret = $restricted_first ? $first : $second;
		if ( 'private' === $visibility ) {
			bbp_privatize_forum( $secret );
		} else {
			bbp_hide_forum( $secret );
		}
		$this->create_topic( $public, 'Remaining public topic', 10 );
		$removed = $this->create_topic( $public, 'Moderated public topic', 20 );
		$this->create_topic( $secret, 'Restricted topic marker', 30 );

		wp_set_current_user( 0 );
		$this->assertSame( '-', bbp_get_forum_freshness_link( $parent ) );
		wp_set_current_user( $keymaster );
		switch ( $action ) {
			case 'trash':
				wp_trash_post( $removed );
				break;
			case 'restore':
				wp_trash_post( $removed );
				wp_untrash_post( $removed );
				break;
			case 'spam':
				bbp_spam_topic( $removed );
				break;
			case 'unspam':
				bbp_spam_topic( $removed );
				bbp_unspam_topic( $removed );
				break;
			case 'unapprove':
				bbp_unapprove_topic( $removed );
				break;
			case 'approve':
				bbp_unapprove_topic( $removed );
				bbp_approve_topic( $removed );
				break;
			case 'delete':
				wp_delete_post( $removed, true );
				break;
		}

		$this->assertStringContainsString( 'Restricted topic marker', bbp_get_forum_freshness_link( $parent ) );
		wp_set_current_user( 0 );
		$this->assertSame( '-', bbp_get_forum_freshness_link( $parent ) );

		wp_set_current_user( $keymaster );
		$this->create_topic( $public, 'New public topic marker', 40 );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'New public topic marker', bbp_get_forum_freshness_link( $parent ) );
	}

	public static function moderation_cases() {
		$cases = array();
		foreach ( array( 'private', 'hidden' ) as $visibility ) {
			foreach ( array( false, true ) as $restricted_first ) {
				foreach ( array( 'trash', 'restore', 'spam', 'unspam', 'unapprove', 'approve', 'delete' ) as $action ) {
					$cases[ $visibility . '-' . (int) $restricted_first . '-' . $action ] = array( $visibility, $restricted_first, $action );
				}
			}
		}
		return $cases;
	}

	/**
	 * @covers ::bbp_get_forum_freshness_link
	 */
	public function test_missing_rendered_activity_does_not_use_an_unrelated_post() {
		$forum = $this->factory->forum->create();
		$topic = $this->create_topic( $forum, 'Public topic', 10 );
		update_post_meta( $forum, '_bbp_last_active_id', $topic );
		delete_post_meta( $forum, '_bbp_last_topic_id' );
		wp_set_current_user( 0 );
		$this->assertSame( 'No Topics', bbp_get_forum_freshness_link( $forum ) );
		update_post_meta( $forum, '_bbp_last_topic_id', 999999 );
		$this->assertSame( '-', bbp_get_forum_freshness_link( $forum ) );
	}

	public function capture_freshness_filter( $link, $forum_id, $time_since, $link_url, $title, $active_id ) {
		$this->freshness_filter_args[] = array( $link, $forum_id, $time_since, $link_url, $title, $active_id );
		return $link;
	}

	private function create_topic( $forum_id, $title, $offset ) {
		$date = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS + $offset );
		return $this->factory->topic->create(
			array(
				'post_parent'   => $forum_id,
				'post_title'    => $title,
				'post_date'     => $date,
				'post_date_gmt' => $date,
				'topic_meta'    => array( 'forum_id' => $forum_id ),
			)
		);
	}
}
