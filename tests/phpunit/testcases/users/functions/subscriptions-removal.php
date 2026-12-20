<?php

/**
 * Tests for removing all of a user's subscriptions.
 *
 * @group users
 * @group functions
 * @group subscriptions
 */
class BBP_Tests_Users_Functions_Subscriptions_Removal extends BBP_UnitTestCase {

	protected $old_get;
	protected $old_post;
	protected $old_request;
	protected $old_server;
	protected $old_errors;
	protected $old_displayed_user;
	protected $strategy = null;

	public function setUp(): void {
		parent::setUp();

		$this->old_get            = $_GET;
		$this->old_post           = $_POST;
		$this->old_request        = $_REQUEST;
		$this->old_server         = $_SERVER;
		$this->old_errors         = bbpress()->errors;
		$this->old_displayed_user = bbpress()->displayed_user;
		$home_url                 = wp_parse_url( home_url( '/' ) );

		bbpress()->errors       = new WP_Error();
		$_SERVER['HTTP_HOST']   = $home_url['host'] . ( isset( $home_url['port'] ) ? ':' . $home_url['port'] : '' );
		$_SERVER['REQUEST_URI'] = $home_url['path'];
	}

	public function tearDown(): void {
		remove_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );
		remove_filter( 'bbp_is_subscriptions', '__return_true' );

		$_GET                     = $this->old_get;
		$_POST                    = $this->old_post;
		$_REQUEST                 = $this->old_request;
		$_SERVER                  = $this->old_server;
		bbpress()->errors         = $this->old_errors;
		bbpress()->displayed_user = $this->old_displayed_user;

