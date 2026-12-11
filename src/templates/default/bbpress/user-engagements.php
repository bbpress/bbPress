<?php

/**
 * User Engagements
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Fires before the user engagements template section.
 *
 * @since 2.6.0 bbPress (r6320)
 */
do_action( 'bbp_template_before_user_engagements' ); ?>

<div id="bbp-user-engagements" class="bbp-user-engagements">

	<div class="bbp-user-section-header">
		<h2 class="entry-title"><?php esc_html_e( 'Topics Engaged In', 'bbpress' ); ?></h2>
		<?php bbp_get_template_part( 'form', 'user-profile-topic-search' ); ?>
	</div>
	<div class="bbp-user-section">

		<?php if ( bbp_get_user_engagements() ) : ?>

			<?php bbp_get_template_part( 'pagination', 'topics' ); ?>

			<?php bbp_get_template_part( 'loop',       'topics' ); ?>

			<?php bbp_get_template_part( 'pagination', 'topics' ); ?>

		<?php else : ?>

			<?php bbp_get_template_part( 'feedback', 'no-topics' ); ?>

		<?php endif; ?>

	</div>
</div><!-- #bbp-user-engagements -->

<?php
/**
 * Fires after the user engagements template section.
 *
 * @since 2.6.0 bbPress (r6320)
 */
do_action( 'bbp_template_after_user_engagements' );
