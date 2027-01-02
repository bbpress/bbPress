<?php

/**
 * Tests for moving focus to form errors.
 *
 * @group common
 * @group template
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3817
 */
class BBP_Tests_Common_Error_Notice_Focus extends BBP_UnitTestCase {

	private $theme;
	private $old_errors;
	private $old_scripts;
	private $old_post;
	private $old_request;
	private $old_method;
	private $old_get;
	private $script_filter_calls = 0;

	public function set_up() {
		parent::set_up();

		$this->old_errors          = bbpress()->errors;
		$this->old_scripts         = isset( $GLOBALS['wp_scripts'] ) ? $GLOBALS['wp_scripts'] : null;
		$this->old_post            = $_POST;
		$this->old_request         = $_REQUEST;
		$this->old_method          = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : null;
		$this->old_get             = $_GET;
		$this->script_filter_calls = 0;

		bbpress()->errors          = new WP_Error();
		$GLOBALS['wp_scripts']     = null;
		$_POST                     = array();
		$_REQUEST                  = array();
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		if ( ! class_exists( 'BBP_Default' ) ) {
			require BBP_PLUGIN_DIR . 'templates/default/bbpress-functions.php';
		}

		$this->theme = new BBP_Default();
		add_filter( 'bbp_default_scripts', array( $this, 'count_script_filter' ) );
	}

	public function tear_down() {
		remove_filter( 'bbp_default_scripts', array( $this, 'remove_notice_script' ) );
		remove_filter( 'bbp_default_scripts', array( $this, 'count_script_filter' ) );
		remove_filter( 'bbp_default_scripts', array( $this, 'customize_notice_script' ) );
		remove_filter( 'bbp_get_template_notice_class', array( $this, 'filter_notice_class' ) );
		remove_action( 'bbp_enqueue_scripts', array( $this->theme, 'enqueue_styles' ) );
		remove_action( 'bbp_enqueue_scripts', array( $this->theme, 'enqueue_scripts' ) );
		remove_action( 'bbp_enqueue_scripts', array( $this->theme, 'localize_topic_script' ) );
		remove_action( 'bbp_template_notices', array( $this->theme, 'enqueue_notices_script' ), 21 );
		remove_action( 'bbp_ajax_favorite', array( $this->theme, 'ajax_favorite' ) );
		remove_action( 'bbp_ajax_subscription', array( $this->theme, 'ajax_subscription' ) );
		remove_action( 'bbp_before_main_content', array( $this->theme, 'before_main_content' ) );
		remove_action( 'bbp_after_main_content', array( $this->theme, 'after_main_content' ) );

		bbpress()->errors      = $this->old_errors;
		$GLOBALS['wp_scripts'] = $this->old_scripts;
		$_POST                 = $this->old_post;
		$_REQUEST              = $this->old_request;
		$_GET                  = $this->old_get;

		if ( null === $this->old_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->old_method;
		}

		parent::tear_down();
	}

