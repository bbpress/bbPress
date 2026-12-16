<?php

/**
 * Main bbPress BuddyPress Class.
 *
 * @package bbPress
 * @subpackage BuddyPress
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

// Hooks
add_filter( 'bp_modify_page_title', 'bbp_filter_modify_page_title', 10, 3 );
add_filter( 'bbp_get_user_id',      'bbp_filter_user_id',           10, 3 );
add_filter( 'bbp_is_single_user',   'bbp_filter_is_single_user',    10, 1 );
add_filter( 'bbp_is_user_home',     'bbp_filter_is_user_home',      10, 1 );

// Group Forum Root
add_action( 'load-settings_page_bbpress', 'bbp_maybe_create_group_forum_root' );
add_action( 'bbp_delete_forum',           'bbp_maybe_delete_group_forum_root' );
add_action( 'bbp_delete_forum',           'bbp_remove_forum_id_from_all_groups' );

// Moderation notifications
add_filter( 'bbp_get_moderation_notification_recipient_type_labels',   'bbp_filter_group_moderation_notification_recipient_type_labels' );
add_filter( 'bbp_moderation_notification_recipient_type_user_ids',    'bbp_filter_group_moderation_notification_recipient_type_user_ids', 10, 4 );

/** BuddyPress Helpers ********************************************************/

/**
 * Add the BuddyPress group staff moderation notification recipient type.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param array<string, string> $labels Recipient type labels.
 * @return array<string, string> Recipient type labels.
 */
function bbp_filter_group_moderation_notification_recipient_type_labels( $labels ) {
	if ( bp_is_active( 'groups' ) ) {
		$labels['group_moderators'] = esc_html__( 'BuddyPress group administrators and moderators', 'bbpress' );
	}

	return $labels;
}

/**
 * Add BuddyPress group staff to their moderation notification recipient type.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param array<int, int|string> $user_ids       User IDs.
 * @param string                 $recipient_type Recipient type ID.
 * @param int                    $post_id        Pending topic or reply ID.
 * @param int                    $forum_id       Forum ID.
 * @return array<int, int|string> User IDs.
 */
function bbp_filter_group_moderation_notification_recipient_type_user_ids( $user_ids, $recipient_type, $post_id, $forum_id ) {
	if ( ( 'group_moderators' !== $recipient_type ) || empty( $forum_id ) || ! bp_is_active( 'groups' ) || ! bbp_is_forum_group_forum( $forum_id ) ) {
		return $user_ids;
	}

	foreach ( bbp_get_forum_inherited_group_ids( $forum_id ) as $group_id ) {
		$admins   = wp_list_pluck( groups_get_group_admins( $group_id ), 'user_id' );
		$mods     = wp_list_pluck( groups_get_group_mods( $group_id ), 'user_id' );
		$staff    = array_filter(
			bbp_parse_id_list( array_merge( $admins, $mods ) ),
			function ( $user_id ) use ( $group_id, $forum_id ) {
				$user = get_userdata( $user_id );

				return ! empty( $user )
					&& bbp_is_user_active( $user_id )
					&& ! groups_is_user_banned( $user_id, $group_id )
					&& ! in_array( bbp_get_blocked_role(), (array) $user->roles, true )
					&& bbp_user_can_view_forum(
						array(
							'user_id'  => $user_id,
							'forum_id' => $forum_id
						)
					);
			}
		);
		$user_ids = array_merge( $user_ids, $staff );
	}

	return array_values( array_unique( $user_ids ) );
}

/**
 * Return component name/ID ('forums' by default).
 *
 * This is used primarily for Notifications integration.
 *
 * @since 2.6.0 bbPress (r5232)
 *
 * @return string
 */
function bbp_get_component_name() {

	// Use existing ID or default
	$component = bbpress()->extend->buddypress ?? null;
	$retval    = 'forums';
	if ( is_object( $component ) && ! empty( $component->id ) && is_string( $component->id ) ) {
		$retval = $component->id;
	}

	/**
	 * Filters the component name/ID ('forums' by default).
	 *
	 * @since 2.5.3 bbPress (r5232)
	 *
	 * @param string $retval The component name/id ('forums' by default).
	 */
	return apply_filters( 'bbp_get_component_name', $retval );
}

/**
 * Filter the current bbPress user ID with the current BuddyPress user ID.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @param int  $user_id                 User ID to preserve when set.
 * @param bool $displayed_user_fallback Whether to use the displayed BuddyPress user.
 * @param bool $current_user_fallback   Whether to use the logged-in BuddyPress user.
 *
 * @return int User ID
 */
