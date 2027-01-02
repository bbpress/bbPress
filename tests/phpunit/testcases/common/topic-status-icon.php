<?php

/**
 * Tests for topic status icons and hidden labels in the default topic loop.
 *
 * @group common
 * @group template
 * @group topics
 * @ticket 3818
 */
class BBP_Tests_Common_Topic_Status_Icon extends BBP_UnitTestCase {

	private function create_topic( $forum_id ) {
		return $this->factory->topic->create( array(
			'post_parent' => $forum_id,
			'topic_meta'  => array( 'forum_id' => $forum_id ),
		) );
	}

	private function render_topic_rows( $args ) {
		$old_query = bbpress()->topic_query;
		$old_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$rows      = array();

		try {
			$this->assertTrue( bbp_has_topics( array_merge( array(
				'posts_per_page' => -1,
				'show_stickies'  => false,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			), $args ) ) );

			while ( bbp_topics() ) {
				bbp_the_topic();

				ob_start();
				require BBP_PLUGIN_DIR . 'templates/default/bbpress/loop-single-topic.php';
				$rows[ bbp_get_topic_id() ] = ob_get_clean();
			}
		} finally {
			bbpress()->topic_query = $old_query;

			if ( null === $old_post ) {
				unset( $GLOBALS['post'] );
			} else {
				$GLOBALS['post'] = $old_post;
			}
		}

		return $rows;
	}

	private function get_xpath( $markup ) {
		$document = new DOMDocument();
		$document->loadHTML( '<!doctype html><html><body>' . $markup . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );

		return new DOMXPath( $document );
	}

	private function assert_topic_indicators( $xpath, $type, $closed ) {
		$labels = array();

		if ( 'normal' !== $type ) {
			$labels['bbp-topic-sticky'] = 'super-sticky' === $type ? 'Super Sticky' : 'Sticky';
		}

		if ( $closed ) {
			$labels['bbp-topic-closed'] = 'Closed';
		} else {
			$labels['bbp-topic-open screen-reader-text'] = 'Open';
		}

		$spans = $xpath->query( '//li[@class="bbp-topic-title"]/a[@class="bbp-topic-permalink"]/preceding-sibling::span[not(@class="bbp-row-actions")]' );

		$this->assertSame( count( $labels ), $spans->length );
		$this->assertSame( 0, $xpath->query( '//svg | //path | //a[@class="bbp-topic-permalink"]//span' )->length );

		$index = 0;
		foreach ( $labels as $class => $text ) {
			$span = $spans->item( $index++ );

			$this->assertSame( $class, $span->getAttribute( 'class' ) );
			$this->assertSame( $text, $span->textContent );
			$this->assertSame( 1, $span->childNodes->length );
			$this->assertSame( XML_TEXT_NODE, $span->firstChild->nodeType );
			$this->assertFalse( $span->hasAttribute( 'aria-hidden' ) );
			$this->assertFalse( $span->hasAttribute( 'tabindex' ) );
		}
	}

	/**
	 * @dataProvider topic_types
	 */
	public function test_closed_topics_have_one_span_per_indicator_before_the_title( $type ) {
		$forum_id = $this->factory->forum->create();
		$open     = $this->create_topic( $forum_id );
		$closed   = $this->create_topic( $forum_id );

		bbp_close_topic( $closed );

		if ( 'normal' !== $type ) {
			bbp_stick_topic( $closed, 'super-sticky' === $type );
		}

		$rows  = $this->render_topic_rows( array(
			'post_parent'   => $forum_id,
			'show_stickies' => 'normal' !== $type,
		) );
		$xpath = $this->get_xpath( $rows[ $closed ] );
		$link  = $xpath->query( '//a[@class="bbp-topic-permalink"]' );

		$this->assertCount( 2, $rows );
		$this->assert_topic_indicators( $xpath, $type, true );
		$this->assert_topic_indicators( $this->get_xpath( $rows[ $open ] ), 'normal', false );
		$this->assertSame( 1, $link->length );
		$this->assertSame( bbp_get_topic_permalink( $closed ), $link->item( 0 )->getAttribute( 'href' ) );
		$this->assertSame( bbp_get_topic_title( $closed ), $link->item( 0 )->textContent );

		if ( 'normal' !== $type ) {
			$classes = preg_split( '/\s+/', $xpath->query( '//ul[@id="bbp-topic-' . $closed . '"]' )->item( 0 )->getAttribute( 'class' ) );
			$this->assertContains( $type, $classes );
			$this->assertSame( $closed, key( $rows ) );
		}
	}

	public static function topic_types() {
		return array(
			'ordinary'     => array( 'normal' ),
			'sticky'       => array( 'sticky' ),
			'super sticky' => array( 'super-sticky' ),
		);
	}

	/**
	 * @dataProvider topic_types
	 */
	public function test_open_topics_have_pins_only_when_sticky( $type ) {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );

		if ( 'normal' !== $type ) {
			bbp_stick_topic( $topic_id, 'super-sticky' === $type );
		}

