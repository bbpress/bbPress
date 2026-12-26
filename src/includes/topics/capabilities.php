<?php

/**
 * bbPress Topic Capabilities.
 *
 * Used to map topic capabilities to WordPress's existing capabilities.
 *
 * @package bbPress
 * @subpackage Capabilities
 */

/**
 * Return topic capabilities.
 *
 * @since 2.0.0 bbPress (r2593)
 *
 * @return array<string, string> Topic capabilities.
 */
function bbp_get_topic_caps() {

	/**
	 * Filters the topic capabilities.
	 *
	 * @since 2.0.0 bbPress (r2593)
	 *
	 * @param array<string, string> $value Topic capabilities.
	 */
	return (array) apply_filters(
		'bbp_get_topic_caps',
		array(
			'create_posts'        => 'create_topics',
			'edit_posts'          => 'edit_topics',
			'edit_others_posts'   => 'edit_others_topics',
			'publish_posts'       => 'publish_topics',
			'read_private_posts'  => 'read_private_topics',
			'read_hidden_posts'   => 'read_hidden_topics',
			'delete_posts'        => 'delete_topics',
			'delete_others_posts' => 'delete_others_topics'
		)
	);
}

/**
 * Return topic tag capabilities.
 *
 * @since 2.0.0 bbPress (r2593)
 *
 * @return array<string, string> Topic tag capabilities.
 */
