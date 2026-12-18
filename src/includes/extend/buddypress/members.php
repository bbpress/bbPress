<?php

/**
 * bbPress BuddyPress Members Class.
 *
 * @package bbPress
 * @subpackage BuddyPress
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BBP_Forums_Members' ) ) :
/**
 * Member profile modifications.
 *
 * @since 2.2.0 bbPress (r4397)
 * @since 2.6.0 bbPress (r6320) Add engagements support
 *
 * @package bbPress
 * @subpackage BuddyPress
 */
class BBP_BuddyPress_Members {

	/**
	 * Main constructor for modifying bbPress profile links.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 */
	public function __construct() {
		$this->setup_actions();
		$this->setup_filters();
		$this->fully_loaded();
	}

	/**
	 * Setup the actions.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 *
	 * @access private
	 * @return void
	 */
	private function setup_actions() {

		// Allow unsubscribe/unfavorite links to work
		add_action( 'bp_template_redirect', array( $this, 'set_member_forum_query_vars' ) );
		add_action( 'bp_notification_settings', array( $this, 'notification_settings' ) );
		add_action( 'bp_core_notification_settings_after_save', array( $this, 'save_notification_settings' ) );

		/** Engagements *******************************************************/

		// Move handlers to 'bp_actions' - BuddyPress bypasses template_loader
		remove_action( 'bbp_get_request', 'bbp_favorites_handler', 1 );
		remove_action( 'bbp_get_request', 'bbp_subscriptions_handler', 1 );
		add_action(    'bp_actions',      array( $this, 'engagements_handler' ), 1 );
	}

	/** Actions ***************************************************************/

	/**
	 * Handle favorites and subscriptions from BuddyPress member pages.
	 *
	 * BuddyPress does not pass the requested action to its `bp_actions` hook,
	 * so get it directly from the request before passing it to the bbPress
	 * handlers.
	 *
	 * @since 2.6.20 bbPress (r7933)
	 * @since 2.6.20 bbPress (r8024) Set member query variables before handling engagements.
	 *
	 * @return void
	 */
	public function engagements_handler() {

		// Bail if no action, or if not a string (arrays not supported)
		if ( empty( $_GET['action'] ) || ! is_string( $_GET['action'] ) ) {
			return;
		}

		// Sanitize the GET action
		$action = sanitize_key( $_GET['action'] );

		// Set the displayed member context before handlers select a user
		$this->set_member_forum_query_vars();

		// Pass the action to both handlers, which validate supported actions
		bbp_favorites_handler( $action );
		bbp_subscriptions_handler( $action );
	}

	/**
	 * Setup the filters.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 * @since 2.6.0 bbPress (r6320) Add engagements support
	 *
	 * @access private
	 * @return void
	 */
	private function setup_filters() {
		add_filter( 'bbp_pre_get_user_profile_url',         array( $this, 'get_user_profile_url'        ) );
		add_filter( 'bbp_get_user_edit_profile_url',        array( $this, 'get_user_edit_profile_url'   ), 1, 2 );
		add_filter( 'bbp_pre_get_user_topics_created_url',  array( $this, 'get_topics_created_url'      ) );
		add_filter( 'bbp_pre_get_user_replies_created_url', array( $this, 'get_replies_created_url'     ) );
		add_filter( 'bbp_pre_get_user_engagements_url',     array( $this, 'get_engagements_permalink'   ) );
		add_filter( 'bbp_pre_get_user_mentions_url',        array( $this, 'get_mentions_permalink'      ) );
		add_filter( 'bbp_pre_get_favorites_permalink',      array( $this, 'get_favorites_permalink'     ) );
		add_filter( 'bbp_pre_get_subscriptions_permalink',  array( $this, 'get_subscriptions_permalink' ) );
		add_filter( 'bbp_mention_email_settings_url',       array( $this, 'mention_email_settings_url'  ), 10, 2 );
		add_filter( 'bbp_get_user_notification_inherited_preference', array( $this, 'get_mention_email_preference' ), 10, 3 );
	}

