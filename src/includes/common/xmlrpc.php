<?php

/**
 * bbPress XML-RPC Functions.
 *
 * @package bbPress
 * @subpackage Common
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Validate an XML-RPC edit against bbPress posting rules.
 *
 * @since 2.7.0 bbPress (r7485)
 * @since 2.6.19 bbPress (r7683) Validate publication and date changes.
 * @since 2.6.20 bbPress (r8016) Require deletion permission for trash transitions.
 *
 * @global int    $bbp_xmlrpc_error_post_id   ID of the post that failed XML-RPC validation.
 * @global string $bbp_xmlrpc_error_post_type Post type of the post that failed XML-RPC validation.
 *
 * @param string $method XML-RPC method name.
 * @param array<array-key, mixed> $args XML-RPC method arguments.
 * @return void
 */
function bbp_validate_xmlrpc_post( $method = '', $args = array() ) {
	global $bbp_xmlrpc_error_post_id, $bbp_xmlrpc_error_post_type;

	$bbp_xmlrpc_error_post_id = 0;
	$bbp_xmlrpc_error_post_type = '';

	// WordPress handles create permissions, but not bbPress's strict block list.
	if ( 'wp.newPost' === $method ) {
		if ( empty( $args[3] ) || ! is_array( $args[3] ) ) {
			return;
		}

		$post_data = $args[3];
		$post_type = isset( $post_data['post_type'] ) ? $post_data['post_type'] : '';
		if ( ! in_array( $post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
			return;
		}

		if ( ! bbp_current_user_can_post_in_forums() ) {
			$bbp_xmlrpc_error_post_type = $post_type;
			return;
		}

		$title   = bbp_get_string_arg( $post_data, 'post_title' );
		$content = bbp_get_string_arg( $post_data, 'post_content' );
		$title   = wp_unslash( $title );
		$content = wp_unslash( $content );
		if ( ! bbp_check_for_moderation( array(), bbp_get_current_user_id(), $title, $content, true ) ) {
			$bbp_xmlrpc_error_post_type = $post_type;
		}

		return;
	}

	// mt.publishPost sets a post status without bbPress lifecycle handling
	if ( 'mt.publishPost' === $method ) {
		$post  = ! empty( $args[0] ) ? bbp_get_post_by_id( $args[0] ) : null;
		$types = array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() );

		if ( ! empty( $post ) && in_array( $post->post_type, $types, true ) && ( 'publish' !== $post->post_status ) ) {
			$bbp_xmlrpc_error_post_id = $post->ID;
		}

		return;
	}

	$is_restore = ( 'wp.restoreRevision' === $method );

	// Validate an edit or resolve its revision back to a bbPress post
	if ( 'wp.editPost' === $method ) {
		if ( empty( $args[3] ) || empty( $args[4] ) || ! is_array( $args[4] ) ) {
			return;
		}

		$post_id   = bbp_parse_int( $args[3] );
		$post_data = $args[4];
	} elseif ( $is_restore && ! empty( $args[3] ) ) {
		$revision_id = bbp_parse_int( $args[3] );
		$revision    = wp_get_post_revision( $revision_id );

		if ( empty( $revision ) ) {
			return;
		}

		$post_id   = (int) $revision->post_parent;
		$post_data = array(
			'post_title'   => $revision->post_title,
			'post_content' => $revision->post_content,
		);
	} else {
		return;
	}

	$post = get_post( $post_id );

	if ( empty( $post ) ) {
		return;
	}

	$post_type = $post->post_type;

	if ( ! in_array( $post_type, array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return;
	}

	$post_parent = isset( $post_data['post_parent'] )
		? bbp_parse_int( $post_data['post_parent'] )
		: (int) $post->post_parent;
	$parent_changed = ( $post_parent !== (int) $post->post_parent );
	$status_changed = isset( $post_data['post_status'] ) && ( $post_data['post_status'] !== $post->post_status );
	$order_changed  = isset( $post_data['menu_order'] ) && ( bbp_parse_int( $post_data['menu_order'] ) !== bbp_parse_int( $post->menu_order ) );
	$invalid          = false;
	$is_forum_content = in_array( $post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true );
	$can_moderate     = current_user_can( 'moderate', $post_id );

	// Keep non-moderators from moving the edit window through XML-RPC dates
	if ( $is_forum_content && ! $can_moderate && bbp_xmlrpc_post_date_changed( $post_data, $post ) ) {
		$invalid = true;
	}

	// XML-RPC does not set the front-end query flags used by the topic and
	// reply capability mappings to enforce the author edit window.
	if ( $is_forum_content && ( bbp_get_current_user_id() === (int) $post->post_author ) && ! $can_moderate ) {
		$post_date_gmt = ( '0000-00-00 00:00:00' === $post->post_date_gmt )
			? get_gmt_from_date( $post->post_date )
			: $post->post_date_gmt;

		if ( bbp_past_edit_lock( $post_date_gmt ) ) {
			$invalid = true;
		}
	}

	// Validate forum structure and visibility changes
	if ( bbp_get_forum_post_type() === $post_type ) {
		if ( ! $is_restore && $parent_changed && ! current_user_can( 'assign_moderators' ) ) {
			$invalid = true;
		}

		if ( ! $is_restore && $status_changed ) {
			$is_trash_transition = ( 'trash' === $post_data['post_status'] ) || ( 'trash' === $post->post_status );
			$can_change_status   = current_user_can( 'manage_forum_attributes', $post_id );

			if ( $is_trash_transition && ! current_user_can( 'delete_forum', $post_id ) ) {
				$can_change_status = false;
			}

			if ( ! $can_change_status ) {
				$invalid = true;
			}
		}

		if ( ! $is_restore && $order_changed && ! current_user_can( 'assign_moderators' ) ) {
			$invalid = true;
		}

		if ( $invalid ) {
			$bbp_xmlrpc_error_post_id = $post_id;
		}

		return;
	}

	// Structural changes require bbPress lifecycle handlers to keep related metadata and counts synchronized
	if ( ! $is_restore && ( $parent_changed || $status_changed || $order_changed ) ) {
		$invalid = true;
	}

	// Validate topic forum access
	if ( bbp_get_topic_post_type() === $post_type ) {
		if ( empty( $post_parent ) || bbp_is_forum_category( $post_parent ) ) {
			$invalid = true;
		} elseif ( $parent_changed && ! current_user_can( 'edit_forum', $post_parent ) && bbp_is_forum_closed( $post_parent ) ) {
			$invalid = true;
		} elseif ( ! current_user_can( 'read_forum', $post_parent ) ) {
			$invalid = true;
		}
	}

	// Validate reply topic and forum access
	if ( bbp_get_reply_post_type() === $post_type ) {
		$topic_id = bbp_get_reply_topic_id( $post_id );
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		if ( ! current_user_can( 'read_topic', $topic_id ) || ! current_user_can( 'read_forum', $forum_id ) ) {
			$invalid = true;
		}
	}

	$title   = $post->post_title;
	$content = $post->post_content;
	if ( array_key_exists( 'post_title', $post_data ) ) {
		$title = bbp_get_string_arg( $post_data, 'post_title' );
		$title = wp_unslash( $title );
	}
	if ( array_key_exists( 'post_content', $post_data ) ) {
		$content = bbp_get_string_arg( $post_data, 'post_content' );
		$content = wp_unslash( $content );
	}

	if ( empty( $content ) || ( ( bbp_get_topic_post_type() === $post_type ) && empty( $title ) ) || bbp_is_title_too_long( $title ) ) {
		$invalid = true;
	}

	if ( ! bbp_check_for_moderation( array(), (int) $post->post_author, $title, $content, true ) ) {
		$invalid = true;
	}

	// Revision restoration cannot change the post status to pending
	if ( $is_restore && ! bbp_check_for_moderation( array(), (int) $post->post_author, $title, $content ) ) {
		$invalid = true;
	}

	if ( $invalid ) {
		$bbp_xmlrpc_error_post_id = $post_id;
	}
}

/**
 * Check whether XML-RPC date fields would change a post's publication date.
 *
 * Match the date conversion used by WordPress's wp.editPost method.
 *
 * @since 2.6.19 bbPress (r7683)
 *
 * @param array<array-key, mixed> $post_data Submitted post fields.
 * @param WP_Post $post      Existing post.
 * @return bool Whether the publication date would change.
 */
function bbp_xmlrpc_post_date_changed( $post_data, $post ) {
	if ( ! isset( $post_data['post_date'] ) && ! isset( $post_data['post_date_gmt'] ) ) {
		return false;
	}

	$post_date_gmt = ( '0000-00-00 00:00:00' === $post->post_date_gmt )
		? get_gmt_from_date( $post->post_date )
		: $post->post_date_gmt;

	if ( ! empty( $post_data['post_date_gmt'] ) && ( $post_data['post_date_gmt'] instanceof IXR_Date ) ) {
		$iso_date = rtrim( $post_data['post_date_gmt']->getIso(), 'Z' ) . 'Z';
		$gmt      = iso8601_to_datetime( $iso_date, 'gmt' );

		return empty( $gmt ) || ( $post_date_gmt !== $gmt );
	} elseif ( ! empty( $post_data['post_date'] ) && ( $post_data['post_date'] instanceof IXR_Date ) ) {
		$iso_date = $post_data['post_date']->getIso();
		$local    = iso8601_to_datetime( $iso_date );

		return empty( $local ) || ( $post->post_date !== $local );
	} else {
		return true;
	}
}

/**
 * Deny a post capability when an XML-RPC edit failed bbPress validation.
 *
 * @since 2.7.0 bbPress (r7485)
 *
 * @global int    $bbp_xmlrpc_error_post_id   ID of the post that failed XML-RPC validation.
 * @global string $bbp_xmlrpc_error_post_type Post type of the post that failed XML-RPC validation.
 *
 * @param array<int, string> $caps Required capabilities.
 * @param string $cap     Requested capability.
 * @param int    $user_id User ID.
 * @param array<array-key, mixed> $args Capability arguments.
 * @return array<int, string> Required capabilities.
 */
function bbp_map_xmlrpc_meta_caps( $caps = array(), $cap = '', $user_id = 0, $args = array() ) {
	global $bbp_xmlrpc_error_post_id, $bbp_xmlrpc_error_post_type;

	$edit_caps = array( 'edit_post', 'edit_forum', 'edit_topic', 'edit_reply' );

	// XML-RPC uses edit_post to authorize raw post and revision reads as well as edits.
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && in_array( $cap, array( 'edit_post', 'edit_topic', 'edit_reply' ), true ) && ! empty( $args[0] ) ) {
		$post = bbp_get_post_by_id( $args[0] );

		if (
			! empty( $post )
			&& in_array( $post->post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true )
			&& ! user_can( $user_id, 'moderate', $post->ID )
			&& bbp_get_password_required_id( $post->ID )
		) {
			$caps[] = 'do_not_allow';
		}
	}

	if ( ! empty( $bbp_xmlrpc_error_post_id ) && in_array( $cap, $edit_caps, true ) && ! empty( $args[0] ) && ( bbp_parse_int( $args[0] ) === $bbp_xmlrpc_error_post_id ) ) {
		$caps[] = 'do_not_allow';
	}
	if ( ( ( bbp_get_topic_post_type() === $bbp_xmlrpc_error_post_type ) && ( 'edit_topics' === $cap ) ) || ( ( bbp_get_reply_post_type() === $bbp_xmlrpc_error_post_type ) && ( 'edit_replies' === $cap ) ) ) {
		$caps[] = 'do_not_allow';
	}

	return $caps;
}

