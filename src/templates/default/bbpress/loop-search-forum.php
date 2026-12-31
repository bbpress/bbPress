<?php

/**
 * Search Loop - Single Forum
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

?>

<div class="bbp-forum-header">
	<div class="bbp-meta">
		<?php if ( bbp_has_forum_last_active_time() ) : ?>
			<span class="bbp-forum-post-date">
				<?php
				printf(
					/* translators: %s: Time since last forum update */
					esc_html__( 'Last updated %s', 'bbpress' ),
					esc_html( bbp_get_forum_last_active_time() )
				);
				?>
			</span>
		<?php endif; ?>
		<a href="<?php bbp_forum_permalink(); ?>" class="bbp-forum-permalink">#<?php bbp_forum_id(); ?></a>
	</div><!-- .bbp-meta -->

	<div class="bbp-forum-title">

		<?php
		/**
		 * Fires before the forum title in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_before_forum_title' ); ?>

		<h3><?php esc_html_e( 'Forum:', 'bbpress' ); ?>
		<a href="<?php bbp_forum_permalink(); ?>"><?php bbp_forum_title(); ?></a></h3>

		<?php
		/**
		 * Fires after the forum title in the bbPress theme.
		 *
		 * @since 2.0.0 bbPress (r3417)
		 */
		do_action( 'bbp_theme_after_forum_title' ); ?>

	</div><!-- .bbp-forum-title -->
</div><!-- .bbp-forum-header -->

<div id="post-<?php bbp_forum_id(); ?>" <?php bbp_forum_class(); ?>>
	<div class="bbp-forum-content">

		<?php
		/**
		 * Fires before the forum content in the bbPress theme.
		 *
		 * @since 2.3.0 bbPress (r4579)
		 */
		do_action( 'bbp_theme_before_forum_content' ); ?>

		<?php bbp_forum_content(); ?>

		<?php
		/**
		 * Fires after the forum content in the bbPress theme.
		 *
		 * @since 2.3.0 bbPress (r4579)
		 */
		do_action( 'bbp_theme_after_forum_content' ); ?>

	</div><!-- .bbp-forum-content -->
</div><!-- #post-<?php bbp_forum_id(); ?> -->
