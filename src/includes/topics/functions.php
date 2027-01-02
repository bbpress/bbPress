<?php

/**
 * bbPress Topic Functions.
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Insert ********************************************************************/

/**
 * A wrapper for wp_insert_post() that also includes the necessary meta values
 * for the topic to function properly.
 *
 * @since 2.0.0 bbPress (r2970)
 *
 * @param array<string, mixed> $topic_data Forum post data.
 * @param array<string, mixed> $topic_meta Forum meta data.
 *
 * @return int|false Topic ID on success, false on failure.
 */
function bbp_insert_topic( $topic_data = array(), $topic_meta = array() ) {

	// Parse arguments against default values
	$topic_data = bbp_parse_args(
		$topic_data,
		array(
			'post_parent'    => 0, // forum ID
			'post_status'    => bbp_get_public_status_id(),
			'post_type'      => bbp_get_topic_post_type(),
			'post_author'    => bbp_get_current_user_id(),
			'post_password'  => '',
			'post_content'   => '',
			'post_title'     => '',
			'comment_status' => 'closed',
			'menu_order'     => 0
		),
		'insert_topic'
	);

	// Defer moderation notifications until the topic metadata is saved.
	bbp_suspend_moderation_notifications();
	try {
		$topic_id = wp_insert_post( $topic_data, false );
	} finally {
		bbp_resume_moderation_notifications();
	}

	// Bail if no topic was added
	if ( empty( $topic_id ) ) {
		return false;
	}

	// Parse arguments against default values
	$topic_meta = bbp_parse_args(
		$topic_meta,
		array(
			'author_ip'          => bbp_current_author_ip(),
			'forum_id'           => 0,
			'topic_id'           => $topic_id,
			'voice_count'        => 1,
			'reply_count'        => 0,
			'reply_count_hidden' => 0,
			'last_reply_id'      => 0,
			'last_active_id'     => $topic_id,
			'last_active_time'   => get_post_field( 'post_date', $topic_id, 'db' )
		),
		'insert_topic_meta'
	);

	// Insert topic meta
	foreach ( $topic_meta as $meta_key => $meta_value ) {

		// Prefix if not prefixed
		if ( '_bbp_' !== substr( $meta_key, 0, 5 ) ) {
			$meta_key = '_bbp_' . $meta_key;
		}

		// Update the meta
		update_post_meta( $topic_id, $meta_key, $meta_value );
	}

	// Update the topic and hierarchy
	bbp_update_topic( $topic_id, $topic_meta['forum_id'], array(), $topic_data['post_author'], false );

	/**
	 * Fires after topic has been inserted via `bbp_insert_topic`.
	 *
	 * @since 2.6.0 bbPress (r6036)
	 *
	 * @param int $topic_id               The topic id.
	 * @param int $topic_meta['forum_id'] The topic forum meta.
	 */
	do_action( 'bbp_insert_topic', bbp_parse_int( $topic_id ), bbp_parse_int( $topic_meta['forum_id'] ) );

	// Return topic_id
	return $topic_id;
}

/** Validation ***************************************************************/

/**
 * Validate a topic title.
 *
 * @since 2.6.20 bbPress (r7964)
 *
 * @param string $topic_title     Topic title.
 * @param string $empty_error_code Optional. Error code for an empty title.
 *
 * @return void
 */
function bbp_validate_topic_title( $topic_title = '', $empty_error_code = 'bbp_topic_title' ) {

	// Title cannot be empty
	if ( empty( $topic_title ) ) {
		bbp_add_error( $empty_error_code, __( '<strong>Error</strong>: Your topic needs a title.', 'bbpress' ) );
	}

	// Title too long
	if ( bbp_is_title_too_long( $topic_title ) ) {
		bbp_add_error( 'bbp_topic_title', __( '<strong>Error</strong>: Your title is too long.', 'bbpress' ) );
	}
}

/** Post Form Handlers ********************************************************/

