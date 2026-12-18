<?php

/**
 * bbPress Mail Functions
 *
 * @package bbPress
 * @subpackage Mail
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Addresses and Headers *****************************************************/

/**
 * Get the "Do Not Reply" email address to use when sending subscription emails.
 *
 * We make some educated guesses here based on the home URL. Filters are
 * available to customize this address further. In the future, we may consider
 * using `admin_email` instead, though this is not normally publicized.
 *
 * Use the parsed home URL host to preserve mapped domains without including
 * paths or relying on a request-supplied server name.
 *
 * @since 2.6.0 bbPress (r5409)
 *
 * @see  wp_mail
 * @see  wp_notify_postauthor
 * @link https://bbpress.trac.wordpress.org/ticket/2618
 *
 * @return string
 */
function bbp_get_do_not_reply_address() {
	$sitename = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( empty( $sitename ) ) {
		$sitename = wp_parse_url( site_url(), PHP_URL_HOST );
	}
	$sitename = strtolower( (string) $sitename );
	if ( substr( $sitename, 0, 4 ) === 'www.' ) {
		$sitename = substr( $sitename, 4 );
	}

	// Filter & return
	return apply_filters( 'bbp_get_do_not_reply_address', 'noreply@' . $sitename );
}

/**
 * Return an array of user email addresses from an array of user IDs
 *
 * @since 2.6.0 bbPress (r6725)
 *
 * @param array $user_ids
 * @return array
 */
function bbp_get_email_addresses_from_user_ids( $user_ids = array() ) {

	// Default return value
	$retval = array();

	// Maximum number of users to get per database query
	$limit = apply_filters( 'bbp_get_users_chunk_limit', 100 );

	// Only do the work if there are user IDs to query for
	if ( ! empty( $user_ids ) ) {

		// Get total number of sets
		$steps = ceil( count( $user_ids ) / $limit );
		$range = array_map( 'intval', range( 1, $steps ) );

		// Loop through users
		foreach ( $range as $loop ) {

			// Initial loop has no offset
			$offset = $limit * ( $loop - 1 );

			// Calculate user IDs to include
			$loop_ids = array_slice( $user_ids, $offset, $limit );

			// Skip if something went wrong
			if ( empty( $loop_ids ) ) {
				continue;
			}

			// Call get_users() in a way that users are cached
			$loop_users = get_users(
				array(
					'blog_id' => 0,
					'fields'  => 'all_with_meta',
					'include' => $loop_ids
				)
			);

			// Pluck emails from users
			$loop_emails = wp_list_pluck( $loop_users, 'user_email' );

			// Clean-up memory, for big user sets
			unset( $loop_users );

			// Merge users into return value
			if ( ! empty( $loop_emails ) ) {
				$retval = array_merge( $retval, $loop_emails );
			}
		}

		// No duplicates
		$retval = bbp_get_unique_array_values( $retval );
	}

	// Filter & return
	return apply_filters( 'bbp_get_email_addresses_from_user_ids', $retval, $user_ids, $limit );
}

/**
 * Split mail headers into lines using the same rules as wp_mail().
 *
 * @since 2.6.24 bbPress (r8786)
 * @access private
 *
 * @param mixed $headers String or array of mail headers.
 * @return array<array-key, string>|false Header lines, or false for malformed headers.
 */
function bbp_parse_mail_headers( $headers ) {
	if ( '' === $headers ) {
		return array();
	}

	if ( is_string( $headers ) ) {
		$headers = explode( "\n", str_replace( "\r\n", "\n", $headers ) );
	}

	if ( ! is_array( $headers ) ) {
		return false;
	}

	$parsed = array();
	foreach ( $headers as $key => $header ) {
		if ( ! is_string( $header ) ) {
			return false;
		}
		$parsed[ $key ] = $header;
	}

	return $parsed;
}

/**
 * Return the string used for the bbPress specific X-header.
 *
 * @since 2.6.0 bbPress (r6919)
 *
 * @return string
 */
function bbp_get_email_header() {
	return apply_filters( 'bbp_get_email_header', 'X-bbPress: ' . bbp_get_version() );
}

/** Deferred Notifications ****************************************************/

/**
 * Return post statuses that defer subscription notifications.
 *
 * @since 2.6.20 bbPress (r7900)
 *
 * @return array Post statuses that defer subscription notifications.
 */
function bbp_get_deferred_subscription_statuses() {
	$statuses = array(
		bbp_get_pending_status_id(),
		bbp_get_spam_status_id()
	);

	// Filter & return.
	return (array) apply_filters( 'bbp_get_deferred_subscription_statuses', $statuses );
}

/**
 * Mark a subscription notification for later delivery.
 *
 * New topics and replies may initially be held for moderation or marked as
 * spam. Remember those posts so their subscription notifications can be sent
 * if they are later approved or unspammed.
 *
 * @since 2.6.20 bbPress (r7900)
 *
 * @param int $post_id Topic or reply ID.
 * @return bool True when a notification was deferred, false otherwise.
 */
function bbp_defer_subscription_notification( $post_id = 0 ) {
	$post_id = absint( $post_id );
	$status  = get_post_status( $post_id );
	$defer   = in_array( $status, bbp_get_deferred_subscription_statuses(), true );

	if ( bbp_is_topic( $post_id ) ) {
		$hook     = 'bbp_new_topic';
		$notifier = 'bbp_notify_forum_subscribers';
	} elseif ( bbp_is_reply( $post_id ) ) {
		$hook     = 'bbp_new_reply';
		$notifier = 'bbp_notify_topic_subscribers';
	} else {
		return false;
	}

	// Preserve the established way to disable subscription notifications.
	if ( ! bbp_is_subscriptions_active() || ( false === has_action( $hook, $notifier ) ) || empty( $defer ) ) {
		return false;
	}

	if ( metadata_exists( 'post', $post_id, '_bbp_subscription_notification_pending' ) ) {
		return true;
	}

	return (bool) add_post_meta( $post_id, '_bbp_subscription_notification_pending', 1, true );
}

/**
 * Send a deferred forum subscription notification when a topic becomes public.
 *
 * The pending marker is atomically claimed before notification callbacks run,
 * so repeated or concurrent status transitions cannot send the same
 * notification again.
 *
 * @since 2.6.20 bbPress (r7900)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post $post       Post object.
 * @return bool True when the deferred publication action ran, false otherwise.
 */
