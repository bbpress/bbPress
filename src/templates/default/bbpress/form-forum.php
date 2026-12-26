<?php

/**
 * New/Edit Forum
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( bbp_is_forum_edit() ) : ?>

<div id="bbpress-forums" class="bbpress-wrapper">

	<?php bbp_breadcrumb(); ?>

	<?php bbp_single_forum_description( array( 'forum_id' => bbp_get_forum_id() ) ); ?>

<?php endif; ?>

<?php if ( bbp_current_user_can_access_create_forum_form() ) : ?>

	<div id="new-forum-<?php bbp_forum_id(); ?>" class="bbp-forum-form">

		<form id="new-post" name="new-post" method="post"<?php bbp_form_enctype( 'forum' ); ?>>

			<?php
			/**
			 * Fires before the forum form in the bbPress theme.
			 *
			 * @since 2.1.0 bbPress (r3552)
			 */
			do_action( 'bbp_theme_before_forum_form' ); ?>

			<fieldset class="bbp-form">
				<legend>

					<?php
						if ( bbp_is_forum_edit() ) :
							/* translators: %s: Forum title */
							printf( esc_html__( 'Editing &ldquo;%s&rdquo;', 'bbpress' ), bbp_get_forum_title() );
						else :
							( bbp_is_single_forum() && bbp_get_forum_title() )
								/* translators: %s: Forum title */
								? printf( esc_html__( 'Add Forum in &ldquo;%s&rdquo;', 'bbpress' ), bbp_get_forum_title() )
								: esc_html_e( 'Add Forum', 'bbpress' );
						endif;
					?>

				</legend>

				<?php
				/**
				 * Fires before the forum form notices in the bbPress theme.
				 *
				 * @since 2.1.0 bbPress (r3552)
				 */
				do_action( 'bbp_theme_before_forum_form_notices' ); ?>

				<?php if ( ! bbp_is_forum_edit() && bbp_is_forum_closed() ) : ?>

					<div class="bbp-template-notice">
						<ul>
							<li><?php esc_html_e( 'This forum is closed to new content, however your posting capabilities still allow you to post.', 'bbpress' ); ?></li>
						</ul>
					</div>

				<?php endif; ?>

				<?php if ( current_user_can( 'unfiltered_html' ) ) : ?>

					<div class="bbp-template-notice">
						<ul>
							<li><?php esc_html_e( 'Your account has the ability to post unrestricted HTML content.', 'bbpress' ); ?></li>
						</ul>
					</div>

				<?php endif; ?>

				<?php
				/**
				 * Fires where bbPress notices are displayed in a template.
				 *
				 * @since 2.0.0 bbPress (r2688)
				 *
				 * @param string $type The content type.
				 */
				do_action( 'bbp_template_notices', 'forum' ); ?>

				<div>

					<?php
					/**
					 * Fires before the forum form title in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_before_forum_form_title' ); ?>

					<p>
						<label for="bbp_forum_title">
							<?php
							printf(
								/* translators: %s: Maximum length of forum title */
								esc_html__( 'Forum Name (Maximum Length: %d):', 'bbpress' ),
								bbp_get_title_max_length()
							);
							?>
						</label><br />
						<input type="text" id="bbp_forum_title" value="<?php bbp_form_forum_title(); ?>" size="40" name="bbp_forum_title" maxlength="<?php bbp_title_max_length(); ?>" />
					</p>

					<?php
					/**
					 * Fires after the forum form title in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_after_forum_form_title' ); ?>

					<?php
					/**
					 * Fires before the forum form content in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_before_forum_form_content' ); ?>

					<?php bbp_the_content( array( 'context' => 'forum' ) ); ?>

					<?php
					/**
					 * Fires after the forum form content in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_after_forum_form_content' ); ?>

					<?php bbp_get_template_part( 'form', 'allowed-tags' ); ?>

					<?php if ( bbp_allow_forum_mods() && current_user_can( 'assign_moderators' ) ) : ?>

						<?php
						/**
						 * Fires before the forum form mods in the bbPress theme.
						 *
						 * @since 2.6.0 bbPress (r5836)
						 */
						do_action( 'bbp_theme_before_forum_form_mods' ); ?>

						<p>
							<label for="bbp_moderators"><?php esc_html_e( 'Forum Moderators:', 'bbpress' ); ?></label><br />
							<input type="text" value="<?php bbp_form_forum_moderators(); ?>" size="40" name="bbp_moderators" id="bbp_moderators" />
						</p>

						<?php
						/**
						 * Fires after the forum form mods in the bbPress theme.
						 *
						 * @since 2.6.0 bbPress (r5836)
						 */
						do_action( 'bbp_theme_after_forum_form_mods' ); ?>

					<?php endif; ?>

					<?php
					/**
					 * Fires before the forum form type in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3564)
					 */
					do_action( 'bbp_theme_before_forum_form_type' ); ?>

					<p>
						<label for="bbp_forum_type_select"><?php esc_html_e( 'Forum Type:', 'bbpress' ); ?></label><br />
						<?php bbp_form_forum_type_dropdown(); ?>
					</p>

					<?php
					/**
					 * Fires after the forum form type in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3564)
					 */
					do_action( 'bbp_theme_after_forum_form_type' ); ?>

					<?php
					/**
					 * Fires before the forum form status in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3564)
					 */
					do_action( 'bbp_theme_before_forum_form_status' ); ?>

					<p>
						<label for="bbp_forum_status_select"><?php esc_html_e( 'Status:', 'bbpress' ); ?></label><br />
						<?php bbp_form_forum_status_dropdown(); ?>
					</p>

					<?php
					/**
					 * Fires after the forum form status in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3564)
					 */
					do_action( 'bbp_theme_after_forum_form_status' ); ?>

					<?php
					/**
					 * Fires before the forum visibility status in the bbPress theme.
					 *
					 * @since 2.6.0 bbPress (r5319)
					 */
					do_action( 'bbp_theme_before_forum_visibility_status' ); ?>

					<p>
						<label for="bbp_forum_visibility_select"><?php esc_html_e( 'Visibility:', 'bbpress' ); ?></label><br />
						<?php bbp_form_forum_visibility_dropdown(); ?>
					</p>

					<?php
					/**
					 * Fires after the forum visibility status in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3564)
					 */
					do_action( 'bbp_theme_after_forum_visibility_status' ); ?>

					<?php
					/**
					 * Fires before the forum form parent in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_before_forum_form_parent' ); ?>

					<p>
						<label for="bbp_forum_parent_id"><?php esc_html_e( 'Parent Forum:', 'bbpress' ); ?></label><br />

						<?php
						bbp_dropdown(
							array(
								'select_id' => 'bbp_forum_parent_id',
								'show_none' => esc_html__( '&mdash; No parent &mdash;', 'bbpress' ),
								'selected'  => bbp_get_form_forum_parent(),
								'exclude'   => bbp_get_forum_id()
							)
						);
						?>
					</p>

					<?php
					/**
					 * Fires after the forum form parent in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_after_forum_form_parent' ); ?>

					<?php
					/**
					 * Fires before the forum form submit wrapper in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_before_forum_form_submit_wrapper' ); ?>

					<div class="bbp-submit-wrapper">

						<?php
						/**
						 * Fires before the forum form submit button in the bbPress theme.
						 *
						 * @since 2.1.0 bbPress (r3552)
						 */
						do_action( 'bbp_theme_before_forum_form_submit_button' ); ?>

						<button type="submit" id="bbp_forum_submit" name="bbp_forum_submit" class="button submit"><?php esc_html_e( 'Submit', 'bbpress' ); ?></button>

						<?php
						/**
						 * Fires after the forum form submit button in the bbPress theme.
						 *
						 * @since 2.1.0 bbPress (r3552)
						 */
						do_action( 'bbp_theme_after_forum_form_submit_button' ); ?>

					</div>

					<?php
					/**
					 * Fires after the forum form submit wrapper in the bbPress theme.
					 *
					 * @since 2.1.0 bbPress (r3552)
					 */
					do_action( 'bbp_theme_after_forum_form_submit_wrapper' ); ?>

				</div>

				<?php bbp_forum_form_fields(); ?>

			</fieldset>

			<?php
			/**
			 * Fires after the forum form in the bbPress theme.
			 *
			 * @since 2.1.0 bbPress (r3552)
			 */
			do_action( 'bbp_theme_after_forum_form' ); ?>

		</form>
	</div>

<?php elseif ( bbp_is_forum_closed() ) : ?>

	<div id="no-forum-<?php bbp_forum_id(); ?>" class="bbp-no-forum">
		<div class="bbp-template-notice">
			<ul>
				<li>
					<?php
					printf(
						/* translators: %s: Forum title */
						esc_html__( 'The forum &#8216;%s&#8217; is closed to new content.', 'bbpress' ),
						bbp_get_forum_title()
					);
					?>
				</li>
			</ul>
		</div>
	</div>

<?php else : ?>

	<div id="no-forum-<?php bbp_forum_id(); ?>" class="bbp-no-forum">
		<div class="bbp-template-notice">
			<ul>
				<li><?php ( is_user_logged_in() || bbp_is_forums_status( 'frozen' ) )
					? esc_html_e( 'You cannot create new forums.',               'bbpress' )
					: esc_html_e( 'You must be logged in to create new forums.', 'bbpress' );
				?></li>
			</ul>
		</div>
	</div>

<?php endif; ?>

<?php if ( bbp_is_forum_edit() ) : ?>

</div>

<?php endif;