		parent::tearDown();
	}

	/**
	 * Use a specific engagements strategy.
	 *
	 * @return BBP_User_Engagements_Base
	 */
	public function filter_engagements_interface() {
		return $this->strategy;
	}

	/**
	 * Engagement strategies.
	 *
	 * @return array
	 */
	public function data_engagement_strategies() {
		return array(
			'meta' => array( 'BBP_User_Engagements_Meta' ),
			'term' => array( 'BBP_User_Engagements_Term' ),
			'user' => array( 'BBP_User_Engagements_User' ),
		);
	}

	/**
	 * Create forums and topics, and subscribe a user to some of them.
	 *
	 * The user is subscribed to two forums, to a public topic, to a pending
	 * topic, and to a topic in a hidden forum.
	 *
	 * @param int $user_id User ID.
	 * @return array Forum and topic IDs.
	 */
	private function create_subscriptions( $user_id ) {
		$posts = array(
			'forums'       => $this->factory->forum->create_many( 2 ),
			'hidden_forum' => $this->factory->forum->create( array(
				'post_status' => bbp_get_hidden_status_id(),
			) ),
		);

		$posts['public_topic']  = $this->factory->topic->create( array(
			'post_parent' => $posts['forums'][0],
			'topic_meta'  => array( 'forum_id' => $posts['forums'][0] ),
		) );
		$posts['pending_topic'] = $this->factory->topic->create( array(
			'post_parent' => $posts['forums'][1],
			'post_status' => bbp_get_pending_status_id(),
			'topic_meta'  => array( 'forum_id' => $posts['forums'][1] ),
		) );
		$posts['hidden_topic']  = $this->factory->topic->create( array(
			'post_parent' => $posts['hidden_forum'],
			'topic_meta'  => array( 'forum_id' => $posts['hidden_forum'] ),
		) );
		$posts['topics']        = array( $posts['public_topic'], $posts['pending_topic'], $posts['hidden_topic'] );

		foreach ( $posts['forums'] as $forum_id ) {
			bbp_add_user_subscription( $user_id, $forum_id );
		}

		foreach ( $posts['topics'] as $topic_id ) {
			bbp_add_user_subscription( $user_id, $topic_id );
		}

		return $posts;
	}

	/**
	 * Assert which of a user's subscriptions exist.
	 *
	 * @param int   $user_id User ID.
	 * @param array $posts   Forum and topic IDs from create_subscriptions().
	 * @param bool  $expected Whether subscriptions should exist.
	 */
	private function assert_subscriptions( $user_id, $posts, $expected ) {
		foreach ( $posts['forums'] as $forum_id ) {
			$this->assertSame( $expected, bbp_is_user_subscribed( $user_id, $forum_id ) );
		}

		foreach ( $posts['topics'] as $topic_id ) {
			$this->assertSame( $expected, bbp_is_user_subscribed( $user_id, $topic_id ) );
		}
	}

	/**
	 * Display a user profile and post the unsubscribe form for it.
	 *
	 * @param int    $user_id User ID.
	 * @param string $nonce   Nonce value.
	 * @param array<string, string[]>|null $selected Subtypes by engagement type, or null for everything.
	 */
	private function post_remove_all( $user_id, $nonce, $selected = null ) {
		bbpress()->displayed_user = get_userdata( $user_id );

		unset( $_POST['bbp_subscription_all'], $_POST['bbp_subscription_subtypes'] );
		$_POST['action']      = 'bbp-remove-user-subscriptions';
		$_POST['_wpnonce']    = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;

		if ( null === $selected ) {
			$_POST['bbp_subscription_all'] = '1';
		} else {
			$_POST['bbp_subscription_subtypes'] = $selected;
		}
	}

	/**
	 * Run the handler and return the redirect location, if any.
	 *
	 * @param string $action Requested action.
	 * @return string Redirect location, or an empty string.
	 */
	private function run_handler( $action = 'bbp-remove-user-subscriptions' ) {
		$location           = '';
		$interrupt_redirect = function( $redirect ) use ( &$location ) {
			$location = $redirect;
			throw new RuntimeException( 'Unsubscribe redirect.' );
		};

		add_filter( 'wp_redirect', $interrupt_redirect );

		try {
			bbp_remove_user_subscriptions_handler( $action );
		} catch ( RuntimeException $exception ) {
			if ( 'Unsubscribe redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			remove_filter( 'wp_redirect', $interrupt_redirect );
		}

		return $location;
	}

	/**
	 * Run a single subscription toggle and capture its redirect.
	 *
	 * @return string Redirect location, or an empty string.
	 */
	private function run_single_unsubscribe() {
		$location           = '';
		$interrupt_redirect = function( $redirect ) use ( &$location ) {
			$location = $redirect;
			throw new RuntimeException( 'Single unsubscribe redirect.' );
		};

		add_filter( 'wp_redirect', $interrupt_redirect );

		try {
			bbp_subscriptions_handler( 'bbp_unsubscribe' );
		} catch ( RuntimeException $exception ) {
			if ( 'Single unsubscribe redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			remove_filter( 'wp_redirect', $interrupt_redirect );
		}

		return $location;
	}

	/**
	 * @covers ::bbp_get_objects_of_user
	 * @covers ::bbp_get_objects_of_user_for_engagement
	 * @covers BBP_User_Engagements_Base::get_objects_of_user
	 * @covers BBP_User_Engagements_Meta::get_objects_of_user
	 * @covers BBP_User_Engagements_Term::get_objects_of_user
	 * @covers BBP_User_Engagements_User::get_objects_of_user
	 * @covers BBP_User_Engagements_Type_Post::get_subtype_object_ids
	 * @covers BBP_User_Engagements_Type_Term::get_subtype_object_ids
	 * @covers BBP_User_Engagements_Type_Post::get_supported_subtypes
	 * @covers BBP_User_Engagements_Type_Term::get_supported_subtypes
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_stored_ids_include_hidden_objects_without_object_queries( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$post_type = 'bbp_sub_post';
		$taxonomy  = 'bbp_sub_tax';
		register_post_type( $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );
		register_taxonomy( $taxonomy, $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );

		try {
			$user_id       = $this->factory->user->create();
			$other_id      = $this->factory->user->create();
			$posts         = $this->create_subscriptions( $user_id );
			$post_id       = $this->factory->post->create( array( 'post_type' => $post_type, 'post_status' => 'pending' ) );
			$term_id       = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );
			$other_id_post = $this->factory->post->create( array( 'post_type' => $post_type ) );

			bbp_add_user_subscription( $user_id, $post_id );
			bbp_add_user_subscription( $user_id, $term_id, 'term' );
			bbp_add_user_subscription( $other_id, $other_id_post );
			bbp_add_user_favorite( $user_id, $posts['public_topic'] );

			$query_count = 0;
			$count_query = function() use ( &$query_count ) {
				++$query_count;
			};
			add_action( 'pre_get_posts', $count_query );
			add_action( 'pre_get_terms', $count_query );

			try {
				$this->assertEqualSets(
					array_merge( $posts['forums'], $posts['topics'], array( $post_id ) ),
					bbp_get_objects_of_user( $user_id, '_bbp_subscription' )
				);
				$this->assertEqualSets( $posts['forums'], bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', bbp_get_forum_post_type() ) );
				$this->assertEqualSets( $posts['topics'], bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', bbp_get_topic_post_type() ) );
				$this->assertEqualSets( array_merge( $posts['forums'], $posts['topics'], array( $post_id ) ), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), $post_type ) ) );
				$this->assertSame( array( $post_id ), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', $post_type ) );
				$this->assertSame( array( $term_id ), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'term', $taxonomy ) );
				$this->assertSame( array(), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'term', 'missing_taxonomy' ) );
				$grouped_ids = bbp_get_objects_of_user_for_engagement( $user_id, '_bbp_subscription', 'subscription' );
				$this->assertEqualSets( array_merge( $posts['forums'], $posts['topics'], array( $post_id ) ), $grouped_ids['post'] );
				$this->assertSame( array( $term_id ), $grouped_ids['term'] );
				$this->assertSame( array( 'post' => array( $posts['public_topic'] ) ), bbp_get_objects_of_user_for_engagement( $user_id, '_bbp_favorite', 'favorite' ) );
				$this->assertSame( 0, $query_count );
			} finally {
				remove_action( 'pre_get_posts', $count_query );
				remove_action( 'pre_get_terms', $count_query );
			}
		} finally {
			unregister_taxonomy( $taxonomy );
			unregister_post_type( $post_type );
		}
	}

	/**
	 * @covers ::bbp_get_objects_of_user
	 * @ticket BBP3755
	 */
	public function test_raw_lookup_accepts_a_standalone_strategy_and_handles_an_older_one() {
		$user_id  = $this->factory->user->create();
		$strategy = new class() {
			public function get_objects_of_user() {
				return array( 42 );
			}
		};
		$filter = function() use ( &$strategy ) {
			return $strategy;
		};
		add_filter( 'bbp_user_engagements_interface', $filter );

		try {
			$this->assertSame( array( 42 ), bbp_get_objects_of_user( $user_id, '_bbp_subscription' ) );

			$strategy = new stdClass();
			$this->assertSame( array(), bbp_get_objects_of_user( $user_id, '_bbp_subscription' ) );

			$provide_ids = function() {
				return array( 42 );
			};
			add_filter( 'bbp_get_objects_of_user', $provide_ids );
			try {
				$this->assertSame( array( 42 ), bbp_get_objects_of_user( $user_id, '_bbp_subscription' ) );
			} finally {
				remove_filter( 'bbp_get_objects_of_user', $provide_ids );
			}
		} finally {
			remove_filter( 'bbp_user_engagements_interface', $filter );
		}
	}

	/**
	 * @covers ::bbp_get_objects_of_user
	 * @ticket BBP3755
	 */
	public function test_raw_lookup_rejects_invalid_subtypes_without_broadening() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		bbp_add_user_subscription( $user_id, $forum_id );

		$this->assertSame( array( $forum_id ), bbp_get_objects_of_user( $user_id, '_bbp_subscription' ) );
		$this->assertSame( array( $forum_id ), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', array( bbp_get_forum_post_type() ) ) );
		$this->assertSame( array(), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', array() ) );
		$this->assertSame( array(), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', array( new stdClass() ) ) );
		$this->assertSame( array(), bbp_get_objects_of_user( $user_id, '_bbp_subscription', 'post', '!' ) );
	}

	/**
	 * @covers BBP_User_Engagements_Meta::get_objects_of_user
	 * @ticket BBP3755
	 */
	public function test_meta_lookup_reflects_direct_metadata_changes() {
		$strategy = new BBP_User_Engagements_Meta();
		$user_id  = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->assertSame( array(), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
		add_post_meta( $topic_id, '_bbp_subscription', $user_id );
		$this->assertSame( array( $topic_id ), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
		delete_post_meta( $topic_id, '_bbp_subscription', $user_id );
		$this->assertSame( array(), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
	}

	/**
	 * @covers BBP_User_Engagements_Term::get_objects_of_user
	 * @ticket BBP3755
	 */
	public function test_term_lookup_cache_tracks_direct_relationship_changes() {
		global $wpdb;

		$strategy = new BBP_User_Engagements_Term();
		$user_id  = $this->factory->user->create();
		$forums   = $this->factory->forum->create_many( 2 );
		$user_key = '_bbp_subscription_user_id_' . $user_id;
		$tax_key  = '_bbp_subscription_post';

		$this->assertSame( array(), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
		$this->assertTrue( $strategy->add_user_to_object( $forums[0], $user_id, '_bbp_subscription' ) );
		$this->assertSame( array( $forums[0] ), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );

		$queries = $wpdb->num_queries;
		$this->assertSame( array( $forums[0] ), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
		$this->assertSame( $queries, $wpdb->num_queries );

		$this->assertNotWPError( wp_add_object_terms( $forums[1], $user_key, $tax_key ) );
		$this->assertEqualSets( $forums, $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
		$this->assertTrue( wp_remove_object_terms( $forums[0], $user_key, $tax_key ) );
		$this->assertSame( array( $forums[1] ), $strategy->get_objects_of_user( $user_id, '_bbp_subscription' ) );
	}

	/**
	 * @covers ::bbp_remove_all_user_subscriptions
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_bbp_remove_all_user_subscriptions_includes_hidden_topics_and_forums( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );

		bbp_add_user_subscription( $other_id, $posts['public_topic'] );

		// Topic queries for the user exclude the hidden forum.
		$this->set_current_user( $user_id );
		$this->assertContains( $posts['hidden_forum'], bbp_exclude_forum_ids( 'array' ) );

		$this->assertTrue( bbp_remove_all_user_subscriptions( $user_id ) );
		$this->assert_subscriptions( $user_id, $posts, false );
		$this->assertTrue( bbp_is_user_subscribed( $other_id, $posts['public_topic'] ) );

		// Nothing is left to remove.
		$this->assertFalse( bbp_remove_all_user_subscriptions( $user_id ) );
		$this->assert_subscriptions( $user_id, $posts, false );

		// Forum visibility rules apply to other queries again.
		$this->assertSame( 4, has_action( 'pre_get_posts', 'bbp_pre_get_posts_normalize_forum_visibility' ) );
	}

	/**
	 * @covers ::bbp_remove_all_user_subscriptions
	 * @ticket BBP3755
	 */
	public function test_bbp_remove_all_user_subscriptions_requires_a_user() {
		$this->assertFalse( bbp_remove_all_user_subscriptions( 0 ) );
	}

	/**
	 * @covers ::bbp_get_user_subscription_object_ids
	 * @ticket BBP3755
	 */
	public function test_lookup_requires_a_user() {
		$user_id = $this->factory->user->create();
		$this->create_subscriptions( $user_id );

		$this->assertSame( array(), bbp_get_user_subscription_object_ids( 0 ) );
		$this->assertFalse( bbp_has_user_subscriptions( 0 ) );
		$this->assertTrue( bbp_has_user_subscriptions( $user_id ) );
	}

	/**
	 * @covers ::bbp_remove_all_user_subscriptions
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_bulk_removal_includes_registered_post_types_and_taxonomies( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$post_type          = 'bbp_sub_post';
		$taxonomy           = 'bbp_sub_tax';
		$unsupported_type   = 'bbp_sub_plain';
		$unsupported_tax    = 'bbp_sub_plain_tax';

		register_post_type( $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );
		register_taxonomy( $taxonomy, $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );
		register_post_type( $unsupported_type, array( 'public' => true ) );
		register_taxonomy( $unsupported_tax, $unsupported_type, array( 'public' => true ) );

		try {
			$user_id    = $this->factory->user->create();
			$forum_id   = $this->factory->forum->create();
			$topic_id   = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
			$post_id    = $this->factory->post->create( array( 'post_type' => $post_type ) );
			$term_id    = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );
			$plain_post = $this->factory->post->create( array( 'post_type' => $unsupported_type ) );
			$plain_term = $this->factory->term->create( array( 'taxonomy' => $unsupported_tax ) );

			foreach ( array( $forum_id, $topic_id, $post_id, $plain_post ) as $object_id ) {
				bbp_add_user_subscription( $user_id, $object_id );
			}
			bbp_add_user_subscription( $user_id, $term_id, 'term' );
			bbp_add_user_subscription( $user_id, $plain_term, 'term' );

			$this->assertTrue( bbp_remove_all_user_subscriptions( $user_id ) );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $forum_id ) );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $topic_id ) );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $post_id ) );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $term_id, 'term' ) );
			$this->assertTrue( bbp_is_user_subscribed( $user_id, $plain_post ) );
			$this->assertTrue( bbp_is_user_subscribed( $user_id, $plain_term, 'term' ) );
		} finally {
			unregister_taxonomy( $taxonomy );
			unregister_taxonomy( $unsupported_tax );
			unregister_post_type( $post_type );
			unregister_post_type( $unsupported_type );
		}
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_removes_own_subscriptions() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );

		$this->set_current_user( $user_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

		$location = $this->run_handler();

		$this->assertSame( add_query_arg( 'subscriptions', 'removed', bbp_get_subscriptions_permalink( $user_id ) ), $location );
		$this->assertFalse( bbp_has_errors() );
		$this->assert_subscriptions( $user_id, $posts, false );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_handler_removes_topics_without_changing_forums( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );
		bbp_add_user_subscription( $other_id, $posts['public_topic'] );

		$this->set_current_user( $user_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ), array( 'post' => array( bbp_get_topic_post_type() ) ) );

		$this->assertSame( add_query_arg( 'subscriptions', 'removed', bbp_get_subscriptions_permalink( $user_id ) ), $this->run_handler() );
		$this->assertFalse( bbp_has_errors() );

		foreach ( $posts['topics'] as $topic_id ) {
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $topic_id ) );
		}

		foreach ( $posts['forums'] as $forum_id ) {
			$this->assertTrue( bbp_is_user_subscribed( $user_id, $forum_id ) );
		}

		$this->assertTrue( bbp_is_user_subscribed( $other_id, $posts['public_topic'] ) );
		$remaining = bbp_get_user_subscription_object_ids( $user_id );
		$this->assertSame( $posts['forums'], $remaining['post'] );
		$this->assertSame( array(), $remaining['term'] );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_handler_only_removes_selected_subtypes( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );
		$term_id = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );
		bbp_add_user_subscription( $user_id, $term_id, 'term' );

		$this->set_current_user( $user_id );
		$nonce = wp_create_nonce( 'remove-user-subscriptions_' . $user_id );

		$this->post_remove_all( $user_id, $nonce, array( 'post' => array( bbp_get_forum_post_type() ) ) );
		$this->assertNotSame( '', $this->run_handler() );
		foreach ( $posts['forums'] as $forum_id ) {
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $forum_id ) );
		}
		foreach ( $posts['topics'] as $topic_id ) {
			$this->assertTrue( bbp_is_user_subscribed( $user_id, $topic_id ) );
		}
		$this->assertTrue( bbp_is_user_subscribed( $user_id, $term_id, 'term' ) );

		$this->post_remove_all( $user_id, $nonce, array( 'term' => array( bbp_get_topic_tag_tax_id() ) ) );
		$this->assertNotSame( '', $this->run_handler() );
		$this->assertFalse( bbp_is_user_subscribed( $user_id, $term_id, 'term' ) );
		$this->assertTrue( bbp_is_user_subscribed( $user_id, $posts['public_topic'] ) );

		$this->post_remove_all( $user_id, $nonce );
		$this->assertNotSame( '', $this->run_handler() );
		$this->assertFalse( bbp_has_user_subscriptions( $user_id ) );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_requires_a_valid_selection() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );

		$this->set_current_user( $user_id );
		$nonce = wp_create_nonce( 'remove-user-subscriptions_' . $user_id );

		$this->post_remove_all( $user_id, $nonce, array() );
		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_selection' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );

		bbpress()->errors = new WP_Error();
		$this->post_remove_all( $user_id, $nonce, array( 'post' => array( 'post' ) ) );
		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_none' ), bbpress()->errors->get_error_codes() );
		$this->assertSame( 'message', bbpress()->errors->get_error_data( 'bbp_remove_user_subscriptions_none' ) );
		$this->assert_subscriptions( $user_id, $posts, true );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_reports_nothing_left_for_a_stale_subtype_selection() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );

		$this->set_current_user( $user_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ), array( 'post' => array( bbp_get_topic_post_type() ) ) );

		$this->assertNotSame( '', $this->run_handler() );
		$removals = did_action( 'bbp_remove_user_subscription' );
		$this->assertTrue( bbp_is_user_subscribed( $user_id, $posts['forums'][0] ) );
		$this->assertFalse( bbp_is_user_subscribed( $user_id, $posts['public_topic'] ) );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_none' ), bbpress()->errors->get_error_codes() );
		$this->assertSame( 'message', bbpress()->errors->get_error_data( 'bbp_remove_user_subscriptions_none' ) );
		$this->assertSame( $removals, did_action( 'bbp_remove_user_subscription' ) );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_reports_a_subscription_that_could_not_be_removed() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );
		$skipped = $posts['public_topic'];
		$filter  = function( $subscribed, $subscriber_id, $object_id ) use ( $skipped ) {
			return ( $skipped === $object_id ) ? false : $subscribed;
		};

		$this->set_current_user( $user_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );
		add_filter( 'bbp_is_user_subscribed', $filter, 10, 3 );

		try {
			$this->assertSame( '', $this->run_handler() );
		} finally {
			remove_filter( 'bbp_is_user_subscribed', $filter );
		}

		$this->assertSame( array( 'bbp_remove_user_subscriptions' ), bbpress()->errors->get_error_codes() );
		$this->assertTrue( bbp_is_user_subscribed( $user_id, $skipped ) );
		$this->assertFalse( bbp_is_user_subscribed( $user_id, $posts['forums'][0] ) );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_lets_an_administrator_remove_another_users_subscriptions() {
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );
		$admin    = $this->create_subscriptions( $admin_id );

		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		$this->set_current_user( $admin_id );
		$this->assertTrue( current_user_can( 'edit_user', $user_id ) );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

		$location = $this->run_handler();

		$this->assertSame( add_query_arg( 'subscriptions', 'removed', bbp_get_subscriptions_permalink( $user_id ) ), $location );
		$this->assertFalse( bbp_has_errors() );
		$this->assert_subscriptions( $user_id, $posts, false );

		// The administrator's own subscriptions are not changed.
		$this->assert_subscriptions( $admin_id, $admin, true );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_rejects_an_invalid_nonce() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );

		$this->set_current_user( $user_id );

		// Invalid nonce.
		$this->post_remove_all( $user_id, 'invalid' );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_nonce' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );

		// The profile shows the error even if an old success argument remains.
		$_GET['subscriptions'] = 'removed';
		add_filter( 'bbp_is_subscriptions', '__return_true' );
		ob_start();
		try {
			do_action( 'bbp_template_notices' );
		} finally {
			$notice = ob_get_clean();
			remove_filter( 'bbp_is_subscriptions', '__return_true' );
		}

		$this->assertStringContainsString( 'bbp-template-notice error', $notice );
		$this->assertStringContainsString( 'Are you sure you wanted to do that?', $notice );
		$this->assertStringNotContainsString( 'You have successfully unsubscribed.', $notice );

		// Nonce for another user.
		bbpress()->errors = new WP_Error();
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $other_id ) );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_nonce' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_rejects_a_user_without_permission() {
		$user_id     = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$attacker_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts       = $this->create_subscriptions( $user_id );

		// Logged in, with a valid nonce of their own.
		$this->set_current_user( $attacker_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_permission' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );

		// Nonce and permission errors are collected before any removal.
		bbpress()->errors = new WP_Error();
		$this->post_remove_all( $user_id, 'invalid' );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_nonce', 'bbp_remove_user_subscriptions_permission' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );

		// Logged out.
		bbpress()->errors = new WP_Error();
		$this->set_current_user( 0 );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_permission' ), bbpress()->errors->get_error_codes() );
		$this->assert_subscriptions( $user_id, $posts, true );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_does_nothing_without_subscriptions() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$removals = did_action( 'bbp_remove_user_subscription' );

		$this->set_current_user( $user_id );
		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

		// Other actions are ignored.
		$this->assertSame( '', $this->run_handler( 'bbp-update-user' ) );
		$this->assertFalse( bbp_has_errors() );

		$this->assertSame( '', $this->run_handler() );
		$this->assertSame( array( 'bbp_remove_user_subscriptions_none' ), bbpress()->errors->get_error_codes() );
		$this->assertSame( 'message', bbpress()->errors->get_error_data( 'bbp_remove_user_subscriptions_none' ) );
		$this->assertSame( $removals, did_action( 'bbp_remove_user_subscription' ) );
		$this->assertFalse( bbp_has_user_subscriptions( $user_id ) );
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_does_nothing_when_subscriptions_are_inactive() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );

		add_filter( 'bbp_is_subscriptions_active', '__return_false' );

		try {
			$this->set_current_user( $user_id );
			$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

			$this->assertSame( '', $this->run_handler() );
			$this->assertFalse( bbp_has_errors() );
			$this->assert_subscriptions( $user_id, $posts, true );
		} finally {
			remove_filter( 'bbp_is_subscriptions_active', '__return_false' );
		}
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_handler_clears_stored_subscriptions_for_a_disabled_subtype() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts   = $this->create_subscriptions( $user_id );

		$disable_topic_subscriptions = function( $active, $object_type, $object_subtype ) {
			return ( 'post' === $object_type && bbp_get_topic_post_type() === $object_subtype )
				? false
				: $active;
		};

		add_filter( 'bbp_is_subscription_subtype_active', $disable_topic_subscriptions, 10, 3 );

		try {
			$this->set_current_user( $user_id );
			$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );

			$this->assertNotSame( '', $this->run_handler() );
			$this->assertFalse( bbp_has_errors() );
			$this->assert_subscriptions( $user_id, $posts, false );
			$this->assertStringNotContainsString( 'bbp-remove-user-subscriptions', $this->get_subscriptions_template() );
		} finally {
			remove_filter( 'bbp_is_subscription_subtype_active', $disable_topic_subscriptions );
		}
	}

	/**
	 * @covers BBP_User_Engagements_Type_Post::get_supported_subtypes
	 * @covers BBP_User_Engagements_Type_Term::get_supported_subtypes
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @dataProvider data_engagement_strategies
	 * @ticket BBP3755
	 */
	public function test_handler_clears_subscriptions_after_registration_flags_are_disabled( $strategy ) {
		$this->strategy = new $strategy();
		add_filter( 'bbp_user_engagements_interface', array( $this, 'filter_engagements_interface' ) );

		$post_type = 'bbp_sub_off_post';
		$taxonomy  = 'bbp_sub_off_tax';
		register_post_type( $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );
		register_taxonomy( $taxonomy, $post_type, array( 'public' => true, 'bbp_subscriptions' => true ) );

		try {
			$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
			$post_id = $this->factory->post->create( array( 'post_type' => $post_type ) );
			$term_id = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );

			bbp_add_user_subscription( $user_id, $post_id );
			bbp_add_user_subscription( $user_id, $term_id, 'term' );

			$post_type_object = get_post_type_object( $post_type );
			$taxonomy_object  = get_taxonomy( $taxonomy );
			$post_type_object->bbp_subscriptions = false;
			$taxonomy_object->bbp_subscriptions  = false;

			$this->assertContains( $post_type, bbp_get_engagement_type( 'post' )->get_supported_subtypes( 'subscription' ) );
			$this->assertContains( $taxonomy, bbp_get_engagement_type( 'term' )->get_supported_subtypes( 'subscription' ) );

			$this->set_current_user( $user_id );
			$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );
			$html = $this->get_subscriptions_template();
			$this->assertStringContainsString( 'value="' . $post_type . '"', $html );
			$this->assertStringContainsString( 'value="' . $taxonomy . '"', $html );
			$this->assertNotSame( '', $this->run_handler() );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $post_id ) );
			$this->assertFalse( bbp_is_user_subscribed( $user_id, $term_id, 'term' ) );
		} finally {
			unregister_taxonomy( $taxonomy );
			unregister_post_type( $post_type );
		}
	}

	/**
	 * @covers ::bbp_remove_user_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_subscriptions_template_shows_the_form_only_with_subscriptions() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$other_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );

		bbpress()->displayed_user = get_userdata( $user_id );

		// Other users do not see the form.
		$this->set_current_user( $other_id );
		$this->assertStringNotContainsString( 'bbp-remove-user-subscriptions', $this->get_subscriptions_template() );

		// The displayed user sees the form, and its fields are accepted.
		$this->set_current_user( $user_id );
		$html = $this->get_subscriptions_template();

		$this->assertStringContainsString( 'id="bbp-unsubscribe"', $html );
		$this->assertStringContainsString( 'Unsubscribe From', $html );
		$this->assertStringContainsString( 'Everything', $html );
		$this->assertStringContainsString( 'Forums (2)', $html );
		$this->assertStringContainsString( 'Topics (3)', $html );
		$this->assertStringContainsString( 'name="bbp_subscription_subtypes[post][]"', $html );
		$this->assertMatchesRegularExpression( '/name="action"\s+value="bbp-remove-user-subscriptions"/', $html );
		$this->assertSame( 1, preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $nonce ) );

		$this->post_remove_all( $user_id, $nonce[1] );
		$this->assertNotSame( '', $this->run_handler() );
		$this->assert_subscriptions( $user_id, $posts, false );

		// No form without subscriptions.
		$this->assertStringNotContainsString( 'bbp-remove-user-subscriptions', $this->get_subscriptions_template() );
	}

	/**
	 * @covers BBP_User_Sub_Types_Query
	 * @covers ::bbp_has_user_subscription_choices
	 * @covers ::bbp_user_subscription_choices
	 * @covers ::bbp_the_user_subscription_choice
	 * @covers ::bbp_get_user_subscription_choice
	 * @ticket BBP3755
	 */
	public function test_subscription_choices_loop_exposes_values_and_rewinds() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$this->create_subscriptions( $user_id );

		$this->assertTrue( bbp_has_user_subscription_choices( $user_id ) );
		$choices = array();

		while ( bbp_user_subscription_choices() ) {
			bbp_the_user_subscription_choice();
			$choice = bbp_get_user_subscription_choice();

			$this->assertSame( $choice['object_type'], bbp_get_user_subscription_choice_object_type() );
			$this->assertSame( $choice['object_subtype'], bbp_get_user_subscription_choice_subtype() );
			$this->assertSame( $choice['label'], bbp_get_user_subscription_choice_label() );
			$this->assertSame( $choice['count'], bbp_get_user_subscription_choice_count() );
			$choices[ $choice['object_subtype'] ] = $choice['count'];
		}

		$this->assertSame( array( bbp_get_forum_post_type() => 2, bbp_get_topic_post_type() => 3 ), $choices );
		$this->assertFalse( bbp_get_user_subscription_choice() );
		$this->assertSame( '', bbp_get_user_subscription_choice_subtype() );
		$this->assertSame( '', bbp_get_user_subscription_choice_label() );
		$this->assertSame( 0, bbp_get_user_subscription_choice_count() );

		$this->assertTrue( bbp_user_subscription_choices() );
		bbp_the_user_subscription_choice();
		$this->assertSame( bbp_get_forum_post_type(), bbp_get_user_subscription_choice_subtype() );

		$empty_user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$this->assertFalse( bbp_has_user_subscription_choices( $empty_user_id ) );
		$this->assertFalse( bbp_user_subscription_choices() );
	}

	/**
	 * @covers ::bbp_subscriptions_handler
	 * @covers ::bbp_notice_user_subscriptions_success
	 * @ticket BBP3755
	 */
	public function test_single_unsubscribe_shows_a_success_notice_on_profile() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );
		$topic_id = $posts['public_topic'];

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		$_GET['object_id']       = $topic_id;
		$_GET['object_type']     = 'post';
		$_REQUEST['_wpnonce']    = wp_create_nonce( 'toggle-subscription_' . $topic_id );
		add_filter( 'bbp_is_subscriptions', '__return_true' );

		$location = $this->run_single_unsubscribe();

		$this->assertSame( add_query_arg( 'subscriptions', 'removed', bbp_get_subscriptions_permalink( $user_id ) ), $location );
		$this->assertFalse( bbp_is_user_subscribed( $user_id, $topic_id ) );

		$_GET['subscriptions'] = 'removed';
		$this->assertStringContainsString( 'You have successfully unsubscribed.', $this->get_notice() );
	}

	/**
	 * @covers ::bbp_subscriptions_handler
	 * @ticket BBP3755
	 */
	public function test_single_unsubscribe_shows_an_error_on_profile() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );
		$topic_id = $posts['public_topic'];

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		$_GET['object_id']       = $topic_id;
		$_GET['object_type']     = 'post';
		$_GET['subscriptions']   = 'removed';
		$_REQUEST['_wpnonce']    = 'invalid';
		add_filter( 'bbp_is_subscriptions', '__return_true' );

		$this->assertSame( '', $this->run_single_unsubscribe() );
		$this->assertTrue( bbp_is_user_subscribed( $user_id, $topic_id ) );

		ob_start();
		do_action( 'bbp_template_notices' );
		$notice = ob_get_clean();

		$this->assertStringContainsString( 'Are you sure you wanted to do that?', $notice );
		$this->assertStringNotContainsString( 'You have successfully unsubscribed.', $notice );
	}

	/**
	 * @covers ::bbp_get_user_subscribe_link
	 * @ticket BBP3755
	 */
	public function test_single_subscribe_link_reloads_the_profile_for_a_notice() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$posts    = $this->create_subscriptions( $user_id );
		$topic_id = $posts['public_topic'];

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );

		$link = bbp_get_user_subscribe_link( array( 'object_id' => $topic_id ) );
		$this->assertStringContainsString( 'id="subscription-toggle"', $link );

		add_filter( 'bbp_is_subscriptions', '__return_true' );
		$link = bbp_get_user_subscribe_link( array( 'object_id' => $topic_id ) );
		$this->assertStringNotContainsString( 'id="subscription-toggle"', $link );
		$this->assertStringContainsString( 'action=bbp_unsubscribe', html_entity_decode( $link ) );
	}

	/**
	 * @covers BBP_User_Engagements_Type_Post::get_subtype_label
	 * @covers BBP_User_Engagements_Type_Term::get_subtype_label
	 * @ticket BBP3755
	 */
	public function test_subscriptions_form_uses_registered_names() {
		$post_type = 'bbp_sub_guide';
		$taxonomy  = 'bbp_sub_collection';

		register_post_type( $post_type, array(
			'public'            => true,
			'labels'            => array( 'name' => 'Guides' ),
			'bbp_subscriptions' => true,
		) );
		register_taxonomy( $taxonomy, $post_type, array(
			'public'            => true,
			'labels'            => array( 'name' => 'Collections' ),
			'bbp_subscriptions' => true,
		) );

		try {
			$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
			$post_id = $this->factory->post->create( array( 'post_type' => $post_type ) );
			$term_id = $this->factory->term->create( array( 'taxonomy' => $taxonomy ) );
			bbp_add_user_subscription( $user_id, $post_id );
			bbp_add_user_subscription( $user_id, $term_id, 'term' );

			bbpress()->displayed_user = get_userdata( $user_id );
			$this->set_current_user( $user_id );
			$html = $this->get_subscriptions_template();

			$this->assertStringContainsString( 'Guides', $html );
			$this->assertStringContainsString( 'Collections', $html );
			$this->assertStringContainsString( 'value="' . $post_type . '"', $html );
			$this->assertStringContainsString( 'value="' . $taxonomy . '"', $html );
			$this->assertStringNotContainsString( 'post type and taxonomy', $html );
		} finally {
			unregister_taxonomy( $taxonomy );
			unregister_post_type( $post_type );
		}
	}

	/**
	 * @covers ::bbp_remove_all_user_subscriptions
	 * @ticket BBP3755
	 */
	public function test_subscriptions_template_shows_the_form_for_a_hidden_topic() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		bbp_add_user_subscription( $user_id, $topic_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		$this->set_current_user( $user_id );

		$this->assertStringContainsString( 'id="bbp-unsubscribe"', $this->get_subscriptions_template() );
	}

	/**
	 * @covers ::bbp_has_user_subscriptions
	 * @ticket BBP3755
	 */
	public function test_subscriptions_template_shows_the_form_for_a_term_only() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id = $this->factory->term->create( array( 'taxonomy' => bbp_get_topic_tag_tax_id() ) );

		bbp_add_user_subscription( $user_id, $term_id, 'term' );
		bbpress()->displayed_user = get_userdata( $user_id );
		$this->set_current_user( $user_id );

		$template = $this->get_subscriptions_template();
		$this->assertStringContainsString( 'id="bbp-unsubscribe"', $template );
		$this->assertStringContainsString( 'name="bbp_subscription_subtypes[term][]"', $template );
		$this->assertStringContainsString( 'value="' . bbp_get_topic_tag_tax_id() . '"', $template );

		$this->post_remove_all( $user_id, wp_create_nonce( 'remove-user-subscriptions_' . $user_id ) );
		$this->assertNotSame( '', $this->run_handler() );
		$this->assertFalse( bbp_is_user_subscribed( $user_id, $term_id, 'term' ) );
		$this->assertFalse( bbp_has_user_subscriptions( $user_id ) );
	}

	/**
	 * @covers ::bbp_notice_user_subscriptions_success
	 * @ticket BBP3755
	 */
	public function test_bbp_notice_user_subscriptions_success() {
		$message = 'You have successfully unsubscribed.';

		$_GET['subscriptions'] = 'removed';
		$this->assertSame( '', $this->get_notice() );

		add_filter( 'bbp_is_subscriptions', '__return_true' );
		$this->assertStringContainsString( $message, $this->get_notice() );

		$_GET['subscriptions'] = 'other';
		$this->assertSame( '', $this->get_notice() );

		$_GET['subscriptions'] = array( 'removed' );
		$this->assertSame( '', $this->get_notice() );
	}

	/**
	 * Render the user subscriptions template part.
	 *
	 * @return string
	 */
	private function get_subscriptions_template() {

		// The PHPUnit bootstrap leaves WP_USE_THEMES off; load located templates.
		$template_loader = function( $located, $template_name, $template_names, $template_locations, $load ) {
			if ( $load && $located ) {
				load_template( $located, false );
			}
		};
		add_action( 'bbp_locate_template', $template_loader, 10, 5 );

		ob_start();

		try {
			bbp_get_template_part( 'user', 'subscriptions' );
		} finally {
			$html = ob_get_clean();
			remove_action( 'bbp_locate_template', $template_loader, 10 );
		}

		return $html;
	}

	/**
	 * Render the success notice.
	 *
	 * @return string
	 */
	private function get_notice() {
		ob_start();
		bbp_notice_user_subscriptions_success();

		return trim( ob_get_clean() );
	}
}