	/**
	 * Allow the variables, actions, and filters to be modified by third party
	 * plugins and themes.
	 *
	 * @since 2.6.0 bbPress (r6808)
	 *
	 * @return void
	 */
	private function fully_loaded() {
		/**
		 * Fires after the BuddyPress members component is loaded.
		 *
		 * @since 2.6.0 bbPress (r6808)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_buddypress_members_loaded', array( $this ) );
	}

	/** Filters ***************************************************************/

	/**
	 * Override bbPress profile URL with the BuddyPress forum URL.
	 *
	 * @since 2.6.0 bbPress (r6804)
	 * @since 2.6.0 bbPress (r6320) Add engagements support
	 * @since 2.7.0 bbPress (r8793) Point to the forum component.
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_user_profile_url( $user_id = 0 ) {
		return $this->get_profile_url( $user_id );
	}

	/**
	 * Keep profile editing outside the member's forum component.
	 *
	 * @since 2.7.0 bbPress (r8793)
	 *
	 * @param string|false $url     Profile edit URL.
	 * @param int          $user_id Profile owner ID.
	 * @return string|false Profile edit URL, or false if unavailable.
	 */
	public function get_user_edit_profile_url( $url, $user_id ) {
		if ( ! bp_is_root_blog() || false === $url ) {
			return $url;
		}

		if ( ! bp_is_active( 'xprofile' ) ) {
			return bbp_validate_url( get_edit_user_link( $user_id ) );
		}

		return $this->get_member_url( $user_id, bp_get_profile_slug(), 'edit' );
	}

	/**
	 * Override bbPress topics created URL with BuddyPress profile URL.
	 *
	 * @since 2.6.0 bbPress (r6804)
	 * @since 2.6.0 bbPress (r6804) Use private method
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_topics_created_url( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_topic_archive_slug() );
	}

	/**
	 * Override bbPress replies created URL with BuddyPress profile URL.
	 *
	 * @since 2.6.0 bbPress (r6804)
	 * @since 2.6.0 bbPress (r6804) Use private method
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_replies_created_url( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_reply_archive_slug() );
	}

	/**
	 * Override bbPress favorites URL with BuddyPress profile URL.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 * @since 2.6.0 bbPress (r6804) Use private method
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_favorites_permalink( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_user_favorites_slug() );
	}

	/**
	 * Override bbPress subscriptions URL with BuddyPress profile URL.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 * @since 2.6.0 bbPress (r6804) Use private method
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_subscriptions_permalink( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_user_subscriptions_slug() );
	}

	/**
	 * Override bbPress engagements URL with BuddyPress profile URL.
	 *
	 * @since 2.6.0 bbPress (r6321)
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_engagements_permalink( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_user_engagements_slug() );
	}

	/**
	 * Return the BuddyPress member's forum mention URL.
	 *
	 * @since 2.7.0 bbPress (r8264)
	 *
	 * @param int $user_id Profile owner ID.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	public function get_mentions_permalink( $user_id = 0 ) {
		return $this->get_profile_url( $user_id, bbp_get_user_mentions_slug() );
	}

	/**
	 * Display bbPress preferences in BuddyPress notification settings.
	 *
	 * @since 2.7.0 bbPress (r8363)
	 *
	 * @return void
	 */
	public function notification_settings() {
		$user_id = bp_displayed_user_id();
		if ( ! bbp_current_user_can_edit_user_field( 'email', $user_id ) ) {
			return;
		}

		$types = array();
		foreach ( bbp_get_notification_types() as $type => $args ) {
			if ( is_string( $type ) && is_array( $args ) && ! empty( $args['label'] ) && is_string( $args['label'] ) ) {
				$types[ $type ] = $args;
			}
		}

		if ( empty( $types ) ) {
			return;
		}
		?>

		<table class="notification-settings" id="bbpress-notification-settings">
			<thead>
				<tr>
					<th class="icon">&nbsp;</th>
					<th class="title"><?php esc_html_e( 'Forum emails', 'bbpress' ); ?></th>
					<th class="yes default"><?php esc_html_e( 'Default', 'bbpress' ); ?></th>
					<th class="yes"><?php esc_html_e( 'Yes', 'bbpress' ); ?></th>
					<th class="no"><?php esc_html_e( 'No', 'bbpress' ); ?></th>
				</tr>
			</thead>

			<tbody>
				<?php foreach ( $types as $type => $args ) : ?>
					<?php
					$choice  = bbp_get_user_notification_preference_choice( $user_id, $type );
					$default = bbp_get_user_notification_default( $user_id, $type );
					?>
					<tr id="bbpress-notification-settings-<?php echo esc_attr( $type ); ?>">
						<td>&nbsp;</td>
						<td><?php echo esc_html( $args['label'] ); ?></td>
						<td class="yes default">
							<input type="radio" name="bbp_notification_preferences[<?php echo esc_attr( $type ); ?>]" id="bbp-notification-<?php echo esc_attr( $type ); ?>-default" value="default" <?php checked( $choice, 'default' ); ?> />
							<label for="bbp-notification-<?php echo esc_attr( $type ); ?>-default" class="bp-screen-reader-text"><?php echo esc_html( $default ? __( 'Use the default: emails on', 'bbpress' ) : __( 'Use the default: emails off', 'bbpress' ) ); ?></label>
							<span aria-hidden="true"><?php echo esc_html( $default ? __( 'On', 'bbpress' ) : __( 'Off', 'bbpress' ) ); ?></span>
						</td>
						<td class="yes">
							<input type="radio" name="bbp_notification_preferences[<?php echo esc_attr( $type ); ?>]" id="bbp-notification-<?php echo esc_attr( $type ); ?>-yes" value="yes" <?php checked( $choice, 'yes' ); ?> />
							<label for="bbp-notification-<?php echo esc_attr( $type ); ?>-yes" class="bp-screen-reader-text"><?php esc_html_e( 'Yes, send email', 'bbpress' ); ?></label>
						</td>
						<td class="no">
							<input type="radio" name="bbp_notification_preferences[<?php echo esc_attr( $type ); ?>]" id="bbp-notification-<?php echo esc_attr( $type ); ?>-no" value="no" <?php checked( $choice, 'no' ); ?> />
							<label for="bbp-notification-<?php echo esc_attr( $type ); ?>-no" class="bp-screen-reader-text"><?php esc_html_e( 'No, do not send email', 'bbpress' ); ?></label>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php wp_nonce_field( 'bbp-notification-preferences-' . $user_id, '_bbp_notification_nonce', false ); ?>

		<?php
	}

	/**
	 * Save independently authorized bbPress email preferences.
	 *
	 * @since 2.7.0 bbPress (r8363)
	 *
	 * @return void
	 */
	public function save_notification_settings() {
		bbp_save_user_notification_preferences( bp_displayed_user_id() );
	}

	/**
	 * Inherit the BuddyPress mention setting when bbPress has no explicit choice.
	 *
	 * @since 2.7.0 bbPress (r8363)
	 *
	 * @param bool|null $preference Inherited preference from another integration.
	 * @param int       $user_id    Recipient ID.
	 * @param string    $type       Notification type.
	 * @return bool|null Inherited preference, if available.
	 */
	public function get_mention_email_preference( $preference, $user_id, $type ) {
		if ( 'mentions' === $type ) {
			$preference = ( 'yes' === bp_get_user_meta( $user_id, 'notification_activity_new_mention', true ) );
		}

		return $preference;
	}

	/**
	 * Point mention email recipients to BuddyPress notification settings.
	 *
	 * @since 2.7.0 bbPress (r8264)
	 *
	 * @param string $url     Native settings URL.
	 * @param int    $user_id Recipient ID.
	 * @return string
	 */
	public function mention_email_settings_url( $url, $user_id ) {
		if ( ! bp_is_root_blog() || ! bp_is_active( 'settings' ) ) {
			return $url;
		}

		$settings_url = $this->get_member_url( $user_id, bp_get_settings_slug(), 'notifications' );

		return false !== $settings_url ? $settings_url : $url;
	}

	/**
	 * Set favorites and subscriptions query variables if viewing member profile
	 * pages.
	 *
	 * @since 2.3.0 bbPress (r4616)
	 * @since 2.6.0 bbPress (r6320) Support all profile sections
	 * @since 2.6.20 bbPress (r7925) Support all displayed profiles
	 *
	 * @return void
	 */
	public function set_member_forum_query_vars() {

		// Special handling for forum component
		if ( ! bp_is_user() ) {
			return;
		}

		// Get the main query object
		$wp_query = bbp_get_wp_query();
		if ( ! $wp_query instanceof WP_Query ) {
			return;
		}

		// 'topics' action
		if ( bp_is_current_action( bbp_get_topic_archive_slug() ) ) {
			$wp_query->bbp_is_single_user_topics = true;

		// 'replies' action
		} elseif ( bp_is_current_action( bbp_get_reply_archive_slug() ) ) {
			$wp_query->bbp_is_single_user_replies = true;

		// 'favorites' action
		} elseif ( bbp_is_favorites_active() && bp_is_current_action( bbp_get_user_favorites_slug() ) ) {
			$wp_query->bbp_is_single_user_favs = true;

		// 'subscriptions' action
		} elseif ( bbp_is_subscriptions_active() && bp_is_current_action( bbp_get_user_subscriptions_slug() ) ) {
			$wp_query->bbp_is_single_user_subs = true;

		// 'engagements' action
		} elseif ( bbp_is_engagements_active() && bp_is_current_action( bbp_get_user_engagements_slug() ) ) {
			$wp_query->bbp_is_single_user_engagements = true;

		// 'mentions' action
		} elseif ( bp_is_current_action( bbp_get_user_mentions_slug() ) && bbp_current_user_can_view_mentions( bp_displayed_user_id() ) ) {
			$wp_query->bbp_is_single_user_mentions = true;

			// BuddyPress routes page numbers as action variables.
			$page = bp_action_variable( 1 );
			if ( bp_is_action_variable( bbp_get_paged_slug(), 0 ) && ctype_digit( (string) $page ) ) {
				$wp_query->set( 'paged', max( 1, (int) $page ) );
			}
		}
	}

	/** Private Methods *******************************************************/

	/**
	 * Build a BuddyPress member's forum URL.
	 *
	 * @since 2.6.0 bbPress (r6804)
	 * @since 2.7.0 bbPress (r8793) Route the profile itself to the forum component.
	 *
	 * @param int    $user_id            Profile owner ID.
	 * @param string $forum_section_slug Forum section slug, or empty for its landing page.
	 * @return string|int|false Profile URL, unchanged user ID, or false if unavailable.
	 */
	private function get_profile_url( $user_id = 0, $forum_section_slug = '' ) {

		if ( empty( $user_id ) ) {
			return false;
		}

		// Leave the intercepted value unchanged so bbPress builds its local URL.
		if ( ! bp_is_root_blog() ) {
			return $user_id;
		}

		$component      = bbpress()->extend->buddypress ?? null;
		$component_slug = is_object( $component ) ? ( $component->slug ?? '' ) : '';
		if ( ! is_string( $component_slug ) || '' === $component_slug ) {
			return false;
		}

		$url = $this->get_member_url( $user_id, $component_slug, $forum_section_slug );

		/**
		 * Filters a BuddyPress member forum URL, including its section URLs.
		 *
		 * @since 2.7.0 bbPress (r8793)
		 *
		 * @param string|false $url                BuddyPress member forum URL.
		 * @param int          $user_id            Profile owner ID.
		 * @param string       $forum_section_slug Forum section slug, or empty for its landing page.
		 * @param string       $component_slug     BuddyPress forum component slug.
		 */
		$url = apply_filters( 'bbp_buddypress_member_forum_url', $url, $user_id, $forum_section_slug, $component_slug );

		return bbp_validate_url( $url );
	}

	/**
	 * Build a member URL using the active BuddyPress permalink structure.
	 *
	 * @since 2.7.0 bbPress (r8793)
	 *
	 * @param int    $user_id        Profile owner ID.
	 * @param string $component_slug Member component slug.
	 * @param string $action_slug    Optional component action slug.
	 * @return string|false Member URL, or false if unavailable.
	 */
	private function get_member_url( $user_id, $component_slug, $action_slug = '' ) {
		if ( empty( $user_id ) ) {
			return false;
		}

		// BuddyPress 12.0 and newer support custom slugs and plain permalinks.
		if ( function_exists( 'bp_members_get_user_url' ) ) {
			$path = bp_members_get_path_chunks( array( $component_slug, $action_slug ) );
			return bbp_validate_url( bp_members_get_user_url( $user_id, $path ) );
		}

		// BuddyPress before 12.0 requires pretty permalinks.
		if ( ! function_exists( 'bp_core_get_user_domain' ) ) {
			return false;
		}

		$domain = bbp_validate_url( bp_core_get_user_domain( $user_id ) );
		if ( false === $domain ) {
			return false;
		}

		$url = trailingslashit( $domain ) . $component_slug;
		if ( '' !== $action_slug ) {
			$url = trailingslashit( $url ) . $action_slug;
		}

		return bbp_validate_url( trailingslashit( $url ) );
	}
}
endif;
