<?php

/**
 * Tests for the `bbp_*_form_forum_*` visibility template functions.
 *
 * @group forums
 * @group template
 * @group visibility
 */
class BBP_Tests_Forums_Template_Visibility extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_get_forum_visibility
	 */
	public function test_bbp_get_forum_visibility_rejects_malformed_filter_results() {
		$forum_id = $this->factory->forum->create();
		$filter   = static function() {
			return array( 'invalid' );
		};
		add_filter( 'bbp_get_forum_visibility', $filter );

		try {
			$this->assertSame( '', bbp_get_forum_visibility( $forum_id ) );
		} finally {
			remove_filter( 'bbp_get_forum_visibility', $filter );
		}
	}

	/**
	 * @covers ::bbp_forum_visibility
	 * @covers ::bbp_get_forum_visibility
	 */
	public function test_bbp_get_forum_visibility() {
		$f = $this->factory->forum->create();

		$forum = bbp_get_forum_visibility( $f, bbp_get_public_status_id(), false );
		$this->assertSame( 'publish', $forum );

		$f = $this->factory->forum->create( array(
			'post_status' => bbp_get_private_status_id()
		) );

		//bbp_privatize_forum( $f );
		$forum = bbp_get_forum_visibility( $f, bbp_get_private_status_id(), false );
		$this->assertSame( 'private', $forum );

		$f = $this->factory->forum->create();

		bbp_hide_forum( $f );
		$forum = bbp_get_forum_visibility( $f, bbp_get_hidden_status_id(), false );
		$this->assertSame( 'hidden', $forum );
	}

	/**
	 * @covers ::bbp_is_forum_visibility_valid
	 */
	public function test_bbp_is_forum_visibility_valid() {
		$public_id  = $this->factory->forum->create();
		$private_id = $this->factory->forum->create( array( 'post_status' => bbp_get_private_status_id() ) );
		$hidden_id  = $this->factory->forum->create( array( 'post_status' => bbp_get_hidden_status_id() ) );
		$draft_id   = $this->factory->post->create( array( 'post_type' => bbp_get_forum_post_type(), 'post_status' => 'draft' ) );
		$post_id    = $this->factory->post->create();

		$this->assertTrue( bbp_is_forum_visibility_valid( $public_id ) );
		$this->assertTrue( bbp_is_forum_visibility_valid( $private_id ) );
		$this->assertTrue( bbp_is_forum_visibility_valid( $hidden_id ) );
		$this->assertFalse( bbp_is_forum_visibility_valid( $draft_id ) );
		$this->assertFalse( bbp_is_forum_visibility_valid( $post_id ) );
		$this->assertFalse( bbp_is_forum_visibility_valid( 0 ) );

		$filter = function( $visibilities, $forum_id ) use ( $draft_id, $public_id ) {
			if ( $public_id === $forum_id ) {
				unset( $visibilities[ bbp_get_public_status_id() ] );
			}

			if ( $draft_id === $forum_id ) {
				$visibilities['draft'] = 'Draft';
			}

			return $visibilities;
		};

		add_filter( 'bbp_get_forum_visibilities', $filter, 10, 2 );

		try {
			$this->assertFalse( bbp_is_forum_visibility_valid( $public_id ) );
			$this->assertTrue( bbp_is_forum_visibility_valid( $draft_id ) );
		} finally {
			remove_filter( 'bbp_get_forum_visibilities', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_is_forum_visibility
	 */
	public function test_bbp_is_forum_visibility() {
		$f = $this->factory->forum->create();

		$forum = bbp_is_forum_visibility( $f, bbp_get_public_status_id(), false );
		$this->assertTrue( $forum );

		$f = $this->factory->forum->create( array(
			'post_status' => bbp_get_private_status_id()
		) );

		$forum = bbp_is_forum_visibility( $f, bbp_get_private_status_id(), false );
		$this->assertTrue( $forum );

		$f = $this->factory->forum->create();

		bbp_hide_forum( $f );
		$forum = bbp_is_forum_visibility( $f, bbp_get_hidden_status_id(), false );
		$this->assertTrue( $forum );
	}

	/**
	 * @covers ::bbp_is_forum_public
	 */
	public function test_public_forum_with_restricted_middle_ancestor_is_not_public() {
		$grandparent = $this->factory->forum->create();
		$parent      = $this->factory->forum->create( array(
			'post_parent' => $grandparent,
			'post_status' => bbp_get_private_status_id(),
		) );
		$child       = $this->factory->forum->create( array(
			'post_parent' => $parent,
		) );

		$this->assertTrue( bbp_is_forum_public( $child, false ) );
		$this->assertFalse( bbp_is_forum_public( $child ) );
	}

	/**
	 * @covers ::bbp_is_forum_public
	 */
	public function test_public_forum_skips_non_forum_ancestors() {
		$post_id  = $this->factory->post->create( array( 'post_status' => 'draft' ) );
		$forum_id = $this->factory->forum->create();
		$filter   = function( $ancestors, $check_forum_id ) use ( $forum_id, $post_id ) {
			if ( $forum_id === $check_forum_id ) {
				$ancestors[] = $post_id;
			}

			return $ancestors;
		};

		add_filter( 'bbp_get_forum_ancestors', $filter, 10, 2 );

		try {
			$this->assertTrue( bbp_is_forum_public( $forum_id ) );
		} finally {
			remove_filter( 'bbp_get_forum_ancestors', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_is_forum_public
	 */
	public function test_public_forum_preserves_visibility_filter() {
		$forum_id = $this->factory->forum->create();
		$filter   = function( $retval, $count, $check_forum_id, $status_name ) use ( $forum_id ) {
			return ( ( $forum_id === $check_forum_id ) && ( bbp_get_public_status_id() === $status_name ) )
				? false
				: $retval;
		};

		add_filter( 'bbp_is_forum_visibility', $filter, 10, 4 );

		try {
			$this->assertFalse( bbp_is_forum_public( $forum_id ) );
		} finally {
			remove_filter( 'bbp_is_forum_visibility', $filter, 10 );
		}
	}

	/**
	 * @covers ::bbp_is_forum_public
	 */
	public function test_public_forum_allows_mixed_filtered_statuses_in_tree() {
		$public_parent = $this->factory->forum->create();
		$draft_child   = $this->factory->forum->create( array( 'post_parent' => $public_parent ) );
		$draft_parent  = $this->factory->forum->create();
		$public_child  = $this->factory->forum->create( array( 'post_parent' => $draft_parent ) );
		$filter        = function( $statuses ) {
			$statuses[] = 'draft';

			return $statuses;
		};

		wp_update_post( array( 'ID' => $draft_child, 'post_status' => 'draft' ) );
		wp_update_post( array( 'ID' => $draft_parent, 'post_status' => 'draft' ) );

		$this->assertFalse( bbp_is_forum_public( $draft_child, true ) );
		$this->assertFalse( bbp_is_forum_public( $public_child, true ) );

		add_filter( 'bbp_get_public_forum_statuses', $filter );

		try {
			$this->assertTrue( bbp_is_forum_public( $draft_child, true ) );
			$this->assertTrue( bbp_is_forum_public( $public_child, true ) );
		} finally {
			remove_filter( 'bbp_get_public_forum_statuses', $filter );
		}
	}

	/**
	 * @covers ::bbp_is_forum_restricted
	 */
	public function test_bbp_is_forum_restricted() {
		$public_id  = $this->factory->forum->create();
		$private_id = $this->factory->forum->create( array(
			'post_parent' => $public_id,
			'post_status' => bbp_get_private_status_id(),
		) );
		$child_id   = $this->factory->forum->create( array(
			'post_parent' => $private_id,
		) );
		$hidden_id  = $this->factory->forum->create( array(
			'post_parent' => $child_id,
			'post_status' => bbp_get_hidden_status_id(),
		) );
		$draft_id       = $this->factory->forum->create();
		$draft_child_id = $this->factory->forum->create( array(
			'post_parent' => $draft_id,
		) );
		wp_update_post( array( 'ID' => $draft_id, 'post_status' => 'draft' ) );

		$this->assertFalse( bbp_is_forum_restricted( $public_id ) );
		$this->assertTrue( bbp_is_forum_restricted( $private_id ) );
		$this->assertFalse( bbp_is_forum_restricted( $child_id ) );
		$this->assertTrue( bbp_is_forum_restricted( $child_id, true ) );
		$this->assertTrue( bbp_is_forum_restricted( $hidden_id ) );
		$this->assertTrue( bbp_is_forum_restricted( $hidden_id, true ) );
		$this->assertTrue( bbp_is_forum_restricted( $draft_id ) );
		$this->assertFalse( bbp_is_forum_restricted( $draft_child_id ) );
		$this->assertTrue( bbp_is_forum_restricted( $draft_child_id, true ) );

		$public_filter = function( $statuses ) {
			$statuses[] = 'draft';

			return $statuses;
		};
		add_filter( 'bbp_get_public_forum_statuses', $public_filter );

		try {
			$this->assertFalse( bbp_is_forum_restricted( $draft_id ) );
			$this->assertFalse( bbp_is_forum_restricted( $draft_child_id, true ) );
		} finally {
			remove_filter( 'bbp_get_public_forum_statuses', $public_filter );
		}
	}

	/**
	 * @covers ::bbp_is_forum_restricted_for_user
	 */
	public function test_bbp_is_forum_restricted_for_user() {
		$public_id      = $this->factory->forum->create();
		$hidden_id      = $this->factory->forum->create( array(
			'post_status' => bbp_get_hidden_status_id(),
		) );
		$child_id       = $this->factory->forum->create( array(
			'post_parent' => $hidden_id,
		) );
		$participant_id = $this->factory->user->create();
		$keymaster_id   = $this->factory->user->create( array(
			'role' => 'administrator',
		) );
		$blocked_id     = $this->factory->user->create();

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		bbp_set_user_role( $blocked_id, bbp_get_blocked_role() );

		$this->assertFalse( bbp_is_forum_restricted_for_user( $public_id, $participant_id ) );
		$this->assertTrue( bbp_is_forum_restricted_for_user( $hidden_id, $participant_id ) );
		$this->assertTrue( bbp_is_forum_restricted_for_user( $child_id, $participant_id ) );
		$this->assertFalse( bbp_is_forum_restricted_for_user( $hidden_id, $keymaster_id ) );
		$this->assertFalse( user_can( $blocked_id, 'read_forum', $hidden_id ) );
		$this->assertTrue( bbp_is_forum_restricted_for_user( $hidden_id, $blocked_id ) );

		wp_set_current_user( $keymaster_id );
		$this->assertTrue( bbp_is_forum_restricted_for_user( $hidden_id ) );

		$bbp             = bbpress();
		$user_query      = $bbp->user_query;
		$bbp->user_query = (object) array(
			'user'        => get_user_by( 'id', $keymaster_id ),
			'in_the_loop' => true,
		);
		$restricted = bbp_is_forum_restricted_for_user( $hidden_id, 0 );
		$bbp->user_query = $user_query;

		$this->assertTrue( $restricted );

		bbp_add_moderator( $child_id, $participant_id );

		$this->assertFalse( bbp_is_forum_restricted_for_user( $child_id, $participant_id ) );
	}

	/**
	 * @covers ::bbp_suppress_private_forum_meta
	 */
	public function test_bbp_suppress_private_forum_meta() {
		$public_forum = $this->factory->forum->create();
		$keymaster    = $this->factory->user->create( array(
			'role' => bbp_get_keymaster_role(),
		) );

		foreach ( array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ) as $status ) {
			$restricted_forum = $this->factory->forum->create( array(
				'post_parent' => $public_forum,
				'post_status' => $status,
			) );
			$topic            = $this->factory->topic->create( array(
				'post_parent' => $restricted_forum,
				'topic_meta'  => array(
					'forum_id' => $restricted_forum,
				),
			) );
			$reply            = $this->factory->reply->create( array(
				'post_parent' => $topic,
				'post_title'  => 'Restricted reply title',
				'reply_meta'  => array(
					'forum_id' => $restricted_forum,
					'topic_id' => $topic,
				),
			) );

			bbp_update_forum_last_reply_id( $public_forum, $reply );
			bbp_update_forum_last_active_id( $public_forum, $reply );
			bbp_update_forum_last_active_time( $public_forum, get_post_field( 'post_date', $reply ) );

			wp_set_current_user( 0 );
			$this->assertSame( '-', bbp_get_forum_freshness_link( $public_forum ) );

			wp_set_current_user( $keymaster );
			$this->assertStringContainsString( 'Restricted reply title', bbp_get_forum_freshness_link( $public_forum ) );
		}
	}

	/**
	 * @covers ::bbp_suppress_private_forum_meta
	 * @covers ::bbp_suppress_private_author_link
	 */
	public function test_bbp_suppress_private_forum_meta_inherits_ancestor_visibility() {
		$public_forum = $this->factory->forum->create();
		$keymaster    = $this->factory->user->create( array(
			'role' => bbp_get_keymaster_role(),
		) );

		foreach ( array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ) as $status ) {
			$restricted_parent = $this->factory->forum->create( array(
				'post_parent' => $public_forum,
				'post_status' => $status,
			) );
			$public_child      = $this->factory->forum->create( array(
				'post_parent' => $restricted_parent,
			) );
			$topic             = $this->factory->topic->create( array(
				'post_parent' => $public_child,
				'topic_meta'  => array(
					'forum_id' => $public_child,
				),
			) );
			$reply             = $this->factory->reply->create( array(
				'post_parent' => $topic,
				'post_title'  => 'Inherited restricted reply title',
				'reply_meta'  => array(
					'forum_id' => $public_child,
					'topic_id' => $topic,
				),
			) );

			bbp_update_forum_last_reply_id( $public_forum, $reply );
			bbp_update_forum_last_active_id( $public_forum, $reply );
			bbp_update_forum_last_active_time( $public_forum, get_post_field( 'post_date', $reply ) );

			wp_set_current_user( 0 );
			$this->assertSame( '-', bbp_get_forum_freshness_link( $public_forum ) );
			$this->assertSame( '', bbp_get_author_link( $reply ) );

			wp_set_current_user( $keymaster );
			$this->assertStringContainsString( 'Inherited restricted reply title', bbp_get_forum_freshness_link( $public_forum ) );
			$this->assertNotSame( '', bbp_get_author_link( $reply ) );
		}
	}

	/**
	 * @covers ::bbp_suppress_private_author_link
	 */
	public function test_bbp_suppress_private_author_link() {
		$keymaster = $this->factory->user->create( array(
			'role' => bbp_get_keymaster_role(),
		) );

		foreach ( array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ) as $status ) {
			$restricted_forum = $this->factory->forum->create( array(
				'post_status' => $status,
			) );
			$topic            = $this->factory->topic->create( array(
				'post_parent' => $restricted_forum,
				'topic_meta'  => array(
					'forum_id' => $restricted_forum,
				),
			) );
			$reply            = $this->factory->reply->create( array(
				'post_parent' => $topic,
				'reply_meta'  => array(
					'forum_id' => $restricted_forum,
					'topic_id' => $topic,
				),
			) );

			wp_set_current_user( 0 );
			$this->assertSame( '', bbp_get_author_link( $reply ) );

			wp_set_current_user( $keymaster );
			$this->assertNotSame( '', bbp_get_author_link( $reply ) );
		}
	}
}
