<?php

/**
 * bbPress Forum Functions
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Insert ********************************************************************/

/**
 * A wrapper for wp_insert_post() that also includes the necessary meta values
 * for the forum to function properly.
 *
 * @since 2.0.0 bbPress (r3349)
 *
 * @param array<string, mixed> $forum_data Forum post data.
 * @param array<string, mixed> $forum_meta Forum meta data.
 *
 * @return int|false Forum ID on success, false on failure.
 */
function bbp_insert_forum( $forum_data = array(), $forum_meta = array() ) {

	// Forum
	$forum_data = bbp_parse_args(
		$forum_data,
		array(
			'post_parent'    => 0, // forum ID
			'post_status'    => bbp_get_public_status_id(),
			'post_type'      => bbp_get_forum_post_type(),
			'post_author'    => bbp_get_current_user_id(),
			'post_password'  => '',
			'post_content'   => '',
			'post_title'     => '',
			'menu_order'     => 0,
			'comment_status' => 'closed'
		),
		'insert_forum'
	);

	// Insert forum
	$forum_id = wp_insert_post( $forum_data, false );

	// Bail if no forum was added
	if ( empty( $forum_id ) ) {
		return false;
	}

	// Forum meta
	$forum_meta = bbp_parse_args(
		$forum_meta,
		array(
			'forum_type'           => 'forum',
			'status'               => 'open',
			'reply_count'          => 0,
			'topic_count'          => 0,
			'topic_count_hidden'   => 0,
			'total_reply_count'    => 0,
			'total_topic_count'    => 0,
			'last_topic_id'        => 0,
			'last_reply_id'        => 0,
			'last_active_id'       => 0,
			'last_active_time'     => 0,
			'forum_subforum_count' => 0,
		),
		'insert_forum_meta'
	);

	// Insert forum meta
	foreach ( $forum_meta as $meta_key => $meta_value ) {

		// Prefix if not prefixed
		if ( '_bbp_' !== substr( $meta_key, 0, 5 ) ) {
			$meta_key = '_bbp_' . $meta_key;
		}

		// Update the meta
		update_post_meta( $forum_id, $meta_key, $meta_value );
	}

	// Update the forum and hierarchy
	bbp_update_forum(
		array(
			'forum_id'    => $forum_id,
			'post_parent' => $forum_data['post_parent']
		)
	);

	// Maybe make private
	if ( bbp_is_forum_private( $forum_id, false ) ) {
		bbp_privatize_forum( $forum_id );

	// Maybe make hidden
	} elseif ( bbp_is_forum_hidden( $forum_id, false ) ) {
		bbp_hide_forum( $forum_id );

	// Publicize
	} else {
		bbp_publicize_forum( $forum_id );
	}

	/**
	 * Fires after forum has been inserted via `bbp_insert_forum`.
	 *
	 * @since 2.6.0 bbPress (r6036)
	 *
	 * @param int $forum_id The forum id.
	 */
	do_action( 'bbp_insert_forum', (int) $forum_id );

	// Bump the last changed cache
	wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );

	// Return forum_id
	return $forum_id;
}

/** Validation ***************************************************************/

/**
 * Validate a forum title.
 *
 * @since 2.6.20 bbPress (r7977)
 *
 * @param string $forum_title     Forum title.
 * @param string $empty_error_code Optional. Error code for an empty title.
 *
 * @return void
 */
function bbp_validate_forum_title( $forum_title = '', $empty_error_code = 'bbp_forum_title' ) {

	// Title cannot be empty
	if ( empty( $forum_title ) ) {
		bbp_add_error( $empty_error_code, __( '<strong>Error</strong>: Your forum needs a title.', 'bbpress' ) );
	}

	// Title too long
	if ( bbp_is_title_too_long( $forum_title ) ) {
		bbp_add_error( 'bbp_forum_title', __( '<strong>Error</strong>: Your title is too long.', 'bbpress' ) );
	}
}

/** Post Form Handlers ********************************************************/

