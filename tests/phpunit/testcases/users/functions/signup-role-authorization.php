<?php

/**
 * Tests for forum role authorization during user registration.
 *
 * @group users
 * @group capabilities
 */
class BBP_Tests_Users_Functions_Signup_Role_Authorization extends BBP_UnitTestCase {

	protected $old_post;
	protected $old_errors;
	protected $old_screen;
	protected $old_default_role;
	protected $old_add_new_users;

	public function setUp(): void {
		parent::setUp();

		$this->old_post          = $_POST;
		$this->old_errors        = bbpress()->errors;
		$this->old_screen        = isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : null;
		$this->old_default_role  = get_option( '_bbp_default_role', false );
		$this->old_add_new_users = get_site_option( 'add_new_users', false );
		$_POST                   = array();
		bbpress()->errors        = new WP_Error();

		update_option( '_bbp_default_role', bbp_get_participant_role() );
		update_site_option( 'add_new_users', true );
		set_current_screen( 'user-new' );
	}

	public function tearDown(): void {
		remove_filter( 'bbp_get_user_editable_forum_roles', array( $this, 'hide_moderator_role' ) );
		remove_filter( 'bbp_get_user_editable_forum_roles', array( $this, 'allow_staff_roles' ) );
		delete_option( 'new_user_bbp-role-authorization' );

		if ( false === $this->old_default_role ) {
			delete_option( '_bbp_default_role' );
		} else {
			update_option( '_bbp_default_role', $this->old_default_role );
		}

		if ( false === $this->old_add_new_users ) {
			delete_site_option( 'add_new_users' );
		} else {
			update_site_option( 'add_new_users', $this->old_add_new_users );
		}

		$_POST                     = $this->old_post;
		bbpress()->errors          = $this->old_errors;
		$GLOBALS['current_screen'] = $this->old_screen;
		if ( null === $this->old_screen ) {
			unset( $GLOBALS['current_screen'] );
		}

		parent::tearDown();
	}

	protected function set_actor( $caps = array(), $forum_role = 'bbp_participant' ) {
		$actor_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$actor    = get_userdata( $actor_id );

		foreach ( $caps as $cap ) {
			$actor->add_cap( $cap );
		}

		bbp_set_user_role( $actor_id, $forum_role );
		$this->set_current_user( $actor_id );
		set_current_screen( 'user-new' );

		return $actor_id;
	}

	protected function get_role_field() {
		ob_start();
		bbp_add_user_form_role_field();
		return ob_get_clean();
	}