/**
 * Apply bbPress moderation to XML-RPC post data.
 *
 * @since 2.7.0 bbPress (r7485)
 *
 * @param array<string, mixed> $post_data Parsed post data.
 * @return array<string, mixed> Parsed post data.
 */
function bbp_xmlrpc_wp_insert_post_data( $post_data = array() ) {
	$post_id   = ! empty( $post_data['ID'] ) ? bbp_parse_int( $post_data['ID'] ) : 0;
	$post_type = isset( $post_data['post_type'] ) ? $post_data['post_type'] : '';

	if ( empty( $post_id ) || ! in_array( $post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return $post_data;
	}

	// Participants cannot move their edit window, including through ambiguous
	// local dates during a repeated daylight-saving hour.
	if ( ! current_user_can( 'moderate', $post_id ) ) {
		$post = get_post( $post_id );

		if ( ! empty( $post ) ) {
			$post_data['post_date']     = $post->post_date;
			$post_data['post_date_gmt'] = $post->post_date_gmt;
		}
	}

	$title     = bbp_get_string_arg( $post_data, 'post_title' );
	$content   = bbp_get_string_arg( $post_data, 'post_content' );
	$title     = wp_unslash( $title );
	$content   = wp_unslash( $content );
	$author_id = isset( $post_data['post_author'] ) ? bbp_parse_int( $post_data['post_author'] ) : 0;
	$is_public = ( bbp_get_topic_post_type() === $post_type )
		? bbp_is_topic_public( $post_id )
		: bbp_is_reply_public( $post_id );

	if ( $is_public && ! bbp_check_for_moderation( array(), $author_id, $title, $content ) ) {
		$post_data['post_status'] = bbp_get_pending_status_id();
	}

	return $post_data;
}
