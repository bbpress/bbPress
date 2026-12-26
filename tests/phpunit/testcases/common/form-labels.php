<?php

/**
 * Tests that form labels point at the controls they name.
 *
 * @group common
 * @group template
 * @group forms
 */
class BBP_Tests_Common_Form_Labels extends BBP_UnitTestCase {

	private $old_user_id;
	private $old_post;
	private $old_query;

	public function setUp(): void {
		parent::setUp();

		$this->old_user_id = get_current_user_id();
		$this->old_post    = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$this->old_query   = $GLOBALS['wp_query'];

		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->set_current_user( $user_id );
		bbp_set_user_role( $user_id, bbp_get_keymaster_role() );
	}

	public function tearDown(): void {
		$GLOBALS['wp_query'] = $this->old_query;
		$GLOBALS['post']     = $this->old_post;
		$this->set_current_user( $this->old_user_id );

		parent::tearDown();
	}

	/**
	 * @dataProvider data_front_end_forms
	 *
	 * @ticket BBP2632
	 *
	 * @param string $template Template part name.
	 * @param string $type     Post type being edited.
	 * @param array  $names    Names of the select elements the form must output.
	 */
	public function test_front_end_form_labels_match_selects( $template, $type, $names ) {
		$post_id = $this->create_post( $type );

		$GLOBALS['post'] = get_post( $post_id );
		add_filter( "bbp_is_{$type}_edit", '__return_true' );

		ob_start();
		include BBP_PLUGIN_DIR . "templates/default/bbpress/form-{$template}.php";
		$html = ob_get_clean();

		remove_filter( "bbp_is_{$type}_edit", '__return_true' );

		$this->assert_labels_match_selects( $html, $names );
	}

	public function data_front_end_forms() {
		return array(
			'forum' => array( 'forum', 'forum', array( 'bbp_forum_type', 'bbp_forum_status', 'bbp_forum_visibility' ) ),
			'topic' => array( 'topic', 'topic', array( 'bbp_stick_topic', 'bbp_topic_status' ) ),
			'reply' => array( 'reply', 'reply', array( 'bbp_reply_status' ) ),
		);
	}

	/**
	 * @dataProvider data_metaboxes
	 *
	 * @ticket BBP2632
	 *
	 * @param string $type  Post type being edited.
	 * @param array  $names Names of the controls the metabox must output.
	 */
	public function test_metabox_labels_match_controls( $type, $names ) {
		require_once BBP_PLUGIN_DIR . 'includes/admin/metaboxes.php';

		$post_id         = $this->create_post( $type );
		$GLOBALS['post'] = get_post( $post_id );

		ob_start();
		call_user_func( "bbp_{$type}_metabox", $GLOBALS['post'] );
		$html = ob_get_clean();

		$this->assert_labels_match_selects( $html, $names );
	}

	public function data_metaboxes() {
		return array(
			'forum' => array( 'forum', array( 'bbp_forum_type', 'bbp_forum_status', 'bbp_forum_visibility', 'parent_id' ) ),
			'topic' => array( 'topic', array( 'bbp_stick_topic', 'post_status', 'parent_id' ) ),
			'reply' => array( 'reply', array( 'post_status', 'parent_id' ) ),
		);
	}

	private function create_post( $type ) {
		$forum_id = $this->factory->forum->create();
		if ( 'forum' === $type ) {
			return $forum_id;
		}

		$topic_id = $this->factory->topic->create(
			array(
				'post_parent' => $forum_id,
				'topic_meta'  => array( 'forum_id' => $forum_id ),
			)
		);
		if ( 'topic' === $type ) {
			return $topic_id;
		}

		return $this->factory->reply->create(
			array(
				'post_parent' => $topic_id,
				'reply_meta'  => array(
					'forum_id' => $forum_id,
					'topic_id' => $topic_id,
				),
			)
		);
	}

	private function assert_labels_match_selects( $html, $names ) {
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $document );

		foreach ( $names as $name ) {
			$control = $xpath->query( "//*[@name='{$name}']" )->item( 0 );
			$this->assertNotNull( $control, "The form should output {$name}." );

			$id = $control->getAttribute( 'id' );
			$this->assertSame( 1, $xpath->query( "//label[@for='{$id}']" )->length, "{$name} should have one label pointing at #{$id}." );
		}
	}
}