/**
 * Handles the front end topic submission.
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_new_topic_handler( $action = '' ) {

	// Bail if action is not bbp-new-topic
	if ( 'bbp-new-topic' !== $action ) {
		return;
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-new-topic' );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_new_topic_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	$is_anonymous = bbp_is_anonymous();
	$can_publish  = $is_anonymous || current_user_can( 'publish_topics' );
	if ( ! $can_publish ) {
		bbp_add_error( 'bbp_topic_permission', __( '<strong>Error</strong>: You do not have permission to create new topics.', 'bbpress' ) );
	}

	// An invalid nonce must stop before setting anonymous cookies or running hooks.
	if ( ! $valid_nonce ) {
		return;
	}

	// Define local variable(s)
	$force_view_all = false;
	$forum_id = $topic_author = 0;
	$topic_title = $topic_content = '';
	$anonymous_data = array();
	$terms = array( bbp_get_topic_tag_tax_id() => array() );

	/** Topic Author **********************************************************/

	// User is anonymous
	if ( $is_anonymous ) {

		// Filter anonymous data (variable is used later)
		$anonymous_data = bbp_filter_anonymous_post_data();

		// Anonymous data checks out, so set cookies, etc...
		bbp_set_current_anonymous_user_data( $anonymous_data );

	// User is logged in
	} else {

		// Topic author is current user
		$topic_author = bbp_get_current_user_id();
	}

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_topic'] ) && wp_create_nonce( 'bbp-unfiltered-html-topic_new' ) === $_POST['_bbp_unfiltered_html_topic'] ) {
		remove_filter( 'bbp_new_topic_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_new_topic_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_new_topic_pre_content', 'bbp_filter_kses', 30 );
	}

	/** Topic Title ***********************************************************/

	if ( ! empty( $_POST['bbp_topic_title'] ) ) {
		$topic_title = sanitize_text_field( $_POST['bbp_topic_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the topic title before creating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $topic_title The topic title before creating it.
	 */
	$topic_title = apply_filters( 'bbp_new_topic_pre_title', $topic_title );
	if ( ! is_string( $topic_title ) ) {
		$topic_title = '';
	}

	// Validate the topic title
	bbp_validate_topic_title( $topic_title );

	/** Topic Content *********************************************************/

	$topic_content = bbp_get_string_arg( $_POST, 'bbp_topic_content' );

	// Filter and sanitize

	/**
	 * Filters the topic content before creating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $topic_content The topic content before creating it.
	 */
	$topic_content = apply_filters( 'bbp_new_topic_pre_content', $topic_content );
	if ( ! is_string( $topic_content ) ) {
		$topic_content = '';
	}

	// No topic content
	if ( empty( $topic_content ) ) {
		bbp_add_error( 'bbp_topic_content', __( '<strong>Error</strong>: Your topic cannot be empty.', 'bbpress' ) );
	}

	/** Topic Forum ***********************************************************/

	// Forum id was not passed
	if ( empty( $_POST['bbp_forum_id'] ) ) {
		bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

	// Forum id is not a number
	} elseif ( ! is_numeric( $_POST['bbp_forum_id'] ) ) {
		bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID must be a number.', 'bbpress' ) );

	// Forum id might be valid
	} else {

		// Get the forum id
		$posted_forum_id = intval( $_POST['bbp_forum_id'] );

		// Forum id is 0
		if ( 0 === $posted_forum_id ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

		// Forum id is a negative number
		} elseif ( 0 > $posted_forum_id ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID cannot be a negative number.', 'bbpress' ) );

		// Forum does not exist
		} elseif ( ! bbp_get_forum( $posted_forum_id ) ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum does not exist.', 'bbpress' ) );

		// Use the POST'ed forum id
		} else {
			$forum_id = $posted_forum_id;
		}
	}

	// Forum exists
	if ( ! empty( $forum_id ) ) {

		// Forum is a category
		if ( bbp_is_forum_category( $forum_id ) ) {
			bbp_add_error( 'bbp_new_topic_forum_category', __( '<strong>Error</strong>: This forum is a category. No topics can be created in this forum.', 'bbpress' ) );

		// Forum is not a category
		} else {

			// Forum not editable by user
			if ( ! current_user_can( 'edit_forum', $forum_id ) ) {

				// Forum is closed
				if ( bbp_is_forum_closed( $forum_id ) ) {
					bbp_add_error( 'bbp_new_topic_forum_closed', __( '<strong>Error</strong>: This forum is closed to new topics.', 'bbpress' ) );
				}
			}

			// Forum not readable by user
			if ( ! current_user_can( 'read_forum', $forum_id ) ) {
				bbp_add_error( 'bbp_new_topic_forum_read', __( '<strong>Error</strong>: You do not have the capability to read or create new topics in this forum.', 'bbpress' ) );
			}

			// The forum or one of its ancestors still requires a password
			if ( bbp_get_password_required_id( $forum_id ) ) {
				bbp_add_error( 'bbp_new_topic_forum_password', __( '<strong>Error</strong>: You must enter the forum password to create new topics.', 'bbpress' ) );
			}
		}
	}

	// Apply the site-wide policy.
	if ( ! bbp_current_user_can_post_in_forums() ) {
		bbp_add_error( 'bbp_new_topic_forums_closed', __( '<strong>Error</strong>: The forums are not accepting new topics.', 'bbpress' ) );
	}

	/** Topic Flooding ********************************************************/

	if ( ! bbp_check_for_flood( $anonymous_data, $topic_author ) ) {
		bbp_add_error( 'bbp_topic_flood', __( '<strong>Error</strong>: Slow down; you move too fast.', 'bbpress' ) );
	}

	/** Topic Duplicate *******************************************************/

	$dupe_args = array(
		'post_type'      => bbp_get_topic_post_type(),
		'post_author'    => $topic_author,
		'post_content'   => $topic_content,
		'post_parent'    => $forum_id,
		'anonymous_data' => $anonymous_data
	);

	if ( ! bbp_check_for_duplicate( $dupe_args ) ) {
		bbp_add_error( 'bbp_topic_duplicate', __( '<strong>Error</strong>: Duplicate topic detected; it looks as though you&#8217;ve already said that.', 'bbpress' ) );
	}

	/** Topic Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, $topic_author, $topic_title, $topic_content, true ) ) {
		bbp_add_error( 'bbp_topic_moderation', __( '<strong>Error</strong>: Your topic cannot be created at this time.', 'bbpress' ) );
	}

	/** Topic Status **********************************************************/

	// Get available topic statuses
	$topic_statuses = bbp_get_topic_statuses();

	// Default to published
	$topic_status = bbp_get_public_status_id();

	// Maybe force into pending
	if ( ! bbp_check_for_moderation( $anonymous_data, $topic_author, $topic_title, $topic_content ) ) {
		$topic_status = bbp_get_pending_status_id();

	// Check for possible posted topic status
	} elseif ( ! empty( $_POST['bbp_topic_status'] ) && in_array( $_POST['bbp_topic_status'], array_keys( $topic_statuses ), true ) ) {

		// Allow capable users to explicitly override the status
		if ( current_user_can( 'moderate', $forum_id ) ) {
			$topic_status = sanitize_key( $_POST['bbp_topic_status'] );

		// Not capable
		} else {
			bbp_add_error( 'bbp_new_topic_status', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
		}
	}

	/** Topic Tags ************************************************************/

	if ( bbp_allow_topic_tags() && ! empty( $_POST['bbp_topic_tags'] ) ) {

		// Escape tag input
		$terms = sanitize_text_field( $_POST['bbp_topic_tags'] );

		// Explode by comma
		if ( strstr( $terms, ',' ) ) {
			$terms = explode( ',', $terms );
		}

		// Add topic tag ID as main key
		$terms = array( bbp_get_topic_tag_tax_id() => $terms );
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for a new topic.
	 *
	 * @since 2.0.0 bbPress (r3135)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_new_topic_pre_extras', $forum_id );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $topic_data as an array.
	// Just in time manipulation of topic data before being created

	/**
	 * Filters the topic post data before creating it.
	 *
	 * @since 2.0.0 bbPress (r3222)
	 *
	 * @param array $value The topic post data before creating it.
	 */
	$topic_data = apply_filters(
		'bbp_new_topic_pre_insert',
		array(
			'post_author'    => $topic_author,
			'post_title'     => $topic_title,
			'post_content'   => $topic_content,
			'post_status'    => $topic_status,
			'post_parent'    => $forum_id,
			'post_type'      => bbp_get_topic_post_type(),
			'tax_input'      => $terms,
			'comment_status' => 'closed'
		)
	);

	// Defer moderation notifications until the topic metadata is saved.
	bbp_suspend_moderation_notifications();
	try {
		$topic_id = wp_insert_post( $topic_data, true );
	} finally {
		bbp_resume_moderation_notifications();
	}

	/** No Errors *************************************************************/

	if ( ! empty( $topic_id ) && ! is_wp_error( $topic_id ) ) {

		/** Close Check *******************************************************/

		// If the topic is closed, close it properly
		if ( ( get_post_field( 'post_status', $topic_id ) === bbp_get_closed_status_id() ) || bbp_get_closed_status_id() === ( $topic_data['post_status'] ) ) {

			// Close the topic
			bbp_close_topic( $topic_id );
		}

		/** Trash Check *******************************************************/

		// If the forum is trash, or the topic_status is switched to
		// trash, trash the topic properly
		if ( ( get_post_field( 'post_status', $forum_id ) === bbp_get_trash_status_id() ) || bbp_get_trash_status_id() === ( $topic_data['post_status'] ) ) {

			// Trash the topic
			wp_trash_post( $topic_id );

			// Force view=all
			$force_view_all = true;
		}

		/** Spam Check ********************************************************/

		// Remember the intended status if a filter marked the topic as spam
		if ( bbp_get_spam_status_id() === $topic_data['post_status'] ) {
			bbp_save_pre_spam_status( $topic_id, $topic_status );

			// Force view=all
			$force_view_all = true;
		}

		/** Update counts, etc... *********************************************/

		$saved_author_id = bbp_parse_int( get_post_field( 'post_author', $topic_id, 'raw' ) );

		/**
		 * Fires after a new topic is created.
		 *
		 * @since 2.0.0 bbPress (r2574)
		 *
		 * @param int $topic_id The topic ID.
		 * @param int $forum_id The forum ID.
		 * @param array $anonymous_data The anonymous data.
		 * @param int $author_id The post author ID.
		 */
		do_action( 'bbp_new_topic', $topic_id, $forum_id, $anonymous_data, $saved_author_id );

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for a new topic.
		 *
		 * @since 2.1.0 bbPress (r3680)
		 *
		 * @param int $topic_id The topic ID.
		 */
		do_action( 'bbp_new_topic_post_extras', $topic_id );

		/** Pending ***********************************************************/

		if ( bbp_get_pending_status_id() === bbp_get_topic_status( $topic_id ) ) {
			bbp_add_error( 'bbp_topic_moderated', esc_html__( 'Your topic is pending moderation.', 'bbpress' ) );
			unset( $_POST['bbp_topic_title'], $_POST['bbp_topic_content'], $_POST['bbp_topic_tags'] );

		} else {
			/** Redirect ******************************************************/

			// Redirect to
			$redirect_to = bbp_get_redirect_to();

			// Get the topic URL
			$redirect_url = bbp_get_topic_permalink( $topic_id, $redirect_to );

			// Add view all?
			if ( bbp_get_view_all_for_object( 'moderate', $topic_id ) || $force_view_all ) {

				// User can moderate, so redirect to topic with view all set
				if ( current_user_can( 'moderate', $topic_id ) ) {
					$redirect_url = bbp_add_view_all( $redirect_url, true );

				// User cannot moderate, so redirect to forum
				} else {
					$redirect_url = bbp_get_forum_permalink( $forum_id );
				}
			}

			// Allow to be filtered

			/**
			 * Filters the redirect URL after saving the topic.
			 *
			 * @since 2.0.0 bbPress (r3240)
			 *
			 * @param string|false $redirect_url The redirect URL after saving the topic, or false when unavailable.
			 * @param string $redirect_to Redirect to.
			 * @param int $topic_id Topic id.
			 */
			$redirect_url = apply_filters( 'bbp_new_topic_redirect_to', $redirect_url, $redirect_to, $topic_id );

			/** Successful Save ***************************************************/

			// Redirect back to new topic
			bbp_redirect( $redirect_url );
		}

	/** Errors ****************************************************************/

	// WP_Error
	} elseif ( is_wp_error( $topic_id ) ) {
		/* translators: %s: Error message(s) */
		bbp_add_error( 'bbp_topic_error', sprintf( __( '<strong>Error</strong>: The following problem(s) occurred: %s', 'bbpress' ), $topic_id->get_error_message() ) );

	// Generic error
	} else {
		bbp_add_error( 'bbp_topic_error', __( '<strong>Error</strong>: The topic was not created.', 'bbpress' ) );
	}
}

/**
 * Handles the front end edit topic submission.
 *
 * @since 2.6.19 bbPress (r7679) Enforce the edit lock on submissions.
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_edit_topic_handler( $action = '' ) {

	// Bail if action is not bbp-edit-topic
	if ( 'bbp-edit-topic' !== $action ) {
		return;
	}

	// Define local variable(s)
	$revisions_removed = false;
	$topic = $topic_id = $topic_author = $forum_id = 0;
	$topic_title = $topic_content = $topic_edit_reason = '';
	$anonymous_data = array();

	/** Topic *****************************************************************/

	// Topic id was not passed
	$has_topic_id = ! empty( $_POST['bbp_topic_id'] );
	if ( ! $has_topic_id ) {
		bbp_add_error( 'bbp_edit_topic_id', __( '<strong>Error</strong>: Topic ID not found.', 'bbpress' ) );

	// Topic id was passed
	} elseif ( is_numeric( $_POST['bbp_topic_id'] ) ) {
		$topic_id = (int) $_POST['bbp_topic_id'];
		$topic    = bbp_get_topic( $topic_id );
	}

	$topic_exists    = ! empty( $topic );
	$can_edit_topic  = $topic_exists && current_user_can( 'edit_topic', $topic_id );
	$is_topic_author = $can_edit_topic && ( bbp_get_current_user_id() === (int) $topic->post_author );
	$is_edit_locked  = $is_topic_author && ! current_user_can( 'moderate', $topic_id ) && bbp_past_edit_lock( $topic->post_date_gmt );

	// Topic does not exist
	if ( $has_topic_id && ! $topic_exists ) {
		bbp_add_error( 'bbp_edit_topic_not_found', __( '<strong>Error</strong>: The topic you want to edit was not found.', 'bbpress' ) );

	// User cannot edit this topic
	} elseif ( $topic_exists && ! $can_edit_topic ) {
		bbp_add_error( 'bbp_edit_topic_permission', __( '<strong>Error</strong>: You do not have permission to edit that topic.', 'bbpress' ) );

	// Authors cannot bypass the edit lock by submitting from another page
	} elseif ( $is_edit_locked ) {
		bbp_add_error( 'bbp_edit_topic_permission', __( '<strong>Error</strong>: You do not have permission to edit that topic.', 'bbpress' ) );
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-edit-topic_' . $topic_id );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_edit_topic_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	if ( ! $valid_nonce || ! $can_edit_topic || $is_edit_locked ) {
		return;
	}

	// It is an anonymous post
	if ( bbp_is_topic_anonymous( $topic_id ) ) {

		// Filter anonymous data
		$anonymous_data = bbp_filter_anonymous_post_data();

	// Set topic author
	} else {
		$topic_author = bbp_get_topic_author_id( $topic_id );
	}

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_topic'] ) && ( wp_create_nonce( 'bbp-unfiltered-html-topic_' . $topic_id ) === $_POST['_bbp_unfiltered_html_topic'] ) ) {
		remove_filter( 'bbp_edit_topic_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_edit_topic_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_edit_topic_pre_content', 'bbp_filter_kses', 30 );
	}

	/** Topic Forum ***********************************************************/

	// Forum id was not passed
	if ( empty( $_POST['bbp_forum_id'] ) ) {
		bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

	// Forum id is not a number
	} elseif ( ! is_numeric( $_POST['bbp_forum_id'] ) ) {
		bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID must be a number.', 'bbpress' ) );

	// Forum id might be valid
	} else {

		// Get the forum id
		$posted_forum_id = intval( $_POST['bbp_forum_id'] );

		// Forum id is 0
		if ( 0 === $posted_forum_id ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID is missing.', 'bbpress' ) );

		// Forum id is a negative number
		} elseif ( 0 > $posted_forum_id ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID cannot be a negative number.', 'bbpress' ) );

		// Forum does not exist
		} elseif ( ! bbp_get_forum( $posted_forum_id ) ) {
			bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum does not exist.', 'bbpress' ) );

		// Use the POST'ed forum id
		} else {
			$forum_id = $posted_forum_id;
		}
	}

	// Current forum this topic is in
	$current_forum_id = bbp_get_topic_forum_id( $topic_id );

	// Forum change
	if ( $forum_id !== $current_forum_id ) {

		// User cannot edit current forum
		if ( ! current_user_can( 'edit_forum', $current_forum_id ) ) {
			bbp_add_error( 'bbp_edit_topic_forum_move_old', __( '<strong>Error</strong>: You do not have the capability to move topics out of this forum.', 'bbpress' ) );

		// User cannot edit or read new forum
		} elseif ( ! current_user_can( 'edit_forum', $forum_id ) || ! current_user_can( 'read_forum', $forum_id ) ) {
			bbp_add_error( 'bbp_edit_topic_forum_move_new', __( '<strong>Error</strong>: You do not have the capability to move topics into this forum.', 'bbpress' ) );
		}
	}

	// Forum exists
	if ( ! empty( $forum_id ) ) {

		// Forum is a category
		if ( bbp_is_forum_category( $forum_id ) ) {
			bbp_add_error( 'bbp_edit_topic_forum_category', __( '<strong>Error</strong>: This forum is a category. No topics can be created in it.', 'bbpress' ) );

		// Forum is not a category
		} else {

			// Forum not editable by user and topic is moving
			if ( ( $forum_id !== $current_forum_id ) && ! current_user_can( 'edit_forum', $forum_id ) ) {

				// Forum is closed
				if ( bbp_is_forum_closed( $forum_id ) ) {
					bbp_add_error( 'bbp_edit_topic_forum_closed', __( '<strong>Error</strong>: This forum is closed to new topics.', 'bbpress' ) );
				}
			}

			// Forum not readable by user
			if ( ! current_user_can( 'read_forum', $forum_id ) ) {
				bbp_add_error( 'bbp_edit_topic_forum_read', __( '<strong>Error</strong>: You do not have the capability to read or create new topics in this forum.', 'bbpress' ) );
			}
		}
	}

	/** Topic Title ***********************************************************/

	if ( ! empty( $_POST['bbp_topic_title'] ) ) {
		$topic_title = sanitize_text_field( $_POST['bbp_topic_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the topic title before updating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $topic_title The topic title before updating it.
	 * @param int $topic_id Topic id.
	 */
	$topic_title = apply_filters( 'bbp_edit_topic_pre_title', $topic_title, $topic_id );
	if ( ! is_string( $topic_title ) ) {
		$topic_title = '';
	}

	// Validate the topic title
	bbp_validate_topic_title( $topic_title, 'bbp_edit_topic_title' );

	/** Topic Content *********************************************************/

	$topic_content = bbp_get_string_arg( $_POST, 'bbp_topic_content' );

	// Filter and sanitize

	/**
	 * Filters the topic content before updating it.
	 *
	 * @since 2.0.0 bbPress (r2780)
	 *
	 * @param string $topic_content The topic content before updating it.
	 * @param int $topic_id Topic id.
	 */
	$topic_content = apply_filters( 'bbp_edit_topic_pre_content', $topic_content, $topic_id );
	if ( ! is_string( $topic_content ) ) {
		$topic_content = '';
	}

	// No topic content
	if ( empty( $topic_content ) ) {
		bbp_add_error( 'bbp_edit_topic_content', __( '<strong>Error</strong>: Your topic cannot be empty.', 'bbpress' ) );
	}

	/** Topic Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, $topic_author, $topic_title, $topic_content, true ) ) {
		bbp_add_error( 'bbp_topic_moderation', __( '<strong>Error</strong>: Your topic cannot be edited at this time.', 'bbpress' ) );
	}

	/** Topic Status **********************************************************/

	// Get available topic statuses
	$topic_statuses = bbp_get_topic_statuses( $topic_id );

	// Use existing post_status
	$topic_status = $topic->post_status;

	// Maybe force into pending
	if ( bbp_is_topic_public( $topic_id ) && ! bbp_check_for_moderation( $anonymous_data, $topic_author, $topic_title, $topic_content ) ) {
		$topic_status = bbp_get_pending_status_id();

	// Check for possible posted topic status
	} elseif ( ! empty( $_POST['bbp_topic_status'] ) && in_array( $_POST['bbp_topic_status'], array_keys( $topic_statuses ), true ) ) {

		// Allow capable users to explicitly override the status
		if ( current_user_can( 'moderate', $topic_id ) ) {
			$topic_status = sanitize_key( $_POST['bbp_topic_status'] );

		// Not capable
		} else {
			bbp_add_error( 'bbp_edit_topic_status', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
		}
	}

	/** Topic Tags ************************************************************/

	// Replace allowed terms
	if ( bbp_allow_topic_tags() && isset( $_POST['bbp_topic_tags'] ) ) {
		$terms = array( bbp_get_topic_tag_tax_id() => bbp_get_topic_tag_names_for_update( $topic_id, $_POST['bbp_topic_tags'] ) );

	// Existing terms
	} else {
		$terms = array( bbp_get_topic_tag_tax_id() => explode( ',', bbp_get_topic_tag_names( $topic_id, ',' ) ) );
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for an edited topic.
	 *
	 * @since 2.0.0 bbPress (r3135)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_edit_topic_pre_extras', $topic_id );

	// A previously issued edit nonce does not satisfy a new password requirement.
	if ( ! current_user_can( 'moderate', $topic_id ) && bbp_get_password_required_id( $topic_id ) ) {
		bbp_add_error( 'bbp_edit_topic_permission', __( '<strong>Error</strong>: You do not have permission to edit that topic.', 'bbpress' ) );
	}

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $topic_data as an array
	// Just in time manipulation of topic data before being edited

	/**
	 * Filters the topic post data before updating it.
	 *
	 * @since 2.0.0 bbPress (r3223)
	 *
	 * @param array $value The topic post data before updating it.
	 */
	$topic_data = apply_filters(
		'bbp_edit_topic_pre_insert',
		array(
			'ID'           => $topic_id,
			'post_title'   => $topic_title,
			'post_content' => $topic_content,
			'post_status'  => $topic_status,
			'post_parent'  => $forum_id,
			'post_author'  => $topic_author,
			'post_type'    => bbp_get_topic_post_type(),
			'tax_input'    => $terms,
		)
	);

	// Preserve the original topic when its first logged edit is submitted.
	$log_topic_edit = ! empty( $_POST['bbp_log_topic_edit'] ) && ( '1' === $_POST['bbp_log_topic_edit'] );
	if ( $log_topic_edit ) {
		bbp_save_initial_post_revision( $topic_id );
	}

	// Toggle revisions to avoid duplicates
	if ( post_type_supports( bbp_get_topic_post_type(), 'revisions' ) ) {
		$revisions_removed = true;
		remove_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	// Insert topic
	$topic_id = wp_update_post( $topic_data, true );

	// Toggle revisions back on
	if ( true === $revisions_removed ) {
		$revisions_removed = false;
		add_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	/** No Errors *************************************************************/

	if ( ! is_wp_error( $topic_id ) ) {

		// Update counts, etc...
		$saved_author_id = bbp_parse_int( get_post_field( 'post_author', $topic_id, 'raw' ) );

		/**
		 * Fires after a topic is edited.
		 *
		 * @since 2.0.0 bbPress (r2753)
		 *
		 * @param int $topic_id The topic ID.
		 * @param int $forum_id The forum ID.
		 * @param array $anonymous_data The anonymous data.
		 * @param int $author_id The post author ID.
		 * @param bool $is_edit Whether this is an edit.
		 */
		do_action( 'bbp_edit_topic', $topic_id, $forum_id, $anonymous_data, $saved_author_id, true /* Is edit */ );

		/** Revisions *********************************************************/

		// Revision Reason
		if ( ! empty( $_POST['bbp_topic_edit_reason'] ) ) {
			$topic_edit_reason = sanitize_text_field( $_POST['bbp_topic_edit_reason'] );
		}

		// Update revision log
		if ( $log_topic_edit ) {
			$revision_id = wp_save_post_revision( $topic_id );
			if ( ! empty( $revision_id ) ) {
				bbp_update_topic_revision_log(
					array(
						'topic_id'    => $topic_id,
						'revision_id' => $revision_id,
						'author_id'   => bbp_get_current_user_id(),
						'reason'      => $topic_edit_reason
					)
				);
			}
		}

		/** Move Topic ********************************************************/

		// If the new forum id is not equal to the old forum id, run the
		// bbp_move_topic action and pass the topic's forum id as the
		// first arg and topic id as the second to update counts.
		if ( $forum_id !== $topic->post_parent ) {
			bbp_move_topic_handler( $topic_id, $topic->post_parent, $forum_id );
		}

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for an edited topic.
		 *
		 * @since 2.0.0 bbPress (r3135)
		 *
		 * @param int $topic_id The topic ID.
		 */
		do_action( 'bbp_edit_topic_post_extras', $topic_id );

		/** Redirect **********************************************************/

		// Redirect to
		$redirect_to = bbp_get_redirect_to();

		// View all?
		$view_all = bbp_get_view_all_for_object( 'edit_others_replies', $topic_id );

		// Get the topic URL
		$topic_url = bbp_get_topic_permalink( $topic_id, $redirect_to );

		// Add view all?
		if ( ! empty( $view_all ) ) {
			$topic_url = bbp_add_view_all( $topic_url, true );
		}

		// Allow to be filtered

		/**
		 * Filters the redirect URL after saving the topic.
		 *
		 * @since 2.0.0 bbPress (r3265)
		 *
		 * @param string|false $topic_url The redirect URL after saving the topic, or false when unavailable.
		 * @param bool $view_all View all.
		 * @param string $redirect_to Redirect to.
		 */
		$topic_url = apply_filters( 'bbp_edit_topic_redirect_to', $topic_url, $view_all, $redirect_to );

		/** Successful Edit ***************************************************/

		// Redirect back to new topic
		bbp_redirect( $topic_url );

	/** Errors ****************************************************************/

	} else {
		$append_error = esc_html( $topic_id->get_error_message() );
		/* translators: %s: Error message(s) */
		bbp_add_error( 'bbp_topic_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found with your topic: %s Please try again.', 'bbpress' ), $append_error ) );
	}
}

/**
 * Handle all the extra meta stuff from posting a new topic.
 *
 * @param mixed                $topic_id       Optional topic ID, validated by the function.
 * @param mixed                $forum_id       Optional forum ID, validated by the function.
 * @param array<string, mixed> $anonymous_data Sanitized anonymous poster data, if applicable.
 * @param mixed                $author_id      Author ID for a registered user.
 * @param bool                 $is_edit        Whether the topic is being edited. Defaults to false.
 *
 * @return void
 */
function bbp_update_topic( $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0, $is_edit = false ) {

	// Validate the ID's passed from 'bbp_new_topic' action
	$topic_id = bbp_get_topic_id( $topic_id );
	$forum_id = bbp_get_forum_id( $forum_id );

	// Get the current user ID
	$user_id  = bbp_get_current_user_id();

	// Bail if there is no topic
	if ( empty( $topic_id ) ) {
		return;
	}

	// Check author_id, fallback to the stored post author
	if ( empty( $author_id ) ) {
		$author_id = bbp_get_topic_author_id( $topic_id );
	}

	// Check forum_id, fallback to post_parent or meta
	if ( empty( $forum_id ) ) {
		$forum_id = bbp_get_topic_forum_id( $topic_id );
	}

	// Update locks
	update_post_meta( $topic_id, '_edit_last', $user_id );
	delete_post_meta( $topic_id, '_edit_lock' );

	// Forum/Topic meta (early, for use in downstream functions)
	bbp_update_topic_forum_id( $topic_id, $forum_id );
	bbp_update_topic_topic_id( $topic_id );

	// If anonymous post, store name, email, website and ip in post_meta.
	if ( ! empty( $anonymous_data ) ) {

		// Update anonymous meta data (not cookies)
		bbp_update_anonymous_post_author( $topic_id, $anonymous_data, bbp_get_topic_post_type() );

		// Set transient for throttle check (only on new, not edit)
		if ( empty( $is_edit ) ) {
			set_transient( '_bbp_' . bbp_current_author_ip() . '_last_posted', time(), HOUR_IN_SECONDS );
		}
	}

	// Get the topic types
	$topic_types = bbp_get_topic_types( $topic_id );

	// Sticky check after 'bbp_new_topic' action so forum ID meta is set
	if ( ! empty( $_POST['bbp_stick_topic'] ) && in_array( $_POST['bbp_stick_topic'], array_keys( $topic_types ), true ) ) {

		// What's the caps?
		if ( current_user_can( 'moderate', $topic_id ) && ( current_user_can( 'moderate' ) || ( 'super' !== $_POST['bbp_stick_topic'] && ! bbp_is_topic_super_sticky( $topic_id ) ) ) ) {

			// What's the haps?
			switch ( $_POST['bbp_stick_topic'] ) {

				// Sticky in this forum
				case 'stick'   :
					bbp_stick_topic( $topic_id );
					break;

				// Super sticky in all forums
				case 'super'   :
					bbp_stick_topic( $topic_id, true );
					break;

				// Unsticky from everywhere
				case 'unstick' :
				default        :
					bbp_unstick_topic( $topic_id );
					break;
			}
		}
	}

	// Update associated topic values if this is a new topic
	if ( empty( $is_edit ) ) {

		// Update poster activity time
		if ( ! empty( $author_id ) ) {
			bbp_update_user_last_posted( $author_id );
		}

		// Update poster IP
		update_post_meta( $topic_id, '_bbp_author_ip', bbp_current_author_ip(), false );

		// Last active time
		$last_active = get_post_field( 'post_date', $topic_id );

		// Reply topic meta
		bbp_update_topic_last_reply_id      ( $topic_id, 0            );
		bbp_update_topic_last_active_id     ( $topic_id, $topic_id    );
		bbp_update_topic_last_active_time   ( $topic_id, $last_active );
		bbp_update_topic_reply_count        ( $topic_id, 0            );
		bbp_update_topic_reply_count_hidden ( $topic_id, 0            );

		// Voice count is updated after engagements on bbp_new_topic and bbp_insert_topic.

		// Walk up ancestors and do the dirty work
		bbp_update_topic_walker( $topic_id, $last_active, $forum_id, 0, false );
	}

	// Bump the custom query cache
	wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );
}

/**
 * Suspend the core deleted-topic walker for one forum.
 *
 * The enclosing forum deletion refreshes the forum after its topics are
 * removed. Other deleted-topic callbacks continue to run.
 *
 * @since 2.6.22 bbPress (r8369)
 *
 * @param int       $forum_id Forum ID.
 * @param bool|null $suspend Whether to suspend, or null to read the current state.
 * @return bool Whether the deleted-topic walker is suspended for this forum.
 */
function bbp_suspend_deleted_topic_walker( $forum_id = 0, $suspend = null ) {
	/** @var array<int, true> $suspended */
	static $suspended = array();

	$forum_id = (int) $forum_id;
	if ( $forum_id < 1 ) {
		return false;
	}

	if ( true === $suspend ) {
		$suspended[ $forum_id ] = true;
	} elseif ( false === $suspend ) {
		unset( $suspended[ $forum_id ] );
	}

	return isset( $suspended[ $forum_id ] );
}

/**
 * Walks up the post_parent tree from the current topic_id, and updates the
 * meta data of forums above it. This calls several functions that all run
 * manual queries against the database to get their results. As such, this
 * function can be costly to run but is necessary to keep everything accurate.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int    $topic_id         Topic ID.
 * @param string $last_active_time Optional last active time.
 * @param int    $forum_id         Optional forum ID.
 * @param int    $reply_id         Optional reply ID.
 * @param bool   $refresh          Whether to reset the previous values. Defaults to true.
 *
 * @return void
 */
function bbp_update_topic_walker( $topic_id, $last_active_time = '', $forum_id = 0, $reply_id = 0, $refresh = true ) {

	// Validate topic_id
	$topic_id  = bbp_get_topic_id( $topic_id );

	// Define local variable(s)
	$active_id = 0;

	// Topic was passed
	if ( ! empty( $topic_id ) ) {

		// Get the forum ID if none was passed
		if ( empty( $forum_id ) ) {
			$forum_id = bbp_get_topic_forum_id( $topic_id );
		}

		// Set the active_id based on topic_id/reply_id
		$active_id = empty( $reply_id ) ? $topic_id : $reply_id;
	}

	// The enclosing forum deletion refreshes the forum after its topics are removed.
	if ( ( 'bbp_deleted_topic' === current_filter() ) && bbp_suspend_deleted_topic_walker( $forum_id ) ) {
		return;
	}

	// Topic status
	$topic_status = get_post_status( $topic_id );

	// Do not replace public forum activity with a non-public topic
	if ( ( false === $refresh ) && ! bbp_is_topic_public( $topic_id ) ) {
		return;
	}

	// If we want a full refresh, retain the resolved forum and query its values
	if ( true === $refresh ) {
		$topic_id = $reply_id = $active_id = $last_active_time = 0;
		$topic_status = bbp_get_public_status_id();
	}

	// Update this forum and its ancestors
	$forum = bbp_get_forum( $forum_id );
	if ( ! empty( $forum ) ) {
		bbp_update_forum(
			array(
				'forum_id'           => $forum->ID,
				'post_parent'        => $forum->post_parent,
				'last_topic_id'      => $topic_id,
				'last_reply_id'      => $reply_id,
				'last_active_id'     => $active_id,
				'last_active_time'   => $last_active_time,
				'last_active_status' => $topic_status
			)
		);
	}
}

/**
 * Handle the moving of a topic from one forum to another. This includes walking
 * up the old and new branches and updating the counts.
 *
 * @since 2.0.0 bbPress (r2907)
 *
 * @param int $topic_id     The topic id.
 * @param int $old_forum_id Old forum id.
 * @param int $new_forum_id New forum id.
 *
 * @return void
 */
function bbp_move_topic_handler( $topic_id, $old_forum_id, $new_forum_id ) {

	// Validate parameters
	$topic_id     = bbp_get_topic_id( $topic_id     );
	$old_forum_id = bbp_get_forum_id( $old_forum_id );
	$new_forum_id = bbp_get_forum_id( $new_forum_id );

	// Clean old and new forum caches before proceeding, to ensure subsequent
	// calls to forum objects are using updated data.
	clean_post_cache( $old_forum_id );
	clean_post_cache( $new_forum_id );

	// Update topic forum's ID
	bbp_update_topic_forum_id( $topic_id, $new_forum_id );

	// Update topic post parent with the new forum ID
	wp_update_post(
		array(
			'ID'          => $topic_id,
			'post_parent' => $new_forum_id,
		)
	);

	/** Stickies **************************************************************/

	// Get forum stickies
	$old_stickies = bbp_get_stickies( $old_forum_id );

	// Only proceed if stickies are found
	if ( ! empty( $old_stickies ) ) {

		// Define local variables
		$updated_stickies = array();

		// Loop through stickies of forum and add misses to the updated array
		foreach ( (array) $old_stickies as $sticky_topic_id ) {
			if ( $topic_id !== $sticky_topic_id ) {
				$updated_stickies[] = $sticky_topic_id;
			}
		}

		// If stickies are different, update or delete them
		if ( $updated_stickies !== $old_stickies ) {

			// No more stickies so delete the meta
			if ( empty( $updated_stickies ) ) {
				delete_post_meta( $old_forum_id, '_bbp_sticky_topics' );

			// Still stickies so update the meta
			} else {
				update_post_meta( $old_forum_id, '_bbp_sticky_topics', $updated_stickies );
			}

			// Topic was sticky, so restick in new forum
			bbp_stick_topic( $topic_id );
		}
	}

	/** Topic Replies *********************************************************/

	// Get the topics replies
	$replies = bbp_get_all_child_ids( $topic_id, bbp_get_reply_post_type() );

	// Update the forum_id of all replies in the topic
	foreach ( $replies as $reply_id ) {
		bbp_update_reply_forum_id( $reply_id, $new_forum_id );
	}

	/** Old forum_id **********************************************************/

	// Get topic ancestors
	$old_forum_ancestors = array_values( array_unique( array_merge( array( $old_forum_id ), (array) get_post_ancestors( $old_forum_id ) ) ) );

	// Public counts
	if ( bbp_is_topic_public( $topic_id ) ) {

		// Update old forum counts.
		bbp_decrease_forum_topic_count( $old_forum_id );

		// Update new forum counts.
		bbp_increase_forum_topic_count( $new_forum_id );

	// Non-public counts
	} else {

		// Update old forum counts.
		bbp_decrease_forum_topic_count_hidden( $old_forum_id );

		// Update new forum counts.
		bbp_increase_forum_topic_count_hidden( $new_forum_id );
	}

	// Get reply counts.
	$public_reply_count = bbp_get_public_child_count( $topic_id, bbp_get_reply_post_type() );
	$hidden_reply_count = bbp_get_non_public_child_count( $topic_id, bbp_get_reply_post_type() );

	// Bump reply counts.
	bbp_bump_forum_reply_count( $old_forum_id, -$public_reply_count );
	bbp_bump_forum_reply_count( $new_forum_id, $public_reply_count );
	bbp_bump_forum_reply_count_hidden( $old_forum_id, -$hidden_reply_count );
	bbp_bump_forum_reply_count_hidden( $new_forum_id, $hidden_reply_count );

	// Loop through ancestors and update them
	if ( ! empty( $old_forum_ancestors ) ) {
		foreach ( $old_forum_ancestors as $ancestor ) {
			if ( bbp_is_forum( $ancestor ) ) {
				bbp_update_forum(
					array(
						'forum_id' => $ancestor,
					)
				);
			}
		}
	}

	/** New forum_id **********************************************************/

	// Make sure we're not walking twice
	if ( ! in_array( $new_forum_id, $old_forum_ancestors, true ) ) {

		// Get topic ancestors
		$new_forum_ancestors = array_values( array_unique( array_merge( array( $new_forum_id ), (array) get_post_ancestors( $new_forum_id ) ) ) );

		// Make sure we're not walking twice
		$new_forum_ancestors = array_diff( $new_forum_ancestors, $old_forum_ancestors );

		// Loop through ancestors and update them
		if ( ! empty( $new_forum_ancestors ) ) {
			foreach ( $new_forum_ancestors as $ancestor ) {
				if ( bbp_is_forum( $ancestor ) ) {
					bbp_update_forum(
						array(
							'forum_id' => $ancestor,
						)
					);
				}
			}
		}
	}
}

/**
 * Merge topic handler.
 *
 * Handles the front end merge topic submission.
 *
 * @since 2.0.0 bbPress (r2756)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_merge_topic_handler( $action = '' ) {

	// Bail if action is not bbp-merge-topic
	if ( 'bbp-merge-topic' !== $action ) {
		return;
	}

	// Define local variable(s)
	$source_topic_id = $destination_topic_id = 0;
	$source_topic = $destination_topic = 0;
	$subscribers = $favoriters = $replies = array();

	/** Source Topic **********************************************************/

	// Topic id
	if ( empty( $_POST['bbp_topic_id'] ) ) {
		bbp_add_error( 'bbp_merge_topic_source_id', __( '<strong>Error</strong>: Topic ID not found.', 'bbpress' ) );
	} else {
		$source_topic_id = bbp_parse_int( $_POST['bbp_topic_id'] );
	}

	// Nonce check
	if ( ! bbp_verify_nonce_request( 'bbp-merge-topic_' . $source_topic_id ) ) {
		bbp_add_error( 'bbp_merge_topic_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// Get source topic
	$source_topic = bbp_get_topic( $source_topic_id );

	// Source topic not found
	if ( ! ( $source_topic instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_merge_topic_source_not_found', __( '<strong>Error</strong>: The topic you want to merge was not found.', 'bbpress' ) );
	}

	// User must moderate and edit the source topic
	if ( ( $source_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $source_topic->ID ) || ! current_user_can( 'edit_topic', $source_topic->ID ) ) ) {
		bbp_add_error( 'bbp_merge_topic_source_permission', __( '<strong>Error</strong>: You do not have permission to edit the source topic.', 'bbpress' ) );
	}

	/** Destination Topic *****************************************************/

	// Topic id
	if ( empty( $_POST['bbp_destination_topic'] ) ) {
		bbp_add_error( 'bbp_merge_topic_destination_id', __( '<strong>Error</strong>: Destination topic ID not found.', 'bbpress' ) );
	} else {
		$destination_topic_id = bbp_parse_int( $_POST['bbp_destination_topic'] );
	}

	// Get the destination topic
	$destination_topic = bbp_get_topic( $destination_topic_id );

	// Destination topic not found
	if ( ! ( $destination_topic instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_merge_topic_destination_not_found', __( '<strong>Error</strong>: The topic you want to merge to was not found.', 'bbpress' ) );
	}

	// A topic cannot be merged with itself
	if ( ( $source_topic instanceof WP_Post ) && ( $destination_topic instanceof WP_Post ) && ( $source_topic->ID === $destination_topic->ID ) ) {
		bbp_add_error( 'bbp_merge_topic_destination_same', __( '<strong>Error</strong>: The destination topic must be different from the source topic.', 'bbpress' ) );
	}

	// User must moderate and edit the destination topic
	if ( ( $destination_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $destination_topic->ID ) || ! current_user_can( 'edit_topic', $destination_topic->ID ) ) ) {
		bbp_add_error( 'bbp_merge_topic_destination_permission', __( '<strong>Error</strong>: You do not have permission to edit the destination topic.', 'bbpress' ) );
	}

	// Bail if errors
	if ( bbp_has_errors() || ! ( $source_topic instanceof WP_Post ) || ! ( $destination_topic instanceof WP_Post ) ) {
		return;
	}

	/** No Errors *************************************************************/

	// Update counts, etc...
	/**
	 * Fires before two topics are merged.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $destination_topic_id The destination topic ID.
	 * @param int $source_topic_id The source topic ID.
	 */
	do_action( 'bbp_merge_topic', $destination_topic->ID, $source_topic->ID );

	/** Date Check ************************************************************/

	// Check if the destination topic is older than the source topic
	if ( strtotime( $source_topic->post_date ) < strtotime( $destination_topic->post_date ) ) {

		// Set destination topic post_date to 1 second before source topic
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		$destination_post_date = date( 'Y-m-d H:i:s', strtotime( $source_topic->post_date ) - 1 );

		// Update destination topic
		wp_update_post(
			array(
				'ID'            => $destination_topic_id,
				'post_date'     => $destination_post_date,
				'post_date_gmt' => get_gmt_from_date( $destination_post_date )
			)
		);
	}

	/** Engagements ***********************************************************/

	// Get engagements from source topic
	$engagements = bbp_get_topic_engagements( $source_topic->ID );

	// Maybe migrate engagements
	if ( ! empty( $engagements ) ) {
		foreach ( $engagements as $engager ) {
			bbp_add_user_engagement( $engager, $destination_topic->ID );
		}
	}

	/** Subscriptions *********************************************************/

	// Get subscribers from source topic
	$subscribers = bbp_get_subscribers( $source_topic->ID );

	// Maybe migrate subscriptions
	if ( ! empty( $subscribers ) && ! empty( $_POST['bbp_topic_subscribers'] ) && ( '1' === $_POST['bbp_topic_subscribers'] ) && bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() ) ) {
		foreach ( $subscribers as $subscriber ) {
			bbp_add_user_subscription( $subscriber, $destination_topic->ID );
		}
	}

	/** Favorites *************************************************************/

	// Get favoriters from source topic
	$favoriters = bbp_get_topic_favoriters( $source_topic->ID );

	// Maybe migrate favorites
	if ( ! empty( $favoriters ) && ! empty( $_POST['bbp_topic_favoriters'] ) && ( '1' === $_POST['bbp_topic_favoriters'] ) ) {
		foreach ( $favoriters as $favoriter ) {
			bbp_add_user_favorite( $favoriter, $destination_topic->ID );
		}
	}

	/** Tags ******************************************************************/

	// Get the source topic tags
	$source_topic_tags = wp_get_post_terms( $source_topic->ID, bbp_get_topic_tag_tax_id(), array( 'fields' => 'names' ) );

	// Tags to possibly merge
	if ( ! empty( $source_topic_tags ) && ! is_wp_error( $source_topic_tags ) ) {

		// Shift the tags if told to
		if ( ! empty( $_POST['bbp_topic_tags'] ) && ( '1' === $_POST['bbp_topic_tags'] ) ) {
			wp_set_post_terms( $destination_topic->ID, $source_topic_tags, bbp_get_topic_tag_tax_id(), true );
		}

		// Delete the tags from the source topic
		wp_delete_object_term_relationships( $source_topic->ID, bbp_get_topic_tag_tax_id() );
	}

	/** Source Topic **********************************************************/

	// Get the source topic's current and old slugs
	$old_slugs          = get_post_meta( $source_topic->ID, '_wp_old_slug', false );
	$source_topic_slugs = bbp_get_string_array_values( $old_slugs );
	array_unshift( $source_topic_slugs, $source_topic->post_name );

	// Status
	bbp_open_topic( $source_topic->ID );

	// Sticky
	bbp_unstick_topic( $source_topic->ID );

	// Delete source topic's last & count meta data
	delete_post_meta( $source_topic->ID, '_bbp_last_reply_id'      );
	delete_post_meta( $source_topic->ID, '_bbp_last_active_id'     );
	delete_post_meta( $source_topic->ID, '_bbp_last_active_time'   );
	delete_post_meta( $source_topic->ID, '_bbp_voice_count'        );
	delete_post_meta( $source_topic->ID, '_bbp_reply_count'        );
	delete_post_meta( $source_topic->ID, '_bbp_reply_count_hidden' );

	// Delete source topics user relationships
	delete_post_meta( $source_topic->ID, '_bbp_favorite'     );
	delete_post_meta( $source_topic->ID, '_bbp_subscription' );
	delete_post_meta( $source_topic->ID, '_bbp_engagement'   );

	// Get the replies of the source topic
	$replies = (array) get_posts(
		array(
			'post_parent'    => $source_topic->ID,
			'post_type'      => bbp_get_reply_post_type(),
			'post_status'    => array_unique( array_merge( bbp_get_public_reply_statuses(), bbp_get_non_public_reply_statuses(), array( 'draft', 'future' ) ) ),
			'posts_per_page' => -1,
			'order'          => 'ASC'
		)
	);

	// Prepend the source topic to its replies array for processing
	array_unshift( $replies, $source_topic );

	/** Merge Replies *****************************************************/

	// Change the post_parent of each reply to the destination topic id
	foreach ( $replies as $reply ) {

		// Update the reply
		wp_update_post(
			array(
				'ID'          => $reply->ID,
				'post_title'  => '',
				'post_name'   => false,
				'post_type'   => bbp_get_reply_post_type(),
				'post_parent' => $destination_topic->ID,
				'guid'        => ''
			)
		);

		// Adjust reply meta values
		bbp_update_reply_topic_id( $reply->ID, $destination_topic->ID                           );
		bbp_update_reply_forum_id( $reply->ID, bbp_get_topic_forum_id( $destination_topic->ID ) );

		// Update the reply position
		bbp_update_reply_position( $reply->ID );

		// Do additional actions per merged reply
		/**
		 * Fires after a reply is moved during a topic merge.
		 *
		 * @since 2.0.0 bbPress (r2989)
		 *
		 * @param int $reply_id The reply ID.
		 * @param int $destination_topic_id The destination topic ID.
		 */
		do_action( 'bbp_merged_topic_reply', $reply->ID, $destination_topic->ID );
	}

	/** Redirects *************************************************************/

	// Move the source topic's old slugs to the destination topic
	if ( ! empty( $source_topic_slugs ) ) {
		$old_slugs               = get_post_meta( $destination_topic->ID, '_wp_old_slug', false );
		$destination_topic_slugs = bbp_get_string_array_values( $old_slugs );

		foreach ( $source_topic_slugs as $source_topic_slug ) {
			if ( ! empty( $source_topic_slug ) && ! in_array( $source_topic_slug, $destination_topic_slugs, true ) ) {
				add_post_meta( $destination_topic->ID, '_wp_old_slug', $source_topic_slug );
				$destination_topic_slugs[] = $source_topic_slug;
			}
		}

		delete_post_meta( $source_topic->ID, '_wp_old_slug' );
	}

	/** Successful Merge ******************************************************/

	// Update topic's last meta data
	bbp_update_topic_last_reply_id   ( $destination_topic->ID );
	bbp_update_topic_last_active_id  ( $destination_topic->ID );
	bbp_update_topic_last_active_time( $destination_topic->ID );

	// Send the post parent of the source topic as it has been shifted
	// (possibly to a new forum) so we need to update the counts of the
	// old forum as well as the new one
	/**
	 * Fires after two topics are merged.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $destination_topic_id The destination topic ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $source_topic The source topic ID.
	 */
	do_action( 'bbp_merged_topic', $destination_topic->ID, $source_topic->ID, $source_topic->post_parent );

	// Redirect back to new topic
	bbp_redirect( bbp_get_topic_permalink( $destination_topic->ID ) );
}

/**
 * Fix counts on topic merge.
 *
 * When a topic is merged, update the counts of source and destination topic
 * and their forums.
 *
 * @since 2.0.0 bbPress (r2756)
 * @since 2.6.17 bbPress (r7467) Recount both forums and topic engagements.
 *
 * @param int $destination_topic_id Destination topic id.
 * @param int $source_topic_id Source topic id.
 * @param int $source_topic_forum_id Source topic's forum id.
 *
 * @return void
 */
function bbp_merge_topic_count( $destination_topic_id, $source_topic_id, $source_topic_forum_id ) {
	$destination_forum_id = bbp_get_topic_forum_id( $destination_topic_id );

	/** Source Topic **********************************************************/

	// Forum Topic Counts
	bbp_update_forum_topic_count( $source_topic_forum_id, true );
	bbp_update_forum_topic_count_hidden( $source_topic_forum_id, false, true );

	// Forum Reply Counts
	foreach ( bbp_get_unique_array_values( array( $source_topic_forum_id, $destination_forum_id ) ) as $forum_id ) {
		bbp_update_forum_reply_count( $forum_id, true );
		bbp_update_forum_reply_count_hidden( $forum_id, true );
	}

	/** Destination Topic *****************************************************/

	// Topic Reply Counts
	bbp_update_topic_reply_count( $destination_topic_id );

	// Topic Hidden Reply Counts
	bbp_update_topic_reply_count_hidden( $destination_topic_id );

	// Topic Engagement and Voice Counts
	bbp_recalculate_topic_engagements( $destination_topic_id );
	bbp_update_topic_voice_count( $destination_topic_id );

	// Transfer the converted source topic author's contribution to replies
	if ( bbp_is_reply_published( $source_topic_id ) ) {
		$user_id = bbp_get_reply_author_id( $source_topic_id );
		bbp_bump_user_topic_count( $user_id, -1 );
		bbp_bump_user_reply_count( $user_id, 1 );
	}

	/**
	 * Fires while updating counts after a topic merge.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $destination_topic_id The destination topic ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $source_topic_forum_id The source topic forum ID.
	 */
	do_action( 'bbp_merge_topic_count', $destination_topic_id, $source_topic_id, $source_topic_forum_id );
}

/**
 * Split topic handler.
 *
 * Handles the front end split topic submission.
 *
 * @since 2.0.0 bbPress (r2756)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_split_topic_handler( $action = '' ) {

	// Bail if action is not 'bbp-split-topic'
	if ( 'bbp-split-topic' !== $action ) {
		return;
	}

	// Prevent debug notices
	$from_reply_id = $destination_topic_id = 0;
	$destination_topic_title = '';
	$destination_topic = $from_reply = $source_topic = '';
	$split_option = false;

	/** Split Reply ***********************************************************/

	if ( empty( $_POST['bbp_reply_id'] ) ) {
		bbp_add_error( 'bbp_split_topic_reply_id', __( '<strong>Error</strong>: A reply ID is required.', 'bbpress' ) );
	} else {
		$from_reply_id = bbp_parse_int( $_POST['bbp_reply_id'] );
	}

	$from_reply = bbp_get_reply( $from_reply_id );

	// Reply exists
	if ( ! ( $from_reply instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_split_topic_r_not_found', __( '<strong>Error</strong>: The reply you want to split from was not found.', 'bbpress' ) );
	}

	/** Topic to Split ********************************************************/

	// Get the topic being split
	if ( $from_reply instanceof WP_Post ) {
		$source_topic = bbp_get_topic( $from_reply->post_parent );
	}

	// No topic
	if ( ( $from_reply instanceof WP_Post ) && ! ( $source_topic instanceof WP_Post ) ) {
		bbp_add_error( 'bbp_split_topic_source_not_found', __( '<strong>Error</strong>: The topic you want to split was not found.', 'bbpress' ) );
	}

	// Nonce check failed
	if ( ( $source_topic instanceof WP_Post ) && ! bbp_verify_nonce_request( 'bbp-split-topic_' . $source_topic->ID ) ) {
		bbp_add_error( 'bbp_split_topic_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// User must moderate and edit the source topic
	if ( ( $source_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $source_topic->ID ) || ! current_user_can( 'edit_topic', $source_topic->ID ) ) ) {
		bbp_add_error( 'bbp_split_topic_source_permission', __( '<strong>Error</strong>: You do not have permission to edit the source topic.', 'bbpress' ) );
	}

	// How to Split
	if ( ! empty( $_POST['bbp_topic_split_option'] ) ) {
		$split_option = sanitize_key( $_POST['bbp_topic_split_option'] );
	}

	// Invalid split option
	if ( empty( $split_option ) || ! in_array( $split_option, array( 'existing', 'reply' ), true ) ) {
		bbp_add_error( 'bbp_split_topic_option', __( '<strong>Error</strong>: You need to choose a valid split option.', 'bbpress' ) );

	// Valid Split Option
	} else {

		// What kind of split
		switch ( $split_option ) {

			// Into an existing topic
			case 'existing' :

				// Get destination topic id
				if ( empty( $_POST['bbp_destination_topic'] ) ) {
					bbp_add_error( 'bbp_split_topic_destination_id', __( '<strong>Error</strong>: A topic ID is required.', 'bbpress' ) );
				} else {
					$destination_topic_id = bbp_parse_int( $_POST['bbp_destination_topic'] );
				}

				// Get the destination topic
				$destination_topic = bbp_get_topic( $destination_topic_id );

				// No destination topic
				if ( ! ( $destination_topic instanceof WP_Post ) ) {
					bbp_add_error( 'bbp_split_topic_destination_not_found', __( '<strong>Error</strong>: The topic you want to split to was not found.', 'bbpress' ) );
				}

				// A topic cannot be split into itself
				if ( ( $source_topic instanceof WP_Post ) && ( $destination_topic instanceof WP_Post ) && ( $source_topic->ID === $destination_topic->ID ) ) {
					bbp_add_error( 'bbp_split_topic_destination_same', __( '<strong>Error</strong>: The destination topic must be different from the source topic.', 'bbpress' ) );
				}

				// User must moderate and edit the destination topic
				if ( ( $destination_topic instanceof WP_Post ) && ( ! current_user_can( 'moderate', $destination_topic->ID ) || ! current_user_can( 'edit_topic', $destination_topic->ID ) ) ) {
					bbp_add_error( 'bbp_split_topic_destination_permission', __( '<strong>Error</strong>: You do not have permission to edit the destination topic.', 'bbpress' ) );
				}

				break;

			// Split at reply into a new topic
			case 'reply' :
			default :
				// User needs to be able to publish topics
				if ( current_user_can( 'publish_topics' ) ) {

					// Bail before converting the reply if there are errors
					if ( bbp_has_errors() || ! ( $from_reply instanceof WP_Post ) || ! ( $source_topic instanceof WP_Post ) ) {
						break;
					}

					// Use the new title that was passed
					if ( ! empty( $_POST['bbp_topic_split_destination_title'] ) ) {
						$destination_topic_title = sanitize_text_field( $_POST['bbp_topic_split_destination_title'] );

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
							'ID'          => $from_reply->ID,
							'post_title'  => $destination_topic_title,
							'post_name'   => false,
							'post_type'   => bbp_get_topic_post_type(),
							'post_parent' => $source_topic->post_parent,
							'menu_order'  => 0,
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
						bbp_add_error( 'bbp_split_topic_destination_reply', __( '<strong>Error</strong>: There was a problem converting the reply into the topic. Please try again.', 'bbpress' ) );
					} else {
						// Make sure the new topic knows its a topic
						bbp_update_topic_topic_id( $from_reply->ID );
						bbp_update_topic_forum_id( $from_reply->ID, $source_topic->post_parent );
					}

				// User cannot publish posts
				} else {
					bbp_add_error( 'bbp_split_topic_destination_permission', __( '<strong>Error</strong>: You do not have permission to create new topics. The reply could not be converted into a topic.', 'bbpress' ) );
				}

				break;
		}
	}

	// Bail if there are errors
	if ( bbp_has_errors() || ! ( $from_reply instanceof WP_Post ) || ! ( $source_topic instanceof WP_Post ) || ! ( $destination_topic instanceof WP_Post ) ) {
		return;
	}

	/** No Errors - Do the Spit ***********************************************/

	// Update counts, etc...
	/**
	 * Fires before a topic is split.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $from_reply_id The from reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_pre_split_topic', $from_reply->ID, $source_topic->ID, $destination_topic->ID );

	/** Date Check ************************************************************/

	// Check if the destination topic is older than the from reply
	if ( strtotime( $from_reply->post_date ) < strtotime( $destination_topic->post_date ) ) {

		// Set destination topic post_date to 1 second before from reply
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		$destination_post_date = date( 'Y-m-d H:i:s', strtotime( $from_reply->post_date ) - 1 );

		// Update destination topic
		wp_update_post(
			array(
				'ID'            => $destination_topic->ID,
				'post_date'     => $destination_post_date,
				'post_date_gmt' => get_gmt_from_date( $destination_post_date )
			)
		);
	}

	/** Subscriptions *********************************************************/

	// Copy the subscribers
	if ( ! empty( $_POST['bbp_topic_subscribers'] ) && '1' === $_POST['bbp_topic_subscribers'] && bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() ) ) {

		// Get the subscribers
		$subscribers = bbp_get_subscribers( $source_topic->ID );

		if ( ! empty( $subscribers ) ) {

			// Add subscribers to new topic
			foreach ( (array) $subscribers as $subscriber ) {
				bbp_add_user_subscription( $subscriber, $destination_topic->ID );
			}
		}
	}

	/** Favorites *************************************************************/

	// Copy the favoriters if told to
	if ( ! empty( $_POST['bbp_topic_favoriters'] ) && ( '1' === $_POST['bbp_topic_favoriters'] ) ) {

		// Get the favoriters
		$favoriters = bbp_get_topic_favoriters( $source_topic->ID );

		if ( ! empty( $favoriters ) ) {

			// Add the favoriters to new topic
			foreach ( (array) $favoriters as $favoriter ) {
				bbp_add_user_favorite( $favoriter, $destination_topic->ID );
			}
		}
	}

	/** Tags ******************************************************************/

	// Copy the tags if told to
	if ( ! empty( $_POST['bbp_topic_tags'] ) && ( '1' === $_POST['bbp_topic_tags'] ) ) {

		// Get the source topic tags
		$source_topic_tags = wp_get_post_terms( $source_topic->ID, bbp_get_topic_tag_tax_id(), array( 'fields' => 'names' ) );

		if ( is_array( $source_topic_tags ) && ! empty( $source_topic_tags ) ) {
			wp_set_post_terms( $destination_topic->ID, $source_topic_tags, bbp_get_topic_tag_tax_id(), true );
		}
	}

	/** Split Replies *********************************************************/

	// get_posts() is not used because it doesn't allow us to use '>='
	// comparison without a filter.
	$bbp_db        = bbp_db();
	$query         = $bbp_db->prepare( "SELECT * FROM {$bbp_db->posts} WHERE {$bbp_db->posts}.post_date >= %s AND {$bbp_db->posts}.post_parent = %d AND {$bbp_db->posts}.post_type = %s ORDER BY {$bbp_db->posts}.post_date ASC", $from_reply->post_date, $source_topic->ID, bbp_get_reply_post_type() );
	$replies       = (array) $bbp_db->get_results( $query );
	$last_reply_id = $from_reply->ID;
	$freshness     = $from_reply->post_date;

	// Make sure there are replies to loop through
	if ( ! empty( $replies ) ) {

		// Save reply ids
		$reply_ids = array();

		// Change the post_parent of each reply to the destination topic id
		foreach ( $replies as $reply ) {
			if ( ! is_object( $reply ) || ! isset( $reply->ID, $reply->post_date ) ) {
				continue;
			}

			$reply_id   = bbp_parse_int( $reply->ID );
			$reply_date = bbp_parse_string( $reply->post_date );
			if ( ( $reply_id <= 0 ) || ( '' === $reply_date ) ) {
				continue;
			}

			// Update the reply
			wp_update_post(
				array(
					'ID'          => $reply_id,
					'post_title'  => '',
					'post_name'   => false, // will be automatically generated
					'post_parent' => $destination_topic->ID,
					'guid'        => ''
				)
			);

			// Gather reply ids
			$reply_ids[] = $reply_id;

			// Adjust reply meta values
			bbp_update_reply_topic_id( $reply_id, $destination_topic->ID                           );
			bbp_update_reply_forum_id( $reply_id, bbp_get_topic_forum_id( $destination_topic->ID ) );

			// Adjust reply position
			bbp_update_reply_position( $reply_id );

			// Adjust reply to values
			$reply_to = bbp_get_reply_to( $reply_id );

			// Not a reply to a reply that moved over
			if ( ! in_array( $reply_to, $reply_ids, true ) ) {
				bbp_update_reply_to( $reply_id, 0 );
			}

			// New topic from reply can't be a reply to
			if ( ( $from_reply->ID === $destination_topic->ID ) && ( $from_reply->ID === $reply_to ) ) {
				bbp_update_reply_to( $reply_id, 0 );
			}

			// Do additional actions per split reply
			/**
			 * Fires after a reply is moved during a topic split.
			 *
			 * @since 2.0.0 bbPress (r2993)
			 *
			 * @param int $reply_id The reply ID.
			 * @param int $destination_topic_id The destination topic ID.
			 */
			do_action( 'bbp_split_topic_reply', $reply_id, $destination_topic->ID );

			$last_reply_id = $reply_id;
			$freshness     = $reply_date;
		}

		// Remove reply to from new topic
		if ( $from_reply->ID === $destination_topic->ID ) {
			delete_post_meta( $from_reply->ID, '_bbp_reply_to' );
		}
	}

	// It is a new topic and we need to set some default metas to make
	// the topic display in bbp_has_topics() list
	if ( 'reply' === $split_option ) {
		bbp_update_topic_last_reply_id   ( $destination_topic->ID, $last_reply_id );
		bbp_update_topic_last_active_id  ( $destination_topic->ID, $last_reply_id );
		bbp_update_topic_last_active_time( $destination_topic->ID, $freshness     );
	}

	// Update source topic ID last active
	bbp_update_topic_last_reply_id   ( $source_topic->ID );
	bbp_update_topic_last_active_id  ( $source_topic->ID );
	bbp_update_topic_last_active_time( $source_topic->ID );

	/** Successful Split ******************************************************/

	// Update counts, etc...
	/**
	 * Fires after a topic is split.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $from_reply_id The from reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_post_split_topic', $from_reply->ID, $source_topic->ID, $destination_topic->ID );

	// Redirect back to the topic
	bbp_redirect( bbp_get_topic_permalink( $destination_topic->ID ) );
}

/**
 * Fix counts on topic split.
 *
 * When a topic is split, update the counts of source and destination topic
 * and their forums.
 *
 * @since 2.0.0 bbPress (r2756)
 * @since 2.6.17 bbPress (r7467) Recount both forums and topic engagements.
 *
 * @param int $from_reply_id From reply id.
 * @param int $source_topic_id Source topic id.
 * @param int $destination_topic_id Destination topic id.
 *
 * @return void
 */
function bbp_split_topic_count( $from_reply_id, $source_topic_id, $destination_topic_id ) {
	$source_forum_id      = bbp_get_topic_forum_id( $source_topic_id );
	$destination_forum_id = bbp_get_topic_forum_id( $destination_topic_id );

	// A reply converted into a topic changes its forum's topic counts
	if ( bbp_is_topic( $from_reply_id ) ) {
		bbp_update_forum_topic_count( $destination_forum_id, true );
		bbp_update_forum_topic_count_hidden( $destination_forum_id, false, true );

		// Transfer the public contribution between count types
		if ( bbp_is_topic_published( $from_reply_id ) ) {
			$user_id = bbp_get_topic_author_id( $from_reply_id );
			bbp_bump_user_reply_count( $user_id, -1 );
			bbp_bump_user_topic_count( $user_id, 1 );
		}
	}

	// Recount replies in both forums
	foreach ( bbp_get_unique_array_values( array( $source_forum_id, $destination_forum_id ) ) as $forum_id ) {
		bbp_update_forum_reply_count( $forum_id, true );
		bbp_update_forum_reply_count_hidden( $forum_id, true );
	}

	// Topic Reply Counts
	bbp_update_topic_reply_count( $source_topic_id      );
	bbp_update_topic_reply_count( $destination_topic_id );

	// Topic Hidden Reply Counts
	bbp_update_topic_reply_count_hidden( $source_topic_id      );
	bbp_update_topic_reply_count_hidden( $destination_topic_id );

	// Topic Engagement and Voice Counts
	bbp_recalculate_topic_engagements( $source_topic_id      );
	bbp_recalculate_topic_engagements( $destination_topic_id );
	bbp_update_topic_voice_count( $source_topic_id      );
	bbp_update_topic_voice_count( $destination_topic_id );

	/**
	 * Fires while updating counts after a topic split.
	 *
	 * @since 2.0.0 bbPress (r2756)
	 *
	 * @param int $from_reply_id The from reply ID.
	 * @param int $source_topic_id The source topic ID.
	 * @param int $destination_topic_id The destination topic ID.
	 */
	do_action( 'bbp_split_topic_count', $from_reply_id, $source_topic_id, $destination_topic_id );
}

/**
 * Handles the front end tag management (renaming, merging, destroying).
 *
 * @since 2.1.0 bbPress (r3671)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_edit_topic_tag_handler( $action = '' ) {

	// Bail if required POST actions aren't passed
	if ( empty( $_POST['tag-id'] ) ) {
		return;
	}

	// Setup possible get actions
	$possible_actions = array(
		'bbp-update-topic-tag',
		'bbp-merge-topic-tag',
		'bbp-delete-topic-tag'
	);

	// Bail if actions aren't meant for this function
	if ( ! in_array( $action, $possible_actions, true ) ) {
		return;
	}

	// Setup vars
	$tag_id = bbp_parse_int( $_POST['tag-id'] );
	$tag    = get_term( $tag_id, bbp_get_topic_tag_tax_id() );

	// Tag does not exist
	$tag_error = is_wp_error( $tag ) && $tag->get_error_message();
	if ( $tag_error ) {
		/* translators: %s: Error message(s) */
		bbp_add_error( 'bbp_manage_topic_invalid_tag', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found while getting the tag: %s', 'bbpress' ), $tag->get_error_message() ) );
	}

	// What action are we trying to perform?
	switch ( $action ) {

		// Update tag
		case 'bbp-update-topic-tag' :

			// Nonce check
			$valid_nonce = bbp_verify_nonce_request( 'update-tag_' . $tag_id );
			if ( ! $valid_nonce ) {
				bbp_add_error( 'bbp_manage_topic_tag_update_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
			}

			// Can user edit topic tags?
			$can_edit_tag = current_user_can( 'edit_topic_tag', $tag_id );
			if ( ! $can_edit_tag ) {
				bbp_add_error( 'bbp_manage_topic_tag_update_permission', __( '<strong>Error</strong>: You do not have permission to edit the topic tags.', 'bbpress' ) );
			}

			// No tag name was provided
			$valid_name = ! empty( $_POST['tag-name'] ) && is_scalar( $_POST['tag-name'] );
			if ( ! $valid_name ) {
				bbp_add_error( 'bbp_manage_topic_tag_update_name', __( '<strong>Error</strong>: You need to enter a tag name.', 'bbpress' ) );
			}

			$valid_slug = empty( $_POST['tag-slug'] ) || is_scalar( $_POST['tag-slug'] );
			if ( ! $valid_slug ) {
				bbp_add_error( 'bbp_manage_topic_tag_update_slug', __( '<strong>Error</strong>: The tag slug is invalid.', 'bbpress' ) );
			}

			$valid_description = empty( $_POST['tag-description'] ) || is_scalar( $_POST['tag-description'] );
			if ( ! $valid_description ) {
				bbp_add_error( 'bbp_manage_topic_tag_update_description', __( '<strong>Error</strong>: The tag description is invalid.', 'bbpress' ) );
			}

			$valid_update = ! $tag_error
				&& $valid_nonce
				&& $can_edit_tag
				&& $valid_name
				&& $valid_slug
				&& $valid_description;
			if ( bbp_has_errors() || ! $valid_update ) {
				return;
			}

			// Attempt to update the tag
			$name        = (string) $_POST['tag-name'];
			$slug        = '';
			$description = '';
			if ( ! empty( $_POST['tag-slug'] ) ) {
				$slug = bbp_parse_string( $_POST['tag-slug'] );
			}
			if ( ! empty( $_POST['tag-description'] ) ) {
				$description = bbp_parse_string( $_POST['tag-description'] );
			}
			$tag         = wp_update_term(
				$tag_id,
				bbp_get_topic_tag_tax_id(),
				array(
					'name'        => $name,
					'slug'        => $slug,
					'description' => $description
				)
			);

			// Cannot update tag
			$update_error = is_wp_error( $tag ) && $tag->get_error_message();
			if ( $update_error ) {
				/* translators: %s: Error message(s) */
				bbp_add_error( 'bbp_manage_topic_tag_update_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found while updating the tag: %s', 'bbpress' ), $tag->get_error_message() ) );
			}

			if ( bbp_has_errors() || $update_error ) {
				return;
			}

			// Redirect
			$redirect = get_term_link( $tag_id, bbp_get_topic_tag_tax_id() );

			// Update counts, etc...
			/**
			 * Fires after a topic tag is updated.
			 *
			 * @since 2.0.0 bbPress (r2768)
			 *
			 * @param int $tag_id The tag ID.
			 * @param mixed $tag The result of updating the topic tag.
			 * @param string $name The submitted name.
			 * @param mixed $slug The submitted slug.
			 * @param mixed $description The submitted description.
			 */
			do_action( 'bbp_update_topic_tag', $tag_id, $tag, $name, $slug, $description );

			break;

		// Merge two tags
		case 'bbp-merge-topic-tag'  :

			// Nonce check
			$valid_nonce = bbp_verify_nonce_request( 'merge-tag_' . $tag_id );
			if ( ! $valid_nonce ) {
				bbp_add_error( 'bbp_manage_topic_tag_merge_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
			}

			// Can user edit topic tags?
			$can_edit_tags = current_user_can( 'edit_topic_tags' );
			if ( ! $can_edit_tags ) {
				bbp_add_error( 'bbp_manage_topic_tag_merge_permission', __( '<strong>Error</strong>: You do not have permission to edit the topic tags.', 'bbpress' ) );
			}

			// No tag name was provided
			$valid_name = ! empty( $_POST['tag-existing-name'] ) && is_scalar( $_POST['tag-existing-name'] );
			if ( ! $valid_name ) {
				bbp_add_error( 'bbp_manage_topic_tag_merge_name', __( '<strong>Error</strong>: You need to enter a tag name.', 'bbpress' ) );
			}

			if ( bbp_has_errors() || $tag_error || ! $valid_nonce || ! $can_edit_tags || ! $valid_name ) {
				return;
			}

			// Unsanitized name of existing tag
			$name = (string) $_POST['tag-existing-name'];

			// If term does not exist, create it
			$tag = term_exists( $name, bbp_get_topic_tag_tax_id() );
			if ( empty( $tag ) ) {
				$tag = wp_insert_term( $name, bbp_get_topic_tag_tax_id() );
			}

			// Problem inserting the new term
			$insert_error = is_wp_error( $tag ) && $tag->get_error_message();
			if ( $insert_error ) {
				/* translators: %s: Error message(s) */
				bbp_add_error( 'bbp_manage_topic_tag_merge_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found while merging the tags: %s', 'bbpress' ), $tag->get_error_message() ) );
			}

			// Merging in to...
			$to_tag = is_array( $tag ) ? (int) $tag['term_id'] : 0;
			if ( ( 0 === $to_tag ) && ! $insert_error ) {
				bbp_add_error( 'bbp_manage_topic_tag_merge_error', __( '<strong>Error</strong>: The destination tag could not be found.', 'bbpress' ) );
			}

			// Attempting to merge a tag into itself
			if ( $tag_id === $to_tag ) {
				bbp_add_error( 'bbp_manage_topic_tag_merge_same', __( '<strong>Error</strong>: The tags which are being merged can not be the same.', 'bbpress' ) );
			}

			if ( bbp_has_errors() || $insert_error ) {
				return;
			}

			// Delete the old term
			$tag = wp_delete_term(
				$tag_id,
				bbp_get_topic_tag_tax_id(),
				array(
					'default'       => $to_tag,
					'force_default' => true
				)
			);

			// Error merging the terms
			$merge_error = is_wp_error( $tag ) && $tag->get_error_message();
			if ( $merge_error ) {
				/* translators: %s: Error message(s) */
				bbp_add_error( 'bbp_manage_topic_tag_merge_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found while merging the tags: %s', 'bbpress' ), $tag->get_error_message() ) );
			}

			if ( bbp_has_errors() || $merge_error ) {
				return;
			}

			// Redirect
			$redirect = get_term_link( (int) $to_tag, bbp_get_topic_tag_tax_id() );

			// Update counts, etc...
			/**
			 * Fires after a topic tag is merged.
			 *
			 * @since 2.0.0 bbPress (r2768)
			 *
			 * @param int $tag_id The tag ID.
			 * @param int $to_tag The destination topic tag ID.
			 * @param mixed $tag The result of deleting the source tag.
			 */
			do_action( 'bbp_merge_topic_tag', $tag_id, $to_tag, $tag );

			break;

		// Delete tag
		case 'bbp-delete-topic-tag' :

			// Nonce check
			$valid_nonce = bbp_verify_nonce_request( 'delete-tag_' . $tag_id );
			if ( ! $valid_nonce ) {
				bbp_add_error( 'bbp_manage_topic_tag_delete_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
			}

			// Can user delete topic tags?
			$can_delete_tag = current_user_can( 'delete_topic_tag', $tag_id );
			if ( ! $can_delete_tag ) {
				bbp_add_error( 'bbp_manage_topic_tag_delete_permission', __( '<strong>Error</strong>: You do not have permission to delete the topic tags.', 'bbpress' ) );
			}

			if ( bbp_has_errors() || $tag_error || ! $valid_nonce || ! $can_delete_tag ) {
				return;
			}

			// Attempt to delete term
			$tag = wp_delete_term( $tag_id, bbp_get_topic_tag_tax_id() );

			// Error deleting term
			$delete_error = is_wp_error( $tag ) && $tag->get_error_message();
			if ( $delete_error ) {
				/* translators: %s: Error message(s) */
				bbp_add_error( 'bbp_manage_topic_tag_delete_error', sprintf( __( '<strong>Error</strong>: The following problem(s) have been found while deleting the tag: %s', 'bbpress' ), $tag->get_error_message() ) );
			}

			if ( bbp_has_errors() || $delete_error ) {
				return;
			}

			// We don't have any other place to go other than home! Or we may die because of the 404 disease
			$redirect = bbp_get_forums_url();

			// Update counts, etc...
			/**
			 * Fires after a topic tag is deleted.
			 *
			 * @since 2.0.0 bbPress (r2768)
			 *
			 * @param int $tag_id The tag ID.
			 * @param mixed $tag The result of deleting the topic tag.
			 */
			do_action( 'bbp_delete_topic_tag', $tag_id, $tag );

			break;
	}

	/** Successful Moderation *************************************************/

	if ( bbp_has_errors() ) {
		return;
	}

	// Redirect back
	$redirect = ( ! empty( $redirect ) && ! is_wp_error( $redirect ) )
		? $redirect
		: home_url();

	bbp_redirect( $redirect );
}

/** Helpers *******************************************************************/

/**
 * Return an associative array of available topic statuses.
 *
 * @since 2.4.0 bbPress (r5060)
 *
 * @param int $topic_id Optional. Topic id.
 *
 * @return array<string, string>
 */
function bbp_get_topic_statuses( $topic_id = 0 ) {

	/**
	 * Filters an associative array of available topic statuses.
	 *
	 * @since 2.4.0 bbPress (r5060)
	 *
	 * @param array<string, string> $value An associative array of available topic statuses.
	 * @param int $topic_id Topic id.
	 */
	return (array) apply_filters(
		'bbp_get_topic_statuses',
		array(
			bbp_get_public_status_id()  => _x( 'Open',    'Open the topic',      'bbpress' ),
			bbp_get_closed_status_id()  => _x( 'Closed',  'Close the topic',     'bbpress' ),
			bbp_get_spam_status_id()    => _x( 'Spam',    'Spam the topic',      'bbpress' ),
			bbp_get_trash_status_id()   => _x( 'Trash',   'Trash the topic',     'bbpress' ),
			bbp_get_pending_status_id() => _x( 'Pending', 'Unapprove the topic', 'bbpress' )
		),
		$topic_id
	);
}

/**
 * Return an associative array of topic sticky types.
 *
 * @since 2.4.0 bbPress (r5060)
 *
 * @param int $topic_id Optional. Topic id.
 *
 * @return array<string, string>
 */
function bbp_get_topic_types( $topic_id = 0 ) {

	/**
	 * Filters an associative array of topic sticky types.
	 *
	 * @since 2.4.0 bbPress (r5060)
	 *
	 * @param array<string, string> $value An associative array of topic sticky types.
	 * @param int $topic_id Topic id.
	 */
	return (array) apply_filters(
		'bbp_get_topic_types',
		array(
			'unstick' => _x( 'Normal',       'Unstick a topic',         'bbpress' ),
			'stick'   => _x( 'Sticky',       'Make topic sticky',       'bbpress' ),
			'super'   => _x( 'Super Sticky', 'Make topic super sticky', 'bbpress' )
		),
		$topic_id
	);
}

/**
 * Return array of available topic toggle actions.
 *
 * @since 2.6.0 bbPress (r6142)
 *
 * @param int $topic_id Optional. Topic id.
 *
 * @return array<array-key, string>
 */
function bbp_get_topic_toggles( $topic_id = 0 ) {

	/**
	 * Filters the array of available topic toggle actions.
	 *
	 * @since 2.6.0 bbPress (r6142)
	 *
	 * @param array<array-key, string> $value The array of available topic toggle actions.
	 * @param int $topic_id Topic id.
	 */
	return (array) apply_filters(
		'bbp_get_toggle_topic_actions',
		array(
			'bbp_toggle_topic_close',
			'bbp_toggle_topic_stick',
			'bbp_toggle_topic_spam',
			'bbp_toggle_topic_trash',
			'bbp_toggle_topic_approve'
		),
		$topic_id
	);
}

/**
 * Return array of public topic statuses.
 *
 * @since 2.6.0 bbPress (r6384)
 *
 * @return array<array-key, string>
 */
function bbp_get_public_topic_statuses() {
	$statuses = array(
		bbp_get_public_status_id(),
		bbp_get_closed_status_id()
	);

	/**
	 * Filters the array of public topic statuses.
	 *
	 * @since 2.6.0 bbPress (r6384)
	 *
	 * @param array<array-key, string> $statuses The array of public topic statuses.
	 */
	return (array) apply_filters( 'bbp_get_public_topic_statuses', $statuses );
}

/**
 * Return array of non-public topic statuses.
 *
 * @since 2.6.0 bbPress (r6644)
 *
 * @return array<array-key, string>
 */
function bbp_get_non_public_topic_statuses() {
	$statuses = array(
		bbp_get_trash_status_id(),
		bbp_get_spam_status_id(),
		bbp_get_pending_status_id()
	);

	/**
	 * Filters the array of non-public topic statuses.
	 *
	 * @since 2.6.0 bbPress (r6644)
	 *
	 * @param array<array-key, string> $statuses The array of non-public topic statuses.
	 */
	return (array) apply_filters( 'bbp_get_non_public_topic_statuses', $statuses );
}

/** Stickies ******************************************************************/

/**
 * Return sticky topics of a forum.
 *
 * @since 2.0.0 bbPress (r2592)
 *
 * @param int $forum_id Optional. If not passed, super stickies are returned.
 *
 * @return array<int> IDs of sticky topics of a forum or super stickies.
 */
function bbp_get_stickies( $forum_id = 0 ) {

	// Get stickies (maybe super if empty)
	$stickies = empty( $forum_id )
		? bbp_get_super_stickies()
		: get_post_meta( $forum_id, '_bbp_sticky_topics', true );

	// Cast as array
	$stickies = ( empty( $stickies ) || ! is_array( $stickies ) )
		? array()
		: bbp_parse_id_list( $stickies );

	/**
	 * Filters the sticky topics of a forum.
	 *
	 * @since 2.0.0 bbPress (r2592)
	 *
	 * @param array<int> $stickies IDs of sticky topics of a forum or super stickies.
	 * @param int $forum_id If not passed, super stickies are returned.
	 */
	return (array) apply_filters( 'bbp_get_stickies', $stickies, $forum_id );
}

/**
 * Return topics stuck to front page of the forums.
 *
 * @since 2.0.0 bbPress (r2592)
 *
 * @return array<int> IDs of super sticky topics.
 */
function bbp_get_super_stickies() {

	// Get super stickies
	$stickies = get_option( '_bbp_super_sticky_topics', array() );

	// Cast as array
	$stickies = ( empty( $stickies ) || ! is_array( $stickies ) )
		? array()
		: bbp_parse_id_list( $stickies );

	/**
	 * Filters the topics stuck to front page of the forums.
	 *
	 * @since 2.0.0 bbPress (r2592)
	 *
	 * @param array<int> $stickies IDs of super sticky topics.
	 */
	return (array) apply_filters( 'bbp_get_super_stickies', $stickies );
}

/** Topics Actions ************************************************************/

/**
 * Handles the front end opening/closing, spamming/unspamming,
 * sticking/unsticking and trashing/untrashing/deleting of topics.
 *
 * @since 2.0.0 bbPress (r2727)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_toggle_topic_handler( $action = '' ) {

	// Bail if required GET actions aren't passed
	if ( empty( $_GET['topic_id'] ) ) {
		return;
	}

	// What's the topic id?
	$topic_id = bbp_get_topic_id( bbp_parse_int( $_GET['topic_id'] ) );

	// Get possible topic-handler toggles
	$toggles = bbp_get_topic_toggles( $topic_id );

	// Bail if actions aren't meant for this function
	if ( ! in_array( $action, $toggles, true ) ) {
		return;
	}

	// Make sure topic exists
	$topic = bbp_get_topic( $topic_id );
	$topic_exists = ! empty( $topic );
	if ( ! $topic_exists ) {
		bbp_add_error( 'bbp_toggle_topic_missing', __( '<strong>Error</strong>: This topic could not be found or no longer exists.', 'bbpress' ) );
	}

	// What is the user doing here?
	$can_edit   = $topic_exists && current_user_can( 'edit_topic', $topic_id );
	$can_manage = false;
	if ( $can_edit ) {
		$can_manage = ( 'bbp_toggle_topic_trash' === $action )
			? current_user_can( 'delete_topic', $topic_id )
			: current_user_can( 'moderate', $topic_id );
	}
	$can_toggle = $can_edit && $can_manage;
	if ( $topic_exists && ! $can_toggle ) {
		bbp_add_error( 'bbp_toggle_topic_permission', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
	}

	// Super stickies affect every forum and require global moderation
	$can_stick = true;
	if ( $can_toggle && ( 'bbp_toggle_topic_stick' === $action ) && ! current_user_can( 'moderate' ) ) {
		$is_super_sticky   = bbp_is_topic_super_sticky( $topic_id );
		$make_super_sticky = ! bbp_is_topic_sticky( $topic_id ) && ! empty( $_GET['super'] ) && ( '1' === $_GET['super'] );
		$can_stick         = ! $is_super_sticky && ! $make_super_sticky;
	}
	if ( ! $can_stick ) {
		bbp_add_error( 'bbp_toggle_topic_permission', __( '<strong>Error</strong>: You do not have permission to do that.', 'bbpress' ) );
	}

	if ( bbp_has_errors() || ! $topic_exists || ! $can_toggle || ! $can_stick ) {
		return;
	}

	// Sub-action?
	$sub_action = ! empty( $_GET['sub_action'] )
		? sanitize_key( $_GET['sub_action'] )
		: false;

	// Preliminary array
	$post_data = array( 'ID' => $topic_id );

	// Do the topic toggling
	$retval = bbp_toggle_topic(
		array(
			'id'         => $topic_id,
			'action'     => $action,
			'sub_action' => $sub_action,
			'data'       => $post_data
		)
	);

	// Do additional topic toggle actions
	/**
	 * Fires after a topic moderation action is handled.
	 *
	 * @since 2.0.0 bbPress (r2727)
	 *
	 * @param mixed $retval The moderation result.
	 * @param array $post_data The post data.
	 * @param string $action The action.
	 */
	do_action( 'bbp_toggle_topic_handler', $retval['status'], $post_data, $action );

	// No errors
	if ( ( false !== $retval['status'] ) && ! is_wp_error( $retval['status'] ) ) {
		bbp_redirect( $retval['redirect_to'] );

	// Handle errors
	} else {
		$message = bbp_get_string_arg( $retval, 'message' );
		bbp_add_error( 'bbp_toggle_topic', $message );
	}
}

/**
 * Do the actual topic toggling.
 *
 * This function is used by `bbp_toggle_topic_handler()` to do the actual heavy
 * lifting when it comes to toggling topic. It only really makes sense to call
 * within that context, so if you need to call this function directly, make sure
 * you're also doing what the handler does too.
 *
 * @since 2.6.0  bbPress (r6142)
 * @access private
 *
 * @param array<string, mixed> $args Topic ID, action, and related toggle settings.
 * @return array<string, mixed>
 */
function bbp_toggle_topic( $args = array() ) {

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
	$nonce_suffix = bbp_get_topic_post_type() . '_' . $r['id'];

	// Default return values
	$retval = array(
		'status'      => 0,
		'message'     => '',
		'redirect_to' => bbp_get_topic_permalink( $r['id'], bbp_get_redirect_to() ),
		'view_all'    => false
	);

	// What action are we trying to perform?
	switch ( $r['action'] ) {

		// Toggle approve/unapprove
		case 'bbp_toggle_topic_approve' :
			check_ajax_referer( "approve-{$nonce_suffix}" );

			$is_pending         = bbp_is_topic_pending( $r['id'] );
			$retval['view_all'] = ! $is_pending;

			// Toggle
			$retval['status'] = ( true === $is_pending )
				? bbp_approve_topic( $r['id'] )
				: bbp_unapprove_topic( $r['id'] );

			// Feedback
			$retval['message'] = ( true === $is_pending )
				? __( '<strong>Error</strong>: There was a problem approving the topic.',   'bbpress' )
				: __( '<strong>Error</strong>: There was a problem unapproving the topic.', 'bbpress' );

			break;

		// Toggle open/close
		case 'bbp_toggle_topic_close' :
			check_ajax_referer( "close-{$nonce_suffix}" );

			$is_open = bbp_is_topic_open( $r['id'] );

			// Toggle
			$retval['status'] = ( true === $is_open )
				? bbp_close_topic( $r['id'] )
				: bbp_open_topic( $r['id'] );

			// Feedback
			$retval['message'] = ( true === $is_open )
				? __( '<strong>Error</strong>: There was a problem closing the topic.', 'bbpress' )
				: __( '<strong>Error</strong>: There was a problem opening the topic.', 'bbpress' );

			break;

		// Toggle sticky/super-sticky/unstick
		case 'bbp_toggle_topic_stick' :
			check_ajax_referer( "stick-{$nonce_suffix}" );

			$is_sticky = bbp_is_topic_sticky( $r['id'] );
			$is_super  = false === $is_sticky && ! empty( $_GET['super'] ) && ( '1' === $_GET['super'] ) ? true : false;

			// Toggle
			$retval['status'] = ( true === $is_sticky )
				? bbp_unstick_topic( $r['id'] )
				: bbp_stick_topic( $r['id'], $is_super );

			// Feedback
			$retval['message'] = ( true === $is_sticky )
				? __( '<strong>Error</strong>: There was a problem unsticking the topic.', 'bbpress' )
				: __( '<strong>Error</strong>: There was a problem sticking the topic.',   'bbpress' );

			break;

		// Toggle spam
		case 'bbp_toggle_topic_spam' :
			check_ajax_referer( "spam-{$nonce_suffix}" );

			$is_spam            = bbp_is_topic_spam( $r['id'] );
			$retval['view_all'] = ! $is_spam;

			// Toggle
			$retval['status'] = ( true === $is_spam )
				? bbp_unspam_topic( $r['id'] )
				: bbp_spam_topic( $r['id'] );

			// Feedback
			$retval['message'] = ( true === $is_spam )
				? __( '<strong>Error</strong>: There was a problem unmarking the topic as spam.', 'bbpress' )
				: __( '<strong>Error</strong>: There was a problem marking the topic as spam.',   'bbpress' );

			break;

		// Toggle trash
		case 'bbp_toggle_topic_trash' :

			switch ( $r['sub_action'] ) {
				case 'trash':
					check_ajax_referer( "trash-{$nonce_suffix}" );

					$retval['view_all']    = true;
					$retval['status']      = wp_trash_post( $r['id'] );
					$retval['message']     = __( '<strong>Error</strong>: There was a problem trashing the topic.', 'bbpress' );
					$retval['redirect_to'] = current_user_can( 'view_trash' )
						? bbp_get_topic_permalink( $r['id'] )
						: bbp_get_forum_permalink( bbp_get_topic_forum_id( $r['id'] ) );

					break;

				case 'untrash':
					check_ajax_referer( "untrash-{$nonce_suffix}" );

					$retval['status']      = wp_untrash_post( $r['id'] );
					$retval['message']     = __( '<strong>Error</strong>: There was a problem untrashing the topic.', 'bbpress' );
					$retval['redirect_to'] = bbp_get_topic_permalink( $r['id'] );

					break;

				case 'delete':
					check_ajax_referer( "delete-{$nonce_suffix}" );

					$retval['status']      = wp_delete_post( $r['id'] );
					$retval['message']     = __( '<strong>Error</strong>: There was a problem deleting the topic.', 'bbpress' );
					$forum_id             = ( $retval['status'] instanceof WP_Post )
						? $retval['status']->post_parent
						: bbp_get_topic_forum_id( $r['id'] );
					$retval['redirect_to'] = bbp_get_forum_permalink( $forum_id );

					break;
			}

			break;
	}

	// Add view all if needed
	if ( ! empty( $retval['view_all'] ) ) {
		$retval['redirect_to'] = bbp_add_view_all( $retval['redirect_to'], true );
	}

	/**
	 * Filters the result of a topic moderation action.
	 *
	 * @since 2.0.0 bbPress (r2734)
	 *
	 * @param array<string, mixed> $retval The result of a topic moderation action.
	 * @param array $r Arguments.
	 * @param array<string, mixed> $args Topic ID, action, and related toggle settings.
	 */
	return apply_filters( 'bbp_toggle_topic', $retval, $r, $args );
}

/** Favorites & Subscriptions *************************************************/

/**
 * Remove a deleted topic from all user favorites.
 *
 * @since 2.0.0 bbPress (r2652)
 *
 * @param int $topic_id Get the topic id to remove.
 *
 * @return void
 */
function bbp_remove_topic_from_all_favorites( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );

	// Bail if no topic
	if ( empty( $topic_id ) ) {
		return;
	}

	// Get users
	$users = (array) bbp_get_topic_favoriters( $topic_id );

	// Users exist
	if ( ! empty( $users ) ) {

		// Loop through users
		foreach ( $users as $user ) {

			// Remove each user
			bbp_remove_user_favorite( $user, $topic_id );
		}
	}
}

/**
 * Remove a deleted topic from all user subscriptions.
 *
 * @since 2.0.0 bbPress (r2668)
 *
 * @param int $topic_id Get the topic id to remove.
 * @return bool|null Whether subscriptions were removed, or null when skipped.
 */
function bbp_remove_topic_from_all_subscriptions( $topic_id = 0 ) {

	// Subscriptions are not active
	if ( ! bbp_is_subscriptions_active() ) {
		return null;
	}

	// Bail if no topic
	$topic_id = bbp_get_topic_id( $topic_id );
	if ( empty( $topic_id ) ) {
		return null;
	}

	// Remove all users
	return bbp_remove_object_from_all_users( $topic_id, '_bbp_subscription', 'post' );
}

/** Count Bumpers *************************************************************/

/**
 * Bump the total reply count of a topic.
 *
 * @since 2.1.0 bbPress (r3826)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int $topic_id   Optional. Topic id.
 * @param int $difference Optional. Default 1.
 *
 * @return int|false Topic reply count, or false when no count change is requested.
 */
function bbp_bump_topic_reply_count( $topic_id = 0, $difference = 1 ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get counts
	$topic_id    = bbp_get_topic_id( $topic_id );
	$reply_count = bbp_get_topic_reply_count( $topic_id, true );
	$difference  = (int) $difference;
	$new_count   = bbp_number_not_negative( $reply_count + $difference );

	// Update this topic id's reply count
	bbp_bump_count_meta( 'post', $topic_id, '_bbp_reply_count', $difference, $reply_count );

	/**
	 * Filters the topic reply count.
	 *
	 * @since 2.1.0 bbPress (r3826)
	 *
	 * @param int|false $new_count Topic reply count, or false when no count change is requested.
	 * @param int $topic_id Topic id.
	 * @param int $difference Default 1.
	 */
	return (int) apply_filters( 'bbp_bump_topic_reply_count', $new_count, $topic_id, $difference );
}

/**
 * Increase the total reply count of a topic by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $topic_id The topic id.
 *
 * @return void
 */
function bbp_increase_topic_reply_count( $topic_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $topic_id ) ) {
		return;
	}

	// If it's a reply, get the topic id.
	if ( bbp_is_reply( $topic_id ) ) {
		$reply_id = $topic_id;
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Update inverse based on item status
		if ( ! bbp_is_reply_public( $reply_id ) ) {
			bbp_increase_topic_reply_count_hidden( $topic_id );
			return;
		}
	}

	// Bump up
	bbp_bump_topic_reply_count( $topic_id );
}

