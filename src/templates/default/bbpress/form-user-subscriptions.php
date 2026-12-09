<?php

/**
 * User Subscriptions Form
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( bbp_has_user_subscription_choices( bbp_get_displayed_user_id() ) ) : ?>

<form id="user_subscriptions" name="user_subscriptions" method="post">
	<h2 class="entry-title"><?php esc_html_e( 'Unsubscribe From', 'bbpress' ); ?></h2>

	<fieldset class="bbp-form" id="bbp-unsubscribe">
		<legend><?php esc_html_e( 'Unsubscribe From', 'bbpress' ); ?></legend>

		<ul>
			<?php while ( bbp_user_subscription_choices() ) : bbp_the_user_subscription_choice(); ?>
				<li>
					<label>
						<input type="checkbox"
							class="bbp-subscription-subtype"
							name="bbp_subscription_subtypes[<?php echo esc_attr( bbp_get_user_subscription_choice_object_type() ); ?>][]"
							value="<?php echo esc_attr( bbp_get_user_subscription_choice_subtype() ); ?>" />
						<?php
						printf(
							/* translators: 1: content kind, 2: number of subscriptions */
							esc_html__( '%1$s (%2$s)', 'bbpress' ),
							esc_html( bbp_get_user_subscription_choice_label() ),
							esc_html( number_format_i18n( bbp_get_user_subscription_choice_count() ) )
						);
						?>
					</label>
				</li>
			<?php endwhile; ?>

			<li>
				<label>
					<input type="checkbox" name="bbp_subscription_all" value="1" />
					<?php esc_html_e( 'Everything', 'bbpress' ); ?>
				</label>
			</li>
		</ul>

		<p class="description"><?php esc_html_e( 'These counts may include items that are not visible in the lists above due to privacy settings and content restrictions.', 'bbpress' ); ?></p>

		<div class="bbp-submit-wrapper">
			<button type="submit"
					class="button submit"
					onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want to unsubscribe? You can subscribe again later.', 'bbpress' ) ); ?>');">
				<?php esc_html_e( 'Unsubscribe', 'bbpress' ); ?>
			</button>

			<input type="hidden" name="action" value="bbp-remove-user-subscriptions" />
			<?php wp_nonce_field( 'remove-user-subscriptions_' . bbp_get_displayed_user_id() ); ?>
		</div>
	</fieldset>
</form>

<?php endif;
