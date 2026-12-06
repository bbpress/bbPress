<?php

/**
 * User Details
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Fires before the user details template section.
 *
 * @since 2.1.0 bbPress (r3807)
 */
do_action( 'bbp_template_before_user_details' ); ?>

<div id="bbp-single-user-details">
	<div id="bbp-user-avatar">
		<span class='vcard'>
			<a class="url fn n" href="<?php bbp_user_profile_url(); ?>" title="<?php echo esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) ); ?>" rel="me">
				<?php
				/**
				 * Filters the avatar size in a user's profile details.
				 *
				 * @since 2.2.3 bbPress (r4477)
				 *
				 * @param int $value The avatar size in a user's profile details.
				 */
				echo get_avatar( bbp_get_displayed_user_field( 'user_email', 'raw' ), apply_filters( 'bbp_single_user_details_avatar_size', 150 ) );
				?>
			</a>
		</span>
	</div>

	<?php
	/**
	 * Fires before the user details menu items template section.
	 *
	 * @since 2.6.0 bbPress (r5854)
	 */
	do_action( 'bbp_template_before_user_details_menu_items' ); ?>

	<div id="bbp-user-navigation">
		<ul>
			<li class="<?php if ( bbp_is_single_user_profile() ) : ?>current<?php endif; ?>">
				<span class="vcard bbp-user-profile-link">
					<a class="url fn n" href="<?php bbp_user_profile_url(); ?>" title="<?php
						printf(
							/* translators: %s: User's display name */
							esc_attr__( "%s's Profile", 'bbpress' ),
							esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
						);
						?>" rel="me">
						<?php esc_html_e( 'Profile', 'bbpress' ); ?>
					</a>
				</span>
			</li>

			<li class="<?php if ( bbp_is_single_user_topics() ) : ?>current<?php endif; ?>">
				<span class='bbp-user-topics-created-link'>
					<a href="<?php bbp_user_topics_created_url(); ?>" title="<?php
						printf(
							/* translators: %s: User's display name */
							esc_attr__( "%s's Topics Started", 'bbpress' ),
							esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
						);
						?>">
						<?php esc_html_e( 'Topics Started', 'bbpress' ); ?>
					</a>
				</span>
			</li>

			<li class="<?php if ( bbp_is_single_user_replies() ) : ?>current<?php endif; ?>">
				<span class='bbp-user-replies-created-link'>
					<a href="<?php bbp_user_replies_created_url(); ?>" title="<?php
						printf(
							/* translators: %s: User's display name */
							esc_attr__( "%s's Replies Created", 'bbpress' ),
							esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
						);
						?>">
						<?php esc_html_e( 'Replies Created', 'bbpress' ); ?>
					</a>
				</span>
			</li>

			<?php if ( bbp_is_engagements_active() ) : ?>
				<li class="<?php if ( bbp_is_single_user_engagements() ) : ?>current<?php endif; ?>">
					<span class='bbp-user-engagements-created-link'>
						<a href="<?php bbp_user_engagements_url(); ?>" title="<?php
							printf(
								/* translators: %s: User's display name */
								esc_attr__( "%s's Engagements", 'bbpress' ),
								esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
							);
							?>">
							<?php esc_html_e( 'Engagements', 'bbpress' ); ?>
						</a>
					</span>
				</li>
			<?php endif; ?>

			<?php if ( bbp_current_user_can_view_mentions() ) : ?>
				<li class="<?php if ( bbp_is_single_user_mentions() ) : ?>current<?php endif; ?>">
					<span class="bbp-user-mentions-link">
						<a href="<?php echo esc_url( bbp_get_user_mentions_url() ); ?>"><?php esc_html_e( 'Mentions', 'bbpress' ); ?></a>
					</span>
				</li>
			<?php endif; ?>

			<?php if ( bbp_is_favorites_active() ) : ?>
				<li class="<?php if ( bbp_is_favorites() ) : ?>current<?php endif; ?>">
					<span class="bbp-user-favorites-link">
						<a href="<?php bbp_favorites_permalink(); ?>" title="<?php
							printf(
								/* translators: %s: User's display name */
								esc_attr__( "%s's Favorites", 'bbpress' ),
								esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
							);
							?>">
							<?php esc_html_e( 'Favorites', 'bbpress' ); ?></a>
					</span>
				</li>
			<?php endif; ?>

			<?php if ( bbp_is_subscriptions_active() && bbp_current_user_can_manage_engagements( 'subscription' ) ) : ?>
				<li class="<?php if ( bbp_is_subscriptions() ) : ?>current<?php endif; ?>">
					<span class="bbp-user-subscriptions-link">
						<a href="<?php bbp_subscriptions_permalink(); ?>" title="<?php
							printf(
								/* translators: %s: User's display name */
								esc_attr__( "%s's Subscriptions", 'bbpress' ),
								esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
							);
							?>">
							<?php esc_html_e( 'Subscriptions', 'bbpress' ); ?>
						</a>
					</span>
				</li>
			<?php endif; ?>

			<?php if ( bbp_is_user_home() || current_user_can( 'edit_user', bbp_get_displayed_user_id() ) ) : ?>

				<li class="<?php if ( bbp_is_single_user_edit() ) : ?>current<?php endif; ?>">
					<span class="bbp-user-edit-link">
						<a href="<?php bbp_user_profile_edit_url(); ?>" title="<?php
							printf(
								/* translators: %s: User's display name */
								esc_attr__( "Edit %s's Profile", 'bbpress' ),
								esc_attr( bbp_get_displayed_user_field_text( 'display_name' ) )
							);
							?>">
							<?php esc_html_e( 'Edit', 'bbpress' ); ?>
						</a>
					</span>
				</li>

			<?php endif; ?>

		</ul>

		<?php
		/**
		 * Fires after the user details menu items template section.
		 *
		 * @since 2.6.0 bbPress (r5854)
		 */
		do_action( 'bbp_template_after_user_details_menu_items' ); ?>

	</div>
</div>

<?php
/**
 * Fires after the user details template section.
 *
 * @since 2.1.0 bbPress (r3807)
 */
do_action( 'bbp_template_after_user_details' );
