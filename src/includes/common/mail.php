<?php

/**
 * bbPress Mail Functions.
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

	/**
	 * Filters the "Do Not Reply" email address to use when sending subscription emails.
	 *
	 * @since 2.5.6 bbPress (r5409)
	 *
	 * @param string $value The "do not reply" email address to use when sending subscription emails.
	 */
	return apply_filters( 'bbp_get_do_not_reply_address', 'noreply@' . $sitename );
}

/**
 * Return an array of user email addresses from an array of user IDs.
 *
 * @since 2.6.0 bbPress (r6725)
 * @since 2.7.0 bbPress (r8358) Prime user caches in chunks.
 *
 * @param array<array-key, int|string> $user_ids User IDs to look up.
 * @return array<array-key, string> User email addresses.
 */
function bbp_get_email_addresses_from_user_ids( $user_ids = array() ) {

	// Default return value
	$retval = array();

	// Maximum number of users to get per database query
	/** This filter is documented in src/includes/common/mail.php. */
	$limit = apply_filters( 'bbp_get_users_chunk_limit', 100 );
	$limit = bbp_parse_int( $limit );
	if ( $limit < 1 ) {
		$limit = 100;
	}

	// Only do the work if there are user IDs to query for
	if ( ! empty( $user_ids ) ) {
		foreach ( array_chunk( bbp_parse_id_list( $user_ids ), $limit ) as $loop_ids ) {

			// Prime user and usermeta caches in batches
			cache_users( $loop_ids );

			foreach ( $loop_ids as $user_id ) {
				$user = get_userdata( $user_id );

				if ( $user instanceof WP_User ) {
					$retval[] = $user->user_email;
				}
			}
		}

		// No duplicates
		$retval = bbp_get_unique_array_values( $retval );
	}

	/**
	 * Filters an array of user email addresses from an array of user IDs.
	 *
	 * @since 2.6.0 bbPress (r6725)
	 *
	 * @param array<array-key, string> $retval User email addresses.
	 * @param array<array-key, int|string> $user_ids User IDs to look up.
	 * @param int $limit Number of users processed per batch.
	 */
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

	/**
	 * Filters an email header value.
	 *
	 * @since 2.6.0 bbPress (r6919)
	 *
	 * @param string $header An email header value.
	 */
	return apply_filters( 'bbp_get_email_header', 'X-bbPress: ' . bbp_get_version() );
}

/** Moderation Notifications **************************************************/

/**
 * Suspend moderation notifications during a nested operation.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @return int Suspension depth.
 */
function bbp_suspend_moderation_notifications() {
	$depth = isset( $GLOBALS['_bbp_moderation_notifications_suspended'] )
		? max( 0, bbp_parse_int( $GLOBALS['_bbp_moderation_notifications_suspended'] ) )
		: 0;
	$GLOBALS['_bbp_moderation_notifications_suspended'] = $depth + 1;

	return $GLOBALS['_bbp_moderation_notifications_suspended'];
}

/**
 * Resume moderation notifications after a nested operation.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @return int Suspension depth.
 */
function bbp_resume_moderation_notifications() {
	$depth = isset( $GLOBALS['_bbp_moderation_notifications_suspended'] )
		? max( 0, bbp_parse_int( $GLOBALS['_bbp_moderation_notifications_suspended'] ) - 1 )
		: 0;

	if ( empty( $depth ) ) {
		unset( $GLOBALS['_bbp_moderation_notifications_suspended'] );
	} else {
		$GLOBALS['_bbp_moderation_notifications_suspended'] = $depth;
	}

	return $depth;
}

/**
 * Return whether moderation notifications are suspended.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @return bool Whether moderation notifications are suspended.
 */
function bbp_is_moderation_notifications_suspended() {
	return ! empty( $GLOBALS['_bbp_moderation_notifications_suspended'] );
}

/**
 * Notify moderation recipients when a new topic or reply is held for moderation.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param int          $post_id     Post ID.
 * @param WP_Post|false $post        Post object, or false when omitted.
 * @param bool         $update      Whether this is an existing post being updated.
 * @param WP_Post|null $post_before Post object before the update, or null for new posts.
 * @return bool Whether a moderation notification was sent.
 */
function bbp_notify_moderation_recipients_on_post_pending( $post_id = 0, $post = false, $update = false, $post_before = null ) {
	if ( bbp_is_moderation_notifications_suspended() || $update || ! is_null( $post_before ) || ! ( $post instanceof WP_Post ) || ( bbp_get_pending_status_id() !== $post->post_status ) ) {
		return false;
	}

	return bbp_notify_moderation_recipients( $post_id );
}

/**
 * Get users who should receive a moderation notification.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param int $post_id  Pending topic or reply ID.
 * @param int $forum_id Forum ID.
 * @return list<int> User IDs.
 */
