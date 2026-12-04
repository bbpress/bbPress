<?php

/**
 * Tests for the `bbp_*_form_forum_*` status template functions.
 *
 * @group forums
 * @group template
 * @group status
 */
class BBP_Tests_Forums_Template_Status extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_get_forum_status
	 * @covers ::bbp_get_forum_type
	 */
	public function test_forum_status_and_type_ignore_malformed_filter_results() {
		$forum_id = $this->factory->forum->create();
		$filter   = static function() {
			return array( 'invalid' );
		};
		$hooks    = array( 'bbp_get_forum_status', 'bbp_get_forum_type' );

		foreach ( $hooks as $hook ) {
			add_filter( $hook, $filter );
		}

		try {
			$this->assertSame( '', bbp_get_forum_status( $forum_id ) );
			$this->assertSame( '', bbp_get_forum_type( $forum_id ) );
		} finally {
			foreach ( $hooks as $hook ) {
				remove_filter( $hook, $filter );
			}
		}
	}

	/**
	 * @covers ::bbp_forum_status
	 * @covers ::bbp_get_forum_status
	 */
	public function test_bbp_get_forum_status() {
		$f = $this->factory->forum->create();

		$this->assertSame( 'open', bbp_get_forum_status( $f ) );

		bbp_normalize_forum( $f );
		$this->assertSame( 'open', bbp_get_forum_status( $f ) );

		bbp_close_forum( $f );
		$this->assertSame( 'closed', bbp_get_forum_status( $f ) );
		$this->expectOutputString( 'closed' );
		bbp_forum_status( $f );
	}

	/**
	 * @covers ::bbp_forum_type
	 * @covers ::bbp_get_forum_type
	 */
	public function test_bbp_get_forum_type() {
		$f = $this->factory->forum->create();

		$this->assertSame( 'forum', bbp_get_forum_type( $f ) );

		bbp_categorize_forum( $f );
		$this->assertSame( 'category', bbp_get_forum_type( $f ) );
	}

	/**
	 * @covers ::bbp_is_forum_category
	 */
	public function test_bbp_is_forum_category() {
		$f = $this->factory->forum->create_many( 2 );

		bbp_normalize_forum( $f[0] );

		$categorize_meta = get_post_meta( $f[0], '_bbp_forum_type', true );
		$this->assertSame( 'forum', $categorize_meta );

		$forum = bbp_is_forum_category( $f[0] );
		$this->assertFalse( $forum );

		bbp_categorize_forum( $f[1] );

		$categorize_meta = get_post_meta( $f[1], '_bbp_forum_type', true );
		$this->assertSame( 'category', $categorize_meta );

		$forum = bbp_is_forum_category( $f[1] );
		$this->assertTrue( $forum );

		$f = $this->factory->forum->create( array(
			'forum_meta' => array(
				'forum_type' => 'category',
			)
		) );

		$forum = bbp_is_forum_category( $f );
		$this->assertTrue( $forum );
	}

	/**
	 * @covers ::bbp_is_forum_open
	 */
	public function test_bbp_is_forum_open() {
		$f = $this->factory->forum->create();

		$forum = bbp_is_forum_open( $f );
		$this->assertTrue( $forum );
	}

	/**
	 * @covers ::bbp_is_forum_closed
	 */
	public function test_bbp_is_forum_closed() {
		$f = $this->factory->forum->create();

		$forum = bbp_is_forum_closed( $f );
		$this->assertFalse( $forum );

		bbp_close_forum( $f );

		$forum = bbp_is_forum_closed( $f );
		$this->assertTrue( $forum );
	}

	/**
	 * @covers ::bbp_is_forum_status
	 */
	public function test_bbp_is_forum_status() {
		$forum_id = $this->factory->forum->create();
		$this->assertTrue( bbp_is_forum_status( $forum_id, 'open' ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'closed' ) );

		bbp_close_forum( $forum_id );
		$this->assertTrue( bbp_is_forum_status( $forum_id, 'closed' ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'open' ) );
	}

	/**
	 * @covers ::bbp_is_forum_status
	 */
	public function test_bbp_is_forum_status_checks_category_ancestors() {
		$category_id = $this->factory->forum->create();
		bbp_categorize_forum( $category_id );
		$forum_id = $this->factory->forum->create( array( 'post_parent' => $category_id ) );
		bbp_close_forum( $category_id );

		$this->assertTrue( bbp_is_forum_status( $forum_id, 'open', false ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'open', true, 'AND' ) );
		$this->assertTrue( bbp_is_forum_status( $forum_id, 'open', true, 'OR' ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'closed', false, 'OR' ) );
		$this->assertTrue( bbp_is_forum_status( $forum_id, 'closed', true, 'or' ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'closed', true, 'AND' ) );
	}

	/**
	 * @covers ::bbp_is_forum_status
	 */
	public function test_bbp_is_forum_status_requires_all_category_ancestors_for_and() {
		$root_id = $this->factory->forum->create();
		bbp_categorize_forum( $root_id );
		$middle_id = $this->factory->forum->create( array( 'post_parent' => $root_id ) );
		bbp_categorize_forum( $middle_id );
		$forum_id = $this->factory->forum->create( array( 'post_parent' => $middle_id ) );
		bbp_close_forum( $middle_id );

		$this->assertSame( array( $middle_id, $root_id ), bbp_get_forum_ancestors( $forum_id ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'open', true, 'AND' ) );

		bbp_close_forum( $forum_id );
		$this->assertTrue( bbp_is_forum_status( $forum_id, 'open', true, 'OR' ) );
	}

	/**
	 * @covers ::bbp_is_forum_status
	 */
	public function test_bbp_is_forum_status_ignores_non_category_ancestors() {
		$parent_id = $this->factory->forum->create();
		$forum_id  = $this->factory->forum->create( array( 'post_parent' => $parent_id ) );
		bbp_close_forum( $parent_id );

		$this->assertTrue( bbp_is_forum_status( $forum_id, 'open' ) );
		$this->assertFalse( bbp_is_forum_status( $forum_id, 'closed', true, 'OR' ) );
	}

	/**
	 * @covers ::bbp_is_forum_status
	 */
	public function test_bbp_is_forum_status_filters_result_and_arguments() {
		$forum_id = $this->factory->forum->create();
		$filter   = function( $match, $count, $id, $status, $check_ancestors, $operator ) use ( $forum_id ) {
			$this->assertFalse( $match );
			$this->assertSame( 0, $count );
			$this->assertSame( $forum_id, $id );
			$this->assertSame( 'closed', $status );
			$this->assertFalse( $check_ancestors );
			$this->assertSame( 'OR', $operator );
			return true;
		};
		add_filter( 'bbp_is_forum_status', $filter, 10, 6 );
		try {
			$this->assertTrue( bbp_is_forum_status( $forum_id, 'closed', false, 'or' ) );
		} finally {
			remove_filter( 'bbp_is_forum_status', $filter );
		}
	}

	/**
	 * @covers ::bbp_is_forum_public
	 */
	public function test_bbp_is_forum_public() {
		$f = $this->factory->forum->create();

		$forum = bbp_get_forum_visibility( $f );
		$this->assertSame( 'publish', $forum );

		$forum_status_id = bbp_get_public_status_id( $f );
		$this->assertSame( 'publish', $forum_status_id );

		$forum = bbp_is_forum_public( $f );
		$this->assertTrue( bbp_is_forum_public( $f ) );
	}

	/**
	 * @covers ::bbp_is_forum_private
	 */
	public function test_bbp_is_forum_private() {
		$f = $this->factory->forum->create( array(
			'post_status' => 'private',
		) );

		$forum = bbp_get_forum_visibility( $f );
		$this->assertSame( 'private', $forum );

		$forum_status_id = bbp_get_private_status_id( $f );
		$this->assertSame( 'private', $forum_status_id );

		$this->assertTrue( bbp_is_forum_private( $f ) );
	}

	/**
	 * @covers ::bbp_is_forum_hidden
	 */
	public function test_bbp_is_forum_hidden() {
		$f = $this->factory->forum->create( array(
			'post_status' => 'hidden',
		) );

		$forum = bbp_get_forum_visibility( $f );
		$this->assertSame( 'hidden', $forum );

		$forum_status_id = bbp_get_hidden_status_id( $f );
		$this->assertSame( 'hidden', $forum_status_id );

		$this->assertTrue( bbp_is_forum_hidden( $f ) );
	}
}
