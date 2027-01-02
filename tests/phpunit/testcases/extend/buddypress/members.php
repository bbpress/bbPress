<?php

/**
 * BuddyPress Member Forum tests.
 *
 * @group extend
 * @group buddypress
 * @group members
 */
class BBP_Tests_Extend_BuddyPress_Members extends BBP_UnitTestCase {

	protected $bp_factory;
	protected $displayed_user;
	protected $current_action;
	protected $members;
	protected $old_get;
	protected $old_post;
	protected $old_request;
	protected $old_server;
	protected $old_errors;
	protected $network_user_managers = array();
	protected $intercepted_user_ids  = array();

	public function setUp(): void {
		parent::setUp();

		$this->displayed_user = isset( buddypress()->displayed_user )
			? buddypress()->displayed_user
			: null;
		$this->current_action = buddypress()->current_action;
		$this->members        = ( new ReflectionClass( 'BBP_BuddyPress_Members' ) )->newInstanceWithoutConstructor();
		$this->old_get        = $_GET;
		$this->old_post       = $_POST;
		$this->old_request    = $_REQUEST;
		$this->old_server     = $_SERVER;
		$this->old_errors     = bbpress()->errors;
		$home_url             = wp_parse_url( home_url( '/' ) );

		bbpress()->errors       = new WP_Error();
		$_SERVER['HTTP_HOST']   = $home_url['host'];
		$_SERVER['REQUEST_URI'] = $home_url['path'];

		if ( isset( $home_url['port'] ) ) {
			$_SERVER['HTTP_HOST']  .= ':' . $home_url['port'];
			$_SERVER['SERVER_PORT'] = $home_url['port'];
		}
	}

	public function tearDown(): void {
		foreach ( $this->network_user_managers as $user_id ) {
			get_userdata( $user_id )->remove_cap( 'manage_network_users' );
		}
		$this->network_user_managers = array();

		if ( null === $this->displayed_user ) {
			unset( buddypress()->displayed_user );
		} else {
			buddypress()->displayed_user = $this->displayed_user;
		}

		buddypress()->current_action = $this->current_action;
		$this->clear_user_forum_query_vars();
		$this->set_permalink_structure();
		$_GET              = $this->old_get;
		$_POST             = $this->old_post;
		$_REQUEST          = $this->old_request;
		$_SERVER           = $this->old_server;
		bbpress()->errors  = $this->old_errors;

		parent::tearDown();
	}

