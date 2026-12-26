<?php

/**
 * New/Edit Reply
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( bbp_is_reply_edit() ) : ?>

<div id="bbpress-forums" class="bbpress-wrapper">

	<?php bbp_breadcrumb(); ?>

<?php endif; ?>

<?php if ( bbp_current_user_can_access_create_reply_form() ) : ?>

	<div id="new-reply-<?php bbp_topic_id(); ?>" class="bbp-reply-form">

		<form id="new-post" name="new-post" method="post"<?php bbp_form_enctype( 'reply' ); ?>>

			<?php
			/**
			 * Fires before the reply form in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_before_reply_form' ); ?>

			<fieldset class="bbp-form">
			<legend>
				<?php
				if ( bbp_get_form_reply_to() ) {

					printf(
						/* translators: %s: Reply reference (includes reply number and topic title) */
						esc_html__( 'Reply To: %s', 'bbpress' ),
						sprintf(
							/* translators: 1: Reply number, 2: Topic title */
							esc_html__( 'Reply #%1$s in %2$s', 'bbpress' ),
							bbp_get_form_reply_to(),
							bbp_get_topic_title()
						)
					);
				} else {

					printf(
						/* translators: %s: Topic title */
						esc_html__( 'Reply To: %s', 'bbpress' ),
						bbp_get_topic_title()
					);
				}
				?>
			</legend>

				<?php
				/**
				 * Fires before the reply form notices in the bbPress theme.
				 *
				 * @since 2.0.0 bbPress (r3417)
				 */
				do_action( 'bbp_theme_before_reply_form_notices' ); ?>

				<?php if ( ! bbp_is_topic_open() && ! bbp_is_reply_edit() ) : ?>

					<div class="bbp-template-notice">
						<ul>
							<li><?php esc_html_e( 'This topic is marked as closed to new replies, however your posting capabilities still allow you to reply.', 'bbpress' ); ?></li>
						</ul>
					</div>

				<?php endif; ?>

				<?php if ( ! bbp_is_reply_edit() && bbp_is_forum_closed() ) : ?>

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
				/** This action is documented in src/templates/default/bbpress/form-forum.php. */
				do_action( 'bbp_template_notices', 'reply' ); ?>

				<div>

					<?php bbp_get_template_part( 'form', 'anonymous' ); ?>

					<?php
					/**
					 * Fires before the reply form content in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_before_reply_form_content' ); ?>

					<?php bbp_the_content( array( 'context' => 'reply' ) ); ?>

					<?php
					/**
					 * Fires after the reply form content in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_after_reply_form_content' ); ?>

					<?php bbp_get_template_part( 'form', 'allowed-tags' ); ?>

					<?php if ( bbp_allow_topic_tags() && current_user_can( 'assign_topic_tags', bbp_get_topic_id(), 'topic' ) ) : ?>

						<?php
						/**
						 * Fires before the reply form tags in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_before_reply_form_tags' ); ?>

						<p>
							<label for="bbp_topic_tags"><?php esc_html_e( 'Tags:', 'bbpress' ); ?></label><br />
							<input type="text" value="<?php bbp_form_topic_tags(); ?>" size="40" name="bbp_topic_tags" id="bbp_topic_tags" <?php disabled( bbp_is_topic_spam() ); ?> />
						</p>

						<?php
						/**
						 * Fires after the reply form tags in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_after_reply_form_tags' ); ?>

					<?php endif; ?>

					<?php if ( bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() ) && ! bbp_is_anonymous() && ( ! bbp_is_reply_edit() || ( bbp_is_reply_edit() && ! bbp_is_reply_anonymous() ) ) ) : ?>

						<?php
						/**
						 * Fires before the reply form subscription in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_before_reply_form_subscription' ); ?>

						<p>

							<input name="bbp_topic_subscription" id="bbp_topic_subscription" type="checkbox" value="bbp_subscribe"<?php bbp_form_topic_subscribed(); ?> />

							<?php if ( bbp_is_reply_edit() && ( bbp_get_reply_author_id() !== bbp_get_current_user_id() ) ) : ?>

								<label for="bbp_topic_subscription"><?php esc_html_e( 'Notify the author of follow-up replies via email', 'bbpress' ); ?></label>

							<?php else : ?>

								<label for="bbp_topic_subscription"><?php esc_html_e( 'Notify me of follow-up replies via email', 'bbpress' ); ?></label>

							<?php endif; ?>

						</p>

						<?php
						/**
						 * Fires after the reply form subscription in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_after_reply_form_subscription' ); ?>

					<?php endif; ?>

					<?php if ( bbp_is_reply_edit() ) : ?>

						<?php if ( current_user_can( 'moderate', bbp_get_reply_id() ) ) : ?>

							<?php
							/**
							 * Fires before the reply form reply to in the bbPress theme.
							 *
							 * @since 2.6.0 bbPress (r5396)
							 */
							do_action( 'bbp_theme_before_reply_form_reply_to' ); ?>

							<p class="form-reply-to">
								<label for="bbp_reply_to"><?php esc_html_e( 'Reply To:', 'bbpress' ); ?></label><br />
								<?php bbp_reply_to_dropdown(); ?>
							</p>

							<?php
							/**
							 * Fires after the reply form reply to in the bbPress theme.
							 *
							 * @since 2.6.0 bbPress (r5396)
							 */
							do_action( 'bbp_theme_after_reply_form_reply_to' ); ?>

							<?php
							/**
							 * Fires before the reply form status in the bbPress theme.
							 *
							 * @since 2.6.0 bbPress (r5495)
							 */
							do_action( 'bbp_theme_before_reply_form_status' ); ?>

							<p>
								<label for="bbp_reply_status_select"><?php esc_html_e( 'Reply Status:', 'bbpress' ); ?></label><br />
								<?php bbp_form_reply_status_dropdown(); ?>
							</p>

							<?php
							/**
							 * Fires after the reply form status in the bbPress theme.
							 *
							 * @since 2.6.0 bbPress (r5495)
							 */
							do_action( 'bbp_theme_after_reply_form_status' ); ?>

						<?php endif; ?>

						<?php if ( bbp_allow_revisions() ) : ?>

							<?php
							/**
							 * Fires before the reply form revisions in the bbPress theme.
							 *
							 * @since 2.0.0 bbPress (r3417)
							 */
							do_action( 'bbp_theme_before_reply_form_revisions' ); ?>

							<fieldset class="bbp-form">
								<legend>
									<input name="bbp_log_reply_edit" id="bbp_log_reply_edit" type="checkbox" value="1" <?php bbp_form_reply_log_edit(); ?> />
									<label for="bbp_log_reply_edit"><?php esc_html_e( 'Keep a log of this edit:', 'bbpress' ); ?></label><br />
								</legend>

								<div>
									<label for="bbp_reply_edit_reason"><?php printf( esc_html__( 'Optional reason for editing:', 'bbpress' ), bbp_get_current_user_name() ); ?></label><br />
									<input type="text" value="<?php bbp_form_reply_edit_reason(); ?>" size="40" name="bbp_reply_edit_reason" id="bbp_reply_edit_reason" />
								</div>
							</fieldset>

							<?php
							/**
							 * Fires after the reply form revisions in the bbPress theme.
							 *
							 * @since 2.0.0 bbPress (r3417)
							 */
							do_action( 'bbp_theme_after_reply_form_revisions' ); ?>

						<?php endif; ?>

					<?php endif; ?>

					<?php
					/**
					 * Fires before the reply form submit wrapper in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_before_reply_form_submit_wrapper' ); ?>

					<div class="bbp-submit-wrapper">

						<?php
						/**
						 * Fires before the reply form submit button in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_before_reply_form_submit_button' ); ?>

						<?php bbp_cancel_reply_to_link(); ?>

						<button type="submit" id="bbp_reply_submit" name="bbp_reply_submit" class="button submit"><?php esc_html_e( 'Submit', 'bbpress' ); ?></button>

						<?php
						/**
						 * Fires after the reply form submit button in the bbPress theme.
						 *
						 * @since 2.0.0 bbPress (r3417)
						 */
						do_action( 'bbp_theme_after_reply_form_submit_button' ); ?>

					</div>

					<?php
					/**
					 * Fires after the reply form submit wrapper in the bbPress theme.
					 *
					 * @since 2.0.0 bbPress (r3417)
					 */
					do_action( 'bbp_theme_after_reply_form_submit_wrapper' ); ?>

				</div>

				<?php bbp_reply_form_fields(); ?>

			</fieldset>

			<?php
			/**
			 * Fires after the reply form in the bbPress theme.
			 *
			 * @since 2.0.0 bbPress (r3417)
			 */
			do_action( 'bbp_theme_after_reply_form' ); ?>

		</form>
	</div>

