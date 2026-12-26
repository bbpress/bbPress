<?php

/**
 * bbPress BuddyPress Notifications.
 *
 * @package bbPress
 * @subpackage BuddyPress
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

// Hooks
add_filter( 'bp_notifications_get_registered_components', 'bbp_filter_notifications_get_registered_components', 10 );
add_filter( 'bp_notifications_get_notifications_for_user', 'bbp_format_buddypress_notifications', 10, 8 );
add_action( 'bbp_new_reply', 'bbp_buddypress_add_notification', 10, 7 );
add_action( 'bbp_get_request', 'bbp_buddypress_mark_notifications', 1 );

/** BuddyPress Helpers ********************************************************/

/**
 * Filter registered notifications components, and add 'forums' to the queried
 * 'component_name' array.
 *
 * @since 2.6.0 bbPress (r5232)
 *
 * @see BP_Notifications_Notification::get()
 * @param array<int, string> $component_names Registered notification component names.
 * @return array<int, string>
 */
function bbp_filter_notifications_get_registered_components( $component_names = array() ) {

	// Force $component_names to be an array
	if ( ! is_array( $component_names ) ) {
		$component_names = array();
	}

	// Add 'forums' component to registered components array
	array_push( $component_names, bbp_get_component_name() );

	// Return component's with 'forums' appended
	return $component_names;
}

/**
 * Filter users by current access to a reply notification.
 *
 * @since 2.6.26 bbPress (r8824)
 * @access private
 *
 * @param int[] $user_ids Recipient or viewer IDs.
 * @param int   $reply_id Reply ID.
 * @param int   $topic_id Topic ID.
 * @return array<array-key, int|string> Users who can read this reply.
 */
function bbp_buddypress_filter_reply_notification_user_ids( $user_ids, $reply_id, $topic_id ) {
	$user_ids = array_filter( $user_ids );

	// Don't let a missing ID fall back to the current reply or topic
	if ( empty( $user_ids ) || empty( $reply_id ) || empty( $topic_id ) ) {
		return array();
	}

	if ( ! bbp_is_reply_public( $reply_id ) || ! bbp_is_topic_public( $topic_id ) ) {
		return array();
	}

	// Use the current parent forum, even if the topic has moved
	$forum_id = bbp_get_topic_forum_id( $topic_id );
	if ( ! bbp_is_forum( $forum_id ) ) {
		return array();
	}

	// Share the subscription mailer's permission and group membership checks
	return bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id, $reply_id );
}

/**
 * Get the recipient of a stored BuddyPress notification.
 *
 * @since 2.6.26 bbPress (r8824)
 * @access private
 *
 * @param int|string $id Notification ID.
 * @return int Recipient ID, or zero if unavailable.
 */
function bbp_buddypress_get_notification_user_id( $id ) {

	// Older BuddyPress versions pass grouped notification IDs as decimal strings
	$notification_id = (int) $id;
	$id_string       = (string) $notification_id;
	if ( ( $notification_id < 1 ) || ( $id_string !== (string) $id ) ) {
		return 0;
	}

	// The notifications screen already has the current row
	$loop = buddypress()->notifications->query_loop ?? null;
	if ( ( $loop instanceof BP_Notifications_Template ) && $loop->in_the_loop ) {
		$row_id  = $loop->notification->id ?? 0;
		$user_id = $loop->notification->user_id ?? null;

		if ( ( $notification_id === $row_id ) && is_int( $user_id ) ) {
			return $user_id;
		}
	}

	// Reuse the viewer's grouped toolbar notifications
	$viewer_id = get_current_user_id();
	if ( $viewer_id && function_exists( 'bp_notifications_get_grouped_notifications_for_user' ) ) {
		foreach ( bp_notifications_get_grouped_notifications_for_user( $viewer_id ) as $row ) {
			if ( ! ( $row instanceof stdClass ) || ! isset( $row->id, $row->user_id ) ) {
				continue;
			}

			// Match either database representation without a loose comparison
			if ( ( $row->id !== $notification_id ) && ( $row->id !== $id_string ) ) {
				continue;
			}

			if ( is_int( $row->user_id ) ) {
				return $row->user_id;
			}

			// Only accept strings that convert to an integer without losing digits
			if ( is_string( $row->user_id ) ) {
				$user_id = (int) $row->user_id;

				if ( ( $user_id > 0 ) && ( (string) $user_id === $row->user_id ) ) {
					return $user_id;
				}
			}
		}
	}

	// Look up the recipient if neither the active row nor a group matched
	return (int) bp_notifications_get_notification( $notification_id )->user_id;
}

/**
 * Format the BuddyBar/Toolbar notifications.
 *
 * @since 2.5.0 bbPress (r5155)
 *
 * @package bbPress
 *
 * @param string          $content               Component action. Deprecated. Do not do checks against this! Use
 *                                               the 6th parameter instead - $component_action_name.
 * @param int|string      $item_id               Notification item ID.
 * @param int|string      $secondary_item_id     Notification secondary item ID.
 * @param int|string|null $action_item_count     Number of notifications with the same action, or null if unknown.
 * @param string          $format                Format of return. Either 'string' or 'object'.
 * @param string          $component_action_name Canonical notification action.
 * @param string          $component_name        Notification component ID.
 * @param int|string      $id                    Notification ID.
 * @return string|array<string, mixed> Notification markup or BuddyBar data.
 */