function bbp_notify_forum_subscribers_on_topic_publication( $new_status = '', $old_status = '', $post = false ) {
	if ( ! ( $post instanceof WP_Post ) || ( bbp_get_topic_post_type() !== $post->post_type ) || ( $new_status === $old_status ) ) {
		return false;
	}

	$post_id = absint( $post->ID );
	$is_public = in_array( $new_status, bbp_get_public_topic_statuses(), true );
	$has_marker = metadata_exists( 'post', $post_id, '_bbp_subscription_notification_pending' );

	if ( empty( $is_public ) || empty( $has_marker ) ) {
		return false;
	}

	// Only one request may claim the deferred notification marker.
	if ( ! delete_post_meta( $post_id, '_bbp_subscription_notification_pending' ) ) {
		return false;
	}

	$was_deferred = in_array( $old_status, bbp_get_deferred_subscription_statuses(), true );
	if ( empty( $was_deferred ) ) {
		return false;
	}

	// Respect sites that disabled the normal new-topic notification.
	if ( false === has_action( 'bbp_new_topic', 'bbp_notify_forum_subscribers' ) ) {
		return false;
	}

	/**
	 * Fires when a deferred topic first becomes public.
	 *
	 * This action only fires while the normal new-topic subscription notifier
	 * remains registered. Anonymous author data is not persisted for later
	 * reconstruction, so an empty array is passed.
	 *
	 * @since 2.6.20 bbPress (r7900)
	 *
	 * @param int   $topic_id      Topic ID.
	 * @param int   $forum_id      Forum ID.
	 * @param array $anonymous_data Anonymous author data.
	 * @param int   $topic_author  Topic author ID.
	 */
	do_action( 'bbp_deferred_topic_published', $post_id, bbp_get_topic_forum_id( $post_id ), array(), bbp_get_topic_author_id( $post_id ) );

	return true;
}

/**
 * Send a deferred topic subscription notification when a reply becomes public.
 *
 * The pending marker is atomically claimed before notification callbacks run,
 * so repeated or concurrent status transitions cannot send the same
 * notification again.
 *
 * @since 2.6.20 bbPress (r7900)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post $post       Post object.
 * @return bool True when the deferred publication action ran, false otherwise.
 */
function bbp_notify_topic_subscribers_on_reply_publication( $new_status = '', $old_status = '', $post = false ) {
	if ( ! ( $post instanceof WP_Post ) || ( bbp_get_reply_post_type() !== $post->post_type ) || ( $new_status === $old_status ) ) {
		return false;
	}

	$post_id = absint( $post->ID );
	$is_public = in_array( $new_status, bbp_get_public_reply_statuses(), true );
	$has_marker = metadata_exists( 'post', $post_id, '_bbp_subscription_notification_pending' );

	if ( empty( $is_public ) || empty( $has_marker ) ) {
		return false;
	}

	// Only one request may claim the deferred notification marker.
	if ( ! delete_post_meta( $post_id, '_bbp_subscription_notification_pending' ) ) {
		return false;
	}

	$was_deferred = in_array( $old_status, bbp_get_deferred_subscription_statuses(), true );
	if ( empty( $was_deferred ) ) {
		return false;
	}

	$topic_id = bbp_get_reply_topic_id( $post_id );

	// A reply published before its topic cannot be usefully announced later.
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	// Respect sites that disabled the normal new-reply notification.
	if ( false === has_action( 'bbp_new_reply', 'bbp_notify_topic_subscribers' ) ) {
		return false;
	}

	/**
	 * Fires when a deferred reply first becomes public.
	 *
	 * This action only fires while the normal new-reply subscription notifier
	 * remains registered. Anonymous author data is not persisted for later
	 * reconstruction, so an empty array is passed.
	 *
	 * @since 2.6.20 bbPress (r7900)
	 *
	 * @param int   $reply_id      Reply ID.
	 * @param int   $topic_id      Topic ID.
	 * @param int   $forum_id      Forum ID.
	 * @param array $anonymous_data Anonymous author data.
	 * @param int   $reply_author  Reply author ID.
	 */
	do_action( 'bbp_deferred_reply_published', $post_id, $topic_id, bbp_get_reply_forum_id( $post_id ), array(), bbp_get_reply_author_id( $post_id ) );

	return true;
}

/** Topic Notifications *******************************************************/

/**
 * Sends notification emails for new replies to subscribed topics
 *
 * Gets new post ID and check if there are subscribed users to that topic, and
 * if there are, send notifications
 *
 * @since 2.6.0 bbPress (r5413)
 * @since 2.6.24 bbPress (r8786) Send individual emails by default.
 *
 * @param int $reply_id ID of the newly made reply
 * @param int $topic_id ID of the topic of the reply
 * @param int $forum_id ID of the forum of the reply
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}
 * @param int $reply_author ID of the topic author ID
 * @return bool|null True on success, false on failure, or null when a filter suppresses the message.
 */
function bbp_notify_topic_subscribers( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $reply_author = 0 ) {
	$notification = bbp_get_topic_notification( $reply_id, $topic_id, $forum_id, $reply_author );
	if ( empty( $notification ) ) {
		return false;
	}

	if ( bbp_schedule_subscription_delivery( $notification['reply_id'], $notification['user_ids'] ) ) {
		return true;
	}

	return bbp_send_topic_notification( $notification );
}

/**
 * Check the reply and resolve its current audience before queuing or sending.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int $reply_id     Reply ID.
 * @param int $topic_id     Topic ID.
 * @param int $forum_id     Forum ID.
 * @param int $reply_author Reply author ID.
 * @return array{
 *     reply_id: int,
 *     topic_id: int,
 *     forum_id: int,
 *     user_ids: array<int|string>,
 *     password_protected: bool,
 *     reply_author_name: string
 * }|false Notification data or false when there are no recipients.
 */
function bbp_get_topic_notification( $reply_id, $topic_id, $forum_id, $reply_author ) {

	// Bail if subscriptions are turned off
	if ( ! bbp_is_subscriptions_active() ) {
		return false;
	}

	// Bail if importing
	if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
		return false;
	}

	/** Validation ************************************************************/

	$reply_id = bbp_get_reply_id( $reply_id );
	$topic_id = bbp_get_topic_id( $topic_id );
	$forum_id = bbp_get_forum_id( $forum_id );
	$password_protected = bbp_is_password_protected( $reply_id );

	/** Topic *****************************************************************/

	// Bail if topic is not public (includes closed)
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	/** Reply *****************************************************************/

	// Bail if reply is not published
	if ( ! bbp_is_reply_published( $reply_id ) ) {
		return false;
	}

	// Poster name
	$reply_author_name = bbp_get_reply_author_display_name( $reply_id );

	/** Users *****************************************************************/

	// Get topic subscribers and bail if empty
	$user_ids = (array) bbp_get_subscribers( $topic_id );

	// Remove the reply author from the list.
	$reply_author_key = array_search( (int) $reply_author, $user_ids, true );
	if ( false !== $reply_author_key ) {
		unset( $user_ids[ $reply_author_key ] );
	}

	// Dedicated filter to manipulate user ID's to send emails to
	$user_ids = (array) apply_filters( 'bbp_topic_subscription_user_ids', $user_ids, $reply_id, $topic_id );

	// Remove subscribers who cannot read the notification content
	$user_ids = bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id, $reply_id );

	// Bail of the reply author was the only one subscribed.
	if ( empty( $user_ids ) ) {
		return false;
	}

	return compact( 'reply_id', 'topic_id', 'forum_id', 'user_ids', 'password_protected', 'reply_author_name' );
}

/**
 * Build and send a new-reply notification for the resolved audience.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{
 *     reply_id: int,
 *     topic_id: int,
 *     forum_id: int,
 *     user_ids: array<int|string>,
 *     password_protected: bool,
 *     reply_author_name: string
 * } $notification Data from bbp_get_topic_notification().
 * @return bool|null Whether the notification was processed, or null if suppressed.
 */
