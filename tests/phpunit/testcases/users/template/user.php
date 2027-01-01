<?php
/**
 * Tests for the users component user template functions.
 *
 * @group users
 * @group template
 * @group user
 */
class BBP_Tests_Users_Template_User extends BBP_UnitTestCase {

    protected $keymaster_userdata;
	protected $keymaster_id;
	protected $old_current_user = 0;

	public function setUp(): void {
		parent::setUp();
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->keymaster_id = get_current_user_id();
		$this->keymaster_userdata = get_userdata( $this->keymaster_id );
		bbp_set_user_role( $this->keymaster_id, bbp_get_keymaster_role() );
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->set_current_user( $this->old_current_user );

	}

	/**
	 * @dataProvider profile_search_parts
	 */
	public function test_profile_search_parts_render_without_results( $type, $query_arg, $label ) {
		$request = $_REQUEST;
		add_filter( 'bbp_allow_search', '__return_true' );
		add_filter( 'wp_using_themes', '__return_true' );

		try {
			$_REQUEST = array();

			ob_start();
			bbp_get_template_part( 'form', 'user-profile-' . $type . '-search' );
			$output = ob_get_clean();

			$this->assertStringContainsString( '<details class="bbp-profile-search">', $output );
			$this->assertStringContainsString( $label, $output );

			$_REQUEST[ $query_arg ] = 'No matches';
			ob_start();
			bbp_get_template_part( 'form', 'user-profile-' . $type . '-search' );
			$this->assertStringContainsString( '<details class="bbp-profile-search" open>', ob_get_clean() );

			add_filter( 'bbp_allow_search', '__return_false', 20 );
			ob_start();
			bbp_get_template_part( 'form', 'user-profile-' . $type . '-search' );
			$this->assertSame( '', ob_get_clean() );
		} finally {
			$_REQUEST = $request;
			remove_filter( 'bbp_allow_search', '__return_false', 20 );
			remove_filter( 'wp_using_themes', '__return_true' );
			remove_filter( 'bbp_allow_search', '__return_true' );
		}
	}

	public static function profile_search_parts() {
		return array(
			'forum' => array( 'forum', 'fs', 'Search forums' ),
			'topic' => array( 'topic', 'ts', 'Search topics' ),
			'reply' => array( 'reply', 'rs', 'Search replies' )
		);
	}

	public function test_favorites_profile_queries_once_with_search_part() {
		$calls  = 0;
		$filter = static function() use ( &$calls ) {
			++$calls;

			return false;
		};

		add_filter( 'bbp_get_user_favorites', $filter );
		add_filter( 'wp_using_themes', '__return_true' );

		try {
			ob_start();
			bbp_get_template_part( 'user', 'favorites' );
			$output = ob_get_clean();

			$this->assertSame( 1, $calls );
			$this->assertStringContainsString( 'Favorite Topics', $output );
			$this->assertStringContainsString( '<details class="bbp-profile-search">', $output );
			$this->assertStringContainsString( 'Oh, bother!', $output );
		} finally {
			remove_filter( 'wp_using_themes', '__return_true' );
			remove_filter( 'bbp_get_user_favorites', $filter );
		}
	}