function bbp_get_moderation_notification_user_ids( $post_id = 0, $forum_id = 0 ) {
	$post_id         = absint( $post_id );
	$forum_id        = absint( $forum_id );
	$recipient_types = bbp_get_moderation_notification_recipient_types();
	$user_ids        = array();

	foreach ( $recipient_types as $recipient_type ) {
		$type_user_ids = array();

		switch ( $recipient_type ) {
			case 'keymasters':
				$type_user_ids = get_users(
					array(
						'fields' => 'ids',
						'role'   => bbp_get_keymaster_role()
					)
				);
				break;

			case 'moderators':
				$type_user_ids = get_users(
					array(
						'fields' => 'ids',
						'role'   => bbp_get_moderator_role()
					)
				);
				break;

			case 'forum_moderators':
				if ( bbp_allow_forum_mods() ) {
					$type_user_ids = bbp_get_moderator_ids( $forum_id );
				}
				break;
		}

		// Core recipient types must still be active and able to moderate this post.
		$parsed_type_user_ids = array();
		foreach ( $type_user_ids as $key => $user_id ) {
			if ( is_scalar( $user_id ) ) {
				$parsed_type_user_ids[ $key ] = absint( $user_id );
			}
		}
		$type_user_ids = array_filter(
			$parsed_type_user_ids,
			function ( $user_id ) use ( $post_id ) {
				return ! bbp_is_user_inactive( $user_id ) && user_can( $user_id, 'moderate', $post_id );
			}
		);

		/**
		 * Filters users provided by an enabled moderation notification recipient type.
		 *
		 * @since 2.7.0 bbPress (r8089)
		 *
		 * @param array  $type_user_ids User IDs for this recipient type.
		 * @param string $recipient_type Recipient type ID.
		 * @param int    $post_id         Pending topic or reply ID.
		 * @param int    $forum_id        Forum ID.
		 */
		$type_user_ids = (array) apply_filters( 'bbp_moderation_notification_recipient_type_user_ids', $type_user_ids, $recipient_type, $post_id, $forum_id );
		$user_ids      = array_merge( $user_ids, $type_user_ids );
	}

	/**
	 * Filters users who receive a moderation notification.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param array $user_ids User IDs.
	 * @param int   $post_id  Pending topic or reply ID.
	 * @param int   $forum_id Forum ID.
	 */
	$user_ids        = (array) apply_filters( 'bbp_moderation_notification_user_ids', $user_ids, $post_id, $forum_id );
	$parsed_user_ids = array();
	foreach ( $user_ids as $user_id ) {
		if ( is_scalar( $user_id ) ) {
			$parsed_user_ids[] = absint( $user_id );
		}
	}
	$user_ids = array_values( array_unique( array_filter( $parsed_user_ids ) ) );

	// Do not notify the author about their own post.
	$author_id = (int) get_post_field( 'post_author', $post_id );
	return array_values( array_diff( $user_ids, array( $author_id ) ) );
}

/**
 * Send an email to moderation recipients when a topic or reply is held for moderation.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param int $post_id Pending topic or reply ID.
 * @return bool Whether the email was sent.
 */
function bbp_notify_moderation_recipients( $post_id = 0 ) {
	$post_id = absint( $post_id );
	$post    = get_post( $post_id );

	if ( ! bbp_is_moderation_notifications_active() || ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) || ! ( $post instanceof WP_Post ) || ( bbp_get_pending_status_id() !== $post->post_status ) ) {
		return false;
	}

	if ( bbp_is_topic( $post_id ) ) {
		$forum_id = bbp_get_topic_forum_id( $post_id );
		$title    = bbp_get_topic_title( $post_id );
		$url      = bbp_get_topic_permalink( $post_id );
		$type     = 'topic';
	} elseif ( bbp_is_reply( $post_id ) ) {
		$forum_id = bbp_get_reply_forum_id( $post_id );
		$topic_id = bbp_get_reply_topic_id( $post_id );
		$title    = bbp_get_reply_topic_title( $post_id );
		$url      = bbp_get_reply_url( $post_id );
		$type     = 'reply';
	} else {
		return false;
	}

	// Do not notify for posts that bbPress will immediately hide with a parent.
	if ( ( ! empty( $forum_id ) && ( bbp_get_trash_status_id() === get_post_status( $forum_id ) ) ) || ( ( 'reply' === $type ) && ( bbp_is_topic_pending( $topic_id ) || bbp_is_topic_spam( $topic_id ) || bbp_is_topic_trash( $topic_id ) ) ) ) {
		return false;
	}

	$user_ids = bbp_get_moderation_notification_user_ids( $post_id, $forum_id );
	$emails   = bbp_get_email_addresses_from_user_ids( $user_ids );

	if ( empty( $emails ) ) {
		return false;
	}

	$blog_name_raw = get_option( 'blogname' );
	$blog_name_raw = is_scalar( $blog_name_raw ) ? (string) $blog_name_raw : '';
	$blog_name     = wp_specialchars_decode( $blog_name_raw, ENT_QUOTES );
	$forum_name    = ! empty( $forum_id )
		? bbp_make_plain_text( bbp_get_forum_title( $forum_id ) )
		: __( 'None', 'bbpress' );
	$title         = bbp_make_plain_text( $title );
	$content       = bbp_make_plain_text( $post->post_content );
	$content       = wp_trim_words( $content, 100, '...' );
	$url           = bbp_add_view_all( $url, true );

	if ( 'topic' === $type ) {
		$author_name = bbp_get_topic_author_display_name( $post_id );
	} else {
		$author_name = bbp_get_reply_author_display_name( $post_id );
	}

	$author_name = bbp_make_plain_text( $author_name );

	$message = implode(
		"\n",
		array(
			/* translators: %s: Author name. */
			sprintf( __( 'Author: %s', 'bbpress' ), $author_name ),
			/* translators: %s: Forum title. */
			sprintf( __( 'Forum: %s', 'bbpress' ), $forum_name ),
			/* translators: %s: Topic title. */
			sprintf( __( 'Topic: %s', 'bbpress' ), $title ),
			'',
			$content,
			'',
			'-----------',
			'',
			__( 'Review this post:', 'bbpress' ),
			$url,
			'',
			__( 'You are receiving this email because you are included in the forum moderation notification settings.', 'bbpress' )
		)
	);

	/**
	 * Filters the moderation notification message.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param string $message  Email message.
	 * @param int    $post_id  Pending topic or reply ID.
	 * @param int    $forum_id Forum ID.
	 */
	$message = apply_filters( 'bbp_moderation_mail_message', $message, $post_id, $forum_id );
	if ( empty( $message ) ) {
		return false;
	}

	if ( 'topic' === $type ) {
		/* translators: 1: Site title, 2: Topic title */
		$subject = sprintf( __( '[%1$s] New topic awaiting moderation: "%2$s"', 'bbpress' ), $blog_name, $title );
	} else {
		/* translators: 1: Site title, 2: Topic title */
		$subject = sprintf( __( '[%1$s] New reply awaiting moderation: "%2$s"', 'bbpress' ), $blog_name, $title );
	}

	/**
	 * Filters the moderation notification subject.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param string $subject  Email subject.
	 * @param int    $post_id  Pending topic or reply ID.
	 * @param int    $forum_id Forum ID.
	 */
	$subject = apply_filters( 'bbp_moderation_mail_subject', $subject, $post_id, $forum_id );
	if ( empty( $subject ) ) {
		return false;
	}

	$no_reply = bbp_get_do_not_reply_address();

	/**
	 * Filters the sender email address of moderation notifications.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param string $no_reply The sender email address of moderation notifications.
	 */
	$from_email = apply_filters( 'bbp_moderation_from_email', $no_reply );
	$headers    = array(
		bbp_get_email_header(),
		'From: ' . $blog_name_raw . ' <' . $from_email . '>'
	);

	foreach ( $emails as $email ) {
		$headers[] = 'Bcc: ' . $email;
	}

	/**
	 * Filters moderation notification email headers.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param array $headers  Email headers.
	 * @param int   $post_id  Pending topic or reply ID.
	 * @param int   $forum_id Forum ID.
	 */
	$filtered_headers = apply_filters( 'bbp_moderation_mail_headers', $headers, $post_id, $forum_id );
	$headers          = empty( $filtered_headers )
		? array()
		: bbp_parse_mail_headers( $filtered_headers );
	if ( false === $headers ) {
		return false;
	}

	/**
	 * Filters the recipient email address of moderation notifications.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param string $no_reply The recipient email address of moderation notifications.
	 * @param int $post_id Post id.
	 * @param int $forum_id Forum id.
	 */
	$to      = apply_filters( 'bbp_moderation_to_email', $no_reply, $post_id, $forum_id );
	$sent    = add_post_meta( $post_id, '_bbp_moderation_notification_sent', 1, true );

	// Another notification path already handled this post.
	if ( ! $sent ) {
		return false;
	}

	/**
	 * Fires before sending moderation recipients notification email.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param int $post_id The post ID.
	 * @param int $forum_id The forum ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_pre_notify_moderation_recipients', $post_id, $forum_id, $user_ids );
	$retval = wp_mail( $to, $subject, $message, $headers );
	/**
	 * Fires after sending moderation recipients notification email.
	 *
	 * @since 2.7.0 bbPress (r8089)
	 *
	 * @param int $post_id The post ID.
	 * @param int $forum_id The forum ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_post_notify_moderation_recipients', $post_id, $forum_id, $user_ids );

	// Allow a later path to retry when WordPress could not send the email.
	if ( ! $retval ) {
		delete_post_meta( $post_id, '_bbp_moderation_notification_sent' );
	}

	return (bool) $retval;
}

/** Deferred Notifications ****************************************************/

