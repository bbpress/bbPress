<?php

/**
 * @group common
 * @group formatting
 * @group bbp_make_plain_text
 */
class BBP_Tests_Common_Formatting_Plain_Text extends BBP_UnitTestCase {

	/**
	 * @covers ::bbp_make_plain_text
	 */
	public function test_strips_tags_before_decoding_entities() {
		$this->assertSame(
			'Bold <em>literal</em>',
			bbp_make_plain_text( '<strong>Bold</strong> &lt;em&gt;literal&lt;/em&gt;' )
		);
	}

	/**
	 * @covers ::bbp_make_plain_text
	 */
	public function test_decodes_quotes_and_trims_outer_spacing() {
		$this->assertSame(
			'Alice  & Bob "quoted" \'yes\'',
			bbp_make_plain_text( '  Alice  &amp; Bob &quot;quoted&quot; &#039;yes&#039;  ' )
		);
	}

	/**
	 * @covers ::bbp_make_plain_text
	 */
	public function test_plain_text_leaves_other_entities_alone() {
		$this->assertSame( 'Title&NewLine;Text', bbp_make_plain_text( 'Title&NewLine;Text' ) );
		$this->assertSame( '<div> &#091;', bbp_make_plain_text( '<code>&lt;div&gt; &#091;</code>' ) );
	}

	/**
	 * @covers ::bbp_decode_html_entities
	 */
	public function test_decodes_html_entities_once_without_stripping_tags() {
		$value = '<code>&lt;div&gt; &#091; &lbrack; &amp;lt;</code>';

		$this->assertSame( '<code><div> [ [ &lt;</code>', bbp_decode_html_entities( $value ) );
	}
}
