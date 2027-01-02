<?php

/**
 * Topics Loop - Single
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

?>

<ul id="bbp-topic-<?php bbp_topic_id(); ?>" <?php bbp_topic_class(); ?>>
	<li class="bbp-topic-title">

		<?php if ( bbp_current_user_can_manage_engagements() ) : ?>

			<?php if ( bbp_is_favorites() ) : ?>

				<span class="bbp-row-actions">

					<?php
					/**
					 * Fires before the topic favorites action in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_before_topic_favorites_action' ); ?>

					<?php bbp_topic_favorite_link(
						array(
							'before'    => '',
							'favorite'  => '+',
							'favorited' => '&times;'
						)
					); ?>

					<?php
					/**
					 * Fires after the topic favorites action in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_after_topic_favorites_action' ); ?>

				</span>

			<?php elseif ( bbp_is_subscriptions() ) : ?>

				<span class="bbp-row-actions">

					<?php
					/**
					 * Fires before the topic subscription action in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_before_topic_subscription_action' ); ?>

					<?php bbp_topic_subscription_link(
						array(
							'before'      => '',
							'subscribe'   => '+',
							'unsubscribe' => '&times;'
						)
					); ?>

					<?php
					/**
					 * Fires after the topic subscription action in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_after_topic_subscription_action' ); ?>

				</span>

			<?php endif; ?>

		<?php endif; ?>

		<?php
		/** This action is documented in src/templates/default/bbpress/loop-search-topic.php. */
		do_action( 'bbp_theme_before_topic_title' ); ?>

		<?php if ( bbp_is_topic_sticky() ) : ?>

			<span class="bbp-topic-sticky"><?php echo bbp_is_topic_super_sticky() ? esc_html_x( 'Super Sticky', 'Topic type', 'bbpress' ) : esc_html_x( 'Sticky', 'Topic type', 'bbpress' ); ?></span>

		<?php endif; ?>

		<?php if ( bbp_is_topic_closed() ) : ?>

			<span class="bbp-topic-closed"><?php echo esc_html_x( 'Closed', 'Topic status', 'bbpress' ); ?></span>

		<?php elseif ( bbp_is_topic_published() ) : ?>

			<span class="bbp-topic-open screen-reader-text"><?php echo esc_html_x( 'Open', 'Topic status', 'bbpress' ); ?></span>

		<?php endif; ?>

		<a class="bbp-topic-permalink" href="<?php bbp_topic_permalink(); ?>"><?php bbp_topic_title(); ?></a>

		<?php
		/** This action is documented in src/templates/default/bbpress/loop-search-topic.php. */
		do_action( 'bbp_theme_after_topic_title' ); ?>

		<?php bbp_topic_pagination(); ?>

		<?php
		/**
		 * Fires before the topic meta in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_before_topic_meta' ); ?>

		<p class="bbp-topic-meta">

			<?php
			/**
			 * Fires before the topic started by in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_before_topic_started_by' ); ?>

			<span class="bbp-topic-started-by">
				<?php
				printf(
					/* translators: %1$s: Topic author link */
					esc_html__( 'Started by: %1$s', 'bbpress' ),
					bbp_get_topic_author_link( array( 'size' => '14' ) )
				);
				?>
			</span>

			<?php
			/**
			 * Fires after the topic started by in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_after_topic_started_by' ); ?>

			<?php if ( ! bbp_is_single_forum() || ( bbp_get_topic_forum_id() !== bbp_get_forum_id() ) ) : ?>

				<?php
				/**
				 * Fires before the topic started in in the bbPress theme.
				 *
				 * @since 2.0.0 bbPress (r3417)
				 */
				do_action( 'bbp_theme_before_topic_started_in' ); ?>

				<span class="bbp-topic-started-in">
					<?php
					printf(
						/* translators: %1$s: Forum link with title */
						esc_html__( 'in: %1$s', 'bbpress' ),
						'<a href="' . bbp_get_forum_permalink( bbp_get_topic_forum_id() ) . '">' . bbp_get_forum_title( bbp_get_topic_forum_id() ) . '</a>'
					);
					?>
				</span>
				<?php
				/**
				 * Fires after the topic started in in the bbPress theme.
				 *
				 * @since 2.0.0 bbPress (r3417)
				 */
				do_action( 'bbp_theme_after_topic_started_in' ); ?>

			<?php endif; ?>

		</p>

		<?php
		/**
		 * Fires after the topic meta in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_after_topic_meta' ); ?>

		<?php bbp_topic_row_actions(); ?>

	</li>

	<li class="bbp-topic-voice-count"><?php bbp_topic_voice_count(); ?></li>

	<li class="bbp-topic-reply-count"><?php bbp_show_lead_topic() ? bbp_topic_reply_count() : bbp_topic_post_count(); ?></li>

	<li class="bbp-topic-freshness">

		<?php
		/**
		 * Fires before the topic freshness link in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_before_topic_freshness_link' ); ?>

		<?php bbp_topic_freshness_link(); ?>

		<?php
		/**
		 * Fires after the topic freshness link in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_after_topic_freshness_link' ); ?>

		<p class="bbp-topic-meta">

			<?php
			/**
			 * Fires before the topic freshness author in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_before_topic_freshness_author' ); ?>

			<span class="bbp-topic-freshness-author"><?php bbp_author_link(
				array(
					'post_id' => bbp_get_topic_last_active_id(),
					'size'    => 14
				)
			); ?></span>

			<?php
			/**
			 * Fires after the topic freshness author in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_after_topic_freshness_author' ); ?>

		</p>
	</li>
</ul><!-- #bbp-topic-<?php bbp_topic_id(); ?> -->