function bbp_get_topic_tag_caps() {

	/**
	 * Filters the topic tag capabilities.
	 *
	 * @since 2.0.0 bbPress (r2593)
	 *
	 * @param array<string, string> $value Topic tag capabilities.
	 */
	return (array) apply_filters(
		'bbp_get_topic_tag_caps',
		array(
			'manage_terms' => 'manage_topic_tags',
			'edit_terms'   => 'edit_topic_tags',
			'delete_terms' => 'delete_topic_tags',
			'assign_terms' => 'assign_topic_tags'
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
function bbp_map_topic_meta_caps( $caps = array(), $cap = '', $user_id = 0, $args = array() ) {

	// What capability is being checked?
	switch ( $cap ) {
		case 'create_topics' :
			$caps = bbp_user_can_post_in_forums( $user_id )
				? map_meta_cap( 'edit_topics', $user_id )
				: array( 'do_not_allow' );
			break;

		/** Reading ***********************************************************/

		case 'read_topic' :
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

					// Check the forum before the topic's own status.
					$forum_id = bbp_get_topic_forum_id( $_post->ID );
					if ( ! bbp_is_forum( $forum_id ) ) {
						// Let keymasters read orphaned content for repair.
						$caps = array( 'keep_gate' );
						break;
					}

					if ( bbp_is_forum_restricted_for_user( $forum_id, $user_id ) ) {
						$caps = array( 'do_not_allow' );
						break;
					}

					// Get caps for post type object
					$post_type = get_post_type_object( $_post->post_type );

					if ( ! $post_type ) {
						$caps = array( 'do_not_allow' );
						break;
					}

					// Post is public
					if ( in_array( $_post->post_status, bbp_get_public_topic_statuses(), true ) ) {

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

		case 'publish_topics'  :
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
		case 'edit_topics'        :
		case 'edit_others_topics' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( $cap );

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
		case 'edit_topic' :

			// Bail if no post ID
			if ( empty( $args[0] ) ) {
				break;
			}

			// Get the post.
			$_post = bbp_get_post_by_id( $args[0] );
			if ( ! empty( $_post ) ) {

				// Get caps for post type object
				$post_type = get_post_type_object( $_post->post_type );

				if ( ! $post_type ) {
					$caps = array( 'do_not_allow' );
					break;
				}

				$forum_id  = bbp_get_topic_forum_id( $_post->ID );

				// An auto-draft's first save creates a topic.
				if ( 'auto-draft' === $_post->post_status && ! bbp_user_can_post_in_forums( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Frozen forums permit edits only by Keymasters and Moderators.
				} elseif ( ! bbp_user_can_edit_in_forums( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Anonymous users cannot edit existing topics
				} elseif ( empty( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Add 'do_not_allow' cap if user is spam or deleted
				} elseif ( bbp_is_user_inactive( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// User cannot edit a topic in a restricted forum they cannot read
				} elseif ( bbp_is_forum_restricted_for_user( $forum_id, $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Moderators can always edit forum content
				} elseif ( user_can( $user_id, 'moderate', $_post->ID ) ) {
					$caps = array( 'spectate' );

				// User is author so allow edit if not in admin
				} elseif ( ! is_admin() && ( (int) $user_id === (int) $_post->post_author ) ) {

					// If merging or splitting...
					if ( bbp_is_topic_merge() || bbp_is_topic_split() ) {
						$caps = array( 'moderate' );

					// If editing...
					} elseif ( bbp_is_topic_edit() ) {

						// Only allow if not past the edit-lock period
						$caps = ! bbp_past_edit_lock( $_post->post_date_gmt )
							? array( $post_type->cap->edit_posts )
							: array( 'do_not_allow' );

					// Otherwise...
					} else {
						$caps = array( $post_type->cap->edit_posts );
					}

				// Unknown, so map to edit_others_posts
				} else {
					$caps = array( $post_type->cap->edit_others_posts );
				}
			}

			break;

		/** Deleting **********************************************************/

		case 'delete_topic' :

			// Bail if no post ID
			if ( empty( $args[0] ) ) {
				break;
			}

			// Get the post.
			$_post = bbp_get_post_by_id( $args[0] );
			if ( ! empty( $_post ) ) {

				// Get caps for post type object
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
		case 'delete_topics'         :
		case 'delete_others_topics'  :

			// Moderators can always delete
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( $cap );
			}

			break;

		/** Admin *************************************************************/

		case 'bbp_topics_admin' :
			$caps = array( 'edit_topics' );
			break;
	}
	$caps = bbp_parse_meta_caps( $caps );

	/**
	 * Filters the actual capabilities for meta capability.
	 *
	 * @since 2.2.0 bbPress (r4244)
	 *
	 * @param array<array-key, string> $caps Actual capabilities for meta capability.
	 * @param string $cap Capability name.
	 * @param int $user_id User id.
	 * @param list<mixed> $args Arguments.
	 */
	$caps = apply_filters( 'bbp_map_topic_meta_caps', $caps, $cap, $user_id, $args );

	return bbp_parse_meta_caps( $caps );
}

/**
 * Maps topic tag capabilities.
 *
 * @since 2.2.0 bbPress (r4244)
 * @since 2.6.19 bbPress (r7741) Keep term IDs separate from post moderation.
 * @since 2.7.0 bbPress (r8615) Optionally restrict existing topic tag changes.
 *
 * @param list<string> $caps Capabilities for meta capability.
 * @param string $cap Capability name.
 * @param int    $user_id User id.
 * @param list<mixed> $args Arguments.
 *
 * @return array<array-key, string> Actual capabilities for meta capability.
 */
function bbp_map_topic_tag_meta_caps( $caps, $cap, $user_id, $args ) {

	// What capability is being checked?
	switch ( $cap ) {

		/** Assignment ********************************************************/

		case 'assign_topic_tags' :

			// WordPress also passes term IDs here; only bbPress passes a topic context
			$is_topic_context = isset( $args[1] ) && ( 'topic' === $args[1] );
			$has_post         = ! empty( $args[0] );
			$_post            = $has_post ? bbp_get_post_by_id( $args[0] ) : null;
			$post_id          = $_post ? $_post->ID : 0;

			// Add 'do_not_allow' cap if user is spam or deleted
			if ( bbp_is_user_inactive( $user_id ) ) {
				$caps = array( 'do_not_allow' );

			// A supplied topic context must identify an existing topic
		} elseif ( $is_topic_context && $has_post && ( ! $_post || ! bbp_is_topic( $post_id ) ) ) {
				$caps = array( 'do_not_allow' );

			// Moderators can always assign
			} elseif ( user_can( $user_id, 'moderate', $post_id ) ) {
				$caps = array( $is_topic_context && ! user_can( $user_id, 'moderate' ) ? 'spectate' : 'moderate' );

			// Do not allow if topic tags are disabled
			} elseif ( ! bbp_allow_topic_tags() ) {
				$caps = array( 'do_not_allow' );

			// Optionally limit existing topic tags to the author
		} elseif ( $is_topic_context && $has_post && ( 'authors_only' === bbp_topic_tag_edit_scope() ) && ( ! $_post || ( (int) $user_id !== (int) $_post->post_author ) ) ) {
				$caps = array( 'do_not_allow' );
			}

			break;

		case 'remove_topic_tag' :

			$topic_id = ! empty( $args[0] )
				? bbp_get_topic_id( $args[0] )
				: 0;
			$tag_id   = ! empty( $args[1] ) ? bbp_parse_int( $args[1] ) : 0;
			$tag_id   = absint( $tag_id );

			// Do not allow invalid topic-tag relationships
			if ( empty( $topic_id ) || empty( $tag_id ) || ! has_term( $tag_id, bbp_get_topic_tag_tax_id(), $topic_id ) ) {
				$caps = array( 'do_not_allow' );

			// Add 'do_not_allow' cap if user is spam or deleted
			} elseif ( bbp_is_user_inactive( $user_id ) ) {
				$caps = array( 'do_not_allow' );

			// Moderators can always remove
			} elseif ( user_can( $user_id, 'moderate', $topic_id ) ) {
				$caps = array( user_can( $user_id, 'moderate' ) ? 'moderate' : 'spectate' );

			// Restrict removal to users who may assign tags to this topic
			} else {
				$caps = user_can( $user_id, 'assign_topic_tags', $topic_id, 'topic' )
					? array( 'assign_topic_tags' )
					: array( 'do_not_allow' );
			}

			break;

		/** Management ********************************************************/

		case 'manage_topic_tags' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;

		/** Editing ***********************************************************/

		case 'edit_topic_tags' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;

		case 'edit_topic_tag' :

			// Get the term
			$tag  = $args[0] ?? 0;
			$tag  = is_object( $tag ) ? $tag : bbp_parse_int( $tag );
			$_tag = $tag ? get_term( $tag, bbp_get_topic_tag_tax_id() ) : false;
			if ( $_tag instanceof WP_Term ) {

				// Add 'do_not_allow' cap if user is spam or deleted
				if ( bbp_is_user_inactive( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Moderators can always edit topic tags
				} elseif ( user_can( $user_id, 'moderate' ) ) {
					$caps = array( 'spectate' );

				// Fallback to edit_terms.
				} else {
					$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
					$caps     = $taxonomy instanceof WP_Taxonomy
						? array( $taxonomy->cap->edit_terms )
						: array( 'do_not_allow' );
				}
			} else {
				$caps = array( 'do_not_allow' );
			}

			break;

		/** Deleting **********************************************************/

		case 'delete_topic_tags' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;

		case 'delete_topic_tag' :

			// Get the term
			$tag  = $args[0] ?? 0;
			$tag  = is_object( $tag ) ? $tag : bbp_parse_int( $tag );
			$_tag = $tag ? get_term( $tag, bbp_get_topic_tag_tax_id() ) : false;
			if ( $_tag instanceof WP_Term ) {

				// Add 'do_not_allow' cap if user is spam or deleted
				if ( bbp_is_user_inactive( $user_id ) ) {
					$caps = array( 'do_not_allow' );

				// Moderators can always delete topic tags
				} elseif ( user_can( $user_id, 'moderate' ) ) {
					$caps = array( 'spectate' );

				// Fallback to delete_terms.
				} else {
					$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
					$caps     = $taxonomy instanceof WP_Taxonomy
						? array( $taxonomy->cap->delete_terms )
						: array( 'do_not_allow' );
				}
			} else {
				$caps = array( 'do_not_allow' );
			}

			break;

		/** Admin *************************************************************/

		case 'bbp_topic_tags_admin' :

			// Moderators can always edit
			if ( user_can( $user_id, 'moderate' ) ) {
				$caps = array( 'moderate' );
			}

			break;
	}
	$caps = bbp_parse_meta_caps( $caps );

	/**
	 * Filters the actual capabilities for meta capability.
	 *
	 * @since 2.2.0 bbPress (r4244)
	 *
	 * @param array<array-key, string> $caps Actual capabilities for meta capability.
	 * @param string $cap Capability name.
	 * @param int $user_id User id.
	 * @param list<mixed> $args Arguments.
	 */
	$caps = apply_filters( 'bbp_map_topic_tag_meta_caps', $caps, $cap, $user_id, $args );

	return bbp_parse_meta_caps( $caps );
}
