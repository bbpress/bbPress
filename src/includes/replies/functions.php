<?php

/**
 * bbPress Reply Functions
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Insert ********************************************************************/

/**
 * A wrapper for wp_insert_post() that also includes the necessary meta values
 * for the reply to function properly.
 *
 * @since 2.0.0 bbPress (r3349)
 *
 * @param array<string, mixed> $reply_data Forum post data.
 * @param array<string, mixed> $reply_meta Forum meta data.
 *
 * @return int|false Reply ID on success, false on failure.
 */
function bbp_insert_reply( $reply_data = array(), $reply_meta = array() ) {
	$has_menu_order = array_key_exists( 'menu_order', $reply_data );

	// Parse arguments against default values
	$reply_data = bbp_parse_args(
		$reply_data,
		array(
			'post_parent'    => 0, // topic ID
			'post_type'      => bbp_get_reply_post_type(),
			'post_author'    => bbp_get_current_user_id(),
			'post_password'  => '',
			'post_content'   => '',
			'post_title'     => '',
			'menu_order'     => bbp_get_topic_reply_count( $reply_data['post_parent'], true ) + 1,
			'comment_status' => 'closed'
		),
		'insert_reply'
	);

	// Possibly override status based on parent topic
	if ( ! empty( $reply_data['post_parent'] ) && empty( $reply_data['post_status'] ) ) {
		$reply_data['post_status'] = bbp_get_topic_status( $reply_data['post_parent'] );
	}

	// Nonpublic replies do not occupy a published reply position.
	if ( ! $has_menu_order && ! empty( $reply_data['post_status'] ) && ! in_array( $reply_data['post_status'], bbp_get_public_reply_statuses(), true ) ) {
		$reply_data['menu_order'] = 0;
	}

	// Defer moderation notifications until the reply metadata is saved.
	bbp_suspend_moderation_notifications();
	try {
		$reply_id = wp_insert_post( $reply_data, false );
	} finally {
		bbp_resume_moderation_notifications();
	}

	// Bail if no reply was added
	if ( empty( $reply_id ) ) {
		return false;
	}

	// Parse arguments against default values
	$reply_meta = bbp_parse_args(
		$reply_meta,
		array(
			'author_ip' => bbp_current_author_ip(),
			'forum_id'  => 0,
			'topic_id'  => 0,
			'reply_to'  => 0
		),
		'insert_reply_meta'
	);

	// Insert reply meta
	foreach ( $reply_meta as $meta_key => $meta_value ) {

		// Prefix if not prefixed
		if ( '_bbp_' !== substr( $meta_key, 0, 5 ) ) {
			$meta_key = '_bbp_' . $meta_key;
		}

		// Update the meta
		update_post_meta( $reply_id, $meta_key, $meta_value );
	}

	// Update the reply and hierarchy
	bbp_update_reply( $reply_id, $reply_meta['topic_id'], $reply_meta['forum_id'], array(), $reply_data['post_author'], false, $reply_meta['reply_to'] );

	/**
	 * Fires after reply has been inserted via `bbp_insert_reply`.
	 *
	 * @since 2.6.0 bbPress (r6036)
	 *
	 * @param int $reply_id The reply ID.
	 * @param int $topic_id The reply topic ID.
	 * @param int $forum_id The reply forum ID.
	 */
	do_action( 'bbp_insert_reply', bbp_parse_int( $reply_id ), bbp_parse_int( $reply_meta['topic_id'] ), bbp_parse_int( $reply_meta['forum_id'] ) );

	// Return reply_id
	return $reply_id;
}

/**
 * Update counts after a reply is inserted via `bbp_insert_reply`.
 *
 * @since 2.6.0 bbPress (r6036)
 * @deprecated 2.6.20 bbPress. Counts are updated on post-status transitions.
 *                    Retained for compatibility; unused internally since 2.6.16.
 *
 * @param int $reply_id The reply id.
 * @param int $topic_id The topic id.
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_insert_reply_update_counts( $reply_id = 0, $topic_id = 0, $forum_id = 0 ) {

	// If the reply is public, update the reply counts.
	if ( bbp_is_reply_published( $reply_id ) ) {
		bbp_increase_topic_reply_count( $topic_id );
		bbp_increase_forum_reply_count( $forum_id );

	// If the reply isn't public only update the reply hidden counts.
	} else {
		bbp_increase_topic_reply_count_hidden( $topic_id );
		bbp_increase_forum_reply_count_hidden( $forum_id );
	}
}

/** Validation ***************************************************************/

/**
 * Validate a reply title.
 *
 * Reply titles are optional, so empty titles are valid.
 *
 * @since 2.6.20 bbPress (r7977)
 *
 * @param string $reply_title Reply title.
 *
 * @return void
 */
function bbp_validate_reply_title( $reply_title = '' ) {

	// Title too long
	if ( bbp_is_title_too_long( $reply_title ) ) {
		bbp_add_error( 'bbp_reply_title', __( '<strong>Error</strong>: Your title is too long.', 'bbpress' ) );
	}
}

/** Post Form Handlers ********************************************************/

/**
 * Handles the front end reply submission.
 *
 * @since 2.0.0 bbPress (r2574)
 *
 * @param string $action The requested action to compare this function to
 *                    id, anonymous data, reply author, edit (false), and
 *                    the reply to id.
 *
 * @return void
 */
