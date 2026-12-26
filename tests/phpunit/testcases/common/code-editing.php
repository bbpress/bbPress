<?php

/**
 * @group common
 * @group formatting
 */
class BBP_Tests_Common_Code_Editing extends BBP_UnitTestCase {

	private $content = '';
	private $filter_content = '';

	public function fixture_content() {
		return $this->content;
	}

	public function capture_content( $html, $args, $content ) {
		$this->filter_content = $content;
		return $html;
	}

	public function disable_tinymce( $settings ) {
		$settings['tinymce'] = false;
		return $settings;
	}

	private function use_user( $unfiltered ) {
		$id = $this->factory->user->create( array( 'role' => $unfiltered ? 'administrator' : 'subscriber' ) );
		if ( $unfiltered && is_multisite() ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		$this->assertSame( $unfiltered, current_user_can( 'unfiltered_html' ) );
		return $id;
	}

	private function release_user( $id ) {
		if ( is_multisite() && is_super_admin( $id ) ) {
			revoke_super_admin( $id );
		}
		wp_set_current_user( 0 );
	}

	private function save_content( $type, $content, $unfiltered, $action = 'edit' ) {
		$filter = 'bbp_' . $action . '_' . $type . '_pre_content';
		if ( $unfiltered ) {
			remove_filter( $filter, 'bbp_encode_bad', 10 );
			remove_filter( $filter, 'bbp_filter_kses', 30 );
		}
		try {
			return wp_unslash( apply_filters( $filter, wp_slash( $content ) ) );
		} finally {
			if ( $unfiltered ) {
				add_filter( $filter, 'bbp_encode_bad', 10 );
				add_filter( $filter, 'bbp_filter_kses', 30 );
			}
		}
	}

	/** @covers ::bbp_decode_callback */
	public function test_code_roundtrips_match_real_user_capabilities() {
		$samples = array(
			'Before <code>&lt;em&gt;text&lt;/em&gt;</code> after',
			'<code>&lt;a href="https://example.test/"&gt;link&lt;/a&gt;</code>',
		);
		foreach ( array( false, true ) as $unfiltered ) {
			$id = $this->use_user( $unfiltered );
			try {
				foreach ( array( 'forum', 'topic', 'reply' ) as $type ) {
					foreach ( $samples as $source ) {
						$content = $source;
						for ( $edit = 0; $edit < 3; $edit++ ) {
							$form = html_entity_decode( apply_filters( 'bbp_get_form_' . $type . '_content', $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
							$content = $this->save_content( $type, $form, $unfiltered );
							// KSES versions serialize quotes in text differently.
							$this->assertSame( $source, str_replace( '&quot;', '"', $content ) );
						}
					}
				}
			} finally {
				$this->release_user( $id );
			}
		}
	}

	/** @covers ::bbp_decode_callback */
	public function test_privileged_edits_keep_ambiguous_code_encoded() {
		$id = $this->use_user( true );
		$sample = '&lt;label for="name"&gt;Name&lt;/label&gt;';
		$samples = array(
			"Before <code>line\n{$sample}</code> after",
			"Before <pre><code>line\r\n{$sample}</code></pre> after",
			'Before ` text <code>' . $sample . '</code>',
			'<code>' . $sample . '</code> text `',
			'<code>a`b</code> <code>' . $sample . '</code>',
		);
		try {
			foreach ( array( 'forum', 'topic', 'reply' ) as $type ) {
				foreach ( $samples as $source ) {
					$content = $this->save_content( $type, $source, false, 'new' );
					for ( $edit = 0; $edit < 3; $edit++ ) {
						$form = html_entity_decode( apply_filters( 'bbp_get_form_' . $type . '_content', $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						$this->assertSame( $content, $form );
						$content = $this->save_content( $type, $form, true );
						$this->assertStringNotContainsString( '<label', $content );
						$this->assertStringContainsString( '&lt;label', $content );
					}
				}
			}
		} finally {
			$this->release_user( $id );
		}
	}

	public function data_markup_delimiters() {
		return array(
			array( '<pre><img alt="Backtick: `"> Type ` here.</pre>' ),
			array( '<a title="x > `">Type ` here.</a>' ),
			array( '<a x=y"> <img alt="`"> Type ` here.' ),
			array( "<img alt='Backtick: `'> Type ` here." ),
			array( "<img alt=\"Line one\n`\"> Type ` here." ),
			array( '<!-- ` --> B `' ),
			array( '<!-- ` --!> B `' ),
			array( '<!-- ` unfinished `' ),
			array( '<script>x = `a`;</script>' ),
			array( '<textarea title="`">`text`</textarea>' ),
		);
	}

	/**
	 * @dataProvider data_markup_delimiters
	 * @covers ::bbp_code_trick
	 */
	public function test_delimiters_in_markup_do_not_open_code( $source ) {
		$this->assertSame( $source, bbp_code_trick( $source ) );
		$id = $this->use_user( true );
		try {
			foreach ( array( 'forum', 'topic', 'reply' ) as $type ) {
				foreach ( array( 'new', 'edit' ) as $action ) {
					$this->assertSame( $source, $this->save_content( $type, $source, true, $action ) );
				}
			}
		} finally {
			$this->release_user( $id );
		}
	}

	/** @covers ::bbp_code_trick */
	public function test_inline_html_samples_and_unrestricted_markup_remain_supported() {
		$this->assertSame( '<code>example &lt;a href=&quot;...&quot;&gt;text&lt;/a&gt;</code>', bbp_code_trick( '`example <a href="...">text</a>`' ) );
		$this->assertSame( '<code>&lt;a href=&quot;</code> then <code>&quot;&gt;</code>', bbp_code_trick( '`<a href="` then `">`' ) );
		$this->assertSame( '<a href="x"><code>foo</code></a>', bbp_code_trick( '<a href="x">`foo`</a>' ) );
		$id = $this->use_user( true );
		try {
			$source = '<strong>Text</strong><label for="name">Name</label>';
			$this->assertSame( $source, $this->save_content( 'topic', $source, true ) );
		} finally {
			$this->release_user( $id );
		}
	}

	/** @covers ::bbp_code_trick */
	public function test_kses_filtered_attribute_tails_stay_inert() {
		$id = $this->use_user( true );
		$source = wp_kses_post( '` <img alt="`<example>">' );
		try {
			foreach ( array( 'forum', 'topic', 'reply' ) as $type ) {
				foreach ( array( 'new', 'edit' ) as $action ) {
					$this->assertStringNotContainsString( '<example', $this->save_content( $type, $source, true, $action ) );
				}
			}
		} finally {
			$this->release_user( $id );
		}
	}

	public function data_editor_modes() {
		return array(
			array( 'topic', 'fallback', false ), array( 'topic', 'quicktags', true ),
			array( 'topic', 'visual', true ), array( 'topic', 'visual', false ),
			array( 'topic', 'downgraded', true ), array( 'forum', 'visual', false ),
			array( 'reply', 'visual', false ),
			array( 'topic', 'quicktags', true, 23, true ),
			array( 'topic', 'visual', true, 23, true ),
			array( 'topic', 'quicktags', false, false, true ),
			array( 'topic', 'visual', true, false, false ),
		);
	}

	/**
	 * @dataProvider data_editor_modes
	 * @covers ::bbp_get_the_content
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_editor_serialization_and_public_filter_argument( $context, $mode, $rich, $escape_priority = 10, $preexisting_formatter = false ) {
		$id = $this->use_user( true );
		$getter = 'bbp_get_form_' . $context . '_content';
		$rich_filter = $rich ? '__return_true' : '__return_false';
		$editor_filter = 'fallback' === $mode ? '__return_false' : '__return_true';
		$this->content = '<code>&lt;/textarea&gt;&lt;label for="name"&gt;Name&lt;/label&gt;</code>';
		add_filter( 'bbp_use_wp_editor', $editor_filter );
		add_filter( 'user_can_richedit', $rich_filter );
		add_filter( $getter, array( $this, 'fixture_content' ), 1 );
		add_filter( 'bbp_get_the_content', array( $this, 'capture_content' ), 10, 3 );
		if ( 'downgraded' === $mode ) {
			add_filter( 'wp_editor_settings', array( $this, 'disable_tinymce' ) );
		}
		remove_filter( $getter, 'esc_textarea', 10 );
		if ( false !== $escape_priority ) {
			add_filter( $getter, 'esc_textarea', $escape_priority );
		}
		if ( $preexisting_formatter ) {
			add_filter( 'the_editor_content', 'format_for_editor', 10, 2 );
		}
		try {
			$html = bbp_get_the_content( array( 'context' => $context, 'tinymce' => in_array( $mode, array( 'visual', 'downgraded' ), true ) ) );
			$this->assertSame( 1, substr_count( $html, '</textarea>' ) );
			$this->assertSame( 1, preg_match( '/<textarea\b[^>]*>(.*?)<\/textarea>/s', $html, $matches ) );
			$this->assertSame( $this->content, html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$expected = false === $escape_priority ? $this->content : esc_textarea( $this->content );
			$this->assertSame( $expected, $this->filter_content );
			$this->assertStringNotContainsString( '<label', $html );
			foreach ( array( 'forum', 'topic', 'reply' ) as $type ) {
				$priority = $type === $context ? $escape_priority : 10;
				$this->assertSame( $priority, has_filter( 'bbp_get_form_' . $type . '_content', 'esc_textarea' ) );
			}
			$this->assertSame( $preexisting_formatter ? 10 : false, has_filter( 'the_editor_content', 'format_for_editor' ) );
			if ( 'topic' === $context && 'quicktags' === $mode && 10 === $escape_priority ) {
				add_filter( 'bbp_get_form_forum_content', array( $this, 'fixture_content' ), 1 );
				$next = bbp_get_the_content( array( 'context' => 'forum', 'tinymce' => false ) );
				$this->assertSame( 1, preg_match( '/<textarea\b[^>]*>(.*?)<\/textarea>/s', $next, $next_matches ) );
				$this->assertSame( $this->content, html_entity_decode( $next_matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				remove_filter( 'bbp_get_form_forum_content', array( $this, 'fixture_content' ), 1 );
			}
		} finally {
			remove_filter( 'the_editor_content', 'format_for_editor', 10 );
			if ( false !== $escape_priority ) {
				remove_filter( $getter, 'esc_textarea', $escape_priority );
			}
			add_filter( $getter, 'esc_textarea', 10 );
			remove_filter( 'wp_editor_settings', array( $this, 'disable_tinymce' ) );
			remove_filter( 'bbp_get_the_content', array( $this, 'capture_content' ) );
			remove_filter( $getter, array( $this, 'fixture_content' ), 1 );
			remove_filter( 'user_can_richedit', $rich_filter );
			remove_filter( 'bbp_use_wp_editor', $editor_filter );
			$this->release_user( $id );
		}
	}
}