	/**
	 * @dataProvider create_only_roles
	 * @covers ::bbp_validate_registration_role
	 * @covers ::bbp_user_add_role_on_register
	 */
	public function test_create_only_actor_cannot_choose_a_forum_role( $role ) {
		$this->set_actor( array( 'create_users' ) );
		$this->assertTrue( current_user_can( 'create_users' ) );
		$this->assertFalse( current_user_can( 'promote_users' ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		$this->assertFalse( bbp_is_user_keymaster() );
		$this->assertSame( '', $this->get_role_field() );

		$_POST['bbp-forums-role'] = $role;
		$target_id                = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $target_id ) );
		$this->assertFalse( user_can( $target_id, 'moderate' ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function create_only_roles() {
		return array(
			'moderator' => array( 'bbp_moderator' ),
			'keymaster' => array( 'bbp_keymaster' ),
			'spectator' => array( 'bbp_spectator' ),
			'blocked'   => array( 'bbp_blocked' ),
		);
	}

	/**
	 * @dataProvider promoter_roles
	 * @covers ::bbp_validate_registration_role
	 * @covers ::bbp_user_add_role_on_register
	 */
	public function test_non_staff_promoter_can_only_assign_editable_roles( $requested, $expected ) {
		$this->set_actor( array( 'create_users', 'promote_users' ) );
		$this->assertTrue( current_user_can( 'promote_users' ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		$this->assertFalse( bbp_is_user_keymaster() );

		$_POST['bbp-forums-role'] = $requested;
		$target_id                = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$this->assertSame( $expected, bbp_get_user_role( $target_id ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function promoter_roles() {
		return array(
			'moderator'   => array( 'bbp_moderator', 'bbp_participant' ),
			'keymaster'   => array( 'bbp_keymaster', 'bbp_participant' ),
			'participant' => array( 'bbp_participant', 'bbp_participant' ),
			'spectator'   => array( 'bbp_spectator', 'bbp_spectator' ),
			'blocked'     => array( 'bbp_blocked', 'bbp_blocked' ),
		);
	}

	/**
	 * @dataProvider staff_roles
	 * @covers ::bbp_validate_registration_role
	 */
	public function test_staff_assignment_preserves_the_keymaster_restriction( $actor_role, $requested, $expected ) {
		$this->set_actor( array( 'create_users', 'promote_users', 'manage_options' ), $actor_role );
		$this->assertSame( $expected, bbp_validate_registration_role( $requested ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function staff_roles() {
		return array(
			'keymaster assigns moderator' => array( 'bbp_keymaster', 'bbp_moderator', 'bbp_moderator' ),
			'keymaster assigns keymaster' => array( 'bbp_keymaster', 'bbp_keymaster', 'bbp_keymaster' ),
			'admin assigns moderator'     => array( 'bbp_participant', 'bbp_moderator', 'bbp_moderator' ),
			'admin requests keymaster'    => array( 'bbp_participant', 'bbp_keymaster', 'bbp_participant' ),
		);
	}

	/**
	 * @covers ::bbp_add_user_form_role_field
	 */
	public function test_non_staff_promoter_role_selector_excludes_staff_roles() {
		$this->set_actor( array( 'promote_users' ) );
		$output = $this->get_role_field();

		$this->assertStringContainsString( 'name="bbp-forums-role"', $output );
		$this->assertStringContainsString( 'value="bbp_participant"', $output );
		$this->assertStringContainsString( 'value="bbp_spectator"', $output );
		$this->assertStringContainsString( 'value="bbp_blocked"', $output );
		$this->assertStringNotContainsString( 'value="bbp_moderator"', $output );
		$this->assertStringNotContainsString( 'value="bbp_keymaster"', $output );
	}

	/**
	 * @covers ::bbp_add_user_form_role_field
	 * @covers ::bbp_validate_registration_role
	 */
	public function test_filtered_role_policy_applies_to_the_selector_and_registration() {
		$this->set_actor( array( 'create_users', 'promote_users', 'manage_options' ), bbp_get_keymaster_role() );
		add_filter( 'bbp_get_user_editable_forum_roles', array( $this, 'hide_moderator_role' ) );

		$this->assertStringNotContainsString( 'value="bbp_moderator"', $this->get_role_field() );
		$this->assertSame( bbp_get_default_role(), bbp_validate_registration_role( bbp_get_moderator_role() ) );
	}

	public function hide_moderator_role( $roles ) {
		unset( $roles[ bbp_get_moderator_role() ] );
		return $roles;
	}

	/**
	 * @covers ::bbp_validate_registration_role
	 */
	public function test_filtered_role_policy_preserves_custom_assignment_without_bypassing_keymaster_guard() {
		$this->set_actor( array( 'create_users', 'promote_users' ) );
		add_filter( 'bbp_get_user_editable_forum_roles', array( $this, 'allow_staff_roles' ) );

		$this->assertSame( bbp_get_moderator_role(), bbp_validate_registration_role( bbp_get_moderator_role() ) );
		$this->assertSame( bbp_get_default_role(), bbp_validate_registration_role( bbp_get_keymaster_role() ) );
	}

	public function allow_staff_roles( $roles ) {
		return bbp_get_dynamic_roles();
	}

	/**
	 * @dataProvider signup_actors
	 * @covers ::bbp_user_add_role_to_signup_meta
	 * @covers ::bbp_user_add_role_on_invite
	 * @covers ::bbp_user_add_role_on_activate
	 */
	public function test_signup_and_invitation_metadata_follow_assignment_policy( $caps, $actor_role, $expected ) {
		$target_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->set_actor( $caps, $actor_role );
		$_POST['bbp-forums-role'] = bbp_get_moderator_role();

		$meta = bbp_user_add_role_to_signup_meta( array( 'other' => 'keep' ) );
		$this->assertSame(
			array(
				'other'        => 'keep',
				'bbp_new_role' => $expected,
			),
			$meta
		);

		update_option( 'new_user_bbp-role-authorization', array( 'other' => 'keep' ) );
		bbp_user_add_role_on_invite( $target_id, 'subscriber', 'bbp-role-authorization' );
		$this->assertSame( $meta, get_option( 'new_user_bbp-role-authorization' ) );

		$this->set_current_user( 0 );
		set_current_screen( 'front' );
		bbp_user_add_role_on_activate( $target_id, '', $meta );
		$this->assertSame( $expected, bbp_get_user_role( $target_id ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function signup_actors() {
		return array(
			'create only' => array( array( 'create_users' ), 'bbp_participant', 'bbp_participant' ),
			'promoter'    => array( array( 'create_users', 'promote_users' ), 'bbp_participant', 'bbp_participant' ),
			'keymaster'   => array( array( 'create_users', 'promote_users' ), 'bbp_keymaster', 'bbp_moderator' ),
			'admin'       => array( array( 'create_users', 'promote_users', 'manage_options' ), 'bbp_participant', 'bbp_moderator' ),
		);
	}

	/**
	 * @dataProvider default_roles
	 * @covers ::bbp_validate_registration_role
	 * @covers ::bbp_user_add_role_on_register
	 */
	public function test_public_registration_preserves_the_configured_default_role( $default_role ) {
		$this->set_current_user( 0 );
		set_current_screen( 'front' );
		update_option( '_bbp_default_role', $default_role );
		$_POST['bbp-forums-role'] = bbp_get_keymaster_role();
		$target_id                = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$this->assertSame( $default_role, bbp_get_user_role( $target_id ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function default_roles() {
		return array(
			'participant' => array( 'bbp_participant' ),
			'moderator'   => array( 'bbp_moderator' ),
		);
	}

	/**
	 * @covers ::bbp_user_add_role_to_signup_meta
	 */
	public function test_existing_trusted_signup_role_is_preserved() {
		$this->set_actor( array( 'create_users' ) );
		$_POST['bbp-forums-role'] = bbp_get_keymaster_role();
		$meta                     = array(
			'other'        => 'keep',
			'bbp_new_role' => bbp_get_moderator_role(),
		);

		$this->assertSame( $meta, bbp_user_add_role_to_signup_meta( $meta ) );
	}

	/**
	 * @dataProvider invalid_posted_roles
	 * @covers ::bbp_user_add_role_on_register
	 */
	public function test_missing_or_malformed_role_uses_the_default( $role ) {
		$this->set_actor( array( 'create_users', 'promote_users' ) );
		if ( null === $role ) {
			unset( $_POST['bbp-forums-role'] );
		} else {
			$_POST['bbp-forums-role'] = $role;
		}

		$target_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $target_id ) );
		$this->assertFalse( bbp_has_errors() );
	}

	public static function invalid_posted_roles() {
		return array(
			'missing' => array( null ),
			'empty'   => array( '' ),
			'array'   => array( array( 'bbp_moderator' ) ),
			'unknown' => array( 'not-a-forum-role' ),
		);
	}
}