function bbp_filter_user_id( $user_id = 0, $displayed_user_fallback = true, $current_user_fallback = false ) {

	// Define local variable
	$bbp_user_id = 0;

	// Get possible user ID's
	$did = bp_displayed_user_id();
	$lid = bp_loggedin_user_id();

	// Easy empty checking
	if ( ! empty( $user_id ) && is_numeric( $user_id ) ) {
		$bbp_user_id = $user_id;

	// Currently viewing or editing a user
	} elseif ( ( true === $displayed_user_fallback ) && ! empty( $did ) ) {
		$bbp_user_id = $did;

	// Maybe fallback on the current_user ID
	} elseif ( ( true === $current_user_fallback ) && ! empty( $lid ) ) {
		$bbp_user_id = $lid;
	}

	return $bbp_user_id;
}

/**
 * Filter the bbPress is_single_user function with BuddyPress equivalent.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @param bool $is Optional. Default false.
 * @return bool True if viewing single user, false if not.
 */
function bbp_filter_is_single_user( $is = false ) {
	if ( ! empty( $is ) ) {
		return $is;
	}

	return bp_is_user();
}

/**
 * Filter the bbPress is_user_home function with BuddyPress equivalent.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @param bool $is Optional. Default false.
 * @return bool True if viewing single user, false if not.
 */
function bbp_filter_is_user_home( $is = false ) {
	if ( ! empty( $is ) ) {
		return $is;
	}

	return bp_is_my_profile();
}

/**
 * Add the topic title to the <title> if viewing a single group forum topic.
 *
 * @since 2.5.0 bbPress (r5161)
 * @since 2.6.20 bbPress (r8026) Match group topics with a non-singular slug query.
 *
 * @param string $new_title The title to filter.
 * @param string $old_title Unused previous title.
 * @param string $sep       Title separator.
 * @return string The possibly modified title.
 */
function bbp_filter_modify_page_title( $new_title = '', $old_title = '', $sep = '' ) {

	// Only filter if group forums are active
	if ( bbp_is_group_forums_active() ) {

		// Only filter for single group forum topics
		if ( bp_is_group_forum_topic() || bp_is_group_forum_topic_edit() ) {
			if ( ! bp_group_is_visible( bp_get_current_group_id() ) ) {
				return $new_title;
			}

			$forum_id = bbp_get_group_forum_route_forum_id();

			if ( empty( $forum_id ) ) {
				return $new_title;
			}

			$topic_args = array(
				'post_name__in'   => array( bp_action_variable( 1 ) ),
				'post_parent'     => $forum_id,
				'post_status'     => array_keys( bbp_get_topic_statuses() ),
				'post_type'       => bbp_get_topic_post_type(),
				'numberposts'     => 1
			);

			// Pending topics use an explicit ID within their group route.
			if ( bbp_is_group_pending_topic() ) {
				$topic_id = bbp_get_group_pending_topic_id();

				if ( ! empty( $topic_id ) ) {
					$topic_args['p'] = $topic_id;
				} else {
					$topic_args['post__in'] = array( 0 );
				}

				unset( $topic_args['post_name__in'] );
			}

			// Get a topic belonging to the current group's forums
			$topic = get_posts( $topic_args );

			// Add the title only when the topic and its forum are readable
			if ( ! empty( $topic ) && bbp_user_can_view_forum( array( 'forum_id' => $topic[0]->post_parent ) ) && ( bbp_is_topic_public( $topic[0]->ID ) || current_user_can( 'read_topic', $topic[0]->ID ) ) ) {
				$new_title .= bbp_get_topic_title( $topic[0]->ID ) . ' ' . $sep . ' ';
			}
		}
	}

	// Return the title
	return $new_title;
}

/** BuddyPress Screens ********************************************************/

/**
 * Hook bbPress topics template into plugins template.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_screen_topics() {
	add_action( 'bp_template_content', 'bbp_member_forums_topics_content' );

	/**
	 * Filters the BuddyPress template for a member's topics screen.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param string $value The BuddyPress template for a member's topics screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_topics', 'members/single/plugins' ) );
}

/**
 * Hook bbPress replies template into plugins template.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_screen_replies() {
	add_action( 'bp_template_content', 'bbp_member_forums_replies_content' );

	/**
	 * Filters the BuddyPress template for a member's replies screen.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param string $value The BuddyPress template for a member's replies screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_replies', 'members/single/plugins' ) );
}

/**
 * Hook bbPress engagements template into plugins template.
 *
 * @since 2.6.0 bbPress (r6320)
 *
 * @return void
 */
