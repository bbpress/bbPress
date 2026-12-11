<?php

/**
 * No Term Subscriptions Feedback Part
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

?>

<div class="bbp-template-notice">
	<ul>
		<li>
			<?php
			printf(
				/* translators: %s: Lowercase plural taxonomy name, such as "topic tags". */
				esc_html__( 'Oh, bother! No %s were found here.', 'bbpress' ),
				esc_html( bbp_get_term_subscription_taxonomy_sentence_label() )
			);
			?>
		</li>
	</ul>
</div>
