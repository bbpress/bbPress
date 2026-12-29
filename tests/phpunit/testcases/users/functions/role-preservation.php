<?php

/**
 * Tests for independent WordPress and forum roles.
 *
 * @group users
 * @group capabilities
 * @group role-preservation
 */
class BBP_Tests_Users_Functions_Role_Preservation extends BBP_UnitTestCase {

	protected $profile_args = array();

	public function setUp(): void {
		parent::setUp();
		update_option( '_bbp_allow_global_access', 1 );
		update_option( '_bbp_default_role', bbp_get_participant_role() );
		$GLOBALS['wp_rest_server'] = new WP_REST_Server();
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	public function tearDown(): void {
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server'] = null;
		parent::tearDown();
	}

	protected function make_user( $role ) {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		bbp_set_user_role( $user_id, $role );
		return $user_id;
	}

	protected function revisit_as( $user_id ) {
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );
	}

	protected function request( $user_id, $body, $route = '' ) {
		if ( '' === $route ) {
			$route = '/wp/v2/users/' . $user_id;
		}
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	public static function role_changes() {
		$cases = array();
		foreach ( array( 'bbp_blocked', 'bbp_spectator', 'bbp_participant', 'bbp_moderator', 'bbp_keymaster' ) as $forum_role ) {
			foreach ( array( 'subscriber', 'editor', '' ) as $site_role ) {
				$cases[ $forum_role . '-' . $site_role ] = array( $forum_role, $site_role );
			}
		}
		return $cases;
	}

	/** @dataProvider role_changes */
	public function test_site_role_replacement_preserves_the_forum_role( $forum_role, $site_role ) {
		$user_id = $this->make_user( $forum_role );
		$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => $site_role ) ) );
		$this->assertSame( $forum_role, bbp_get_user_role( $user_id ) );
		$this->assertContains( $forum_role, get_userdata( $user_id )->roles );
		if ( '' !== $site_role ) {
			$this->assertContains( $site_role, get_userdata( $user_id )->roles );
		}
		$this->revisit_as( $user_id );
		$this->assertSame( $forum_role, bbp_get_user_role( $user_id ) );
	}

	/** @dataProvider role_changes */
	public function test_authorized_rest_site_role_change_preserves_the_forum_role( $forum_role, $site_role ) {
		$target = $this->make_user( $forum_role );
		$admin  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->revisit_as( $admin );
		$roles    = '' === $site_role ? array() : array( $site_role );
		$response = $this->request( $target, array( 'roles' => $roles ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $forum_role, bbp_get_user_role( $target ) );
		if ( is_multisite() ) {
			revoke_super_admin( $admin );
		}
	}

	public static function restrictions() {
		return array(
			'blocked-save'      => array( 'bbp_blocked', 1 ),
			'spectator-save'    => array( 'bbp_spectator', 1 ),
			'blocked-dynamic'   => array( 'bbp_blocked', 0 ),
			'spectator-dynamic' => array( 'bbp_spectator', 0 ),
		);
	}

	/** @dataProvider restrictions */
	public function test_self_rest_role_clear_cannot_remove_forum_restrictions( $forum_role, $mode ) {
		update_option( '_bbp_allow_global_access', $mode );
		$user_id = $this->make_user( $forum_role );
		$this->revisit_as( $user_id );
		$this->assertFalse( current_user_can( 'promote_users' ) );
		$response = $this->request( $user_id, array( 'roles' => array() ) );
		$this->assertContains( $response->get_status(), array( 200, 403 ) );
		$this->revisit_as( $user_id );
		$this->assertSame( $forum_role, bbp_get_user_role( $user_id ) );
		$this->assertFalse( current_user_can( 'participate' ) );
		$this->assertFalse( current_user_can( 'publish_replies' ) );
	}

	/** @dataProvider restrictions */
	public function test_self_profile_update_preserves_forum_restrictions( $forum_role, $mode ) {
		update_option( '_bbp_allow_global_access', $mode );
		$user_id = $this->make_user( $forum_role );
		$this->revisit_as( $user_id );
		$response = $this->request( $user_id, array( 'name' => 'Updated profile' ), '/wp/v2/users/me' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Updated profile', get_userdata( $user_id )->display_name );
		$this->assertSame( $forum_role, bbp_get_user_role( $user_id ) );
	}

	public function test_explicit_forum_role_replacement_does_not_restore_the_old_role() {
		$user_id = $this->make_user( bbp_get_blocked_role() );
		$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => bbp_get_spectator_role() ) ) );
		$this->assertSame( array( bbp_get_spectator_role() ), array_values( get_userdata( $user_id )->roles ) );
		bbp_set_user_role( $user_id, bbp_get_participant_role() );
		$this->assertSame( bbp_get_participant_role(), bbp_get_user_role( $user_id ) );
	}

	public function test_role_change_without_a_forum_role_does_not_create_one() {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$user    = get_userdata( $user_id );
		foreach ( array_keys( bbp_get_dynamic_roles() ) as $role ) {
			$user->remove_role( $role );
		}
		$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => 'editor' ) ) );
		$this->assertFalse( bbp_get_user_role( $user_id ) );
	}

	public function test_saved_automatic_role_refreshes_current_user_capabilities() {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$user    = get_userdata( $user_id );
		foreach ( array_keys( bbp_get_dynamic_roles() ) as $role ) {
			$user->remove_role( $role );
		}
		$this->revisit_as( $user_id );
		$this->assertSame( bbp_get_participant_role(), bbp_get_user_role( $user_id ) );
		$this->assertTrue( current_user_can( 'participate' ) );
	}


	public function test_automatic_role_assignment_requires_a_current_user_object() {
		$user_id = $this->make_user( bbp_get_participant_role() );
		$this->revisit_as( $user_id );
		$user = get_userdata( $user_id );
		$user->remove_role( bbp_get_participant_role() );
		$old_current_user       = bbpress()->current_user;
		bbpress()->current_user = false;
		try {
			bbp_set_current_user_default_role();
			$this->assertFalse( bbp_get_user_role( $user_id ) );
		} finally {
			bbpress()->current_user = $old_current_user;
		}
	}

	/** @group multisite */
	public function test_site_role_change_does_not_change_another_sites_forum_role() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'This test requires multisite.' );
		}
		$user_id = $this->make_user( bbp_get_blocked_role() );
		$site_id = $this->factory->blog->create();
		switch_to_blog( $site_id );
		try {
			add_user_to_blog( $site_id, $user_id, 'subscriber' );
			bbp_set_user_role( $user_id, bbp_get_spectator_role() );
			$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => 'editor' ) ) );
			$this->assertSame( bbp_get_spectator_role(), bbp_get_user_role( $user_id ) );
		} finally {
			restore_current_blog();
		}
		$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
	}

	public function test_direct_role_replacement_can_remove_every_role() {
		$user_id = $this->make_user( bbp_get_blocked_role() );
		$user    = get_userdata( $user_id );
		$user->set_role( 'subscriber' );
		$this->assertSame( array( 'subscriber' ), array_values( get_userdata( $user_id )->roles ) );
	}

	/** @group multisite */
	public function test_direct_role_replacement_on_another_site_does_not_copy_forum_roles() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'This test requires multisite.' );
		}
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $user_id )->remove_role( bbp_get_participant_role() );
		$site_id = $this->factory->blog->create();
		switch_to_blog( $site_id );
		try {
			add_user_to_blog( $site_id, $user_id, 'subscriber' );
			bbp_set_user_role( $user_id, bbp_get_moderator_role() );
		} finally {
			restore_current_blog();
		}
		$user = new WP_User( $user_id, '', $site_id );
		$user->set_role( 'subscriber' );
		$this->assertFalse( bbp_get_user_role( $user_id ) );
		$this->assertSame( array( 'subscriber' ), array_values( get_userdata( $user_id )->roles ) );
	}


	public function record_profile_update( $user_id, $old_user_data, $userdata ) {
		$this->profile_args = array( $user_id, $old_user_data, $userdata );
	}

	public function test_profile_sub_action_receives_submitted_user_data() {
		$user_id = $this->make_user( bbp_get_blocked_role() );
		add_action( 'bbp_profile_update', array( $this, 'record_profile_update' ), 1, 3 );
		try {
			$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => 'subscriber' ) ) );
		} finally {
			remove_action( 'bbp_profile_update', array( $this, 'record_profile_update' ), 1 );
		}
		$this->assertSame( $user_id, $this->profile_args[0] );
		$this->assertInstanceOf( 'WP_User', $this->profile_args[1] );
		$this->assertSame( 'subscriber', $this->profile_args[2]['role'] );
		$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
	}

	public function test_profile_sub_action_keeps_two_argument_callers_compatible() {
		$user_id = $this->make_user( bbp_get_blocked_role() );
		$old_user = get_userdata( $user_id );
		add_action( 'bbp_profile_update', array( $this, 'record_profile_update' ), 1, 3 );
		try {
			bbp_profile_update( $user_id, $old_user );
		} finally {
			remove_action( 'bbp_profile_update', array( $this, 'record_profile_update' ), 1 );
		}
		$this->assertSame( array( $user_id, $old_user, array() ), $this->profile_args );
		$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
	}

	public function test_profile_form_can_replace_the_restored_forum_role() {
		$user_id = $this->make_user( bbp_get_blocked_role() );
		$admin   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->revisit_as( $admin );
		$old_post    = $_POST;
		$old_request = $_REQUEST;
		$old_method  = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$old_display = bbpress()->displayed_user;
		$query       = bbp_get_wp_query();
		$old_query   = clone $query;
		try {
			$query->bbp_is_single_user      = true;
			$query->bbp_is_single_user_edit = true;
			$query->bbp_is_single_user_home = false;
			bbpress()->displayed_user       = get_userdata( $user_id );
			$_SERVER['REQUEST_METHOD']      = 'POST';
			$_POST = $_REQUEST = array(
				'_wpnonce'        => wp_create_nonce( 'update-user_' . $user_id ),
				'bbp-forums-role' => bbp_get_participant_role(),
			);
			$this->assertSame( $user_id, wp_update_user( array( 'ID' => $user_id, 'role' => 'editor' ) ) );
			$this->assertSame( bbp_get_participant_role(), bbp_get_user_role( $user_id ) );
			$this->assertNotContains( bbp_get_blocked_role(), get_userdata( $user_id )->roles );
			$this->assertContains( 'editor', get_userdata( $user_id )->roles );
		} finally {
			$_POST = $old_post;
			$_REQUEST = $old_request;
			if ( null === $old_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $old_method;
			}
			bbpress()->displayed_user = $old_display;
			$query->bbp_is_single_user      = $old_query->bbp_is_single_user;
			$query->bbp_is_single_user_edit = $old_query->bbp_is_single_user_edit;
			$query->bbp_is_single_user_home = $old_query->bbp_is_single_user_home;
			if ( is_multisite() ) {
				revoke_super_admin( $admin );
			}
		}
	}

}
