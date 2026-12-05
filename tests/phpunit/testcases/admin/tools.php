<?php

/**
 * Tests for the admin tools functions.
 *
 * @group tools
 */
class BBP_Tests_Admin_Tools extends BBP_UnitTestCase {
	protected $old_current_user = 0;
	protected $keymaster_id;

	public function setUp(): void {
		parent::setUp();
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->keymaster_id = get_current_user_id();

		bbp_set_user_role( $this->keymaster_id, bbp_get_keymaster_role() );

		if ( ! function_exists( 'bbp_admin' ) ) {
			require_once BBP_PLUGIN_DIR . 'includes/admin/actions.php';
		}
		bbp_admin();

		if ( ! function_exists( 'bbp_admin_repair_page' ) ) {
			require_once BBP_PLUGIN_DIR . 'includes/admin/tools/repair.php';
			require_once BBP_PLUGIN_DIR . 'includes/admin/tools/upgrade.php';
		}
		if ( ! function_exists( 'bbp_admin_reset_page' ) ) {
			require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';
		}
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->set_current_user( $this->old_current_user );
	}

	protected function assert_unique_html_ids( $html ) {
		preg_match_all( '/\sid="([^"]+)"/', $html, $matches );
		$duplicates = array_filter(
			array_count_values( $matches[1] ),
			static function ( $count ) {
				return 1 < $count;
			}
		);

		$this->assertSame( array(), $duplicates, 'Duplicate HTML IDs: ' . implode( ', ', array_keys( $duplicates ) ) );
	}

