<?php

/**
 * Tests for the user component functions.
 *
 * @group users
 * @group functions
 */
 class BBP_Tests_Users_Functions extends BBP_UnitTestCase {

	public function tearDown(): void {
		unset( $_POST['log'], $_POST['pwd'] );
		delete_option( '_bbp_converter_platform' );

		parent::tearDown();
	}

	/**
	 * @covers ::bbp_get_user_topics_started
	 * @covers ::bbp_get_user_replies_created
	 */
	public function test_user_loop_queries_use_the_displayed_author_or_the_loop_user() {
		$bbp           = bbpress();
		$old_displayed = $bbp->displayed_user;
		$old_users     = $bbp->user_query;
		$old_topics    = $bbp->topic_query;
		$old_replies   = $bbp->reply_query;
		$loop_id       = $this->factory->user->create();
		$other_id      = $this->factory->user->create();

		try {
			$bbp->displayed_user = new WP_User();
			$topics              = array();
			$replies             = array();

			foreach ( array( $loop_id, $other_id ) as $author ) {
				$topics[ $author ]  = $this->factory->topic->create( array( 'post_author' => $author ) );
				$replies[ $author ] = $this->factory->reply->create( array(
					'post_author' => $author,
					'post_parent' => $topics[ $author ],
					'reply_meta'  => array( 'topic_id' => $topics[ $author ] ),
				) );
			}

			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			// An implicit author must not become an unrestricted author query.
			$this->assertTrue( bbp_get_user_topics_started() );
			$this->assertSame( array( $topics[ $loop_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
			$this->assertTrue( bbp_get_user_replies_created() );
			$this->assertSame( array( $replies[ $loop_id ] ), wp_list_pluck( $bbp->reply_query->posts, 'ID' ) );

			// Profile queries follow the displayed user, even inside another user loop.
			$bbp->displayed_user = get_userdata( $other_id );
			$this->assertTrue( bbp_get_user_topics_started() );
			$this->assertSame( array( $topics[ $other_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
			$this->assertTrue( bbp_get_user_replies_created() );
			$this->assertSame( array( $replies[ $other_id ] ), wp_list_pluck( $bbp->reply_query->posts, 'ID' ) );

			// An explicit author still takes precedence over the displayed user.
			$this->assertTrue( bbp_get_user_topics_started( $loop_id ) );
			$this->assertSame( array( $topics[ $loop_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
			$this->assertTrue( bbp_get_user_replies_created( array( 'author' => $loop_id ) ) );
			$this->assertSame( array( $replies[ $loop_id ] ), wp_list_pluck( $bbp->reply_query->posts, 'ID' ) );
		} finally {
			$bbp->displayed_user = $old_displayed;
			$bbp->user_query     = $old_users;
			$bbp->topic_query    = $old_topics;
			$bbp->reply_query    = $old_replies;
		}
	}

	/**
	 * @dataProvider user_loop_engagement_strategies
	 * @covers ::bbp_get_user_favorites
	 * @covers ::bbp_get_user_engagements
	 * @covers ::bbp_get_user_topic_subscriptions
	 * @covers ::bbp_get_user_forum_subscriptions
	 */
	public function test_user_loop_queries_for_relationships( $strategy ) {
		$bbp           = bbpress();
		$old_displayed = $bbp->displayed_user;
		$old_users     = $bbp->user_query;
		$old_topics    = $bbp->topic_query;
		$old_forums    = $bbp->forum_query;
		$old_strategy  = $bbp->engagements;
		$old_viewer    = get_current_user_id();
		$viewer_id     = $this->factory->user->create();
		$loop_id       = $this->factory->user->create();

		try {
			$bbp->displayed_user = new WP_User();
			$bbp->engagements    = new $strategy();
			$profile_id          = $this->factory->user->create();
			$forums              = array();
			$topics              = array();

			foreach ( array( $loop_id, $profile_id, $viewer_id ) as $user_id ) {
				$forums[ $user_id ] = $this->factory->forum->create();
				$topics[ $user_id ] = $this->factory->topic->create( array( 'post_parent' => $forums[ $user_id ] ) );

				bbp_add_user_favorite( $user_id, $topics[ $user_id ] );
				bbp_add_user_engagement( $user_id, $topics[ $user_id ] );
				bbp_add_user_topic_subscription( $user_id, $topics[ $user_id ] );
				bbp_add_user_forum_subscription( $user_id, $forums[ $user_id ] );
			}

			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			foreach ( array( $loop_id, $profile_id ) as $user_id ) {
				if ( $user_id === $profile_id ) {
					$bbp->displayed_user = get_userdata( $profile_id );
				}

				$this->assertTrue( bbp_get_user_favorites() );
				$this->assertSame( array( $topics[ $user_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
				$this->assertTrue( bbp_get_user_engagements() );
				$this->assertSame( array( $topics[ $user_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
				$this->assertTrue( bbp_get_user_topic_subscriptions() );
				$this->assertSame( array( $topics[ $user_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
				$this->assertTrue( bbp_get_user_forum_subscriptions() );
				$this->assertSame( array( $forums[ $user_id ] ), wp_list_pluck( $bbp->forum_query->posts, 'ID' ) );
			}

			// Clearing the profile ID must not load the signed-in user's relationships.
			$this->set_current_user( $viewer_id );
			add_filter( 'bbp_get_displayed_user_id', '__return_zero' );
			$this->assertEmpty( bbp_get_user_favorites() );
			$this->assertEmpty( bbp_get_user_engagements() );
			$this->assertEmpty( bbp_get_user_topic_subscriptions() );
			$this->assertEmpty( bbp_get_user_forum_subscriptions() );

			// An explicit user ID still takes precedence.
			$this->assertTrue( bbp_get_user_favorites( $loop_id ) );
			$this->assertSame( array( $topics[ $loop_id ] ), wp_list_pluck( $bbp->topic_query->posts, 'ID' ) );
		} finally {
			remove_filter( 'bbp_get_displayed_user_id', '__return_zero' );
			$this->set_current_user( $old_viewer );
			$bbp->displayed_user = $old_displayed;
			$bbp->user_query     = $old_users;
			$bbp->topic_query    = $old_topics;
			$bbp->forum_query    = $old_forums;
			$bbp->engagements    = $old_strategy;
		}
	}

	public static function user_loop_engagement_strategies() {
		return array(
			'meta' => array( 'BBP_User_Engagements_Meta' ),
			'term' => array( 'BBP_User_Engagements_Term' ),
			'user' => array( 'BBP_User_Engagements_User' ),
		);
	}

	/**
	 * @dataProvider user_loop_pagination_sections
	 * @covers ::bbp_get_topics_pagination_base
	 * @covers ::bbp_get_replies_pagination_base
	 * @covers ::bbp_get_search_pagination_base
	 */
	public function test_user_loop_queries_keep_pagination_on_the_displayed_profile( $section, $pagination ) {
		$bbp           = bbpress();
		$old_displayed = $bbp->displayed_user;
		$old_users     = $bbp->user_query;
		$loop_id       = $this->factory->user->create();

		$this->set_permalink_structure( '/%postname%/' );
		add_filter( $section, '__return_true' );

		try {
			$bbp->displayed_user = $this->factory->user->create_and_get();
			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			$this->assertStringStartsWith( trailingslashit( bbp_get_user_profile_url( $bbp->displayed_user->ID ) ), $pagination() );
		} finally {
			remove_filter( $section, '__return_true' );
			$this->set_permalink_structure();
			$bbp->displayed_user = $old_displayed;
			$bbp->user_query     = $old_users;
		}
	}

	public static function user_loop_pagination_sections() {
		return array(
			'topics'          => array( 'bbp_is_single_user_topics', 'bbp_get_topics_pagination_base' ),
			'replies'         => array( 'bbp_is_single_user_replies', 'bbp_get_replies_pagination_base' ),
			'engagements'     => array( 'bbp_is_single_user_engagements', 'bbp_get_topics_pagination_base' ),
			'favorites'       => array( 'bbp_is_favorites', 'bbp_get_topics_pagination_base' ),
			'subscriptions'   => array( 'bbp_is_subscriptions', 'bbp_get_topics_pagination_base' ),
			'profile posts'   => array( 'bbp_is_single_user', 'bbp_get_topics_pagination_base' ),
			'profile replies' => array( 'bbp_is_single_user', 'bbp_get_replies_pagination_base' ),
			'mentions'        => array( 'bbp_is_single_user_mentions', 'bbp_get_search_pagination_base' ),
		);
	}

	/**
	 * @covers ::bbp_redirect_login
	 */
	public function test_bbp_redirect_login() {
		$this->assertSame( home_url(), bbp_redirect_login() );
		$this->assertSame( home_url(), bbp_redirect_login( admin_url() ) );
		$this->assertSame( 'https://example.org/target', bbp_redirect_login( home_url(), 'https://example.org/target' ) );
		$this->assertSame( 'https://example.org/manual', bbp_redirect_login( 'https://example.org/manual' ) );
	}

	/**
	 * @covers ::bbp_is_anonymous
	 */
	public function test_bbp_is_anonymous() {
		$old_user = get_current_user_id();
		add_filter( 'bbp_allow_anonymous', '__return_true' );

		try {
			$this->set_current_user( 0 );
			$this->assertTrue( bbp_is_anonymous() );
			$this->set_current_user( $this->factory->user->create() );
			$this->assertFalse( bbp_is_anonymous() );
			$this->set_current_user( 0 );
			remove_filter( 'bbp_allow_anonymous', '__return_true' );
			$this->assertFalse( bbp_is_anonymous() );
		} finally {
			remove_filter( 'bbp_allow_anonymous', '__return_true' );
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_current_anonymous_user_data
	 */
	public function test_bbp_current_anonymous_user_data() {
		$name = 'comment_author_' . COOKIEHASH;
		$old  = isset( $_COOKIE[ $name ] ) ? $_COOKIE[ $name ] : null;

		try {
			$_COOKIE[ $name ] = 'A & B';
			$this->expectOutputString( 'A &amp; B' );
			bbp_current_anonymous_user_data( 'name' );
		} finally {
			if ( null === $old ) {
				unset( $_COOKIE[ $name ] );
			} else {
				$_COOKIE[ $name ] = $old;
			}
		}
	}

	/**
	 * @covers ::bbp_current_anonymous_user_data
	 */
	public function test_bbp_current_anonymous_user_data_does_not_echo_array() {
		$this->expectOutputString( '' );
		bbp_current_anonymous_user_data();
	}

	/**
	 * @covers ::bbp_get_current_anonymous_user_data
	 */
	public function test_bbp_get_current_anonymous_user_data() {
		$name = 'comment_author_' . COOKIEHASH;
		$old  = isset( $_COOKIE[ $name ] ) ? $_COOKIE[ $name ] : null;

		try {
			$_COOKIE[ $name ] = 'Guest';
			$this->assertSame( 'Guest', bbp_get_current_anonymous_user_data( 'name' ) );
			$this->assertSame( 'Guest', bbp_get_current_anonymous_user_data( 'comment_author' ) );
			$this->assertSame( 'Guest', bbp_get_current_anonymous_user_data()['comment_author'] );
			$this->assertIsArray( bbp_get_current_anonymous_user_data( 'unknown' ) );
		} finally {
			if ( null === $old ) {
				unset( $_COOKIE[ $name ] );
			} else {
				$_COOKIE[ $name ] = $old;
			}
		}
	}

	/**
	 * @covers ::bbp_set_current_anonymous_user_data
	 */
	public function test_bbp_set_current_anonymous_user_data_rejects_invalid_input() {
		$called   = 0;
		$lifetime = function ( $value ) use ( &$called ) {
			++$called;
			return 60;
		};

		add_filter( 'comment_cookie_lifetime', $lifetime );

		try {
			$this->assertNull( bbp_set_current_anonymous_user_data() );
			$this->assertNull( bbp_set_current_anonymous_user_data( 'not an array' ) );
			$this->assertSame( 0, $called );
		} finally {
			remove_filter( 'comment_cookie_lifetime', $lifetime );
		}
	}

	/**
	 * @covers ::bbp_set_current_anonymous_user_data
	 */
	public function test_bbp_set_current_anonymous_user_data() {
		$listener = stream_socket_server( 'tcp://127.0.0.1:0', $error_number, $error_string );
		$this->assertIsResource( $listener, $error_string );
		$address = stream_socket_get_name( $listener, false );
		$port    = (int) substr( strrchr( $address, ':' ), 1 );
		fclose( $listener );

		$runner  = dirname( __DIR__, 3 ) . '/includes/anonymous-cookie-runner.php';
		$command = array( PHP_BINARY, '-d', 'output_buffering=1048576', '-S', '127.0.0.1:' . $port, $runner );
		$pipes   = array();
		$env     = array_merge( getenv(), array( 'BBP_TEST_MULTISITE' => is_multisite() ? '1' : '0' ) );
		$server  = proc_open( $command, array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		), $pipes, dirname( __DIR__, 4 ), $env );
		$this->assertIsResource( $server );
		fclose( $pipes[0] );

		try {
			$ready = false;
			for ( $attempt = 0; $attempt < 100; ++$attempt ) {
				$socket = @fsockopen( '127.0.0.1', $port, $error_number, $error_string, 0.1 );
				if ( is_resource( $socket ) ) {
					fclose( $socket );
					$ready = true;
					break;
				}
				usleep( 50000 );
			}
			$this->assertTrue( $ready, 'The cookie test server did not start.' );

			$response = wp_remote_get( 'http://127.0.0.1:' . $port . '/', array( 'timeout' => 15 ) );
			$this->assertFalse( is_wp_error( $response ), is_wp_error( $response ) ? $response->get_error_message() : '' );
			$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );

			$cookies = array();
			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				$cookies[ $cookie->name ] = $cookie->value;
			}
			$this->assertSame( 'Guest User', $cookies[ 'comment_author_' . COOKIEHASH ] );
			$this->assertSame( 'guest@example.org', $cookies[ 'comment_author_email_' . COOKIEHASH ] );
			$this->assertSame( 'https://example.org/', $cookies[ 'comment_author_url_' . COOKIEHASH ] );

			$response = wp_remote_get( 'http://127.0.0.1:' . $port . '/?malformed=1', array( 'timeout' => 15 ) );
			$this->assertFalse( is_wp_error( $response ), is_wp_error( $response ) ? $response->get_error_message() : '' );
			$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );

			$cookies = array();
			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				$cookies[ $cookie->name ] = $cookie->value;
			}

			// PHP sends empty cookie values as deletions.
			$this->assertSame( 'deleted', $cookies[ 'comment_author_' . COOKIEHASH ] );
			$this->assertSame( 'deleted', $cookies[ 'comment_author_email_' . COOKIEHASH ] );
			$this->assertSame( 'deleted', $cookies[ 'comment_author_url_' . COOKIEHASH ] );
		} finally {
			proc_terminate( $server );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			proc_close( $server );
		}
	}

	/**
	 * @covers ::bbp_current_author_ip
	 */
	public function test_bbp_current_author_ip() {
		$old_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;

		try {
			unset( $_SERVER['REMOTE_ADDR'] );
			$this->assertSame( '127.0.0.1', bbp_current_author_ip() );
			$_SERVER['REMOTE_ADDR'] = '2001:db8::1<script>';
			$this->assertSame( '2001:db8::1c', bbp_current_author_ip() );
		} finally {
			if ( null === $old_address ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $old_address;
			}
		}
	}

	/**
	 * @covers ::bbp_current_author_ip
	 * @ticket 3794
	 */
	public function test_bbp_current_author_ip_handles_invalid_input_and_pcre_failure() {
		$old_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		$old_jit     = ini_get( 'pcre.jit' );
		$old_limit   = ini_get( 'pcre.backtrack_limit' );

		try {
			$_SERVER['REMOTE_ADDR'] = array( '2001:db8::1' );
			$this->assertSame( '127.0.0.1', bbp_current_author_ip() );

			$_SERVER['REMOTE_ADDR'] = str_repeat( 'x', 100 );
			ini_set( 'pcre.jit', '0' );
			ini_set( 'pcre.backtrack_limit', '1' );
			$this->assertSame( '', bbp_current_author_ip() );
		} finally {
			ini_set( 'pcre.jit', $old_jit );
			ini_set( 'pcre.backtrack_limit', $old_limit );
			if ( null === $old_address ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $old_address;
			}
		}
	}

	/**
	 * @covers ::bbp_current_author_ua
	 */
	public function test_bbp_current_author_ua() {
		$old_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : null;

		try {
			unset( $_SERVER['HTTP_USER_AGENT'] );
			$this->assertSame( '', bbp_current_author_ua() );
			$_SERVER['HTTP_USER_AGENT'] = str_repeat( 'a', 255 );
			$this->assertSame( str_repeat( 'a', 254 ), bbp_current_author_ua() );
			$_SERVER['HTTP_USER_AGENT'] = array( 'invalid' );
			$this->assertSame( '', bbp_current_author_ua() );
		} finally {
			if ( null === $old_agent ) {
				unset( $_SERVER['HTTP_USER_AGENT'] );
			} else {
				$_SERVER['HTTP_USER_AGENT'] = $old_agent;
			}
		}
	}

	/**
	 * @covers ::bbp_add_user_to_object
	 */
	public function test_bbp_add_user_to_object() {
		$u = $this->factory->user->create_many( 3 );
		$t = $this->factory->topic->create();

		// Add object terms.
		foreach ( $u as $k => $v ) {
			bbp_add_user_to_object( $t, $v, '_bbp_moderator' );
		}

		$r = get_metadata( 'post', $t, '_bbp_moderator', false );

		$this->assertCount( 3, $r );
	}

	/**
	 * @covers ::bbp_remove_user_from_object
	 */
	public function test_bbp_remove_user_from_object() {
		$u = $this->factory->user->create();
		$t = $this->factory->topic->create();

		// Add object terms.
		add_metadata( 'post', $t, '_bbp_moderator', $u, false );

		$r = get_metadata( 'post', $t, '_bbp_moderator', false );

		$this->assertCount( 1, $r );

		$r = bbp_remove_user_from_object( $t, $u, '_bbp_moderator' );

		$this->assertTrue( $r );

		$r = get_metadata( 'post', $t, '_bbp_moderator', false );

		$this->assertCount( 0, $r );
	}

	/**
	 * @covers ::bbp_is_object_of_user
	 */
	public function test_bbp_is_object_of_user() {
		$u = $this->factory->user->create();
		$t = $this->factory->topic->create();

		$r = bbp_is_object_of_user( $t, $u, '_bbp_moderator' );

		$this->assertFalse( $r );

		// Add user id.
		add_metadata( 'post', $t, '_bbp_moderator', $u, false );

		$r = bbp_is_object_of_user( $t, $u, '_bbp_moderator' );

		$this->assertTrue( $r );
	}

	/**
	 * @covers ::bbp_get_user_ids_from_nicenames
	 */
	public function test_bbp_get_user_ids_from_nicenames() {
		$first_id  = $this->factory->user->create( array( 'user_nicename' => 'bbp-nicename-a' ) );
		$second_id = $this->factory->user->create( array( 'user_nicename' => 'bbp-nicename-b' ) );
		$seen      = null;
		$record    = function ( $ids, $nicenames ) use ( &$seen ) {
			$seen = $nicenames;
			return $ids;
		};

		$this->assertSame( array(), bbp_get_user_ids_from_nicenames() );
		$this->assertSame( array(), bbp_get_user_ids_from_nicenames( 'missing-nicename' ) );
		add_filter( 'bbp_get_user_ids_from_nicenames', $record, 10, 2 );

		try {
			$ids = bbp_get_user_ids_from_nicenames( 'BBP NICENAME A,BBP NICENAME B' );
			$this->assertEqualsCanonicalizing( array( $first_id, $second_id ), array_map( 'intval', $ids ) );
			$this->assertSame( array( 'bbp-nicename-a', 'bbp-nicename-b' ), $seen );

			$ids = bbp_get_user_ids_from_nicenames( array( 'BBP NICENAME A', array( 'bad' ), 7 ) );
			$this->assertSame( array( $first_id ), array_map( 'intval', $ids ) );
			$this->assertSame( array( 'bbp-nicename-a', '', '7' ), $seen );
		} finally {
			remove_filter( 'bbp_get_user_ids_from_nicenames', $record, 10 );
		}
	}

	/**
	 * @covers ::bbp_get_user_nicenames_from_ids
	 */
	public function test_bbp_get_user_nicenames_from_ids() {
		$first_id  = $this->factory->user->create( array( 'user_nicename' => 'bbp-nicename-a' ) );
		$second_id = $this->factory->user->create( array( 'user_nicename' => 'bbp-nicename-b' ) );
		$input     = array( $first_id, $second_id );
		$seen      = null;
		$record    = function ( $nicenames, $ids ) use ( &$seen ) {
			$seen = $ids;
			return $nicenames;
		};

		$this->assertSame( array(), bbp_get_user_nicenames_from_ids() );
		$this->assertSame( array(), bbp_get_user_nicenames_from_ids( array( $this->nonexistent_user_id() ) ) );
		add_filter( 'bbp_get_user_nicenames_from_ids', $record, 10, 2 );

		try {
			$nicenames = bbp_get_user_nicenames_from_ids( $input );
			$this->assertEqualsCanonicalizing( array( 'bbp-nicename-a', 'bbp-nicename-b' ), $nicenames );
			$this->assertSame( $input, $seen );
			$this->assertEqualsCanonicalizing( array( 'bbp-nicename-a', 'bbp-nicename-b' ), bbp_get_user_nicenames_from_ids( array( (string) $first_id, array( 'invalid' ), $second_id ) ) );
		} finally {
			remove_filter( 'bbp_get_user_nicenames_from_ids', $record, 10 );
		}
	}

	/**
	 * @covers ::bbp_edit_user_handler
	 */
	public function test_bbp_edit_user_handler() {
		$user_id       = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$other_id      = $this->factory->user->create();
		$old_user      = get_current_user_id();
		$old_post      = $_POST;
		$old_request   = $_REQUEST;
		$old_method    = $_SERVER['REQUEST_METHOD'];
		$old_errors    = bbpress()->errors;
		$old_displayed = bbpress()->displayed_user;
		$displayed     = function () use ( $user_id ) {
			return $user_id;
		};

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		bbpress()->errors         = new WP_Error();
		add_filter( 'bbp_get_displayed_user_id', $displayed );

		try {
			$this->assertNull( bbp_edit_user_handler( 'other' ) );
			$this->assertFalse( bbp_has_errors() );

			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_REQUEST['_wpnonce']      = 'invalid';
			bbp_edit_user_handler( 'bbp-update-user' );
			$this->assertContains( 'bbp_update_user_nonce', bbpress()->errors->get_error_codes() );

			bbpress()->errors = new WP_Error();
			$this->set_current_user( 0 );
			bbp_edit_user_handler( 'bbp-update-user' );
			$this->assertContains( 'bbp_update_user_nonce', bbpress()->errors->get_error_codes() );
			$this->assertContains( 'bbp_update_user_capability', bbpress()->errors->get_error_codes() );
			$this->set_current_user( $user_id );

			bbpress()->errors = new WP_Error();
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'update-user_' . $user_id );
			$stored_email = get_userdata( $user_id )->user_email;
			$hook_email   = null;
			$extra_error  = static function() use ( &$hook_email ) {
				$hook_email = $_POST['email'];
				bbp_add_error( 'bbp_later_profile_error', 'Another profile error.' );
			};
			add_action( 'personal_options_update', $extra_error );
			add_action( 'edit_user_profile_update', $extra_error );

			try {
				foreach ( array(
					'bbp_user_email_empty'   => '',
					'bbp_user_email_invalid' => 'not-an-email',
					'bbp_user_email_taken'   => get_userdata( $other_id )->user_email,
				) as $error_code => $email ) {
					bbpress()->errors = new WP_Error();
					$_POST['email']   = $email;
					bbp_edit_user_handler( 'bbp-update-user' );
					$this->assertContains( $error_code, bbpress()->errors->get_error_codes() );
					$this->assertContains( 'bbp_later_profile_error', bbpress()->errors->get_error_codes() );
					$this->assertSame( $stored_email, $hook_email );
					$this->assertSame( $stored_email, get_userdata( $user_id )->user_email );
				}

				bbpress()->errors = new WP_Error();
				unset( $_POST['email'] );
				bbp_edit_user_handler( 'bbp-update-user' );
				$this->assertContains( 'bbp_user_email_empty', bbpress()->errors->get_error_codes() );
				$this->assertContains( 'bbp_later_profile_error', bbpress()->errors->get_error_codes() );
				$this->assertSame( $stored_email, $hook_email );

				bbpress()->errors = new WP_Error();
				$_POST['email']   = array( 'new@example.org' );
				bbp_edit_user_handler( 'bbp-update-user' );
				$this->assertContains( 'bbp_user_email_invalid', bbpress()->errors->get_error_codes() );
				$this->assertContains( 'bbp_later_profile_error', bbpress()->errors->get_error_codes() );
				$this->assertSame( $stored_email, $hook_email );
			} finally {
				remove_action( 'personal_options_update', $extra_error );
				remove_action( 'edit_user_profile_update', $extra_error );
			}

			bbpress()->errors = new WP_Error();
			$_POST['email']   = 'new@example.org';
			$invalid_url      = '__return_false';
			$later_error      = static function() {
				bbp_add_error( 'bbp_later_profile_error', 'Another profile error.' );
			};
			add_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
			add_action( 'personal_options_update', $later_error );
			add_action( 'edit_user_profile_update', $later_error );
			try {
				bbp_edit_user_handler( 'bbp-update-user' );
				$this->assertContains( 'bbp_user_email_invalid_url', bbpress()->errors->get_error_codes() );
				$this->assertContains( 'bbp_later_profile_error', bbpress()->errors->get_error_codes() );
				$this->assertSame( '', get_user_meta( $user_id, '_new_email', true ) );
			} finally {
				remove_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
				remove_action( 'personal_options_update', $later_error );
				remove_action( 'edit_user_profile_update', $later_error );
			}
		} finally {
			remove_filter( 'bbp_get_displayed_user_id', $displayed );
			$this->set_current_user( $old_user );
			bbpress()->displayed_user = $old_displayed;
			bbpress()->errors         = $old_errors;
			$_POST                     = $old_post;
			$_REQUEST                  = $old_request;
			$_SERVER['REQUEST_METHOD']  = $old_method;
		}
	}

	/**
	 * @covers ::bbp_user_email_change_handler
	 */
	public function test_bbp_user_email_change_handler() {
		$user_id     = $this->factory->user->create();
		$other_id    = $this->factory->user->create();
		$old_get     = $_GET;
		$old_request = $_REQUEST;
		$old_errors  = bbpress()->errors;
		$displayed   = function () use ( $user_id ) {
			return $user_id;
		};
		$home_edit = '__return_true';
		$key       = '_new_email';
		$pending   = array( 'hash' => 'valid-hash', 'newemail' => get_userdata( $other_id )->user_email );

		add_filter( 'bbp_get_displayed_user_id', $displayed );
		add_filter( 'bbp_is_user_home_edit', $home_edit );
		bbpress()->errors = new WP_Error();

		try {
			update_user_meta( $user_id, $key, $pending );
			$_GET['newuseremail'] = 'wrong-hash';
			$this->assertNull( bbp_user_email_change_handler( 'other' ) );
			$this->assertNull( bbp_user_email_change_handler( 'bbp-update-user-email' ) );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );

			$_GET['newuseremail'] = array( 'valid-hash' );
			$this->assertNull( bbp_user_email_change_handler( 'bbp-update-user-email' ) );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );

			foreach ( array(
				array( 'hash' => array( 'bad' ), 'newemail' => 'pending@example.org' ),
				array( 'hash' => 'valid-hash', 'newemail' => array( 'bad' ) ),
			) as $invalid_pending ) {
				update_user_meta( $user_id, $key, $invalid_pending );
				$this->catch_bbp_redirect( function () {
					bbp_user_email_change_handler( 'bbp-update-user-email' );
				} );
				$this->assertSame( '', get_user_meta( $user_id, $key, true ) );
			}

			update_user_meta( $user_id, $key, $pending );
			$_GET['newuseremail'] = 'valid-hash';
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertContains( 'bbp_user_email_taken', bbpress()->errors->get_error_codes() );
			$this->assertSame( '', get_user_meta( $user_id, $key, true ) );

			bbpress()->errors = new WP_Error();
			$_GET = array( 'dismiss' => $user_id . $key );
			unset( $_REQUEST['_wpnonce'] );
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertContains( 'bbp_dismiss_new_email_nonce', bbpress()->errors->get_error_codes() );
		} finally {
			remove_filter( 'bbp_get_displayed_user_id', $displayed );
			remove_filter( 'bbp_is_user_home_edit', $home_edit );
			bbpress()->errors = $old_errors;
			$_GET             = $old_get;
			$_REQUEST         = $old_request;
		}
	}

	/**
	 * @ticket 3442
	 * @covers ::bbp_user_email_change_handler
	 */
	public function test_bbp_user_email_change_handler_allows_email_editor_to_dismiss_only() {
		$user_id          = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$editor_id        = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$old_user         = get_current_user_id();
		$old_displayed    = bbpress()->displayed_user;
		$old_get          = $_GET;
		$old_request      = $_REQUEST;
		$old_errors       = bbpress()->errors;
		$old_super_admins = isset( $GLOBALS['super_admins'] ) ? $GLOBALS['super_admins'] : null;
		$old_host         = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : null;
		$old_uri          = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
		$key              = '_new_email';
		$pending          = array( 'hash' => 'valid-hash', 'newemail' => 'pending@example.org' );
		$dismiss          = $user_id . $key;

		$this->grant_super_admin( $editor_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		bbpress()->errors         = new WP_Error();
		$home_parts               = wp_parse_url( home_url() );
		$_SERVER['HTTP_HOST']     = $home_parts['host'] . ( isset( $home_parts['port'] ) ? ':' . $home_parts['port'] : '' );
		$_SERVER['REQUEST_URI']   = '/?bbp_user=' . $user_id . '&edit=1';
		add_filter( 'bbp_is_single_user_edit', '__return_true' );
		update_user_meta( $user_id, $key, $pending );

		try {
			$this->set_current_user( $editor_id );
			$_GET = array( 'newuseremail' => 'valid-hash' );
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );
			$this->assertNotSame( $pending['newemail'], get_userdata( $user_id )->user_email );

			$this->set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
			$_GET = array( 'dismiss' => $dismiss );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'dismiss-' . $dismiss );
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );

			$this->set_current_user( $editor_id );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'dismiss-' . $dismiss );
			add_filter( 'bbp_current_user_can_edit_user_field', '__return_false' );
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );
			remove_filter( 'bbp_current_user_can_edit_user_field', '__return_false' );

			$_REQUEST['_wpnonce'] = 'invalid';
			bbp_user_email_change_handler( 'bbp-update-user-email' );
			$this->assertContains( 'bbp_dismiss_new_email_nonce', bbpress()->errors->get_error_codes() );
			$this->assertSame( $pending, get_user_meta( $user_id, $key, true ) );

			$_REQUEST['_wpnonce'] = wp_create_nonce( 'dismiss-' . $dismiss );
			$this->assertNotFalse( bbp_verify_nonce_request( 'dismiss-' . $dismiss ) );
			bbpress()->errors = new WP_Error();
			$redirect = $this->catch_bbp_redirect( function () {
				bbp_user_email_change_handler( 'bbp-update-user-email' );
			} );
			$this->assertSame( bbp_get_user_profile_edit_url( $user_id ), $redirect );
			$this->assertSame( '', get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'bbp_current_user_can_edit_user_field', '__return_false' );
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			delete_user_meta( $user_id, $key );
			$this->set_current_user( $old_user );
			bbpress()->displayed_user = $old_displayed;
			bbpress()->errors         = $old_errors;
			$_GET                     = $old_get;
			$_REQUEST                 = $old_request;
			if ( null === $old_super_admins ) {
				unset( $GLOBALS['super_admins'] );
			} else {
				$GLOBALS['super_admins'] = $old_super_admins;
			}
			if ( null === $old_host ) {
				unset( $_SERVER['HTTP_HOST'] );
			} else {
				$_SERVER['HTTP_HOST'] = $old_host;
			}
			if ( null === $old_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $old_uri;
			}
		}
	}

	/**
	 * @covers ::bbp_edit_user_email_send_notification
	 */
	public function test_bbp_edit_user_email_send_notification() {
		$user_id    = $this->factory->user->create();
		$old_errors = bbpress()->errors;
		$sent       = array();
		$displayed  = function () use ( $user_id ) {
			return $user_id;
		};
		$mail = function ( $result, $args ) use ( &$sent ) {
			$sent[] = $args;
			return true;
		};
		bbpress()->errors = new WP_Error();
		add_filter( 'bbp_get_displayed_user_id', $displayed );
		add_filter( 'pre_wp_mail', $mail, 10, 2 );

		try {
			bbp_edit_user_email_send_notification( $user_id, array( 'newemail' => 'new@example.org' ) );
			$this->assertContains( 'bbp_user_email_invalid_hash', bbpress()->errors->get_error_codes() );
			$this->assertSame( array(), $sent );

			bbpress()->errors = new WP_Error();
			bbp_edit_user_email_send_notification( $user_id, array( 'hash' => array( 'bad' ), 'newemail' => 'new@example.org' ) );
			$this->assertContains( 'bbp_user_email_invalid_hash', bbpress()->errors->get_error_codes() );
			$this->assertSame( array(), $sent );

			bbpress()->errors = new WP_Error();
			bbp_edit_user_email_send_notification( $user_id, array( 'hash' => 'test-hash', 'newemail' => array( 'bad' ) ) );
			$this->assertContains( 'bbp_user_email_invalid_hash', bbpress()->errors->get_error_codes() );
			$this->assertSame( array(), $sent );

			bbpress()->errors = new WP_Error();
			bbp_edit_user_email_send_notification( $user_id, array( 'hash' => 'test-hash', 'newemail' => 'new@example.org' ) );
			$this->assertCount( 1, $sent );
			$this->assertSame( 'new@example.org', $sent[0]['to'] );
			$this->assertStringContainsString( 'newuseremail=test-hash', $sent[0]['message'] );

			$invalid_url = '__return_false';
			add_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
			try {
				bbp_edit_user_email_send_notification( $user_id, array( 'newemail' => 'new@example.org' ) );
				$this->assertContains( 'bbp_user_email_invalid_hash', bbpress()->errors->get_error_codes() );
				$this->assertContains( 'bbp_user_email_invalid_url', bbpress()->errors->get_error_codes() );
				$this->assertCount( 1, $sent );
			} finally {
				remove_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
			}
		} finally {
			remove_filter( 'bbp_get_displayed_user_id', $displayed );
			remove_filter( 'pre_wp_mail', $mail, 10 );
			bbpress()->errors = $old_errors;
		}
	}

	/**
	 * @covers ::bbp_user_edit_after
	 */
	public function test_bbp_user_edit_after() {
		$user_id   = $this->factory->user->create();
		$seen      = array();
		$displayed = function () use ( $user_id ) {
			return $user_id;
		};
		$show = function ( $user ) use ( &$seen ) {
			$seen[] = array( 'show', $user->ID );
		};
		$edit = function ( $user ) use ( &$seen ) {
			$seen[] = array( 'edit', $user->ID );
		};
		add_filter( 'bbp_get_displayed_user_id', $displayed );
		add_action( 'show_user_profile', $show );
		add_action( 'edit_user_profile', $edit );

		try {
			add_filter( 'bbp_is_user_home_edit', '__return_true' );
			bbp_user_edit_after();
			$this->assertSame( array( array( 'show', $user_id ) ), $seen );
			remove_filter( 'bbp_is_user_home_edit', '__return_true' );
			add_filter( 'bbp_is_user_home_edit', '__return_false' );
			bbp_user_edit_after();
			$this->assertSame( array( array( 'show', $user_id ), array( 'edit', $user_id ) ), $seen );
		} finally {
			remove_filter( 'bbp_is_user_home_edit', '__return_true' );
			remove_filter( 'bbp_is_user_home_edit', '__return_false' );
			remove_filter( 'bbp_get_displayed_user_id', $displayed );
			remove_action( 'show_user_profile', $show );
			remove_action( 'edit_user_profile', $edit );
		}
	}

	/**
	 * @covers ::bbp_check_user_edit
	 */
	public function test_bbp_check_user_edit() {
		$user_id   = $this->factory->user->create();
		$other_id  = $this->factory->user->create();
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$old_user  = get_current_user_id();
		$decisions = array();
		$displayed = function () use ( $user_id ) {
			return $user_id;
		};
		$check = function ( $redirect, $checked_user_id ) use ( &$decisions ) {
			$decisions[] = array( $redirect, $checked_user_id );

			// Inspect the decision without an HTTP redirect.
			return false;
		};
		add_filter( 'bbp_get_displayed_user_id', $displayed );
		add_filter( 'bbp_check_user_edit', $check, 10, 2 );
		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		try {
			$this->set_current_user( $other_id );
			bbp_check_user_edit();
			$this->assertSame( array(), $decisions );

			add_filter( 'bbp_is_single_user_edit', '__return_true' );
			bbp_check_user_edit();
			$this->assertSame( array( array( true, $user_id ) ), $decisions );

			$this->set_current_user( $user_id );
			add_filter( 'bbp_is_user_home_edit', '__return_true' );
			bbp_check_user_edit();
			$this->assertSame( array( false, $user_id ), $decisions[1] );
			remove_filter( 'bbp_is_user_home_edit', '__return_true' );

			$this->set_current_user( $admin_id );
			bbp_check_user_edit();
			$this->assertSame( array( false, $user_id ), $decisions[2] );

			$this->set_current_user( $other_id );
			add_filter( 'enable_edit_any_user_configuration', '__return_true' );
			bbp_check_user_edit();
			$this->assertSame( array( false, $user_id ), $decisions[3] );
		} finally {
			remove_filter( 'enable_edit_any_user_configuration', '__return_true' );
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			remove_filter( 'bbp_is_user_home_edit', '__return_true' );
			remove_filter( 'bbp_get_displayed_user_id', $displayed );
			remove_filter( 'bbp_check_user_edit', $check, 10 );
			$this->set_current_user( $old_user );
			if ( is_multisite() ) {
				revoke_super_admin( $admin_id );
			}
		}
	}

	/**
	 * @covers ::bbp_forum_enforce_blocked
	 */
	public function test_bbp_forum_enforce_blocked() {
		$old_user  = get_current_user_id();
		$old_query = $GLOBALS['wp_query'];
		$old_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$query     = new WP_Query();
		$forum_id  = $this->factory->forum->create();
		$forum     = get_post( $forum_id );
		$user_id   = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		bbp_set_user_role( $user_id, bbp_get_blocked_role() );
		$query->posts       = array( $forum );
		$query->post        = $forum;
		$query->post_count  = 1;
		$query->is_singular = true;
		$query->is_feed     = true;
		$query->is_embed    = true;
		$GLOBALS['wp_query'] = $query;
		$GLOBALS['post']     = get_post( $forum_id );
		add_filter( 'is_bbpress', '__return_true' );

		try {
			$this->set_current_user( 0 );
			bbp_forum_enforce_blocked();
			$this->assertFalse( $query->is_404() );

			$this->set_current_user( $user_id );
			add_filter( 'bbp_is_user_keymaster', '__return_true' );
			bbp_forum_enforce_blocked();
			$this->assertFalse( $query->is_404() );
			remove_filter( 'bbp_is_user_keymaster', '__return_true' );

			$this->assertTrue( is_bbpress() );
			$this->assertFalse( current_user_can( 'spectate' ) );
			bbp_forum_enforce_blocked();
			$this->assertTrue( $query->is_404() );
			$this->assertFalse( $query->is_feed );
			$this->assertFalse( $query->is_embed );
			$this->assertSame( array(), $query->posts );
			$this->assertNull( $query->post );
			$this->assertSame( 0, $query->post_count );
			$this->assertNull( $GLOBALS['post'] );
		} finally {
			remove_filter( 'bbp_is_user_keymaster', '__return_true' );
			remove_filter( 'is_bbpress', '__return_true' );
			$this->set_current_user( $old_user );
			$GLOBALS['wp_query'] = $old_query;
			$GLOBALS['post']     = $old_post;
		}
	}

	/**
	 * @covers ::bbp_sanitize_displayed_user_field
	 */
	public function test_bbp_sanitize_displayed_user_field() {
		$this->assertSame( '&lt;script&gt;', bbp_sanitize_displayed_user_field( '<script>', 'nickname', 'display' ) );
		$this->assertSame( '&lt;script&gt;', bbp_sanitize_displayed_user_field( '<script>', 'nickname', 'edit' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass() {
		global $wpdb;

		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->factory->user->create(
			array(
				'user_login' => 'phpbb-imported-user',
				'user_pass'  => $password,
			)
		);

		$wpdb->update(
			$wpdb->users,
			array( 'user_pass' => '' ),
			array( 'ID' => $user_id )
		);
		clean_user_cache( $user_id );

		add_user_meta(
			$user_id,
			'_bbp_password',
			array(
				'hash' => md5( $password ),
				'salt' => '',
			)
		);
		add_user_meta( $user_id, '_bbp_class', 'phpBB' );

		$converter = null;
		$capture   = function( $new_converter ) use ( &$converter ) {
			$converter = $new_converter;

			return $new_converter;
		};

		add_filter( 'bbp_new_converter', $capture );

		$_POST['log'] = 'phpbb-imported-user';
		$_POST['pwd'] = $password;

		try {
			bbp_user_maybe_convert_pass();
		} finally {
			remove_filter( 'bbp_new_converter', $capture );
		}

		$user = get_userdata( $user_id );

		$this->assertTrue( wp_check_password( $password, $user->user_pass, $user_id ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_class' ) );

		$this->assert_source_database_not_connected( $converter );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_with_incorrect_password() {
		global $wpdb;

		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->factory->user->create(
			array(
				'user_login' => 'phpbb-imported-user',
				'user_pass'  => $password,
			)
		);

		$wpdb->update(
			$wpdb->users,
			array( 'user_pass' => '' ),
			array( 'ID' => $user_id )
		);
		clean_user_cache( $user_id );

		add_user_meta(
			$user_id,
			'_bbp_password',
			array(
				'hash' => md5( $password ),
				'salt' => '',
			)
		);
		add_user_meta( $user_id, '_bbp_class', 'phpBB' );

		$converter = null;
		$capture   = function( $new_converter ) use ( &$converter ) {
			$converter = $new_converter;

			return $new_converter;
		};

		add_filter( 'bbp_new_converter', $capture );

		$_POST['log'] = 'phpbb-imported-user';
		$_POST['pwd'] = 'incorrect';

		try {
			bbp_user_maybe_convert_pass();
		} finally {
			remove_filter( 'bbp_new_converter', $capture );
		}

		$user = get_userdata( $user_id );

		$this->assertSame( '', $user->user_pass );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_class' ) );
		$this->assert_source_database_not_connected( $converter );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_uses_saved_platform_when_class_meta_is_missing() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		delete_user_meta( $user_id, '_bbp_class' );
		update_option( '_bbp_converter_platform', 'phpBB' );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$user = get_userdata( $user_id );

		$this->assertTrue( wp_check_password( $password, $user->user_pass, $user_id ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_password' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_saved_platform_fails_closed() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		delete_user_meta( $user_id, '_bbp_class' );
		update_option( '_bbp_converter_platform', 'NotAConverter' );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$this->assertSame( '', get_userdata( $user_id )->user_pass );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_class' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_missing_class_fails_closed() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		delete_user_meta( $user_id, '_bbp_class' );
		update_option( '_bbp_converter_platform', 'phpBB' );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = 'incorrect';

		bbp_user_maybe_convert_pass();

		$this->assertSame( '', get_userdata( $user_id )->user_pass );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_class' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_class_meta_takes_precedence_over_saved_platform() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		update_option( '_bbp_converter_platform', 'NotAConverter' );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$this->assertTrue( wp_check_password( $password, get_userdata( $user_id )->user_pass, $user_id ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_does_not_use_saved_platform_without_password_meta() {
		$password = 'Current WordPress Password';
		$user_id  = $this->factory->user->create(
			array(
				'user_login' => 'not-imported-' . wp_generate_password( 8, false ),
				'user_pass'  => $password,
			)
		);
		$user     = get_userdata( $user_id );

		update_option( '_bbp_converter_platform', 'phpBB' );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$this->assertTrue( wp_check_password( $password, get_userdata( $user_id )->user_pass, $user_id ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_routes_both_metadata_paths_for_all_converters() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		$platforms = array_keys( bbp_get_converters() );

		foreach ( $platforms as $platform ) {
			foreach ( array( true, false ) as $has_class_meta ) {
				if ( $has_class_meta ) {
					update_user_meta( $user_id, '_bbp_class', $platform );
					update_option( '_bbp_converter_platform', 'NotAConverter' );
				} else {
					delete_user_meta( $user_id, '_bbp_class' );
					update_option( '_bbp_converter_platform', $platform );
				}

				$requested_platform  = null;
				$requested_converter = null;
				$capture             = function( $converter, $requested ) use ( &$requested_platform, &$requested_converter ) {
					$requested_platform  = $requested;
					$requested_converter = $converter;

					return null;
				};

				add_filter( 'bbp_new_converter', $capture, 10, 2 );

				try {
					bbp_user_maybe_convert_pass();
				} finally {
					remove_filter( 'bbp_new_converter', $capture, 10 );
				}

				$this->assertSame(
					$platform,
					$requested_platform,
					sprintf( '%s did not use the %s metadata path.', $platform, $has_class_meta ? 'per-user' : 'saved-platform' )
				);
				$this->assert_source_database_not_connected( $requested_converter );
			}
		}
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_by_email() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_email;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$user = get_userdata( $user_id );

		$this->assertNotSame( '', $user->user_pass );
		$this->assertTrue( wp_check_password( $password, $user->user_pass, $user_id ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_accepts_zero() {
		$password = '0';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$this->assertTrue( wp_check_password( $password, get_userdata( $user_id )->user_pass, $user_id ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_unslashes_password() {
		$password = "Correct 'Horse' \\ Battery";
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = wp_slash( $password );

		bbp_user_maybe_convert_pass();

		$user = wp_signon( array(), false );

		$this->assertInstanceOf( 'WP_User', $user );
		$this->assertSame( $user_id, $user->ID );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_preserves_whitespace() {
		$password = ' Correct Horse Battery Staple ';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$user = wp_signon( array(), false );

		$this->assertInstanceOf( 'WP_User', $user );
		$this->assertSame( $user_id, $user->ID );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_does_not_replace_existing_password() {
		$password = 'Current WordPress Password';
		$user_id  = $this->create_imported_phpbb_user( 'Legacy phpBB Password' );
		$user     = get_userdata( $user_id );

		wp_set_password( $password, $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$user = get_userdata( $user_id );

		$this->assertTrue( wp_check_password( $password, $user->user_pass, $user_id ) );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_class' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 * @ticket BBP3684
	 */
	public function test_bbp_user_maybe_convert_pass_rejects_non_scalar_input() {
		$password = 'Correct Horse Battery Staple';
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = array( $user->user_login );
		$_POST['pwd'] = array( $password );

		bbp_user_maybe_convert_pass();

		$this->assertSame( '', get_userdata( $user_id )->user_pass );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_class' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 */
	public function test_bbp_user_maybe_convert_pass_skips_oversized_password() {
		$user_id = $this->create_imported_phpbb_user( 'Correct Horse Battery Staple' );
		$user    = get_userdata( $user_id );
		$called  = false;
		$capture = function() use ( &$called ) {
			$called = true;

			return null;
		};

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = 'incorrect';

		add_filter( 'bbp_new_converter', $capture );

		try {
			bbp_user_maybe_convert_pass();
			$this->assertTrue( $called );

			$called       = false;
			$_POST['pwd'] = str_repeat( 'x', 4097 );

			bbp_user_maybe_convert_pass();
			$this->assertFalse( $called );
		} finally {
			remove_filter( 'bbp_new_converter', $capture );
		}

		$this->assertSame( '', get_userdata( $user_id )->user_pass );
		$this->assertTrue( metadata_exists( 'user', $user_id, '_bbp_password' ) );
	}

	/**
	 * @covers ::bbp_user_maybe_convert_pass
	 */
	public function test_bbp_user_maybe_convert_pass_accepts_maximum_password_length() {
		$password = str_repeat( 'x', 4096 );
		$user_id  = $this->create_imported_phpbb_user( $password );
		$user     = get_userdata( $user_id );

		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $password;

		bbp_user_maybe_convert_pass();

		$this->assertTrue( wp_check_password( $password, get_userdata( $user_id )->user_pass, $user_id ) );
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_password' ) );
	}

	/**
	 * Create a user with imported phpBB password metadata.
	 *
	 * @param string $password Password to store in phpBB's imported format.
	 * @return int User ID.
	 */
	private function create_imported_phpbb_user( $password ) {
		global $wpdb;

		$user_id = $this->factory->user->create(
			array(
				'user_login' => 'phpbb-imported-' . wp_generate_password( 8, false ),
				'user_email' => wp_generate_password( 8, false ) . '@example.org',
				'user_pass'  => 'Factory Setup Password',
			)
		);

		$wpdb->update(
			$wpdb->users,
			array( 'user_pass' => '' ),
			array( 'ID' => $user_id )
		);
		clean_user_cache( $user_id );

		add_user_meta(
			$user_id,
			'_bbp_password',
			array(
				'hash' => md5( $password ),
				'salt' => '',
			)
		);
		add_user_meta( $user_id, '_bbp_class', 'phpBB' );

		return $user_id;
	}

	/**
	 * Assert that a converter has not connected to its source database.
	 *
	 * The database handle is protected and has no public connection-state
	 * accessor, so inspect it directly for this regression test.
	 *
	 * @param BBP_Converter_Base $converter Converter object.
	 */
	private function assert_source_database_not_connected( $converter ) {
		$get_source_db = Closure::bind(
			function( $object ) {
				return $object->opdb;
			},
			null,
			'BBP_Converter_Base'
		);
		$get_db_handle = Closure::bind(
			function( $object ) {
				return $object->dbh;
			},
			null,
			'wpdb'
		);

		$this->assertEmpty( $get_db_handle( $get_source_db( $converter ) ) );
	}
}