	public function test_no_notices_do_not_enqueue_the_script() {
		$this->theme->enqueue_scripts();

		$this->assertTrue( wp_script_is( 'bbpress-notices', 'registered' ) );
		$this->assertFalse( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$this->expectOutputString( '' );
		bbp_template_notices();
	}

	public function test_errors_are_marked_and_the_script_is_loaded_in_the_footer() {
		bbp_add_error( 'test', 'Test error' );
		$this->theme->enqueue_scripts();
		$this->assertTrue( wp_script_is( 'bbpress-notices', 'enqueued' ) );

		$output = $this->render_notices();
		$this->assertStringContainsString( 'tabindex="-1"', $output );
		$this->assertStringContainsString( 'data-bbp-errors', $output );

		$scripts = wp_scripts();

		$this->assertStringContainsString( '/js/notices', $scripts->registered['bbpress-notices']->src );
		$this->assertSame( array(), $scripts->registered['bbpress-notices']->deps );
		$this->assertSame( 1, $scripts->get_data( 'bbpress-notices', 'group' ) );
		$this->assertSame( 1, $this->script_filter_calls );
	}

	public function test_messages_are_not_marked_for_focus() {
		bbp_add_error( 'message', 'A message', 'message' );

		$output = $this->render_notices();

		$this->assertStringContainsString( 'A message', $output );
		$this->assertStringNotContainsString( 'data-bbp-errors', $output );
	}

	public function test_mixed_notices_only_mark_the_error_container() {
		bbp_add_error( 'error', 'An error' );
		bbp_add_error( 'message', 'A message', 'message' );

		$output = $this->render_notices();

		$this->assertSame( 1, substr_count( $output, 'data-bbp-errors' ) );
		$this->assertStringContainsString( 'An error', $output );
		$this->assertStringContainsString( 'A message', $output );
	}

	/**
	 * @dataProvider form_contexts
	 */
	public function test_only_the_submitted_form_marks_its_error_notice( $context ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST['action']           = 'bbp-new-' . $context;
		$_REQUEST['action']        = $_POST['action'];

		bbp_add_error( 'error', 'An error' );

		$this->assertStringContainsString( 'data-bbp-errors', $this->render_notices( $context ) );
		$this->assertSame( '', $this->render_notices( 'topic' === $context ? 'reply' : 'topic' ) );
	}

	public static function form_contexts() {
		return array(
			'forum' => array( 'forum' ),
			'topic' => array( 'topic' ),
			'reply' => array( 'reply' ),
		);
	}

	public function test_script_can_be_removed_with_the_existing_filter() {
		bbp_add_error( 'error', 'An error' );
		add_filter( 'bbp_default_scripts', array( $this, 'remove_notice_script' ) );

		$this->theme->enqueue_scripts();

		$this->assertStringContainsString( 'data-bbp-errors', $this->render_notices() );
		$this->assertFalse( wp_script_is( 'bbpress-notices', 'enqueued' ) );
	}

	public function test_custom_notice_classes_preserve_the_focus_marker() {
		bbp_add_error( 'error', 'An error' );
		add_filter( 'bbp_get_template_notice_class', array( $this, 'filter_notice_class' ) );

		$output = $this->render_notices();

		$this->assertStringContainsString( 'custom-notice', $output );
		$this->assertStringContainsString( 'data-bbp-errors', $output );
	}

	public function test_late_errors_enqueue_the_registered_script_without_reapplying_the_filter() {
		$this->theme->enqueue_scripts();
		$registered = wp_scripts()->registered['bbpress-notices'];

		$this->assertFalse( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$_GET['registration'] = 'disabled';
		$this->assertStringContainsString( 'data-bbp-errors', $this->render_notices() );
		$this->render_notices();

		$this->assertTrue( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$this->assertSame( $registered, wp_scripts()->registered['bbpress-notices'] );
		$this->assertCount( 1, array_keys( wp_scripts()->queue, 'bbpress-notices', true ) );
		$this->assertSame( 1, $this->script_filter_calls );

		ob_start();
		wp_print_footer_scripts();
		$this->assertSame( 1, preg_match_all( '/\bid=(["\'])bbpress-notices-js\1/', ob_get_clean() ) );
	}

	/**
	 * @dataProvider notice_timings
	 */
	public function test_filter_overrides_apply_to_normal_and_late_notices( $late ) {
		add_filter( 'bbp_default_scripts', array( $this, 'customize_notice_script' ) );
		if ( ! $late ) {
			bbp_add_error( 'error', 'An error' );
		}

		$this->theme->enqueue_scripts();
		$registered = wp_scripts()->registered['bbpress-notices'];

		$this->assertSame( ! $late, wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$this->assertStringContainsString( '/js/editor', $registered->src );
		$this->assertSame( array( 'jquery' ), $registered->deps );
		$this->assertSame( 1, $registered->extra['group'] );

		if ( $late ) {
			$_GET['registration'] = 'disabled';
		}
		$this->render_notices();

		$this->assertTrue( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$this->assertSame( $registered, wp_scripts()->registered['bbpress-notices'] );
		$this->assertSame( 1, $this->script_filter_calls );
	}

	/**
	 * @dataProvider notice_timings
	 */
	public function test_filter_opt_out_preserves_an_existing_registration_without_enqueuing_it( $late ) {
		wp_register_script( 'bbpress-notices', 'https://example.org/external.js', array(), 'external', true );
		add_filter( 'bbp_default_scripts', array( $this, 'remove_notice_script' ) );
		if ( ! $late ) {
			bbp_add_error( 'error', 'An error' );
		}

		$this->theme->enqueue_scripts();
		if ( $late ) {
			$_GET['registration'] = 'disabled';
		}
		$this->assertStringContainsString( 'data-bbp-errors', $this->render_notices() );

		$this->assertTrue( wp_script_is( 'bbpress-notices', 'registered' ) );
		$this->assertFalse( wp_script_is( 'bbpress-notices', 'enqueued' ) );
		$this->assertSame( 'https://example.org/external.js', wp_scripts()->registered['bbpress-notices']->src );
		$this->assertSame( 1, $this->script_filter_calls );
	}

	public static function notice_timings() {
		return array(
			'normal' => array( false ),
			'late'   => array( true ),
		);
	}

	public function count_script_filter( $scripts ) {
		++$this->script_filter_calls;

		return $scripts;
	}

	public function customize_notice_script( $scripts ) {
		$scripts['bbpress-notices']['file']         = 'js/editor.js';
		$scripts['bbpress-notices']['dependencies'] = array( 'jquery' );

		return $scripts;
	}

	public function remove_notice_script( $scripts ) {
		unset( $scripts['bbpress-notices'] );

		return $scripts;
	}

	public function filter_notice_class( $classes ) {
		$classes[] = 'custom-notice';

		return $classes;
	}

	private function render_notices( $context = '' ) {
		ob_start();
		do_action( 'bbp_template_notices', $context );

		return ob_get_clean();
	}
}
