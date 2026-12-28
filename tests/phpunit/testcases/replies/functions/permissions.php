<?php

/**
 * Tests for reply handler permissions.
 *
 * @group replies
 * @group functions
 * @group capabilities
 */
class BBP_Tests_Replies_Functions_Permissions extends BBP_UnitTestCase {

	protected $old_post;
	protected $old_request;
	protected $old_server;
	protected $old_errors;
	protected $old_allow_anonymous;
	protected $old_allow_content_throttle;
	protected $blocked_topic_tag_id;

	public function setUp(): void {
		parent::setUp();

		$this->old_post                   = $_POST;
		$this->old_request                = $_REQUEST;
		$this->old_server                 = $_SERVER;
		$this->old_errors                 = bbpress()->errors;
		$this->old_allow_anonymous        = get_option( '_bbp_allow_anonymous' );
		$this->old_allow_content_throttle = get_option( '_bbp_allow_content_throttle' );
		$this->blocked_topic_tag_id       = 0;
	}

	public function tearDown(): void {
		$_POST            = $this->old_post;
		$_REQUEST         = $this->old_request;
		$_SERVER          = $this->old_server;
		bbpress()->errors = $this->old_errors;
		update_option( '_bbp_allow_anonymous', $this->old_allow_anonymous );
		update_option( '_bbp_allow_content_throttle', $this->old_allow_content_throttle );
		remove_filter( 'wp_redirect', array( $this, 'filter_reply_edit_redirect' ) );
		remove_filter( 'bbp_map_topic_tag_meta_caps', array( $this, 'filter_remove_topic_tag_caps' ), 10 );

		parent::tearDown();
	}

	public function filter_reply_edit_redirect( $location ) {
		throw new RuntimeException( 'Reply edit redirect.' );
	}

	public function filter_remove_topic_tag_caps( $caps, $cap, $user_id, $args ) {
		if ( ( 'remove_topic_tag' === $cap ) && ( $this->blocked_topic_tag_id === $args[1] ) ) {
			$caps = array( 'do_not_allow' );
		}

		return $caps;
	}

	protected function submit_reply( $topic_id, $forum_id = null, $content = '', $anonymous_data = array() ) {
		$home_url             = wp_parse_url( home_url( '/' ) );
		$_SERVER['HTTP_HOST'] = $home_url['host'];

		if ( isset( $home_url['port'] ) ) {
			$_SERVER['HTTP_HOST'] .= ':' . $home_url['port'];
		}

		$_SERVER['REQUEST_URI']     = $home_url['path'];
		$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
		$_POST['bbp_topic_id']      = $topic_id;
		$_POST['bbp_reply_content'] = $content;
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'bbp-new-reply' );

		if ( null !== $forum_id ) {
			$_POST['bbp_forum_id'] = $forum_id;
		}

		$_POST = array_merge( $_POST, $anonymous_data );

		$did_redirect     = false;
		$prevent_redirect = function( $location ) use ( &$did_redirect ) {
			$did_redirect = true;
			throw new RuntimeException( 'Reply redirect.' );
		};
		$prevent_cookies  = function() {
			return array();
		};

		add_filter( 'wp_redirect', $prevent_redirect );
		add_filter( 'bbp_filter_anonymous_post_data', $prevent_cookies );

		try {
			bbp_new_reply_handler( 'bbp-new-reply' );
		} catch ( RuntimeException $exception ) {
			if ( 'Reply redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		}

		remove_filter( 'wp_redirect', $prevent_redirect );
		remove_filter( 'bbp_filter_anonymous_post_data', $prevent_cookies );

		return $did_redirect;
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_new_reply_collects_malformed_content_error() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$user_id = $this->factory->user->create();
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		add_filter( 'bbp_new_reply_pre_title', '__return_empty_array', PHP_INT_MAX );
		add_filter( 'bbp_new_reply_pre_content', '__return_empty_array', PHP_INT_MAX );
		try {
			$this->assertFalse( $this->submit_reply( $topic_id, $forum_id, 'Reply content.' ) );
			$this->assertContains( 'bbp_reply_content', bbpress()->errors->get_error_codes() );
			$this->assertSame( array(), $this->get_reply_ids( $topic_id ) );
		} finally {
			remove_filter( 'bbp_new_reply_pre_title', '__return_empty_array', PHP_INT_MAX );
			remove_filter( 'bbp_new_reply_pre_content', '__return_empty_array', PHP_INT_MAX );
		}
	}

	/**
	 * @ticket 2950
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_new_reply_rejects_whitespace_only_content() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( $this->submit_reply( $topic_id, $forum_id, " \r\n\t " ) );
		$this->assertContains( 'bbp_reply_content', bbpress()->errors->get_error_codes() );
		$this->assertSame( array(), $this->get_reply_ids( $topic_id ) );
	}

	/**
	 * @ticket 2950
	 * @covers ::bbp_new_reply_handler
	 * @covers ::bbp_check_for_duplicate
	 */
	public function test_new_reply_rejects_duplicate_with_surrounding_whitespace() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( $this->submit_reply( $topic_id, $forum_id, "Repeated reply\r\n" ) );
		$reply_ids = $this->get_reply_ids( $topic_id );
		$this->assertCount( 1, $reply_ids );
		$this->assertSame( 'Repeated reply', get_post_field( 'post_content', $reply_ids[0] ) );

		bbpress()->errors = new WP_Error();
		$this->assertFalse( $this->submit_reply( $topic_id, $forum_id, 'Repeated reply' ) );
		$this->assertContains( 'bbp_reply_duplicate', bbpress()->errors->get_error_codes() );
		$this->assertSame( $reply_ids, $this->get_reply_ids( $topic_id ) );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_frozen_stacks_reply_errors_before_insert() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		update_option( '_bbp_forums_status', 'frozen' );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply( $topic_id, $forum_id );

		$this->assertContains( 'bbp_reply_permission', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_new_reply_forums_closed', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_reply_content', bbpress()->errors->get_error_codes() );
		$this->assertSame( array(), $this->get_reply_ids( $topic_id ) );
		$this->assertFalse( $did_redirect );
	}

