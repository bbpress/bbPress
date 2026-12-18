<?php

/**
 * User Notification Preferences
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

?>

<?php if ( bbp_current_user_can_edit_user_field( 'email', bbp_get_displayed_user_id() ) ) : ?>

	<div class="bbp-notification-preferences" role="group" aria-labelledby="bbp-notification-emails" aria-describedby="bbp-notification-description">
		<h3 id="bbp-notification-emails"><?php esc_html_e( 'Emails', 'bbpress' ); ?></h3>
		<?php bbp_user_notification_preference_fields(); ?>
		<p class="description" id="bbp-notification-description"><?php esc_html_e( 'Choose “Default” to follow the setting shown in parentheses. Turning off emails won’t cancel any subscriptions.', 'bbpress' ); ?></p>
	</div>

	<?php bbp_user_notification_preferences_nonce(); ?>

<?php endif;