/**
 * Decrease the total reply count of a topic by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $topic_id The topic id.
 *
 * @return void
 */
function bbp_decrease_topic_reply_count( $topic_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $topic_id ) ) {
		return;
	}

	// If it's a reply, get the topic id.
	if ( bbp_is_reply( $topic_id ) ) {
		$reply_id = $topic_id;
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Update inverse based on item status
		if ( ! bbp_is_reply_public( $reply_id ) ) {
			bbp_decrease_topic_reply_count_hidden( $topic_id );
			return;
		}
	}

	// Bump down
	bbp_bump_topic_reply_count( $topic_id, -1 );
}

/**
 * Bump the total hidden reply count of a topic.
 *
 * @since 2.1.0 bbPress (r3826)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int $topic_id   Optional. Topic id.
 * @param int $difference Optional. Default 1.
 *
 * @return int|false Hidden topic reply count, or false when no count change is requested.
 */
function bbp_bump_topic_reply_count_hidden( $topic_id = 0, $difference = 1 ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get counts
	$topic_id    = bbp_get_topic_id( $topic_id );
	$reply_count = bbp_get_topic_reply_count_hidden( $topic_id, true );
	$difference  = (int) $difference;
	$new_count   = bbp_number_not_negative( $reply_count + $difference );

	// Update this topic id's hidden reply count
	bbp_bump_count_meta( 'post', $topic_id, '_bbp_reply_count_hidden', $difference, $reply_count );

	/**
	 * Filters the hidden topic reply count.
	 *
	 * @since 2.1.0 bbPress (r3826)
	 *
	 * @param int|false $new_count Hidden topic reply count, or false when no count change is requested.
	 * @param int $topic_id Topic id.
	 * @param int $difference Default 1.
	 */
	return (int) apply_filters( 'bbp_bump_topic_reply_count_hidden', $new_count, $topic_id, $difference );
}