/**
 * Return post statuses that defer subscription notifications.
 *
 * @since 2.6.20 bbPress (r7899)
 * @since 2.7.0 bbPress (r8335) Include active topic taxonomy subscriptions.
 *
 * @return array<array-key, string> Post statuses that defer subscription notifications.
 */
function bbp_get_deferred_subscription_statuses() {
	$statuses = array(
		bbp_get_pending_status_id(),
		bbp_get_spam_status_id()
	);

	/**
	 * Filters the post statuses that defer subscription notifications.
	 *
	 * @since 2.6.20 bbPress (r7899)
	 *
	 * @param array<array-key, string> $statuses Post statuses that defer subscription notifications.
	 */
	return (array) apply_filters( 'bbp_get_deferred_subscription_statuses', $statuses );
}

/**
 * Mark a subscription notification for later delivery.
 *
 * New topics and replies may initially be held for moderation or marked as
 * spam. Remember those posts so their subscription notifications can be sent
 * if they are later approved or unspammed.
 *
 * @since 2.6.20 bbPress (r7899)
 *
 * @param int $post_id Topic or reply ID.
 * @return bool True when a notification was deferred, false otherwise.
 */
function bbp_defer_subscription_notification( $post_id = 0 ) {
	$post_id = absint( $post_id );
	$status  = get_post_status( $post_id );
	$defer   = in_array( $status, bbp_get_deferred_subscription_statuses(), true );

	if ( bbp_is_topic( $post_id ) ) {
		$hook                 = 'bbp_new_topic';
		$notifier             = 'bbp_notify_forum_subscribers';
		$subscriptions_active = bbp_is_subscription_subtype_active( 'post', bbp_get_forum_post_type() ) || ! empty( bbp_get_topic_subscription_taxonomies() );
	} elseif ( bbp_is_reply( $post_id ) ) {
		$hook                 = 'bbp_new_reply';
		$notifier             = 'bbp_notify_topic_subscribers';
		$subscriptions_active = bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() );
	} else {
		return false;
	}

	// Preserve the established way to disable subscription notifications.
	if ( empty( $subscriptions_active ) || ( false === has_action( $hook, $notifier ) ) || empty( $defer ) ) {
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
 * @since 2.6.20 bbPress (r7899)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post|false $post Post object, or false when omitted.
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
	 * @since 2.6.20 bbPress (r7899)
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
 * @since 2.6.20 bbPress (r7899)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post|false $post Post object, or false when omitted.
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
	 * @since 2.6.20 bbPress (r7899)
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
 * Sends notification emails for new replies to subscribed topics.
 *
 * Gets new post ID and check if there are subscribed users to that topic, and
 * if there are, send notifications.
 *
 * @since 2.6.0 bbPress (r5413)
 * @since 2.6.24 bbPress (r8786) Send individual emails by default.
 * @since 2.7.0 bbPress (r8349) Add personal unsubscribe links.
 * @since 2.7.0 bbPress (r8361) Add instructions for replying to notifications.
 *
 * @param int   $reply_id ID of the newly made reply.
 * @param int   $topic_id ID of the topic of the reply.
 * @param int   $forum_id ID of the forum of the reply.
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}).
 * @param int   $reply_author ID of the reply author.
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
 *     reply_author_name: string,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
 * }|false Notification data or false when there are no recipients.
 */
