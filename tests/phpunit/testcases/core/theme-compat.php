<?php

/**
 * @group core
 * @group theme_compat
 */
class BBP_Tests_Core_Theme_Compat extends BBP_UnitTestCase {

	/**
	 * Original active theme stylesheet.
	 *
	 * @var string
	 */
	private $original_theme;

	/**
	 * Original registered theme directories.
	 *
	 * @var array
	 */
	private $original_theme_directories;

	/**
	 * Test theme root.
	 *
	 * @var string
	 */
	private $theme_root;

	/**
	 * Whether Block Template content existed before the test.
	 *
	 * @var bool
	 */
	private $had_block_template_content;

	/**
	 * Block Template content from before the test.
	 *
	 * @var string|null
	 */
	private $original_block_template_content;

	/**
	 * Whether a Block Template ID existed before the test.
	 *
	 * @var bool
	 */
	private $had_block_template_id;

	/**
	 * Block Template ID from before the test.
	 *
	 * @var string|null
	 */
	private $original_block_template_id;

	/**
	 * Whether a theme compatibility hierarchy existed before the test.
	 *
	 * @var bool
	 */
	private $had_theme_compat_templates;

	/**
	 * Theme compatibility hierarchy from before the test.
	 *
	 * @var array|null
	 */
	private $original_theme_compat_templates;

	public function setUp(): void {
		parent::setUp();

		$this->original_theme                        = get_stylesheet();
		$this->original_theme_directories            = $GLOBALS['wp_theme_directories'];
		$this->theme_root                            = BBP_TESTS_DIR . '/data/themes';
		$this->had_block_template_content            = isset( $GLOBALS['_wp_current_template_content'] );
		$this->original_block_template_content       = $this->had_block_template_content
			? $GLOBALS['_wp_current_template_content']
			: null;
		$this->had_block_template_id                 = isset( $GLOBALS['_wp_current_template_id'] );
		$this->original_block_template_id            = $this->had_block_template_id
			? $GLOBALS['_wp_current_template_id']
			: null;
		$this->had_theme_compat_templates            = property_exists( bbpress()->theme_compat, 'templates' );
		$this->original_theme_compat_templates       = $this->had_theme_compat_templates
			? bbpress()->theme_compat->templates
			: null;

		register_theme_directory( $this->theme_root );
		wp_clean_themes_cache();
	}

	public function tearDown(): void {
		bbp_restore_all_filters( 'the_content' );
		bbp_set_theme_compat_active( false );
		bbp_set_template_included( false );
		remove_theme_support( 'block-templates' );

		switch_theme( $this->original_theme );
		$GLOBALS['wp_theme_directories'] = $this->original_theme_directories;
		wp_clean_themes_cache();

		if ( $this->had_block_template_content ) {
			$GLOBALS['_wp_current_template_content'] = $this->original_block_template_content;
		} else {
			unset( $GLOBALS['_wp_current_template_content'] );
		}

		if ( $this->had_block_template_id ) {
			$GLOBALS['_wp_current_template_id'] = $this->original_block_template_id;
		} else {
			unset( $GLOBALS['_wp_current_template_id'] );
		}

		if ( $this->had_theme_compat_templates ) {
			bbp_set_theme_compat_templates( $this->original_theme_compat_templates );
		} else {
			unset( bbpress()->theme_compat->templates );
		}

		parent::tearDown();
	}

	/**
	 * @covers ::bbp_remove_all_filters
	 * @covers ::bbp_restore_all_filters
	 */
	public function test_theme_compat_filter_backup_and_restore_preserves_priority_order() {
		$tag      = 'bbp_test_theme_compat_filters';
		$first    = function( $value ) {
			return $value . 'first-';
		};
		$second   = function( $value ) {
			return $value . 'second';
		};
		$priority = 20;

		add_filter( $tag, $first, 10 );
		add_filter( $tag, $second, $priority );

		try {
			$this->assertTrue( bbp_remove_all_filters( $tag, 10 ) );
			$this->assertFalse( has_filter( $tag, $first ) );
			$this->assertSame( $priority, has_filter( $tag, $second ) );

			$this->assertTrue( bbp_restore_all_filters( $tag, 10 ) );
			$this->assertSame( 10, has_filter( $tag, $first ) );
			$this->assertSame( $priority, has_filter( $tag, $second ) );
			$this->assertSame( 'first-second', apply_filters( $tag, '' ) );
			$this->assertTrue( bbp_restore_all_filters( $tag ) );
			$this->assertSame( 'first-second', apply_filters( $tag, '' ) );
		} finally {
			remove_all_filters( $tag );
		}
	}