/**
 * Increase the total hidden reply count of a topic by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $topic_id The topic id.
 *
 * @return void
 */
function bbp_increase_topic_reply_count_hidden( $topic_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $topic_id ) ) {
		return;
	}

	// If it's a reply, get the topic id.
	if ( bbp_is_reply( $topic_id ) ) {
		$reply_id = $topic_id;
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Update inverse based on item status
		if ( bbp_is_reply_public( $reply_id ) ) {
			bbp_increase_topic_reply_count( $topic_id );
			return;
		}
	}

	// Bump up
	bbp_bump_topic_reply_count_hidden( $topic_id );
}

/**
 * Decrease the total hidden reply count of a topic by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $topic_id The topic id.
 *
 * @return void
 */
function bbp_decrease_topic_reply_count_hidden( $topic_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $topic_id ) ) {
		return;
	}

	// If it's a reply, get the topic id.
	if ( bbp_is_reply( $topic_id ) ) {
		$reply_id = $topic_id;
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Update inverse based on item status
		if ( bbp_is_reply_public( $reply_id ) ) {
			bbp_decrease_topic_reply_count( $topic_id );
			return;
		}
	}

	// Bump down
	bbp_bump_topic_reply_count_hidden( $topic_id, -1 );
}

/**
 * Update counts after a topic is inserted via `bbp_insert_topic`.
 *
 * @since 2.6.0 bbPress (r6036)
 * @deprecated 2.6.20 bbPress. Counts are updated on post-status transitions.
 *                    Retained for compatibility; unused internally since 2.6.16.
 *
 * @param int $topic_id The topic id.
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_insert_topic_update_counts( $topic_id = 0, $forum_id = 0 ) {

	// If the topic is public, update the forum topic counts.
	if ( bbp_is_topic_public( $topic_id ) ) {
		bbp_increase_forum_topic_count( $forum_id );

	// If the topic isn't public only update the forum topic hidden count.
	} else {
		bbp_increase_forum_topic_count_hidden( $forum_id );
	}
}

/** Topic Updaters ************************************************************/

