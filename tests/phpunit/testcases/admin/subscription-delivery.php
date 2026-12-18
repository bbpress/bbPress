<?php
/**
 * Subscription email settings and Site Health.
 *
 * @group admin
 * @group notifications
 */
class BBP_Tests_Admin_Subscription_Delivery extends BBP_UnitTestCase {
	public function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'bbp_admin' ) ) {
			require_once BBP_PLUGIN_DIR . 'includes/admin/actions.php';
		}

		bbp_admin();
	}

	public function test_delivery_rows_share_one_setting() {
		$sections = bbp_admin_get_settings_sections();
		$fields   = bbp_admin_get_settings_fields();
		$rows     = $fields['bbp_settings_subscriptions'];

		$this->assertSame( 'discussion', $sections['bbp_settings_subscriptions']['page'] );
		$this->assertSame( 'bbp_admin_setting_callback_subscriptions_section', $sections['bbp_settings_subscriptions']['callback'] );
		$this->assertArrayHasKey( '_bbp_enable_subscriptions', $rows );
		$this->assertArrayNotHasKey( '_bbp_enable_subscriptions', $fields['bbp_settings_features'] );
		$this->assertArrayNotHasKey( '_bbp_subscription_delivery', $fields['bbp_settings_features'] );

		$this->assertSame( 'bbp_admin_sanitize_subscription_delivery', $rows['_bbp_subscription_delivery']['sanitize_callback'] );
		foreach ( array( 'to', 'link', 'background', 'summary', 'test' ) as $row ) {
			$this->assertFalse( $rows[ 'bbp_delivery_' . $row ]['register'] );
		}
		$this->assertSame( 'manage_options', $rows['bbp_delivery_test']['capability'] );
	}

	/** @covers ::bbp_subscription_delivery_health */
	public function test_site_health_links_only_to_available_delivery_fields() {
		global $_parent_pages, $wp_settings_sections, $wp_settings_fields;

		$original = array( $_parent_pages, $wp_settings_sections, $wp_settings_fields );
		$user     = get_userdata( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$user->add_cap( bbp_admin()->minimum_capability );
		$this->set_current_user( $user->ID );

		try {
			$_parent_pages['bbpress'] = 'options-general.php';
			$wp_settings_sections     = array();
			$wp_settings_fields       = array();

			$this->assertSame( '', bbp_subscription_delivery_health()['actions'] );

			$section = 'bbp_settings_subscriptions';
			$fields  = bbp_admin_get_settings_fields();
			foreach ( array( 'bbpress' => 'options-general.php?page=bbpress', 'discussion' => 'options-discussion.php' ) as $page => $path ) {
				add_settings_section( $section, 'Custom title', '__return_false', $page );
				foreach ( array( '_bbp_subscription_delivery', 'bbp_delivery_test', 'bbp_delivery_to' ) as $id ) {
					$field = $fields[ $section ][ $id ];
					add_settings_field( $id, $field['title'], $field['callback'], $page, $section, $field['args'] );
				}

				$result = bbp_subscription_delivery_health();
				$this->assertSame( 'good', $result['status'] );
				$this->assertStringContainsString( admin_url( $path ) . '#bbp-test-recipient', $result['actions'] );
				$this->assertSame( admin_url( $path ) . '#bbp-delivery-group-to', bbp_get_subscription_delivery_settings_url( 'bbp_delivery_to' ) );

				$this->set_current_user( 0 );
				$this->assertSame( '', bbp_subscription_delivery_health()['actions'] );
				$this->set_current_user( $user->ID );

				unset( $wp_settings_fields[ $page ][ $section ]['bbp_delivery_test'] );
				$this->assertSame( '', bbp_subscription_delivery_health()['actions'] );
				unset( $wp_settings_sections[ $page ], $wp_settings_fields[ $page ] );
			}
		} finally {
			list( $_parent_pages, $wp_settings_sections, $wp_settings_fields ) = $original;
		}
	}

	/** @covers ::bbp_get_subscription_delivery */
	public function test_delivery_overrides_do_not_change_the_form_or_saved_settings() {
		$saved = array(
			'mode'       => 'group',
			'link'       => 'shared',
			'to'         => 'group@example.org',
			'background' => true,
		);
		update_option( '_bbp_subscription_delivery', $saved );

		$override = static function ( $delivery ) {
			$delivery['mode']       = 'individual';
			$delivery['link']       = 'personal';
			$delivery['to']         = 'override@example.org';
			$delivery['background'] = false;
			return $delivery;
		};

		add_filter( 'bbp_get_subscription_delivery', $override );
		try {
			$this->assertSame( 'individual', bbp_get_subscription_delivery()['mode'] );
			ob_start();
			foreach ( array( 'mode', 'link', 'to', 'background' ) as $row ) {
				bbp_admin_setting_callback_subscription_delivery( array( 'row' => $row ) );
			}
			$html = ob_get_clean();

			$document = new DOMDocument();
			$document->loadHTML( $html );
			$xpath = new DOMXPath( $document );
			$this->assertSame( 1, $xpath->query( '//input[@value="group" and @checked]' )->length );
			$this->assertSame( 1, $xpath->query( '//input[@value="shared" and @checked]' )->length );
			$this->assertSame( 1, $xpath->query( '//input[@id="bbp-delivery-background" and @checked]' )->length );
			$this->assertSame( $saved['to'], $xpath->evaluate( 'string(//input[@id="bbp-delivery-group-to"]/@value)' ) );
			$this->assertSame( $saved, bbp_admin_sanitize_subscription_delivery( array_diff_key( $saved, array( 'to' => true ) ) ) );
		} finally {
			remove_filter( 'bbp_get_subscription_delivery', $override );
		}

		$this->assertSame( $saved, bbp_get_subscription_delivery() );
	}

	/** @covers ::bbp_version_bump */
	public function test_upgrade_keeps_legacy_defaults_under_a_delivery_override() {
		delete_option( '_bbp_subscription_delivery' );
		update_option( '_bbp_db_version', 264 );
		$override = static function ( $delivery ) {
			$delivery['mode'] = 'individual';
			$delivery['link'] = 'personal';
			return $delivery;
		};

		add_filter( 'bbp_get_subscription_delivery', $override );
		try {
			bbp_version_bump();
			$this->assertSame( 'individual', bbp_get_subscription_delivery()['mode'] );
		} finally {
			remove_filter( 'bbp_get_subscription_delivery', $override );
		}

		$this->assertSame( 'group', bbp_get_subscription_delivery()['mode'] );
		$this->assertSame( 'none', bbp_get_subscription_delivery()['link'] );
	}

	public function test_group_address_is_optional_and_saved_for_later() {
		$input = array(
			'mode' => 'group',
			'link' => 'personal',
			'to'   => '',
		);

		$delivery = bbp_admin_sanitize_subscription_delivery( $input );
		$this->assertSame( 'shared', $delivery['link'] );
		$this->assertSame( '', $delivery['to'] );
		$input['to'] = 'mailbox@example.org';
		update_option( '_bbp_subscription_delivery', bbp_admin_sanitize_subscription_delivery( $input ) );
		$input['mode'] = 'individual';
		unset( $input['to'] );
		$this->assertSame( 'mailbox@example.org', bbp_admin_sanitize_subscription_delivery( $input )['to'] );
	}

	/** @covers ::bbp_admin_sanitize_subscription_delivery */
	public function test_malformed_delivery_settings_preserve_the_saved_preferences() {
		$delivery = array(
			'mode'       => 'group',
			'link'       => 'shared',
			'to'         => 'group@example.org',
			'background' => true,
		);
		update_option( '_bbp_subscription_delivery', $delivery );

		$this->assertSame( $delivery, bbp_admin_sanitize_subscription_delivery( 'invalid' ) );
		$this->assertSame( $delivery, bbp_admin_sanitize_subscription_delivery( array( 'link' => array() ) ) );
	}

	public function test_test_email_accepts_one_plain_address_only() {
		$this->assertSame( 'owner+test@example.org', bbp_admin_test_recipient( ' owner+test@example.org ' ) );
		$this->assertFalse( bbp_admin_test_recipient( '' ) );
		$this->assertFalse( bbp_admin_test_recipient( array( 'owner@example.org' ) ) );
		$this->assertFalse( bbp_admin_test_recipient( 'one@example.org,two@example.org' ) );
		$this->assertFalse( bbp_admin_test_recipient( "one@example.org\r\nBcc: two@example.org" ) );
	}
}