function bbp_new_reply_handler( $action = '' ) {

	// Bail if action is not bbp-new-reply
	if ( 'bbp-new-reply' !== $action ) {
		return;
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-new-reply' );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_new_reply_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	$is_anonymous = bbp_is_anonymous();
	$can_publish  = $is_anonymous || current_user_can( 'publish_replies' );
	if ( ! $can_publish ) {
		bbp_add_error( 'bbp_reply_permission', __( '<strong>Error</strong>: You do not have permission to reply.', 'bbpress' ) );
	}

	// An invalid nonce must stop before setting anonymous cookies or running hooks.
	if ( ! $valid_nonce ) {
		return;
	}

	// Define local variable(s)
	$topic_id = $forum_id = $reply_author = $reply_to = 0;
	$reply_title = $reply_content = $terms = '';
	$anonymous_data = array();

	/** Reply Author **********************************************************/

	// User is anonymous
	if ( $is_anonymous ) {

		// Filter anonymous data (variable is used later)
		$anonymous_data = bbp_filter_anonymous_post_data();

		// Anonymous data checks out, so set cookies, etc...
		bbp_set_current_anonymous_user_data( $anonymous_data );

	// User is logged in
	} else {

		// Reply author is current user
		$reply_author = bbp_get_current_user_id();
	}

	/** Topic ID **************************************************************/

	// Topic id was not passed
	if ( empty( $_POST['bbp_topic_id'] ) ) {
		bbp_add_error( 'bbp_reply_topic_id', __( '<strong>Error</strong>: Topic ID is missing.', 'bbpress' ) );

	// Topic id is not a number
	} elseif ( ! is_numeric( $_POST['bbp_topic_id'] ) ) {
		bbp_add_error( 'bbp_reply_topic_id', __( '<strong>Error</strong>: Topic ID must be a number.', 'bbpress' ) );

	// Topic id might be valid
	} else {

		// Get the topic id
		$posted_topic_id = intval( $_POST['bbp_topic_id'] );

		// Topic id is 0
		if ( 0 === $posted_topic_id ) {
			bbp_add_error( 'bbp_reply_topic_id', __( '<strong>Error</strong>: Topic ID is missing.', 'bbpress' ) );

		// Topic id is a negative number
		} elseif ( 0 > $posted_topic_id ) {
			bbp_add_error( 'bbp_reply_topic_id', __( '<strong>Error</strong>: Topic ID cannot be a negative number.', 'bbpress' ) );

		// Topic does not exist
		} elseif ( ! bbp_get_topic( $posted_topic_id ) ) {
			bbp_add_error( 'bbp_reply_topic_id', __( '<strong>Error</strong>: Topic does not exist.', 'bbpress' ) );

		// Use the POST'ed topic id
		} else {
			$topic_id = $posted_topic_id;
		}
	}

	// User cannot read parent topic ID
	if ( ! current_user_can( 'read_topic', $topic_id ) ) {
		bbp_add_error( 'bbp_new_reply_topic_public', __( '<strong>Error</strong>: You do not have the capability to read or create new replies in this topic.', 'bbpress' ) );
	}

	/** Forum ID **************************************************************/

	// Use the forum id of the topic
	if ( ! empty( $topic_id ) ) {
		$forum_id = bbp_get_topic_forum_id( $topic_id );
	}

	// Error check the POST'ed forum id
	if ( isset( $_POST['bbp_forum_id'] ) ) {

		// Empty Forum id was passed
		if ( empty( $_POST['bbp_forum_id'] ) ) {
			bbp_add_error( 'bbp_reply_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

		// Forum id is not a number
		} elseif ( ! is_numeric( $_POST['bbp_forum_id'] ) ) {
			bbp_add_error( 'bbp_reply_forum_id', __( '<strong>Error</strong>: Forum ID must be a number.', 'bbpress' ) );

		// Forum id might be valid
		} else {

			// Get the forum id
			$posted_forum_id = intval( $_POST['bbp_forum_id'] );

			// Forum id is 0
			if ( 0 === $posted_forum_id ) {
				bbp_add_error( 'bbp_reply_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

			// Forum id is a negative number
			} elseif ( 0 > $posted_forum_id ) {
				bbp_add_error( 'bbp_reply_forum_id', __( '<strong>Error</strong>: Forum ID cannot be a negative number.', 'bbpress' ) );

			// Forum does not exist
			} elseif ( ! bbp_get_forum( $posted_forum_id ) ) {
				bbp_add_error( 'bbp_reply_forum_id', __( '<strong>Error</strong>: Forum does not exist.', 'bbpress' ) );

			}
		}
	}

	// Forum exists
	if ( ! empty( $forum_id ) ) {

		// Forum is a category
		if ( bbp_is_forum_category( $forum_id ) ) {
			bbp_add_error( 'bbp_new_reply_forum_category', __( '<strong>Error</strong>: This forum is a category. No replies can be created in this forum.', 'bbpress' ) );

		// Forum is not a category
		} else {

			// Forum not editable by user
			if ( ! current_user_can( 'edit_forum', $forum_id ) ) {

				// Forum is closed
				if ( bbp_is_forum_closed( $forum_id ) ) {
					bbp_add_error( 'bbp_new_reply_forum_closed', __( '<strong>Error</strong>: This forum is closed to new replies.', 'bbpress' ) );
				}
			}

			// Forum not readable by user
			if ( ! current_user_can( 'read_forum', $forum_id ) ) {
				bbp_add_error( 'bbp_new_reply_forum_read', __( '<strong>Error</strong>: You do not have the capability to read or create new replies in this forum.', 'bbpress' ) );
			}
		}
	}

	// The topic, forum, or one of its ancestors still requires a password
	if ( ! empty( $topic_id ) && bbp_get_password_required_id( $topic_id ) ) {
		bbp_add_error( 'bbp_new_reply_topic_password', __( '<strong>Error</strong>: You must enter the topic or forum password to create new replies.', 'bbpress' ) );
	}

	// Apply the site-wide policy independently of this topic's forum status.
	if ( ! bbp_current_user_can_post_in_forums() ) {
		bbp_add_error( 'bbp_new_reply_forums_closed', __( '<strong>Error</strong>: The forums are not accepting new replies.', 'bbpress' ) );
	}

	/** Unfiltered HTML *******************************************************/

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_reply'] ) && wp_create_nonce( 'bbp-unfiltered-html-reply_' . $topic_id ) === $_POST['_bbp_unfiltered_html_reply'] ) {
		remove_filter( 'bbp_new_reply_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_new_reply_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_new_reply_pre_content', 'bbp_filter_kses', 30 );
	}

	/** Reply To **************************************************************/

	// Handle Reply To of the reply; $_REQUEST for non-JS submissions
	if ( isset( $_REQUEST['bbp_reply_to'] ) ) {
		$reply_to = bbp_validate_reply_to( $_REQUEST['bbp_reply_to'] );
	}

	// Check the Reply To ID
	if ( ! empty( $reply_to ) ) {

		// User cannot read parent reply ID
		if ( ! current_user_can( 'read_reply', $reply_to ) ) {
			bbp_add_error( 'bbp_new_reply_reply_to', __( '<strong>Error</strong>: You do not have the capability to read or create new replies to this reply.', 'bbpress' ) );
		}
	}

	/** Reply Title ***********************************************************/

	if ( ! empty( $_POST['bbp_reply_title'] ) ) {
		$reply_title = sanitize_text_field( $_POST['bbp_reply_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the reply title before creating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $reply_title The reply title before creating it.
	 */
	$reply_title = apply_filters( 'bbp_new_reply_pre_title', $reply_title );
	if ( ! is_string( $reply_title ) ) {
		$reply_title = '';
	}

	// Validate the reply title
	bbp_validate_reply_title( $reply_title );

	/** Reply Content *********************************************************/

	$reply_content = bbp_get_string_arg( $_POST, 'bbp_reply_content' );

	// Filter and sanitize

	/**
	 * Filters the reply content before creating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $reply_content The reply content before creating it.
	 */
	$reply_content = apply_filters( 'bbp_new_reply_pre_content', $reply_content );
	if ( ! is_string( $reply_content ) ) {
		$reply_content = '';
	}

	// No reply content
	if ( empty( $reply_content ) ) {
		bbp_add_error( 'bbp_reply_content', __( '<strong>Error</strong>: Your reply cannot be empty.', 'bbpress' ) );
	}

	/** Reply Flooding ********************************************************/

	if ( ! bbp_check_for_flood( $anonymous_data, $reply_author ) ) {
		bbp_add_error( 'bbp_reply_flood', __( '<strong>Error</strong>: Slow down; you move too fast.', 'bbpress' ) );
	}

	/** Reply Duplicate *******************************************************/

	$dupe_args = array(
		'post_type'      => bbp_get_reply_post_type(),
		'post_author'    => $reply_author,
		'post_content'   => $reply_content,
		'post_parent'    => $topic_id,
		'anonymous_data' => $anonymous_data
	);

	if ( ! bbp_check_for_duplicate( $dupe_args ) ) {
		bbp_add_error( 'bbp_reply_duplicate', __( '<strong>Error</strong>: Duplicate reply detected; it looks as though you&#8217;ve already said that.', 'bbpress' ) );
	}

	/** Reply Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, $reply_author, $reply_title, $reply_content, true ) ) {
		bbp_add_error( 'bbp_reply_moderation', __( '<strong>Error</strong>: Your reply cannot be created at this time.', 'bbpress' ) );
	}

	/** Reply Status **********************************************************/

	// Default to published
	$reply_status = bbp_get_public_status_id();

	// Maybe force into pending
	if ( bbp_is_topic_pending( $topic_id ) || ! bbp_check_for_moderation( $anonymous_data, $reply_author, $reply_title, $reply_content ) ) {
		$reply_status = bbp_get_pending_status_id();
	}

	/** Topic Closed **********************************************************/

	// If topic is closed, moderators can still reply
	if ( bbp_is_topic_closed( $topic_id ) && ! current_user_can( 'moderate', $topic_id ) ) {
		bbp_add_error( 'bbp_reply_topic_closed', __( '<strong>Error</strong>: Topic is closed.', 'bbpress' ) );
	}

	/** Topic Tags ************************************************************/

	// Replace allowed terms
	if ( bbp_allow_topic_tags() && isset( $_POST['bbp_topic_tags'] ) ) {
		$terms = bbp_get_topic_tag_names_for_update( $topic_id, $_POST['bbp_topic_tags'] );

	// Existing terms
	} else {
		$terms = bbp_get_topic_tag_names( $topic_id );
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for a new reply.
	 *
	 * @since 2.0.0 bbPress (r3179)
	 *
	 * @param int $topic_id The topic ID.
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_new_reply_pre_extras', $topic_id, $forum_id );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $reply_data as an array
	// Just in time manipulation of reply data before being created
	$initial_menu_order = ( bbp_get_pending_status_id() === $reply_status ) ? 0 : bbp_get_topic_reply_count( $topic_id, true ) + 1;

	/**
	 * Filters the reply post data before creating it.
	 *
	 * @since 2.0.0 bbPress (r3222)
	 *
	 * @param array $value The reply post data before creating it.
	 */
	$reply_data = apply_filters(
		'bbp_new_reply_pre_insert',
		array(
			'post_author'    => $reply_author,
			'post_title'     => $reply_title,
			'post_content'   => $reply_content,
			'post_status'    => $reply_status,
			'post_parent'    => $topic_id,
			'post_type'      => bbp_get_reply_post_type(),
			'comment_status' => 'closed',
			'menu_order'     => $initial_menu_order
		)
	);
	if ( ! empty( $reply_data['post_status'] ) && isset( $reply_data['menu_order'] ) && ! in_array( $reply_data['post_status'], bbp_get_public_reply_statuses(), true ) && $initial_menu_order === $reply_data['menu_order'] ) {
		$reply_data['menu_order'] = 0;
	}

	// Defer moderation notifications until the reply metadata is saved.
	bbp_suspend_moderation_notifications();
	try {
		$reply_id = wp_insert_post( $reply_data, true );
	} finally {
		bbp_resume_moderation_notifications();
	}

	/** No Errors *************************************************************/

	// Check for missing reply_id or error
	if ( ! empty( $reply_id ) && ! is_wp_error( $reply_id ) ) {

		/** Topic Tags ********************************************************/

		// Just in time manipulation of reply terms before being edited

		/**
		 * Filters the terms assigned when a reply is created.
		 *
		 * @since 2.0.0 bbPress (r3255)
		 *
		 * @param string $terms Topic tag names assigned when a reply is created.
		 * @param int $topic_id Topic id.
		 * @param int $reply_id Reply id.
		 */
		$terms = apply_filters( 'bbp_new_reply_pre_set_terms', $terms, $topic_id, $reply_id );

		// Insert terms
		$terms = wp_set_post_terms( $topic_id, $terms, bbp_get_topic_tag_tax_id(), false );

		// Term error
		if ( is_wp_error( $terms ) ) {
			bbp_add_error( 'bbp_reply_tags', __( '<strong>Error</strong>: There was a problem adding the tags to the topic.', 'bbpress' ) );
		}

		/** Trash Check *******************************************************/

		// If this reply starts as trash, add it to pre_trashed_replies
		// for the topic, so it is properly restored.
		if ( bbp_is_topic_trash( $topic_id ) || ( bbp_get_trash_status_id() === $reply_data['post_status'] ) ) {

			// Trash the reply
			wp_trash_post( $reply_id );

			// Only add to pre-trashed array if topic is trashed
			if ( bbp_is_topic_trash( $topic_id ) ) {

				// Get pre_trashed_replies for topic
				$pre_trashed_meta = get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true );

				// Format the meta value
				$pre_trashed_replies = is_array( $pre_trashed_meta )
					? array_filter( $pre_trashed_meta )
					: array();

				// Add this reply to the end of the existing replies
				$pre_trashed_replies[] = $reply_id;

				// Update the pre_trashed_reply post meta
				update_post_meta( $topic_id, '_bbp_pre_trashed_replies', $pre_trashed_replies );
			}

		/** Spam Check ********************************************************/

		// If reply or topic are spam, officially spam this reply
		} elseif ( bbp_is_topic_spam( $topic_id ) || ( bbp_get_spam_status_id() === $reply_data['post_status'] ) ) {
			add_post_meta( $reply_id, '_bbp_spam_meta_status', bbp_get_public_status_id() );

			// Only add to pre-spammed array if topic is spam
			if ( bbp_is_topic_spam( $topic_id ) ) {

				// Get pre_spammed_replies for topic
				$pre_trashed_meta = get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true );

				// Format the meta value
				$pre_spammed_replies = is_array( $pre_trashed_meta )
					? array_filter( $pre_trashed_meta )
					: array();

				// Add this reply to the end of the existing replies
				$pre_spammed_replies[] = $reply_id;

				// Update the pre_spammed_replies post meta
				update_post_meta( $topic_id, '_bbp_pre_spammed_replies', $pre_spammed_replies );
			}
		}

		/** Update counts, etc... *********************************************/

		// Validate the parent now that the new reply has a topic
		$reply_to = bbp_validate_reply_to( $reply_to, $reply_id );

		$saved_author_id = bbp_parse_int( get_post_field( 'post_author', $reply_id, 'raw' ) );

		/**
		 * Fires after a new reply is created.
		 *
		 * @since 2.0.0 bbPress (r2574)
		 *
		 * @param int $reply_id The reply ID.
		 * @param int $topic_id The topic ID.
		 * @param int $forum_id The forum ID.
		 * @param array $anonymous_data The anonymous data.
		 * @param int $author_id The post author ID.
		 * @param bool $is_edit Whether this is an edit.
		 * @param int $reply_to The parent reply ID.
		 */
		do_action( 'bbp_new_reply', $reply_id, $topic_id, $forum_id, $anonymous_data, $saved_author_id, false, $reply_to );

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for a new reply.
		 *
		 * @since 2.1.0 bbPress (r3680)
		 *
		 * @param int $reply_id The reply ID.
		 */
		do_action( 'bbp_new_reply_post_extras', $reply_id );

		/** Pending ***********************************************************/

		if ( bbp_get_pending_status_id() === bbp_get_reply_status( $reply_id ) ) {
			bbp_add_error( 'bbp_reply_moderated', esc_html__( 'Your reply is pending moderation.', 'bbpress' ) );
			unset( $_POST['bbp_reply_title'], $_POST['bbp_reply_content'], $_POST['bbp_topic_tags'] );

		} else {
			/** Redirect ******************************************************/

			// Redirect to
			$redirect_to = bbp_get_redirect_to();

			// Get the reply URL
			$reply_url = bbp_get_reply_url( $reply_id, $redirect_to );

			// Allow to be filtered

			/**
			 * Filters the redirect URL after saving the reply.
			 *
			 * @since 2.0.0 bbPress (r3240)
			 *
			 * @param string|false $reply_url The redirect URL after saving the reply, or false when unavailable.
			 * @param string $redirect_to Redirect to.
			 * @param int $reply_id Reply id.
			 */
			$reply_url = apply_filters( 'bbp_new_reply_redirect_to', $reply_url, $redirect_to, $reply_id );

			/** Successful Save ***************************************************/

			// Redirect back to new reply
			bbp_redirect( $reply_url );
		}

	/** Errors ****************************************************************/

	// WP_Error
	} elseif ( is_wp_error( $reply_id ) ) {
		/* translators: %s: Error message(s) */
		bbp_add_error( 'bbp_reply_error', sprintf( __( '<strong>Error</strong>: The following problem(s) occurred: %s', 'bbpress' ), $reply_id->get_error_message() ) );

	// Generic error
	} else {
		bbp_add_error( 'bbp_reply_error', __( '<strong>Error</strong>: The reply was not created.', 'bbpress' ) );
	}
}

/**
 * Handles the front end edit reply submission.
 *
 * @since 2.6.19 bbPress (r7679) Enforce the edit lock on submissions.
 *
 * @param string $action The requested action to compare this function to
 *                       id, anonymous data, reply author, bool true (for edit),
 *                       and the reply to id.
 *
 * @return void
 */
function bbp_edit_reply_handler( $action = '' ) {

	// Bail if action is not bbp-edit-reply
	if ( 'bbp-edit-reply' !== $action ) {
		return;
	}

	// Define local variable(s)
	$revisions_removed = false;
	$reply = $reply_id = $reply_to = $reply_author = $topic_id = $forum_id = 0;
	$reply_title = $reply_content = $reply_edit_reason = $terms = '';
	$anonymous_data = array();

	/** Reply *****************************************************************/

	// Reply id was not passed
	$has_reply_id = ! empty( $_POST['bbp_reply_id'] );
	if ( ! $has_reply_id ) {
		bbp_add_error( 'bbp_edit_reply_id', __( '<strong>Error</strong>: Reply ID not found.', 'bbpress' ) );

	// Reply id was passed
	} elseif ( is_numeric( $_POST['bbp_reply_id'] ) ) {
		$reply_id = (int) $_POST['bbp_reply_id'];
		$reply    = bbp_get_reply( $reply_id );
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-edit-reply_' . $reply_id );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_edit_reply_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	$reply_exists    = ! empty( $reply );
	$can_edit_reply  = $reply_exists && current_user_can( 'edit_reply', $reply_id );
	$is_reply_author = $can_edit_reply && ( bbp_get_current_user_id() === (int) $reply->post_author );
	$is_edit_locked  = $is_reply_author && ! current_user_can( 'moderate', $reply_id ) && bbp_past_edit_lock( $reply->post_date_gmt );

	// Reply does not exist
	if ( $has_reply_id && ! $reply_exists ) {
		bbp_add_error( 'bbp_edit_reply_not_found', __( '<strong>Error</strong>: The reply you want to edit was not found.', 'bbpress' ) );

	// User cannot edit this reply
	} elseif ( $reply_exists && ! $can_edit_reply ) {
		bbp_add_error( 'bbp_edit_reply_permission', __( '<strong>Error</strong>: You do not have permission to edit that reply.', 'bbpress' ) );

	// Authors cannot bypass the edit lock by submitting from another page
	} elseif ( $is_edit_locked ) {
		bbp_add_error( 'bbp_edit_reply_permission', __( '<strong>Error</strong>: You do not have permission to edit that reply.', 'bbpress' ) );
	}

	if ( ! $valid_nonce || ! $can_edit_reply || $is_edit_locked ) {
		return;
	}

	// It is an anonymous post
	if ( bbp_is_reply_anonymous( $reply_id ) ) {

		// Filter anonymous data
		$anonymous_data = bbp_filter_anonymous_post_data();

	// Set reply author
	} else {
		$reply_author = bbp_get_reply_author_id( $reply_id );
	}

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_reply'] ) && wp_create_nonce( 'bbp-unfiltered-html-reply_' . $reply_id ) === $_POST['_bbp_unfiltered_html_reply'] ) {
		remove_filter( 'bbp_edit_reply_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_edit_reply_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_edit_reply_pre_content', 'bbp_filter_kses', 30 );
	}

	/** Reply Topic ***********************************************************/

	$topic_id = bbp_get_reply_topic_id( $reply_id );

	// User cannot read parent topic ID
	if ( ! current_user_can( 'read_topic', $topic_id ) ) {
		bbp_add_error( 'bbp_edit_reply_topic_read', __( '<strong>Error</strong>: You do not have the capability to read or create new replies in this topic.', 'bbpress' ) );
	}

	/** Topic Forum ***********************************************************/

	$forum_id = bbp_get_topic_forum_id( $topic_id );

	// Forum exists
	if ( ! empty( $forum_id ) && ( bbp_get_reply_forum_id( $reply_id ) !== $forum_id ) ) {

		// Forum is a category
		if ( bbp_is_forum_category( $forum_id ) ) {
			bbp_add_error( 'bbp_edit_reply_forum_category', __( '<strong>Error</strong>: This forum is a category. No replies can be created in this forum.', 'bbpress' ) );

		// Forum is not a category
		} else {

			// Forum not editable by user
			if ( ! current_user_can( 'edit_forum', $forum_id ) ) {

				// Forum is closed
				if ( bbp_is_forum_closed( $forum_id ) ) {
					bbp_add_error( 'bbp_edit_reply_forum_closed', __( '<strong>Error</strong>: This forum is closed to new replies.', 'bbpress' ) );
				}
			}

			// Forum not readable by user
			if ( ! current_user_can( 'read_forum', $forum_id ) ) {
				bbp_add_error( 'bbp_edit_reply_forum_read', __( '<strong>Error</strong>: You do not have the capability to read or create new replies in this forum.', 'bbpress' ) );
			}
		}
	}

	/** Reply To **************************************************************/

	$reply_to = bbp_get_reply_to( $reply_id );

	// Use numeric $_REQUEST data for non-JS submissions
	if ( isset( $_REQUEST['bbp_reply_to'] ) && is_numeric( $_REQUEST['bbp_reply_to'] ) ) {
		$reply_to = $_REQUEST['bbp_reply_to'];
	}

	// Validate Reply To
	$reply_to = bbp_validate_reply_to( $reply_to, $reply_id );

	// Check the Reply To ID
	if ( ! empty( $reply_to ) ) {

		// User cannot read parent reply ID
		if ( ! current_user_can( 'read_reply', $reply_to ) ) {
			bbp_add_error( 'bbp_edit_reply_reply_to', __( '<strong>Error</strong>: You do not have the capability to read or create new replies to this reply.', 'bbpress' ) );
		}
	}

	/** Reply Title ***********************************************************/

	if ( ! empty( $_POST['bbp_reply_title'] ) ) {
		$reply_title = sanitize_text_field( $_POST['bbp_reply_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the reply title before updating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $reply_title The reply title before updating it.
	 * @param int $reply_id Reply id.
	 */
	$reply_title = apply_filters( 'bbp_edit_reply_pre_title', $reply_title, $reply_id );
	if ( ! is_string( $reply_title ) ) {
		$reply_title = '';
	}

	// Validate the reply title
	bbp_validate_reply_title( $reply_title );

	/** Reply Content *********************************************************/

	$reply_content = bbp_get_string_arg( $_POST, 'bbp_reply_content' );

	// Filter and sanitize

	/**
	 * Filters the reply content before updating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $reply_content The reply content before updating it.
	 * @param int $reply_id Reply id.
	 */
	$reply_content = apply_filters( 'bbp_edit_reply_pre_content', $reply_content, $reply_id );
	if ( ! is_string( $reply_content ) ) {
		$reply_content = '';
	}

	// No reply content
	if ( empty( $reply_content ) ) {
		bbp_add_error( 'bbp_edit_reply_content', __( '<strong>Error</strong>: Your reply cannot be empty.', 'bbpress' ) );
	}

	/** Reply Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, $reply_author, $reply_title, $reply_content, true ) ) {
		bbp_add_error( 'bbp_reply_moderation', __( '<strong>Error</strong>: Your reply cannot be edited at this time.', 'bbpress' ) );
	}

	/** Reply Status **********************************************************/

	// Get available reply statuses
	$reply_statuses = bbp_get_reply_statuses( $reply_id );

	// Use existing post_status
	$reply_status = $reply->post_status;

	// Maybe force into pending
	if ( bbp_is_reply_public( $reply_id ) && ! bbp_check_for_moderation( $anonymous_data, $reply_author, $reply_title, $reply_content ) ) {
		$reply_status = bbp_get_pending_status_id();

	// Check for possible posted reply status
	} elseif ( ! empty( $_POST['bbp_reply_status'] ) && in_array( $_POST['bbp_reply_status'], array_keys( $reply_statuses ), true ) ) {

		// Allow capable users to explicitly override the status
		if ( current_user_can( 'moderate', $reply_id ) ) {
			$reply_status = sanitize_key( $_POST['bbp_reply_status'] );

		// Not capable
		} else {
			bbp_add_error( 'bbp_edit_reply_status', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
		}
	}

	/** Topic Tags ************************************************************/

	// Replace allowed terms
	if ( bbp_allow_topic_tags() && isset( $_POST['bbp_topic_tags'] ) ) {
		$terms = bbp_get_topic_tag_names_for_update( $topic_id, $_POST['bbp_topic_tags'] );

	// Existing terms
	} else {
		$terms = bbp_get_topic_tag_names( $topic_id );
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for an edited reply.
	 *
	 * @since 2.0.0 bbPress (r3179)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_edit_reply_pre_extras', $reply_id );

	// A previously issued edit nonce does not satisfy a new password requirement.
	if ( ! current_user_can( 'moderate', $reply_id ) && bbp_get_password_required_id( $reply_id ) ) {
		bbp_add_error( 'bbp_edit_reply_permission', __( '<strong>Error</strong>: You do not have permission to edit that reply.', 'bbpress' ) );
	}

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $reply_data as an array
	// Just in time manipulation of reply data before being edited

	/**
	 * Filters the reply post data before updating it.
	 *
	 * @since 2.0.0 bbPress (r3223)
	 *
	 * @param array $value The reply post data before updating it.
	 */
	$reply_data = apply_filters(
		'bbp_edit_reply_pre_insert',
		array(
			'ID'           => $reply_id,
			'post_title'   => $reply_title,
			'post_content' => $reply_content,
			'post_status'  => $reply_status,
			'post_parent'  => $topic_id,
			'post_author'  => $reply_author,
			'post_type'    => bbp_get_reply_post_type()
		)
	);

	// Preserve the original reply when its first logged edit is submitted.
	$log_reply_edit = ! empty( $_POST['bbp_log_reply_edit'] ) && ( '1' === $_POST['bbp_log_reply_edit'] );
	if ( $log_reply_edit ) {
		bbp_save_initial_post_revision( $reply_id );
	}

	// Toggle revisions to avoid duplicates
	if ( post_type_supports( bbp_get_reply_post_type(), 'revisions' ) ) {
		$revisions_removed = true;
		remove_post_type_support( bbp_get_reply_post_type(), 'revisions' );
	}

	// Insert reply
	$reply_id = wp_update_post( $reply_data, true );

	// Toggle revisions back on
	if ( true === $revisions_removed ) {
		$revisions_removed = false;
		add_post_type_support( bbp_get_reply_post_type(), 'revisions' );
	}

	/** No Errors *************************************************************/

	if ( ! is_wp_error( $reply_id ) ) {
		/** Topic Tags ********************************************************/

		// Just in time manipulation of reply terms before being edited

		/**
		 * Filters the terms assigned when a reply is edited.
		 *
		 * @since 2.0.0 bbPress (r3255)
		 *
		 * @param string $terms Topic tag names assigned when a reply is edited.
		 * @param int $topic_id Topic id.
		 * @param int $reply_id Reply id.
		 */
		$terms = apply_filters( 'bbp_edit_reply_pre_set_terms', $terms, $topic_id, $reply_id );

		// Insert terms
		$terms = wp_set_post_terms( $topic_id, $terms, bbp_get_topic_tag_tax_id(), false );

		// Term error
		if ( is_wp_error( $terms ) ) {
			bbp_add_error( 'bbp_reply_tags', __( '<strong>Error</strong>: There was a problem adding the tags to the topic.', 'bbpress' ) );
		}

		// Update counts, etc...
		$saved_author_id = bbp_parse_int( get_post_field( 'post_author', $reply_id, 'raw' ) );

		/**
		 * Fires after a reply is edited.
		 *
		 * @since 2.0.0 bbPress (r2753)
		 *
		 * @param int $reply_id The reply ID.
		 * @param int $topic_id The topic ID.
		 * @param int $forum_id The forum ID.
		 * @param array $anonymous_data The anonymous data.
		 * @param int $author_id The post author ID.
		 * @param bool $is_edit Whether this is an edit.
		 * @param int $reply_to The parent reply ID.
		 */
		do_action( 'bbp_edit_reply', $reply_id, $topic_id, $forum_id, $anonymous_data, $saved_author_id, true, $reply_to );

		/** Revisions *********************************************************/

		// Revision Reason
		if ( ! empty( $_POST['bbp_reply_edit_reason'] ) ) {
			$reply_edit_reason = sanitize_text_field( $_POST['bbp_reply_edit_reason'] );
		}

		// Update revision log
		if ( $log_reply_edit ) {
			$revision_id = wp_save_post_revision( $reply_id );
			if ( ! empty( $revision_id ) ) {
				bbp_update_reply_revision_log(
					array(
						'reply_id'    => $reply_id,
						'revision_id' => $revision_id,
						'author_id'   => bbp_get_current_user_id(),
						'reason'      => $reply_edit_reason
					)
				);
			}
		}

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for an edited reply.
		 *
		 * @since 2.0.0 bbPress (r3179)
		 *
		 * @param int $reply_id The reply ID.
		 */
		do_action( 'bbp_edit_reply_post_extras', $reply_id );

		/** Redirect **********************************************************/

		// Redirect to
		$redirect_to = bbp_get_redirect_to();

		// Get the reply URL
		$reply_url = bbp_get_reply_url( $reply_id, $redirect_to );

		// Allow to be filtered

		/**
		 * Filters the redirect URL after saving the reply.
		 *
		 * @since 2.0.0 bbPress (r3265)
		 *
		 * @param string|false $reply_url The redirect URL after saving the reply, or false when unavailable.
		 * @param string $redirect_to Redirect to.
		 */
		$reply_url = apply_filters( 'bbp_edit_reply_redirect_to', $reply_url, $redirect_to );

		/** Successful Edit ***************************************************/

		// Redirect back to new reply
		bbp_redirect( $reply_url );

	/** Errors ****************************************************************/

	} else {
		$append_error = esc_html( $reply_id->get_error_message() );

		/* translators: %s: Error message(s) */
		bbp_add_error( 'bbp_reply_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found with your reply: %s Please try again.', 'bbpress' ), $append_error ) );
	}
}

/**
 * Handle all the extra meta stuff from posting a new reply or editing a reply.
 *
 * @param mixed                $reply_id       Reply ID, validated by the function.
 * @param mixed                $topic_id       Topic ID, validated by the function.
 * @param mixed                $forum_id       Forum ID, validated by the function.
 * @param array<string, mixed> $anonymous_data Sanitized anonymous poster data, if applicable.
 * @param mixed                $author_id      Reply author ID.
 * @param bool                 $is_edit        Whether this is an edit. Defaults to false.
 * @param mixed                $reply_to       Parent reply ID, validated by the function.
 *
 * @return void
 */
function bbp_update_reply( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0, $is_edit = false, $reply_to = 0 ) {

	// Validate the ID's passed from 'bbp_new_reply' action
	$reply_id = bbp_get_reply_id( $reply_id );
	$topic_id = bbp_get_topic_id( $topic_id );
	$forum_id = bbp_get_forum_id( $forum_id );
	$reply_to = bbp_validate_reply_to( $reply_to, $reply_id );

	// Get the current user ID
	$user_id  = bbp_get_current_user_id();

	// Bail if there is no reply
	if ( empty( $reply_id ) ) {
		return;
	}

	// Check author_id, fallback to current user ID
	if ( empty( $author_id ) ) {
		$author_id = $user_id;
	}

	// Check topic_id, fallback to post_parent or meta
	if ( empty( $topic_id ) ) {
		$topic_id = bbp_get_reply_topic_id( $reply_id );
	}

	// Check forum_id, fallback to post_parent or meta
	if ( ! empty( $topic_id ) && empty( $forum_id ) ) {
		$forum_id = bbp_get_topic_forum_id( $topic_id );
	}

	// Update locks
	update_post_meta( $reply_id, '_edit_last', $user_id );
	delete_post_meta( $reply_id, '_edit_lock' );

	// Forum/Topic meta (early, for use in downstream functions)
	bbp_update_reply_forum_id( $reply_id, $forum_id );
	bbp_update_reply_topic_id( $reply_id, $topic_id );
	bbp_update_reply_to      ( $reply_id, $reply_to );

	// If anonymous post, store name, email, website and ip in post_meta.
	if ( ! empty( $anonymous_data ) ) {

		// Update anonymous meta data (not cookies)
		bbp_update_anonymous_post_author( $reply_id, $anonymous_data, bbp_get_reply_post_type() );

		// Set transient for throttle check (only on new, not edit)
		if ( empty( $is_edit ) ) {
			set_transient( '_bbp_' . bbp_current_author_ip() . '_last_posted', time(), HOUR_IN_SECONDS );
		}
	}

	// Update associated topic values if this is a new reply
	if ( empty( $is_edit ) ) {

		// Update poster activity time
		bbp_update_user_last_posted( $author_id );

		// Update poster IP
		update_post_meta( $reply_id, '_bbp_author_ip', bbp_current_author_ip(), false );

		// Last active time
		$last_active_time = get_post_field( 'post_date', $reply_id );

		// Walk up ancestors and do the dirty work
		bbp_update_reply_walker( $reply_id, $last_active_time, $forum_id, $topic_id, false );
	}

	// Bump the custom query cache
	wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );
}

/**
 * Suspend the core reply walker for one topic during a parent operation.
 *
 * Other reply callbacks continue to run while this walker is suspended.
 *
 * @since 2.6.22 bbPress (r8372)
 *
 * @param int       $topic_id Topic ID.
 * @param bool|null $suspend Whether to suspend, or null to read the current state.
 * @return bool Whether the reply walker is suspended for this topic.
 */
function bbp_suspend_reply_walker( $topic_id = 0, $suspend = null ) {
	/** @var array<int, true> $suspended */
	static $suspended = array();

	$topic_id = (int) $topic_id;
	if ( $topic_id < 1 ) {
		return false;
	}

	if ( true === $suspend ) {
		$suspended[ $topic_id ] = true;
	} elseif ( false === $suspend ) {
		unset( $suspended[ $topic_id ] );
	}

	return isset( $suspended[ $topic_id ] );
}

/**
 * Walk up the ancestor tree and update reply counts and last activity.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int    $reply_id         Reply ID.
 * @param string $last_active_time Optional last active time.
 * @param int    $forum_id         Optional forum ID.
 * @param int    $topic_id         Optional topic ID.
 * @param bool   $refresh          Whether to reset previous values. Defaults to true.
 *
 * @return void
 */
function bbp_update_reply_walker( $reply_id, $last_active_time = '', $forum_id = 0, $topic_id = 0, $refresh = true ) {

	// Verify the reply ID
	$reply_id = bbp_get_reply_id( $reply_id );

	// Reply was passed
	if ( ! empty( $reply_id ) ) {

		// Get the topic ID if none was passed
		if ( empty( $topic_id ) ) {
			$topic_id = bbp_get_reply_topic_id( $reply_id );
		}

		// Get the forum ID if none was passed
		if ( empty( $forum_id ) ) {
			$forum_id = bbp_get_reply_forum_id( $reply_id );
		}
	}

	// Enclosing topic changes refresh the topic and forum after their replies.
	if ( in_array( current_filter(), array( 'bbp_deleted_reply', 'bbp_trashed_reply', 'bbp_untrashed_reply' ), true ) && bbp_suspend_reply_walker( $topic_id ) ) {
		return;
	}

	// Set the active_id based on topic_id/reply_id
	$active_id = empty( $reply_id ) ? $topic_id : $reply_id;

	// Setup ancestors array to walk up
	$ancestors = array_values( array_unique( array_merge( array( $topic_id, $forum_id ), (array) get_post_ancestors( $topic_id ) ) ) );

	// If we want a full refresh, unset any of the possibly passed variables
	if ( true === $refresh ) {
		$forum_id = $topic_id = $reply_id = $active_id = $last_active_time = 0;
	}

	// Walk up ancestors
	if ( ! empty( $ancestors ) ) {
		foreach ( $ancestors as $ancestor ) {

			// Reply meta relating to most recent reply
			// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
			if ( bbp_is_reply( $ancestor ) ) {
				// @todo - hierarchical replies

			// Topic meta relating to most recent reply
			} elseif ( bbp_is_topic( $ancestor ) ) {

				// Only update if reply is public
				if ( ( true === $refresh ) || bbp_is_reply_public( $reply_id ) ) {

					// Last reply and active ID's
					bbp_update_topic_last_reply_id ( $ancestor, $reply_id  );
					bbp_update_topic_last_active_id( $ancestor, $active_id );

					// Get the last active time if none was passed
					$topic_last_active_time = $last_active_time;
					if ( empty( $last_active_time ) ) {
						$topic_active_id        = bbp_get_topic_last_active_id( $ancestor );
						$topic_last_active_time = ! empty( $topic_active_id ) ? get_post_field( 'post_date', $topic_active_id ) : '';
					}

					bbp_update_topic_last_active_time( $ancestor, $topic_last_active_time );
				}

				// Only update reply count if we've deleted a reply
				if ( in_array( current_filter(), array( 'bbp_deleted_reply', 'save_post' ), true ) ) {
					bbp_update_topic_reply_count(        $ancestor );
					bbp_update_topic_reply_count_hidden( $ancestor );
					bbp_update_topic_voice_count(        $ancestor );
				}

			// Forum meta relating to most recent topic
			} elseif ( bbp_is_forum( $ancestor ) ) {

				// Only update if both reply and topic are public
				if ( ( true === $refresh ) || ( bbp_is_reply_public( $reply_id ) && bbp_is_topic_public( $topic_id ) ) ) {

					// Last topic and reply ID's
					bbp_update_forum_last_topic_id( $ancestor, $topic_id );
					bbp_update_forum_last_reply_id( $ancestor, $reply_id );

					// Last Active
					bbp_update_forum_last_active_id( $ancestor, $active_id );

					// Get the last active time if none was passed
					$forum_last_active_time = $last_active_time;
					if ( empty( $last_active_time ) ) {
						$forum_active_id        = bbp_get_forum_last_active_id( $ancestor );
						$forum_last_active_time = ! empty( $forum_active_id ) ? get_post_field( 'post_date', $forum_active_id ) : '';
					}

					bbp_update_forum_last_active_time( $ancestor, $forum_last_active_time );
				}

				// Only update reply count if we've deleted a reply
				if ( in_array( current_filter(), array( 'bbp_deleted_reply', 'save_post' ), true ) ) {
					bbp_update_forum_reply_count(        $ancestor );
					bbp_update_forum_reply_count_hidden( $ancestor );
				}
			}
		}
	}
}

/** Reply Updaters ************************************************************/

/**
 * Update the reply with its forum id it is in.
 *
 * @since 2.0.0 bbPress (r2858)
 *
 * @param int $reply_id Optional. Reply id to update.
 * @param int $forum_id Optional. Forum id.
 * @return int Forum ID of the reply.
 */
function bbp_update_reply_forum_id( $reply_id = 0, $forum_id = 0 ) {

	// Validation
	$reply_id = bbp_get_reply_id( $reply_id );
	$forum_id = bbp_get_forum_id( $forum_id );

	// If no forum_id was passed, walk up ancestors and look for forum type
	if ( empty( $forum_id ) ) {

		// Get ancestors
		$ancestors = get_post_ancestors( $reply_id );

		// Loop through ancestors
		if ( ! empty( $ancestors ) ) {
			foreach ( $ancestors as $ancestor ) {

				// Get first parent that is a forum
				if ( get_post_field( 'post_type', $ancestor ) === bbp_get_forum_post_type() ) {
					$forum_id = $ancestor;

					// Found a forum, so exit the loop and continue
					continue;
				}
			}
		}
	}

	// Update the forum ID
	$retval = bbp_update_forum_id( $reply_id, $forum_id );

	/**
	 * Filters the forum ID of the reply.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $retval Forum ID of the reply.
	 * @param int $reply_id Reply id to update.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_update_reply_forum_id', $retval, $reply_id, $forum_id );
}

/**
 * Refresh a draft or scheduled reply's forum when it changes status.
 *
 * @since 2.6.23 bbPress (r8649)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Previous post status.
 * @param WP_Post $post       Reply post object.
 * @return void
 */
function bbp_update_reply_forum_id_on_status_change( $new_status, $old_status, $post ) {
	$unsynced_statuses = array( 'draft', 'future' );
	if ( ! ( $post instanceof WP_Post ) || ( bbp_get_reply_post_type() !== $post->post_type ) || ! in_array( $old_status, $unsynced_statuses, true ) || in_array( $new_status, $unsynced_statuses, true ) ) {
		return;
	}

	$topic = get_post( $post->post_parent );
	if ( ! empty( $topic ) && ( bbp_get_topic_post_type() === $topic->post_type ) ) {
		bbp_update_reply_forum_id( $post->ID, $topic->post_parent );
	}
}

/**
 * Update the reply with its topic id it is in.
 *
 * @since 2.0.0 bbPress (r2858)
 *
 * @param int $reply_id Optional. Reply id to update.
 * @param int $topic_id Optional. Topic id.
 * @return int Topic ID of the reply.
 */
function bbp_update_reply_topic_id( $reply_id = 0, $topic_id = 0 ) {

	// Validation
	$reply_id = bbp_get_reply_id( $reply_id );
	$topic_id = bbp_get_topic_id( $topic_id );

	// If no topic_id was passed, walk up ancestors and look for topic type
	if ( empty( $topic_id ) ) {

		// Get ancestors
		$ancestors = (array) get_post_ancestors( $reply_id );

		// Loop through ancestors
		if ( ! empty( $ancestors ) ) {
			foreach ( $ancestors as $ancestor ) {

				// Get first parent that is a topic
				if ( get_post_field( 'post_type', $ancestor ) === bbp_get_topic_post_type() ) {
					$topic_id = $ancestor;

					// Found a topic, so exit the loop and continue
					continue;
				}
			}
		}
	}

	// Update the topic ID
	$retval = bbp_update_topic_id( $reply_id, $topic_id );

	/**
	 * Filters the topic ID of the reply.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $retval Topic ID of the reply.
	 * @param int $reply_id Reply id to update.
	 * @param int $topic_id Topic id.
	 */
	return (int) apply_filters( 'bbp_update_reply_topic_id', $retval, $reply_id, $topic_id );
}

/**
 * Update the meta data with its parent reply-to id, of a reply.
 *
 * @since 2.4.0 bbPress (r4944)
 *
 * @param int $reply_id Reply id to update.
 * @param int $reply_to Optional. Reply to id.
 * @return int Parent reply ID.
 */
function bbp_update_reply_to( $reply_id = 0, $reply_to = 0 ) {

	// Validation
	$reply_id = bbp_get_reply_id( $reply_id );
	$reply_to = bbp_validate_reply_to( $reply_to, $reply_id );

	// Update or delete the `reply_to` postmeta
	if ( ! empty( $reply_id ) ) {

		// Update the reply to
		if ( ! empty( $reply_to ) ) {
			$reply_to = bbp_update_reply_to_id( $reply_id, $reply_to );

		// Delete the reply to
		} else {
			delete_post_meta( $reply_id, '_bbp_reply_to' );
		}
	}

	/**
	 * Filters the parent reply ID.
	 *
	 * @since 2.4.0 bbPress (r4944)
	 *
	 * @param int $reply_to Parent reply ID.
	 * @param int $reply_id Reply id to update.
	 */
	return (int) apply_filters( 'bbp_update_reply_to', $reply_to, $reply_id );
}

/**
 * Get all ancestors to a reply.
 *
 * Because settings can be changed, this function does not care if hierarchical
 * replies are active or to what depth.
 *
 * @since 2.6.0 bbPress (r5390)
 *
 * @param int $reply_id Reply ID whose ancestors are requested.
 * @return array<int, int>
 */
function bbp_get_reply_ancestors( $reply_id = 0 ) {

	// Validation
	$reply_id  = bbp_get_reply_id( $reply_id );
	$ancestors = array();

	// Reply id is valid
	if ( ! empty( $reply_id ) ) {

		// Try to get reply parent
		$reply_to = bbp_get_reply_to( $reply_id );

		// Reply has a hierarchical parent
		if ( ! empty( $reply_to ) ) {

			// Setup the current ID and current post as an ancestor
			$id        = $reply_to;
			$ancestors = array( $reply_to );

			// Get parent reply
			// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			while ( $ancestor = bbp_get_reply( $id ) ) {

				// Does parent have a parent?
				$grampy_id = bbp_get_reply_to( $ancestor->ID );

				// Loop detection: If the ancestor has been seen before, break.
				if ( empty( $grampy_id ) || empty( $ancestor->post_parent ) || ( $grampy_id === $reply_id ) || in_array( $grampy_id, $ancestors, true ) ) {
					break;
				}

				$id = $ancestors[] = $grampy_id;
			}
		}
	}

	/**
	 * Filters all ancestors to a reply.
	 *
	 * @since 2.6.0 bbPress (r5390)
	 *
	 * @param array<int, int> $ancestors All ancestors to a reply.
	 * @param int $reply_id Reply ID whose ancestors are requested.
	 */
	return (array) apply_filters( 'bbp_get_reply_ancestors', $ancestors, $reply_id );
}

/**
 * Update the revision log of the reply.
 *
 * @since 2.0.0 bbPress (r2782)
 *
 * @param array<string, mixed> $args Reply ID, author ID, edit reason, and revision ID.
 * @return array<array-key, mixed> Updated revision log.
 */
function bbp_update_reply_revision_log( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'reason'      => '',
			'reply_id'    => 0,
			'author_id'   => 0,
			'revision_id' => 0
		),
		'update_reply_revision_log'
	);

	// Populate the variables
	$reply_id         = is_numeric( $r['reply_id'] ) ? $r['reply_id'] : 0;
	$author_id        = is_numeric( $r['author_id'] ) ? $r['author_id'] : 0;
	$reason           = bbp_get_string_arg( $r, 'reason' );
	$r['reason']      = bbp_format_revision_reason( $reason );
	$r['reply_id']    = bbp_get_reply_id( $reply_id );
	$r['author_id']   = bbp_get_user_id ( $author_id, false, true );
	$r['revision_id'] = bbp_parse_int( $r['revision_id'] );

	// Get the logs and append the new one to those
	$revision_log                      = bbp_get_reply_raw_revision_log( $r['reply_id'] );
	$revision_log[ $r['revision_id'] ] = array(
		'author' => $r['author_id'],
		'reason' => $r['reason']
	);

	// Finally, update
	update_post_meta( $r['reply_id'], '_bbp_revision_log', $revision_log );

	/**
	 * Filters the updated revision log.
	 *
	 * @since 2.0.0 bbPress (r2914)
	 *
	 * @param array<array-key, mixed> $revision_log Updated revision log.
	 * @param int $reply_id Reply id.
	 */
	return apply_filters( 'bbp_update_reply_revision_log', $revision_log, $r['reply_id'] );
}

/**
 * Move reply handler.
 *
 * Handles the front end move reply submission.
 *
 * @since 2.3.0 bbPress (r4522)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_move_reply_handler( $action = '' ) {

	// Bail if action is not 'bbp-move-reply'
	if ( 'bbp-move-reply' !== $action ) {
		return;
	}

	// Prevent debug notices
	$move_reply_id = $destination_topic_id = 0;
	$destination_topic_title = '';
	$destination_topic = $move_reply = $source_topic = '';

	/** Move Reply ***********************************************************/

	if ( empty( $_POST['bbp_reply_id'] ) ) {
		bbp_add_error( 'bbp_move_reply_reply_id', __( '<strong>Error</strong>: A reply ID is required.', 'bbpress' ) );
	} else {
		$move_reply_id = bbp_parse_int( $_POST['bbp_reply_id'] );
	}

	$move_reply = bbp_get_reply( $move_reply_id );

	// Reply exists
	if ( ! ( $move_reply instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_mover_reply_r_not_found', __( '<strong>Error</strong>: The reply you want to move was not found.', 'bbpress' ) );
	}

	/** Topic to Move From ***************************************************/

	// Get the current topic a reply is in
	if ( $move_reply instanceof WP_Post ) {
		$source_topic = bbp_get_topic( $move_reply->post_parent );
	}

	// No topic
	if ( ! ( $source_topic instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_move_reply_source_not_found', __( '<strong>Error</strong>: The topic you want to move from was not found.', 'bbpress' ) );
	}

	// Nonce check failed
	$nonce_reply_id = ( $move_reply instanceof WP_Post ) ? $move_reply->ID : $move_reply_id;
	if ( ! bbp_verify_nonce_request( 'bbp-move-reply_' . $nonce_reply_id ) ) {
		bbp_add_error( 'bbp_move_reply_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// User must moderate and edit the source topic
	if ( ( $source_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $source_topic->ID ) || ! current_user_can( 'edit_topic', $source_topic->ID ) ) ) {
		bbp_add_error( 'bbp_move_reply_source_permission', __( '<strong>Error</strong>: You do not have permission to edit the source topic.', 'bbpress' ) );
	}

	// How to move
	$move_option = bbp_get_string_arg( $_POST, 'bbp_reply_move_option' );
	$move_option = trim( $move_option );

	// Invalid move option
	if ( empty( $move_option ) || ! in_array( $move_option, array( 'existing', 'topic' ), true ) ) {
		bbp_add_error( 'bbp_move_reply_option', __( '<strong>Error</strong>: You need to choose a valid move option.', 'bbpress' ) );

	// Valid move option
	} else {

		// What kind of move
		switch ( $move_option ) {

			// Into an existing topic
			case 'existing' :

				// Get destination topic id
				if ( empty( $_POST['bbp_destination_topic'] ) ) {
					bbp_add_error( 'bbp_move_reply_destination_id', __( '<strong>Error</strong>: A topic ID is required.', 'bbpress' ) );
				} else {
					$destination_topic_id = bbp_parse_int( $_POST['bbp_destination_topic'] );
				}

				// Get the destination topic
				$destination_topic = bbp_get_topic( $destination_topic_id );

				// No destination topic
				if ( ! ( $destination_topic instanceof WP_Post ) ) {
					bbp_add_error( 'bbp_move_reply_destination_not_found', __( '<strong>Error</strong>: The topic you want to move to was not found.', 'bbpress' ) );
				}

				// User must moderate and edit the destination topic
				if ( ( $destination_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $destination_topic->ID ) || ! current_user_can( 'edit_topic', $destination_topic->ID ) ) ) {
					bbp_add_error( 'bbp_move_reply_destination_permission', __( '<strong>Error</strong>: You do not have permission to edit the destination topic.', 'bbpress' ) );
				}

				// Bail before moving the reply if there are errors
				if ( bbp_has_errors() || ! ( $move_reply instanceof WP_Post ) || ! ( $source_topic instanceof WP_Post ) || ! ( $destination_topic instanceof WP_Post ) ) {
					break;
				}

				// Bump the reply position
				$reply_position = bbp_get_topic_reply_count( $destination_topic->ID, true ) + 1;

				// Update the reply
				wp_update_post(
					array(
						'ID'          => $move_reply->ID,
						'post_title'  => '',
						'post_name'   => false, // will be automatically generated
						'post_parent' => $destination_topic->ID,
						'menu_order'  => $reply_position,
						'guid'        => ''
					)
				);

				// Adjust reply meta values
				bbp_update_reply_topic_id( $move_reply->ID, $destination_topic->ID );
				bbp_update_reply_forum_id( $move_reply->ID, bbp_get_topic_forum_id( $destination_topic->ID ) );

				break;

			// Move reply to a new topic
			case 'topic' :
			default :
				// User needs to be able to publish topics
				if ( current_user_can( 'publish_topics' ) ) {

					// Bail before converting the reply if there are errors
					if ( bbp_has_errors() || ! ( $move_reply instanceof WP_Post ) || ! ( $source_topic instanceof WP_Post ) ) {
						break;
					}

					// Use the new title that was passed
					if ( ! empty( $_POST['bbp_reply_move_destination_title'] ) ) {
						$destination_topic_title = sanitize_text_field( $_POST['bbp_reply_move_destination_title'] );

					// Use the source topic title
					} else {
						$destination_topic_title = $source_topic->post_title;
					}

					// Filter the new topic title
					/** This filter is documented in src/includes/topics/functions.php. */
					$destination_topic_title = apply_filters( 'bbp_new_topic_pre_title', $destination_topic_title );
					$destination_topic_title = bbp_parse_string( $destination_topic_title );

					// Validate the topic title
					bbp_validate_topic_title( $destination_topic_title );

					// Bail before converting the reply if there are errors
					if ( bbp_has_errors() ) {
						break;
					}

					// Update the topic
					$destination_topic_id = wp_update_post(
						array(
							'ID'          => $move_reply->ID,
							'post_title'  => $destination_topic_title,
							'post_name'   => false,
							'post_type'   => bbp_get_topic_post_type(),
							'post_parent' => $source_topic->post_parent,
							'guid'        => ''
						),
						true
					);

					// Get the topic if conversion succeeded
					if ( ! is_wp_error( $destination_topic_id ) ) {
						$destination_topic = bbp_get_topic( $destination_topic_id );
					}

					// Report a failed conversion
					if ( ! ( $destination_topic instanceof WP_Post ) ) {
						bbp_add_error( 'bbp_move_reply_destination_reply', __( '<strong>Error</strong>: There was a problem converting the reply into the topic. Please try again.', 'bbpress' ) );
					} else {
						// Make sure the new topic knows its a topic
						bbp_update_topic_topic_id( $move_reply->ID );
						bbp_update_topic_forum_id( $move_reply->ID, $source_topic->post_parent );
					}

				// User cannot publish posts
				} else {
					bbp_add_error( 'bbp_move_reply_destination_permission', __( '<strong>Error</strong>: You do not have permission to create new topics. The reply could not be converted into a topic.', 'bbpress' ) );
				}

				break;
		}
	}

	// Bail if there are errors
	if ( bbp_has_errors() || ! ( $move_reply instanceof WP_Post ) || ! ( $source_topic instanceof WP_Post ) || ! ( $destination_topic instanceof WP_Post ) ) {
		return;
	}

	/** No Errors - Clean Up **************************************************/

	// Update counts, etc...
	/**
	 * Fires before a reply is moved to another topic.
	 *
	 * @since 2.3.0 bbPress (r4522)
	 *
	 * @param int $move_reply_id The move reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_pre_move_reply', $move_reply->ID, $source_topic->ID, $destination_topic->ID );

	/** Date Check ************************************************************/

	// Check if the destination topic is older than the move reply
	if ( strtotime( $move_reply->post_date ) < strtotime( $destination_topic->post_date ) ) {

		// Set destination topic post_date to 1 second before from reply
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		$destination_post_date = date( 'Y-m-d H:i:s', strtotime( $move_reply->post_date ) - 1 );

		// Update destination topic
		wp_update_post(
			array(
				'ID'            => $destination_topic->ID,
				'post_date'     => $destination_post_date,
				'post_date_gmt' => get_gmt_from_date( $destination_post_date )
			)
		);
	}

	// Set the last reply ID and freshness to the move_reply
	$last_reply_id = $move_reply->ID;
	$freshness     = $move_reply->post_date;

	// Get the reply to
	$parent = bbp_get_reply_to( $move_reply->ID );

	// Fix orphaned children
	$children = get_posts(
		array(
			'post_type'  => bbp_get_reply_post_type(),
			'meta_key'   => '_bbp_reply_to',
			'meta_type'  => 'NUMERIC',
			'meta_value' => $move_reply->ID,
		)
	);

	foreach ( $children as $child ) {
		bbp_update_reply_to( $child->ID, $parent );
	}

	// Remove reply_to from moved reply
	delete_post_meta( $move_reply->ID, '_bbp_reply_to' );

	// It is a new topic and we need to set some default metas to make
	// the topic display in bbp_has_topics() list
	if ( 'topic' === $move_option ) {
		bbp_update_topic_last_reply_id   ( $destination_topic->ID, $last_reply_id );
		bbp_update_topic_last_active_id  ( $destination_topic->ID, $last_reply_id );
		bbp_update_topic_last_active_time( $destination_topic->ID, $freshness     );

	// Otherwise update the existing destination topic
	} else {
		bbp_update_topic_last_reply_id   ( $destination_topic->ID );
		bbp_update_topic_last_active_id  ( $destination_topic->ID );
		bbp_update_topic_last_active_time( $destination_topic->ID );
	}

	// Update source topic ID last active
	bbp_update_topic_last_reply_id   ( $source_topic->ID );
	bbp_update_topic_last_active_id  ( $source_topic->ID );
	bbp_update_topic_last_active_time( $source_topic->ID );

	/** Successful Move ******************************************************/

	// Update counts, etc...
	/**
	 * Fires after a reply is moved to another topic.
	 *
	 * @since 2.3.0 bbPress (r4522)
	 *
	 * @param int $move_reply_id The move reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_post_move_reply', $move_reply->ID, $source_topic->ID, $destination_topic->ID );

	// Redirect back to the topic
	bbp_redirect( bbp_get_topic_permalink( $destination_topic->ID ) );
}

/**
 * Fix counts on reply move.
 *
 * When a reply is moved, update the counts of source and destination topic
 * and their forums.
 *
 * @since 2.3.0 bbPress (r4522)
 * @since 2.6.17 bbPress (r7467) Recount both forums and topic engagements.
 *
 * @param int $move_reply_id Move reply id.
 * @param int $source_topic_id Source topic id.
 * @param int $destination_topic_id Destination topic id.
 *
 * @return void
 */
function bbp_move_reply_count( $move_reply_id, $source_topic_id, $destination_topic_id ) {
	$source_forum_id      = bbp_get_topic_forum_id( $source_topic_id );
	$destination_forum_id = bbp_get_topic_forum_id( $destination_topic_id );

	// A reply converted into a topic changes its forum's topic counts
	if ( bbp_is_topic( $move_reply_id ) ) {
		bbp_update_forum_topic_count( $destination_forum_id, true );
		bbp_update_forum_topic_count_hidden( $destination_forum_id, false, true );

		// Transfer the public contribution between count types
		if ( bbp_is_topic_published( $move_reply_id ) ) {
			$user_id = bbp_get_topic_author_id( $move_reply_id );
			bbp_bump_user_reply_count( $user_id, -1 );
			bbp_bump_user_topic_count( $user_id, 1 );
		}
	}

	// Recount replies in both forums
	foreach ( bbp_get_unique_array_values( array( $source_forum_id, $destination_forum_id ) ) as $forum_id ) {
		bbp_update_forum_reply_count( $forum_id, true );
		bbp_update_forum_reply_count_hidden( $forum_id, true );
	}

	// Topic reply counts
	bbp_update_topic_reply_count( $source_topic_id      );
	bbp_update_topic_reply_count( $destination_topic_id );

	// Topic hidden reply counts
	bbp_update_topic_reply_count_hidden( $source_topic_id      );
	bbp_update_topic_reply_count_hidden( $destination_topic_id );

	// Topic engagement and voice counts
	bbp_recalculate_topic_engagements( $source_topic_id      );
	bbp_recalculate_topic_engagements( $destination_topic_id );
	bbp_update_topic_voice_count( $source_topic_id      );
	bbp_update_topic_voice_count( $destination_topic_id );

	/**
	 * Fires while updating reply counts after a move.
	 *
	 * @since 2.3.0 bbPress (r4522)
	 *
	 * @param int $move_reply_id The move reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_move_reply_count', $move_reply_id, $source_topic_id, $destination_topic_id );
}

/** Reply Actions *************************************************************/

/**
 * Handles the front end spamming/unspamming and trashing/untrashing/deleting of
 * replies.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_toggle_reply_handler( $action = '' ) {

	// Bail if required GET actions aren't passed
	if ( empty( $_GET['reply_id'] ) ) {
		return;
	}

	// What's the reply id?
	$reply_id = bbp_get_reply_id( bbp_parse_int( $_GET['reply_id'] ) );

	// Get possible reply-handler toggles
	$toggles = bbp_get_reply_toggles( $reply_id );

	// Bail if action isn't meant for this function
	if ( ! in_array( $action, $toggles, true ) ) {
		return;
	}

	// Make sure reply exists
	$reply = bbp_get_reply( $reply_id );
	$reply_exists = ! empty( $reply );
	if ( ! $reply_exists ) {
		bbp_add_error( 'bbp_toggle_reply_missing', __( '<strong>Error</strong>: This reply could not be found or no longer exists.', 'bbpress' ) );
	}

	// What is the user doing here?
	$can_edit   = $reply_exists && current_user_can( 'edit_reply', $reply_id );
	$can_manage = false;
	if ( $can_edit ) {
		$can_manage = ( 'bbp_toggle_reply_trash' === $action )
			? current_user_can( 'delete_reply', $reply_id )
			: current_user_can( 'moderate', $reply_id );
	}
	$can_toggle = $can_edit && $can_manage;
	if ( $reply_exists && ! $can_toggle ) {
		bbp_add_error( 'bbp_toggle_reply_permission', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
	}

	if ( bbp_has_errors() || ! $reply_exists || ! $can_toggle ) {
		return;
	}

	// Sub-action?
	$sub_action = ! empty( $_GET['sub_action'] )
		? sanitize_key( $_GET['sub_action'] )
		: false;

	// Preliminary array
	$post_data = array( 'ID' => $reply_id );

	// Do the reply toggling
	$retval = bbp_toggle_reply(
		array(
			'id'         => $reply_id,
			'action'     => $action,
			'sub_action' => $sub_action,
			'data'       => $post_data
		)
	);

	// Do additional reply toggle actions
	/**
	 * Fires after a reply moderation action is handled.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param mixed $retval The moderation result.
	 * @param array $post_data The post data.
	 * @param string $action The action.
	 */
	do_action( 'bbp_toggle_reply_handler', $retval['status'], $post_data, $action );

	// Redirect back to reply
	if ( ( false !== $retval['status'] ) && ! is_wp_error( $retval['status'] ) ) {
		bbp_redirect( $retval['redirect_to'] );

	// Handle errors
	} else {
		$message = bbp_get_string_arg( $retval, 'message' );
		bbp_add_error( 'bbp_toggle_reply', $message );
	}
}

/**
 * Do the actual reply toggling.
 *
 * This function is used by `bbp_toggle_reply_handler()` to do the actual heavy
 * lifting when it comes to toggling replies. It only really makes sense to call
 * within that context, so if you need to call this function directly, make sure
 * you're also doing what the handler does too.
 *
 * @since 2.6.0 bbPress (r6133)
 * @access private
 *
 * @param array<string, mixed> $args Reply ID, action, and related toggle settings.
 * @return array<string, mixed>
 */
function bbp_toggle_reply( $args = array() ) {

	// Parse the arguments
	$r = bbp_parse_args(
		$args,
		array(
			'id'         => 0,
			'action'     => '',
			'sub_action' => '',
			'data'       => array()
		)
	);
	$r['id'] = bbp_parse_int( $r['id'] );

	// Build the nonce suffix
	$nonce_suffix = bbp_get_reply_post_type() . '_' . $r['id'];

	// Default return values
	$retval = array(
		'status'      => 0,
		'message'     => '',
		'redirect_to' => bbp_get_reply_url( $r['id'], bbp_get_redirect_to() ),
		'view_all'    => false
	);

	// What action are we trying to perform?
	switch ( $r['action'] ) {

		// Toggle approve
		case 'bbp_toggle_reply_approve' :
			check_ajax_referer( "approve-{$nonce_suffix}" );

			$is_approve         = bbp_is_reply_pending( $r['id'] );
			$retval['status']   = $is_approve ? bbp_approve_reply( $r['id'] ) : bbp_unapprove_reply( $r['id'] );
			$retval['message']  = $is_approve ? __( '<strong>Error</strong>: There was a problem approving the reply.', 'bbpress' ) : __( '<strong>Error</strong>: There was a problem unapproving the reply.', 'bbpress' );
			$retval['view_all'] = ! $is_approve;

			break;

		// Toggle spam
		case 'bbp_toggle_reply_spam' :
			check_ajax_referer( "spam-{$nonce_suffix}" );

			$is_spam            = bbp_is_reply_spam( $r['id'] );
			$retval['status']   = $is_spam ? bbp_unspam_reply( $r['id'] ) : bbp_spam_reply( $r['id'] );
			$retval['message']  = $is_spam ? __( '<strong>Error</strong>: There was a problem unmarking the reply as spam.', 'bbpress' ) : __( '<strong>Error</strong>: There was a problem marking the reply as spam.', 'bbpress' );
			$retval['view_all'] = ! $is_spam;

			break;

		// Toggle trash
		case 'bbp_toggle_reply_trash' :

			// Which subaction?
			switch ( $r['sub_action'] ) {
				case 'trash':
					check_ajax_referer( "trash-{$nonce_suffix}" );

					$retval['view_all'] = true;
					$retval['status']   = wp_trash_post( $r['id'] );
					$retval['message']  = __( '<strong>Error</strong>: There was a problem trashing the reply.', 'bbpress' );

					break;

				case 'untrash':
					check_ajax_referer( "untrash-{$nonce_suffix}" );

					$retval['status']  = wp_untrash_post( $r['id'] );
					$retval['message'] = __( '<strong>Error</strong>: There was a problem untrashing the reply.', 'bbpress' );

					break;

				case 'delete':
					check_ajax_referer( "delete-{$nonce_suffix}" );

					$retval['status']  = wp_delete_post( $r['id'] );
					$retval['message'] = __( '<strong>Error</strong>: There was a problem deleting the reply.', 'bbpress' );

					break;
			}

			break;
	}

	// Use the destination status position for successful reply redirects.
	if ( ! empty( $retval['status'] ) && ! is_wp_error( $retval['status'] ) && get_post_status( $r['id'] ) ) {
		$retval['redirect_to'] = bbp_get_reply_url( $r['id'], bbp_get_redirect_to() );
	}

	// Add view all if needed
	if ( ! empty( $retval['view_all'] ) ) {
		$retval['redirect_to'] = bbp_add_view_all( $retval['redirect_to'], true );
	}

	/**
	 * Filters the result of a reply moderation action.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param array<string, mixed> $retval The result of a reply moderation action.
	 * @param array $r Arguments.
	 * @param array<string, mixed> $args Reply ID, action, and related toggle settings.
	 */
	return apply_filters( 'bbp_toggle_reply', $retval, $r, $args );
}

/** Helpers *******************************************************************/

/**
 * Return an associative array of available reply statuses.
 *
 * @since 2.6.0 bbPress (r5399)
 *
 * @param int $reply_id Optional. Reply id.
 *
 * @return array<string, string>
 */
function bbp_get_reply_statuses( $reply_id = 0 ) {

	/**
	 * Filters an associative array of available reply statuses.
	 *
	 * @since 2.6.0 bbPress (r5399)
	 *
	 * @param array<string, string> $value An associative array of available reply statuses.
	 * @param int $reply_id Reply id.
	 */
	return (array) apply_filters(
		'bbp_get_reply_statuses',
		array(
			bbp_get_public_status_id()  => _x( 'Publish', 'Publish the reply',     'bbpress' ),
			bbp_get_spam_status_id()    => _x( 'Spam',    'Spam the reply',        'bbpress' ),
			bbp_get_trash_status_id()   => _x( 'Trash',   'Trash the reply',       'bbpress' ),
			bbp_get_pending_status_id() => _x( 'Pending', 'Mark reply as pending', 'bbpress' )
		),
		$reply_id
	);
}

/**
 * Return array of available reply toggle actions.
 *
 * @since 2.6.0 bbPress (r6134)
 *
 * @param int $reply_id Optional. Reply id.
 *
 * @return array<array-key, string>
 */
function bbp_get_reply_toggles( $reply_id = 0 ) {

	/**
	 * Filters the array of available reply toggle actions.
	 *
	 * @since 2.6.0 bbPress (r6134)
	 *
	 * @param array<array-key, string> $value The array of available reply toggle actions.
	 * @param int $reply_id Reply id.
	 */
	return (array) apply_filters(
		'bbp_get_toggle_reply_actions',
		array(
			'bbp_toggle_reply_spam',
			'bbp_toggle_reply_trash',
			'bbp_toggle_reply_approve'
		),
		$reply_id
	);
}

/**
 * Return array of public reply statuses.
 *
 * @since 2.6.0 bbPress (r6706)
 *
 * @return array<array-key, string>
 */
function bbp_get_public_reply_statuses() {
	$statuses = array(
		bbp_get_public_status_id()
	);

	/**
	 * Filters the array of public reply statuses.
	 *
	 * @since 2.6.0 bbPress (r6706)
	 *
	 * @param array<array-key, string> $statuses The array of public reply statuses.
	 */
	return (array) apply_filters( 'bbp_get_public_reply_statuses', $statuses );
}

/**
 * Return array of non-public reply statuses.
 *
 * @since 2.6.0 bbPress (r6791)
 *
 * @return array<array-key, string>
 */
function bbp_get_non_public_reply_statuses() {
	$statuses = array(
		bbp_get_trash_status_id(),
		bbp_get_spam_status_id(),
		bbp_get_pending_status_id()
	);

	/**
	 * Filters the array of non-public reply statuses.
	 *
	 * @since 2.6.0 bbPress (r6791)
	 *
	 * @param array<array-key, string> $statuses The array of non-public reply statuses.
	 */
	return (array) apply_filters( 'bbp_get_non_public_reply_statuses', $statuses );
}

/** Reply Actions *************************************************************/

/**
 * Marks a reply as spam.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $reply_id Reply id.
 * @return int|false|null Reply ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_spam_reply( $reply_id = 0 ) {

	// Get reply
	$reply = bbp_get_reply( $reply_id );
	if ( ! ( $reply instanceof WP_Post ) ) {
		return $reply;
	}

	// Bail if already spam
	if ( bbp_get_spam_status_id() === $reply->post_status ) {
		return false;
	}

	// Execute pre spam code
	/**
	 * Fires before a reply is marked as spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_spam_reply', $reply_id );

	// Add the original post status as post meta for future restoration
	add_post_meta( $reply_id, '_bbp_spam_meta_status', $reply->post_status );

	// Set post status to spam
	$reply->post_status = bbp_get_spam_status_id();

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update the reply
	$reply_id = wp_update_post( $reply );

	// Execute post spam code
	/**
	 * Fires after a reply is marked as spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_spammed_reply', $reply_id );

	// Return reply_id
	return $reply_id;
}

/**
 * Unspams a reply.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $reply_id Reply id.
 * @return int|false|null Reply ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_unspam_reply( $reply_id = 0 ) {

	// Get reply
	$reply = bbp_get_reply( $reply_id );
	if ( ! ( $reply instanceof WP_Post ) ) {
		return $reply;
	}

	// Bail if already not spam
	if ( bbp_get_spam_status_id() !== $reply->post_status ) {
		return false;
	}

	// Execute pre unspam code
	/**
	 * Fires before a reply is removed from spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_unspam_reply', $reply_id );

	// Get pre spam status
	$previous_status    = get_post_meta( $reply_id, '_bbp_spam_meta_status', true );
	$reply->post_status = bbp_parse_string( $previous_status );

	// If no previous status, default to publish
	if ( empty( $reply->post_status ) ) {
		$reply->post_status = bbp_get_public_status_id();
	}

	// Delete pre spam meta
	delete_post_meta( $reply_id, '_bbp_spam_meta_status' );

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update the reply
	$reply_id = wp_update_post( $reply );

	// Execute post unspam code
	/**
	 * Fires after a reply is removed from spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_unspammed_reply', $reply_id );

	// Return reply_id
	return $reply_id;
}

/**
 * Approves a reply.
 *
 * @since 2.6.0 bbPress (r5506)
 *
 * @param int $reply_id Reply id.
 * @return int|false|null Reply ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_approve_reply( $reply_id = 0 ) {

	// Get reply
	$reply = bbp_get_reply( $reply_id );
	if ( ! ( $reply instanceof WP_Post ) ) {
		return $reply;
	}

	// Get new status
	$status = bbp_get_public_status_id();

	// Bail if already approved
	if ( $status === $reply->post_status ) {
		return false;
	}

	// Execute pre pending code
	/**
	 * Fires before a reply is approved.
	 *
	 * @since 2.6.0 bbPress (r5506)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_approve_reply', $reply_id );

	// Set publish status
	$reply->post_status = $status;

	// Set a missing post date GMT - prevents post_date override in wp_update_post()
	if ( '0000-00-00 00:00:00' === $reply->post_date_gmt ) {
		$reply->post_date_gmt = get_gmt_from_date( $reply->post_date );
	}

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update reply
	$reply_id = wp_update_post( $reply );

	// Execute post pending code
	/**
	 * Fires after a reply is approved.
	 *
	 * @since 2.6.0 bbPress (r5506)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_approved_reply', $reply_id );

	// Return reply_id
	return $reply_id;
}

/**
 * Unapproves a reply.
 *
 * @since 2.6.0 bbPress (r5506)
 *
 * @param int $reply_id Reply id.
 * @return int|false|null Reply ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_unapprove_reply( $reply_id = 0 ) {

	// Get reply
	$reply = bbp_get_reply( $reply_id );
	if ( ! ( $reply instanceof WP_Post ) ) {
		return $reply;
	}

	// Get new status
	$status = bbp_get_pending_status_id();

	// Bail if already pending
	if ( $status === $reply->post_status ) {
		return false;
	}

	// Execute pre open code
	/**
	 * Fires before a reply is unapproved.
	 *
	 * @since 2.6.0 bbPress (r5506)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_unapprove_reply', $reply_id );

	// Set pending status
	$reply->post_status = $status;

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update reply
	$reply_id = wp_update_post( $reply );

	// Execute post open code
	/**
	 * Fires after a reply is unapproved.
	 *
	 * @since 2.6.0 bbPress (r5506)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_unapproved_reply', $reply_id );

	// Return reply_id
	return $reply_id;
}

/** Before Delete/Trash/Untrash ***********************************************/

/**
 * Called before deleting a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID being deleted.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_delete_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires before a reply is deleted.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_delete_reply', $reply_id );

	return null;
}

/**
 * Called before trashing a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID being trashed.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trash_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires before a reply is trashed.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_trash_reply', $reply_id );

	return null;
}

/**
 * Called before untrashing (restoring) a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID being restored.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrash_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires before a reply is restored from the trash.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_untrash_reply', $reply_id );

	return null;
}

/** After Delete/Trash/Untrash ************************************************/

/**
 * Called after deleting a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID that was deleted.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_deleted_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires after a reply is deleted.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_deleted_reply', $reply_id );

	return null;
}

/**
 * Called after trashing a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID that was trashed.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trashed_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires after a reply is trashed.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_trashed_reply', $reply_id );

	return null;
}

/**
 * Called after untrashing (restoring) a reply.
 *
 * @since 2.0.0 bbPress (r2895)
 * @param int $reply_id Reply ID that was restored.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrashed_reply( $reply_id = 0 ) {
	$reply_id = bbp_get_reply_id( $reply_id );

	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		return false;
	}

	/**
	 * Fires after a reply is restored from the trash.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id The reply ID.
	 */
	do_action( 'bbp_untrashed_reply', $reply_id );

	return null;
}

/** Settings ******************************************************************/

/**
 * Return the replies per page setting.
 *
 * @since 2.1.0 bbPress (r3572)
 *
 * @param int $default Default replies per page (15).
 * @return int
 */
function bbp_get_replies_per_page( $default = 15 ) {

	// Get database option and cast as integer
	$retval = get_option( '_bbp_replies_per_page', $default );

	// If return val is empty, set it to default
	if ( empty( $retval ) ) {
		$retval = $default;
	}

	/**
	 * Filters the replies per page setting.
	 *
	 * @since 2.0.1 bbPress (r3540)
	 *
	 * @param mixed $retval The stored replies per page setting.
	 * @param int $default Default replies per page (15).
	 */
	$retval = apply_filters( 'bbp_get_replies_per_page', $retval, $default );

	return bbp_parse_int( $retval );
}

/**
 * Return the replies per RSS page setting.
 *
 * @since 2.1.0 bbPress (r3572)
 *
 * @param int $default Default replies per page (25).
 * @return int
 */
function bbp_get_replies_per_rss_page( $default = 25 ) {

	// Get database option and cast as integer
	$retval = get_option( '_bbp_replies_per_rss_page', $default );

	// If return val is empty, set it to default
	if ( empty( $retval ) ) {
		$retval = $default;
	}

	/**
	 * Filters the replies per RSS page setting.
	 *
	 * @since 2.0.1 bbPress (r3540)
	 *
	 * @param mixed $retval The stored replies per RSS page setting.
	 * @param int $default Default replies per page (25).
	 */
	$retval = apply_filters( 'bbp_get_replies_per_rss_page', $retval, $default );

	return bbp_parse_int( $retval );
}

/** Autoembed *****************************************************************/

/**
 * Check if auto-embeds are enabled and hook them in if so.
 *
 * @since 2.1.0 bbPress (r3753)
 *
 * @global WP_Embed $wp_embed WordPress Embed object.
 *
 * @return void
 */
function bbp_reply_content_autoembed() {
	global $wp_embed;

	if ( bbp_use_autoembed() && ( $wp_embed instanceof WP_Embed ) ) {
		add_filter( 'bbp_get_reply_content', array( $wp_embed, 'autoembed' ), 2 );
	}
}

/** Filters *******************************************************************/

/**
 * Used by bbp_has_replies() to add the lead topic post to the posts loop.
 *
 * This function filters the 'post_where' of the WP_Query, and changes the query
 * to include both the topic AND its children in the same loop.
 *
 * @since 2.1.0 bbPress (r4059)
 * @since 2.6.20 bbPress (r8012) Limit the index hint to the outer query.
 *
 * @param string         $where SQL WHERE clause.
 * @param WP_Query|false $query Replies query, if available.
 * @return string
 */
function _bbp_has_replies_where( $where = '', $query = false ) {

	/** Bail ******************************************************************/

	// Bail if the sky is falling
	if ( empty( $where ) || empty( $query ) ) {
		return $where;
	}

	// Bail if including specific post ID's
	if ( $query->get( 'post__in' ) ) {
		return $where;
	}

	// Get post_parent from query (used to get the topic ID below)
	$post_parent = $query->get( 'post_parent' );

	// Bail if post_parent is default '' (uses is_numeric() because WordPress does internally)
	if ( ! is_numeric( $post_parent ) ) {
		return $where;
	}

	// Get post_type from query, define array to diff against
	$queried_types = bbp_get_string_array_values( $query->get( 'post_type' ) );
	$post_types    = array( bbp_get_topic_post_type(), bbp_get_reply_post_type() );

	// Bail if query is not already for both topic and reply post types
	if ( array_diff( $post_types, $queried_types ) ) {
		return $where;
	}

	/** Proceed ***************************************************************/

	// Table name for posts
	$table_name = bbp_db()->prefix . 'posts';

	// Get the topic ID from the post_parent, set in bbp_has_replies()
	$topic_id   = bbp_get_topic_id( $post_parent );

	// The texts to search for
	$search     = array(
		"FROM {$table_name} ",
		"WHERE 1=1  AND {$table_name}.post_parent = {$topic_id}",
		") AND {$table_name}.post_parent = {$topic_id}"
	);

	// The texts to replace them with
	$replace     = array(
		$search[0] . 'FORCE INDEX (PRIMARY, post_parent) ',
		"WHERE 1=1 AND ({$table_name}.ID = {$topic_id} OR {$table_name}.post_parent = {$topic_id})",
		") AND ({$table_name}.ID = {$topic_id} OR {$table_name}.post_parent = {$topic_id})"
	);

	// Add the index hint to the outer query only.
	$from_position = strpos( $where, $search[0] );
	if ( false !== $from_position ) {
		$where = substr_replace( $where, $replace[0], $from_position, strlen( $search[0] ) );
	}

	// Try to replace the remaining search text with the replacement.
	$new_where = str_replace(
		array_slice( $search, 1 ),
		array_slice( $replace, 1 ),
		$where
	);
	if ( ! empty( $new_where ) ) {
		$where = $new_where;
	}

	return $where;
}

/**
 * Prevent direct access to replies whose status or parent topic is not visible.
 *
 * @since 2.6.20 bbPress (r8012)
 *
 * @return void
 */
function bbp_reply_enforce_visibility() {

	// Bail if this is not a single reply request.
	if ( ! bbp_is_single_reply() ) {
		return;
	}

	$reply_id = bbp_get_reply_id();
	$topic_id = bbp_get_reply_topic_id( $reply_id );

	if ( ( ! bbp_is_reply_public( $reply_id ) && ! current_user_can( 'read_reply', $reply_id ) ) || ( ! bbp_is_topic_public( $topic_id ) && ! current_user_can( 'read_topic', $topic_id ) ) ) {
		bbp_set_404();
	}
}

/** Feeds *********************************************************************/

/**
 * Output an RSS2 feed of replies, based on the query passed.
 *
 * @since 2.0.0 bbPress (r3171)
 *
 * @param array<string, mixed> $replies_query Replies query arguments.
 *
 * @return void
 */
function bbp_display_replies_feed_rss2( $replies_query = array() ) {
	if ( ! array_key_exists( 'no_found_rows', $replies_query ) ) {
		$replies_query['no_found_rows'] = true;
	}

	// User cannot access forum this topic is in
	if ( bbp_is_single_topic() && ! bbp_user_can_view_forum( array( 'forum_id' => bbp_get_topic_forum_id() ) ) ) {
		return;
	}
	if ( bbp_is_single_topic() && ! bbp_is_topic_public() && ! current_user_can( 'read_topic', bbp_get_topic_id() ) ) {
		return;
	}

	// Keep replies from non-public topics out of public feeds.
	$replies_query['_bbp_public_topic_replies'] = true;
	unset( $replies_query['_bbp_search_private_topic_replies'] );

	// Adjust the title based on context
	if ( bbp_is_single_topic() ) {
		$title = get_wp_title_rss();
	} elseif ( ! bbp_show_lead_topic() ) {
		$title = get_bloginfo_rss( 'name' ) . ' &#187; ' .  __( 'All Posts',   'bbpress' );
	} else {
		$title = get_bloginfo_rss( 'name' ) . ' &#187; ' .  __( 'All Replies', 'bbpress' );
	}

	$title = apply_filters( 'wp_title_rss', $title );
	$title = bbp_parse_string( $title );

	// Display the feed
	$charset = get_option( 'blog_charset' );
	$charset = is_scalar( $charset ) ? (string) $charset : '';
	if ( '' === $charset ) {
		$charset = 'UTF-8';
	}
	header( 'Content-Type: ' . feed_content_type( 'rss2' ) . '; charset=' . $charset, true );
	header( 'Status: 200 OK' );
	echo '<?xml version="1.0" encoding="' . $charset . '"?' . '>'; ?>

	<rss version="2.0"
		xmlns:content="http://purl.org/rss/1.0/modules/content/"
		xmlns:wfw="http://wellformedweb.org/CommentAPI/"
		xmlns:dc="http://purl.org/dc/elements/1.1/"
		xmlns:atom="http://www.w3.org/2005/Atom"

		<?php
		/**
		 * Fires in a bbPress feed.
		 *
		 * @since 2.0.0 bbPress (r3171)
		 */
		do_action( 'bbp_feed' ); ?>
	>

	<channel>

		<title><?php echo $title; // Already escaped ?></title>
		<atom:link href="<?php self_link(); ?>" rel="self" type="application/rss+xml" />
		<link><?php self_link(); ?></link>
		<description><?php //?></description><?php // phpcs:ignore ?>
		<lastBuildDate><?php echo get_feed_build_date( 'r' ); ?></lastBuildDate>
		<generator><?php echo esc_url_raw( 'https://bbpress.org/?v=' . convert_chars( bbp_get_version() ) ); ?></generator>
		<language><?php bloginfo_rss( 'language' ); ?></language>

		<?php
		/**
		 * Fires in the header of a bbPress feed.
		 *
		 * @since 2.0.0 bbPress (r3171)
		 */
		do_action( 'bbp_feed_head' ); ?>

		<?php if ( bbp_is_single_topic() ) : ?>
			<?php if ( bbp_user_can_view_forum( array( 'forum_id' => bbp_get_topic_forum_id() ) ) ) : ?>
				<?php if ( bbp_show_lead_topic() ) :
					$post_time   = (string) get_post_time( 'Y-m-d H:i:s', true );
					$topic_title = apply_filters( 'the_title_rss', bbp_get_topic_title() );
					$topic_title = bbp_parse_string( $topic_title ); ?>

					<item>
						<guid><?php bbp_topic_permalink(); ?></guid>
						<title><?php echo $topic_title; // Already escaped ?></title>
						<link><?php bbp_topic_permalink(); ?></link>
						<pubDate><?php echo mysql2date( 'D, d M Y H:i:s +0000', $post_time, false ); ?></pubDate>
						<dc:creator><?php bbp_topic_author_display_name(); ?></dc:creator>

						<description>
							<![CDATA[
							<p>
								<?php
								printf(
									/* translators: %s: Number of replies */
									__( 'Replies: %s', 'bbpress' ),
									bbp_get_topic_reply_count()
								);
								?>
							</p>
							<?php echo bbp_escape_feed_cdata( bbp_get_topic_content() ); ?>
							]]>
						</description>

						<?php rss_enclosure(); ?>

						<?php
						/**
						 * Fires for each item in a bbPress feed.
						 *
						 * @since 2.0.0 bbPress (r3171)
						 */
						do_action( 'bbp_feed_item' ); ?>

					</item>

				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( bbp_has_replies( $replies_query ) ) : ?>
			<?php while ( bbp_replies() ) :

				bbp_the_reply();
				$post_time   = (string) get_post_time( 'Y-m-d H:i:s', true );
				$reply_title = apply_filters( 'the_title_rss', bbp_get_reply_title() );
				$reply_title = bbp_parse_string( $reply_title ); ?>

				<item>
					<guid><?php bbp_reply_url(); ?></guid>
					<title><?php echo $reply_title; // Already escaped ?></title>
					<link><?php bbp_reply_url(); ?></link>
					<pubDate><?php echo mysql2date( 'D, d M Y H:i:s +0000', $post_time, false ); ?></pubDate>
					<dc:creator><?php bbp_reply_author_display_name(); ?></dc:creator>

					<description>
						<![CDATA[
						<?php echo bbp_escape_feed_cdata( bbp_get_reply_content() ); ?>
						]]>
					</description>

					<?php rss_enclosure(); ?>

					<?php
					/** This action is documented in src/includes/replies/functions.php. */
					do_action( 'bbp_feed_item' ); ?>

				</item>

			<?php endwhile; ?>
		<?php endif; ?>

		<?php
		/**
		 * Fires in the footer of a bbPress feed.
		 *
		 * @since 2.0.0 bbPress (r3171)
		 */
		do_action( 'bbp_feed_footer' ); ?>

	</channel>
	</rss>

<?php

	// We're done here
	exit();
}

/** Permissions ***************************************************************/

/**
 * Redirect if unauthorized user is attempting to edit a reply.
 *
 * @since 2.1.0 bbPress (r3607)
 *
 * @return void
 */
function bbp_check_reply_edit() {

	// Bail if not editing a topic
	if ( ! bbp_is_reply_edit() ) {
		return;
	}

	// User cannot edit topic, so redirect back to reply
	if ( ! current_user_can( 'edit_reply', bbp_get_reply_id() ) ) {
		bbp_redirect( bbp_get_reply_url() );
	}
}

/** Reply Position ************************************************************/

/**
 * Update published reply positions when a reply changes public status.
 *
 * Recalculate positions in the public reply loop's date order so reply URLs
 * continue to point to the correct page after moderation or restoration.
 *
 * @since 2.7.0 bbPress (r8609)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Previous post status.
 * @param WP_Post $post       Updated post.
 * @return void
 */
function bbp_update_reply_positions_on_status_change( $new_status, $old_status, $post ) {
	if ( bbp_get_reply_post_type() !== $post->post_type || 'new' === $old_status || $new_status === $old_status || empty( $post->post_parent ) ) {
		return;
	}

	$public_statuses = bbp_get_public_reply_statuses();
	$was_public      = in_array( $old_status, $public_statuses, true );
	$is_public       = in_array( $new_status, $public_statuses, true );
	if ( $was_public === $is_public ) {
		return;
	}

	if ( $was_public ) {
		bbp_update_reply_position( $post->ID, 0 );
	}

	// Topic spam and trash actions refresh their replies once after the batch.
	$bulk_topic_action = doing_action( 'bbp_spam_topic' )
		|| doing_action( 'bbp_unspam_topic' )
		|| doing_action( 'bbp_trash_topic' )
		|| doing_action( 'bbp_untrash_topic' );
	if ( $bulk_topic_action && bbp_suspend_reply_walker( $post->post_parent ) ) {
		return;
	}

	bbp_update_topic_reply_positions( $post->post_parent );
}

/**
 * Recalculate public reply positions for a topic in display order.
 *
 * @since 2.7.0 bbPress (r8609)
 *
 * @param int $topic_id Topic ID.
 * @return void
 */
function bbp_update_topic_reply_positions( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );
	$public_statuses = bbp_get_public_reply_statuses();
	if ( empty( $topic_id ) || empty( $public_statuses ) ) {
		return;
	}

	$bbp_db      = bbp_db();
	$statuses    = implode( ', ', array_fill( 0, count( $public_statuses ), '%s' ) );
	$query_args  = array_merge( array( $topic_id, bbp_get_reply_post_type() ), $public_statuses );
	$query       = $bbp_db->prepare(
		"SELECT ID, menu_order FROM {$bbp_db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ( {$statuses} ) ORDER BY post_date ASC, ID ASC",
		$query_args
	);
	$replies = $bbp_db->get_results( $query );
	if ( ! is_array( $replies ) || ! empty( $bbp_db->last_error ) ) {
		return;
	}

	$positions         = array();
	$current_positions = array();
	foreach ( $replies as $reply ) {
		if ( ! is_object( $reply ) || ! isset( $reply->ID ) ) {
			continue;
		}

		$reply_id = bbp_parse_int( $reply->ID );
		if ( $reply_id <= 0 ) {
			continue;
		}

		$positions[ $reply_id ]         = 0;
		$current_positions[ $reply_id ] = isset( $reply->menu_order )
			? bbp_parse_int( $reply->menu_order )
			: 0;
	}
	$reply_ids = has_filter( 'bbp_get_all_child_ids' )
		? array_values( array_filter( array_reverse( bbp_get_all_child_ids( $topic_id, bbp_get_reply_post_type() ) ), 'bbp_is_reply_public' ) )
		: array_keys( $positions );
	foreach ( $reply_ids as $index => $reply_id ) {
		if ( isset( $positions[ $reply_id ] ) ) {
			$positions[ $reply_id ] = $index + 1;
		}
	}

	foreach ( $current_positions as $reply_id => $current_position ) {
		if ( $current_position !== $positions[ $reply_id ] ) {
			bbp_update_reply_position( $reply_id, $positions[ $reply_id ] );
		}
	}
}

/**
 * Update the position of the reply.
 *
 * The reply position is stored in the menu_order column of the posts table.
 * This is done to prevent using a meta_query to retrieve posts in the proper
 * freshness order. By updating the menu_order accordingly, we're able to
 * leverage core WordPress query ordering much more effectively.
 *
 * @since 2.1.0 bbPress (r3934)
 *
 * @param int       $reply_id       Reply ID.
 * @param int|false $reply_position Explicit position, or false to calculate it.
 *
 * @return int|false Updated position, or false if unchanged or invalid.
 */
function bbp_update_reply_position( $reply_id = 0, $reply_position = false ) {

	// Bail if reply_id is empty
	$reply_id = bbp_get_reply_id( $reply_id );
	if ( empty( $reply_id ) ) {
		return false;
	}

	// Prepare the reply position
	$reply_position = is_numeric( $reply_position )
		? (int) $reply_position
		: bbp_get_reply_position_raw( $reply_id, bbp_get_reply_topic_id( $reply_id ) );

	// Get the current reply position
	$current_position = (int) get_post_field( 'menu_order', $reply_id );

	// Bail if no change
	if ( $reply_position === $current_position ) {
		return false;
	}

	// Filters not removed
	$removed = false;

	// Toggle revisions off as we are not altering content
	if ( has_action( 'clean_post_cache', 'bbp_clean_post_cache' ) ) {
		$removed = true;
		remove_action( 'clean_post_cache', 'bbp_clean_post_cache', 10 );
	}

	// Update the replies' 'menu_order' with the reply position
	$bbp_db = bbp_db();
	$bbp_db->update( $bbp_db->posts, array( 'menu_order' => $reply_position ), array( 'ID' => $reply_id ) );
	clean_post_cache( $reply_id );

	// Toggle revisions back on
	if ( true === $removed ) {
		$removed = false;
		add_action( 'clean_post_cache', 'bbp_clean_post_cache', 10, 2 );
	}

	return (int) $reply_position;
}

/**
 * Get the position of a reply by querying the DB directly for the replies
 * of a given topic.
 *
 * @since 2.1.0 bbPress (r3934)
 * @since 2.7.0 bbPress (r8609) Added the view-all position option.
 *
 * @param int $reply_id Reply ID.
 * @param int $topic_id Topic ID.
 * @param bool $view_all Whether to include moderator-visible replies.
 * @return int Reply position.
 */
function bbp_get_reply_position_raw( $reply_id = 0, $topic_id = 0, $view_all = false ) {

	// Get required data
	$reply_id       = bbp_get_reply_id( $reply_id );
	$topic_id       = ! empty( $topic_id )
		? bbp_get_topic_id( $topic_id )
		: bbp_get_reply_topic_id( $reply_id );

	$statuses = $view_all ? array_keys( bbp_get_topic_statuses() ) : bbp_get_public_reply_statuses();
	if ( $view_all && current_user_can( 'read_private_replies' ) ) {
		$statuses[] = bbp_get_private_status_id();
	}

	// Only replies visible in this context have a position.
	if ( $reply_id === $topic_id || empty( $topic_id ) || (int) get_post_field( 'post_parent', $reply_id ) !== $topic_id || ! in_array( get_post_status( $reply_id ), $statuses, true ) ) {
		return 0;
	}

	// Keep the child-list filter's ordering contract when it is in use.
	if ( has_filter( 'bbp_get_all_child_ids' ) ) {
		$is_visible = static function ( $id ) use ( $statuses ) {
			if ( ! is_int( $id ) && ! is_string( $id ) ) {
				return false;
			}

			$post_id = bbp_parse_int( $id );
			return ( 0 < $post_id ) && in_array( get_post_status( $post_id ), $statuses, true );
		};
		$topic_replies = bbp_get_all_child_ids( $topic_id, bbp_get_reply_post_type() );
		$topic_replies = array_values( array_filter( array_reverse( $topic_replies ), $is_visible ) );
		$position      = array_search( $reply_id, $topic_replies, true );
		return false === $position ? 0 : $position + 1;
	}

	// Match the public reply loop's date order, with ID as a stable tie-breaker.
	$bbp_db   = bbp_db();
	$date     = get_post_field( 'post_date', $reply_id );
	$slots    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$args     = array_merge( array( $topic_id, bbp_get_reply_post_type() ), $statuses, array( $date, $date, $reply_id ) );
	$query    = $bbp_db->prepare(
		"SELECT COUNT(*) FROM {$bbp_db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ( {$slots} ) AND ( post_date < %s OR ( post_date = %s AND ID <= %d ) )",
		$args
	);
	return (int) $bbp_db->get_var( $query );
}

/** Hierarchical Replies ******************************************************/

/**
 * Are replies threaded?
 *
 * @since 2.4.0 bbPress (r4944)
 * @since 2.6.0 bbPress (r6245) Always false on user profile reply pages.
 *
 * @return bool Are replies threaded?
 */
function bbp_thread_replies() {
	$depth = bbp_thread_replies_depth();
	$allow = bbp_allow_threaded_replies();

	// Never thread replies on user profile pages. It looks weird, and we know
	// it is undesirable for the majority of installations.
	if ( bbp_is_single_user_replies() ) {
		$retval = false;
	} else {
		$retval = (bool) ( ( $depth >= 2 ) && ( true === $allow ) );
	}

	/**
	 * Filters whether replies are threaded.
	 *
	 * @since 2.4.0 bbPress (r4944)
	 *
	 * @param bool $retval Whether replies are threaded.
	 * @param int $depth Maximum reply nesting depth.
	 * @param bool $allow Whether threaded replies are enabled.
	 */
	return (bool) apply_filters( 'bbp_thread_replies', $retval, $depth, $allow );
}

/**
 * List threaded replies.
 *
 * @since 2.4.0 bbPress (r4944)
 * @param array<string, mixed> $args Threaded reply display arguments.
 *
 * @return void
 */
function bbp_list_replies( $args = array() ) {

	// Get bbPress
	$bbp = bbpress();

	// Reset the reply depth
	$bbp->reply_query->reply_depth = 0;

	// In reply loop
	$bbp->reply_query->in_the_loop = true;

	// Parse arguments
	$r = bbp_parse_args(
		$args,
		array(
			'walker'       => new BBP_Walker_Reply(),
			'max_depth'    => bbp_thread_replies_depth(),
			'style'        => 'ul',
			'callback'     => null,
			'end_callback' => null,
			'page'         => 1,
			'per_page'     => -1
		),
		'list_replies'
	);

	// Keep custom walkers that provide the methods used below.
	$walker = $r['walker'];
	if ( ! is_object( $walker ) || ! is_callable( array( $walker, 'paged_walk' ) ) ) {
		$walker = new BBP_Walker_Reply();
	}

	// Allowed styles (supported by BBP_Walker_Reply)
	$allowed = array( 'div', 'ol', 'ul' );

	// Get style
	$style = in_array( $r['style'], $allowed, true )
		? $r['style']
		: 'ul';

	// Walk the replies
	$walked_html = $walker->paged_walk(
		$bbp->reply_query->posts,
		$r['max_depth'],
		$r['page'],
		$r['per_page'],
		$r
	);
	$walked_html = bbp_parse_string( $walked_html );

	// Override the "max_num_pages" setting
	$bbp->max_num_pages = isset( $walker->max_pages ) ? $walker->max_pages : 0;

	// No longer in reply loop
	$bbp->reply_query->in_the_loop = false;

	// Output the replies list
	echo "<{$style} class='bbp-replies-list'>" . $walked_html . "</{$style}>";
}

/**
 * Validate a `reply_to` field for hierarchical replies.
 *
 * Checks for 4 scenarios:
 * -- The reply to ID is a positive integer or decimal integer string
 * -- The reply to ID is actually a reply
 * -- The reply to ID does not match the current reply
 * -- The reply to ID belongs to the same topic as the current reply
 *
 * @see https://bbpress.trac.wordpress.org/ticket/2588
 * @see https://bbpress.trac.wordpress.org/ticket/2586
 *
 * @since 2.6.0 bbPress (r5378)
 *
 * @param mixed $reply_to Parent reply ID to validate.
 * @param int   $reply_id Current reply ID.
 *
 * @return int Validated parent reply ID.
 */
function bbp_validate_reply_to( $reply_to = 0, $reply_id = 0 ) {
	// The parent reply ID must be a positive whole number
	if ( ! is_int( $reply_to ) && ( ! is_string( $reply_to ) || ! ctype_digit( $reply_to ) ) ) {
		return 0;
	}
	if ( (int) $reply_to < 1 ) {
		return 0;
	}
	$reply_to = (int) $reply_to;

	// The parent reply must actually be a reply
	if ( ! bbp_is_reply( $reply_to ) ) {
		$reply_to = 0;
	}

	// The parent reply cannot be itself
	if ( (int) $reply_id === (int) $reply_to ) {
		$reply_to = 0;
	}

	// The parent reply must belong to the same topic
	if ( ! empty( $reply_id ) && ! empty( $reply_to ) ) {
		$topic_id = bbp_get_reply_topic_id( $reply_id );
		if ( empty( $topic_id ) || ( bbp_get_reply_topic_id( $reply_to ) !== $topic_id ) ) {
			$reply_to = 0;
		}
	}

	return (int) $reply_to;
}