/**
 * Update the topic's forum id
 *
 * @since 2.0.0 bbPress (r2858)
 *
 * @param int $topic_id Optional. Topic id to update.
 * @param int $forum_id Optional forum ID.
 *
 * @return int Forum id.
 */
function bbp_update_topic_forum_id( $topic_id = 0, $forum_id = 0 ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Forum ID fallback
	if ( empty( $forum_id ) ) {
		$forum_id = get_post_field( 'post_parent', $topic_id );
	}

	// Update the forum ID
	$forum_id = bbp_update_forum_id( $topic_id, $forum_id );

	/**
	 * Filters the forum id.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $forum_id Forum id.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_forum_id', $forum_id, $topic_id );
}

/**
 * Update the topic's topic id.
 *
 * @since 2.0.0 bbPress (r2955)
 *
 * @param int $topic_id Optional. Topic id to update.
 *
 * @return int Topic id.
 */
function bbp_update_topic_topic_id( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );
	$topic_id = bbp_update_topic_id( $topic_id, $topic_id );

	/**
	 * Filters the topic id.
	 *
	 * @since 2.0.0 bbPress (r2955)
	 *
	 * @param int $topic_id Topic id.
	 */
	return (int) apply_filters( 'bbp_update_topic_topic_id', $topic_id );
}

