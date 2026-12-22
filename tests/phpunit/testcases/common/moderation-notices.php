<?php

/**
 * Tests for notices after front-end submissions are held for moderation.
 *
 * @group common
 * @group moderation
 */
class BBP_Tests_Common_Moderation_Notices extends BBP_UnitTestCase {

	protected $old_post;
	protected $old_request;
	protected $old_server;
	protected $old_errors;
	protected $old_moderation_keys;
	protected $old_allow_content_throttle;

	public function setUp(): void {
		parent::setUp();

		$this->old_post                   = $_POST;
		$this->old_request                = $_REQUEST;
		$this->old_server                 = $_SERVER;
		$this->old_errors                 = bbpress()->errors;
		$this->old_moderation_keys        = get_option( 'moderation_keys' );
		$this->old_allow_content_throttle = get_option( '_bbp_allow_content_throttle' );

		update_option( 'moderation_keys', 'review phrase' );
		update_option( '_bbp_allow_content_throttle', false );
	}

	public function tearDown(): void {
		$_POST            = $this->old_post;
		$_REQUEST         = $this->old_request;
		$_SERVER          = $this->old_server;
		bbpress()->errors = $this->old_errors;
		update_option( 'moderation_keys', $this->old_moderation_keys );
		update_option( '_bbp_allow_content_throttle', $this->old_allow_content_throttle );

		parent::tearDown();
	}

	protected function prepare_request() {
		$home_url = wp_parse_url( home_url( '/' ) );

		$_SERVER['HTTP_HOST'] = $home_url['host'];
		if ( isset( $home_url['port'] ) ) {
			$_SERVER['HTTP_HOST'] .= ':' . $home_url['port'];
		}

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $home_url['path'];
		$_SERVER['REMOTE_ADDR']    = '127.0.0.1';
		$_POST                     = array();
		$_REQUEST                  = array();
		bbpress()->errors          = new WP_Error();
	}