function bbp_member_forums_screen_engagements() {
	add_action( 'bp_template_content', 'bbp_member_forums_engagements_content' );

	/**
	 * Filters the BuddyPress template for a member's engagements screen.
	 *
	 * @since 2.6.0 bbPress (r6320)
	 *
	 * @param string $value The BuddyPress template for a member's engagements screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_engagements', 'members/single/plugins' ) );
}

/**
 * Display the private forum mention history inside a BuddyPress profile.
 *
 * @since 2.7.0 bbPress (r8264)
 *
 * @return void
 */
function bbp_member_forums_screen_mentions() {
	if ( ! bbp_current_user_can_view_mentions( bp_displayed_user_id() ) ) {
		bp_do_404();
		return;
	}

	add_action( 'bp_template_content', 'bbp_member_forums_mentions_content' );

	/**
	 * Filters the BuddyPress template for a member's mentions screen.
	 *
	 * @since 2.7.0 bbPress (r8264)
	 *
	 * @param string $value The BuddyPress template for a member's mentions screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_mentions', 'members/single/plugins' ) );
}

/**
 * Load the mention history template for BuddyPress members.
 *
 * @since 2.7.0 bbPress (r8264)
 *
 * @return void
 */
function bbp_member_forums_mentions_content() {
	?>
	<div id="bbpress-forums" class="bbpress-wrapper">
		<?php bbp_get_template_part( 'user', 'mentions' ); ?>
	</div>
	<?php
}

/**
 * Hook bbPress favorites template into plugins template.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_screen_favorites() {
	add_action( 'bp_template_content', 'bbp_member_forums_favorites_content' );

	/**
	 * Filters the BuddyPress template for a member's favorites screen.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param string $value The BuddyPress template for a member's favorites screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_favorites', 'members/single/plugins' ) );
}

/**
 * Hook bbPress subscriptions template into plugins template.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_screen_subscriptions() {
	add_action( 'bp_template_content', 'bbp_member_forums_subscriptions_content' );

	/**
	 * Filters the BuddyPress template for a member's subscriptions screen.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param string $value The BuddyPress template for a member's subscriptions screen.
	 */
	bp_core_load_template( apply_filters( 'bbp_member_forums_screen_subscriptions', 'members/single/plugins' ) );
}

/** BuddyPress Templates ******************************************************/

/**
 * Get the topics created template part.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_topics_content() {
?>

	<div id="bbpress-forums" class="bbpress-wrapper">

		<?php bbp_get_template_part( 'user', 'topics-created' ); ?>

	</div>

<?php
}

/**
 * Get the topics replied to template part.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_replies_content() {
?>

	<div id="bbpress-forums" class="bbpress-wrapper">

		<?php bbp_get_template_part( 'user', 'replies-created' ); ?>

	</div>

<?php
}

/**
 * Get the topic engagements template part.
 *
 * @since 2.6.0 bbPress (r6320)
 *
 * @return void
 */
function bbp_member_forums_engagements_content() {
?>

	<div id="bbpress-forums" class="bbpress-wrapper">

		<?php bbp_get_template_part( 'user', 'engagements' ); ?>

	</div>

<?php
}

/**
 * Get the topics favorited template part.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_favorites_content() {
?>

	<div id="bbpress-forums" class="bbpress-wrapper">

		<?php bbp_get_template_part( 'user', 'favorites' ); ?>

	</div>

<?php
}

/**
 * Get the topics subscribed template part.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @return void
 */
function bbp_member_forums_subscriptions_content() {
?>

	<div id="bbpress-forums" class="bbpress-wrapper">

		<?php bbp_get_template_part( 'user', 'subscriptions' ); ?>

	</div>

<?php
}

/** Forum Group Root **********************************************************/

/**
 * Clean up the group root setting if the forum is being deleted.
 *
 * @since 2.6.0 bbPress (r6485)
 *
 * @param int $forum_id The forum ID being deleted.
 * @return void
 */
function bbp_maybe_delete_group_forum_root( $forum_id = 0 ) {

	// Bail if no forum ID
	$forum_id = bbp_get_forum_id( $forum_id );
	if ( empty( $forum_id ) ) {
		return;
	}

	// Get the group root
	$group_root = bbp_parse_int( get_option( '_bbp_group_forums_root_id', 0 ) );

	// Delete the group root if the forum just got deleted
	if ( $group_root === $forum_id ) {
		delete_option( '_bbp_group_forums_root_id' );
	}
}

/**
 * Handle the new group forum root creation.
 *
 * @since 2.6.0 bbPress (r6485)
 *
 * @return void
 */
function bbp_maybe_create_group_forum_root() {

	// Bail if no nonce
	if ( empty( $_GET['_wpnonce'] ) || ( empty( $_GET['create'] ) || ( 'bbp-group-forum-root' !== $_GET['create'] ) ) ) {
		return;
	}

	// Bail if user cannot publish forums
	if ( ! current_user_can( 'publish_forums' ) ) {
		return;
	}

	// Bail if nonce check fails
	$nonce = bbp_parse_string( $_GET['_wpnonce'] );
	if ( ! wp_verify_nonce( $nonce, '_bbp_group_forums_root_id' ) ) {
		return;
	}

	// Create new forum
	$forum_id = bbp_insert_forum(
		array( 'post_title' => esc_html__( 'Group Forums', 'bbpress' ) ),
		array( 'forum_type' => 'category' )
	);

	// Update & redirect
	if ( ! empty( $forum_id ) ) {

		// Create
		update_option( '_bbp_group_forums_root_id', $forum_id );

		// Redirect
		bbp_redirect(
			add_query_arg(
				array(
					'page'    => 'bbpress',
					'updated' => true
				),
				admin_url( 'options-general.php' )
			)
		);
	}
}

/** Forum/Group Sync **********************************************************/

/**
 * These functions are used to keep the many-to-many relationships between
 * groups and forums synchronized. Each forum and group stores pointers to each
 * other in their respective meta. This way if a group or forum is deleted
 * their associations can be updated without much effort.
 */

/**
 * Get forum IDs for a group.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $group_id Group ID.
 *
 * @return int[] Forum IDs.
 */
function bbp_get_group_forum_ids( $group_id = 0 ) {

	// Assume no forums
	$forum_ids = array();

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get the forums
	if ( ! empty( $group_id ) ) {
		$forum_ids = groups_get_groupmeta( $group_id, 'forum_id' );
	}

	// Make sure result is an array of ints
	$forum_ids = array_filter( bbp_parse_id_list( $forum_ids ) );

	/**
	 * Filters the forum IDs for a group.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array $forum_ids The forum ids for a group.
	 * @param int $group_id Group ID.
	 */
	$filtered_ids = apply_filters( 'bbp_get_group_forum_ids', $forum_ids, $group_id );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Get group IDs for a forum.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $forum_id Forum ID.
 *
 * @return int[] Group IDs.
 */
function bbp_get_forum_group_ids( $forum_id = 0 ) {

	// Assume no forums
	$group_ids = array();

	// Use current group if none is set
	if ( empty( $forum_id ) ) {
		$forum_id = bbp_get_forum_id();
	}

	// Get the forums
	if ( ! empty( $forum_id ) ) {
		$group_ids = get_post_meta( $forum_id, '_bbp_group_ids', true );
	}

	// Make sure result is an array of ints
	$group_ids = array_filter( bbp_parse_id_list( $group_ids ) );

	/**
	 * Filters the group IDs for a forum.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array $group_ids The group ids for a forum.
	 * @param int $forum_id Forum ID.
	 */
	$filtered_ids = apply_filters( 'bbp_get_forum_group_ids', $group_ids, $forum_id );

	return bbp_parse_filtered_id_list( $group_ids, $filtered_ids );
}

/**
 * Get the group IDs inherited through forum parentage.
 *
 * A group-linked ancestor takes precedence over a different direct group
 * relationship on a child. Moving a forum changes the inherited relationship.
 *
 * @since 2.7.0 bbPress (r8409)
 *
 * @param int $forum_id Forum ID.
 * @return int[] Group IDs.
 */
function bbp_get_forum_inherited_group_ids( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( ! bbp_is_forum( $forum_id ) ) {
		return array();
	}

	foreach ( array_reverse( bbp_get_forum_ancestors( $forum_id ) ) as $candidate_id ) {
		$group_ids = bbp_get_forum_group_ids( $candidate_id );

		if ( ! empty( $group_ids ) ) {
			return $group_ids;
		}
	}

	return bbp_get_forum_group_ids( $forum_id );
}

/**
 * Check whether a forum belongs to a group through its parentage.
 *
 * @since 2.7.0 bbPress (r8409)
 *
 * @param int $forum_id Forum ID.
 * @param int $group_id Group ID. Defaults to the current group.
 * @return bool Whether the forum belongs to the group.
 */
function bbp_is_forum_in_group( $forum_id = 0, $group_id = 0 ) {
	if ( empty( $forum_id ) ) {
		return false;
	}

	$forum_id = bbp_get_forum_id( $forum_id );
	$group_id = empty( $group_id ) ? bp_get_current_group_id() : absint( $group_id );

	return ! empty( $group_id )
		&& in_array( $group_id, bbp_get_forum_inherited_group_ids( $forum_id ), true );
}

/**
 * Get directly attached group forums and their inherited descendants.
 *
 * @since 2.7.0 bbPress (r8409)
 *
 * @param int $group_id Group ID.
 * @return int[] Forum IDs.
 */
function bbp_get_group_forum_ids_with_descendants( $group_id = 0 ) {
	$group_id  = empty( $group_id ) ? bp_get_current_group_id() : $group_id;
	$forum_ids = bbp_get_group_forum_ids( $group_id );

	if ( empty( $forum_ids ) ) {
		return array();
	}

	$descendants = bbp_forum_query_all_descendant_ids( $forum_ids );
	$matched     = array();

	// Prime posts and group metadata before checking each forum's ancestors.
	foreach ( array_chunk( $descendants, 500 ) as $batch ) {
		_prime_post_caches( $batch, false, true );
		update_meta_cache( 'post', $batch );
	}

	foreach ( $descendants as $forum_id ) {
		if ( bbp_is_forum_in_group( $forum_id, $group_id ) ) {
			$matched[] = $forum_id;
		}
	}

	return $matched;
}

/**
 * Return the forum selected by a BuddyPress group forum URL.
 *
 * A route without a forum ID continues to select the group's first forum.
 * A child ID must belong to the group through its forum parentage. The
 * selected forum must be readable by the current user.
 *
 * @since 2.7.0 bbPress (r8409)
 *
 * @param int $group_id Group ID.
 * @return int Forum ID, or 0 for an invalid route.
 */
function bbp_get_group_forum_route_forum_id( $group_id = 0 ) {
	$group_id  = empty( $group_id ) ? bp_get_current_group_id() : $group_id;
	$forum_ids = bbp_get_group_forum_ids( $group_id );
	$root_id   = 0;

	foreach ( $forum_ids as $candidate_id ) {
		if ( bbp_is_forum_in_group( $candidate_id, $group_id ) ) {
			$root_id = $candidate_id;
			break;
		}
	}

	$forum_id = isset( $_GET['bbp_group_forum_id'] )
		? abs( bbp_parse_int( wp_unslash( $_GET['bbp_group_forum_id'] ) ) )
		: $root_id;

	return bbp_is_forum_in_group( $forum_id, $group_id )
		&& ! bbp_is_forum_restricted_for_user( $forum_id, bbp_get_current_user_id() )
		? $forum_id
		: 0;
}

/**
 * Update forum IDs for a group.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int                     $group_id  Group ID.
 * @param array<array-key, mixed> $forum_ids Forum IDs.
 *
 * @return int|bool Update result.
 */
function bbp_update_group_forum_ids( $group_id = 0, $forum_ids = array() ) {

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Trim out any empties
	$forum_ids = array_filter( bbp_parse_id_list( $forum_ids ) );

	// Get the forums
	return groups_update_groupmeta( $group_id, 'forum_id', $forum_ids );
}

/**
 * Update group IDs for a forum.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int                     $forum_id  Forum ID.
 * @param array<array-key, mixed> $group_ids Group IDs.
 *
 * @return int|bool Update result.
 */
function bbp_update_forum_group_ids( $forum_id = 0, $group_ids = array() ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Trim out any empties
	$group_ids = array_filter( bbp_parse_id_list( $group_ids ) );

	// Get the forums
	return update_post_meta( $forum_id, '_bbp_group_ids', $group_ids );
}

/**
 * Add a group to a forum.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $forum_id Forum ID.
 * @param int $group_id Group ID.
 *
 * @return int|bool|null Update result, or null when the relationship already exists.
 */
function bbp_add_group_id_to_forum( $forum_id = 0, $group_id = 0 ) {

	// Validate forum_id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get current group IDs
	$group_ids = bbp_get_forum_group_ids( $forum_id );

	// Maybe update the groups forums
	if ( ! in_array( $group_id, $group_ids, true ) ) {
		$group_ids[] = $group_id;
		return bbp_update_forum_group_ids( $forum_id, $group_ids );
	}

	return null;
}

/**
 * Add a forum to a group.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $group_id Group ID.
 * @param int $forum_id Forum ID.
 *
 * @return int|bool|null Update result, or null when the relationship already exists.
 */
function bbp_add_forum_id_to_group( $group_id = 0, $forum_id = 0 ) {

	// Validate forum_id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get current group IDs
	$forum_ids = bbp_get_group_forum_ids( $group_id );

	// Maybe update the groups forums
	if ( ! in_array( $forum_id, $forum_ids, true ) ) {
		$forum_ids[] = $forum_id;
		return bbp_update_group_forum_ids( $group_id, $forum_ids );
	}

	return null;
}

/**
 * Remove a group from a forum.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $forum_id Forum ID.
 * @param int $group_id Group ID.
 *
 * @return int|bool|null Update result, or null when the relationship does not exist.
 */
function bbp_remove_group_id_from_forum( $forum_id = 0, $group_id = 0 ) {

	// Validate forum_id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get current group IDs
	$group_ids = bbp_get_forum_group_ids( $forum_id );

	// Maybe update the groups forums
	if ( in_array( $group_id, $group_ids, true ) ) {
		$group_ids = array_diff( array_values( $group_ids ), (array) $group_id );
		return bbp_update_forum_group_ids( $forum_id, $group_ids );
	}

	return null;
}

/**
 * Remove a forum from a group.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $group_id Group ID.
 * @param int $forum_id Forum ID.
 *
 * @return int|bool|null Update result, or null when the relationship does not exist.
 */
function bbp_remove_forum_id_from_group( $group_id = 0, $forum_id = 0 ) {

	// Validate forum_id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get current group IDs
	$forum_ids = bbp_get_group_forum_ids( $group_id );

	// Maybe update the groups forums
	if ( in_array( $forum_id, $forum_ids, true ) ) {
		$forum_ids = array_diff( array_values( $forum_ids ), (array) $forum_id );
		return bbp_update_group_forum_ids( $group_id, $forum_ids );
	}

	return null;
}

/**
 * Remove a group ID from all associated forums.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $group_id Group ID.
 * @return void
 */
function bbp_remove_group_id_from_all_forums( $group_id = 0 ) {

	// Use current group if none is set
	if ( empty( $group_id ) ) {
		$group_id = bp_get_current_group_id();
	}

	// Get current group IDs
	$forum_ids = bbp_get_group_forum_ids( $group_id );

	// Loop through forums and remove this group from each one
	foreach ( $forum_ids as $forum_id ) {
		bbp_remove_group_id_from_forum( $forum_id, $group_id );
	}
}

/**
 * Remove a forum ID from all associated groups.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @param int $forum_id Forum ID.
 * @return void
 */
function bbp_remove_forum_id_from_all_groups( $forum_id = 0 ) {

	// Validate
	$forum_id  = bbp_get_forum_id( $forum_id );
	$group_ids = bbp_get_forum_group_ids( $forum_id );

	// Loop through groups and remove this forum from each one
	foreach ( $group_ids as $group_id ) {
		bbp_remove_forum_id_from_group( $group_id, $forum_id );
	}
}

/**
 * Return true if a forum is a group forum.
 *
 * @since 2.3.0 bbPress (r4572)
 *
 * @param int $forum_id Forum id.
 *
 * @return bool True if it is a group forum, false if not.
 */
function bbp_is_forum_group_forum( $forum_id = 0 ) {

	// Validate
	$forum_id  = bbp_get_forum_id( $forum_id );

	// Check for group ID's
	$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

	// Check if the forum has groups
	$retval    = (bool) ! empty( $group_ids );

	/**
	 * Filters whether a forum belongs to a BuddyPress group.
	 *
	 * @since 2.3.0 bbPress (r4572)
	 *
	 * @param bool $retval True if it is a group forum, false if not.
	 * @param int $forum_id Forum id.
	 * @param array<array-key, int> $group_ids BuddyPress group IDs.
	 */
	return (bool) apply_filters( 'bbp_is_forum_group_forum', $retval, $forum_id, $group_ids );
}

/** Group Topic Routing ******************************************************/

/**
 * Return whether the current group route identifies a pending topic by ID.
 *
 * @since 2.6.20 bbPress (r7878)
 *
 * @return bool Whether this is a pending group topic route.
 */
function bbp_is_group_pending_topic() {
	return bp_is_group()
		&& bp_is_current_action( 'forum' )
		&& bp_is_action_variable( 'topic', 0 )
		&& bp_is_action_variable( bbp_get_pending_status_id(), 1 )
		&& isset( $_GET['bbp_topic_id'] );
}

/**
 * Return the readable pending topic ID from the current group route.
 *
 * @since 2.6.20 bbPress (r7878)
 *
 * @return int Pending topic ID, or 0 when the route is invalid or unreadable.
 */
function bbp_get_group_pending_topic_id() {

	// Bail if this is not a pending group topic route.
	if ( ! bbp_is_group_pending_topic() ) {
		return 0;
	}

	$topic_id  = abs( bbp_parse_int( wp_unslash( $_GET['bbp_topic_id'] ) ) );
	$forum_id  = bbp_get_topic_forum_id( $topic_id );
	$route_id  = bbp_get_group_forum_route_forum_id();

	// Topic must be pending, belong to this group, and be readable.
	if ( ! bbp_is_topic_pending( $topic_id )
		|| ( $forum_id !== $route_id )
		|| ! current_user_can( 'read_forum', $forum_id )
		|| ! current_user_can( 'read_topic', $topic_id )
	) {
		$topic_id = 0;
	}

	/**
	 * Filters the pending topic ID for a BuddyPress group.
	 *
	 * @since 2.6.20 bbPress (r7878)
	 *
	 * @param int $topic_id The pending topic ID for a BuddyPress group.
	 */
	return (int) apply_filters( 'bbp_get_group_pending_topic_id', $topic_id );
}

/*** Group Member Status ******************************************************/

/**
 * Is the current user an admin of the current group.
 *
 * @since 2.3.0 bbPress (r4633)
 *
 * @return bool If current user is an admin of the current group.
 */
function bbp_group_is_admin() {

	// Bail if user is not logged in or not looking at a group
	if ( ! is_user_logged_in() || ! bp_is_group() ) {
		return false;
	}

	$user = wp_get_current_user();

	// Set the global if not set
	if ( ! isset( $user->is_group_admin ) ) {
		$user->is_group_admin = (bool) groups_is_user_admin( bp_loggedin_user_id(), bp_get_current_group_id() );
	}

	// Return the value
	return (bool) $user->is_group_admin;
}

/**
 * Is the current user a moderator of the current group.
 *
 * @since 2.3.0 bbPress (r4633)
 *
 * @return bool If current user is a moderator of the current group.
 */
function bbp_group_is_mod() {

	// Bail if user is not logged in or not looking at a group
	if ( ! is_user_logged_in() || ! bp_is_group() ) {
		return false;
	}

	$user = wp_get_current_user();

	// Set the global if not set
	if ( ! isset( $user->is_group_mod ) ) {
		$user->is_group_mod = (bool) groups_is_user_mod( bp_loggedin_user_id(), bp_get_current_group_id() );
	}

	// Return the value
	return (bool) $user->is_group_mod;
}

/**
 * Is the current user a member of the current group.
 *
 * @since 2.3.0 bbPress (r4633)
 *
 * @return bool If current user is a member of the current group.
 */
function bbp_group_is_member() {

	// Bail if user is not logged in or not looking at a group
	if ( ! is_user_logged_in() || ! bp_is_group() ) {
		return false;
	}

	$user = wp_get_current_user();

	// Set the global if not set
	if ( ! isset( $user->is_group_member ) ) {
		$user->is_group_member = (bool) groups_is_user_member( bp_loggedin_user_id(), bp_get_current_group_id() );
	}

	// Return the value
	return (bool) $user->is_group_member;
}

/**
 * Is the current user banned from the current group.
 *
 * @since 2.3.0 bbPress (r4633)
 *
 * @return bool If current user is banned from the current group.
 */
function bbp_group_is_banned() {

	// Bail if user is not logged in or not looking at a group
	if ( ! is_user_logged_in() || ! bp_is_group() ) {
		return false;
	}

	$user = wp_get_current_user();

	// Set the global if not set
	if ( ! isset( $user->is_group_banned ) ) {
		$user->is_group_banned = (bool) groups_is_user_banned( bp_loggedin_user_id(), bp_get_current_group_id() );
	}

	// Return the value
	return (bool) $user->is_group_banned;
}

/**
 * Is the current user the creator of the current group.
 *
 * @since 2.3.0 bbPress (r4633)
 *
 * @return bool If current user the creator of the current group.
 */
function bbp_group_is_creator() {

	// Bail if user is not logged in or not looking at a group
	if ( ! is_user_logged_in() || ! bp_is_group() ) {
		return false;
	}

	$user = wp_get_current_user();

	// Set the global if not set
	if ( ! isset( $user->is_group_creator ) ) {
		$user->is_group_creator = (bool) groups_is_user_creator( bp_loggedin_user_id(), bp_get_current_group_id() );
	}

	// Return the value
	return (bool) $user->is_group_creator;
}

/* BuddyPress Activity Action Callbacks ***************************************/

/**
 * Return an array of allowed activity actions.
 *
 * @since 2.6.0 bbPress (r6370)
 *
 * @return array<string, mixed>
 */
function bbp_get_activity_actions() {

	// Define activity actions with proper translation support
	$actions = array(

		'topic' =>
		/* translators: 1: User linked profile, 2: Topic linked title, 3: Forum linked title */
		esc_html__( '%1$s started the topic %2$s in the forum %3$s', 'bbpress' ),

		'reply' =>
		/* translators: 1: User linked profile, 2: Topic linked title, 3: Forum linked title */
		esc_html__( '%1$s replied to the topic %2$s in the forum %3$s', 'bbpress' )
	);

	/**
	 * Filters an array of allowed activity actions.
	 *
	 * @since 2.6.0 bbPress (r6370)
	 *
	 * @param array<string, string> $actions An array of allowed activity actions.
	 */
	return (array) apply_filters( 'bbp_get_activity_actions', $actions );
}

/**
 * Generic function to format the dynamic BuddyPress activity action for new
 * topics/replies.
 *
 * @since 2.6.0 bbPress (r6370)
 *
 * @param string                              $type     The type of post. Expects `topic` or `reply`.
 * @param string                              $action   The current action string.
 * @param BP_Activity_Activity|stdClass|false $activity The BuddyPress activity object.
 *
 * @return string The formatted activity action.
 */
function bbp_format_activity_action_new_post( $type = '', $action = '', $activity = false ) {

	// Get actions
	$actions = bbp_get_activity_actions();

	// Bail early if we don't have a valid type
	if ( ! in_array( $type, array_keys( $actions ), true ) ) {
		return $action;
	}

	// Bail if intercepted
	// phpcs:ignore PHPCompatibility.FunctionUse.ArgumentFunctionsReportCurrentValue.NeedsInspection
	$intercept = bbp_maybe_intercept( __FUNCTION__, func_get_args() );
	if ( bbp_is_intercepted( $intercept ) ) {
		return bbp_parse_string( $intercept );
	}
	if ( ! is_object( $activity ) ) {
		return $action;
	}
	$secondary_item_id = bbp_parse_int( $activity->secondary_item_id );

	// Groups component
	if ( 'groups' === $activity->component ) {
		$group_id = bbp_parse_int( $activity->item_id );
		$post_id  = $secondary_item_id;

		// Bail if this activity does not reference its expected public post type
		$is_expected_type = ( 'topic' === $type )
			? bbp_is_topic( $post_id )
			: bbp_is_reply( $post_id );
		if ( ! $is_expected_type || ! bbp_is_forum_activity_public( $post_id ) ) {
			return $action;
		}

		if ( 'topic' === $type ) {
			$topic_id = bbp_get_topic_id( $post_id );
			$forum_id = bbp_get_topic_forum_id( $topic_id );
		} else {
			$topic_id = bbp_get_reply_topic_id( $post_id );
			$forum_id = bbp_get_topic_forum_id( $topic_id );
		}

		// Bail if the post is unrelated to this group or unreadable by the viewer
		if ( ! bbp_is_forum_in_group( $forum_id, $group_id ) || bbp_is_forum_restricted_for_user( $forum_id, bbp_get_current_user_id() ) ) {
			return $action;
		}

	// General component (bbpress/forums/other)
	// phpcs:ignore Universal.ControlStructures.DisallowLonelyIf.Found
	} else {
		if ( 'topic' === $type ) {
			$topic_id = bbp_get_topic_id( $activity->item_id );
			$forum_id = bbp_get_forum_id( $secondary_item_id );
		} else {
			$topic_id = bbp_get_topic_id( $secondary_item_id );
			$forum_id = bbp_get_topic_forum_id( $topic_id );
		}
	}

	// User link for topic author
	$user_id   = bbp_parse_int( $activity->user_id );
	$user_link = bbp_get_user_profile_link( $user_id );

	// Topic link
	$topic_permalink = bbp_get_topic_permalink( $topic_id );
	$topic_title     = bbp_get_topic_title( $topic_id );
	$topic_link      = '<a href="' . esc_url( $topic_permalink ) . '">' . esc_html( $topic_title ) . '</a>';

	// Forum link
	$forum_permalink = bbp_get_forum_permalink( $forum_id );
	$forum_title     = bbp_get_forum_title( $forum_id );
	$forum_link      = '<a href="' . esc_url( $forum_permalink ) . '">' . esc_html( $forum_title ) . '</a>';

	// Format
	$format          = bbp_parse_string( $actions[ $type ] );
	$activity_action = sprintf( $format, $user_link, $topic_link, $forum_link );

	/**
	 * Filters the formatted activity action new activity string.
	 *
	 * @since 2.6.0 bbPress (r6370)
	 *
	 * @param string $activity_action Activity action string value.
	 * @param string $type            The type of post. Expects `topic` or `reply`.
	 * @param string $action          The current action string.
	 * @param object $activity        The BuddyPress activity object.
	 */
	$activity_action = apply_filters( 'bbp_format_activity_action_new_post', $activity_action, $type, $action, $activity );

	return bbp_parse_string( $activity_action );
}

/**
 * Formats the dynamic BuddyPress activity action for new topics.
 *
 * @since 2.6.0 bbPress (r6370)
 *
 * @param string                        $action   The current action string.
 * @param BP_Activity_Activity|stdClass $activity The BuddyPress activity object.
 *
 * @return string The formatted activity action.
 */
function bbp_format_activity_action_new_topic( $action, $activity ) {
	$action = bbp_format_activity_action_new_post( bbp_get_topic_post_type(), $action, $activity );

	/**
	 * Filters the formatted activity action new topic string.
	 *
	 * @since 2.6.0 bbPress (r6370)
	 *
	 * @param string $action   Activity action string value
	 * @param object $activity Activity item object
	 */
	return apply_filters( 'bbp_format_activity_action_new_topic', $action, $activity );
}

/**
 * Formats the dynamic BuddyPress activity action for new replies.
 *
 * @since 2.6.0 bbPress (r6370)
 *
 * @param string                        $action   The current action string.
 * @param BP_Activity_Activity|stdClass $activity The BuddyPress activity object.
 *
 * @return string The formatted activity action
 */
function bbp_format_activity_action_new_reply( $action, $activity ) {
	$action = bbp_format_activity_action_new_post( bbp_get_reply_post_type(), $action, $activity );

	/**
	 * Filters the formatted activity action new reply string.
	 *
	 * @since 2.6.0 bbPress (r6370)
	 *
	 * @param string $action   Activity action string value
	 * @param object $activity Activity item object
	 */
	return apply_filters( 'bbp_format_activity_action_new_reply', $action, $activity );
}