	/**
	 * @covers ::bbp_admin_repair_page
	 */
	public function test_bbp_admin_repair() {
		$original_get   = $_GET;
		$original_tools = bbp_admin()->tools;
		$_GET           = array( 'page' => 'bbp-repair' );
		bbp_register_default_repair_tools();
		bbp_register_repair_tool(
			array(
				'id'        => 'bbp-test-select-action',
				'type'      => 'repair',
				'title'     => 'Test select action',
				'callbacks' => array(
					'run'    => '__return_true',
					'select' => '__return_true',
				),
				'priority'  => 999,
			)
		);

		try {
			ob_start();
			bbp_admin_repair_page();
			$output = ob_get_clean();

			$this->assertStringContainsString( 'name="page" value="bbp-repair"', $output );
			$this->assertStringContainsString( 'name="checked[]"', $output );
			$this->assertStringContainsString( 'name="_wpnonce"', $output );
			$this->assertStringContainsString( 'id="bbp-repair-tool-bbp-sync-topic-meta"', $output );
			$this->assertStringContainsString( 'class="bbp-repair-tools inactive"', $output );
			$this->assertStringContainsString( 'id="cb-select-bbp-sync-topic-meta"', $output );
			$this->assertStringContainsString( 'id="bbp-sync-topic-meta"', $output );
			$this->assertStringContainsString( 'id="cb-select-bbp-test-select-action"', $output );
			$this->assertStringContainsString( 'id="bbp-test-select-action-select"', $output );
			$this->assertStringContainsString( 'Select Recalculate topic references', $output );
			$this->assertStringNotContainsString( 'id="bbp-tool-version"', $output );
			$this->assertStringNotContainsString( 'id="version"', $output );
			$this->assertStringContainsString( 'name="action2"', $output );
			$this->assert_unique_html_ids( $output );
		} finally {
			$_GET              = $original_get;
			bbp_admin()->tools = $original_tools;
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_page
	 */
	public function test_bbp_admin_upgrade() {
		$original_get   = $_GET;
		$original_tools = bbp_admin()->tools;
		$_GET           = array( 'page' => 'bbp-upgrade' );
		bbp_register_default_repair_tools();

		try {
			ob_start();
			bbp_admin_upgrade_page();
			$output = ob_get_clean();

			$this->assertStringContainsString( 'name="page" value="bbp-upgrade"', $output );
			$this->assertStringContainsString( 'name="checked[]"', $output );
			$this->assertStringContainsString( 'name="_wpnonce"', $output );
			$this->assertStringContainsString( 'id="bbp-repair-tool-bbp-user-topic-engagements-move"', $output );
			$this->assertStringContainsString( 'class="bbp-repair-tools inactive"', $output );
			$this->assertStringContainsString( 'id="cb-select-bbp-user-topic-engagements-move"', $output );
			$this->assertStringContainsString( 'id="bbp-user-topic-engagements-move"', $output );
			$this->assertStringContainsString( 'Select Upgrade user topic engagements', $output );
			$this->assertStringContainsString( 'id="bbp-tool-version"', $output );
			$this->assertStringContainsString( 'id="version"', $output );
			$this->assertStringContainsString( 'name="action2"', $output );
			$this->assert_unique_html_ids( $output );
		} finally {
			$_GET              = $original_get;
			bbp_admin()->tools = $original_tools;
		}
	}

	public function tool_screens() {
		return array( array( 'repair', 'bbp_admin_repair_page', 4 ), array( 'upgrade', 'bbp_admin_upgrade_page', 5 ) );
	}

	/** @dataProvider tool_screens */
	public function test_empty_tools_screen_uses_its_actual_column_count( $type, $callback, $columns ) {
		$old_get = $_GET;
		$_GET    = array( 'page' => 'bbp-' . $type );
		add_filter( 'bbp_repair_list', '__return_empty_array' );
		try {
			ob_start();
			call_user_func( $callback );
			$output = ob_get_clean();
			$this->assertStringContainsString( 'colspan="' . $columns . '"', $output );
			$this->assertStringContainsString( 'No repair tools match this criteria.', $output );
			$this->assertStringContainsString( 'name="page" value="bbp-' . $type . '"', $output );
			$this->assert_unique_html_ids( $output );
		} finally {
			remove_filter( 'bbp_repair_list', '__return_empty_array' );
			$_GET = $old_get;
		}
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 * @ticket 3695
	 */
	public function test_bbp_admin_repair_handler() {
		$original_get             = $_GET;
		$original_method          = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$_GET                     = array( 'action' => 'not-run' );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		try {
			$this->assertNull( bbp_admin_repair_handler() );
		} finally {
			$_GET = $original_get;
			if ( is_null( $original_method ) ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $original_method;
			}
		}
	}

	/**
	 * @covers ::bbp_admin_tools_repair_help
	 * @ticket 3695
	 */
	public function test_bbp_admin_tools_repair_help() {
		$previous = get_current_screen();
		set_current_screen( 'tools_page_bbp-repair' );

		try {
			bbp_admin_tools_repair_help();
			$tabs = get_current_screen()->get_help_tabs();
			$this->assertArrayHasKey( 'repair_forums', $tabs );
			$this->assertStringContainsString( 'bbPress: Repair Forums', $tabs['repair_forums']['content'] );
			$this->assertStringContainsString( 'bbPress Documentation', get_current_screen()->get_help_sidebar() );
		} finally {
			$GLOBALS['current_screen'] = $previous;
		}
	}

	/**
	 * @covers ::bbp_admin_tools_reset_help
	 * @ticket 3695
	 */
	public function test_bbp_admin_tools_reset_help() {
		$previous = get_current_screen();
		set_current_screen( 'tools_page_bbp-reset' );

		try {
			bbp_admin_tools_reset_help();
			$tabs = get_current_screen()->get_help_tabs();
			$this->assertArrayHasKey( 'reset_forums', $tabs );
			$this->assertStringContainsString( 'bbPress: Reset Forums', $tabs['reset_forums']['content'] );
		} finally {
			$GLOBALS['current_screen'] = $previous;
		}
	}

	/**
	 * @covers ::bbp_admin_tools_converter_help
	 * @ticket 3695
	 */
	public function test_bbp_admin_tools_converter_help() {
		$previous = get_current_screen();
		set_current_screen( 'tools_page_bbp-converter' );

		try {
			bbp_admin_tools_converter_help();
			$tabs = get_current_screen()->get_help_tabs();
			$this->assertSame( array( 'overview', 'database_settings', 'importer_options' ), array_keys( $tabs ) );
			$this->assertStringContainsString( 'bbPress: Import Forums', $tabs['overview']['content'] );
		} finally {
			$GLOBALS['current_screen'] = $previous;
		}
	}

	/**
	 * @covers ::bbp_admin_tools_feedback
	 * @ticket 3695
	 */
	public function test_bbp_admin_tools_feedback() {
		$notices = bbp_admin()->notices;

		try {
			bbp_admin_tools_feedback( 'Repair complete', 'success', false );
			$this->assertStringContainsString( 'notice success', end( bbp_admin()->notices ) );
			$this->assertStringContainsString( '<p>Repair complete</p>', end( bbp_admin()->notices ) );
			$this->assertStringNotContainsString( 'is-dismissible', end( bbp_admin()->notices ) );
			$this->assertFalse( bbp_admin_tools_feedback( array( 'invalid' ) ) );
		} finally {
			bbp_admin()->notices = $notices;
		}
	}

	/**
	 * @ticket BBP3768
	 * @covers ::bbp_admin_reset_query_feedback
	 */
	public function test_bbp_admin_reset_query_feedback_reports_query_outcomes() {
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';

		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$args            = array( 'message' => 'Reset: %s' );

		try {
			$this->assertSame( 'Reset: Skipped.', bbp_admin_reset_query_feedback( $args ) );

			$args['query'] = 'SELECT 1';
			$this->assertSame( 'Reset: Success!', bbp_admin_reset_query_feedback( $args ) );

			$args['query'] = "DELETE FROM {$db->posts} WHERE 1 = 0";
			$this->assertSame( 'Reset: Success!', bbp_admin_reset_query_feedback( $args ) );

			$args['query'] = 'SELECT * FROM bbp_missing_reset_feedback_table';
			$this->assertSame( 'Reset: Failed!', bbp_admin_reset_query_feedback( $args ) );
		} finally {
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_reset_query_result
	 */
	public function test_bbp_admin_reset_query_result_reports_failure() {
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';

		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		try {
			$result = bbp_admin_reset_query_result(
				array(
					'query'   => 'SELECT * FROM bbp_missing_reset_result_table',
					'message' => 'Reset: %s'
				)
			);
			$this->assertSame( array( 'message' => 'Reset: Failed!', 'success' => false ), $result );
		} finally {
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @ticket BBP3794
	 * @covers ::bbp_admin_reset_query_result
	 */
	public function test_bbp_admin_reset_query_result_skips_non_string_query() {
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';

		$result = bbp_admin_reset_query_result(
			array(
				'query'     => array( 'SELECT 1' ),
				'message'   => 'Reset: %s',
				'responses' => array( 'skipped' => array( 'invalid' ) ),
			)
		);
		$this->assertSame( array( 'message' => 'Reset: Skipped.', 'success' => true ), $result );

		$result = bbp_admin_reset_query_result( array( 'message' => array( 'invalid' ) ) );
		$this->assertSame( array( 'message' => 'Resetting&hellip;', 'success' => true ), $result );

		$invalid_args = static function() {
			return 'invalid';
		};
		add_filter( 'bbp_after_admin_reset_query_feedback_parse_args', $invalid_args );
		try {
			$result = bbp_admin_reset_query_result( array( 'message' => 'Reset: %s' ) );
		} finally {
			remove_filter( 'bbp_after_admin_reset_query_feedback_parse_args', $invalid_args );
		}
		$this->assertSame( array( 'message' => 'Resetting&hellip;', 'success' => true ), $result );
	}

	/**
	 * @covers ::bbp_admin_reset_database
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_bbp_admin_reset_database_uses_explicit_imported_user_option() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Imported user deletion is unavailable on multisite.' );
		}
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';

		$user_id  = $this->factory->user->create();
		$forum_id = bbp_insert_forum( array( 'post_title' => 'Reset forum' ) );
		update_user_meta( $user_id, '_bbp_old_user_id', 42 );

		$old_post = $_POST;
		$_POST['bbpress-delete-imported-users'] = '1';
		try {
			$result = bbp_admin_reset_database( false, false );
		} finally {
			$_POST = $old_post;
		}

		$this->assertTrue( $result['success'] );
		$this->assertNotEmpty( $result['messages'] );
		$this->assertFalse( bbp_is_forum( $forum_id ) );
		$this->assertNotFalse( get_userdata( $user_id ) );
		$this->assertEmpty( get_user_meta( $user_id, '_bbp_old_user_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_reset_database
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_bbp_admin_reset_database_deletes_imported_users_when_requested() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Imported user deletion is unavailable on multisite.' );
		}
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/reset.php';

		$user_id = $this->factory->user->create();
		update_user_meta( $user_id, '_bbp_old_user_id', 42 );
		$result = bbp_admin_reset_database( true, false );

		$this->assertTrue( $result['success'] );
		$this->assertFalse( get_userdata( $user_id ) );
	}

	/**
	 * @covers ::bbp_admin_repair_list
	 * @ticket 3695
	 */
	public function test_bbp_admin_repair_list() {
		$original_get   = $_GET;
		$original_tools = bbp_admin()->tools;
		$_GET           = array( 's' => 'Recount' );
		bbp_register_default_repair_tools();
		$filter = static function ( $tools ) {
			$tools['invalid-tool']  = false;
			$tools['invalid-title'] = array(
				'title'    => array( 'Recount invalid' ),
				'priority' => 100001
			);
			$tools['custom-tool']   = array(
				'type'        => 'repair',
				'title'       => 'Recount custom',
				'description' => 'Custom tool',
				'callbacks'   => array( 'run' => '__return_true' ),
				'priority'    => 100002,
				'overhead'    => 'low',
				'version'     => '2.7',
				'components'  => 'forums'
			);
			return $tools;
		};
		add_filter( 'bbp_get_admin_repair_tools', $filter );

		try {
			$this->assertArrayHasKey( 'bbp-forum-subforums', bbp_admin()->tools );

			$list = bbp_admin_repair_list();
			$this->assertNotEmpty( $list );
			foreach ( $list as $tool ) {
				$this->assertSame( 'repair', $tool['type'] );
				$this->assertStringContainsString( 'recount', strtolower( $tool['title'] ) );
			}
			$this->assertSame( 'custom-tool', $list[100002]['id'] );
			$this->assertSame( '2.7', $list[100002]['version'] );
			$this->assertSame( 'forums', $list[100002]['components'] );
			$this->assertArrayNotHasKey( 100001, $list );
		} finally {
			$_GET              = $original_get;
			bbp_admin()->tools = $original_tools;
			remove_filter( 'bbp_get_admin_repair_tools', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 * @ticket BBP2664
	 */
	public function test_bbp_admin_repair_topic_reply_count() {
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create_many( 2, array( 'post_parent' => $topic_id ) );
		$this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_status' => bbp_get_pending_status_id(),
		) );
		bbp_update_topic_reply_count( $topic_id, 9 );

		$public_statuses = function ( $statuses ) {
			$statuses[] = bbp_get_pending_status_id();
			return $statuses;
		};
		add_filter( 'bbp_get_public_reply_statuses', $public_statuses );
		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame( 9, bbp_get_topic_reply_count( $topic_id, true ) );

		$result = bbp_admin_repair_topic_reply_count();
		$this->assertSame( 1, bbp_admin_repair_topic_reply_count_dry_run()[0] );
		remove_filter( 'bbp_get_public_reply_statuses', $public_statuses );

		$this->assertSame( 0, $result[0] );
		$this->assertSame( 3, bbp_get_topic_reply_count( $topic_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_uses_current_database_values() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		bbp_update_topic_reply_count( $topic_id, 1 );
		$this->assertSame( 1, bbp_get_topic_reply_count( $topic_id, true ) );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $topic_id,
					'meta_key'   => '_bbp_reply_count',
					'meta_value' => 1,
				)
			)
		);

		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_reply_count'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_repairs_missing_meta() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		bbp_update_topic_reply_count( $topic_id, 1 );
		$this->assertSame(
			1,
			$db->delete( $db->postmeta, array( 'post_id' => $topic_id, 'meta_key' => '_bbp_reply_count' ) )
		);

		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			0,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_reply_count'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_detects_malformed_meta_strings() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		bbp_update_topic_reply_count( $topic_id, 1 );
		$this->assertSame(
			1,
			$db->update( $db->postmeta, array( 'meta_value' => '01' ), array( 'post_id' => $topic_id, 'meta_key' => '_bbp_reply_count' ) )
		);

		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			'01',
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_reply_count'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_run_clears_stale_cache_when_database_matches() {
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		bbp_update_topic_reply_count( $topic_id, 1 );
		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_reply_count', true ) );
		$meta_cache                     = wp_cache_get( $topic_id, 'post_meta' );
		$meta_cache['_bbp_reply_count'] = array( '99' );
		$this->assertTrue( wp_cache_set( $topic_id, $meta_cache, 'post_meta' ) );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_reply_count', true ) );

		$this->assertSame( 1, bbp_admin_repair_topic_reply_count_dry_run()[0] );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_reply_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_topic_reply_count()[0] );
		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_reply_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_repairs_non_public_topic_meta() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_pending_status_id() ) );

		update_post_meta( $topic_id, '_bbp_reply_count', 7 );
		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame( '7', get_post_meta( $topic_id, '_bbp_reply_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_topic_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_reply_count' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_reply_count_dry_run_counts_multiple_topics() {
		$topic_ids = $this->factory->topic->create_many( 3 );

		foreach ( $topic_ids as $topic_id ) {
			bbp_update_topic_reply_count( $topic_id, 0 );
		}

		update_post_meta( reset( $topic_ids ), '_bbp_reply_count', 9 );
		update_post_meta( end( $topic_ids ), '_bbp_reply_count', 9 );

		$dry_run = bbp_admin_repair_topic_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 2 topics', $dry_run[1] );
		$this->assertSame( '9', get_post_meta( reset( $topic_ids ), '_bbp_reply_count', true ) );
		$this->assertSame( '9', get_post_meta( end( $topic_ids ), '_bbp_reply_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 * @ticket BBP2664
	 */
	public function test_bbp_admin_repair_topic_voice_count() {
		$u = $this->factory->user->create_many( 2 );

		$f = $this->factory->forum->create();

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_author' => $u[0],
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_author' => $u[1],
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$count = bbp_get_topic_voice_count( $t );
		$this->assertSame( '3', $count );

		$pending_user_id = $this->factory->user->create();
		$this->factory->reply->create( array(
			'post_author' => $pending_user_id,
			'post_parent' => $t,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta'  => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		// Delete the topic _bbp_voice_count meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_voice_count' ) );
		delete_post_meta( $t, '_bbp_engagement', $pending_user_id );

		$count = bbp_get_topic_voice_count( $t );
		$this->assertSame( '0', $count );

		// Repair the topic voice count meta.
		$public_statuses = function ( $statuses ) {
			$statuses[] = bbp_get_pending_status_id();
			return $statuses;
		};
		add_filter( 'bbp_get_public_reply_statuses', $public_statuses );

		$engagements = get_post_meta( $t, '_bbp_engagement', false );
		$dry_run     = bbp_admin_repair_topic_voice_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Engagements would be repaired in 1 topic', $dry_run[1] );
		$this->assertStringContainsString( 'Voice counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame( $engagements, get_post_meta( $t, '_bbp_engagement', false ) );
		$this->assertFalse( metadata_exists( 'post', $t, '_bbp_voice_count' ) );

		$result = bbp_admin_repair_topic_voice_count();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( 'Complete!', $result[1] );
		$this->assertSame( 1, bbp_admin_repair_topic_voice_count_dry_run()[0] );
		remove_filter( 'bbp_get_public_reply_statuses', $public_statuses );

		$count = bbp_get_topic_voice_count( $t );
		$this->assertSame( '4', $count );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_excludes_anonymous_authors() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => 0,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );

		$this->factory->reply->create( array(
			'post_author' => 0,
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		$result = bbp_admin_repair_topic_voice_count();

		$this->assertSame( 0, $result[0] );
		$this->assertSame( 0, bbp_get_topic_voice_count( $topic_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_uses_current_database_values() {
		$db        = bbp_db();
		$user_id   = $this->factory->user->create();
		$forum_id  = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );

		$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_voice_count', false ) );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $topic_id,
					'meta_key'   => '_bbp_engagement',
					'meta_value' => $user_id,
				)
			)
		);
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $topic_id,
					'meta_key'   => '_bbp_voice_count',
					'meta_value' => 99,
				)
			)
		);

		$dry_run = bbp_admin_repair_topic_voice_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Engagements would be repaired in 1 topic', $dry_run[1] );
		$this->assertStringContainsString( 'Voice counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_engagement'", $topic_id ) )
		);
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_voice_count'", $topic_id ) )
		);

		$result = bbp_admin_repair_topic_voice_count();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_voice_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_detects_malformed_meta_strings() {
		$db        = bbp_db();
		$user_id   = $this->factory->user->create();
		$forum_id  = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );
		$malformed_user_id = '0' . $user_id;

		$this->assertSame(
			1,
			$db->update( $db->postmeta, array( 'meta_value' => $malformed_user_id ), array( 'post_id' => $topic_id, 'meta_key' => '_bbp_engagement' ) )
		);
		$this->assertSame(
			1,
			$db->update( $db->postmeta, array( 'meta_value' => '01' ), array( 'post_id' => $topic_id, 'meta_key' => '_bbp_voice_count' ) )
		);

		$dry_run = bbp_admin_repair_topic_voice_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Engagements would be repaired in 1 topic', $dry_run[1] );
		$this->assertStringContainsString( 'Voice counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			$malformed_user_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_engagement'", $topic_id ) )
		);
		$this->assertSame(
			'01',
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_voice_count'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_voice_count()[0] );
		$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_voice_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_run_clears_stale_cache_when_database_matches() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );

		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_voice_count', true ) );
		$meta_cache                       = wp_cache_get( $topic_id, 'post_meta' );
		$meta_cache['_bbp_voice_count']   = array( '99' );
		$this->assertTrue( wp_cache_set( $topic_id, $meta_cache, 'post_meta' ) );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_voice_count', true ) );

		$this->assertSame( 1, bbp_admin_repair_topic_voice_count_dry_run()[0] );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_voice_count', true ) );

		$result = bbp_admin_repair_topic_voice_count();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_voice_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_repairs_non_public_topic_meta() {
		$user_id  = $this->factory->user->create();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_parent' => $forum_id,
			'post_status' => bbp_get_pending_status_id(),
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );

		update_post_meta( $topic_id, '_bbp_engagement', $user_id );
		update_post_meta( $topic_id, '_bbp_voice_count', 1 );

		$dry_run = bbp_admin_repair_topic_voice_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Engagements would be repaired in 1 topic', $dry_run[1] );
		$this->assertStringContainsString( 'Voice counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertTrue( metadata_exists( 'post', $topic_id, '_bbp_engagement' ) );
		$this->assertTrue( metadata_exists( 'post', $topic_id, '_bbp_voice_count' ) );

		$this->assertSame( 0, bbp_admin_repair_topic_voice_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_engagement' ) );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_voice_count' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count_dry_run
	 * @covers ::bbp_admin_repair_topic_voice_count_process
	 */
	public function test_bbp_admin_repair_topic_voice_count_dry_run_counts_multiple_topics() {
		$user_id   = $this->factory->user->create();
		$forum_id  = $this->factory->forum->create();
		$topic_ids = $this->factory->topic->create_many(
			3,
			array(
				'post_author' => $user_id,
				'post_parent' => $forum_id,
				'topic_meta'  => array(
					'forum_id' => $forum_id,
				),
			)
		);

		update_post_meta( reset( $topic_ids ), '_bbp_voice_count', 99 );
		update_post_meta( end( $topic_ids ), '_bbp_voice_count', 99 );

		$dry_run = bbp_admin_repair_topic_voice_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Engagements would be repaired in 0 topics', $dry_run[1] );
		$this->assertStringContainsString( 'Voice counts would be repaired in 2 topics', $dry_run[1] );
		$this->assertSame( '99', get_post_meta( reset( $topic_ids ), '_bbp_voice_count', true ) );
		$this->assertSame( '99', get_post_meta( end( $topic_ids ), '_bbp_voice_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 * @ticket BBP2664
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count() {

		$f = $this->factory->forum->create();

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$count = bbp_get_topic_reply_count( $t, true );
		$this->assertSame( 1, $count );

		$r = $this->factory->reply->create_many( 3, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		bbp_spam_reply( $r[0] );
		bbp_unapprove_reply( $r[2] );

		$count = bbp_get_topic_reply_count_hidden( $t, true );
		$this->assertSame( 2, $count );

		// Delete the topic _bbp_reply_count_hidden meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_reply_count_hidden' ) );

		$count = bbp_get_topic_reply_count_hidden( $t, true );
		$this->assertSame( 0, $count );

		// Preview and repair the topic hidden reply count meta.
		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'post', $t, '_bbp_reply_count_hidden' ) );

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertSame( 1, bbp_admin_repair_topic_hidden_reply_count_dry_run()[0] );

		$count = bbp_get_topic_reply_count_hidden( $t, true );
		$this->assertSame( 2, $count );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_uses_current_database_values() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		bbp_spam_reply( $reply_id );
		bbp_update_topic_reply_count_hidden( $topic_id, 1 );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $topic_id,
					'meta_key'   => '_bbp_reply_count_hidden',
					'meta_value' => 1,
				)
			)
		);

		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_reply_count_hidden'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_reply_count_hidden', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_detects_malformed_meta_strings() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		bbp_spam_reply( $reply_id );
		bbp_update_topic_reply_count_hidden( $topic_id, 1 );
		$this->assertSame(
			1,
			$db->update( $db->postmeta, array( 'meta_value' => '01' ), array( 'post_id' => $topic_id, 'meta_key' => '_bbp_reply_count_hidden' ) )
		);

		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame(
			'01',
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_reply_count_hidden'", $topic_id ) )
		);

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $topic_id, '_bbp_reply_count_hidden', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_removes_meta_without_hidden_replies() {
		$topic_id = $this->factory->topic->create();

		update_post_meta( $topic_id, '_bbp_reply_count_hidden', 7 );
		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame( '7', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_reply_count_hidden' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_removes_stored_zero_without_hidden_replies() {
		$topic_id = $this->factory->topic->create();

		$this->assertSame( '0', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );
		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 topic', $dry_run[1] );
		$this->assertSame( '0', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_reply_count_hidden' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_run_clears_stale_cache_when_database_matches() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		bbp_spam_reply( $reply_id );
		bbp_update_topic_reply_count_hidden( $topic_id, 1 );
		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );
		$meta_cache                            = wp_cache_get( $topic_id, 'post_meta' );
		$meta_cache['_bbp_reply_count_hidden'] = array( '99' );
		$this->assertTrue( wp_cache_set( $topic_id, $meta_cache, 'post_meta' ) );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );

		$this->assertSame( 1, bbp_admin_repair_topic_hidden_reply_count_dry_run()[0] );
		$this->assertSame( '99', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );

		$this->assertSame( 0, bbp_admin_repair_topic_hidden_reply_count()[0] );
		$this->assertSame( '1', get_post_meta( $topic_id, '_bbp_reply_count_hidden', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_topic_hidden_reply_count_dry_run_counts_multiple_topics() {
		$topic_ids = $this->factory->topic->create_many( 3 );

		delete_post_meta_by_key( '_bbp_reply_count_hidden' );
		update_post_meta( reset( $topic_ids ), '_bbp_reply_count_hidden', 9 );
		update_post_meta( end( $topic_ids ), '_bbp_reply_count_hidden', 9 );

		$dry_run = bbp_admin_repair_topic_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 2 topics', $dry_run[1] );
		$this->assertSame( '9', get_post_meta( reset( $topic_ids ), '_bbp_reply_count_hidden', true ) );
		$this->assertSame( '9', get_post_meta( end( $topic_ids ), '_bbp_reply_count_hidden', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 */
	public function test_bbp_admin_repair_forum_topic_count() {
		$c = $this->factory->forum->create( array(
			'forum_meta' => array(
				'forum_type' => 'category',
				'status'     => 'open',
			),
		) );

		$f = $this->factory->forum->create( array(
			'post_parent' => $c,
			'forum_meta' => array(
				'forum_id'   => $c,
				'forum_type' => 'forum',
				'status'     => 'open',
			),
		) );

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$count = bbp_get_forum_topic_count( $f, true, true );
		$this->assertSame( 1, $count );

		$t = $this->factory->topic->create_many( 3, array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		bbp_update_forum_topic_count( $c );
		bbp_update_forum_topic_count( $f );

		// Category topic count.
		$count = bbp_get_forum_topic_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count.
		$count = bbp_get_forum_topic_count( $c, true, true );
		$this->assertSame( 4, $count );

		// Category topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, true, true );
		$this->assertSame( 0, $count );

		// Forum topic count.
		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 4, $count );

		// Forum total topic count.
		$count = bbp_get_forum_topic_count( $f, true, true );
		$this->assertSame( 4, $count );

		// Forum topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $f, true, true );
		$this->assertSame( 0, $count );

		bbp_spam_topic( $t[0] );
		bbp_unapprove_topic( $t[2] );

		// Category topic count.
		$count = bbp_get_forum_topic_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count.
		$count = bbp_get_forum_topic_count( $c, true, true );
		$this->assertSame( 2, $count );

		// Category topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, true, true );
		$this->assertSame( 2, $count );

		// Forum topic count.
		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 2, $count );

		// Forum total topic count.
		$count = bbp_get_forum_topic_count( $f, true, true );
		$this->assertSame( 2, $count );

		// Forum topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $f, true, true );
		$this->assertSame( 2, $count );

		// Delete the _bbp_topic_count_hidden meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_topic_count_hidden' ) );

		// Delete the _bbp_total_topic_count_hidden meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_total_topic_count_hidden' ) );

		// Delete the _bbp_total_topic_count meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_total_topic_count' ) );

		// Delete the  _bbp_topic_count meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_topic_count' ) );

		// Category topic count.
		$count = bbp_get_forum_topic_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count.
		$count = bbp_get_forum_topic_count( $c, true, true );
		$this->assertSame( 0, $count );

		// Category topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, true, true );
		$this->assertSame( 0, $count );

		// Forum topic count.
		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 0, $count );

		// Forum total topic count.
		$count = bbp_get_forum_topic_count( $f, true, true );
		$this->assertSame( 0, $count );

		// Forum topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $f, false, true );
		$this->assertSame( 0, $count );

		// Repair the forum topic count meta.
		bbp_admin_repair_forum_topic_count();

		// Category topic count.
		$count = bbp_get_forum_topic_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count.
		$count = bbp_get_forum_topic_count( $c, true, true );
		$this->assertSame( 2, $count );

		// Category topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $c, true, true );
		$this->assertSame( 2, $count );

		// Forum topic count.
		$count = bbp_get_forum_topic_count( $f, false, true );
		$this->assertSame( 2, $count );

		// Forum total topic count.
		$count = bbp_get_forum_topic_count( $f, true, true );
		$this->assertSame( 2, $count );

		// Forum topic count hidden.
		$count = bbp_get_forum_topic_count_hidden( $f, true, true );
		$this->assertSame( 2, $count );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_dry_run_is_read_only() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();

		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_spam_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		foreach ( array( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' ) as $meta_key ) {
			update_post_meta( $forum_id, $meta_key, 99 );
		}

		$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );
		$cached_before = wp_cache_get( $forum_id, 'post_meta' );
		wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );
		$count_cache_key = 'bbp_child_counts:' . md5(
			serialize(
				array(
					'parent_id' => $forum_id,
					'post_type' => bbp_get_post_types(),
				)
			)
		) . ':' . wp_cache_get_last_changed( 'bbpress_posts' );
		$this->assertFalse( wp_cache_get( $count_cache_key, 'bbpress_posts' ) );
		$rows_before   = $db->get_results(
			$db->prepare(
				"SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' ) ORDER BY meta_id",
				$forum_id
			),
			ARRAY_A
		);

		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( $rows_before, $db->get_results(
			$db->prepare(
				"SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' ) ORDER BY meta_id",
				$forum_id
			),
			ARRAY_A
		) );
		$this->assertSame( $cached_before, wp_cache_get( $forum_id, 'post_meta' ) );
		$this->assertFalse( wp_cache_get( $count_cache_key, 'bbpress_posts' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_handles_recursive_totals_and_malformed_rows() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );

		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_pending_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		delete_post_meta_by_key( '_bbp_topic_count' );
		delete_post_meta_by_key( '_bbp_total_topic_count' );
		delete_post_meta_by_key( '_bbp_topic_count_hidden' );
		delete_post_meta_by_key( '_bbp_total_topic_count_hidden' );
		add_post_meta( $forum_id, '_bbp_topic_count', 1 );
		add_post_meta( $forum_id, '_bbp_topic_count', 1 );

		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 2 forums', $dry_run[1] );

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 0, bbp_get_forum_topic_count( $parent_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $parent_id, true, true ) );
		$this->assertSame( 0, bbp_get_forum_topic_count_hidden( $parent_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $parent_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND BINARY meta_key = '_bbp_topic_count'", $forum_id ) ) );
		$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_removes_rows_from_uncountable_forums() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();

		$this->assertNotFalse( $db->update( $db->posts, array( 'post_status' => 'draft' ), array( 'ID' => $forum_id ) ) );
		clean_post_cache( $forum_id );

		foreach ( array( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' ) as $meta_key ) {
			update_post_meta( $forum_id, $meta_key, 99 );
		}

		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_topic_count' ) );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_total_topic_count' ) );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_topic_count_hidden' ) );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_total_topic_count_hidden' ) );
		$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_preserves_count_filters() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$filter   = static function ( $counts, $parent_id ) use ( $forum_id ) {
			if ( $forum_id === $parent_id ) {
				$counts[ bbp_get_topic_post_type() ][ bbp_get_public_status_id() ] = 3;
			}

			return $counts;
		};

		add_filter( 'bbp_get_child_counts', $filter, 10, 2 );

		try {
			delete_post_meta( $forum_id, '_bbp_topic_count' );
			delete_post_meta( $forum_id, '_bbp_total_topic_count' );

			$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Topic counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
			$this->assertSame( 3, bbp_get_forum_topic_count( $forum_id, false, true ) );
			$this->assertSame( 3, bbp_get_forum_topic_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_child_counts', $filter, 10 );
			wp_delete_post( $topic_id, true );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_filtered_non_forum_ids() {
		$forum_id = $this->factory->forum->create();
		$post_id  = $this->factory->post->create();
		$filter   = static function ( $subforum_ids ) use ( $post_id ) {
			$subforum_ids[] = $post_id;
			return $subforum_ids;
		};

		update_post_meta( $forum_id, '_bbp_topic_count', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter );

		try {
			$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertSame( 'source-invalid', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );

			$run = bbp_admin_repair_forum_topic_count();
			$this->assertSame( 2, $run[0] );
			$this->assertSame( 'source-invalid', $run['error'] );
			$this->assertFalse( $run['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_filtered_cycles() {
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$filter    = static function ( $subforum_ids, $current_forum_id ) use ( $parent_id, $forum_id ) {
			if ( $forum_id === $current_forum_id ) {
				$subforum_ids[] = $parent_id;
			}

			return $subforum_ids;
		};

		update_post_meta( $parent_id, '_bbp_topic_count', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertSame( 'source-invalid', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );
			$this->assertSame( '99', get_post_meta( $parent_id, '_bbp_topic_count', true ) );

			$run = bbp_admin_repair_forum_topic_count();
			$this->assertSame( 2, $run[0] );
			$this->assertSame( 'source-invalid', $run['error'] );
			$this->assertFalse( $run['success'] );
			$this->assertSame( '99', get_post_meta( $parent_id, '_bbp_topic_count', true ) );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_preserves_filtered_duplicate_subforums() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$filter    = static function ( $subforum_ids, $current_forum_id ) use ( $parent_id, $forum_id ) {
			if ( $parent_id === $current_forum_id ) {
				$subforum_ids[] = $forum_id;
			}

			return $subforum_ids;
		};

		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_pending_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		delete_post_meta_by_key( '_bbp_topic_count' );
		delete_post_meta_by_key( '_bbp_total_topic_count' );
		delete_post_meta_by_key( '_bbp_topic_count_hidden' );
		delete_post_meta_by_key( '_bbp_total_topic_count_hidden' );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_topic_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
			$this->assertSame( '2', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count'", $parent_id ) ) );
			$this->assertSame( '2', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count_hidden'", $parent_id ) ) );
			$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_database_cycles() {
		$db              = bbp_db();
		$first_forum_id  = $this->factory->forum->create();
		$second_forum_id = $this->factory->forum->create();

		$this->assertNotFalse( $db->update( $db->posts, array( 'post_parent' => $second_forum_id ), array( 'ID' => $first_forum_id ) ) );
		$this->assertNotFalse( $db->update( $db->posts, array( 'post_parent' => $first_forum_id ), array( 'ID' => $second_forum_id ) ) );
		wp_cache_delete( $first_forum_id, 'posts' );
		wp_cache_delete( $second_forum_id, 'posts' );
		update_post_meta( $first_forum_id, '_bbp_topic_count', 99 );

		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 2, $dry_run[0] );
		$this->assertSame( 'source-invalid', $dry_run['error'] );
		$this->assertFalse( $dry_run['success'] );
		$this->assertSame( '99', get_post_meta( $first_forum_id, '_bbp_topic_count', true ) );

		$run = bbp_admin_repair_forum_topic_count();
		$this->assertSame( 2, $run[0] );
		$this->assertSame( 'source-invalid', $run['error'] );
		$this->assertFalse( $run['success'] );
		$this->assertSame( '99', get_post_meta( $first_forum_id, '_bbp_topic_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_invalidates_stale_child_count_caches() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		$this->assertSame( 1, bbp_get_public_child_count( $forum_id, bbp_get_topic_post_type() ) );
		$this->assertNotFalse( $db->update( $db->posts, array( 'post_status' => bbp_get_spam_status_id() ), array( 'ID' => $topic_id ) ) );
		$this->assertSame( 1, bbp_get_public_child_count( $forum_id, bbp_get_topic_post_type() ) );

		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 1 forum', $dry_run[1] );

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 0, bbp_get_forum_topic_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_preserves_nested_total_filters() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$public_filter = static function ( $count, $current_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $current_forum_id ) ? $count + 2 : $count;
		};
		$hidden_filter = static function ( $count, $current_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $current_forum_id ) ? $count + 4 : $count;
		};

		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_pending_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		delete_post_meta_by_key( '_bbp_topic_count' );
		delete_post_meta_by_key( '_bbp_total_topic_count' );
		delete_post_meta_by_key( '_bbp_topic_count_hidden' );
		delete_post_meta_by_key( '_bbp_total_topic_count_hidden' );
		add_filter( 'bbp_update_forum_topic_count', $public_filter, 10, 2 );
		add_filter( 'bbp_get_forum_topic_count_hidden_int', $hidden_filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_topic_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
			$this->assertSame( '3', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count'", $parent_id ) ) );
			$this->assertSame( '5', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count_hidden'", $parent_id ) ) );
			$this->assertSame( '1', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count'", $forum_id ) ) );
			$this->assertSame( '1', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_total_topic_count_hidden'", $forum_id ) ) );
			$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_update_forum_topic_count', $public_filter, 10 );
			remove_filter( 'bbp_get_forum_topic_count_hidden_int', $hidden_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_read_errors_without_writes() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filters = array(
			'source-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT ID, post_parent, post_status" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'count-rows-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT COUNT(*) FROM {$db->posts} WHERE post_parent" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'public-topic-count-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "FROM {$db->posts} AS p" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'forum-metadata-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT meta_id FROM {$db->postmeta}" ) || 0 === strpos( $query, 'SELECT post_id AS object_id, COUNT(*) AS row_count' ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
		);

		update_post_meta( $forum_id, '_bbp_topic_count', 99 );

		try {
			foreach ( $query_filters as $error => $query_filter ) {
				add_filter( 'query', $query_filter );

				$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
				$this->assertSame( 2, $dry_run[0] );
				$this->assertSame( $error, $dry_run['error'] );
				$this->assertFalse( $dry_run['success'] );
				$this->assertStringContainsString( 'Failed!', $dry_run[1] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );

				$run = bbp_admin_repair_forum_topic_count();
				$this->assertSame( 2, $run[0] );
				$this->assertSame( $error, $run['error'] );
				$this->assertFalse( $run['success'] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );

				remove_filter( 'query', $query_filter );
			}
		} finally {
			foreach ( $query_filters as $query_filter ) {
				remove_filter( 'query', $query_filter );
			}
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_stops_before_writes_on_checkpoint_errors() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$option = bbp_admin_repair_tool_batch_option_name( 'bbp-forum-topics' );
		$query_filter = static function ( $value, $old ) { return $old; };

		update_post_meta( $forum_id, '_bbp_topic_count', 99 );
		add_filter( 'pre_update_option_' . $option, $query_filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_topic_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'progress', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );
		} finally {
			remove_filter( 'pre_update_option_' . $option, $query_filter, 10 );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_delete_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "DELETE FROM `{$db->postmeta}` WHERE `meta_id`" ) )
				? 'DELETE FROM `bbp_missing_forum_topic_count_meta`'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_topic_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_topic_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 0, bbp_get_forum_topic_count( $forum_id, false, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_update_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "INSERT INTO `{$db->postmeta}`" ) )
				? 'INSERT INTO `bbp_missing_forum_topic_count_meta` (`post_id`) VALUES (1)'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_topic_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_topic_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_topic_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 0, bbp_get_forum_topic_count( $forum_id, false, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_topic_count_process
	 */
	public function test_bbp_admin_repair_forum_topic_count_reports_no_data() {
		$dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum topic counts to repair', $dry_run[1] );

		$run = bbp_admin_repair_forum_topic_count();
		$this->assertSame( 1, $run[0] );
		$this->assertStringContainsString( '0 forum topic counts to repair', $run[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 * @ticket BBP3332
	 */
	public function test_bbp_admin_repair_forum_subforum_count() {
		$parent_ids = array();

		foreach ( array( bbp_get_public_status_id(), bbp_get_private_status_id(), bbp_get_hidden_status_id(), 'draft', bbp_get_trash_status_id() ) as $status ) {
			$parent_id    = $this->factory->forum->create( array( 'post_status' => $status ) );
			$parent_ids[] = $parent_id;

			foreach ( array( bbp_get_public_status_id(), bbp_get_private_status_id(), bbp_get_hidden_status_id() ) as $child_status ) {
				$child_id = $this->factory->forum->create(
					array(
						'post_parent' => $parent_id,
						'post_status' => $child_status,
					)
				);
			}

			$this->factory->forum->create( array( 'post_parent' => $child_id ) );
			bbp_update_forum_subforum_count( $parent_id, 99 );
		}

		$empty_forum_id = $this->factory->forum->create();
		bbp_update_forum_subforum_count( $empty_forum_id, 99 );

		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Subforum counts would be repaired in 6 forums', $dry_run[1] );
		$this->assertSame( 99, bbp_get_forum_subforum_count( $empty_forum_id, true ) );

		$result = bbp_admin_repair_forum_subforum_count();

		$this->assertSame( 0, $result[0] );

		foreach ( $parent_ids as $parent_id ) {
			$this->assertSame( 3, bbp_get_forum_subforum_count( $parent_id, true ) );
		}
		$this->assertSame( 0, bbp_get_forum_subforum_count( $empty_forum_id, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_subforum_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_dry_run_is_read_only_and_repairs_malformed_rows() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();

		$this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		delete_post_meta( $parent_id, '_bbp_forum_subforum_count' );
		add_post_meta( $parent_id, '_bbp_forum_subforum_count', 99 );
		add_post_meta( $parent_id, '_bbp_forum_subforum_count', 99 );
		$this->assertSame( array( '99', '99' ), get_post_meta( $parent_id, '_bbp_forum_subforum_count', false ) );
		$cached_before = wp_cache_get( $parent_id, 'post_meta' );
		$rows_before   = $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_forum_subforum_count' ORDER BY meta_id", $parent_id ), ARRAY_A );

		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Subforum counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( $rows_before, $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_forum_subforum_count' ORDER BY meta_id", $parent_id ), ARRAY_A ) );
		$this->assertSame( $cached_before, wp_cache_get( $parent_id, 'post_meta' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( 1, bbp_get_forum_subforum_count( $parent_id, true ) );
		$this->assertSame( array( '1' ), get_post_meta( $parent_id, '_bbp_forum_subforum_count', false ) );
		$this->assertSame( 1, bbp_admin_repair_forum_subforum_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_excludes_non_countable_children() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();
		$child_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );

		$this->assertNotFalse( $db->update( $db->posts, array( 'post_status' => 'draft' ), array( 'ID' => $child_id ) ) );
		wp_cache_delete( $child_id, 'posts' );
		update_post_meta( $parent_id, '_bbp_forum_subforum_count', 99 );

		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Subforum counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( 0, bbp_get_forum_subforum_count( $parent_id, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_subforum_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_repairs_case_variant_meta_keys() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();

		$this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		delete_post_meta( $parent_id, '_bbp_forum_subforum_count' );
		$this->assertNotFalse( $db->insert(
			$db->postmeta,
			array(
				'post_id'    => $parent_id,
				'meta_key'   => '_BBP_Forum_Subforum_Count',
				'meta_value' => 1,
			)
		) );
		wp_cache_delete( $parent_id, 'post_meta' );

		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Subforum counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( '_BBP_Forum_Subforum_Count', $db->get_var( $db->prepare( "SELECT meta_key FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_forum_subforum_count'", $parent_id ) ) );

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( array( '_bbp_forum_subforum_count' ), $db->get_col( $db->prepare( "SELECT meta_key FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_forum_subforum_count'", $parent_id ) ) );
		$this->assertSame( 1, bbp_admin_repair_forum_subforum_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_preserves_unregistered_status_rows() {
		$db              = bbp_db();
		$eligible_id     = $this->factory->forum->create();
		$unregistered_id = $this->factory->forum->create();

		$this->assertNotFalse( $db->update( $db->posts, array( 'post_status' => 'bbp-unknown' ), array( 'ID' => $unregistered_id ) ) );
		wp_cache_delete( $unregistered_id, 'posts' );
		update_post_meta( $eligible_id, '_bbp_forum_subforum_count', 99 );
		update_post_meta( $unregistered_id, '_bbp_forum_subforum_count', 77 );

		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Subforum counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( '0', get_post_meta( $eligible_id, '_bbp_forum_subforum_count', true ) );
		$this->assertSame( '77', get_post_meta( $unregistered_id, '_bbp_forum_subforum_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_counts
	 * @covers ::bbp_admin_repair_metadata_status
	 * @covers ::bbp_get_mention_backfill_posts
	 * @covers BBP_Admin_Forum_Counts::child_count
	 * @ticket 3794
	 */
	public function test_repair_queries_report_null_results_without_database_errors() {
		$db       = bbp_db();
		$null_db  = new class( $db ) {
			public $posts;
			public $postmeta;
			public $last_error = '';
			private $db;

			public function __construct( $db ) {
				$this->db       = $db;
				$this->posts    = $db->posts;
				$this->postmeta = $db->postmeta;
			}

			public function prepare( $query, ...$args ) {
				return $this->db->prepare( $query, ...$args );
			}

			public function get_results( $query, $output = OBJECT ) {
				return null;
			}
		};
		$filter = static function( $object, $name ) use ( $null_db ) {
			return 'wpdb' === $name ? $null_db : $object;
		};

		add_filter( 'bbp_get_global_object', $filter, 10, 2 );
		try {
			$this->assertSame( array( 'code' => 3 ), bbp_admin_repair_forum_subforum_counts() );
			$this->assertFalse( bbp_admin_repair_metadata_status( 'post', '_bbp_preview', array( 1 => 1 ) ) );
			$mentions = bbp_get_mention_backfill_posts( array( 'cursor' => 0, 'upper' => 1 ), 1 );
			$this->assertWPError( $mentions );
			$this->assertSame( 'bbp_mention_backfill_query', $mentions->get_error_code() );

			$counts = new class( 'topics' ) extends BBP_Admin_Forum_Counts {
				public function read_children() {
					return $this->child_count( 1, bbp_get_topic_post_type(), array( bbp_get_public_status_id() ), false );
				}

				public function read_error() {
					return $this->error;
				}
			};
			$this->assertSame( 0, $counts->read_children() );
			$this->assertSame( 'public-topic-count-read', $counts->read_error() );
		} finally {
			remove_filter( 'bbp_get_global_object', $filter, 10 );
		}
	}

	/**
	 * @ticket 3794
	 */
	public function test_repair_scratch_reads_report_null_results_without_database_errors() {
		$db = bbp_db();
		$null_db = new class( $db ) {
			public $options;
			public $last_error = '';
			public $rows = null;
			private $db;

			public function __construct( $db ) {
				$this->db      = $db;
				$this->options = $db->options;
			}

			public function esc_like( $text ) {
				return $this->db->esc_like( $text );
			}

			public function prepare( $query, ...$args ) {
				return $this->db->prepare( $query, ...$args );
			}

			public function get_col( $query ) {
				return $this->rows;
			}
		};
		$filter = static function ( $object, $name ) use ( $null_db ) {
			return 'wpdb' === $name ? $null_db : $object;
		};
		$created = array();
		$cleaned = array();

		add_filter( 'bbp_get_global_object', $filter, 10, 2 );
		try {
			$this->assertFalse( bbp_admin_repair_tool_scratch_values( 'bbp-test', str_repeat( 'a', 32 ), 'rows' ) );
			$this->assertSame( array( false, 1, false ), bbp_admin_repair_tool_cleanup_options( 'bbp_test_', 1, false, $created, $cleaned ) );
			$null_db->rows = array( null );
			$this->assertSame( array( false, 1, false ), bbp_admin_repair_tool_cleanup_options( 'bbp_test_', 1, false, $created, $cleaned ) );
			$this->assertSame( array(), $created );
			$this->assertSame( array(), $cleaned );
		} finally {
			remove_filter( 'bbp_get_global_object', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_reports_read_errors_without_writes() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filters   = array(
			'source-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, 'SELECT `forums`.`ID`, COUNT( `children`.`ID` )' ) )
					? str_replace( "FROM `{$db->posts}` AS `forums`", 'FROM `bbp_missing_subforum_count_forums` AS `forums`', $query )
					: $query;
			},
			'metadata-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT meta_id FROM {$db->postmeta}" ) || 0 === strpos( $query, 'SELECT post_id AS object_id, COUNT(*) AS row_count' ) )
					? str_replace( "FROM {$db->postmeta}", 'FROM bbp_missing_subforum_count_meta', $query )
					: $query;
			},
		);

		update_post_meta( $forum_id, '_bbp_forum_subforum_count', 99 );

		try {
			foreach ( $query_filters as $error => $query_filter ) {
				add_filter( 'query', $query_filter );

				$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
				$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
				$this->assertSame( $error, $dry_run['error'] );
				$this->assertFalse( $dry_run['success'] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );

				$run = bbp_admin_repair_forum_subforum_count();
				$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $run[0] );
				$this->assertSame( $error, $run['error'] );
				$this->assertFalse( $run['success'] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );

				remove_filter( 'query', $query_filter );
			}
		} finally {
			foreach ( $query_filters as $query_filter ) {
				remove_filter( 'query', $query_filter );
			}
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_reports_delete_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "DELETE FROM `{$db->postmeta}`" ) )
				? 'DELETE FROM `bbp_missing_subforum_count_meta`'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_subforum_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_subforum_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( 0, bbp_get_forum_subforum_count( $forum_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count_batch
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_stops_before_writes_on_selection_query_errors() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "SELECT ID FROM {$db->posts} WHERE post_type" ) )
				? str_replace( "FROM {$db->posts}", 'FROM bbp_missing_subforum_count_selection', $query )
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_subforum_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_subforum_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_reports_count_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$count_queries   = 0;
		$query_filter    = static function ( $query ) use ( $db, &$count_queries ) {
			if ( false !== strpos( $query, 'SELECT `forums`.`ID`, COUNT( `children`.`ID` )' ) ) {
				++$count_queries;
				if ( 2 === $count_queries ) {
					return str_replace( "FROM `{$db->posts}`", 'FROM `bbp_missing_subforum_count_children`', $query );
				}
			}
			return $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_subforum_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_subforum_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );
			$this->assertFalse( $result['complete'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( 0, bbp_get_forum_subforum_count( $forum_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_reports_update_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "INSERT INTO `{$db->postmeta}`" ) )
				? 'INSERT INTO `bbp_missing_subforum_count_meta` (`post_id`) VALUES (1)'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_subforum_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_subforum_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_subforum_count()[0] );
		$this->assertSame( 0, bbp_get_forum_subforum_count( $forum_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_subforum_count
	 * @covers ::bbp_admin_repair_forum_subforum_count_dry_run
	 * @covers ::bbp_admin_repair_forum_subforum_count_get_status
	 * @covers ::bbp_admin_repair_forum_subforum_count_process
	 */
	public function test_bbp_admin_repair_forum_subforum_count_reports_no_data() {
		$dry_run = bbp_admin_repair_forum_subforum_count_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum subforum counts to repair', $dry_run[1] );

		$run = bbp_admin_repair_forum_subforum_count();
		$this->assertSame( 1, $run[0] );
		$this->assertStringContainsString( '0 forum subforum counts to repair', $run[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count() {
		$c = $this->factory->forum->create( array(
			'forum_meta' => array( 'forum_type' => 'category' ),
		) );
		$f = $this->factory->forum->create( array(
			'post_parent' => $c,
			'forum_meta'  => array( 'forum_id' => $c ),
		) );
		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta'  => array( 'forum_id' => $f ),
		) );

		$this->factory->reply->create( array(
			'post_parent' => $t,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta'  => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $c, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $c, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $f, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $f, true, true ) );

		$this->assertTrue( delete_post_meta_by_key( '_bbp_reply_count_hidden' ) );
		$this->assertTrue( delete_post_meta_by_key( '_bbp_total_reply_count_hidden' ) );

		$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 2 forums', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'post', $c, '_bbp_reply_count_hidden' ) );
		$this->assertFalse( metadata_exists( 'post', $f, '_bbp_reply_count_hidden' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );

		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $c, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $c, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $f, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $f, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_dry_run_is_read_only_and_repairs_malformed_rows() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id() ) );
		delete_post_meta( $forum_id, '_bbp_reply_count_hidden' );
		delete_post_meta( $forum_id, '_bbp_total_reply_count_hidden' );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_BBP_Reply_Count_Hidden', 'meta_value' => 99 ) ) );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_BBP_Forum_Type ', 'meta_value' => 'category' ) ) );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_bbp_fórum_type', 'meta_value' => 'category' ) ) );
		add_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		wp_cache_delete( $forum_id, 'post_meta' );
		$rows_before         = $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_reply_count_hidden', '_bbp_total_reply_count_hidden' ) ORDER BY meta_id", $forum_id ), ARRAY_A );
		$cached_before       = wp_cache_get( $forum_id, 'post_meta' );
		$last_changed_before = wp_cache_get_last_changed( 'bbpress_posts' );

		$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( $rows_before, $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_reply_count_hidden', '_bbp_total_reply_count_hidden' ) ORDER BY meta_id", $forum_id ), ARRAY_A ) );
		$this->assertSame( $cached_before, wp_cache_get( $forum_id, 'post_meta' ) );
		$this->assertSame( $last_changed_before, wp_cache_get_last_changed( 'bbpress_posts' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $forum_id, '_bbp_reply_count_hidden', false ) );
		$this->assertSame( array( '1' ), get_post_meta( $forum_id, '_bbp_total_reply_count_hidden', false ) );
		$this->assertSame( 'category', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND BINARY meta_key = %s", $forum_id, '_BBP_Forum_Type ' ) ) );
		$this->assertSame( 'category', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND BINARY meta_key = %s", $forum_id, '_bbp_fórum_type' ) ) );
		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_uses_first_unserialized_forum_type() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		delete_post_meta( $forum_id, '_bbp_forum_type' );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_bbp_forum_type', 'meta_value' => 's:8:"category";' ) ) );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_bbp_forum_type', 'meta_value' => 'forum' ) ) );
		wp_cache_delete( $forum_id, 'post_meta' );
		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_preserves_child_count_filters() {
		$forum_id   = $this->factory->forum->create();
		$topic_id   = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_type = bbp_get_reply_post_type();
		$pending    = bbp_get_pending_status_id();
		$query_calls = 0;
		$query_filter = static function ( $query ) use ( &$query_calls ) {
			++$query_calls;
			return $query;
		};
		$counts_filter = static function ( $counts ) use ( $reply_type, $pending ) {
			$counts[ $reply_type ][ $pending ] += 1;
			return $counts;
		};
		$list_filter = static function ( $counts ) use ( $reply_type, $pending ) {
			$counts[ $reply_type ][ $pending ] += 1;
			return $counts;
		};
		$number_filter = static function ( $number ) {
			return ( 1 === $number ) ? 2 : $number;
		};
		$non_public_filter = static function ( $count ) {
			return $count + 1;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => $pending ) );
		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_get_child_counts_query', $query_filter );
		add_filter( 'bbp_get_child_counts', $counts_filter );
		add_filter( 'bbp_filter_child_counts_list', $list_filter );
		add_filter( 'bbp_number_not_negative', $number_filter );
		add_filter( 'bbp_get_non_public_child_count', $non_public_filter );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 5, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 5, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertGreaterThan( 0, $query_calls );
		} finally {
			remove_filter( 'bbp_get_child_counts_query', $query_filter );
			remove_filter( 'bbp_get_child_counts', $counts_filter );
			remove_filter( 'bbp_filter_child_counts_list', $list_filter );
			remove_filter( 'bbp_number_not_negative', $number_filter );
			remove_filter( 'bbp_get_non_public_child_count', $non_public_filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_preserves_empty_status_filter_behavior() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$filter   = '__return_empty_array';

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_get_non_public_reply_statuses', $filter );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 2, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 2, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_non_public_reply_statuses', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_preserves_recursive_count_filters() {
		$parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$filter    = static function ( $count, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? $count + 2 : $count;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		update_post_meta( $parent_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_update_forum_reply_count_hidden', $filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 3, bbp_get_forum_reply_count_hidden( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_update_forum_reply_count_hidden', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_preserves_forum_type_filters() {
		$forum_id       = $this->factory->forum->create();
		$topic_id       = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$type_filter    = static function ( $type, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? 'category' : $type;
		};
		$category_filter = static function ( $is_category, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? false : $is_category;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_get_forum_type', $type_filter, 10, 2 );
		add_filter( 'bbp_is_forum_category', $category_filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_forum_type', $type_filter, 10 );
			remove_filter( 'bbp_is_forum_category', $category_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_uses_filtered_child_id_for_recursive_count_filter() {
		$parent_id   = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$source_id   = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$target_id   = $this->factory->forum->create();
		$topic_id    = $this->factory->topic->create( array( 'post_parent' => $target_id ) );
		$id_filter   = static function ( $forum_id ) use ( $source_id, $target_id ) {
			return ( $source_id === $forum_id ) ? $target_id : $forum_id;
		};
		$count_filter = static function ( $count, $forum_id ) use ( $target_id ) {
			return ( $target_id === $forum_id ) ? $count + 2 : $count;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id() ) );
		delete_post_meta( $source_id, '_bbp_reply_count_hidden' );
		delete_post_meta( $source_id, '_bbp_total_reply_count_hidden' );
		update_post_meta( $parent_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_get_forum_id', $id_filter );
		add_filter( 'bbp_update_forum_reply_count_hidden', $count_filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Hidden reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 3, bbp_get_forum_reply_count_hidden( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_forum_id', $id_filter );
			remove_filter( 'bbp_update_forum_reply_count_hidden', $count_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_preserves_filtered_child_order() {
		$parent_id       = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$first_id        = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$second_id       = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$first_topic_id  = $this->factory->topic->create( array( 'post_parent' => $first_id ) );
		$second_topic_id = $this->factory->topic->create( array( 'post_parent' => $second_id ) );
		$filter          = static function ( $forum_ids, $forum_id ) use ( $parent_id ) {
			return ( $parent_id === $forum_id ) ? array_slice( $forum_ids, 0, 1 ) : $forum_ids;
		};

		$this->factory->reply->create( array( 'post_parent' => $first_topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		$this->factory->reply->create_many( 2, array( 'post_parent' => $second_topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		update_post_meta( $parent_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
			$this->assertSame( 2, bbp_get_forum_reply_count_hidden( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_reports_invalid_hierarchies() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$filters   = array(
			static function ( $forum_ids, $filtered_forum_id ) use ( $parent_id, $forum_id ) {
				return ( $forum_id === $filtered_forum_id ) ? array( $parent_id ) : $forum_ids;
			},
			static function ( $forum_ids, $filtered_forum_id ) use ( $forum_id ) {
				return ( $forum_id === $filtered_forum_id ) ? array( 999999 ) : $forum_ids;
			},
		);

		update_post_meta( $parent_id, '_bbp_reply_count_hidden', 99 );

		foreach ( $filters as $filter ) {
			add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

			try {
				$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
				$this->assertSame( 2, $dry_run[0] );
				$this->assertSame( 'source-invalid', $dry_run['error'] );
				$this->assertFalse( $dry_run['success'] );
				$result = bbp_admin_repair_forum_hidden_reply_count();
				$this->assertSame( 2, $result[0] );
				$this->assertSame( 'source-invalid', $result['error'] );
				$this->assertFalse( $result['success'] );
				$this->assertSame( '99', get_post_meta( $parent_id, '_bbp_reply_count_hidden', true ) );
			} finally {
				remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
			}
		}

		$this->assertSame( 1, $db->update( $db->posts, array( 'post_parent' => $parent_id ), array( 'ID' => $parent_id ) ) );
		wp_cache_delete( $parent_id, 'posts' );
		$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
		$this->assertSame( 2, $dry_run[0] );
		$this->assertSame( 'source-invalid', $dry_run['error'] );
		$this->assertFalse( $dry_run['success'] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_removes_rows_from_uncountable_forums() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();

		$this->assertSame( 1, $db->update( $db->posts, array( 'post_status' => 'draft' ), array( 'ID' => $forum_id ) ) );
		wp_cache_delete( $forum_id, 'posts' );
		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_reply_count_hidden' ) );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_total_reply_count_hidden' ) );
		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_uses_database_status_collation() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'post_status' => 'PuBLish' ), array( 'ID' => $forum_id ) ) );
		clean_post_cache( $forum_id );
		delete_post_meta( $parent_id, '_bbp_reply_count_hidden' );
		delete_post_meta( $parent_id, '_bbp_total_reply_count_hidden' );
		delete_post_meta( $forum_id, '_bbp_reply_count_hidden' );
		delete_post_meta( $forum_id, '_bbp_total_reply_count_hidden' );

		$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Hidden reply counts would be repaired in 2 forums', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $parent_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_topic_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 */
	public function test_forum_topic_and_reply_count_dry_runs_use_database_status_collation() {
		$db        = bbp_db();
		$parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'post_status' => 'PuBLish' ), array( 'ID' => $forum_id ) ) );
		clean_post_cache( $forum_id );

		foreach ( array( $parent_id, $forum_id ) as $counted_forum_id ) {
			delete_post_meta( $counted_forum_id, '_bbp_topic_count' );
			delete_post_meta( $counted_forum_id, '_bbp_total_topic_count' );
			delete_post_meta( $counted_forum_id, '_bbp_topic_count_hidden' );
			delete_post_meta( $counted_forum_id, '_bbp_total_topic_count_hidden' );
			delete_post_meta( $counted_forum_id, '_bbp_reply_count' );
			delete_post_meta( $counted_forum_id, '_bbp_total_reply_count' );
		}

		$topic_dry_run = bbp_admin_repair_forum_topic_count_dry_run();
		$this->assertSame( 0, $topic_dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 2 forums', $topic_dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_topic_count()[0] );
		$this->assertSame( 1, bbp_get_forum_topic_count( $parent_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_topic_count_dry_run()[0] );

		$reply_dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $reply_dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 2 forums', $reply_dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 1, bbp_get_forum_reply_count( $parent_id, true, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_run_clears_stale_caches_when_database_matches() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$old_suppression = $db->suppress_errors( true );
		$option = bbp_admin_repair_tool_batch_option_name( 'bbp-forum-hidden-replies' );
		$query_filter = static function ( $value, $old ) { return $old; };

		$this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id() ) );
		$this->assertSame( 1, bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() ) );
		$key       = md5( serialize( array( 'parent_id' => $forum_id, 'post_type' => bbp_get_post_types() ) ) );
		$cache_key = 'bbp_child_counts:' . $key . ':' . wp_cache_get_last_changed( 'bbpress_posts' );
		$cached    = wp_cache_get( $cache_key, 'bbpress_posts' );
		$cached[ bbp_get_reply_post_type() ][ bbp_get_pending_status_id() ] = 99;
		$this->assertTrue( wp_cache_set( $cache_key, $cached, 'bbpress_posts' ) );
		$this->assertSame( 99, bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() ) );

		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count_dry_run()[0] );
		$this->assertSame( 99, bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() ) );
		add_filter( 'pre_update_option_' . $option, $query_filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_hidden_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'progress', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( 99, bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() ) );
		} finally {
			remove_filter( 'pre_update_option_' . $option, $query_filter, 10 );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 1, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( 1, bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_reports_read_errors_without_writes() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filters = array(
			'source-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT ID, post_parent, post_status" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'hidden-reply-metadata-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT meta_value FROM {$db->postmeta}" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'hidden-reply-count-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "FROM {$db->posts} AS p" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
		);

		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );

		try {
			foreach ( $query_filters as $error => $query_filter ) {
				add_filter( 'query', $query_filter );

				$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
				$this->assertSame( 2, $dry_run[0] );
				$this->assertSame( $error, $dry_run['error'] );
				$this->assertFalse( $dry_run['success'] );
				$result = bbp_admin_repair_forum_hidden_reply_count();
				$this->assertSame( 2, $result[0] );
				$this->assertSame( $error, $result['error'] );
				$this->assertFalse( $result['success'] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count_hidden', true ) );

				remove_filter( 'query', $query_filter );
			}
		} finally {
			foreach ( $query_filters as $query_filter ) {
				remove_filter( 'query', $query_filter );
			}
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_reports_delete_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "DELETE FROM `{$db->postmeta}` WHERE `meta_id`" ) )
				? 'DELETE FROM `bbp_missing_forum_hidden_reply_count_meta`'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_hidden_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count_hidden', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_stops_before_writes_on_checkpoint_errors() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$option = bbp_admin_repair_tool_batch_option_name( 'bbp-forum-hidden-replies' );
		$query_filter = static function ( $value, $old ) { return $old; };

		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'pre_update_option_' . $option, $query_filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_hidden_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'progress', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count_hidden', true ) );
		} finally {
			remove_filter( 'pre_update_option_' . $option, $query_filter, 10 );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_reports_update_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "INSERT INTO `{$db->postmeta}`" ) )
				? 'INSERT INTO `bbp_missing_forum_hidden_reply_count_meta` (`post_id`) VALUES (1)'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_reply_count_hidden', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_hidden_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count_hidden', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_hidden_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_hidden_reply_count_reports_no_data() {
		$dry_run = bbp_admin_repair_forum_hidden_reply_count_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum hidden reply counts to repair', $dry_run[1] );

		$result = bbp_admin_repair_forum_hidden_reply_count();
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( '0 forum hidden reply counts to repair', $result[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count() {
		$c = $this->factory->forum->create( array(
			'forum_meta' => array(
				'forum_type' => 'category',
				'status'     => 'open',
			),
		) );

		$f = $this->factory->forum->create( array(
			'post_parent' => $c,
			'forum_meta' => array(
				'forum_id'   => $c,
				'forum_type' => 'forum',
				'status'     => 'open',
			),
		) );

		$t = $this->factory->topic->create( array(
			'post_parent' => $f,
			'topic_meta' => array(
				'forum_id' => $f,
			),
		) );

		$r = $this->factory->reply->create( array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		$count = bbp_get_forum_reply_count( $f, true, true );
		$this->assertSame( 1, $count );

		$r = $this->factory->reply->create_many( 3, array(
			'post_parent' => $t,
			'reply_meta' => array(
				'forum_id' => $f,
				'topic_id' => $t,
			),
		) );

		bbp_update_forum_reply_count( $c );
		bbp_update_forum_reply_count( $f );

		// Category reply count.
		$count = bbp_get_forum_reply_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total reply count.
		$count = bbp_get_forum_reply_count( $c, true, true );
		$this->assertSame( 4, $count );

		// Forum reply count.
		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 4, $count );

		// Forum total reply count.
		$count = bbp_get_forum_reply_count( $f, true, true );
		$this->assertSame( 4, $count );

		bbp_spam_reply( $r[0] );
		bbp_unapprove_reply( $r[2] );

		// Category reply count.
		$count = bbp_get_forum_reply_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total reply count.
		$count = bbp_get_forum_reply_count( $c, true, true );
		$this->assertSame( 2, $count );

		// Forum reply count.
		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 2, $count );

		// Forum total reply count.
		$count = bbp_get_forum_reply_count( $f, true, true );
		$this->assertSame( 2, $count );

		// Delete the _bbp_total_reply_count meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_total_reply_count' ) );

		// Delete the _bbp_reply_count meta key.
		$this->assertTrue( delete_post_meta_by_key( '_bbp_reply_count' ) );

		// Category reply count.
		$count = bbp_get_forum_reply_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total reply count.
		$count = bbp_get_forum_reply_count( $c, true, true );
		$this->assertSame( 0, $count );

		// Forum reply count.
		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 0, $count );

		// Forum total reply count.
		$count = bbp_get_forum_reply_count( $f, true, true );
		$this->assertSame( 0, $count );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 2 forums', $dry_run[1] );
		$this->assertSame( 0, bbp_get_forum_reply_count( $c, true, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $f, true, true ) );

		// Repair the forum reply count meta.
		$result = bbp_admin_repair_forum_reply_count();
		$this->assertSame( 0, $result[0] );

		// Category reply count.
		$count = bbp_get_forum_reply_count( $c, false, true );
		$this->assertSame( 0, $count );

		// Category total reply count.
		$count = bbp_get_forum_reply_count( $c, true, true );
		$this->assertSame( 2, $count );

		// Forum reply count.
		$count = bbp_get_forum_reply_count( $f, false, true );
		$this->assertSame( 2, $count );

		// Forum total reply count.
		$count = bbp_get_forum_reply_count( $f, true, true );
		$this->assertSame( 2, $count );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_dry_run_is_read_only_and_repairs_malformed_rows() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		delete_post_meta( $forum_id, '_bbp_reply_count' );
		delete_post_meta( $forum_id, '_bbp_total_reply_count' );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $forum_id,
					'meta_key'   => '_BBP_Reply_Count',
					'meta_value' => 99,
				)
			)
		);
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $forum_id,
					'meta_key'   => '_BBP_Forum_Type ',
					'meta_value' => 'category',
				)
			)
		);
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $forum_id,
					'meta_key'   => '_bbp_fórum_type',
					'meta_value' => 'category',
				)
			)
		);
		add_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		wp_cache_delete( $forum_id, 'post_meta' );
		$rows_before   = $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_reply_count', '_bbp_total_reply_count' ) ORDER BY meta_id", $forum_id ), ARRAY_A );
		$cached_before = wp_cache_get( $forum_id, 'post_meta' );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( $rows_before, $db->get_results( $db->prepare( "SELECT meta_key, meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key IN ( '_bbp_reply_count', '_bbp_total_reply_count' ) ORDER BY meta_id", $forum_id ), ARRAY_A ) );
		$this->assertSame( $cached_before, wp_cache_get( $forum_id, 'post_meta' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( array( '1' ), get_post_meta( $forum_id, '_bbp_reply_count', false ) );
		$this->assertSame( array( '1' ), get_post_meta( $forum_id, '_bbp_total_reply_count', false ) );
		$this->assertSame( 'category', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND BINARY meta_key = %s", $forum_id, '_BBP_Forum_Type ' ) ) );
		$this->assertSame( 'category', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND BINARY meta_key = %s", $forum_id, '_bbp_fórum_type' ) ) );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_preserves_number_not_negative_filter() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$filter   = static function ( $number ) {
			return ( 1 === $number ) ? 3 : $number;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_number_not_negative', $filter );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertSame( 3, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 3, bbp_get_forum_reply_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_number_not_negative', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_uses_first_unserialized_forum_type() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		delete_post_meta( $forum_id, '_bbp_forum_type' );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_bbp_forum_type', 'meta_value' => 's:8:"category";' ) ) );
		$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $forum_id, 'meta_key' => '_bbp_forum_type', 'meta_value' => 'forum' ) ) );
		wp_cache_delete( $forum_id, 'post_meta' );
		$this->assertSame( 's:8:"category";', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_forum_type' ORDER BY meta_id LIMIT 1", $forum_id ) ) );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_excludes_non_public_replies_and_topics() {
		$forum_id        = $this->factory->forum->create();
		$public_topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$spam_topic_id   = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_status' => bbp_get_spam_status_id() ) );

		$this->factory->reply->create( array( 'post_parent' => $public_topic_id ) );
		$this->factory->reply->create( array( 'post_parent' => $public_topic_id, 'post_status' => bbp_get_spam_status_id() ) );
		$this->factory->reply->create( array( 'post_parent' => $spam_topic_id ) );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_preserves_recursive_count_filters() {
		$parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$filter    = static function ( $count, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? $count + 2 : $count;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		update_post_meta( $parent_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_update_forum_reply_count', $filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertSame( 3, bbp_get_forum_reply_count( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_update_forum_reply_count', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_preserves_forum_type_filters() {
		$forum_id       = $this->factory->forum->create();
		$topic_id       = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$type_filter    = static function ( $type, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? 'category' : $type;
		};
		$category_filter = static function ( $is_category, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? false : $is_category;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_get_forum_type', $type_filter, 10, 2 );
		add_filter( 'bbp_is_forum_category', $category_filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, false, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_forum_type', $type_filter, 10 );
			remove_filter( 'bbp_is_forum_category', $category_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_preserves_filtered_forum_ids() {
		$source_id = $this->factory->forum->create();
		$target_id = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $target_id ) );
		$filter    = static function ( $forum_id ) use ( $source_id, $target_id ) {
			return ( $source_id === $forum_id ) ? $target_id : $forum_id;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		update_post_meta( $source_id, '_bbp_reply_count', 99 );
		update_post_meta( $source_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_get_forum_id', $filter );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertFalse( metadata_exists( 'post', $source_id, '_bbp_reply_count' ) );
			$this->assertSame( '1', get_post_meta( $target_id, '_bbp_reply_count', true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_forum_id', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_uses_filtered_child_id_for_recursive_count_filter() {
		$parent_id = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$source_id = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$target_id = $this->factory->forum->create();
		$topic_id  = $this->factory->topic->create( array( 'post_parent' => $target_id ) );
		$id_filter = static function ( $forum_id ) use ( $source_id, $target_id ) {
			return ( $source_id === $forum_id ) ? $target_id : $forum_id;
		};
		$count_filter = static function ( $count, $forum_id ) use ( $target_id ) {
			return ( $target_id === $forum_id ) ? $count + 2 : $count;
		};

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		delete_post_meta( $source_id, '_bbp_reply_count' );
		delete_post_meta( $source_id, '_bbp_total_reply_count' );
		update_post_meta( $parent_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_get_forum_id', $id_filter );
		add_filter( 'bbp_update_forum_reply_count', $count_filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertSame( 3, bbp_get_forum_reply_count( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_get_forum_id', $id_filter );
			remove_filter( 'bbp_update_forum_reply_count', $count_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_preserves_filtered_child_order() {
		$parent_id  = $this->factory->forum->create( array( 'forum_meta' => array( 'forum_type' => 'category' ) ) );
		$first_id   = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$second_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$first_topic_id  = $this->factory->topic->create( array( 'post_parent' => $first_id ) );
		$second_topic_id = $this->factory->topic->create( array( 'post_parent' => $second_id ) );
		$filter     = static function ( $forum_ids, $forum_id ) use ( $parent_id ) {
			return ( $parent_id === $forum_id ) ? array_slice( $forum_ids, 0, 1 ) : $forum_ids;
		};

		$this->factory->reply->create( array( 'post_parent' => $first_topic_id ) );
		$this->factory->reply->create_many( 2, array( 'post_parent' => $second_topic_id ) );
		update_post_meta( $parent_id, '_bbp_total_reply_count', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count_dry_run()[0] );
			$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
			$this->assertSame( 2, bbp_get_forum_reply_count( $parent_id, true, true ) );
			$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_handles_empty_public_statuses() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$filters  = array(
			'bbp_get_public_topic_statuses' => '__return_empty_array',
			'bbp_get_public_reply_statuses' => '__return_empty_array',
		);

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		foreach ( $filters as $hook => $filter ) {
			update_post_meta( $forum_id, '_bbp_reply_count', 99 );
			update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
			add_filter( $hook, $filter );

			try {
				$this->assertSame( 0, bbp_admin_repair_forum_reply_count_dry_run()[0] );
				$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
				$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, false, true ) );
				$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
				$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
			} finally {
				remove_filter( $hook, $filter );
			}
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_filtered_cycles() {
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		$filter    = static function ( $forum_ids, $filtered_forum_id ) use ( $parent_id, $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? array( $parent_id ) : $forum_ids;
		};

		update_post_meta( $parent_id, '_bbp_reply_count', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertSame( 'source-invalid', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'source-invalid', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $parent_id, '_bbp_reply_count', true ) );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_filtered_non_forum_ids() {
		$forum_id = $this->factory->forum->create();
		$filter   = static function ( $forum_ids, $filtered_forum_id ) use ( $forum_id ) {
			return ( $forum_id === $filtered_forum_id ) ? array( 999999 ) : $forum_ids;
		};

		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		add_filter( 'bbp_forum_query_subforum_ids', $filter, 10, 2 );

		try {
			$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertSame( 'source-invalid', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'source-invalid', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );
		} finally {
			remove_filter( 'bbp_forum_query_subforum_ids', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_database_cycles() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();

		$this->assertSame( 1, $db->update( $db->posts, array( 'post_parent' => $forum_id ), array( 'ID' => $forum_id ) ) );
		wp_cache_delete( $forum_id, 'posts' );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 2, $dry_run[0] );
		$this->assertSame( 'source-invalid', $dry_run['error'] );
		$this->assertFalse( $dry_run['success'] );

		$result = bbp_admin_repair_forum_reply_count();
		$this->assertSame( 2, $result[0] );
		$this->assertSame( 'source-invalid', $result['error'] );
		$this->assertFalse( $result['success'] );
		$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_removes_rows_from_uncountable_forums() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();

		$this->assertSame( 1, $db->update( $db->posts, array( 'post_status' => 'draft' ), array( 'ID' => $forum_id ) ) );
		wp_cache_delete( $forum_id, 'posts' );
		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );

		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired in 1 forum', $dry_run[1] );
		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_reply_count' ) );
		$this->assertFalse( metadata_exists( 'post', $forum_id, '_bbp_total_reply_count' ) );
		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_run_clears_stale_cache_when_database_matches() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$old_suppression = $db->suppress_errors( true );
		$option = bbp_admin_repair_tool_batch_option_name( 'bbp-forum-replies' );
		$query_filter = static function ( $value, $old ) { return $old; };

		$this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
		$cached                                      = wp_cache_get( $forum_id, 'post_meta' );
		$cached['_bbp_reply_count']                  = array( '99' );
		$cached['_bbp_total_reply_count']            = array( '99' );
		wp_cache_set( $forum_id, $cached, 'post_meta' );
		$this->assertSame( 99, bbp_get_forum_reply_count( $forum_id, true, true ) );

		$this->assertSame( 1, bbp_admin_repair_forum_reply_count_dry_run()[0] );
		$this->assertSame( 99, bbp_get_forum_reply_count( $forum_id, true, true ) );
		add_filter( 'pre_update_option_' . $option, $query_filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'progress', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( 99, bbp_get_forum_reply_count( $forum_id, true, true ) );
		} finally {
			remove_filter( 'pre_update_option_' . $option, $query_filter, 10 );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 1, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_read_errors_without_writes() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filters = array(
			'source-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT ID, post_parent, post_status" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'count-rows-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT COUNT(*) FROM {$db->posts} AS replies" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
			'forum-metadata-read' => static function ( $query ) use ( $db ) {
				return ( false !== strpos( $query, "SELECT meta_value FROM {$db->postmeta}" ) ) ? 'SELECT * FROM bbp_missing_forum_count_source' : $query;
			},
		);

		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );

		try {
			foreach ( $query_filters as $error => $query_filter ) {
				add_filter( 'query', $query_filter );

				$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
				$this->assertSame( 2, $dry_run[0] );
				$this->assertSame( $error, $dry_run['error'] );
				$this->assertFalse( $dry_run['success'] );

				$result = bbp_admin_repair_forum_reply_count();
				$this->assertSame( 2, $result[0] );
				$this->assertSame( $error, $result['error'] );
				$this->assertFalse( $result['success'] );
				$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );

				remove_filter( 'query', $query_filter );
			}
		} finally {
			foreach ( $query_filters as $query_filter ) {
				remove_filter( 'query', $query_filter );
			}
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_delete_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "DELETE FROM `{$db->postmeta}` WHERE `meta_id`" ) )
				? 'DELETE FROM `bbp_missing_forum_reply_count_meta`'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_stops_before_writes_on_checkpoint_errors() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$option = bbp_admin_repair_tool_batch_option_name( 'bbp-forum-replies' );
		$query_filter = static function ( $value, $old ) { return $old; };

		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_filter( 'pre_update_option_' . $option, $query_filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'progress', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );
		} finally {
			remove_filter( 'pre_update_option_' . $option, $query_filter, 10 );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_update_errors_and_can_retry() {
		$db              = bbp_db();
		$forum_id        = $this->factory->forum->create();
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "INSERT INTO `{$db->postmeta}`" ) )
				? 'INSERT INTO `bbp_missing_forum_reply_count_meta` (`post_id`) VALUES (1)'
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_reply_count', 99 );
		update_post_meta( $forum_id, '_bbp_total_reply_count', 99 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_reply_count();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '99', get_post_meta( $forum_id, '_bbp_reply_count', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_reply_count()[0] );
		$this->assertSame( 0, bbp_get_forum_reply_count( $forum_id, true, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_reply_count_dry_run
	 * @covers ::bbp_admin_repair_forum_reply_count_process
	 */
	public function test_bbp_admin_repair_forum_reply_count_reports_no_data() {
		$dry_run = bbp_admin_repair_forum_reply_count_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum reply counts to repair', $dry_run[1] );

		$result = bbp_admin_repair_forum_reply_count();
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( '0 forum reply counts to repair', $result[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 */
	public function test_forum_count_repairs_include_private_and_hidden_forums() {
		$forum_ids = array();

		foreach ( array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ) as $status ) {
			$forum_id   = $this->factory->forum->create( array( 'post_status' => $status ) );
			$forum_ids[] = $forum_id;
			$topic_id   = $this->factory->topic->create( array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			) );

			$this->factory->reply->create( array(
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			) );
			$this->factory->reply->create( array(
				'post_parent' => $topic_id,
				'post_status' => bbp_get_spam_status_id(),
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			) );
		}

		bbp_admin_repair_forum_topic_count();
		bbp_admin_repair_forum_reply_count();
		bbp_admin_repair_forum_hidden_reply_count();

		foreach ( $forum_ids as $forum_id ) {
			$this->assertSame( 1, bbp_get_forum_topic_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count( $forum_id, true, true ) );
			$this->assertSame( 1, bbp_get_forum_reply_count_hidden( $forum_id, true, true ) );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_voice_count
	 * @covers ::bbp_admin_repair_topic_hidden_reply_count
	 * @covers ::bbp_admin_repair_forum_topic_count
	 * @covers ::bbp_admin_repair_forum_reply_count
	 * @covers ::bbp_admin_repair_forum_hidden_reply_count
	 * @ticket BBP2586
	 */
	public function test_count_repairs_preserve_non_bbp_post_meta() {
		$this->factory->forum->create();
		$post_id  = $this->factory->post->create();
		$reply_id = $this->factory->post->create( array(
			'post_author' => $this->factory->user->create(),
			'post_parent' => $post_id,
			'post_status' => bbp_get_public_status_id(),
			'post_type'   => bbp_get_reply_post_type(),
		) );

		update_post_meta( $reply_id, '_bbp_topic_id', $post_id );
		$this->factory->post->create( array(
			'post_parent' => $post_id,
			'post_status' => bbp_get_spam_status_id(),
			'post_type'   => bbp_get_reply_post_type(),
		) );

		$metadata = array(
			'_bbp_reply_count_hidden'       => 4,
			'_bbp_voice_count'              => 5,
			'_bbp_engagement'               => 6,
			'_bbp_total_reply_count'        => 7,
			'_bbp_total_reply_count_hidden' => 8,
			'_bbp_topic_count'              => 9,
			'_bbp_total_topic_count'        => 10,
			'_bbp_topic_count_hidden'       => 11,
		);

		foreach ( $metadata as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}

		bbp_admin_repair_topic_voice_count();
		bbp_admin_repair_topic_hidden_reply_count();
		bbp_admin_repair_forum_topic_count();
		bbp_admin_repair_forum_reply_count();
		bbp_admin_repair_forum_hidden_reply_count();

		foreach ( $metadata as $key => $value ) {
			$this->assertSame( array( (string) $value ), get_post_meta( $post_id, $key, false ) );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 * @ticket BBP2664
	 */
	public function test_bbp_admin_repair_user_topic_count() {
		$user_id = $this->factory->user->create();

		$this->factory->topic->create_many( 2, array( 'post_author' => $user_id ) );
		$this->factory->topic->create( array(
			'post_author' => $user_id,
			'post_status' => bbp_get_spam_status_id(),
		) );
		bbp_update_user_topic_count( $user_id, 9 );
		$this->assertSame( 9, bbp_get_user_topic_count( $user_id, true ) );

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame( 9, bbp_get_user_topic_count( $user_id, true ) );

		$result = bbp_admin_repair_user_topic_count();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( 2, bbp_get_user_topic_count( $user_id, true ) );
		$this->assertSame( 1, bbp_admin_repair_user_topic_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_uses_current_database_values() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		$this->factory->topic->create( array( 'post_author' => $user_id ) );
		bbp_update_user_topic_count( $user_id, 1 );
		$this->assertNotFalse(
			$db->insert(
				$db->usermeta,
				array(
					'user_id'    => $user_id,
					'meta_key'   => $db->prefix . '_bbp_topic_count',
					'meta_value' => 1,
				)
			)
		);

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $db->prefix . '_bbp_topic_count' ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_topic_count()[0] );
		$this->assertSame( array( '1' ), get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_repairs_missing_meta() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		$this->factory->topic->create( array( 'post_author' => $user_id ) );
		delete_user_meta( $user_id, $db->prefix . '_bbp_topic_count' );

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $db->prefix . '_bbp_topic_count' ) );

		$this->assertSame( 0, bbp_admin_repair_user_topic_count()[0] );
		$this->assertSame( array( '1' ), get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_detects_malformed_meta_strings() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		$this->factory->topic->create_many( 2, array( 'post_author' => $user_id ) );
		bbp_update_user_topic_count( $user_id, 2 );
		$this->assertSame(
			1,
			$db->update( $db->usermeta, array( 'meta_value' => '02' ), array( 'user_id' => $user_id, 'meta_key' => $db->prefix . '_bbp_topic_count' ) )
		);

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame(
			'02',
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $db->prefix . '_bbp_topic_count' ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_topic_count()[0] );
		$this->assertSame( array( '2' ), get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_run_clears_stale_cache_when_database_matches() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		$this->factory->topic->create( array( 'post_author' => $user_id ) );
		bbp_update_user_topic_count( $user_id, 1 );
		$this->assertSame( '1', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );
		$meta_cache = wp_cache_get( $user_id, 'user_meta' );
		$meta_cache[ $db->prefix . '_bbp_topic_count' ] = array( '99' );
		$this->assertTrue( wp_cache_set( $user_id, $meta_cache, 'user_meta' ) );
		$this->assertSame( '99', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );

		$this->assertSame( 1, bbp_admin_repair_user_topic_count_dry_run()[0] );
		$this->assertSame( '99', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_user_topic_count()[0] );
		$this->assertSame( '1', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_dry_run_counts_multiple_users() {
		$user_ids = $this->factory->user->create_many( 3 );

		foreach ( $user_ids as $user_id ) {
			$this->factory->topic->create( array( 'post_author' => $user_id ) );
			bbp_update_user_topic_count( $user_id, 9 );
		}

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 3 users', $dry_run[1] );

		foreach ( $user_ids as $user_id ) {
			$this->assertSame( 9, bbp_get_user_topic_count( $user_id, true ) );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 * @ticket BBP2664
	 */
	public function test_bbp_admin_repair_user_reply_count() {
		$user_id = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create_many( 2, array(
			'post_author' => $user_id,
			'post_parent' => $topic_id,
		) );
		$this->factory->reply->create( array(
			'post_author' => $user_id,
			'post_parent' => $topic_id,
			'post_status' => bbp_get_spam_status_id(),
		) );
		bbp_update_user_reply_count( $user_id, 9 );
		$this->assertSame( 9, bbp_get_user_reply_count( $user_id, true ) );

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame( 9, bbp_get_user_reply_count( $user_id, true ) );

		$result = bbp_admin_repair_user_reply_count();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( 2, bbp_get_user_reply_count( $user_id, true ) );
		$this->assertSame( 1, bbp_admin_repair_user_reply_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_uses_current_database_values() {
		$db       = bbp_db();
		$user_id  = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_author' => $user_id, 'post_parent' => $topic_id ) );
		bbp_update_user_reply_count( $user_id, 1 );
		$this->assertNotFalse(
			$db->insert(
				$db->usermeta,
				array(
					'user_id'    => $user_id,
					'meta_key'   => $db->prefix . '_bbp_reply_count',
					'meta_value' => 1,
				)
			)
		);

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $db->prefix . '_bbp_reply_count' ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_reply_count()[0] );
		$this->assertSame( array( '1' ), get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_repairs_missing_meta() {
		$db       = bbp_db();
		$user_id  = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_author' => $user_id, 'post_parent' => $topic_id ) );
		delete_user_meta( $user_id, $db->prefix . '_bbp_reply_count' );

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $db->prefix . '_bbp_reply_count' ) );

		$this->assertSame( 0, bbp_admin_repair_user_reply_count()[0] );
		$this->assertSame( array( '1' ), get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_detects_malformed_meta_strings() {
		$db       = bbp_db();
		$user_id  = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create_many( 2, array( 'post_author' => $user_id, 'post_parent' => $topic_id ) );
		bbp_update_user_reply_count( $user_id, 2 );
		$this->assertSame(
			1,
			$db->update( $db->usermeta, array( 'meta_value' => '02' ), array( 'user_id' => $user_id, 'meta_key' => $db->prefix . '_bbp_reply_count' ) )
		);

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame(
			'02',
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $db->prefix . '_bbp_reply_count' ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_reply_count()[0] );
		$this->assertSame( array( '2' ), get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_run_clears_stale_cache_when_database_matches() {
		$db       = bbp_db();
		$user_id  = $this->factory->user->create();
		$topic_id = $this->factory->topic->create();

		$this->factory->reply->create( array( 'post_author' => $user_id, 'post_parent' => $topic_id ) );
		bbp_update_user_reply_count( $user_id, 1 );
		$this->assertSame( '1', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );
		$meta_cache = wp_cache_get( $user_id, 'user_meta' );
		$meta_cache[ $db->prefix . '_bbp_reply_count' ] = array( '99' );
		$this->assertTrue( wp_cache_set( $user_id, $meta_cache, 'user_meta' ) );
		$this->assertSame( '99', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );

		$this->assertSame( 1, bbp_admin_repair_user_reply_count_dry_run()[0] );
		$this->assertSame( '99', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_user_reply_count()[0] );
		$this->assertSame( '1', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_dry_run_counts_multiple_users() {
		$user_ids = $this->factory->user->create_many( 3 );
		$topic_id = $this->factory->topic->create();

		foreach ( $user_ids as $user_id ) {
			$this->factory->reply->create( array( 'post_author' => $user_id, 'post_parent' => $topic_id ) );
			bbp_update_user_reply_count( $user_id, 9 );
		}

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 3 users', $dry_run[1] );

		foreach ( $user_ids as $user_id ) {
			$this->assertSame( 9, bbp_get_user_reply_count( $user_id, true ) );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 * @ticket BBP2664
	 */
	public function test_user_count_repairs_clear_stale_counts_without_public_posts() {
		$user_id = $this->factory->user->create();

		bbp_update_user_topic_count( $user_id, 7 );
		bbp_update_user_reply_count( $user_id, 8 );
		$this->assertSame( 7, bbp_get_user_topic_count( $user_id, true ) );
		$this->assertSame( 8, bbp_get_user_reply_count( $user_id, true ) );

		$topic_dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $topic_dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $topic_dry_run[1] );
		$this->assertSame( 7, bbp_get_user_topic_count( $user_id, true ) );

		$reply_dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $reply_dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $reply_dry_run[1] );
		$this->assertSame( 8, bbp_get_user_reply_count( $user_id, true ) );

		$topic_result = bbp_admin_repair_user_topic_count();
		$reply_result = bbp_admin_repair_user_reply_count();

		$this->assertSame( 0, $topic_result[0] );
		$this->assertSame( 0, $reply_result[0] );
		$this->assertSame( 0, bbp_get_user_topic_count( $user_id, true ) );
		$this->assertSame( 0, bbp_get_user_reply_count( $user_id, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_count
	 * @covers ::bbp_admin_repair_user_topic_count_dry_run
	 * @covers ::bbp_admin_repair_user_topic_count_process
	 */
	public function test_bbp_admin_repair_user_topic_count_removes_stored_zero_without_public_topics() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		bbp_update_user_topic_count( $user_id, 0 );
		$this->assertSame( '0', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );

		$dry_run = bbp_admin_repair_user_topic_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame( '0', get_user_meta( $user_id, $db->prefix . '_bbp_topic_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_user_topic_count()[0] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $db->prefix . '_bbp_topic_count' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_reply_count
	 * @covers ::bbp_admin_repair_user_reply_count_dry_run
	 * @covers ::bbp_admin_repair_user_reply_count_process
	 */
	public function test_bbp_admin_repair_user_reply_count_removes_stored_zero_without_public_replies() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();

		bbp_update_user_reply_count( $user_id, 0 );
		$this->assertSame( '0', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );

		$dry_run = bbp_admin_repair_user_reply_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Reply counts would be repaired for 1 user', $dry_run[1] );
		$this->assertSame( '0', get_user_meta( $user_id, $db->prefix . '_bbp_reply_count', true ) );

		$this->assertSame( 0, bbp_admin_repair_user_reply_count()[0] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $db->prefix . '_bbp_reply_count' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_favorites';
		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );

		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored favorite list would be repaired', $dry_run[1] );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );
		$this->assertSame(
			"{$live_id},{$old_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_favorites()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
		$this->assertSame( 1, bbp_admin_repair_user_favorites_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_does_nothing_without_surviving_favorites() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_favorites';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored favorite lists to repair', $dry_run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$run = bbp_admin_repair_user_favorites();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( 'Nothing to remove', $run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_removes_rows_without_surviving_favorites() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$live_id  = $this->factory->topic->create();
		$old_id   = $this->factory->topic->create();
		$key      = $db->prefix . '_bbp_favorites';

		wp_trash_post( $old_id );
		update_user_meta( $user_ids[0], $key, "{$live_id},{$old_id}" );
		update_user_meta( $user_ids[1], $key, $old_id );

		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored favorite lists would be repaired', $dry_run[1] );
		$this->assertSame( 2, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = '{$key}'" ) );

		$this->assertSame( 0, bbp_admin_repair_user_favorites()[0] );
		$this->assertSame(
			(string) $live_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[0], $key ) )
		);
		$this->assertNull(
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[1], $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_repairs_duplicate_rows() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_favorites';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		add_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored favorite lists would be repaired', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_favorites()[0] );
		$this->assertSame( array( (string) $live_id ), get_user_meta( $user_id, $key, false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_normalizes_repeated_live_topics() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_favorites';

		update_user_meta( $user_id, $key, "{$live_id},{$live_id}" );
		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored favorite list would be repaired', $dry_run[1] );
		$this->assertSame(
			"{$live_id},{$live_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_favorites()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_dry_run_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_posts       = $db->posts;

		try {
			$db->usermeta = 'bbp_missing_favorites_usermeta';
			$result = bbp_admin_repair_user_favorites_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->posts    = 'bbp_missing_favorites_posts';
			$result = bbp_admin_repair_user_favorites_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->posts    = $old_posts;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_reports_delete_errors() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->topic->create();
		$key             = $db->prefix . '_bbp_favorites';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db, $key ) {
			return ( 0 === strpos( $query, 'DELETE FROM ' ) ) && ( false !== strpos( $query, $db->usermeta ) ) && ( false !== strpos( $query, 'umeta_id' ) )
				? 'DELETE FROM bbp_missing_favorites_usermeta'
				: $query;
		};

		update_user_meta( $user_id, $key, '999999' );
		update_user_meta( $this->factory->user->create(), $key, $live_id );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_favorites();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( '999999', get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_reports_update_errors_and_preserves_data() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->topic->create();
		$key             = $db->prefix . '_bbp_favorites';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			$sql_update = "UPDATE `{$db->usermeta}`";

			return ( 0 === strpos( $query, $sql_update ) )
				? 'UPDATE bbp_missing_user_lists SET meta_value = 1 WHERE umeta_id = 1'
				: $query;
		};

		update_user_meta( $user_id, $key, "{$live_id},999999" );
		$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_favorites();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_favorites_dry_run
	 * @covers ::bbp_admin_repair_user_favorites_process
	 */
	public function test_bbp_admin_repair_user_favorites_dry_run_reports_clean_values() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_favorites';

		update_user_meta( $user_id, $key, $live_id );
		$dry_run = bbp_admin_repair_user_favorites_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored favorite lists to repair', $dry_run[1] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_subscriptions';
		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );

		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored topic subscription list would be repaired', $dry_run[1] );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );
		$this->assertSame(
			"{$live_id},{$old_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_topic_subscriptions()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
		$this->assertSame( 1, bbp_admin_repair_user_topic_subscriptions_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_does_nothing_without_surviving_subscriptions() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored topic subscription lists to repair', $dry_run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$run = bbp_admin_repair_user_topic_subscriptions();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( 'Nothing to remove', $run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_removes_rows_without_surviving_subscriptions() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$live_id  = $this->factory->topic->create();
		$old_id   = $this->factory->topic->create();
		$key      = $db->prefix . '_bbp_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_ids[0], $key, "{$live_id},{$old_id}" );
		update_user_meta( $user_ids[1], $key, $old_id );

		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored topic subscription lists would be repaired', $dry_run[1] );
		$this->assertSame( 2, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = '{$key}'" ) );

		$this->assertSame( 0, bbp_admin_repair_user_topic_subscriptions()[0] );
		$this->assertSame(
			(string) $live_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[0], $key ) )
		);
		$this->assertNull(
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[1], $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_repairs_duplicate_rows() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$old_id  = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		add_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored topic subscription lists would be repaired', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_topic_subscriptions()[0] );
		$this->assertSame( array( (string) $live_id ), get_user_meta( $user_id, $key, false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_normalizes_repeated_live_topics() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_subscriptions';

		update_user_meta( $user_id, $key, "{$live_id},{$live_id}" );
		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored topic subscription list would be repaired', $dry_run[1] );
		$this->assertSame(
			"{$live_id},{$live_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_topic_subscriptions()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_dry_run_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_posts       = $db->posts;

		try {
			$db->usermeta = 'bbp_missing_topic_subscriptions_usermeta';
			$result = bbp_admin_repair_user_topic_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->posts    = 'bbp_missing_topic_subscriptions_posts';
			$result = bbp_admin_repair_user_topic_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->posts    = $old_posts;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_reports_delete_errors() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->topic->create();
		$key             = $db->prefix . '_bbp_subscriptions';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db, $key ) {
			return ( 0 === strpos( $query, 'DELETE FROM ' ) ) && ( false !== strpos( $query, $db->usermeta ) ) && ( false !== strpos( $query, 'umeta_id' ) )
				? 'DELETE FROM bbp_missing_topic_subscriptions_usermeta'
				: $query;
		};

		update_user_meta( $user_id, $key, '999999' );
		update_user_meta( $this->factory->user->create(), $key, $live_id );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_topic_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( '999999', get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_reports_update_errors_and_preserves_data() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->topic->create();
		$key             = $db->prefix . '_bbp_subscriptions';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			$sql_update = "UPDATE `{$db->usermeta}`";

			return ( 0 === strpos( $query, $sql_update ) )
				? 'UPDATE bbp_missing_user_lists SET meta_value = 1 WHERE umeta_id = 1'
				: $query;
		};

		update_user_meta( $user_id, $key, "{$live_id},999999" );
		$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_topic_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_topic_subscriptions_dry_run_reports_clean_values() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->topic->create();
		$key     = $db->prefix . '_bbp_subscriptions';

		update_user_meta( $user_id, $key, $live_id );
		$dry_run = bbp_admin_repair_user_topic_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored topic subscription lists to repair', $dry_run[1] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->forum->create();
		$old_id  = $this->factory->forum->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';
		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );

		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored forum subscription list would be repaired', $dry_run[1] );
		$this->assertSame( "{$live_id},{$old_id}", get_user_meta( $user_id, $key, true ) );
		$this->assertSame(
			"{$live_id},{$old_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_forum_subscriptions()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
		$this->assertSame( 1, bbp_admin_repair_user_forum_subscriptions_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_does_nothing_without_surviving_subscriptions() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$old_id  = $this->factory->forum->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored forum subscription lists to repair', $dry_run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$run = bbp_admin_repair_user_forum_subscriptions();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( 'Nothing to remove', $run[1] );
		$this->assertSame(
			(string) $old_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_removes_rows_without_surviving_subscriptions() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$live_id  = $this->factory->forum->create();
		$old_id   = $this->factory->forum->create();
		$key      = $db->prefix . '_bbp_forum_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_ids[0], $key, "{$live_id},{$old_id}" );
		update_user_meta( $user_ids[1], $key, $old_id );

		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored forum subscription lists would be repaired', $dry_run[1] );
		$this->assertSame( 2, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = '{$key}'" ) );

		$this->assertSame( 0, bbp_admin_repair_user_forum_subscriptions()[0] );
		$this->assertSame(
			(string) $live_id,
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[0], $key ) )
		);
		$this->assertNull(
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_ids[1], $key ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_repairs_duplicate_rows() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->forum->create();
		$old_id  = $this->factory->forum->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';

		wp_trash_post( $old_id );
		update_user_meta( $user_id, $key, "{$live_id},{$old_id}" );
		add_user_meta( $user_id, $key, $old_id );

		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stored forum subscription lists would be repaired', $dry_run[1] );
		$this->assertSame(
			2,
			(int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_forum_subscriptions()[0] );
		$this->assertSame( array( (string) $live_id ), get_user_meta( $user_id, $key, false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_normalizes_repeated_live_forums() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->forum->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';

		update_user_meta( $user_id, $key, "{$live_id},{$live_id}" );
		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stored forum subscription list would be repaired', $dry_run[1] );
		$this->assertSame(
			"{$live_id},{$live_id}",
			$db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, $key ) )
		);

		$this->assertSame( 0, bbp_admin_repair_user_forum_subscriptions()[0] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_dry_run_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_posts       = $db->posts;

		try {
			$db->usermeta = 'bbp_missing_forum_subscriptions_usermeta';
			$result = bbp_admin_repair_user_forum_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->posts    = 'bbp_missing_forum_subscriptions_posts';
			$result = bbp_admin_repair_user_forum_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->posts    = $old_posts;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_reports_delete_errors() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->forum->create();
		$key             = $db->prefix . '_bbp_forum_subscriptions';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db, $key ) {
			return ( 0 === strpos( $query, 'DELETE FROM ' ) ) && ( false !== strpos( $query, $db->usermeta ) ) && ( false !== strpos( $query, 'umeta_id' ) )
				? 'DELETE FROM bbp_missing_forum_subscriptions_usermeta'
				: $query;
		};

		update_user_meta( $user_id, $key, '999999' );
		update_user_meta( $this->factory->user->create(), $key, $live_id );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_forum_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( '999999', get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_reports_update_errors_and_preserves_data() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$live_id         = $this->factory->forum->create();
		$key             = $db->prefix . '_bbp_forum_subscriptions';
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			$sql_update = "UPDATE `{$db->usermeta}`";

			return ( 0 === strpos( $query, $sql_update ) )
				? 'UPDATE bbp_missing_user_lists SET meta_value = 1 WHERE umeta_id = 1'
				: $query;
		};

		update_user_meta( $user_id, $key, "{$live_id},999999" );
		$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_user_forum_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertSame( "{$live_id},999999", get_user_meta( $user_id, $key, true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_repair_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_repair_user_forum_subscriptions_dry_run_reports_clean_values() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$live_id = $this->factory->forum->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';

		update_user_meta( $user_id, $key, $live_id );
		$dry_run = bbp_admin_repair_user_forum_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 stored forum subscription lists to repair', $dry_run[1] );
		$this->assertSame( (string) $live_id, get_user_meta( $user_id, $key, true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		bbp_set_user_role( $user_id, bbp_get_blocked_role() );

		$dry_run = bbp_admin_repair_user_roles_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum role assignment would be repaired', $dry_run[1] );
		$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );

		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
		$this->assertSame( 1, bbp_admin_repair_user_roles_dry_run()[0] );
	}

	/**
	 * @ticket BBP3262
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_role_repair_does_not_remove_role_for_empty_mapped_role() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$user_id   = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$empty_map = function ( $roles ) {
			$roles['subscriber'] = '';
			return $roles;
		};

		bbp_set_user_role( $user_id, bbp_get_blocked_role() );
		add_filter( 'bbp_get_user_role_map', $empty_map );

		try {
			$this->assertSame( 1, bbp_admin_repair_user_roles_dry_run()[0] );
			$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
			$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
			$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
		} finally {
			remove_filter( 'bbp_get_user_role_map', $empty_map );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_reports_missing_role_map() {
		$user_id   = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$empty_map = static function () {
			return array();
		};

		bbp_set_user_role( $user_id, bbp_get_blocked_role() );
		add_filter( 'bbp_get_user_role_map', $empty_map );

		try {
			$dry_run = bbp_admin_repair_user_roles_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-invalid', $dry_run['error'] );
			$result = bbp_admin_repair_user_roles();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-invalid', $result['error'] );
			$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );
		} finally {
			remove_filter( 'bbp_get_user_role_map', $empty_map );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_repairs_users_without_roles() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site only.' );
		}

		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$db      = bbp_db();
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$cap_key = $db->get_blog_prefix() . 'capabilities';

		delete_user_meta( $user_id, $cap_key );
		clean_user_cache( $user_id );
		$this->assertFalse( metadata_exists( 'user', $user_id, $cap_key ) );

		$dry_run = bbp_admin_repair_user_roles_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum role assignment would be repaired', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $cap_key ) );

		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_preserves_filtered_roleless_selection() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$db       = bbp_db();
		$user_id  = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$cap_key  = $db->get_blog_prefix() . 'capabilities';
		$call     = 0;
		$offsets  = array();
		$get_page = static function ( $results, $query ) use ( &$call, &$offsets, $cap_key, $user_id ) {
			if ( ! isset( $query->query_vars['meta_key'] ) || ( $cap_key !== $query->query_vars['meta_key'] ) ) {
				return $results;
			}

			$offsets[] = (int) $query->query_vars['offset'];
			++$call;

			return ( 1 === $call ) ? array( $user_id ) : array();
		};

		delete_user_meta( $user_id, $cap_key );
		clean_user_cache( $user_id );
		add_filter( 'users_pre_query', $get_page, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_user_roles_dry_run()[0] );
			$this->assertSame( array( 0 ), $offsets );
			$this->assertFalse( metadata_exists( 'user', $user_id, $cap_key ) );

			$call    = 0;
			$offsets = array();

			$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
			$this->assertSame( array( 0 ), $offsets );
			$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
		} finally {
			remove_filter( 'users_pre_query', $get_page, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_does_not_repeat_rows_with_a_filtered_role() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site only.' );
		}

		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$db          = bbp_db();
		$user_id     = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$cap_key     = $db->get_blog_prefix() . 'capabilities';
		$offsets     = array();
		$get_page    = static function ( $results, $query ) use ( &$offsets, $cap_key, $user_id ) {
			if ( ! isset( $query->query_vars['meta_key'] ) || ( $cap_key !== $query->query_vars['meta_key'] ) ) {
				return $results;
			}

			$offset    = (int) $query->query_vars['offset'];
			$offsets[] = $offset;

			return empty( $offset ) ? array( $user_id ) : array();
		};
		$filter_role = static function ( $role, $filtered_user_id ) use ( $user_id ) {
			return ( $user_id === $filtered_user_id ) ? bbp_get_default_role() : $role;
		};

		delete_user_meta( $user_id, $cap_key );
		clean_user_cache( $user_id );
		add_filter( 'users_pre_query', $get_page, 10, 2 );
		add_filter( 'bbp_get_user_role', $filter_role, 10, 2 );

		try {
			$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
			$this->assertSame( array( 0 ), $offsets );
			$this->assertFalse( metadata_exists( 'user', $user_id, $cap_key ) );
		} finally {
			remove_filter( 'users_pre_query', $get_page, 10 );
			remove_filter( 'bbp_get_user_role', $filter_role, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_repairs_extra_role_for_blocked_user() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$user_id   = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$blocked   = bbp_get_blocked_role();
		$extra     = bbp_get_participant_role();
		$block_map = static function ( $roles ) use ( $blocked ) {
			$roles['subscriber'] = $blocked;
			return $roles;
		};
		$user      = get_userdata( $user_id );

		$user->add_role( $blocked );
		$user->add_role( $extra );
		add_filter( 'bbp_get_user_role_map', $block_map );

		try {
			$dry_run = bbp_admin_repair_user_roles_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 forum role assignment would be repaired', $dry_run[1] );
			$this->assertContains( $extra, get_userdata( $user_id )->roles );

			$run = bbp_admin_repair_user_roles();
			$this->assertSame( 0, $run[0] );
			$this->assertStringContainsString( '1 forum role assignment repaired', $run[1] );
			$this->assertSame( array( $blocked ), array_values( array_intersect( get_userdata( $user_id )->roles, array_keys( bbp_get_dynamic_roles() ) ) ) );
		} finally {
			remove_filter( 'bbp_get_user_role_map', $block_map );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_counts_users_with_multiple_blog_roles_once() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$user    = get_userdata( $user_id );

		$user->add_role( 'subscriber' );
		bbp_set_user_role( $user_id, bbp_get_blocked_role() );

		$dry_run = bbp_admin_repair_user_roles_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum role assignment would be repaired', $dry_run[1] );
		$this->assertSame( bbp_get_blocked_role(), bbp_get_user_role( $user_id ) );

		$run = bbp_admin_repair_user_roles();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( '1 forum role assignment repaired', $run[1] );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
	}

	/**
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_simulates_multiple_forum_roles() {
		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$user    = get_userdata( $user_id );

		$user->add_role( 'subscriber' );
		bbp_remove_user_role( $user_id );
		$user = get_userdata( $user_id );
		$user->add_role( bbp_get_moderator_role() );
		$user->add_role( bbp_get_spectator_role() );

		$dry_run = bbp_admin_repair_user_roles_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 forum role assignments would be repaired', $dry_run[1] );
		$this->assertSame(
			array( bbp_get_moderator_role(), bbp_get_spectator_role() ),
			array_values( array_intersect( get_userdata( $user_id )->roles, array_keys( bbp_get_dynamic_roles() ) ) )
		);

		$run = bbp_admin_repair_user_roles();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( '2 forum role assignments repaired', $run[1] );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
	}

	/**
	 * @group multisite
	 * @covers ::bbp_admin_repair_user_roles
	 * @covers ::bbp_admin_repair_user_roles_dry_run
	 * @covers ::bbp_admin_repair_user_roles_process
	 */
	public function test_bbp_admin_repair_user_roles_repairs_empty_multisite_capabilities() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$this->assertSame( 0, bbp_admin_repair_user_roles()[0] );
		$db      = bbp_db();
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$cap_key = $db->get_blog_prefix() . 'capabilities';

		update_user_meta( $user_id, $cap_key, array() );
		clean_user_cache( $user_id );
		$this->assertSame( array(), get_user_meta( $user_id, $cap_key, true ) );

		$dry_run = bbp_admin_repair_user_roles_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum role assignment would be repaired', $dry_run[1] );
		$this->assertSame( array(), get_user_meta( $user_id, $cap_key, true ) );

		$run = bbp_admin_repair_user_roles();
		$this->assertSame( 0, $run[0] );
		$this->assertStringContainsString( '1 forum role assignment repaired', $run[1] );
		$this->assertSame( bbp_get_default_role(), bbp_get_user_role( $user_id ) );
	}


	private function finish_freshness_repair() {
		$this->assertTrue( bbp_admin_repair_tool_run_automatically( 'bbp-sync-all-topics-forums', 'bbp_admin_repair_freshness' ) );
	}

	/** @covers ::bbp_admin_repair_freshness_process */
	public function test_bbp_admin_repair_freshness() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$post_id  = $this->factory->post->create();
		$keys = array( '_bbp_last_reply_id', '_bbp_last_topic_id', '_bbp_last_active_id', '_bbp_last_active_time' );
		foreach ( array( $forum_id, $topic_id, $post_id ) as $id ) {
			foreach ( $keys as $key ) {
				update_post_meta( $id, $key, '_bbp_last_active_time' === $key ? '2000-01-01 00:00:00' : 999 );
			}
		}
		$preview = bbp_admin_repair_freshness_dry_run();
		$this->assertSame( 0, $preview[0] );
		$this->assertTrue( $preview['complete'] );
		$this->assertStringNotContainsString( 'This batch:', $preview[1] );
		$this->assertStringContainsString( '1 topic would be recalculated', $preview[1] );
		$this->assertStringContainsString( '1 forum would be recalculated', $preview[1] );
		$this->assertStringContainsString( '4 orphaned freshness rows would be removed', $preview[1] );
		$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_last_reply_id', true ) );
		$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_last_topic_id', true ) );
		$this->finish_freshness_repair();
		$this->assertSame( (string) $topic_id, get_post_meta( $forum_id, '_bbp_last_topic_id', true ) );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_last_topic_id' ) );
		foreach ( array( $forum_id, $topic_id ) as $id ) {
			$this->assertSame( (string) $reply_id, get_post_meta( $id, '_bbp_last_reply_id', true ) );
			$this->assertSame( (string) $reply_id, get_post_meta( $id, '_bbp_last_active_id', true ) );
			$this->assertSame( get_post_field( 'post_date', $reply_id ), get_post_meta( $id, '_bbp_last_active_time', true ) );
		}
		foreach ( $keys as $key ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, $key ) );
		}
		$preview = bbp_admin_repair_freshness_dry_run();
		$this->assertSame( 0, $preview[0] );
		$this->assertStringContainsString( '0 orphaned freshness rows would be removed', $preview[1] );
	}

	/** @covers ::bbp_admin_repair_freshness_batch */
	public function test_bbp_admin_repair_freshness_paginates_orphan_deletion() {
		$db = bbp_db();
		$values = array();
		for ( $i = 1; $i <= 1001; ++$i ) {
			$values[] = $db->prepare( '(%d, %s, %s)', $i + 1000, '_bbp_last_active_time', 'stale' );
		}
		$db->query( "INSERT INTO {$db->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $values ) );
		$preview = bbp_admin_repair_freshness_batch( true );
		$this->assertGreaterThan( 0, $preview['stale'] );
		$this->assertSame( 1001, $preview['stale'] );
		$this->assertTrue( $preview['complete'] );
		$this->assertSame( '1001', $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = '_bbp_last_active_time'" ) );
		for ( $i = 0; $i < 30; ++$i ) {
			$before = (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = '_bbp_last_active_time'" );
			$result = bbp_admin_repair_freshness_batch();
			$after = (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = '_bbp_last_active_time'" );
			$this->assertSame( 0, $result['code'] );
			$this->assertLessThanOrEqual( 100, $before - $after );
			if ( $result['complete'] ) {
				break;
			}
		}
		$this->assertTrue( $result['complete'] );
		$this->assertSame( 0, $after );
	}

	/** @covers ::bbp_admin_repair_freshness_process */
	public function test_bbp_admin_repair_freshness_reports_no_data() {
		foreach ( array( true, false ) as $dry_run ) {
			$result = bbp_admin_repair_freshness_process( $dry_run );
			$this->assertSame( 1, $result[0] );
			$this->assertTrue( $result['complete'] );
			$this->assertStringContainsString( '0 topic or forum freshness records to recalculate', $result[1] );
		}
	}

	/** @covers ::bbp_admin_repair_freshness_batch */
	public function test_bbp_admin_repair_freshness_reports_read_errors() {
		$db = bbp_db();
		$topic = $this->factory->topic->create();
		$points = array(
			'SELECT MAX(ID)'            => 'source-read',
			'SELECT MAX(meta_id)'       => 'metadata-read',
			'SELECT ID FROM'            => 'source-read',
			'SELECT ID, post_date'       => 'source-read',
		);
		$suppression = $db->suppress_errors( true );
		try {
			foreach ( $points as $prefix => $error ) {
				$fail = static function ( $query ) use ( $prefix ) { return 0 === strpos( $query, $prefix ) ? 'SELECT * FROM bbp_missing_freshness_read' : $query; };
				add_filter( 'query', $fail );
				try {
					$preview = bbp_admin_repair_freshness_dry_run();
					$this->assertSame( 2, $preview[0] );
					$this->assertSame( $error, $preview['error'] );
					$this->assertFalse( $preview['success'] );
					$result = bbp_admin_repair_freshness();
					$this->assertSame( 2, $result[0] );
					$this->assertSame( $error, $result['error'] );
					$this->assertFalse( $result['success'] );
					$this->assertFalse( $result['complete'] );
				} finally {
					remove_filter( 'query', $fail );
				}
				$this->finish_freshness_repair();
			}
		} finally {
			$db->suppress_errors( $suppression );
		}
		$this->assertSame( (string) $topic, get_post_meta( $topic, '_bbp_last_active_id', true ) );
	}

	/** @covers ::bbp_admin_repair_single_metadata */
	public function test_bbp_admin_repair_freshness_stops_before_writes_on_cache_query_errors() {
		$db = bbp_db();
		$topic = $this->factory->topic->create();
		$suppression = $db->suppress_errors( true );
		try {
			foreach ( array( 'BINARY meta_key', 'meta_id <>' ) as $needle ) {
				update_post_meta( $topic, '_bbp_last_reply_id', 999 );
				$fail = static function ( $query ) use ( $needle ) {
					return false !== strpos( $query, $needle ) && false !== strpos( $query, "'_bbp_last_reply_id'" ) ? 'SELECT * FROM bbp_missing_freshness_meta' : $query;
				};
				add_filter( 'query', $fail );
				try {
					$result = bbp_admin_repair_freshness();
					$this->assertSame( 2, $result[0] );
					$this->assertSame( 'metadata-read', $result['error'] );
					$this->assertFalse( $result['success'] );
					$this->assertContains( '999', get_post_meta( $topic, '_bbp_last_reply_id', false ) );
				} finally {
					remove_filter( 'query', $fail );
				}
				$this->finish_freshness_repair();
			}
		} finally {
			$db->suppress_errors( $suppression );
		}
		$this->assertSame( '0', get_post_meta( $topic, '_bbp_last_reply_id', true ) );
	}

	/** @covers ::bbp_admin_repair_metadata_row */
	public function test_bbp_admin_repair_freshness_reports_orphan_delete_errors_and_can_retry() {
		$post = $this->factory->post->create();
		$meta = add_post_meta( $post, '_bbp_last_reply_id', 999 );
		$fail = static function ( $check, $id ) use ( $post, $meta ) {
			if ( $meta === $id ) {
				wp_cache_set( $post, array( '_bbp_last_reply_id' => array( '777' ) ), 'post_meta' );
				return false;
			}
			return $check;
		};
		add_filter( 'delete_post_metadata_by_mid', $fail, 10, 2 );
		try {
			$result = bbp_admin_repair_freshness();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', get_post_meta( $post, '_bbp_last_reply_id', true ) );
		} finally {
			remove_filter( 'delete_post_metadata_by_mid', $fail, 10 );
		}
		$this->finish_freshness_repair();
		$this->assertFalse( metadata_exists( 'post', $post, '_bbp_last_reply_id' ) );
	}

	/** @covers ::bbp_admin_repair_single_metadata */
	public function test_bbp_admin_repair_freshness_reports_delete_errors_and_can_retry() {
		$topic = $this->factory->topic->create();
		$meta = add_post_meta( $topic, '_bbp_last_reply_id', 999 );
		$fail = static function ( $check, $id ) use ( $topic, $meta ) {
			if ( $meta === $id ) {
				wp_cache_set( $topic, array( '_bbp_last_reply_id' => array( '777' ) ), 'post_meta' );
				return false;
			}
			return $check;
		};
		add_filter( 'delete_post_metadata_by_mid', $fail, 10, 2 );
		try {
			$result = bbp_admin_repair_freshness();
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertContains( '999', get_post_meta( $topic, '_bbp_last_reply_id', false ) );
		} finally {
			remove_filter( 'delete_post_metadata_by_mid', $fail, 10 );
		}
		$this->finish_freshness_repair();
		$this->assertSame( '0', get_post_meta( $topic, '_bbp_last_reply_id', true ) );
	}

	/** @dataProvider freshness_insert_error_provider */
	public function test_bbp_admin_repair_freshness_reports_insert_errors_and_can_retry( $kind, $key, $with_reply ) {
		$db = bbp_db();
		$forum = $this->factory->forum->create();
		$topic = $this->factory->topic->create( array( 'post_parent' => $forum ) );
		$reply = $with_reply ? $this->factory->reply->create( array( 'post_parent' => $topic ) ) : 0;
		$id = 'forum' === $kind ? $forum : $topic;
		delete_post_meta( $id, $key );
		$suppression = $db->suppress_errors( true );
		$fail = static function ( $query ) use ( $db, $id, $key ) {
			return 0 === strpos( $query, "INSERT INTO `{$db->postmeta}`" ) && false !== strpos( $query, "'{$key}'" ) && preg_match( '/VALUES\s*\(\s*' . $id . '\s*,/', $query ) ? 'INSERT INTO bbp_missing_freshness_meta (post_id) VALUES (1)' : $query;
		};
		add_filter( 'query', $fail );
		try {
			for ( $i = 0; $i < 10; ++$i ) {
				$result = bbp_admin_repair_freshness();
				if ( isset( $result['success'] ) && ! $result['success'] ) {
					break;
				}
			}
			$this->assertSame( 2, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['complete'] );
		} finally {
			remove_filter( 'query', $fail );
			$db->suppress_errors( $suppression );
		}
		$this->finish_freshness_repair();
		$this->assertSame( (string) $reply, get_post_meta( $topic, '_bbp_last_reply_id', true ) );
		$this->assertSame( (string) $topic, get_post_meta( $forum, '_bbp_last_topic_id', true ) );
	}

	public static function freshness_insert_error_provider() {
		return array(
			array( 'topic', '_bbp_last_reply_id', true ), array( 'topic', '_bbp_last_reply_id', false ),
			array( 'topic', '_bbp_last_active_id', true ), array( 'topic', '_bbp_last_active_id', false ),
			array( 'topic', '_bbp_last_active_time', true ), array( 'topic', '_bbp_last_active_time', false ),
			array( 'forum', '_bbp_last_topic_id', true ), array( 'forum', '_bbp_last_topic_id', false ),
			array( 'forum', '_bbp_last_reply_id', true ), array( 'forum', '_bbp_last_active_id', true ),
			array( 'forum', '_bbp_last_active_time', true )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_sticky
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky() {
		$first_forum  = $this->factory->forum->create();
		$second_forum = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );
		$super_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );
		update_post_meta( $first_forum, '_bbp_sticky_topics', array( $topic_id ) );
		update_post_meta( $second_forum, '_bbp_sticky_topics', array( $topic_id, $super_id ) );
		update_option( '_bbp_super_sticky_topics', array( $super_id ) );

		$dry_run = bbp_admin_repair_sticky_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 sticky topic assignment would be repaired', $dry_run[1] );
		$this->assertSame( array( $topic_id ), get_post_meta( $first_forum, '_bbp_sticky_topics', true ) );
		$this->assertSame( array( $topic_id, $super_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );

		$result = bbp_admin_repair_sticky();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 sticky topic assignment repaired', $result[1] );
		$this->assertSame( array( $topic_id ), get_post_meta( $first_forum, '_bbp_sticky_topics', true ) );
		$this->assertSame( array( $super_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
		$this->assertStringContainsString( '0 sticky topic assignments would be repaired', bbp_admin_repair_sticky_dry_run()[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_dry_run_uses_current_metadata() {
		$db           = bbp_db();
		$first_forum  = $this->factory->forum->create();
		$second_forum = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );

		update_post_meta( $second_forum, '_bbp_sticky_topics', array() );
		$this->assertSame( array(), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
		$this->assertSame(
			1,
			$db->update(
				$db->postmeta,
				array( 'meta_value' => maybe_serialize( array( $topic_id ) ) ),
				array(
					'post_id'  => $second_forum,
					'meta_key' => '_bbp_sticky_topics',
				)
			)
		);

		$dry_run = bbp_admin_repair_sticky_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 sticky topic assignment would be repaired', $dry_run[1] );
		$this->assertSame( array( $topic_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_dry_run_uses_current_topic_parent() {
		$db           = bbp_db();
		$first_forum  = $this->factory->forum->create();
		$second_forum = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );

		update_post_meta( $second_forum, '_bbp_sticky_topics', array( $topic_id ) );
		$this->assertSame( $first_forum, (int) get_post_field( 'post_parent', $topic_id ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'post_parent' => $second_forum ), array( 'ID' => $topic_id ) ) );

		$dry_run = bbp_admin_repair_sticky_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '0 sticky topic assignments would be repaired', $dry_run[1] );
		$this->assertSame( array( $topic_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_dry_run_uses_current_super_stickies() {
		$db           = bbp_db();
		$first_forum  = $this->factory->forum->create();
		$second_forum = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );

		update_post_meta( $second_forum, '_bbp_sticky_topics', array( $topic_id ) );
		update_option( '_bbp_super_sticky_topics', array() );
		$this->assertSame( array(), bbp_get_super_stickies() );
		$this->assertSame(
			1,
			$db->update(
				$db->options,
				array( 'option_value' => maybe_serialize( array( $topic_id ) ) ),
				array( 'option_name' => '_bbp_super_sticky_topics' )
			)
		);

		$dry_run = bbp_admin_repair_sticky_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '0 sticky topic assignments would be repaired', $dry_run[1] );
		$this->assertSame( array( $topic_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_sticky
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_preserves_filtered_super_stickies() {
		$first_forum  = $this->factory->forum->create();
		$second_forum = $this->factory->forum->create();
		$topic_id     = $this->factory->topic->create( array( 'post_parent' => $first_forum ) );
		$filter       = static function () use ( $topic_id ) {
			return array( $topic_id );
		};

		update_post_meta( $second_forum, '_bbp_sticky_topics', array( $topic_id ) );
		add_filter( 'pre_option__bbp_super_sticky_topics', $filter );

		try {
			$dry_run = bbp_admin_repair_sticky_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '0 sticky topic assignments would be repaired', $dry_run[1] );
			$this->assertSame( array( $topic_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );

			$result = bbp_admin_repair_sticky();
			$this->assertSame( 0, $result[0] );
			$this->assertStringContainsString( '0 sticky topic assignments repaired', $result[1] );
			$this->assertSame( array( $topic_id ), get_post_meta( $second_forum, '_bbp_sticky_topics', true ) );
		} finally {
			remove_filter( 'pre_option__bbp_super_sticky_topics', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_sticky
	 * @covers ::bbp_admin_repair_sticky_dry_run
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_handles_malformed_metadata() {
		$forum_id = $this->factory->forum->create();
		update_post_meta( $forum_id, '_bbp_sticky_topics', 'malformed' );

		$dry_run = bbp_admin_repair_sticky_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 sticky topic assignment would be repaired', $dry_run[1] );
		$this->assertSame( 'malformed', get_post_meta( $forum_id, '_bbp_sticky_topics', true ) );

		$result = bbp_admin_repair_sticky();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 sticky topic assignment repaired', $result[1] );
		$this->assertSame( '', get_post_meta( $forum_id, '_bbp_sticky_topics', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_sticky
	 * @covers ::bbp_admin_repair_sticky_process
	 */
	public function test_bbp_admin_repair_sticky_reports_worker_failures() {
		$db   = bbp_db();
		$fail = static function ( $query ) use ( $db ) {
			return false !== strpos( $query, "SELECT MAX(ID) FROM {$db->posts}" )
				? 'SELECT MAX(ID) FROM bbp_missing_sticky_posts'
				: $query;
		};
		$suppression = $db->suppress_errors( true );
		add_filter( 'query', $fail );
		try {
			$result = bbp_admin_repair_sticky();
		} finally {
			remove_filter( 'query', $fail );
			$db->suppress_errors( $suppression );
		}

		$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
		$this->assertFalse( $result['success'] );
		$this->assertFalse( $result['complete'] );
		$this->assertSame( 'source-read', $result['error'] );
	}

	/**
	 * @covers ::bbp_admin_repair_closed_topics
	 * @covers ::bbp_admin_repair_closed_topics_dry_run
	 * @covers ::bbp_admin_repair_closed_topics_process
	 */
	public function test_bbp_admin_repair_closed_topics() {
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );
		delete_post_meta( $topic_id, '_bbp_status' );

		$dry_run = bbp_admin_repair_closed_topics_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 closed topic would be repaired', $dry_run[1] );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_status', true ) );

		$result = bbp_admin_repair_closed_topics();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 closed topic repaired', $result[1] );
		$this->assertSame( 'publish', get_post_meta( $topic_id, '_bbp_status', true ) );
		$this->assertStringContainsString( '0 closed topics repaired', bbp_admin_repair_closed_topics()[1] );
		$this->assertStringContainsString( '0 closed topics would be repaired', bbp_admin_repair_closed_topics_dry_run()[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_closed_topics_dry_run
	 * @covers ::bbp_admin_repair_closed_topics_process
	 */
	public function test_bbp_admin_repair_closed_topics_dry_run_uses_current_metadata() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );

		update_post_meta( $topic_id, '_bbp_status', 'publish' );
		$this->assertSame( 'publish', get_post_meta( $topic_id, '_bbp_status', true ) );
		$this->assertSame(
			1,
			$db->delete(
				$db->postmeta,
				array(
					'post_id'  => $topic_id,
					'meta_key' => '_bbp_status',
				)
			)
		);

		$dry_run = bbp_admin_repair_closed_topics_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 closed topic would be repaired', $dry_run[1] );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_status' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility() {
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		update_option( '_bbp_private_forums', array() );
		update_option( '_bbp_hidden_forums', array() );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 private forum visibility entry would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 hidden forum visibility entry would be repaired', $dry_run[1] );
		$this->assertSame( array(), get_option( '_bbp_private_forums' ) );
		$this->assertSame( array(), get_option( '_bbp_hidden_forums' ) );

		$result = bbp_admin_repair_forum_visibility();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 private forum visibility entry repaired', $result[1] );
		$this->assertStringContainsString( '1 hidden forum visibility entry repaired', $result[1] );
		$this->assertSame( array( $private_id ), get_option( '_bbp_private_forums' ) );
		$this->assertSame( array( $hidden_id ), get_option( '_bbp_hidden_forums' ) );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum visibility entries to repair.', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_canonicalizes_malformed_options() {
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$private    = array( (string) $private_id, (string) $private_id, 999 );
		$hidden     = 'malformed';

		update_option( '_bbp_private_forums', $private );
		update_option( '_bbp_hidden_forums', $hidden );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 private forum visibility entry would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 hidden forum visibility entry would be repaired', $dry_run[1] );
		$this->assertSame( $private, get_option( '_bbp_private_forums' ) );
		$this->assertSame( $hidden, get_option( '_bbp_hidden_forums' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_visibility()[0] );
		$this->assertSame( array( $private_id ), get_option( '_bbp_private_forums' ) );
		$this->assertSame( array( $hidden_id ), get_option( '_bbp_hidden_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_ignores_option_order() {
		$older_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$newer_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$private   = array( $newer_id, $older_id );

		update_option( '_bbp_private_forums', $private );
		update_option( '_bbp_hidden_forums', array() );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum visibility entries to repair.', $dry_run[1] );
		$this->assertSame( $private, get_option( '_bbp_private_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_accepts_default_empty_options() {
		update_option( '_bbp_private_forums', '' );
		update_option( '_bbp_hidden_forums', '' );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum visibility entries to repair.', $dry_run[1] );
		$this->assertSame( '', get_option( '_bbp_private_forums' ) );
		$this->assertSame( '', get_option( '_bbp_hidden_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_repairs_object_options() {
		$private = (object) array( 'malformed' => 999 );

		update_option( '_bbp_private_forums', $private );
		update_option( '_bbp_hidden_forums', array() );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 private forum visibility entry would be repaired', $dry_run[1] );
		$this->assertEquals( $private, get_option( '_bbp_private_forums' ) );

		$this->assertSame( 0, bbp_admin_repair_forum_visibility()[0] );
		$this->assertSame( array(), get_option( '_bbp_private_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_private_read_errors() {
		global $wpdb;

		$old_posts       = $wpdb->posts;
		$old_suppression = $wpdb->suppress_errors( true );
		$wpdb->posts     = 'bbp_missing_forum_visibility_posts';

		try {
			$dry_run = bbp_admin_repair_forum_visibility_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			$wpdb->posts = $old_posts;
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_hidden_read_errors() {
		global $wpdb;

		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "`post_status` = 'hidden'" ) )
				? str_replace( "FROM `{$wpdb->posts}`", 'FROM `bbp_missing_forum_visibility_posts`', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_visibility_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_private_option_read_errors() {
		global $wpdb;

		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "`option_name` = '_bbp_private_forums'" ) )
				? str_replace( "FROM `{$wpdb->options}`", 'FROM `bbp_missing_forum_visibility_options`', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_visibility_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_hidden_option_read_errors() {
		global $wpdb;

		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "`option_name` = '_bbp_hidden_forums'" ) )
				? str_replace( "FROM `{$wpdb->options}`", 'FROM `bbp_missing_forum_visibility_options`', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_visibility_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reads_database_when_cache_is_correct() {
		$db         = bbp_db();
		$option     = '_bbp_private_forums';
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );

		update_option( $option, array( $private_id ) );
		$this->assertSame( array( $private_id ), get_option( $option ) );
		$this->assertSame( 1, $db->update( $db->options, array( 'option_value' => maybe_serialize( array() ) ), array( 'option_name' => $option ) ) );
		$this->assertSame( array( $private_id ), get_option( $option ) );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 private forum visibility entry would be repaired', $dry_run[1] );
		$this->assertSame( array(), maybe_unserialize( $db->get_var( $db->prepare( "SELECT option_value FROM {$db->options} WHERE option_name = %s", $option ) ) ) );
		$this->assertSame( array( $private_id ), get_option( $option ) );

		$this->assertSame( 0, bbp_admin_repair_forum_visibility()[0] );
		$this->assertSame( array( $private_id ), maybe_unserialize( $db->get_var( $db->prepare( "SELECT option_value FROM {$db->options} WHERE option_name = %s", $option ) ) ) );
		$this->assertSame( array( $private_id ), get_option( $option ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_dry_run
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_repairs_stale_cache_on_noop_run() {
		$option     = '_bbp_private_forums';
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );

		update_option( $option, array( $private_id ) );
		$alloptions = wp_load_alloptions();
		$this->assertArrayHasKey( $option, $alloptions );
		$alloptions[ $option ] = maybe_serialize( array() );
		wp_cache_set( 'alloptions', $alloptions, 'options' );
		wp_cache_delete( $option, 'options' );
		$this->assertSame( array(), get_option( $option ) );

		$dry_run = bbp_admin_repair_forum_visibility_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum visibility entries to repair.', $dry_run[1] );
		$this->assertSame( array(), get_option( $option ) );

		$result = bbp_admin_repair_forum_visibility();
		$this->assertSame( 1, $result[0] );
		$this->assertSame( array( $private_id ), get_option( $option ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_private_update_errors() {
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$filter     = static function ( $value, $old_value ) {
			return $old_value;
		};

		update_option( '_bbp_private_forums', array() );
		add_filter( 'pre_update_option__bbp_private_forums', $filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( array(), get_option( '_bbp_private_forums' ) );
		} finally {
			remove_filter( 'pre_update_option__bbp_private_forums', $filter, 10 );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_visibility()[0] );
		$this->assertSame( array( $private_id ), get_option( '_bbp_private_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_visibility
	 * @covers ::bbp_admin_repair_forum_visibility_process
	 */
	public function test_bbp_admin_repair_forum_visibility_reports_hidden_update_errors() {
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$filter     = static function ( $value, $old_value ) {
			return $old_value;
		};

		update_option( '_bbp_private_forums', array() );
		update_option( '_bbp_hidden_forums', array() );
		add_filter( 'pre_update_option__bbp_hidden_forums', $filter, 10, 2 );

		try {
			$result = bbp_admin_repair_forum_visibility();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( array( $private_id ), get_option( '_bbp_private_forums' ) );
			$this->assertSame( array(), get_option( '_bbp_hidden_forums' ) );
		} finally {
			remove_filter( 'pre_update_option__bbp_hidden_forums', $filter, 10 );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_visibility()[0] );
		$this->assertSame( array( $hidden_id ), get_option( '_bbp_hidden_forums' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta() {
		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$orphan_reply_id = $this->factory->reply->create( array( 'post_parent' => $forum_id ) );

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		update_post_meta( $topic_id, '_bbp_forum_id', 999 );
		update_post_meta( $reply_id, '_bbp_forum_id', 999 );
		update_post_meta( $orphan_reply_id, '_bbp_forum_id', 999 );

		$dry_run = bbp_admin_repair_forum_meta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum parent reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 topic parent forum reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 reply parent forum reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 orphaned parent forum reference would be removed', $dry_run[1] );
		$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_forum_id', true ) );
		$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_forum_id', true ) );
		$this->assertSame( '999', get_post_meta( $orphan_reply_id, '_bbp_forum_id', true ) );

		$result = bbp_admin_repair_forum_meta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 forum parent reference repaired', $result[1] );
		$this->assertStringContainsString( '1 topic parent forum reference repaired', $result[1] );
		$this->assertStringContainsString( '1 reply parent forum reference repaired', $result[1] );
		$this->assertStringContainsString( '1 orphaned parent forum reference removed', $result[1] );
		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $topic_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $reply_id, '_bbp_forum_id', true ) );
		$this->assertFalse( metadata_exists( 'post', $orphan_reply_id, '_bbp_forum_id' ) );

		$dry_run = bbp_admin_repair_forum_meta_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 parent forum references to repair.', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_detects_malformed_and_duplicate_values() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = NULL WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s", $forum_id . ' ', $topic_id, '_bbp_forum_id' ) ) );
		$this->assertNotFalse( add_post_meta( $reply_id, '_bbp_forum_id', $forum_id ) );

		$dry_run = bbp_admin_repair_forum_meta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 forum parent reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 topic parent forum reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 reply parent forum reference would be repaired', $dry_run[1] );
		$this->assertNull( $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
		$this->assertSame( $forum_id . ' ', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $topic_id, '_bbp_forum_id' ) ) );
		$this->assertSame( 2, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $reply_id, '_bbp_forum_id' ) ) );

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( array( '0' ), get_post_meta( $forum_id, '_bbp_forum_id', false ) );
		$this->assertSame( array( (string) $forum_id ), get_post_meta( $topic_id, '_bbp_forum_id', false ) );
		$this->assertSame( array( (string) $forum_id ), get_post_meta( $reply_id, '_bbp_forum_id', false ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_clears_caches_populated_during_repair() {
		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$metadata_filter = static function ( $check, $object_id, $key ) use ( $forum_id, $topic_id, $reply_id ) {
			if ( in_array( $object_id, array( $forum_id, $topic_id, $reply_id ), true ) && ( '_bbp_forum_id' === $key ) ) {
				get_post_meta( $object_id, '_bbp_forum_id', true );
			}
			return $check;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		update_post_meta( $topic_id, '_bbp_forum_id', 999 );
		update_post_meta( $reply_id, '_bbp_forum_id', 999 );
		add_filter( 'add_post_metadata', $metadata_filter, 10, 3 );

		try {
			$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		} finally {
			remove_filter( 'add_post_metadata', $metadata_filter, 10 );
		}

		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $topic_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $reply_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_forum_read_errors() {
		global $wpdb;

		$old_posts       = $wpdb->posts;
		$old_suppression = $wpdb->suppress_errors( true );
		$wpdb->posts     = 'bbp_missing_forum_meta_posts';

		try {
			$dry_run = bbp_admin_repair_forum_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			$wpdb->posts = $old_posts;
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_reference_read_errors() {
		global $wpdb;

		$this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, 'SELECT posts.ID, CASE' ) )
				? str_replace( "FROM {$wpdb->posts} AS posts", 'FROM bbp_missing_forum_meta_posts AS posts', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_metadata_read_errors() {
		global $wpdb;

		$this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "SELECT meta_id FROM {$wpdb->postmeta}" ) || 0 === strpos( $query, 'SELECT post_id AS object_id, COUNT(*) AS row_count' ) )
				? str_replace( "FROM {$wpdb->postmeta}", 'FROM bbp_missing_forum_meta', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'metadata-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_postmeta_read_errors() {
		global $wpdb;

		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			$stale_select = "SELECT MAX(post_id)";

			return ( false !== strpos( $query, $stale_select ) )
				? str_replace( "FROM {$wpdb->postmeta}", 'FROM bbp_missing_forum_meta', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'metadata-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_delete_errors() {
		global $wpdb;

		$forum_id       = $this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			$sql_delete = "DELETE FROM `{$wpdb->postmeta}` WHERE `meta_id`";

			return ( 0 === strpos( $query, $sql_delete ) )
				? "DELETE FROM `bbp_missing_forum_meta` WHERE `meta_key` = '_bbp_forum_id'"
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_forum_meta_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_forum_id', true ) );

			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_topic_insert_errors() {
		global $wpdb;

		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$old_suppression = $wpdb->suppress_errors( true );
		$metadata_filter = static function ( $check, $object_id, $key ) use ( $topic_id ) {
			return ( $object_id === $topic_id ) && ( '_bbp_forum_id' === $key ) ? false : $check;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		update_post_meta( $topic_id, '_bbp_forum_id', 999 );
		update_post_meta( $reply_id, '_bbp_forum_id', 999 );
		add_filter( 'add_post_metadata', $metadata_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_forum_id', true ) );
			$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_forum_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $metadata_filter, 10 );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $topic_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $reply_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_forum_insert_errors() {
		global $wpdb;

		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$old_suppression = $wpdb->suppress_errors( true );
		$metadata_filter = static function ( $check, $object_id, $key ) use ( $forum_id ) {
			return ( $object_id === $forum_id ) && ( '_bbp_forum_id' === $key ) ? false : $check;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		update_post_meta( $topic_id, '_bbp_forum_id', 999 );
		update_post_meta( $reply_id, '_bbp_forum_id', 999 );
		add_filter( 'add_post_metadata', $metadata_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_forum_id', true ) );
			$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_forum_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $metadata_filter, 10 );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( (string) $forum_id, get_post_meta( $reply_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_reply_insert_errors() {
		global $wpdb;

		$forum_id        = $this->factory->forum->create();
		$topic_id        = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$old_suppression = $wpdb->suppress_errors( true );
		$metadata_filter = static function ( $check, $object_id, $key ) use ( $reply_id ) {
			return ( $object_id === $reply_id ) && ( '_bbp_forum_id' === $key ) ? false : $check;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		update_post_meta( $topic_id, '_bbp_forum_id', 999 );
		update_post_meta( $reply_id, '_bbp_forum_id', 999 );
		add_filter( 'add_post_metadata', $metadata_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
			$this->assertSame( (string) $forum_id, get_post_meta( $topic_id, '_bbp_forum_id', true ) );
			$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_forum_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $metadata_filter, 10 );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( (string) $forum_id, get_post_meta( $reply_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta_batch
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_verification_errors_and_can_retry() {
		global $wpdb;

		$forum_id             = $this->factory->forum->create();
		$verification_queries = 0;
		$old_suppression      = $wpdb->suppress_errors( true );
		$query_filter         = static function ( $query ) use ( $wpdb, $forum_id, &$verification_queries ) {
			if ( false === strpos( $query, ' AS object_id, COUNT(*) AS row_count' ) ) {
				return $query;
			}

			++$verification_queries;

			if ( 1 === $verification_queries ) {
				$meta_cache = (array) wp_cache_get( $forum_id, 'post_meta' );
				$meta_cache['_bbp_forum_id'] = array( '999' );
				wp_cache_set( $forum_id, $meta_cache, 'post_meta' );

				return str_replace( "FROM {$wpdb->postmeta}", 'FROM bbp_missing_forum_meta', $query );
			}

			return $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
			$this->assertSame( '999', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}

		$result = bbp_admin_repair_forum_meta();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_dry_run
	 * @covers ::bbp_admin_repair_forum_meta_process
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_meta_detects_case_variant_keys() {
		$db       = bbp_db();
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );

		$forum_relationships = array(
			$forum_id => 0,
			$topic_id => $forum_id,
			$reply_id => $forum_id,
		);
		$topic_relationships = array(
			$topic_id => $topic_id,
			$reply_id => $topic_id,
		);

		foreach ( $forum_relationships as $post_id => $parent_id ) {
			$this->assertSame( 1, $db->delete( $db->postmeta, array( 'post_id' => $post_id, 'meta_key' => '_bbp_forum_id' ) ) );
			$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $post_id, 'meta_key' => '_BBP_FORUM_ID', 'meta_value' => $parent_id ) ) );
		}

		foreach ( $topic_relationships as $post_id => $parent_id ) {
			$this->assertSame( 1, $db->delete( $db->postmeta, array( 'post_id' => $post_id, 'meta_key' => '_bbp_topic_id' ) ) );
			$this->assertNotFalse( $db->insert( $db->postmeta, array( 'post_id' => $post_id, 'meta_key' => '_BBP_TOPIC_ID', 'meta_value' => $parent_id ) ) );
		}

		wp_cache_delete_multiple( array( $forum_id, $topic_id, $reply_id ), 'post_meta' );
		$this->assertSame( '', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_topic_id', true ) );

		$forum_dry_run = bbp_admin_repair_forum_meta_dry_run();
		$this->assertSame( 0, $forum_dry_run[0] );
		$this->assertStringContainsString( '1 forum parent reference would be repaired', $forum_dry_run[1] );
		$this->assertStringContainsString( '1 topic parent forum reference would be repaired', $forum_dry_run[1] );
		$this->assertStringContainsString( '1 reply parent forum reference would be repaired', $forum_dry_run[1] );

		$topic_dry_run = bbp_admin_repair_topic_meta_dry_run();
		$this->assertSame( 0, $topic_dry_run[0] );
		$this->assertStringContainsString( '1 topic self-reference would be repaired', $topic_dry_run[1] );
		$this->assertStringContainsString( '1 reply parent topic reference would be repaired', $topic_dry_run[1] );
		$this->assertSame( 3, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE CAST(meta_key AS BINARY) = CAST('_BBP_FORUM_ID' AS BINARY)" ) );
		$this->assertSame( 2, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE CAST(meta_key AS BINARY) = CAST('_BBP_TOPIC_ID' AS BINARY)" ) );

		$this->assertSame( 0, bbp_admin_repair_forum_meta()[0] );
		$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
		$this->assertSame( 3, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE CAST(meta_key AS BINARY) = CAST('_bbp_forum_id' AS BINARY)" ) );
		$this->assertSame( 2, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE CAST(meta_key AS BINARY) = CAST('_bbp_topic_id' AS BINARY)" ) );
		$this->assertSame( 0, (int) $db->get_var( "SELECT COUNT(*) FROM {$db->postmeta} WHERE CAST(meta_key AS BINARY) IN ( CAST('_BBP_FORUM_ID' AS BINARY), CAST('_BBP_TOPIC_ID' AS BINARY) )" ) );
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta_batch
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_stops_before_writes_on_selection_query_errors() {
		global $wpdb;

		$forum_id       = $this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "(SELECT ID FROM {$wpdb->posts} WHERE post_type IN" ) )
				? str_replace( "FROM {$wpdb->posts}", 'FROM bbp_missing_forum_meta_posts', $query )
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta_batch
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_stops_before_writes_on_reference_query_errors() {
		global $wpdb;

		$forum_id       = $this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, 'SELECT posts.ID, CASE' ) )
				? str_replace( "FROM {$wpdb->posts} AS posts", 'FROM bbp_missing_forum_meta AS posts', $query )
				: $query;
		};

		update_post_meta( $forum_id, '_bbp_forum_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_forum_meta_batch
	 * @covers ::bbp_admin_repair_forum_meta
	 * @covers ::bbp_admin_repair_forum_meta_process
	 */
	public function test_bbp_admin_repair_forum_meta_reports_noop_selection_query_errors() {
		global $wpdb;

		$forum_id       = $this->factory->forum->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			return ( false !== strpos( $query, "(SELECT ID FROM {$wpdb->posts} WHERE post_type IN" ) )
				? str_replace( "FROM {$wpdb->posts}", 'FROM bbp_missing_forum_meta_posts', $query )
				: $query;
		};

		$this->assertSame( '0', get_post_meta( $forum_id, '_bbp_forum_id', true ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_forum_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $forum_id, '_bbp_forum_id' ) ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$orphan_reply_id = $this->factory->reply->create( array( 'post_parent' => $forum_id ) );
		update_post_meta( $orphan_reply_id, '_bbp_topic_id', 999 );
		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		update_post_meta( $reply_id, '_bbp_topic_id', 999 );

		$dry_run = bbp_admin_repair_topic_meta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 topic self-reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 reply parent topic reference would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '1 orphaned topic reference would be removed', $dry_run[1] );
		$this->assertSame( '999', get_post_meta( $orphan_reply_id, '_bbp_topic_id', true ) );
		$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_topic_id', true ) );

		$result = bbp_admin_repair_topic_meta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 topic self-reference repaired', $result[1] );
		$this->assertStringContainsString( '1 reply parent topic reference repaired', $result[1] );
		$this->assertStringContainsString( '1 orphaned topic reference removed', $result[1] );
		$this->assertFalse( metadata_exists( 'post', $orphan_reply_id, '_bbp_topic_id' ) );
		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		$this->assertSame( (string) $topic_id, get_post_meta( $reply_id, '_bbp_topic_id', true ) );

		$dry_run = bbp_admin_repair_topic_meta_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 topic references to repair.', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_detects_malformed_and_duplicate_values() {
		$db = bbp_db();

		$null_topic_id      = $this->factory->topic->create();
		$null_reply_id      = $this->factory->reply->create( array( 'post_parent' => $null_topic_id ) );
		$spaced_topic_id    = $this->factory->topic->create();
		$spaced_reply_id    = $this->factory->reply->create( array( 'post_parent' => $spaced_topic_id ) );
		$duplicate_topic_id = $this->factory->topic->create();
		$duplicate_reply_id = $this->factory->reply->create( array( 'post_parent' => $duplicate_topic_id ) );

		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = NULL WHERE post_id = %d AND meta_key = %s", $null_topic_id, '_bbp_topic_id' ) ) );
		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = NULL WHERE post_id = %d AND meta_key = %s", $null_reply_id, '_bbp_topic_id' ) ) );
		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s", $spaced_topic_id . ' ', $spaced_topic_id, '_bbp_topic_id' ) ) );
		$this->assertNotFalse( $db->query( $db->prepare( "UPDATE {$db->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s", $spaced_topic_id . ' ', $spaced_reply_id, '_bbp_topic_id' ) ) );
		$this->assertNotFalse( add_post_meta( $duplicate_topic_id, '_bbp_topic_id', $duplicate_topic_id ) );
		$this->assertNotFalse( add_post_meta( $duplicate_reply_id, '_bbp_topic_id', $duplicate_topic_id ) );

		$dry_run = bbp_admin_repair_topic_meta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 topic self-references would be repaired', $dry_run[1] );
		$this->assertStringContainsString( '3 reply parent topic references would be repaired', $dry_run[1] );
		$this->assertNull( $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $null_topic_id, '_bbp_topic_id' ) ) );
		$this->assertSame( $spaced_topic_id . ' ', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $spaced_topic_id, '_bbp_topic_id' ) ) );
		$this->assertSame( 2, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE post_id = %d AND meta_key = %s", $duplicate_topic_id, '_bbp_topic_id' ) ) );

		$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );

		$relationships = array(
			$null_topic_id      => $null_topic_id,
			$null_reply_id      => $null_topic_id,
			$spaced_topic_id    => $spaced_topic_id,
			$spaced_reply_id    => $spaced_topic_id,
			$duplicate_topic_id => $duplicate_topic_id,
			$duplicate_reply_id => $duplicate_topic_id,
		);

		foreach ( $relationships as $post_id => $topic_id ) {
			$this->assertSame( array( (string) $topic_id ), get_post_meta( $post_id, '_bbp_topic_id', false ) );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_batches_orphan_cleanup() {
		$db            = bbp_db();
		$first_post_id = (int) $db->get_var( "SELECT MAX(ID) FROM {$db->posts}" ) + 1000;
		$insert_values = array();
		$batch_queries = 0;
		$query_filter  = static function ( $query ) use ( &$batch_queries ) {
			if ( false !== strpos( $query, '(SELECT post_id AS ID' ) ) {
				++$batch_queries;
			}

			return $query;
		};

		for ( $offset = 0; $offset < 1001; ++$offset ) {
			$insert_values[] = $db->prepare( '(%d, %s, %d)', $first_post_id + $offset, '_bbp_topic_id', 999 );
		}

		$this->assertNotFalse( $db->query( "INSERT INTO {$db->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $insert_values ) ) );
		$this->assertSame( 1001, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = %s", '_bbp_topic_id' ) ) );

		$size = static function () {
			return 1000;
		};
		add_filter( 'bbp_admin_repair_tool_batch_size', $size );
		$dry_run = bbp_admin_repair_topic_meta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1,001 orphaned topic references would be removed', $dry_run[1] );
		$this->assertSame( 1001, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = %s", '_bbp_topic_id' ) ) );

		add_filter( 'query', $query_filter );

		try {
			$this->assertFalse( bbp_admin_repair_topic_meta()['complete'] );
			$this->assertSame( 1, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = %s", '_bbp_topic_id' ) ) );
			$this->assertTrue( bbp_admin_repair_topic_meta()['complete'] );
		} finally {
			remove_filter( 'query', $query_filter );
			remove_filter( 'bbp_admin_repair_tool_batch_size', $size );
		}

		$this->assertSame( 2, $batch_queries );
		$this->assertSame( 0, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->postmeta} WHERE meta_key = %s", '_bbp_topic_id' ) ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_topic_read_errors() {
		global $wpdb;

		$old_posts       = $wpdb->posts;
		$old_suppression = $wpdb->suppress_errors( true );
		$wpdb->posts     = 'bbp_missing_topic_meta_posts';

		try {
			$dry_run = bbp_admin_repair_topic_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			$wpdb->posts = $old_posts;
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_reply_read_errors() {
		global $wpdb;

		$this->factory->topic->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			$reply_select = "SELECT posts.ID, CASE";

			return ( false !== strpos( $query, $reply_select ) )
				? str_replace( "FROM {$wpdb->posts} AS posts", 'FROM bbp_missing_topic_meta_replies AS posts', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_topic_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_postmeta_read_errors() {
		global $wpdb;

		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			$stale_select = "SELECT MAX(post_id)";

			return ( false !== strpos( $query, $stale_select ) )
				? str_replace( "FROM {$wpdb->postmeta}", 'FROM bbp_missing_topic_meta', $query )
				: $query;
		};

		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_topic_meta_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'metadata-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_verification_errors_and_can_retry() {
		global $wpdb;

		$topic_id        = $this->factory->topic->create();
		$cache_queries   = 0;
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb, $topic_id, &$cache_queries ) {
			if ( false === strpos( $query, ' AS object_id, COUNT(*) AS row_count' ) ) {
				return $query;
			}

			++$cache_queries;

			if ( 1 === $cache_queries ) {
				$meta_cache                  = (array) wp_cache_get( $topic_id, 'post_meta' );
				$meta_cache['_bbp_topic_id'] = array( '999' );
				wp_cache_set( $topic_id, $meta_cache, 'post_meta' );

				return str_replace( "FROM {$wpdb->postmeta}", 'FROM bbp_missing_topic_meta', $query );
			}

			return $query;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( (string) $topic_id, $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $topic_id, '_bbp_topic_id' ) ) );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}

		$result = bbp_admin_repair_topic_meta();
		$this->assertSame( 0, $result[0] );
		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta_batch
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_stops_before_writes_on_batch_read_errors() {
		global $wpdb;

		$topic_id        = $this->factory->topic->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filters   = array(
			static function ( $query ) use ( $wpdb ) {
				return ( false !== strpos( $query, "SELECT ID FROM {$wpdb->posts} WHERE post_type IN" ) )
					? str_replace( "FROM {$wpdb->posts}", 'FROM bbp_missing_topic_meta_posts', $query )
					: $query;
			},
			static function ( $query ) use ( $wpdb ) {
				return ( false !== strpos( $query, 'SELECT posts.ID, CASE' ) )
					? str_replace( "FROM {$wpdb->posts} AS posts", 'FROM bbp_missing_topic_meta AS posts', $query )
					: $query;
			},
		);

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );

		try {
			foreach ( $query_filters as $query_filter ) {
				add_filter( 'query', $query_filter );

				$result = bbp_admin_repair_topic_meta();
				$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
				$this->assertSame( 'source-read', $result['error'] );
				$this->assertFalse( $result['success'] );
				$this->assertSame( '999', $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $topic_id, '_bbp_topic_id' ) ) );

				remove_filter( 'query', $query_filter );
			}

			$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
			add_filter( 'query', $query_filters[0] );

			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( (string) $topic_id, $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $topic_id, '_bbp_topic_id' ) ) );
		} finally {
			foreach ( $query_filters as $query_filter ) {
				remove_filter( 'query', $query_filter );
			}
			$wpdb->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_delete_errors() {
		global $wpdb;

		$topic_id        = $this->factory->topic->create();
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $wpdb ) {
			$sql_delete = "DELETE FROM `{$wpdb->postmeta}` WHERE `meta_id`";

			return ( 0 === strpos( $query, $sql_delete ) )
				? "DELETE FROM `bbp_missing_topic_meta` WHERE `meta_key` = '_bbp_topic_id'"
				: $query;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_topic_meta_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_topic_id', true ) );

			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_topic_insert_errors() {
		global $wpdb;

		$topic_id        = $this->factory->topic->create();
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $check, $object_id, $key ) use ( $topic_id ) {
			return ( $object_id === $topic_id ) && ( '_bbp_topic_id' === $key ) ? false : $check;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		update_post_meta( $reply_id, '_bbp_topic_id', 999 );
		add_filter( 'add_post_metadata', $query_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( '999', get_post_meta( $topic_id, '_bbp_topic_id', true ) );
			$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $query_filter, 10 );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		$this->assertSame( (string) $topic_id, get_post_meta( $reply_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_dry_run
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_reports_reply_insert_errors() {
		global $wpdb;

		$topic_id        = $this->factory->topic->create();
		$reply_id        = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$old_suppression = $wpdb->suppress_errors( true );
		$query_filter    = static function ( $check, $object_id, $key ) use ( $reply_id ) {
			return ( $object_id === $reply_id ) && ( '_bbp_topic_id' === $key ) ? false : $check;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		update_post_meta( $reply_id, '_bbp_topic_id', 999 );
		add_filter( 'add_post_metadata', $query_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
			$this->assertSame( '999', get_post_meta( $reply_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $query_filter, 10 );
			$wpdb->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
		$this->assertSame( (string) $topic_id, get_post_meta( $reply_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_preserves_replies_after_topic_count_changes() {
		$topic_id     = $this->factory->topic->create();
		$reply_id     = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$new_topic_id = 0;
		$query_filter = static function ( $check, $object_id, $key ) use ( &$new_topic_id, $topic_id ) {
			if ( empty( $new_topic_id ) && ( $object_id === $topic_id ) && ( '_bbp_topic_id' === $key ) ) {
				$new_topic_id = wp_insert_post(
					array(
						'post_title'  => 'Concurrent topic',
						'post_status' => bbp_get_public_status_id(),
						'post_type'   => bbp_get_topic_post_type(),
					)
				);
			}

			return $check;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		update_post_meta( $reply_id, '_bbp_topic_id', 999 );
		add_filter( 'add_post_metadata', $query_filter, 10, 3 );

		try {
			$result = bbp_admin_repair_topic_meta();
			$this->assertSame( 0, $result[0] );
			$this->assertGreaterThan( 0, $new_topic_id );
			$this->assertSame( bbp_get_topic_post_type(), get_post_type( $new_topic_id ) );
			$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
			$this->assertSame( (string) $topic_id, get_post_meta( $reply_id, '_bbp_topic_id', true ) );
		} finally {
			remove_filter( 'add_post_metadata', $query_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_meta
	 * @covers ::bbp_admin_repair_topic_meta_process
	 */
	public function test_bbp_admin_repair_topic_meta_clears_caches_populated_during_repair() {
		$topic_id     = $this->factory->topic->create();
		$reply_id     = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$query_filter = static function ( $check, $object_id, $key ) use ( $topic_id, $reply_id ) {
			if ( in_array( $object_id, array( $topic_id, $reply_id ), true ) && ( '_bbp_topic_id' === $key ) ) {
				get_post_meta( $object_id, '_bbp_topic_id', true );
			}
			return $check;
		};

		update_post_meta( $topic_id, '_bbp_topic_id', 999 );
		update_post_meta( $reply_id, '_bbp_topic_id', 999 );
		add_filter( 'add_post_metadata', $query_filter, 10, 3 );

		try {
			$this->assertSame( 0, bbp_admin_repair_topic_meta()[0] );
		} finally {
			remove_filter( 'add_post_metadata', $query_filter, 10 );
		}

		$this->assertSame( (string) $topic_id, get_post_meta( $topic_id, '_bbp_topic_id', true ) );
		$this->assertSame( (string) $topic_id, get_post_meta( $reply_id, '_bbp_topic_id', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order
	 * @covers ::bbp_admin_repair_reply_menu_order_dry_run
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order() {
		$topic_id = $this->factory->topic->create();
		$reply_ids = $this->factory->reply->create_many(
			2,
			array(
				'post_parent' => $topic_id,
				'menu_order'  => 7,
			)
		);
		update_post_meta( $reply_ids[0], '_bbp_reply_to', $reply_ids[0] );

		$dry_run = bbp_admin_repair_reply_menu_order_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference would be removed', $dry_run[1] );
		$this->assertStringContainsString( '2 reply positions would be recalculated', $dry_run[1] );
		$this->assertTrue( metadata_exists( 'post', $reply_ids[0], '_bbp_reply_to' ) );
		$this->assertSame( array( 7, 7 ), array_map( 'intval', wp_list_pluck( get_posts( array( 'post__in' => $reply_ids, 'post_type' => bbp_get_reply_post_type(), 'orderby' => 'post__in' ) ), 'menu_order' ) ) );

		$result = bbp_admin_repair_reply_menu_order();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference was removed', $result[1] );
		$this->assertStringContainsString( '2 reply positions were recalculated', $result[1] );
		$this->assertFalse( metadata_exists( 'post', $reply_ids[0], '_bbp_reply_to' ) );
		$this->assertEqualSets(
			array( 1, 2 ),
			array( (int) get_post_field( 'menu_order', $reply_ids[0] ), (int) get_post_field( 'menu_order', $reply_ids[1] ) )
		);
		$this->assertSame( 1, bbp_admin_repair_reply_menu_order_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order
	 * @ticket BBP2732
	 */
	public function test_bbp_admin_repair_reply_menu_order_preserves_public_date_order() {
		$topic_id = $this->factory->topic->create();
		$first_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 10:00:00' ) );
		$draft_id = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => 'draft', 'post_date' => '2025-01-01 11:00:00' ) );
		$last_id  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_date' => '2025-01-01 12:00:00' ) );
		$pending  = $this->factory->reply->create( array( 'post_parent' => $topic_id, 'post_status' => bbp_get_pending_status_id() ) );

		wp_update_post( array( 'ID' => $draft_id, 'post_status' => bbp_get_public_status_id() ) );
		bbp_update_reply_position( $last_id, 7 );

		$this->assertSame( 0, (int) get_post_field( 'menu_order', $pending ) );
		$this->assertSame( 3, bbp_get_reply_position_raw( $draft_id, $topic_id ) );
		$this->assertSame( 0, bbp_get_reply_position_raw( $pending, $topic_id ) );
		$this->assertSame( 0, bbp_admin_repair_reply_menu_order()[0] );
		$this->assertSame( 1, (int) get_post_field( 'menu_order', $first_id ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $last_id ) );
		$this->assertSame( 3, (int) get_post_field( 'menu_order', $draft_id ) );
		$this->assertSame( 0, (int) get_post_field( 'menu_order', $pending ) );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order
	 * @covers ::bbp_admin_repair_reply_menu_order_dry_run
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order_repairs_self_relationship_without_duplicate_positions() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'menu_order'  => 1,
			)
		);
		update_post_meta( $reply_id, '_bbp_reply_to', $reply_id );

		$dry_run = bbp_admin_repair_reply_menu_order_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference would be removed', $dry_run[1] );
		$this->assertStringContainsString( '0 reply positions would be recalculated', $dry_run[1] );
		$this->assertTrue( metadata_exists( 'post', $reply_id, '_bbp_reply_to' ) );

		$result = bbp_admin_repair_reply_menu_order();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference was removed', $result[1] );
		$this->assertStringContainsString( '0 reply positions were recalculated', $result[1] );
		$this->assertFalse( metadata_exists( 'post', $reply_id, '_bbp_reply_to' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order_dry_run
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order_dry_run_uses_current_relationship_metadata() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'menu_order'  => 1,
			)
		);

		$this->assertFalse( metadata_exists( 'post', $reply_id, '_bbp_reply_to' ) );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $reply_id,
					'meta_key'   => '_bbp_reply_to',
					'meta_value' => $reply_id,
				)
			)
		);

		$dry_run = bbp_admin_repair_reply_menu_order_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference would be removed', $dry_run[1] );
		$this->assertTrue( metadata_exists( 'post', $reply_id, '_bbp_reply_to' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order_dry_run
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order_dry_run_uses_current_menu_order() {
		$db        = bbp_db();
		$topic_id  = $this->factory->topic->create();
		$reply_ids = array(
			$this->factory->reply->create(
				array(
					'post_parent' => $topic_id,
					'menu_order'  => 1,
				)
			),
			$this->factory->reply->create(
				array(
					'post_parent' => $topic_id,
					'menu_order'  => 2,
				)
			),
		);

		$this->assertSame( 1, (int) get_post_field( 'menu_order', $reply_ids[0] ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $reply_ids[1] ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'menu_order' => 7 ), array( 'ID' => $reply_ids[0] ) ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'menu_order' => 7 ), array( 'ID' => $reply_ids[1] ) ) );

		$dry_run = bbp_admin_repair_reply_menu_order_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 reply positions would be recalculated', $dry_run[1] );
		$this->assertSame( 7, (int) get_post_field( 'menu_order', $reply_ids[0] ) );
		$this->assertSame( 7, (int) get_post_field( 'menu_order', $reply_ids[1] ) );
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order
	 * @covers ::bbp_admin_repair_reply_menu_order_dry_run
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order_counts_only_changed_positions() {
		$topic_id = $this->factory->topic->create();
		$reply_ids = $this->factory->reply->create_many(
			2,
			array(
				'post_parent' => $topic_id,
				'menu_order'  => 1,
			)
		);

		$dry_run = bbp_admin_repair_reply_menu_order_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 reply position would be recalculated', $dry_run[1] );

		$result = bbp_admin_repair_reply_menu_order();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 reply position was recalculated', $result[1] );
		$this->assertEqualSets(
			array( 1, 2 ),
			array( (int) get_post_field( 'menu_order', $reply_ids[0] ), (int) get_post_field( 'menu_order', $reply_ids[1] ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_reply_menu_order
	 * @covers ::bbp_admin_repair_reply_menu_order_process
	 */
	public function test_bbp_admin_repair_reply_menu_order_run_uses_current_database_values() {
		$db        = bbp_db();
		$topic_id  = $this->factory->topic->create();
		$reply_ids = array(
			$this->factory->reply->create(
				array(
					'post_parent' => $topic_id,
					'menu_order'  => 1,
				)
			),
			$this->factory->reply->create(
				array(
					'post_parent' => $topic_id,
					'menu_order'  => 2,
				)
			),
		);

		$this->assertSame( 1, (int) get_post_field( 'menu_order', $reply_ids[0] ) );
		$this->assertSame( 2, (int) get_post_field( 'menu_order', $reply_ids[1] ) );
		$this->assertFalse( metadata_exists( 'post', $reply_ids[0], '_bbp_reply_to' ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'menu_order' => 7 ), array( 'ID' => $reply_ids[0] ) ) );
		$this->assertSame( 1, $db->update( $db->posts, array( 'menu_order' => 7 ), array( 'ID' => $reply_ids[1] ) ) );
		$this->assertNotFalse(
			$db->insert(
				$db->postmeta,
				array(
					'post_id'    => $reply_ids[0],
					'meta_key'   => '_bbp_reply_to',
					'meta_value' => $reply_ids[0],
				)
			)
		);

		$result = bbp_admin_repair_reply_menu_order();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 self-referential reply-to reference was removed', $result[1] );
		$this->assertStringContainsString( '2 reply positions were recalculated', $result[1] );
		$this->assertFalse( metadata_exists( 'post', $reply_ids[0], '_bbp_reply_to' ) );
		$this->assertEqualSets(
			array( 1, 2 ),
			array( (int) get_post_field( 'menu_order', $reply_ids[0] ), (int) get_post_field( 'menu_order', $reply_ids[1] ) )
		);
	}

	/**
	 * @covers ::bbp_admin_repair_clean_post_meta_cache
	 */
	public function test_bbp_admin_repair_clean_post_meta_cache() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();

		update_post_meta( $topic_id, '_bbp_test_cache', 'stale' );
		$this->assertSame( 'stale', get_post_meta( $topic_id, '_bbp_test_cache', true ) );
		$this->assertSame(
			1,
			$db->update(
				$db->postmeta,
				array( 'meta_value' => 'fresh' ),
				array( 'post_id' => $topic_id, 'meta_key' => '_bbp_test_cache' )
			)
		);
		$this->assertSame( 'stale', get_post_meta( $topic_id, '_bbp_test_cache', true ) );

		bbp_admin_repair_clean_post_meta_cache( bbp_get_topic_post_type() );

		$this->assertSame( 'fresh', get_post_meta( $topic_id, '_bbp_test_cache', true ) );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count() {
		$db           = bbp_db();
		$taxonomy     = bbp_get_topic_tag_tax_id();
		$term         = wp_insert_term( 'Repair count', $taxonomy );
		$term_id      = $term['term_id'];
		$tt_id        = $term['term_taxonomy_id'];
		$topic_ids    = array(
			$this->factory->topic->create(),
			$this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) ),
			$this->factory->topic->create( array( 'post_status' => bbp_get_spam_status_id() ) ),
			$this->factory->topic->create( array( 'post_status' => bbp_get_pending_status_id() ) ),
		);

		foreach ( $topic_ids as $topic_id ) {
			wp_set_object_terms( $topic_id, array( $term_id ), $taxonomy );
		}

		$db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $tt_id ) );
		clean_term_cache( $term_id, $taxonomy );
		$this->assertSame( 99, get_term( $term_id, $taxonomy )->count );
		$cached_before = wp_cache_get( $term_id, 'terms' );
		$edit_before   = did_action( 'edit_term_taxonomy' );
		$edited_before = did_action( 'edited_term_taxonomy' );

		$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 1 topic-tag', $dry_run[1] );
		$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $tt_id ) ) );
		$this->assertEquals( $cached_before, wp_cache_get( $term_id, 'terms' ) );
		$this->assertSame( $edit_before, did_action( 'edit_term_taxonomy' ) );
		$this->assertSame( $edited_before, did_action( 'edited_term_taxonomy' ) );

		$result = bbp_admin_repair_topic_tag_count();

		$this->assertSame( 0, $result[0] );
		$this->assertSame( 2, get_term( $term_id, $taxonomy )->count );
		$this->assertSame( 1, bbp_admin_repair_topic_tag_count_dry_run()[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_counts_only_tags_that_need_repair() {
		$db       = bbp_db();
		$taxonomy = bbp_get_topic_tag_tax_id();
		$terms    = array(
			wp_insert_term( 'Correct count', $taxonomy ),
			wp_insert_term( 'Stale count', $taxonomy ),
			wp_insert_term( 'Empty stale count', $taxonomy ),
		);

		foreach ( array( 0, 1 ) as $index ) {
			$topic_id = $this->factory->topic->create();
			wp_set_object_terms( $topic_id, array( $terms[ $index ]['term_id'] ), $taxonomy );
		}

		foreach ( array( 1, 2 ) as $index ) {
			$this->assertSame( 1, $db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $terms[ $index ]['term_taxonomy_id'] ) ) );
		}

		$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( 'Topic counts would be repaired in 2 topic-tags', $dry_run[1] );
		$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $terms[1]['term_taxonomy_id'] ) ) );
		$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $terms[2]['term_taxonomy_id'] ) ) );

		$this->assertSame( 0, bbp_admin_repair_topic_tag_count()[0] );
		$this->assertSame( 1, get_term( $terms[0]['term_id'], $taxonomy )->count );
		$this->assertSame( 1, get_term( $terms[1]['term_id'], $taxonomy )->count );
		$this->assertSame( 0, get_term( $terms[2]['term_id'], $taxonomy )->count );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_run_clears_stale_cache_when_database_matches() {
		$taxonomy = bbp_get_topic_tag_tax_id();
		$term     = wp_insert_term( 'Stale cache', $taxonomy );
		$topic_id = $this->factory->topic->create();

		wp_set_object_terms( $topic_id, array( $term['term_id'] ), $taxonomy );
		$cached        = get_term( $term['term_id'], $taxonomy );
		$cached->count = 99;
		wp_cache_set( $term['term_id'], $cached, 'terms' );
		$this->assertSame( 99, get_term( $term['term_id'], $taxonomy )->count );

		$this->assertSame( 1, bbp_admin_repair_topic_tag_count_dry_run()[0] );
		$this->assertSame( 99, get_term( $term['term_id'], $taxonomy )->count );

		$this->assertSame( 1, bbp_admin_repair_topic_tag_count()[0] );
		$this->assertSame( 1, get_term( $term['term_id'], $taxonomy )->count );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_reports_missing_taxonomy() {
		$filter = static function () {
			return 'bbp_missing_topic_tag_taxonomy';
		};

		add_filter( 'bbp_get_topic_tag_tax_id', $filter );

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( 1, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_tag_count();
			$this->assertSame( 1, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			remove_filter( 'bbp_get_topic_tag_tax_id', $filter );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_reports_uncallable_callback() {
		$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
		$callback = $taxonomy->update_count_callback;

		$taxonomy->update_count_callback = 'bbp_missing_topic_tag_count_callback';

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_tag_count();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			$taxonomy->update_count_callback = $callback;
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_fails_closed_in_dry_run_for_custom_count_callback() {
		$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
		$callback = $taxonomy->update_count_callback;
		$term     = wp_insert_term( 'Custom callback', $taxonomy->name );
		$calls    = array();

		$taxonomy->update_count_callback = static function ( $term_taxonomy_ids, $taxonomy_object ) use ( &$calls ) {
			$calls[] = array( $term_taxonomy_ids, $taxonomy_object );
		};

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );
			$this->assertStringContainsString( 'Dry Run is unavailable for the configured topic-tag count callback', $dry_run[1] );
			$this->assertSame( array(), $calls );

			$this->assertSame( 0, bbp_admin_repair_topic_tag_count()[0] );
			$this->assertCount( 1, $calls );
			$this->assertSame( array( $term['term_taxonomy_id'] ), $calls[0][0] );
			$this->assertSame( $taxonomy, $calls[0][1] );
		} finally {
			$taxonomy->update_count_callback = $callback;
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_fails_closed_in_dry_run_for_generic_callback() {
		$db       = bbp_db();
		$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
		$callback = $taxonomy->update_count_callback;
		$term     = wp_insert_term( 'Generic callback', $taxonomy->name );
		$topic_id = $this->factory->topic->create();

		wp_set_object_terms( $topic_id, array( $term['term_id'] ), $taxonomy->name );
		$this->assertSame( 1, $db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $term['term_taxonomy_id'] ) ) );
		$taxonomy->update_count_callback = '';

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );
			$this->assertStringContainsString( 'Dry Run is unavailable for the configured topic-tag count callback', $dry_run[1] );
			$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $term['term_taxonomy_id'] ) ) );

			$this->assertSame( 0, bbp_admin_repair_topic_tag_count()[0] );
			$this->assertSame( 1, get_term( $term['term_id'], $taxonomy->name )->count );
		} finally {
			$taxonomy->update_count_callback = $callback;
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_fails_closed_without_object_types() {
		$db           = bbp_db();
		$taxonomy     = get_taxonomy( bbp_get_topic_tag_tax_id() );
		$object_types = $taxonomy->object_type;
		$term         = wp_insert_term( 'No object type', $taxonomy->name );

		$this->assertSame( 1, $db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $term['term_taxonomy_id'] ) ) );
		$taxonomy->object_type = array();

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( 2, $dry_run[0] );
			$this->assertFalse( $dry_run['success'] );
			$this->assertStringContainsString( 'topic-tag taxonomy has no object types to count', $dry_run[1] );

			$result = bbp_admin_repair_topic_tag_count();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $term['term_taxonomy_id'] ) ) );
		} finally {
			$taxonomy->object_type = $object_types;
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_reports_read_errors_without_writes() {
		$db              = bbp_db();
		$taxonomy        = bbp_get_topic_tag_tax_id();
		$term            = wp_insert_term( 'Read error', $taxonomy );
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( false !== strpos( $query, 'SELECT `termtaxonomy`.`term_taxonomy_id`' ) )
				? str_replace( "FROM `{$db->term_taxonomy}`", 'FROM `bbp_missing_topic_tag_count_taxonomy`', $query )
				: $query;
		};

		$this->assertSame( 1, $db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $term['term_taxonomy_id'] ) ) );
		add_filter( 'query', $query_filter );

		try {
			$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $dry_run[0] );
			$this->assertSame( 'source-read', $dry_run['error'] );
			$this->assertFalse( $dry_run['success'] );

			$result = bbp_admin_repair_topic_tag_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $term['term_taxonomy_id'] ) ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_reports_update_errors_and_can_retry() {
		$db              = bbp_db();
		$taxonomy        = bbp_get_topic_tag_tax_id();
		$term            = wp_insert_term( 'Update error', $taxonomy );
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			return ( 0 === strpos( $query, "UPDATE `{$db->term_taxonomy}` SET `count`" ) )
				? str_replace( "UPDATE `{$db->term_taxonomy}`", 'UPDATE `bbp_missing_topic_tag_count_taxonomy`', $query )
				: $query;
		};

		$this->assertSame( 1, $db->update( $db->term_taxonomy, array( 'count' => 99 ), array( 'term_taxonomy_id' => $term['term_taxonomy_id'] ) ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_repair_topic_tag_count();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'callback', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertSame( 99, (int) $db->get_var( $db->prepare( "SELECT count FROM {$db->term_taxonomy} WHERE term_taxonomy_id = %d", $term['term_taxonomy_id'] ) ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}

		$this->assertSame( 0, bbp_admin_repair_topic_tag_count()[0] );
		$this->assertSame( 0, get_term( $term['term_id'], $taxonomy )->count );
	}

	/**
	 * @covers ::bbp_admin_repair_topic_tag_count
	 * @covers ::bbp_admin_repair_topic_tag_count_dry_run
	 * @covers ::bbp_admin_repair_topic_tag_count_get_status
	 * @covers ::bbp_admin_repair_topic_tag_count_process
	 */
	public function test_bbp_admin_repair_topic_tag_count_reports_no_data() {
		$dry_run = bbp_admin_repair_topic_tag_count_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 topic-tag counts to repair', $dry_run[1] );

		$result = bbp_admin_repair_topic_tag_count();
		$this->assertSame( 1, $result[0] );
		$this->assertStringContainsString( '0 topic-tag counts to repair', $result[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements
	 * @covers ::bbp_admin_upgrade_user_engagements_dry_run
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements() {
		$db       = bbp_db();
		$users    = $this->factory->user->create_many( 3 );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_author' => $users[0], 'post_parent' => $forum_id ) );
		$topic_2  = $this->factory->topic->create( array( 'post_author' => $users[2], 'post_parent' => $forum_id ) );
		$this->factory->reply->create( array( 'post_author' => $users[1], 'post_parent' => $topic_id ) );
		$this->factory->reply->create( array( 'post_author' => $users[1], 'post_parent' => $topic_id ) );
		$this->factory->reply->create( array( 'post_author' => $users[2], 'post_parent' => $topic_id, 'post_status' => bbp_get_spam_status_id() ) );

		delete_post_meta( $topic_id, '_bbp_engagement' );
		delete_post_meta( $topic_2, '_bbp_engagement' );
		add_post_meta( $topic_id, '_bbp_engagement', 999999 );
		add_post_meta( $forum_id, '_bbp_engagement', 888888 );
		$stored = $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_engagement' ORDER BY meta_id", ARRAY_A );
		$this->assertSame(
			array(
				array( 'post_id' => (string) $topic_id, 'meta_value' => '999999' ),
				array( 'post_id' => (string) $forum_id, 'meta_value' => '888888' ),
			),
			$stored
		);

		$dry_run = bbp_admin_upgrade_user_engagements_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '2 stale or duplicate engagement rows would be cleaned up.', $dry_run[1] );
		$this->assertStringContainsString( '3 missing engagements would be added from topic and reply authors.', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_engagement' ORDER BY meta_id", ARRAY_A ) );

		$result = bbp_admin_upgrade_user_engagements();

		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '2 stale or duplicate engagement rows cleaned up.', $result[1] );
		$this->assertStringContainsString( '3 missing engagements added from topic and reply authors.', $result[1] );
		$this->assertEqualSets( array( $users[0], $users[1] ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		$this->assertSame( array( (string) $users[2] ), get_post_meta( $topic_2, '_bbp_engagement', false ) );
		$this->assertSame( array(), get_post_meta( $forum_id, '_bbp_engagement', false ) );

		$dry_run = bbp_admin_upgrade_user_engagements_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '0 stale or duplicate engagement rows would be cleaned up.', $dry_run[1] );
		$this->assertStringContainsString( '0 missing engagements would be added from topic and reply authors.', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements
	 * @covers ::bbp_admin_upgrade_user_engagements_dry_run
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements_reports_no_data() {
		$this->assertSame( 1, bbp_admin_upgrade_user_engagements_dry_run()[0] );
		$this->assertSame( 1, bbp_admin_upgrade_user_engagements()[0] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements
	 * @covers ::bbp_admin_upgrade_user_engagements_dry_run
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements_removes_stale_rows_with_no_expected_engagements() {
		$db       = bbp_db();
		$topic_id = $this->factory->topic->create();

		delete_post_meta( $topic_id, '_bbp_topic_id' );
		delete_post_meta( $topic_id, '_bbp_engagement' );
		add_post_meta( $topic_id, '_bbp_engagement', 999999 );

		$dry_run = bbp_admin_upgrade_user_engagements_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '1 stale or duplicate engagement row would be cleaned up.', $dry_run[1] );
		$this->assertStringContainsString( '0 missing engagements would be added from topic and reply authors.', $dry_run[1] );
		$this->assertSame( '999999', $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_engagement'", $topic_id ) ) );

		$result = bbp_admin_upgrade_user_engagements();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 stale or duplicate engagement row cleaned up.', $result[1] );
		$this->assertStringContainsString( '0 missing engagements added from topic and reply authors.', $result[1] );
		$this->assertNull( $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->postmeta} WHERE post_id = %d AND meta_key = '_bbp_engagement'", $topic_id ) ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements_dry_run
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements_dry_run_reports_read_errors() {
		$this->factory->topic->create();
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_postmeta    = $db->postmeta;
		$old_posts       = $db->posts;

		try {
			$db->postmeta = 'bbp_missing_engagement_postmeta';
			$result = bbp_admin_upgrade_user_engagements_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );

			$db->postmeta = $old_postmeta;
			$db->posts    = 'bbp_missing_engagement_posts';
			$result = bbp_admin_upgrade_user_engagements_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'source-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );

			$db->posts = $old_posts;
			$fail_metadata_read = static function ( $query ) use ( $db ) {
				return ( 0 === strpos( $query, "SELECT meta_id FROM {$db->postmeta} WHERE post_id" ) )
					? 'SELECT meta_id FROM bbp_missing_engagement_postmeta'
					: $query;
			};
			add_filter( 'query', $fail_metadata_read );
			try {
				$result = bbp_admin_upgrade_user_engagements_dry_run();
			} finally {
				remove_filter( 'query', $fail_metadata_read );
			}
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
		} finally {
			$db->postmeta = $old_postmeta;
			$db->posts    = $old_posts;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements_reports_delete_errors() {
		$user_id         = $this->factory->user->create();
		$topic_id        = $this->factory->topic->create( array( 'post_author' => $user_id ) );
		$delete_filter   = static function ( $delete, $meta_id ) {
			$meta = get_metadata_by_mid( 'post', $meta_id );
			return ( '_bbp_engagement' === $meta->meta_key ) ? false : $delete;
		};

		delete_post_meta( $topic_id, '_bbp_engagement' );
		add_post_meta( $topic_id, '_bbp_engagement', 999999 );
		add_filter( 'delete_post_metadata_by_mid', $delete_filter, 10, 2 );

		try {
			$result = bbp_admin_upgrade_user_engagements();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$this->assertSame( array( '999999', (string) $user_id ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		} finally {
			remove_filter( 'delete_post_metadata_by_mid', $delete_filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_engagements
	 * @covers ::bbp_admin_upgrade_user_engagements_process
	 */
	public function test_bbp_admin_upgrade_user_engagements_reports_insert_errors_and_preserves_existing_rows() {
		$db              = bbp_db();
		$user_id         = $this->factory->user->create();
		$topic_id        = $this->factory->topic->create( array( 'post_author' => $user_id ) );
		$old_suppression = $db->suppress_errors( true );
		$query_filter    = static function ( $query ) use ( $db ) {
			$sql_insert = "INSERT INTO `{$db->postmeta}`";

			return ( 0 === strpos( $query, $sql_insert ) )
				? 'INSERT INTO bbp_missing_engagement_postmeta (`post_id`) VALUES (1)'
				: $query;
		};

		delete_post_meta( $topic_id, '_bbp_engagement' );
		add_post_meta( $topic_id, '_bbp_engagement', 999999 );
		$this->assertSame( array( '999999' ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		add_filter( 'query', $query_filter );

		try {
			$result = bbp_admin_upgrade_user_engagements();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$this->assertSame( array( '999999' ), get_post_meta( $topic_id, '_bbp_engagement', false ) );
		} finally {
			remove_filter( 'query', $query_filter );
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta
	 *
	 * @dataProvider usermeta_removal_upgrade_provider
	 */
	public function test_bbp_admin_upgrade_removes_legacy_usermeta( $callback, $key ) {
		$user_id  = $this->factory->user->create();
		$meta_key = bbp_db()->prefix . $key;

		update_user_option( $user_id, $key, '1,2' );
		$this->assertSame( '1,2', get_user_meta( $user_id, $meta_key, true ) );
		$this->assertSame( 0, $callback()[0] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $meta_key ) );
		$this->assertSame( 1, $callback()[0] );
	}

	public static function usermeta_removal_upgrade_provider() {
		return array(
			'favorites'           => array( 'bbp_admin_upgrade_remove_favorites_from_usermeta', '_bbp_favorites' ),
			'topic subscriptions' => array( 'bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta', '_bbp_subscriptions' ),
			'forum subscriptions' => array( 'bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta', '_bbp_forum_subscriptions' ),
		);
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_favorites_from_usermeta_supports_dry_run() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$key      = $db->prefix . '_bbp_favorites';

		update_user_option( $user_ids[0], '_bbp_favorites', '1,2' );
		add_user_meta( $user_ids[0], $key, '2,3' );
		update_user_option( $user_ids[1], '_bbp_favorites', '3,4' );
		$stored = $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A );

		$dry_run = bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 favorite user-meta rows would be cleaned up', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A ) );

		$result = bbp_admin_upgrade_remove_favorites_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 favorite user-meta rows cleaned up', $result[1] );
		$this->assertSame( 0, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = %s", $key ) ) );

		$dry_run = bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 favorite user-meta rows would be cleaned up', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_favorites_from_usermeta_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;

		try {
			$db->usermeta = 'bbp_missing_favorites_delete_usermeta';
			$result       = bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );

			$result = bbp_admin_upgrade_remove_favorites_from_usermeta();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_favorites_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_favorites_from_usermeta_reports_write_errors() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$key     = $db->prefix . '_bbp_favorites';
		$filter  = static function ( $check, $meta_id ) use ( $key ) {
			$meta = get_metadata_by_mid( 'user', $meta_id );
			return ( $meta && $key === $meta->meta_key ) ? false : $check;
		};

		update_user_option( $user_id, '_bbp_favorites', '1,2' );
		add_filter( 'delete_user_metadata_by_mid', $filter, 10, 2 );

		try {
			$result = bbp_admin_upgrade_remove_favorites_from_usermeta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$this->assertTrue( metadata_exists( 'user', $user_id, $key ) );

			$dry_run = bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 favorite user-meta row would be cleaned up', $dry_run[1] );
		} finally {
			remove_filter( 'delete_user_metadata_by_mid', $filter, 10 );
		}

		$result = bbp_admin_upgrade_remove_favorites_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 favorite user-meta row cleaned up', $result[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $key ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_supports_dry_run() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$key      = $db->prefix . '_bbp_subscriptions';

		update_user_option( $user_ids[0], '_bbp_subscriptions', '1,2' );
		add_user_meta( $user_ids[0], $key, '2,3' );
		update_user_option( $user_ids[1], '_bbp_subscriptions', '3,4' );
		$stored = $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A );

		$dry_run = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 topic subscription user-meta rows would be cleaned up', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A ) );

		$result = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 topic subscription user-meta rows cleaned up', $result[1] );
		$this->assertSame( 0, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = %s", $key ) ) );

		$dry_run = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 topic subscription user-meta rows would be cleaned up', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;

		try {
			$db->usermeta = 'bbp_missing_topic_subscriptions_delete_usermeta';
			$result       = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );

			$result = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_reports_write_errors() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$key     = $db->prefix . '_bbp_subscriptions';
		$filter  = static function ( $check, $meta_id ) use ( $key ) {
			$meta = get_metadata_by_mid( 'user', $meta_id );
			return ( $meta && $key === $meta->meta_key ) ? false : $check;
		};

		update_user_option( $user_id, '_bbp_subscriptions', '1,2' );
		add_filter( 'delete_user_metadata_by_mid', $filter, 10, 2 );

		try {
			$result = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$this->assertTrue( metadata_exists( 'user', $user_id, $key ) );

			$dry_run = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 topic subscription user-meta row would be cleaned up', $dry_run[1] );
		} finally {
			remove_filter( 'delete_user_metadata_by_mid', $filter, 10 );
		}

		$result = bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 topic subscription user-meta row cleaned up', $result[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $key ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_supports_dry_run() {
		$db       = bbp_db();
		$user_ids = $this->factory->user->create_many( 2 );
		$key      = $db->prefix . '_bbp_forum_subscriptions';

		update_user_option( $user_ids[0], '_bbp_forum_subscriptions', '1,2' );
		add_user_meta( $user_ids[0], $key, '2,3' );
		update_user_option( $user_ids[1], '_bbp_forum_subscriptions', '3,4' );
		$stored = $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A );

		$dry_run = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 forum subscription user-meta rows would be cleaned up', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( $db->prepare( "SELECT umeta_id, user_id, meta_value FROM {$db->usermeta} WHERE meta_key = %s ORDER BY umeta_id", $key ), ARRAY_A ) );

		$result = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 forum subscription user-meta rows cleaned up', $result[1] );
		$this->assertSame( 0, (int) $db->get_var( $db->prepare( "SELECT COUNT(*) FROM {$db->usermeta} WHERE meta_key = %s", $key ) ) );

		$dry_run = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum subscription user-meta rows would be cleaned up', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;

		try {
			$db->usermeta = 'bbp_missing_forum_subscriptions_delete_usermeta';
			$result       = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );

			$result = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta();
			$this->assertSame( 2, $result[0] );
			$this->assertFalse( $result['success'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run
	 * @covers ::bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_process
	 */
	public function test_bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_reports_write_errors() {
		$db      = bbp_db();
		$user_id = $this->factory->user->create();
		$key     = $db->prefix . '_bbp_forum_subscriptions';
		$filter  = static function ( $check, $meta_id ) use ( $key ) {
			$meta = get_metadata_by_mid( 'user', $meta_id );
			return ( $meta && $key === $meta->meta_key ) ? false : $check;
		};

		update_user_option( $user_id, '_bbp_forum_subscriptions', '1,2' );
		add_filter( 'delete_user_metadata_by_mid', $filter, 10, 2 );

		try {
			$result = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$this->assertTrue( metadata_exists( 'user', $user_id, $key ) );

			$dry_run = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 forum subscription user-meta row would be cleaned up', $dry_run[1] );
		} finally {
			remove_filter( 'delete_user_metadata_by_mid', $filter, 10 );
		}

		$result = bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 forum subscription user-meta row cleaned up', $result[1] );
		$this->assertFalse( metadata_exists( 'user', $user_id, $key ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_favorites
	 * @covers ::bbp_admin_upgrade_user_favorites_dry_run
	 * @covers ::bbp_admin_upgrade_user_favorites_process
	 */
	public function test_bbp_admin_upgrade_user_favorites() {
		$db     = bbp_db();
		$users  = $this->factory->user->create_many( 2 );
		$topics = $this->factory->topic->create_many( 2 );
		$key    = $db->prefix . '_bbp_favorites';

		// Create 2.5.x user meta favorites
		update_user_option( $users[0], '_bbp_favorites', $topics[0] . ',' . $topics[0] . ',invalid' );
		add_user_meta( $users[0], $key, $topics[1] . ',' . $topics[0] );
		update_user_option( $users[1], '_bbp_favorites', $topics[0] . ',' . $topics[1] );
		add_post_meta( $topics[0], '_bbp_favorite', $users[1] );
		$stored = $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_favorite' ORDER BY meta_id", ARRAY_A );

		$dry_run = bbp_admin_upgrade_user_favorites_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 favorite relationships would be added to topic meta from user meta', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_favorite' ORDER BY meta_id", ARRAY_A ) );

		// Upgrade the user favorites.
		$result = bbp_admin_upgrade_user_favorites();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 favorite relationships added to topic meta', $result[1] );

		$this->assertEqualSets( $users, bbp_get_topic_favoriters( $topics[0] ) );
		$this->assertEqualSets( $users, get_post_meta( $topics[0], '_bbp_favorite', false ) );
		$this->assertEqualSets( $users, get_post_meta( $topics[1], '_bbp_favorite', false ) );

		$dry_run = bbp_admin_upgrade_user_favorites_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 favorite relationships to upgrade', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_favorites
	 * @covers ::bbp_admin_upgrade_user_favorites_dry_run
	 * @covers ::bbp_admin_upgrade_user_favorites_process
	 */
	public function test_bbp_admin_upgrade_user_favorites_reports_no_data() {
		$this->assertSame( 1, bbp_admin_upgrade_user_favorites_dry_run()[0] );
		$this->assertSame( 1, bbp_admin_upgrade_user_favorites()[0] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_favorites_dry_run
	 * @covers ::bbp_admin_upgrade_user_favorites_process
	 */
	public function test_bbp_admin_upgrade_user_favorites_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_postmeta    = $db->postmeta;
		$user_id         = $this->factory->user->create();
		$topic_id        = $this->factory->topic->create();

		update_user_option( $user_id, '_bbp_favorites', $topic_id );

		try {
			$db->usermeta = 'bbp_missing_favorites_usermeta';
			$result       = bbp_admin_upgrade_user_favorites_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_favorites();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->postmeta = 'bbp_missing_favorites_postmeta';
			$result       = bbp_admin_upgrade_user_favorites_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_favorites();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->postmeta = $old_postmeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_favorites
	 * @covers ::bbp_admin_upgrade_user_favorites_process
	 */
	public function test_bbp_admin_upgrade_user_favorites_reports_write_errors() {
		$db        = bbp_db();
		$user_id   = $this->factory->user->create();
		$topic_ids = $this->factory->topic->create_many( 3 );
		$filter    = static function ( $check, $object_id, $meta_key ) use ( $topic_ids ) {
			return ( ( $topic_ids[1] === $object_id ) && ( '_bbp_favorite' === $meta_key ) )
				? false
				: $check;
		};

		update_user_option( $user_id, '_bbp_favorites', implode( ',', $topic_ids ) );
		add_user_meta( $user_id, $db->prefix . '_bbp_favorites', $topic_ids[1] );
		add_filter( 'add_post_metadata', $filter, 10, 3 );

		try {
			$result = bbp_admin_upgrade_user_favorites();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( "Failed!\n2 favorite relationships added.\n1 favorite relationship could not be added.", $result[1] );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[0], '_bbp_favorite', false ) );
			$this->assertSame( array(), get_post_meta( $topic_ids[1], '_bbp_favorite', false ) );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[2], '_bbp_favorite', false ) );

			$dry_run = bbp_admin_upgrade_user_favorites_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 favorite relationship would be added to topic meta from user meta', $dry_run[1] );
		} finally {
			remove_filter( 'add_post_metadata', $filter, 10 );
		}

		$result = bbp_admin_upgrade_user_favorites();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 favorite relationship added to topic meta', $result[1] );
		$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[1], '_bbp_favorite', false ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_topic_subscriptions() {
		$db       = bbp_db();
		$users    = $this->factory->user->create_many( 2 );
		$forum_id = $this->factory->forum->create();
		$topics   = array(
			$this->factory->topic->create( array( 'post_parent' => $forum_id ) ),
			$this->factory->topic->create( array( 'post_parent' => $forum_id ) ),
		);
		$key      = $db->prefix . '_bbp_subscriptions';

		// Create 2.5.x user meta topic subscriptions.
		update_user_option( $users[0], '_bbp_subscriptions', $topics[0] . ',' . $topics[0] . ',invalid' );
		add_user_meta( $users[0], $key, $topics[1] . ',' . $topics[0] );
		update_user_option( $users[1], '_bbp_subscriptions', $topics[0] . ',' . $topics[1] );
		add_post_meta( $topics[0], '_bbp_subscription', $users[1] );
		$stored = $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_subscription' ORDER BY meta_id", ARRAY_A );

		$dry_run = bbp_admin_upgrade_user_topic_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 topic subscription relationships would be added to topic meta from user meta', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_subscription' ORDER BY meta_id", ARRAY_A ) );

		// Upgrade the user topic subscriptions.
		$result = bbp_admin_upgrade_user_topic_subscriptions();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 topic subscription relationships added to topic meta', $result[1] );

		$this->assertEqualSets( $users, bbp_get_topic_subscribers( $topics[0] ) );
		$this->assertEqualSets( $users, get_post_meta( $topics[0], '_bbp_subscription', false ) );
		$this->assertEqualSets( $users, get_post_meta( $topics[1], '_bbp_subscription', false ) );

		$dry_run = bbp_admin_upgrade_user_topic_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 topic subscription relationships to upgrade', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_topic_subscriptions_reports_no_data() {
		$this->assertSame( 1, bbp_admin_upgrade_user_topic_subscriptions_dry_run()[0] );
		$this->assertSame( 1, bbp_admin_upgrade_user_topic_subscriptions()[0] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_topic_subscriptions_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_postmeta    = $db->postmeta;
		$user_id         = $this->factory->user->create();
		$topic_id        = $this->factory->topic->create();

		update_user_option( $user_id, '_bbp_subscriptions', $topic_id );

		try {
			$db->usermeta = 'bbp_missing_topic_subscriptions_usermeta';
			$result       = bbp_admin_upgrade_user_topic_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_topic_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->postmeta = 'bbp_missing_topic_subscriptions_postmeta';
			$result       = bbp_admin_upgrade_user_topic_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_topic_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->postmeta = $old_postmeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_topic_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_topic_subscriptions_reports_write_errors() {
		$db        = bbp_db();
		$user_id   = $this->factory->user->create();
		$topic_ids = $this->factory->topic->create_many( 3 );
		$filter    = static function ( $check, $object_id, $meta_key ) use ( $topic_ids ) {
			return ( ( $topic_ids[1] === $object_id ) && ( '_bbp_subscription' === $meta_key ) )
				? false
				: $check;
		};

		update_user_option( $user_id, '_bbp_subscriptions', implode( ',', $topic_ids ) );
		add_user_meta( $user_id, $db->prefix . '_bbp_subscriptions', $topic_ids[1] );
		add_filter( 'add_post_metadata', $filter, 10, 3 );

		try {
			$result = bbp_admin_upgrade_user_topic_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( "Failed!\n2 topic subscription relationships added.\n1 topic subscription relationship could not be added.", $result[1] );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[0], '_bbp_subscription', false ) );
			$this->assertSame( array(), get_post_meta( $topic_ids[1], '_bbp_subscription', false ) );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[2], '_bbp_subscription', false ) );

			$dry_run = bbp_admin_upgrade_user_topic_subscriptions_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 topic subscription relationship would be added to topic meta from user meta', $dry_run[1] );
		} finally {
			remove_filter( 'add_post_metadata', $filter, 10 );
		}

		$result = bbp_admin_upgrade_user_topic_subscriptions();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 topic subscription relationship added to topic meta', $result[1] );
		$this->assertSame( array( (string) $user_id ), get_post_meta( $topic_ids[1], '_bbp_subscription', false ) );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_forum_subscriptions() {
		$db     = bbp_db();
		$users  = $this->factory->user->create_many( 2 );
		$forums = $this->factory->forum->create_many( 2 );
		$key    = $db->prefix . '_bbp_forum_subscriptions';

		// Create 2.5.x user meta forum subscriptions.
		update_user_option( $users[0], '_bbp_forum_subscriptions', $forums[0] . ',' . $forums[0] . ',invalid' );
		add_user_meta( $users[0], $key, $forums[1] . ',' . $forums[0] );
		update_user_option( $users[1], '_bbp_forum_subscriptions', $forums[0] . ',' . $forums[1] );
		add_post_meta( $forums[0], '_bbp_subscription', $users[1] );
		$stored = $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_subscription' ORDER BY meta_id", ARRAY_A );

		$dry_run = bbp_admin_upgrade_user_forum_subscriptions_dry_run();
		$this->assertSame( 0, $dry_run[0] );
		$this->assertStringContainsString( '3 forum subscription relationships would be added to forum meta from user meta', $dry_run[1] );
		$this->assertSame( $stored, $db->get_results( "SELECT post_id, meta_value FROM {$db->postmeta} WHERE meta_key = '_bbp_subscription' ORDER BY meta_id", ARRAY_A ) );

		// Upgrade the user forum subscriptions.
		$result = bbp_admin_upgrade_user_forum_subscriptions();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '3 forum subscription relationships added to forum meta', $result[1] );

		$this->assertEqualSets( $users, bbp_get_forum_subscribers( $forums[0] ) );
		$this->assertEqualSets( $users, get_post_meta( $forums[0], '_bbp_subscription', false ) );
		$this->assertEqualSets( $users, get_post_meta( $forums[1], '_bbp_subscription', false ) );

		$dry_run = bbp_admin_upgrade_user_forum_subscriptions_dry_run();
		$this->assertSame( 1, $dry_run[0] );
		$this->assertStringContainsString( '0 forum subscription relationships to upgrade', $dry_run[1] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_forum_subscriptions_reports_no_data() {
		$this->assertSame( 1, bbp_admin_upgrade_user_forum_subscriptions_dry_run()[0] );
		$this->assertSame( 1, bbp_admin_upgrade_user_forum_subscriptions()[0] );
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_forum_subscriptions_reports_read_errors() {
		$db              = bbp_db();
		$old_suppression = $db->suppress_errors( true );
		$old_usermeta    = $db->usermeta;
		$old_postmeta    = $db->postmeta;
		$user_id         = $this->factory->user->create();
		$forum_id        = $this->factory->forum->create();

		update_user_option( $user_id, '_bbp_forum_subscriptions', $forum_id );

		try {
			$db->usermeta = 'bbp_missing_forum_subscriptions_usermeta';
			$result       = bbp_admin_upgrade_user_forum_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_forum_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );

			$db->usermeta = $old_usermeta;
			$db->postmeta = 'bbp_missing_forum_subscriptions_postmeta';
			$result       = bbp_admin_upgrade_user_forum_subscriptions_dry_run();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( 'Failed!', $result[1] );
			$result = bbp_admin_upgrade_user_forum_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-read', $result['error'] );
		} finally {
			$db->usermeta = $old_usermeta;
			$db->postmeta = $old_postmeta;
			$db->suppress_errors( $old_suppression );
		}
	}

	/**
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_dry_run
	 * @covers ::bbp_admin_upgrade_user_forum_subscriptions_process
	 */
	public function test_bbp_admin_upgrade_user_forum_subscriptions_reports_write_errors() {
		$db        = bbp_db();
		$user_id   = $this->factory->user->create();
		$forum_ids = $this->factory->forum->create_many( 3 );
		$filter    = static function ( $check, $object_id, $meta_key ) use ( $forum_ids ) {
			return ( ( $forum_ids[1] === $object_id ) && ( '_bbp_subscription' === $meta_key ) )
				? false
				: $check;
		};

		update_user_option( $user_id, '_bbp_forum_subscriptions', implode( ',', $forum_ids ) );
		add_user_meta( $user_id, $db->prefix . '_bbp_forum_subscriptions', $forum_ids[1] );
		add_filter( 'add_post_metadata', $filter, 10, 3 );

		try {
			$result = bbp_admin_upgrade_user_forum_subscriptions();
			$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
			$this->assertSame( 'metadata-write', $result['error'] );
			$this->assertFalse( $result['success'] );
			$this->assertStringContainsString( "Failed!\n2 forum subscription relationships added.\n1 forum subscription relationship could not be added.", $result[1] );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $forum_ids[0], '_bbp_subscription', false ) );
			$this->assertSame( array(), get_post_meta( $forum_ids[1], '_bbp_subscription', false ) );
			$this->assertSame( array( (string) $user_id ), get_post_meta( $forum_ids[2], '_bbp_subscription', false ) );

			$dry_run = bbp_admin_upgrade_user_forum_subscriptions_dry_run();
			$this->assertSame( 0, $dry_run[0] );
			$this->assertStringContainsString( '1 forum subscription relationship would be added to forum meta from user meta', $dry_run[1] );
		} finally {
			remove_filter( 'add_post_metadata', $filter, 10 );
		}

		$result = bbp_admin_upgrade_user_forum_subscriptions();
		$this->assertSame( 0, $result[0] );
		$this->assertStringContainsString( '1 forum subscription relationship added to forum meta', $result[1] );
		$this->assertSame( array( (string) $user_id ), get_post_meta( $forum_ids[1], '_bbp_subscription', false ) );
	}

	/**
	 * @covers ::bbp_admin_reset_page
	 */
	public function test_bbp_admin_reset_page() {
		ob_start();
		bbp_admin_reset_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'name="bbpress-are-you-sure"', $output );
		$this->assertStringContainsString( 'name="_wpnonce"', $output );
		$this->assertStringContainsString( 'Reset bbPress', $output );
	}

	/**
	 * @covers ::bbp_admin_reset_handler
	 */
	public function test_bbp_admin_reset_handler() {
		$old_method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$old_post   = $_POST;

		try {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$_POST = array( 'bbpress-are-you-sure' => '1' );
			$this->assertNull( bbp_admin_reset_handler() );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST = array();
			$this->assertNull( bbp_admin_reset_handler() );
		} finally {
			$_POST = $old_post;
			if ( null === $old_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $old_method;
			}
		}
	}
}
