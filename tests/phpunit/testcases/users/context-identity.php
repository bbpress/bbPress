<?php

/**
 * Tests author and current-user identity across template contexts.
 *
 * @group users
 * @group identity
 */
class BBP_Tests_Users_Context_Identity extends BBP_UnitTestCase {
	protected $old_query;
	protected $old_displayed;
	protected $viewer;
	protected $listed;
	protected $profile;
	protected $author;
	protected $forum;

	public function setUp(): void {
		parent::setUp();
		$this->old_query     = bbpress()->user_query;
		$this->old_displayed = bbpress()->displayed_user;
		$this->viewer        = $this->factory->user->create();
		$this->listed        = $this->factory->user->create();
		$this->profile       = $this->factory->user->create();
		$this->author        = $this->factory->user->create();
		$this->forum         = $this->factory->forum->create();
		foreach ( array( $this->viewer, $this->listed, $this->profile, $this->author ) as $user_id ) {
			bbp_set_user_role( $user_id, bbp_get_participant_role() );
		}
	}

	public function tearDown(): void {
		bbpress()->user_query     = $this->old_query;
		bbpress()->displayed_user = $this->old_displayed;
		$this->set_current_user( 0 );
		parent::tearDown();
	}

	protected function set_context( $context ) {
		bbpress()->user_query     = $this->old_query;
		bbpress()->displayed_user = in_array( $context, array( 'profile', 'both' ), true ) ? get_userdata( $this->profile ) : null;
		if ( in_array( $context, array( 'loop', 'both' ), true ) ) {
			$this->assertTrue( bbp_has_users( array( 'include' => array( $this->listed ) ) ) );
			bbp_the_user();
		}
	}

	protected function snapshot() {
		$values = array();
		foreach ( array( $this->viewer, $this->listed, $this->profile ) as $user_id ) {
			$values[ $user_id ] = array(
				get_user_option( '_bbp_topic_count', $user_id ),
				get_user_option( '_bbp_reply_count', $user_id ),
				get_user_option( '_bbp_last_posted', $user_id ),
			);
		}
		return $values;
	}

	protected function insert_post_pair() {
		$topic = bbp_insert_topic(
			array( 'post_author' => 0, 'post_parent' => $this->forum, 'post_title' => 'Anonymous topic' ),
			array( 'forum_id' => $this->forum )
		);
		$reply = bbp_insert_reply(
			array( 'post_author' => 0, 'post_parent' => $topic, 'post_title' => 'Anonymous reply' ),
			array( 'forum_id' => $this->forum, 'topic_id' => $topic )
		);
		$this->assertSame( 0, bbp_get_topic_author_id( $topic ) );
		$this->assertSame( 0, bbp_get_reply_author_id( $reply ) );
		return array( $topic, $reply );
	}

	public function test_anonymous_post_lifecycle_does_not_change_context_users() {
		foreach ( array( 0, $this->viewer ) as $viewer ) {
			$this->set_current_user( $viewer );
			foreach ( array( 'none', 'profile', 'loop', 'both' ) as $context ) {
				$this->set_context( $context );
				$before = $this->snapshot();
				$posts  = $this->insert_post_pair();
				$this->assertSame( $before, $this->snapshot(), 'Insertion in ' . $context );
				foreach ( $posts as $post_id ) {
					foreach ( array( 'draft', 'publish', 'trash', 'publish' ) as $status ) {
						wp_update_post( array( 'ID' => $post_id, 'post_status' => $status ) );
						$this->assertSame( $before, $this->snapshot(), $status . ' in ' . $context );
					}
					wp_update_post( array( 'ID' => $post_id, 'post_author' => $this->author ) );
					$this->assertSame( $before, $this->snapshot(), 'Assign author in ' . $context );
					$this->assertSame( bbp_get_user_topic_count_raw( $this->author ), bbp_get_user_topic_count( $this->author, true ) );
					$this->assertSame( bbp_get_user_reply_count_raw( $this->author ), bbp_get_user_reply_count( $this->author, true ) );
					wp_update_post( array( 'ID' => $post_id, 'post_author' => 0 ) );
					$this->assertSame( $before, $this->snapshot(), 'Remove author in ' . $context );
					wp_update_post( array( 'ID' => $post_id, 'post_author' => $this->author ) );
					wp_update_post( array( 'ID' => $post_id, 'post_author' => 0, 'post_status' => 'draft' ) );
					$this->assertSame( $before, $this->snapshot(), 'Author and status in ' . $context );
					$this->assertSame( bbp_get_user_topic_count_raw( $this->author ), bbp_get_user_topic_count( $this->author, true ) );
					$this->assertSame( bbp_get_user_reply_count_raw( $this->author ), bbp_get_user_reply_count( $this->author, true ) );
				}
			}
		}
	}

