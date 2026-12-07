<?php

/**
 * Tests for the core filters.
 *
 * @group core
 * @group filters
 */
class BBP_Tests_Core_Filters extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_map_meta_caps
	 */
	public function test_meta_cap_maps_keep_existing_requirements() {
		$user_id  = $this->factory->user->create();
		$other_id = $this->factory->user->create();
		$filter   = '__return_empty_array';

		bbp_set_user_role( $user_id, bbp_get_participant_role() );

		$this->assertFalse( user_can( $user_id, 'manage_options' ) );
		$this->assertFalse( user_can( $user_id, 'edit_user', $other_id ) );
		$this->assertTrue( user_can( $user_id, 'edit_user', $user_id ) );

		add_filter( 'bbp_map_primary_meta_caps', $filter );
		try {
			$this->assertSame( array( 'do_not_allow' ), map_meta_cap( 'manage_options', $user_id ) );
			$this->assertSame( array( 'do_not_allow' ), map_meta_cap( 'edit_user', $user_id, $other_id ) );
			$this->assertFalse( user_can( $user_id, 'manage_options' ) );
			$this->assertFalse( user_can( $user_id, 'edit_user', $other_id ) );
			$this->assertTrue( user_can( $user_id, 'edit_user', $user_id ) );
		} finally {
			remove_filter( 'bbp_map_primary_meta_caps', $filter );
		}
	}

	/**
	 * Verify empty route query variables are removed before feed handling.
	 */
	public function test_request_filters_normalize_route_query_vars_first() {
		$this->assertSame( 5, has_filter( 'bbp_request', 'bbp_request_remove_empty_query_vars' ) );
		$this->assertSame( 10, has_filter( 'bbp_request', 'bbp_request_feed_trap' ) );
	}

	/**
	 * Verify public reply discovery filters are registered.
	 */
	public function test_public_reply_discovery_filters_are_registered() {
		$this->assertSame( 10, has_filter( 'rest_post_search_query', 'bbp_exclude_replies_from_non_public_topics' ) );
		$this->assertSame( 10, has_filter( 'wp_sitemaps_posts_query_args', 'bbp_exclude_replies_from_non_public_topics' ) );
		$this->assertSame( 10, has_filter( 'wp_sitemaps_posts_query_args', 'bbp_exclude_password_protected_sitemap_posts' ) );
	}

	/**
	 * @covers ::_bbp_filter_locale
	 * @covers ::bbp_plugin_locale
	 */
	public function test_deprecated_locale_filter_runs_only_for_the_bbpress_domain() {
		$filtered = array();
		$filter   = function ( $locale, $domain ) use ( &$filtered ) {
			$filtered[] = array( $locale, $domain );

			return 'bbpress-' . $locale;
		};

		add_filter( 'bbpress_locale', $filter, 10, 2 );
		try {
			$this->assertSame( 'en_US', apply_filters( 'plugin_locale', 'en_US', 'other-domain' ) );
			$this->assertSame( 'bbpress-en_US', apply_filters( 'plugin_locale', 'en_US', 'bbpress' ) );
			$this->assertSame( array( array( 'en_US', 'bbpress' ) ), $filtered );
		} finally {
			remove_filter( 'bbpress_locale', $filter, 10 );
		}
	}
}
