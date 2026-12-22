<?php
/**
 * Tests for the common functions.
 *
 * @group common
 * @group functions
 */

class BBP_Tests_Common_Functions extends BBP_UnitTestCase {

	protected $old_current_user;
	protected $moderator_id;
	protected $keymaster_id;

	/**
	 * Throw when WordPress attempts to insert a revision.
	 *
	 * @param array $data Post data.
	 * @return array Post data.
	 *
	 * @throws RuntimeException When revision data is received.
	 */
	public function throw_on_revision_insert( $data ) {
		if ( isset( $data['post_type'] ) && ( 'revision' === $data['post_type'] ) ) {
			throw new RuntimeException( 'Revision insert.' );
		}

		return $data;
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_ignores_non_revision_data() {
		$data = array(
			'post_type'   => bbp_get_topic_post_type(),
			'post_parent' => 123,
			'post_author' => 456,
		);

		$this->assertSame( $data, bbp_filter_revision_post_author( $data ) );
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_uses_the_parent_author() {
		$author_id = $this->factory->user->create();
		$topic_id  = $this->factory->topic->create( array( 'post_author' => $author_id ) );
		$data      = array(
			'post_type'   => 'revision',
			'post_parent' => $topic_id,
			'post_author' => 0,
		);

		$filtered = bbp_filter_revision_post_author( $data );

		$this->assertSame( $author_id, $filtered['post_author'] );
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_preserves_an_anonymous_parent_author() {
		$topic_id = $this->factory->topic->create( array( 'post_author' => 0 ) );
		$data     = array(
			'post_type'   => 'revision',
			'post_parent' => $topic_id,
			'post_author' => 123,
		);

		$filtered = bbp_filter_revision_post_author( $data );

		$this->assertSame( 0, $filtered['post_author'] );
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_ignores_a_non_bbp_parent() {
		$post_id = $this->factory->post->create();
		$data    = array(
			'post_type'   => 'revision',
			'post_parent' => $post_id,
			'post_author' => 123,
		);

		$this->assertSame( $data, bbp_filter_revision_post_author( $data ) );
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_ignores_an_autosave() {
		$topic_id = $this->factory->topic->create();
		$data     = array(
			'post_type'   => 'revision',
			'post_parent' => $topic_id,
			'post_author' => 123,
			'post_name'   => "{$topic_id}-autosave-v1",
		);

		$this->assertSame( $data, bbp_filter_revision_post_author( $data ) );
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 */
	public function test_bbp_filter_revision_post_author_ignores_a_missing_parent() {
		$data = array(
			'post_type'   => 'revision',
			'post_parent' => PHP_INT_MAX,
			'post_author' => 123,
		);

		$this->assertSame( $data, bbp_filter_revision_post_author( $data ) );
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_rejects_an_empty_id_with_a_global_post() {
		global $post;

		$topic_id = $this->factory->topic->create();
		$old_post = $post;
		$post     = get_post( $topic_id );

		try {
			$this->assertNull( bbp_save_initial_post_revision( 0 ) );
			$this->assertSame( array(), wp_get_post_revisions( $topic_id ) );
		} finally {
			$post = $old_post;
		}
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_rejects_invalid_ids() {
		$this->assertNull( bbp_save_initial_post_revision( -1 ) );
		$this->assertNull( bbp_save_initial_post_revision( PHP_INT_MAX ) );
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_rejects_a_non_bbp_post_type() {
		$post_id = $this->factory->post->create();

		$this->assertNull( bbp_save_initial_post_revision( $post_id ) );
		$this->assertSame( array(), wp_get_post_revisions( $post_id ) );
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_supports_registered_bbp_post_types() {
		$forum_id = $this->factory->forum->create();

		$this->assertIsInt( bbp_save_initial_post_revision( $forum_id ) );
		$this->assertCount( 1, wp_get_post_revisions( $forum_id ) );
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_returns_null_when_revisions_are_disabled() {
		$topic_id = $this->factory->topic->create();

		remove_post_type_support( bbp_get_topic_post_type(), 'revisions' );

		try {
			$this->assertNull( bbp_save_initial_post_revision( $topic_id ) );
			$this->assertSame( array(), wp_get_post_revisions( $topic_id ) );
		} finally {
			add_post_type_support( bbp_get_topic_post_type(), 'revisions' );
		}
	}

	/**
	 * @covers ::bbp_filter_revision_post_author
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_saves_once_and_preserves_the_author() {
		$author_id = $this->factory->user->create();
		$editor_id = $this->factory->user->create();
		$topic_id  = $this->factory->topic->create( array( 'post_author' => $author_id ) );
		$old_user  = get_current_user_id();

		try {
			$this->set_current_user( $editor_id );
			$revision_id = bbp_save_initial_post_revision( $topic_id );

			$this->assertIsInt( $revision_id );
			$this->assertSame( $author_id, (int) get_post_field( 'post_author', $revision_id ) );
			$this->assertFalse( bbp_save_initial_post_revision( $topic_id ) );
			$this->assertCount( 1, wp_get_post_revisions( $topic_id ) );
			$this->assertFalse( has_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' ) );
		} finally {
			$this->set_current_user( $old_user );
		}
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_preserves_an_existing_filter() {
		$topic_id = $this->factory->topic->create();

		add_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' );

		try {
			$this->assertIsInt( bbp_save_initial_post_revision( $topic_id ) );
			$this->assertSame( 10, has_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' ) );
		} finally {
			remove_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' );
		}
	}

	/**
	 * @covers ::bbp_save_initial_post_revision
	 */
	public function test_bbp_save_initial_post_revision_removes_its_filter_after_an_exception() {
		$topic_id = $this->factory->topic->create();

		add_filter( 'wp_insert_post_data', array( $this, 'throw_on_revision_insert' ), 20 );

		try {
			bbp_save_initial_post_revision( $topic_id );
			$this->fail( 'Saving the initial revision should throw.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Revision insert.', $exception->getMessage() );
			$this->assertFalse( has_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' ) );
		} finally {
			remove_filter( 'wp_insert_post_data', array( $this, 'throw_on_revision_insert' ), 20 );
		}
	}

	/**
	 * @covers ::bbp_get_unique_array_values
	 * @ticket BBP3717
	 *
	 * @requires PHP 8.0
	 */
	public function test_bbp_get_unique_array_values_preserves_named_arguments() {
		$this->assertSame(
			array( 'first', 'second' ),
			call_user_func_array(
				'bbp_get_unique_array_values',
				array(
					'array' => array( 'first', '', 'first', 'second' ),
				)
			)
		);
	}

	/**
	 * @covers ::bbp_get_unique_array_values
	 * @ticket BBP3791
	 */
	public function test_bbp_get_unique_array_values_returns_unique_non_empty_values() {
		$this->assertSame( array(), bbp_get_unique_array_values() );
		$this->assertSame(
			array( 'first', 'second' ),
			bbp_get_unique_array_values(
				array(
					'first'     => 'first',
					'empty'     => '',
					'duplicate' => 'first',
					'second'    => 'second',
					'zero'      => 0,
					'false'     => false,
					'null'      => null,
				)
			)
		);
	}

	/**
	 * @covers ::bbp_number_format
	 * @todo   Implement test_bbp_number_format().
	 */
	public function test_bbp_number_format() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_number_format_i18n
	 * @todo   Implement test_bbp_number_format_i18n().
	 */
	public function test_bbp_number_format_i18n() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_convert_date
	 * @todo   Implement test_bbp_convert_date().
	 */
	public function test_bbp_convert_date() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_years_months() {
		$now = time();
		$then = $now - ( 3 * YEAR_IN_SECONDS ) - ( 3 * 30 * DAY_IN_SECONDS );
		$since = '3 years, 3 months ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_year_month() {
		$now = time();
		$then = $now - YEAR_IN_SECONDS - ( 1 * 30 * DAY_IN_SECONDS );
		$since = '1 year, 1 month ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_years_nomonths() {
		$now = time();
		$then = $now - ( 3 * YEAR_IN_SECONDS );
		$since = '3 years ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_year_nomonths() {
		$now = time();
		$then = $now - YEAR_IN_SECONDS ;
		$since = '1 year ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_months_weeks() {
		$now = time();
		$then = $now - ( 3 * 30 * DAY_IN_SECONDS ) - ( 3 * WEEK_IN_SECONDS );
		$since = '3 months, 3 weeks ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_month_week() {
		$now = time();
		$then = $now - ( 1 * 30 * DAY_IN_SECONDS ) - ( 1 * WEEK_IN_SECONDS );
		$since = '1 month, 1 week ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_months_noweeks() {
		$now = time();
		$then = $now - ( 3 * 30 * DAY_IN_SECONDS );
		$since = '3 months ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_month_noweeks() {
		$now = time();
		$then = $now - ( 1 * 30 * DAY_IN_SECONDS );
		$since = '1 month ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_weeks_days() {
		$now = time();
		$then = $now - ( 3 * WEEK_IN_SECONDS ) - ( 3 * DAY_IN_SECONDS );
		$since = '3 weeks, 3 days ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_week_day() {
		$now = time();
		$then = $now - ( 1 * WEEK_IN_SECONDS ) - ( 1 * DAY_IN_SECONDS );
		$since = '1 week, 1 day ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_weeks_nodays() {
		$now = time();
		$then = $now - ( 3 * WEEK_IN_SECONDS );
		$since = '3 weeks ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_week_nodays() {
		$now = time();
		$then = $now - ( 1 * WEEK_IN_SECONDS );
		$since = '1 week ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_days_hours() {
		$now = time();
		$then = $now - ( 3 * DAY_IN_SECONDS ) - ( 3 * HOUR_IN_SECONDS );
		$since = '3 days, 3 hours ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_day_hour() {
		$now = time();
		$then = $now - ( 1 * DAY_IN_SECONDS ) - ( 1 * HOUR_IN_SECONDS );
		$since = '1 day, 1 hour ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_days_nohours() {
		$now = time();
		$then = $now - ( 3 * DAY_IN_SECONDS );
		$since = '3 days ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_day_nohours() {
		$now = time();
		$then = $now - ( 1 * DAY_IN_SECONDS );
		$since = '1 day ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_hours_minutes() {
		$now = time();
		$then = $now - ( 3 * HOUR_IN_SECONDS ) - ( 3 * MINUTE_IN_SECONDS );
		$since = '3 hours, 3 minutes ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_hour_minute() {
		$now = time();
		$then = $now - ( 1 * HOUR_IN_SECONDS ) - ( 1 * MINUTE_IN_SECONDS );
		$since = '1 hour, 1 minute ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_hours_nominutes() {
		$now = time();
		$then = $now - ( 3 * HOUR_IN_SECONDS );
		$since = '3 hours ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_hour_nominutes() {
		$now = time();
		$then = $now - ( 1 * HOUR_IN_SECONDS );
		$since = '1 hour ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}
	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_minutes_seconds() {
		$now = time();
		$then = $now - ( 3 * MINUTE_IN_SECONDS ) - 3;
		$since = '3 minutes ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_minutes_noseconds() {
		$now = time();
		$then = $now - ( 3 * MINUTE_IN_SECONDS );
		$since = '3 minutes ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_minute_noseconds() {
		$now = time();
		$then = $now - ( 1 * MINUTE_IN_SECONDS );
		$since = '1 minute ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_seconds() {
		$now = time();
		$then = $now - 3;
		$since = '3 seconds ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_second() {
		$now = time();
		$then = $now - 1;
		$since = '1 second ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_rightnow() {
		$now = time();
		$then = $now;
		$since = 'right now';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_future() {
		$now = time();
		$then = $now + 100;
		$since = 'sometime ago';

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertEquals( $since, bbp_get_time_since( $then, $now ) );
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_timezone_minute_ago() {
		$now = time();
		$then = $now - ( 1 * MINUTE_IN_SECONDS );
		$since = '1 minute ago';

		// Backup timezone.
		$tz_backup = date_default_timezone_get();

		// Set timezone to something other than UTC.
		date_default_timezone_set( 'Europe/Paris' );

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertSame( $since, bbp_get_time_since( $then, $now, $gmt = false ) );

		// Revert timezone back to normal.
		if ( $tz_backup ) {
			date_default_timezone_set( $tz_backup );
		}
	}

	/**
	 * @covers ::bbp_time_since
	 * @covers ::bbp_get_time_since
	 */
	public function test_bbp_time_since_timezone() {
		$now = time();
		$then = $now - ( 1 * HOUR_IN_SECONDS );
		$since = '1 hour ago';

		// Backup timezone.
		$tz_backup = date_default_timezone_get();

		// Set timezone to something other than UTC.
		date_default_timezone_set( 'Europe/Paris' );

		// Output.
		$this->expectOutputString( $since );
		bbp_time_since( $then, $now );

		// Formatted.
		$this->assertSame( $since, bbp_get_time_since( $then, $now, true ) );

		// Revert timezone back to normal.
		if ( $tz_backup ) {
			date_default_timezone_set( $tz_backup );
		}
	}

	/**
	 * @covers ::bbp_format_revision_reason
	 * @todo   Implement test_bbp_format_revision_reason().
	 */
	public function test_bbp_format_revision_reason() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_get_redirect_to
	 * @todo   Implement test_bbp_get_redirect_to().
	 */
	public function test_bbp_get_redirect_to() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_add_view_all
	 * @todo   Implement test_bbp_add_view_all().
	 */
	public function test_bbp_add_view_all() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_remove_view_all
	 * @todo   Implement test_bbp_remove_view_all().
	 */
	public function test_bbp_remove_view_all() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_get_view_all
	 * @todo   Implement test_bbp_get_view_all().
	 */
	public function test_bbp_get_view_all() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_get_paged
	 * @todo   Implement test_bbp_get_paged().
	 */
	public function test_bbp_get_paged() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_fix_post_author
	 * @todo   Implement test_bbp_fix_post_author().
	 */
	public function test_bbp_fix_post_author() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_uses_current_gmt_date() {
		update_option( 'timezone_string', 'America/Chicago' );

		foreach ( array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ) as $post_type ) {
			foreach ( array( bbp_get_public_status_id(), bbp_get_pending_status_id() ) as $post_status ) {
				$data = array(
					'post_type'         => $post_type,
					'post_status'       => $post_status,
					'post_date'         => '2025-11-02 01:30:00',
					'post_date_gmt'     => '2025-11-02 06:30:00',
					'post_modified'     => '2025-11-02 01:30:00',
					'post_modified_gmt' => '2025-11-02 06:30:00',
				);
				$result = bbp_fix_new_post_date_pairs( $data, array(), array(), false );

				$this->assertLessThanOrEqual( 5, abs( time() - strtotime( $result['post_date_gmt'] . ' UTC' ) ) );
				$this->assertSame( get_date_from_gmt( $result['post_date_gmt'] ), $result['post_date'] );
				$this->assertSame( $result['post_date'], $result['post_modified'] );
				$this->assertSame( $result['post_date_gmt'], $result['post_modified_gmt'] );
			}
		}
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_preserves_explicit_dates_and_updates() {
		$data = array(
			'post_type'         => bbp_get_topic_post_type(),
			'post_status'       => bbp_get_public_status_id(),
			'post_date'         => '2025-11-02 01:30:00',
			'post_date_gmt'     => '2025-11-02 07:30:00',
			'post_modified'     => '2025-11-02 01:30:00',
			'post_modified_gmt' => '2025-11-02 07:30:00',
		);

		$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array( 'post_date' => $data['post_date'] ), false ) );
		$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array( 'post_date_gmt' => $data['post_date_gmt'] ), false ) );
		$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array(), true ) );
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_treats_zero_dates_as_defaults() {
		$data = array(
			'post_type'         => bbp_get_topic_post_type(),
			'post_status'       => bbp_get_public_status_id(),
			'post_date'         => '0000-00-00 00:00:00',
			'post_date_gmt'     => '0000-00-00 00:00:00',
			'post_modified'     => '0000-00-00 00:00:00',
			'post_modified_gmt' => '0000-00-00 00:00:00',
		);
		$result = bbp_fix_new_post_date_pairs( $data, array(), array( 'post_date' => $data['post_date'], 'post_date_gmt' => $data['post_date_gmt'] ), false );

		$this->assertNotSame( '0000-00-00 00:00:00', $result['post_date_gmt'] );
		$this->assertSame( get_date_from_gmt( $result['post_date_gmt'] ), $result['post_date'] );
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_ignores_other_post_types_and_floating_statuses() {
		global $wp_post_statuses;

		$data = array(
			'post_type'         => 'post',
			'post_status'       => bbp_get_public_status_id(),
			'post_date'         => '2025-11-02 01:30:00',
			'post_date_gmt'     => '2025-11-02 07:30:00',
			'post_modified'     => '2025-11-02 01:30:00',
			'post_modified_gmt' => '2025-11-02 07:30:00',
		);

		$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array(), false ) );

		$data['post_type'] = bbp_get_forum_post_type();

		$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array(), false ) );

		$status = 'bbp_floating_test';
		register_post_status( $status, array( 'date_floating' => true ) );

		try {
			$data['post_type']   = bbp_get_topic_post_type();
			$data['post_status'] = $status;

			$this->assertSame( $data, bbp_fix_new_post_date_pairs( $data, array(), array(), false ) );
		} finally {
			unset( $wp_post_statuses[ $status ] );
		}
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_allows_later_filters_to_override_dates() {
		$expected = array(
			'post_date'         => '2025-11-02 01:30:00',
			'post_date_gmt'     => '2025-11-02 07:30:00',
			'post_modified'     => '2025-11-02 01:30:00',
			'post_modified_gmt' => '2025-11-02 07:30:00',
		);
		$override = function( $data ) use ( $expected ) {
			return array_merge( $data, $expected );
		};

		add_filter( 'wp_insert_post_data', $override, 11 );

		try {
			$post_id = wp_insert_post( array( 'post_type' => bbp_get_topic_post_type(), 'post_status' => bbp_get_public_status_id() ) );
		} finally {
			remove_filter( 'wp_insert_post_data', $override, 11 );
		}

		foreach ( $expected as $field => $date ) {
			$this->assertSame( $date, get_post_field( $field, $post_id ) );
		}
	}

	/**
	 * @covers ::bbp_fix_new_post_date_pairs
	 */
	public function test_bbp_fix_new_post_date_pairs_preserves_floating_draft_dates() {
		foreach ( array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ) as $post_type ) {
			foreach ( array( 'draft', 'auto-draft' ) as $post_status ) {
				$post_id = wp_insert_post( array( 'post_type' => $post_type, 'post_status' => $post_status ) );

				$this->assertSame( '0000-00-00 00:00:00', get_post_field( 'post_date_gmt', $post_id ) );
			}
		}
	}

	/**
	 * @covers ::bbp_set_pending_post_date_gmt
	 */
	public function test_bbp_set_pending_post_date_gmt_preserves_dates_on_status_change() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'post_status' => bbp_get_pending_status_id(),
			'post_date'   => '2020-01-01 00:00:00',
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_status' => bbp_get_pending_status_id(),
			'post_date'   => '2020-01-02 00:00:00',
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		foreach ( array( $topic_id, $reply_id ) as $post_id ) {
			$post_date = get_post_field( 'post_date', $post_id );
			$this->assertSame( get_gmt_from_date( $post_date ), get_post_field( 'post_date_gmt', $post_id ) );

			wp_update_post( array(
				'ID'          => $post_id,
				'post_status' => bbp_get_spam_status_id(),
			) );

			$this->assertSame( $post_date, get_post_field( 'post_date', $post_id ) );
		}
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_before_5_minutes() {
		update_option( '_bbp_edit_lock', 5 );
		update_option( '_bbp_allow_content_edit', true );

		// Before
		$result = bbp_past_edit_lock( '4 minutes 59 seconds ago UTC' );
		$this->assertFalse( $result );
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_on_5_minutes() {
		update_option( '_bbp_edit_lock', 5 );
		update_option( '_bbp_allow_content_edit', true );

		// On
		$result = bbp_past_edit_lock( '5 minutes ago UTC' );
		$this->assertTrue( $result );
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_after_5_minutes() {
		update_option( '_bbp_edit_lock', 5 );
		update_option( '_bbp_allow_content_edit', true );

		// After
		$result = bbp_past_edit_lock( '5 minutes 1 second ago UTC' );
		$this->assertTrue( $result );
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_before_0_minutes() {
		update_option( '_bbp_edit_lock', 0 );
		update_option( '_bbp_allow_content_edit', true );

		// Before
		$result = bbp_past_edit_lock( '4 minutes 59 seconds ago UTC' );
		$this->assertFalse( $result );
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_on_0_minutes() {
		update_option( '_bbp_edit_lock', 0 );
		update_option( '_bbp_allow_content_edit', true );

		// On
		$result = bbp_past_edit_lock( '5 minutes ago UTC' );
		$this->assertFalse( $result );
	}

	/**
	 * @group  locking
	 * @covers ::bbp_past_edit_lock
	 */
	public function test_bbp_past_edit_lock_after_0_minutes() {
		update_option( '_bbp_edit_lock', 0 );
		update_option( '_bbp_allow_content_edit', true );

		// After
		$result = bbp_past_edit_lock( '5 minutes 1 second ago UTC' );
		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_get_statistics
	 */
	public function test_bbp_get_statistics() {
		$term = wp_insert_term( 'Unused tag', bbp_get_topic_tag_tax_id() );
		$this->assertNotWPError( $term );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'post_status' => bbp_get_hidden_status_id(),
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		$this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'post_status' => bbp_get_hidden_status_id(),
				'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
			)
		);

		wp_set_current_user( 0 );
		$anonymous = bbp_get_statistics();
		$this->assertSame( 0, $anonymous['empty_topic_tag_count_int'] );
		$this->assertSame( 0, $anonymous['topic_count_hidden_int'] );
		$this->assertSame( 0, $anonymous['reply_count_hidden_int'] );

		$participant_id = $this->factory->user->create();
		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		wp_set_current_user( $participant_id );
		$participant = bbp_get_statistics();
		$this->assertSame( 0, $participant['empty_topic_tag_count_int'] );
		$this->assertSame( 0, $participant['topic_count_hidden_int'] );
		$this->assertSame( 0, $participant['reply_count_hidden_int'] );

		$user_id = $this->factory->user->create();
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		wp_set_current_user( $user_id );
		$this->assertTrue( current_user_can( 'edit_topic_tags' ) );
		$staff = bbp_get_statistics();
		$this->assertSame( 1, $staff['empty_topic_tag_count_int'] );
		$this->assertSame( 1, $staff['topic_count_hidden_int'] );
		$this->assertSame( 1, $staff['reply_count_hidden_int'] );
	}

	/**
	 * @covers ::bbp_escape_feed_cdata
	 */
	public function test_bbp_escape_feed_cdata_keeps_description_inside_cdata() {
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			$this->markTestSkipped( 'SimpleXML is required to parse the feed fragment.' );
		}

		$content = 'Before ]]><p>After</p>';
		$escaped = bbp_escape_feed_cdata( $content );
		$xml     = simplexml_load_string( '<description><![CDATA[' . $escaped . ']]></description>' );

		$this->assertInstanceOf( 'SimpleXMLElement', $xml );
		$this->assertCount( 0, $xml->children() );
		$this->assertSame( 'Before ]]&gt;<p>After</p>', (string) $xml );
		$this->assertSame( '<p>Unchanged</p>', bbp_escape_feed_cdata( '<p>Unchanged</p>' ) );
	}

	/**
	 * @covers ::bbp_filter_anonymous_post_data
	 * @todo   Implement test_bbp_filter_anonymous_post_data().
	 */
	public function test_bbp_filter_anonymous_post_data() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_check_for_duplicate
	 * @todo   Implement test_bbp_check_for_duplicate().
	 */
	public function test_bbp_check_for_duplicate() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_check_for_flood
	 * @todo   Implement test_bbp_check_for_flood().
	 */
	public function test_bbp_check_for_flood() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_bbp_check_for_moderation() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'Beware, there maybe bees hibernating.';

		update_option( 'moderation_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );

		update_option( 'moderation_keys',"foo\nbar" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertTrue( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_url_moderation_check() {
		$u = $this->factory->user->create( array(
			'user_url'   => 'http://example.net/banned',
		) );

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'moderation_keys',"http://example.net/banned\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_email_moderation_check() {
		$u = $this->factory->user->create( array(
			'user_email' => 'banned@example.net',
		) );

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'moderation_keys',"banned@example.net\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_ip_moderation_check() {
		$u = $this->factory->user->create();

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'moderation_keys',"127.0.0.1\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_true_for_moderators_to_bypass_moderation_check() {
		// Create a moderator user.
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
		$this->moderator_id = get_current_user_id();
		bbp_set_user_role( $this->moderator_id, bbp_get_moderator_role() );

		$t = $this->factory->topic->create( array(
			'post_author' => bbp_get_current_user_id(),
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'moderation_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertTrue( $result );

		// Retore the original user.
		$this->set_current_user( $this->old_current_user );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_when_link_count_exceeds_comment_max_links_setting() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'This is a post with <a href="http://example.com">multiple</a> <a href="http://bob.example.com">links</a>.';

		update_option( 'comment_max_links', 2 );
		$results = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );
		$this->assertFalse( $results );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_true_when_link_count_does_not_exceed_comment_max_links_setting() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'This is a post with <a href="http://example.com">multiple</a> <a href="http://bob.example.com">links</a>.';

		update_option( 'comment_max_links', 3 );
		$results = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );
		$this->assertTrue( $results );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_when_link_matches_moderation_keys() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'Beware, there maybe bees <a href="http://example.com/hibernating/>buzzing</a>, buzzing.';

		update_option( 'moderation_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_when_html_wrapped_content_matches_moderation_keys() {
		$u = $this->factory->user->create();

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees <strong>hiber</strong><em>nating</em>.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'moderation_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_bbp_check_for_moderation_strict() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'Beware, they maybe bees hibernating.';

		update_option( 'disallowed_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );

		update_option( 'disallowed_keys',"foo\nbar" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertTrue( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_url_strict_moderation_check() {
		$u = $this->factory->user->create( array(
			'user_url'   => 'http://example.net/banned',
		) );

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"http://example.net/banned\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_email_strict_moderation_check() {
		$u = $this->factory->user->create( array(
			'user_email' => 'banned@example.net',
		) );

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"banned@example.net\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_user_ip_strict_moderation_check() {
		$u = $this->factory->user->create();

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"127.0.0.1\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_for_moderators_to_bypass_strict_moderation_check() {
		// Create a moderator user.
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
		$this->moderator_id = get_current_user_id();
		bbp_set_user_role( $this->moderator_id, bbp_get_moderator_role() );

		$t = $this->factory->topic->create( array(
			'post_author' => bbp_get_current_user_id(),
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );

		// Retore the original user.
		$this->set_current_user( $this->old_current_user );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_true_for_keymasterss_to_bypass_strict_moderation_check() {
		// Create a keymaster user.
		$this->old_current_user = get_current_user_id();
		$this->set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
		$this->keymaster_id = get_current_user_id();
		bbp_set_user_role( $this->keymaster_id, bbp_get_keymaster_role() );

		$t = $this->factory->topic->create( array(
			'post_author' => bbp_get_current_user_id(),
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees hibernating.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertTrue( $result );

		// Retore the original user.
		$this->set_current_user( $this->old_current_user );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_when_link_matches_strict_moderation_keys() {
		$anonymous_data = false;
		$author_id      = 0;
		$title          = 'Sting';
		$content        = 'Beware, there maybe bees <a href="http://example.com/hibernating/>buzzing</a>, buzzing.';

		update_option( 'disallowed_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_check_for_moderation
	 */
	public function test_should_return_false_when_html_wrapped_content_matches_strict_moderation_keys() {
		$u = $this->factory->user->create();

		$t = $this->factory->topic->create( array(
			'post_author' => $u,
			'post_title' => 'Sting',
			'post_content' => 'Beware, there maybe bees <strong>hiber</strong><em>nating</em>.',
		) );

		$anonymous_data = false;
		$author_id      = bbp_get_topic_author_id( $t );
		$title          = bbp_get_topic_title( $t );
		$content        = bbp_get_topic_content( $t );

		update_option( 'disallowed_keys',"hibernating\nfoo" );

		$result = bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );

		$this->assertFalse( $result );
	}

	/**
	 * @covers ::bbp_get_do_not_reply_address
	 */
	public function test_bbp_get_do_not_reply_address() {
		$server_name = isset( $_SERVER['SERVER_NAME'] ) ? $_SERVER['SERVER_NAME'] : null;
		$home_url    = 'https://www.example.org/forums/';
		$filter      = function() use ( &$home_url ) { return $home_url; };
		$site        = function() { return 'https://site.example.org/'; };

		add_filter( 'home_url', $filter );
		add_filter( 'site_url', $site );
		$_SERVER['SERVER_NAME'] = 'attacker.example';

		try {
			$this->assertSame( 'noreply@example.org', bbp_get_do_not_reply_address() );

			$home_url = 'https://subdomain.example.org:8443/forums/';
			$this->assertSame( 'noreply@subdomain.example.org', bbp_get_do_not_reply_address() );

			$home_url = 'https://www.subdomain.example.org/forums/';
			$this->assertSame( 'noreply@subdomain.example.org', bbp_get_do_not_reply_address() );

			$home_url = '/forums/';
			$this->assertSame( 'noreply@site.example.org', bbp_get_do_not_reply_address() );
		} finally {
			remove_filter( 'home_url', $filter );
			remove_filter( 'site_url', $site );
			if ( null === $server_name ) {
				unset( $_SERVER['SERVER_NAME'] );
			} else {
				$_SERVER['SERVER_NAME'] = $server_name;
			}
		}
	}

	/**
	 * @covers ::bbp_filter_subscription_user_ids
	 */
	public function test_bbp_filter_subscription_user_ids() {
		$participant_id = $this->factory->user->create();
		$forum_mod_id   = $this->factory->user->create();
		$moderator_id   = $this->factory->user->create();
		$keymaster_id   = $this->factory->user->create();
		$blocked_id     = $this->factory->user->create();

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $forum_mod_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		bbp_set_user_role( $keymaster_id, bbp_get_keymaster_role() );
		bbp_set_user_role( $blocked_id, bbp_get_blocked_role() );

		$parent_id = $this->factory->forum->create( array(
			'post_status' => bbp_get_hidden_status_id(),
		) );
		$forum_id  = $this->factory->forum->create( array(
			'post_parent' => $parent_id,
		) );
		$topic_id  = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );
		$reply_id  = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		bbp_add_moderator( $forum_id, $forum_mod_id );

		$this->assertSame(
			array( $forum_mod_id, $moderator_id, $keymaster_id ),
			array_values(
				bbp_filter_subscription_user_ids(
					array( $participant_id, $forum_mod_id, $moderator_id, $keymaster_id ),
					$forum_id,
					$topic_id,
					$reply_id
				)
			)
		);

		$public_id = $this->factory->forum->create();

		$this->assertSame(
			array( $participant_id ),
			array_values( bbp_filter_subscription_user_ids( array( $participant_id, $blocked_id ), $public_id ) )
		);

		$public_topic_id = $this->factory->topic->create( array(
			'post_parent' => $public_id,
			'topic_meta'  => array(
				'forum_id' => $public_id,
			),
		) );
		$public_reply_id = $this->factory->reply->create( array(
			'post_parent' => $public_topic_id,
			'reply_meta'  => array(
				'forum_id' => $public_id,
				'topic_id' => $public_topic_id,
			),
		) );
		$denied_cap    = 'read_topic';
		$filter_args   = array();
		$deny_read_cap = function( $caps, $cap, $user_id ) use ( &$denied_cap, $participant_id ) {
			if ( ( $cap === $denied_cap ) && ( $user_id === $participant_id ) ) {
				$caps = array( 'do_not_allow' );
			}

			return $caps;
		};
		$capture_args  = function( $can_view, $user_id, $forum_id, $topic_id, $reply_id ) use ( &$filter_args ) {
			$filter_args = compact( 'user_id', 'forum_id', 'topic_id', 'reply_id' );

			return $can_view;
		};

		add_filter( 'bbp_map_meta_caps', $deny_read_cap, 99, 3 );
		add_filter( 'bbp_subscription_user_can_view_forum', $capture_args, 10, 5 );
		$topic_results = array_values( bbp_filter_subscription_user_ids( array( $participant_id ), $public_id, $public_topic_id, $public_reply_id ) );

		$denied_cap = 'read_reply';
		$reply_results = array_values( bbp_filter_subscription_user_ids( array( $participant_id ), $public_id, $public_topic_id, $public_reply_id ) );
		remove_filter( 'bbp_map_meta_caps', $deny_read_cap, 99 );
		remove_filter( 'bbp_subscription_user_can_view_forum', $capture_args, 10 );

		$this->assertSame( array(), $topic_results );
		$this->assertSame( array(), $reply_results );
		$this->assertSame(
			array(
				'user_id'  => $participant_id,
				'forum_id' => $public_id,
				'topic_id' => $public_topic_id,
				'reply_id' => $public_reply_id,
			),
			$filter_args
		);
	}

	/**
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_bbp_notify_topic_subscribers() {
		$participant_id = $this->factory->user->create( array(
			'user_email' => 'participant@example.org',
		) );
		$moderator_id   = $this->factory->user->create( array(
			'user_email' => 'moderator@example.org',
		) );
		$author_id      = $this->factory->user->create();

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );
		$forum_id       = $this->factory->forum->create( array(
			'post_status' => bbp_get_hidden_status_id(),
		) );
		$topic_id       = $this->factory->topic->create( array(
			'post_author' => $author_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );
		$reply_id       = $this->factory->reply->create( array(
			'post_author' => $author_id,
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		bbp_add_user_topic_subscription( $participant_id, $topic_id );
		bbp_add_user_topic_subscription( $moderator_id, $topic_id );

		$mails       = array();
		$pre_wp_mail = function( $return, $atts ) use ( &$mails ) {
			$mails[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );

		$result = bbp_notify_topic_subscribers( $reply_id, $topic_id, $forum_id, array(), $author_id );
		remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );

		$this->assertTrue( $result );
		$this->assertCount( 1, $mails );
		$this->assertSame( 'moderator@example.org', $mails[0]['to'] );
		$this->assertNotContains( 'Bcc: moderator@example.org', $mails[0]['headers'] );
		$this->assertNotContains( 'Bcc: participant@example.org', $mails[0]['headers'] );

		$mails        = array();
		$filter_input = null;
		$custom_to    = function( $to ) use ( &$filter_input ) {
			$filter_input = $to;
			return 'archive@example.org';
		};
		add_filter( 'bbp_subscription_to_email', $custom_to );
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );
		try {
			$result = bbp_notify_topic_subscribers( $reply_id, $topic_id, $forum_id, array(), $author_id );
		} finally {
			remove_filter( 'bbp_subscription_to_email', $custom_to );
			remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );
		}

		$this->assertTrue( $result );
		$this->assertSame( bbp_get_do_not_reply_address(), $filter_input );
		$this->assertCount( 1, $mails );
		$this->assertSame( 'archive@example.org', $mails[0]['to'] );
		$this->assertContains( 'Bcc: moderator@example.org', $mails[0]['headers'] );
	}

	/**
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_bbp_notify_forum_subscribers() {
		$participant_id = $this->factory->user->create( array(
			'user_email' => 'participant@example.org',
		) );
		$moderator_id   = $this->factory->user->create( array(
			'user_email' => 'moderator@example.org',
		) );
		$author_id      = $this->factory->user->create();

		bbp_set_user_role( $participant_id, bbp_get_participant_role() );
		bbp_set_user_role( $moderator_id, bbp_get_moderator_role() );
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );
		$forum_id       = $this->factory->forum->create( array(
			'post_status' => bbp_get_hidden_status_id(),
		) );
		$topic_id       = $this->factory->topic->create( array(
			'post_author' => $author_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );

		bbp_add_user_forum_subscription( $participant_id, $forum_id );
		bbp_add_user_forum_subscription( $moderator_id, $forum_id );

		$mails       = array();
		$pre_wp_mail = function( $return, $atts ) use ( &$mails ) {
			$mails[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );

		$result = bbp_notify_forum_subscribers( $topic_id, $forum_id, array(), $author_id );
		remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );

		$this->assertTrue( $result );
		$this->assertCount( 1, $mails );
		$this->assertSame( 'moderator@example.org', $mails[0]['to'] );
		$this->assertNotContains( 'Bcc: moderator@example.org', $mails[0]['headers'] );
		$this->assertNotContains( 'Bcc: participant@example.org', $mails[0]['headers'] );

		$mails     = array();
		$custom_to = function() { return array( 'archive@example.org', 'records@example.org' ); };
		add_filter( 'bbp_subscription_to_email', $custom_to );
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );
		try {
			$result = bbp_notify_forum_subscribers( $topic_id, $forum_id, array(), $author_id );
		} finally {
			remove_filter( 'bbp_subscription_to_email', $custom_to );
			remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );
		}

		$this->assertTrue( $result );
		$this->assertCount( 1, $mails );
		$this->assertSame( array( 'archive@example.org', 'records@example.org' ), $mails[0]['to'] );
		$this->assertContains( 'Bcc: moderator@example.org', $mails[0]['headers'] );
		$this->assertNotContains( 'Bcc: participant@example.org', $mails[0]['headers'] );
	}

	/**
	 * @covers ::bbp_notify_forum_subscribers
	 * @ticket 2671
	 */
	public function test_bbp_notify_forum_subscribers_addresses_each_subscriber_privately() {
		$author_id = $this->factory->user->create();
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->factory->topic->create( array(
			'post_author' => $author_id,
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		$addresses = array( 'first@example.org', 'second@example.org' );
		foreach ( $addresses as $address ) {
			$subscriber_id = $this->factory->user->create( array( 'user_email' => $address ) );
			bbp_set_user_role( $subscriber_id, bbp_get_participant_role() );
			bbp_add_user_forum_subscription( $subscriber_id, $forum_id );
		}

		$from_email = function() { return 'noreply@example.org'; };
		add_filter( 'bbp_subscription_from_email', $from_email );
		try {
			$this->assertTrue( reset_phpmailer_instance() );
			bbp_notify_forum_subscribers( $topic_id, $forum_id, array(), $author_id );
			$mailer = tests_retrieve_phpmailer_instance();

			$this->assertCount( 2, $mailer->mock_sent, $mailer->ErrorInfo );
			$recipients = array();
			foreach ( $mailer->mock_sent as $mail ) {
				$this->assertCount( 1, $mail['to'] );
				$this->assertSame( array(), $mail['cc'] );
				$this->assertSame( array(), $mail['bcc'] );
				$recipients[] = $mail['to'][0][0];
			}
			$this->assertEqualsCanonicalizing( $addresses, $recipients );
		} finally {
			remove_filter( 'bbp_subscription_from_email', $from_email );
			reset_phpmailer_instance();
		}
	}

	/**
	 * @covers ::bbp_chunk_emails
	 */
	public function test_bbp_chunk_emails_sends_additional_chunks_and_returns_first_chunk() {
		$mail   = array();
		$limit  = function() {
			return 2;
		};
		$capture = function( $return, $atts ) use ( &$mail ) {
			$mail[] = $atts;

			return true;
		};
		$args = array(
			'to'          => 'forum@example.org',
			'subject'     => 'New reply',
			'message'     => 'A reply was posted.',
			'headers'     => array(
				'X-bbPress: test',
				'Bcc: first@example.org',
				'Bcc: second@example.org',
				'Bcc: third@example.org',
				'Bcc: fourth@example.org',
				'Bcc: fifth@example.org',
			),
			'attachments' => array(),
		);
		add_filter( 'bbp_get_bcc_chunk_limit', $limit );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		try {
			$filtered = bbp_chunk_emails( $args );

			$this->assertSame(
				array( 'X-bbPress: test', 'Bcc: first@example.org', 'Bcc: second@example.org' ),
				$filtered['headers']
			);
			$this->assertCount( 2, $mail );
			$this->assertSame( array( 'X-bbPress: test', 'Bcc: third@example.org', 'Bcc: fourth@example.org' ), $mail[0]['headers'] );
			$this->assertSame( array( 'X-bbPress: test', 'Bcc: fifth@example.org' ), $mail[1]['headers'] );
			$this->assertSame( $args['to'], $mail[0]['to'] );
			$this->assertSame( $args['subject'], $mail[0]['subject'] );

			$below_limit            = $args;
			$below_limit['headers'] = array( 'X-bbPress: test', 'Bcc: first@example.org' );
			$this->assertSame( $below_limit, bbp_chunk_emails( $below_limit ) );

			$exact_limit            = $args;
			$exact_limit['headers'] = array( 'X-bbPress: test', 'Bcc: first@example.org', 'Bcc: second@example.org' );
			$this->assertSame( $exact_limit, bbp_chunk_emails( $exact_limit ) );

			$without_bcc            = $args;
			$without_bcc['headers'] = array( 'X-bbPress: test' );
			$this->assertSame( $without_bcc, bbp_chunk_emails( $without_bcc ) );
			$this->assertCount( 2, $mail );
		} finally {
			remove_filter( 'bbp_get_bcc_chunk_limit', $limit );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
	}

	/**
	 * @covers ::bbp_chunk_emails
	 */
	public function test_bbp_chunk_emails_ignores_invalid_chunk_limits() {
		$args = array(
			'to'          => 'forum@example.org',
			'subject'     => 'New reply',
			'message'     => 'A reply was posted.',
			'headers'     => array(
				'Bcc: first@example.org',
				'Bcc: second@example.org',
			),
			'attachments' => array(),
		);
		$limit = 0;
		$filter = function() use ( &$limit ) {
			return $limit;
		};
		$sent = array();
		$capture = function( $return, $atts ) use ( &$sent ) {
			$sent[] = $atts;
			return true;
		};
		add_filter( 'bbp_get_bcc_chunk_limit', $filter );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		try {
			foreach ( array( 0, -1, 'invalid' ) as $limit ) {
				$this->assertSame( $args, bbp_chunk_emails( $args ) );
			}
			$this->assertSame( array(), $sent );
		} finally {
			remove_filter( 'bbp_get_bcc_chunk_limit', $filter );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
	}

	/**
	 * @covers ::bbp_chunk_emails
	 */
	public function test_bbp_chunk_emails_skips_invalid_mail_arguments() {
		$args = array(
			'to'          => 'forum@example.org',
			'subject'     => 'New reply',
			'message'     => 'A reply was posted.',
			'headers'     => array(
				'Bcc: first@example.org',
				'Bcc: second@example.org',
				'Bcc: third@example.org',
			),
			'attachments' => array(),
		);
		$limit   = static function() {
			return 2;
		};
		$mail    = array();
		$capture = static function( $return, $atts ) use ( &$mail ) {
			$mail[] = $atts;
			return true;
		};
		add_filter( 'bbp_get_bcc_chunk_limit', $limit );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		try {
			foreach ( array( 'to', 'subject', 'message', 'attachments' ) as $key ) {
				$invalid         = $args;
				$invalid[ $key ] = array( array( 'invalid' ) );
				$this->assertSame( $invalid, bbp_chunk_emails( $invalid ) );
			}
			$this->assertSame( array(), $mail );
		} finally {
			remove_filter( 'bbp_get_bcc_chunk_limit', $limit );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
	}

	/**
	 * @covers ::bbp_mail
	 * @covers ::bbp_chunk_emails
	 */
	public function test_bbp_chunk_emails_accepts_string_headers() {
		$mail    = array();
		$limit   = static function() {
			return 2;
		};
		$capture = static function( $return, $atts ) use ( &$mail ) {
			$mail[] = $atts;
			return true;
		};
		$args    = array(
			'to'          => 'forum@example.org',
			'subject'     => 'New reply',
			'message'     => 'A reply was posted.',
			'headers'     => bbp_get_email_header() . "\r\nBcc: first@example.org\r\nBcc: second@example.org\r\nBcc: third@example.org",
			'attachments' => array(),
		);
		add_filter( 'bbp_get_bcc_chunk_limit', $limit );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );

		try {
			$filtered = bbp_mail( $args );
			$this->assertSame( array( bbp_get_email_header(), 'Bcc: first@example.org', 'Bcc: second@example.org' ), $filtered['headers'] );
			$this->assertCount( 1, $mail );
			$this->assertSame( array( bbp_get_email_header(), 'Bcc: third@example.org' ), $mail[0]['headers'] );

			$args['headers'] = array( 'Bcc: first@example.org', array( 'Bcc: second@example.org' ) );
			$this->assertSame( $args, bbp_chunk_emails( $args ) );
			$this->assertCount( 1, $mail );

			$args['headers'] = bbp_get_email_header() . "\r\nBcc: first@example.org";
			$this->assertSame( $args, bbp_chunk_emails( $args ) );
			$this->assertCount( 1, $mail );
		} finally {
			remove_filter( 'bbp_get_bcc_chunk_limit', $limit );
			remove_filter( 'pre_wp_mail', $capture, 10 );
		}
	}

	/**
	 * @covers ::bbp_get_subscription_mail_args
	 */
	public function test_bbp_get_subscription_mail_args_sends_custom_copies_privately() {
		$add_copies = function( $headers ) {
			$headers   = array_diff( $headers, array( 'Bcc: removed@example.org' ) );
			$headers[] = 'cC: Records <records@example.org>, first@example.org';
			$headers[] = 'BCC: archive@example.org, bad-address';
			$headers[] = 'To: unused@example.org';
			return implode( "\r\n", $headers );
		};

		add_filter( 'bbp_subscription_mail_headers', $add_copies );
		try {
			$this->assertTrue( reset_phpmailer_instance() );
			$mail = bbp_get_subscription_mail_args( array( 'First <first@example.org>', 'removed@example.org' ) );
			$this->assertArrayNotHasKey( 'to', $mail );
			$this->assertTrue( bbp_send_subscription_emails( $mail['recipients'], 'Subject', 'Message', $mail['headers'] ) );
			$mailer = tests_retrieve_phpmailer_instance();

			$this->assertCount( 3, $mailer->mock_sent, $mailer->ErrorInfo );
			$recipients = array();
			foreach ( $mailer->mock_sent as $message ) {
				$this->assertCount( 1, $message['to'] );
				$this->assertSame( array(), $message['cc'] );
				$this->assertSame( array(), $message['bcc'] );
				$recipients[] = $message['to'][0];
			}
			$this->assertSame( array(
				array( 'first@example.org', 'First' ),
				array( 'records@example.org', 'Records' ),
				array( 'archive@example.org', '' ),
			), $recipients );
		} finally {
			remove_filter( 'bbp_subscription_mail_headers', $add_copies );
			reset_phpmailer_instance();
		}
	}

	/**
	 * @covers ::bbp_notify_topic_subscribers
	 */
	public function test_bbp_notify_topic_subscribers_redacts_password_protected_content() {
		$subscriber_id = $this->factory->user->create( array(
			'user_email' => 'subscriber@example.org',
		) );
		$author_id = $this->factory->user->create( array(
			'display_name' => 'Secret Author',
		) );

		bbp_set_user_role( $subscriber_id, bbp_get_participant_role() );
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );

		$forum_id = $this->factory->forum->create( array(
			'post_title' => 'Protected Forum',
		) );
		$topic_id = $this->factory->topic->create( array(
			'post_author'   => $author_id,
			'post_parent'   => $forum_id,
			'post_password' => 'password',
			'post_title'    => 'Protected Topic',
			'topic_meta'    => array(
				'forum_id' => $forum_id,
			),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_author'  => $author_id,
			'post_content' => 'Confidential reply body',
			'post_parent'  => $topic_id,
			'reply_meta'   => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );

		$this->assertTrue( bbp_add_user_topic_subscription( $subscriber_id, $topic_id ) );

		$mail = null;
		$pre_wp_mail = function( $return, $atts ) use ( &$mail ) {
			$mail = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );

		$result = bbp_notify_topic_subscribers( $reply_id, $topic_id, $forum_id, array(), $author_id );
		remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'Protected Forum', $mail['subject'] );
		$this->assertStringContainsString( 'Protected Topic', $mail['subject'] );
		$this->assertStringContainsString( 'password-protected discussion', $mail['message'] );
		$this->assertStringContainsString( bbp_get_reply_url( $reply_id ), $mail['message'] );
		$this->assertStringNotContainsString( 'Secret Author', $mail['message'] );
		$this->assertStringNotContainsString( 'Confidential reply body', $mail['message'] );
	}

	/**
	 * @covers ::bbp_notify_forum_subscribers
	 */
	public function test_bbp_notify_forum_subscribers_redacts_password_protected_content() {
		$subscriber_id = $this->factory->user->create( array(
			'user_email' => 'subscriber@example.org',
		) );
		$author_id = $this->factory->user->create( array(
			'display_name' => 'Secret Author',
		) );

		bbp_set_user_role( $subscriber_id, bbp_get_participant_role() );
		bbp_set_user_role( $author_id, bbp_get_keymaster_role() );

		$forum_id = $this->factory->forum->create( array(
			'post_password' => 'password',
			'post_title'    => 'Protected Forum',
		) );
		$topic_id = $this->factory->topic->create( array(
			'post_author'  => $author_id,
			'post_content' => 'Confidential topic body',
			'post_parent'  => $forum_id,
			'post_title'   => 'Protected Topic',
			'topic_meta'   => array(
				'forum_id' => $forum_id,
			),
		) );

		$this->assertTrue( bbp_add_user_forum_subscription( $subscriber_id, $forum_id ) );

		$mail = null;
		$pre_wp_mail = function( $return, $atts ) use ( &$mail ) {
			$mail = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $pre_wp_mail, 10, 2 );

		$result = bbp_notify_forum_subscribers( $topic_id, $forum_id, array(), $author_id );
		remove_filter( 'pre_wp_mail', $pre_wp_mail, 10 );

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'Protected Forum', $mail['subject'] );
		$this->assertStringContainsString( 'Protected Topic', $mail['subject'] );
		$this->assertStringContainsString( 'password-protected discussion', $mail['message'] );
		$this->assertStringContainsString( bbp_get_topic_permalink( $topic_id ), $mail['message'] );
		$this->assertStringNotContainsString( 'Secret Author', $mail['message'] );
		$this->assertStringNotContainsString( 'Confidential topic body', $mail['message'] );
	}

	/**
	 * @covers ::bbp_notify_subscribers
	 * @todo   Implement test_bbp_notify_subscribers().
	 */
	public function test_bbp_notify_subscribers() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_logout_url
	 */
	public function test_bbp_logout_url() {
		$url      = 'https://example.org/logout/';
		$redirect = home_url( '/forums/' );
		$result   = bbp_logout_url( $url, $redirect );
		$query    = array();
		wp_parse_str( wp_parse_url( $result, PHP_URL_QUERY ), $query );

		$this->assertSame( $redirect . '?loggedout=true', $query['redirect_to'] );
		$this->assertSame( $url . '?redirect_to=already-set', bbp_logout_url( $url . '?redirect_to=already-set', $redirect ) );
	}

	/**
	 * @covers ::bbp_logout_url
	 */
	public function test_bbp_logout_url_defaults_to_current_request() {
		$server = $_SERVER;
		$home   = wp_parse_url( home_url() );
		$host   = $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		try {
			$_SERVER['HTTP_HOST']    = $host;
			$_SERVER['REQUEST_URI']  = '/forums/topic/current/';
			$_SERVER['HTTP_REFERER'] = bbp_get_url_scheme() . $host . '/forums/topic/previous/';

			$result = bbp_logout_url( 'https://example.org/logout/' );
			$query  = array();
			wp_parse_str( wp_parse_url( $result, PHP_URL_QUERY ), $query );

			$this->assertSame( bbp_get_url_scheme() . $host . '/forums/topic/current/?loggedout=true', $query['redirect_to'] );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * @covers ::bbp_logout_url
	 */
	public function test_bbp_logout_url_defaults_to_forum_root_without_current_request() {
		$server = $_SERVER;

		try {
			unset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] );

			$result = bbp_logout_url( 'https://example.org/logout/' );
			$query  = array();
			wp_parse_str( wp_parse_url( $result, PHP_URL_QUERY ), $query );

			$this->assertSame( add_query_arg( 'loggedout', 'true', bbp_get_root_url() ), $query['redirect_to'] );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * @covers ::bbp_parse_args
	 * @todo   Implement test_bbp_parse_args().
	 */
	public function test_bbp_parse_args() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_get_global_post_field
	 * @todo   Implement test_bbp_get_global_post_field().
	 */
	public function test_bbp_get_global_post_field() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_verify_nonce_request
	 * @todo   Implement test_bbp_verify_nonce_request().
	 */
	public function test_bbp_verify_nonce_request() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_request_remove_empty_query_vars
	 */
	public function test_bbp_request_remove_empty_query_vars() {
		$routes = array(
			bbp_get_forum_post_type()  => bbp_get_forum_slug(),
			bbp_get_topic_post_type()  => bbp_get_topic_slug(),
			bbp_get_reply_post_type()  => bbp_get_reply_slug(),
			bbp_get_topic_tag_tax_id() => bbp_get_topic_tag_tax_slug(),
			bbp_get_view_rewrite_id()  => bbp_get_view_slug(),
		);
		$route_query_vars = array_keys( $routes );

		foreach ( $routes as $query_var => $route ) {
			$this->assertSame(
				array(),
				bbp_request( array( $query_var => '0' ) ),
				'/' . $route . '/0/'
			);
		}

		foreach ( array( '', '0', 0, false, array() ) as $empty_value ) {
			$query_vars              = array_fill_keys( $route_query_vars, $empty_value );
			$query_vars['unrelated'] = $empty_value;

			$this->assertSame(
				array( 'unrelated' => $empty_value ),
				bbp_request_remove_empty_query_vars( $query_vars )
			);
		}

		$query_vars = array_combine(
			$route_query_vars,
			array( 'forum-slug', 'topic-slug', 'reply-slug', 'topic-tag-slug', 'view-slug' )
		);

		$this->assertSame( $query_vars, bbp_request_remove_empty_query_vars( $query_vars ) );
	}

	/**
	 * @covers ::bbp_request_feed_trap
	 */
	public function test_bbp_request_feed_trap() {
		$query_vars = array( 'post_type' => bbp_get_topic_post_type(), 'paged' => 2 );
		$this->assertSame( $query_vars, bbp_request_feed_trap( $query_vars ) );
		$this->assertSame( array( 'feed' => 'rss2', 'post_type' => 'post' ), bbp_request_feed_trap( array( 'feed' => 'rss2', 'post_type' => 'post' ) ) );

		$view_id = bbp_get_view_rewrite_id();
		$this->assertSame(
			array( 'feed' => 'rss2', 'error' => 404 ),
			bbp_request_feed_trap( array( 'feed' => 'rss2', $view_id => 'missing-view' ) )
		);
	}

	/**
	 * @covers ::bbp_request_feed_trap
	 * @covers ::bbp_reset_post_query_flags
	 * @dataProvider missing_single_feed_post_types
	 */
	public function test_missing_single_feed_clears_singular_flags( $post_type_getter ) {
		$previous_user = get_current_user_id();
		$previous_type = isset( $_GET['type'] ) ? $_GET['type'] : null;
		$buffer_level  = ob_get_level();
		$stop_feed     = function() {
			throw new RuntimeException( 'Stop the feed after query setup.' );
		};

		try {
			$this->set_current_user( 0 );
			unset( $_GET['type'] );
			add_filter( 'wp_title_rss', $stop_feed, 1 );
			ob_start();

			bbp_request_feed_trap( array(
				'feed'      => 'rss2',
				'post_type' => $post_type_getter(),
				'p'         => PHP_INT_MAX,
			) );
			$this->fail( 'The feed renderer did not reach its title filter.' );
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'Stop the feed after query setup.', $error->getMessage() );
			$query = bbp_get_wp_query();
			$this->assertTrue( $query->is_feed() );
			$this->assertFalse( $query->is_comment_feed );
			$this->assertEmpty( $query->posts );
			$this->assertFalse( $query->is_singular() );
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			remove_filter( 'wp_title_rss', $stop_feed, 1 );
			if ( null === $previous_type ) {
				unset( $_GET['type'] );
			} else {
				$_GET['type'] = $previous_type;
			}
			wp_reset_query();
			$this->set_current_user( $previous_user );
		}
	}

	/**
	 * Post types whose single feeds should not retain singular flags when empty.
	 *
	 * @return array
	 */
	public static function missing_single_feed_post_types() {
		return array(
			'forum' => array( 'bbp_get_forum_post_type' ),
			'topic' => array( 'bbp_get_topic_post_type' ),
		);
	}

	/**
	 * @covers ::bbp_get_page_by_path
	 * @todo   Implement test_bbp_get_page_by_path().
	 */
	public function test_bbp_get_page_by_path() {
		// Remove the following lines when you implement this test.
		$this->markTestIncomplete(
			'This test has not been implemented yet.'
		);
	}

	/**
	 * @covers ::bbp_get_string_array_values
	 */
	public function test_bbp_get_string_array_values() {
		$values = array( '', '0', 'topic', true, false, 12, null, array(), new stdClass() );

		$this->assertSame( array( '0', 'topic' ), bbp_get_string_array_values( $values ) );
		$this->assertSame( array( 'topic' ), bbp_get_string_array_values( 'topic' ) );
	}

	/**
	 * @covers ::bbp_is_custom_post_type
	 */
	public function test_bbp_is_custom_post_type() {
		$forum_id      = $this->factory->forum->create();
		$forum_object  = (object) get_post( $forum_id )->to_array();
		$original_post = isset( $GLOBALS['post'] )
			? $GLOBALS['post']
			: null;

		try {
			$GLOBALS['post'] = get_post( $forum_id );
			$this->assertTrue( bbp_is_custom_post_type() );
			$this->assertTrue( bbp_is_custom_post_type( $forum_id ) );
			$this->assertTrue( bbp_is_custom_post_type( (float) $forum_id ) );
			$this->assertTrue( bbp_is_custom_post_type( (string) $forum_id ) );
			$this->assertTrue( bbp_is_custom_post_type( get_post( $forum_id ) ) );
			$this->assertTrue( bbp_is_custom_post_type( $forum_object ) );
			$this->assertTrue( bbp_is_custom_post_type( bbp_get_forum_post_type() ) );
			$this->assertTrue( bbp_is_custom_post_type( array( 'post', bbp_get_topic_post_type() ) ) );
			$this->assertFalse( bbp_is_custom_post_type( 'post' ) );
			$this->assertFalse( bbp_is_custom_post_type( array( 'post', 'page' ) ) );
			$this->assertFalse( bbp_is_custom_post_type( array() ) );
			$this->assertFalse( bbp_is_custom_post_type( array( true, new stdClass() ) ) );
			$this->assertTrue( bbp_is_custom_post_type( array( true, new stdClass(), bbp_get_reply_post_type() ) ) );
		} finally {
			$GLOBALS['post'] = $original_post;
		}
	}

	/**
	 * @covers ::bbp_get_password_protected_object_ids
	 * @covers ::bbp_is_password_protected
	 * @covers ::bbp_get_password_required_id
	 */
	public function test_bbp_get_password_protected_object_ids() {
		$parent_forum_id = $this->factory->forum->create( array( 'post_password' => 'parent-secret' ) );
		$forum_id = $this->factory->forum->create( array( 'post_parent' => $parent_forum_id ) );
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		$post_id = $this->factory->post->create( array( 'post_password' => 'post-secret' ) );

		$this->assertSame( array( $reply_id, $topic_id, $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( $reply_id ) );
		$this->assertSame( array( $reply_id, $topic_id, $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( get_post( $reply_id ) ) );
		$this->assertSame( array( $topic_id, $forum_id, $parent_forum_id, $reply_id ), bbp_get_password_protected_object_ids( array( $topic_id, 0, $reply_id, $topic_id ) ) );
		$this->assertSame( array( $topic_id, $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( $topic_id ) );
		$this->assertSame( array( $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( $forum_id ) );
		$this->assertSame( array(), bbp_get_password_protected_object_ids( $post_id ) );
		$this->assertSame( array(), bbp_get_password_protected_object_ids( 999999 ) );
		$this->assertSame( array(), bbp_get_password_protected_object_ids( 123, 'term' ) );
		$this->assertSame( $parent_forum_id, bbp_get_password_required_id( array( $topic_id, 0, $reply_id ) ) );

		$old_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = get_post( $reply_id );
		try {
			$this->assertSame( array(), bbp_get_password_protected_object_ids( array( 0 ) ) );
			$this->assertSame( array( $reply_id, $topic_id, $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( 0 ) );
		} finally {
			if ( null === $old_post ) {
				unset( $GLOBALS['post'] );
			} else {
				$GLOBALS['post'] = $old_post;
			}
		}

		$filter = function( $additional_ids, $object_id, $object_type ) use ( $topic_id ) {
			return ( ( 123 === $object_id ) && ( 'term' === $object_type ) )
				? array( 0, $topic_id, $topic_id )
				: $additional_ids;
		};
		add_filter( 'bbp_get_additional_password_protected_object_ids', $filter, 10, 3 );

		$cookie = 'wp-postpass_' . COOKIEHASH;
		$old_cookie = isset( $_COOKIE[ $cookie ] ) ? $_COOKIE[ $cookie ] : null;

		try {
			$this->assertSame( array( $topic_id, $forum_id, $parent_forum_id ), bbp_get_password_protected_object_ids( 123, 'term' ) );
			$this->assertTrue( bbp_is_password_protected( 123, 'term' ) );
			$this->assertSame( $parent_forum_id, bbp_get_password_required_id( 123, 'term' ) );

			require_once ABSPATH . WPINC . '/class-phpass.php';
			$hasher = new PasswordHash( 8, true );
			$_COOKIE[ $cookie ] = $hasher->HashPassword( 'parent-secret' );

			$this->assertTrue( bbp_is_password_protected( 123, 'term' ) );
			$this->assertSame( 0, bbp_get_password_required_id( 123, 'term' ) );
			$this->assertTrue( bbp_is_password_protected( $reply_id ) );
			$this->assertSame( 0, bbp_get_password_required_id( array( $topic_id, 0, $reply_id ) ) );
		} finally {
			remove_filter( 'bbp_get_additional_password_protected_object_ids', $filter, 10 );
			if ( null === $old_cookie ) {
				unset( $_COOKIE[ $cookie ] );
			} else {
				$_COOKIE[ $cookie ] = $old_cookie;
			}
		}
	}

	/**
	 * @covers ::bbp_is_password_protected
	 */
	public function test_bbp_is_password_protected() {
		$parent_forum_id = $this->factory->forum->create( array(
			'post_password' => 'password',
		) );
		$forum_id = $this->factory->forum->create( array(
			'post_parent' => $parent_forum_id,
		) );
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array(
				'forum_id' => $forum_id,
			),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array(
				'forum_id' => $forum_id,
				'topic_id' => $topic_id,
			),
		) );
		$post_id = $this->factory->post->create( array(
			'post_password' => 'password',
		) );

		$this->assertTrue( bbp_is_password_protected( $parent_forum_id ) );
		$this->assertTrue( bbp_is_password_protected( $forum_id ) );
		$this->assertTrue( bbp_is_password_protected( $topic_id ) );
		$this->assertTrue( bbp_is_password_protected( $reply_id ) );
		$this->assertFalse( bbp_is_password_protected( $post_id ) );
		$this->assertFalse( bbp_is_password_protected( 999999 ) );

		$filter = function( $retval, $object_id, $object_type ) {
			$this->assertFalse( $retval );
			$this->assertSame( 123, $object_id );
			$this->assertSame( 'term', $object_type );

			return true;
		};
		add_filter( 'bbp_is_password_protected', $filter, 10, 3 );

		$this->assertTrue( bbp_is_password_protected( 123, 'term' ) );

		remove_filter( 'bbp_is_password_protected', $filter, 10 );
	}

	/**
	 * @covers ::bbp_get_password_required_id
	 */
	public function test_bbp_get_password_required_id() {
		$parent_forum_id = $this->factory->forum->create( array(
			'post_password' => 'parent-secret',
		) );
		$forum_id = $this->factory->forum->create( array(
			'post_parent' => $parent_forum_id,
		) );
		$topic_id = $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'reply_meta'  => array( 'forum_id' => $forum_id, 'topic_id' => $topic_id ),
		) );
		$post_id = $this->factory->post->create( array(
			'post_password' => 'post-secret',
		) );

		$this->assertSame( $parent_forum_id, bbp_get_password_required_id( $parent_forum_id ) );
		$this->assertSame( $parent_forum_id, bbp_get_password_required_id( $forum_id ) );
		$this->assertSame( $parent_forum_id, bbp_get_password_required_id( $topic_id ) );
		$this->assertSame( $parent_forum_id, bbp_get_password_required_id( $reply_id ) );
		$this->assertSame( 0, bbp_get_password_required_id( $post_id ) );
		$this->assertSame( 0, bbp_get_password_required_id( 999999 ) );

		require_once ABSPATH . WPINC . '/class-phpass.php';
		$hasher = new PasswordHash( 8, true );
		$cookie = 'wp-postpass_' . COOKIEHASH;
		$old_cookie = isset( $_COOKIE[ $cookie ] ) ? $_COOKIE[ $cookie ] : null;
		$_COOKIE[ $cookie ] = $hasher->HashPassword( 'parent-secret' );

		try {
			$this->assertSame( 0, bbp_get_password_required_id( $forum_id ) );
			$this->assertSame( 0, bbp_get_password_required_id( $topic_id ) );
			$this->assertSame( 0, bbp_get_password_required_id( $reply_id ) );
		} finally {
			if ( null === $old_cookie ) {
				unset( $_COOKIE[ $cookie ] );
			} else {
				$_COOKIE[ $cookie ] = $old_cookie;
			}
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink() {
		$original_post_type = get_query_var( 'post_type' );

		set_query_var( 'post_type', 'post' );
		$this->assertTrue( bbp_do_not_guess_404_permalink( true ) );
		$this->assertFalse( bbp_do_not_guess_404_permalink( false ) );

		foreach ( bbp_get_post_types() as $post_type ) {
			set_query_var( 'post_type', $post_type );
			$this->assertFalse( apply_filters( 'do_redirect_guess_404_permalink', true ) );
		}

		set_query_var( 'post_type', array( 'post', bbp_get_topic_post_type() ) );
		$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );

		set_query_var( 'post_type', $original_post_type );
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink_for_hidden_topic_request() {
		global $wp;

		$original_request             = $wp->request;
		$original_name                = get_query_var( 'name' );
		$original_post_type           = get_query_var( 'post_type' );
		$topic_post_type              = get_post_type_object( bbp_get_topic_post_type() );
		$original_exclude_from_search = $topic_post_type->exclude_from_search;
		$original_publicly_queryable  = $topic_post_type->publicly_queryable;
		$forum_id                     = $this->factory->forum->create();
		$hidden_topic_id              = $this->factory->topic->create( array(
			'post_name'   => 'hidden-topic-request',
			'post_parent' => $forum_id,
			'post_status' => bbp_get_spam_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
		$public_topic_id              = $this->factory->topic->create( array(
			'post_name'   => 'hidden-topic-request-public',
			'post_parent' => $forum_id,
			'post_status' => bbp_get_public_status_id(),
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );

		// Reproduce the historical path where WordPress queried topics for a guess.
		$topic_post_type->exclude_from_search = false;
		$topic_post_type->publicly_queryable  = true;

		set_query_var( 'post_type', bbp_get_topic_post_type() );
		set_query_var( 'name', get_post_field( 'post_name', $hidden_topic_id ) );
		$wp->request = bbp_get_topic_slug() . '/' . get_post_field( 'post_name', $hidden_topic_id );
		$this->set_current_user( 0 );

		try {
			remove_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			$this->assertSame( get_permalink( $public_topic_id ), redirect_guess_404_permalink() );
			add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );

			$this->assertFalse( redirect_guess_404_permalink() );
		} finally {
			$wp->request = $original_request;
			set_query_var( 'name', $original_name );
			set_query_var( 'post_type', $original_post_type );
			$topic_post_type->exclude_from_search = $original_exclude_from_search;
			$topic_post_type->publicly_queryable  = $original_publicly_queryable;

			if ( false === has_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' ) ) {
				add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			}
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink_for_incomplete_route_roots() {
		global $wp;

		$original_request = $wp->request;
		$include_root     = true;
		$include_filter   = function () use ( &$include_root ) {
			return $include_root;
		};

		add_filter( 'bbp_include_root_slug', $include_filter );

		try {
			foreach ( array( true, false ) as $include_root ) {
				$route_roots = bbp_get_route_root_slugs();

				foreach ( $route_roots as $route_root ) {
					$wp->request = $route_root;
					$this->assertFalse( bbp_do_not_guess_404_permalink( true ), $route_root );

					$wp->request = strtoupper( $route_root );
					$this->assertFalse( bbp_do_not_guess_404_permalink( true ), strtoupper( $route_root ) );
				}

				$wp->request = bbp_get_topic_slug() . '/missing-topic';
				$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );

				$wp->request = bbp_get_topic_slug() . '-similar';
				$this->assertTrue( bbp_do_not_guess_404_permalink( true ) );

				$wp->request = bbp_get_forum_slug();
				$this->assertTrue( bbp_do_not_guess_404_permalink( true ) );
			}
		} finally {
			$wp->request = $original_request;
			remove_filter( 'bbp_include_root_slug', $include_filter );
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink_below_route_roots() {
		global $wp;

		$original_request   = $wp->request;
		$original_name      = get_query_var( 'name' );
		$original_post_type = get_query_var( 'post_type' );

		add_filter( 'bbp_include_root_slug', '__return_false' );

		try {
			$post_id = self::factory()->post->create( array( 'post_name' => 'zz1-route-target' ) );

			set_query_var( 'post_type', '' );
			set_query_var( 'name', 'zz1' );
			$wp->request = bbp_get_topic_slug() . '/test/*zz1*';

			remove_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			$this->assertSame( get_permalink( $post_id ), redirect_guess_404_permalink() );
			add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			$this->assertFalse( redirect_guess_404_permalink() );

			set_query_var( 'name', 'valid-name' );
			$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );

			foreach ( bbp_get_route_root_slugs() as $route_root ) {
				$wp->request = $route_root . '/test/valid-name';
				$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );

				$wp->request = strtoupper( $route_root ) . '/test/valid-name';
				$this->assertFalse( bbp_do_not_guess_404_permalink( true ), strtoupper( $route_root ) . ' child' );
			}

			$wp->request = '%54OPIC/test/valid-name';
			$this->assertFalse( bbp_do_not_guess_404_permalink( true ), 'percent-encoded mixed-case topic child' );

			$wp->request = ucfirst( bbp_get_topic_slug() ) . '/test/*zz1*';
			set_query_var( 'name', 'zz1' );
			$this->assertFalse( redirect_guess_404_permalink(), 'mixed-case topic child redirect' );

			$wp->request = bbp_get_topic_slug() . '-similar/zz1';
			set_query_var( 'name', 'zz1' );
			$this->assertTrue( bbp_do_not_guess_404_permalink( true ) );

			$wp->request = strtoupper( bbp_get_topic_slug() ) . '-similar/zz1';
			$this->assertTrue( bbp_do_not_guess_404_permalink( true ) );

			remove_filter( 'bbp_include_root_slug', '__return_false' );
			$wp->request = bbp_get_topic_slug() . '/test/valid-name';
			set_query_var( 'name', 'valid-name' );
			$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );
		} finally {
			$wp->request = $original_request;
			set_query_var( 'name', $original_name );
			set_query_var( 'post_type', $original_post_type );
			if ( false === has_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' ) ) {
				add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			}
			remove_filter( 'bbp_include_root_slug', '__return_false' );
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink_for_normalized_route_root_requests() {
		global $wp;

		$original_request = $wp->request;

		add_filter( 'bbp_include_root_slug', '__return_false' );

		try {
			$route_roots = bbp_get_route_root_slugs();

			foreach ( $route_roots as $route_root ) {
				$requests = array(
					'/' . $route_root,
					'/' . $route_root . '/',
					'/' . $route_root . '/?example=value',
				);

				foreach ( $requests as $request ) {
					$wp->request = trim( wp_parse_url( $request, PHP_URL_PATH ), '/' );

					$this->assertSame( $route_root, $wp->request, $request . ' normalization' );
					$this->assertFalse( bbp_do_not_guess_404_permalink( true ), $request . ' redirect' );
				}
			}
		} finally {
			$wp->request = $original_request;
			remove_filter( 'bbp_include_root_slug', '__return_false' );
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 */
	public function test_bbp_do_not_guess_404_permalink_for_custom_route_roots() {
		global $wp;

		$original_request = $wp->request;
		$slug_options     = array(
			'_bbp_topic_slug'       => 'discussion',
			'_bbp_topic_tag_slug'   => 'discussion-label',
			'_bbp_reply_slug'       => 'response',
			'_bbp_user_slug'        => 'members',
			'_bbp_view_slug'        => 'collection',
			'_bbp_user_subs_slug'   => 'following',
			'_bbp_unsubscribe_slug' => 'leave',
		);
		$original_options = array();

		add_filter( 'bbp_include_root_slug', '__return_false' );

		try {
			foreach ( $slug_options as $option_name => $slug ) {
				$original_options[ $option_name ] = get_option( $option_name, false );
				update_option( $option_name, $slug );
			}

			$route_roots = bbp_get_route_root_slugs();

			$this->assertSame( array_values( $slug_options ), $route_roots );

			foreach ( $route_roots as $route_root ) {
				$wp->request = $route_root;
				$this->assertFalse( bbp_do_not_guess_404_permalink( true ), $route_root );
			}
		} finally {
			foreach ( $original_options as $option_name => $slug ) {
				if ( false === $slug ) {
					delete_option( $option_name );
				} else {
					update_option( $option_name, $slug );
				}
			}

			$wp->request = $original_request;
			remove_filter( 'bbp_include_root_slug', '__return_false' );
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 * @covers ::bbp_get_route_root_slugs
	 */
	public function test_bbp_do_not_guess_404_permalink_for_filtered_route_root() {
		global $wp;

		$original_request = $wp->request;
		$filter           = function ( $route_roots ) {
			$route_roots[] = 'archive';

			return $route_roots;
		};

		add_filter( 'bbp_get_route_root_slugs', $filter );

		try {
			$wp->request = 'archive';

			$this->assertContains( 'archive', bbp_get_route_root_slugs() );
			$this->assertFalse( bbp_do_not_guess_404_permalink( true ) );
		} finally {
			$wp->request = $original_request;
			remove_filter( 'bbp_get_route_root_slugs', $filter );
		}
	}

	/**
	 * @covers ::bbp_do_not_guess_404_permalink
	 * @covers ::redirect_guess_404_permalink
	 */
	public function test_incomplete_route_roots_do_not_start_canonical_redirect_chain() {
		global $wp;

		$original_request   = $wp->request;
		$original_name      = get_query_var( 'name' );
		$original_post_type = get_query_var( 'post_type' );

		add_filter( 'bbp_include_root_slug', '__return_false' );
		set_query_var( 'name', 'topic' );
		set_query_var( 'post_type', '' );

		try {
			$route_roots = bbp_get_route_root_slugs();

			foreach ( $route_roots as $route_root ) {
				$post_id     = self::factory()->post->create( array( 'post_name' => $route_root . '-unrelated-target' ) );
				$wp->request = $route_root;
				set_query_var( 'name', $route_root );

				remove_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
				$this->assertSame( get_permalink( $post_id ), redirect_guess_404_permalink(), $route_root . ' reproduction' );
				add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );

				$this->assertFalse( redirect_guess_404_permalink(), $route_root . ' redirect' );

				$wp->request = strtoupper( $route_root );
				set_query_var( 'name', strtoupper( $route_root ) );
				$this->assertFalse( redirect_guess_404_permalink(), strtoupper( $route_root ) . ' redirect' );
			}

			$post_id     = self::factory()->post->create( array( 'post_name' => 'topic-nearby-target' ) );
			$wp->request = bbp_get_topic_slug() . '-similar';
			set_query_var( 'name', 'topic-nearby' );
			$this->assertSame( get_permalink( $post_id ), redirect_guess_404_permalink() );
		} finally {
			$wp->request = $original_request;
			if ( false === has_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' ) ) {
				add_filter( 'do_redirect_guess_404_permalink', 'bbp_do_not_guess_404_permalink' );
			}
			remove_filter( 'bbp_include_root_slug', '__return_false' );
			set_query_var( 'name', $original_name );
			set_query_var( 'post_type', $original_post_type );
		}
	}

	/**
	 * @covers ::bbp_set_404
	 */
	public function test_bbp_set_404() {
		$query                          = new WP_Query();
		$query->post                    = self::factory()->post->create_and_get();
		$query->posts                   = array( $query->post );
		$query->post_count              = 1;
		$query->found_posts             = 1;
		$query->max_num_pages           = 1;
		$query->queried_object          = $query->post;
		$query->queried_object_id       = $query->post->ID;
		$query->is_feed                 = true;
		$query->is_embed                = true;
		$query->bbp_is_edit             = true;
		$query->bbp_is_forum_edit       = true;
		$query->bbp_is_topic_edit       = true;
		$query->bbp_is_reply_edit       = true;
		$query->bbp_is_topic_tag_edit   = true;
		$query->bbp_is_single_user_edit = true;
		bbp_set_404( $query );
		$this->assertTrue( $query->is_404() );
		$this->assertFalse( $query->is_feed );
		$this->assertFalse( $query->is_embed );
		$this->assertFalse( $query->bbp_is_edit );
		$this->assertFalse( $query->bbp_is_forum_edit );
		$this->assertFalse( $query->bbp_is_topic_edit );
		$this->assertFalse( $query->bbp_is_reply_edit );
		$this->assertFalse( $query->bbp_is_topic_tag_edit );
		$this->assertFalse( $query->bbp_is_single_user_edit );
		$this->assertSame( array(), $query->posts );
		$this->assertNull( $query->post );
		$this->assertSame( 0, $query->post_count );
		$this->assertSame( 0, $query->found_posts );
		$this->assertSame( 0, $query->max_num_pages );
		$this->assertNull( $query->queried_object );
		$this->assertSame( 0, $query->queried_object_id );
	}

	/**
	 * @covers ::bbp_set_404
	 */
	public function test_bbp_set_404_clears_main_query_edit_state() {
		global $wp_query;

		$previous_query           = $wp_query;
		$query                    = new WP_Query();
		$query->bbp_is_edit       = true;
		$query->bbp_is_forum_edit = true;
		$wp_query                 = $query;

		try {
			$this->assertTrue( bbp_is_edit() );
			$this->assertTrue( bbp_is_forum_edit() );

			bbp_set_404( $query );

			$this->assertFalse( bbp_is_edit() );
			$this->assertFalse( bbp_is_forum_edit() );
		} finally {
			$wp_query = $previous_query;
		}
	}

	/**
	 * @covers ::bbp_set_404
	 */
	public function test_bbp_set_404_clears_main_feed_request() {
		global $wp, $wp_query;

		$previous_query         = $wp_query;
		$had_feed               = array_key_exists( 'feed', $wp->query_vars );
		$previous_feed          = $had_feed ? $wp->query_vars['feed'] : null;
		$query                  = new WP_Query();
		$secondary              = new WP_Query();
		$query->is_feed         = true;
		$secondary->is_feed     = true;
		$wp_query               = $query;
		$wp->query_vars['feed'] = 'rss2';

		try {
			bbp_set_404( $secondary );
			$this->assertSame( 'rss2', $wp->query_vars['feed'] );

			bbp_set_404( $query );
			$this->assertSame( '', $wp->query_vars['feed'] );
			$this->assertFalse( $query->is_feed );
		} finally {
			$wp_query = $previous_query;
			if ( $had_feed ) {
				$wp->query_vars['feed'] = $previous_feed;
			} else {
				unset( $wp->query_vars['feed'] );
			}
		}
	}

	public static function post_types_created_in_trash() {
		return array(
			'topic' => array( 'topic' ),
			'reply' => array( 'reply' ),
		);
	}

	private function create_post_in_trash( $type, $args = array() ) {
		$forum_id = $this->factory->forum->create();
		$topic    = array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		);

		$args['post_status'] = bbp_get_trash_status_id();

		if ( 'topic' === $type ) {
			return $this->factory->topic->create( $topic + $args );
		}

		$topic_id            = $this->factory->topic->create( $topic );
		$args['post_parent'] = $topic_id;
		$args['reply_meta']  = array(
			'forum_id' => $forum_id,
			'topic_id' => $topic_id,
		);

		return $this->factory->reply->create( $args );
	}

	/**
	 * @ticket BBP3811
	 * @dataProvider post_types_created_in_trash
	 * @covers ::bbp_set_initial_trash_meta
	 */
	public function test_posts_created_in_trash_restore_as_pending( $type ) {
		$post_id = $this->create_post_in_trash( $type );

		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $post_id ) );
		$this->assertNotFalse( wp_untrash_post( $post_id ) );

		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $post_id ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_trash_meta_status' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_trash_meta_time' ) );
	}

	/**
	 * @ticket BBP3811
	 * @dataProvider post_types_created_in_trash
	 * @covers ::bbp_set_initial_trash_meta
	 */
	public function test_posts_created_in_trash_expire_after_the_retention_period( $type ) {
		$expired = time() - ( ( EMPTY_TRASH_DAYS + 1 ) * DAY_IN_SECONDS );
		$before  = time();
		$post_id = $this->create_post_in_trash( $type, array(
			'post_date' => gmdate( 'Y-m-d H:i:s', $expired ),
		) );

		// Retention starts when the post enters the Trash, even for a backdated post.
		$trashed = (int) get_post_meta( $post_id, '_wp_trash_meta_time', true );
		$this->assertGreaterThanOrEqual( $before, $trashed );
		$this->assertLessThanOrEqual( time(), $trashed );

		wp_scheduled_delete();
		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $post_id ) );

		update_post_meta( $post_id, '_wp_trash_meta_time', $expired );
		wp_scheduled_delete();
		$this->assertNull( get_post( $post_id ) );
	}

	/**
	 * @ticket BBP3811
	 * @covers ::bbp_set_initial_trash_meta
	 */
	public function test_initial_trash_meta_preserves_each_supplied_value() {
		$time     = time() - DAY_IN_SECONDS;
		$topic_id = $this->create_post_in_trash( 'topic', array(
			'meta_input' => array( '_wp_trash_meta_status' => bbp_get_closed_status_id() ),
		) );
		$reply_id = $this->create_post_in_trash( 'reply', array(
			'meta_input' => array( '_wp_trash_meta_time' => $time ),
		) );

		$this->assertSame( array( bbp_get_closed_status_id() ), get_post_meta( $topic_id, '_wp_trash_meta_status', false ) );
		$this->assertCount( 1, get_post_meta( $topic_id, '_wp_trash_meta_time', false ) );
		$this->assertSame( array( (string) $time ), get_post_meta( $reply_id, '_wp_trash_meta_time', false ) );
		$this->assertSame( array( bbp_get_pending_status_id() ), get_post_meta( $reply_id, '_wp_trash_meta_status', false ) );
	}

	/**
	 * @ticket BBP3811
	 * @covers ::bbp_set_initial_trash_meta
	 */
	public function test_initial_trash_meta_ignores_forums_and_wordpress_posts() {
		foreach ( array( bbp_get_forum_post_type(), 'post' ) as $type ) {
			$post_id = $this->factory->post->create( array(
				'post_type'   => $type,
				'post_status' => bbp_get_trash_status_id(),
			) );

			$this->assertSame( bbp_get_trash_status_id(), get_post_status( $post_id ) );
			$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_trash_meta_status' ) );
			$this->assertFalse( metadata_exists( 'post', $post_id, '_wp_trash_meta_time' ) );
		}
	}

	/**
	 * @covers ::bbp_save_trash_meta_before_spam
	 * @covers ::bbp_restore_trash_meta_after_spam
	 */
	public function test_trashed_topic_keeps_its_closed_status_and_trash_date_after_spam() {
		$topic_id   = $this->factory->topic->create( array( 'post_status' => bbp_get_closed_status_id() ) );
		$comment_id = $this->factory->comment->create( array(
			'comment_post_ID'  => $topic_id,
			'comment_approved' => '1',
		) );
		$trash_time = time() - DAY_IN_SECONDS;

		wp_trash_post( $topic_id );
		update_post_meta( $topic_id, '_wp_trash_meta_time', $trash_time );
		bbp_spam_topic( $topic_id );
		bbp_unspam_topic( $topic_id );

		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( bbp_get_closed_status_id(), get_post_meta( $topic_id, '_wp_trash_meta_status', true ) );
		$this->assertSame( (string) $trash_time, get_post_meta( $topic_id, '_wp_trash_meta_time', true ) );
		$this->assertSame( 'post-trashed', get_comment( $comment_id )->comment_approved );
		$this->assertFalse( metadata_exists( 'post', $topic_id, '_bbp_spam_meta_trash' ) );

		wp_untrash_post( $topic_id );
		$this->assertSame( bbp_get_closed_status_id(), get_post_status( $topic_id ) );
		$this->assertSame( '1', get_comment( $comment_id )->comment_approved );
	}

	/**
	 * @covers ::bbp_save_trash_meta_before_spam
	 * @covers ::bbp_restore_trash_meta_after_spam
	 */
	public function test_trashed_reply_stays_pending_when_restored_after_spam() {
		$topic_id = $this->factory->topic->create();
		$reply_id = $this->factory->reply->create( array(
			'post_parent' => $topic_id,
			'post_status' => bbp_get_pending_status_id(),
			'reply_meta'  => array( 'topic_id' => $topic_id ),
		) );

		wp_trash_post( $reply_id );
		bbp_spam_reply( $reply_id );
		bbp_unspam_reply( $reply_id );

		$this->assertSame( bbp_get_trash_status_id(), get_post_status( $reply_id ) );
		$this->assertFalse( metadata_exists( 'post', $reply_id, '_bbp_spam_meta_trash' ) );

		wp_untrash_post( $reply_id );
		$this->assertSame( bbp_get_pending_status_id(), get_post_status( $reply_id ) );
	}
}
