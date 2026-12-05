<?php

/**
 * Tests for the topic component functions.
 *
 * @group topics
 * @group functions
 * @group topic
 */
class BBP_Tests_Topics_Functions_Topic extends BBP_UnitTestCase {

	protected $old_current_user;
    protected $keymaster_id;

	private function assert_topic_action( $function, $hook ) {
		$topic_id = $this->factory->topic->create();
		$seen     = array();
		$callback = function ( $id ) use ( &$seen ) {
			$seen[] = $id;
		};
		add_action( $hook, $callback );

		try {
			$this->assertFalse( $function( $this->nonexistent_post_id() ) );
			$function( $topic_id );
			$this->assertSame( array( $topic_id ), $seen );
		} finally {
			remove_action( $hook, $callback );
		}
	}

	/**
	 * @group canonical
	 * @covers ::bbp_insert_topic
	 */
	public function test_bbp_insert_topic() {
		$u = $this->factory->user->create_many( 2 );
		$f = $this->factory->forum->create();

		$now = time();
		$post_date = date( 'Y-m-d H:i:s', $now - 60 * 60 * 100 );

		$t = $this->factory->topic->create( array(
			'post_title'   => 'Topic 1',
			'post_content' => 'Content for Topic 1',
			'post_parent'  => $f,
			'post_date'    => $post_date,
			'post_author'  => $u[0],
			'topic_meta'   => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'post_date'   => $post_date,
			'post_author'  => $u[1],
			'reply_meta'  => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Get the topic.
		$topic = bbp_get_topic( $t );

		remove_all_filters( 'bbp_get_topic_content' );

		// Topic post.
		$this->assertSame( 'Topic 1', bbp_get_topic_title( $t ) );
		$this->assertSame( 'Content for Topic 1', bbp_get_topic_content( $t ) );
		$this->assertSame( 'publish', bbp_get_topic_status( $t ) );
		$this->assertSame( $f, wp_get_post_parent_id( $t ) );
		$this->assertEquals( 'http://' . WP_TESTS_DOMAIN . '/?topic=' . $topic->post_name, $topic->guid );

		// Topic meta.
		$this->assertSame( $f, bbp_get_topic_forum_id( $t ) );
		$this->assertSame( 1,  bbp_get_topic_reply_count( $t, true ) );
		$this->assertSame( 0,  bbp_get_topic_reply_count_hidden( $t, true ) );
		$this->assertSame( 2,  bbp_get_topic_voice_count( $t, true ) );
		$this->assertSame( $r, bbp_get_topic_last_reply_id( $t ) );
		$this->assertSame( $r, bbp_get_topic_last_active_id( $t ) );
		$this->assertSame( '4 days, 4 hours ago', bbp_get_topic_last_active_time( $t ) );
	}

	/**
	 * @covers ::bbp_insert_topic_update_counts
	 * @ticket 3706
	 */
	public function test_bbp_insert_topic_update_counts_routes_by_topic_status() {
		$forum_id  = $this->factory->forum->create();
		$public_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$pending_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'post_status' => bbp_get_pending_status_id(),
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);

		foreach ( array( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' ) as $meta_key ) {
			update_post_meta( $forum_id, $meta_key, 0 );
		}

		bbp_insert_topic_update_counts( $public_id, $forum_id );

		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, true, true ) );

		bbp_insert_topic_update_counts( $pending_id, $forum_id );

		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_new_topic_handler
	 */
	public function test_bbp_new_topic_handler() {
		$forum_id           = $this->factory->forum->create();
		$old_post           = $_POST;
		$old_request        = $_REQUEST;
		$old_server         = $_SERVER;
		$old_user           = get_current_user_id();
		$old_errors         = bbpress()->errors;
		$created_topic_id   = 0;
		$created_author_id  = 0;
		$filtered_author_id = $this->factory->user->create();
		$redirect           = null;
		$record_topic       = function ( $topic_id, $forum_id, $anonymous_data, $author_id ) use ( &$created_topic_id, &$created_author_id ) {
			$created_topic_id  = $topic_id;
			$created_author_id = $author_id;
		};
		$filter_author      = function ( $post_data ) use ( $filtered_author_id ) {
			$post_data['post_author'] = (string) $filtered_author_id;
			return $post_data;
		};
		$prevent_redirect   = function ( $location ) use ( &$redirect ) {
			$redirect = $location;
			throw new RuntimeException( 'New topic redirect.' );
		};
		$home_url           = wp_parse_url( home_url( '/' ) );

		$_POST                   = array();
		$_REQUEST                = array();
		$_SERVER['HTTP_HOST']    = $home_url['host'] . ( isset( $home_url['port'] ) ? ':' . $home_url['port'] : '' );
		$_SERVER['REQUEST_URI']  = $home_url['path'];
		bbpress()->errors       = new WP_Error();
		add_action( 'bbp_new_topic', $record_topic, 10, 4 );
		add_filter( 'bbp_new_topic_pre_insert', $filter_author );
		add_filter( 'wp_redirect', $prevent_redirect );

		try {
			$this->assertNull( bbp_new_topic_handler( 'invalid-action' ) );
			$this->assertNull( bbp_new_topic_handler( 'bbp-new-topic' ) );
			$this->assertContains( 'bbp_new_topic_nonce', bbpress()->errors->get_error_codes() );

			$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
			bbp_set_user_role( $admin_id, bbp_get_keymaster_role() );
			$this->set_current_user( $admin_id );
			bbpress()->errors = new WP_Error();
			$_POST = array(
				'bbp_forum_id'      => $forum_id,
				'bbp_topic_title'   => 'New topic',
				'bbp_topic_content' => 'Topic content',
			);
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'bbp-new-topic' );

			try {
				bbp_new_topic_handler( 'bbp-new-topic' );
				$this->fail( 'A new topic should redirect.' );
			} catch ( RuntimeException $exception ) {
				if ( 'New topic redirect.' !== $exception->getMessage() ) {
					throw $exception;
				}
			}

			$this->assertSame( array(), bbpress()->errors->get_error_codes() );
			$this->assertGreaterThan( 0, $created_topic_id );
			$this->assertSame( $forum_id, wp_get_post_parent_id( $created_topic_id ) );
			$this->assertSame( $filtered_author_id, $created_author_id );
			$this->assertSame( $filtered_author_id, (int) get_post_field( 'post_author', $created_topic_id ) );
			$this->assertSame( 'New topic', get_post_field( 'post_title', $created_topic_id ) );
			$this->assertSame( 'Topic content', get_post_field( 'post_content', $created_topic_id ) );
			$this->assertSame( bbp_get_topic_permalink( $created_topic_id ), $redirect );
		} finally {
			remove_filter( 'wp_redirect', $prevent_redirect );
			remove_filter( 'bbp_new_topic_pre_insert', $filter_author );
			remove_action( 'bbp_new_topic', $record_topic );
			$_POST            = $old_post;
			$_REQUEST         = $old_request;
			$_SERVER          = $old_server;
			bbpress()->errors = $old_errors;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_new_topic_handler
	 */
	public function test_bbp_new_topic_handler_requires_forum_id_for_all_roles() {
		$forum_id                   = $this->factory->forum->create();
		$no_role_id                 = $this->factory->user->create();
		$participant_id             = $this->factory->user->create();
		$moderator_id               = $this->factory->user->create();
		$keymaster_id               = $this->factory->user->create();
		$old_post                   = $_POST;
		$old_request                = $_REQUEST;
		$old_server                 = $_SERVER;
		$old_user                   = get_current_user_id();
		$old_errors                 = bbpress()->errors;
		$old_current_forum_id       = bbpress()->current_forum_id;
		$old_allow_anonymous        = get_option( '_bbp_allow_anonymous' );
		$old_allow_content_throttle = get_option( '_bbp_allow_content_throttle' );
		$created_topic_id           = 0;
		$record_topic               = function ( $topic_id ) use ( &$created_topic_id ) {
			$created_topic_id = $topic_id;
		};
		$prevent_redirect           = function() {
			throw new RuntimeException( 'New topic redirect.' );
		};
		$prevent_anonymous_cookies  = function() {
			return array();
		};
		$home_url                   = wp_parse_url( home_url( '/' ) );

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		bbp_close_forum( $forum_id );
		update_option( '_bbp_allow_content_throttle', false );
		bbpress()->current_forum_id = $forum_id;
		$_SERVER['HTTP_HOST']       = $home_url['host'] . ( isset( $home_url['port'] ) ? ':' . $home_url['port'] : '' );
		$_SERVER['REQUEST_URI']     = $home_url['path'];
		$_SERVER['REMOTE_ADDR']     = '127.0.0.1';

		add_filter( 'bbp_is_single_forum', '__return_true' );
		add_action( 'bbp_new_topic', $record_topic );
		add_filter( 'wp_redirect', $prevent_redirect );
		add_filter( 'bbp_filter_anonymous_post_data', $prevent_anonymous_cookies );

		try {
			$actors = array(
				'logged-out'  => array( 0, false ),
				'anonymous'   => array( 0, true ),
				'no-role'     => array( $no_role_id, false ),
				'participant' => array( $participant_id, false ),
				'moderator'   => array( $moderator_id, false ),
				'keymaster'   => array( $keymaster_id, false ),
			);

			foreach ( $actors as $actor => $configuration ) {
				$created_topic_id = 0;
				$this->set_current_user( $configuration[0] );
				update_option( '_bbp_allow_anonymous', $configuration[1] );
				bbpress()->errors = new WP_Error();
				$_POST = array(
					'bbp_topic_title'   => 'Topic without a forum ID for ' . $actor,
					'bbp_topic_content' => 'Topic content',
				);
				$_REQUEST = array( '_wpnonce' => wp_create_nonce( 'bbp-new-topic' ) );

				if ( 'anonymous' === $actor ) {
					$_POST['bbp_anonymous_name']  = 'Anonymous User';
					$_POST['bbp_anonymous_email'] = 'anonymous@example.org';
				}

				try {
					bbp_new_topic_handler( 'bbp-new-topic' );
				} catch ( RuntimeException $exception ) {
					if ( 'New topic redirect.' !== $exception->getMessage() ) {
						throw $exception;
					}
				}

				$this->assertContains( 'bbp_topic_forum_id', bbpress()->errors->get_error_codes(), $actor );
				$this->assertSame( 0, $created_topic_id, $actor );
			}

			$cases = array(
				'empty'       => array( '', '<strong>Error</strong>: Forum ID is missing.' ),
				'zero'        => array( 0, '<strong>Error</strong>: Forum ID is missing.' ),
				'nonnumeric'  => array( 'not-a-number', '<strong>Error</strong>: Forum ID must be a number.' ),
				'negative'    => array( -1, '<strong>Error</strong>: Forum ID cannot be a negative number.' ),
				'nonexistent' => array( $this->nonexistent_post_id(), '<strong>Error</strong>: Forum does not exist.' ),
			);

			$this->set_current_user( $keymaster_id );
			update_option( '_bbp_allow_anonymous', false );

			foreach ( $cases as $case => $configuration ) {
				$created_topic_id = 0;
				bbpress()->errors = new WP_Error();
				$_POST = array(
					'bbp_forum_id'      => $configuration[0],
					'bbp_topic_title'   => 'Topic with invalid forum ID: ' . $case,
					'bbp_topic_content' => 'Topic content',
				);
				$_REQUEST = array( '_wpnonce' => wp_create_nonce( 'bbp-new-topic' ) );

				try {
					bbp_new_topic_handler( 'bbp-new-topic' );
				} catch ( RuntimeException $exception ) {
					if ( 'New topic redirect.' !== $exception->getMessage() ) {
						throw $exception;
					}
				}

				$this->assertSame( array( 'bbp_topic_forum_id' ), bbpress()->errors->get_error_codes(), $case );
				$this->assertSame( $configuration[1], bbpress()->errors->get_error_message( 'bbp_topic_forum_id' ), $case );
				$this->assertSame( 0, $created_topic_id, $case );
			}
		} finally {
			remove_filter( 'bbp_filter_anonymous_post_data', $prevent_anonymous_cookies );
			remove_filter( 'wp_redirect', $prevent_redirect );
			remove_action( 'bbp_new_topic', $record_topic );
			remove_filter( 'bbp_is_single_forum', '__return_true' );
			$_POST                      = $old_post;
			$_REQUEST                   = $old_request;
			$_SERVER                    = $old_server;
			bbpress()->errors           = $old_errors;
			bbpress()->current_forum_id = $old_current_forum_id;
			update_option( '_bbp_allow_anonymous', $old_allow_anonymous );
			update_option( '_bbp_allow_content_throttle', $old_allow_content_throttle );
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_edit_topic_handler
	 * @covers ::bbp_filter_revision_post_author
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_edit_topic_handler() {
		$forum_id         = $this->factory->forum->create();
		$author_id        = $this->factory->user->create();
		$admin_id         = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$topic_id         = $this->factory->topic->create( array(
			'post_author' => $author_id,
			'post_date'   => '2020-01-02 03:04:05',
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$old_post          = $_POST;
		$old_request       = $_REQUEST;
		$old_server        = $_SERVER;
		$old_user          = get_current_user_id();
		$old_errors        = bbpress()->errors;
		$original_title    = get_post_field( 'post_title', $topic_id );
		$original_content  = get_post_field( 'post_content', $topic_id );
		$original_modified = get_post_field( 'post_modified', $topic_id );
		$redirect          = null;
		$edited_topic_id   = 0;
		$record_topic      = function ( $edited_id ) use ( &$edited_topic_id ) {
			$edited_topic_id = $edited_id;
		};
		$prevent_redirect = function ( $location ) use ( &$redirect ) {
			$redirect = $location;
			throw new RuntimeException( 'Edit topic redirect.' );
		};
		$home_url = wp_parse_url( home_url( '/' ) );

		$_POST                   = array();
		$_REQUEST                = array();
		$_SERVER['HTTP_HOST']    = $home_url['host'] . ( isset( $home_url['port'] ) ? ':' . $home_url['port'] : '' );
		$_SERVER['REQUEST_URI']  = $home_url['path'];
		bbpress()->errors       = new WP_Error();
		add_action( 'bbp_edit_topic', $record_topic );
		add_filter( 'wp_redirect', $prevent_redirect );

		try {
			$this->assertNull( bbp_edit_topic_handler( 'invalid-action' ) );
			$this->assertNull( bbp_edit_topic_handler( 'bbp-edit-topic' ) );
			$this->assertContains( 'bbp_edit_topic_id', bbpress()->errors->get_error_codes() );
			$this->assertContains( 'bbp_edit_topic_nonce', bbpress()->errors->get_error_codes() );

			$_POST['bbp_topic_id'] = $topic_id;
			$this->set_current_user( 0 );
			bbpress()->errors = new WP_Error();
			$this->assertNull( bbp_edit_topic_handler( 'bbp-edit-topic' ) );
			$this->assertContains( 'bbp_edit_topic_permission', bbpress()->errors->get_error_codes() );

			bbp_set_user_role( $admin_id, bbp_get_keymaster_role() );
			$this->set_current_user( $admin_id );
			bbpress()->errors = new WP_Error();
			$_POST = array(
				'bbp_topic_id'          => $topic_id,
				'bbp_forum_id'          => $forum_id,
				'bbp_topic_title'       => 'Edited topic',
				'bbp_topic_content'     => 'Edited content',
				'bbp_log_topic_edit'    => '1',
				'bbp_topic_edit_reason' => 'Clarify the question.',
			);
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'bbp-edit-topic_' . $topic_id );
			$this->assertSame( array(), wp_get_post_revisions( $topic_id ) );

			$autosave_id = wp_create_post_autosave(
				array(
					'post_ID'    => $topic_id,
					'post_type'  => bbp_get_topic_post_type(),
					'post_title' => 'Autosaved topic',
					'content'    => 'Autosaved content',
				)
			);
			$this->assertIsInt( $autosave_id );
			$this->assertSame( $topic_id, wp_is_post_autosave( $autosave_id ) );

			try {
				bbp_edit_topic_handler( 'bbp-edit-topic' );
				$this->fail( 'Editing a topic should redirect.' );
			} catch ( RuntimeException $exception ) {
				if ( 'Edit topic redirect.' !== $exception->getMessage() ) {
					throw $exception;
				}
			}

			$this->assertSame( array(), bbpress()->errors->get_error_codes() );
			$this->assertSame( $topic_id, $edited_topic_id );
			$this->assertSame( $forum_id, wp_get_post_parent_id( $topic_id ) );
			$this->assertSame( 'Edited topic', get_post_field( 'post_title', $topic_id ) );
			$this->assertSame( 'Edited content', get_post_field( 'post_content', $topic_id ) );
			$this->assertSame( bbp_get_topic_permalink( $topic_id ), $redirect );
			$this->assertFalse( has_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' ) );

			$revisions = array_values(
				wp_get_post_revisions(
					$topic_id,
					array(
						'name'  => "{$topic_id}-revision-v1",
						'order' => 'ASC',
					)
				)
			);
			$this->assertCount( 2, $revisions );
			$this->assertSame( $original_title, $revisions[0]->post_title );
			$this->assertSame( $original_content, $revisions[0]->post_content );
			$this->assertSame( $original_modified, $revisions[0]->post_modified );
			$this->assertSame( $author_id, (int) $revisions[0]->post_author );
			$this->assertSame( 'Edited topic', $revisions[1]->post_title );
			$this->assertSame( 'Edited content', $revisions[1]->post_content );
			$this->assertSame( $admin_id, (int) $revisions[1]->post_author );
			$this->assertSame(
				array(
					$revisions[1]->ID => array(
						'author' => $admin_id,
						'reason' => 'Clarify the question',
					),
				),
				bbp_get_topic_raw_revision_log( $topic_id )
			);
		} finally {
			remove_filter( 'wp_redirect', $prevent_redirect );
			remove_action( 'bbp_edit_topic', $record_topic );
			$_POST            = $old_post;
			$_REQUEST         = $old_request;
			$_SERVER          = $old_server;
			bbpress()->errors = $old_errors;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_edit_topic_handler
	 */
	public function test_bbp_edit_topic_handler_reports_failed_update() {
		$admin_id         = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$forum_id         = $this->factory->forum->create();
		$topic_id         = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_author' => $admin_id ) );
		$old_post         = $_POST;
		$old_request      = $_REQUEST;
		$old_server       = $_SERVER;
		$old_user         = get_current_user_id();
		$old_errors       = bbpress()->errors;
		$old_title        = get_post_field( 'post_title', $topic_id );
		$home_url         = wp_parse_url( home_url( '/' ) );
		$reject_update = function ( $maybe_empty, $postarr ) use ( $topic_id ) {
			return ( $postarr['ID'] === $topic_id ) ? true : $maybe_empty;
		};
		$prevent_redirect = function () {
			throw new RuntimeException( 'Failed topic edit redirected.' );
		};

		bbp_set_user_role( $admin_id, bbp_get_keymaster_role() );
		$this->set_current_user( $admin_id );
		$_POST = array(
			'bbp_topic_id'      => $topic_id,
			'bbp_forum_id'      => $forum_id,
			'bbp_topic_title'   => 'Rejected topic edit',
			'bbp_topic_content' => 'Rejected content',
		);
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'bbp-edit-topic_' . $topic_id );
		$_SERVER['HTTP_HOST']   = $home_url['host'] . ( isset( $home_url['port'] ) ? ':' . $home_url['port'] : '' );
		$_SERVER['REQUEST_URI'] = $home_url['path'];
		bbpress()->errors      = new WP_Error();
		add_filter( 'wp_insert_post_empty_content', $reject_update, 10, 2 );
		add_filter( 'wp_redirect', $prevent_redirect );

		try {
			$this->assertNull( bbp_edit_topic_handler( 'bbp-edit-topic' ) );
			$this->assertSame( $old_title, get_post_field( 'post_title', $topic_id ) );
			$this->assertSame( array( 'bbp_topic_error' ), bbpress()->errors->get_error_codes() );
			$this->assertStringContainsString( __( 'Content, title, and excerpt are empty.' ) . ' Please try again.', bbpress()->errors->get_error_message( 'bbp_topic_error' ) );
		} finally {
			remove_filter( 'wp_insert_post_empty_content', $reject_update, 10 );
			remove_filter( 'wp_redirect', $prevent_redirect );
			$_POST            = $old_post;
			$_REQUEST         = $old_request;
			$_SERVER          = $old_server;
			bbpress()->errors = $old_errors;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_update_topic
	 */
	public function test_bbp_update_topic() {
		$old_user = get_current_user_id();
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_author' => $user_id ) );
		update_post_meta( $topic_id, '_edit_lock', 'stale' );
		delete_post_meta( $topic_id, '_bbp_forum_id' );
		delete_post_meta( $topic_id, '_bbp_topic_id' );
		$this->set_current_user( $user_id );

		try {
			bbp_update_topic( $topic_id, $forum_id, array(), $user_id, true );
			$this->assertSame( (string) $user_id, get_post_meta( $topic_id, '_edit_last', true ) );
			$this->assertFalse( metadata_exists( 'post', $topic_id, '_edit_lock' ) );
			$this->assertSame( (string) $forum_id, get_post_meta( $topic_id, '_bbp_forum_id', true ) );
			$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
			delete_post_meta( $topic_id, '_bbp_last_active_id' );
			delete_post_meta( $topic_id, '_bbp_reply_count' );
			bbp_update_topic( $topic_id, $forum_id, array(), $user_id, false );
			$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_last_active_id', true ) );
			$this->assertSame( '0', get_post_meta( $topic_id, '_bbp_reply_count', true ) );
		} finally {
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_update_topic_walker
	 */
	public function test_bbp_update_topic_walker() {
		$forum_id = $this->factory->forum->create();
		$topic_id = wp_insert_post( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_public_status_id(),
			'post_type'   => bbp_get_topic_post_type(),
			'post_title'  => 'Topic walker',
		) );
		$active_time = get_post_field( 'post_date', $topic_id );

		bbp_update_topic_walker( $topic_id, $active_time, $forum_id, 0, false );

		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_topic_id( $forum_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_active_id( $forum_id ) );
	}

	/**
	 * @covers ::bbp_update_topic_walker
	 * @covers ::bbp_update_forum
	 */
	public function test_bbp_new_topic_updates_each_forum_ancestor_once() {
		$root_id  = $this->factory->forum->create();
		$forum_id = $this->factory->forum->create(
			array(
				'post_parent' => $root_id,
			)
		);
		$topic_id = wp_insert_post(
			array(
				'post_parent' => $forum_id,
				'post_status' => bbp_get_public_status_id(),
				'post_type'   => bbp_get_topic_post_type(),
				'post_title'  => 'Nested topic walker',
			)
		);

		$forum_updates   = array();
		$subforum_counts = 0;
		$voice_counts    = 0;
		$forum_callback  = function( $last_topic_id, $updated_forum_id ) use ( &$forum_updates ) {
			$forum_updates[] = $updated_forum_id;
			return $last_topic_id;
		};
		$subforum_callback = function( $count ) use ( &$subforum_counts ) {
			$subforum_counts++;
			return $count;
		};
		$voice_callback = function( $count ) use ( &$voice_counts ) {
			$voice_counts++;
			return $count;
		};

		add_filter( 'bbp_update_forum_last_topic_id', $forum_callback, 10, 2 );
		add_filter( 'bbp_update_forum_subforum_count', $subforum_callback );
		add_filter( 'bbp_update_topic_voice_count', $voice_callback );

		do_action( 'bbp_new_topic', $topic_id, $forum_id, array(), 0 );

		remove_filter( 'bbp_update_forum_last_topic_id', $forum_callback, 10 );
		remove_filter( 'bbp_update_forum_subforum_count', $subforum_callback, 10 );
		remove_filter( 'bbp_update_topic_voice_count', $voice_callback, 10 );

		$this->assertSame( array( $forum_id, $root_id ), $forum_updates );
		$this->assertSame( 0, $subforum_counts );
		$this->assertSame( 1, $voice_counts );
		$this->assertSame( $topic_id, bbp_get_forum_last_topic_id( $forum_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_topic_id( $root_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_active_id( $forum_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_active_id( $root_id ) );
	}

	/**
	 * @covers ::bbp_move_topic_handler
	 */
	public function test_bbp_move_topic_handler() {
		$old_current_user = 0;
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->keymaster_id = get_current_user_id();
		bbp_set_user_role( $this->keymaster_id, bbp_get_keymaster_role() );

		$old_forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $old_forum_id,
			'topic_meta' => array(
				'forum_id' => $old_forum_id,
			),
		) );

		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta' => array(
				'forum_id' => $old_forum_id,
				'topic_id' => $topic_id,
			),
		) );

		// Topic post parent
		$topic_parent = wp_get_post_parent_id( $topic_id );
		$this->assertSame( $old_forum_id, $topic_parent );

		// Forum meta
		$this->assertSame( 1, bbp_get_forum_topic_count( $old_forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $old_forum_id, true, true ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_topic_id( $old_forum_id ) );
		$this->assertSame( $reply_id, bbp_get_forum_last_reply_id( $old_forum_id ) );
		$this->assertSame( $reply_id, bbp_get_forum_last_active_id( $old_forum_id ) );

		// Topic meta
		$this->assertSame( $old_forum_id, bbp_get_topic_forum_id( $topic_id ) );
		$this->assertSame( 1, bbp_get_topic_voice_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( $reply_id, bbp_get_topic_last_reply_id( $topic_id ) );
		$this->assertSame( $reply_id, bbp_get_topic_last_active_id( $topic_id ) );

		// Reply Meta
		$this->assertSame( $old_forum_id, bbp_get_reply_forum_id( $reply_id ) );
		$this->assertSame( $topic_id, bbp_get_reply_topic_id( $reply_id ) );

		// Create a new forum
		$new_forum_id = $this->factory->forum->create();

		// Track unbounded topic ID queries during the move
		$unbounded_topic_queries = 0;
		$query_callback = function( $query ) use ( &$unbounded_topic_queries ) {
			if (
				( 'ids' === $query->get( 'fields' ) ) &&
				( bbp_get_topic_post_type() === $query->get( 'post_type' ) ) &&
				! empty( $query->get( 'post_parent' ) ) &&
				! empty( $query->get( 'nopaging' ) )
			) {
				$unbounded_topic_queries++;
			}
		};
		add_action( 'pre_get_posts', $query_callback );

		// Move the topic into the new forum
		bbp_move_topic_handler( $topic_id, $old_forum_id, $new_forum_id );
		remove_action( 'pre_get_posts', $query_callback );

		$this->assertSame( 0, $unbounded_topic_queries );

		// Topic post parent
		$topic_parent = wp_get_post_parent_id( $topic_id );
		$this->assertSame( $new_forum_id, $topic_parent );

		// Forum meta
		$this->assertSame( 1, bbp_get_forum_topic_count( $new_forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $new_forum_id, true, true ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_topic_id( $new_forum_id ) );
		$this->assertSame( $reply_id, bbp_get_forum_last_reply_id( $new_forum_id ) );
		$this->assertSame( $reply_id, bbp_get_forum_last_active_id( $new_forum_id ) );

		// Topic meta
		$this->assertSame( $new_forum_id, bbp_get_topic_forum_id( $topic_id ) );
		$this->assertSame( 1, bbp_get_topic_voice_count( $topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( $reply_id, bbp_get_topic_last_reply_id( $topic_id ) );
		$this->assertSame( $reply_id, bbp_get_topic_last_active_id( $topic_id ) );

		// Reply Meta
		$this->assertSame( $new_forum_id, bbp_get_reply_forum_id( $reply_id ) );
		$this->assertSame( $topic_id, bbp_get_reply_topic_id( $reply_id ) );

		// Old Topic/Reply Counts
		$this->assertSame( 0, bbp_get_forum_topic_count( $old_forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $old_forum_id, true, true ) );


		// Retore the user
		$this->set_current_user( $this->old_current_user );
	}

	/**
	 * @covers ::bbp_merge_topic_count
	 */
	public function test_bbp_merge_topic_count() {
		$source_author_id      = $this->factory->user->create();
		$reply_author_id       = $this->factory->user->create();
		$destination_author_id = $this->factory->user->create();
		$source_parent_id      = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$destination_parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$source_forum_id       = $this->factory->forum->create( array( 'post_parent' => $source_parent_id ) );
		$destination_forum_id  = $this->factory->forum->create( array( 'post_parent' => $destination_parent_id ) );
		$source_topic_id      = $this->factory->topic->create( array(
			'post_author' => $source_author_id,
			'post_parent' => $source_forum_id,
			'topic_meta'  => array( 'forum_id' => $source_forum_id ),
		) );
		$destination_topic_id = $this->factory->topic->create( array(
			'post_author' => $destination_author_id,
			'post_parent' => $destination_forum_id,
			'topic_meta'  => array( 'forum_id' => $destination_forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_author' => $reply_author_id,
			'post_parent' => $source_topic_id,
			'reply_meta'  => array(
				'forum_id' => $source_forum_id,
				'topic_id' => $source_topic_id,
			),
		) );

		wp_update_post( array(
			'ID'          => $reply_id,
			'post_parent' => $destination_topic_id,
		) );
		bbp_update_reply_topic_id( $reply_id, $destination_topic_id );
		bbp_update_reply_forum_id( $reply_id, $destination_forum_id );
		wp_update_post( array(
			'ID'          => $source_topic_id,
			'post_parent' => $destination_topic_id,
			'post_type'   => bbp_get_reply_post_type(),
		) );
		bbp_update_reply_topic_id( $source_topic_id, $destination_topic_id );
		bbp_update_reply_forum_id( $source_topic_id, $destination_forum_id );
		bbp_merge_topic_count( $destination_topic_id, $source_topic_id, $source_forum_id );

		$this->assertSame( 0, bbp_get_forum_topic_count( $source_forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $source_forum_id, true, true ) );
		$this->assertSame( 2, bbp_get_forum_reply_count( $destination_forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count( $source_parent_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $source_parent_id, true, true ) );
		$this->assertSame( 2, bbp_get_forum_reply_count( $destination_parent_id, true, true ) );
		$this->assertSame( 2, bbp_get_topic_reply_count( $destination_topic_id, true ) );
		$this->assertSame( 0, bbp_get_user_topic_count( $source_author_id, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $source_author_id, true ) );
		$this->assertEqualSets( array( $source_author_id, $reply_author_id, $destination_author_id ), bbp_get_topic_engagements( $destination_topic_id ) );
		$this->assertSame( 3, bbp_get_topic_voice_count( $destination_topic_id, true ) );
	}

	/**
	 * @covers ::bbp_split_topic_count
	 */
	public function test_bbp_split_topic_count() {
		$source_parent_id      = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$destination_parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$source_forum_id       = $this->factory->forum->create( array( 'post_parent' => $source_parent_id ) );
		$destination_forum_id  = $this->factory->forum->create( array( 'post_parent' => $destination_parent_id ) );
		$source_topic_id      = $this->factory->topic->create( array(
			'post_parent' => $source_forum_id,
			'topic_meta'  => array( 'forum_id' => $source_forum_id ),
		) );
		$destination_topic_id = $this->factory->topic->create( array(
			'post_parent' => $destination_forum_id,
			'topic_meta'  => array( 'forum_id' => $destination_forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $source_topic_id,
			'reply_meta'  => array(
				'forum_id' => $source_forum_id,
				'topic_id' => $source_topic_id,
			),
		) );

		wp_update_post( array(
			'ID'          => $reply_id,
			'post_parent' => $destination_topic_id,
		) );
		bbp_update_reply_topic_id( $reply_id, $destination_topic_id );
		bbp_update_reply_forum_id( $reply_id, $destination_forum_id );
		bbp_split_topic_count( $reply_id, $source_topic_id, $destination_topic_id );

		$this->assertSame( 0, bbp_get_forum_reply_count( $source_forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $destination_forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $source_parent_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $destination_parent_id, true, true ) );
		$this->assertSame( 0, bbp_get_topic_reply_count( $source_topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_reply_count( $destination_topic_id, true ) );
	}

	/**
	 * @covers ::bbp_split_topic_count
	 * @ticket BBP3678
	 */
	public function test_bbp_split_topic_count_updates_converted_reply_counts_and_engagements() {
		$source_author_id = $this->factory->user->create();
		$reply_author_id  = $this->factory->user->create();
		$forum_id         = $this->factory->forum->create();
		$source_topic_id  = $this->factory->topic->create( array(
			'post_author' => $source_author_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$from_reply_id = $this->factory->reply->create( array(
			'post_author' => $reply_author_id,
			'post_parent' => $source_topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $source_topic_id,
			),
		) );

		wp_update_post( array(
			'ID'          => $from_reply_id,
			'post_parent' => $forum_id,
			'post_type'   => bbp_get_topic_post_type(),
		) );
		bbp_update_topic_topic_id( $from_reply_id );
		bbp_update_topic_forum_id( $from_reply_id, $forum_id );

		bbp_split_topic_count( $from_reply_id, $source_topic_id, $from_reply_id );

		$this->assertSame( 2, bbp_get_forum_topic_count( $forum_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $source_author_id, true ) );
		$this->assertSame( 1, bbp_get_user_topic_count( $reply_author_id, true ) );
		$this->assertSame( 0, bbp_get_user_reply_count( $reply_author_id, true ) );
		$this->assertSame( array( $source_author_id ), bbp_get_topic_engagements( $source_topic_id ) );
		$this->assertSame( array( $reply_author_id ), bbp_get_topic_engagements( $from_reply_id ) );
		$this->assertSame( 1, bbp_get_topic_voice_count( $source_topic_id, true ) );
		$this->assertSame( 1, bbp_get_topic_voice_count( $from_reply_id, true ) );
	}

	/**
	 * @covers ::bbp_get_topic_statuses
	 */
	public function test_bbp_get_topic_statuses() {
		$statuses = bbp_get_topic_statuses();
		$this->assertSame( array( 'Open', 'Closed', 'Spam', 'Trash', 'Pending' ), array_values( $statuses ) );
		$this->assertSame( array( bbp_get_public_status_id(), bbp_get_closed_status_id(), bbp_get_spam_status_id(), bbp_get_trash_status_id(), bbp_get_pending_status_id() ), array_keys( $statuses ) );
	}

	/**
	 * @covers ::bbp_get_topic_types
	 */
	public function test_bbp_get_topic_types() {
		$this->assertSame( array( 'unstick' => 'Normal', 'stick' => 'Sticky', 'super' => 'Super Sticky' ), bbp_get_topic_types() );
	}

	/**
	 * @covers ::bbp_get_stickies
	 */
	public function test_bbp_get_stickies() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$this->assertSame( array(), bbp_get_stickies( $forum_id ) );
		update_post_meta( $forum_id, '_bbp_sticky_topics', array( (string) $topic_id, (string) $topic_id ) );
		$this->assertSame( array( $topic_id ), bbp_get_stickies( $forum_id ) );
		update_post_meta( $forum_id, '_bbp_sticky_topics', array( (string) $topic_id, new stdClass() ) );
		$this->assertSame( array( $topic_id ), bbp_get_stickies( $forum_id ) );
	}

	/**
	 * @covers ::bbp_get_super_stickies
	 */
	public function test_bbp_get_super_stickies() {
		$topic_id = $this->factory->topic->create();
		update_option( '_bbp_super_sticky_topics', array( (string) $topic_id, (string) $topic_id ) );
		$this->assertSame( array( $topic_id ), bbp_get_super_stickies() );
		$this->assertSame( array( $topic_id ), bbp_get_stickies() );
		update_option( '_bbp_super_sticky_topics', array( (string) $topic_id, new stdClass() ) );
		$this->assertSame( array( $topic_id ), bbp_get_super_stickies() );
	}

	/**
	 * @covers ::bbp_toggle_topic_handler
	 */
	public function test_bbp_toggle_topic_handler() {
		$forum_id         = $this->factory->forum->create();
		$topic_id         = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$old_get          = $_GET;
		$old_request      = $_REQUEST;
		$old_user         = get_current_user_id();
		$old_errors       = bbpress()->errors;
		$redirect         = null;
		$seen             = array();
		$prevent_redirect = function ( $location ) use ( &$redirect ) {
			$redirect = $location;
			throw new RuntimeException( 'Topic toggle redirect.' );
		};
		$record_toggle = function ( $status, $data, $action ) use ( &$seen ) {
			$seen[] = array( $status, $data, $action );
		};

		$_GET               = array();
		$_REQUEST           = array();
		bbpress()->errors   = new WP_Error();
		add_filter( 'wp_redirect', $prevent_redirect );
		add_action( 'bbp_toggle_topic_handler', $record_toggle, 10, 3 );

		try {
			$this->assertNull( bbp_toggle_topic_handler( 'bbp_toggle_topic_close' ) );
			$_GET['topic_id'] = $topic_id;
			$this->assertNull( bbp_toggle_topic_handler( 'invalid-action' ) );
			$this->assertTrue( bbp_is_topic_open( $topic_id ) );

			$_GET['topic_id'] = 999999;
			bbp_toggle_topic_handler( 'bbp_toggle_topic_close' );
			$this->assertContains( 'bbp_toggle_topic_missing', bbpress()->errors->get_error_codes() );

			$_GET['topic_id'] = $topic_id;
			$this->set_current_user( 0 );
			bbp_toggle_topic_handler( 'bbp_toggle_topic_close' );
			$this->assertContains( 'bbp_toggle_topic_permission', bbpress()->errors->get_error_codes() );
			$this->assertTrue( bbp_is_topic_open( $topic_id ) );

			$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
			bbp_set_user_role( $admin_id, bbp_get_keymaster_role() );
			$this->set_current_user( $admin_id );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'close-' . bbp_get_topic_post_type() . '_' . $topic_id );
			bbpress()->errors = new WP_Error();
			try {
				bbp_toggle_topic_handler( 'bbp_toggle_topic_close' );
				$this->fail( 'Closing the topic should redirect.' );
			} catch ( RuntimeException $exception ) {
				if ( 'Topic toggle redirect.' !== $exception->getMessage() ) {
					throw $exception;
				}
			}
			$this->assertTrue( bbp_is_topic_closed( $topic_id ) );
			$this->assertSame( bbp_get_topic_permalink( $topic_id ), $redirect );
			$this->assertCount( 1, $seen );
			$this->assertSame( $topic_id, $seen[0][1]['ID'] );
			$this->assertSame( 'bbp_toggle_topic_close', $seen[0][2] );
		} finally {
			remove_action( 'bbp_toggle_topic_handler', $record_toggle, 10 );
			remove_filter( 'wp_redirect', $prevent_redirect );
			$_GET             = $old_get;
			$_REQUEST         = $old_request;
			bbpress()->errors = $old_errors;
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_toggle_topic
	 * @ticket 3706
	 */
	public function test_bbp_toggle_topic_handles_each_supported_action() {
		$forum_id       = $this->factory->forum->create();
		$topic_id       = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$participant_id = $this->factory->user->create();
		$keymaster_id    = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$old_user_id     = get_current_user_id();
		$old_get         = $_GET;
		$old_request     = $_REQUEST;
		$nonce_suffix    = bbp_get_topic_post_type() . '_' . $topic_id;

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		$this->set_current_user( $participant_id );
		$_GET     = array();
		$_REQUEST = array();

		try {
			$received = null;
			$filter   = static function( $retval, $parsed_args, $original_args ) use ( &$received ) {
				$received = compact( 'retval', 'parsed_args', 'original_args' );

				return $retval;
			};
			$unknown_args = array( 'id' => $topic_id, 'action' => 'unsupported' );

			add_filter( 'bbp_toggle_topic', $filter, 10, 3 );
			$this->assertSame( 0, bbp_toggle_topic( $unknown_args )['status'] );
			remove_filter( 'bbp_toggle_topic', $filter, 10 );
			$this->assertSame( $unknown_args, $received['original_args'] );
			$this->assertSame( $topic_id, $received['parsed_args']['id'] );

			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "close-{$nonce_suffix}" );
			$this->assertSame( $topic_id, bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_close' ) )['status'] );
			$this->assertTrue( bbp_is_topic_closed( $topic_id ) );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "close-{$nonce_suffix}" );
			$this->assertSame( $topic_id, bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_close' ) )['status'] );
			$this->assertTrue( bbp_is_topic_open( $topic_id ) );

			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "approve-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_approve' ) );
			$this->assertSame( $topic_id, $result['status'] );
			$this->assertTrue( $result['view_all'] );
			$this->assertStringContainsString( 'view=all', $result['redirect_to'] );
			$this->assertTrue( bbp_is_topic_pending( $topic_id ) );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "approve-{$nonce_suffix}" );
			$this->assertSame( $topic_id, bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_approve' ) )['status'] );
			$this->assertTrue( bbp_is_topic_public( $topic_id ) );

			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "spam-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_spam' ) );
			$this->assertSame( $topic_id, $result['status'] );
			$this->assertTrue( $result['view_all'] );
			$this->assertTrue( bbp_is_topic_spam( $topic_id ) );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "spam-{$nonce_suffix}" );
			$this->assertSame( $topic_id, bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_spam' ) )['status'] );
			$this->assertTrue( bbp_is_topic_public( $topic_id ) );

			$_GET['super']           = '1';
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "stick-{$nonce_suffix}" );
			$this->assertTrue( bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_stick' ) )['status'] );
			$this->assertTrue( bbp_is_topic_super_sticky( $topic_id ) );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "stick-{$nonce_suffix}" );
			$this->assertTrue( bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_stick' ) )['status'] );
			$this->assertFalse( bbp_is_topic_sticky( $topic_id ) );

			$this->set_current_user( $keymaster_id );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "trash-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_trash', 'sub_action' => 'trash' ) );
			$this->assertInstanceOf( 'WP_Post', $result['status'] );
			$this->assertTrue( $result['view_all'] );
			$this->assertSame( bbp_add_view_all( bbp_get_topic_permalink( $topic_id ), true ), $result['redirect_to'] );
			$this->assertSame( bbp_get_trash_status_id(), get_post_status( $topic_id ) );

			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "untrash-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_trash', 'sub_action' => 'untrash' ) );
			$this->assertInstanceOf( 'WP_Post', $result['status'] );
			$this->assertTrue( bbp_is_topic_public( $topic_id ) );

			$this->set_current_user( $participant_id );
			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "trash-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_trash', 'sub_action' => 'trash' ) );
			$this->assertInstanceOf( 'WP_Post', $result['status'] );
			$this->assertSame( bbp_add_view_all( bbp_get_forum_permalink( $forum_id ), true ), $result['redirect_to'] );

			$_REQUEST['_ajax_nonce'] = wp_create_nonce( "delete-{$nonce_suffix}" );
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_trash', 'sub_action' => 'delete' ) );
			$this->assertInstanceOf( 'WP_Post', $result['status'] );
			$this->assertSame( bbp_get_forum_permalink( $forum_id ), $result['redirect_to'] );
			$this->assertNull( get_post( $topic_id ) );
		} finally {
			remove_filter( 'bbp_toggle_topic', $filter, 10 );
			$this->set_current_user( $old_user_id );
			$_GET     = $old_get;
			$_REQUEST = $old_request;
		}
	}

	/**
	 * @covers ::bbp_toggle_topic
	 * @ticket 3794
	 */
	public function test_bbp_toggle_topic_keeps_forum_redirect_when_delete_fails() {
		$forum_id    = $this->factory->forum->create();
		$topic_id    = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$old_request = $_REQUEST;
		$stop_delete = function( $result, $post ) use ( $topic_id ) {
			return $topic_id === $post->ID ? false : $result;
		};

		wp_trash_post( $topic_id );
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( 'delete-' . bbp_get_topic_post_type() . '_' . $topic_id );
		add_filter( 'pre_delete_post', $stop_delete, 10, 2 );
		try {
			$result = bbp_toggle_topic( array( 'id' => $topic_id, 'action' => 'bbp_toggle_topic_trash', 'sub_action' => 'delete' ) );
			$this->assertFalse( $result['status'] );
			$this->assertSame( bbp_get_forum_permalink( $forum_id ), $result['redirect_to'] );
			$this->assertInstanceOf( 'WP_Post', get_post( $topic_id ) );
		} finally {
			remove_filter( 'pre_delete_post', $stop_delete, 10 );
			$_REQUEST = $old_request;
		}
	}

	/**
	 * @covers ::bbp_remove_topic_from_all_favorites
	 */
	public function test_bbp_remove_topic_from_all_favorites() {
		$topic_id = $this->factory->topic->create();
		$user_ids = $this->factory->user->create_many( 2 );
		foreach ( $user_ids as $user_id ) {
			bbp_add_user_favorite( $user_id, $topic_id );
		}
		$this->assertEqualSets( $user_ids, bbp_get_topic_favoriters( $topic_id ) );
		bbp_remove_topic_from_all_favorites( $topic_id );
		$this->assertEmpty( bbp_get_topic_favoriters( $topic_id ) );
	}

	/**
	 * @covers ::bbp_remove_topic_from_all_subscriptions
	 */
	public function test_bbp_remove_topic_from_all_subscriptions() {
		$topic_id = $this->factory->topic->create();
		$user_ids = $this->factory->user->create_many( 2 );
		foreach ( $user_ids as $user_id ) {
			bbp_add_user_topic_subscription( $user_id, $topic_id );
		}
		$this->assertEqualSets( $user_ids, bbp_get_topic_subscribers( $topic_id ) );
		bbp_remove_topic_from_all_subscriptions( $topic_id );
		$this->assertEmpty( bbp_get_topic_subscribers( $topic_id ) );
	}

	/**
	 * @covers ::bbp_update_topic_forum_id
	 */
	public function test_bbp_update_topic_forum_id() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$forum_id = bbp_get_topic_forum_id( $t );
		$this->assertSame( $f, $forum_id );

		$topic_parent = wp_get_post_parent_id( $t );
		$this->assertSame( $f, $topic_parent );

		$this->assertTrue( delete_post_meta_by_key( '_bbp_forum_id' ) );

		bbp_update_topic_forum_id( $t, $f );

		$forum_id = bbp_get_topic_forum_id( $t );
		$this->assertSame( $f, $forum_id );
	}

	/**
	 * @covers ::bbp_update_topic_topic_id
	 */
	public function test_bbp_update_topic_topic_id() {
		$topic_id = $this->factory->topic->create();
		delete_post_meta( $topic_id, '_bbp_topic_id' );
		$this->assertSame( $topic_id, bbp_update_topic_topic_id( $topic_id ) );
		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_update_topic_revision_log
	 */
	public function test_bbp_update_topic_revision_log() {
		$topic_id = $this->factory->topic->create();
		$user_id  = $this->factory->user->create();
		$args     = array( 'topic_id' => $topic_id, 'author_id' => $user_id, 'revision_id' => 17, 'reason' => 'Clarify wording' );

		$this->assertNotFalse( bbp_update_topic_revision_log( $args ) );
		$log = bbp_get_topic_raw_revision_log( $topic_id );
		$this->assertSame( $user_id, $log[17]['author'] );
		$this->assertSame( 'Clarify wording', $log[17]['reason'] );

		$args['revision_id'] = 18;
		$args['reason']      = array( 'invalid' );
		$this->assertNotFalse( bbp_update_topic_revision_log( $args ) );
		$log = bbp_get_topic_raw_revision_log( $topic_id );
		$this->assertSame( '', $log[18]['reason'] );
	}

	/**
	 * @covers ::bbp_delete_topic
	 */
	public function test_bbp_delete_topic() {
		$this->assert_topic_action( 'bbp_delete_topic', 'bbp_delete_topic' );
	}

	/**
	 * @covers ::bbp_delete_topic_replies
	 */
	public function test_bbp_delete_topic_replies() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$this->assertSame( 2, bbp_get_topic_reply_count( $t, true ) );

		bbp_delete_topic_replies( $t );

		$count = count( bbp_get_all_child_ids( $t, bbp_get_reply_post_type() ) );
		$this->assertSame( 0, ( $count ) );
		$this->assertSame( $t, bbp_get_forum_last_active_id( $f ) );
	}

	/**
	 * @covers ::bbp_delete_topic_replies
	 */
	public function test_direct_topic_delete_action_still_refreshes_after_each_reply() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->reply->create_many( 2, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );

		$query_count = 0;
		$count_query = function( $query ) use ( &$query_count ) {
			if ( false !== strpos( $query, 'AS reply_id' ) && false !== strpos( $query, 'AS topic_id' ) ) {
				++$query_count;
			}
			return $query;
		};
		add_filter( 'query', $count_query );
		try {
			bbp_delete_topic( $topic_id );
		} finally {
			remove_filter( 'query', $count_query );
		}

		$this->assertSame( 4, $query_count );
		$this->assertNotNull( get_post( $topic_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_active_id( $forum_id ) );
	}

	/**
	 * @covers ::bbp_delete_topic_replies
	 * @covers ::bbp_suspend_reply_walker
	 * @covers ::bbp_update_reply_walker
	 */
	public function test_deleting_topic_refreshes_forum_once_after_replies() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_ids = $this->factory->reply->create_many( 3, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		$remaining_topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$remaining_reply_id = $this->factory->reply->create( array(
			'post_parent' => $remaining_topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $remaining_topic_id ),
		) );

		$query_count = 0;
		$deleted     = array();
		$count_query = function( $query ) use ( &$query_count ) {
			if ( false !== strpos( $query, 'AS reply_id' ) && false !== strpos( $query, 'AS topic_id' ) ) {
				++$query_count;
			}
			return $query;
		};
		$record_reply = function( $reply_id ) use ( &$deleted ) {
			$deleted[] = $reply_id;
		};
		add_filter( 'query', $count_query );
		add_action( 'bbp_deleted_reply', $record_reply );

		try {
			wp_delete_post( $topic_id, true );
		} finally {
			remove_filter( 'query', $count_query );
			remove_action( 'bbp_deleted_reply', $record_reply );
		}

		$this->assertEqualSets( $reply_ids, $deleted );
		$this->assertSame( 4, $query_count );
		$this->assertSame( $remaining_reply_id, bbp_get_forum_last_active_id( $forum_id ) );
		$this->assertNull( get_post( $topic_id ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );
	}

	/**
	 * @covers ::bbp_delete_topic_replies
	 * @covers ::bbp_suspend_reply_walker
	 */
	public function test_interrupted_topic_deletion_restores_reply_counts_and_activity() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_ids = $this->factory->reply->create_many( 3, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		rsort( $reply_ids );

		$seen      = 0;
		$interrupt = function() use ( &$seen ) {
			if ( 2 === ++$seen ) {
				throw new RuntimeException( 'Interrupted reply deletion.' );
			}
		};
		add_action( 'bbp_delete_reply', $interrupt, 1 );
		try {
			wp_delete_post( $topic_id, true );
			$this->fail( 'The topic deletion should have stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Interrupted reply deletion.', $exception->getMessage() );
		} finally {
			remove_action( 'bbp_delete_reply', $interrupt, 1 );
		}

		$this->assertNotNull( get_post( $topic_id ) );
		$this->assertNull( get_post( $reply_ids[0] ) );
		$this->assertSame( 2, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 2, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertSame( $reply_ids[1], bbp_get_topic_last_reply_id( $topic_id ) );
		$this->assertSame( $reply_ids[1], bbp_get_forum_last_active_id( $forum_id ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );

		wp_delete_post( $topic_id, true );
		$this->assertNull( get_post( $topic_id ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_delete_topic_replies
	 * @covers ::bbp_suspend_reply_walker
	 */
	public function test_failed_topic_row_delete_keeps_forum_activity_current() {
		global $wpdb;

		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->reply->create_many( 2, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );

		$delete_query = 'DELETE FROM `' . $wpdb->posts . '` WHERE `ID` = ' . $topic_id;
		$block_delete = function( $query ) use ( $delete_query ) {
			return ( $delete_query === $query ) ? 'SELECT 1 WHERE 0' : $query;
		};
		add_filter( 'query', $block_delete );
		try {
			$this->assertFalse( wp_delete_post( $topic_id, true ) );
		} finally {
			remove_filter( 'query', $block_delete );
		}

		$this->assertNotNull( get_post( $topic_id ) );
		$this->assertSame( $topic_id, bbp_get_forum_last_active_id( $forum_id ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );

		wp_delete_post( $topic_id, true );
		$this->assertNull( get_post( $topic_id ) );
	}

	/**
	 * @covers ::bbp_trash_topic
	 */
	public function test_bbp_trash_topic() {
		$this->assert_topic_action( 'bbp_trash_topic', 'bbp_trash_topic' );
	}

	/**
	 * @covers ::bbp_trash_topic_replies
	 */
	public function test_bbp_trash_topic_replies() {
		$topic_id = $this->factory->topic->create();
		$public   = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$trashed  = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		wp_trash_post( $trashed );

		bbp_trash_topic_replies( $topic_id );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $public ) );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $trashed ) );
		$this->assertSame( array( $public ), get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
	}

	/**
	 * @covers ::bbp_trash_topic_replies
	 * @covers ::bbp_untrash_topic_replies
	 * @covers ::bbp_suspend_reply_walker
	 */
	public function test_topic_trash_and_restore_defer_reply_walker_without_skipping_hooks() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_ids = $this->factory->reply->create_many( 4, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		wp_trash_post( $reply_ids[0] );

		$activity_queries = 0;
		$trashed          = array();
		$restored         = array();
		$count_query      = function( $query ) use ( &$activity_queries ) {
			if ( false !== strpos( $query, 'AS reply_id' ) && false !== strpos( $query, 'AS topic_id' ) ) {
				++$activity_queries;
			}
			return $query;
		};
		$record_trashed  = function( $reply_id ) use ( &$trashed ) {
			$trashed[] = $reply_id;
		};
		$record_restored = function( $reply_id ) use ( &$restored ) {
			$restored[] = $reply_id;
		};
		add_filter( 'query', $count_query );
		add_action( 'bbp_trashed_reply', $record_trashed );
		add_action( 'bbp_untrashed_reply', $record_restored );
		try {
			wp_trash_post( $topic_id );
			$trash_queries    = $activity_queries;
			$activity_queries = 0;
			wp_untrash_post( $topic_id );
			$restore_queries = $activity_queries;
		} finally {
			remove_filter( 'query', $count_query );
			remove_action( 'bbp_trashed_reply', $record_trashed );
			remove_action( 'bbp_untrashed_reply', $record_restored );
		}

		$expected = array_slice( $reply_ids, 1 );
		$this->assertEqualSets( $expected, $trashed );
		$this->assertEqualSets( $expected, $restored );
		$this->assertLessThan( 8, $trash_queries );
		$this->assertLessThan( 8, $restore_queries );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_ids[0] ) );
		$this->assertSame( 3, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertSame( 3, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );
	}

	/**
	 * @covers ::bbp_trash_topic_replies
	 * @covers ::bbp_untrash_topic_replies
	 */
	public function test_interrupted_topic_trash_and_restore_can_retry() {
		$topic_id  = $this->factory->topic->create();
		$reply_ids = $this->factory->reply->create_many( 3, array( 'post_parent' => $topic_id ) );
		$trashed   = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		wp_trash_post( $trashed );

		$calls     = 0;
		$interrupt = function() use ( &$calls ) {
			if ( 2 === ++$calls ) {
				throw new RuntimeException( 'Interrupted child transition.' );
			}
		};
		add_action( 'bbp_trash_reply', $interrupt, 1 );
		try {
			wp_trash_post( $topic_id );
			$this->fail( 'Topic trash should have stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Interrupted child transition.', $exception->getMessage() );
		} finally {
			remove_action( 'bbp_trash_reply', $interrupt, 1 );
		}

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		$this->assertEqualSets( $reply_ids, get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
		wp_trash_post( $topic_id );

		$calls = 0;
		add_action( 'bbp_untrash_reply', $interrupt, 1 );
		try {
			wp_untrash_post( $topic_id );
			$this->fail( 'Topic restore should have stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Interrupted child transition.', $exception->getMessage() );
		} finally {
			remove_action( 'bbp_untrash_reply', $interrupt, 1 );
		}

		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $topic_id ) );
		$this->assertEqualSets( $reply_ids, get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
		wp_untrash_post( $topic_id );
		foreach ( $reply_ids as $reply_id ) {
			$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
		}
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $trashed ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );

		wp_trash_post( $topic_id );
		$block = function( $check, $post ) use ( $reply_ids ) {
			return ( $reply_ids[1] === $post->ID ) ? false : $check;
		};
		add_filter( 'pre_untrash_post', $block, 10, 2 );
		try {
			wp_untrash_post( $topic_id );
		} finally {
			remove_filter( 'pre_untrash_post', $block, 10 );
		}
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_ids[1] ) );
		$this->assertEqualSets( $reply_ids, get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
		bbp_untrash_topic_replies( $topic_id );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_ids[1] ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
	}

	/**
	 * @covers ::bbp_spam_topic_replies
	 */
	public function test_bbp_spam_topic_replies_in_hidden_forum() {
		$forum_id = $this->factory->forum->create(
			array( 'post_status' => bbp_get_hidden_status_id() )
		);
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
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

		$this->set_current_user( 0 );
		bbp_spam_topic( $topic_id );

		$this->assertSame( bbp_get_spam_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_id ) );
		$this->assertSame( array( $reply_id ), get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
	}

	/**
	 * @covers ::bbp_spam_topic_replies
	 * @covers ::bbp_unspam_topic_replies
	 */
	public function test_topic_spam_and_unspam_defer_reply_walker() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_ids = $this->factory->reply->create_many( 4, array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		$pre_trashed = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		wp_trash_post( $pre_trashed );
		$trashed_before   = did_action( 'bbp_trashed_reply' );
		$untrashed_before = did_action( 'bbp_untrashed_reply' );

		$activity_queries = 0;
		$count_query = function( $query ) use ( &$activity_queries ) {
			if ( false !== strpos( $query, 'AS reply_id' ) && false !== strpos( $query, 'AS topic_id' ) ) {
				++$activity_queries;
			}
			return $query;
		};
		add_filter( 'query', $count_query );
		try {
			bbp_spam_topic( $topic_id );
			$spam_queries     = $activity_queries;
			$activity_queries = 0;
			bbp_unspam_topic( $topic_id );
			$unspam_queries = $activity_queries;
		} finally {
			remove_filter( 'query', $count_query );
		}

		$this->assertLessThan( 8, $spam_queries );
		$this->assertLessThan( 8, $unspam_queries );
		$this->assertSame( 4, did_action( 'bbp_trashed_reply' ) - $trashed_before );
		$this->assertSame( 4, did_action( 'bbp_untrashed_reply' ) - $untrashed_before );
		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		foreach ( $reply_ids as $reply_id ) {
			$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
		}
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $pre_trashed ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );
	}

	/**
	 * @covers ::bbp_spam_topic_replies
	 * @covers ::bbp_unspam_topic_replies
	 */
	public function test_interrupted_topic_spam_and_unspam_can_retry() {
		$topic_id  = $this->factory->topic->create();
		$reply_ids = $this->factory->reply->create_many( 3, array( 'post_parent' => $topic_id ) );
		$calls     = 0;
		$interrupt = function() use ( &$calls ) {
			if ( 2 === ++$calls ) {
				throw new RuntimeException( 'Interrupted topic spam.' );
			}
		};
		add_action( 'bbp_trash_reply', $interrupt, 1 );
		try {
			bbp_spam_topic( $topic_id );
			$this->fail( 'Topic spam should have stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Interrupted topic spam.', $exception->getMessage() );
		} finally {
			remove_action( 'bbp_trash_reply', $interrupt, 1 );
		}

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		$this->assertEqualSets( $reply_ids, get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );
		bbp_spam_topic( $topic_id );

		$block = function( $check, $post ) use ( $reply_ids ) {
			return ( $reply_ids[1] === $post->ID ) ? false : $check;
		};
		add_filter( 'pre_untrash_post', $block, 10, 2 );
		try {
			bbp_unspam_topic( $topic_id );
		} finally {
			remove_filter( 'pre_untrash_post', $block, 10 );
		}

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_ids[1] ) );
		$this->assertEqualSets( $reply_ids, get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
		$this->assertFalse( bbp_suspend_reply_walker( $topic_id ) );
		bbp_unspam_topic_replies( $topic_id );
		foreach ( $reply_ids as $reply_id ) {
			$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
		}
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
	}

	/**
	 * @covers ::bbp_untrash_topic
	 */
	public function test_bbp_untrash_topic() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		wp_trash_post( $t );

		wp_untrash_post( $t );

		$this->assertTrue( 'publish' === get_post_status( $t ) );
	}

	/**
	 * @covers ::bbp_untrash_topic_replies
	 */
	public function test_bbp_untrash_topic_replies() {
		$f = $this->factory->forum->create();
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );
		$r = $this->factory->reply->create_many( 2, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		wp_trash_post( $t );

		wp_untrash_post( $t );

		$expected = [];
		$expected[] = get_post_status( $r[0] );
		$expected[] = get_post_status( $r[1] );

		$this->assertSame( [ 'publish', 'publish' ], $expected );
	}

	/**
	 * @covers ::bbp_untrash_topic_replies
	 */
	public function test_bbp_untrash_topic_replies_skips_malformed_saved_ids() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		wp_trash_post( $reply_id );
		update_post_meta( $topic_id, '_bbp_pre_trashed_replies', array( array( 'invalid' ), $reply_id ) );
		bbp_untrash_topic_replies( $topic_id );

		$this->assertSame( bbp_get_public_status_id(), get_post_status( $reply_id ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
	}

	/**
	 * @covers ::bbp_deleted_topic
	 */
	public function test_bbp_deleted_topic() {
		$this->assert_topic_action( 'bbp_deleted_topic', 'bbp_deleted_topic' );
	}

	/**
	 * @covers ::bbp_trashed_topic
	 */
	public function test_bbp_trashed_topic() {
		$this->assert_topic_action( 'bbp_trashed_topic', 'bbp_trashed_topic' );
	}

	/**
	 * @covers ::bbp_untrashed_topic
	 */
	public function test_bbp_untrashed_topic() {
		$this->assert_topic_action( 'bbp_untrashed_topic', 'bbp_untrashed_topic' );
	}

	/**
	 * @covers ::bbp_get_topics_per_page
	 */
	public function test_bbp_get_topics_per_page() {
		update_option( '_bbp_topics_per_page', 0 );
		$this->assertSame( 12, bbp_get_topics_per_page( 12 ) );
		update_option( '_bbp_topics_per_page', '22' );
		$this->assertSame( 22, bbp_get_topics_per_page() );
	}

	/**
	 * @covers ::bbp_get_topics_per_rss_page
	 */
	public function test_bbp_get_topics_per_rss_page() {
		update_option( '_bbp_topics_per_rss_page', 0 );
		$this->assertSame( 18, bbp_get_topics_per_rss_page( 18 ) );
		update_option( '_bbp_topics_per_rss_page', '30' );
		$this->assertSame( 30, bbp_get_topics_per_rss_page() );
	}

	/**
	 * @covers ::bbp_topic_content_autoembed
	 */
	public function test_bbp_topic_content_autoembed() {
		global $wp_embed;

		$callback = array( $wp_embed, 'autoembed' );
		$priority = has_filter( 'bbp_get_topic_content', $callback );
		remove_filter( 'bbp_get_topic_content', $callback, $priority );
		add_filter( 'bbp_use_autoembed', '__return_false' );

		try {
			bbp_topic_content_autoembed();
			$this->assertFalse( has_filter( 'bbp_get_topic_content', $callback ) );
			remove_filter( 'bbp_use_autoembed', '__return_false' );
			add_filter( 'bbp_use_autoembed', '__return_true' );
			bbp_topic_content_autoembed();
			$this->assertSame( 2, has_filter( 'bbp_get_topic_content', $callback ) );
		} finally {
			remove_filter( 'bbp_use_autoembed', '__return_false' );
			remove_filter( 'bbp_use_autoembed', '__return_true' );
			remove_filter( 'bbp_get_topic_content', $callback, 2 );
			if ( false !== $priority ) {
				add_filter( 'bbp_get_topic_content', $callback, $priority );
			}
		}
	}

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 */
	public function test_bbp_display_topics_feed_rss2() {
		require_once dirname( __DIR__, 3 ) . '/includes/feed-rss2-test.php';

		$feed  = new DOMDocument();
		$xml   = bbp_test_run_feed_rss2( 'topics' );
		$valid = $feed->loadXML( $xml );
		$this->assertTrue( $valid, $xml );

		$items = $feed->getElementsByTagName( 'item' );
		$this->assertSame( 2, $items->length );
		$by_title = array();
		foreach ( $items as $item ) {
			$title = $item->getElementsByTagName( 'title' )->item( 0 )->textContent;
			$by_title[ $title ] = $item;
		}
		$this->assertArrayHasKey( 'Feed Test Topic', $by_title );
		$this->assertArrayHasKey( 'Protected Feed Topic', $by_title );
		$this->assertStringContainsString( 'Feed test topic content', $by_title['Feed Test Topic']->textContent );
		$this->assertSame( 0, $by_title['Protected Feed Topic']->getElementsByTagName( 'description' )->length );
		$this->assertStringNotContainsString( 'Protected topic secret content', $xml );
	}

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 */
	public function test_topics_feed_uses_utf8_for_malformed_charset() {
		require_once dirname( __DIR__, 3 ) . '/includes/feed-rss2-test.php';

		$xml = bbp_test_run_feed_rss2( 'topics', true );
		$this->assertStringStartsWith( '<?xml version="1.0" encoding="UTF-8"?>', $xml );
	}

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 */
	public function test_topics_feed_ignores_malformed_titles() {
		require_once dirname( __DIR__, 3 ) . '/includes/feed-rss2-test.php';

		$xml   = bbp_test_run_feed_rss2( 'topics', false, false, true );
		$feed  = new DOMDocument();
		$valid = $feed->loadXML( $xml );
		$this->assertTrue( $valid, $xml );

		foreach ( $feed->getElementsByTagName( 'title' ) as $title ) {
			$this->assertSame( '', $title->textContent );
		}
	}

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 * @ticket 3794
	 */
	public function test_topics_feed_ignores_malformed_last_active_time() {
		require_once dirname( __DIR__, 3 ) . '/includes/feed-rss2-test.php';

		$xml   = bbp_test_run_feed_rss2( 'topics', false, true );
		$feed  = new DOMDocument();
		$valid = $feed->loadXML( $xml );
		$this->assertTrue( $valid, $xml );

		$items = $feed->getElementsByTagName( 'item' );
		foreach ( $items as $item ) {
			$title = $item->getElementsByTagName( 'title' )->item( 0 )->textContent;
			if ( 'Feed Test Topic' === $title ) {
				$this->assertSame( '', $item->getElementsByTagName( 'pubDate' )->item( 0 )->textContent );
				return;
			}
		}

		$this->fail( 'Feed Test Topic was not found.' );
	}

	/**
	 * @covers ::bbp_check_topic_edit
	 */
	public function test_bbp_check_topic_edit() {
		$topic_id         = $this->factory->topic->create();
		$old_user         = get_current_user_id();
		$old_topic_id     = bbpress()->current_topic_id;
		$redirect         = null;
		$prevent_redirect = function ( $location ) use ( &$redirect ) {
			$redirect = $location;
			throw new RuntimeException( 'Topic edit redirect.' );
		};

		bbpress()->current_topic_id = $topic_id;
		add_filter( 'wp_redirect', $prevent_redirect );

		try {
			$this->set_current_user( 0 );
			$this->assertNull( bbp_check_topic_edit() );
			$this->assertNull( $redirect );

			add_filter( 'bbp_is_topic_edit', '__return_true' );
			try {
				bbp_check_topic_edit();
				$this->fail( 'Anonymous topic editing should redirect.' );
			} catch ( RuntimeException $exception ) {
				if ( 'Topic edit redirect.' !== $exception->getMessage() ) {
					throw $exception;
				}
			}
			$this->assertSame( bbp_get_topic_permalink( $topic_id ), $redirect );

			$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
			bbp_set_user_role( $admin_id, bbp_get_keymaster_role() );
			$this->set_current_user( $admin_id );
			$redirect = null;
			$this->assertNull( bbp_check_topic_edit() );
			$this->assertNull( $redirect );
		} finally {
			remove_filter( 'bbp_is_topic_edit', '__return_true' );
			remove_filter( 'wp_redirect', $prevent_redirect );
			bbpress()->current_topic_id = $old_topic_id;
			$this->set_current_user( $old_user );
		}
	}
}