function bbp_send_topic_notification( $notification ) {
	$reply_id           = $notification['reply_id'];
	$topic_id           = $notification['topic_id'];
	$forum_id           = $notification['forum_id'];
	$user_ids           = $notification['user_ids'];
	$password_protected = $notification['password_protected'];
	$reply_author_name  = $notification['reply_author_name'];

	// Get email addresses, bail if empty
	$email_addresses = bbp_get_email_addresses_from_user_ids( $user_ids );
	if ( empty( $email_addresses ) ) {
		return false;
	}

	/** Mail ******************************************************************/

	// Remove filters from reply content and topic title to prevent content
	// from being encoded with HTML entities, wrapped in paragraph tags, etc...
	bbp_remove_all_filters( 'bbp_get_reply_content' );
	bbp_remove_all_filters( 'bbp_get_topic_title'   );
	bbp_remove_all_filters( 'the_title'             );

	// Strip tags from text and setup mail data
	$forum_title       = wp_specialchars_decode( strip_tags( bbp_get_forum_title( $forum_id ) ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	$topic_title       = wp_specialchars_decode( strip_tags( bbp_get_topic_title( $topic_id ) ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	$reply_url         = bbp_get_reply_url( $reply_id );

	// Do not include protected content in subscription emails
	if ( ! empty( $password_protected ) ) {
		$message = sprintf(

			/* translators: %s: Reply URL */
			esc_html__(
				'A new reply was posted in a password-protected discussion.

Post Link: %s

-----------',
				'bbpress'
			),
			$reply_url
		);

	// Include the reply details in normal subscription emails
	} else {
		$reply_author_name = wp_specialchars_decode( strip_tags( $reply_author_name ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags

		/**
		 * Filters the topic or reply body in a subscription email.
		 *
		 * By default, bbPress strips tags at priority 20 and decodes HTML
		 * entities at priority 30. Filter earlier for markup or later for text.
		 *
		 * @since 2.6.25 bbPress (r8803)
		 *
		 * @param string $content Topic or reply content.
		 */
		$reply_content = apply_filters( 'bbp_get_subscription_mail_content', bbp_get_reply_content( $reply_id ) );

		$message = sprintf(

			/* translators: 1: Reply author name, 2: Reply content, 3: Reply URL */
			esc_html__(
				'%1$s wrote:

%2$s

Post Link: %3$s

-----------',
				'bbpress'
			),
			$reply_author_name,
			is_scalar( $reply_content ) ? $reply_content : '',
			$reply_url
		);
	}

	$message .= "\n\n" . esc_html__( 'To reply, visit the above link and log in.', 'bbpress' );
	$message .= "\n" . esc_html__( 'Replies to this email will be ignored.', 'bbpress' );

	// For plugins to filter messages per reply/topic/user
	$message = apply_filters( 'bbp_subscription_mail_message', $message, $reply_id, $topic_id );
	if ( empty( $message ) || ! is_string( $message ) ) {
		bbp_restore_all_filters( 'bbp_get_reply_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	// For plugins to filter titles per reply/topic/user
	$subject = apply_filters( 'bbp_subscription_mail_title', '[' . $forum_title . '] ' . $topic_title, $reply_id, $topic_id );
	if ( empty( $subject ) || ! is_string( $subject ) ) {
		bbp_restore_all_filters( 'bbp_get_reply_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	/** Send it ***************************************************************/

	$mail = bbp_get_subscription_mail_args( $email_addresses );

	// Before
	do_action( 'bbp_pre_notify_subscribers', $reply_id, $topic_id, $user_ids );

	bbp_dispatch_subscription_email( $notification, $mail, $subject, $message );

	// After
	do_action( 'bbp_post_notify_subscribers', $reply_id, $topic_id, $user_ids );

	// Restore previously removed filters
	bbp_restore_all_filters( 'bbp_get_reply_content' );
	bbp_restore_all_filters( 'bbp_get_topic_title'   );
	bbp_restore_all_filters( 'the_title'             );

	return true;
}

/**
 * Sends notification emails for new replies to subscribed topics
 *
 * This function is deprecated. Please use: bbp_notify_topic_subscribers()
 *
 * @since 2.0.0 bbPress (r2668)
 *
 * @deprecated 2.6.0 bbPress (r5412)
 *
 * @param int $reply_id ID of the newly made reply
 * @param int $topic_id ID of the topic of the reply
 * @param int $forum_id ID of the forum of the reply
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}
 * @param int $reply_author ID of the topic author ID
 *
 * @return bool|null True on success, false on failure, or null when a filter suppresses the message.
 */
function bbp_notify_subscribers( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $reply_author = 0 ) {
	return bbp_notify_topic_subscribers( $reply_id, $topic_id, $forum_id, $anonymous_data, $reply_author );
}

/** Forum Notifications *******************************************************/

/**
 * Sends notification emails for new topics to subscribed forums
 *
 * Gets new post ID and check if there are subscribed users to that forum, and
 * if there are, send notifications
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.24 bbPress (r8786) Send individual emails by default.
 *
 * @param int $topic_id ID of the newly made reply
 * @param int $forum_id ID of the forum for the topic
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}
 * @param int $topic_author ID of the topic author ID
 * @return bool|null True on success, false on failure, or null when a filter suppresses the message.
 */
function bbp_notify_forum_subscribers( $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $topic_author = 0 ) {
	$notification = bbp_get_forum_notification( $topic_id, $forum_id, $topic_author );
	if ( empty( $notification ) ) {
		return false;
	}

	if ( bbp_schedule_subscription_delivery( $notification['topic_id'], $notification['user_ids'] ) ) {
		return true;
	}

	return bbp_send_forum_notification( $notification );
}

/**
 * Check the topic and resolve its current audience before queuing or sending.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int $topic_id     Topic ID.
 * @param int $forum_id     Forum ID.
 * @param int $topic_author Topic author ID.
 * @return array{
 *     topic_id: int,
 *     forum_id: int,
 *     user_ids: array<int|string>,
 *     password_protected: bool,
 *     topic_author_name: string
 * }|false Notification data or false when there are no recipients.
 */
function bbp_get_forum_notification( $topic_id, $forum_id, $topic_author ) {

	// Bail if subscriptions are turned off
	if ( ! bbp_is_subscriptions_active() ) {
		return false;
	}

	// Bail if importing
	if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
		return false;
	}

	/** Validation ************************************************************/

	$topic_id = bbp_get_topic_id( $topic_id );
	$forum_id = bbp_get_forum_id( $forum_id );
	$password_protected = bbp_is_password_protected( $topic_id );

	/** Topic *****************************************************************/

	// Bail if topic is not public (includes closed)
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	// Poster name
	$topic_author_name = bbp_get_topic_author_display_name( $topic_id );

	/** Users *****************************************************************/

	// Get topic subscribers and bail if empty
	$user_ids = (array) bbp_get_subscribers( $forum_id );

	// Remove the topic author from the list.
	$topic_author_key = array_search( (int) $topic_author, $user_ids, true );
	if ( false !== $topic_author_key ) {
		unset( $user_ids[ $topic_author_key ] );
	}

	// Dedicated filter to manipulate user ID's to send emails to
	$user_ids = (array) apply_filters( 'bbp_forum_subscription_user_ids', $user_ids, $topic_id, $forum_id );

	// Remove subscribers who cannot read the notification content
	$user_ids = bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id );

	// Bail of the reply author was the only one subscribed.
	if ( empty( $user_ids ) ) {
		return false;
	}

	return compact( 'topic_id', 'forum_id', 'user_ids', 'password_protected', 'topic_author_name' );
}

/**
 * Build and send a new-topic notification for the resolved audience.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{
 *     topic_id: int,
 *     forum_id: int,
 *     user_ids: array<int|string>,
 *     password_protected: bool,
 *     topic_author_name: string
 * } $notification Data from bbp_get_forum_notification().
 * @return bool|null Whether the notification was processed, or null if suppressed.
 */
function bbp_send_forum_notification( $notification ) {
	$topic_id           = $notification['topic_id'];
	$forum_id           = $notification['forum_id'];
	$user_ids           = $notification['user_ids'];
	$password_protected = $notification['password_protected'];
	$topic_author_name  = $notification['topic_author_name'];

	/**
	 * Necessary for backwards compatibility
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2620
	 */
	$user_id = 0;

	// Get email addresses, bail if empty
	$email_addresses = bbp_get_email_addresses_from_user_ids( $user_ids );
	if ( empty( $email_addresses ) ) {
		return false;
	}

	/** Mail ******************************************************************/

	// Remove filters from reply content and topic title to prevent content
	// from being encoded with HTML entities, wrapped in paragraph tags, etc...
	bbp_remove_all_filters( 'bbp_get_topic_content' );
	bbp_remove_all_filters( 'bbp_get_topic_title'   );
	bbp_remove_all_filters( 'the_title'             );

	// Strip tags from text and setup mail data
	$forum_title       = wp_specialchars_decode( strip_tags( bbp_get_forum_title( $forum_id ) ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	$topic_title       = wp_specialchars_decode( strip_tags( bbp_get_topic_title( $topic_id ) ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	$topic_url         = get_permalink( $topic_id );

	// Do not include protected content in subscription emails
	if ( ! empty( $password_protected ) ) {
		$message = sprintf(

			/* translators: %s: Topic URL */
			esc_html__(
				'A new topic was posted in a password-protected discussion.

Topic Link: %s

-----------',
				'bbpress'
			),
			$topic_url
		);

	// Include the topic details in normal subscription emails
	} else {
		$topic_author_name = wp_specialchars_decode( strip_tags( $topic_author_name ), ENT_QUOTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags

		/** This filter is documented in includes/common/mail.php */
		$topic_content = apply_filters( 'bbp_get_subscription_mail_content', bbp_get_topic_content( $topic_id ) );

		$message = sprintf(

			/* translators: 1: Topic author name, 2: Topic content, 3: Topic URL */
			esc_html__(
				'%1$s wrote:

%2$s

Topic Link: %3$s

-----------',
				'bbpress'
			),
			$topic_author_name,
			is_scalar( $topic_content ) ? $topic_content : '',
			$topic_url
		);
	}

	$message .= "\n\n" . esc_html__( 'To reply, visit the above link and log in.', 'bbpress' );
	$message .= "\n" . esc_html__( 'Replies to this email will be ignored.', 'bbpress' );

	// For plugins to filter messages per reply/topic/user
	$message = apply_filters( 'bbp_forum_subscription_mail_message', $message, $topic_id, $forum_id, $user_id );
	if ( empty( $message ) || ! is_string( $message ) ) {
		bbp_restore_all_filters( 'bbp_get_topic_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	// For plugins to filter titles per reply/topic/user
	$subject = apply_filters( 'bbp_forum_subscription_mail_title', '[' . $forum_title . '] ' . $topic_title, $topic_id, $forum_id, $user_id );
	if ( empty( $subject ) || ! is_string( $subject ) ) {
		bbp_restore_all_filters( 'bbp_get_topic_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	/** Send it ***************************************************************/

	$mail = bbp_get_subscription_mail_args( $email_addresses );

	// Before
	do_action( 'bbp_pre_notify_forum_subscribers', $topic_id, $forum_id, $user_ids );

	bbp_dispatch_subscription_email( $notification, $mail, $subject, $message );

	// After
	do_action( 'bbp_post_notify_forum_subscribers', $topic_id, $forum_id, $user_ids );

	// Restore previously removed filters
	bbp_restore_all_filters( 'bbp_get_topic_content' );
	bbp_restore_all_filters( 'bbp_get_topic_title'   );
	bbp_restore_all_filters( 'the_title'             );

	return true;
}

/** Subscription Recipients ***************************************************/

/**
 * Remove subscribers who cannot read notification content.
 *
 * Subscription relationships can outlive a user's access to a forum. Check
 * current access immediately before preparing a notification so restricted
 * content is not sent to former participants.
 *
 * @since 2.6.17 bbPress (r7494)
 *
 * @param array<array-key, mixed> $user_ids Subscriber user IDs, including filtered values.
 * @param int   $forum_id Forum ID.
 * @param int   $topic_id Topic ID.
 * @param int   $reply_id Reply ID.
 * @return array<array-key, int|string> User IDs that can read the notification content.
 */
function bbp_filter_subscription_user_ids( $user_ids = array(), $forum_id = 0, $topic_id = 0, $reply_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$topic_id = bbp_get_topic_id( $topic_id );
	$reply_id = bbp_get_reply_id( $reply_id );

	// Keep filtered recipients in the form expected by user_can().
	$recipients = array();
	foreach ( $user_ids as $key => $user_id ) {
		if ( is_int( $user_id ) || is_string( $user_id ) ) {
			$recipients[ $key ] = $user_id;
		}
	}
	$user_ids = $recipients;

	foreach ( $user_ids as $key => $user_id ) {
		$can_view_forum = user_can( $user_id, 'read_forum', $forum_id );

		/**
		 * Filters whether a subscription recipient can view a forum.
		 *
		 * @since 2.6.17 bbPress (r7494)
		 *
		 * @param bool $can_view Whether the user can view the forum.
		 * @param int|string $user_id User ID.
		 * @param int  $forum_id Forum ID.
		 * @param int  $topic_id Topic ID.
		 * @param int  $reply_id Reply ID.
		 */
		$can_view_forum = (bool) apply_filters( 'bbp_subscription_user_can_view_forum', $can_view_forum, $user_id, $forum_id, $topic_id, $reply_id );

		$can_view = user_can( $user_id, 'spectate' ) && $can_view_forum;

		if ( ! empty( $topic_id ) ) {
			$can_view = $can_view && user_can( $user_id, 'read_topic', $topic_id );
		}

		if ( ! empty( $reply_id ) ) {
			$can_view = $can_view && user_can( $user_id, 'read_reply', $reply_id );
		}

		if ( false === $can_view ) {
			unset( $user_ids[ $key ] );
		}
	}

	return $user_ids;
}

/**
 * Get the address of a single subscription recipient, with or without a name.
 *
 * @since 2.6.24 bbPress (r8786)
 * @access private
 *
 * @param mixed $recipient Email address or a formatted recipient such as Jane <jane@example.org>.
 * @return string Email address, or an empty string for an invalid recipient.
 */
function bbp_get_subscription_email_address( $recipient ) {
	// wp_mail() splits a string of recipients at commas
	if ( ! is_string( $recipient ) || false !== strpbrk( $recipient, ",\r\n" ) ) {
		return '';
	}

	// Extract the address from one pair of angle brackets. Allow a display
	// name before the brackets and only whitespace after them.
	if ( preg_match( '/^[^<>]*<([^<>]+)>\s*$/D', $recipient, $matches ) ) {
		$recipient = $matches[1];
	}

	$address = trim( $recipient );

	return is_email( $address ) ? $address : '';
}

/**
 * Resolve the group mailbox without changing the saved override.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{to: string} $delivery Delivery preferences.
 * @return string Group email address, or an empty string if invalid.
 */
function bbp_get_subscription_group_address( $delivery ) {
	$to = ! empty( $delivery['to'] ) ? $delivery['to'] : bbp_get_do_not_reply_address();

	return is_string( $to ) && is_email( $to ) ? $to : '';
}

/** Subscription Email Parts **************************************************/

/**
 * Format the instructions shared by group and individual notifications.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $link Link preference.
 * @return string Instructions for managing subscriptions.
 */
function bbp_get_subscription_instructions( $link ) {
	if ( 'shared' === $link ) {
		return __( 'Sign in to manage your subscriptions:', 'bbpress' ) . "\n" . bbp_get_mail_subscriptions_url();
	}

	return __( 'To unsubscribe, sign in and open Subscriptions in your profile.', 'bbpress' );
}

/**
 * Assemble a subscription message once per recipient, or once for a shared copy.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string                    $message     Filtered notification body.
 * @param array<array-key, string>  $headers     Shared mail headers.
 * @param int                       $user_id     Recipient ID, or zero for shared or unknown recipients.
 * @param int                       $object_id   Subscribed object ID.
 * @param string                    $object_type Subscription object type.
 * @param string|null               $link        Link preference, or null for the original sender defaults.
 * @return array{message: string, headers: mixed, ...}|false Filtered parts, or false to skip this message.
 */
function bbp_get_subscription_email_parts( $message, $headers, $user_id, $object_id, $object_type, $link ) {
	$parts = array(
		'message' => $message,
		'footer'  => array(),
		'headers' => $headers,
		'link'    => $link
	);

	/**
	 * Filters the plain text and headers before joining the footer paragraphs.
	 *
	 * The receipt runs at 10. Before 20, a subscription provider can replace
	 * footer['receipt'] and supply its own unsubscribe_url for both the body
	 * and List-Unsubscribe. Shared messages never get a personal link.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param array  $parts       Message, footer paragraphs, headers and link preference.
	 * @param int    $user_id     Recipient ID, or zero for shared or unknown recipients.
	 * @param int    $object_id   Subscribed object ID.
	 * @param string $object_type Subscription object type.
	 */
	$parts = apply_filters( 'bbp_subscription_email_parts', $parts, $user_id, $object_id, $object_type );

	// Skip malformed messages returned by filters.
	if ( ! is_array( $parts ) || ! isset( $parts['message'], $parts['headers'] ) ) {
		return false;
	}

	if ( ! is_string( $parts['message'] ) ) {
		return false;
	}

	$footer = isset( $parts['footer'] ) ? bbp_get_string_array_values( $parts['footer'] ) : array();
	if ( ! empty( $footer ) ) {
		$parts['message'] .= "\n\n" . implode( "\n\n", $footer );
	}

	return $parts;
}

/**
 * Tell subscribers why they received this message.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{
 *     message: string,
 *     footer: array<string>,
 *     headers: array<string>,
 *     link: string|null,
 *     unsubscribe_url?: string,
 *     ...
 * } $parts Email parts.
 * @param int    $user_id     Recipient ID, or zero for a group.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Subscription object type.
 * @return array<string, mixed> Filtered email parts.
 */
function bbp_add_subscription_email_receipt( $parts, $user_id, $object_id, $object_type ) {
	if ( ( 'post' !== $object_type ) || empty( $object_id ) || ! bbp_is_subscriptions_active() ) {
		return $parts;
	}

	$parts['footer']['receipt'] = bbp_is_topic( $object_id )
		? __( 'You are receiving this email because you subscribed to a forum topic.', 'bbpress' )
		: __( 'You are receiving this email because you subscribed to a forum.', 'bbpress' );

	return $parts;
}

/**
 * Add instructions or one personal URL shared by the body and mail headers.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{
 *     message: string,
 *     footer: array<string>,
 *     headers: array<string>,
 *     link: string|null,
 *     unsubscribe_url?: string,
 *     ...
 * } $parts Email parts.
 * @param int    $user_id     Recipient ID, or zero for a group.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Subscription object type.
 * @return array<string, mixed> Filtered email parts.
 */
function bbp_add_subscription_email_unsubscribe( $parts, $user_id, $object_id, $object_type ) {
	if ( ! bbp_is_subscriptions_active() ) {
		return $parts;
	}

	$link = isset( $parts['link'] ) ? $parts['link'] : 'none';
	$url  = false;

	if ( $user_id && ( 'personal' === $link ) ) {
		$url = isset( $parts['unsubscribe_url'] )
			? $parts['unsubscribe_url']
			: bbp_get_mail_unsubscribe_url( $user_id, $object_id, $object_type );
	}

	$url = ! empty( $url ) ? esc_url_raw( $url ) : '';
	if ( ! empty( $url ) ) {
		$parts['footer']['unsubscribe'] = __( 'Unsubscribe from this subscription:', 'bbpress' ) . "\n" . $url;
		$parts['headers'][]             = 'List-Unsubscribe: <' . $url . '>';
		$parts['headers'][]             = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
	} else {
		$parts['footer']['unsubscribe'] = bbp_get_subscription_instructions( $link );
	}

	return $parts;
}

/** Delivery ******************************************************************/

/**
 * Prepare the recipients and shared headers for a subscription notification.
 *
 * @since 2.6.24 bbPress (r8786)
 * @access private
 *
 * @param array<array-key, mixed> $email_addresses Subscriber email addresses.
 * @return array{recipients: list<string>, headers: mixed, to?: mixed} A custom To requests shared delivery.
 */
function bbp_get_subscription_mail_args( $email_addresses = array() ) {
	$headers  = array( bbp_get_email_header() );
	$no_reply = bbp_get_do_not_reply_address();

	/**
	 * Filters the sender address for subscription emails.
	 *
	 * @since 2.5.6 bbPress (r5409)
	 *
	 * @param string $no_reply The sender address for subscription emails.
	 */
	$from_email = apply_filters( 'bbp_subscription_from_email', $no_reply );
	$headers[]  = 'From: ' . get_bloginfo( 'name' ) . ' <' . $from_email . '>';

	// Let existing 2.6 filters see and edit the original Bcc list
	$filter_bcc = has_filter( 'bbp_subscription_mail_headers' ) || has_filter( 'bbp_subscription_to_email' );
	if ( $filter_bcc ) {
		foreach ( (array) $email_addresses as $recipient ) {
			if ( is_string( $recipient ) && bbp_get_subscription_email_address( $recipient ) ) {
				$headers[] = 'Bcc: ' . trim( $recipient );
			}
		}
	}

	$headers  = apply_filters( 'bbp_subscription_mail_headers', $headers  );
	$to_email = apply_filters( 'bbp_subscription_to_email',     $no_reply );

	// A custom To still requests a single message with the filtered copies
	if ( ! empty( $to_email ) && ( $no_reply !== $to_email ) ) {
		return array(
			'recipients' => array(),
			'headers'    => $headers,
			'to'         => $to_email
		);
	}

	// Respect removals and send each remaining Cc or Bcc a private copy
	if ( $filter_bcc ) {
		$lines           = bbp_parse_mail_headers( $headers );
		$email_addresses = array();
		$headers         = array();

		if ( false === $lines ) {
			return array(
				'recipients' => array(),
				'headers'    => array()
			);
		}

		foreach ( $lines as $line ) {
			// Read the address list after the colon only for Cc and Bcc fields.
			// Allow mixed case and whitespace around the field name.
			if ( preg_match( '/^\s*(?:cc|bcc)\s*:(.*)$/iD', $line, $matches ) ) {
				foreach ( explode( ',', $matches[1] ) as $recipient ) {
					$email_addresses[] = $recipient;
				}
			} else {
				$headers[] = $line;
			}
		}
	}

	// Keep the first occurrence of each mailbox, including its display name
	$recipients = array();
	foreach ( (array) $email_addresses as $recipient ) {
		if ( ! is_string( $recipient ) ) {
			continue;
		}

		$key = strtolower( bbp_get_subscription_email_address( $recipient ) );
		if ( '' !== $key && ! isset( $recipients[ $key ] ) ) {
			$recipients[ $key ] = trim( $recipient );
		}
	}

	return array(
		'recipients' => array_values( $recipients ),
		'headers'    => $headers
	);
}

/**
 * Choose group or individual delivery after the subscriber filters have run.
 *
 * Immediate and background notifications both use this decision.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{reply_id?: int, topic_id: int, forum_id: int, password_protected: bool} $notification Notification data.
 * @param array{recipients: list<string>, headers: mixed, to?: mixed} $mail Recipients and shared headers.
 * @param string $subject Email subject.
 * @param string $message Email message.
 * @return bool Whether a message was sent.
 */
function bbp_dispatch_subscription_email( $notification, $mail, $subject, $message ) {
	$delivery  = bbp_get_subscription_delivery();
	$object_id = isset( $notification['reply_id'] ) ? $notification['topic_id'] : $notification['forum_id'];

	$headers = ! empty( $mail['headers'] ) ? bbp_parse_mail_headers( $mail['headers'] ) : array();
	if ( false === $headers ) {
		return false;
	}

	// Preserve the shared message requested by a custom 2.6 To filter.
	if ( array_key_exists( 'to', $mail ) ) {
		$parts = bbp_get_subscription_email_parts( $message, $headers, 0, $object_id, 'post', $delivery['link'] );
		if ( false === $parts ) {
			return false;
		}

		$to      = is_string( $mail['to'] ) ? $mail['to'] : bbp_get_string_array_values( $mail['to'] );
		$headers = bbp_parse_mail_headers( $parts['headers'] );
		if ( empty( $to ) || false === $headers ) {
			return false;
		}

		return wp_mail( $to, $subject, $parts['message'], $headers );
	}

	if ( ( 'group' === $delivery['mode'] ) && ! $notification['password_protected'] && bbp_is_forum_public( $notification['forum_id'] ) ) {
		$delivery['to'] = bbp_get_subscription_group_address( $delivery );
		if ( ! empty( $delivery['to'] ) ) {
			$parts = bbp_get_subscription_email_parts( $message, $headers, 0, $object_id, 'post', $delivery['link'] );
			if ( false === $parts ) {
				return false;
			}

			return bbp_send_subscription_emails_in_groups( $delivery, $mail['recipients'], $subject, $parts['message'], $parts['headers'] );
		}
	}

	$sent = false;
	foreach ( $mail['recipients'] as $address ) {
		$mailbox = bbp_get_subscription_email_address( $address );
		if ( ! $mailbox ) {
			continue;
		}

		$user    = get_user_by( 'email', $mailbox );
		$user_id = $user ? $user->ID : 0;
		$parts   = bbp_get_subscription_email_parts( $message, $headers, $user_id, $object_id, 'post', $delivery['link'] );
		if ( false === $parts ) {
			continue;
		}

		$email = array(
			'to'          => $address,
			'subject'     => $subject,
			'message'     => $parts['message'],
			'headers'     => $parts['headers'],
			'attachments' => array()
		);

		/**
		 * Filters an individual subscription email before it is sent.
		 *
		 * Empty the 'to' field to skip this recipient without affecting others.
		 *
		 * @since 2.6.25 bbPress (r8803)
		 *
		 * @param array  $email       Arguments passed to wp_mail().
		 * @param int    $user_id     Recipient user ID.
		 * @param int    $object_id   Subscribed object ID.
		 * @param string $object_type Subscription object type.
		 */
		$email = (array) apply_filters( 'bbp_subscription_email', $email, $user_id, $object_id, 'post' );
		if ( empty( $email['to'] ) || empty( $email['subject'] ) || empty( $email['message'] ) ) {
			continue;
		}

		$sent = bbp_send_subscription_emails_individually( $email ) || $sent;
	}

	return $sent;
}

/**
 * Send a separate subscription notification to each address.
 *
 * @since 2.6.24 bbPress (r8786)
 *
 * @param array<array-key, mixed> $email_addresses Subscriber email addresses.
 * @param string                  $subject         Email subject.
 * @param string                  $message         Email message.
 * @param mixed                   $headers         Shared email headers.
 * @return bool Whether any email was sent.
 */
function bbp_send_subscription_emails( $email_addresses = array(), $subject = '', $message = '', $headers = array() ) {
	$email = array(
		'to'      => $email_addresses,
		'subject' => $subject,
		'message' => $message,
		'headers' => $headers
	);

	return bbp_send_subscription_emails_individually( $email );
}

/**
 * Call wp_mail() once per recipient, omitting shared To, Cc and Bcc headers.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array<array-key, mixed> $email Filtered arguments for wp_mail().
 * @return bool Whether any email was sent.
 */
function bbp_send_subscription_emails_individually( $email ) {
	if ( ! isset( $email['to'], $email['subject'], $email['message'] ) ) {
		return false;
	}

	if ( ! is_string( $email['subject'] ) || ! is_string( $email['message'] ) ) {
		return false;
	}

	$attachments = ! empty( $email['attachments'] ) ? $email['attachments'] : array();
	if ( is_array( $attachments ) ) {
		$attachments = array_filter( $attachments, 'is_string' );
	} elseif ( ! is_string( $attachments ) ) {
		return false;
	}

	$shared_headers = ! empty( $email['headers'] ) ? bbp_parse_mail_headers( $email['headers'] ) : array();

	if ( ! empty( $shared_headers ) ) {
		// Keep each delivery private. Drop an entry if any line starts with a
		// To, Cc, or Bcc field, ignoring case and spacing. Keep Reply-To.
		/** @var array<array-key, string>|false $shared_headers */
		$shared_headers = preg_grep( '/^\s*(?:to|cc|bcc)\s*:/im', $shared_headers, PREG_GREP_INVERT );
	}

	if ( false === $shared_headers ) {
		return false;
	}

	$email_addresses = array_filter( (array) $email['to'], 'is_string' );

	$sent = false;
	foreach ( $email_addresses as $recipient ) {
		$email_address = bbp_get_subscription_email_address( $recipient );
		if ( '' === $email_address ) {
			continue;
		}

		$sent = wp_mail( trim( $recipient ), $email['subject'], $email['message'], $shared_headers, $attachments ) || $sent;
	}

	return $sent;
}

/**
 * Send a shared subscription email with subscribers in Bcc.
 *
 * bbp_chunk_emails() limits the Bcc addresses per message for both
 * immediate and background delivery.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{to: string} $delivery   Delivery preferences with the resolved group address.
 * @param array<string>     $recipients Subscriber addresses.
 * @param string            $subject    Email subject.
 * @param string            $message    Email message.
 * @param mixed             $headers    Filtered email headers.
 * @return bool Whether the group email was sent.
 */
function bbp_send_subscription_emails_in_groups( $delivery, $recipients, $subject, $message, $headers ) {
	$headers = ! empty( $headers ) ? bbp_parse_mail_headers( $headers ) : array();
	if ( false === $headers ) {
		return false;
	}

	/** @var array<array-key, string>|false $headers */
	$headers = preg_grep( '/^\s*(?:to|cc|bcc|list-unsubscribe(?:-post)?)\s*:/im', $headers, PREG_GREP_INVERT );
	if ( false === $headers ) {
		return false;
	}

	$copies = array();
	foreach ( $recipients as $recipient ) {
		$address = bbp_get_subscription_email_address( $recipient );
		if ( $address && ( 0 !== strcasecmp( $address, $delivery['to'] ) ) ) {
			$copies[ strtolower( $address ) ] = 'Bcc: ' . $address;
		}
	}

	if ( empty( $copies ) && ! in_array( $delivery['to'], $recipients, true ) ) {
		return false;
	}

	return wp_mail( $delivery['to'], $subject, $message, array_merge( $headers, array_values( $copies ) ) );
}

/**
 * Split bbPress emails with many Bcc recipients into chunks.
 *
 * The default chunk size is 40 recipients. A nonpositive filtered limit leaves
 * the original email unchanged.
 *
 * @since 2.6.0 bbPress (r6919)
 *
 * @param array<string, mixed> $args Original arguments passed to wp_mail().
 * @return array<string, mixed> Filtered arguments for wp_mail().
 */
function bbp_chunk_emails( $args = array() ) {

	/**
	 * Filters the maximum number of email recipients in one Bcc chunk.
	 *
	 * @since 2.6.0 bbPress (r6919)
	 *
	 * @param int $limit The maximum number of email recipients in one Bcc chunk.
	 * @param array<string, mixed> $args Original arguments.
	 */
	$limit   = apply_filters( 'bbp_get_bcc_chunk_limit', 40, $args );
	$max_num = is_scalar( $limit ) ? (int) $limit : 0;
	if ( $max_num < 1 ) {
		return $args;
	}

	// Read headers without changing the original arguments unless chunking.
	$headers = $args['headers'] ?? array();
	$headers = bbp_parse_mail_headers( $headers );
	if ( false === $headers ) {
		return $args;
	}

	// Look for "bcc: " in a case-insensitive way, and split into 2 sets
	$match       = '/^bcc: \S/i';
	$old_headers = preg_grep( $match, $headers, PREG_GREP_INVERT );
	$bcc_headers = preg_grep( $match, $headers );

	// Bail if less than $max_num recipients
	if ( false === $old_headers || empty( $bcc_headers ) || ( count( $bcc_headers ) < $max_num ) ) {
		return $args;
	}

	// Only send extra messages when their wp_mail() arguments are usable.
	$recipients  = $args['to'] ?? null;
	$subject     = $args['subject'] ?? null;
	$message     = $args['message'] ?? null;
	$attachments = $args['attachments'] ?? array();
	if ( is_array( $recipients ) ) {
		$to = array();
		foreach ( $recipients as $key => $recipient ) {
			if ( ! is_string( $recipient ) ) {
				return $args;
			}
			$to[ $key ] = $recipient;
		}
	} elseif ( is_string( $recipients ) ) {
		$to = $recipients;
	} else {
		return $args;
	}
	if ( is_array( $attachments ) ) {
		$mail_attachments = array();
		foreach ( $attachments as $key => $attachment ) {
			if ( ! is_string( $attachment ) ) {
				return $args;
			}
			$mail_attachments[ $key ] = $attachment;
		}
	} elseif ( is_string( $attachments ) ) {
		$mail_attachments = $attachments;
	} else {
		return $args;
	}
	if ( ! is_string( $subject ) || ! is_string( $message ) ) {
		return $args;
	}

	// Reindex the headers arrays
	$old_headers = bbp_get_string_array_values( $old_headers );
	$bcc_headers = bbp_get_string_array_values( $bcc_headers );

	// Break the Bcc emails into chunks
	$first_chunk = $bcc_headers;
	foreach ( array_chunk( $bcc_headers, $max_num ) as $i => $chunk ) {

		// Skip the first chunk (it will get used in the original wp_mail() call)
		if ( 0 === $i ) {
			$first_chunk = $chunk;
			continue;
		}

		// Send out the chunk
		$chunk_headers = array_merge( $old_headers, $chunk );

		// Recursion alert, but should be OK!
		wp_mail(
			$to,
			$subject,
			$message,
			$chunk_headers,
			$mail_attachments
		);
	}

	// Set headers to old headers + the $first_chunk of Bcc's
	$args['headers'] = array_merge( $old_headers, $first_chunk );

	// Return the reduced args, with the first chunk of Bcc's
	return $args;
}

/** Background Delivery *******************************************************/

/**
 * Schedule background delivery for either group or individual emails.
 *
 * Store only IDs so subscriptions and access can be checked again at send time.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int               $post_id  Topic or reply ID.
 * @param array<int|string> $user_ids Subscriber user IDs.
 * @return bool Whether delivery is scheduled.
 */
function bbp_schedule_subscription_delivery( $post_id, $user_ids ) {
	$delivery = bbp_get_subscription_delivery();
	if ( ! $delivery['background'] ) {
		return false;
	}

	$args = array( $post_id, wp_parse_id_list( $user_ids ) );

	return wp_next_scheduled( 'bbp_deliver_subscriptions', $args )
		|| wp_schedule_single_event( time(), 'bbp_deliver_subscriptions', $args );
}

/**
 * Process one background job using the current subscription delivery settings.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int               $post_id  Topic or reply ID.
 * @param array<int|string> $user_ids Subscriber user IDs.
 * @return void
 */
function bbp_deliver_subscriptions( $post_id, $user_ids ) {
	$post = get_post( $post_id );
	if ( ! $post || empty( $user_ids ) ) {
		return;
	}

	/**
	 * Filters the number of subscribers processed in one background job.
	 *
	 * This applies to both delivery modes. The Bcc limit controls how many
	 * subscribers can share a group email.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param int $limit   Number of subscribers.
	 * @param int $post_id Topic or reply ID.
	 */
	$limit = max( 1, (int) apply_filters( 'bbp_subscription_worker_limit', 40, $post_id ) );
	if ( count( $user_ids ) > $limit ) {
		$args = array( $post_id, array_slice( $user_ids, $limit ) );
		if ( wp_next_scheduled( 'bbp_deliver_subscriptions', $args ) || wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'bbp_deliver_subscriptions', $args ) ) {
			$user_ids = array_slice( $user_ids, 0, $limit );
		}
	}

	$reply = bbp_get_reply_post_type() === $post->post_type;
	if ( ! $reply && ( bbp_get_topic_post_type() !== $post->post_type ) ) {
		return;
	}

	$topic_id = $reply ? bbp_get_reply_topic_id( $post_id ) : $post_id;
	$forum_id = $topic_id ? bbp_get_topic_forum_id( $topic_id ) : 0;
	if ( ! $forum_id ) {
		return;
	}

	$notification = $reply
		? bbp_get_topic_notification( $post_id, $topic_id, $forum_id, (int) $post->post_author )
		: bbp_get_forum_notification( $topic_id, $forum_id, (int) $post->post_author );

	if ( empty( $notification ) ) {
		return;
	}

	// Background delivery can lose recipients but must never gain any.
	$notification['user_ids'] = array_intersect( $notification['user_ids'], $user_ids );
	if ( empty( $notification['user_ids'] ) ) {
		return;
	}

	if ( isset( $notification['reply_id'] ) ) {
		bbp_send_topic_notification( $notification );
	} else {
		bbp_send_forum_notification( $notification );
	}
}

/** Site Health ***************************************************************/

/**
 * Register the bbPress delivery check on Site Health.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{direct?: array<string, mixed>, ...} $tests Registered Site Health tests.
 * @return array{direct: array<string, mixed>, ...} Tests including the delivery check.
 */
function bbp_subscription_delivery_tests( $tests ) {
	$tests['direct']['bbp_subscription_delivery'] = array(
		'label' => __( 'Forum subscription emails', 'bbpress' ),
		'test'  => 'bbp_subscription_delivery_health'
	);

	return $tests;
}

/**
 * Get the URL of a registered subscription email field for Site Health.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $field_id Settings field ID.
 * @return string Field URL, or an empty string if the field is unavailable.
 */
function bbp_get_subscription_delivery_settings_url( $field_id ) {
	global $wp_settings_sections, $wp_settings_fields;

	$section = 'bbp_settings_subscriptions';

	// Settings may be filtered out or unavailable outside the admin area.
	if ( ! is_array( $wp_settings_sections ) || ! is_array( $wp_settings_fields ) ) {
		return '';
	}

	if ( ! current_user_can( $section ) || ! current_user_can( 'manage_options' ) ) {
		return '';
	}

	foreach ( array( 'bbpress', 'discussion' ) as $page ) {
		$sections = $wp_settings_sections[ $page ] ?? null;
		$fields   = $wp_settings_fields[ $page ] ?? null;
		if ( ! is_array( $sections ) || ! isset( $sections[ $section ] ) || ! is_array( $fields ) ) {
			continue;
		}

		// The delivery field also loads the script that handles test emails.
		$rows = $fields[ $section ] ?? null;
		if ( ! is_array( $rows ) || ! isset( $rows['_bbp_subscription_delivery'], $rows[ $field_id ] ) ) {
			continue;
		}

		$field = $rows[ $field_id ];
		if ( ! is_array( $field ) || ! isset( $field['args'] ) || ! is_array( $field['args'] ) ) {
			continue;
		}

		$target = $field['args']['label_for'] ?? '';
		if ( ! is_string( $target ) || ( '' === $target ) ) {
			continue;
		}

		if ( 'discussion' === $page ) {
			return admin_url( 'options-discussion.php' ) . '#' . rawurlencode( $target );
		}

		if ( current_user_can( 'bbp_settings_page' ) && function_exists( 'menu_page_url' ) ) {
			$url = menu_page_url( 'bbpress', false );
			if ( ! empty( $url ) ) {
				return $url . '#' . rawurlencode( $target );
			}
		}
	}

	return '';
}

/**
 * Check group addressing and delayed work. A local check cannot verify inbox delivery.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return array<string, mixed> Site Health test result.
 */
function bbp_subscription_delivery_health() {
	$delivery = bbp_get_subscription_delivery();
	$issues   = array();
	$actions  = '';

	$invalid_address = bbp_is_subscriptions_active() && ( 'group' === $delivery['mode'] ) && ! bbp_get_subscription_group_address( $delivery );
	if ( $invalid_address ) {
		$issues[] = __( 'The group “To” address is invalid. Until you correct it, bbPress sends emails individually.', 'bbpress' );
	}

	foreach ( _get_cron_array() as $timestamp => $hooks ) {
		if ( ! empty( $hooks['bbp_deliver_subscriptions'] ) && ( $timestamp < time() - 15 * MINUTE_IN_SECONDS ) ) {
			$issues[] = __( 'Forum notifications are more than 15 minutes overdue. Check that scheduled tasks are running on your site.', 'bbpress' );
			break;
		}
	}

	$good = empty( $issues );

	if ( $good || $invalid_address ) {
		$url = bbp_get_subscription_delivery_settings_url( $good ? 'bbp_delivery_test' : 'bbp_delivery_to' );
		if ( ! empty( $url ) ) {
			$link    = $good ? __( 'Open test email settings', 'bbpress' ) : __( 'Review the group “To” address', 'bbpress' );
			$actions = '<p><a href="' . esc_url( $url ) . '">' . esc_html( $link ) . '</a></p>';
		}
	}

	return array(
		'label'       => $good ? __( 'No forum email scheduling or address issues detected', 'bbpress' ) : __( 'Forum subscription emails need attention', 'bbpress' ),
		'status'      => $good ? 'good' : 'recommended',
		'badge'       => array(
			'label' => 'bbPress',
			'color' => 'blue'
		),
		'description' => '<p>' . esc_html( $good ? __( 'This check cannot confirm whether emails reach the inbox.', 'bbpress' ) : implode( ' ', $issues ) ) . '</p>',
		'actions'     => $actions,
		'test'        => 'bbp_subscription_delivery'
	);
}