/**
 * Handles the front end forum submission.
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_new_forum_handler( $action = '' ) {

	// Bail if action is not bbp-new-forum
	if ( 'bbp-new-forum' !== $action ) {
		return;
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-new-forum' );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_new_forum_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// User cannot create forums
	$can_publish = current_user_can( 'publish_forums' );
	if ( ! $can_publish ) {
		bbp_add_error( 'bbp_forum_permission', __( '<strong>Error</strong>: You do not have permission to create new forums.', 'bbpress' ) );
	}

	// An invalid nonce must stop before running form filters or hooks.
	if ( ! $valid_nonce ) {
		return;
	}

	// Define local variable(s)
	$force_view_all = false;
	$forum_parent_id = $forum_author = 0;
	$forum_title = $forum_content = '';
	$anonymous_data = array();

	/** Forum Author **********************************************************/

	// Forum author is current user
	$forum_author = bbp_get_current_user_id();

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_forum'] ) && wp_create_nonce( 'bbp-unfiltered-html-forum_new' ) === $_POST['_bbp_unfiltered_html_forum'] ) {
		remove_filter( 'bbp_new_forum_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_new_forum_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_new_forum_pre_content', 'bbp_filter_kses', 30 );
	}

	/** Forum Title ***********************************************************/

	if ( ! empty( $_POST['bbp_forum_title'] ) ) {
		$forum_title = sanitize_text_field( $_POST['bbp_forum_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the forum title before creating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param string $forum_title The forum title before creating it.
	 */
	$forum_title = apply_filters( 'bbp_new_forum_pre_title', $forum_title );
	if ( ! is_string( $forum_title ) ) {
		$forum_title = '';
	}

	// Validate the forum title
	bbp_validate_forum_title( $forum_title );

	/** Forum Content *********************************************************/

	$forum_content = bbp_get_string_arg( $_POST, 'bbp_forum_content' );

	// Filter and sanitize

	/**
	 * Filters the forum content before creating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param string $forum_content The forum content before creating it.
	 */
	$forum_content = apply_filters( 'bbp_new_forum_pre_content', $forum_content );
	if ( ! is_string( $forum_content ) ) {
		$forum_content = '';
	}

	// No forum content
	if ( empty( $forum_content ) ) {
		bbp_add_error( 'bbp_forum_content', __( '<strong>Error</strong>: Your forum description cannot be empty.', 'bbpress' ) );
	}

	/** Forum Parent **********************************************************/

	// Forum parent is expected for theme-side submissions
	if ( ! empty( $_POST['bbp_forum_parent_id'] ) && is_numeric( $_POST['bbp_forum_parent_id'] ) ) {
		$forum_parent_id = bbp_get_forum_id( $_POST['bbp_forum_parent_id'] );
	}

	// Filter and sanitize

	/**
	 * Filters the forum parent ID before creating it.
	 *
	 * @since 2.1.0 bbPress (r3727)
	 *
	 * @param int $forum_parent_id The forum parent ID before creating it.
	 */
	$forum_parent_id = apply_filters( 'bbp_new_forum_pre_parent_id', $forum_parent_id );

	// Forum parent was not passed (required for theme-side BuddyPress support)
	if ( empty( $forum_parent_id ) ) {
		bbp_add_error( 'bbp_new_forum_missing_parent', __( '<strong>Error</strong>: Your forum must have a parent.', 'bbpress' ) );

	// Forum parent exists
	} elseif ( ! empty( $forum_parent_id ) ) {

		// Forum parent not editable by user
		if ( ! current_user_can( 'edit_forum', $forum_parent_id ) ) {

			// Forum parent is closed
			if ( bbp_is_forum_closed( $forum_parent_id ) ) {
				bbp_add_error( 'bbp_new_forum_forum_closed', __( '<strong>Error</strong>: This forum is closed to new forums.', 'bbpress' ) );
			}
		}

		// Forum parent not readable by user
		if ( ! current_user_can( 'read_forum', $forum_parent_id ) ) {
			bbp_add_error( 'bbp_new_forum_forum_read', __( '<strong>Error</strong>: You do not have the capability to create new forums in this forum.', 'bbpress' ) );
		}
	}

	// Only BuddyPress Group Forums can be created while forums are frozen.
	if ( bbp_is_forums_status( 'frozen' ) ) {
		bbp_add_error( 'bbp_new_forum_forums_frozen', __( '<strong>Error</strong>: New forums cannot be created at this time.', 'bbpress' ) );
	}

	/** Forum Flooding ********************************************************/

	if ( ! bbp_check_for_flood( $anonymous_data, $forum_author ) ) {
		bbp_add_error( 'bbp_forum_flood', __( '<strong>Error</strong>: Slow down; you move too fast.', 'bbpress' ) );
	}

	/** Forum Duplicate *******************************************************/

	$dupe_args = array(
		'post_type'      => bbp_get_forum_post_type(),
		'post_author'    => $forum_author,
		'post_content'   => $forum_content,
		'post_parent'    => $forum_parent_id,
		'anonymous_data' => $anonymous_data
	);

	if ( ! bbp_check_for_duplicate( $dupe_args ) ) {
		bbp_add_error( 'bbp_forum_duplicate', __( '<strong>Error</strong>: This forum already exists.', 'bbpress' ) );
	}

	/** Forum Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, $forum_author, $forum_title, $forum_content, true ) ) {
		bbp_add_error( 'bbp_forum_moderation', __( '<strong>Error</strong>: Your forum cannot be created at this time.', 'bbpress' ) );
	}

	/** Forum Moderation ******************************************************/

	// Default to published
	$forum_status = bbp_get_public_status_id();

	// Maybe force into pending
	if ( ! bbp_check_for_moderation( $anonymous_data, $forum_author, $forum_title, $forum_content ) ) {
		$forum_status = bbp_get_pending_status_id();
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for a new forum.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param int $forum_parent_id The forum parent ID.
	 */
	do_action( 'bbp_new_forum_pre_extras', $forum_parent_id );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $forum_data as an array
	// Just in time manipulation of forum data before being created

	/**
	 * Filters the forum post data before creating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array $value The forum post data before creating it.
	 */
	$forum_data = apply_filters(
		'bbp_new_forum_pre_insert',
		array(
			'post_author'    => $forum_author,
			'post_title'     => $forum_title,
			'post_content'   => $forum_content,
			'post_parent'    => $forum_parent_id,
			'post_status'    => $forum_status,
			'post_type'      => bbp_get_forum_post_type(),
			'comment_status' => 'closed'
		)
	);

	// Insert forum
	$forum_id = wp_insert_post( $forum_data, true );

	/** No Errors *************************************************************/

	if ( ! empty( $forum_id ) && ! is_wp_error( $forum_id ) ) {

		/** Trash Check *******************************************************/

		// If the forum is trash, or the forum_status is switched to
		// trash, trash it properly
		if ( ( get_post_field( 'post_status', $forum_id ) === bbp_get_trash_status_id() ) || ( bbp_get_trash_status_id() === $forum_data['post_status'] ) ) {

			// Trash the reply
			wp_trash_post( $forum_id );

			// Force view=all
			$force_view_all = true;
		}

		/** Spam Check ********************************************************/

		// If reply or forum are spam, officially spam this reply
		if ( bbp_get_spam_status_id() === $forum_data['post_status'] ) {
			add_post_meta( $forum_id, '_bbp_spam_meta_status', bbp_get_public_status_id() );

			// Force view=all
			$force_view_all = true;
		}

		/** Update counts, etc... *********************************************/

		/**
		 * Fires after a new forum is created.
		 *
		 * @since 2.1.0 bbPress (r3654)
		 *
		 * @param array $data The action data.
		 */
		do_action(
			'bbp_new_forum',
			array(
				'forum_id'           => $forum_id,
				'post_parent'        => $forum_data['post_parent'],
				'forum_author'       => $forum_data['post_author'],
				'last_topic_id'      => 0,
				'last_reply_id'      => 0,
				'last_active_id'     => 0,
				'last_active_time'   => 0,
				'last_active_status' => bbp_get_public_status_id()
			)
		);

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for a new forum.
		 *
		 * @since 2.1.0 bbPress (r3679)
		 *
		 * @param int $forum_id The forum ID.
		 */
		do_action( 'bbp_new_forum_post_extras', $forum_id );

		/** Redirect **********************************************************/

		// Redirect to
		$redirect_to  = bbp_get_redirect_to();

		// Get the forum URL
		$redirect_url = bbp_get_forum_permalink( $forum_id, $redirect_to );

		// Add view all?
		if ( bbp_get_view_all_for_object( 'moderate', $forum_id ) || $force_view_all ) {

			// User can moderate, so redirect to forum with view all set
			if ( current_user_can( 'moderate', $forum_id ) ) {
				$redirect_url = bbp_add_view_all( $redirect_url, true );

			// User cannot moderate, so redirect to forum
			} else {
				$redirect_url = bbp_get_forum_permalink( $forum_id );
			}
		}

		// Allow to be filtered

		/**
		 * Filters the redirect URL after saving the forum.
		 *
		 * @since 2.1.0 bbPress (r3654)
		 *
		 * @param string|false $redirect_url The redirect URL after saving the forum, or false when unavailable.
		 * @param string $redirect_to Redirect to.
		 */
		$redirect_url = apply_filters( 'bbp_new_forum_redirect_to', $redirect_url, $redirect_to );

		/** Successful Save ***************************************************/

		// Redirect back to new forum
		bbp_redirect( $redirect_url );

	/** Errors ****************************************************************/

	// WP_Error

	} elseif ( is_wp_error( $forum_id ) ) {
		bbp_add_error(
			'bbp_forum_error',
			sprintf(
				/* translators: %s: Error message */
				esc_html__( '<strong>Error</strong>: The following problem(s) occurred: %s', 'bbpress' ),
				$forum_id->get_error_message()
			)
		);
	} else {
			bbp_add_error( 'bbp_forum_error', __( '<strong>Error</strong>: The forum was not created.', 'bbpress' ) );
		}
}

/**
 * Handles the front end edit forum submission.
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_edit_forum_handler( $action = '' ) {

	// Bail if action is not bbp-edit-forum
	if ( 'bbp-edit-forum' !== $action ) {
		return;
	}

	// Define local variable(s)
	$anonymous_data = array();
	$forum = $forum_id = $forum_author = $forum_parent_id = 0;
	$forum_title = $forum_content = $forum_edit_reason = '';

	/** Forum *****************************************************************/

	// Forum id was not passed
	$has_forum_id = ! empty( $_POST['bbp_forum_id'] );
	if ( ! $has_forum_id ) {
		bbp_add_error( 'bbp_edit_forum_id', __( '<strong>Error</strong>: Forum ID not found.', 'bbpress' ) );

	// Forum id was passed
	} elseif ( is_numeric( $_POST['bbp_forum_id'] ) ) {
		$forum_id = (int) $_POST['bbp_forum_id'];
		$forum    = bbp_get_forum( $forum_id );
	}

	// Nonce check
	$valid_nonce = bbp_verify_nonce_request( 'bbp-edit-forum_' . $forum_id );
	if ( ! $valid_nonce ) {
		bbp_add_error( 'bbp_edit_forum_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// Forum does not exist
	$can_edit_forum = ! empty( $forum ) && current_user_can( 'edit_forum', $forum_id );
	if ( $has_forum_id && empty( $forum ) ) {
		bbp_add_error( 'bbp_edit_forum_not_found', __( '<strong>Error</strong>: The forum you want to edit was not found.', 'bbpress' ) );

	// User cannot edit this forum
	} elseif ( ! empty( $forum ) && ! $can_edit_forum ) {
		bbp_add_error( 'bbp_edit_forum_permission', __( '<strong>Error</strong>: You do not have permission to edit that forum.', 'bbpress' ) );
	}

	if ( ! $valid_nonce || ! $can_edit_forum ) {
		return;
	}

	// Remove kses filters from title and content for capable users and if the nonce is verified
	if ( current_user_can( 'unfiltered_html' ) && ! empty( $_POST['_bbp_unfiltered_html_forum'] ) && ( wp_create_nonce( 'bbp-unfiltered-html-forum_' . $forum_id ) === $_POST['_bbp_unfiltered_html_forum'] ) ) {
		remove_filter( 'bbp_edit_forum_pre_title',   'wp_filter_kses'      );
		remove_filter( 'bbp_edit_forum_pre_content', 'bbp_encode_bad',  10 );
		remove_filter( 'bbp_edit_forum_pre_content', 'bbp_filter_kses', 30 );
	}

	// Get forum author
	$forum_author = bbp_get_forum_author_id( $forum_id );

	/** Forum Parent ***********************************************************/

	// Current forum this forum is in
	$current_parent_forum_id = bbp_get_forum_parent_id( $forum_id );

	// Only users who can assign forum moderators can change forum structure
	if ( current_user_can( 'assign_moderators' ) ) {
		$forum_parent_id = ( ! empty( $_POST['bbp_forum_parent_id'] ) && is_numeric( $_POST['bbp_forum_parent_id'] ) )
			? bbp_get_forum_id( $_POST['bbp_forum_parent_id'] )
			: 0;
	} else {
		$forum_parent_id = $current_parent_forum_id;
	}

	// Forum parent exists
	if ( ! empty( $forum_parent_id ) && ( $forum_parent_id !== $current_parent_forum_id ) ) {

		// Forum parent not editable by user
		if ( ! current_user_can( 'edit_forum', $forum_parent_id ) ) {

			// Forum is closed
			if ( bbp_is_forum_closed( $forum_parent_id ) ) {
				bbp_add_error( 'bbp_edit_forum_forum_closed', __( '<strong>Error</strong>: This forum is closed to new forums.', 'bbpress' ) );
			}
		}

		// Forum parent not readable by user
		if ( ! current_user_can( 'read_forum', $forum_parent_id ) ) {
			bbp_add_error( 'bbp_edit_forum_forum_read', __( '<strong>Error</strong>: You do not have the capability to create new forums in this forum.', 'bbpress' ) );
		}
	}

	/** Forum Title ***********************************************************/

	if ( ! empty( $_POST['bbp_forum_title'] ) ) {
		$forum_title = sanitize_text_field( $_POST['bbp_forum_title'] );
	}

	// Filter and sanitize

	/**
	 * Filters the forum title before updating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param string $forum_title The forum title before updating it.
	 * @param int $forum_id Forum id.
	 */
	$forum_title = apply_filters( 'bbp_edit_forum_pre_title', $forum_title, $forum_id );
	if ( ! is_string( $forum_title ) ) {
		$forum_title = '';
	}

	// Validate the forum title
	bbp_validate_forum_title( $forum_title, 'bbp_edit_forum_title' );

	/** Forum Content *********************************************************/

	$forum_content = bbp_get_string_arg( $_POST, 'bbp_forum_content' );

	// Filter and sanitize

	/**
	 * Filters the forum content before updating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param string $forum_content The forum content before updating it.
	 * @param int $forum_id Forum id.
	 */
	$forum_content = apply_filters( 'bbp_edit_forum_pre_content', $forum_content, $forum_id );
	if ( ! is_string( $forum_content ) ) {
		$forum_content = '';
	}

	// No forum content
	if ( empty( $forum_content ) ) {
		bbp_add_error( 'bbp_edit_forum_content', __( '<strong>Error</strong>: Your forum description cannot be empty.', 'bbpress' ) );
	}

	/** Forum Bad Words *******************************************************/

	if ( ! bbp_check_for_moderation( $anonymous_data, bbp_get_forum_author_id( $forum_id ), $forum_title, $forum_content, true ) ) {
		bbp_add_error( 'bbp_forum_moderation', __( '<strong>Error</strong>: Your forum cannot be edited at this time.', 'bbpress' ) );
	}

	/** Forum Moderation ******************************************************/

	// Use existing post_status
	$forum_status = $forum->post_status;

	// Maybe force into pending
	if ( ! bbp_check_for_moderation( $anonymous_data, bbp_get_forum_author_id( $forum_id ), $forum_title, $forum_content ) ) {
		$forum_status = bbp_get_pending_status_id();
	}

	/** Additional Actions (Before Save) **************************************/

	/**
	 * Fires before saving additional data for an edited forum.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_edit_forum_pre_extras', $forum_id );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	/** No Errors *************************************************************/

	// Add the content of the form to $forum_data as an array
	// Just in time manipulation of forum data before being edited

	/**
	 * Filters the forum post data before updating it.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array $value The forum post data before updating it.
	 */
	$forum_data = apply_filters(
		'bbp_edit_forum_pre_insert',
		array(
			'ID'           => $forum_id,
			'post_title'   => $forum_title,
			'post_content' => $forum_content,
			'post_status'  => $forum_status,
			'post_parent'  => $forum_parent_id,
			'post_author'  => $forum_author
		)
	);

	// Insert forum
	$forum_id = wp_update_post( $forum_data, true );

	/** No Errors *************************************************************/

	if ( ! is_wp_error( $forum_id ) ) {

		// Update counts, etc...
		/**
		 * Fires after a forum is edited.
		 *
		 * @since 2.1.0 bbPress (r3654)
		 *
		 * @param array $data The action data.
		 */
		do_action(
			'bbp_edit_forum',
			array(
				'forum_id'           => $forum_id,
				'post_parent'        => $forum_data['post_parent'],
				'forum_author'       => $forum_data['post_author'],
				'last_topic_id'      => 0,
				'last_reply_id'      => 0,
				'last_active_id'     => 0,
				'last_active_time'   => 0,
				'last_active_status' => bbp_get_public_status_id()
			)
		);

		/** Revisions *********************************************************/

		// Update locks
		update_post_meta( $forum_id, '_edit_last', bbp_get_current_user_id() );
		delete_post_meta( $forum_id, '_edit_lock' );

		/**
		 * @todo omitted for now
		// Revision Reason
		if ( ! empty( $_POST['bbp_forum_edit_reason'] ) )
			$forum_edit_reason = sanitize_text_field( $_POST['bbp_forum_edit_reason'] );

		// Update revision log
		if ( ! empty( $_POST['bbp_log_forum_edit'] ) && ( "1" === $_POST['bbp_log_forum_edit'] ) && ( $revision_id = wp_save_post_revision( $forum_id ) ) ) {
			bbp_update_forum_revision_log( array(
				'forum_id'    => $forum_id,
				'revision_id' => $revision_id,
				'author_id'   => bbp_get_current_user_id(),
				'reason'      => $forum_edit_reason
			) );
		}

		// If the new forum parent id is not equal to the old forum parent
		// id, run the bbp_move_forum action and pass the forum's parent id
		// as the first argument and new forum parent id as the second.
		// @todo implement
		if ( $forum_id !== $forum->post_parent ) {
			bbp_move_forum_handler( $forum_parent_id, $forum->post_parent, $forum_id );
		}

		*/

		/** Additional Actions (After Save) ***********************************/

		/**
		 * Fires after saving additional data for an edited forum.
		 *
		 * @since 2.1.0 bbPress (r3654)
		 *
		 * @param int $forum_id The forum ID.
		 */
		do_action( 'bbp_edit_forum_post_extras', $forum_id );

		/** Redirect **********************************************************/

		// Redirect to
		$redirect_to = bbp_get_redirect_to();

		// View all?
		$view_all = bbp_get_view_all_for_object( 'moderate', $forum_id );

		// Get the forum URL
		$forum_url = bbp_get_forum_permalink( $forum_id, $redirect_to );

		// Add view all?
		if ( ! empty( $view_all ) ) {
			$forum_url = bbp_add_view_all( $forum_url, true );
		}

		// Allow to be filtered

		/**
		 * Filters the redirect URL after saving the forum.
		 *
		 * @since 2.1.0 bbPress (r3654)
		 *
		 * @param string|false $forum_url The redirect URL after saving the forum, or false when unavailable.
		 * @param bool $view_all View all.
		 * @param string $redirect_to Redirect to.
		 */
		$forum_url = apply_filters( 'bbp_edit_forum_redirect_to', $forum_url, $view_all, $redirect_to );

		/** Successful Edit ***************************************************/

		// Redirect back to new forum
		bbp_redirect( $forum_url );

	/** Errors ****************************************************************/

	} else {
		$append_error = esc_html( $forum_id->get_error_message() );
		bbp_add_error(
			'bbp_forum_error',
			sprintf(
				/* translators: %s: Error message */
				__( '<strong>Error</strong>: The following problem(s) have been found with your forum: %s Please try again.', 'bbpress' ),
				$append_error
			)
		);
	}
}

/**
 * Filter forum data submitted through the WordPress administration area.
 *
 * @since 2.7.0 bbPress (r7489)
 *
 * @param array<string, mixed> $data    Sanitized post data.
 * @param array<string, mixed> $postarr Raw post data.
 * @return array<string, mixed> Filtered post data.
 */
function bbp_filter_admin_forum_post_data( $data = array(), $postarr = array() ) {

	// Bail unless an existing forum is being updated in wp-admin
	if ( ! is_admin() || empty( $postarr['ID'] ) || empty( $data['post_type'] ) || ( bbp_get_forum_post_type() !== $data['post_type'] ) ) {
		return $data;
	}

	$forum_id = bbp_get_forum_id( $postarr['ID'] );
	$forum    = bbp_get_forum( $forum_id );

	if ( empty( $forum ) ) {
		return $data;
	}

	// Preserve structure unless the user can assign forum moderators
	if ( ! current_user_can( 'assign_moderators' ) ) {
		$data['post_parent'] = $forum->post_parent;
		$data['menu_order']  = $forum->menu_order;
	}

	// Preserve visibility unless the user can manage forum attributes
	if ( ! current_user_can( 'manage_forum_attributes', $forum_id ) ) {
		$data['post_status'] = $forum->post_status;
	}

	return $data;
}

/**
 * Handle the saving of core forum metadata (Status, Visibility, and Type).
 *
 * @since 2.1.0 bbPress (r3679)
 *
 * @param int $forum_id Forum ID whose metadata is being saved.
 * @return void
 */
function bbp_save_forum_extras( $forum_id = 0 ) {

	// Validate the forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	// Bail if forum ID is empty
	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return;
	}

	/** Forum Status **********************************************************/

	if ( current_user_can( 'manage_forum_attributes', $forum_id ) && ! empty( $_POST['bbp_forum_status'] ) && in_array( $_POST['bbp_forum_status'], array( 'open', 'closed' ), true ) ) {
		if ( 'closed' === $_POST['bbp_forum_status'] && ! bbp_is_forum_closed( $forum_id, false ) ) {
			bbp_close_forum( $forum_id );
		} elseif ( 'open' === $_POST['bbp_forum_status'] && bbp_is_forum_open( $forum_id, false ) ) {
			bbp_open_forum( $forum_id );
		} elseif ( 'open' === $_POST['bbp_forum_status'] && bbp_is_forum_closed( $forum_id, false ) ) {
			bbp_open_forum( $forum_id );
		}
	}

	/** Forum Type ************************************************************/

	if ( current_user_can( 'manage_forum_attributes', $forum_id ) && ! empty( $_POST['bbp_forum_type'] ) && in_array( $_POST['bbp_forum_type'], array( 'forum', 'category' ), true ) ) {
		if ( 'category' === $_POST['bbp_forum_type'] && ! bbp_is_forum_category( $forum_id ) ) {
			bbp_categorize_forum( $forum_id );
		} elseif ( 'forum' === $_POST['bbp_forum_type'] && ! bbp_is_forum_category( $forum_id ) ) {
			bbp_normalize_forum( $forum_id );
		} elseif ( 'forum' === $_POST['bbp_forum_type'] && bbp_is_forum_category( $forum_id ) ) {
			bbp_normalize_forum( $forum_id );
		}
	}

	/** Forum Visibility ******************************************************/

	if ( current_user_can( 'manage_forum_attributes', $forum_id ) && ! empty( $_POST['bbp_forum_visibility'] ) && in_array( $_POST['bbp_forum_visibility'], bbp_get_forum_visibility_ids(), true ) ) {

		// Get forums current visibility
		$old_visibility = bbp_get_forum_visibility( $forum_id );

		// Sanitize the new visibility
		$new_visibility = sanitize_key( $_POST['bbp_forum_visibility'] );

		// What is the new forum visibility setting?
		switch ( $new_visibility ) {

			// Hidden
			case bbp_get_hidden_status_id()  :
				bbp_hide_forum( $forum_id, $old_visibility );
				break;

			// Private
			case bbp_get_private_status_id() :
				bbp_privatize_forum( $forum_id, $old_visibility );
				break;

			// Publish (default)
			case bbp_get_public_status_id()  :
			default :
				bbp_publicize_forum( $forum_id, $old_visibility );
				break;
		}

		/**
		 * Allow custom forum visibility save actions.
		 *
		 * @since 2.6.0 bbPress (r5856)
		 *
		 * @param int    $forum_id       The forum ID.
		 * @param string $old_visibility The current forum visibility.
		 * @param string $new_visibility The new forum visibility.
		 */
		do_action( 'bbp_update_forum_visibility', $forum_id, $old_visibility, $new_visibility );
	}

	/** Forum Moderators ******************************************************/

	// Either replace terms
	if ( bbp_allow_forum_mods() && current_user_can( 'assign_moderators' ) ) {
		if ( ! empty( $_POST['bbp_moderators'] ) ) {

			// Escape tag input
			$users    = sanitize_text_field( $_POST['bbp_moderators'] );
			$user_ids = bbp_get_user_ids_from_nicenames( $users );

			// Update forum moderators
			if ( ! empty( $user_ids ) ) {

				// Remove all moderators
				bbp_remove_all_moderators( $forum_id );

				// Add moderators
				foreach ( $user_ids as $user_id ) {
					bbp_add_moderator( $forum_id, $user_id );
				}
			}

		// ...or remove them.
		} elseif ( isset( $_POST['bbp_moderators'] ) ) {
			bbp_remove_all_moderators( $forum_id );
		}
	}
}

/** Forum Open/Close **********************************************************/

/**
 * Closes a forum.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int $forum_id forum id.
 * @return int Forum ID.
 */
function bbp_close_forum( $forum_id = 0 ) {

	$forum_id = bbp_get_forum_id( $forum_id );

	/**
	 * Fires before a forum is closed.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_close_forum',  $forum_id );

	update_post_meta( $forum_id, '_bbp_status', 'closed' );

	/**
	 * Fires after a forum is closed.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_closed_forum', $forum_id );

	return $forum_id;
}

/**
 * Opens a forum.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int $forum_id forum id.
 * @return int Forum ID.
 */
function bbp_open_forum( $forum_id = 0 ) {

	$forum_id = bbp_get_forum_id( $forum_id );

	/**
	 * Fires before a forum is opened.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_open_forum',   $forum_id );

	update_post_meta( $forum_id, '_bbp_status', 'open' );

	/**
	 * Fires after a forum is opened.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_opened_forum', $forum_id );

	return $forum_id;
}

/** Forum Type ****************************************************************/

/**
 * Make the forum a category.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum ID.
 */
function bbp_categorize_forum( $forum_id = 0 ) {

	$forum_id = bbp_get_forum_id( $forum_id );

	/**
	 * Fires before a forum is categorized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_categorize_forum',  $forum_id );

	update_post_meta( $forum_id, '_bbp_forum_type', 'category' );

	/**
	 * Fires after a forum is categorized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_categorized_forum', $forum_id );

	return $forum_id;
}

/**
 * Remove the category status from a forum.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum ID.
 */
function bbp_normalize_forum( $forum_id = 0 ) {

	$forum_id = bbp_get_forum_id( $forum_id );

	/**
	 * Fires before a forum is normalized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_normalize_forum',  $forum_id );

	update_post_meta( $forum_id, '_bbp_forum_type', 'forum' );

	/**
	 * Fires after a forum is normalized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_normalized_forum', $forum_id );

	return $forum_id;
}

/** Forum Visibility **********************************************************/

/**
 * Update the cached forum visibility options.
 *
 * This function only synchronizes the private and hidden forum ID options. It
 * does not update the forum post status or fire any status transition actions.
 *
 * @since 2.6.19 bbPress (r7671)
 *
 * @param int    $forum_id  Optional. Forum ID.
 * @param string $visibility Optional. Forum visibility.
 * @return int|false Forum ID on success, false on failure.
 */
function bbp_update_forum_visibility_options( $forum_id = 0, $visibility = '' ) {

	$forum_id = bbp_get_forum_id( $forum_id );
	$allowed  = array(
		bbp_get_public_status_id(),
		bbp_get_private_status_id(),
		bbp_get_hidden_status_id()
	);

	// Bail if the forum or visibility is invalid
	if ( empty( $forum_id ) || ! in_array( $visibility, $allowed, true ) ) {
		return false;
	}

	// Remove the forum from both visibility options
	$private     = bbp_get_unique_array_values( bbp_parse_id_list( get_option( '_bbp_private_forums', array() ) ) );
	$hidden      = bbp_get_unique_array_values( bbp_parse_id_list( get_option( '_bbp_hidden_forums',  array() ) ) );
	$old_private = $private;
	$old_hidden  = $hidden;

	$private = array_diff( $private, array( $forum_id ) );
	$hidden  = array_diff( $hidden,  array( $forum_id ) );

	// Add the forum to its current visibility option
	if ( bbp_get_private_status_id() === $visibility ) {
		$private[] = $forum_id;
	} elseif ( bbp_get_hidden_status_id() === $visibility ) {
		$hidden[] = $forum_id;
	}

	// Update only the visibility options that changed
	$private = bbp_get_unique_array_values( $private );
	$hidden  = bbp_get_unique_array_values( $hidden  );

	if ( $private !== $old_private ) {
		update_option( '_bbp_private_forums', $private );
	}

	if ( $hidden !== $old_hidden ) {
		update_option( '_bbp_hidden_forums', $hidden );
	}

	return $forum_id;
}

/**
 * Synchronize forum visibility options after a post status transition.
 *
 * @since 2.6.19 bbPress (r7671)
 * @since 2.7.0 bbPress (r8304) Record visibility source changes before updating the lists.
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post|false $post Post object, or false when omitted.
 *
 * @return void
 */
function bbp_update_forum_visibility_on_transition_post_status( $new_status = '', $old_status = '', $post = false ) {

	// Bail if the status did not change or this is not a forum
	if ( ( $new_status === $old_status ) || ! ( $post instanceof WP_Post ) || ( bbp_get_forum_post_type() !== $post->post_type ) ) {
		return;
	}

	bbp_update_forum_visibility_version();
	bbp_update_forum_visibility_options( $post->ID, $new_status );
}

/**
 * Record a new source version when forum visibility membership changes.
 *
 * Repairs compare this per-site stamp before publishing their staged lists.
 *
 * @since 2.7.0 bbPress (r8304)
 *
 * @return bool Whether the new version was saved.
 */
function bbp_update_forum_visibility_version() {
	$version = wp_generate_uuid4();
	update_option( '_bbp_forum_visibility_version', $version, false );
	$db     = bbp_db();
	$stored = $db->get_var( "SELECT option_value FROM {$db->options} WHERE option_name = '_bbp_forum_visibility_version' LIMIT 1" );
	$saved  = empty( $db->last_error ) && $stored === $version;
	if ( ! $saved ) {
		// A failed stamp must not leave the previous scan version valid
		delete_option( '_bbp_forum_visibility_version' );
	}
	return $saved;
}

/**
 * Record forums entering or leaving the forum post type.
 *
 * @since 2.7.0 bbPress (r8304)
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post|false $post_after  Post after the update.
 * @param WP_Post|false $post_before Post before the update.
 *
 * @return void
 */
function bbp_update_forum_visibility_version_on_post_updated( $post_id = 0, $post_after = false, $post_before = false ) {
	if ( ! ( $post_after instanceof WP_Post ) || ! ( $post_before instanceof WP_Post )
		|| $post_after->post_type === $post_before->post_type ) {
		return;
	}
	$forum = bbp_get_forum_post_type();
	if ( $forum === $post_after->post_type || $forum === $post_before->post_type ) {
		bbp_update_forum_visibility_version();
	}
}

/**
 * Mark the forum as public.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int    $forum_id          Forum ID.
 * @param string $current_visibility Current forum visibility.
 * @return int Forum ID.
 */
function bbp_publicize_forum( $forum_id = 0, $current_visibility = '' ) {

	$forum_id = bbp_get_forum_id( $forum_id );
	if ( ! $forum_id || false === get_post_type( $forum_id ) ) {
		return $forum_id;
	}

	/**
	 * Fires before a forum is publicized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_publicize_forum',  $forum_id );

	// Update forum visibility options
	bbp_update_forum_visibility_options( $forum_id, bbp_get_public_status_id() );

	// Only run queries if visibility is changing
	if ( bbp_get_public_status_id() !== $current_visibility ) {
		$bbp_db = bbp_db();
		$bbp_db->update( $bbp_db->posts, array( 'post_status' => bbp_get_public_status_id() ), array( 'ID' => $forum_id ) );
		$forum = get_post( $forum_id );
		if ( $forum instanceof WP_Post ) {
			wp_transition_post_status( bbp_get_public_status_id(), $current_visibility, $forum );
		}
		clean_post_cache( $forum_id );
	}

	/**
	 * Fires after a forum is publicized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_publicized_forum', $forum_id );

	return $forum_id;
}

/**
 * Mark the forum as private.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int    $forum_id          Forum ID.
 * @param string $current_visibility Current forum visibility.
 * @return int Forum ID.
 */
function bbp_privatize_forum( $forum_id = 0, $current_visibility = '' ) {

	$forum_id = bbp_get_forum_id( $forum_id );
	if ( ! $forum_id || false === get_post_type( $forum_id ) ) {
		return $forum_id;
	}

	/**
	 * Fires before a forum is privatized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_privatize_forum',  $forum_id );

	// Update forum visibility options
	bbp_update_forum_visibility_options( $forum_id, bbp_get_private_status_id() );

	// Only run queries if visibility is changing
	if ( bbp_get_private_status_id() !== $current_visibility ) {

		// Update forums visibility setting
		$bbp_db = bbp_db();
		$bbp_db->update( $bbp_db->posts, array( 'post_status' => bbp_get_private_status_id() ), array( 'ID' => $forum_id ) );
		$forum = get_post( $forum_id );
		if ( $forum instanceof WP_Post ) {
			wp_transition_post_status( bbp_get_private_status_id(), $current_visibility, $forum );
		}
		clean_post_cache( $forum_id );
	}

	/**
	 * Fires after a forum is privatized.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_privatized_forum', $forum_id );

	return $forum_id;
}

/**
 * Mark the forum as hidden.
 *
 * @since 2.0.0 bbPress (r2996)
 *
 * @param int    $forum_id          Forum ID.
 * @param string $current_visibility Current forum visibility.
 * @return int Forum ID.
 */
function bbp_hide_forum( $forum_id = 0, $current_visibility = '' ) {

	$forum_id = bbp_get_forum_id( $forum_id );
	if ( ! $forum_id || false === get_post_type( $forum_id ) ) {
		return $forum_id;
	}

	/**
	 * Fires before a forum is hidden.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_hide_forum', $forum_id );

	// Update forum visibility options
	bbp_update_forum_visibility_options( $forum_id, bbp_get_hidden_status_id() );

	// Only run queries if visibility is changing
	if ( bbp_get_hidden_status_id() !== $current_visibility ) {

		// Update forums visibility setting
		$bbp_db = bbp_db();
		$bbp_db->update( $bbp_db->posts, array( 'post_status' => bbp_get_hidden_status_id() ), array( 'ID' => $forum_id ) );
		$forum = get_post( $forum_id );
		if ( $forum instanceof WP_Post ) {
			wp_transition_post_status( bbp_get_hidden_status_id(), $current_visibility, $forum );
		}
		clean_post_cache( $forum_id );
	}

	/**
	 * Fires after a forum is hidden.
	 *
	 * @since 2.0.0 bbPress (r2996)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_hid_forum',  $forum_id );

	return $forum_id;
}

/**
 * Re-caches the private and hidden forums.
 *
 * @since 2.4.0 bbPress (r5017)
 *
 * @return bool True after refreshing the private and hidden forum caches.
 */
function bbp_repair_forum_visibility() {

	// First, delete everything.
	delete_option( '_bbp_private_forums' );
	delete_option( '_bbp_hidden_forums'  );

	/**
	 * Don't search for both private/hidden statuses. Since 'pre_get_posts' is an
	 * action, it's not removed by suppress_filters. We need to make sure that
	 * we're only searching for the supplied post_status.
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2512
	 */
	remove_action( 'pre_get_posts', 'bbp_pre_get_posts_normalize_forum_visibility', 4 );

	// Query for private forums
	$private_forums = new WP_Query(
		array(
			'fields'         => 'ids',
			'post_type'      => bbp_get_forum_post_type(),
			'post_status'    => bbp_get_private_status_id(),
			'posts_per_page' => -1,

			// Performance
			'nopaging'               => true,
			'suppress_filters'       => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true
		)
	);

	// Query for hidden forums
	$hidden_forums = new WP_Query(
		array(
			'fields'         => 'ids',
			'post_type'      => bbp_get_forum_post_type(),
			'post_status'    => bbp_get_hidden_status_id(),
			'posts_per_page' => -1,

			// Performance
			'nopaging'               => true,
			'suppress_filters'       => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true
		)
	);

	// Enable forum visibilty normalization
	add_action( 'pre_get_posts', 'bbp_pre_get_posts_normalize_forum_visibility', 4 );

	// Reset the $post global
	wp_reset_postdata();

	// Private
	update_option( '_bbp_private_forums', $private_forums->posts );

	// Hidden forums
	update_option( '_bbp_hidden_forums',  $hidden_forums->posts  );

	// Complete results
	return true;
}

/** Subscriptions *************************************************************/

/**
 * Remove a deleted forum from all user subscriptions.
 *
 * @since 2.5.0 bbPress (r5156)
 *
 * @param int $forum_id Get the forum ID to remove.
 * @return bool|null Whether subscriptions were removed, or null when skipped.
 */
function bbp_remove_forum_from_all_subscriptions( $forum_id = 0 ) {

	// Subscriptions are not active
	if ( ! bbp_is_subscriptions_active() ) {
		return null;
	}

	// Bail if no forum
	$forum_id = bbp_get_forum_id( $forum_id );
	if ( empty( $forum_id ) ) {
		return null;
	}

	// Remove forum from all subscriptions
	return bbp_remove_object_from_all_users( $forum_id, '_bbp_subscription', 'post' );
}

/** Count Bumpers *************************************************************/

/**
 * Bump the topic count of a forum.
 *
 * @since 2.1.0 bbPress (r3826)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int  $forum_id         Forum ID.
 * @param int  $difference       Count adjustment. Defaults to 1.
 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
 *
 * @return int|false Forum topic count. False if there is no count change.
 */
function bbp_bump_forum_topic_count( $forum_id = 0, $difference = 1, $update_ancestors = true ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get some counts
	$forum_id          = bbp_get_forum_id( $forum_id );
	$topic_count       = bbp_get_forum_topic_count( $forum_id, false, true );
	$total_topic_count = bbp_get_forum_topic_count( $forum_id, true,  true );
	$difference        = (int) $difference;

	// Update this forum id
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_topic_count',       $difference, $topic_count       );
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_total_topic_count', $difference, $total_topic_count );

	// Check for ancestors
	if ( true === $update_ancestors ) {

		// Get post ancestors
		$ancestors = get_post_ancestors( $forum_id );

		// If has ancestors, loop through them...
		if ( ! empty( $ancestors ) ) {
			foreach ( (array) $ancestors as $parent_forum_id ) {

				// Only update topic count when an ancestor is not a category.
				if ( ! bbp_is_forum_category( $parent_forum_id ) ) {

					$parent_topic_count = bbp_get_forum_topic_count( $parent_forum_id, false, true );
					bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_topic_count', $difference, $parent_topic_count );
				}

				// Update the total topic count.
				$parent_total_topic_count = bbp_get_forum_topic_count( $parent_forum_id, true,  true );
				bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_total_topic_count', $difference, $parent_total_topic_count );
			}
		}
	}

	$forum_topic_count = bbp_number_not_negative( $total_topic_count + $difference );

	/**
	 * Filters a forum's topic count.
	 *
	 * @since 2.1.0 bbPress (r3826)
	 *
	 * @param int|false $forum_topic_count Forum topic count. False if there is no count change.
	 * @param int $forum_id Forum ID.
	 * @param int $difference Count adjustment. Defaults to 1.
	 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
	 */
	return (int) apply_filters( 'bbp_bump_forum_topic_count', $forum_topic_count, $forum_id, $difference, $update_ancestors );
}

/**
 * Increase the total topic count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_increase_forum_topic_count( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a topic, get the forum id.
	if ( bbp_is_topic( $forum_id ) ) {
		$topic_id = $forum_id;
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		// Update inverse based on item status
		if ( ! bbp_is_topic_public( $topic_id ) ) {
			bbp_increase_forum_topic_count_hidden( $forum_id );
			return;
		}
	}

	// Bump up
	bbp_bump_forum_topic_count( $forum_id );
}

/**
 * Decrease the total topic count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_decrease_forum_topic_count( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a topic, get the forum id.
	if ( bbp_is_topic( $forum_id ) ) {
		$topic_id = $forum_id;
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		// Update inverse based on item status
		if ( ! bbp_is_topic_public( $topic_id ) ) {
			bbp_decrease_forum_topic_count_hidden( $forum_id );
			return;
		}
	}

	// Bump down
	bbp_bump_forum_topic_count( $forum_id, -1 );
}

/**
 * Bump the hidden topic count of a forum.
 *
 * @since 2.1.0 bbPress (r3826)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int  $forum_id         Forum ID.
 * @param int  $difference       Count adjustment. Defaults to 1.
 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
 *
 * @return int|false Forum hidden topic count. False if there is no count change.
 */
function bbp_bump_forum_topic_count_hidden( $forum_id = 0, $difference = 1, $update_ancestors = true ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get some counts
	$forum_id          = bbp_get_forum_id( $forum_id );
	$reply_count       = bbp_get_forum_topic_count_hidden( $forum_id, false, true );
	$total_topic_count = bbp_get_forum_topic_count_hidden( $forum_id, true,  true );
	$difference        = (int) $difference;

	// Update this forum id
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_topic_count_hidden',       $difference, $reply_count       );
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_total_topic_count_hidden', $difference, $total_topic_count );

	// Check for ancestors
	if ( true === $update_ancestors ) {

		// Get post ancestors
		$ancestors = get_post_ancestors( $forum_id );

		// If has ancestors, loop through them...
		if ( ! empty( $ancestors ) ) {
			foreach ( (array) $ancestors as $parent_forum_id ) {

				// Only update topic count when an ancestor is not a category.
				if ( ! bbp_is_forum_category( $parent_forum_id ) ) {

					$parent_topic_count = bbp_get_forum_topic_count_hidden( $parent_forum_id, false, true );
					bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_topic_count_hidden', $difference, $parent_topic_count );
				}

				// Update the total topic count.
				$parent_total_topic_count = bbp_get_forum_topic_count_hidden( $parent_forum_id, true, true );
				bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_total_topic_count_hidden', $difference, $parent_total_topic_count );
			}
		}
	}

	$forum_topic_count = bbp_number_not_negative( $total_topic_count + $difference );

	/**
	 * Filters a forum's hidden topic count.
	 *
	 * @since 2.1.0 bbPress (r3826)
	 *
	 * @param int|false $forum_topic_count Forum hidden topic count. False if there is no count change.
	 * @param int $forum_id Forum ID.
	 * @param int $difference Count adjustment. Defaults to 1.
	 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
	 */
	return (int) apply_filters( 'bbp_bump_forum_topic_count_hidden', $forum_topic_count, $forum_id, $difference, $update_ancestors );
}

/**
 * Increase the total hidden topic count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_increase_forum_topic_count_hidden( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a topic, get the forum id.
	if ( bbp_is_topic( $forum_id ) ) {
		$topic_id = $forum_id;
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		// Update inverse based on item status
		if ( bbp_is_topic_public( $topic_id ) ) {
			bbp_increase_forum_topic_count( $forum_id );
			return;
		}
	}

	// Bump up
	bbp_bump_forum_topic_count_hidden( $forum_id );
}

/**
 * Decrease the total hidden topic count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_decrease_forum_topic_count_hidden( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a topic, get the forum id.
	if ( bbp_is_topic( $forum_id ) ) {
		$topic_id = $forum_id;
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		// Update inverse based on item status
		if ( bbp_is_topic_public( $topic_id ) ) {
			bbp_decrease_forum_topic_count( $forum_id );
			return;
		}
	}

	// Bump down
	bbp_bump_forum_topic_count_hidden( $forum_id, -1 );
}

/**
 * Bump the reply count of a forum.
 *
 * @since 2.1.0 bbPress (r3826)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int  $forum_id         Forum ID.
 * @param int|false $difference  Count adjustment, or false for no change. Defaults to 1.
 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
 *
 * @return int|false Forum reply count. False if there is no count change.
 */
function bbp_bump_forum_reply_count( $forum_id = 0, $difference = 1, $update_ancestors = true ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get some counts
	$forum_id          = bbp_get_forum_id( $forum_id );
	$reply_count       = bbp_get_forum_reply_count( $forum_id, false, true );
	$total_reply_count = bbp_get_forum_reply_count( $forum_id, true,  true );
	$difference        = (int) $difference;

	// Update this forum id
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_reply_count',       $difference, $reply_count       );
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_total_reply_count', $difference, $total_reply_count );

	// Check for ancestors
	if ( true === $update_ancestors ) {

		// Get post ancestors
		$ancestors = get_post_ancestors( $forum_id );

		// If has ancestors, loop through them...
		if ( ! empty( $ancestors ) ) {
			foreach ( (array) $ancestors as $parent_forum_id ) {

				// Only update reply count when an ancestor is not a category.
				if ( ! bbp_is_forum_category( $parent_forum_id ) ) {

					$parent_reply_count = bbp_get_forum_reply_count( $parent_forum_id, false, true );
					bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_reply_count', $difference, $parent_reply_count );
				}

				// Update the total reply count.
				$parent_total_reply_count = bbp_get_forum_reply_count( $parent_forum_id, true,  true );
				bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_total_reply_count', $difference, $parent_total_reply_count );
			}
		}
	}

	$forum_reply_count = bbp_number_not_negative( $total_reply_count + $difference );

	/**
	 * Filters a forum's reply count.
	 *
	 * @since 2.1.0 bbPress (r3826)
	 *
	 * @param int|false $forum_reply_count Forum reply count. False if there is no count change.
	 * @param int $forum_id Forum ID.
	 * @param int|false $difference Count adjustment, or false for no change. Defaults to 1.
	 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
	 */
	return (int) apply_filters( 'bbp_bump_forum_reply_count', $forum_reply_count, $forum_id, $difference, $update_ancestors );
}

/**
 * Bump the hidden reply count of a forum.
 *
 * @since 2.6.0 bbPress (r6923)
 * @since 2.6.17 bbPress (r7467) Use atomic metadata writes and non-negative counts.
 *
 * @param int  $forum_id         Forum ID.
 * @param int|false $difference  Count adjustment, or false for no change. Defaults to 1.
 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
 *
 * @return int|false Forum hidden reply count. False if there is no count change.
 */
function bbp_bump_forum_reply_count_hidden( $forum_id = 0, $difference = 1, $update_ancestors = true ) {

	// Bail if no bump
	if ( empty( $difference ) ) {
		return false;
	}

	// Get some counts
	$forum_id          = bbp_get_forum_id( $forum_id );
	$reply_count       = bbp_get_forum_reply_count_hidden( $forum_id, false, true );
	$total_reply_count = bbp_get_forum_reply_count_hidden( $forum_id, true,  true );
	$difference        = (int) $difference;

	// Update this forum id
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_reply_count_hidden',       $difference, $reply_count       );
	bbp_bump_count_meta( 'post', $forum_id, '_bbp_total_reply_count_hidden', $difference, $total_reply_count );

	// Check for ancestors
	if ( true === $update_ancestors ) {

		// Get post ancestors
		$ancestors = get_post_ancestors( $forum_id );

		// If has ancestors, loop through them...
		if ( ! empty( $ancestors ) ) {
			foreach ( (array) $ancestors as $parent_forum_id ) {

				// Only update reply count when an ancestor is not a category.
				if ( ! bbp_is_forum_category( $parent_forum_id ) ) {

					$parent_reply_count = bbp_get_forum_reply_count_hidden( $parent_forum_id, false, true );
					bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_reply_count_hidden', $difference, $parent_reply_count );
				}

				// Update the total reply count.
				$parent_total_reply_count = bbp_get_forum_reply_count_hidden( $parent_forum_id, true,  true );
				bbp_bump_count_meta( 'post', $parent_forum_id, '_bbp_total_reply_count_hidden', $difference, $parent_total_reply_count );
			}
		}
	}

	$forum_reply_count = bbp_number_not_negative( $total_reply_count + $difference );

	/**
	 * Filters a forum's hidden reply count.
	 *
	 * @since 2.6.0 bbPress (r6923)
	 *
	 * @param int|false $forum_reply_count Forum hidden reply count. False if there is no count change.
	 * @param int $forum_id Forum ID.
	 * @param int|false $difference Count adjustment, or false for no change. Defaults to 1.
	 * @param bool $update_ancestors Whether to update ancestor counts. Defaults to true.
	 */
	return (int) apply_filters( 'bbp_bump_forum_reply_count_hidden', $forum_reply_count, $forum_id, $difference, $update_ancestors );
}

/**
 * Bump one total count through a forum's ancestors.
 *
 * This is used after recounting a forum that may be nested as a subforum. The
 * starting forum's total has already been updated, so only its parent forums
 * receive the difference between the old and new totals. The supplied metadata
 * key identifies which total topic or reply count is propagated.
 *
 * Forum hierarchy is stored in `post_parent`, making get_post_ancestors() the
 * canonical, cache-aware way to walk from a subforum toward its root forum.
 * Only parent forums are traversed: topics and replies are never ancestors in
 * a valid forum hierarchy, even when the metadata key stores their totals. The
 * walk stops if a malformed parent relationship leaves the forum post type.
 *
 * @since 2.6.17 bbPress (r7467)
 *
 * @param int    $forum_id   Starting forum ID. Its own count is not changed.
 * @param string $meta_key   Topic or reply total count metadata key.
 * @param int    $difference Amount to add to the stored value.
 * @return bool True when all ancestor counts were updated, false otherwise.
 */
function bbp_bump_forum_ancestor_count( $forum_id = 0, $meta_key = '', $difference = 0 ) {
	$forum_id   = bbp_get_forum_id( $forum_id );
	$difference = (int) $difference;

	// Bail if nothing can change
	if ( empty( $forum_id ) || empty( $meta_key ) || empty( $difference ) ) {
		return false;
	}

	$updated      = true;
	$ancestor_ids = get_post_ancestors( $forum_id );

	// Return if this forum has no ancestors
	if ( empty( $ancestor_ids ) ) {
		return $updated;
	}

	// Update only total counts on ancestor forums
	foreach ( $ancestor_ids as $ancestor_id ) {

		// Stop if malformed data leaves the subforum hierarchy
		if ( ! bbp_is_forum( $ancestor_id ) ) {
			break;
		}

		$count = bbp_parse_int( get_post_meta( $ancestor_id, $meta_key, true ) );

		if ( ! bbp_bump_count_meta( 'post', $ancestor_id, $meta_key, $difference, $count ) ) {
			$updated = false;
		}
	}

	return $updated;
}

/**
 * Increase the total reply count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_increase_forum_reply_count( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a reply, get the forum id.
	if ( bbp_is_reply( $forum_id ) ) {
		$reply_id = $forum_id;
		$forum_id = bbp_get_reply_forum_id( $reply_id );

		// Update inverse based on item status
		if ( ! bbp_is_reply_public( $reply_id ) ) {
			bbp_increase_forum_reply_count_hidden( $forum_id );
			return;
		}
	}

	// Bump up
	bbp_bump_forum_reply_count( $forum_id );
}

/**
 * Decrease the total reply count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_decrease_forum_reply_count( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a reply, get the forum id.
	if ( bbp_is_reply( $forum_id ) ) {
		$reply_id = $forum_id;
		$forum_id = bbp_get_reply_forum_id( $reply_id );

		// Update inverse based on item status
		if ( ! bbp_is_reply_public( $reply_id ) ) {
			bbp_decrease_forum_reply_count_hidden( $forum_id );
			return;
		}
	}

	// Bump down
	bbp_bump_forum_reply_count( $forum_id, -1 );
}

/**
 * Increase the total hidden reply count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6923)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_increase_forum_reply_count_hidden( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a reply, get the forum id.
	if ( bbp_is_reply( $forum_id ) ) {
		$reply_id = $forum_id;
		$forum_id = bbp_get_reply_forum_id( $reply_id );

		// Update inverse based on item status
		if ( bbp_is_reply_public( $reply_id ) ) {
			bbp_increase_forum_reply_count( $forum_id );
			return;
		}
	}

	// Bump up
	bbp_bump_forum_reply_count_hidden( $forum_id );
}

/**
 * Decrease the total hidden reply count of a forum by one.
 *
 * @since 2.6.0 bbPress (r6923)
 *
 * @param int $forum_id The forum id.
 *
 * @return void
 */
function bbp_decrease_forum_reply_count_hidden( $forum_id = 0 ) {

	// Bail early if no id is passed.
	if ( empty( $forum_id ) ) {
		return;
	}

	// If it's a reply, get the forum id.
	if ( bbp_is_reply( $forum_id ) ) {
		$reply_id = $forum_id;
		$forum_id = bbp_get_reply_forum_id( $reply_id );

		// Update inverse based on item status
		if ( bbp_is_reply_public( $reply_id ) ) {
			bbp_decrease_forum_reply_count( $forum_id );
			return;
		}
	}

	// Bump down
	bbp_bump_forum_reply_count_hidden( $forum_id, -1 );
}

/**
 * Update forum reply counts when a topic is approved or unapproved.
 *
 * @since 2.6.0 bbPress (r6036)
 *
 * @param int $topic_id The topic id.
 *
 * @return void
 */
function bbp_approved_unapproved_topic_update_forum_reply_count( $topic_id = 0 ) {

	// Bail early if we don't have a topic id.
	if ( empty( $topic_id ) ) {
		return;
	}

	// Get the topic's replies.
	$count = bbp_get_public_child_count( $topic_id, bbp_get_reply_post_type() );

	// If we're unapproving, set count to negative.
	if ( 'bbp_unapproved_topic' === current_filter() ) {
		$count = -$count;
	}

	// Bump up or down
	bbp_bump_forum_reply_count( bbp_get_topic_forum_id( $topic_id ), $count );
}

/** Forum Updaters ************************************************************/

/**
 * Update the forum last topic id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @param int $topic_id Optional. Topic id.
 * @return int ID of the forum's most recent topic.
 */
function bbp_update_forum_last_topic_id( $forum_id = 0, $topic_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Update a manually supplied topic ID without walking child forums
	if ( ! empty( $topic_id ) ) {
		$topic_id = (int) $topic_id;
		update_post_meta( $forum_id, '_bbp_last_topic_id', $topic_id );

		/**
		 * Filters a forum's latest topic ID before updating it.
		 *
		 * @since 2.0.0 bbPress (r2627)
		 *
		 * @param int $topic_id A forum's latest topic ID before updating it.
		 * @param int $forum_id Forum id.
		 */
		return (int) apply_filters( 'bbp_update_forum_last_topic_id', $topic_id, $forum_id );
	}

	// Track each forum once to avoid cycles and duplicate work
	$stack          = array( $forum_id );
	$visiting       = array( $forum_id => true );
	$processed      = array();
	$children       = array();
	$child_offsets  = array();
	$last_topic_ids = array();

	// Process descendants before their parents without recursive calls
	while ( ! empty( $stack ) ) {
		$current_forum_id = end( $stack );

		if ( ! isset( $children[ $current_forum_id ] ) ) {
			$children[ $current_forum_id ]      = array_values( bbp_forum_query_subforum_ids( $current_forum_id ) );
			$child_offsets[ $current_forum_id ] = 0;
		}

		$next_forum_id = 0;
		$child_count   = count( $children[ $current_forum_id ] );
		while ( $child_offsets[ $current_forum_id ] < $child_count ) {
			$child_id = $children[ $current_forum_id ][ $child_offsets[ $current_forum_id ] ];
			++$child_offsets[ $current_forum_id ];
			$child_id = bbp_get_forum_id( $child_id );

			// Skip completed forums and cycles in the active path
			if ( ! empty( $child_id ) && ! isset( $visiting[ $child_id ] ) && ! isset( $processed[ $child_id ] ) ) {
				$next_forum_id = $child_id;
				break;
			}
		}

		if ( ! empty( $next_forum_id ) ) {
			$visiting[ $next_forum_id ] = true;
			$stack[]                     = $next_forum_id;
			continue;
		}

		$candidate_ids = array();
		foreach ( $children[ $current_forum_id ] as $child_id ) {
			$child_id = bbp_get_forum_id( $child_id );

			if ( isset( $last_topic_ids[ $child_id ] ) ) {
				$candidate_ids[] = $last_topic_ids[ $child_id ];
			}
		}

		// Setup recent topic query vars
		$post_vars = array(
			'post_parent' => $current_forum_id,
			'post_type'   => bbp_get_topic_post_type(),
			'meta_key'    => '_bbp_last_active_time',
			'meta_type'   => 'DATETIME',
			'orderby'     => 'meta_value',
			'numberposts' => 1
		);

		// Get the most recent topic in this forum_id
		$recent_topic = get_posts( $post_vars );
		if ( ! empty( $recent_topic ) ) {
			$candidate_ids[] = $recent_topic[0]->ID;
		}

		// Select the candidate with the newest raw activity timestamp
		$candidate_ids    = bbp_parse_id_list( $candidate_ids );
		$candidate_ids    = array_values( array_filter( $candidate_ids ) );
		$topic_id         = 0;
		$last_active_time = '';
		foreach ( $candidate_ids as $candidate_id ) {
			$candidate_time = get_post_meta( $candidate_id, '_bbp_last_active_time', true );

			if ( empty( $candidate_time ) ) {
				$candidate_time = get_post_field( 'post_date', $candidate_id, 'db' );
			}

			$candidate_time  = bbp_parse_string( $candidate_time );
			$time_comparison = strcmp( $candidate_time, $last_active_time );
			if ( ( $time_comparison > 0 ) || ( ( 0 === $time_comparison ) && ( $candidate_id > $topic_id ) ) ) {
				$topic_id         = $candidate_id;
				$last_active_time = $candidate_time;
			}
		}

		// Update this forum before its parent uses the filtered result
		update_post_meta( $current_forum_id, '_bbp_last_topic_id', $topic_id );

		/** This filter is documented in src/includes/forums/functions.php. */
		$filtered_topic_id                   = apply_filters( 'bbp_update_forum_last_topic_id', $topic_id, $current_forum_id );
		$last_topic_ids[ $current_forum_id ] = bbp_parse_int( $filtered_topic_id );
		$processed[ $current_forum_id ]      = true;

		unset( $visiting[ $current_forum_id ] );
		array_pop( $stack );
	}

	return isset( $last_topic_ids[ $forum_id ] )
		? $last_topic_ids[ $forum_id ]
		: 0;
}

/**
 * Update the forum last reply id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @param int $reply_id Optional. Reply id.
 * @return int ID of the forum's most recent reply.
 */
function bbp_update_forum_last_reply_id( $forum_id = 0, $reply_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Define local variable(s)
	$children_last_reply = array();

	// Do some calculation if not manually set
	if ( empty( $reply_id ) ) {

		// Loop through children and get the most recent reply id
		$children = bbp_forum_query_subforum_ids( $forum_id );
		if ( ! empty( $children ) ) {
			foreach ( $children as $child ) {
				$children_last_reply[] = bbp_update_forum_last_reply_id( $child ); // Recursive
			}
		}

		// Get the most recent topic or reply without loading every topic ID
		$reply_id = bbp_forum_query_last_activity_id( $forum_id );
		if ( false === $reply_id ) {
			$reply_id = get_post_meta( $forum_id, '_bbp_last_reply_id', true );
		}
		if ( ! empty( $children_last_reply ) ) {
			$latest = bbp_forum_query_latest_post_id( array_merge( array( $reply_id ), $children_last_reply ) );
			$reply_id = ( false === $latest )
				? get_post_meta( $forum_id, '_bbp_last_reply_id', true )
				: $latest;
		}
	}

	// Cast as integer in case of empty or string
	$reply_id = bbp_parse_int( $reply_id );

	// Update the last public reply ID
	update_post_meta( $forum_id, '_bbp_last_reply_id', $reply_id );

	/**
	 * Filters the ID of a forum's latest reply.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $reply_id ID of the forum's most recent reply.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_update_forum_last_reply_id', $reply_id, $forum_id );
}

/**
 * Update the forum last active post id.
 *
 * @since 2.0.0 bbPress (r2870)
 *
 * @param int $forum_id Optional. Forum id.
 * @param int $active_id Optional. Active post id.
 * @return int ID of the forum's last active post.
 */
function bbp_update_forum_last_active_id( $forum_id = 0, $active_id = 0 ) {

	$forum_id = bbp_get_forum_id( $forum_id );

	// Define local variable(s)
	$children_last_active = array();

	// Do some calculation if not manually set
	if ( empty( $active_id ) ) {

		// Loop through children and get the last active ID
		$children = bbp_forum_query_subforum_ids( $forum_id );
		if ( ! empty( $children ) ) {
			foreach ( $children as $child ) {
				$children_last_active[] = bbp_update_forum_last_active_id( $child, $active_id );
			}
		}

		// Get the most recent topic or reply without loading every topic ID
		$active_id = bbp_forum_query_last_activity_id( $forum_id );
		if ( false === $active_id ) {
			$active_id = get_post_meta( $forum_id, '_bbp_last_active_id', true );
		}
		if ( ! empty( $children_last_active ) ) {
			$latest = bbp_forum_query_latest_post_id( array_merge( array( $active_id ), $children_last_active ) );
			$active_id = ( false === $latest )
				? get_post_meta( $forum_id, '_bbp_last_active_id', true )
				: $latest;
		}
	}

	// Cast as integer in case of empty or string
	$active_id = bbp_parse_int( $active_id );

	update_post_meta( $forum_id, '_bbp_last_active_id', $active_id );

	/**
	 * Filters the ID of a forum's last active post.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int $active_id ID of the forum's last active post.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_update_forum_last_active_id', $active_id, $forum_id );
}

/**
 * Update the forum's last active date/time (aka freshness).
 *
 * @since 2.0.0 bbPress (r2870)
 *
 * @param int    $forum_id Optional. Topic id.
 * @param string $new_time Optional. New time in mysql format.
 *
 * @return string MySQL timestamp of last active topic or reply.
 */
function bbp_update_forum_last_active_time( $forum_id = 0, $new_time = '' ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Use the last active post's date when one exists
	if ( empty( $new_time ) ) {
		$active_id = bbp_get_forum_last_active_id( $forum_id );
		$new_time  = ! empty( $active_id ) ? get_post_field( 'post_date', $active_id ) : '';
	}

	// Update only if there is a time
	if ( ! empty( $new_time ) ) {
		update_post_meta( $forum_id, '_bbp_last_active_time', $new_time );
	}

	/**
	 * Filters a forum's last active timestamp.
	 *
	 * @since 2.0.0 bbPress (r2831)
	 *
	 * @param string $new_time MySQL timestamp of last active topic or reply.
	 * @param int $forum_id Topic id.
	 */
	return apply_filters( 'bbp_update_forum_last_active', $new_time, $forum_id );
}

/**
 * Update the forum sub-forum count.
 *
 * @since 2.0.0 bbPress (r2627)
 * @since 2.6.17 bbPress (r7453) Count supported forum visibilities from the post hierarchy.
 *
 * @param int      $forum_id Optional. Forum ID.
 * @param int|bool $subforums Optional. Number of subforums, or false to query.
	 * @return int|false Number of subforums, or false on query failure.
 */
function bbp_update_forum_subforum_count( $forum_id = 0, $subforums = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Maybe query for counts
	if ( ! is_int( $subforums ) ) {
		$bbp_db    = bbp_db();
		$post_type = bbp_get_forum_post_type();
		$statuses  = bbp_get_countable_forum_statuses();

		if ( ! empty( $statuses ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
			$sql           = "SELECT COUNT(*) FROM {$bbp_db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ({$placeholders})";
			$query         = $bbp_db->prepare( $sql, array_merge( array( $forum_id, $post_type ), $statuses ) );
			$subforums     = $bbp_db->get_var( $query );

			// Bail if the count query failed
			if ( null === $subforums || ! empty( $bbp_db->last_error ) ) {
				return false;
			}

			$subforums = bbp_number_not_negative( $subforums );
		} else {
			$subforums = 0;
		}
	}

	update_post_meta( $forum_id, '_bbp_forum_subforum_count', $subforums );

	/**
	 * Filters the number of subforums.
	 *
	 * @since 2.0.0 bbPress (r2895)
	 *
	 * @param int|false $subforums Number of subforums, or false on query failure.
	 * @param int $forum_id Forum ID.
	 */
	return (int) apply_filters( 'bbp_update_forum_subforum_count', $subforums, $forum_id );
}

/**
 * Synchronize child-forum metadata after WordPress reparents deleted children.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @param int     $forum_id Deleted forum ID.
 * @param WP_Post|false $forum Deleted forum post object.
 *
 * @return void
 */
function bbp_reparent_forum_subforums( $forum_id = 0, $forum = false ) {
	// Bail if there is no deleted forum object
	if ( ! ( $forum instanceof WP_Post ) ) {
		return;
	}

	$bbp_db    = bbp_db();
	$post_type = bbp_get_forum_post_type();
	$meta_key  = '_bbp_forum_id';
	$sql       = "SELECT posts.ID
		FROM {$bbp_db->posts} AS posts
		INNER JOIN {$bbp_db->postmeta} AS postmeta
			ON posts.ID = postmeta.post_id
			AND postmeta.meta_key = %s
		WHERE posts.post_type = %s
			AND posts.post_parent = %d
			AND postmeta.meta_value = %d";
	$query     = $bbp_db->prepare( $sql, $meta_key, $post_type, $forum->post_parent, $forum_id );

	foreach ( bbp_parse_id_list( $bbp_db->get_col( $query ) ) as $subforum_id ) {
		bbp_update_forum_id( $subforum_id, $forum->post_parent );
	}
}

/**
 * Update a parent forum's subforum count after a child is permanently deleted.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @param int          $forum_id Forum ID.
 * @param WP_Post|bool $forum    Optional. Forum post object.
 * @return int|false Updated subforum count, or false if there is no parent.
 */
function bbp_update_parent_forum_subforum_count( $forum_id = 0, $forum = false ) {
	$forum = ( $forum instanceof WP_Post )
		? $forum
		: get_post( $forum_id );

	// Bail if the forum has no parent
	if ( empty( $forum ) || empty( $forum->post_parent ) ) {
		return false;
	}

	return bbp_update_forum_subforum_count( $forum->post_parent );
}

/**
 * Update a parent forum's subforum count after a child changes count status.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post|false $forum Forum post object.
 * @return int|false Updated subforum count, or false when no update is needed.
 */
function bbp_update_forum_subforum_count_on_transition_post_status( $new_status = '', $old_status = '', $forum = false ) {

	// Bail if this is not a child forum
	if ( ! ( $forum instanceof WP_Post ) || ( bbp_get_forum_post_type() !== $forum->post_type ) || empty( $forum->post_parent ) ) {
		return false;
	}

	$statuses    = bbp_get_countable_forum_statuses();
	$was_counted = in_array( $old_status, $statuses, true );
	$is_counted  = in_array( $new_status, $statuses, true );

	// Bail if subforum count membership did not change
	if ( $was_counted === $is_counted ) {
		return false;
	}

	return bbp_update_forum_subforum_count( $forum->post_parent );
}

/**
 * Update subforum counts after a forum changes parent or post type.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @param int     $forum_id     Forum ID.
 * @param WP_Post|false $forum_after  Forum object following the update.
 * @param WP_Post|false $forum_before Forum object before the update.
 * @return false|null False when no recount is needed, otherwise null.
 */
function bbp_update_forum_subforum_counts_on_post_updated( $forum_id = 0, $forum_after = false, $forum_before = false ) {
	// Bail if the forum update has no complete object pair
	if ( ! ( $forum_after instanceof WP_Post ) || ! ( $forum_before instanceof WP_Post ) ) {
		return false;
	}

	$post_type    = bbp_get_forum_post_type();
	$parent_moved = ( $forum_after->post_parent !== $forum_before->post_parent );

	// Bail if forum hierarchy membership did not change
	if ( ! $parent_moved && ( $forum_after->post_type === $forum_before->post_type ) ) {
		return false;
	}

	// Synchronize parent metadata when the updated post remains a forum
	if ( ( $post_type === $forum_after->post_type ) && ( $parent_moved || ( $post_type !== $forum_before->post_type ) ) ) {
		bbp_update_forum_id( $forum_id, $forum_after->post_parent );
	}

	$statuses    = bbp_get_countable_forum_statuses();
	$was_counted = ( $post_type === $forum_before->post_type ) && in_array( $forum_before->post_status, $statuses, true );
	$is_counted  = ( $post_type === $forum_after->post_type ) && in_array( $forum_after->post_status, $statuses, true );

	// Include the previous parent when it formerly contained this subforum
	$parent_ids = $was_counted
		? array( $forum_before->post_parent )
		: array();

	// Include the new parent when it now contains this subforum
	if ( $is_counted ) {
		$parent_ids[] = $forum_after->post_parent;
	}

	// Recount each affected parent once
	foreach ( array_filter( array_unique( $parent_ids ) ) as $parent_id ) {
		bbp_update_forum_subforum_count( $parent_id );
	}

	return null;
}

/**
 * Adjust the total topic count of a forum.
 *
 * @since 2.0.0 bbPress (r2464)
 * @since 2.6.17 bbPress (r7467) Optionally update ancestor forum totals.
 *
 * @param int  $forum_id         Forum or topic ID. Topics resolve to their parent forum.
 * @param bool $update_ancestors Whether to update ancestor totals.
 * @return int Forum topic count.
 */
function bbp_update_forum_topic_count( $forum_id = 0, $update_ancestors = false ) {
	$forum_id             = bbp_get_forum_id( $forum_id );
	$old_total_topics     = ( true === $update_ancestors )
		? bbp_parse_int( get_post_meta( $forum_id, '_bbp_total_topic_count', true ) )
		: 0;
	$children_topic_count = 0;
	$total_topics         = 0;

	// Loop through subforums and add together forum topic counts
	$children = bbp_forum_query_subforum_ids( $forum_id );
	if ( ! empty( $children ) ) {
		foreach ( $children as $child ) {
			$children_topic_count += bbp_update_forum_topic_count( $child ); // Recursive
		}
	}

	// Get total topics for this forum
	$topics = bbp_get_public_child_count( $forum_id, bbp_get_topic_post_type() );

	// Calculate total topics in this forum
	$total_topics = (int) ( $topics + $children_topic_count );

	// Update the count
	update_post_meta( $forum_id, '_bbp_topic_count',       $topics       );
	update_post_meta( $forum_id, '_bbp_total_topic_count', $total_topics );

	// Update ancestor total counts by the persisted difference
	if ( true === $update_ancestors ) {
		bbp_bump_forum_ancestor_count( $forum_id, '_bbp_total_topic_count', $total_topics - $old_total_topics );
	}

	/**
	 * Filters the forum topic count.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 *
	 * @param int $total_topics Forum topic count.
	 * @param int $forum_id Forum or topic ID. Topics resolve to their parent forum.
	 */
	return (int) apply_filters( 'bbp_update_forum_topic_count', $total_topics, $forum_id );
}

/**
 * Adjust the total hidden topic count of a forum (hidden includes trashed,
 * spammed and pending topics).
 *
 * @since 2.0.0 bbPress (r3349)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 * @since 2.6.17 bbPress (r7467) Optionally update ancestor forum totals.
 * @since 2.6.20 bbPress (r8016) Use an unfiltered structural topic lookup.
 *
 * @param int       $forum_id         Forum or topic ID.
 * @param int|false $topic_count       Explicit hidden topic count, or false to calculate it.
 * @param bool      $update_ancestors Whether to update ancestor totals.
 *
 * @return int Forum hidden topic count.
 */
function bbp_update_forum_topic_count_hidden( $forum_id = 0, $topic_count = false, $update_ancestors = false ) {

	// If topic_id was passed as $forum_id, then get its forum
	if ( bbp_is_topic( $forum_id ) ) {
		$topic_id = bbp_get_topic_id( $forum_id );
		$forum_id = bbp_get_topic_forum_id( $topic_id );

	// $forum_id is not a topic_id, so validate and proceed
	} else {
		$forum_id = bbp_get_forum_id( $forum_id );
	}

	$children_topic_count = 0;
	$total_topics         = 0;
	$old_total_topics     = ( true === $update_ancestors )
		? bbp_parse_int( get_post_meta( $forum_id, '_bbp_total_topic_count_hidden', true ) )
		: 0;

	// Can't update what isn't there
	if ( ! empty( $forum_id ) ) {

		// Loop through children and add together hidden topic counts
		$children = bbp_forum_query_subforum_ids( $forum_id );
		if ( ! empty( $children ) ) {
			foreach ( (array) $children as $child ) {
				bbp_update_forum_topic_count_hidden( $child );
				$children_topic_count += bbp_get_forum_topic_count_hidden( $child, true, true );
			}
		}

		// Get topics of forum
		if ( ! is_int( $topic_count ) ) {
			$topic_count = count(
				bbp_get_child_ids_by_status(
					$forum_id,
					bbp_get_topic_post_type(),
					bbp_get_non_public_topic_statuses()
				)
			);
		}

		$topic_count  = (int) $topic_count;
		$total_topics = (int) ( $topic_count + $children_topic_count );

		// Update the counts
		update_post_meta( $forum_id, '_bbp_topic_count_hidden',       $topic_count  );
		update_post_meta( $forum_id, '_bbp_total_topic_count_hidden', $total_topics );

		// Update ancestor total counts by the persisted difference
		if ( true === $update_ancestors ) {
			bbp_bump_forum_ancestor_count( $forum_id, '_bbp_total_topic_count_hidden', $total_topics - $old_total_topics );
		}
	}

	/**
	 * Filters the forum hidden topic count.
	 *
	 * @since 2.0.0 bbPress (r3349)
	 *
	 * @param int|false $topic_count Forum hidden topic count, or false when unavailable.
	 * @param int $forum_id Forum or topic ID.
	 */
	return (int) apply_filters( 'bbp_update_forum_topic_count_hidden', $topic_count, $forum_id );
}

/**
 * Adjust the total reply count of a forum.
 *
 * @since 2.0.0 bbPress (r2615)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects.
 * @since 2.6.17 bbPress (r7467) Count replies only when their parent topics are public.
 * @since 2.6.17 bbPress (r7467) Optionally update ancestor forum totals.
 *
 * @param int  $forum_id Optional. Forum id or topic id. It is checked whether it
 *                       is a topic or a forum. If it's a topic, its parent,
 *                       i.e. the forum is automatically retrieved.
 * @param bool $update_ancestors Optional. Whether to update ancestor totals.
 *
 * @return int Forum reply count.
 */
function bbp_update_forum_reply_count( $forum_id = 0, $update_ancestors = false ) {

	$forum_id             = bbp_get_forum_id( $forum_id );
	$old_total_replies    = ( true === $update_ancestors )
		? bbp_parse_int( get_post_meta( $forum_id, '_bbp_total_reply_count', true ) )
		: 0;
	$children_reply_count = 0;

	// Loop through children and add together forum reply counts
	$children = bbp_forum_query_subforum_ids( $forum_id );
	if ( ! empty( $children ) ) {
		foreach ( (array) $children as $child ) {
			$children_reply_count += bbp_update_forum_reply_count( $child );
		}
	}

	// Don't count replies if the forum is a category
	if ( bbp_is_forum_category( $forum_id ) ) {
		$reply_count = 0;

	// Count public replies whose parent topics are also public
	} else {
		$bbp_db         = bbp_db();
		$reply_statuses = bbp_get_public_reply_statuses();
		$topic_statuses = bbp_get_public_topic_statuses();

		if ( empty( $reply_statuses ) || empty( $topic_statuses ) ) {
			$reply_count = 0;
		} else {
			$reply_placeholders = implode( ', ', array_fill( 0, count( $reply_statuses ), '%s' ) );
			$topic_placeholders = implode( ', ', array_fill( 0, count( $topic_statuses ), '%s' ) );
			$sql                = "SELECT COUNT(*) FROM {$bbp_db->posts} AS replies
				INNER JOIN {$bbp_db->posts} AS topics ON replies.post_parent = topics.ID
				WHERE topics.post_parent = %d
					AND topics.post_type = %s
					AND topics.post_status IN ({$topic_placeholders})
					AND replies.post_type = %s
					AND replies.post_status IN ({$reply_placeholders})";
			$query              = $bbp_db->prepare(
				$sql,
				array_merge(
					array( $forum_id, bbp_get_topic_post_type() ),
					$topic_statuses,
					array( bbp_get_reply_post_type() ),
					$reply_statuses
				)
			);
			$queried = is_string( $query ) && '' !== $query
				? $bbp_db->query( $query )
				: false;
			$reply_count = false === $queried ? null : $bbp_db->get_var();
			if ( null === $reply_count || ! empty( $bbp_db->last_error ) ) {
				$reply_count = null;
			} else {
				$reply_count = bbp_number_not_negative( $reply_count );
			}
		}
	}

	if ( null === $reply_count ) {
		// Keep the saved total when the count query fails.
		$total_replies = bbp_number_not_negative( bbp_parse_int( get_post_meta( $forum_id, '_bbp_total_reply_count', true ) ) );
	} else {
		// Calculate total replies in this forum
		$total_replies = (int) ( $reply_count + $children_reply_count );

		// Update the counts
		update_post_meta( $forum_id, '_bbp_reply_count',       $reply_count   );
		update_post_meta( $forum_id, '_bbp_total_reply_count', $total_replies );

		// Update ancestor total counts by the persisted difference
		if ( true === $update_ancestors ) {
			bbp_bump_forum_ancestor_count( $forum_id, '_bbp_total_reply_count', $total_replies - $old_total_replies );
		}
	}

	/**
	 * Filters the forum reply count.
	 *
	 * @since 2.0.0 bbPress (r2615)
	 *
	 * @param int $total_replies Forum reply count.
	 * @param int $forum_id Forum id or topic id. It is checked whether it is a topic or a forum. If it's a topic, its parent, i.e. the forum is automatically retrieved.
	 */
	return (int) apply_filters( 'bbp_update_forum_reply_count', $total_replies, $forum_id );
}

/**
 * Adjust the total hidden reply count of a forum.
 *
 * @since 2.6.0 bbPress (r6923)
 * @since 2.6.17 bbPress (r7467) Optionally update ancestor forum totals.
 *
 * @param int  $forum_id Optional. Forum id or topic id. It is checked whether it
 *                       is a topic or a forum. If it's a topic, its parent,
 *                       i.e. the forum is automatically retrieved.
 * @param bool $update_ancestors Optional. Whether to update ancestor totals.
 *
 * @return int Forum reply count.
 */
function bbp_update_forum_reply_count_hidden( $forum_id = 0, $update_ancestors = false ) {

	$forum_id             = bbp_get_forum_id( $forum_id );
	$old_total_replies    = ( true === $update_ancestors )
		? bbp_parse_int( get_post_meta( $forum_id, '_bbp_total_reply_count_hidden', true ) )
		: 0;
	$children_reply_count = 0;

	// Loop through children and add together forum reply counts
	$children = bbp_forum_query_subforum_ids( $forum_id );
	if ( ! empty( $children ) ) {
		foreach ( (array) $children as $child ) {
			$children_reply_count += bbp_update_forum_reply_count_hidden( $child );
		}
	}

	// Don't count replies if the forum is a category
	$reply_count = ! bbp_is_forum_category( $forum_id )
		? bbp_get_non_public_child_count( $forum_id, bbp_get_reply_post_type() )
		: 0;

	// Calculate total replies in this forum
	$total_replies = (int) ( $reply_count + $children_reply_count );

	// Update the counts
	update_post_meta( $forum_id, '_bbp_reply_count_hidden',       $reply_count   );
	update_post_meta( $forum_id, '_bbp_total_reply_count_hidden', $total_replies );

	// Update ancestor total counts by the persisted difference
	if ( true === $update_ancestors ) {
		bbp_bump_forum_ancestor_count( $forum_id, '_bbp_total_reply_count_hidden', $total_replies - $old_total_replies );
	}

	/**
	 * Filters a forum's hidden reply count.
	 *
	 * @since 2.6.0 bbPress (r6923)
	 *
	 * @param int $total_replies Forum reply count.
	 * @param int $forum_id Forum id or topic id. It is checked whether it is a topic or a forum. If it's a topic, its parent, i.e. the forum is automatically retrieved.
	 */
	return (int) apply_filters( 'bbp_update_forum_reply_count_hidden', $total_replies, $forum_id );
}

/**
 * Updates the counts of a forum.
 *
 * This calls a few internal functions that all run manual queries against the
 * database to get their results. As such, this function can be costly to run
 * but is necessary to keep everything accurate.
 *
 * @since 2.0.0 bbPress (r2907)
 * @since 2.6.22 bbPress (r8369) Added the explicit recount argument.
 *
 * @param array<array-key, mixed> $args Forum ID, latest topic/reply/activity values, and recount flag.
 *
 * @return void
 */
function bbp_update_forum( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'forum_id'           => 0,
			'post_parent'        => 0,
			'last_topic_id'      => 0,
			'last_reply_id'      => 0,
			'last_active_id'     => 0,
			'last_active_time'   => 0,
			'last_active_status' => bbp_get_public_status_id(),
			'recount'            => false
		),
		'update_forum'
	);

	$r['forum_id']       = bbp_parse_int( $r['forum_id'] );
	$r['post_parent']    = bbp_parse_int( $r['post_parent'] );
	$r['last_topic_id']  = bbp_parse_int( $r['last_topic_id'] );
	$r['last_reply_id']  = bbp_parse_int( $r['last_reply_id'] );
	$r['last_active_id'] = bbp_parse_int( $r['last_active_id'] );

	// Update the forum parent
	bbp_update_forum_id( $r['forum_id'], $r['post_parent'] );

	// Last topic and reply ID's
	bbp_update_forum_last_topic_id( $r['forum_id'], $r['last_topic_id'] );
	bbp_update_forum_last_reply_id( $r['forum_id'], $r['last_reply_id'] );

	// Active dance
	$r['last_active_id'] = bbp_update_forum_last_active_id( $r['forum_id'], $r['last_active_id'] );

	// If no active time was passed, get it from the last_active_id
	if ( empty( $r['last_active_time'] ) ) {
		$r['last_active_time'] = ! empty( $r['last_active_id'] )
			? get_post_field( 'post_date', $r['last_active_id'] )
			: '';
	}

	if ( bbp_get_public_status_id() === $r['last_active_status'] ) {
		$last_active_time = bbp_get_string_arg( $r, 'last_active_time' );
		bbp_update_forum_last_active_time( $r['forum_id'], $last_active_time );
	}

	// Subforum counts are updated on bbp_transition_post_status,
	// bbp_post_updated, and bbp_deleted_forum.

	// Recount after topic deletion or when a bulk caller requests one final refresh
	if ( ( true === $r['recount'] ) || in_array( current_filter(), array( 'bbp_deleted_topic', 'save_post' ), true ) ) {
		bbp_update_forum_reply_count(        $r['forum_id'] );
		bbp_update_forum_topic_count(        $r['forum_id'] );
		bbp_update_forum_topic_count_hidden( $r['forum_id'] );
		bbp_update_forum_reply_count_hidden( $r['forum_id'] );
	}

	// Update parent forums
	bbp_update_forum_walker( $r );

	// Bump the custom query cache
	wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );
}

/**
 * Walk up the forum hierarchy and update parent forums.
 *
 * @since 2.6.17 bbPress (r7455)
 *
 * @param array<array-key, mixed> $args Parsed arguments from bbp_update_forum().
 * @return false|null False if there is no parent forum, otherwise null.
 */
function bbp_update_forum_walker( $args = array() ) {

	// Bail if this forum has no parent
	if ( empty( $args['post_parent'] ) ) {
		return false;
	}

	// Update the parent and continue walking
	$args['forum_id'] = bbp_get_forum_id( $args['post_parent'] );

	// Bail if the parent is not a forum
	if ( empty( $args['forum_id'] ) ) {
		return false;
	}

	$args['post_parent'] = get_post_field( 'post_parent', $args['forum_id'] );

	bbp_update_forum( $args );

	return null;
}

/** Helpers *******************************************************************/

/**
 * Return an associative array of available topic statuses.
 *
 * Developers note: these statuses are actually stored as meta data, and
 * Visibilities are stored in post_status.
 *
 * @since 2.4.0 bbPress (r5060)
 *
 * @param int $forum_id Optional. Forum id.
 *
 * @return array<string, string>
 */
function bbp_get_forum_statuses( $forum_id = 0 ) {

	/**
	 * Filters the available forum statuses.
	 *
	 * @since 2.4.0 bbPress (r5060)
	 *
	 * @param array<string, string> $value The available forum statuses.
	 * @param int $forum_id Forum id.
	 */
	return (array) apply_filters(
		'bbp_get_forum_statuses',
		array(
			'open'   => _x( 'Open',    'Open the forum',  'bbpress' ),
			'closed' => _x( 'Closed',  'Close the forum', 'bbpress' )
		),
		$forum_id
	);
}

/**
 * Return an associative array of forum type.
 *
 * @since 2.4.0 bbPress (r5060)
 *
 * @param int $forum_id Optional. Forum id.
 *
 * @return array<string, string>
 */
function bbp_get_forum_types( $forum_id = 0 ) {

	/**
	 * Filters the available forum types.
	 *
	 * @since 2.4.0 bbPress (r5060)
	 *
	 * @param array<string, string> $value The available forum types.
	 * @param int $forum_id Forum id.
	 */
	return (array) apply_filters(
		'bbp_get_forum_types',
		array(
			'forum'    => _x( 'Forum',    'Forum accepts new topics', 'bbpress' ),
			'category' => _x( 'Category', 'Forum is a category',      'bbpress' )
		),
		$forum_id
	);
}

/**
 * Return an associative array of forum visibility
 *
 * Developers note: these visibilities are actually stored in post_status, and
 * Statuses are stored in meta data.
 *
 * @since 2.4.0 bbPress (r5060)
 *
 * @param int $forum_id Optional. Forum id.
 *
 * @return array<string, string>
 */
function bbp_get_forum_visibilities( $forum_id = 0 ) {

	/**
	 * Filters the available forum visibility values.
	 *
	 * @since 2.4.0 bbPress (r5060)
	 *
	 * @param array<string, string> $value The available forum visibility values.
	 * @param int $forum_id Forum id.
	 */
	return (array) apply_filters(
		'bbp_get_forum_visibilities',
		array(
			bbp_get_public_status_id()  => _x( 'Public',  'Make forum public',  'bbpress' ),
			bbp_get_private_status_id() => _x( 'Private', 'Make forum private', 'bbpress' ),
			bbp_get_hidden_status_id()  => _x( 'Hidden',  'Make forum hidden',  'bbpress' )
		),
		$forum_id
	);
}

/**
 * Return the forum visibility IDs.
 *
 * Forum visibilities are stored as post status strings. This helper returns
 * the keys from bbp_get_forum_visibilities() without their labels.
 *
 * @since 2.6.22 bbPress (r8269)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string[] Forum visibility IDs.
 */
function bbp_get_forum_visibility_ids( $forum_id = 0 ) {
	return bbp_get_string_array_values( array_keys( bbp_get_forum_visibilities( $forum_id ) ) );
}

/**
 * Return array of public forum statuses.
 *
 * @since 2.6.0 bbPress (r6922)
 *
 * @return array<array-key, string>
 */
function bbp_get_public_forum_statuses() {
	$statuses = array(
		bbp_get_public_status_id()
	);

	/**
	 * Filters the array of public forum statuses.
	 *
	 * @since 2.6.0 bbPress (r6922)
	 *
	 * @param array<array-key, string> $statuses The array of public forum statuses.
	 */
	return (array) apply_filters( 'bbp_get_public_forum_statuses', $statuses );
}

/**
 * Return array of non-public forum statuses.
 *
 * @since 2.6.0 bbPress (r6922)
 *
 * @return array<array-key, string>
 */
function bbp_get_non_public_forum_statuses() {
	$statuses = array(
		bbp_get_private_status_id(),
		bbp_get_hidden_status_id()
	);

	/**
	 * Filters the array of non-public forum statuses.
	 *
	 * @since 2.6.0 bbPress (r6922)
	 *
	 * @param array<array-key, string> $statuses The array of non-public forum statuses.
	 */
	return (array) apply_filters( 'bbp_get_non_public_forum_statuses', $statuses );
}

/**
 * Return forum statuses included in forum and subforum counts.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @return array<array-key, string>
 */
function bbp_get_countable_forum_statuses() {
	$statuses = array_values( array_unique( array_merge( bbp_get_public_forum_statuses(), bbp_get_non_public_forum_statuses() ) ) );

	/**
	 * Filters the forum statuses included in forum and subforum counts.
	 *
	 * @since 2.6.16 bbPress (r7453)
	 *
	 * @param array<array-key, string> $statuses The forum statuses included in forum and subforum counts.
	 */
	return (array) apply_filters( 'bbp_get_countable_forum_statuses', $statuses );
}

/** Queries *******************************************************************/

/**
 * Returns the hidden forum ids.
 *
 * Only hidden forum ids are returned. Public and private ids are not.
 *
 * @since 2.0.0 bbPress (r3008)
 *
 * @return int[] Hidden forum IDs, or an empty array.
 */
function bbp_get_hidden_forum_ids() {
	$forum_ids = get_option( '_bbp_hidden_forums', array() );
	$forum_ids = ! empty( $forum_ids )
		? bbp_parse_id_list( $forum_ids )
		: array();

	/**
	 * Filters the hidden forum ids.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param int[] $forum_ids Hidden forum IDs, or an empty array.
	 */
	$filtered_ids = apply_filters( 'bbp_get_hidden_forum_ids', $forum_ids );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Returns the private forum ids.
 *
 * Only private forum ids are returned. Public and hidden ids are not.
 *
 * @since 2.0.0 bbPress (r3008)
 *
 * @return int[] Private forum IDs, or an empty array.
 */
function bbp_get_private_forum_ids() {
	$forum_ids = get_option( '_bbp_private_forums', array() );
	$forum_ids = ! empty( $forum_ids )
		? bbp_parse_id_list( $forum_ids )
		: array();

	/**
	 * Filters the private forum ids.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param int[] $forum_ids Private forum IDs, or an empty array.
	 */
	$filtered_ids = apply_filters( 'bbp_get_private_forum_ids', $forum_ids );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Return password-protected forum IDs and all of their descendants.
 *
 * @since 2.6.21 bbPress (r8133)
 *
 * @return int[] Password-protected forum IDs and descendant forum IDs.
 */
function bbp_get_password_protected_forum_ids() {
	$last_changed = wp_cache_get_last_changed( 'bbpress_posts' );
	$cache_key    = 'bbp_password_protected_forum_ids:' . $last_changed;
	$forum_ids    = wp_cache_get( $cache_key, 'bbpress_posts' );

	if ( false === $forum_ids ) {
		// Length checks preserve whitespace-only passwords with padded collations.
		$bbp_db    = bbp_db();
		$query     = $bbp_db->prepare(
			"SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s AND CHAR_LENGTH( post_password ) > 0",
			bbp_get_forum_post_type()
		);
		$forum_ids = bbp_parse_id_list( $bbp_db->get_col( $query ) );

		if ( ! empty( $forum_ids ) ) {
			$forum_ids = bbp_forum_query_all_descendant_ids( $forum_ids );
		}

		if ( empty( $bbp_db->last_error ) ) {
			wp_cache_set( $cache_key, $forum_ids, 'bbpress_posts' );
		}
	}

	/**
	 * Filters the IDs of password-protected forums and their descendants.
	 *
	 * @since 2.6.21 bbPress (r8132)
	 *
	 * @param int[] $forum_ids The IDs of password-protected forums and their descendants.
	 */
	$forum_ids = bbp_parse_id_list( $forum_ids );

	$filtered_ids = apply_filters( 'bbp_get_password_protected_forum_ids', $forum_ids );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Return forum IDs whose statuses have no explicit visibility handling.
 *
 * WordPress queries only recognize registered post statuses, but forum status
 * values can contain arbitrary strings. Statuses that are not explicitly
 * public, private, or hidden are treated like hidden forums.
 *
 * @since 2.6.22 bbPress (r8269)
 *
 * @return int[] Forum IDs.
 */
function bbp_get_unclassified_forum_ids() {
	/*
	 * Countable statuses are a separate extension point. Only visibilities with
	 * explicit handling belong in this access-control list.
	 */
	$statuses = bbp_get_string_array_values(
		array_merge(
			bbp_get_public_forum_statuses(),
			array(
				bbp_get_private_status_id(),
				bbp_get_hidden_status_id()
			)
		)
	);
	$last_changed = wp_cache_get_last_changed( 'bbpress_posts' );
	$cache_key    = 'bbp_unclassified_forum_ids:' . md5( serialize( $statuses ) ) . ':' . $last_changed;
	$forum_ids    = wp_cache_get( $cache_key, 'bbpress_posts' );

	if ( false === $forum_ids ) {
		$bbp_db = bbp_db();

		if ( empty( $statuses ) ) {
			$query = $bbp_db->prepare(
				"SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s",
				bbp_get_forum_post_type()
			);
		} else {
			$placeholders = implode( ', ', array_fill( 0, count( $statuses ), 'CAST( %s AS BINARY )' ) );
			$query        = $bbp_db->prepare(
				"SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s AND CAST( post_status AS BINARY ) NOT IN ({$placeholders})",
				array_merge( array( bbp_get_forum_post_type() ), $statuses )
			);
		}

		$forum_ids = bbp_parse_id_list( $bbp_db->get_col( $query ) );

		if ( empty( $bbp_db->last_error ) ) {
			wp_cache_set( $cache_key, $forum_ids, 'bbpress_posts' );
		}
	}

	/**
	 * Filters forum IDs without a recognized visibility.
	 *
	 * @since 2.6.22 bbPress (r8268)
	 *
	 * @param int[] $forum_ids Forum IDs without a recognized visibility.
	 */
	$forum_ids = bbp_parse_id_list( $forum_ids );

	$filtered_ids = apply_filters( 'bbp_get_unclassified_forum_ids', $forum_ids );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Returns the forum IDs that should be excluded from various views & queries,
 * based on the current user's capabilities.
 *
 * @since 2.6.0 bbPress (r6426)
 * @since 2.6.22 bbPress (r8269) Treat unclassified forum statuses like hidden forums.
 *
 * @return array<array-key, int> Forum IDs to exclude, or an empty array.
 */
function bbp_get_excluded_forum_ids() {

	// Private forums
	$private = ! current_user_can( 'read_private_forums' )
		? bbp_get_private_forum_ids()
		: array();

	// Hidden forums
	$hidden = ! current_user_can( 'read_hidden_forums' )
		? bbp_get_hidden_forum_ids()
		: array();

	// Unclassified forum visibilities use the hidden-forum capability.
	$unclassified = ! current_user_can( 'read_hidden_forums' )
		? bbp_get_unclassified_forum_ids()
		: array();

	// Merge excluded forums together, and remove any empties.
	$forum_ids = ( ! empty( $private ) || ! empty( $hidden ) || ! empty( $unclassified ) )
		? array_filter( bbp_parse_id_list( array_merge( $private, $hidden, $unclassified ) ) )
		: array();

	// Include every descendant, even below a forum with a non-countable status.
	if ( ! empty( $forum_ids ) ) {
		$forum_ids = bbp_forum_query_all_descendant_ids( $forum_ids );
	}

	// Normalize forum IDs after adding descendants
	$forum_ids = bbp_parse_id_list( $forum_ids );

	/**
	 * Filters the forum IDs excluded from queries and views.
	 *
	 * @since 2.6.0 bbPress (r6426)
	 *
	 * @param array<array-key, int> $forum_ids Forum IDs to exclude, or an empty array.
	 * @param array<array-key, int> $private Private forum IDs.
	 * @param array<array-key, int> $hidden Hidden forum IDs.
	 * @param array<array-key, int> $unclassified Unclassified forum IDs.
	 */
	$filtered_ids = apply_filters( 'bbp_get_excluded_forum_ids', $forum_ids, $private, $hidden, $unclassified );

	return bbp_parse_filtered_id_list( $forum_ids, $filtered_ids );
}

/**
 * Return all direct child forum IDs for visibility checks.
 *
 * A non-countable forum can still have public descendants. Traversing only
 * countable children would expose those descendants in public queries.
 *
 * @since 2.6.19 bbPress (r7693)
 *
 * @param int $forum_id Parent forum ID.
 * @return int[] Child forum IDs.
 */
function bbp_forum_query_all_subforum_ids( $forum_id ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) ) {
		return array();
	}

	$key        = md5( serialize( array( $forum_id, bbp_get_forum_post_type(), 'all' ) ) );
	$cache_key  = "bbp_child_ids:{$key}:" . wp_cache_get_last_changed( 'bbpress_posts' );
	$forum_ids  = wp_cache_get( $cache_key, 'bbpress_posts' );

	if ( false === $forum_ids ) {
		$bbp_db    = bbp_db();
		$query     = $bbp_db->prepare(
			"SELECT ID FROM {$bbp_db->posts} WHERE post_parent = %d AND post_type = %s ORDER BY ID DESC",
			$forum_id,
			bbp_get_forum_post_type()
		);
		$forum_ids = (array) $bbp_db->get_col( $query );

		if ( empty( $bbp_db->last_error ) ) {
			wp_cache_set( $cache_key, $forum_ids, 'bbpress_posts' );
		}
	}

	return bbp_parse_id_list( $forum_ids );
}

/**
 * Return a set of forum IDs and all descendants using batched child lookups.
 *
 * @since 2.6.20 bbPress (r7833)
 *
 * @param int[] $forum_ids Starting forum IDs.
 * @return int[] Starting IDs and descendant IDs.
 */
function bbp_forum_query_all_descendant_ids( $forum_ids ) {
	$forum_ids = bbp_parse_id_list( $forum_ids );
	$cache_key = 'bbp_descendant_ids:' . md5( serialize( $forum_ids ) ) . ':' . wp_cache_get_last_changed( 'bbpress_posts' );
	$cached    = wp_cache_get( $cache_key, 'bbpress_posts' );

	if ( false !== $cached ) {
		return bbp_parse_id_list( $cached );
	}

	$bbp_db  = bbp_db();
	$parents = $forum_ids;
	$seen    = array_fill_keys( $forum_ids, true );

	while ( ! empty( $parents ) ) {
		$batch = array_splice( $parents, 0, 500 );
		$query = $bbp_db->prepare(
			"SELECT ID FROM {$bbp_db->posts} WHERE post_parent IN (" . implode( ',', $batch ) . ') AND post_type = %s',
			bbp_get_forum_post_type()
		);

		$children = $bbp_db->get_col( $query );

		if ( ! empty( $bbp_db->last_error ) ) {
			// Return before another query can clear the error for callers.
			return $forum_ids;
		}

		foreach ( (array) $children as $forum_id ) {
			$forum_id = (int) $forum_id;

			if ( ! isset( $seen[ $forum_id ] ) ) {
				$seen[ $forum_id ] = true;
				$forum_ids[]       = $forum_id;
				$parents[]         = $forum_id;
			}
		}
	}

	wp_cache_set( $cache_key, $forum_ids, 'bbpress_posts' );

	return $forum_ids;
}

/**
 * Returns a meta_query that either includes or excludes hidden forum IDs
 * from a query.
 *
 * @since 2.0.0 bbPress (r3085)
 *
 * @param string $type Return format: string, array, or meta_query.
 * @return string|array<int|string, mixed> Forum exclusions in the requested format.
 */
function bbp_exclude_forum_ids( $type = 'string' ) {

	// Setup arrays
	$forum_ids = array();

	// Types
	$types = array(
		'array'      => array(),
		'string'     => '',
		'meta_query' => array()
	);

	// Exclude for everyone but keymasters
	if ( ! bbp_is_user_keymaster() ) {

		// Get forum IDs to exclude
		$forum_ids = bbp_get_excluded_forum_ids();

		// Store return values in static types array
		if ( ! empty( $forum_ids ) ) {

			// Setup types
			$types['array']      = $forum_ids;
			$types['string']     = implode( ',', $forum_ids );
			$types['meta_query'] = array(
				'key'     => '_bbp_forum_id',
				'value'   => $forum_ids,
				'type'    => 'NUMERIC',
				'compare' => 'NOT IN'
			);
		}
	}

	// There are forums that need to be excluded
	$retval = $types[ $type ];

	/**
	 * Filters a meta_query that either includes or excludes hidden forum IDs.
	 *
	 * @since 2.0.0 bbPress (r3085)
	 *
	 * @param string|array<int|string, mixed> $retval Forum exclusions in the requested format.
	 * @param array<array-key, int> $forum_ids Forum IDs.
	 * @param string $type Return format: string, array, or meta_query.
	 */
	$retval = apply_filters( 'bbp_exclude_forum_ids', $retval, $forum_ids, $type );

	// Forum IDs cannot be zero, including IDs added by filters.
	if ( 'array' === $type ) {
		if ( ! is_array( $retval ) ) {
			$retval = bbp_parse_id_list( $retval );
		}

		$retval = array_filter( $retval );
	}

	return $retval;
}

/**
 * Adjusts forum, topic, and reply queries to exclude items that might be
 * contained inside hidden or private forums that the user does not have the
 * capability to view.
 *
 * Doing it with an action allows us to trap all WP_Query's rather than needing
 * to hardcode this logic into each query. It also protects forum content for
 * plugins that might be doing their own queries.
 *
 * @since 2.3.0 bbPress (r4808)
 * @since 2.6.19 bbPress (r7691) Exclude restricted forum IDs from post__in queries.
 * @since 2.6.21 bbPress (r8133) Exclude password-restricted content from searches.
 * @since 2.6.22 bbPress (r8317) Apply password restrictions to sitemaps.
 *
 * @global string $pagenow The filename of the current screen.
 *
 * @param WP_Query|null $posts_query Query being normalized.
 *
 * @return void
 */
function bbp_pre_get_posts_normalize_forum_visibility( $posts_query = null ) {

	// Bail if all forums are explicitly allowed

	/**
	 * Filters whether to include all forums in the query.
	 *
	 * @since 2.0.0 bbPress (r3291)
	 *
	 * @param bool $value Whether to include all forums in the query.
	 * @param WP_Query|null $posts_query Posts query.
	 */
	if ( true === apply_filters( 'bbp_include_all_forums', false, $posts_query ) ) {
		return;
	}

	// Bail if $posts_query is not an object or of incorrect class
	if ( ! ( $posts_query instanceof WP_Query ) ) {
		return;
	}

	// Preserve the existing explicit-status admin exemption.
	$is_admin_list = is_admin() && ! wp_doing_ajax() && isset( $GLOBALS['pagenow'] ) && ( 'edit.php' === $GLOBALS['pagenow'] ) && $posts_query->is_main_query() && current_user_can( 'moderate' );
	if ( $is_admin_list && isset( $_REQUEST['post_status'] ) ) {
		return;
	}

	// Get the raw query post types.
	$post_type_query_var = $posts_query->get( 'post_type' );
	$post_types          = bbp_get_string_array_values( $post_type_query_var );

	// Resolve the post types included in "any" and implicit search queries.
	if ( ( 'any' === $post_type_query_var ) || ( empty( $post_types ) && $posts_query->is_search() ) ) {
		$post_types = get_post_types( array( 'exclude_from_search' => false ) );
	}

	// Bail if no post types to normalize
	if ( empty( $post_types ) ) {
		return;
	}

	// Compare queried post-types to supported post-types
	$bbp_post_types = array_intersect( $post_types, bbp_get_post_types() );

	// Bail if no bbPress post type is being queried
	if ( empty( $bbp_post_types ) ) {
		return;
	}

	// Bail if this query has already been normalized
	if ( $posts_query->get( '_bbp_forum_visibility_normalized' ) ) {
		return;
	}

	// Mark this query as normalized
	$posts_query->set( '_bbp_forum_visibility_normalized', true );

	// Singular requests can still contain a search term that WordPress uses in SQL.
	$search_term             = bbp_parse_string( $posts_query->get( 's' ) );
	$password_search         = $posts_query->is_search() || ( '' !== $search_term );
	$is_moderator_ajax_query = wp_doing_ajax()
		&& $posts_query->get( 'suppress_filters' )
		&& current_user_can( 'moderate' );

	// Preserve admin lists and suggestions without skipping forum restrictions.
	if ( $is_admin_list || $is_moderator_ajax_query ) {
		$password_search = false;
	}
	$password_search = $password_search || (bool) $posts_query->get( '_bbp_password_protected_search' );

	// Separate non-bbPress post types from supported bbPress post types.
	$non_bbp_post_types = array_diff( $post_types, $bbp_post_types );
	$content_post_types = array_intersect(
		$bbp_post_types,
		array( bbp_get_topic_post_type(), bbp_get_reply_post_type() )
	);
	$password_listing = ! empty( $content_post_types ) && ! $posts_query->is_singular();
	if ( ( is_admin() && ! wp_doing_ajax() ) || $is_moderator_ajax_query ) {
		$password_listing = false;
	}

	// bbPress REST collections check each item's inherited password.
	if ( $posts_query->get( '_bbp_rest_collection' ) ) {
		$password_listing = false;
	}

	$password_forum_ids = array();
	if ( $password_search || $password_listing ) {
		$password_forum_ids = bbp_get_password_protected_forum_ids();
	}

	// An unlocked forum or topic still needs its own child loop.
	$parent_id = bbp_parse_int( $posts_query->get( 'post_parent' ) );
	$parent_id = absint( $parent_id );
	if ( $password_listing && $parent_id && ! empty( $password_forum_ids ) ) {
		$parent_type     = get_post_type( $parent_id );
		$parent_forum_id = 0;
		if ( bbp_get_forum_post_type() === $parent_type ) {
			$parent_forum_id = $parent_id;
		} elseif ( bbp_get_topic_post_type() === $parent_type ) {
			$parent_forum_id = (int) get_post_field( 'post_parent', $parent_id );
		}

		if ( in_array( $parent_forum_id, $password_forum_ids, true ) && ! bbp_get_password_required_id( $parent_id ) ) {
			$password_listing   = false;
			$password_forum_ids = array();
		}
	}

	// get_posts() suppresses SQL filters by default, including the ancestry check.
	if ( $password_listing && ! empty( $password_forum_ids ) && $posts_query->get( 'suppress_filters' ) && ! $password_search ) {
		$posts_query->set( 'suppress_filters', false );
	}

	/**
	 * Clause filters do not run when a query suppresses filters. Remove bbPress
	 * post types from mixed queries so protected content continues to fail closed
	 * without changing the requested non-bbPress post types.
	 */
	if ( $posts_query->get( 'suppress_filters' ) ) {
		if ( ! empty( $non_bbp_post_types ) ) {
			$posts_query->set( 'post_type', array_values( $non_bbp_post_types ) );
			return;
		}

		// Password inheritance requires a posts_where clause during searches and sitemaps.
		if ( $password_search ) {
			// Explicit IDs take precedence over post__in in WordPress.
			$posts_query->set( 'p', 0 );
			$posts_query->set( 'page_id', 0 );
			$posts_query->set( 'attachment_id', 0 );
			$posts_query->set( 'subpost_id', 0 );
			$posts_query->set( 'post__in', array( 0 ) );
			return;
		}
	}

	// Get forums to exclude.
	$forum_ids = bbp_parse_id_list( bbp_exclude_forum_ids( 'array' ) );

	/**
	 * Search matches and sitemap URLs must not reveal password-protected content.
	 * Add protected forum trees to the normal visibility rules and exclude
	 * protected topics through the password-search clause.
	 */
	if ( $password_search ) {
		$forum_ids           = bbp_parse_id_list( array_merge( $forum_ids, $password_forum_ids ) );
		$posts_query->set( '_bbp_password_protected_search', true );
		$posts_query->set( '_bbp_password_protected_forum_ids', $password_forum_ids );
	} elseif ( $password_listing && ! empty( $password_forum_ids ) ) {
		$posts_query->set( '_bbp_password_protected_listing', true );
		$posts_query->set( '_bbp_password_protected_forum_ids', $password_forum_ids );
	}

	// Forums
	if ( in_array( bbp_get_forum_post_type(), $post_types, true ) ) {
		$content_post_statuses = array();

		/**
		 * Preserve the statuses requested for topics and replies before adding
		 * forum visibilities to a shared query. Without a post-type-aware status
		 * clause, private and hidden content inherits the broader forum statuses.
		 */
		if ( ! $is_admin_list && ! empty( $content_post_types ) ) {
			$content_post_statuses = bbp_get_string_array_values( $posts_query->get( 'post_status' ) );

			if ( empty( $content_post_statuses ) ) {
				$content_post_statuses = bbp_get_public_topic_statuses();
			} elseif ( in_array( 'any', $content_post_statuses, true ) ) {
				// Match WordPress handling of an explicitly requested "any" status.
				$content_post_statuses = get_post_stati( array( 'exclude_from_search' => false ) );
			}

			$posts_query->set( '_bbp_forum_visibility_post_types',    $content_post_types    );
			$posts_query->set( '_bbp_forum_visibility_post_statuses', $content_post_statuses );
		}

		// Add forum visibilities without replacing WordPress admin-list statuses.
		if ( ! $is_admin_list && empty( $non_bbp_post_types ) ) {
			$posts_query->set(
				'post_status',
				array_unique(
					array_merge(
						bbp_get_forum_visibility_ids(),
						$content_post_statuses
					)
				)
			);
		}

		// Excluding some forums
		if ( ! empty( $forum_ids ) ) {

			/**
			 * WordPress ignores post__not_in when an explicit post ID is
			 * queried. Replace an inaccessible forum ID with an impossible
			 * inclusion so the restricted forum is not loaded into the query.
			 */
			$explicit_ids = array();
			foreach ( array( 'p', 'page_id', 'attachment_id', 'subpost_id' ) as $query_var ) {
				$query_id       = bbp_parse_int( $posts_query->get( $query_var ) );
				$explicit_ids[] = absint( $query_id );
			}
			$explicit_ids = array_filter( $explicit_ids );
			if ( array_intersect( $explicit_ids, $forum_ids ) ) {
				$posts_query->set( 'p', 0 );
				$posts_query->set( 'page_id', 0 );
				$posts_query->set( 'attachment_id', 0 );
				$posts_query->set( 'subpost_id', 0 );
				$posts_query->set( 'post__in', array( 0 ) );

				// Let existing bbPress routes choose their status after querying.
				if ( ! $posts_query->is_feed && ! isset( $posts_query->bbp_is_404 ) ) {
					$posts_query->bbp_is_404 = true;
				}
			}

			// WordPress ignores post__not_in when post__in has IDs.
			$post_in = bbp_parse_id_list( $posts_query->get( 'post__in' ) );
			if ( ! empty( $post_in ) ) {
				$post_in = array_values( array_diff( $post_in, $forum_ids ) );
				$posts_query->set( 'post__in', ! empty( $post_in ) ? $post_in : array( 0 ) );
			}

			// Get any existing not-in queries
			$not_in = (array) $posts_query->get( 'post__not_in', array() );

			// Add our not-in to existing
			$not_in = bbp_parse_id_list( array_merge( $not_in, $forum_ids ) );

			// Set the new not-in val
			$posts_query->set( 'post__not_in', $not_in );
		}
	}

	// Bail if there are no forums to exclude.
	if ( empty( $forum_ids ) && empty( $password_forum_ids ) ) {
		return;
	}

	/**
	 * Mixed queries need a post-type-aware clause to preserve non-bbPress posts.
	 * Searches also use it to reject every excluded forum metadata value, rather
	 * than allowing a duplicate public value to satisfy a NOT IN meta query.
	 */
	if ( ! empty( $non_bbp_post_types ) || $password_search || ! empty( $password_forum_ids ) ) {
		$posts_query->set( '_bbp_forum_visibility_post_types', $content_post_types );
		$posts_query->set( '_bbp_forum_visibility_forum_ids', bbp_parse_id_list( array_merge( $forum_ids, $password_forum_ids ) ) );

		// Mixed queries cannot use a meta join without losing unrelated posts.
		if ( ! empty( $non_bbp_post_types ) ) {
			return;
		}
	}

	// Preserve the existing meta-query filter for bbPress-only queries.
	$forum_meta_query = bbp_exclude_forum_ids( 'meta_query' );

	// Excluding some forums
	if ( is_array( $forum_meta_query ) && ! empty( $forum_meta_query['key'] ) && ! empty( $forum_meta_query['value'] ) ) {

		// Get any existing meta queries
		$meta_query = (array) $posts_query->get( 'meta_query', array() );

		// Keep the exclusion required when existing clauses use OR
		$relation = '';
		if ( isset( $meta_query['relation'] ) ) {
			$relation = bbp_parse_string( $meta_query['relation'] );
		}
		if ( 'OR' === strtoupper( $relation ) ) {
			$meta_query = array(
				'relation' => 'AND',
				$meta_query,
				$forum_meta_query
			);
		} else {
			$meta_query[] = $forum_meta_query;
		}

		// Set the new meta_query val
		$posts_query->set( 'meta_query', $meta_query );
	}
}

/**
 * Excludes protected bbPress content from mixed post-type queries and searches.
 *
 * A normal meta query cannot scope its join to bbPress post types, causing
 * unrelated WordPress posts and third-party post types without `_bbp_forum_id`
 * metadata to be removed. This clause leaves forums and non-bbPress rows
 * untouched while requiring topic and reply rows to have forum metadata that
 * does not reference an excluded forum. Forums are excluded by ID before this
 * clause runs.
 *
 * Queries with `suppress_filters` enabled are handled conservatively in
 * bbp_pre_get_posts_normalize_forum_visibility(), because this filter will not
 * run for those queries.
 *
 * @since 2.6.15 bbPress (r7415)
 *
 * @param string   $where       SQL WHERE clause.
 * @param WP_Query|null $posts_query WordPress posts query.
 * @return string SQL WHERE clause.
 */
function _bbp_forum_visibility_where( $where = '', $posts_query = null ) {

	// Bail if $posts_query is not an object or of incorrect class
	if ( ! ( $posts_query instanceof WP_Query ) ) {
		return $where;
	}

	// Get the query-specific visibility constraints.
	$post_types    = bbp_get_string_array_values( $posts_query->get( '_bbp_forum_visibility_post_types' )    );
	$post_statuses = bbp_get_string_array_values( $posts_query->get( '_bbp_forum_visibility_post_statuses' ) );
	$forum_ids     = bbp_parse_id_list( $posts_query->get( '_bbp_forum_visibility_forum_ids' ) );

	// Bail if this query does not need a post-type-aware visibility clause.
	if ( empty( $post_types ) || ( empty( $post_statuses ) && empty( $forum_ids ) ) ) {
		return $where;
	}

	// Get the database object.
	$bbp_db = bbp_db();

	// Prepare post-type placeholders.
	$post_type_placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

	// Restrict topic and reply statuses in mixed forum queries.
	if ( ! empty( $post_statuses ) ) {
		$post_status_placeholders = implode( ', ', array_fill( 0, count( $post_statuses ), '%s' ) );
		$status_values            = array_merge( $post_types, $post_statuses );
		$where                   .= $bbp_db->prepare(
			" AND (
				{$bbp_db->posts}.post_type NOT IN ({$post_type_placeholders})
				OR {$bbp_db->posts}.post_status IN ({$post_status_placeholders})
			)",
			$status_values
		);
	}

	// Bail if there are no forum IDs to exclude.
	if ( empty( $forum_ids ) ) {
		return $where;
	}

	// Prepare forum-ID placeholders and values.
	$forum_id_placeholders = implode( ', ', array_fill( 0, count( $forum_ids ), '%d' ) );
	$values                = array_merge( $post_types, $forum_ids );

	/**
	 * Require topic and reply rows to have forum metadata, and exclude rows with
	 * forum metadata pointing at a forum the current user cannot view. All other
	 * rows bypass these checks and retain their original query behavior.
	 */
	$visibility_where = $bbp_db->prepare(
		" AND (
			{$bbp_db->posts}.post_type NOT IN ({$post_type_placeholders})
			OR (
				EXISTS (
					SELECT 1
					FROM {$bbp_db->postmeta} AS bbp_forum_visibility_exists
					WHERE bbp_forum_visibility_exists.post_id = {$bbp_db->posts}.ID
						AND bbp_forum_visibility_exists.meta_key = '_bbp_forum_id'
				)
				AND NOT EXISTS (
					SELECT 1
					FROM {$bbp_db->postmeta} AS bbp_forum_visibility_excluded
					WHERE bbp_forum_visibility_excluded.post_id = {$bbp_db->posts}.ID
						AND bbp_forum_visibility_excluded.meta_key = '_bbp_forum_id'
						AND CAST( bbp_forum_visibility_excluded.meta_value AS UNSIGNED ) IN ({$forum_id_placeholders})
				)
			)
		)",
		$values
	);

	/**
	 * Filters the forum visibility SQL appended to mixed queries and searches.
	 *
	 * @since 2.6.15 bbPress (r7415)
	 *
	 * @param string|null $visibility_where Forum visibility SQL clause.
	 * @param WP_Query $posts_query      WordPress posts query.
	 * @param string[] $post_types       bbPress post types protected by the clause.
	 * @param int[]    $forum_ids        Forum IDs excluded from the query.
	 */
	$visibility_where = apply_filters(
		'bbp_forum_visibility_posts_where',
		$visibility_where,
		$posts_query,
		$post_types,
		$forum_ids
	);

	// Append the visibility clause.
	return $where . $visibility_where;
}

/**
 * Returns the forum's topic ids.
 *
 * Only topics with published and closed statuses are returned.
 *
 * @since 2.0.0 bbPress (r2895)
 *
 * @param int $forum_id Forum id.
 * @return int[] Public topic IDs, or an empty array.
 */
function bbp_forum_query_topic_ids( $forum_id ) {
	$topic_ids = bbp_get_public_child_ids( $forum_id, bbp_get_topic_post_type() );

	/**
	 * Filters the forum's topic ids.
	 *
	 * @since 2.0.0 bbPress (r2993)
	 *
	 * @param int[] $topic_ids Public topic IDs, or an empty array.
	 * @param int $forum_id Forum id.
	 */
	$topic_ids = apply_filters( 'bbp_forum_query_topic_ids', $topic_ids, $forum_id );

	return bbp_parse_id_list( $topic_ids );
}

/**
 * Returns the forum's subforum ids.
 *
 * Only forums with countable statuses are returned.
 *
 * @since 2.0.0 bbPress (r2895)
 * @since 2.6.17 bbPress (r7467) Restrict results to countable statuses instead of using
 *               bbp_get_all_child_ids().
 *
 * @param int $forum_id Forum id.
 * @return int[] Countable subforum IDs, or an empty array.
 */
function bbp_forum_query_subforum_ids( $forum_id ) {
	$forum_id     = bbp_get_forum_id( $forum_id );
	$statuses     = bbp_get_countable_forum_statuses();
	$subforum_ids = array();

	// Query and cache countable subforums
	if ( ! empty( $forum_id ) && ! empty( $statuses ) ) {
		$key = md5(
			serialize(
				array(
					'parent_id'   => $forum_id,
					'post_type'   => bbp_get_forum_post_type(),
					'post_status' => $statuses
				)
			)
		);
		$cache_key    = "bbp_child_ids:{$key}:" . wp_cache_get_last_changed( 'bbpress_posts' );
		$subforum_ids = wp_cache_get( $cache_key, 'bbpress_posts' );

		if ( false === $subforum_ids ) {
			$subforum_ids = bbp_get_child_ids_by_status( $forum_id, bbp_get_forum_post_type(), $statuses );

			if ( empty( bbp_db()->last_error ) ) {
				wp_cache_set( $cache_key, $subforum_ids, 'bbpress_posts' );
			}
		}
	}

	/**
	 * Filters the forum's subforum ids.
	 *
	 * @since 2.0.0 bbPress (r2993)
	 *
	 * @param int[] $subforum_ids Countable subforum IDs, or an empty array.
	 * @param int $forum_id Forum id.
	 */
	$subforum_ids = bbp_parse_id_list( $subforum_ids );

	$filtered_ids = apply_filters( 'bbp_forum_query_subforum_ids', $subforum_ids, $forum_id );

	return bbp_parse_filtered_id_list( $subforum_ids, $filtered_ids );
}

/**
 * Returns the forum's last reply id.
 *
 * @since 2.0.0 bbPress (r2895)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects.
 *
 * @param int $forum_id Forum id.
 * @param int[]|int $topic_ids Optional. Topic IDs, or 0 to query them.
 * @return int Last public reply ID, or 0 if none is found.
 */
function bbp_forum_query_last_reply_id( $forum_id = 0, $topic_ids = 0 ) {

	// Validate forum
	$forum_id = bbp_get_forum_id( $forum_id );

	// Get topic ID's if none were passed
	if ( empty( $topic_ids ) ) {
		$topic_ids = bbp_forum_query_topic_ids( $forum_id );
	}

	$query = new WP_Query(
		array(
			'fields'           => 'ids',
			'suppress_filters' => true,
			'post_parent__in'  => $topic_ids,
			'post_status'      => bbp_get_public_status_id(),
			'post_type'        => bbp_get_reply_post_type(),
			'posts_per_page'   => 1,
			'orderby'          => array(
				'post_date' => 'DESC',
				'ID'        => 'DESC'
			),

			// Performance
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true
		)
	);

	$posts    = $query->posts;
	$reply_id = is_array( $posts ) ? array_shift( $posts ) : null;

	unset( $query );

	/**
	 * Filters the forum's last reply id.
	 *
	 * @since 2.0.0 bbPress (r2993)
	 *
	 * @param mixed $reply_id Last public reply ID or post object, or null when none is found.
	 * @param int $forum_id Forum id.
	 */
	return bbp_parse_int( apply_filters( 'bbp_forum_query_last_reply_id', $reply_id, $forum_id ) );
}

/**
 * Return the latest post ID from known activity candidates.
 *
 * Candidate IDs are already restricted by their callers. Query them in bounded
 * groups so filtered topic lists do not produce an unbounded SQL statement.
 *
 * @since 2.7.0 bbPress (r8406)
 *
 * @param mixed $post_ids Candidate post IDs. Malformed values are ignored.
 * @return int|false Latest post ID, or false on a database error.
 */
function bbp_forum_query_latest_post_id( $post_ids ) {
	$post_ids = bbp_parse_id_list( $post_ids );
	if ( empty( $post_ids ) ) {
		return 0;
	}
	if ( 1 === count( $post_ids ) ) {
		return (int) reset( $post_ids );
	}

	$bbp_db      = bbp_db();
	$latest_id   = 0;
	$latest_date = '';
	foreach ( array_chunk( $post_ids, 5000 ) as $batch ) {
		$placeholders = implode( ', ', array_fill( 0, count( $batch ), '%d' ) );
		$query        = $bbp_db->prepare( "SELECT ID, post_date FROM {$bbp_db->posts} WHERE ID IN ({$placeholders}) ORDER BY post_date DESC, ID DESC LIMIT 1", $batch );
		$candidate    = $bbp_db->get_row( $query );
		if ( ! empty( $bbp_db->last_error ) ) {
			return false;
		}
		if ( ! $candidate ) {
			continue;
		}

		$candidate_id   = isset( $candidate->ID ) ? bbp_parse_int( $candidate->ID ) : 0;
		$candidate_date = isset( $candidate->post_date ) ? $candidate->post_date : null;
		if ( ( 0 >= $candidate_id ) || ! is_string( $candidate_date ) ) {
			return false;
		}

		$comparison = strcmp( $candidate_date, $latest_date );
		if ( ( 0 < $comparison ) || ( ( 0 === $comparison ) && ( $candidate_id > $latest_id ) ) ) {
			$latest_id   = $candidate_id;
			$latest_date = $candidate_date;
		}
	}

	return $latest_id;
}

/**
 * Returns the forum's last public topic or reply ID.
 *
 * The unfiltered path uses bounded database queries. Filtered topic-ID sets
 * retain the legacy query path so extensions continue to control membership.
 *
 * @since 2.6.21 bbPress (r8048)
 *
 * @param int $forum_id Forum ID.
 * @return int|false Last public topic or reply ID, or false on query failure.
 */
function bbp_forum_query_last_activity_id( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Preserve extensions that customize the legacy topic ID set
	if ( has_filter( 'bbp_forum_query_topic_ids' ) || has_filter( 'bbp_get_public_child_ids' ) ) {
		$topic_ids    = bbp_forum_query_topic_ids( $forum_id );
		$activity_ids = ! empty( $topic_ids )
			? array_merge( $topic_ids, array( bbp_forum_query_last_reply_id( $forum_id, $topic_ids ) ) )
			: array();

	// Query only the scalar values needed by the forum updaters
	} else {
		$bbp_db         = bbp_db();
		$topic_statuses = bbp_get_public_topic_statuses();

		if ( empty( $topic_statuses ) ) {
			$reply_id = $topic_id = 0;
		} else {
			$placeholders = implode( ', ', array_fill( 0, count( $topic_statuses ), '%s' ) );
			$sql          = "SELECT
				(
					SELECT replies.ID FROM {$bbp_db->posts} AS replies
					INNER JOIN {$bbp_db->posts} AS topics ON replies.post_parent = topics.ID
					WHERE topics.post_parent = %d
						AND topics.post_type = %s
						AND topics.post_status IN ({$placeholders})
						AND replies.post_type = %s
						AND replies.post_status = %s
					ORDER BY replies.post_date DESC, replies.ID DESC
					LIMIT 1
				) AS reply_id,
				(
					SELECT ID FROM {$bbp_db->posts}
					WHERE post_parent = %d
						AND post_type = %s
						AND post_status IN ({$placeholders})
					ORDER BY post_date DESC, ID DESC
					LIMIT 1
				) AS topic_id";
			$query        = $bbp_db->prepare(
				$sql,
				array_merge(
					array( $forum_id, bbp_get_topic_post_type() ),
					$topic_statuses,
					array(
						bbp_get_reply_post_type(),
						bbp_get_public_status_id(),
						$forum_id,
						bbp_get_topic_post_type()
					),
					$topic_statuses
				)
			);
			$latest   = $bbp_db->get_row( $query );

			// Preserve stored freshness when the database cannot answer this query
			if ( null === $latest ) {
				/** This filter is documented in src/includes/forums/functions.php. */
				$activity_id = apply_filters( 'bbp_forum_query_last_activity_id', false, $forum_id );
				if ( false === $activity_id ) {
					return false;
				}

				return bbp_parse_int( $activity_id );
			}

			$reply_id = $latest->reply_id;
			$topic_id = $latest->topic_id;
		}

		/** This filter is documented in src/includes/forums/functions.php. */
		$reply_id     = apply_filters( 'bbp_forum_query_last_reply_id', $reply_id, $forum_id );
		$activity_ids = array( $reply_id, $topic_id );
	}
	$activity_id = bbp_forum_query_latest_post_id( $activity_ids );
	if ( false === $activity_id ) {
		/** This filter is documented in src/includes/forums/functions.php. */
		$activity_id = apply_filters( 'bbp_forum_query_last_activity_id', false, $forum_id );
		if ( false === $activity_id ) {
			return false;
		}

		return bbp_parse_int( $activity_id );
	}

	/**
	 * Filters the forum's last public topic or reply ID.
	 *
	 * @since 2.6.21 bbPress (r8047)
	 *
	 * @param int|false $activity_id Last public topic or reply ID, or false on query failure.
	 * @param int $forum_id Forum ID.
	 */
	return (int) apply_filters( 'bbp_forum_query_last_activity_id', $activity_id, $forum_id );
}

/** Listeners *****************************************************************/

/**
 * Check if it's a hidden forum or a topic or reply of a hidden forum and if
 * the user can't view it, then sets a 404.
 *
 * @since 2.0.0 bbPress (r3430)
 *
 * @return void
 */
function bbp_forum_enforce_hidden() {

	// Bail if not viewing a single item or if user has caps
	if ( ! is_singular() || bbp_is_user_keymaster() || current_user_can( 'read_hidden_forums' ) ) {
		return;
	}

	// Define local variables
	$forum_id = 0;
	$wp_query = bbp_get_wp_query();
	if ( ! ( $wp_query instanceof WP_Query ) ) {
		return;
	}

	$post_id  = ! empty( $wp_query->post->ID )
		? $wp_query->post->ID
		: 0;
	if ( empty( $post_id ) ) {
		return;
	}

	// Check the loaded post type, including array-valued post_type queries.
	switch ( get_post_type( $post_id ) ) {

		// Forum
		case bbp_get_forum_post_type() :
			$forum_id = bbp_get_forum_id( $post_id );
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$forum_id = bbp_get_topic_forum_id( $post_id );
			break;

		// Reply
		case bbp_get_reply_post_type() :
			$forum_id = bbp_get_reply_forum_id( $post_id );
			break;
	}

	// If forum is explicitly hidden and user not capable...
	if ( ! empty( $forum_id ) && bbp_is_forum_hidden( $forum_id ) && ! current_user_can( 'read_forum', $forum_id ) ) {

		// Set 404 status
		bbp_set_404( $wp_query );
	}
}

/**
 * Check if it's a private forum or a topic or reply of a private forum and if
 * the user can't view it, then sets a 404.
 *
 * @since 2.0.0 bbPress (r3430)
 *
 * @return void
 */
function bbp_forum_enforce_private() {

	// Bail if not viewing a single item or if user has caps
	if ( ! is_singular() || bbp_is_user_keymaster() || current_user_can( 'read_private_forums' ) ) {
		return;
	}

	// Define local variables
	$forum_id = 0;
	$wp_query = bbp_get_wp_query();
	if ( ! ( $wp_query instanceof WP_Query ) ) {
		return;
	}

	$post_id  = ! empty( $wp_query->post->ID )
		? $wp_query->post->ID
		: 0;
	if ( empty( $post_id ) ) {
		return;
	}

	// Check the loaded post type, including array-valued post_type queries.
	switch ( get_post_type( $post_id ) ) {

		// Forum
		case bbp_get_forum_post_type() :
			$forum_id = bbp_get_forum_id( $post_id );
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$forum_id = bbp_get_topic_forum_id( $post_id );
			break;

		// Reply
		case bbp_get_reply_post_type() :
			$forum_id = bbp_get_reply_forum_id( $post_id );
			break;
	}

	// If forum is explicitly private and user not capable
	if ( ! empty( $forum_id ) && bbp_is_forum_private( $forum_id ) && ! current_user_can( 'read_forum', $forum_id ) ) {

		// Set 404 status
		bbp_set_404( $wp_query );
	}
}

/** Permissions ***************************************************************/

/**
 * Redirect if unauthorized user is attempting to edit a forum.
 *
 * @since 2.1.0 bbPress (r3607)
 *
 * @return void
 */
function bbp_check_forum_edit() {

	// Bail if not editing a topic
	if ( ! bbp_is_forum_edit() ) {
		return;
	}

	// User cannot edit topic, so redirect back to reply
	if ( ! current_user_can( 'edit_forum', bbp_get_forum_id() ) ) {
		bbp_redirect( bbp_get_forum_permalink() );
	}
}

/**
 * Delete all topics (and their replies) for a specific forum ID.
 *
 * @since 2.1.0 bbPress (r3669)
 * @since 2.6.22 bbPress (r8369) Defer forum refresh during permanent deletion.
 *
 * @param int $forum_id Forum ID whose topics are being deleted.
 *
 * @return void
 */
function bbp_delete_forum_topics( $forum_id = 0 ) {

	// Validate forum ID
	$forum_id = bbp_get_forum_id( $forum_id );
	if ( empty( $forum_id ) ) {
		return;
	}

	// Forum is being permanently deleted, so its content has go too
	// Note that we get all post statuses here
	$topic_ids = bbp_get_child_ids_by_status(
		$forum_id,
		bbp_get_topic_post_type(),
		array_keys( get_post_stati() )
	);

	if ( empty( $topic_ids ) ) {
		return;
	}

	// The enclosing forum deletion needs one final refresh after all topics go.
	// Standalone calls still refresh the forum after each topic.
	$suspend_walker = doing_action( 'before_delete_post' )
		&& doing_action( 'bbp_delete_forum' )
		&& ( false !== has_action( 'bbp_deleted_topic', 'bbp_update_topic_walker' ) );
	$previous = bbp_suspend_deleted_topic_walker( $forum_id );
	if ( $suspend_walker ) {
		bbp_suspend_deleted_topic_walker( $forum_id, true );
	}

	try {
		// Topic replies are deleted by the bbp_delete_topic() action.
		foreach ( $topic_ids as $topic_id ) {
			wp_delete_post( $topic_id, true );
		}
	} finally {
		if ( $suspend_walker ) {
			bbp_suspend_deleted_topic_walker( $forum_id, $previous );
			if ( ! $previous ) {
				// Ensure the custom query cache is fresh before the final recount.
				wp_cache_set( 'last_changed', microtime(), 'bbpress_posts' );

				bbp_update_forum(
					array(
						'forum_id'    => $forum_id,
						'post_parent' => wp_get_post_parent_id( $forum_id ),
						'recount'     => true
					)
				);
			}
		}
	}
}

/**
 * Trash all topics inside a forum.
 *
 * @since 2.1.0 bbPress (r3669)
 *
 * @param int $forum_id Forum ID whose topics are being trashed.
 *
 * @return void
 */
function bbp_trash_forum_topics( $forum_id = 0 ) {

	// Validate forum ID
	$forum_id = bbp_get_forum_id( $forum_id );
	if ( empty( $forum_id ) ) {
		return;
	}

	// Allowed post statuses to pre-trash
	$post_stati = array(
		bbp_get_public_status_id(),
		bbp_get_closed_status_id(),
		bbp_get_pending_status_id()
	);

	// Forum is being trashed, so its topics (and replies) are trashed too
	$topic_ids = bbp_get_child_ids_by_status(
		$forum_id,
		bbp_get_topic_post_type(),
		$post_stati
	);

	// Loop through and trash child topics. Topic replies will get trashed by
	// the bbp_trash_topic() action.
	if ( ! empty( $topic_ids ) ) {

		// Save the restore list before trashing, so an interrupted request can retry.
		$pre_trashed_topics = bbp_parse_id_list( get_post_meta( $forum_id, '_bbp_pre_trashed_topics', true ) );
		$pre_trashed_topics = bbp_parse_id_list( array_merge( $pre_trashed_topics, $topic_ids ) );
		update_post_meta( $forum_id, '_bbp_pre_trashed_topics', $pre_trashed_topics );

		// Loop through topics and trash them.
		foreach ( $topic_ids as $topic_id ) {
			wp_trash_post( $topic_id );
		}
	}
}

/**
 * Untrash all topics inside a forum.
 *
 * @since 2.1.0 bbPress (r3669)
 *
 * @param int $forum_id Forum ID whose topics are being restored.
 *
 * @return void
 */
function bbp_untrash_forum_topics( $forum_id = 0 ) {

	// Validate forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) ) {
		return;
	}

	// Get the topics that were not previously trashed
	$pre_trashed_topics = get_post_meta( $forum_id, '_bbp_pre_trashed_topics', true );

	$failed = false;

	// There are topics to untrash
	if ( ! empty( $pre_trashed_topics ) ) {

		// Maybe reverse the trashed topics array
		if ( is_array( $pre_trashed_topics ) ) {
			$pre_trashed_topics = array_reverse( $pre_trashed_topics );
		}

		// Loop through topics
		foreach ( (array) $pre_trashed_topics as $topic ) {
			$topic_id = bbp_parse_int( $topic );
			if ( ( $topic_id > 0 ) && ( bbp_get_trash_status_id() === get_post_status( $topic_id ) ) ) {
				wp_untrash_post( $topic_id );
				if ( bbp_get_trash_status_id() === get_post_status( $topic_id ) ) {
					$failed = true;
				}
			}
		}
	}

	// Keep the restore list when a topic remains trashed.
	if ( ! $failed ) {
		delete_post_meta( $forum_id, '_bbp_pre_trashed_topics' );
	}
}

/** Before Delete/Trash/Untrash ***********************************************/

/**
 * Called before deleting a forum.
 *
 * This function is supplemental to the actual forum deletion which is
 * handled by WordPress core API functions. It is used to clean up after
 * a forum that is being deleted.
 *
 * @since 2.1.0 bbPress (r3669)
 * @param int $forum_id Forum ID being deleted.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_delete_forum( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	/**
	 * Fires before a forum is deleted.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_delete_forum', $forum_id );

	return null;
}

/**
 * Called before trashing a forum.
 *
 * This function is supplemental to the actual forum being trashed which is
 * handled by WordPress core API functions. It is used to clean up after
 * a forum that is being trashed.
 *
 * @since 2.1.0 bbPress (r3669)
 * @param int $forum_id Forum ID being trashed.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trash_forum( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	/**
	 * Fires before a forum is trashed.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_trash_forum', $forum_id );

	return null;
}

/**
 * Called before untrashing a forum.
 *
 * @since 2.1.0 bbPress (r3669)
 * @param int $forum_id Forum ID being restored.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrash_forum( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	/**
	 * Fires before a forum is restored from the trash.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_untrash_forum', $forum_id );

	return null;
}

/** After Delete/Trash/Untrash ************************************************/

/**
 * Called after deleting a forum.
 *
 * Try not to use this action. All meta & taxonomy terms have already been
 * deleted, making them impossible to use.
 *
 * @since 2.1.0 bbPress (r3669)
 * @since 2.6.0 bbPress (r6529) Not recommend for usage
 * @since 2.6.17 bbPress (r7453) Added the `$forum` parameter and passed it to the action.
 *
 * @param int          $forum_id Forum ID.
 * @param WP_Post|bool $forum    Optional. Deleted forum post object.
 * @return false|null False if the post is not a forum, otherwise null.
 */
function bbp_deleted_forum( $forum_id = 0, $forum = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$forum    = ( $forum instanceof WP_Post )
		? $forum
		: get_post( $forum_id );

	if ( empty( $forum_id ) || ! $forum || ( bbp_get_forum_post_type() !== $forum->post_type ) ) {
		return false;
	}

	/**
	 * Fires after a forum is deleted.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 * @param WP_Post|false $forum The deleted forum post, if available.
	 */
	do_action( 'bbp_deleted_forum', $forum_id, $forum );

	return null;
}

/**
 * Called after trashing a forum.
 *
 * @since 2.1.0 bbPress (r3669)
 * @param int $forum_id Forum ID that was trashed.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_trashed_forum( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	/**
	 * Fires after a forum is trashed.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_trashed_forum', $forum_id );

	return null;
}

/**
 * Called after untrashing a forum.
 *
 * @since 2.1.0 bbPress (r3669)
 * @param int $forum_id Forum ID that was restored.
 * @return false|null False for an invalid post, otherwise null.
 */
function bbp_untrashed_forum( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	/**
	 * Fires after a forum is restored from the trash.
	 *
	 * @since 2.1.0 bbPress (r3669)
	 *
	 * @param int $forum_id The forum ID.
	 */
	do_action( 'bbp_untrashed_forum', $forum_id );

	return null;
}