	public function test_registered_post_updates_keep_the_explicit_author() {
		$this->set_current_user( $this->viewer );
		$this->set_context( 'both' );
		$before = $this->snapshot();
		$topic  = bbp_insert_topic(
			array( 'post_author' => $this->author, 'post_parent' => $this->forum, 'post_title' => 'Member topic' ),
			array( 'forum_id' => $this->forum )
		);
		$reply = bbp_insert_reply(
			array( 'post_author' => $this->author, 'post_parent' => $topic, 'post_title' => 'Member reply' ),
			array( 'forum_id' => $this->forum, 'topic_id' => $topic )
		);
		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( 1, bbp_get_user_topic_count( $this->author, true ) );
		$this->assertSame( 1, bbp_get_user_reply_count( $this->author, true ) );
		$this->assertGreaterThan( 0, (int) get_user_option( '_bbp_last_posted', $this->author ) );
		update_user_option( $this->author, '_bbp_last_posted', 123 );
		bbp_update_topic( $topic, $this->forum );
		$this->assertGreaterThan( 123, (int) get_user_option( '_bbp_last_posted', $this->author ) );
		update_user_option( $this->author, '_bbp_last_posted', 123 );
		bbp_update_reply( $reply, $topic, $this->forum );
		$this->assertGreaterThan( 123, (int) get_user_option( '_bbp_last_posted', $this->author ) );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( $this->listed, bbp_get_user_id() );
	}

	public function test_bumps_require_an_explicit_user_before_resolving_template_context() {
		$this->set_current_user( $this->viewer );
		foreach ( array( 'none', 'profile', 'loop', 'both' ) as $context ) {
			$this->set_context( $context );
			$before = $this->snapshot();
			foreach ( array( 'topic', 'reply' ) as $type ) {
				$bump = 'bbp_bump_user_' . $type . '_count';
				$this->assertFalse( $bump() );
				foreach ( array( 0, '0', false, null, '', 'not-a-user' ) as $user_id ) {
					$this->assertFalse( $bump( $user_id, 1 ) );
					$this->assertFalse( $bump( $user_id, -1 ) );
				}
			}
			$this->assertSame( $before, $this->snapshot() );
		}
		foreach ( array( 'topic', 'reply' ) as $type ) {
			$bump = 'bbp_bump_user_' . $type . '_count';
			$get  = 'bbp_get_user_' . $type . '_count';
			update_user_option( $this->author, '_bbp_' . $type . '_count', 4 );
			$bump( $this->author, 1 );
			$this->assertSame( 5, $get( $this->author, true ) );
			$bump( $this->author, -1 );
			$this->assertSame( 4, $get( $this->author, true ) );
			$this->assertFalse( $bump( $this->author, 0 ) );
			$this->assertSame( 4, $get( $this->author, true ) );
		}
	}

	public static function conversion_cases() {
		return array(
			'move'  => array( 'move' ),
			'split' => array( 'split' ),
			'merge' => array( 'merge' ),
		);
	}

	/**
	 * @dataProvider conversion_cases
	 */
	public function test_anonymous_conversions_do_not_transfer_context_users_counts( $operation ) {
		$this->set_current_user( $this->viewer );
		foreach ( array( 'profile', 'loop', 'both' ) as $context ) {
			$this->set_context( $context );
			$posts = $this->insert_post_pair();
			$other = bbp_insert_topic(
				array( 'post_author' => 0, 'post_parent' => $this->forum, 'post_title' => 'Other topic' ),
				array( 'forum_id' => $this->forum )
			);
			$before = $this->snapshot();
			if ( 'move' === $operation ) {
				bbp_move_reply_count( $other, $posts[0], $other );
			} elseif ( 'split' === $operation ) {
				bbp_split_topic_count( $other, $posts[0], $other );
			} else {
				wp_update_post( array( 'ID' => $other, 'post_type' => bbp_get_reply_post_type(), 'post_parent' => $posts[0] ) );
				bbp_merge_topic_count( $posts[0], $other, $this->forum );
			}
			$this->assertSame( $before, $this->snapshot() );
		}
	}

	public function test_revision_defaults_and_activity_checks_use_current_user() {
		$this->set_current_user( 0 );
		$posts = $this->insert_post_pair();
		foreach ( array( 0, $this->viewer ) as $viewer ) {
			$this->set_current_user( $viewer );
			foreach ( array( 'profile', 'loop', 'both' ) as $context ) {
				$this->set_context( $context );
				$this->assertSame( 0 !== $viewer, bbp_is_user_active() );
				$this->assertSame( 0 === $viewer, bbp_is_user_inactive() );
				$this->assertTrue( bbp_is_user_active( $this->listed ) );
				foreach ( array( 'topic' => $posts[0], 'reply' => $posts[1] ) as $type => $post_id ) {
					$update = 'bbp_update_' . $type . '_revision_log';
					$get    = 'bbp_get_' . $type . '_raw_revision_log';
					$update( array( $type . '_id' => $post_id, 'revision_id' => 1 ) );
					$log = $get( $post_id );
					$this->assertSame( $viewer, $log[1]['author'] );
					$update( array( $type . '_id' => $post_id, 'revision_id' => 2, 'author_id' => $this->author ) );
					$log = $get( $post_id );
					$this->assertSame( $this->author, $log[2]['author'] );
				}
			}
		}
	}
}