function bbp_format_buddypress_notifications( $content, $item_id, $secondary_item_id, $action_item_count, $format, $component_action_name, $component_name, $id ) {

	// Bail if not the notification action we are looking for
	if ( 0 !== strpos( $component_action_name, 'bbp_new_reply' ) ) {
		return $content;
	}

	// A saved notification can outlive access to the discussion
	$reply_id  = (int) $item_id;
	$topic_id  = bbp_get_reply_topic_id( $reply_id );
	$viewer_id = get_current_user_id();
	$can_view  = (bool) bbp_buddypress_filter_reply_notification_user_ids( array( $viewer_id ), $reply_id, $topic_id );

	// BuddyPress can also format another user's notifications
	if ( $can_view && ! empty( $id ) ) {
		$recipient_id = bbp_buddypress_get_notification_user_id( $id );

		if ( $viewer_id !== $recipient_id ) {
			$can_view = (bool) bbp_buddypress_filter_reply_notification_user_ids( array( $recipient_id ), $reply_id, $topic_id );
		}
	}

	if ( ! $can_view ) {
		$text = esc_html__( 'This notification is no longer available.', 'bbpress' );

		return ( 'string' === $format ) ? $text : array(
			'text' => $text,
			'link' => ''
		);
	}

	// New reply notifications
	$topic_title = bbp_get_topic_title( $topic_id );
	$topic_link  = wp_nonce_url(
		add_query_arg(
			array(
				'action'   => 'bbp_mark_read',
				'topic_id' => $topic_id
			),
			bbp_get_reply_url( $reply_id )
		),
		'bbp_mark_topic_' . $topic_id
	);

	// Default to one notification when the count is unknown
	$action_item_count = (int) ( $action_item_count ?? 1 );

	// Multiple replies
	if ( $action_item_count > 1 ) {
		$filter = 'bbp_multiple_new_subscription_notification';
		$text = sprintf(
			esc_html(
				/* translators: 1: Number of replies, 2: Topic title */
				_n(
					'You have %1$d new reply to %2$s',
					'You have %1$d new replies to %2$s',
					$action_item_count,
					'bbpress'
				)
			),
			$action_item_count,
			$topic_title
		);

	// Single reply
	} else {
		$filter = 'bbp_single_new_subscription_notification';

		if ( ! empty( $secondary_item_id ) ) {
			$text = sprintf(
				/* translators: 1: Number of replies, 2: Topic title, 3: Reply author name */
				esc_html__( 'You have %1$d new reply to %2$s from %3$s', 'bbpress' ),
				$action_item_count,
				$topic_title,
				bp_core_get_user_displayname( (int) $secondary_item_id )
			);
		} else {
			$text = sprintf(
				/* translators: 1: Number of replies, 2: Topic title */
				esc_html__( 'You have %1$d new reply to %2$s', 'bbpress' ),
				$action_item_count,
				$topic_title
			);
		}
	}

	// WordPress Toolbar
	if ( 'string' === $format ) {
		$value = '<a href="' . esc_url( $topic_link ) . '" title="' . esc_attr__( 'Topic Replies', 'bbpress' ) . '">' . esc_html( $text ) . '</a>';

	// Deprecated BuddyBar
	} else {
		$value = array(
			'text' => $text,
			'link' => $topic_link
		);
	}

	// Filter the return value
	/**
	 * Filters the formatted BuddyPress subscription notification.
	 *
	 * The hook name is `bbp_multiple_new_subscription_notification` for more
	 * than one reply, or `bbp_single_new_subscription_notification` otherwise.
	 *
	 * @since 2.5.0 bbPress (r5155)
	 *
	 * @param string|array<string, string> $value Notification text or BuddyBar data.
	 * @param int $action_item_count Number of new replies.
	 * @param string $text Notification text.
	 * @param string $topic_link URL of the topic.
	 */
	$retval = apply_filters( $filter, $value, $action_item_count, $text, $topic_link );

	/**
	 * Fires while formatting bbPress notifications for BuddyPress.
	 *
	 * @since 2.5.0 bbPress (r5155)
	 *
	 * @param string $component_action_name The component action name.
	 * @param int|string $item_id The item ID.
	 * @param int|string $secondary_item_id The secondary item ID.
	 * @param int $action_item_count The action item count.
	 * @param string $format The format.
	 * @param string $component_action_name_again The component action name, repeated for compatibility.
	 * @param string $component_name The component name.
	 * @param int|string $id The notification ID.
	 */
	do_action( 'bbp_format_buddypress_notifications', $component_action_name, $item_id, $secondary_item_id, $action_item_count, $format, $component_action_name, $component_name, $id );

	// Return
	return $retval;
}