	/**
	 * @ticket 2602
	 * @covers ::bbp_theme_compat_embed_content
	 */
	public function test_theme_compat_embeds_widget_posts_but_not_generated_content() {
		$url            = 'https://example.com/bbp-ephemera-video';
		$embed          = '<iframe data-bbp-ephemera="video"></iframe>';
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$original_query = $GLOBALS['wp_query'];
		$widget_post    = get_post( $this->factory->post->create( array( 'post_content' => $url ) ) );

		wp_embed_register_handler( 'bbp-ephemera-test', '#^https://example\.com/bbp-ephemera-video$#', function() use ( $embed ) {
			return $embed;
		}, 1 );

		try {
			$GLOBALS['wp_query'] = new WP_Query();
			bbp_theme_compat_reset_post( array( 'post_content' => $url ) );
			bbp_template_include_theme_compat( '/original-template.php' );

			$GLOBALS['post'] = $GLOBALS['wp_query']->post;
			$this->assertSame( $url, apply_filters( 'the_content', $url ) );

			$GLOBALS['post'] = $widget_post;
			$this->assertSame( $embed, apply_filters( 'the_content', $url ) );
			$this->assertSame( $embed, apply_filters( 'the_content', '[embed]' . $url . '[/embed]' ) );
		} finally {
			wp_embed_unregister_handler( 'bbp-ephemera-test', 1 );
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @ticket 2602
	 * @covers ::bbp_template_include_theme_compat
	 */
	public function test_theme_compat_does_not_add_embed_filter_without_original_content_filters() {
		$bbp            = bbpress();
		$original_hook  = isset( $GLOBALS['wp_filter']['the_content'] ) ? $GLOBALS['wp_filter']['the_content'] : null;
		$original_saved = isset( $bbp->filters->wp_filter['the_content'] ) ? $bbp->filters->wp_filter['the_content'] : null;
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$original_query = $GLOBALS['wp_query'];

		unset( $GLOBALS['wp_filter']['the_content'], $bbp->filters->wp_filter['the_content'] );

		try {
			$GLOBALS['wp_query'] = new WP_Query();
			bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );
			bbp_template_include_theme_compat( '/original-template.php' );
			bbp_restore_all_filters( 'the_content' );

			$this->assertFalse( has_filter( 'the_content', 'bbp_theme_compat_embed_content' ) );
		} finally {
			if ( null !== $original_hook ) {
				$GLOBALS['wp_filter']['the_content'] = $original_hook;
			} else {
				unset( $GLOBALS['wp_filter']['the_content'] );
			}

			if ( null !== $original_saved ) {
				$bbp->filters->wp_filter['the_content'] = $original_saved;
			} else {
				unset( $bbp->filters->wp_filter['the_content'] );
			}

			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers BBP_Theme_Compat
	 */
	public function test_theme_compat_package_exposes_registered_properties() {
		$theme = new BBP_Theme_Compat(
			array(
				'id'      => 'test',
				'name'    => 'Test Theme',
				'version' => '1.0',
				'dir'     => '/tmp/test-theme',
				'url'     => 'https://example.org/test-theme',
			)
		);

		$this->assertSame( 'test', $theme->id );
		$this->assertSame( 'Test Theme', $theme->name );
		$this->assertSame( '/tmp/test-theme', $theme->get_dir() );
		$this->assertSame( '', $theme->missing );

		$theme->version = '2.0';
		$this->assertSame( '2.0', $theme->version );
	}

	/**
	 * @covers ::bbp_get_current_template_pack
	 * @covers ::bbp_get_theme_compat_id
	 * @covers ::bbp_get_theme_compat_name
	 * @covers ::bbp_get_theme_compat_version
	 * @covers ::bbp_get_theme_compat_dir
	 * @covers ::bbp_get_theme_compat_url
	 */
	public function test_theme_compat_package_accessors_and_filter() {
		$bbp            = bbpress();
		$original_theme = isset( $bbp->theme_compat->theme ) ? $bbp->theme_compat->theme : null;
		$theme          = new BBP_Theme_Compat(
			array(
				'id'      => 'test',
				'name'    => 'Test Theme',
				'version' => '1.0',
				'dir'     => '/tmp/test-theme',
				'url'     => 'https://example.org/test-theme',
			)
		);
		$filter         = function() {
			return 'filtered';
		};
		$invalid_pack   = function() {
			return array( 'invalid' );
		};

		try {
			unset( $bbp->theme_compat->theme );
			$this->assertInstanceOf( 'BBP_Theme_Compat', bbp_get_current_template_pack() );

			$bbp->theme_compat->theme = $theme;
			$this->assertSame( $theme, bbp_get_current_template_pack() );
			$this->assertSame( 'test', bbp_get_theme_compat_id() );
			$this->assertSame( 'Test Theme', bbp_get_theme_compat_name() );
			$this->assertSame( '1.0', bbp_get_theme_compat_version() );
			$this->assertSame( '/tmp/test-theme', bbp_get_theme_compat_dir() );
			$this->assertSame( 'https://example.org/test-theme', bbp_get_theme_compat_url() );

			add_filter( 'bbp_get_theme_compat_id', $filter );
			$this->assertSame( 'filtered', bbp_get_theme_compat_id() );

			add_filter( 'bbp_get_current_template_pack', $invalid_pack );
			$this->assertSame( $theme, bbp_get_current_template_pack() );
		} finally {
			remove_filter( 'bbp_get_current_template_pack', $invalid_pack );
			remove_filter( 'bbp_get_theme_compat_id', $filter );
			$bbp->theme_compat->theme = $original_theme;
		}
	}

	/**
	 * @covers ::bbp_get_theme_compat_page_content
	 * @ticket 3794
	 */
	public function test_theme_compat_page_content_handles_invalid_filter_result() {
		$page   = get_post( $this->factory->post->create( array( 'post_type' => 'page', 'post_content' => 'Page content' ) ) );
		$filter = function() {
			return array( 'invalid' );
		};

		add_filter( 'the_content', $filter, PHP_INT_MAX );
		try {
			$this->assertSame( '', bbp_get_theme_compat_page_content( $page ) );
		} finally {
			remove_filter( 'the_content', $filter, PHP_INT_MAX );
		}
	}

	/**
	 * @covers BBP_Default::enqueue_styles
	 * @covers BBP_Default::enqueue_scripts
	 * @ticket 3794
	 */
	public function test_default_assets_skip_invalid_filter_rows() {
		if ( ! class_exists( 'BBP_Default' ) ) {
			require_once bbpress()->themes_dir . 'default/bbpress-functions.php';
		}

		$filter = function() {
			return array(
				'broken'  => array(
					'file'         => array( 'invalid' ),
					'dependencies' => array( 'jquery', array( 'invalid' ) ),
				),
				'missing' => false,
			);
		};
		$theme  = ( new ReflectionClass( 'BBP_Default' ) )->newInstanceWithoutConstructor();

		add_filter( 'bbp_default_styles', $filter );
		add_filter( 'bbp_default_scripts', $filter );
		try {
			$theme->enqueue_styles();
			$theme->enqueue_scripts();
			$this->assertFalse( wp_style_is( 'broken', 'enqueued' ) );
			$this->assertFalse( wp_script_is( 'broken', 'enqueued' ) );
		} finally {
			remove_filter( 'bbp_default_styles', $filter );
			remove_filter( 'bbp_default_scripts', $filter );
		}
	}

	/**
	 * @covers ::bbp_register_theme_package
	 * @covers ::bbp_setup_theme_compat
	 */
	public function test_theme_packages_register_override_and_activate() {
		$bbp               = bbpress();
		$original_packages = $bbp->theme_compat->packages;
		$original_theme    = isset( $bbp->theme_compat->theme ) ? $bbp->theme_compat->theme : null;
		$first             = new BBP_Theme_Compat( array( 'id' => 'test', 'dir' => '/tmp/first' ) );
		$second            = new BBP_Theme_Compat( array( 'id' => 'test', 'dir' => '/tmp/second' ) );

		try {
			unset( $bbp->theme_compat->theme );
			$bbp->theme_compat->packages = array();

			bbp_register_theme_package( 'invalid' );
			$this->assertSame( array(), $bbp->theme_compat->packages );

			bbp_register_theme_package( $first );
			bbp_register_theme_package( $second, false );
			$this->assertSame( $first, $bbp->theme_compat->packages['test'] );

			bbp_register_theme_package( $second );
			$this->assertSame( $second, $bbp->theme_compat->packages['test'] );

			bbp_setup_theme_compat( 'missing' );
			$this->assertFalse( isset( $bbp->theme_compat->theme ) );

			bbp_setup_theme_compat( 'test' );
			$this->assertSame( $second, $bbp->theme_compat->theme );
			$this->assertSame( 10, has_filter( 'bbp_template_stack', array( $second, 'get_dir' ) ) );

			bbp_setup_theme_compat( 'missing' );
			$this->assertSame( $second, $bbp->theme_compat->theme );
		} finally {
			bbp_deregister_template_stack( array( $second, 'get_dir' ) );
			$bbp->theme_compat->packages = $original_packages;
			$bbp->theme_compat->theme    = $original_theme;
		}
	}

	/**
	 * @covers ::bbp_is_theme_compat_active
	 * @covers ::bbp_set_theme_compat_active
	 * @covers ::bbp_set_theme_compat_templates
	 * @covers ::bbp_set_theme_compat_template
	 * @covers ::bbp_set_theme_compat_original_template
	 * @covers ::bbp_is_theme_compat_original_template
	 */
	public function test_theme_compat_state_helpers() {
		$compat                = bbpress()->theme_compat;
		$had_templates         = property_exists( $compat, 'templates' );
		$had_template          = property_exists( $compat, 'template' );
		$had_original_template = property_exists( $compat, 'original_template' );
		$original_templates    = $had_templates ? $compat->templates : null;
		$original_template     = $had_template ? $compat->template : null;
		$original_original     = $had_original_template ? $compat->original_template : null;

		try {
			$this->assertFalse( bbp_set_theme_compat_active( false ) );
			$this->assertFalse( bbp_is_theme_compat_active() );
			$this->assertTrue( bbp_set_theme_compat_active() );
			$this->assertTrue( bbp_is_theme_compat_active() );

			$this->assertSame( array( 'single.php', 'index.php' ), bbp_set_theme_compat_templates( array( 'single.php', 'index.php' ) ) );
			$this->assertSame( 'single.php', bbp_set_theme_compat_template( 'single.php' ) );
			$this->assertSame( '/themes/original.php', bbp_set_theme_compat_original_template( '/themes/original.php' ) );
			$this->assertTrue( bbp_is_theme_compat_original_template( '/themes/original.php' ) );
			$this->assertFalse( bbp_is_theme_compat_original_template( '/themes/other.php' ) );
			bbp_set_theme_compat_original_template( '' );
			$this->assertFalse( bbp_is_theme_compat_original_template( '' ) );
		} finally {
			if ( $had_templates ) {
				bbp_set_theme_compat_templates( $original_templates );
			} else {
				unset( $compat->templates );
			}

			if ( $had_template ) {
				bbp_set_theme_compat_template( $original_template );
			} else {
				unset( $compat->template );
			}

			if ( $had_original_template ) {
				bbp_set_theme_compat_original_template( $original_original );
			} else {
				unset( $compat->original_template );
			}
		}
	}

	/**
	 * @covers ::bbp_do_not_redirect_edits
	 * @covers ::bbp_do_not_redirect_paginations
	 * @covers ::bbp_do_not_redirect_subscription_unsubscribes
	 */
	public function test_theme_compat_redirect_helpers_only_cancel_matching_pretty_urls() {
		$wp_query       = bbp_get_wp_query();
		$original_query = $wp_query->query;
		$original_state = get_query_var( 'bbp_subscription_unsubscribe' );
		$redirect       = 'https://example.org/canonical';

		add_filter( 'bbp_pretty_urls', '__return_false' );
		add_filter( 'bbp_is_edit', '__return_true' );
		$this->assertSame( $redirect, bbp_do_not_redirect_edits( $redirect ) );
		remove_filter( 'bbp_pretty_urls', '__return_false' );

		add_filter( 'bbp_pretty_urls', '__return_true' );
		try {
			$this->assertSame( '', bbp_do_not_redirect_edits( $redirect ) );
			remove_filter( 'bbp_is_edit', '__return_true' );
			$this->assertSame( $redirect, bbp_do_not_redirect_edits( $redirect ) );

			$wp_query->query['paged'] = 1;
			add_filter( 'bbp_is_single_topic', '__return_true' );
			$this->assertSame( $redirect, bbp_do_not_redirect_paginations( $redirect ) );

			$wp_query->query['paged'] = 2;
			$this->assertSame( '', bbp_do_not_redirect_paginations( $redirect ) );
			remove_filter( 'bbp_is_single_topic', '__return_true' );
			$this->assertSame( $redirect, bbp_do_not_redirect_paginations( $redirect ) );

			foreach ( array( 'bbp_is_single_forum', 'bbp_is_single_reply' ) as $filter ) {
				add_filter( $filter, '__return_true' );
				$this->assertSame( '', bbp_do_not_redirect_paginations( $redirect ) );
				remove_filter( $filter, '__return_true' );
			}

			$this->assertSame( $redirect, bbp_do_not_redirect_subscription_unsubscribes( $redirect ) );
			set_query_var( 'bbp_subscription_unsubscribe', 'confirm' );
			$this->assertSame( '', bbp_do_not_redirect_subscription_unsubscribes( $redirect ) );
		} finally {
			remove_filter( 'bbp_pretty_urls', '__return_true' );
			remove_filter( 'bbp_is_edit', '__return_true' );
			remove_filter( 'bbp_is_single_topic', '__return_true' );
			remove_filter( 'bbp_is_single_forum', '__return_true' );
			remove_filter( 'bbp_is_single_reply', '__return_true' );
			$wp_query->query = $original_query;
			set_query_var( 'bbp_subscription_unsubscribe', $original_state );
		}
	}

	/**
	 * @covers ::bbp_remove_all_filters
	 * @covers ::bbp_restore_all_filters
	 */
	public function test_theme_compat_whole_filter_backup_and_restore() {
		$tag      = 'bbp_test_theme_compat_whole_filters';
		$first    = function( $value ) {
			return $value . 'first-';
		};
		$second   = function( $value ) {
			return $value . 'second';
		};
		$priority = 20;

		add_filter( $tag, $first, 10 );
		add_filter( $tag, $second, $priority );

		try {
			$this->assertTrue( bbp_remove_all_filters( $tag ) );
			$this->assertFalse( has_filter( $tag ) );
			$this->assertTrue( bbp_restore_all_filters( $tag ) );
			$this->assertSame( 10, has_filter( $tag, $first ) );
			$this->assertSame( $priority, has_filter( $tag, $second ) );
			$this->assertSame( 'first-second', apply_filters( $tag, '' ) );
		} finally {
			remove_all_filters( $tag );
		}
	}

	/**
	 * @covers ::bbp_force_comment_status
	 * @covers ::bbp_remove_adjacent_posts
	 */
	public function test_theme_compat_wordpress_integration_helpers() {
		$post_id  = self::factory()->post->create();
		$forum_id = $this->factory->forum->create();

		$this->assertTrue( bbp_force_comment_status( true, $post_id ) );
		$this->assertFalse( bbp_force_comment_status( true, $forum_id ) );

		$filter = function( $open, $original, $filtered_post_id, $post_type ) use ( $forum_id ) {
			$this->assertFalse( $open );
			$this->assertTrue( $original );
			$this->assertSame( $forum_id, $filtered_post_id );
			$this->assertSame( bbp_get_forum_post_type(), $post_type );

			return true;
		};

		add_filter( 'bbp_force_comment_status', $filter, 10, 4 );
		$this->assertTrue( bbp_force_comment_status( true, $forum_id ) );
		remove_filter( 'bbp_force_comment_status', $filter, 10 );

		add_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
		add_filter( 'is_bbpress', '__return_false' );
		bbp_remove_adjacent_posts();
		$this->assertSame( 10, has_action( 'wp_head', 'adjacent_posts_rel_link_wp_head' ) );
		$this->assertFalse( has_filter( 'get_next_post_where', 'bbp_filter_adjacent_post_where' ) );
		$this->assertFalse( has_filter( 'get_previous_post_where', 'bbp_filter_adjacent_post_where' ) );
		$this->assertFalse( has_filter( 'next_post_link', '__return_empty_string' ) );
		$this->assertFalse( has_filter( 'previous_post_link', '__return_empty_string' ) );
		$this->assertFalse( has_filter( 'next_post_rel_link', '__return_empty_string' ) );
		$this->assertFalse( has_filter( 'previous_post_rel_link', '__return_empty_string' ) );
		remove_filter( 'is_bbpress', '__return_false' );

		add_filter( 'is_bbpress', '__return_true' );
		bbp_remove_adjacent_posts();
		$this->assertFalse( has_action( 'wp_head', 'adjacent_posts_rel_link_wp_head' ) );
		$this->assertSame( 10, has_filter( 'get_next_post_where', 'bbp_filter_adjacent_post_where' ) );
		$this->assertSame( 10, has_filter( 'get_previous_post_where', 'bbp_filter_adjacent_post_where' ) );
		$this->assertSame( 10, has_filter( 'next_post_link', '__return_empty_string' ) );
		$this->assertSame( 10, has_filter( 'previous_post_link', '__return_empty_string' ) );
		$this->assertSame( 10, has_filter( 'next_post_rel_link', '__return_empty_string' ) );
		$this->assertSame( 10, has_filter( 'previous_post_rel_link', '__return_empty_string' ) );
		remove_filter( 'is_bbpress', '__return_true' );
		remove_filter( 'get_next_post_where', 'bbp_filter_adjacent_post_where', 10 );
		remove_filter( 'get_previous_post_where', 'bbp_filter_adjacent_post_where', 10 );
		remove_filter( 'next_post_link', '__return_empty_string', 10 );
		remove_filter( 'previous_post_link', '__return_empty_string', 10 );
		remove_filter( 'next_post_rel_link', '__return_empty_string', 10 );
		remove_filter( 'previous_post_rel_link', '__return_empty_string', 10 );
		add_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
	}

	/**
	 * @covers ::bbp_remove_adjacent_posts
	 */
	public function test_remove_adjacent_posts_disables_wordpress_post_navigation() {
		$forum_id   = $this->factory->forum->create();
		$previous   = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_date' => '2020-01-01 12:00:00', 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$current_id = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_date' => '2021-01-01 12:00:00', 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$next       = $this->factory->topic->create( array( 'post_parent' => $forum_id, 'post_date' => '2022-01-01 12:00:00', 'topic_meta' => array( 'forum_id' => $forum_id ) ) );
		$override   = function() {
			return 'overridden link';
		};

		$this->go_to_without_reregistering_blocks( get_permalink( $current_id ) );
		try {
			$this->assertTrue( is_bbpress() );
			bbp_template_redirect();
			$this->assertSame( '', get_previous_post() );
			$this->assertSame( '', get_next_post() );

			bbp_template_include_theme_compat( '/original-template.php' );
			$this->assertSame( bbp_get_empty_datetime(), $GLOBALS['post']->post_date );
			$this->assertSame( '', get_previous_post() );
			$this->assertSame( '', get_next_post() );
			$this->assertSame( '', get_previous_post_link() );
			$this->assertSame( '', get_next_post_link() );
			$this->assertNull( get_adjacent_post_rel_link( '%title', false, '', true ) );
			$this->assertNull( get_adjacent_post_rel_link( '%title', false, '', false ) );
			$this->assertStringNotContainsString( get_permalink( $previous ), do_blocks( '<!-- wp:post-navigation-link {"type":"previous","showTitle":true} /-->' ) );
			$this->assertStringNotContainsString( get_permalink( $next ), do_blocks( '<!-- wp:post-navigation-link {"type":"next","showTitle":true} /-->' ) );

			add_filter( 'previous_post_link', $override, 20 );
			$this->assertSame( 'overridden link', get_previous_post_link() );
			remove_filter( 'previous_post_link', $override, 20 );
		} finally {
			remove_filter( 'get_next_post_where', 'bbp_filter_adjacent_post_where', 10 );
			remove_filter( 'get_previous_post_where', 'bbp_filter_adjacent_post_where', 10 );
			remove_filter( 'next_post_link', '__return_empty_string', 10 );
			remove_filter( 'previous_post_link', '__return_empty_string', 10 );
			remove_filter( 'next_post_rel_link', '__return_empty_string', 10 );
			remove_filter( 'previous_post_rel_link', '__return_empty_string', 10 );
			bbp_set_theme_compat_active( false );
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * @covers ::bbp_remove_adjacent_posts
	 */
	public function test_remove_adjacent_posts_preserves_other_post_navigation() {
		$previous = self::factory()->post->create( array( 'post_date' => '2020-01-01 12:00:00' ) );
		$current  = self::factory()->post->create( array( 'post_date' => '2021-01-01 12:00:00' ) );

		$this->go_to_without_reregistering_blocks( get_permalink( $current ) );
		try {
			$this->assertFalse( is_bbpress() );
			bbp_remove_adjacent_posts();
			$this->assertStringContainsString( get_permalink( $previous ), get_previous_post_link() );
			$this->assertStringContainsString( get_permalink( $previous ), get_adjacent_post_rel_link() );
			$this->assertStringContainsString( get_permalink( $previous ), do_blocks( '<!-- wp:post-navigation-link {"type":"previous","showTitle":true} /-->' ) );
		} finally {
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * Go to a URL without registering bbPress blocks again.
	 *
	 * @param string $url URL to visit.
	 */
	private function go_to_without_reregistering_blocks( $url ) {
		remove_action( 'bbp_register', 'bbp_register_blocks', 10 );
		try {
			$this->go_to( $url );
		} finally {
			add_action( 'bbp_register', 'bbp_register_blocks', 10 );
		}
	}

	/**
	 * @ticket 3219
	 * @covers ::bbp_is_embed
	 * @covers ::bbp_template_include
	 */
	public function test_bbpress_embed_requests_keep_wordpress_template() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$reply_id = $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);

		try {
			foreach ( array( $forum_id, $topic_id, $reply_id ) as $post_id ) {
				$embed_url = get_post_embed_url( $post_id );
				$this->assertNotFalse( $embed_url );
				$this->go_to_without_reregistering_blocks( $embed_url );

				$this->assertTrue( is_embed() );
				$this->assertTrue( bbp_is_embed() );
				$this->assertSame( $post_id, get_queried_object_id() );
				$wp_template = get_embed_template();
				$this->assertFileExists( $wp_template );
				$this->assertSame( $wp_template, bbp_template_include( $wp_template ) );
				$this->assertSame( $post_id, get_queried_object_id() );

				ob_start();
				include $wp_template;
				$html = ob_get_clean();
				$this->assertStringContainsString( 'class="wp-embed', $html );
				$this->assertStringNotContainsString( 'id="bbpress-forums"', $html );
			}
		} finally {
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * @covers ::bbp_theme_compat_reset_post
	 * @covers ::bbp_get_theme_compat_excerpt
	 * @ticket 3431
	 */
	public function test_theme_compat_reset_post_uses_content_for_requested_excerpt() {
		$content = '<div class="bbpress">Generated bbPress content</div>';
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

		$GLOBALS['wp_query'] = new WP_Query();
		$GLOBALS['wp_query']->post = get_post( $this->factory->post->create( array( 'post_excerpt' => '' ) ) );

		try {
			bbp_theme_compat_reset_post(
				array(
					'post_content' => $content,
				)
			);

			$this->assertSame( '', $GLOBALS['post']->post_excerpt );
			$this->assertFalse( has_excerpt() );
			$this->assertSame( $content, get_the_excerpt() );

			bbp_set_theme_compat_active( false );
			$this->assertSame( 'Generated bbPress content', get_the_excerpt() );
		} finally {
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers ::bbp_get_theme_compat_excerpt
	 * @ticket 3431
	 */
	public function test_theme_compat_excerpt_does_not_replace_other_posts() {
		$other_id = $this->factory->post->create(
			array(
				'post_content' => '<p>Other post content</p>',
				'post_excerpt' => '',
			)
		);

		bbp_theme_compat_reset_post(
			array(
				'post_content' => 'Generated bbPress content',
			)
		);

		$this->assertSame( 'Other post content', get_the_excerpt( $other_id ) );
	}

	/**
	 * @covers ::bbp_get_theme_compat_excerpt
	 * @ticket 3784
	 */
	public function test_theme_compat_excerpt_accepts_one_filter_argument() {
		bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );

		$this->assertSame( 'Existing excerpt', apply_filters( 'get_the_excerpt', 'Existing excerpt' ) );
		$this->assertSame( '', bbp_get_theme_compat_excerpt( '' ) );
	}

	/**
	 * @ticket 3431
	 */
	public function test_theme_compat_excerpt_does_not_replace_swapped_query_post() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$other_post     = get_post( $this->factory->post->create(
			array(
				'post_content' => '<p>Other post content</p>',
				'post_excerpt' => '',
			)
		) );

		$GLOBALS['wp_query'] = new WP_Query();

		try {
			bbp_theme_compat_reset_post(
				array(
					'post_content' => '<div class="bbpress">Generated bbPress content</div>',
				)
			);

			$GLOBALS['wp_query']       = new WP_Query();
			$GLOBALS['wp_query']->post = $other_post;
			$GLOBALS['post']           = $other_post;

			$this->assertSame( 'Other post content', get_the_excerpt() );
		} finally {
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @ticket 3431
	 */
	public function test_theme_compat_reset_post_preserves_explicit_excerpt() {
		bbp_theme_compat_reset_post(
			array(
				'post_content' => 'Generated bbPress content',
				'post_excerpt' => 'Explicit excerpt',
			)
		);

		$this->assertSame( 'Explicit excerpt', get_the_excerpt() );
	}

	/**
	 * @covers ::bbp_theme_compat_reset_post
	 * @ticket 3794
	 */
	public function test_theme_compat_reset_post_ignores_missing_query() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

		$GLOBALS['wp_query'] = null;

		try {
			bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );

			$this->assertNull( $GLOBALS['wp_query'] );
			$this->assertSame( $original_post, $GLOBALS['post'] );
		} finally {
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers ::bbp_theme_compat_reset_post
	 * @ticket 3794
	 */
	public function test_theme_compat_reset_post_ignores_non_post_query_row() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$query          = new WP_Query();
		$query->post    = array( 'post_title' => 'Invalid row' );

		$GLOBALS['wp_query'] = $query;

		try {
			bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );

			$this->assertInstanceOf( 'WP_Post', $query->post );
			$this->assertSame( 'Generated bbPress content', $query->post->post_content );
		} finally {
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers ::bbp_theme_compat_reset_post
	 * @ticket 3794
	 */
	public function test_theme_compat_reset_post_rejects_malformed_filtered_args() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$query          = new WP_Query();

		$GLOBALS['wp_query'] = $query;

		$filter = function() {
			return 'Invalid post arguments';
		};
		add_filter( 'bbp_after_theme_compat_reset_post_parse_args', $filter );

		try {
			bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );

			$this->assertSame( $query, $GLOBALS['wp_query'] );
			$this->assertNull( $query->post );
			$this->assertSame( $original_post, $GLOBALS['post'] );
		} finally {
			remove_filter( 'bbp_after_theme_compat_reset_post_parse_args', $filter );
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers ::bbp_theme_compat_reset_post
	 * @ticket 3794
	 */
	public function test_theme_compat_reset_post_normalizes_filtered_query_flags() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$query          = new WP_Query();

		$GLOBALS['wp_query'] = $query;

		$filter = function( $args ) {
			$args['is_page']   = '1';
			$args['is_single'] = array();
			return $args;
		};
		add_filter( 'bbp_after_theme_compat_reset_post_parse_args', $filter );

		try {
			bbp_theme_compat_reset_post( array( 'post_content' => 'Generated bbPress content' ) );

			$this->assertTrue( $query->is_page );
			$this->assertFalse( $query->is_single );
			$this->assertFalse( $query->is_singular );
		} finally {
			remove_filter( 'bbp_after_theme_compat_reset_post_parse_args', $filter );
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;
		}
	}

	/**
	 * @covers ::bbp_get_theme_canvas_template
	 */
	public function test_theme_canvas_ignores_non_string_candidates() {
		$compat            = bbpress()->theme_compat;
		$compat->templates = array( 'stored.php', array( 'invalid' ), '' );
		$hierarchy         = static function() {
			return array( 'hierarchy.php', array( 'invalid' ) );
		};
		$filtered          = static function( $templates ) {
			$templates[] = 'filtered.php';
			$templates[] = false;
			return $templates;
		};

		add_filter( 'bbp_get_theme_compat_template_hierarchy', $hierarchy );
		add_filter( 'bbp_get_bbpress_template', $filtered );

		try {
			bbp_get_theme_canvas_template();
			$this->assertSame( array( 'stored.php', 'hierarchy.php', 'filtered.php' ), $compat->templates );
		} finally {
			remove_filter( 'bbp_get_theme_compat_template_hierarchy', $hierarchy );
			remove_filter( 'bbp_get_bbpress_template', $filtered );
		}
	}

	/**
	 * @covers ::bbp_get_theme_canvas_template
	 * @covers ::bbp_template_include_theme_compat
	 * @ticket 3487
	 */
	public function test_block_theme_compat_uses_post_content_template() {
		global $_wp_current_template_content;

		$original_query  = $GLOBALS['wp_query'];
		$original_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$content         = '<div class="bbpress">Generated bbPress content</div>';
		$archive_content = 'Original archive topic content';
		$archive_post_id = $this->factory->post->create( array( 'post_content' => $archive_content ) );

		remove_theme_support( 'block-templates' );
		switch_theme( 'bbp-block-theme' );
		wp_enable_block_templates();

		try {
			$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $archive_post_id ) );
			$GLOBALS['wp_query']->the_post();

			locate_block_template( '', 'archive', array( 'archive.php', 'index.php' ) );
			$this->assertStringContainsString( 'wp:post-excerpt', $_wp_current_template_content );

			bbp_theme_compat_reset_post( array( 'post_content' => $content ) );
			$template = bbp_template_include_theme_compat( '/original-template.php' );
			$html     = get_the_block_template_html();

			$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', $template );
			$this->assertStringContainsString( 'wp:post-content', $_wp_current_template_content );
			$this->assertStringNotContainsString( 'wp:post-excerpt', $_wp_current_template_content );
			$this->assertStringContainsString( $content, $html );
			$this->assertStringNotContainsString( $archive_content, $html );
		} finally {
			bbp_restore_all_filters( 'the_content' );
			bbp_set_theme_compat_active( false );
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;

			if ( ( $original_query instanceof WP_Query ) && ( $original_post instanceof WP_Post ) ) {
				$original_query->setup_postdata( $original_post );
			}
		}
	}

	/**
	 * @ticket 3229
	 *
	 * @covers ::bbp_template_include_theme_compat
	 */
	public function test_subscription_unsubscribe_uses_block_theme_template_parts() {
		$original_query = $GLOBALS['wp_query'];
		$original_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$ambient_id     = $this->factory->post->create();

		remove_theme_support( 'block-templates' );
		switch_theme( 'bbp-block-theme' );
		wp_enable_block_templates();

		$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $ambient_id ) );
		$GLOBALS['wp_query']->the_post();
		set_query_var( 'bbp_subscription_unsubscribe', 'confirm' );
		bbp_set_template_included( '/theme/single-forum.php' );
		add_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10, 6 );

		try {
			$template = bbp_template_include_theme_compat( '/theme/single-forum.php' );
			$html     = get_the_block_template_html();

			$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', $template );
			$this->assertFalse( bbp_is_template_included() );
			$this->assertSame( 'Confirm Unsubscribe', get_the_title() );
			$this->assertStringContainsString( 'Do you want to unsubscribe from these emails?', $html );
			$this->assertStringContainsString( 'name="List-Unsubscribe" value="One-Click"', $html );
		} finally {
			remove_action( 'bbp_locate_template', array( $this, 'load_located_template' ), 10 );
			bbp_restore_all_filters( 'the_content' );
			bbp_set_theme_compat_active( false );
			bbp_set_template_included( false );
			$GLOBALS['wp_query'] = $original_query;
			$GLOBALS['post']     = $original_post;

			if ( ( $original_query instanceof WP_Query ) && ( $original_post instanceof WP_Post ) ) {
				$original_query->setup_postdata( $original_post );
			}
		}
	}

	/**
	 * @covers ::bbp_get_theme_canvas_template
	 * @ticket 3487
	 */
	public function test_block_theme_compat_preserves_query_specific_template() {
		global $_wp_current_template_content;

		remove_theme_support( 'block-templates' );
		switch_theme( 'bbp-block-theme' );
		wp_enable_block_templates();

		bbp_set_theme_compat_templates( array( 'single-forum.php' ) );

		$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', $this->get_theme_compat_template() );
		$this->assertStringContainsString( 'wp:bbpress/single-forum', $_wp_current_template_content );
		$this->assertStringNotContainsString( 'wp:post-content', $_wp_current_template_content );
	}

	/**
	 * @covers ::bbp_template_include_theme_compat
	 * @ticket 3487
	 * @dataProvider get_theme_compat_template_cases
	 *
	 * @param string $theme                   Theme stylesheet.
	 * @param bool   $supports_block_templates Whether the theme supports block templates.
	 * @param bool   $is_block_theme           Whether the theme is a Block Theme.
	 * @param string $expected_template        Expected template path, relative to the test theme root.
	 */
	public function test_theme_compat_template_selection( $theme, $supports_block_templates, $is_block_theme, $expected_template ) {
		remove_theme_support( 'block-templates' );
		switch_theme( $theme );
		wp_enable_block_templates();

		$this->assertSame( $supports_block_templates, current_theme_supports( 'block-templates' ) );
		$this->assertSame( $is_block_theme, wp_is_block_theme() );
		$this->assertSame(
			':canvas' === $expected_template
				? ABSPATH . WPINC . '/template-canvas.php'
				: $this->theme_root . '/' . $expected_template,
			$this->get_theme_compat_template()
		);
	}

	/**
	 * A root page's shortcode must run even when a bbPress post is ambient.
	 *
	 * @covers ::bbp_get_theme_compat_page_content
	 * @covers ::bbp_template_include_theme_compat
	 * @dataProvider get_root_page_content_cases
	 *
	 * @param string $post_type      Ambient bbPress post type.
	 * @param string $archive_filter Archive condition to enable.
	 */
	public function test_root_page_content_runs_shortcodes( $post_type, $archive_filter ) {
		$old_permalinks  = get_option( 'permalink_structure' );
		$old_post        = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$old_query_post  = isset( $GLOBALS['wp_query']->post ) ? $GLOBALS['wp_query']->post : null;
		$old_query_posts = isset( $GLOBALS['wp_query']->posts ) ? $GLOBALS['wp_query']->posts : array();
		$root_slug       = ( bbp_get_forum_post_type() === $post_type ) ? bbp_get_root_slug() : bbp_get_topic_archive_slug();
		$page_id         = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => $root_slug,
				'post_content' => '[bbp-stats] [bbp_content_probe]',
			)
		);
		$ambient_id      = $this->factory->post->create( array( 'post_type' => $post_type ) );
		$render          = function( $output ) {
			return $output . 'root-page-bbpress-ran';
		};

		update_option( 'permalink_structure', '/%postname%/' );
		add_filter( $archive_filter, '__return_true' );
		add_filter( 'bbp_display_shortcode', $render );
		add_shortcode( 'bbp_content_probe', function() {
			return sprintf( 'root-page-shortcode-ran-%d-%d', get_the_ID(), $GLOBALS['id'] );
		} );

		try {
			$GLOBALS['post'] = get_post( $ambient_id );
			$GLOBALS['wp_query']->post  = $GLOBALS['post'];
			$GLOBALS['wp_query']->posts = array( $GLOBALS['post'] );
			$GLOBALS['wp_query']->setup_postdata( $GLOBALS['post'] );
			$content = bbp_get_theme_compat_page_content( get_post( $page_id ) );

			$this->assertSame( $ambient_id, $GLOBALS['post']->ID );
			$this->assertSame( $ambient_id, $GLOBALS['wp_query']->post->ID );
			$this->assertSame( $ambient_id, $GLOBALS['id'] );
			$this->assertStringContainsString( 'root-page-bbpress-ran', $content );
			$this->assertStringContainsString( "root-page-shortcode-ran-{$page_id}-{$page_id}", $content );

			bbp_template_include_theme_compat( '/original-template.php' );

			$this->assertSame( $page_id, $GLOBALS['post']->ID );
			$this->assertStringContainsString( "root-page-shortcode-ran-{$page_id}-{$page_id}", $GLOBALS['post']->post_content );
		} finally {
			remove_shortcode( 'bbp_content_probe' );
			remove_filter( 'bbp_display_shortcode', $render );
			remove_filter( $archive_filter, '__return_true' );
			update_option( 'permalink_structure', $old_permalinks );
			$GLOBALS['post'] = $old_post;
			$GLOBALS['wp_query']->post  = $old_query_post;
			$GLOBALS['wp_query']->posts = $old_query_posts;
		}
	}

	/**
	 * Root page cases for forum and topic archives.
	 *
	 * @return array[] Root page cases.
	 */
	public function get_root_page_content_cases() {
		return array(
			'forum archive' => array( bbp_get_forum_post_type(), 'bbp_is_forum_archive' ),
			'topic archive' => array( bbp_get_topic_post_type(), 'bbp_is_topic_archive' ),
		);
	}

	/**
	 * A root page's bbPress block and following shortcode must both run.
	 *
	 * @dataProvider get_root_page_content_cases
	 *
	 * @param string $post_type      Ambient bbPress post type.
	 * @param string $archive_filter Archive condition to enable.
	 */
	public function test_root_page_content_runs_bbpress_blocks( $post_type, $archive_filter ) {
		$old_permalinks  = get_option( 'permalink_structure' );
		$old_post        = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$old_query_post  = isset( $GLOBALS['wp_query']->post ) ? $GLOBALS['wp_query']->post : null;
		$old_query_posts = isset( $GLOBALS['wp_query']->posts ) ? $GLOBALS['wp_query']->posts : array();
		$root_slug       = ( bbp_get_forum_post_type() === $post_type ) ? bbp_get_root_slug() : bbp_get_topic_archive_slug();
		$page_id         = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => $root_slug,
				'post_content' => '<!-- wp:bbpress/stats /--> [bbp_content_probe]',
			)
		);
		$ambient_id      = $this->factory->post->create( array( 'post_type' => $post_type ) );
		$render          = function( $output ) {
			return $output . 'root-block-bbpress-ran';
		};