	protected function submit_reply_edit( $reply_id, $content = '', $post_data = array() ) {
		$home_url             = wp_parse_url( home_url( '/' ) );
		$_SERVER['HTTP_HOST'] = $home_url['host'];

		if ( isset( $home_url['port'] ) ) {
			$_SERVER['HTTP_HOST'] .= ':' . $home_url['port'];
		}

		$_SERVER['REQUEST_URI']     = $home_url['path'];
		$_POST['bbp_reply_id']      = $reply_id;
		$_POST['bbp_reply_content'] = $content;
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'bbp-edit-reply_' . $reply_id );
		$_POST                      = array_merge( $_POST, $post_data );

		$did_redirect = false;

		add_filter( 'wp_redirect', array( $this, 'filter_reply_edit_redirect' ) );

		try {
			bbp_edit_reply_handler( 'bbp-edit-reply' );
		} catch ( RuntimeException $exception ) {
			if ( 'Reply edit redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}

			$did_redirect = true;
		}

		remove_filter( 'wp_redirect', array( $this, 'filter_reply_edit_redirect' ) );

		return $did_redirect;
	}

	protected function get_reply_ids( $topic_id ) {
		return get_posts(
			array(
				'fields'      => 'ids',
				'post_parent' => $topic_id,
				'post_status' => 'any',
				'post_type'   => bbp_get_reply_post_type(),
			)
		);
	}

