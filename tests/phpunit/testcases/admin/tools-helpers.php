<?php

/**
 * Tests for admin tool helper functions.
 *
 * @group admin
 * @group tools
 */
class BBP_Tests_Admin_Tools_Helpers extends BBP_UnitTestCase {

	private $old_get;
	private $old_request;
	private $old_tools;
	private $old_user;
	private $old_pending;
	private $old_request_method;
	private $old_notices;

	public function setUp(): void {
		parent::setUp();

		require_once BBP_PLUGIN_DIR . 'includes/admin/actions.php';
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/common.php';
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools.php';

		bbp_admin();

		$this->old_get     = $_GET;
		$this->old_request = $_REQUEST;
		$this->old_tools   = bbp_admin()->tools;
		$this->old_user    = get_current_user_id();
		$this->old_pending = get_option( '_bbp_db_pending_upgrades', null );
		$this->old_notices = bbp_admin()->notices;
		$this->old_request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? $_SERVER['REQUEST_METHOD']
			: null;

		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		$this->set_current_user( $user_id );
	}

	public function tearDown(): void {
		$_GET              = $this->old_get;
		$_REQUEST          = $this->old_request;
		bbp_admin()->tools = $this->old_tools;
		bbp_admin()->notices = $this->old_notices;
		$this->set_current_user( $this->old_user );

		if ( is_null( $this->old_request_method ) ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->old_request_method;
		}

		if ( null === $this->old_pending ) {
			delete_option( '_bbp_db_pending_upgrades' );
		} else {
			update_option( '_bbp_db_pending_upgrades', $this->old_pending );
		}

		parent::tearDown();
	}

