<?php

/**
 * User URL interception argument tests.
 *
 * @group users
 * @group template
 * @group interception
 */
class BBP_Tests_Users_Template_Interception extends BBP_UnitTestCase {

	protected $displayed_user;
	protected $user_query;
	protected $user_id;
	protected $captured_args = array();

	public function setUp(): void {
		parent::setUp();
		$this->displayed_user = bbpress()->displayed_user;
		$this->user_query     = bbpress()->user_query;
		$this->user_id        = $this->factory->user->create();

		bbpress()->displayed_user = get_userdata( $this->user_id );
		bbpress()->user_query     = new BBP_User_Query();
	}

	public function tearDown(): void {
		bbpress()->displayed_user = $this->displayed_user;
		bbpress()->user_query     = $this->user_query;
		parent::tearDown();
	}

	/**
	 * @dataProvider url_getters
	 */
	public function test_interception_preserves_supplied_arguments( $getter, $hook, $has_nicename, $intercepts_defaults ) {
		add_filter( $hook, array( $this, 'intercept_url' ), 10, 10 );

		try {
			foreach ( array( $this->user_id, (string) $this->user_id, 0, null ) as $user_id ) {
				$args = array( $user_id );
				if ( $has_nicename ) {
					$args[] = 'supplied-nicename';
				}
				$args[]              = array( 'extra' => 'argument' );
				$args[]              = null;
				$expected            = $args;
				$expected[0]         = $this->user_id;
				$this->captured_args = array();

				$this->assertSame( home_url( '/intercepted/' ), call_user_func_array( $getter, $args ) );
				$this->assertSame( array( $expected ), $this->captured_args );
			}
		} finally {
			remove_filter( $hook, array( $this, 'intercept_url' ), 10 );
		}
	}

	/**
	 * @dataProvider url_getters
	 */
	public function test_interception_does_not_add_omitted_optional_arguments( $getter, $hook, $has_nicename, $intercepts_defaults ) {
		add_filter( $hook, array( $this, 'intercept_url' ), 10, 10 );

		try {
			$this->assertSame( home_url( '/intercepted/' ), $getter( $this->user_id ) );
			$this->assertSame( array( array( $this->user_id ) ), $this->captured_args );
		} finally {
			remove_filter( $hook, array( $this, 'intercept_url' ), 10 );
		}
	}

	/**
	 * @dataProvider url_getters
	 */
	public function test_interception_preserves_calls_without_arguments( $getter, $hook, $has_nicename, $intercepts_defaults ) {
		$expected = $getter();
		add_filter( $hook, array( $this, 'intercept_url' ), 10, 10 );

		try {
			if ( $intercepts_defaults ) {
				$this->assertSame( home_url( '/intercepted/' ), $getter() );
				$this->assertSame( array( array( $this->user_id ) ), $this->captured_args );
			} else {
				$this->assertSame( $expected, $getter() );
				$this->assertSame( array(), $this->captured_args );
			}
		} finally {
			remove_filter( $hook, array( $this, 'intercept_url' ), 10 );
		}
	}

	/**
	 * @dataProvider url_getters
	 */
	public function test_unavailable_users_do_not_reach_interception( $getter, $hook, $has_nicename, $intercepts_defaults ) {
		bbpress()->displayed_user = new WP_User();
		add_filter( $hook, array( $this, 'intercept_url' ), 10, 10 );

		try {
			$this->assertFalse( $getter() );
			$this->assertFalse( $getter( 0 ) );
			$this->assertSame( array(), $this->captured_args );
		} finally {
			remove_filter( $hook, array( $this, 'intercept_url' ), 10 );
		}
	}

	/**
	 * @dataProvider profile_url_getters
	 */
	public function test_named_nicename_preserves_the_omitted_user_id( $getter, $hook ) {
		if ( PHP_VERSION_ID < 80000 ) {
			$this->markTestSkipped( 'Named arguments require PHP 8.0.' );
		}

		add_filter( $hook, array( $this, 'intercept_url' ), 10, 10 );

		try {
			$this->assertSame(
				home_url( '/intercepted/' ),
				call_user_func_array( $getter, array( 'user_nicename' => 'supplied-nicename' ) )
			);
			$this->assertSame( array( array( $this->user_id, 'supplied-nicename' ) ), $this->captured_args );
		} finally {
			remove_filter( $hook, array( $this, 'intercept_url' ), 10 );
		}
	}

	/**
	 * Record every supplied hook argument and replace the URL.
	 */
	public function intercept_url( $user_id ) {
		$this->captured_args[] = func_get_args();
		return home_url( '/intercepted/' );
	}

	/**
	 * URL getter, interception hook, nicename parameter, and omitted-ID behavior.
	 */
	public static function url_getters() {
		return array(
			'profile'       => array( 'bbp_get_user_profile_url', 'bbp_pre_get_user_profile_url', true, true ),
			'profile edit'  => array( 'bbp_get_user_profile_edit_url', 'bbp_pre_get_user_profile_edit_url', true, false ),
			'favorites'     => array( 'bbp_get_favorites_permalink', 'bbp_pre_get_favorites_permalink', false, true ),
			'subscriptions' => array( 'bbp_get_subscriptions_permalink', 'bbp_pre_get_subscriptions_permalink', false, true ),
			'topics'        => array( 'bbp_get_user_topics_created_url', 'bbp_pre_get_user_topics_created_url', false, true ),
			'replies'       => array( 'bbp_get_user_replies_created_url', 'bbp_pre_get_user_replies_created_url', false, true ),
			'engagements'   => array( 'bbp_get_user_engagements_url', 'bbp_pre_get_user_engagements_url', false, true ),
			'mentions'      => array( 'bbp_get_user_mentions_url', 'bbp_pre_get_user_mentions_url', false, true ),
		);
	}

	/** Profile URL getters accepting a named nicename argument. */
	public static function profile_url_getters() {
		return array(
			'profile'      => array( 'bbp_get_user_profile_url', 'bbp_pre_get_user_profile_url' ),
			'profile edit' => array( 'bbp_get_user_profile_edit_url', 'bbp_pre_get_user_profile_edit_url' ),
		);
	}
}