<?php elseif ( bbp_is_topic_closed() ) : ?>

	<div id="no-reply-<?php bbp_topic_id(); ?>" class="bbp-no-reply">
		<div class="bbp-template-notice">
			<ul>
				<li>
					<?php
					printf(
						/* translators: %s: Topic title */
						esc_html__( 'The topic &#8216;%s&#8217; is closed to new replies.', 'bbpress' ),
						bbp_get_topic_title()
					);
					?>
				</li>
			</ul>
		</div>
	</div>

<?php elseif ( bbp_is_forum_closed( bbp_get_topic_forum_id() ) ) : ?>

	<div id="no-reply-<?php bbp_topic_id(); ?>" class="bbp-no-reply">
		<div class="bbp-template-notice">
			<ul>
				<li>
					<?php
					printf(
						/* translators: %s: Forum title */
						esc_html__( 'The forum &#8216;%s&#8217; is closed to new topics and replies.', 'bbpress' ),
						bbp_get_forum_title( bbp_get_topic_forum_id() )
					);
					?>
				</li>
			</ul>
		</div>
	</div>

<?php else : ?>

	<div id="no-reply-<?php bbp_topic_id(); ?>" class="bbp-no-reply">
		<div class="bbp-template-notice">
			<ul>
				<li><?php ( is_user_logged_in() || ! bbp_is_forums_status( 'open' ) )
					? esc_html_e( 'You cannot reply to this topic.',               'bbpress' )
					: esc_html_e( 'You must be logged in to reply to this topic.', 'bbpress' );
				?></li>
			</ul>
		</div>

		<?php if ( ! is_user_logged_in() && ! bbp_is_forums_status( 'frozen' ) ) : ?>

			<?php bbp_get_template_part( 'form', 'user-login' ); ?>

		<?php endif; ?>

	</div>

<?php endif; ?>

<?php if ( bbp_is_reply_edit() ) : ?>

</div>

<?php endif;