	protected function catch_redirect( $callback ) {
		$did_redirect = false;
		$redirect     = function() use ( &$did_redirect ) {
			$did_redirect = true;
			throw new RuntimeException( 'Posting redirect.' );
		};

		add_filter( 'wp_redirect', $redirect );

		try {
			call_user_func( $callback );
		} catch ( RuntimeException $exception ) {
			if ( 'Posting redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}

		return $did_redirect;
	}

	/**
	 * @covers ::bbp_new_topic_handler
	 */
	public function test_moderated_topic_shows_notice_without_redirecting() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();

		$this->set_current_user( $user_id );
		$this->prepare_request();

		$_POST['bbp_forum_id']     = $forum_id;
		$_POST['bbp_topic_title']   = 'Moderated topic';
		$_POST['bbp_topic_content'] = 'Contains the review phrase.';
		$_POST['bbp_topic_tags']    = 'moderated';
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'bbp-new-topic' );

		$did_redirect = $this->catch_redirect( function() {
			bbp_new_topic_handler( 'bbp-new-topic' );
		} );
		$topic_ids   = get_posts(
			array(
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'post_parent'      => $forum_id,
				'post_status'      => 'any',
				'post_type'        => bbp_get_topic_post_type(),
				'suppress_filters' => true,
			)
		);

		$this->assertCount( 1, $topic_ids );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $topic_ids[0] ) );
		$this->assertSame( 'Your topic is pending moderation.', bbpress()->errors->get_error_message( 'bbp_topic_moderated' ) );
		$this->assertFalse( $did_redirect );
		$this->assertSame( '', bbp_get_form_topic_title() );
		$this->assertSame( '', bbp_get_form_topic_content() );
		$this->assertSame( '', bbp_get_form_topic_tags() );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_moderated_reply_shows_notice_without_redirecting() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);

		$this->set_current_user( $user_id );
		$this->prepare_request();

		$_POST['bbp_forum_id']      = $forum_id;
		$_POST['bbp_topic_id']      = $topic_id;
		$_POST['bbp_reply_content'] = 'Contains the review phrase.';
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'bbp-new-reply' );

		$did_redirect = $this->catch_redirect( function() {
			bbp_new_reply_handler( 'bbp-new-reply' );
		} );
		$reply_ids   = get_posts(
			array(
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'post_parent'      => $topic_id,
				'post_status'      => 'any',
				'post_type'        => bbp_get_reply_post_type(),
				'suppress_filters' => true,
			)
		);

		$this->assertCount( 1, $reply_ids );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $reply_ids[0] ) );
		$this->assertSame( 'Your reply is pending moderation.', bbpress()->errors->get_error_message( 'bbp_reply_moderated' ) );
		$this->assertFalse( $did_redirect );
		$this->assertSame( '', bbp_get_form_reply_content() );
	}

	/**
	 * Submit a topic or reply with a spam verdict from a pre-insert filter.
	 */
	private function submit_as_spam( $type, $status, $parent_id ) {
		$filter = 'bbp_new_' . $type . '_pre_insert';
		$spam   = function ( $data ) use ( $status ) {
			$this->assertSame( $status, $data['post_status'] );

			$data['post_status'] = bbp_get_spam_status_id();

			return $data;
		};

		add_filter( $filter, $spam );

		try {
			$this->catch_redirect( static function () use ( $type ) {
				if ( 'topic' === $type ) {
					bbp_new_topic_handler( 'bbp-new-topic' );
				} else {
					bbp_new_reply_handler( 'bbp-new-reply' );
				}
			} );
		} finally {
			remove_filter( $filter, $spam );
		}

		$ids = bbp_get_child_ids_by_status( $parent_id, $type, array( bbp_get_spam_status_id() ) );
		$this->assertCount( 1, $ids );

		return $ids[0];
	}

	/**
	 * Undo each Spam and Trash action before clearing the original verdict.
	 */
	private function undo_nested_spam( $type, $post_id, $parent_id, $depth ) {
		$spam   = 'topic' === $type ? 'bbp_spam_topic' : 'bbp_spam_reply';
		$unspam = 'topic' === $type ? 'bbp_unspam_topic' : 'bbp_unspam_reply';

		for ( $i = 1; $i <= $depth; ++$i ) {
			wp_trash_post( $post_id );
			update_post_meta( $post_id, '_wp_trash_meta_time', $i );
			$spam( $post_id );
		}

		for ( $i = $depth; $i > 0; --$i ) {
			$unspam( $post_id );
			$this->assertSame( bbp_get_trash_status_id(), get_post_status( $post_id ) );
			$this->assertSame( (string) $i, get_post_meta( $post_id, '_wp_trash_meta_time', true ) );

			if ( 'topic' === $type ) {
				$this->assertSame( 0, bbp_get_forum_topic_count( $parent_id, false, true ) );
			} else {
				$this->assertSame( 0, bbp_get_topic_reply_count( $parent_id, true ) );
			}

			wp_untrash_post( $post_id );
			$this->assertSame( bbp_get_spam_status_id(), get_post_status( $post_id ) );
		}
	}

	public static function spam_submission_cases() {
		return array(
			'held topic'       => array( 'topic', 'pending', 'pending' ),
			'held reply'       => array( 'reply', 'pending', 'pending' ),
			'public topic'     => array( 'topic', 'publish', 'publish' ),
			'public reply'     => array( 'reply', 'publish', 'publish' ),
			'closed topic'     => array( 'topic', 'closed',  'closed'  ),
			'trashed topic'    => array( 'topic', 'trash',   'trash'   ),
			'moderator choice' => array( 'topic', 'spam',    'publish' ),
			'topic in trash'   => array( 'topic', 'publish', 'publish', 1 ),
			'reply in trash'   => array( 'reply', 'publish', 'publish', 1 ),
			'held topic twice' => array( 'topic', 'pending', 'pending', 2 ),
			'held reply twice' => array( 'reply', 'pending', 'pending', 2 ),
		);
	}

	/**
	 * @ticket BBP3809
	 * @ticket BBP3810
	 * @ticket BBP3811
	 * @covers ::bbp_set_initial_trash_meta
	 * @covers ::bbp_get_pre_spam_status
	 * @dataProvider spam_submission_cases
	 * @covers ::bbp_new_topic_handler
	 * @covers ::bbp_new_reply_handler
	 * @covers ::bbp_save_pre_spam_status
	 * @covers ::bbp_unspam_topic
	 * @covers ::bbp_unspam_reply
	 */
	public function test_unspamming_a_new_submission_restores_its_intended_status( $type, $status, $expected, $depth = 0 ) {
		$forum_id      = $this->factory->forum->create();
		$subscriber_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$moderator_id  = $this->factory->user->create();
		$held          = bbp_get_pending_status_id() === $status;

		bbp_set_user_role( $moderator_id, bbp_get_keymaster_role() );
		$this->prepare_request();

		if ( $held || ( bbp_get_public_status_id() === $status ) ) {
			$author_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
			$this->set_current_user( $author_id );
		} else {
			$this->set_current_user( $moderator_id );
			$_POST['bbp_topic_status'] = $status;
		}

		$_POST['bbp_forum_id']                = $forum_id;
		$_POST[ 'bbp_' . $type . '_content' ] = $held ? 'Contains the review phrase.' : 'New submission.';
		$_REQUEST['_wpnonce']                 = wp_create_nonce( 'bbp-new-' . $type );

		if ( 'topic' === $type ) {
			$parent_id                = $forum_id;
			$_POST['bbp_topic_title'] = 'New topic';
		} else {
			$parent_id = $this->factory->topic->create(
				array(
					'post_parent' => $forum_id,
					'topic_meta'  => array( 'forum_id' => $forum_id ),
				)
			);

			$_POST['bbp_topic_id'] = $parent_id;
		}

		bbp_add_user_subscription( $subscriber_id, $parent_id );
		reset_phpmailer_instance();
		$mailer  = tests_retrieve_phpmailer_instance();
		$post_id = $this->submit_as_spam( $type, $status, $parent_id );
		$this->assertCount( 0, $mailer->mock_sent );

		$this->set_current_user( $moderator_id );

		if ( $depth ) {
			$this->undo_nested_spam( $type, $post_id, $parent_id, $depth );
			$this->assertCount( 0, $mailer->mock_sent );
		}

		if ( 'topic' === $type ) {
			bbp_unspam_topic( $post_id );
		} else {
			bbp_unspam_reply( $post_id );
		}

		$this->assertSame( $expected, get_post_status( $post_id ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_bbp_spam_meta_status' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_bbp_spam_meta_trash' ) );

		// Only explicit approval should make held submissions public.
		if ( $held ) {
			$this->assertCount( 0, $mailer->mock_sent );

			if ( 'topic' === $type ) {
				$this->assertSame( 0, bbp_get_forum_topic_count( $forum_id, false, true ) );
				bbp_approve_topic( $post_id );
			} else {
				$this->assertSame( 0, bbp_get_topic_reply_count( $parent_id, true ) );
				bbp_approve_reply( $post_id );
			}

			$this->assertSame( bbp_get_public_status_id(), get_post_status( $post_id ) );
		}

		if ( bbp_get_trash_status_id() === $expected ) {
			$this->assertCount( 0, $mailer->mock_sent );

			// The spam filter delayed the first trip to the Trash.
			$this->assertNotEmpty( get_post_meta( $post_id, '_wp_trash_meta_time', true ) );
			wp_untrash_post( $post_id );
			$this->assertSame( bbp_get_pending_status_id(), get_post_status( $post_id ) );
			$this->assertCount( 0, $mailer->mock_sent );
		} else {
			$this->assertCount( 1, $mailer->mock_sent );
			$this->assertSame( get_userdata( $subscriber_id )->user_email, $mailer->get_recipient( 'to' )->address );
		}
	}

	/**
	 * @ticket BBP3810
	 * @covers ::bbp_unspam_topic
	 * @covers ::bbp_unspam_topic_replies
	 */
	public function test_nested_spam_keeps_replies_and_tags_until_the_original_action_is_undone() {
		$moderator_id = $this->factory->user->create();
		bbp_set_user_role( $moderator_id, bbp_get_keymaster_role() );
		$this->set_current_user( $moderator_id );

		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'topic_id' => $topic_id ),
		) );
		$taxonomy = bbp_get_topic_tag_tax_id();
		wp_set_post_terms( $topic_id, array( 'Honey' ), $taxonomy );

		bbp_spam_topic( $topic_id );
		wp_trash_post( $topic_id );
		bbp_spam_topic( $topic_id );
		bbp_unspam_topic( $topic_id );

		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_id ) );
		$this->assertEmpty( wp_get_post_terms( $topic_id, $taxonomy ) );

		wp_untrash_post( $topic_id );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_id ) );
		bbp_unspam_topic( $topic_id );

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
		$this->assertSame( array( 'Honey' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
	}

	/**
	 * @ticket BBP3810
	 * @covers ::bbp_unspam_reply
	 * @covers ::bbp_delete_last_spam_meta
	 */
	public function test_unspam_retry_keeps_the_original_pending_status() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta'  => array( 'topic_id' => $topic_id ),
		) );

		bbp_spam_reply( $reply_id );
		wp_trash_post( $reply_id );
		bbp_spam_reply( $reply_id );

		// Simulate another filter keeping the reply in spam.
		$keep_spam = static function ( $data, $postarr ) use ( $reply_id ) {
			if ( $reply_id === $postarr['ID'] ) {
				$data['post_status'] = bbp_get_spam_status_id();
			}

			return $data;
		};

		add_filter( 'wp_insert_post_data', $keep_spam, 10, 2 );
		try {
			bbp_unspam_reply( $reply_id );
		} finally {
			remove_filter( 'wp_insert_post_data', $keep_spam );
		}

		$this->assertSame( bbp_get_spam_status_id(), get_post_status( $reply_id ) );
		bbp_unspam_reply( $reply_id );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_id ) );
		wp_untrash_post( $reply_id );
		bbp_unspam_reply( $reply_id );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $reply_id ) );
	}

	/**
	 * @ticket BBP3810
	 * @covers ::bbp_get_pre_spam_status
	 */
	public function test_nested_spam_uses_trash_history_when_the_saved_status_is_missing() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );

		wp_trash_post( $topic_id );
		bbp_spam_topic( $topic_id );
		delete_post_meta( $topic_id, '_bbp_spam_meta_status' );

		bbp_unspam_topic( $topic_id );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $topic_id ) );
		wp_untrash_post( $topic_id );
		$this->assertSame( bbp_get_closed_status_id(), get_post_status( $topic_id ) );
	}

	/**
	 * @ticket BBP3810
	 * @covers ::bbp_fix_untrash_post_status
	 * @covers ::bbp_restore_trash_meta_after_spam
	 */
	public function test_nested_spam_restores_each_trip_to_the_trash_in_reverse_order() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );

		wp_trash_post( $topic_id );
		bbp_spam_topic( $topic_id );
		wp_trash_post( $topic_id );
		bbp_spam_topic( $topic_id );

		bbp_unspam_topic( $topic_id );
		wp_untrash_post( $topic_id );
		$this->assertSame( bbp_get_spam_status_id(), get_post_status( $topic_id ) );

		bbp_unspam_topic( $topic_id );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $topic_id ) );
		wp_untrash_post( $topic_id );
		$this->assertSame( bbp_get_closed_status_id(), get_post_status( $topic_id ) );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_spam_meta_status' ) );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_spam_meta_trash' ) );
	}
}
