<?php

/**
 * Tests notification defaults while another user is listed.
 *
 * @group users
 * @group notifications
 */
class BBP_Tests_Users_Notification_Identity extends BBP_UnitTestCase {
	protected $listed;

	public function inherited_preference( $preference, $user_id ) {
		return $this->listed === $user_id;
	}

	public function test_notification_defaults_use_current_user_and_keep_explicit_recipients() {
		$viewer        = $this->factory->user->create();
		$listed        = $this->factory->user->create();
		$old_query     = bbpress()->user_query;
		$old_displayed = bbpress()->displayed_user;
		$this->listed = $listed;
		add_filter( 'bbp_get_user_notification_inherited_preference', array( $this, 'inherited_preference' ), 10, 2 );
		bbp_update_user_notification_preferences( $listed, array( 'mentions' => true ) );
		bbp_update_user_notification_preferences( $viewer, array( 'mentions' => false ) );
		$before = get_user_meta( $listed, '_bbp_notification_preferences', true );

		try {
			foreach ( array( 0, $viewer ) as $current ) {
				$this->set_current_user( $current );
				bbpress()->displayed_user = get_userdata( $listed );
				$this->assertTrue( bbp_has_users( array( 'include' => array( $listed ) ) ) );
				bbp_the_user();
				$this->assertSame( $current ? false : null, bbp_get_user_notification_preference( 0, 'mentions' ) );
				$this->assertFalse( bbp_get_user_notification_default( 0, 'mentions' ) );
				$this->assertTrue( bbp_get_user_notification_default( $listed, 'mentions' ) );
				$this->assertFalse( bbp_is_user_notification_enabled( 0, 'mentions' ) );
				$this->assertFalse( bbp_is_user_mention_email_enabled() );
				$this->assertTrue( bbp_is_user_mention_email_enabled( $listed ) );
				$this->assertSame( 0 !== $current, bbp_update_user_notification_preferences( 0, array( 'mentions' => true ) ) );
				$this->assertSame( $before, get_user_meta( $listed, '_bbp_notification_preferences', true ) );
				if ( $current ) {
					$this->assertTrue( bbp_get_user_notification_preference( 0, 'mentions' ) );
					$this->assertTrue( bbp_is_user_notification_enabled( 0, 'mentions' ) );
					$this->assertTrue( bbp_is_user_mention_email_enabled() );
				}
				$this->assertTrue( bbp_update_user_notification_preferences( $listed, array( 'mentions' => false ) ) );
				$this->assertFalse( bbp_get_user_notification_preference( $listed, 'mentions' ) );
				bbp_update_user_notification_preferences( $listed, array( 'mentions' => true ) );
			}
		} finally {
			remove_filter( 'bbp_get_user_notification_inherited_preference', array( $this, 'inherited_preference' ), 10 );
			bbpress()->user_query     = $old_query;
			bbpress()->displayed_user = $old_displayed;
			$this->set_current_user( 0 );
		}
	}
}