	/**
	 * @covers ::bbp_edit_reply_handler
	 */
	public function test_participant_can_edit_own_reply_in_closed_topic_and_forum_theme_side() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);

		bbp_close_topic( $topic_id );
		bbp_close_forum( $forum_id );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply_edit( $reply_id, 'Participant reply edit in closed content.' );

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertSame( 'Participant reply edit in closed content.', get_post_field( 'post_content', $reply_id ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_get_reply_edit_link
	 */
	public function test_reply_edit_link_requires_access_to_the_parent_topic() {
		$author_id    = $this->factory->user->create();
		$moderator_id = $this->factory->user->create();
		$keymaster_id = $this->factory->user->create();
		bbp_set_user_role( $author_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );

		$topic_id = $this->factory->topic->create( array( 'post_parent' => 0 ) );
		$reply_id = $this->factory->reply->create( array(
			'post_author' => $author_id,
			'post_parent' => $topic_id,
		) );
		$args = array( 'id' => $reply_id );

		$this->assertSame( 0, bbp_get_topic_forum_id( $topic_id ) );

		foreach ( array( $author_id, $moderator_id ) as $user_id ) {
			$this->set_current_user( $user_id );
			$this->assertTrue( current_user_can( 'edit_reply', $reply_id ) );
			$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );
			$this->assertNull( bbp_get_reply_edit_link( $args ) );
			$this->assertStringNotContainsString( 'bbp-reply-edit-link', (string) bbp_get_reply_admin_links( $args ) );
		}

		// Keymasters can still reach the reply editor to repair the discussion.
		$this->set_current_user( $keymaster_id );
		$this->assertStringContainsString( 'bbp-reply-edit-link', bbp_get_reply_edit_link( $args ) );

		// A valid forum in the topic metadata restores the author's access.
		$forum_id = $this->factory->forum->create();
		update_post_meta( $topic_id, '_bbp_forum_id', $forum_id );

		$this->set_current_user( $author_id );
		$this->assertSame( $forum_id, bbp_get_topic_forum_id( $topic_id ) );
		$this->assertStringContainsString( 'bbp-reply-edit-link', bbp_get_reply_edit_link( $args ) );
	}

	/**
	 * @covers ::bbp_get_reply_edit_link
	 * @covers ::bbp_reply_enforce_visibility
	 * @covers ::bbp_current_user_can_access_create_reply_form
	 * @covers ::bbp_edit_reply_handler
	 */
	public function test_reply_edit_respects_parent_topic_visibility() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_author'  => $user_id,
				'post_parent'  => $topic_id,
				'post_content' => 'Original reply.',
				'reply_meta'   => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
			)
		);

		bbp_unapprove_topic( $topic_id );
		$moderator_id = $this->factory->user->create();
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		$this->set_current_user( $moderator_id );

		// WordPress resets the public query variables between tests.
		$GLOBALS['wp']->add_query_var( bbp_get_edit_rewrite_id() );
		remove_action( 'bbp_register', 'bbp_register_blocks', 10 );
		try {
			$this->go_to( bbp_get_reply_edit_url( $reply_id ) );
		} finally {
			add_action( 'bbp_register', 'bbp_register_blocks', 10 );
		}

		$this->assertTrue( bbp_is_reply_edit() );
		$this->assertSame( $reply_id, bbp_get_reply_id() );
		bbp_reply_enforce_visibility();
		$this->assertFalse( is_404() );
		$this->assertTrue( bbp_current_user_can_access_create_reply_form() );
		$this->assertStringContainsString( 'bbp-reply-edit-link', bbp_get_reply_edit_link( array( 'id' => $reply_id ) ) );

		$this->set_current_user( $user_id );
		$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );
		$this->assertNull( bbp_get_reply_edit_link( array( 'id' => $reply_id ) ) );
		$this->assertFalse( bbp_current_user_can_access_create_reply_form() );

		bbp_reply_enforce_visibility();
		$this->assertTrue( is_404() );
		$this->assertFalse( bbp_is_reply_edit() );

		bbpress()->errors = new WP_Error();
		$this->assertFalse( $this->submit_reply_edit( $reply_id, 'Updated reply.' ) );
		$this->assertContains( 'bbp_edit_reply_topic_read', bbpress()->errors->get_error_codes() );
		$this->assertSame( 'Original reply.', get_post_field( 'post_content', $reply_id ) );

		bbpress()->errors = new WP_Error();
		$this->assertFalse( $this->submit_reply_edit( $reply_id, '' ) );
		$this->assertContains( 'bbp_edit_reply_topic_read', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_edit_reply_content', bbpress()->errors->get_error_codes() );
	}

	/**
	 * @covers ::bbp_edit_reply_handler
	 */
	public function test_participant_cannot_edit_reply_after_parent_topic_requires_password() {
		$user_id      = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$moderator_id = $this->factory->user->create();
		$forum_id     = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $topic_id,
				'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
			)
		);
		$taxonomy = bbp_get_topic_tag_tax_id();
		wp_set_post_terms( $topic_id, array( 'alpha' ), $taxonomy );

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		$nonce            = wp_create_nonce( 'bbp-edit-reply_' . $reply_id );

		$this->assertTrue( $this->submit_reply_edit( $reply_id, 'Public reply edit.' ) );
		$this->assertSame( 'Public reply edit.', get_post_field( 'post_content', $reply_id ) );

		$password = wp_generate_password( 24, false );
		wp_update_post( array( 'ID' => $topic_id, 'post_password' => $password ) );
		bbpress()->errors = new WP_Error();

		$this->assertSame( $nonce, wp_create_nonce( 'bbp-edit-reply_' . $reply_id ) );
		$this->assertSame( $topic_id, bbp_get_password_required_id( $reply_id ) );
		$password_checks = 0;
		$count_checks = function( $required ) use ( &$password_checks ) {
			$password_checks++;
			return $required;
		};
		add_filter( 'post_password_required', $count_checks, 20 );
		try {
			$this->assertTrue( current_user_can( 'edit_reply', $reply_id ) );
			$this->assertTrue( current_user_can( 'edit_post', $reply_id ) );
		} finally {
			remove_filter( 'post_password_required', $count_checks, 20 );
		}
		$this->assertSame( 0, $password_checks );
		$this->assertFalse( $this->submit_reply_edit( $reply_id, 'Blocked reply edit.', array( 'bbp_topic_tags' => 'beta' ) ) );
		$this->assertContains( 'bbp_edit_reply_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( 'Public reply edit.', get_post_field( 'post_content', $reply_id ) );
		$this->assertSame( array( 'alpha' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
		bbpress()->errors = new WP_Error();
		$this->assertFalse( $this->submit_reply_edit( $reply_id, '' ) );
		$this->assertContains( 'bbp_edit_reply_content', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_edit_reply_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( 'Public reply edit.', get_post_field( 'post_content', $reply_id ) );

		require_once ABSPATH . WPINC . '/class-phpass.php';
		$cookie     = 'wp-postpass_' . COOKIEHASH;
		$old_cookie = isset( $_COOKIE[ $cookie ] ) ? $_COOKIE[ $cookie ] : null;
		$hasher     = new PasswordHash( 8, true );
		$_COOKIE[ $cookie ] = $hasher->HashPassword( $password );

		try {
			bbpress()->errors = new WP_Error();
			$this->assertTrue( current_user_can( 'edit_reply', $reply_id ) );
			$this->assertTrue( current_user_can( 'edit_post', $reply_id ) );
			$this->assertTrue( $this->submit_reply_edit( $reply_id, 'Authorized reply edit.' ) );
			$this->assertSame( 'Authorized reply edit.', get_post_field( 'post_content', $reply_id ) );
		} finally {
			if ( null === $old_cookie ) {
				unset( $_COOKIE[ $cookie ] );
			} else {
				$_COOKIE[ $cookie ] = $old_cookie;
			}
		}

		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		$this->set_current_user( $moderator_id );
		$_POST            = array();
		bbpress()->errors = new WP_Error();
		$this->assertTrue( current_user_can( 'edit_reply', $reply_id ) );
		$this->assertTrue( $this->submit_reply_edit( $reply_id, 'Moderator reply edit.' ) );
		$this->assertSame( 'Moderator reply edit.', get_post_field( 'post_content', $reply_id ) );
	}

	protected function submit_reply_move( $reply_id, $move_option, $destination_topic_id = 0, $destination_title = null ) {
		$home_url             = wp_parse_url( home_url( '/' ) );
		$_SERVER['HTTP_HOST'] = $home_url['host'];

		if ( isset( $home_url['port'] ) ) {
			$_SERVER['HTTP_HOST'] .= ':' . $home_url['port'];
		}

		$_SERVER['REQUEST_URI']            = $home_url['path'];
		$_POST['bbp_reply_id']              = $reply_id;
		$_POST['bbp_reply_move_option']     = $move_option;
		$_POST['bbp_destination_topic']     = $destination_topic_id;
		$_REQUEST['_wpnonce']               = wp_create_nonce( 'bbp-move-reply_' . $reply_id );

		if ( null !== $destination_title ) {
			$_POST['bbp_reply_move_destination_title'] = $destination_title;
		}

		$did_redirect     = false;
		$prevent_redirect = function() use ( &$did_redirect ) {
			$did_redirect = true;
			throw new RuntimeException( 'Reply move redirect.' );
		};

		add_filter( 'wp_redirect', $prevent_redirect );

		try {
			bbp_move_reply_handler( 'bbp-move-reply' );
		} catch ( RuntimeException $exception ) {
			if ( 'Reply move redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		}

		remove_filter( 'wp_redirect', $prevent_redirect );

		return $did_redirect;
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 * @ticket 3794
	 */
	public function test_move_rejects_a_filtered_non_post_reply() {
		$user_id              = $this->factory->user->create();
		$forum_id             = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$destination_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id             = $this->factory->reply->create( array( 'post_parent' => $source_topic_id ) );
		$invalid_reply        = static function( $value, $post ) use ( $reply_id ) {
			return $reply_id === $post->ID ? 'invalid-reply' : $value;
		};

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_get_reply', $invalid_reply, 10, 2 );

		try {
			$did_redirect = $this->submit_reply_move( $reply_id, 'existing', $destination_topic_id );
		} finally {
			remove_filter( 'bbp_get_reply', $invalid_reply, 10 );
		}

		$this->assertContains( 'bbp_mover_reply_r_not_found', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_move_reply_source_not_found', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 * @ticket 3794
	 */
	public function test_move_nonce_uses_the_resolved_reply_id() {
		$user_id              = $this->factory->user->create();
		$forum_id             = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$destination_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$requested_reply_id   = $this->factory->reply->create( array( 'post_parent' => $source_topic_id ) );
		$resolved_reply_id    = $this->factory->reply->create( array( 'post_parent' => $source_topic_id ) );
		$resolve_other_reply  = static function( $value, $post ) use ( $requested_reply_id, $resolved_reply_id ) {
			return $requested_reply_id === $post->ID ? get_post( $resolved_reply_id ) : $value;
		};

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_get_reply', $resolve_other_reply, 10, 2 );

		try {
			$did_redirect = $this->submit_reply_move( $requested_reply_id, 'existing', $destination_topic_id );
		} finally {
			remove_filter( 'bbp_get_reply', $resolve_other_reply, 10 );
		}

		$this->assertContains( 'bbp_move_reply_nonce', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $requested_reply_id ) );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $resolved_reply_id ) );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 * @ticket 3794
	 */
	public function test_move_nonce_error_does_not_skip_destination_errors() {
		$user_id         = $this->factory->user->create();
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $source_topic_id ) );
		$invalid_url     = static function() {
			return 'https://invalid.example/';
		};

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_verify_nonce_request_url', $invalid_url );

		try {
			$did_redirect = $this->submit_reply_move( $reply_id, 'existing' );
		} finally {
			remove_filter( 'bbp_verify_nonce_request_url', $invalid_url );
		}

		$this->assertContains( 'bbp_move_reply_nonce', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_move_reply_destination_not_found', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_keymaster_cannot_move_reply_into_new_topic_when_frozen() {
		$user_id         = $this->factory->user->create();
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create(
			array(
				'post_parent' => $source_topic_id,
				'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $source_topic_id ),
			)
		);

		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		$this->set_current_user( $user_id );
		update_option( '_bbp_forums_status', 'frozen' );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply_move( $reply_id, 'topic', 0, 'New topic' );

		$this->assertContains( 'bbp_move_reply_destination_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_reply_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $source_topic_id, bbp_get_reply_topic_id( $reply_id ) );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_participant_cannot_move_another_users_reply_between_own_topics() {
		$user_id              = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_user_id        = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id             = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create( array( 'post_author' => $user_id, 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$destination_topic_id = $this->factory->topic->create( array( 'post_author' => $user_id, 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$reply_id             = $this->factory->reply->create( array( 'post_author' => $other_user_id, 'post_parent' => $source_topic_id, 'reply_meta' => array( 'forum_id' => $forum_id, 'topic_id' => $source_topic_id ) ) );

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'edit_topic', $source_topic_id ) );
		$this->assertFalse( current_user_can( 'moderate', $source_topic_id ) );
		$this->submit_reply_move( $reply_id, 'existing', $destination_topic_id );

		$this->assertContains( 'bbp_move_reply_source_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_forum_moderator_cannot_move_reply_outside_moderated_forum() {
		$user_id              = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_user_id        = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$source_forum_id      = $this->factory->forum->create();
		$destination_forum_id = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create( array( 'post_author' => $other_user_id, 'post_parent' => $source_forum_id, 'topic_meta' => array( 'forum_id' => $source_forum_id ) ) );
		$destination_topic_id = $this->factory->topic->create( array( 'post_author' => $user_id, 'post_parent' => $destination_forum_id, 'topic_meta' => array( 'forum_id' => $destination_forum_id ) ) );
		$reply_id             = $this->factory->reply->create( array( 'post_author' => $other_user_id, 'post_parent' => $source_topic_id, 'reply_meta' => array( 'forum_id' => $source_forum_id, 'topic_id' => $source_topic_id ) ) );

		bbp_add_moderator( $source_forum_id, $user_id );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'moderate', $source_topic_id ) );
		$this->assertFalse( current_user_can( 'moderate', $destination_topic_id ) );
		$this->assertTrue( current_user_can( 'edit_topic', $destination_topic_id ) );
		$this->submit_reply_move( $reply_id, 'existing', $destination_topic_id );

		$this->assertContains( 'bbp_move_reply_destination_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_participant_cannot_move_reply_into_another_users_topic() {
		$user_id              = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_user_id        = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$source_forum_id      = $this->factory->forum->create();
		$destination_forum_id = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $source_forum_id,
				'topic_meta'  => array( 'forum_id' => $source_forum_id ),
			)
		);
		$destination_topic_id = $this->factory->topic->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $destination_forum_id,
				'topic_meta'  => array( 'forum_id' => $destination_forum_id ),
			)
		);
		$reply_id             = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $source_topic_id,
				'reply_meta'  => array(
					'forum_id' => $source_forum_id,
					'topic_id' => $source_topic_id,
				),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'edit_topic', $source_topic_id ) );
		$this->assertFalse( current_user_can( 'edit_topic', $destination_topic_id ) );

		bbp_add_error( 'bbp_test_preexisting', 'Pre-existing test error.' );
		$this->submit_reply_move( $reply_id, 'existing', $destination_topic_id );

		$this->assertContains( 'bbp_test_preexisting', bbpress()->errors->get_error_codes() );
		$this->assertContains( 'bbp_move_reply_destination_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $source_topic_id, bbp_get_reply_topic_id( $reply_id ) );
		$this->assertSame( $source_forum_id, bbp_get_reply_forum_id( $reply_id ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_participant_cannot_convert_reply_when_source_topic_cannot_be_edited() {
		$user_id         = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_user_id   = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id        = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $source_topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $source_topic_id,
				),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'edit_topic', $source_topic_id ) );
		$this->assertTrue( current_user_can( 'publish_topics' ) );

		$this->submit_reply_move( $reply_id, 'topic' );

		$this->assertContains( 'bbp_move_reply_source_permission', bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_reply_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $source_topic_id, bbp_get_reply_topic_id( $reply_id ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_moderator_can_move_reply_into_another_users_topic() {
		$user_id              = $this->factory->user->create();
		$other_user_id        = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$source_forum_id      = $this->factory->forum->create();
		$destination_forum_id = $this->factory->forum->create();
		$source_topic_id      = $this->factory->topic->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $source_forum_id,
				'topic_meta'  => array( 'forum_id' => $source_forum_id ),
			)
		);
		$destination_topic_id = $this->factory->topic->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $destination_forum_id,
				'topic_meta'  => array( 'forum_id' => $destination_forum_id ),
			)
		);
		$reply_id             = $this->factory->reply->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $source_topic_id,
				'reply_meta'  => array(
					'forum_id' => $source_forum_id,
					'topic_id' => $source_topic_id,
				),
			)
		);

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'edit_topic', $source_topic_id ) );
		$this->assertTrue( current_user_can( 'edit_topic', $destination_topic_id ) );

		$did_redirect = $this->submit_reply_move( $reply_id, 'existing', $destination_topic_id );

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertSame( $destination_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $destination_topic_id, bbp_get_reply_topic_id( $reply_id ) );
		$this->assertSame( $destination_forum_id, bbp_get_reply_forum_id( $reply_id ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_moderator_can_convert_reply_to_topic() {
		$user_id         = $this->factory->user->create();
		$other_user_id   = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id        = $this->factory->reply->create(
			array(
				'post_author' => $other_user_id,
				'post_parent' => $source_topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $source_topic_id,
				),
			)
		);

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$filter_title = function( $title ) {
			return $title . ' filtered';
		};

		add_filter( 'bbp_new_topic_pre_title', $filter_title );
		$did_redirect = $this->submit_reply_move( $reply_id, 'topic', 0, 'Converted reply' );
		remove_filter( 'bbp_new_topic_pre_title', $filter_title );

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_topic_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( 'Converted reply filtered', get_post_field( 'post_title', $reply_id ) );
		$this->assertSame( $forum_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $reply_id, (int) get_post_meta( $reply_id, '_bbp_topic_id', true ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 * @ticket 3794
	 */
	public function test_move_rejects_a_non_string_filtered_title() {
		$user_id         = $this->factory->user->create();
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $source_topic_id ) );
		$invalid_title   = static function() {
			return array( 'invalid' );
		};

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_new_topic_pre_title', $invalid_title );

		try {
			$did_redirect = $this->submit_reply_move( $reply_id, 'topic', 0, 'Moved reply' );
		} finally {
			remove_filter( 'bbp_new_topic_pre_title', $invalid_title );
		}

		$this->assertFalse( $did_redirect );
		$this->assertContains( 'bbp_topic_title', bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_reply_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_move_unpublished_reply_to_topic_uses_current_forum_when_published() {
		$user_id          = $this->factory->user->create();
		$public_forum_id  = $this->factory->forum->create();
		$private_forum_id = $this->factory->forum->create();
		$source_topic_id  = $this->factory->topic->create( array(
			'post_parent' => $public_forum_id,
			'topic_meta'  => array( 'forum_id' => $public_forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent'  => $source_topic_id,
			'post_status'  => 'draft',
			'post_content' => 'move-visibility-marker',
			'reply_meta'   => array( 'forum_id' => $public_forum_id, 'topic_id' => $source_topic_id ),
		) );
		$control_topic_id = $this->factory->topic->create( array(
			'post_parent'  => $private_forum_id,
			'post_content' => 'move-visibility-marker',
			'topic_meta'   => array( 'forum_id' => $private_forum_id ),
		) );

		bbp_privatize_forum( $private_forum_id );
		bbp_move_topic_handler( $source_topic_id, $public_forum_id, $private_forum_id );
		$this->assertSame( $public_forum_id, (int) get_post_meta( $reply_id, '_bbp_forum_id', true ) );

		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		$this->assertTrue( $this->submit_reply_move( $reply_id, 'topic', 0, 'Moved visibility topic' ) );
		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_topic_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( $private_forum_id, wp_get_post_parent_id( $reply_id ) );

		wp_publish_post( $reply_id );
		$this->set_current_user( 0 );

		foreach ( array( 'rss2', '' ) as $feed ) {
			$query = new WP_Query( array(
				'post_type'      => bbp_get_topic_post_type(),
				's'              => 'move-visibility-marker',
				'feed'           => $feed,
				'fields'         => 'ids',
				'posts_per_page' => -1,
			) );

			$this->assertNotContains( $control_topic_id, $query->posts );
			$this->assertNotContains( $reply_id, $query->posts );
		}

		$query = new WP_Query( array(
			'post_type'      => bbp_get_topic_post_type(),
			'fields'         => 'ids',
			'posts_per_page' => -1,
		) );
		$this->assertNotContains( $control_topic_id, $query->posts );
		$this->assertNotContains( $reply_id, $query->posts );

		$this->assertSame( $private_forum_id, (int) get_post_meta( $reply_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_move_does_not_change_reply_meta_when_conversion_fails() {
		$moderator_id    = $this->factory->user->create();
		$author_id       = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_author' => $author_id ) );
		$reply_id        = $this->factory->reply->create( array(
			'post_parent' => $source_topic_id,
			'post_author' => $author_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $source_topic_id ),
		) );
		$reject_update = function ( $maybe_empty, $postarr ) use ( $reply_id ) {
			if ( $postarr['ID'] === $reply_id ) {
				bbp_add_error( 'bbp_test_conversion_filter', 'Conversion filter error.' );
				return true;
			}

			return $maybe_empty;
		};

		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		$this->set_current_user( $moderator_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'wp_insert_post_empty_content', $reject_update, 10, 2 );

		try {
			$did_redirect = $this->submit_reply_move( $reply_id, 'topic', 0, 'Failed move' );
			$this->assertFalse( $did_redirect );
			$this->assertContains( 'bbp_move_reply_destination_reply', bbpress()->errors->get_error_codes() );
			$this->assertContains( 'bbp_test_conversion_filter', bbpress()->errors->get_error_codes() );
			$this->assertSame( bbp_get_reply_post_type(), get_post_type( $reply_id ) );
			$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
			$this->assertSame( $source_topic_id, (int) get_post_meta( $reply_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'wp_insert_post_empty_content', $reject_update, 10 );
		}
	}

	/**
	 * @covers ::bbp_move_reply_handler
	 */
	public function test_moderator_cannot_convert_reply_to_topic_with_long_title() {
		$user_id         = $this->factory->user->create();
		$forum_id        = $this->factory->forum->create();
		$source_topic_id = $this->factory->topic->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id        = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $source_topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $source_topic_id,
				),
			)
		);

		bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply_move( $reply_id, 'topic', 0, str_repeat( 'a', bbp_get_title_max_length() + 1 ) );

		$this->assertContains( 'bbp_topic_title', bbpress()->errors->get_error_codes() );
		$this->assertSame( bbp_get_reply_post_type(), get_post_type( $reply_id ) );
		$this->assertSame( $source_topic_id, wp_get_post_parent_id( $reply_id ) );
		$this->assertSame( $source_topic_id, bbp_get_reply_topic_id( $reply_id ) );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_participant_cannot_submit_reply_to_private_topic() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_status' => bbp_get_private_status_id(),
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$user_id  = $this->factory->user->create(
			array(
				'role' => bbp_get_participant_role(),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );

		$did_redirect = $this->submit_reply( $topic_id, null, 'A reply to a private topic.' );
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertSame( array(), $reply_ids );
		$this->assertContains( 'bbp_new_reply_topic_public', bbpress()->errors->get_error_codes() );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_participant_can_submit_reply_when_forum_id_matches_topic() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$user_id  = $this->factory->user->create(
			array(
				'role' => bbp_get_participant_role(),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply( $topic_id, $forum_id, 'A reply to a public topic.' );
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertCount( 1, $reply_ids );
		$this->assertSame( $forum_id, bbp_get_reply_forum_id( $reply_ids[0] ) );
		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_participant_can_submit_reply_without_redundant_forum_id() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$did_redirect = $this->submit_reply( $topic_id, null, 'A reply without a redundant forum ID.' );
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertCount( 1, $reply_ids );
		$this->assertSame( $forum_id, bbp_get_reply_forum_id( $reply_ids[0] ) );
		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 * @ticket BBP2732
	 */
	public function test_moderated_reply_has_no_published_position() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$old_keys = get_option( 'moderation_keys' );

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		update_option( 'moderation_keys', 'needsreview' );

		try {
			$this->assertFalse( $this->submit_reply( $topic_id, $forum_id, 'needsreview' ) );
			$reply_ids = $this->get_reply_ids( $topic_id );
			$this->assertCount( 1, $reply_ids );
			$this->assertSame( bbp_get_pending_status_id(), bbp_get_reply_status( $reply_ids[0] ) );
			$this->assertSame( 0, (int) get_post_field( 'menu_order', $reply_ids[0] ) );
		} finally {
			update_option( 'moderation_keys', $old_keys );
		}
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 * @ticket BBP2732
	 */
	public function test_filtered_spam_reply_has_no_published_position() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$spam = static function( $reply_data ) {
			$reply_data['post_status'] = bbp_get_spam_status_id();
			return $reply_data;
		};

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_new_reply_pre_insert', $spam );
		try {
			$this->assertTrue( $this->submit_reply( $topic_id, $forum_id, 'filtered spam' ) );
			$reply_ids = get_posts( array( 'fields' => 'ids', 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id(), 'post_type' => bbp_get_reply_post_type() ) );
			$this->assertCount( 1, $reply_ids );
			$this->assertSame( bbp_get_spam_status_id(), bbp_get_reply_status( $reply_ids[0] ) );
			$this->assertSame( 0, (int) get_post_field( 'menu_order', $reply_ids[0] ) );
		} finally {
			remove_filter( 'bbp_new_reply_pre_insert', $spam );
		}
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_new_reply_rejects_invalid_redundant_forum_ids_consistently() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$cases   = array(
			'empty'       => array( '', '<strong>Error</strong>: Forum ID is missing.' ),
			'zero'        => array( 0, '<strong>Error</strong>: Forum ID is missing.' ),
			'nonnumeric'  => array( 'not-a-number', '<strong>Error</strong>: Forum ID must be a number.' ),
			'negative'    => array( -1, '<strong>Error</strong>: Forum ID cannot be a negative number.' ),
			'nonexistent' => array( $this->nonexistent_post_id(), '<strong>Error</strong>: Forum does not exist.' ),
		);

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );

		foreach ( $cases as $case => $configuration ) {
			bbpress()->errors = new WP_Error();

			$did_redirect = $this->submit_reply( $topic_id, $configuration[0], 'Invalid forum ID reply: ' . $case );

			$this->assertSame( array( 'bbp_reply_forum_id' ), bbpress()->errors->get_error_codes(), $case );
			$this->assertSame( $configuration[1], bbpress()->errors->get_error_message( 'bbp_reply_forum_id' ), $case );
			$this->assertSame( array(), $this->get_reply_ids( $topic_id ), $case );
			$this->assertFalse( $did_redirect, $case );
		}
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_new_reply_action_excludes_parent_from_another_topic() {
		$forum_id  = $this->factory->forum->create();
		$topic_ids = $this->factory->topic->create_many( 2, array( 'post_parent' => $forum_id ) );
		$parent_id = $this->factory->reply->create( array( 'post_parent' => $topic_ids[1] ) );
		$user_id   = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$reply_to  = null;
		$callback  = function( $reply_id, $topic_id, $forum_id, $anonymous_data, $reply_author, $is_edit, $parent_id ) use ( &$reply_to ) {
			$reply_to = $parent_id;
		};

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();
		$_REQUEST['bbp_reply_to'] = $parent_id;
		add_action( 'bbp_new_reply', $callback, 1, 7 );

		$did_redirect = $this->submit_reply( $topic_ids[0], $forum_id, 'A reply with a cross-topic parent.' );

		remove_action( 'bbp_new_reply', $callback, 1 );

		$reply_ids = $this->get_reply_ids( $topic_ids[0] );
		$this->assertCount( 1, $reply_ids );
		$this->assertSame( 0, bbp_get_reply_to( $reply_ids[0] ) );
		$this->assertSame( 0, $reply_to );
		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_participant_cannot_spoof_forum_id_to_reply_to_hidden_topic() {
		$public_forum_id = $this->factory->forum->create();
		$hidden_forum_id = $this->factory->forum->create(
			array(
				'post_status' => bbp_get_hidden_status_id(),
			)
		);
		$topic_id       = $this->factory->topic->create(
			array(
				'post_parent' => $hidden_forum_id,
				'topic_meta'  => array(
					'forum_id' => $hidden_forum_id,
				),
			)
		);
		$user_id        = $this->factory->user->create(
			array(
				'role' => bbp_get_participant_role(),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );
		$this->assertFalse( current_user_can( 'read_forum', $hidden_forum_id ) );
		$this->assertTrue( current_user_can( 'read_forum', $public_forum_id ) );

		$did_redirect = $this->submit_reply( $topic_id, $public_forum_id, 'A reply to a topic in a hidden forum.' );
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertSame( array(), $reply_ids );
		$this->assertContains( 'bbp_new_reply_forum_read', bbpress()->errors->get_error_codes() );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_participant_cannot_spoof_forum_id_to_reply_below_hidden_forum() {
		$public_forum_id = $this->factory->forum->create();
		$hidden_forum_id = $this->factory->forum->create(
			array(
				'post_status' => bbp_get_hidden_status_id(),
			)
		);
		$child_forum_id  = $this->factory->forum->create(
			array(
				'post_parent' => $hidden_forum_id,
			)
		);
		$topic_id        = $this->factory->topic->create(
			array(
				'post_parent' => $child_forum_id,
				'topic_meta'  => array(
					'forum_id' => $child_forum_id,
				),
			)
		);
		$user_id         = $this->factory->user->create(
			array(
				'role' => bbp_get_participant_role(),
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );
		$this->assertFalse( current_user_can( 'read_forum', $child_forum_id ) );
		$this->assertTrue( current_user_can( 'read_forum', $public_forum_id ) );

		$did_redirect = $this->submit_reply( $topic_id, $public_forum_id, 'A reply below a hidden forum.' );
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertSame( array(), $reply_ids );
		$this->assertContains( 'bbp_new_reply_forum_read', bbpress()->errors->get_error_codes() );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_anonymous_user_cannot_spoof_forum_id_to_reply_to_private_topic() {
		$public_forum_id  = $this->factory->forum->create();
		$private_forum_id = $this->factory->forum->create(
			array(
				'post_status' => bbp_get_private_status_id(),
			)
		);
		$topic_id        = $this->factory->topic->create(
			array(
				'post_parent' => $private_forum_id,
				'topic_meta'  => array(
					'forum_id' => $private_forum_id,
				),
			)
		);

		update_option( '_bbp_allow_anonymous', true );
		$this->set_current_user( 0 );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'read_topic', $topic_id ) );
		$this->assertFalse( current_user_can( 'read_forum', $private_forum_id ) );
		$this->assertTrue( current_user_can( 'read_forum', $public_forum_id ) );

		$did_redirect = $this->submit_reply(
			$topic_id,
			$public_forum_id,
			'An anonymous reply to a topic in a private forum.',
			array(
				'bbp_anonymous_name'  => 'Anonymous User',
				'bbp_anonymous_email' => 'anonymous@example.org',
			)
		);
		$reply_ids    = $this->get_reply_ids( $topic_id );

		$this->assertSame( array(), $reply_ids );
		$this->assertContains( 'bbp_new_reply_forum_read', bbpress()->errors->get_error_codes() );
		$this->assertFalse( $did_redirect );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 */
	public function test_anonymous_user_cannot_remove_topic_tags_without_capability() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$taxonomy = bbp_get_topic_tag_tax_id();
		$tag_ids  = wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );

		update_option( '_bbp_allow_anonymous', true );
		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( 0 );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'assign_topic_tags', $topic_id, 'topic' ) );
		$this->assertFalse( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[0] ) );
		$this->assertFalse( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[1] ) );
		$this->assertSame( array( 'alpha', 'beta' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );

		$did_redirect = $this->submit_reply(
			$topic_id,
			$forum_id,
			'An anonymous reply with an unauthorized topic-tag field.',
			array(
				'bbp_anonymous_name'  => 'Anonymous User',
				'bbp_anonymous_email' => 'anonymous@example.org',
				'bbp_topic_tags'      => 'unauthorized-field-injection',
			)
		);

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertCount( 1, $this->get_reply_ids( $topic_id ) );
		$this->assertSame( array( 'alpha', 'beta' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_map_forum_meta_caps
	 * @covers ::bbp_map_topic_meta_caps
	 * @covers ::bbp_map_reply_meta_caps
	 */
	public function test_anonymous_user_can_read_public_forum_topic_and_reply() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);

		update_option( '_bbp_allow_anonymous', true );
		$this->set_current_user( 0 );

		$this->assertTrue( current_user_can( 'read_forum', $forum_id ) );
		$this->assertTrue( current_user_can( 'read_topic', $topic_id ) );
		$this->assertTrue( current_user_can( 'read_reply', $reply_id ) );
	}

	/**
	 * @covers ::bbp_new_reply_handler
	 * @covers ::bbp_get_topic_tag_names_for_update
	 */
	public function test_topic_author_can_remove_topic_tags_when_replying() {
		update_option( '_bbp_topic_tag_edit_scope', 'authors_only' );

		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$taxonomy = bbp_get_topic_tag_tax_id();
		$tag_ids  = wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'assign_topic_tags', $topic_id, 'topic' ) );
		$this->assertTrue( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[0] ) );

		$did_redirect = $this->submit_reply(
			$topic_id,
			$forum_id,
			'A participant reply that clears the topic tags.',
			array( 'bbp_topic_tags' => '' )
		);

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertCount( 1, $this->get_reply_ids( $topic_id ) );
		$this->assertSame( array(), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @ticket 2970
	 * @covers ::bbp_new_reply_handler
	 * @covers ::bbp_get_topic_tag_names_for_update
	 * @covers ::bbp_map_topic_tag_meta_caps
	 */
	public function test_other_participant_cannot_change_topic_tags_when_replying() {
		$author_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => $author_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$taxonomy = bbp_get_topic_tag_tax_id();
		$tag_ids  = wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );
		bbpress()->errors = new WP_Error();

		$this->assertTrue( current_user_can( 'assign_topic_tags', $topic_id, 'topic' ) );
		$this->assertTrue( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[0] ) );
		$this->assertTrue( $this->submit_reply( $topic_id, $forum_id, 'A reply using the default topic-tag permissions.', array( 'bbp_topic_tags' => 'beta, gamma' ) ) );
		$this->assertSame( array( 'beta', 'gamma' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );

		wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );
		update_option( '_bbp_topic_tag_edit_scope', 'authors_only' );
		bbpress()->errors = new WP_Error();

		$this->assertFalse( current_user_can( 'assign_topic_tags', $topic_id, 'topic' ) );
		$this->assertFalse( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[0] ) );

		$did_redirect = $this->submit_reply(
			$topic_id,
			$forum_id,
			'A participant reply with forged topic tags.',
			array( 'bbp_topic_tags' => 'beta, gamma' )
		);

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertCount( 2, $this->get_reply_ids( $topic_id ) );
		$this->assertSame( array( 'alpha', 'beta' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
		$this->assertTrue( $did_redirect );
	}

	/**
	 * @covers ::bbp_get_topic_tag_names_for_update
	 */
	public function test_malformed_topic_tag_input_preserves_existing_tags() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$taxonomy = bbp_get_topic_tag_tax_id();

		wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );
		$this->set_current_user( $user_id );

		$tag_names = bbp_get_topic_tag_names_for_update( $topic_id, array( 'malformed' ) );
		wp_set_post_terms( $topic_id, $tag_names, $taxonomy );

		$this->assertSame( array( 'alpha', 'beta' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
	}

	/**
	 * @covers ::bbp_edit_reply_handler
	 * @covers ::bbp_get_topic_tag_names_for_update
	 * @covers ::bbp_map_topic_tag_meta_caps
	 * @dataProvider topic_tag_permission_modes
	 */
	public function test_topic_tag_removal_can_be_filtered_per_term( $scope ) {
		update_option( '_bbp_topic_tag_edit_scope', $scope );

		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_author' => $user_id,
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);
		$taxonomy = bbp_get_topic_tag_tax_id();
		$tag_ids  = wp_set_post_terms( $topic_id, array( 'alpha', 'beta' ), $taxonomy );

		update_option( '_bbp_allow_content_throttle', false );
		$this->set_current_user( $user_id );
		bbpress()->errors           = new WP_Error();
		$this->blocked_topic_tag_id = $tag_ids[1];

		add_filter( 'bbp_map_topic_tag_meta_caps', array( $this, 'filter_remove_topic_tag_caps' ), 10, 4 );

		$this->assertTrue( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[0] ) );
		$this->assertFalse( current_user_can( 'remove_topic_tag', $topic_id, $tag_ids[1] ) );

		$did_redirect = $this->submit_reply_edit(
			$reply_id,
			'A participant edit with a filtered topic-tag removal.',
			array( 'bbp_topic_tags' => 'gamma' )
		);

		$this->assertSame( array(), bbpress()->errors->get_error_codes() );
		$this->assertSame( 'A participant edit with a filtered topic-tag removal.', get_post_field( 'post_content', $reply_id ) );
		$this->assertSame( array( 'beta', 'gamma' ), wp_get_post_terms( $topic_id, $taxonomy, array( 'fields' => 'names' ) ) );
		$this->assertTrue( $did_redirect );
	}

	public static function topic_tag_permission_modes() {
		return array(
			'all participants' => array( 'all_participants' ),
			'topic author'     => array( 'authors_only' ),
		);
	}
}
