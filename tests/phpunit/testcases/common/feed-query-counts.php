<?php

/**
 * Tests for feed query row counts.
 *
 * @group common
 * @group feeds
 */
class BBP_Tests_Common_Feed_Query_Counts extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 * @covers ::bbp_display_replies_feed_rss2
	 */
	public function test_feed_queries_skip_unused_found_rows_by_default() {
		$topic_args = $this->capture_feed_args( 'bbp_display_topics_feed_rss2', 'bbp_after_has_topics_parse_args' );
		$reply_args = $this->capture_feed_args( 'bbp_display_replies_feed_rss2', 'bbp_after_has_replies_parse_args' );

		$this->assertTrue( $topic_args['no_found_rows'] );
		$this->assertTrue( $reply_args['no_found_rows'] );
		$this->assertStringNotContainsString( 'SQL_CALC_FOUND_ROWS', bbp_get_topic_loop_query( $topic_args )->request );
		$this->assertStringNotContainsString( 'SQL_CALC_FOUND_ROWS', bbp_get_reply_loop_query( $reply_args )->request );
	}

	/**
	 * @covers ::bbp_display_topics_feed_rss2
	 * @covers ::bbp_display_replies_feed_rss2
	 */
	public function test_feed_queries_allow_explicit_found_row_counts() {
		$args = array( 'no_found_rows' => false );
		$this->assertFalse( $this->capture_feed_args( 'bbp_display_topics_feed_rss2', 'bbp_after_has_topics_parse_args', $args )['no_found_rows'] );
		$this->assertFalse( $this->capture_feed_args( 'bbp_display_replies_feed_rss2', 'bbp_after_has_replies_parse_args', $args )['no_found_rows'] );
	}

	private function capture_feed_args( $renderer, $hook, $input = array() ) {
		$captured = null;
		$callback = function( $args ) use ( &$captured ) {
			$captured = $args;
			throw new RuntimeException( 'Feed query args captured.' );
		};

		add_filter( $hook, $callback, 999 );
		ob_start();
		set_error_handler( function( $level, $message ) {
			return E_WARNING === $level && 0 === strpos( $message, 'Cannot modify header information' );
		}, E_WARNING );
		try {
			$renderer( $input );
		} catch ( RuntimeException $e ) {
			if ( 'Feed query args captured.' !== $e->getMessage() ) {
				throw $e;
			}
		} finally {
			restore_error_handler();
			ob_end_clean();
			remove_filter( $hook, $callback, 999 );
		}

		return $captured;
	}
}