/**
 * Hooked into the new reply function, this notification action is responsible
 * for notifying topic and hierarchical reply authors of topic replies.
 *
 * @since 2.5.0 bbPress (r5155)
 *
 * @param int                  $reply_id       Reply ID.
 * @param int                  $topic_id       Topic ID.
 * @param int                  $forum_id       Unused forum ID.
 * @param array<string, mixed> $anonymous_data Unused anonymous poster data.
 * @param int                  $author_id      Reply author ID.
 * @param bool                 $is_edit        Whether this is an edit action.
 * @param int                  $reply_to       Parent reply ID.
 * @return void
 */
function bbp_buddypress_add_notification( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0, $is_edit = false, $reply_to = 0 ) {

	// Bail if somehow this is hooked to an edit action
	if ( ! empty( $is_edit ) ) {
		return;
	}

	// Only notify authors of the published reply's own topic
	$parent_id = bbp_get_reply_topic_id( $reply_id );
	if ( ( $parent_id !== (int) $topic_id ) || ! bbp_is_reply_published( $reply_id ) ) {
		return;
	}

	$reply = bbp_get_post_by_id( $reply_id );
	if ( ! $reply instanceof WP_Post ) {
		return;
	}

	// The topic and parent reply can have the same author
	$recipients = array( bbp_get_topic_author_id( $topic_id ) );

	if ( ! empty( $reply_to ) ) {
		$recipients[] = bbp_get_topic_author_id( $reply_to );
	}

	// Exclude the new reply author and filter the remaining recipients together
	$recipients = array_unique( $recipients );
	$recipients = array_diff( $recipients, array( $author_id ) );
	$recipients = bbp_buddypress_filter_reply_notification_user_ids( $recipients, $reply_id, $topic_id );

	if ( empty( $recipients ) ) {
		return;
	}

	$args = array(
		'item_id'           => $reply_id,
		'secondary_item_id' => $author_id,
		'component_name'    => bbp_get_component_name(),
		'component_action'  => 'bbp_new_reply_' . $topic_id,
		'date_notified'     => $reply->post_date,
	);

	foreach ( $recipients as $user_id ) {
		$args['user_id'] = $user_id;

		bp_notifications_add_notification( $args );
	}
}

/**
 * Mark notifications as read when reading a topic.
 *
 * @since 2.5.0 bbPress (r5155)
 *
 * @param string $action Requested notification action.
 * @return void
 */
function bbp_buddypress_mark_notifications( $action = '' ) {

	// Bail if no topic ID is passed
	if ( empty( $_GET['topic_id'] ) ) {
		return;
	}

	// Bail if action is not for this function
	if ( 'bbp_mark_read' !== $action ) {
		return;
	}

	// Get required data
	$user_id  = bp_loggedin_user_id();
	$topic_id = abs( bbp_parse_int( $_GET['topic_id'] ) );

	// By default, Redirect to this topic ID
	$redirect_id = $topic_id;

	// Check nonce
	if ( ! bbp_verify_nonce_request( 'bbp_mark_topic_' . $topic_id ) ) {
		bbp_add_error( 'bbp_notification_topic_id', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );

	// Check current user's ability to edit the user
	} elseif ( ! current_user_can( 'edit_user', $user_id ) ) {
		bbp_add_error( 'bbp_notification_permission', __( '<strong>Error</strong>: You do not have permission to mark notifications for that user.', 'bbpress' ) );
	}

	// Bail if we have errors
	if ( ! bbp_has_errors() ) {

		// Default to nothing marked
		$reply_marked = $topic_marked = $marked = false;

		// Get these once
		$post_type = bbp_get_reply_post_type();
		$component = bbp_get_component_name();
		$c_action  = 'bbp_new_reply_' . $topic_id;

		// Get all reply IDs for the topic
		$replies   = bbp_get_all_child_ids( $topic_id, $post_type );

		// If topic has replies
		if ( ! empty( $replies ) ) {

			// Loop through each reply and attempt to mark it
			foreach ( $replies as $reply_id ) {

				// Attempt to clear notification for this user & reply ID
				$reply_marked = bp_notifications_mark_notifications_by_item_id( $user_id, $reply_id, $component, $c_action );

				// If marked, redirect to this reply ID
				if ( ! empty( $reply_marked ) ) {
					$redirect_id = $reply_id;
				}
			}
		}

		// Attempt to clear notifications for this user & topic
		$topic_marked = bp_notifications_mark_notifications_by_type( $user_id, $component, $c_action );

		// Maybe combine updated/marked rows
		if ( is_numeric( $topic_marked ) || is_numeric( $reply_marked ) ) {
			$marked = (int) $topic_marked + (int) $reply_marked;
		}

		// Do additional subscriptions actions
		/**
		 * Fires after BuddyPress notifications are marked read or unread.
		 *
		 * @since 2.5.0 bbPress (r5192)
		 *
		 * @param int|false $marked   Number marked, or false when none were marked.
		 * @param int       $user_id  The user ID.
		 * @param int       $topic_id The topic ID.
		 * @param string    $action   The action.
		 */
		do_action( 'bbp_notifications_handler', $marked, $user_id, $topic_id, $action );
	}

	// Redirect to the topic
	$redirect = bbp_get_reply_url( $redirect_id );

	// Redirect
	bbp_redirect( $redirect );
}
