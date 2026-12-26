<?php

/**
 * bbPress Reply Capabilities.
 *
 * Used to map reply capabilities to WordPress's existing capabilities.
 *
 * @package bbPress
 * @subpackage Capabilities
 */

/**
 * Return reply capabilities.
 *
 * @since 2.0.0 bbPress (r2593)
 *
 * @return array<string, string> Reply capabilities.
 */
function bbp_get_reply_caps() {

	/**
	 * Filters the reply capabilities.
	 *
	 * @since 2.0.0 bbPress (r2593)
	 *
	 * @param array<string, string> $caps An array of reply capabilities with keys mapping to WordPress capabilities.
	 */
	return (array) apply_filters(
		'bbp_get_reply_caps',
		array(
			'create_posts'        => 'create_replies',
			'edit_posts'          => 'edit_replies',
			'edit_others_posts'   => 'edit_others_replies',
			'publish_posts'       => 'publish_replies',
			'read_private_posts'  => 'read_private_replies',
			'delete_posts'        => 'delete_replies',
			'delete_others_posts' => 'delete_others_replies'
		)
	);
}

/**
 * Maps topic capabilities.
 *
 * @since 2.2.0 bbPress (r4244)
 *
 * @param list<string> $caps    Capabilities for meta capability.
 * @param string $cap     Capability name.
 * @param int    $user_id User id.
 * @param list<mixed> $args    Arguments.
 *
 * @return array<array-key, string> Actual capabilities for meta capability.
 */