/**
 * Adjust the total reply count of a topic.
 *
 * @since 2.0.0 bbPress (r2485)
 *
 * @param int       $topic_id Optional. Topic id to update.
 * @param int|false $reply_count Optional. Set the reply count manually.
 *
 * @return int Topic reply count.
 */
function bbp_update_topic_reply_count( $topic_id = 0, $reply_count = false ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Get replies of topic if not passed
	$reply_count = ! is_int( $reply_count )
		? bbp_get_public_child_count( $topic_id, bbp_get_reply_post_type() )
		: (int) $reply_count;

	update_post_meta( $topic_id, '_bbp_reply_count', $reply_count );

	/**
	 * Filters the topic reply count.
	 *
	 * @since 2.0.0 bbPress (r2485)
	 *
	 * @param int|false $reply_count Topic reply count.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_reply_count', $reply_count, $topic_id );
}

/**
 * Adjust the total hidden reply count of a topic (hidden includes trashed,
 * spammed and pending replies).
 *
 * @since 2.0.0 bbPress (r3349)
 *
 * @param int       $topic_id Optional. Topic id to update.
 * @param int|false $reply_count Optional. Set the reply count manually.
 *
 * @return int Topic hidden reply count.
 */
function bbp_update_topic_reply_count_hidden( $topic_id = 0, $reply_count = false ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Get replies of topic
	$reply_count = ! is_int( $reply_count )
		? bbp_get_non_public_child_count( $topic_id, bbp_get_reply_post_type() )
		: (int) $reply_count;

	update_post_meta( $topic_id, '_bbp_reply_count_hidden', $reply_count );

	/**
	 * Filters the topic hidden reply count.
	 *
	 * @since 2.0.0 bbPress (r3349)
	 *
	 * @param int|false $reply_count Topic hidden reply count.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_reply_count_hidden', $reply_count, $topic_id );
}

/**
 * Update the topic with the last active post ID.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Optional. Topic id to update.
 * @param int $active_id Optional. Active id.
 *
 * @return int Active id.
 */
function bbp_update_topic_last_active_id( $topic_id = 0, $active_id = 0 ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Get last public active id if not passed
	if ( empty( $active_id ) ) {
		$active_id = bbp_get_public_child_last_id( $topic_id, bbp_get_reply_post_type() );
	}

	// Adjust last_id's based on last_reply post_type
	if ( empty( $active_id ) || ! bbp_is_reply( $active_id ) ) {
		$active_id = $topic_id;
	}

	$active_id = (int) $active_id;

	// Update only if published
	update_post_meta( $topic_id, '_bbp_last_active_id', $active_id );

	/**
	 * Filters the active id.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $active_id Active id.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_last_active_id', $active_id, $topic_id );
}

/**
 * Update the topics last active date/time (aka freshness).
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int    $topic_id Optional. Topic id.
 * @param string $new_time Optional. New time in mysql format.
 *
 * @return string MySQL timestamp of last active reply.
 */
function bbp_update_topic_last_active_time( $topic_id = 0, $new_time = '' ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Use the last reply's date, or the topic's own date
	if ( empty( $new_time ) ) {
		$active_id = bbp_get_public_child_last_id( $topic_id, bbp_get_reply_post_type() );
		$active_id = ! empty( $active_id ) ? $active_id : $topic_id;
		$new_time  = ! empty( $active_id ) ? get_post_field( 'post_date', $active_id ) : '';
	}

	// Update only if published
	if ( ! empty( $new_time ) ) {
		update_post_meta( $topic_id, '_bbp_last_active_time', $new_time );
	}

	/**
	 * Filters a topic's last active timestamp.
	 *
	 * @since 2.0.0 bbPress (r2905)
	 *
	 * @param string $new_time MySQL timestamp of last active reply.
	 * @param int $topic_id Topic id.
	 */
	return apply_filters( 'bbp_update_topic_last_active_time', $new_time, $topic_id );
}

/**
 * Update the topic with the most recent reply ID.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $topic_id Optional. Topic id to update.
 * @param int $reply_id Optional. Reply id.
 *
 * @return int Reply id.
 */
function bbp_update_topic_last_reply_id( $topic_id = 0, $reply_id = 0 ) {

	// If it's a reply, then get the parent (topic id)
	if ( empty( $reply_id ) && bbp_is_reply( $topic_id ) ) {
		$reply_id = bbp_get_reply_id( $topic_id );
		$topic_id = bbp_get_reply_topic_id( $reply_id );
	} else {
		$reply_id = bbp_get_reply_id( $reply_id );
		$topic_id = bbp_get_topic_id( $topic_id );
	}

	if ( empty( $reply_id ) ) {
		$reply_id = bbp_get_public_child_last_id( $topic_id, bbp_get_reply_post_type() );
	}

	// Adjust last_id's based on last_reply post_type
	if ( empty( $reply_id ) || ! bbp_is_reply( $reply_id ) ) {
		$reply_id = 0;
	}

	$reply_id = (int) $reply_id;

	// Update if reply is published
	update_post_meta( $topic_id, '_bbp_last_reply_id', $reply_id );

	/**
	 * Filters the reply id.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id Reply id.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_last_reply_id', $reply_id, $topic_id );
}

/**
 * Adjust the total voice count of a topic.
 *
 * @since 2.0.0 bbPress (r2567)
 * @since 2.6.0 bbPress (r6516) This must be called after any engagement changes.
 *
 * @param int $topic_id Optional. Topic id to update.
 *
 * @return int|null Voice count, or null without a topic ID.
 */
function bbp_update_topic_voice_count( $topic_id = 0 ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Bail if no topic ID
	if ( empty( $topic_id ) ) {
		return null;
	}

	// Count the engagements
	$count = count( bbp_get_topic_engagements( $topic_id ) );

	// Update the voice count for this topic id
	update_post_meta( $topic_id, '_bbp_voice_count', $count );

	/**
	 * Filters the voice count.
	 *
	 * @since 2.0.0 bbPress (r2567)
	 *
	 * @param int|null $count Voice count, or null without a topic ID.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_voice_count', $count, $topic_id );
}

/**
 * Adjust the total anonymous reply count of a topic.
 *
 * @since 2.0.0 bbPress (r2918)
 *
 * @param int $topic_id Optional. Topic id to update.
 *
 * @return int Anonymous reply count.
 */
function bbp_update_topic_anonymous_reply_count( $topic_id = 0 ) {

	// If it's a reply, then get the parent (topic id)
	$topic_id = bbp_is_reply( $topic_id )
		? bbp_get_reply_topic_id( $topic_id )
		: bbp_get_topic_id( $topic_id );

	// Query the DB to get anonymous replies in this topic
	$bbp_db  = bbp_db();
	$query   = $bbp_db->prepare( "SELECT COUNT( ID ) FROM {$bbp_db->posts} WHERE ( post_parent = %d AND post_status = %s AND post_type = %s AND post_author = 0 ) OR ( ID = %d AND post_type = %s AND post_author = 0 )", $topic_id, bbp_get_public_status_id(), bbp_get_reply_post_type(), $topic_id, bbp_get_topic_post_type() );
	$queried = is_string( $query ) && '' !== $query
		? $bbp_db->query( $query )
		: false;
	$replies = false === $queried ? null : $bbp_db->get_var();
	if ( null === $replies || ! empty( $bbp_db->last_error ) ) {
		$replies = bbp_parse_int( get_post_meta( $topic_id, '_bbp_anonymous_reply_count', true ) );
	} else {
		$replies = (int) $replies;
		update_post_meta( $topic_id, '_bbp_anonymous_reply_count', $replies );
	}

	/**
	 * Filters the anonymous reply count.
	 *
	 * @since 2.0.0 bbPress (r2918)
	 *
	 * @param int $replies Anonymous reply count.
	 * @param int $topic_id Topic id to update.
	 */
	return (int) apply_filters( 'bbp_update_topic_anonymous_reply_count', $replies, $topic_id );
}

/**
 * Update the revision log of the topic.
 *
 * @since 2.0.0 bbPress (r2782)
 *
 * @param array<string, mixed> $args Topic ID, author ID, edit reason, and revision ID.
 *
 * @return int|bool Meta ID when added, true when updated, false on failure or unchanged.
 */
function bbp_update_topic_revision_log( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'reason'      => '',
			'topic_id'    => 0,
			'author_id'   => 0,
			'revision_id' => 0
		),
		'update_topic_revision_log'
	);

	// Populate the variables
	$topic_id         = is_numeric( $r['topic_id'] ) ? $r['topic_id'] : 0;
	$author_id        = is_numeric( $r['author_id'] ) ? $r['author_id'] : 0;
	$reason           = bbp_get_string_arg( $r, 'reason' );
	$r['reason']      = bbp_format_revision_reason( $reason );
	$r['topic_id']    = bbp_get_topic_id( $topic_id );
	$r['author_id']   = bbp_get_user_id ( $author_id, false, true, false );
	$r['revision_id'] = bbp_parse_int( $r['revision_id'] );

	// Get the logs and append the new one to those
	$revision_log                      = bbp_get_topic_raw_revision_log( $r['topic_id'] );
	$revision_log[ $r['revision_id'] ] = array(
		'author' => $r['author_id'],
		'reason' => $r['reason']
	);

	// Return
	return update_post_meta( $r['topic_id'], '_bbp_revision_log', $revision_log );
}

/** Topic Actions *************************************************************/

/**
 * Closes a topic.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $topic_id Topic id.
 *
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_close_topic( $topic_id = 0 ) {
	$revisions_removed = false;

	// Get topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Get previous topic status meta
	$status       = bbp_get_closed_status_id();
	$topic_status = get_post_meta( $topic_id, '_bbp_status', true );

	// Bail if already closed and topic status meta exists
	if ( $status === $topic->post_status && ! empty( $topic_status ) ) {
		return false;
	}

	// Set status meta public
	$topic_status = $topic->post_status;

	// Execute pre close code
	/**
	 * Fires before a topic is closed.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_close_topic', $topic_id );

	// Add pre close status
	add_post_meta( $topic_id, '_bbp_status', $topic_status );

	// Set closed status
	$topic->post_status = $status;

	// Toggle revisions off as we are not altering content
	if ( post_type_supports( bbp_get_topic_post_type(), 'revisions' ) ) {
		$revisions_removed = true;
		remove_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	// Update topic
	$topic_id = wp_update_post( $topic );

	// Toggle revisions back on
	if ( true === $revisions_removed ) {
		$revisions_removed = false;
		add_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	// Execute post close code
	/**
	 * Fires after a topic is closed.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_closed_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Opens a topic.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $topic_id Topic id.
 *
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_open_topic( $topic_id = 0 ) {
	$revisions_removed = false;

	// Get topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Bail if not closed
	if ( bbp_get_closed_status_id() !== $topic->post_status ) {
		return false;
	}

	// Execute pre open code
	/**
	 * Fires before a topic is opened.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_open_topic', $topic_id );

	// Get previous status
	$previous_status = get_post_meta( $topic_id, '_bbp_status', true );
	$topic_status    = bbp_parse_string( $previous_status );

	// If no previous status, default to publish
	if ( empty( $topic_status ) ) {
		$topic_status = bbp_get_public_status_id();
	}

	// Set previous status
	$topic->post_status = $topic_status;

	// Remove old status meta
	delete_post_meta( $topic_id, '_bbp_status' );

	// Toggle revisions off as we are not altering content
	if ( post_type_supports( bbp_get_topic_post_type(), 'revisions' ) ) {
		$revisions_removed = true;
		remove_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	// Update topic
	$topic_id = wp_update_post( $topic );

	// Toggle revisions back on
	if ( true === $revisions_removed ) {
		$revisions_removed = false;
		add_post_type_support( bbp_get_topic_post_type(), 'revisions' );
	}

	// Execute post open code
	/**
	 * Fires after a topic is opened.
	 *
	 * @since 2.0.0 bbPress (r2753)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_opened_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Marks a topic as spam.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $topic_id Topic id.
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_spam_topic( $topic_id = 0 ) {

	// Get the topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Get new status
	$status = bbp_get_spam_status_id();

	// Bail if topic is spam
	if ( $status === $topic->post_status ) {
		return false;
	}

	// Add the original post status as post meta for future restoration
	bbp_save_pre_spam_status( $topic_id, $topic->post_status );

	// Execute pre spam code
	/**
	 * Fires before a topic is marked as spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_spam_topic', $topic_id );

	// Set post status to spam
	$topic->post_status = $status;

	// Empty the topic of its tags
	$topic_data              = get_object_vars( $topic );
	$topic_data['tax_input'] = bbp_spam_topic_tags( $topic_id );

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update the topic as an object to preserve WordPress slashing
	$topic_id = wp_update_post( (object) $topic_data );

	// Execute post spam code
	/**
	 * Fires after a topic is marked as spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_spammed_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Trash replies to a topic when it's marked as spam.
 *
 * Usually you'll want to do this before the topic itself is marked as spam.
 *
 * @since 2.6.0 bbPress (r5406)
 * @since 2.6.20 bbPress (r8016) Use an unfiltered structural reply lookup.
 *
 * @param int $topic_id Topic id.
 *
 * @return void
 */
function bbp_spam_topic_replies( $topic_id = 0 ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Topic is being spammed, so its public replies are trashed
	$reply_ids = bbp_get_child_ids_by_status(
		$topic_id,
		bbp_get_reply_post_type(),
		bbp_get_public_status_id()
	);

	if ( ! empty( $reply_ids ) ) {
		// Save the restore list before trashing so an interrupted run can retry.
		$pre_spammed_replies = bbp_parse_id_list( get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true ) );
		$pre_spammed_replies = bbp_parse_id_list( array_merge( $pre_spammed_replies, $reply_ids ) );
		update_post_meta( $topic_id, '_bbp_pre_spammed_replies', $pre_spammed_replies );

		$defer    = doing_action( 'bbp_spam_topic' )
			&& ( false !== has_action( 'bbp_spammed_topic', 'bbp_update_topic_walker' ) )
			&& ( false !== has_action( 'bbp_trashed_reply', 'bbp_update_reply_walker' ) );
		$previous = bbp_suspend_reply_walker( $topic_id );
		if ( $defer ) {
			bbp_suspend_reply_walker( $topic_id, true );
		}

		try {
			foreach ( $reply_ids as $reply_id ) {
				wp_trash_post( $reply_id );
			}
		} finally {
			if ( $defer ) {
				bbp_suspend_reply_walker( $topic_id, $previous );
				if ( ! $previous ) {
					bbp_update_reply_walker( 0, '', bbp_get_topic_forum_id( $topic_id ), $topic_id );
					bbp_update_topic_reply_positions( $topic_id );
				}
			}
		}
	}
}

/**
 * Store the tags to a topic in post meta before it's marked as spam so they
 * can be retrieved and unspammed later.
 *
 * Usually you'll want to do this before the topic itself is marked as spam.
 *
 * @since 2.6.0 bbPress (r5406)
 *
 * @param int $topic_id Topic id.
 *
 * @return array<string, string>
 */
function bbp_spam_topic_tags( $topic_id = 0 ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Get topic tags
	$terms = get_the_terms( $topic_id, bbp_get_topic_tag_tax_id() );

	// Define local variable(s)
	$term_names = array();

	// Topic has tags
	if ( is_array( $terms ) && ! empty( $terms ) ) {

		// Loop through and collect term names
		foreach ( $terms as $term ) {
			$term_names[] = $term->name;
		}

		// Add the original post status as post meta for future restoration
		add_post_meta( $topic_id, '_bbp_spam_topic_tags', $term_names );
	}

	return array( bbp_get_topic_tag_tax_id() => '' );
}

/**
 * Unspams a topic.
 *
 * @since 2.0.0 bbPress (r2740)
 *
 * @param int $topic_id Topic id.
 *
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_unspam_topic( $topic_id = 0 ) {

	// Get the topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Bail if already not spam
	if ( bbp_get_spam_status_id() !== $topic->post_status ) {
		return false;
	}

	// Execute pre unspam code
	/**
	 * Fires before a topic is removed from spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_unspam_topic', $topic_id );

	// Restore the status before the most recent Spam action.
	$topic->post_status = bbp_get_pre_spam_status( $topic_id );
	$trash              = (array) bbp_get_last_post_meta( $topic_id, '_bbp_spam_meta_trash' );
	$topic_data         = get_object_vars( $topic );

	// Restore tags only when undoing the original Spam action.
	if ( bbp_get_spam_status_id() !== ( $trash['status'] ?? '' ) ) {
		$topic_data['tax_input'] = bbp_unspam_topic_tags( $topic_id );
	}

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update the topic as an object to preserve WordPress slashing
	$topic_id = wp_update_post( (object) $topic_data );

	bbp_delete_last_spam_meta( $topic_id, 'status' );

	// Execute post unspam code
	/**
	 * Fires after a topic is removed from spam.
	 *
	 * @since 2.0.0 bbPress (r2740)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_unspammed_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Untrash replies to a topic previously marked as spam.
 *
 * Usually you'll want to do this after the topic is unspammed.
 *
 * @since 2.6.0 bbPress (r5406)
 *
 * @param int $topic_id Topic id.
 *
 * @return void
 */
function bbp_unspam_topic_replies( $topic_id = 0 ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Keep replies in the trash until the original Spam action is undone.
	$trash = (array) bbp_get_last_post_meta( $topic_id, '_bbp_spam_meta_trash' );
	if ( bbp_get_spam_status_id() === ( $trash['status'] ?? '' ) ) {
		return;
	}

	// Get the replies that were not previously trashed
	$pre_spammed_replies = get_post_meta( $topic_id, '_bbp_pre_spammed_replies', true );

	$failed = false;

	// There are replies to untrash
	if ( ! empty( $pre_spammed_replies ) ) {
		$defer    = doing_action( 'bbp_unspam_topic' )
			&& ( false !== has_action( 'bbp_unspammed_topic', 'bbp_update_topic_walker' ) )
			&& ( false !== has_action( 'bbp_untrashed_reply', 'bbp_update_reply_walker' ) );
		$previous = bbp_suspend_reply_walker( $topic_id );
		if ( $defer ) {
			bbp_suspend_reply_walker( $topic_id, true );
		}

		try {
			// Maybe reverse the trashed replies array
			if ( is_array( $pre_spammed_replies ) ) {
				$pre_spammed_replies = array_reverse( $pre_spammed_replies );
			}

			foreach ( (array) $pre_spammed_replies as $reply ) {
				$reply_id = bbp_parse_int( $reply );
				if ( ( $reply_id > 0 ) && ( bbp_get_trash_status_id() === get_post_status( $reply_id ) ) ) {
					wp_untrash_post( $reply_id );
					if ( bbp_get_trash_status_id() === get_post_status( $reply_id ) ) {
						$failed = true;
					}
				}
			}
		} finally {
			if ( $defer ) {
				bbp_suspend_reply_walker( $topic_id, $previous );
				if ( ! $previous ) {
					bbp_update_reply_walker( 0, '', bbp_get_topic_forum_id( $topic_id ), $topic_id );
					bbp_update_topic_reply_positions( $topic_id );
				}
			}
		}
	}

	// Keep the restore list when a reply remains trashed.
	if ( ! $failed ) {
		delete_post_meta( $topic_id, '_bbp_pre_spammed_replies' );
	}
}

/**
 * Retrieve tags to a topic from post meta before it's unmarked as spam so they.
 *
 * Usually you'll want to do this before the topic itself is unmarked as spam.
 *
 * @since 2.6.0 bbPress (r5406)
 *
 * @param int $topic_id Topic id.
 *
 * @return array<string, mixed>
 */
function bbp_unspam_topic_tags( $topic_id = 0 ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Get pre-spam topic tags
	$terms = get_post_meta( $topic_id, '_bbp_spam_topic_tags', true );

	// Delete pre-spam topic tag meta
	if ( ! empty( $terms ) ) {
		delete_post_meta( $topic_id, '_bbp_spam_topic_tags' );
	}

	return array( bbp_get_topic_tag_tax_id() => $terms );
}

/**
 * Sticks a topic to a forum or front.
 *
 * @since 2.0.0 bbPress (r2754)
 *
 * @param int  $topic_id Optional topic ID.
 * @param bool $super Whether to make the topic super sticky.
 *
 * @return bool True on success, false on failure
 */
function bbp_stick_topic( $topic_id = 0, $super = false ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Bail if a topic is not a topic (prevents revisions as stickies)
	if ( ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires before a topic is made sticky.
	 *
	 * @since 2.0.0 bbPress (r2754)
	 *
	 * @param int $topic_id The topic ID.
	 * @param bool $super Whether super.
	 */
	do_action( 'bbp_stick_topic', $topic_id, $super );

	// Maybe get the forum ID if not getting supers
	$forum_id = empty( $super )
		? bbp_get_topic_forum_id( $topic_id )
		: 0;

	// Get the stickies, maybe from the forum ID
	$stickies = bbp_get_stickies( $forum_id );

	// Add the topic to the stickies
	$stickies[] = $topic_id;

	// Pull out duplicates and empties
	$stickies = array_unique( array_filter( $stickies ) );

	// Unset incorrectly stuck revisions
	foreach ( (array) $stickies as $key => $id ) {
		if ( ! bbp_is_topic( $id ) ) {
			unset( $stickies[ $key ] );
		}
	}

	// Reset keys
	$stickies = array_values( $stickies );

	// Update
	$success  = ! empty( $super )
		? update_option( '_bbp_super_sticky_topics', $stickies )
		: update_post_meta( $forum_id, '_bbp_sticky_topics', $stickies );

	/**
	 * Fires after a topic is made sticky.
	 *
	 * @since 2.6.0 bbPress (r5408)
	 *
	 * @param int $topic_id The topic ID.
	 * @param bool $super Whether super.
	 * @param bool|int $success Whether the topic was made sticky, or the updated topic ID.
	 */
	do_action( 'bbp_stuck_topic', $topic_id, $super, $success );

	return (bool) $success;
}

/**
 * Approves a pending topic.
 *
 * @since 2.6.0 bbPress (r5503)
 *
 * @param int $topic_id Topic id.
 *
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_approve_topic( $topic_id = 0 ) {

	// Get topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Get new status
	$status = bbp_get_public_status_id();

	// Bail if already approved
	if ( $status === $topic->post_status ) {
		return false;
	}

	// Execute pre pending code
	/**
	 * Fires before a topic is approved.
	 *
	 * @since 2.6.0 bbPress (r5503)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_approve_topic', $topic_id );

	// Set publish status
	$topic->post_status = $status;

	// Set a missing post date GMT - prevents post_date override in wp_update_post()
	if ( '0000-00-00 00:00:00' === $topic->post_date_gmt ) {
		$topic->post_date_gmt = get_gmt_from_date( $topic->post_date );
	}

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update topic
	$topic_id = wp_update_post( $topic );

	// Execute post pending code
	/**
	 * Fires after a topic is approved.
	 *
	 * @since 2.6.0 bbPress (r5503)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_approved_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Unapproves a topic.
 *
 * @since 2.6.0 bbPress (r5503)
 *
 * @param int $topic_id Topic id.
 *
 * @return int|false|null Topic ID on success, 0 on update failure, false if unchanged, or null if unavailable.
 */
function bbp_unapprove_topic( $topic_id = 0 ) {

	// Get topic
	$topic = bbp_get_topic( $topic_id );
	if ( ! ( $topic instanceof WP_Post ) ) {
		return $topic;
	}

	// Get new status
	$status = bbp_get_pending_status_id();

	// Bail if already unapproved
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	// Execute pre open code
	/**
	 * Fires before a topic is unapproved.
	 *
	 * @since 2.6.0 bbPress (r5503)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_unapprove_topic', $topic_id );

	// Set pending status
	$topic->post_status = $status;

	// No revisions
	remove_action( 'pre_post_update', 'wp_save_post_revision' );

	// Update topic
	$topic_id = wp_update_post( $topic );

	// Execute post open code
	/**
	 * Fires after a topic is unapproved.
	 *
	 * @since 2.6.0 bbPress (r5503)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_unapproved_topic', $topic_id );

	// Return topic_id
	return $topic_id;
}

/**
 * Unsticks a topic both from front and it's forum.
 *
 * @since 2.0.0 bbPress (r2754)
 *
 * @param int $topic_id Optional. Topic id.
 *
 * @return bool Always true.
 */
function bbp_unstick_topic( $topic_id = 0 ) {

	// Get topic sticky status
	$topic_id = bbp_get_topic_id( $topic_id );
	$super    = bbp_is_topic_super_sticky( $topic_id );
	$forum_id = empty( $super ) ? bbp_get_topic_forum_id( $topic_id ) : 0;
	$stickies = bbp_get_stickies( $forum_id );
	$offset   = array_search( $topic_id, $stickies, true );

	/**
	 * Fires before a topic is unstuck.
	 *
	 * @since 2.0.0 bbPress (r2754)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_unstick_topic', $topic_id );

	// Nothing to unstick
	if ( empty( $stickies ) ) {
		$success = true;

	// Topic not in stickies
	} elseif ( ! in_array( $topic_id, $stickies, true ) ) {
		$success = true;

	// Topic not in stickies
	} elseif ( false === $offset ) {
		$success = true;

	// Remove the topic, including when a filter supplies a named key.
	} else {
		if ( is_int( $offset ) ) {
			array_splice( $stickies, $offset, 1 );
		} else {
			unset( $stickies[ $offset ] );
		}

		if ( empty( $stickies ) ) {
			$success = ! empty( $super )
				? delete_option( '_bbp_super_sticky_topics' )
				: delete_post_meta( $forum_id, '_bbp_sticky_topics' );
		} else {
			$success = ! empty( $super )
				? update_option( '_bbp_super_sticky_topics', $stickies )
				: update_post_meta( $forum_id, '_bbp_sticky_topics', $stickies );
		}
	}

	/**
	 * Fires after a topic is unstuck.
	 *
	 * @since 2.6.0 bbPress (r5408)
	 *
	 * @param int $topic_id The topic ID.
	 * @param bool|int $success Whether the topic was unstuck, or the updated topic ID.
	 */
	do_action( 'bbp_unstuck_topic', $topic_id, $success );

	return (bool) $success;
}

/** Before Delete/Trash/Untrash ***********************************************/

/**
 * Called before deleting a topic.
 *
 * This function is supplemental to the actual topic deletion which is
 * handled by WordPress core API functions. It is used to clean up after
 * a topic that is being deleted.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_delete_topic( $topic_id = 0 ) {

	// Validate topic ID
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires before a topic is deleted.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_delete_topic', $topic_id );

	return null;
}

/**
 * Delete replies to a topic when it's deleted.
 *
 * Usually you'll want to do this before the topic itself is deleted.
 *
 * @since 2.6.0 bbPress (r5406)
 * @since 2.6.22 bbPress (r8369) Defer redundant reply refreshes during deletion.
 *
 * @param int $topic_id Topic id.
 *
 * @return void
 */
function bbp_delete_topic_replies( $topic_id = 0 ) {

	// Validate topic ID
	$topic_id = bbp_get_topic_id( $topic_id );

	// Topic is being permanently deleted, so its replies gotta go too
	// Note that we get all post statuses here
	$reply_ids = bbp_get_child_ids_by_status(
		$topic_id,
		bbp_get_reply_post_type(),
		array_keys( get_post_stati() )
	);
	if ( empty( $reply_ids ) ) {
		return;
	}

	// Defer reply walks until the final reply or enclosing forum refresh.
	// Direct callers still update the topic and forum after each reply.
	$suspend_walker = doing_action( 'before_delete_post' )
		&& doing_action( 'bbp_delete_topic' )
		&& ( false !== has_action( 'deleted_post', 'bbp_deleted_topic' ) )
		&& ( false !== has_action( 'bbp_deleted_topic', 'bbp_update_topic_walker' ) )
		&& ( false !== has_action( 'bbp_deleted_reply', 'bbp_update_reply_walker' ) );
	$previous = bbp_suspend_reply_walker( $topic_id );
	if ( $suspend_walker ) {
		bbp_suspend_reply_walker( $topic_id, true );
	}

	// A standalone topic may survive a failed post delete, so let its last
	// reply refresh topic and forum metadata before the topic itself goes.
	$forum_id     = bbp_get_topic_forum_id( $topic_id );
	$refresh_last = $suspend_walker && ! $previous && ! bbp_suspend_deleted_topic_walker( $forum_id );
	$last_reply   = end( $reply_ids );
	$completed    = false;
	$failed       = false;
	try {
		foreach ( $reply_ids as $reply_id ) {
			if ( $refresh_last && ( $last_reply === $reply_id ) ) {
				bbp_suspend_reply_walker( $topic_id, false );
			}

			if ( ! wp_delete_post( $reply_id, true ) ) {
				$failed = true;
			}
		}
		$completed = ! $failed;
	} finally {
		if ( $suspend_walker ) {
			bbp_suspend_reply_walker( $topic_id, $previous );

			// An interrupted deletion leaves the topic in place with fewer replies.
			if ( ! $previous && ! $completed ) {
				bbp_update_reply_walker( 0, '', $forum_id, $topic_id );
				bbp_update_topic_reply_count( $topic_id );
				bbp_update_topic_reply_count_hidden( $topic_id );
				bbp_update_topic_voice_count( $topic_id );

				$forum = bbp_get_forum( $forum_id );
				if ( ! empty( $forum ) ) {
					bbp_update_forum(
						array(
							'forum_id'    => $forum->ID,
							'post_parent' => $forum->post_parent,
							'recount'     => true
						)
					);
				}
			}
		}
	}
}

/**
 * Called before trashing a topic.
 *
 * This function is supplemental to the actual topic being trashed which is
 * handled by WordPress core API functions. It is used to clean up after
 * a topic that is being trashed.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trash_topic( $topic_id = 0 ) {

	// Validate topic ID
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires before a topic is trashed.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_trash_topic', $topic_id );

	return null;
}

/**
 * Trash replies to a topic when it's trashed.
 *
 * Usually you'll want to do this before the topic itself is marked as spam.
 *
 * @since 2.6.0 bbPress (r5406)
 *
 * @param int $topic_id Topic id.
 *
 * @return void
 */
function bbp_trash_topic_replies( $topic_id = 0 ) {

	// Validate topic ID
	$topic_id = bbp_get_topic_id( $topic_id );

	// Topic is being trashed, so its replies are trashed too
	$reply_ids = bbp_get_child_ids_by_status(
		$topic_id,
		bbp_get_reply_post_type(),
		bbp_get_public_status_id()
	);

	if ( ! empty( $reply_ids ) ) {

		// Save the restore list before trashing, so an interrupted request can retry.
		$pre_trashed_replies = bbp_parse_id_list( get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true ) );
		$pre_trashed_replies = bbp_parse_id_list( array_merge( $pre_trashed_replies, $reply_ids ) );
		update_post_meta( $topic_id, '_bbp_pre_trashed_replies', $pre_trashed_replies );
		$defer               = doing_action( 'wp_trash_post' )
			&& doing_action( 'bbp_trash_topic' )
			&& ( false !== has_action( 'bbp_trashed_reply', 'bbp_update_reply_walker' ) );
		$previous            = bbp_suspend_reply_walker( $topic_id );
		if ( $defer ) {
			bbp_suspend_reply_walker( $topic_id, true );
		}

		try {
			// Loop through replies and trash them.
			foreach ( $reply_ids as $reply_id ) {
				wp_trash_post( $reply_id );
			}
		} finally {
			if ( $defer ) {
				bbp_suspend_reply_walker( $topic_id, $previous );
				if ( ! $previous ) {
					bbp_update_reply_walker( 0, '', bbp_get_topic_forum_id( $topic_id ), $topic_id );
					bbp_update_topic_reply_positions( $topic_id );
				}
			}
		}
	}
}

/**
 * Called before untrashing a topic.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrash_topic( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires before a topic is restored from the trash.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_untrash_topic', $topic_id );

	return null;
}

/**
 * Untrash replies to a topic previously trashed.
 *
 * Usually you'll want to do this after the topic is unspammed.
 *
 * @since 2.6.0 bbPress (r5406)
 *
 * @param int $topic_id Topic id.
 *
 * @return void
 */
function bbp_untrash_topic_replies( $topic_id = 0 ) {

	// Validation
	$topic_id = bbp_get_topic_id( $topic_id );

	// Get the replies that were not previously trashed
	$pre_trashed_replies = get_post_meta( $topic_id, '_bbp_pre_trashed_replies', true );

	$failed = false;

	// There are replies to untrash
	if ( ! empty( $pre_trashed_replies ) ) {
		$defer    = doing_action( 'untrash_post' )
			&& doing_action( 'bbp_untrash_topic' )
			&& ( false !== has_action( 'bbp_untrashed_reply', 'bbp_update_reply_walker' ) );
		$previous = bbp_suspend_reply_walker( $topic_id );
		if ( $defer ) {
			bbp_suspend_reply_walker( $topic_id, true );
		}

		try {
			// Maybe reverse the trashed replies array
			if ( is_array( $pre_trashed_replies ) ) {
				$pre_trashed_replies = array_reverse( $pre_trashed_replies );
			}

			// Loop through replies
			foreach ( (array) $pre_trashed_replies as $reply ) {
				$reply_id = bbp_parse_int( $reply );
				if ( ( $reply_id > 0 ) && ( bbp_get_trash_status_id() === get_post_status( $reply_id ) ) ) {
					wp_untrash_post( $reply_id );
					if ( bbp_get_trash_status_id() === get_post_status( $reply_id ) ) {
						$failed = true;
					}
				}
			}
		} finally {
			if ( $defer ) {
				bbp_suspend_reply_walker( $topic_id, $previous );
				if ( ! $previous ) {
					bbp_update_reply_walker( 0, '', bbp_get_topic_forum_id( $topic_id ), $topic_id );
					bbp_update_topic_reply_positions( $topic_id );
				}
			}
		}
	}

	// Keep the restore list when a reply remains trashed.
	if ( ! $failed ) {
		delete_post_meta( $topic_id, '_bbp_pre_trashed_replies' );
	}
}

/** After Delete/Trash/Untrash ************************************************/

/**
 * Called after deleting a topic.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_deleted_topic( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires after a topic is deleted.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_deleted_topic', $topic_id );

	return null;
}

/**
 * Called after trashing a topic.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trashed_topic( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires after a topic is trashed.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_trashed_topic', $topic_id );

	return null;
}

/**
 * Called after untrashing a topic.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $topic_id Topic id.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrashed_topic( $topic_id = 0 ) {
	$topic_id = bbp_get_topic_id( $topic_id );

	if ( empty( $topic_id ) || ! bbp_is_topic( $topic_id ) ) {
		return false;
	}

	/**
	 * Fires after a topic is restored from the trash.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $topic_id The topic ID.
	 */
	do_action( 'bbp_untrashed_topic', $topic_id );

	return null;
}

/** Settings ******************************************************************/

/**
 * Return the topics per page setting.
 *
 * @since 2.1.0 bbPress (r3572)
 *
 * @param int $default Optional. Number of topics per page if no value exists.
 *
 * @return int Number of topics per page.
 */
function bbp_get_topics_per_page( $default = 15 ) {

	// Get database option and cast as integer
	$retval = get_option( '_bbp_topics_per_page', $default );

	// If return val is empty, set it to default
	if ( empty( $retval ) ) {
		$retval = $default;
	}

	/**
	 * Filters the topics per page setting.
	 *
	 * @since 2.0.1 bbPress (r3540)
	 *
	 * @param mixed $retval The stored topics per page setting.
	 * @param int $default Number of topics per page if no value exists.
	 */
	$retval = apply_filters( 'bbp_get_topics_per_page', $retval, $default );

	return bbp_parse_int( $retval );
}

/**
 * Return the topics per RSS page setting.
 *
 * @since 2.1.0 bbPress (r3572)
 *
 * @param int $default Default replies per page (25).
 *
 * @return int Number of topics per RSS page.
 */
function bbp_get_topics_per_rss_page( $default = 25 ) {

	// Get database option and cast as integer
	$retval = get_option( '_bbp_topics_per_rss_page', $default );

	// If return val is empty, set it to default
	if ( empty( $retval ) ) {
		$retval = $default;
	}

	/**
	 * Filters the topics per RSS page setting.
	 *
	 * @since 2.0.1 bbPress (r3540)
	 *
	 * @param mixed $retval The stored topics per RSS page setting.
	 * @param int $default Default replies per page (25).
	 */
	$retval = apply_filters( 'bbp_get_topics_per_rss_page', $retval, $default );

	return bbp_parse_int( $retval );
}

/** Topic Tags ****************************************************************/

/**
 * Get topic tags for a specific topic ID.
 *
 * @since 2.6.0 bbPress (r5837)
 *
 * @param int $topic_id Topic id.
 *
 * @return array<WP_Term> Topic tag terms.
 */
function bbp_get_topic_tags( $topic_id = 0 ) {
	$topic_id   = bbp_get_topic_id( $topic_id );
	$terms      = get_the_terms( $topic_id, bbp_get_topic_tag_tax_id() );
	$topic_tags = is_array( $terms ) ? array_filter( $terms ) : array();

	/**
	 * Filters the topic tags for a specific topic ID.
	 *
	 * @since 2.2.0 bbPress (r4166)
	 *
	 * @param array<WP_Term> $topic_tags Topic tag terms.
	 * @param int $topic_id Topic id.
	 */
	return apply_filters( 'bbp_get_topic_tags', $topic_tags, $topic_id );
}

/**
 * Get topic tags for a specific topic ID.
 *
 * @since 2.2.0 bbPress (r4166)
 *
 * @param int    $topic_id Topic id.
 * @param string $sep      Separator string.
 *
 * @return string
 */
function bbp_get_topic_tag_names( $topic_id = 0, $sep = ', ' ) {
	$topic_tags = bbp_get_topic_tags( $topic_id );
	$pluck      = wp_list_pluck( $topic_tags, 'name' );
	$pluck      = array_map( 'bbp_parse_string', $pluck );
	$terms      = ! empty( $pluck )
		? implode( $sep, $pluck )
		: '';

	/**
	 * Filters the topic tags for a specific topic ID.
	 *
	 * @since 2.6.0 bbPress (r5837)
	 *
	 * @param string $terms The topic tags for a specific topic id.
	 * @param int $topic_id Topic id.
	 * @param string $sep Separator string.
	 */
	return apply_filters( 'bbp_get_topic_tag_names', $terms, $topic_id, $sep );
}

/**
 * Get the topic-tag names a user is allowed to set on a topic.
 *
 * @since 2.6.17 bbPress (r7509)
 *
 * @param int      $topic_id Topic id.
 * @param mixed    $tag_names Comma-separated topic-tag names, or malformed input to ignore.
 * @param int|bool $user_id User id. Default false for the current user.
 *
 * @return string Comma-separated topic-tag names.
 */
function bbp_get_topic_tag_names_for_update( $topic_id = 0, $tag_names = '', $user_id = false ) {
	$topic_id       = bbp_get_topic_id( $topic_id );
	$user_id        = ( false === $user_id )
		? bbp_get_current_user_id()
		: absint( $user_id );
	$existing_tags  = bbp_get_topic_tags( $topic_id );
	$existing_names = wp_list_pluck( $existing_tags, 'name' );
	$existing_names = array_map( 'bbp_parse_string', $existing_names );

	// Preserve existing tags for malformed input
	if ( ! is_string( $tag_names ) ) {
		$tag_names = implode( ', ', $existing_names );

	// Parse submitted tag names
	} else {
		$tag_names = sanitize_text_field( $tag_names );
		$tag_names = array_filter( array_map( 'trim', explode( ',', $tag_names ) ) );
		$retval    = user_can( $user_id, 'assign_topic_tags', $topic_id, 'topic' )
			? $tag_names
			: array();

		// Preserve existing tags that were retained or cannot be removed
		foreach ( $existing_tags as $existing_tag ) {
			if ( in_array( $existing_tag->name, $tag_names, true ) || ! user_can( $user_id, 'remove_topic_tag', $topic_id, $existing_tag->term_id ) ) {
				$retval[] = $existing_tag->name;
			}
		}

		$tag_names = implode( ', ', array_unique( $retval ) );
	}

	/**
	 * Filters the topic-tag names a user is allowed to set on a topic.
	 *
	 * @since 2.6.16 bbPress (r7509)
	 *
	 * @param string $tag_names Comma-separated topic-tag names.
	 * @param int $topic_id Topic id.
	 * @param int|bool $user_id User id. Default false for the current user.
	 */
	return apply_filters( 'bbp_get_topic_tag_names_for_update', $tag_names, $topic_id, $user_id );
}

/**
 * Will update topic-tag count based on object type.
 *
 * Function for the default callback for topic-tag taxonomies.
 *
 * @see https://bbpress.trac.wordpress.org/ticket/3043
 * @access private
 *
 * @since 2.6.0 bbPress (r6254)
 *
 * @param array<int, int|string> $terms    List of Term taxonomy IDs.
 * @param WP_Taxonomy            $taxonomy Current taxonomy object of terms.
 *
 * @return void
 */
function bbp_update_topic_tag_count( $terms, $taxonomy ) {

	// Bail if no object types are available
	if ( empty( $terms ) || empty( $taxonomy->object_type ) ) {
		return;
	}

	// Get object types
	$object_types = (array) $taxonomy->object_type;

	foreach ( $object_types as &$object_type ) {
		list( $object_type ) = explode( ':', $object_type );
	}

	$object_types = array_unique( $object_types );

	if ( ! empty( $object_types ) ) {
		$object_types = esc_sql( array_filter( $object_types, 'post_type_exists' ) );
	}

	// Statuses to count
	$object_statuses = bbp_get_public_topic_statuses();

	// Get database
	$bbp_db = bbp_db();

	// Loop through terms, maybe update counts
	foreach ( (array) $terms as $term ) {
		$count = 0;

		// Get count, and bump it
		if ( ! empty( $object_types ) ) {
			$query    = "SELECT COUNT(*) FROM {$bbp_db->term_relationships}, {$bbp_db->posts} WHERE {$bbp_db->posts}.ID = {$bbp_db->term_relationships}.object_id AND post_status IN ('" . implode("', '", $object_statuses ) . "') AND post_type IN ('" . implode("', '", $object_types ) . "') AND term_taxonomy_id = %d";
			$prepare  = $bbp_db->prepare( $query, $term );
			$count   += (int) $bbp_db->get_var( $prepare );
		}

		/**
		 * Fires before bbPress updates a topic tag's term taxonomy count.
		 *
		 * bbPress passes the term taxonomy ID and taxonomy name for count updates.
		 *
		 * @param int|string $term          Term taxonomy ID.
		 * @param string     $taxonomy_name Taxonomy name.
		 */
		do_action( 'edit_term_taxonomy', $term, $taxonomy->name );
		$bbp_db->update( $bbp_db->term_taxonomy, compact( 'count' ), array( 'term_taxonomy_id' => $term ) );

		/**
		 * Fires after bbPress updates a topic tag's term taxonomy count.
		 *
		 * bbPress passes the term taxonomy ID and taxonomy name for count updates.
		 *
		 * @param int|string $term          Term taxonomy ID.
		 * @param string     $taxonomy_name Taxonomy name.
		 */
		do_action( 'edited_term_taxonomy', $term, $taxonomy->name );
	}
}

/** Autoembed *****************************************************************/

/**
 * Check if autoembeds are enabled and hook them in if so.
 *
 * @since 2.1.0 bbPress (r3753)
 *
 * @global WP_Embed $wp_embed WordPress Embed object.
 *
 * @return void
 */
function bbp_topic_content_autoembed() {
	global $wp_embed;

	if ( bbp_use_autoembed() && ( $wp_embed instanceof WP_Embed ) ) {
		add_filter( 'bbp_get_topic_content', array( $wp_embed, 'autoembed' ), 2 );
	}
}

/** Feeds *********************************************************************/

/**
 * Output an RSS2 feed of topics, based on the query passed.
 *
 * @since 2.0.0 bbPress (r3171)
 *
 * @param array<array-key, mixed> $topics_query Topics query arguments.
 *
 * @return void
 */
function bbp_display_topics_feed_rss2( $topics_query = array() ) {
	if ( ! array_key_exists( 'no_found_rows', $topics_query ) ) {
		$topics_query['no_found_rows'] = true;
	}

	// User cannot access this forum
	if ( bbp_is_single_forum() && ! bbp_user_can_view_forum( array( 'forum_id' => bbp_get_forum_id() ) ) ) {
		return;
	}

	// Feed title
	$title = get_bloginfo_rss( 'name' ) . ' &#187; ' . esc_html__( 'All Topics', 'bbpress' );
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
		/** This action is documented in src/includes/replies/functions.php. */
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
		/** This action is documented in src/includes/replies/functions.php. */
		do_action( 'bbp_feed_head' ); ?>

		<?php if ( bbp_has_topics( $topics_query ) ) : ?>

			<?php while ( bbp_topics() ) :

				bbp_the_topic();
				$last_active = get_post_meta( bbp_get_topic_id(), '_bbp_last_active_time', true );
				$last_active = bbp_parse_string( $last_active );
				$topic_title = apply_filters( 'the_title_rss', bbp_get_topic_title() );
				$topic_title = bbp_parse_string( $topic_title ); ?>

				<item>
					<guid><?php bbp_topic_permalink(); ?></guid>
					<title><?php echo $topic_title; // Already escaped ?></title>
					<link><?php bbp_topic_permalink(); ?></link>
					<pubDate><?php echo mysql2date( 'D, d M Y H:i:s +0000', $last_active, false ); ?></pubDate>
					<dc:creator><?php the_author(); ?></dc:creator>

					<?php if ( ! bbp_get_password_required_id( bbp_get_topic_id() ) ) : ?>

					<description>
						<![CDATA[
						<p>
							<?php
							printf(
								/* translators: %s: Number of replies to the topic */
								esc_html__( 'Replies: %s', 'bbpress' ),
								bbp_get_topic_reply_count()
							);
							?>
						</p>
						<?php echo bbp_escape_feed_cdata( bbp_get_topic_content() ); ?>
						]]>
					</description>

					<?php rss_enclosure(); ?>

					<?php endif; ?>

					<?php
					/** This action is documented in src/includes/replies/functions.php. */
					do_action( 'bbp_feed_item' ); ?>

				</item>

				<?php endwhile; ?>
			<?php endif; ?>

		<?php
		/** This action is documented in src/includes/replies/functions.php. */
		do_action( 'bbp_feed_footer' ); ?>

	</channel>
	</rss>

<?php
	exit();
}

/** Permissions ***************************************************************/

/**
 * Redirect if unauthorized user is attempting to edit a topic.
 *
 * @since 2.1.0 bbPress (r3607)
 *
 * @return void
 */
function bbp_check_topic_edit() {

	// Bail if not editing a topic
	if ( ! bbp_is_topic_edit() ) {
		return;
	}

	// User cannot edit topic, so redirect back to topic
	if ( ! current_user_can( 'edit_topic', bbp_get_topic_id() ) ) {
		bbp_redirect( bbp_get_topic_permalink() );
	}
}

/**
 * Redirect if unauthorized user is attempting to edit a topic tag.
 *
 * @since 2.1.0 bbPress (r3607)
 *
 * @return void
 */
function bbp_check_topic_tag_edit() {

	// Bail if not editing a topic tag
	if ( ! bbp_is_topic_tag_edit() ) {
		return;
	}

	// Bail if current user cannot edit topic tags
	if ( ! current_user_can( 'edit_topic_tag', bbp_get_topic_tag_id() ) ) {
		bbp_redirect( bbp_get_topic_tag_link() );
	}
}