	/**
	 * BuddyPress member tabs need their route fields in plain-permalink GET forms.
	 *
	 * @covers ::bbp_search_form_profile_fields
	 */
	public function test_profile_search_preserves_plain_buddypress_member_route() {
		$member     = $this->factory->user->create_and_get();
		$wp_query   = bbp_get_wp_query();
		$query_vars = $wp_query->query_vars;
		$rewrite   = buddypress()->members->rewrite_ids;

		$this->set_permalink_structure();
		buddypress()->displayed_user = (object) array( 'id' => $member->ID );

		try {
			foreach ( array(
				'directory'             => 1,
				'single_item'           => $member->user_nicename,
				'single_item_component' => 'forums',
				'single_item_action'    => bbp_get_user_subscriptions_slug()
			) as $part => $value ) {
				$wp_query->query_vars[ $rewrite[ $part ] ] = $value;
			}

			$this->assertTrue( bp_is_user() );
			$this->assertTrue( bbp_is_single_user() );
			$this->assertFalse( bbp_use_pretty_urls() );

			ob_start();
			bbp_search_form_profile_fields();
			$output = ob_get_clean();

			$this->assertStringContainsString( 'name="' . $rewrite['directory'] . '" value="1"', $output );
			$this->assertStringContainsString( 'name="' . $rewrite['single_item'] . '" value="' . $member->user_nicename . '"', $output );
			$this->assertStringContainsString( 'name="' . $rewrite['single_item_component'] . '" value="forums"', $output );
			$this->assertStringContainsString( 'name="' . $rewrite['single_item_action'] . '" value="' . bbp_get_user_subscriptions_slug() . '"', $output );
		} finally {
			$wp_query->query_vars = $query_vars;
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_profile_url
	 * @covers ::BBP_BuddyPress_Members::get_topics_created_url
	 */
	public function test_invalid_buddypress_profile_url_is_unavailable() {
		$user    = $this->factory->user->create_and_get();
		$members = bbpress()->extend->buddypress->members;
		$hook    = function_exists( 'bp_members_get_user_url' )
			? 'bp_members_get_user_url'
			: 'bp_core_get_user_domain';
		$filter  = static function () {
			return array( 'invalid' );
		};
		add_filter( $hook, $filter );

		try {
			$this->assertFalse( $members->get_user_profile_url( $user->ID ) );
			$this->assertFalse( $members->get_topics_created_url( $user->ID ) );
		} finally {
			remove_filter( $hook, $filter );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_profile_url
	 */
	public function test_buddypress_profile_url_uses_forums_component_route() {
		$user      = $this->factory->user->create_and_get();
		$component = bbpress()->extend->buddypress;
		$old_slug  = $component->slug;

		try {
			$this->set_permalink_structure( '/%postname%/' );
			$component->slug = 'community-forums';
			$expected = function_exists( 'bp_members_get_user_url' )
				? bp_members_get_user_url( $user->ID, array( 'single_item_component' => $component->slug ) )
				: trailingslashit( bp_core_get_user_domain( $user->ID ) . $component->slug );

			$this->assertStringContainsString( 'community-forums', $expected );
			$this->assertSame( $expected, bbp_get_user_profile_url( $user->ID ) );

			if ( function_exists( 'bp_members_get_user_url' ) ) {
				$this->set_permalink_structure();
				$this->assertSame( bp_members_get_user_url( $user->ID, array( 'single_item_component' => $component->slug ) ), bbp_get_user_profile_url( $user->ID ) );

				$path_chunks = null;
				$filter      = static function( $url, $user_id, $user_slug, $chunks ) use ( &$path_chunks ) {
					$path_chunks = $chunks;
					return home_url( '/custom-forums-profile/' );
				};
				add_filter( 'bp_members_get_user_url', $filter, 10, 4 );

				try {
					$this->assertSame( home_url( '/custom-forums-profile/' ), bbp_get_user_profile_url( $user->ID ) );
					$this->assertSame( $component->slug, $path_chunks['single_item_component'] );
				} finally {
					remove_filter( 'bp_members_get_user_url', $filter, 10 );
				}
			}
		} finally {
			$component->slug = $old_slug;
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_topics_created_url
	 * @covers ::BBP_BuddyPress_Members::get_replies_created_url
	 * @covers ::BBP_BuddyPress_Members::get_engagements_permalink
	 * @covers ::BBP_BuddyPress_Members::get_mentions_permalink
	 * @covers ::BBP_BuddyPress_Members::get_favorites_permalink
	 * @covers ::BBP_BuddyPress_Members::get_subscriptions_permalink
	 */
	public function test_buddypress_forum_sections_use_member_routes() {
		$user      = $this->factory->user->create_and_get();
		$component = bbpress()->extend->buddypress;
		$sections  = array(
			'bbp_get_user_topics_created_url'  => bbp_get_topic_archive_slug(),
			'bbp_get_user_replies_created_url' => bbp_get_reply_archive_slug(),
			'bbp_get_user_engagements_url'     => bbp_get_user_engagements_slug(),
			'bbp_get_user_mentions_url'        => bbp_get_user_mentions_slug(),
			'bbp_get_favorites_permalink'      => bbp_get_user_favorites_slug(),
			'bbp_get_subscriptions_permalink'  => bbp_get_user_subscriptions_slug(),
		);

		foreach ( array( '/%postname%/', '' ) as $permalink_structure ) {
			$this->set_permalink_structure( $permalink_structure );

			foreach ( $sections as $getter => $slug ) {
				$url = $getter( $user->ID );
				if ( $permalink_structure || ! function_exists( 'bp_members_get_user_url' ) ) {
					$this->assertStringEndsWith( "/{$user->user_nicename}/{$component->slug}/{$slug}/", $url, $getter );
				} else {
					$rewrite = buddypress()->members->rewrite_ids;
					parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
					$this->assertSame( $user->user_nicename, $query[ $rewrite['single_item'] ], $getter );
					$this->assertSame( $component->slug, $query[ $rewrite['single_item_component'] ], $getter );
					$this->assertSame( $slug, $query[ $rewrite['single_item_action'] ], $getter );
				}
			}
		}
	}

	/**
	 * User URL argument capture must preserve BuddyPress interception.
	 */
	public function test_user_url_interception_preserves_resolved_buddypress_users() {
		$user      = $this->factory->user->create_and_get();
		$displayed = bbpress()->displayed_user;
		$query     = bbpress()->user_query;
		$members   = bbpress()->extend->buddypress->members;
		$getters   = array(
			'bbp_get_user_profile_url'         => 'get_user_profile_url',
			'bbp_get_user_topics_created_url'  => 'get_topics_created_url',
			'bbp_get_user_replies_created_url' => 'get_replies_created_url',
			'bbp_get_user_engagements_url'     => 'get_engagements_permalink',
			'bbp_get_user_mentions_url'        => 'get_mentions_permalink',
			'bbp_get_favorites_permalink'      => 'get_favorites_permalink',
			'bbp_get_subscriptions_permalink'  => 'get_subscriptions_permalink',
		);

		bbpress()->displayed_user = $user;
		bbpress()->user_query     = new BBP_User_Query();

		try {
			foreach ( array( '/%postname%/', '' ) as $structure ) {
				$this->set_permalink_structure( $structure );

				foreach ( $getters as $getter => $method ) {
					$hook                       = str_replace( 'bbp_', 'bbp_pre_', $getter );
					$expected                   = $members->$method( $user->ID );
					$this->intercepted_user_ids = array();
					add_filter( $hook, array( $this, 'record_intercepted_user_id' ), 9 );

					try {
						$this->assertNotEmpty( $expected, $getter );
						$this->assertSame( $expected, $getter(), $getter );
						$this->assertSame( $expected, $getter( 0 ), $getter );
						$this->assertSame( $expected, $getter( null ), $getter );
						$this->assertSame( $expected, $getter( (string) $user->ID ), $getter );
						$this->assertSame( array_fill( 0, 4, $user->ID ), $this->intercepted_user_ids, $getter );
					} finally {
						remove_filter( $hook, array( $this, 'record_intercepted_user_id' ), 9 );
					}
				}
			}
		} finally {
			bbpress()->displayed_user = $displayed;
			bbpress()->user_query     = $query;
		}
	}

	/** Record the resolved user without replacing BuddyPress's URL callback. */
	public function record_intercepted_user_id( $user_id ) {
		$this->intercepted_user_ids[] = $user_id;
		return $user_id;
	}

	/**
	 * @covers ::bbp_get_user_profile_edit_url
	 */
	public function test_profile_editor_is_outside_the_forum_component() {
		$user = $this->factory->user->create_and_get();
		buddypress()->displayed_user = (object) array( 'id' => $user->ID, 'userdata' => $user );

		foreach ( array( '/%postname%/', '' ) as $structure ) {
			$this->set_permalink_structure( $structure );
			$expected = function_exists( 'bp_members_get_user_url' )
				? bp_members_get_user_url( $user->ID, bp_members_get_path_chunks( array( bp_get_profile_slug(), 'edit' ) ) )
				: trailingslashit( bp_core_get_user_domain( $user->ID ) . bp_get_profile_slug() . '/edit' );
			$this->assertSame( $expected, bbp_get_user_profile_edit_url() );
			$this->assertSame( $expected, bbp_get_user_profile_edit_url( $user->ID ) );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_edit_profile_url
	 */
	public function test_profile_editor_without_extended_profiles_uses_wordpress() {
		$user_id = $this->factory->user->create();
		$this->set_current_user( $user_id );
		$disable_xprofile = static function( $active, $component ) {
			return 'xprofile' === $component ? false : $active;
		};
		add_filter( 'bp_is_active', $disable_xprofile, 10, 2 );

		try {
			$this->assertNotEmpty( get_edit_user_link( $user_id ) );
			$this->assertSame( get_edit_user_link( $user_id ), bbp_get_user_profile_edit_url( $user_id ) );
		} finally {
			remove_filter( 'bp_is_active', $disable_xprofile, 10 );
			$this->set_current_user( 0 );
		}
	}

	/**
	 * @covers ::BBP_Forums_Component::setup_nav
	 */
	public function test_member_navigation_uses_the_displayed_members_plain_routes() {
		$user      = $this->factory->user->create_and_get();
		$component = clone bbpress()->extend->buddypress;
		$old_nav   = buddypress()->members->nav;

		$this->set_permalink_structure();
		$this->set_current_user( $this->factory->user->create() );
		buddypress()->displayed_user = (object) array( 'id' => $user->ID, 'userdata' => $user );
		buddypress()->members->nav   = new BP_Core_Nav( $user->ID );
		$component->main_nav         = array();

		try {
			$component->setup_nav();
			$items = buddypress()->members->nav->get_secondary( array( 'parent_slug' => $component->slug ) );
			$links = wp_list_pluck( $items, 'link', 'slug' );
			$this->assertSame( bbp_get_user_topics_created_url( $user->ID ), $links[ bbp_get_topic_archive_slug() ] );
			$this->assertSame( bbp_get_favorites_permalink( $user->ID ), $links[ bbp_get_user_favorites_slug() ] );
			$this->assertArrayNotHasKey( bbp_get_user_subscriptions_slug(), $links );
		} finally {
			buddypress()->members->nav = $old_nav;
			$this->set_current_user( 0 );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_profile_url
	 * @covers ::BBP_BuddyPress_Members::get_favorites_permalink
	 * @covers ::BBP_BuddyPress_Members::get_subscriptions_permalink
	 */
	public function test_buddypress_forum_url_filter_can_override_one_section() {
		$user      = $this->factory->user->create_and_get();
		$favorites = bbp_get_user_favorites_slug();
		$custom    = home_url( '/custom-favorites/' );
		$observed  = array();
		$filter    = static function( $url, $user_id, $slug, $component_slug ) use ( $favorites, $custom, &$observed ) {
			$observed[ $slug ] = array( $user_id, $component_slug );
			return $slug === $favorites ? $custom : $url;
		};
		add_filter( 'bbp_buddypress_member_forum_url', $filter, 10, 4 );

		try {
			$this->assertSame( $custom, bbp_get_favorites_permalink( $user->ID ) );
			$this->assertNotSame( $custom, bbp_get_subscriptions_permalink( $user->ID ) );
			$this->assertNotSame( $custom, bbp_get_user_profile_url( $user->ID ) );
			$this->assertSame( array( $user->ID, bbpress()->extend->buddypress->slug ), $observed[ $favorites ] );
			$this->assertArrayHasKey( '', $observed );
		} finally {
			remove_filter( 'bbp_buddypress_member_forum_url', $filter, 10 );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_profile_url
	 * @covers ::BBP_BuddyPress_Members::get_favorites_permalink
	 */
	public function test_profile_links_use_the_displayed_member() {
		$displayed = $this->factory->user->create_and_get();
		$logged_in = $this->factory->user->create_and_get();
		$this->set_current_user( $logged_in->ID );
		buddypress()->displayed_user = (object) array( 'id' => $displayed->ID, 'userdata' => $displayed );

		$this->assertSame( $displayed->ID, bp_displayed_user_id() );
		$this->assertSame( $displayed->ID, bbp_get_user_id() );

		$getters = array(
			'bbp_get_user_profile_url',
			'bbp_get_user_topics_created_url',
			'bbp_get_user_replies_created_url',
			'bbp_get_user_engagements_url',
			'bbp_get_user_mentions_url',
			'bbp_get_favorites_permalink',
			'bbp_get_subscriptions_permalink',
		);

		foreach ( $getters as $getter ) {
			$displayed_url = $getter( $displayed->ID );
			$this->assertNotFalse( $displayed_url, $getter );
			$this->assertSame( $displayed_url, $getter(), $getter );
			$this->assertSame( $displayed_url, $getter( 0 ), $getter );
			$this->assertNotSame( $getter( $logged_in->ID ), $displayed_url, $getter );
		}
	}

	/**
	 * @covers ::BBP_Forums_Component::setup_admin_bar
	 */
	public function test_buddypress_admin_bar_uses_filtered_forum_routes() {
		$user          = $this->factory->user->create_and_get( array( 'role' => bbp_get_participant_role() ) );
		$displayed     = $this->factory->user->create_and_get();
		$component     = bbpress()->extend->buddypress;
		$old_admin_bar = $GLOBALS['wp_admin_bar'] ?? null;
		$old_menu      = $component->admin_menu;
		$custom        = home_url( '/custom-favorites/' );
		$filter        = static function( $url, $user_id, $slug ) use ( $custom ) {
			return bbp_get_user_favorites_slug() === $slug ? $custom : $url;
		};
		$deny_spectate = static function( $allcaps ) {
			$allcaps['spectate'] = false;
			return $allcaps;
		};

		$this->set_current_user( $user->ID );
		buddypress()->displayed_user = (object) array( 'id' => $displayed->ID, 'userdata' => $displayed );
		$this->set_permalink_structure();
		$GLOBALS['wp_admin_bar'] = new class {
			public function add_node( $node ) {}
		};
		add_filter( 'bbp_buddypress_member_forum_url', $filter, 10, 3 );

		try {
			$component->setup_admin_bar();
			$links = wp_list_pluck( $component->admin_menu, 'href', 'id' );

			$this->assertSame( bbp_get_user_profile_url( $user->ID ), $links['my-account-forums'] );
			$this->assertNotSame( bbp_get_user_profile_url( $displayed->ID ), $links['my-account-forums'] );
			$this->assertSame( bbp_get_user_topics_created_url( $user->ID ), $links['my-account-forums-topics'] );
			$this->assertSame( bbp_get_user_mentions_url( $user->ID ), $links['my-account-forums-mentions'] );
			$this->assertSame( $custom, $links['my-account-forums-favorites'] );
			$this->assertSame( bbp_get_subscriptions_permalink( $user->ID ), $links['my-account-forums-subscriptions'] );

			add_filter( 'user_has_cap', $deny_spectate );
			$this->assertFalse( bbp_current_user_can_view_mentions( $user->ID ) );
			$component->setup_admin_bar();
			$this->assertArrayNotHasKey( 'my-account-forums-mentions', wp_list_pluck( $component->admin_menu, 'href', 'id' ) );
		} finally {
			remove_filter( 'user_has_cap', $deny_spectate );
			remove_filter( 'bbp_buddypress_member_forum_url', $filter, 10 );
			$GLOBALS['wp_admin_bar'] = $old_admin_bar;
			$component->admin_menu   = $old_menu;
			$this->set_current_user( 0 );
		}
	}

	/**
	 * @covers ::bbp_get_displayed_user_id
	 */
	public function test_buddypress_profile_during_bbpress_user_loop() {
		$bbp           = bbpress();
		$old_query     = $bbp->user_query;
		$old_displayed = $bbp->displayed_user;
		$member        = $this->factory->user->create_and_get();
		$loop_id       = $this->factory->user->create();

		try {
			$bbp->displayed_user         = new WP_User();
			buddypress()->displayed_user = (object) array( 'id' => $member->ID, 'userdata' => $member );

			$this->assertSame( $member->ID, bbp_get_displayed_user_id() );
			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			$this->assertSame( $loop_id, bbp_get_user_id() );
			$this->assertSame( $member->ID, bbp_get_displayed_user_id() );
		} finally {
			$bbp->user_query     = $old_query;
			$bbp->displayed_user = $old_displayed;
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::get_user_profile_url
	 * @covers ::BBP_BuddyPress_Members::get_topics_created_url
	 * @covers ::BBP_Forums_Component::setup_admin_bar
	 */
	public function test_non_root_blog_uses_bbpress_profile_urls() {
		$user              = $this->factory->user->create_and_get();
		$component         = bbpress()->extend->buddypress;
		$old_admin_bar     = $GLOBALS['wp_admin_bar'] ?? null;
		$old_menu          = $component->admin_menu;
		$buddy_profile_url = function_exists( 'bp_members_get_user_url' )
			? bp_members_get_user_url( $user->ID, array( 'single_item_component' => $component->slug ) )
			: trailingslashit( bp_core_get_user_domain( $user->ID ) . $component->slug );

		$this->assertTrue( bp_is_root_blog() );
		$this->assertSame( 10, has_filter( 'bbp_pre_get_user_profile_url', array( bbpress()->extend->buddypress->members, 'get_user_profile_url' ) ) );
		$this->assertSame( $buddy_profile_url, bbp_get_user_profile_url( $user->ID ) );

		$blog = is_multisite() ? $this->factory->blog->create() : 0;
		$filtered_user_id = null;
		$observe_user_id = function( $user_id ) use ( &$filtered_user_id ) {
			$filtered_user_id = $user_id;
			return $user_id;
		};
		$settings_was_active = isset( buddypress()->active_components['settings'] );
		$settings_value      = $settings_was_active ? buddypress()->active_components['settings'] : null;
		buddypress()->active_components['settings'] = 1;

		if ( $blog ) {
			switch_to_blog( $blog );
		} else {
			add_filter( 'bp_is_root_blog', '__return_false' );
		}
		add_filter( 'bbp_pre_get_user_profile_url', $observe_user_id, 11 );

		try {
			$this->set_permalink_structure( '/%postname%/' );
			buddypress()->displayed_user = (object) array( 'id' => $user->ID, 'userdata' => $user );
			$profile_url = home_url( '/forums/users/' . $user->user_nicename . '/' );
			$settings_url = home_url( '/forums/settings/' );

			$this->assertFalse( bp_is_root_blog() );
			$this->assertTrue( bp_is_active( 'settings' ) );
			$this->assertSame( $profile_url, bbp_get_user_profile_url( $user->ID ) );
			$this->assertSame( $profile_url, bbp_get_user_profile_url() );
			$this->assertSame( $profile_url . 'edit/', bbp_get_user_profile_edit_url() );
			$this->assertSame( $user->ID, $filtered_user_id );
			$this->assertSame( $profile_url . 'topics/', bbp_get_user_topics_created_url( $user->ID ) );
			$this->assertSame( $profile_url . 'favorites/', bbp_get_favorites_permalink( $user->ID ) );
			$this->assertSame( $profile_url . 'subscriptions/', bbp_get_subscriptions_permalink( $user->ID ) );
			$this->assertSame( $settings_url, $this->members->mention_email_settings_url( $settings_url, $user->ID ) );

			$this->set_current_user( $user->ID );
			$GLOBALS['wp_admin_bar'] = new class {
				public function add_node( $node ) {}
			};
			$component->setup_admin_bar();
			$links = wp_list_pluck( $component->admin_menu, 'href', 'id' );

			$this->assertSame( $profile_url, $links['my-account-forums'] );
			$this->assertSame( $profile_url . 'topics/', $links['my-account-forums-topics'] );
			$this->assertSame( $profile_url . 'replies/', $links['my-account-forums-replies'] );
			if ( bbp_is_favorites_active() ) {
				$this->assertSame( $profile_url . 'favorites/', $links['my-account-forums-favorites'] );
			}
			if ( bbp_is_subscriptions_active() ) {
				$this->assertSame( $profile_url . 'subscriptions/', $links['my-account-forums-subscriptions'] );
			}
		} finally {
			$GLOBALS['wp_admin_bar'] = $old_admin_bar;
			$component->admin_menu   = $old_menu;
			$this->set_current_user( 0 );
			if ( $settings_was_active ) {
				buddypress()->active_components['settings'] = $settings_value;
			} else {
				unset( buddypress()->active_components['settings'] );
			}
			remove_filter( 'bbp_pre_get_user_profile_url', $observe_user_id, 11 );
			if ( $blog ) {
				restore_current_blog();
			} else {
				remove_filter( 'bp_is_root_blog', '__return_false' );
			}
		}
	}

	/**
	 * @dataProvider profile_sections
	 * @covers ::BBP_BuddyPress_Members::set_member_forum_query_vars
	 */
	public function test_sets_query_var_for_another_members_profile( $slug_callback, $query_var ) {
		$displayed_user_id = $this->factory->user->create();
		$logged_in_user_id = $this->factory->user->create();

		$this->set_current_user( $logged_in_user_id );
		buddypress()->displayed_user = (object) array( 'id' => $displayed_user_id );
		buddypress()->current_action = call_user_func( $slug_callback );

		$this->assertFalse( bp_is_my_profile() );
		$this->assertSame( $logged_in_user_id, bp_loggedin_user_id() );
		$this->members->set_member_forum_query_vars();

		$this->assertTrue( bbp_get_wp_query()->$query_var );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::set_member_forum_query_vars
	 * @covers ::bbp_get_topics_pagination_base
	 */
	public function test_anonymous_topics_pagination_uses_displayed_members_section() {
		$this->set_anonymous_member_section( 'bbp_get_topic_archive_slug' );
		$this->set_permalink_structure( '/%postname%/' );

		$topics_url = function () {
			return 'https://example.org/members/target/forums/topics/';
		};

		add_filter( 'bbp_pre_get_user_topics_created_url', $topics_url, 99 );
		try {
			$this->members->set_member_forum_query_vars();

			$this->assertSame(
				'https://example.org/members/target/forums/topics/page/%#%/',
				bbp_get_topics_pagination_base()
			);
		} finally {
			remove_filter( 'bbp_pre_get_user_topics_created_url', $topics_url, 99 );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::set_member_forum_query_vars
	 * @covers ::bbp_get_replies_pagination_base
	 */
	public function test_anonymous_replies_pagination_uses_displayed_members_section() {
		$this->set_anonymous_member_section( 'bbp_get_reply_archive_slug' );
		$this->set_permalink_structure( '/%postname%/' );

		$replies_url = function () {
			return 'https://example.org/members/target/forums/replies/';
		};

		add_filter( 'bbp_pre_get_user_replies_created_url', $replies_url, 99 );
		try {
			$this->members->set_member_forum_query_vars();

			$this->assertSame(
				'https://example.org/members/target/forums/replies/page/%#%/',
				bbp_get_replies_pagination_base()
			);
		} finally {
			remove_filter( 'bbp_pre_get_user_replies_created_url', $replies_url, 99 );
		}
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::set_member_forum_query_vars
	 */
	public function test_ignores_non_user_pages() {
		unset( buddypress()->displayed_user );
		buddypress()->current_action = bbp_get_topic_archive_slug();

		$this->members->set_member_forum_query_vars();

		$this->assertFalse( isset( bbp_get_wp_query()->bbp_is_single_user_topics ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::setup_actions
	 */
	public function test_member_engagement_handler_is_registered_on_buddypress_actions() {
		$members = bbpress()->extend->buddypress->members;

		$this->assertSame( 1, has_action( 'bp_actions', array( $members, 'engagements_handler' ) ) );
		$this->assertFalse( has_action( 'bp_actions', 'bbp_favorites_handler' ) );
		$this->assertFalse( has_action( 'bp_actions', 'bbp_subscriptions_handler' ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::notification_settings
	 */
	public function test_notification_settings_use_buddypress_table_markup() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		$this->set_current_user( $user_id );
		buddypress()->displayed_user = (object) array( 'id' => $user_id );
		$forum_type = 'subscriptions:post:' . bbp_get_forum_post_type();
		bbp_update_user_notification_preferences( $user_id, array( 'mentions' => true, $forum_type => false ) );

		ob_start();
		$this->members->notification_settings();
		$html = ob_get_clean();

		$document = new DOMDocument();
		$document->loadHTML( $html );
		$xpath = new DOMXPath( $document );

		$this->assertSame( 1, $xpath->query( '//table[@id="bbpress-notification-settings" and contains(concat(" ", normalize-space(@class), " "), " notification-settings ")]' )->length );
		$this->assertSame( count( bbp_get_notification_types() ), $xpath->query( '//table[@id="bbpress-notification-settings"]/tbody/tr' )->length );
		$this->assertSame( 'Forum emails', $xpath->evaluate( 'string(//table[@id="bbpress-notification-settings"]//th[@class="title"])' ) );
		$this->assertSame( 'Mentions', $xpath->evaluate( 'string(//tr[@id="bbpress-notification-settings-mentions"]/td[2])' ) );
		$this->assertSame( 1, $xpath->query( '//input[@id="bbp-notification-mentions-yes" and @checked]' )->length );
		$this->assertSame( 1, $xpath->query( '//input[@id="bbp-notification-' . $forum_type . '-no" and @checked]' )->length );
		$this->assertSame( 1, $xpath->query( '//tr[@id="bbpress-notification-settings-' . $forum_type . '"]/td[@class="yes default"]/span[text()="On"]' )->length );
		$this->assertSame( 1, $xpath->query( '//tr[@id="bbpress-notification-settings-mentions"]/td[@class="yes default"]/span[text()="Off"]' )->length );
		$this->assertSame( 1, $xpath->query( '//input[@name="_bbp_notification_nonce"]' )->length );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::notification_settings
	 */
	public function test_notification_settings_do_not_render_for_another_member() {
		$user_id      = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$displayed_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );

		$this->set_current_user( $user_id );
		buddypress()->displayed_user = (object) array( 'id' => $displayed_id );

		ob_start();
		$this->members->notification_settings();
		$html = ob_get_clean();

		$this->assertSame( '', trim( $html ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::save_notification_settings
	 */
	public function test_notification_settings_save_explicit_and_default_choices() {
		$user_id = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_type = 'subscriptions:post:' . bbp_get_forum_post_type();

		$this->set_current_user( $user_id );
		buddypress()->displayed_user = (object) array( 'id' => $user_id );

		$_POST['_bbp_notification_nonce']      = wp_create_nonce( 'bbp-notification-preferences-' . $user_id );
		$_POST['bbp_notification_preferences'] = array(
			'mentions'      => 'yes',
			$forum_type     => 'no'
		);

		$this->members->save_notification_settings();
		$this->assertSame( array( 'mentions' => true, $forum_type => false ), get_user_meta( $user_id, '_bbp_notification_preferences', true ) );

		$_POST['bbp_notification_preferences'] = array(
			'mentions'      => 'default',
			$forum_type     => 'default'
		);

		$this->members->save_notification_settings();
		$this->assertFalse( metadata_exists( 'user', $user_id, '_bbp_notification_preferences' ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::engagements_handler
	 * @covers ::bbp_subscriptions_handler
	 */
	public function test_member_subscription_can_be_removed_from_buddypress_profile() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();

		$this->set_current_user( $user_id );
		buddypress()->displayed_user = (object) array( 'id' => $user_id );
		buddypress()->current_action = bbp_get_user_subscriptions_slug();
		$this->assertTrue( bbp_add_user_subscription( $user_id, $forum_id ) );

		$_GET['action']        = 'bbp_unsubscribe';
		$_GET['object_id']     = $forum_id;
		$_GET['object_type']   = 'post';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'toggle-subscription_post_' . $forum_id );

		$this->submit_member_engagement();

		$this->assertFalse( bbp_is_user_subscribed( $user_id, $forum_id ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::engagements_handler
	 * @covers ::bbp_favorites_handler
	 */
	public function test_member_favorite_can_be_removed_from_buddypress_profile() {
		$user_id  = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		$this->set_current_user( $user_id );
		buddypress()->displayed_user = (object) array( 'id' => $user_id );
		buddypress()->current_action = bbp_get_user_favorites_slug();
		$this->assertTrue( bbp_add_user_favorite( $user_id, $topic_id ) );

		$_GET['action']        = 'bbp_favorite_remove';
		$_GET['object_id']     = $topic_id;
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'toggle-favorite_' . $topic_id );

		$this->submit_member_engagement();

		$this->assertFalse( bbp_is_user_favorite( $user_id, $topic_id ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::engagements_handler
	 * @covers ::bbp_subscriptions_handler
	 */
	public function test_keymaster_removes_displayed_members_subscription_from_buddypress_profile() {
		$keymaster_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$member_id    = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id     = $this->factory->forum->create();

		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		$this->grant_manage_network_users_on_multisite( $keymaster_id );
		$this->set_current_user( $keymaster_id );
		buddypress()->displayed_user = (object) array( 'id' => $member_id );
		buddypress()->current_action = bbp_get_user_subscriptions_slug();
		$this->assertTrue( bbp_add_user_subscription( $keymaster_id, $forum_id ) );
		$this->assertTrue( bbp_add_user_subscription( $member_id, $forum_id ) );

		$_GET['action']        = 'bbp_unsubscribe';
		$_GET['object_id']     = $forum_id;
		$_GET['object_type']   = 'post';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'toggle-subscription_post_' . $forum_id );

		$this->submit_member_engagement();

		$this->assertTrue( bbp_is_user_subscribed( $keymaster_id, $forum_id ) );
		$this->assertFalse( bbp_is_user_subscribed( $member_id, $forum_id ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::engagements_handler
	 * @covers ::bbp_favorites_handler
	 */
	public function test_keymaster_removes_displayed_members_favorite_from_buddypress_profile() {
		$keymaster_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$member_id    = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$forum_id     = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		$this->grant_manage_network_users_on_multisite( $keymaster_id );
		$this->set_current_user( $keymaster_id );
		buddypress()->displayed_user = (object) array( 'id' => $member_id );
		buddypress()->current_action = bbp_get_user_favorites_slug();
		$this->assertTrue( bbp_add_user_favorite( $keymaster_id, $topic_id ) );
		$this->assertTrue( bbp_add_user_favorite( $member_id, $topic_id ) );

		$_GET['action']        = 'bbp_favorite_remove';
		$_GET['object_id']     = $topic_id;
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'toggle-favorite_' . $topic_id );

		$this->submit_member_engagement();

		$this->assertTrue( bbp_is_user_favorite( $keymaster_id, $topic_id ) );
		$this->assertFalse( bbp_is_user_favorite( $member_id, $topic_id ) );
	}

	/**
	 * @covers ::BBP_BuddyPress_Members::engagements_handler
	 */
	public function test_member_engagement_handler_rejects_array_action() {
		$_GET['action'] = array( 'bbp_unsubscribe' );

		$this->assertNull( bbpress()->extend->buddypress->members->engagements_handler() );
		$this->assertFalse( bbp_has_errors() );
	}

	public function profile_sections() {
		return array(
			'topics'        => array( 'bbp_get_topic_archive_slug',       'bbp_is_single_user_topics'      ),
			'replies'       => array( 'bbp_get_reply_archive_slug',       'bbp_is_single_user_replies'     ),
			'engagements'   => array( 'bbp_get_user_engagements_slug',    'bbp_is_single_user_engagements' ),
			'favorites'     => array( 'bbp_get_user_favorites_slug',      'bbp_is_single_user_favs'        ),
			'subscriptions' => array( 'bbp_get_user_subscriptions_slug',  'bbp_is_single_user_subs'        ),
		);
	}

	private function set_anonymous_member_section( $slug_callback ) {
		$this->set_current_user( 0 );
		buddypress()->displayed_user = (object) array( 'id' => $this->factory->user->create() );
		buddypress()->current_action = call_user_func( $slug_callback );
	}

	private function clear_user_forum_query_vars() {
		foreach ( array(
			'bbp_is_single_user_topics',
			'bbp_is_single_user_replies',
			'bbp_is_single_user_engagements',
			'bbp_is_single_user_favs',
			'bbp_is_single_user_subs',
		) as $query_var ) {
			unset( bbp_get_wp_query()->$query_var );
		}
	}

	private function grant_manage_network_users_on_multisite( $user_id ) {
		if ( is_multisite() ) {
			get_userdata( $user_id )->add_cap( 'manage_network_users' );
			$this->network_user_managers[] = $user_id;
		}
	}

	private function submit_member_engagement() {
		$redirected        = false;
		$interrupt_redirect = function() use ( &$redirected ) {
			$redirected = true;
			throw new RuntimeException( 'Engagement redirect.' );
		};
		add_filter( 'wp_redirect', $interrupt_redirect );

		try {
			bbpress()->extend->buddypress->members->engagements_handler();
		} catch ( RuntimeException $exception ) {
			if ( 'Engagement redirect.' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			remove_filter( 'wp_redirect', $interrupt_redirect );
		}

		$this->assertTrue( $redirected, implode( '; ', bbpress()->errors->get_error_messages() ) );
	}
}