function bbp_map_reply_meta_caps( $caps = array(), $cap = '', $user_id = 0, $args = array() ) {

	// What capability is being checked?
	switch ( $cap ) {
		case 'create_replies' :
			$caps = bbp_user_can_post_in_forums( $user_id )
				? map_meta_cap( 'edit_replies', $user_id )
				: array( 'do_not_allow' );
			break;

		/** Reading ***********************************************************/

		case 'read_reply' :
			$can_read = user_can( $user_id, 'spectate' ) || bbp_is_anonymous();

			if ( ! $can_read && ! empty( $args[0] ) ) {
				/** This filter is documented in src/includes/forums/capabilities.php. */
				$can_read = (bool) apply_filters( 'bbp_allow_read_without_spectate', false, $user_id, bbp_parse_int( $args[0] ), $cap );
			}

			// User cannot spectate
			if ( ! $can_read ) {
				$caps = array( 'do_not_allow' );

			// Do some post ID based logic
			} else {

				// Bail if no post ID
				if ( empty( $args[0] ) ) {
					break;
				}

				// Get the post.
				$_post = bbp_get_post_by_id( $args[0] );
				if ( ! empty( $_post ) ) {

					// Reading the parent topic also checks its forum and ancestors.
					$topic_id = bbp_get_reply_topic_id( $_post->ID );
					if ( ! bbp_is_topic( $topic_id ) ) {
						// Let keymasters read orphaned content for repair.
						$caps = array( 'keep_gate' );
						break;
					}

					if ( ! user_can( $user_id, 'read_topic', $topic_id ) ) {
						$caps = array( 'do_not_allow' );
						break;
					}

					// Get post type object
					$post_type = get_post_type_object( $_post->post_type );

					if ( ! $post_type ) {
						$caps = array( 'do_not_allow' );
						break;
					}

					// Post is public
					if ( bbp_get_public_status_id() === $_post->post_status ) {

						// Anonymous users do not have caps, but can 'exist'
						if ( bbp_is_anonymous() ) {
							$caps = array( 'exist' );

						// Registered users need the 'spectate' cap
						} else {
							$caps = array( 'spectate' );
						}

					// User is author so allow read
					} elseif ( (int) $user_id === (int) $_post->post_author ) {
						$caps = array( 'spectate' );

					// Moderators can always edit forum content
					} elseif ( user_can( $user_id, 'moderate', $_post->ID ) ) {
						$caps = array( 'spectate' );

					// Unknown so map to private posts
					} else {
						$caps = array( $post_type->cap->read_private_posts );
					}
				}
			}

			break;

		/** Publishing ********************************************************/

		case 'publish_replies' :
			if ( ! bbp_user_can_post_in_forums( $user_id ) ) {
				$caps = array( 'do_not_allow' );
				break;
			}

			// Moderators can always publish
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;

		/** Editing ***********************************************************/

		// Used primarily in wp-admin
		case 'edit_replies'        :
		case 'edit_others_replies' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );

			// Otherwise, check forum
			} else {
				$forum_id = bbp_get_forum_id();

				// Moderators can always edit forum content
				if ( user_can( $user_id, 'moderate', $forum_id ) ) {
					$caps = array( 'spectate' );

				// Fallback to do_not_allow
				} else {
					$caps = array( 'do_not_allow' );
				}
			}

			break;

		// Used everywhere
		case 'edit_reply' :

			// Bail if no post ID
			if ( empty( $args[0] ) ) {
				break;
			}

			// Get the post.
			$_post = bbp_get_post_by_id( $args[0] );
			if ( ! empty( $_post ) ) {

				// Get post type object
				$post_type = get_post_type_object( $_post->post_type );

				if ( ! $post_type ) {
					$caps = array( 'do_not_allow' );
					break;
				}

				$forum_id  = bbp_get_reply_forum_id( $_post->ID );

				// An auto-draft's first save creates a reply.
				if ( 'auto-draft' === $_post->post_status && ! bbp_user_can_post_in_forums( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Frozen forums permit edits only by Keymasters and Moderators.
				} elseif ( ! bbp_user_can_edit_in_forums( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Anonymous users cannot edit existing replies
				} elseif ( empty( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Add 'do_not_allow' cap if user is spam or deleted
				} elseif ( bbp_is_user_inactive( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// User cannot edit a reply in a restricted forum they cannot read
				} elseif ( bbp_is_forum_restricted_for_user( $forum_id, $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Moderators can always edit forum content
				} elseif ( user_can( $user_id, 'moderate', $_post->ID ) ) {
					$caps = array( 'spectate' );

				// Allow author or mod to edit if not in admin, unless past edit lock time
				} elseif ( ! is_admin() && ( (int) $user_id === (int) $_post->post_author ) ) {

					// If editing...
					if ( bbp_is_reply_edit() ) {

						// Only allow if not past the edit-lock period
						$caps = ! bbp_past_edit_lock( $_post->post_date_gmt )
							? array( $post_type->cap->edit_posts )
							: array( 'do_not_allow' );

					// Otherwise...
					} else {
						$caps = array( $post_type->cap->edit_posts );
					}

				// Fallback to edit_others_posts.
				} else {
					$caps = array( $post_type->cap->edit_others_posts );
				}
			}

			break;

		/** Deleting **********************************************************/

		case 'delete_reply' :

			// Bail if no post ID
			if ( empty( $args[0] ) ) {
				break;
			}

			// Get the post
			$_post = bbp_get_post_by_id( $args[0] );
			if ( ! empty( $_post ) ) {

				// Get post type object
				$post_type = get_post_type_object( $_post->post_type );

				if ( ! $post_type ) {
					$caps = array( 'do_not_allow' );
					break;
				}

				// Add 'do_not_allow' cap if user is spam or deleted
				if ( bbp_is_user_inactive( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Moderators can always edit forum content
				} elseif ( user_can( $user_id, 'moderate', $_post->ID ) ) {
					$caps = array( 'spectate' );

				// User is author so allow delete if not in admin
				} elseif ( ! is_admin() && ( (int) $user_id === (int) $_post->post_author ) ) {
					$caps = array( $post_type->cap->delete_posts );

				// Unknown so map to delete_others_posts
				} else {
					$caps = array( $post_type->cap->delete_others_posts );
				}
			}

			break;

		// Moderation override
		case 'delete_replies'        :
		case 'delete_others_replies' :

			// Moderators can always delete
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;

		/** Admin *************************************************************/

		case 'bbp_replies_admin' :
			$caps = array( 'edit_replies' );
			break;
	}
	$caps = bbp_parse_meta_caps( $caps );

	/**
	 * Filters the Reply meta capabilities.
	 *
	 * @since 2.2.0 bbPress (r4244)
	 *
	 * @param array  $caps    The current capabilities being checked.
	 * @param string $cap     The capability being checked.
	 * @param int    $user_id The ID of the user whose capabilities are being checked.
	 * @param array  $args    Additional arguments provided for the capability check.
	 */
	$caps = apply_filters( 'bbp_map_reply_meta_caps', $caps, $cap, $user_id, $args );

	return bbp_parse_meta_caps( $caps );
}
