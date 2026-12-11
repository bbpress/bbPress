<?php

/**
 * User Subscriptions
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Fires before the user subscriptions template section.
 *
 * @since 2.1.0 bbPress (r3807)
 */
do_action( 'bbp_template_before_user_subscriptions' ); ?>

<?php if ( bbp_is_subscriptions_active() ) : ?>

	<?php if ( bbp_current_user_can_manage_engagements( 'subscription' ) ) : ?>

		<div id="bbp-user-subscriptions" class="bbp-user-subscriptions">

			<?php if ( bbp_is_subscription_subtype_active( 'post', bbp_get_forum_post_type() ) ) : ?>

				<div class="bbp-user-section-header">
					<h2 class="entry-title"><?php esc_html_e( 'Subscribed Forums', 'bbpress' ); ?></h2>
					<?php bbp_get_template_part( 'form', 'user-profile-forum-search' ); ?>
				</div>
				<div class="bbp-user-section">

					<?php if ( bbp_get_user_forum_subscriptions() ) : ?>

						<?php bbp_get_template_part( 'loop', 'forums' ); ?>

					<?php else : ?>

						<?php bbp_get_template_part( 'feedback', 'no-forums' ); ?>

					<?php endif; ?>

				</div>

			<?php endif; ?>

			<?php if ( bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() ) ) : ?>

				<div class="bbp-user-section-header">
					<h2 class="entry-title"><?php esc_html_e( 'Subscribed Topics', 'bbpress' ); ?></h2>
					<?php bbp_get_template_part( 'form', 'user-profile-topic-search' ); ?>
				</div>
				<div class="bbp-user-section">

					<?php if ( bbp_get_user_topic_subscriptions() ) : ?>

						<?php bbp_get_template_part( 'pagination', 'topics' ); ?>

						<?php bbp_get_template_part( 'loop',       'topics' ); ?>

						<?php bbp_get_template_part( 'pagination', 'topics' ); ?>

					<?php else : ?>

						<?php bbp_get_template_part( 'feedback', 'no-topics' ); ?>

					<?php endif; ?>

				</div>

			<?php endif; ?>

			<?php
			/**
			 * Fires in the user subscriptions template section.
			 *
			 * @since 2.7.0 bbPress (r8330)
			 */
			do_action( 'bbp_template_user_subscriptions' ); ?>

			<?php bbp_get_template_part( 'form', 'user-subscriptions' ); ?>
		</div><!-- #bbp-user-subscriptions -->

	<?php endif; ?>

<?php endif; ?>

<?php
/**
 * Fires after the user subscriptions template section.
 *
 * @since 2.1.0 bbPress (r3807)
 */
do_action( 'bbp_template_after_user_subscriptions' );