		$rows  = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$xpath = $this->get_xpath( $rows[ $topic_id ] );
		$this->assert_topic_indicators( $xpath, $type, false );
		$this->assertSame( bbp_get_topic_permalink( $topic_id ), $xpath->query( '//a[@class="bbp-topic-permalink"]' )->item( 0 )->getAttribute( 'href' ) );
	}

	/**
	 * @dataProvider sticky_types
	 */
	public function test_unsticking_and_reopening_update_icons_independently( $type ) {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );
		bbp_stick_topic( $topic_id, 'super-sticky' === $type );
		bbp_close_topic( $topic_id );

		$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$this->assert_topic_indicators( $this->get_xpath( $rows[ $topic_id ] ), $type, true );

		bbp_unstick_topic( $topic_id );
		$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$this->assert_topic_indicators( $this->get_xpath( $rows[ $topic_id ] ), 'normal', true );

		bbp_stick_topic( $topic_id, 'super-sticky' === $type );
		bbp_open_topic( $topic_id );
		$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$this->assert_topic_indicators( $this->get_xpath( $rows[ $topic_id ] ), $type, false );
	}

	public static function sticky_types() {
		return array(
			'sticky'       => array( 'sticky' ),
			'super sticky' => array( 'super-sticky' ),
		);
	}

	/**
	 * @dataProvider sticky_types
	 */
	public function test_sticky_label_uses_topic_type_context_and_escapes_the_translation( $type ) {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );
		bbp_stick_topic( $topic_id, 'super-sticky' === $type );
		add_filter( 'gettext_with_context', array( $this, 'translate_topic_type' ), 10, 4 );

		try {
			$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		} finally {
			remove_filter( 'gettext_with_context', array( $this, 'translate_topic_type' ), 10 );
		}

		$text  = 'super-sticky' === $type ? 'Super Sticky' : 'Sticky';
		$xpath = $this->get_xpath( $rows[ $topic_id ] );
		$this->assertStringContainsString( '&lt;' . $text . ' &amp; translated&gt;', $rows[ $topic_id ] );
		$this->assertSame( '<' . $text . ' & translated>', $xpath->query( '//span[@class="bbp-topic-sticky"]' )->item( 0 )->textContent );
	}

	public function translate_topic_type( $translation, $text, $context, $domain ) {
		return ( 'bbpress' === $domain && 'Topic type' === $context && in_array( $text, array( 'Sticky', 'Super Sticky' ), true ) )
			? '<' . $text . ' & translated>'
			: $translation;
	}

	public function test_reopening_a_topic_removes_the_lock_and_updates_the_hidden_status() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );

		bbp_close_topic( $topic_id );
		$closed_rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$this->assert_topic_indicators( $this->get_xpath( $closed_rows[ $topic_id ] ), 'normal', true );

		bbp_open_topic( $topic_id );
		$open_rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		$this->assert_topic_indicators( $this->get_xpath( $open_rows[ $topic_id ] ), 'normal', false );
	}

	public function test_closed_locks_follow_both_row_stripes() {
		$forum_id = $this->factory->forum->create();
		$topics   = array( $this->create_topic( $forum_id ), $this->create_topic( $forum_id ) );

		foreach ( $topics as $topic_id ) {
			bbp_close_topic( $topic_id );
		}

		$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );

		foreach ( array( 'odd', 'even' ) as $index => $stripe ) {
			$topic_id = $topics[ $index ];
			$xpath    = $this->get_xpath( $rows[ $topic_id ] );
			$classes  = preg_split( '/\s+/', $xpath->query( '//ul[@id="bbp-topic-' . $topic_id . '"]' )->item( 0 )->getAttribute( 'class' ) );

			$this->assertContains( $stripe, $classes );
			$this->assert_topic_indicators( $xpath, 'normal', true );
		}
	}

	/**
	 * @dataProvider status_labels
	 */
	public function test_status_label_uses_topic_status_context_and_escapes_the_translation( $closed, $text ) {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );

		if ( $closed ) {
			bbp_close_topic( $topic_id );
		}
		add_filter( 'gettext_with_context', array( $this, 'translate_topic_status' ), 10, 4 );

		try {
			$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		} finally {
			remove_filter( 'gettext_with_context', array( $this, 'translate_topic_status' ), 10 );
		}

		$this->assertStringContainsString( '&lt;' . $text . ' &amp; translated&gt;', $rows[ $topic_id ] );
		$xpath = $this->get_xpath( $rows[ $topic_id ] );
		$class = $closed ? 'bbp-topic-closed' : 'bbp-topic-open screen-reader-text';
		$this->assertSame( '<' . $text . ' & translated>', $xpath->query( '//span[@class="' . $class . '"]' )->item( 0 )->textContent );
	}

	public static function status_labels() {
		return array(
			'closed' => array( true, 'Closed' ),
			'open'   => array( false, 'Open' ),
		);
	}

	public function translate_topic_status( $translation, $text, $context, $domain ) {
		return ( 'bbpress' === $domain && 'Topic status' === $context && in_array( $text, array( 'Closed', 'Open' ), true ) )
			? '<' . $text . ' & translated>'
			: $translation;
	}

	/**
	 * @dataProvider other_statuses
	 */
	public function test_other_statuses_are_not_described_as_open( $status ) {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );
		$old_user = get_current_user_id();
		$user_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
		self::set_current_user( $user_id );
		wp_update_post( array( 'ID' => $topic_id, 'post_status' => $status ) );

		try {
			$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id, 'post_status' => $status ) );
		} finally {
			self::set_current_user( $old_user );
		}

		$this->assertCount( 1, $rows );
		$this->assertStringNotContainsString( 'bbp-topic-open', $rows[ $topic_id ] );
		$this->assertStringNotContainsString( 'bbp-topic-closed', $rows[ $topic_id ] );
		$this->assertStringNotContainsString( 'bbp-topic-sticky', $rows[ $topic_id ] );
	}

	public static function other_statuses() {
		return array(
			'pending' => array( 'pending' ),
			'spam'    => array( 'spam' ),
			'trash'   => array( 'trash' ),
		);
	}

	public function test_title_hooks_keep_their_order_around_the_icon_and_link() {
		$forum_id = $this->factory->forum->create();
		$topic_id = $this->create_topic( $forum_id );
		bbp_close_topic( $topic_id );
		bbp_stick_topic( $topic_id );
		add_action( 'bbp_theme_before_topic_title', array( $this, 'before_title' ) );
		add_action( 'bbp_theme_after_topic_title', array( $this, 'after_title' ) );

		try {
			$rows = $this->render_topic_rows( array( 'post_parent' => $forum_id ) );
		} finally {
			remove_action( 'bbp_theme_before_topic_title', array( $this, 'before_title' ) );
			remove_action( 'bbp_theme_after_topic_title', array( $this, 'after_title' ) );
		}

		$xpath = $this->get_xpath( $rows[ $topic_id ] );
		$this->assertSame( 1, $xpath->query( '//span[@class="before-title"]/following-sibling::*[1][@class="bbp-topic-sticky"]' )->length );
		$this->assertSame( 1, $xpath->query( '//span[@class="bbp-topic-sticky"]/following-sibling::*[1][self::span[@class="bbp-topic-closed"]]' )->length );
		$this->assertSame( 1, $xpath->query( '//span[@class="bbp-topic-closed"]/following-sibling::*[1][self::a[@class="bbp-topic-permalink"]]' )->length );
		$this->assertSame( 1, $xpath->query( '//a[@class="bbp-topic-permalink"]/following-sibling::*[1][@class="after-title"]' )->length );
	}

	public function before_title() {
		echo '<span class="before-title">Before</span>';
	}

	public function after_title() {
		echo '<span class="after-title">After</span>';
	}

	/**
	 * @dataProvider engagement_types
	 */
	public function test_favorites_and_subscriptions_keep_row_actions_before_the_indicators( $type ) {
		$forum_id      = $this->factory->forum->create();
		$topic_id      = $this->create_topic( $forum_id );
		$user_id       = $this->factory->user->create( array( 'role' => bbp_get_participant_role() ) );
		$old_user      = get_current_user_id();
		$old_displayed = bbpress()->displayed_user;

		bbp_close_topic( $topic_id );
		bbp_stick_topic( $topic_id );

		if ( 'favorites' === $type ) {
			bbp_add_user_favorite( $user_id, $topic_id );
			$topic_ids = bbp_get_user_favorites_topic_ids( $user_id );
			$toggle    = 'favorite-toggle';
		} else {
			bbp_add_user_topic_subscription( $user_id, $topic_id );
			$topic_ids = bbp_get_user_subscribed_topic_ids( $user_id );
			$toggle    = 'subscription-toggle';
		}

		self::set_current_user( $user_id );
		bbpress()->displayed_user = get_userdata( $user_id );
		add_filter( 'bbp_is_' . $type, '__return_true' );

		try {
			$rows = $this->render_topic_rows( array( 'post__in' => $topic_ids ) );
		} finally {
			remove_filter( 'bbp_is_' . $type, '__return_true' );
			bbpress()->displayed_user = $old_displayed;
			self::set_current_user( $old_user );
		}

		$this->assertSame( array( $topic_id ), array_keys( $rows ) );

		$xpath = $this->get_xpath( $rows[ $topic_id ] );
		$this->assertSame( 1, $xpath->query( '//span[@class="bbp-row-actions"]//a[@class="' . $toggle . '"]' )->length );
		$this->assertSame( 1, $xpath->query( '//span[@class="bbp-row-actions"]/following-sibling::*[1][@class="bbp-topic-sticky"]' )->length );
		$this->assert_topic_indicators( $xpath, 'sticky', true );
	}

	public static function engagement_types() {
		return array(
			'favorites'     => array( 'favorites' ),
			'subscriptions' => array( 'subscriptions' ),
		);
	}
}