function bbp_get_topic_notification( $reply_id, $topic_id, $forum_id, $reply_author ) {

	// Bail if topic and taxonomy subscriptions are turned off
	$post_subscriptions = bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() );
	$term_subscriptions = ! empty( bbp_get_topic_subscription_taxonomies() );

	if ( ! $post_subscriptions && ! $term_subscriptions ) {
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

	$notification = compact( 'reply_id', 'topic_id', 'forum_id', 'password_protected', 'reply_author_name' );
	$recipients   = bbp_get_subscription_recipients( $notification, $reply_author, $post_subscriptions, $term_subscriptions );

	return ! empty( $recipients ) ? $notification + $recipients : false;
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
 *     reply_author_name: string,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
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
	$forum_title       = bbp_make_plain_text( bbp_get_forum_title( $forum_id ) );
	$topic_title       = bbp_make_plain_text( bbp_get_topic_title( $topic_id ) );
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
		$reply_author_name = bbp_make_plain_text( $reply_author_name );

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

	/**
	 * Filters the subscription email message.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param string $message The subscription email message.
	 * @param int $reply_id Reply id.
	 * @param int $topic_id Topic id.
	 */
	$message = apply_filters( 'bbp_subscription_mail_message', $message, $reply_id, $topic_id );
	if ( empty( $message ) || ! is_string( $message ) ) {
		bbp_restore_all_filters( 'bbp_get_reply_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	// For plugins to filter titles per reply/topic/user

	/**
	 * Filters the subscription email subject.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param string $value The subscription email subject.
	 * @param int $reply_id Reply id.
	 * @param int $topic_id Topic id.
	 */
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
	/**
	 * Fires before sending subscribers notification email.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param int $reply_id The reply ID.
	 * @param int $topic_id The topic ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_pre_notify_subscribers', $reply_id, $topic_id, $user_ids );

	bbp_notify_subscription_recipients( $notification, $mail, $subject, $message );

	// After
	/**
	 * Fires after sending subscribers notification email.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param int $reply_id The reply ID.
	 * @param int $topic_id The topic ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_post_notify_subscribers', $reply_id, $topic_id, $user_ids );

	// Restore previously removed filters
	bbp_restore_all_filters( 'bbp_get_reply_content' );
	bbp_restore_all_filters( 'bbp_get_topic_title'   );
	bbp_restore_all_filters( 'the_title'             );

	return true;
}

/**
 * Sends notification emails for new replies to subscribed topics.
 *
 * This function is deprecated. Please use: bbp_notify_topic_subscribers().
 *
 * @since 2.0.0 bbPress (r2668)
 *
 * @deprecated 2.6.0 bbPress (r5412)
 *
 * @param int   $reply_id ID of the newly made reply.
 * @param int   $topic_id ID of the topic of the reply.
 * @param int   $forum_id ID of the forum of the reply.
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}).
 * @param int   $reply_author ID of the reply author.
 *
 * @return bool|null Whether the notice was sent, or null when the filtered message or subject is empty.
 */
function bbp_notify_subscribers( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $reply_author = 0 ) {
	return bbp_notify_topic_subscribers( $reply_id, $topic_id, $forum_id, $anonymous_data, $reply_author );
}

/** Forum Notifications *******************************************************/

/**
 * Sends notification emails for new topics to subscribed forums.
 *
 * Gets new post ID and check if there are subscribed users to that forum, and
 * if there are, send notifications.
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.24 bbPress (r8786) Send individual emails by default.
 * @since 2.7.0 bbPress (r8335) Include active taxonomy subscribers.
 * @since 2.7.0 bbPress (r8349) Add personal unsubscribe links.
 * @since 2.7.0 bbPress (r8361) Add instructions for replying to notifications.
 *
 * @param int   $topic_id ID of the newly made topic.
 * @param int   $forum_id ID of the forum for the topic.
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}).
 * @param int   $topic_author ID of the topic author.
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
 *     topic_author_name: string,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
 * }|false Notification data or false when there are no recipients.
 */
function bbp_get_forum_notification( $topic_id, $forum_id, $topic_author ) {

	$post_subscriptions = bbp_is_subscription_subtype_active( 'post', bbp_get_forum_post_type() );
	$term_subscriptions = ! empty( bbp_get_topic_subscription_taxonomies() );

	// Bail if forum and taxonomy subscriptions are turned off
	if ( ! $post_subscriptions && ! $term_subscriptions ) {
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

	// Bail if topic is not public (both open/closed are public)
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	// Poster name
	$topic_author_name = bbp_get_topic_author_display_name( $topic_id );

	/** Users *****************************************************************/

	$notification = compact( 'topic_id', 'forum_id', 'password_protected', 'topic_author_name' );
	$recipients   = bbp_get_subscription_recipients( $notification, $topic_author, $post_subscriptions, $term_subscriptions );

	return ! empty( $recipients ) ? $notification + $recipients : false;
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
 *     topic_author_name: string,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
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
	$forum_title       = bbp_make_plain_text( bbp_get_forum_title( $forum_id ) );
	$topic_title       = bbp_make_plain_text( bbp_get_topic_title( $topic_id ) );
	$topic_url         = bbp_get_topic_permalink( $topic_id );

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
		$topic_author_name = bbp_make_plain_text( $topic_author_name );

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

	/**
	 * Filters the forum subscription email message.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param string $message The forum subscription email message.
	 * @param int $topic_id Topic id.
	 * @param int $forum_id Forum id.
	 * @param int $user_id User id.
	 */
	$message = apply_filters( 'bbp_forum_subscription_mail_message', $message, $topic_id, $forum_id, $user_id );
	if ( empty( $message ) || ! is_string( $message ) ) {
		bbp_restore_all_filters( 'bbp_get_topic_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	// For plugins to filter titles per reply/topic/user

	/**
	 * Filters the forum subscription email subject.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param string $value The forum subscription email subject.
	 * @param int $topic_id Topic id.
	 * @param int $forum_id Forum id.
	 * @param int $user_id User id.
	 */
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
	/**
	 * Fires before sending forum subscribers notification email.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param int $topic_id The topic ID.
	 * @param int $forum_id The forum ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_pre_notify_forum_subscribers', $topic_id, $forum_id, $user_ids );

	bbp_notify_subscription_recipients( $notification, $mail, $subject, $message );

	// After
	/**
	 * Fires after sending forum subscribers notification email.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param int $topic_id The topic ID.
	 * @param int $forum_id The forum ID.
	 * @param array $user_ids The user IDs.
	 */
	do_action( 'bbp_post_notify_forum_subscribers', $topic_id, $forum_id, $user_ids );

	// Restore previously removed filters
	bbp_restore_all_filters( 'bbp_get_topic_content' );
	bbp_restore_all_filters( 'bbp_get_topic_title'   );
	bbp_restore_all_filters( 'the_title'             );

	return true;
}

/** Subscription Recipients ***************************************************/

/**
 * Select one subscription for each user receiving a topic or reply notification.
 *
 * @since 2.7.0 bbPress (r8808)
 *
 * @param array{reply_id?: int, topic_id: int, forum_id: int} $notification Post IDs.
 * @param int  $author_id          Author of the new topic or reply.
 * @param bool $post_subscriptions Whether the parent accepts subscriptions.
 * @param bool $term_subscriptions Whether any topic taxonomies accept subscriptions.
 * @return array{
 *     user_ids: array<int|string>,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
 * }|false Recipients or false if none remain.
 */
function bbp_get_subscription_recipients( $notification, $author_id, $post_subscriptions, $term_subscriptions ) {
	$forum_id       = $notification['forum_id'];
	$topic_id       = $notification['topic_id'];
	$is_reply       = isset( $notification['reply_id'] );
	$reply_id       = $notification['reply_id'] ?? 0;
	$parent_id      = $is_reply ? $topic_id : $forum_id;
	$object_subtype = $is_reply ? bbp_get_topic_post_type() : bbp_get_forum_post_type();
	$email_type     = 'subscriptions:post:' . $object_subtype;

	// Check preferences before choosing between a direct and a term subscription
	$post_user_ids = $post_subscriptions
		? bbp_filter_notification_user_ids( bbp_get_subscribers( $parent_id ), $email_type )
		: array();
	$term_contexts = $term_subscriptions
		? bbp_get_topic_term_subscription_contexts( $topic_id, true )
		: array();

	// Exclude the author and count users who follow both only once
	$term_user_ids = bbp_parse_id_list( array_diff( array_keys( $term_contexts ), $post_user_ids, array( (int) $author_id ) ) );
	$post_user_ids = bbp_parse_id_list( array_diff( $post_user_ids, array( (int) $author_id ) ) );
	$user_ids      = bbp_parse_id_list( array_merge( $post_user_ids, $term_user_ids ) );

	if ( $is_reply ) {

		/**
		 * Filters the user IDs that receive a new-reply subscription email.
		 *
		 * @since 2.0.0 bbPress (r2668)
		 * @since 2.7.0 bbPress (r8360) Add topic and term subscriber IDs.
		 *
		 * @param array $user_ids       Subscriber user IDs.
		 * @param int   $reply_id       Reply ID.
		 * @param int   $topic_id       Topic ID.
		 * @param array $post_user_ids  Topic subscriber user IDs.
		 * @param array $term_user_ids  Term-only subscriber user IDs.
		 */
		$user_ids = (array) apply_filters( 'bbp_topic_subscription_user_ids', $user_ids, $reply_id, $topic_id, $post_user_ids, $term_user_ids );
	} else {

		/**
		 * Filters the user IDs that receive a new-topic subscription email.
		 *
		 * @since 2.5.0 bbPress (r5156)
		 * @since 2.7.0 bbPress (r8335) Add forum and term subscriber IDs.
		 *
		 * @param array $user_ids       Subscriber user IDs.
		 * @param int   $topic_id       Topic ID.
		 * @param int   $forum_id       Forum ID.
		 * @param array $post_user_ids  Forum subscriber user IDs.
		 * @param array $term_user_ids  Term-only subscriber user IDs.
		 */
		$user_ids = (array) apply_filters( 'bbp_forum_subscription_user_ids', $user_ids, $topic_id, $forum_id, $post_user_ids, $term_user_ids );
	}

	// Remove subscribers who cannot read the notification content
	$user_ids = bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id, $reply_id );

	$parent = array(
		'object_id'      => $parent_id,
		'object_type'    => 'post',
		'object_subtype' => $object_subtype
	);

	// A direct subscription takes precedence over a term subscription
	$sources       = array_fill_keys( $post_user_ids, $parent ) + $term_contexts;
	$subscriptions = array();

	foreach ( $user_ids as $key => $user_id ) {
		if ( ! empty( $sources[ $user_id ] ) ) {
			$subscriptions[ $user_id ] = $sources[ $user_id ];
			continue;
		}

		// Filter-added recipients without a matching term use the parent's preference
		if ( bbp_is_user_notification_enabled( $user_id, $email_type ) ) {
			$subscriptions[ $user_id ] = $parent;
		} else {
			unset( $user_ids[ $key ] );
		}
	}

	return ! empty( $user_ids ) ? compact( 'user_ids', 'subscriptions' ) : false;
}

/**
 * Notify subscribers about a new topic or reply.
 *
 * @since 2.7.0 bbPress (r8808)
 *
 * @param array{
 *     reply_id?: int,
 *     topic_id: int,
 *     forum_id: int,
 *     password_protected: bool,
 *     subscriptions: array<int|string, array{object_id?: int, object_type?: string, object_subtype?: string}>
 * } $notification Data from bbp_get_topic_notification() or bbp_get_forum_notification().
 * @param array{recipients: list<string>, headers: mixed} $mail Recipients and shared headers.
 * @param string $subject Email subject.
 * @param string $message Email message.
 * @return bool Whether a message was sent.
 */
function bbp_notify_subscription_recipients( $notification, $mail, $subject, $message ) {
	$is_reply      = isset( $notification['reply_id'] );
	$post_id       = $is_reply ? $notification['reply_id'] : $notification['topic_id'];
	$parent_id     = $is_reply ? $notification['topic_id'] : $notification['forum_id'];
	$subscriptions = $notification['subscriptions'];

	/**
	 * Fires before notifying subscription recipients about a new topic or reply.
	 *
	 * A direct forum or topic subscription takes precedence over a term
	 * subscription. Recipients added by filters without a matching term
	 * use the parent forum or topic.
	 *
	 * @since 2.7.0 bbPress (r8808)
	 *
	 * @param int   $post_id       New topic or reply ID.
	 * @param int   $parent_id     Forum ID for a topic, or topic ID for a reply.
	 * @param array $subscriptions The subscription selected for each recipient
	 *                             in this batch, keyed by user ID. Each entry
	 *                             contains object_id, object_type (post or term)
	 *                             and object_subtype (post type or taxonomy).
	 */
	do_action( 'bbp_pre_notify_subscription_recipients', $post_id, $parent_id, $subscriptions );

	$sent = bbp_dispatch_subscription_email( $notification, $mail, $subject, $message, $subscriptions );

	/**
	 * Fires after attempting to notify subscription recipients.
	 *
	 * The recipients are the same as in bbp_pre_notify_subscription_recipients,
	 * even if a message could not be sent.
	 *
	 * @since 2.7.0 bbPress (r8808)
	 *
	 * @param int   $post_id       New topic or reply ID.
	 * @param int   $parent_id     Forum ID for a topic, or topic ID for a reply.
	 * @param array $subscriptions The subscription selected for each recipient
	 *                             in this batch, keyed by user ID. Each entry
	 *                             contains object_id, object_type (post or term)
	 *                             and object_subtype (post type or taxonomy).
	 */
	do_action( 'bbp_post_notify_subscription_recipients', $post_id, $parent_id, $subscriptions );

	return $sent;
}

/**
 * Remove subscribers who cannot read notification content.
 *
 * Subscription relationships can outlive a user's access to a forum. Check
 * current access immediately before preparing a notification so restricted
 * content is not sent to former participants.
 *
 * @since 2.6.17 bbPress (r7493)
 * @since 2.7.0 bbPress (r8353) Prime user caches in chunks.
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

	/**
	 * Filters the maximum number of users processed in one batch.
	 *
	 * @since 2.6.0 bbPress (r6725)
	 *
	 * @param positive-int $limit The maximum number of users processed in one batch; must exceed zero.
	 */
	$limit = apply_filters( 'bbp_get_users_chunk_limit', 100 );
	$limit = bbp_parse_int( $limit );
	if ( $limit < 1 ) {
		$limit = 100;
	}

	// Keep filtered recipients in the form expected by user_can().
	$recipients = array();
	foreach ( $user_ids as $key => $user_id ) {
		if ( is_int( $user_id ) || is_string( $user_id ) ) {
			$recipients[ $key ] = $user_id;
		}
	}
	$user_ids = $recipients;

	// Prime user caches in chunks before checking capabilities
	foreach ( array_chunk( bbp_parse_id_list( $user_ids ), $limit ) as $user_ids_chunk ) {
		cache_users( $user_ids_chunk );
	}

	foreach ( $user_ids as $key => $user_id ) {
		$can_view_forum = user_can( $user_id, 'read_forum', $forum_id );

		/**
		 * Filters whether a subscription recipient can view a forum.
		 *
		 * @since 2.6.17 bbPress (r7493)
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
 * Get the subscription object context represented by each email recipient.
 *
 * @since 2.7.0 bbPress (r8358)
 *
 * @param array<int|string, array<string, mixed>> $contexts        Subscription object data keyed by user ID.
 * @param array<array-key, string>                  $email_addresses Recipient email addresses.
 * @return array<int|string, array<string, mixed>> Subscription object data keyed by user ID.
 */
function bbp_get_subscription_email_contexts( $contexts = array(), $email_addresses = array() ) {

	/**
	 * Filters the subscription object context represented by each email recipient.
	 *
	 * @since 2.7.0 bbPress (r8358)
	 *
	 * @param array<int|string, array<string, mixed>> $contexts Subscription object data keyed by user ID.
	 * @param array<array-key, string> $email_addresses Recipient email addresses.
	 */
	return (array) apply_filters( 'bbp_get_subscription_email_contexts', $contexts, $email_addresses );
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
 * Get the receipt text for an individual subscription email.
 *
 * @since 2.7.0 bbPress (r8360)
 *
 * @param int    $user_id     Recipient user ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Registered engagement type.
 * @return string Subscription receipt text.
 */
function bbp_get_subscription_email_receipt( $user_id = 0, $object_id = 0, $object_type = 'post' ) {
	$user_id     = absint( $user_id );
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';
	$subtype     = ! empty( $object_type ) && ! empty( $object_id )
		? get_object_subtype( $object_type, $object_id )
		: '';
	$label       = '';
	$name        = '';
	$receipt     = '';

	if ( 'post' === $object_type ) {
		$post_type = get_post_type_object( $subtype );

		if ( $post_type instanceof WP_Post_Type ) {
			$label = $post_type->labels->singular_name;
			$name  = get_the_title( $object_id );
		}
	} elseif ( 'term' === $object_type ) {
		$taxonomy = get_taxonomy( $subtype );
		$term     = get_term( $object_id );

		if ( ( $taxonomy instanceof WP_Taxonomy ) && ( $term instanceof WP_Term ) ) {
			$label = $taxonomy->labels->singular_name;
			$name  = $term->name;
		}
	}

	$label_text = bbp_parse_string( $label );
	if ( ! empty( $user_id ) && ! empty( $label_text ) && ! empty( $name ) ) {
		$receipt = sprintf(
			/* translators: 1: Subscription object type label, 2: Subscribed object name. */
			__( 'You are receiving this email because you subscribed to the %1$s: %2$s.', 'bbpress' ),
			strtolower( bbp_make_plain_text( $label_text ) ),
			bbp_make_plain_text( $name )
		);
	}

	/**
	 * Filters the receipt text for an individual subscription email.
	 *
	 * @since 2.7.0 bbPress (r8360)
	 *
	 * @param string $receipt Subscription receipt text.
	 * @param int $user_id Recipient user ID.
	 * @param int $object_id Subscribed object ID.
	 * @param string $object_type Registered engagement type.
	 */
	return (string) apply_filters( 'bbp_get_subscription_email_receipt', $receipt, $user_id, $object_id, $object_type );
}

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
	if ( ! bbp_is_subscriptions_active() ) {
		return $parts;
	}

	// A group email can reach both direct and taxonomy subscribers.
	$receipt = empty( $user_id ) && ! empty( $object_id )
		? __( 'You are receiving this email because of a forum subscription.', 'bbpress' )
		: bbp_get_subscription_email_receipt( $user_id, $object_id, $object_type );

	if ( ! empty( $receipt ) ) {
		$parts['footer']['receipt'] = $receipt;
	}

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

	$link     = $parts['link'];
	$personal = ( 'personal' === $link ) || ( null === $link );
	$url      = false;

	if ( $user_id && $personal ) {
		$url = isset( $parts['unsubscribe_url'] )
			? $parts['unsubscribe_url']
			: bbp_get_mail_unsubscribe_url( $user_id, $object_id, $object_type );
	}

	$url = ! empty( $url ) ? esc_url_raw( $url ) : '';
	if ( ! empty( $url ) ) {
		$parts['footer']['unsubscribe'] = __( 'Unsubscribe from this subscription:', 'bbpress' ) . "\n" . $url;
		$parts['headers'][]             = 'List-Unsubscribe: <' . $url . '>';
		$parts['headers'][]             = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
	} elseif ( null === $link ) {
		$parts['footer']['unsubscribe'] = __( 'Login and visit your subscriptions to unsubscribe from these emails.', 'bbpress' );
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
 * @return array{recipients: list<string>, headers: mixed} Arguments for bbp_send_subscription_emails().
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
	$from_email = bbp_parse_string( $from_email );
	$headers[]  = 'From: ' . get_bloginfo( 'name' ) . ' <' . $from_email . '>';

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

	/**
	 * Filters shared subscription headers before personalizing each email.
	 *
	 * Shared To, Cc, and Bcc headers are removed before adding personal
	 * unsubscribe links. Use bbp_subscription_email for individual deliveries.
	 *
	 * @since 2.2.0 bbPress (r4268)
	 *
	 * @param array $headers The subscription email headers.
	 */
	$headers = apply_filters( 'bbp_subscription_mail_headers', $headers );

	// The shared To address is incompatible with per-recipient unsubscribe links
	apply_filters_deprecated(
		'bbp_subscription_to_email',
		array( $no_reply ),
		'2.7.0',
		'bbp_subscription_email'
	);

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
 * @param array{recipients: list<string>, headers: mixed} $mail Recipients and shared headers.
 * @param string $subject Email subject.
 * @param string $message Email message.
 * @param array<int|string, array<string, mixed>> $subscriptions Subscription contexts keyed by user ID.
 * @return bool Whether a message was sent.
 */
function bbp_dispatch_subscription_email( $notification, $mail, $subject, $message, $subscriptions ) {
	$delivery  = bbp_get_subscription_delivery();
	$object_id = isset( $notification['reply_id'] ) ? $notification['topic_id'] : $notification['forum_id'];

	if ( ( 'group' === $delivery['mode'] ) && ! $notification['password_protected'] && bbp_is_forum_public( $notification['forum_id'] ) ) {
		$delivery['to'] = bbp_get_subscription_group_address( $delivery );
		if ( ! empty( $delivery['to'] ) ) {
			$headers = ! empty( $mail['headers'] ) ? bbp_parse_mail_headers( $mail['headers'] ) : array();
			if ( false === $headers ) {
				return false;
			}

			$parts = bbp_get_subscription_email_parts( $message, $headers, 0, $object_id, 'post', $delivery['link'] );
			if ( false === $parts ) {
				return false;
			}

			return bbp_send_subscription_emails_in_groups( $delivery, $mail['recipients'], $subject, $parts['message'], $parts['headers'] );
		}
	}

	foreach ( $subscriptions as $user_id => $subscription ) {
		$subscriptions[ $user_id ]['link'] = $delivery['link'];
	}

	return bbp_send_subscription_emails( $mail['recipients'], $subject, $message, $mail['headers'], $subscriptions );
}

/**
 * Send a separate subscription notification to each address.
 *
 * @since 2.6.24 bbPress (r8786)
 * @since 2.7.0 bbPress (r8349) Add personal unsubscribe links.
 *
 * @param array<array-key, mixed>                 $email_addresses Subscriber email addresses.
 * @param string                                  $subject         Email subject.
 * @param string                                  $message         Email message.
 * @param mixed                                   $headers         Shared email headers.
 * @param array<int|string, array<string, mixed>> $subscriptions   Subscription object data keyed by user ID.
 * @return bool Whether any email was sent.
 */
function bbp_send_subscription_emails( $email_addresses = array(), $subject = '', $message = '', $headers = array(), $subscriptions = array() ) {
	$email = array(
		'to'      => $email_addresses,
		'subject' => $subject,
		'message' => $message,
		'headers' => $headers
	);

	return bbp_send_subscription_emails_individually( $email, $subscriptions ?? array() );
}

/**
 * Call wp_mail() once per recipient, omitting shared To, Cc and Bcc headers.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array<array-key, mixed> $email Filtered arguments for wp_mail().
 * @param array<int|string, array<string, mixed>>|null $subscriptions Subscription contexts, or null for an already prepared email.
 * @return bool Whether any email was sent.
 */
function bbp_send_subscription_emails_individually( $email, $subscriptions = null ) {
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

	// Even an empty context list can be populated by a subscription provider.
	$email_addresses = array_filter( (array) $email['to'], 'is_string' );
	if ( null !== $subscriptions ) {
		$subscriptions = bbp_get_subscription_email_contexts( $subscriptions, $email_addresses );
	}

	$sent = false;
	foreach ( $email_addresses as $recipient ) {
		$email_address = bbp_get_subscription_email_address( $recipient );
		if ( '' === $email_address ) {
			continue;
		}

		// A prepared email already contains its receipt and unsubscribe instructions.
		if ( null === $subscriptions ) {
			$sent = wp_mail( trim( $recipient ), $email['subject'], $email['message'], $shared_headers, $attachments ) || $sent;
			continue;
		}

		$user         = get_user_by( 'email', $email_address );
		$user_id      = ( $user instanceof WP_User ) ? $user->ID : 0;
		$subscription = ! empty( $user_id ) && ! empty( $subscriptions[ $user_id ] )
			? wp_parse_args(
				$subscriptions[ $user_id ],
				array(
					'object_id'   => 0,
					'object_type' => 'post'
				)
			)
			: array();

		$object_id = 0;
		if ( ! empty( $subscription['object_id'] ) && is_scalar( $subscription['object_id'] ) ) {
			$object_id = absint( $subscription['object_id'] );
		}

		$object_type = ! empty( $subscription['object_type'] ) && is_string( $subscription['object_type'] )
			? sanitize_key( $subscription['object_type'] )
			: 'post';

		$link = $subscription['link'] ?? null;
		if ( ( null !== $link ) && ! is_string( $link ) ) {
			$link = 'none';
		}

		$parts = bbp_get_subscription_email_parts( $email['message'], $shared_headers, $user_id, $object_id, $object_type, $link );
		if ( false === $parts ) {
			continue;
		}

		$individual = array(
			'to'          => trim( $recipient ),
			'subject'     => $email['subject'],
			'message'     => $parts['message'],
			'headers'     => $parts['headers'],
			'attachments' => $attachments
		);

		/**
		 * Filters an individual subscription email before it is sent.
		 *
		 * Empty the 'to' field to skip this recipient without affecting others.
		 *
		 * @since 2.7.0 bbPress (r8349)
		 *
		 * @param array  $email       Arguments passed to wp_mail().
		 * @param int    $user_id     Recipient user ID.
		 * @param int    $object_id   Subscribed object ID.
		 * @param string $object_type Registered engagement type.
		 */
		$individual = (array) apply_filters( 'bbp_subscription_email', $individual, $user_id, $object_id, $object_type );

		if ( empty( $individual['to'] ) || empty( $individual['subject'] ) || empty( $individual['message'] ) ) {
			continue;
		}

		$to               = $individual['to'];
		$mail_subject     = bbp_parse_string( $individual['subject'] );
		$mail_body        = bbp_parse_string( $individual['message'] );
		$mail_headers     = $individual['headers'] ?? array();
		$mail_attachments = $individual['attachments'] ?? array();

		if ( is_array( $to ) ) {
			$to = bbp_get_string_array_values( $to );
		} elseif ( ! is_string( $to ) ) {
			continue;
		}
		if ( is_array( $mail_attachments ) ) {
			$mail_attachments = bbp_get_string_array_values( $mail_attachments );
		} elseif ( empty( $mail_attachments ) ) {
			$mail_attachments = array();
		} elseif ( ! is_string( $mail_attachments ) ) {
			continue;
		}
		if ( empty( $mail_headers ) ) {
			$mail_headers = array();
		} else {
			$mail_headers = bbp_parse_mail_headers( $mail_headers );
		}

		$missing_mail_fields = empty( $to ) || '' === $mail_subject || '' === $mail_body;
		if ( $missing_mail_fields || false === $mail_headers ) {
			continue;
		}

		$sent = wp_mail( $to, $mail_subject, $mail_body, $mail_headers, $mail_attachments ) || $sent;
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
 * Group subscription emails and moderation notifications use Bcc headers.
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

	$notification['subscriptions'] = array_intersect_key(
		$notification['subscriptions'],
		array_fill_keys( $notification['user_ids'], true )
	);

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