	/**
	 * Continue a browser-managed tool action through its AJAX handler.
	 */
	private function ajax( $type, $tool, $action = 'run' ) {
		$state       = bbp_admin_repair_tool_get_run_state( $type, $action );
		$old_post    = $_POST;
		$old_request = $_REQUEST;
		$old_method  = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$body        = '';
		$level       = ob_get_level();
		$handler     = static function() {
			return static function( $message ) {
				throw new WPDieException( (string) $message );
			};
		};

		$this->assertIsArray( $state );
		$_POST = array(
			'action'     => 'bbp_tools_process',
			'nonce'      => wp_create_nonce( 'bbpress-tools-process' ),
			'type'       => $type,
			'toolAction' => $action,
			'tool'       => $tool,
			'run'        => $state['id'],
		);
		$_REQUEST                  = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		add_filter( 'wp_die_ajax_handler', $handler );
		add_filter( 'wp_doing_ajax', '__return_true' );
		ob_start();

		try {
			bbp_admin_repair_ajax_handler();
			$this->fail( 'Expected the AJAX response to terminate.' );
		} catch ( WPDieException $error ) {
			$body = ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( 'wp_die_ajax_handler', $handler );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			$_POST    = $old_post;
			$_REQUEST = $old_request;

			if ( null === $old_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $old_method;
			}
		}

		return json_decode( $body, true );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_batch_add
	 */
	public function test_batch_add_rejects_invalid_counts() {
		$batch = bbp_admin_repair_tool_batch_status( array( 'repaired' => 2 ) );
		bbp_admin_repair_tool_batch_add( $batch, 'repaired', 3 );

		$this->assertSame( 5, $batch['repaired'] );
		$this->assertSame( 0, $batch['code'] );

		bbp_admin_repair_tool_batch_add( $batch, 'repaired', 'invalid' );
		$this->assertSame( 5, $batch['repaired'] );
		$this->assertSame( 'progress', $batch['error'] );

		$batch = bbp_admin_repair_tool_batch_status( array( 'repaired' => 'invalid' ) );
		bbp_admin_repair_tool_batch_add( $batch, 'repaired' );
		$this->assertSame( 'invalid', $batch['repaired'] );
		$this->assertSame( 'progress', $batch['error'] );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_batch_add
	 * @covers ::bbp_admin_repair_tool_batch_save
	 */
	public function test_failed_batch_add_keeps_the_saved_checkpoint() {
		$tool_id = 'bbp-test-batch-counter';
		$option  = bbp_admin_repair_tool_batch_option_name( $tool_id );
		$state   = array( 'cursor' => 1, 'upper_id' => 2 );
		$batch   = bbp_admin_repair_tool_batch_status( array( 'repaired' => 0 ) );
		update_option( $option, $state, false );

		try {
			bbp_admin_repair_tool_batch_add( $batch, 'repaired', 'invalid' );
			$this->assertTrue( bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, true ) );
			$this->assertSame( $state, get_option( $option ) );
			$this->assertFalse( $batch['complete'] );
		} finally {
			delete_option( $option );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_tool_run_url
	 * @covers ::bbp_get_admin_repair_tool_page
	 * @covers ::bbp_get_admin_repair_tool_page_id
	 * @covers ::bbp_get_admin_repair_tool_page_url
	 * @covers ::bbp_get_admin_repair_tool_run_url
	 */
	public function test_repair_tool_page_and_run_url_helpers() {
		$_GET['page'] = 'bbp-repair';

		$this->assertSame( 'bbp-repair', bbp_get_admin_repair_tool_page() );
		$this->assertSame( 'repair', bbp_get_admin_repair_tool_page_id() );
		$this->assertSame( admin_url( 'tools.php?page=bbp-repair' ), bbp_get_admin_repair_tool_page_url() );
		$this->assertSame( admin_url( 'tools.php?page=bbp-upgrade' ), bbp_get_admin_repair_tool_page_url( array( 'page' => 'bbp-upgrade' ) ) );

		$component  = array( 'id' => 'test-repair', 'type' => 'repair' );
		$repair_url = bbp_get_admin_repair_tool_run_url( $component );
		$query      = array();
		parse_str( html_entity_decode( wp_parse_url( $repair_url, PHP_URL_QUERY ) ), $query );

		$this->assertSame( 'bbp-repair', $query['page'] );
		$this->assertSame( 'run', $query['action'] );
		$this->assertSame( array( 'test-repair' ), $query['checked'] );
		$this->assertArrayHasKey( '_wpnonce', $query );

		$url   = bbp_get_admin_repair_tool_run_url( array( 'id' => 'test-upgrade', 'type' => 'upgrade' ) );
		$query = array();
		parse_str( html_entity_decode( wp_parse_url( $url, PHP_URL_QUERY ) ), $query );

		$this->assertSame( 'bbp-upgrade', $query['page'] );
		$this->assertSame( array( 'test-upgrade' ), $query['checked'] );

		$url   = bbp_get_admin_repair_tool_action_url( $component, 'dry-run' );
		$query = array();
		parse_str( html_entity_decode( wp_parse_url( $url, PHP_URL_QUERY ) ), $query );

		$this->assertSame( 'dry-run', $query['action'] );

		ob_start();
		bbp_admin_repair_tool_run_url( $component );
		$this->assertSame( esc_url( $repair_url ), ob_get_clean() );

		$filter = static function ( $filtered_url ) {
			return add_query_arg( 'legacy-filter', 'applied', $filtered_url );
		};
		add_filter( 'bbp_get_admin_repair_tool_run_url', $filter );

		try {
			$filtered_url = bbp_get_admin_repair_tool_run_url( $component );
			$this->assertStringContainsString( 'legacy-filter=applied', $filtered_url );
			$this->assertSame( $filtered_url, bbp_get_admin_repair_tool_action_url( $component, 'run' ) );

			ob_start();
			bbp_admin_repair_tool_run_url( $component );
			$this->assertSame( esc_url( $filtered_url ), ob_get_clean() );
		} finally {
			remove_filter( 'bbp_get_admin_repair_tool_run_url', $filter );
		}

		$_GET['page'] = 'tools';
		$this->assertSame( '', bbp_get_admin_repair_tool_page_id() );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_filter_limit
	 */
	public function test_legacy_filter_limit_has_a_practical_default_and_hard_bound() {
		$this->assertSame( 10000, bbp_admin_repair_tool_filter_limit( 'test_filter', 1, 'test-tool' ) );

		$raised = static function () {
			return 50000;
		};
		add_filter( 'bbp_admin_repair_tool_filter_limit', $raised );
		try {
			$this->assertSame( 50000, bbp_admin_repair_tool_filter_limit( 'test_filter', 1, 'test-tool' ) );
		} finally {
			remove_filter( 'bbp_admin_repair_tool_filter_limit', $raised );
		}

		$unbounded = static function () {
			return 200000;
		};
		add_filter( 'bbp_admin_repair_tool_filter_limit', $unbounded );
		try {
			$this->assertSame( 100000, bbp_admin_repair_tool_filter_limit( 'test_filter', 1, 'test-tool' ) );
		} finally {
			remove_filter( 'bbp_admin_repair_tool_filter_limit', $unbounded );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_tool_batch_result
	 */
	public function test_legacy_filter_limit_failure_explains_the_required_configuration_change() {
		$result = bbp_admin_repair_tool_batch_result(
			array(
				'code'     => BBP_Admin_Batch_Worker::RESULT_FAILED,
				'error'    => 'source-limit',
				'complete' => false,
			),
			'%s'
		);

		$this->assertFalse( $result['success'] );
		$this->assertSame( 'source-limit', $result['error'] );
		$this->assertStringContainsString( 'bbp_admin_repair_tool_filter_limit', $result[1] );
		$this->assertStringNotContainsString( 'Run the tool again to retry.', $result[1] );
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_admin_repair_tool_batch_result
	 * @covers ::bbp_admin_repair_tool_batch_fail
	 */
	public function test_malformed_batch_status_reports_a_progress_failure() {
		$batch = array(
			'code'     => array( 'invalid' ),
			'error'    => array( 'invalid' ),
			'complete' => array( 'invalid' ),
			'batches'  => array( 'invalid' ),
		);
		$result = bbp_admin_repair_tool_batch_result( $batch, '%s' );

		$this->assertSame( BBP_Admin_Batch_Worker::RESULT_FAILED, $result[0] );
		$this->assertFalse( $result['complete'] );
		$this->assertSame( 'progress', $result['error'] );
		$no_changes = bbp_admin_repair_tool_present_batch(
			array( 'code' => 0, 'complete' => array( 'invalid' ), 'batches' => 1 ),
			'%s',
			'',
			false,
			true,
			'No changes.'
		);
		$this->assertFalse( $no_changes['complete'] );
		$this->assertNotSame( 'No changes.', $no_changes[1] );

		$this->assertFalse( bbp_admin_repair_tool_batch_fail( $batch, 'progress' ) );
		$this->assertSame( 'progress', $batch['error'] );
	}

	/**
	 * @covers ::bbp_get_admin_repair_tools
	 * @covers ::bbp_register_default_repair_tools
	 * @covers ::bbp_register_repair_tool
	 */
	public function test_repair_tool_registration_and_type_filtering() {
		bbp_admin()->tools = array();

		bbp_register_repair_tool( array( 'id' => 'incomplete' ) );
		$this->assertSame( array(), bbp_get_admin_repair_tools() );

		bbp_register_repair_tool(
			array(
				'id'          => 'custom-repair',
				'type'        => 'repair',
				'title'       => 'Custom repair',
				'description' => 'Description',
				'callback'    => '__return_true',
				'priority'    => 10,
				'overhead'    => 'medium',
				'version'     => '2.7',
				'components'  => array( 'forum' ),
			)
		);

		$tools = bbp_get_admin_repair_tools();
		$this->assertSame( array( 'custom-repair' ), array_keys( $tools ) );
		$this->assertSame( 'medium', $tools['custom-repair']['overhead'] );
		$this->assertTrue( $tools['custom-repair']['flush_cache'] );
		$this->assertSame( array( 'run' => '__return_true' ), $tools['custom-repair']['callbacks'] );
		$this->assertSame( array( 'custom-repair' ), array_keys( bbp_get_admin_repair_tools( 'repair' ) ) );
		$this->assertSame( array(), bbp_get_admin_repair_tools( 'upgrade' ) );

		bbp_register_repair_tool(
			array(
				'id'          => 'custom-dry-run',
				'type'        => 'repair',
				'title'       => 'Custom dry run',
				'priority'    => 11,
				'flush_cache' => false,
				'callback'    => '__return_false',
				'callbacks'   => array(
					'run'     => '__return_true',
					'dry-run' => '__return_empty_array',
				),
			)
		);

		$this->assertSame( '__return_true', bbp_admin()->tools['custom-dry-run']['callback'] );
		$this->assertFalse( bbp_admin()->tools['custom-dry-run']['flush_cache'] );
		$this->assertSame(
			array(
				'run'     => '__return_true',
				'dry-run' => '__return_empty_array',
			),
			bbp_admin()->tools['custom-dry-run']['callbacks']
		);

		bbp_register_default_repair_tools();
		$this->assertArrayHasKey( 'bbp-sync-topic-meta', bbp_admin()->tools );
		$this->assertArrayHasKey( 'bbp-user-favorites-move', bbp_admin()->tools );
		$this->assertSame( 'repair', bbp_admin()->tools['bbp-sync-topic-meta']['type'] );
		$this->assertSame( 'upgrade', bbp_admin()->tools['bbp-user-favorites-move']['type'] );
		$this->assertSame( 'Recalculate topic references', bbp_admin()->tools['bbp-sync-topic-meta']['title'] );
		$this->assertSame( array( 'topic', 'reply' ), bbp_admin()->tools['bbp-sync-topic-meta']['components'] );
		$this->assertSame( 'bbp_admin_repair_topic_meta', bbp_admin()->tools['bbp-sync-topic-meta']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_topic_meta_dry_run', bbp_admin()->tools['bbp-sync-topic-meta']['callbacks']['dry-run'] );
		$this->assertSame( 'Recalculate parent forum references', bbp_admin()->tools['bbp-sync-forum-meta']['title'] );
		$this->assertSame( array( 'forum', 'topic', 'reply' ), bbp_admin()->tools['bbp-sync-forum-meta']['components'] );
		$this->assertSame( 'bbp_admin_repair_forum_meta', bbp_admin()->tools['bbp-sync-forum-meta']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_meta_dry_run', bbp_admin()->tools['bbp-sync-forum-meta']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_forum_visibility', bbp_admin()->tools['bbp-sync-forum-visibility']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_visibility_dry_run', bbp_admin()->tools['bbp-sync-forum-visibility']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_freshness', bbp_admin()->tools['bbp-sync-all-topics-forums']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_freshness_dry_run', bbp_admin()->tools['bbp-sync-all-topics-forums']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_forum_topic_count', bbp_admin()->tools['bbp-forum-topics']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_topic_count_dry_run', bbp_admin()->tools['bbp-forum-topics']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_forum_subforum_count', bbp_admin()->tools['bbp-forum-subforums']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_subforum_count_dry_run', bbp_admin()->tools['bbp-forum-subforums']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_topic_tag_count', bbp_admin()->tools['bbp-topic-tags']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_topic_tag_count_dry_run', bbp_admin()->tools['bbp-topic-tags']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_forum_reply_count', bbp_admin()->tools['bbp-forum-replies']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_reply_count_dry_run', bbp_admin()->tools['bbp-forum-replies']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_forum_hidden_reply_count', bbp_admin()->tools['bbp-forum-hidden-replies']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_forum_hidden_reply_count_dry_run', bbp_admin()->tools['bbp-forum-hidden-replies']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_sticky', bbp_admin()->tools['bbp-sync-all-topics-sticky']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_sticky_dry_run', bbp_admin()->tools['bbp-sync-all-topics-sticky']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_reply_menu_order', bbp_admin()->tools['bbp-sync-all-reply-positions']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_reply_menu_order_dry_run', bbp_admin()->tools['bbp-sync-all-reply-positions']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_topic_voice_count', bbp_admin()->tools['bbp-topic-engagements']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_topic_voice_count_dry_run', bbp_admin()->tools['bbp-topic-engagements']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_topic_reply_count', bbp_admin()->tools['bbp-topic-replies']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_topic_reply_count_dry_run', bbp_admin()->tools['bbp-topic-replies']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_topic_hidden_reply_count', bbp_admin()->tools['bbp-topic-hidden-replies']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_topic_hidden_reply_count_dry_run', bbp_admin()->tools['bbp-topic-hidden-replies']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_topic_count', bbp_admin()->tools['bbp-user-topics']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_topic_count_dry_run', bbp_admin()->tools['bbp-user-topics']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_reply_count', bbp_admin()->tools['bbp-user-replies']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_reply_count_dry_run', bbp_admin()->tools['bbp-user-replies']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_favorites', bbp_admin()->tools['bbp-user-favorites']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_favorites_dry_run', bbp_admin()->tools['bbp-user-favorites']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_topic_subscriptions', bbp_admin()->tools['bbp-user-topic-subscriptions']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_topic_subscriptions_dry_run', bbp_admin()->tools['bbp-user-topic-subscriptions']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_forum_subscriptions', bbp_admin()->tools['bbp-user-forum-subscriptions']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_forum_subscriptions_dry_run', bbp_admin()->tools['bbp-user-forum-subscriptions']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_user_roles', bbp_admin()->tools['bbp-user-role-map']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_user_roles_dry_run', bbp_admin()->tools['bbp-user-role-map']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_engagements', bbp_admin()->tools['bbp-user-topic-engagements-move']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_engagements_dry_run', bbp_admin()->tools['bbp-user-topic-engagements-move']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_favorites', bbp_admin()->tools['bbp-user-favorites-move']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_favorites_dry_run', bbp_admin()->tools['bbp-user-favorites-move']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_topic_subscriptions', bbp_admin()->tools['bbp-user-topic-subscriptions-move']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_topic_subscriptions_dry_run', bbp_admin()->tools['bbp-user-topic-subscriptions-move']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_forum_subscriptions', bbp_admin()->tools['bbp-user-forum-subscriptions-move']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_user_forum_subscriptions_dry_run', bbp_admin()->tools['bbp-user-forum-subscriptions-move']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_favorites_from_usermeta', bbp_admin()->tools['bbp-user-favorites-delete']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run', bbp_admin()->tools['bbp-user-favorites-delete']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta', bbp_admin()->tools['bbp-user-topic-subscriptions-delete']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run', bbp_admin()->tools['bbp-user-topic-subscriptions-delete']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta', bbp_admin()->tools['bbp-user-forum-subscriptions-delete']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run', bbp_admin()->tools['bbp-user-forum-subscriptions-delete']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_upgrade_group_forum_relationships', bbp_admin()->tools['bbp-group-forums']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_upgrade_group_forum_relationships_dry_run', bbp_admin()->tools['bbp-group-forums']['callbacks']['dry-run'] );
		$this->assertSame( 'bbp_admin_repair_closed_topics', bbp_admin()->tools['bbp-sync-closed-topics']['callbacks']['run'] );
		$this->assertSame( 'bbp_admin_repair_closed_topics_dry_run', bbp_admin()->tools['bbp-sync-closed-topics']['callbacks']['dry-run'] );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_action_label
	 * @covers ::bbp_get_admin_repair_tool_actions
	 * @covers ::bbp_get_admin_repair_tool_callback
	 * @covers ::bbp_get_admin_repair_tool_callbacks
	 */
	public function test_repair_tool_action_helpers() {
		$legacy = $this->tool();
		$dry_run = $this->tool(
			array(
				'callbacks' => array(
					'run'     => '__return_true',
					'dry-run' => '__return_empty_array',
				),
			)
		);

		$this->assertSame( array( 'run' => '__return_true' ), bbp_get_admin_repair_tool_callbacks( $legacy ) );
		$this->assertSame( '__return_empty_array', bbp_get_admin_repair_tool_callback( $dry_run, 'dry-run' ) );
		$this->assertFalse( bbp_get_admin_repair_tool_callback( $legacy, 'dry-run' ) );
		$this->assertSame( array( 'run', 'dry-run' ), bbp_get_admin_repair_tool_actions( array( $legacy, $dry_run ) ) );
		$this->assertSame( 'Run', bbp_admin_repair_tool_action_label( 'run' ) );
		$this->assertSame( 'Dry Run', bbp_admin_repair_tool_action_label( 'dry-run' ) );
		$this->assertSame( 'Custom Action', bbp_admin_repair_tool_action_label( 'custom-action' ) );

		$legacy_override                         = $dry_run;
		$legacy_override['_registered_callback'] = '__return_true';
		$legacy_override['callback']             = '__return_false';
		$this->assertSame( array( 'run' => '__return_false' ), bbp_get_admin_repair_tool_callbacks( $legacy_override ) );
		$this->assertFalse( bbp_get_admin_repair_tool_callback( $legacy_override, 'dry-run' ) );

		$callbacks_override                                = $dry_run;
		$callbacks_override['_registered_callback']        = '__return_true';
		$callbacks_override['callbacks']['run']             = '__return_false';
		$this->assertSame( '__return_false', bbp_get_admin_repair_tool_callback( $callbacks_override, 'run' ) );
		$this->assertSame( '__return_empty_array', bbp_get_admin_repair_tool_callback( $callbacks_override, 'dry-run' ) );
		$missing_callback = $this->tool( array( 'callback' => 'bbp_missing_callback' ) );
		$this->assertFalse( bbp_get_admin_repair_tool_callback( $missing_callback ) );
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_admin_repair_tool_row_actions
	 */
	public function test_malformed_tool_registration_has_no_row_actions() {
		$tool = $this->tool( array( 'id' => array( 'invalid' ) ) );

		ob_start();
		bbp_admin_repair_tool_row_actions( $tool );
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_admin_repair_tool_row_actions
	 */
	public function test_custom_tool_types_keep_their_row_actions() {
		$tool = $this->tool( array( 'id' => 'custom-tool', 'type' => 'custom' ) );

		ob_start();
		bbp_admin_repair_tool_row_actions( $tool );
		$this->assertStringContainsString( 'id="custom-tool"', ob_get_clean() );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_invoke_callback
	 */
	public function test_repair_tool_callback_arguments_follow_the_action_contract() {
		$run_arguments = null;
		$run = static function () use ( &$run_arguments ) {
			$run_arguments = func_get_args();
			return 'run';
		};
		$dry_run_arguments = null;
		$dry_run = static function ( $arguments ) use ( &$dry_run_arguments ) {
			$dry_run_arguments = $arguments;
			return 'dry-run';
		};
		$tool = array( 'id' => 'bbp-test-callback-arguments' );

		$this->assertSame( 'run', bbp_admin_repair_tool_invoke_callback( $run, 'run', $tool ) );
		$this->assertSame( array(), $run_arguments );
		$this->assertSame( 'dry-run', bbp_admin_repair_tool_invoke_callback( $dry_run, 'dry-run', $tool ) );
		$this->assertSame(
			array(
				'action' => 'dry-run',
				'tool'   => $tool,
			),
			$dry_run_arguments
		);
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_routes_dry_run_without_running_or_clearing_pending_upgrade() {
		$run_called = false;
		$context    = array();
		$run        = function () use ( &$run_called ) {
			$run_called = true;
			return array( 0, 'Run complete.' );
		};
		$dry_run    = function ( $received ) use ( &$context ) {
			$context = $received;
			return array( 0, "1 row would be updated.\n2 rows would be created." );
		};

		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => $run,
					'dry-run' => $dry_run,
				),
			)
		);

		update_option( '_bbp_db_pending_upgrades', array( 'custom-dry-run' ) );
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'custom-dry-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$this->assertFalse( $run_called );
		$this->assertSame( array(), $context );
		$this->assertStringContainsString( 'bbp-tools-runner', end( bbp_admin()->notices ) );
		$response = $this->ajax( 'repair', 'custom-dry-run', 'dry-run' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'dry-run', $context['action'] );
		$this->assertSame( 'custom-dry-run', $context['tool']['id'] );
		$this->assertSame( array( 'custom-dry-run' ), bbp_get_pending_upgrades() );
		$message = $response['data']['message'];
		$this->assertStringContainsString( 'Dry run complete! No changes were made.', $message );
		$this->assertStringNotContainsString( 'normal Run', $message );
		$this->assertStringContainsString( '1 row would be updated.', $message );
		$this->assertStringContainsString( '2 rows would be created.', $message );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_cannot_run_an_upgrade_tool_from_the_repair_page() {
		$called = false;
		$user   = $this->factory->user->create();
		get_user_by( 'id', $user )->add_cap( 'run_repair_tools' );
		$this->set_current_user( $user );

		$map = static function ( $caps, $cap ) {
			if ( 'bbp_tools_repair_page' === $cap ) {
				return array( 'run_repair_tools' );
			}
			if ( 'bbp_tools_upgrade_page' === $cap ) {
				return array( 'run_upgrade_tools' );
			}
			return $caps;
		};
		add_filter( 'map_meta_cap', $map, 99, 2 );
		try {
			bbp_admin()->tools = array();
			bbp_register_repair_tool(
				array(
					'id'        => 'custom-upgrade-action',
					'type'      => 'upgrade',
					'title'     => 'Custom upgrade action',
					'priority'  => 10,
					'callbacks' => array(
						'custom-action' => static function () use ( &$called ) {
							$called = true;
							return array( 0, 'Complete.' );
						},
					),
				)
			);

			$_GET = array(
				'page'     => 'bbp-repair',
				'action'   => 'custom-action',
				'checked'  => array( 'custom-upgrade-action' ),
				'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
			);
			$_REQUEST                  = $_GET;
			$_SERVER['REQUEST_METHOD'] = 'GET';

			bbp_admin_repair_handler();
			$this->assertFalse( $called );
		} finally {
			remove_filter( 'map_meta_cap', $map, 99 );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_reports_a_successful_dry_run_with_nothing_to_change() {
		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => '__return_empty_array',
					'dry-run' => function () {
						return array( 1, 'No rows need repair.' );
					},
				),
			)
		);

		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'custom-dry-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$response = $this->ajax( 'repair', 'custom-dry-run', 'dry-run' );
		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( 'Dry run complete! No changes were made.', $response['data']['message'] );
		$this->assertStringContainsString( 'No rows need repair.', $response['data']['message'] );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_reports_a_dry_run_that_predicts_failure() {
		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => '__return_empty_array',
					'dry-run' => function () {
						return array( 2, 'Rows could not be read.', 'success' => false );
					},
				),
			)
		);

		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'custom-dry-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$response = $this->ajax( 'repair', 'custom-dry-run', 'dry-run' );
		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'Dry run failed! No changes were made.', $response['data']['message'] );
		$this->assertStringNotContainsString( 'normal Run', $response['data']['message'] );
		$this->assertStringContainsString( 'Rows could not be read.', $response['data']['message'] );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_preserves_pending_upgrade_for_failed_run() {
		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-run',
				'type'      => 'upgrade',
				'title'     => 'Custom run',
				'priority'  => 10,
				'callbacks' => array(
					'run' => function () {
						return array( 2, 'Run failed.', 'success' => false );
					},
				),
			)
		);

		update_option( '_bbp_db_pending_upgrades', array( 'custom-run' ) );
		$_GET = array(
			'page'     => 'bbp-upgrade',
			'action'   => 'run',
			'checked'  => array( 'custom-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$response = $this->ajax( 'upgrade', 'custom-run' );
		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'custom-run' ), bbp_get_pending_upgrades() );
		$this->assertSame( 'error', bbp_admin_repair_tool_get_run_state( 'upgrade' )['status'] );
		$this->assertSame( 'Custom run', $response['data']['title'] );
		$this->assertSame( 'Run failed.', $response['data']['message'] );
	}

	/**
	 * @covers ::bbp_admin_repair_closed_topics_dry_run
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_runs_the_registered_closed_topics_dry_run_callback() {
		require_once BBP_PLUGIN_DIR . 'includes/admin/tools/repair.php';

		$topic_id = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );
		delete_post_meta( $topic_id, '_bbp_status' );

		bbp_admin()->tools = array();
		bbp_register_default_repair_tools();
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'bbp-sync-closed-topics' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$response = $this->ajax( 'repair', 'bbp-sync-closed-topics', 'dry-run' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( '', get_post_meta( $topic_id, '_bbp_status', true ) );
		$this->assertStringNotContainsString( 'normal Run', $response['data']['message'] );
		$this->assertStringContainsString( '1 closed topic would be repaired', $response['data']['message'] );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_uses_the_action_for_the_clicked_bulk_button() {
		$run_called = false;
		$context    = array();

		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => function () use ( &$run_called ) {
						$run_called = true;
						return array( 0, 'Run complete.' );
					},
					'dry-run' => function ( $received ) use ( &$context ) {
						$context = $received;
						return array( 0, '1 row would be updated.' );
					},
				),
			)
		);

		update_option( '_bbp_db_pending_upgrades', array( 'custom-dry-run' ) );
		$_GET = array(
			'page'      => 'bbp-repair',
			'action'    => 'run',
			'action2'   => 'dry-run',
			'doaction2' => 'Apply',
			'checked'   => array( 'custom-dry-run' ),
			'_wpnonce'  => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$this->assertFalse( $run_called );
		$this->assertSame( array(), $context );
		$response = $this->ajax( 'repair', 'custom-dry-run', 'dry-run' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'dry-run', $context['action'] );
		$this->assertSame( array( 'custom-dry-run' ), bbp_get_pending_upgrades() );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_preserves_legacy_callback_overrides() {
		$original_run = false;
		$dry_run      = false;
		$override_run = false;
		$received_args = null;

		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => function () use ( &$original_run ) {
						$original_run = true;
						return array( 0, 'Run complete.' );
					},
					'dry-run' => function () use ( &$dry_run ) {
						$dry_run = true;
						return array( 0, '1 row would be updated.' );
					},
				),
			)
		);

		$override = function ( $tools ) use ( &$override_run, &$received_args ) {
			$tools['custom-dry-run']['callback'] = function () use ( &$override_run, &$received_args ) {
				$override_run = true;
				$received_args = func_num_args();
				return array( 0, 'Overridden run complete.' );
			};
			return $tools;
		};
		add_filter( 'bbp_get_admin_repair_tools', $override );

		update_option( '_bbp_db_pending_upgrades', array( 'custom-dry-run' ) );
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'run',
			'checked'  => array( 'custom-dry-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		try {
			bbp_admin_repair_handler();
			$this->assertFalse( $override_run );
			$response = $this->ajax( 'repair', 'custom-dry-run' );
		} finally {
			remove_filter( 'bbp_get_admin_repair_tools', $override );
		}

		$this->assertTrue( $override_run );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 0, $received_args );
		$this->assertFalse( $original_run );
		$this->assertFalse( $dry_run );
		$this->assertSame( array(), bbp_get_pending_upgrades() );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_preserves_action_keyed_callback_overrides() {
		$original_run = false;
		$override_run = false;
		$dry_run      = function () {
			return array( 0, '1 row would be updated.' );
		};

		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'custom-dry-run',
				'type'      => 'repair',
				'title'     => 'Custom dry run',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => function () use ( &$original_run ) {
						$original_run = true;
						return array( 0, 'Run complete.' );
					},
					'dry-run' => $dry_run,
				),
			)
		);

		$override = function ( $tools ) use ( &$override_run ) {
			$tools['custom-dry-run']['callbacks']['run'] = function () use ( &$override_run ) {
				$override_run = true;
				return array( 0, 'Overridden run complete.' );
			};
			return $tools;
		};
		add_filter( 'bbp_get_admin_repair_tools', $override );

		update_option( '_bbp_db_pending_upgrades', array( 'custom-dry-run' ) );
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'run',
			'checked'  => array( 'custom-dry-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		try {
			$tools     = bbp_get_admin_repair_tools();
			$callbacks = bbp_get_admin_repair_tool_callbacks( $tools['custom-dry-run'] );
			$this->assertSame( $dry_run, $callbacks['dry-run'] );
			bbp_admin_repair_handler();
			$this->assertFalse( $override_run );
			$response = $this->ajax( 'repair', 'custom-dry-run' );
		} finally {
			remove_filter( 'bbp_get_admin_repair_tools', $override );
		}

		$this->assertTrue( $override_run );
		$this->assertTrue( $response['success'] );
		$this->assertFalse( $original_run );
		$this->assertSame( array(), bbp_get_pending_upgrades() );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_ignores_filter_and_search_submissions() {
		$run_called = false;
		bbp_admin()->tools = array(
			'custom-run' => $this->tool(
				array(
					'callback' => function () use ( &$run_called ) {
						$run_called = true;
						return array( 0, 'Run complete.' );
					},
				)
			),
		);
		$_SERVER['REQUEST_METHOD'] = 'GET';

		foreach ( array( 'filter_action', 'search_action' ) as $submit ) {
			$_GET = array(
				'action'           => 'run',
				'checked'          => array( 'custom-run' ),
				$submit            => 'Submit',
			);
			$_REQUEST = $_GET;
			bbp_admin_repair_handler();
		}

		$this->assertFalse( $run_called );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_rejects_an_unsupported_dry_run() {
		$run_called = false;
		bbp_admin()->tools = array(
			'custom-run' => $this->tool(
				array(
					'callback' => function () use ( &$run_called ) {
						$run_called = true;
						return array( 0, 'Run complete.' );
					},
				)
			),
		);
		update_option( '_bbp_db_pending_upgrades', array( 'custom-run' ) );
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'custom-run' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$this->assertFalse( $run_called );
		$this->assertSame( array( 'custom-run' ), bbp_get_pending_upgrades() );
		$this->assertStringContainsString( 'None of the selected forum tools support this action.', end( bbp_admin()->notices ) );
		$this->assertFalse( bbp_admin_repair_tool_get_run_state( 'repair', 'dry-run' ) );
	}

	/**
	 * @covers ::bbp_admin_repair_handler
	 */
	public function test_repair_handler_reports_an_invalid_callback_result() {
		bbp_admin()->tools = array();
		bbp_register_repair_tool(
			array(
				'id'        => 'invalid-result',
				'type'      => 'repair',
				'title'     => 'Invalid result',
				'priority'  => 10,
				'callbacks' => array(
					'run'     => '__return_empty_array',
					'dry-run' => '__return_empty_array',
				),
			)
		);
		$_GET = array(
			'page'     => 'bbp-repair',
			'action'   => 'dry-run',
			'checked'  => array( 'invalid-result' ),
			'_wpnonce' => wp_create_nonce( 'bbpress-do-counts' ),
		);
		$_REQUEST = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		bbp_admin_repair_handler();

		$response = $this->ajax( 'repair', 'invalid-result', 'dry-run' );
		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'did not return a valid result', $response['data']['message'] );
	}

	/**
	 * @covers ::bbp_admin_repair_list_components_filter
	 * @covers ::bbp_admin_repair_list_search_form
	 * @covers ::bbp_admin_repair_list_versions_filter
	 * @covers ::bbp_get_admin_repair_tool_registered_components
	 * @covers ::bbp_get_admin_repair_tool_registered_versions
	 */
	public function test_registered_metadata_and_list_controls() {
		$_GET['page'] = 'bbp-repair';
		bbp_admin()->tools = array(
			'first'        => $this->tool( array( 'components' => array( 'forum', 'topic' ), 'version' => '2.6' ) ),
			'second'       => $this->tool( array( 'components' => array( 'topic', 'reply' ), 'version' => array( '2.6', '2.7' ) ) ),
			'upgrade-only' => $this->tool( array( 'type' => 'upgrade', 'components' => array( 'upgrade-only' ), 'version' => '9.9' ) ),
		);

		$this->assertSame( array( 'forum', 'topic', 'reply' ), bbp_get_admin_repair_tool_registered_components() );
		$this->assertSame( array( '2.6', '2.7' ), bbp_get_admin_repair_tool_registered_versions() );
		$this->assertNotContains( 'upgrade-only', bbp_get_admin_repair_tool_registered_components() );
		$this->assertNotContains( '9.9', bbp_get_admin_repair_tool_registered_versions() );

		$_GET['components'] = 'topic';
		ob_start();
		bbp_admin_repair_list_components_filter();
		$components = ob_get_clean();
		$this->assertStringContainsString( 'name="components"', $components );
		$this->assertMatchesRegularExpression( '/value="topic"\s+selected=/', $components );

		$_GET['version'] = '2.7';
		ob_start();
		bbp_admin_repair_list_versions_filter();
		$versions = ob_get_clean();
		$this->assertStringContainsString( 'name="version"', $versions );
		$this->assertMatchesRegularExpression( '/value="2\.7"\s+selected=/', $versions );

		$_REQUEST['s'] = 'voices';
		ob_start();
		bbp_admin_repair_list_search_form();
		$search = ob_get_clean();
		$this->assertStringContainsString( 'name="s" value="voices"', $search );
	}

	/**
	 * @covers ::bbp_get_admin_repair_tool_registered_components
	 * @covers ::bbp_get_admin_repair_tool_registered_versions
	 * @ticket 3794
	 */
	public function test_registered_metadata_skips_malformed_values() {
		$_GET['page'] = 'bbp-repair';
		bbp_admin()->tools = array(
			'first'  => $this->tool( array( 'components' => 'forum', 'version' => array( '2.6', array( 'invalid' ) ) ) ),
			'second' => $this->tool( array( 'components' => array( 'topic', array( 'invalid' ) ), 'version' => '2.7' ) ),
			'third'  => $this->tool( array( 'components' => new stdClass(), 'version' => new stdClass() ) )
		);

		$this->assertSame( array( 'forum', 'topic' ), bbp_get_admin_repair_tool_registered_components() );
		$this->assertSame( array( '2.6', '2.7' ), bbp_get_admin_repair_tool_registered_versions() );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_translate_component
	 * @covers ::bbp_admin_repair_tool_translate_overhead
	 * @covers ::bbp_admin_repair_tool_translate_version
	 * @covers ::bbp_get_admin_repair_tool_components
	 * @covers ::bbp_get_admin_repair_tool_overhead
	 * @covers ::bbp_get_admin_repair_tool_version
	 */
	public function test_tool_labels_and_filter_links() {
		$_GET['page'] = 'bbp-repair';

		$this->assertSame( 'Low', bbp_admin_repair_tool_translate_overhead( 'low' ) );
		$this->assertSame( 'Custom Level', bbp_admin_repair_tool_translate_overhead( 'custom level' ) );
		$this->assertSame( 'Forums', bbp_admin_repair_tool_translate_component( bbp_get_forum_post_type() ) );
		$this->assertSame( 'Custom Component', bbp_admin_repair_tool_translate_component( 'custom component' ) );
		$this->assertSame( '2.6.0', bbp_admin_repair_tool_translate_version( '2.6' ) );
		$this->assertSame( '2.7', bbp_admin_repair_tool_translate_version( '2.7' ) );

		$links = bbp_get_admin_repair_tool_components( array( 'components' => array( bbp_get_forum_post_type() ) ) );
		$this->assertStringContainsString( 'components=forum', $links[0] );
		$this->assertStringContainsString( '>Forums</a>', $links[0] );
		$this->assertSame( array( '&mdash;' ), bbp_get_admin_repair_tool_components() );

		$links = bbp_get_admin_repair_tool_version( array( 'version' => '2.6' ) );
		$this->assertStringContainsString( 'version=2.6', $links[0] );
		$this->assertStringContainsString( '>2.6.0</a>', $links[0] );
		$this->assertSame( array( '&mdash;' ), bbp_get_admin_repair_tool_version() );

		$links = bbp_get_admin_repair_tool_overhead( array( 'overhead' => 'high' ) );
		$this->assertStringContainsString( 'overhead=high', $links[0] );
		$this->assertStringContainsString( '>High</a>', $links[0] );
		$this->assertSame( array( '&mdash;' ), bbp_get_admin_repair_tool_overhead() );
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_get_admin_repair_tool_page
	 * @covers ::bbp_admin_repair_list
	 */
	public function test_malformed_tool_list_query_values_are_ignored() {
		$_GET     = array();
		$expected = array_keys( bbp_admin_repair_list() );
		$_GET     = array_fill_keys(
			array( 'page', 's', 'status', 'overhead', 'components', 'version', 'orderby', 'order' ),
			array( 'invalid' )
		);

		$this->assertSame( '', bbp_get_admin_repair_tool_page() );
		$this->assertSame( $expected, array_keys( bbp_admin_repair_list() ) );
	}

	/**
	 * @ticket 3794
	 * @covers ::bbp_get_admin_repair_tool_components
	 * @covers ::bbp_get_admin_repair_tool_overhead
	 * @covers ::bbp_get_admin_repair_tool_version
	 */
	public function test_malformed_tool_filter_values_are_ignored() {
		$_GET['page'] = 'bbp-repair';
		$values       = array( 'valid', array( 'invalid' ) );
		$invalid      = array( array( 'invalid' ) );

		$this->assertCount( 1, bbp_get_admin_repair_tool_components( array( 'components' => $values ) ) );
		$this->assertCount( 1, bbp_get_admin_repair_tool_version( array( 'version' => $values ) ) );
		$this->assertCount( 1, bbp_get_admin_repair_tool_overhead( array( 'overhead' => $values ) ) );
		$components = bbp_get_admin_repair_tool_components( array( 'components' => $invalid ) );
		$versions   = bbp_get_admin_repair_tool_version( array( 'version' => $invalid ) );
		$overheads  = bbp_get_admin_repair_tool_overhead( array( 'overhead' => $invalid ) );
		$this->assertSame( array( '&mdash;' ), $components );
		$this->assertSame( array( '&mdash;' ), $versions );
		$this->assertSame( array( '&mdash;' ), $overheads );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_overhead_filters
	 * @covers ::bbp_admin_repair_tool_status_filters
	 * @covers ::bbp_admin_repair_tool_filter_args
	 * @covers ::bbp_get_admin_repair_tool_overhead_filters
	 * @covers ::bbp_get_admin_repair_tool_status_filters
	 */
	public function test_overhead_and_status_filter_links() {
		$_GET['page'] = 'bbp-repair';
		bbp_admin()->tools = array(
			'low-one'     => $this->tool( array( 'overhead' => 'low' ) ),
			'high-one'    => $this->tool( array( 'overhead' => 'high' ) ),
			'high-two'    => $this->tool( array( 'overhead' => 'high' ) ),
			'upgrade-one' => $this->tool( array( 'type' => 'upgrade', 'overhead' => 'medium' ) ),
		);
		update_option( '_bbp_db_pending_upgrades', array( 'high-one', 'upgrade-one' ) );

		$_GET['overhead'] = 'high';
		$overhead = bbp_get_admin_repair_tool_overhead_filters( array( 'separator' => ' / ' ) );
		$this->assertStringContainsString( '<span class="count">(3)</span>', $overhead );
		$this->assertStringContainsString( 'overhead=high', $overhead );
		$this->assertStringContainsString( 'class="current">High <span class="count">(2)</span>', $overhead );
		$this->assertStringNotContainsString( 'overhead=medium', $overhead );
		$this->assertStringContainsString( ' / ', $overhead );

		ob_start();
		bbp_admin_repair_tool_overhead_filters( array( 'separator' => ' / ' ) );
		$this->assertSame( $overhead, ob_get_clean() );

		unset( $_GET['overhead'] );
		$_GET['status'] = 'pending';
		$status = bbp_get_admin_repair_tool_status_filters();
		$this->assertStringContainsString( '<span class="count">(3)</span>', $status );
		$this->assertStringContainsString( 'status=pending', $status );
		$this->assertStringContainsString( 'class="current">Pending', $status );
		$this->assertStringContainsString( '<span class="count">(1)</span>', $status );

		ob_start();
		bbp_admin_repair_tool_status_filters();
		$this->assertSame( $status, ob_get_clean() );

		bbp_admin()->tools['invalid-overhead'] = $this->tool( array( 'overhead' => array( 'invalid' ) ) );
		$invalid = array(
			'before'       => array( 'invalid' ),
			'after'        => array( 'invalid' ),
			'link_before'  => array( 'invalid' ),
			'link_after'   => array( 'invalid' ),
			'count_before' => array( 'invalid' ),
			'count_after'  => array( 'invalid' ),
			'sep'          => array( 'invalid' ),
			'separator'    => array( 'invalid' )
		);
		$observed = null;
		$capture  = function ( $output, $parsed ) use ( &$observed ) {
			$observed = $parsed;
			return $output;
		};
		add_filter( 'bbp_get_admin_repair_tool_overhead_filters', $capture, 10, 2 );

		try {
			$overhead = bbp_get_admin_repair_tool_overhead_filters( $invalid );
			$this->assertStringContainsString( 'All 4', $overhead );
			$this->assertStringContainsString( 'overhead=high', $overhead );
			$this->assertStringNotContainsString( 'overhead=Array', $overhead );
			$this->assertSame( $invalid['before'], $observed['before'] );
			$this->assertSame( $invalid['separator'], $observed['sep'] );

			$status = bbp_get_admin_repair_tool_status_filters( $invalid );
			$this->assertStringContainsString( 'All 4', $status );
			$this->assertStringContainsString( 'Pending 1', $status );
		} finally {
			remove_filter( 'bbp_get_admin_repair_tool_overhead_filters', $capture, 10 );
		}
	}

	/**
	 * @covers ::bbp_admin_tools_box
	 * @covers ::bbp_get_tools_admin_pages
	 * @covers ::bbp_get_tools_admin_tabs
	 * @covers ::bbp_tools_admin_tabs
	 */
	public function test_tools_pages_tabs_and_box_respect_capabilities() {
		$pages = bbp_get_tools_admin_pages();
		$this->assertSame( array( 'bbp-repair', 'bbp-upgrade', 'bbp-converter', 'bbp-reset' ), wp_list_pluck( $pages, 'page' ) );

		$tabs = bbp_get_tools_admin_tabs( 'bbp-repair' );
		$this->assertMatchesRegularExpression( '/page=bbp-repair" class="nav-tab nav-tab-active"/', $tabs );
		$this->assertMatchesRegularExpression( '/page=bbp-upgrade" class="nav-tab"/', $tabs );

		ob_start();
		bbp_tools_admin_tabs( 'bbp-repair' );
		$this->assertSame( $tabs, ob_get_clean() );

		ob_start();
		bbp_admin_tools_box();
		$box = ob_get_clean();
		$this->assertStringContainsString( '<div class="card">', $box );
		$this->assertStringContainsString( 'page=bbp-repair', $box );

		$this->set_current_user( 0 );
		$this->assertSame( '', bbp_get_tools_admin_tabs( 'bbp-repair' ) );
		ob_start();
		bbp_admin_tools_box();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_scratch_namespace
	 * @covers ::bbp_admin_repair_tool_scratch_prefix
	 * @covers ::bbp_admin_repair_tool_scratch_option_name
	 */
	public function test_scratch_option_names_are_fixed_size_and_preview_specific() {
		$tool       = str_repeat( 'long-tool-', 30 );
		$collection = str_repeat( 'long-collection-', 30 );
		$token      = bbp_admin_repair_tool_new_token();

		bbp_admin_repair_tool_execution_context( 'dry-run', str_repeat( 'long-preview-', 30 ) );
		$first = bbp_admin_repair_tool_scratch_option_name( $tool, $token, $collection, str_repeat( 'long-key-', 30 ) );

		bbp_admin_repair_tool_execution_context( 'dry-run', 'another-preview' );
		$second = bbp_admin_repair_tool_scratch_option_name( $tool, $token, $collection, str_repeat( 'long-key-', 30 ) );

		bbp_admin_repair_tool_execution_context( 'run', '' );
		$this->assertLessThanOrEqual( 191, strlen( $first ) );
		$this->assertSame( strlen( $first ), strlen( $second ) );
		$this->assertNotSame( $first, $second );
		$this->assertSame( '', bbp_admin_repair_tool_scratch_option_name( $tool, $token, $collection, null ) );
	}

	/**
	 * @covers ::bbp_admin_repair_tool_scratch_chunks
	 */
	public function test_scratch_chunks_reject_missing_windows() {
		$tool       = 'bbp-test-scratch-windows';
		$token      = bbp_admin_repair_tool_new_token();
		$collection = 'values';

		$this->assertTrue( bbp_admin_repair_tool_scratch_set( $tool, $token, $collection, 0, array( 'offset' => 0, 'next' => 2, 'ids' => array( 1 ) ) ) );
		$this->assertTrue( bbp_admin_repair_tool_scratch_set( $tool, $token, $collection, 4, array( 'offset' => 4, 'next' => 6, 'ids' => array( 3 ) ) ) );
		$this->assertFalse( bbp_admin_repair_tool_scratch_chunks( $tool, $token, $collection, 'ids', 6 ) );

		$this->assertTrue( bbp_admin_repair_tool_scratch_set( $tool, $token, $collection, 2, array( 'offset' => 2, 'next' => 4, 'ids' => array() ) ) );
		$this->assertSame( array( 1, 3 ), bbp_admin_repair_tool_scratch_chunks( $tool, $token, $collection, 'ids', 6 ) );

		$this->assertTrue( bbp_admin_repair_tool_cleanup_scratch( $tool, 10 )[0] );
	}

	/**
	 * @covers ::bbp_admin_repair_user_meta_canonical_id_batch
	 */
	public function test_bounded_canonical_user_list_parser_matches_complete_parser() {
		$values = array(
			''                                => array(),
			'1'                               => array( 1 ),
			'3,2,2,1'                         => array( 1, 2, 3 ),
			'3,2,2,01,-4,+5, 6,7x,8.0,0,,9,' => array( 2, 3, 9 ),
		);

		foreach ( $values as $value => $expected ) {
			$offset = 0;
			$ids    = array();
			do {
				$batch  = bbp_admin_repair_user_meta_canonical_id_batch( $value, $offset, 2 );
				$ids    = array_merge( $ids, $batch['ids'] );
				$offset = $batch['offset'];
			} while ( ! $batch['complete'] );

			$ids = wp_parse_id_list( $ids );
			sort( $ids, SORT_NUMERIC );
			$this->assertSame( $expected, $ids, $value );
		}
	}

	/**
	 * @covers ::bbp_admin_repair_user_meta_id_batch
	 */
	public function test_bounded_migration_parser_accepts_every_wordpress_whitespace_delimiter() {
		$value  = "1\f2\t3\n4\r5\v6,7";
		$offset = 0;
		$ids    = array();
		do {
			$batch  = bbp_admin_repair_user_meta_id_batch( $value, $offset, 2 );
			$ids    = array_merge( $ids, $batch['ids'] );
			$offset = $batch['offset'];
		} while ( ! $batch['complete'] );

		$this->assertSame( wp_parse_id_list( $value ), wp_parse_id_list( $ids ) );
	}

	private function tool( $args = array() ) {
		return wp_parse_args(
			$args,
			array(
				'type'        => 'repair',
				'title'       => 'Test tool',
				'description' => 'Test description',
				'priority'    => 10,
				'callback'    => '__return_true',
				'overhead'    => 'low',
				'version'     => array(),
				'components'  => array(),
			)
		);
	}
}