	/**
	 * @covers ::bbp_user_id
	 * @covers ::bbp_get_user_id
	 */
	public function test_bbp_get_user_id() {
		// Integer.
		$user_id = bbp_get_user_id( $this->keymaster_id );
		$this->assertSame( $this->keymaster_id, $user_id );

		// Output.
		$this->expectOutputString( (string) $this->keymaster_id );
		bbp_user_id( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_id
	 */
	public function test_user_id_ignores_malformed_filtered_value() {
		$invalid = static function() {
			return array( 'invalid' );
		};
		add_filter( 'bbp_get_user_id', $invalid );

		try {
			$this->assertSame( 0, bbp_get_user_id( $this->keymaster_id ) );
		} finally {
			remove_filter( 'bbp_get_user_id', $invalid );
		}
	}

	/**
	 * @covers ::bbp_current_user_id
	 * @covers ::bbp_get_current_user_id
	 */
	public function test_bbp_get_current_user_id() {
		// Integer.
		$user_id = bbp_get_current_user_id();
		$this->assertSame( $this->keymaster_id, $user_id );

		// Output.
		$this->expectOutputString( (string) $this->keymaster_id );
		bbp_current_user_id();
	}

	/**
	 * @covers ::bbp_get_current_user_id
	 * @covers ::bbp_get_displayed_user_id
	 * @covers ::bbp_displayed_user_id
	 * @covers ::bbp_get_user_id
	 * @covers ::bbp_user_id
	 */
	public function test_user_id_fallbacks_during_user_loop() {
		$bbp           = bbpress();
		$old_query     = $bbp->user_query;
		$old_displayed = $bbp->displayed_user;
		$displayed     = $this->factory->user->create_and_get();
		$loop_id       = $this->factory->user->create();

		try {
			$bbp->displayed_user = $displayed;

			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			// Generic lookups still prefer the loop user.
			$this->assertSame( $loop_id, bbp_get_user_id() );
			$this->assertSame( $loop_id, bbp_get_user_id( 0, false, true ) );
			$this->assertSame( $loop_id, bbp_get_user_id( 0, true, false ) );

			// The displayed profile and current user are independent of the loop.
			$this->assertSame( $displayed->ID, bbp_get_displayed_user_id() );
			$this->assertSame( $displayed->user_nicename, bbp_get_displayed_user_field( 'user_nicename', 'raw' ) );
			ob_start();
			bbp_displayed_user_id();
			$this->assertSame( (string) $displayed->ID, ob_get_clean() );

			$this->assertSame( $this->keymaster_id, bbp_get_current_user_id() );

			// Skipping the loop leaves the other fallbacks independent.
			$this->assertSame( $displayed->ID, bbp_get_user_id( 0, true, true, false ) );
			$this->assertSame( $this->keymaster_id, bbp_get_user_id( 0, false, true, false ) );
			$this->assertSame( 0, bbp_get_user_id( 0, false, false, false ) );
			$this->assertSame( $displayed->ID, bbp_get_user_id( $displayed->ID, false, false, false ) );

			ob_start();
			bbp_user_id( 0, false, true, false );
			$this->assertSame( (string) $this->keymaster_id, ob_get_clean() );

			$this->assertFalse( bbp_users() );
			$this->assertSame( $displayed->ID, bbp_get_user_id() );
			$this->assertSame( $displayed->ID, bbp_get_displayed_user_id() );
			$this->assertSame( $this->keymaster_id, bbp_get_current_user_id() );
		} finally {
			$bbp->user_query     = $old_query;
			$bbp->displayed_user = $old_displayed;
		}
	}

	/**
	 * @covers ::bbp_get_current_user_id
	 */
	public function test_anonymous_current_user_id_during_user_loop() {
		$old_query = bbpress()->user_query;
		$loop_id   = $this->factory->user->create();

		try {
			$this->set_current_user( 0 );
			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			$this->assertSame( $loop_id, bbp_get_user_id() );
			$this->assertSame( 0, bbp_get_current_user_id() );
		} finally {
			bbpress()->user_query = $old_query;
			$this->set_current_user( $this->keymaster_id );
		}
	}

	/**
	 * @covers ::bbp_get_user_id
	 * @covers ::bbp_get_current_user_id
	 */
	public function test_current_user_id_filter_arguments() {
		$filter = new MockAction();
		$id     = $this->keymaster_id;

		add_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 10, 3 );
		add_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 20, 4 );
		add_filter( 'bbp_get_user_id', array( $this, 'increment_user_id' ), 30 );
		add_filter( 'bbp_get_current_user_id', array( $filter, 'filter' ) );
		add_filter( 'bbp_get_current_user_id', array( $this, 'increment_user_id' ), 20 );

		try {
			$this->assertSame( $id + 1, bbp_get_user_id( $id ) );
			$this->assertSame( $id + 2, bbp_get_current_user_id() );
			$this->assertSame(
				array(
					array( $id, true, false ),
					array( $id, true, false, true ),
					array( $id, false, true ),
					array( $id, false, true, false ),
					array( $id + 1 ),
				),
				$filter->get_args()
			);
		} finally {
			remove_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 10 );
			remove_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 20 );
			remove_filter( 'bbp_get_user_id', array( $this, 'increment_user_id' ), 30 );
			remove_filter( 'bbp_get_current_user_id', array( $filter, 'filter' ) );
			remove_filter( 'bbp_get_current_user_id', array( $this, 'increment_user_id' ), 20 );
		}
	}

	// Return a numeric string to check integer conversion after each filter.
	public function increment_user_id( $user_id ) {
		return (string) ( $user_id + 1 );
	}

	/**
	 * @covers ::bbp_get_displayed_user_id
	 */
	public function test_user_loop_without_a_displayed_profile() {
		$bbp           = bbpress();
		$old_query     = $bbp->user_query;
		$old_displayed = $bbp->displayed_user;
		$loop_id       = $this->factory->user->create();

		try {
			$bbp->displayed_user = new WP_User();
			$this->assertSame( 0, bbp_get_displayed_user_id() );

			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			$this->assertSame( $loop_id, bbp_get_user_id() );
			$this->assertSame( $loop_id, bbp_get_displayed_user_id() );

			$this->set_current_user( 0 );
			$this->assertSame( $loop_id, bbp_get_user_id() );
			$this->assertSame( $loop_id, bbp_get_displayed_user_id() );

			$this->assertFalse( bbp_users() );
			$this->assertSame( 0, bbp_get_displayed_user_id() );
		} finally {
			$bbp->user_query     = $old_query;
			$bbp->displayed_user = $old_displayed;
			$this->set_current_user( $this->keymaster_id );
		}
	}

	/**
	 * @covers ::bbp_get_displayed_user_id
	 */
	public function test_displayed_user_id_filter_arguments() {
		$bbp           = bbpress();
		$old_query     = $bbp->user_query;
		$old_displayed = $bbp->displayed_user;
		$loop_id       = $this->factory->user->create();
		$filter        = new MockAction();

		try {
			$bbp->displayed_user = new WP_User();
			$this->assertTrue( bbp_has_users( array( 'include' => array( $loop_id ) ) ) );
			bbp_the_user();

			add_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 10, 4 );
			add_filter( 'bbp_get_displayed_user_id', array( $filter, 'filter' ) );

			// Each filter runs once, even when the loop supplies the ID.
			$this->assertSame( $loop_id, bbp_get_displayed_user_id() );

			// A profile supplied by the generic filter takes precedence.
			add_filter( 'bbp_get_user_id', array( $this, 'increment_user_id' ), 20 );
			$this->assertSame( 1, bbp_get_displayed_user_id() );

			// The displayed user filter can clear the ID even during a loop.
			add_filter( 'bbp_get_displayed_user_id', '__return_zero', 20 );
			$this->assertSame( 0, bbp_get_displayed_user_id() );
			$this->assertSame(
				array(
					array( 0, true, false, false ),
					array( $loop_id ),
					array( 0, true, false, false ),
					array( 1 ),
					array( 0, true, false, false ),
					array( 1 ),
				),
				$filter->get_args()
			);
		} finally {
			remove_filter( 'bbp_get_displayed_user_id', '__return_zero', 20 );
			remove_filter( 'bbp_get_user_id', array( $filter, 'filter' ), 10 );
			remove_filter( 'bbp_get_user_id', array( $this, 'increment_user_id' ), 20 );
			remove_filter( 'bbp_get_displayed_user_id', array( $filter, 'filter' ) );
			$bbp->user_query     = $old_query;
			$bbp->displayed_user = $old_displayed;
		}
	}

	/**
	 * @covers ::bbp_displayed_user_id
	 * @covers ::bbp_get_displayed_user_id
	 */
	public function test_bbp_get_displayed_user_id() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;

		try {
			$this->assertSame( $this->keymaster_id, bbp_get_displayed_user_id() );
			$this->expectOutputString( (string) $this->keymaster_id );
			bbp_displayed_user_id();
		} finally {
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_displayed_user_field
	 * @covers ::bbp_get_displayed_user_field
	 */
	public function test_bbp_get_displayed_user_field() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		$old_filter              = $this->keymaster_userdata->filter;

		try {
			$expected_display_name = sanitize_user_field( 'display_name', $this->keymaster_userdata->display_name, $this->keymaster_id, 'display' );
			$this->assertSame( $expected_display_name, bbp_get_displayed_user_field( 'display_name' ) );
			$this->assertSame( $old_filter, $this->keymaster_userdata->filter );
			$this->assertSame( $this->keymaster_userdata->user_email, bbp_get_displayed_user_field( 'user_email', 'raw' ) );
			$this->assertSame( $old_filter, $this->keymaster_userdata->filter );
			$this->expectOutputString( $expected_display_name );
			bbp_displayed_user_field( 'display_name' );
		} finally {
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_get_displayed_user_field
	 */
	public function test_missing_displayed_user_still_filters_the_field() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = null;
		$this->assertSame( '', bbp_get_displayed_user_field( 'display_name' ) );
		$replacement             = static function() {
			return 'provided';
		};
		add_filter( 'bbp_get_displayed_user_field', $replacement, 20 );

		try {
			$this->assertSame( 'provided', bbp_get_displayed_user_field( 'display_name' ) );
		} finally {
			remove_filter( 'bbp_get_displayed_user_field', $replacement, 20 );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_get_displayed_user_field_text
	 */
	public function test_displayed_user_field_text_preserves_the_raw_getter() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		add_filter( 'bbp_get_displayed_user_field', array( $this, 'filter_profile_field_values' ), 10, 2 );

		try {
			$this->assertTrue( bbp_get_displayed_user_field( 'description' ) );
			$this->assertSame( '1', bbp_get_displayed_user_field_text( 'description' ) );
			$this->assertSame( array( 'invalid' ), bbp_get_displayed_user_field( 'user_url' ) );
			$this->assertSame( '', bbp_get_displayed_user_field_text( 'user_url' ) );
			$this->assertSame( bbp_get_displayed_user_field( 'user_registered' ), bbp_get_displayed_user_field_text( 'user_registered' ) );
			$this->expectOutputString( '' );
			bbp_displayed_user_field( 'user_url' );
		} finally {
			remove_filter( 'bbp_get_displayed_user_field', array( $this, 'filter_profile_field_values' ), 10 );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	public function filter_profile_field_values( $value, $field ) {
		if ( 'description' === $field ) {
			return true;
		}

		return ( 'user_url' === $field ) ? array( 'invalid' ) : $value;
	}

	/**
	 * @ticket 3794
	 * @coversNothing
	 */
	public function test_user_details_escape_filtered_display_name() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		$filter                  = static function( $value, $field ) {
			return ( 'display_name' === $field ) ? '<script>alert(1)</script>' : $value;
		};
		add_filter( 'bbp_get_displayed_user_field', $filter, 10, 2 );

		try {
			ob_start();
			require bbpress()->themes_dir . 'default/bbpress/user-details.php';
			$output = ob_get_clean();
			$this->assertStringNotContainsString( '<script>', $output );
			$this->assertStringContainsString( 'title="&lt;script&gt;alert(1)&lt;/script&gt;"', $output );
		} finally {
			remove_filter( 'bbp_get_displayed_user_field', $filter, 10 );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @coversNothing
	 */
	public function test_user_profile_registration_time_uses_gmt() {
		$old_displayed_user          = bbpress()->displayed_user;
		$old_timezone_string         = get_option( 'timezone_string' );
		$old_gmt_offset              = get_option( 'gmt_offset' );
		$user                        = $this->keymaster_userdata;
		$user->data->user_registered = gmdate( 'Y-m-d H:i:s', time() - ( 5 * HOUR_IN_SECONDS ) );

		try {
			update_option( 'timezone_string', '' );
			update_option( 'gmt_offset', -4 );
			bbpress()->displayed_user = $user;

			ob_start();
			include BBP_PLUGIN_DIR . 'templates/default/bbpress/user-profile.php';
			$output = ob_get_clean();

			$this->assertStringContainsString( 'Registered: 5 hours ago', wp_strip_all_tags( $output ) );
		} finally {
			bbpress()->displayed_user = $old_displayed_user;
			update_option( 'timezone_string', $old_timezone_string );
			update_option( 'gmt_offset', $old_gmt_offset );
		}
	}

	/**
	 * @covers ::bbp_current_user_name
	 * @covers ::bbp_get_current_user_name
	 */
	public function test_bbp_get_current_user_name() {
		$current_user = wp_get_current_user();

		// String.
		$user_id = bbp_get_current_user_name();
		$this->assertSame( $current_user->display_name, $user_id );

		// Output.
		$this->expectOutputString( $current_user->display_name );
		bbp_current_user_name( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_current_user_avatar
	 * @covers ::bbp_get_current_user_avatar
	 */
	public function test_bbp_get_current_user_avatar() {
		$current_user = get_current_user_id();
		$size = 40;
		$wp_avatar = get_avatar( $current_user, $size );

		// String.
		$bbp_avatar = bbp_get_current_user_avatar( $size );
		$this->assertSame( $bbp_avatar, $wp_avatar );

		// Output.
		$this->expectOutputString( $wp_avatar );
		bbp_current_user_avatar( $size );
	}

	/**
	 * @covers ::bbp_user_profile_link
	 * @covers ::bbp_get_user_profile_link
	 */
	public function test_bbp_get_user_profile_link() {
		$display_name = $this->keymaster_userdata->display_name;

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );

		$profile_link      = '<a href="http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/">' . $display_name . '</a>';
		$user_profile_link = bbp_get_user_profile_link( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_link, $user_profile_link );

		// Output.
		$this->expectOutputString( $profile_link );
		bbp_user_profile_link( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();

		$profile_link      = '<a href="http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '">' . $display_name . '</a>';
		$user_profile_link = bbp_get_user_profile_link( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_link, $user_profile_link );

		// Output.
		$this->expectOutputString( $profile_link );
		bbp_user_profile_link( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_profile_link
	 */
	public function test_bbp_get_user_profile_link_skips_invalid_urls() {
		$name = esc_html( $this->keymaster_userdata->display_name );
		foreach ( array( false, null, '', '/relative-profile/', 'javascript:alert(1)' ) as $invalid ) {
			$filter = static function() use ( $invalid ) {
				return $invalid;
			};
			add_filter( 'bbp_get_user_profile_url', $filter );
			try {
				$this->assertSame( $name, bbp_get_user_profile_link( $this->keymaster_id ) );
			} finally {
				remove_filter( 'bbp_get_user_profile_url', $filter );
			}
		}

		$filter = static function() {
			return 'https://mapped.example.net/profile/';
		};
		add_filter( 'bbp_get_user_profile_url', $filter );
		try {
			$this->assertStringContainsString( '<a href="https://mapped.example.net/profile/"', bbp_get_user_profile_link( $this->keymaster_id ) );
		} finally {
			remove_filter( 'bbp_get_user_profile_url', $filter );
		}
	}

	/**
	 * @covers ::bbp_user_nicename
	 * @covers ::bbp_get_user_nicename
	 */
	public function test_bbp_get_user_nicename() {
		$user_nicename = $this->keymaster_userdata->user_nicename;

		// String.
		$this->assertSame( $user_nicename, bbp_get_user_nicename( $this->keymaster_id ) );

		// Output.
		$this->expectOutputString( $user_nicename );
		bbp_user_nicename( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_user_profile_url
	 * @covers ::bbp_get_user_profile_url
	 */
	public function test_bbp_get_user_profile_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$profile_url      = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/';
		$user_profile_url = bbp_get_user_profile_url( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_url, $user_profile_url );

		// Output.
		$this->expectOutputString( $profile_url );
		bbp_user_profile_url( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();

		$profile_url      = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id;
		$user_profile_url = bbp_get_user_profile_url( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_url, $user_profile_url );

		// Output.
		$this->expectOutputString( $profile_url );
		bbp_user_profile_url( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_user_profile_edit_link
	 * @covers ::bbp_get_user_profile_edit_link
	 */
	public function test_bbp_get_user_profile_edit_link() {
		$display_name = $this->keymaster_userdata->display_name;

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$profile_edit_link      = '<a href="http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/edit/">' . $display_name . '</a>';
		$user_profile_edit_link = bbp_get_user_profile_edit_link( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_edit_link, $user_profile_edit_link );

		// Output.
		$this->expectOutputString( $profile_edit_link );
		bbp_user_profile_edit_link( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$profile_edit_link      = '<a href="http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&#038;edit=1">' . $display_name . '</a>';
		$user_profile_edit_link = bbp_get_user_profile_edit_link( $this->keymaster_id );

		// String.
		$this->assertSame( $profile_edit_link, $user_profile_edit_link );

		// Output.
		$this->expectOutputString( $profile_edit_link );
		bbp_user_profile_edit_link( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_profile_edit_link
	 */
	public function test_bbp_get_user_profile_edit_link_skips_invalid_urls() {
		$name = esc_html( $this->keymaster_userdata->display_name );
		foreach ( array( false, null, '', '/relative-edit/', 'javascript:alert(1)' ) as $invalid ) {
			$filter = static function() use ( $invalid ) {
				return $invalid;
			};
			add_filter( 'bbp_get_user_edit_profile_url', $filter );
			try {
				$this->assertSame( $name, bbp_get_user_profile_edit_link( $this->keymaster_id ) );
			} finally {
				remove_filter( 'bbp_get_user_edit_profile_url', $filter );
			}
		}

		$filter = static function() {
			return 'https://mapped.example.net/edit/';
		};
		add_filter( 'bbp_get_user_edit_profile_url', $filter );
		try {
			$this->assertStringContainsString( '<a href="https://mapped.example.net/edit/"', bbp_get_user_profile_edit_link( $this->keymaster_id ) );
		} finally {
			remove_filter( 'bbp_get_user_edit_profile_url', $filter );
		}
	}

	/**
	 * @covers ::bbp_user_profile_edit_url
	 */
	public function test_bbp_user_profile_edit_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$profile_edit_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/edit/';

		// Output.
		$this->expectOutputString( $profile_edit_url );
		bbp_user_profile_edit_url( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$profile_edit_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&#038;edit=1';

		// Output.
		$this->expectOutputString( $profile_edit_url );
		bbp_user_profile_edit_url( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_profile_edit_url
	 */
	public function test_bbp_get_user_profile_edit_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$profile_edit_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/edit/';

		// String.
		$this->assertSame( $profile_edit_url, bbp_get_user_profile_edit_url( $this->keymaster_id ) );

		// Ugly permalinks
		$this->set_permalink_structure();
		$profile_edit_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&edit=1';

		// String.
		$this->assertSame( $profile_edit_url, bbp_get_user_profile_edit_url( $this->keymaster_id ) );
	}

	/**
	 * @covers ::bbp_user_display_role
	 * @covers ::bbp_get_user_display_role
	 */
	public function test_bbp_get_user_display_role() {
		$display_role = 'Keymaster';

		// String.
		$this->assertSame( $display_role, bbp_get_user_display_role( $this->keymaster_id ) );

		// Output.
		$this->expectOutputString( $display_role );
		bbp_user_display_role( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_admin_link
	 * @covers ::bbp_get_admin_link
	 */
	public function test_bbp_get_admin_link() {
		$admin_link = '<a href="http://' . WP_TESTS_DOMAIN . '/wp-admin/">Admin</a>';

		$user_admin_link = bbp_get_admin_link( $this->keymaster_id );

		// String.
		$this->assertSame( $admin_link, $user_admin_link );

		// Output.
		$this->expectOutputString( $admin_link );
		bbp_admin_link( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_author_ip
	 * @covers ::bbp_get_author_ip
	 */
	public function test_bbp_get_author_ip() {
		$t = $this->factory->topic->create();

		$author_ip = '<span class="bbp-author-ip">(127.0.0.1)</span>';

		// String.
		$this->assertSame( $author_ip, bbp_get_author_ip( $t ) );

		// Output.
		$this->expectOutputString( $author_ip );
		bbp_author_ip( $t );
	}

	/**
	 * @covers ::bbp_get_author_ip
	 */
	public function test_author_ip_skips_non_string_wrappers() {
		$topic_id = $this->factory->topic->create();
		$args     = array( 'post_id' => $topic_id, 'before' => array( 'invalid' ), 'after' => array( 'invalid' ) );

		$this->assertSame( '127.0.0.1', bbp_get_author_ip( $args ) );
	}

	/**
	 * @covers ::bbp_get_author_ip
	 * @ticket 3794
	 */
	public function test_author_ip_skips_malformed_post_and_meta_values() {
		$topic_id = $this->factory->topic->create();
		update_post_meta( $topic_id, '_bbp_author_ip', array( 'Invalid' ) );

		$this->assertSame( '', bbp_get_author_ip( array( 'post_id' => $topic_id ) ) );
		$this->assertSame( '', bbp_get_author_ip( array( 'post_id' => array( $topic_id ) ) ) );
	}

	/**
	 * @covers ::bbp_author_display_name
	 * @covers ::bbp_get_author_display_name
	 */
	public function test_bbp_get_author_display_name() {
		$this->assertSame( '', bbp_get_author_display_name() );
		$this->expectOutputString( '' );
		bbp_author_display_name();
	}

	/**
	 * @covers ::bbp_author_email
	 * @covers ::bbp_get_author_email
	 */
	public function test_bbp_get_author_email() {
		$this->assertSame( '', bbp_get_author_email() );
		$this->expectOutputString( '' );
		bbp_author_email();
	}

	/**
	 * @covers ::bbp_author_url
	 * @covers ::bbp_get_author_url
	 */
	public function test_bbp_get_author_url() {
		$this->assertSame( '', bbp_get_author_url() );
		$this->expectOutputString( '' );
		bbp_author_url();
	}

 	/**
 	 * @covers ::bbp_favorites_permalink
	 */
	public function test_bbp_favorites_permalink() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$favorites_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/favorites/';

		// Output.
		$this->expectOutputString( $favorites_url );
		bbp_favorites_permalink( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$favorites_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&#038;bbp_favs=favorites';

		// Output.
		$this->expectOutputString( $favorites_url );
		bbp_favorites_permalink( $this->keymaster_id );
	}

	/**
 	 * @covers ::bbp_get_favorites_permalink
 	 */
 	public function test_bbp_get_favorites_permalink() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$favorites_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/favorites/';

		// String.
		$this->assertSame( $favorites_url, bbp_get_favorites_permalink( $this->keymaster_id ) );

		// Ugly permalinks
		$this->set_permalink_structure();
		$favorites_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&bbp_favs=favorites';

		// String.
		$this->assertSame( $favorites_url, bbp_get_favorites_permalink( $this->keymaster_id ) );
 	}

	/**
	 * @covers ::bbp_user_favorites_link
	 * @covers ::bbp_get_user_favorites_link
	 */
	public function test_bbp_get_user_favorites_link() {
		$this->assertFalse( bbp_get_user_favorites_link( array( 'object_id' => 0 ) ) );
		$this->expectOutputString( '' );
		bbp_user_favorites_link( array( 'object_id' => 0 ) );
	}

 	/**
 	 * @covers ::bbp_subscriptions_permalink
	 */
	public function test_bbp_subscriptions_permalink() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$subscriptions_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/subscriptions/';

		// Output.
		$this->expectOutputString( $subscriptions_url );
		bbp_subscriptions_permalink( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$subscriptions_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&#038;bbp_subs=subscriptions';

		// Output.
		$this->expectOutputString( $subscriptions_url );
		bbp_subscriptions_permalink( $this->keymaster_id );
	}

	/**
 	 * @covers ::bbp_get_subscriptions_permalink
 	 */
 	public function test_bbp_get_subscriptions_permalink() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$subscriptions_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/subscriptions/';

		// String.
		$this->assertSame( $subscriptions_url, bbp_get_subscriptions_permalink( $this->keymaster_id ) );

		// Ugly permalinks
		$this->set_permalink_structure();
		$subscriptions_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&bbp_subs=subscriptions';

		// String.
		$this->assertSame( $subscriptions_url, bbp_get_subscriptions_permalink( $this->keymaster_id ) );
 	}

	/**
	 * @ticket 3229
	 *
	 * @covers ::bbp_is_subscription_unsubscribe
	 * @covers ::bbp_get_subscription_unsubscribe_title
	 * @covers ::bbp_subscription_unsubscribe_feedback_class
	 * @covers ::bbp_get_subscription_unsubscribe_feedback_class
	 * @covers ::bbp_subscription_unsubscribe_feedback
	 * @covers ::bbp_get_subscription_unsubscribe_feedback
	 */
	public function test_bbp_subscription_unsubscribe_template_parts() {
		$old_status = get_query_var( 'bbp_subscription_unsubscribe' );

		add_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10, 6 );

		try {
			set_query_var( 'bbp_subscription_unsubscribe', 'confirm' );
			$confirm = bbp_buffer_template_part( 'content', 'subscription-unsubscribe', false );

			$this->assertTrue( bbp_is_subscription_unsubscribe() );
			$this->assertSame( 'Confirm Unsubscribe', bbp_get_subscription_unsubscribe_title() );
			$this->assertStringContainsString( 'Do you want to unsubscribe from these emails?', $confirm );
			$this->assertStringContainsString( 'name="List-Unsubscribe" value="One-Click"', $confirm );

			set_query_var( 'bbp_subscription_unsubscribe', 'success' );
			$success = bbp_buffer_template_part( 'content', 'subscription-unsubscribe', false );

			$this->assertSame( 'Unsubscribed', bbp_get_subscription_unsubscribe_title() );
			$this->assertSame( 'info', bbp_get_subscription_unsubscribe_feedback_class() );
			$this->assertSame( 'You have been unsubscribed.', bbp_get_subscription_unsubscribe_feedback() );
			$this->assertStringContainsString( 'bbp-template-notice info', $success );
			$this->assertStringContainsString( 'You have been unsubscribed.', $success );

			set_query_var( 'bbp_subscription_unsubscribe', 'invalid' );
			$this->assertSame( 'Unable to Unsubscribe', bbp_get_subscription_unsubscribe_title() );
			$this->assertSame( 'error', bbp_get_subscription_unsubscribe_feedback_class() );
			$this->assertSame( 'This unsubscribe link is invalid or has expired.', bbp_get_subscription_unsubscribe_feedback() );
		} finally {
			remove_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10 );
			set_query_var( 'bbp_subscription_unsubscribe', $old_status );
		}
	}

	/**
	 * @ticket BBP2989
	 *
	 * @covers BBP_Term_Query
	 * @covers BBP_Taxonomy_Query
	 * @covers ::bbp_has_terms
	 * @covers ::bbp_terms
	 * @covers ::bbp_the_term
	 * @covers ::bbp_user_term_subscriptions
	 * @covers ::bbp_has_term_subscription_taxonomies
	 * @covers ::bbp_term_subscription_taxonomies
	 * @covers ::bbp_the_term_subscription_taxonomy
	 * @covers ::bbp_get_term_subscription_taxonomy
	 * @covers ::bbp_term_subscription_taxonomy_id
	 * @covers ::bbp_get_term_subscription_taxonomy_id
	 * @covers ::bbp_get_term_subscription_taxonomy_label
	 * @covers ::bbp_get_term_subscription_taxonomy_sentence_label
	 * @covers ::bbp_get_user_term_subscriptions
	 * @covers ::bbp_get_term_subscription
	 * @covers ::bbp_term_subscription_name
	 * @covers ::bbp_get_term_subscription_name
	 * @covers ::bbp_term_subscription_permalink
	 * @covers ::bbp_get_term_subscription_permalink
	 * @covers ::bbp_term_subscription_toggle_link
	 * @covers ::bbp_get_term_subscription_toggle_link
	 */
	public function test_bbp_user_term_subscriptions() {
		$taxonomy      = 'bbp_test_profile_subs';
		$user_id       = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$term_id       = $this->factory->term->create(
			array(
				'taxonomy' => bbp_get_topic_tag_tax_id(),
				'name'     => 'Alpha Tag'
			)
		);
		$displayed_user = bbpress()->displayed_user;
		$term_query     = bbpress()->term_query;
		$taxonomy_query = bbpress()->taxonomy_query;
		$buffer_level   = ob_get_level();

		register_taxonomy(
			$taxonomy,
			bbp_get_topic_post_type(),
			array(
				'public'            => true,
				'labels'            => array( 'name' => 'Genres' ),
				'bbp_subscriptions' => true
			)
		);

		$this->set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		bbp_add_user_subscription( $user_id, $term_id, 'term' );
		update_option(
			'_bbp_enable_subscriptions',
			array(
				'term:' . bbp_get_topic_tag_tax_id(),
				'term:' . $taxonomy
			)
		);
		add_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10, 6 );
		add_filter( 'bbp_is_subscriptions', '__return_true' );

		try {
			ob_start();
			bbp_user_term_subscriptions();
			$output = ob_get_clean();

			$this->assertStringContainsString( 'Subscribed Topic Tags', $output );
			$this->assertStringContainsString( 'Subscribed Genres', $output );
			$this->assertStringContainsString( 'Alpha Tag', $output );
			$this->assertStringContainsString( 'Oh, bother! No genres were found here.', $output );
			$this->assertStringContainsString( 'bbp-term-subscriptions-' . bbp_get_topic_tag_tax_id(), $output );
			$this->assertStringContainsString( '&times;', $output );
			$this->assertStringContainsString( 'data-bbp-object-type="term"', $output );
		} finally {
			remove_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10 );
			remove_filter( 'bbp_is_subscriptions', '__return_true' );
			bbpress()->displayed_user = $displayed_user;
			bbpress()->term_query     = $term_query;
			bbpress()->taxonomy_query = $taxonomy_query;
			unregister_taxonomy( $taxonomy );
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * Load located templates when the PHPUnit bootstrap disables themes.
	 *
	 * @param string $located      Located template path.
	 * @param string $template_name Last template name checked.
	 * @param array  $templates     Template names.
	 * @param array  $locations     Template locations.
	 * @param bool   $load          Whether to load the template.
	 * @param bool   $require_once  Whether to require the template once.
	 */
	public function load_located_template( $located, $template_name, $templates, $locations, $load, $require_once ) {
		if ( $load && $located && ( ! defined( 'WP_USE_THEMES' ) || ! WP_USE_THEMES ) ) {
			load_template( $located, $require_once );
		}
	}

	/**
	 * @covers ::bbp_user_subscribe_link
	 * @covers ::bbp_get_user_subscribe_link
	 */
	public function test_bbp_get_user_subscribe_link() {
		$this->assertFalse( bbp_get_user_subscribe_link( array( 'object_id' => 0 ) ) );
		$this->expectOutputString( '' );
		bbp_user_subscribe_link( array( 'object_id' => 0 ) );
	}

	/**
	 * @covers ::bbp_notice_edit_user_success
	 */
	public function test_bbp_notice_edit_user_success() {
		ob_start();
		bbp_notice_edit_user_success();
		$this->assertSame( '', ob_get_clean() );

		$_GET['updated'] = '1';
		add_filter( 'bbp_is_single_user_edit', '__return_true' );
		try {
			ob_start();
			bbp_notice_edit_user_success();
			$this->assertStringContainsString( 'User updated.', ob_get_clean() );
		} finally {
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			unset( $_GET['updated'] );
		}
	}

	/**
	 * @covers ::bbp_notice_edit_user_pending_email
	 */
	public function test_bbp_notice_edit_user_pending_email() {
		ob_start();
		bbp_notice_edit_user_pending_email();
		$this->assertSame( '', ob_get_clean() );

		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		add_filter( 'bbp_is_user_home_edit', '__return_true' );
		try {
			update_user_meta( $this->keymaster_id, '_new_email', 'Invalid' );
			ob_start();
			bbp_notice_edit_user_pending_email();
			$this->assertSame( '', ob_get_clean() );

			update_user_meta( $this->keymaster_id, '_new_email', array( 'newemail' => array( 'Invalid' ) ) );
			ob_start();
			bbp_notice_edit_user_pending_email();
			$this->assertSame( '', ob_get_clean() );

			update_user_meta( $this->keymaster_id, '_new_email', array( 'newemail' => 'new@example.org' ) );
			ob_start();
			bbp_notice_edit_user_pending_email();
			$output = ob_get_clean();
			$this->assertStringContainsString( '<code>new@example.org</code>', $output );
			$this->assertStringContainsString( 'Cancel', $output );

			$invalid_url = '__return_false';
			add_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
			try {
				ob_start();
				bbp_notice_edit_user_pending_email();
				$output = ob_get_clean();
				$this->assertStringContainsString( '<code>new@example.org</code>', $output );
				$this->assertStringNotContainsString( '<a ', $output );
				$this->assertStringNotContainsString( 'Cancel', $output );
			} finally {
				remove_filter( 'bbp_get_user_edit_profile_url', $invalid_url );
			}
		} finally {
			delete_user_meta( $this->keymaster_id, '_new_email' );
			remove_filter( 'bbp_is_user_home_edit', '__return_true' );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @ticket 3442
	 * @covers ::bbp_notice_edit_user_pending_email
	 */
	public function test_bbp_notice_edit_user_pending_email_for_profile_editor() {
		$user_id            = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$old_displayed_user = bbpress()->displayed_user;
		$old_super_admins   = isset( $GLOBALS['super_admins'] ) ? $GLOBALS['super_admins'] : null;
		$this->grant_super_admin( $this->keymaster_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		update_user_meta( $user_id, '_new_email', array( 'newemail' => 'pending@example.org' ) );
		add_filter( 'bbp_is_single_user_edit', '__return_true' );

		try {
			ob_start();
			bbp_notice_edit_user_pending_email();
			$output = ob_get_clean();
			$this->assertStringContainsString( '<code>pending@example.org</code>', $output );
			$this->assertStringContainsString( 'Cancel', $output );

			$this->set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
			ob_start();
			bbp_notice_edit_user_pending_email();
			$this->assertSame( '', ob_get_clean() );

			$this->set_current_user( $this->keymaster_id );
			add_filter( 'bbp_current_user_can_edit_user_field', '__return_false' );
			ob_start();
			bbp_notice_edit_user_pending_email();
			$this->assertSame( '', ob_get_clean() );
		} finally {
			remove_filter( 'bbp_current_user_can_edit_user_field', '__return_false' );
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			delete_user_meta( $user_id, '_new_email' );
			bbpress()->displayed_user = $old_displayed_user;
			$this->set_current_user( $this->keymaster_id );
			if ( null === $old_super_admins ) {
				unset( $GLOBALS['super_admins'] );
			} else {
				$GLOBALS['super_admins'] = $old_super_admins;
			}
		}
	}

	/**
	 * @covers ::bbp_notice_edit_user_is_super_admin
	 */
	public function test_bbp_notice_edit_user_is_super_admin() {
		ob_start();
		bbp_notice_edit_user_is_super_admin();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * @covers ::bbp_edit_user_display_name
	 */
	public function test_bbp_edit_user_display_name() {
		$old_displayed_user = bbpress()->displayed_user;
		bbpress()->displayed_user = (object) array(
			'user_login'  => 'test-user',
			'nickname'    => '<script>alert(1)</script>',
			'first_name'  => '',
			'last_name'   => '',
			'display_name' => 'test-user',
		);

		ob_start();
		bbp_edit_user_display_name();
		$output = ob_get_clean();
		bbpress()->displayed_user = $old_displayed_user;

		$this->assertStringContainsString( 'value="&lt;script&gt;alert(1)&lt;/script&gt;"', $output );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;</option>', $output );
		$this->assertStringNotContainsString( '<script>', $output );
	}

	/**
	 * @covers ::bbp_edit_user_display_name
	 * @ticket 3794
	 */
	public function test_bbp_edit_user_display_name_skips_missing_and_malformed_fields() {
		$old_displayed_user = bbpress()->displayed_user;
		try {
			bbpress()->displayed_user = null;
			ob_start();
			bbp_edit_user_display_name();
			$this->assertSame( '', ob_get_clean() );

			bbpress()->displayed_user = (object) array(
				'user_login'  => 'test-user',
				'display_name' => 'Test User',
				'nickname'     => array( 'Invalid' ),
				'first_name'   => array( 'Invalid' ),
				'last_name'    => 'User',
			);
			ob_start();
			bbp_edit_user_display_name();
			$output = ob_get_clean();
			$this->assertStringContainsString( 'Test User', $output );
			$this->assertStringNotContainsString( 'Array', $output );
		} finally {
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_edit_user_blog_role
	 */
	public function test_bbp_edit_user_blog_role() {
		ob_start();
		bbp_edit_user_blog_role();
		$this->assertSame( '', ob_get_clean() );

		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		add_filter( 'bbp_is_single_user_edit', '__return_true' );
		try {
			ob_start();
			bbp_edit_user_blog_role();
			$output = ob_get_clean();
			$this->assertStringContainsString( '<select name="role" id="role">', $output );
			$this->assertStringContainsString( 'value="administrator"', $output );
		} finally {
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_edit_user_forums_role
	 */
	public function test_bbp_edit_user_forums_role() {
		ob_start();
		bbp_edit_user_forums_role();
		$this->assertSame( '', ob_get_clean() );

		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		add_filter( 'bbp_is_single_user_edit', '__return_true' );
		try {
			ob_start();
			bbp_edit_user_forums_role();
			$output = ob_get_clean();
			$this->assertStringContainsString( '<select name="bbp-forums-role" id="bbp-forums-role">', $output );
			$this->assertStringContainsString( 'value="bbp_keymaster"', $output );
		} finally {
			remove_filter( 'bbp_is_single_user_edit', '__return_true' );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_edit_user_contact_methods
	 */
	public function test_bbp_edit_user_contact_methods() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;

		try {
			$this->assertSame( wp_get_user_contact_methods( $this->keymaster_userdata ), bbp_edit_user_contact_methods() );
			bbpress()->displayed_user = null;
			$this->assertSame( wp_get_user_contact_methods( null ), bbp_edit_user_contact_methods() );
		} finally {
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @ticket 3794
	 * @coversNothing
	 */
	public function test_user_edit_form_escapes_filtered_contact_labels() {
		$old_displayed_user       = bbpress()->displayed_user;
		bbpress()->displayed_user = $this->keymaster_userdata;
		$label                   = '<strong>Custom</strong>';
		$methods_filter          = static function( $methods ) {
			$methods['test_contact'] = 'Custom';

			return $methods;
		};
		$label_filter            = static function() use ( &$label ) {
			return $label;
		};
		add_filter( 'bbp_edit_user_contact_methods', $methods_filter );
		add_filter( 'user_test_contact_label', $label_filter );

		try {
			ob_start();
			require bbpress()->themes_dir . 'default/bbpress/form-user-edit.php';
			$output = ob_get_clean();
			$this->assertStringContainsString( '<label for="test_contact">&lt;strong&gt;Custom&lt;/strong&gt;</label>', $output );

			$label = array( 'invalid' );
			ob_start();
			require bbpress()->themes_dir . 'default/bbpress/form-user-edit.php';
			$output = ob_get_clean();
			$this->assertStringContainsString( '<label for="test_contact"></label>', $output );
		} finally {
			remove_filter( 'bbp_edit_user_contact_methods', $methods_filter );
			remove_filter( 'user_test_contact_label', $label_filter );
			bbpress()->displayed_user = $old_displayed_user;
		}
	}

	/**
	 * @covers ::bbp_user_topics_created_url
	 */
	public function test_bbp_user_topics_created_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$topics_created_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/topics/';

		// Output.
		$this->expectOutputString( $topics_created_url );
		bbp_user_topics_created_url( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$topics_created_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&#038;bbp_tops=1';

		// Output.
		$this->expectOutputString( $topics_created_url );
		bbp_user_topics_created_url( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_topics_created_url
	 */
	public function test_bbp_get_user_topics_created_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$topics_created_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/topics/';

		// String.
		$this->assertSame( $topics_created_url, bbp_get_user_topics_created_url( $this->keymaster_id ) );

		// Ugly permalinks
		$this->set_permalink_structure();
		$topics_created_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '&bbp_tops=1';

		// String.
		$this->assertSame( $topics_created_url, bbp_get_user_topics_created_url( $this->keymaster_id ) );
	}

	/**
	 * @covers ::bbp_user_replies_created_url
	 */
	public function test_bbp_user_replies_created_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$replies_created_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/replies/';

		// Output.
		$this->expectOutputString( $replies_created_url );
		bbp_user_replies_created_url( $this->keymaster_id );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$replies_created_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user='. $this->keymaster_id . '&#038;bbp_reps=1';

		// Output.
		$this->expectOutputString( $replies_created_url );
		bbp_user_replies_created_url( $this->keymaster_id );
	}

	/**
	 * @covers ::bbp_get_user_replies_created_url
	 */
	public function test_bbp_get_user_replies_created_url() {

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$replies_created_url = 'http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/replies/';

		// String.
		$this->assertSame( $replies_created_url, bbp_get_user_replies_created_url( $this->keymaster_id ) );

		// Ugly permalinks
		$this->set_permalink_structure();
		$replies_created_url = 'http://' . WP_TESTS_DOMAIN . '/?bbp_user='. $this->keymaster_id . '&bbp_reps=1';

		// String.
		$this->assertSame( $replies_created_url, bbp_get_user_replies_created_url( $this->keymaster_id ) );
	}

	/**
	 * @covers ::bbp_login_notices
	 */
	public function test_bbp_login_notices() {
		$old_errors       = bbpress()->errors;
		bbpress()->errors = new WP_Error();

		try {
			bbp_login_notices();
			$this->assertFalse( bbp_has_errors() );

			$_GET['loggedout'] = 'true';
			bbp_login_notices();
			$this->assertSame( 'message', bbpress()->errors->get_error_data( 'loggedout' ) );
			$this->assertSame( 'You are now logged out.', bbpress()->errors->get_error_message( 'loggedout' ) );
		} finally {
			unset( $_GET['loggedout'] );
			bbpress()->errors = $old_errors;
		}
	}

	/**
	 * @covers ::bbp_logged_in_redirect
	 */
	public function test_bbp_logged_in_redirect() {
		$this->set_current_user( 0 );
		$this->assertNull( bbp_logged_in_redirect( 'https://example.org/' ) );
	}

	/**
	 * @covers ::bbp_user_login_fields
	 */
	public function test_bbp_user_login_fields() {
		ob_start();
		bbp_user_login_fields();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'name="user-cookie" value="1"', $output );
		$this->assertStringContainsString( 'name="_wpnonce"', $output );
		$this->assertStringContainsString( 'name="_wp_http_referer"', $output );
	}

	/**
	 * @covers ::bbp_user_register_fields
	 */
	public function test_bbp_user_register_fields() {
		ob_start();
		bbp_user_register_fields();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'name="action"      value="register"', $output );
		$this->assertStringContainsString( 'name="user-cookie" value="1"', $output );
		$this->assertStringContainsString( 'name="_wpnonce"', $output );
		$this->assertStringContainsString( 'checkemail=registered', $output );
	}

	/**
	 * @covers ::bbp_user_lost_pass_fields
	 */
	public function test_bbp_user_lost_pass_fields() {
		ob_start();
		bbp_user_lost_pass_fields();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'name="user-cookie" value="1"', $output );
		$this->assertStringContainsString( 'name="_wpnonce"', $output );
		$this->assertStringContainsString( 'checkemail=confirm', $output );
	}

	/**
	 * @covers ::bbp_author_link
	 * @covers ::bbp_get_author_link
	 */
	public function test_bbp_get_author_link() {
		$t = $this->factory->topic->create();

		$display_name = $this->keymaster_userdata->display_name;
		$current_user = get_current_user_id();
		$size = 80;
		$wp_avatar = get_avatar( $current_user, $size );

		// Pretty permalinks
		$this->set_permalink_structure( '/%postname%/' );
		$author_link = '<a href="http://' . WP_TESTS_DOMAIN . '/forums/users/' . $this->keymaster_userdata->user_nicename . '/" title="View ' . $display_name . '&#039;s profile" class="bbp-author-link"><span class="bbp-author-avatar">' . $wp_avatar .
			'</span><span class="bbp-author-name">' . $display_name . '</span></a>';

		// String.
		$this->assertSame( $author_link, bbp_get_author_link( $t ) );

		// Output.
		$this->expectOutputString( $author_link );
		bbp_author_link( $t );

		ob_clean();

		// Ugly permalinks
		$this->set_permalink_structure();
		$author_link = '<a href="http://' . WP_TESTS_DOMAIN . '/?bbp_user=' . $this->keymaster_id . '" title="View ' . $display_name .
			'&#039;s profile" class="bbp-author-link"><span class="bbp-author-avatar">' . $wp_avatar .
			'</span><span class="bbp-author-name">' . $display_name . '</span></a>';

		// String.
		$this->assertSame( $author_link, bbp_get_author_link( $t ) );

		// Output.
		$this->expectOutputString( $author_link );
		bbp_author_link( $t );
	}

	/**
	 * @covers ::bbp_get_author_link
	 */
	public function test_bbp_get_author_link_skips_invalid_profile_urls() {
		$filter = static function() {
			return '/relative-profile/';
		};
		add_filter( 'bbp_get_user_profile_url', $filter );
		try {
			$link = bbp_get_author_link( array( 'user_id' => $this->keymaster_id, 'type' => 'name' ) );
			$this->assertStringNotContainsString( '<a ', $link );
			$this->assertStringContainsString( esc_html( $this->keymaster_userdata->display_name ), $link );
		} finally {
			remove_filter( 'bbp_get_user_profile_url', $filter );
		}
	}

	/**
	 * @covers ::bbp_get_author_link
	 */
	public function test_bbp_get_author_link_handles_malformed_sections() {
		$filter = static function () {
			return array( 'custom section', array( 'invalid' ) );
		};

		add_filter( 'bbp_get_author_links', $filter );
		try {
			$link = bbp_get_author_link( array( 'user_id' => $this->keymaster_id, 'type' => 'name' ) );
			$this->assertStringContainsString( 'custom section', $link );
			$this->assertStringNotContainsString( 'Array', $link );
		} finally {
			remove_filter( 'bbp_get_author_links', $filter );
		}
	}

	/**
	 * @covers ::bbp_user_can_view_forum
	 */
	public function test_bbp_user_can_view_forum() {
		$public_id  = $this->factory->forum->create();
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$child_id   = $this->factory->forum->create( array( 'post_parent' => $hidden_id ) );

		$participant_id = $this->factory->user->create();
		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		$moderator_id = $this->factory->user->create();
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );

		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $public_id ) ) );
		$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $private_id ) ) );
		$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => $participant_id, 'forum_id' => $hidden_id ) ) );
		$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $child_id ) ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $child_id, 'check_ancestors' => false ) ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => $moderator_id, 'forum_id' => $private_id ) ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => $moderator_id, 'forum_id' => $hidden_id ) ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => $this->keymaster_id, 'forum_id' => $hidden_id ) ) );
	}

	/**
	 * @covers ::bbp_user_can_view_forum
	 * @ticket 3794
	 */
	public function test_bbp_user_can_view_forum_handles_malformed_arguments() {
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$child_id   = $this->factory->forum->create( array( 'post_parent' => $hidden_id ) );

		$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => array( $this->keymaster_id ), 'forum_id' => $private_id ) ) );
		$this->assertTrue( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $child_id, 'check_ancestors' => array() ) ) );
		$this->assertFalse( bbp_user_can_view_forum( array( 'user_id' => 0, 'forum_id' => $child_id, 'check_ancestors' => array( true ) ) ) );
	}

	/**
	 * @covers ::bbp_current_user_can_publish_forums
	 */
	public function test_bbp_current_user_can_publish_forums() {
		$this->assertTrue( bbp_current_user_can_publish_forums() );
		$this->set_current_user( 0 );
		$this->assertFalse( bbp_current_user_can_publish_forums() );
	}

	/**
	 * @covers ::bbp_current_user_can_publish_topics
	 */
	public function test_bbp_current_user_can_publish_topics() {
		$this->assertTrue( bbp_current_user_can_publish_topics() );
		$this->set_current_user( 0 );
		$this->assertSame( bbp_allow_anonymous(), bbp_current_user_can_publish_topics() );
	}

	/**
	 * @covers ::bbp_current_user_can_publish_replies
	 */
	public function test_bbp_current_user_can_publish_replies() {
		$this->assertTrue( bbp_current_user_can_publish_replies() );
		$this->set_current_user( 0 );
		$this->assertSame( bbp_allow_anonymous(), bbp_current_user_can_publish_replies() );
	}

	/**
	 * @covers ::bbp_get_forums_for_current_user
	 */
	public function test_bbp_get_forums_for_current_user() {
		$this->assertFalse( bbp_get_forums_for_current_user() );
		$forum_id = $this->factory->forum->create();
		$forums   = bbp_get_forums_for_current_user();
		$this->assertCount( 1, $forums );
		$this->assertSame( $forum_id, $forums[0]->ID );
	}

	/**
	 * @covers ::bbp_get_forums_for_current_user
	 */
	public function test_bbp_get_forums_for_current_user_resolves_filtered_ids_without_reindexing() {
		$forum_id = $this->factory->forum->create();
		$filter   = function() use ( $forum_id ) {
			return array( 'forum' => (string) $forum_id, 'invalid' => array( 123 ) );
		};

		add_filter( 'bbp_get_forums_for_current_user', $filter );
		try {
			$forums = bbp_get_forums_for_current_user();
			$this->assertSame( array( 'forum' ), array_keys( $forums ) );
			$this->assertSame( $forum_id, $forums['forum']->ID );
		} finally {
			remove_filter( 'bbp_get_forums_for_current_user', $filter );
		}
	}

	/**
	 * @covers ::bbp_current_user_can_access_create_forum_form
	 */
	public function test_bbp_current_user_can_access_create_forum_form() {
		$this->assertTrue( bbp_current_user_can_access_create_forum_form() );
		$this->set_current_user( 0 );
		$this->assertFalse( bbp_current_user_can_access_create_forum_form() );
	}

	/**
	 * @covers ::bbp_current_user_can_access_create_topic_form
	 */
	public function test_bbp_current_user_can_access_create_topic_form() {
		$this->assertTrue( bbp_current_user_can_access_create_topic_form() );
		$this->set_current_user( 0 );
		$this->assertFalse( bbp_current_user_can_access_create_topic_form() );
	}

	/**
	 * @covers ::bbp_current_user_can_access_create_reply_form
	 */
	public function test_bbp_current_user_can_access_create_reply_form() {
		$this->assertTrue( bbp_current_user_can_access_create_reply_form() );
		$this->set_current_user( 0 );
		$this->assertFalse( bbp_current_user_can_access_create_reply_form() );
	}

	/**
	 * @covers ::bbp_current_user_can_access_anonymous_user_form
	 */
	public function test_bbp_current_user_can_access_anonymous_user_form() {
		$this->assertFalse( bbp_current_user_can_access_anonymous_user_form() );
		$this->set_current_user( 0 );
		$this->assertSame( bbp_allow_anonymous(), bbp_current_user_can_access_anonymous_user_form() );
	}
}