		update_option( 'permalink_structure', '/%postname%/' );
		add_filter( $archive_filter, '__return_true' );
		add_filter( 'bbp_display_shortcode', $render );
		add_shortcode( 'bbp_content_probe', function() {
			return sprintf( 'root-block-shortcode-ran-%d-%d', get_the_ID(), $GLOBALS['id'] );
		} );

		try {
			$GLOBALS['post'] = get_post( $ambient_id );
			$GLOBALS['wp_query']->post  = $GLOBALS['post'];
			$GLOBALS['wp_query']->posts = array( $GLOBALS['post'] );
			$GLOBALS['wp_query']->setup_postdata( $GLOBALS['post'] );
			$content = bbp_get_theme_compat_page_content( get_post( $page_id ) );

			$this->assertSame( $ambient_id, $GLOBALS['post']->ID );
			$this->assertSame( $ambient_id, $GLOBALS['wp_query']->post->ID );
			$this->assertSame( $ambient_id, $GLOBALS['id'] );
			$this->assertStringContainsString( 'root-block-bbpress-ran', $content );
			$this->assertStringContainsString( "root-block-shortcode-ran-{$page_id}-{$page_id}", $content );
		} finally {
			remove_shortcode( 'bbp_content_probe' );
			remove_filter( 'bbp_display_shortcode', $render );
			remove_filter( $archive_filter, '__return_true' );
			update_option( 'permalink_structure', $old_permalinks );
			$GLOBALS['post'] = $old_post;
			$GLOBALS['wp_query']->post  = $old_query_post;
			$GLOBALS['wp_query']->posts = $old_query_posts;
		}
	}

	/**
	 * Root page filtering must restore post data when a content filter throws.
	 */
	public function test_root_page_content_restores_post_data_after_exception() {
		$page_id    = $this->factory->post->create( array( 'post_type' => 'page' ) );
		$ambient_id = $this->factory->forum->create();
		$old_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$old_query  = $GLOBALS['wp_query']->post;
		$throw      = function() {
			throw new RuntimeException( 'Stop filtering root page content.' );
		};

		$GLOBALS['post']          = get_post( $ambient_id );
		$GLOBALS['wp_query']->post = $GLOBALS['post'];
		$GLOBALS['wp_query']->setup_postdata( $GLOBALS['post'] );
		add_filter( 'the_content', $throw, 1 );

		try {
			bbp_get_theme_compat_page_content( get_post( $page_id ) );
			$this->fail( 'The content filter did not throw.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Stop filtering root page content.', $exception->getMessage() );
			$this->assertSame( $ambient_id, $GLOBALS['post']->ID );
			$this->assertSame( $ambient_id, $GLOBALS['wp_query']->post->ID );
			$this->assertSame( $ambient_id, $GLOBALS['id'] );
		} finally {
			remove_filter( 'the_content', $throw, 1 );
			$GLOBALS['post']          = $old_post;
			$GLOBALS['wp_query']->post = $old_query;
		}
	}

	/**
	 * Theme compatibility template selection cases.
	 *
	 * @return array[] Test cases.
	 */
	public function get_theme_compat_template_cases() {
		return array(
			'classic theme' => array(
				'theme'                    => 'bbp-classic-theme',
				'supports_block_templates' => false,
				'is_block_theme'           => false,
				'expected_template'        => 'bbp-classic-theme/index.php',
			),
			'classic theme with theme.json' => array(
				'theme'                    => 'bbp-classic-hybrid-theme',
				'supports_block_templates' => true,
				'is_block_theme'           => false,
				'expected_template'        => 'bbp-classic-hybrid-theme/index.php',
			),
			'classic theme with theme.json and bbpress.php' => array(
				'theme'                    => 'bbp-classic-theme-json',
				'supports_block_templates' => true,
				'is_block_theme'           => false,
				'expected_template'        => 'bbp-classic-theme-json/bbpress.php',
			),
			'classic child theme' => array(
				'theme'                    => 'bbp-classic-child-theme',
				'supports_block_templates' => true,
				'is_block_theme'           => false,
				'expected_template'        => 'bbp-classic-theme-json/bbpress.php',
			),
			'block theme' => array(
				'theme'                    => 'bbp-block-theme',
				'supports_block_templates' => true,
				'is_block_theme'           => true,
				'expected_template'        => ':canvas',
			),
			'block child theme' => array(
				'theme'                    => 'bbp-block-child-theme',
				'supports_block_templates' => true,
				'is_block_theme'           => true,
				'expected_template'        => ':canvas',
			),
		);
	}

	/**
	 * @covers ::bbp_pre_get_posts_normalize_forum_visibility
	 * @covers ::bbp_set_404
	 * @covers ::bbp_template_include_theme_supports
	 * @covers ::bbp_template_include_theme_compat
	 */
	public function test_denied_forum_ids_keep_the_404_template() {
		$previous_user = get_current_user_id();
		$subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$forum_id      = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$requests      = array(
			array(
				'post_type' => bbp_get_forum_post_type(),
				'p'         => $forum_id,
			),
			array(
				'post_type' => bbp_get_forum_post_type(),
				'page_id'   => $forum_id,
				'embed'     => 'true',
			),
		);

		try {
			foreach ( array( 0, $subscriber_id ) as $user_id ) {
				$this->set_current_user( $user_id );
				foreach ( $requests as $request ) {
					$this->go_to_without_reregistering_blocks( add_query_arg( $request, home_url( '/' ) ) );
					$query = bbp_get_wp_query();

					$this->assertTrue( $query->is_404() );
					$this->assertTrue( $query->bbp_is_404 );
					$this->assertFalse( $query->is_singular() );
					$this->assertFalse( $query->is_embed() );
					$this->assertSame( array(), $query->posts );
					$this->assertNull( $query->post );
					$this->assertSame( 0, $query->post_count );
					$this->assertNull( $query->queried_object );
					$this->assertSame( 0, $query->queried_object_id );
					$this->assertFalse( bbp_is_edit() );
					$this->assertFalse( bbp_is_forum_edit() );
					$this->assertSame( '/404.php', bbp_template_include_theme_supports( '/404.php' ) );
					$this->assertSame( '/404.php', bbp_template_include_theme_compat( '/404.php' ) );
					$this->assertTrue( $query->is_404() );
				}
			}
		} finally {
			$this->set_current_user( $previous_user );
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * @covers ::bbp_pre_get_posts_normalize_forum_visibility
	 * @covers ::bbp_pre_handle_404
	 * @covers ::bbp_reset_post_query_flags
	 * @dataProvider forum_edit_id_getters
	 */
	public function test_forum_edit_keeps_its_route_without_loading_denied_posts( $getter ) {
		$previous_user   = get_current_user_id();
		$forum_id        = $this->factory->forum->create();
		$hidden_forum_id = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$participant_id  = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		$request         = array(
			'post_type'                => bbp_get_forum_post_type(),
			'p'                        => $forum_id,
			bbp_get_edit_rewrite_id() => 1,
		);

		$add_edit_query_var = function( $query_vars ) {
			$query_vars[] = bbp_get_edit_rewrite_id();
			return $query_vars;
		};

		try {
			add_filter( 'query_vars', $add_edit_query_var );
			foreach ( array( 0, $participant_id ) as $user_id ) {
				$this->set_current_user( $user_id );
				$request['p'] = $forum_id;
				$this->go_to_without_reregistering_blocks( add_query_arg( $request, home_url( '/' ) ) );
				$query = bbp_get_wp_query();

				$this->assertFalse( $query->is_404() );
				$this->assertFalse( $query->bbp_is_404 );
				$this->assertTrue( bbp_is_forum_edit() );
				$this->assertSame( $forum_id, $query->post->ID );
				$this->assertTrue( $query->is_singular() );

				foreach ( array( $hidden_forum_id, $hidden_forum_id + 1000000 ) as $post_id ) {
					$request['p'] = $post_id;
					$this->go_to_without_reregistering_blocks( add_query_arg( $request, home_url( '/' ) ) );
					$query = bbp_get_wp_query();

					$this->assertFalse( $query->is_404() );
					$this->assertFalse( $query->bbp_is_404 );
					$this->assertTrue( bbp_is_forum_edit() );
					$this->assertEmpty( $query->posts );
					$this->assertNull( $query->post );
					$this->assertFalse( $query->is_singular() );
					$this->assertSame( 0, $getter() );
				}
			}
		} finally {
			remove_filter( 'query_vars', $add_edit_query_var );
			$this->set_current_user( $previous_user );
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * Getters that must return zero when an edit route has no post.
	 *
	 * @return array
	 */
	public static function forum_edit_id_getters() {
		return array(
			'forum' => array( 'bbp_get_forum_id' ),
			'topic' => array( 'bbp_get_topic_id' ),
			'reply' => array( 'bbp_get_reply_id' ),
		);
	}

	/**
	 * @covers ::bbp_pre_handle_404
	 * @covers ::bbp_reset_post_query_flags
	 */
	public function test_empty_forum_edit_clears_embed_and_preview_flags() {
		$forum_id = $this->factory->forum->create();
		$request  = array(
			'post_type'                => bbp_get_forum_post_type(),
			'p'                        => $forum_id + 1000000,
			bbp_get_edit_rewrite_id() => 1,
			'embed'                    => 'true',
			'preview'                  => 'true',
		);

		$add_edit_query_var = function( $query_vars ) {
			$query_vars[] = bbp_get_edit_rewrite_id();
			return $query_vars;
		};

		try {
			add_filter( 'query_vars', $add_edit_query_var );
			$this->go_to_without_reregistering_blocks( add_query_arg( $request, home_url( '/' ) ) );
			$query = bbp_get_wp_query();

			$this->assertFalse( $query->is_404() );
			$this->assertTrue( bbp_is_forum_edit() );
			$this->assertEmpty( $query->posts );
			$this->assertNull( $query->post );
			$this->assertFalse( $query->is_singular() );
			$this->assertFalse( $query->is_embed() );
			$this->assertFalse( $query->is_preview() );
		} finally {
			remove_filter( 'query_vars', $add_edit_query_var );
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * @covers ::bbp_pre_get_posts_normalize_forum_visibility
	 * @covers ::bbp_pre_handle_404
	 */
	public function test_denied_forum_id_preserves_view_route_status() {
		$previous_user = get_current_user_id();
		$forum_id      = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$unknown_id    = $forum_id + 1000000;
		$request       = array(
			'post_type'               => bbp_get_forum_post_type(),
			bbp_get_view_rewrite_id() => 'popular',
		);

		$add_view_query_var = function( $query_vars ) {
			$query_vars[] = bbp_get_view_rewrite_id();
			return $query_vars;
		};

		try {
			add_filter( 'query_vars', $add_view_query_var );
			$this->set_current_user( 0 );
			foreach ( array( $unknown_id, $forum_id ) as $post_id ) {
				$request['page_id'] = $post_id;
				$this->go_to_without_reregistering_blocks( add_query_arg( $request, home_url( '/' ) ) );
				$query = bbp_get_wp_query();

				$this->assertFalse( $query->is_404() );
				$this->assertFalse( $query->bbp_is_404 );
				$this->assertTrue( bbp_is_single_view() );
			}
		} finally {
			remove_filter( 'query_vars', $add_view_query_var );
			$this->set_current_user( $previous_user );
			$this->go_to_without_reregistering_blocks( '/' );
		}
	}

	/**
	 * Run the theme compatibility template selection.
	 *
	 * @return string Selected template path.
	 */
	private function get_theme_compat_template() {
		bbp_set_theme_compat_active( true );
		bbp_set_template_included( false );

		$template = bbp_template_include_theme_compat( '/original-template.php' );

		bbp_restore_all_filters( 'the_content' );

		return $template;
	}

	/**
	 * Load located templates when the PHPUnit bootstrap disables themes.
	 *
	 * @param string $located       Located template path.
	 * @param string $template_name Last template name checked.
	 * @param array  $templates     Template names.
	 * @param array  $locations     Template locations.
	 * @param bool   $load          Whether to load the template.
	 * @param bool   $require_once  Whether to require the template once.
	 */
	public function load_located_template( $located, $template_name, $templates, $locations, $load, $require_once ) {
		if ( $load && $located && ( ! defined( 'WP_USE_THEMES' ) || ! WP_USE_THEMES ) ) {
			load_template( $located, $require_once );
		}
	}
}
