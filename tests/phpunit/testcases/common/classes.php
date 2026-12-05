<?php

/**
 * Tests for common classes.
 *
 * @group common
 */
class BBP_Tests_Common_Classes extends BBP_UnitTestCase {

	/**
	 * @covers BBP_Component::__construct
	 */
	public function test_component_ignores_malformed_filtered_identifiers() {
		$invalid = static function() {
			return array( 'invalid' );
		};
		add_filter( 'bbp_test_component_id', $invalid );
		add_filter( 'bbp_test_component_slug', $invalid );

		try {
			$component = new BBP_Component(
				array(
					'name' => 'test_component',
					'id'   => 'test-component',
					'slug' => 'test-component',
				)
			);
			$this->assertSame( '', $component->id );
			$this->assertSame( '', $component->slug );
		} finally {
			remove_filter( 'bbp_test_component_id', $invalid );
			remove_filter( 'bbp_test_component_slug', $invalid );
			remove_action( 'bbp_register_post_types', array( $component, 'register_post_types' ) );
			remove_action( 'bbp_register_taxonomies', array( $component, 'register_taxonomies' ) );
			remove_action( 'bbp_add_rewrite_tags', array( $component, 'add_rewrite_tags' ) );
			remove_action( 'bbp_generate_rewrite_rules', array( $component, 'generate_rewrite_rules' ) );
		}
	}

	/**
	 * @covers BBP_Component::generate_rewrite_rules
	 */
	public function test_component_forwards_rewrite_object_to_specific_hook() {
		$component = new BBP_Component(
			array(
				'name' => 'test_component',
				'id'   => 'test-component',
				'slug' => 'test-component',
			)
		);
		$rewrite   = new WP_Rewrite();
		$received  = null;
		$callback  = function( &$wp_rewrite ) use ( &$received ) {
			$received = $wp_rewrite;
		};

		add_action( 'bbp_test_component_generate_rewrite_rules', $callback );

		try {
			bbp_generate_rewrite_rules( $rewrite );
		} finally {
			remove_action( 'bbp_test_component_generate_rewrite_rules', $callback );
			remove_action( 'bbp_register_post_types', array( $component, 'register_post_types' ) );
			remove_action( 'bbp_register_taxonomies', array( $component, 'register_taxonomies' ) );
			remove_action( 'bbp_add_rewrite_tags', array( $component, 'add_rewrite_tags' ) );
			remove_action( 'bbp_generate_rewrite_rules', array( $component, 'generate_rewrite_rules' ) );
		}

		$this->assertSame( $rewrite, $received );
	}

	/**
	 * @covers BBP_Walker_Reply::start_el
	 */
	public function test_reply_walker_uses_default_output_for_an_invalid_start_callback() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$bbp      = bbpress();
		$query    = $bbp->reply_query;
		$current  = $bbp->current_reply_id;
		$output   = '';
		$walker   = new BBP_Walker_Reply();
		$bbp->reply_query = new WP_Query();

		try {
			$walker->start_el( $output, get_post( $reply_id ), 0, array( 'callback' => 'missing_callback', 'style' => 'ul' ) );
			$this->assertStringContainsString( '<li>', $output );
		} finally {
			$bbp->reply_query      = $query;
			$bbp->current_reply_id = $current;
		}
	}

	/**
	 * @covers BBP_Walker_Reply::display_element
	 */
	public function test_reply_walker_skips_a_malformed_reply_id() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$reply    = clone get_post( $reply_id );

		$reply->ID = array( $reply_id );

		$children = array();
		$output   = '';
		$walker   = new BBP_Walker_Reply();

		$walker->display_element( $reply, $children, 0, 0, array( 'style' => 'ul' ), $output );

		$this->assertSame( '', $output );
	}

	/**
	 * @covers BBP_Walker_Reply_Dropdown::start_el
	 */
	public function test_reply_dropdown_walker_ignores_a_malformed_title() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array( 'post_parent' => $forum_id ) );
		$reply_id = $this->factory->reply->create( array( 'post_parent' => $topic_id ) );
		$invalid  = static function () {
			return array( 'invalid' );
		};
		$output  = '';
		$walker  = new BBP_Walker_Reply_Dropdown();

		add_filter( 'bbp_walker_dropdown_post_title', $invalid );
		try {
			$walker->start_el( $output, get_post( $reply_id ), 0, array( 'selected' => 0 ) );
		} finally {
			remove_filter( 'bbp_walker_dropdown_post_title', $invalid );
		}

		$this->assertStringContainsString( '<option ', $output );
		$this->assertStringNotContainsString( 'Array', $output );
	}

	/**
	 * @covers BBP_Walker_Reply::end_el
	 */
	public function test_reply_walker_uses_default_output_for_an_invalid_end_callback() {
		$output = '';
		$walker = new BBP_Walker_Reply();

		$walker->end_el( $output, false, 0, array( 'end-callback' => 'missing_callback', 'style' => 'ul' ) );

		$this->assertSame( "</li>\n", $output );
	}
}
