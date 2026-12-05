<?php

/**
 * bbPress Attachment Functions.
 *
 * Attachments are not enabled by bbPress by default. Support for plugins that
 * enable them is best-effort and ongoing, but is not guaranteed.
 *
 * @package bbPress
 * @subpackage Common
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Return an attachment's bbPress parent.
 *
 * @since 2.6.20 bbPress (r8010)
 *
 * @param int|WP_Post $attachment Attachment ID or post object.
 * @return WP_Post|false Parent post object, or false when the attachment does
 *                       not have a bbPress parent.
 */
function bbp_get_attachment_parent( $attachment = 0 ) {
	if ( empty( $attachment ) ) {
		return false;
	}

	$attachment = get_post( $attachment );

	if ( empty( $attachment ) || ( 'attachment' !== $attachment->post_type ) || empty( $attachment->post_parent ) ) {
		return false;
	}

	$parent = get_post( $attachment->post_parent );

	if ( empty( $parent ) || ! bbp_is_custom_post_type( $parent ) ) {
		return false;
	}

	return $parent;
}

/**
 * Check whether the current user can view an attachment with a bbPress parent.
 *
 * @since 2.6.20 bbPress (r8010)
 *
 * @param int|WP_Post $attachment Attachment ID or post object.
 * @return bool Whether the attachment can be viewed.
 */
function bbp_user_can_view_attachment( $attachment = 0 ) {
	$parent = bbp_get_attachment_parent( $attachment );

	return ! empty( $parent ) && bbp_user_can_view_attachment_parent( $parent );
}

/**
 * Check whether the current user can view a bbPress attachment parent.
 *
 * @since 2.6.22 bbPress (r8283)
 *
 * @param int|WP_Post $attachment_parent Parent post ID or object.
 * @return bool Whether the parent can be viewed.
 */
function bbp_user_can_view_attachment_parent( $attachment_parent = 0 ) {
	if ( empty( $attachment_parent ) ) {
		return false;
	}

	$parent = get_post( $attachment_parent );

	if ( empty( $parent ) || ! bbp_is_custom_post_type( $parent ) || bbp_get_password_required_id( $parent->ID ) ) {
		return false;
	}

	$controller = new BBP_REST_Attachment_Parent_Controller( $parent->post_type );

	return $controller->check_read_permission( $parent );
}

/**
 * Make inherited attachments private before permanently deleting their parent.
 *
 * WordPress treats an inherited attachment with a missing parent as public. Keep
 * retained bbPress attachments private when their forum, topic, or reply is
 * permanently deleted.
 *
 * @since 2.6.20 bbPress (r8016)
 *
 * @param int $post_id Parent post ID.
 * @return void
 */
function bbp_make_post_attachments_private( $post_id = 0 ) {
	$attachment_ids = bbp_get_child_ids_by_status( $post_id, 'attachment', 'inherit' );

	foreach ( $attachment_ids as $attachment_id ) {
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_status' => 'private',
			)
		);
	}
}

/**
 * Return the attachment ID from WordPress's normalized query variables.
 *
 * @since 2.6.20 bbPress (r8010)
 *
 * @return int Attachment ID, or zero when none was requested.
 */
function bbp_get_attachment_request_id() {
	$attachment_id = bbp_parse_int( get_query_var( 'attachment_id' ) );
	$attachment_id = abs( $attachment_id );

	// Core uses this exact value for attachment-to-file redirects.
	if ( empty( $attachment_id ) ) {
		$post_id       = bbp_parse_int( get_query_var( 'p' ) );
		$page_id       = bbp_parse_int( get_query_var( 'page_id' ) );
		$attachment_id = max( abs( $post_id ), abs( $page_id ) );
	}

	$wp_query = bbp_get_wp_query();
	$post     = null;

	if ( $wp_query instanceof WP_Query ) {
		$post = ( $wp_query->queried_object instanceof WP_Post )
			? $wp_query->queried_object
			: $wp_query->post;
	}

	// Invalid pagination may redirect using the resolved attachment object.
	if ( $post instanceof WP_Post && ( 'attachment' === $post->post_type ) && ( empty( $attachment_id ) || get_query_var( 'page' ) ) ) {
		$attachment_id = $post->ID;
	}

	return (int) $attachment_id;
}

/**
 * Prevent an attachment page from exposing media attached to restricted
 * bbPress content.
 *
 * @since 2.6.20 bbPress (r8010)
 * @return void
 */
function bbp_forum_enforce_attachments() {
	$wp_query = bbp_get_wp_query();

	// Bail if this is not a singular attachment
	if ( ! ( $wp_query instanceof WP_Query ) || ! $wp_query->is_singular() || empty( $wp_query->post ) || ( 'attachment' !== $wp_query->post->post_type ) ) {
		return;
	}

	$attachment = $wp_query->post;
	$parent     = bbp_get_attachment_parent( $attachment );

	// Attachments inherit bbPress visibility from their parent
	if ( $parent && ! bbp_user_can_view_attachment( $attachment ) ) {
		bbp_set_404( $wp_query );
	}
}

/**
 * Prevent object-by-ID oEmbed requests from disclosing restricted attachments.
 *
 * @since 2.6.20 bbPress (r8010)
 *
 * @param int $post_id Resolved post ID.
 * @return int Resolved post ID, or zero when access is denied.
 */
function bbp_filter_oembed_request_attachment_id( $post_id = 0 ) {
	$att_parent = bbp_get_attachment_parent( $post_id );

	if ( $att_parent && ! bbp_user_can_embed_post( $att_parent->ID ) ) {
		return 0;
	}

	return $post_id;
}

/**
 * Prevent canonical redirects from exposing restricted attachment URLs.
 *
 * @since 2.6.20 bbPress (r8010)
 *
 * @param string $redirect_url Proposed redirect URL.
 * @param string $requested_url Requested URL.
 * @return string|false Redirect URL, or false when access is denied.
 */
function bbp_do_not_redirect_restricted_attachments( $redirect_url = '', $requested_url = '' ) {
	if ( empty( $requested_url ) ) {
		return $redirect_url;
	}

	$attachment_id = bbp_get_attachment_request_id();
	$att_parent    = bbp_get_attachment_parent( $attachment_id );

	if ( $att_parent && ! bbp_user_can_view_attachment( $attachment_id ) ) {
		return false;
	}

	return $redirect_url;
}

/**
 * Reject comments on attachments whose bbPress parent is not visible.
 *
 * Leave comments_open() unchanged while preventing comment submission from
 * revealing the attachment URL in Core's redirect.
 *
 * @since 2.6.22 bbPress (r8314)
 *
 * @param int|string|WP_Error  $approved    Comment approval status.
 * @param array<string, mixed> $commentdata Comment data.
 * @return int|string|WP_Error Comment approval status or error.
 */
function bbp_reject_restricted_attachment_comments( $approved, $commentdata ) {
	if ( is_wp_error( $approved ) ) {
		return $approved;
	}

	$post_id = isset( $commentdata['comment_post_ID'] ) ? $commentdata['comment_post_ID'] : 0;
	$post_id = bbp_parse_int( $post_id );
	$parent  = bbp_get_attachment_parent( $post_id );

	if ( $parent && ! bbp_user_can_view_attachment_parent( $parent ) ) {
		return new WP_Error(
			'bbp_attachment_comment_forbidden',
			__( 'Sorry, you are not allowed to comment on this item.', 'bbpress' ),
			403
		);
	}

	return $approved;
}

/**
 * Check whether a query is the requested comment-feed shape.
 *
 * @since 2.6.22 bbPress (r8325)
 *
 * @param mixed $query       Possible WordPress query object.
 * @param bool  $is_singular Whether the query must be singular.
 * @return bool Whether this is the requested comment-feed shape.
 */
function bbp_is_attachment_comment_feed_query( $query, $is_singular ) {
	return ( $query instanceof WP_Query )
		&& $query->is_comment_feed()
		&& ( (bool) $is_singular === $query->is_singular() );
}

/**
 * Remove unreadable bbPress attachment comments from a comment-feed query.
 *
 * WordPress queries comment feeds separately from post visibility checks. Work
 * only on the comments Core already selected so authorization cost stays
 * bounded by the configured feed size, regardless of site history. Do not scan
 * older comments to backfill restricted entries: affected feeds intentionally
 * render fewer than the configured number of items.
 *
 * @since 2.6.22 bbPress (r8325)
 *
 * @param WP_Query $query WordPress query object.
 * @return int[] Unreadable attachment post IDs.
 */
function bbp_filter_attachment_comment_feed_query( $query ) {
	if ( empty( $query->comments ) ) {
		return array();
	}

	$comments        = array();
	$denied_post_ids = array();

	foreach ( $query->comments as $comment ) {
		$post = get_post( $comment->comment_post_ID );

		// Core joined this post already. Fail closed if it disappeared or errored.
		if ( empty( $post ) ) {
			continue;
		}

		if ( ( 'attachment' !== $post->post_type ) || empty( $post->post_parent ) ) {
			$comments[] = $comment;
			continue;
		}

		$parent = get_post( $post->post_parent );

		if ( empty( $parent ) || ! bbp_is_custom_post_type( $parent ) || bbp_user_can_view_attachment_parent( $parent ) ) {
			$comments[] = $comment;
		} else {
			$denied_post_ids[ $post->ID ] = true;
		}
	}

	$query->comments      = $comments;
	$query->comment_count = count( $query->comments );

	return bbp_parse_id_list( array_keys( $denied_post_ids ) );
}

/**
 * Exclude unreadable attachment posts from non-singular comment feeds.
 *
 * @since 2.6.22 bbPress (r8325)
 *
 * @param string[] $clauses Posts query clauses.
 * @param WP_Query $query   WordPress query object.
 * @return string[] Filtered posts query clauses.
 */
function bbp_filter_attachment_comment_feed_clauses( $clauses, $query ) {
	if ( ! bbp_is_attachment_comment_feed_query( $query, false ) ) {
		return $clauses;
	}

	$post_ids = bbp_filter_attachment_comment_feed_query( $query );

	if ( ! empty( $post_ids ) ) {
		$ids               = implode( ',', $post_ids );
		$clauses['where'] .= ' AND ' . bbp_db()->posts . ".ID NOT IN ({$ids})";
	}

	return $clauses;
}

/**
 * Exclude unreadable attachment posts from singular comment feeds.
 *
 * @since 2.6.22 bbPress (r8325)
 *
 * @param WP_Post[] $posts Queried posts.
 * @param WP_Query  $query WordPress query object.
 * @return WP_Post[] Filtered posts.
 */
function bbp_filter_attachment_comment_feed_posts( $posts, $query ) {
	if ( ! bbp_is_attachment_comment_feed_query( $query, true ) ) {
		return $posts;
	}

	$denied_post_ids = array_fill_keys( bbp_filter_attachment_comment_feed_query( $query ), true );
	$is_attachment_query = $query->is_attachment() || in_array( 'attachment', (array) $query->get( 'post_type' ), true );

	if ( empty( $denied_post_ids ) ) {
		// Normalize nonexistent attachment feeds for compatibility with old Core.
		if ( empty( $posts ) && $is_attachment_query ) {
			$query->is_attachment = false;
			$query->is_single     = false;
			$query->is_singular   = false;
		}

		return $posts;
	}

	$filtered_posts = array();

	foreach ( $posts as $post ) {
		if ( ! isset( $denied_post_ids[ $post->ID ] ) ) {
			$filtered_posts[] = $post;
		}
	}

	// Match a nonexistent attachment and avoid null singular checks in old Core.
	if ( empty( $filtered_posts ) ) {
		$query->is_attachment = false;
		$query->is_single     = false;
		$query->is_singular   = false;
	}

	return $filtered_posts;
}

/**
 * Use bbPress permissions with Core and Gutenberg attachment controllers.
 *
 * @since 2.7.0 bbPress (r7481)
 * @return void
 */
function bbp_register_rest_attachment_controller() {
	$post_type = get_post_type_object( 'attachment' );

	if ( empty( $post_type ) ) {
		return;
	}

	if ( 'WP_REST_Attachments_Controller' === $post_type->rest_controller_class ) {
		$post_type->rest_controller_class = 'BBP_REST_Attachments_Controller';
		return;
	}

	$gutenberg_controllers = array(
		'Gutenberg_REST_Attachments_Controller'     => 'BBP_REST_Gutenberg_Attachments_Controller',
		'Gutenberg_REST_Attachments_Controller_7_1' => 'BBP_REST_Gutenberg_Attachments_Controller_7_1',
	);
	$controller_class = $post_type->rest_controller_class;

	if ( isset( $gutenberg_controllers[ $controller_class ] ) && class_exists( $controller_class ) ) {
		$bridge_class = $gutenberg_controllers[ $controller_class ];

		if ( ! class_exists( $bridge_class, false ) ) {
			bbp_load_gutenberg_rest_attachment_controller( $controller_class );
		}

		if ( class_exists( $bridge_class, false ) ) {
			$post_type->rest_controller_class = $bridge_class;
		}
	}
}

/**
 * Mark REST media collection queries for bbPress attachment exclusion.
 *
 * Core counts attachments before applying per-item read permissions. Exclude
 * all bbPress attachments, including public ones, so collection totals cannot
 * reveal media whose parent is not visible to the current user. Individual
 * media requests continue to use their parent permission checks. When a plugin
 * extends bbPress parent classification, only unattached media is listed.
 *
 * @since 2.6.23 bbPress (r8653)
 *
 * @param array<string, mixed> $args Attachment query arguments.
 * @return array<string, mixed> Attachment query arguments.
 */
function bbp_filter_rest_attachment_query( $args ) {
	$args['_bbp_rest_attachment_collection'] = true;
	$args['suppress_filters']                = false;

	return $args;
}

/**
 * Exclude bbPress attachments from REST media collections and their totals.
 *
 * @since 2.6.23 bbPress (r8653)
 *
 * @param string   $where SQL WHERE clause.
 * @param WP_Query $query Posts query.
 * @return string SQL WHERE clause.
 */
function bbp_filter_rest_attachment_collection_where( $where, $query ) {
	if ( ! $query->get( '_bbp_rest_attachment_collection' ) ) {
		return $where;
	}

	$bbp_db = bbp_db();

	// Per-post parent classification cannot be represented in a collection query.
	if ( has_filter( 'bbp_is_custom_post_type' ) ) {
		return $where . " AND {$bbp_db->posts}.post_parent = 0";
	}

	$types        = array_values( bbp_get_post_types() );
	if ( empty( $types ) ) {
		return $where;
	}

	$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

	return $where . $bbp_db->prepare(
		" AND NOT EXISTS (
			SELECT 1 FROM {$bbp_db->posts} AS bbp_attachment_parent
			WHERE bbp_attachment_parent.ID = {$bbp_db->posts}.post_parent
				AND bbp_attachment_parent.post_type IN ({$placeholders})
		)",
		$types
	);
}

/**
 * REST API controller for bbPress attachment parents.
 *
 * bbPress post types may be attachment parents even when their own REST routes
 * are disabled.
 *
 * @since 2.6.20 bbPress (r8010)
 */
class BBP_REST_Attachment_Parent_Controller extends BBP_REST_Posts_Controller {

	/**
	 * Checks if a post type is allowed for attachment permission checks.
	 *
	 * @since 2.6.20 bbPress (r8010)
	 *
	 * @param WP_Post_Type|string $post_type Post type object or name.
	 * @return bool Whether the post type is allowed.
	 */
	protected function check_is_post_type_allowed( $post_type ) {
	if ( ! is_object( $post_type ) ) {
			$post_type = get_post_type_object( $post_type );
		}
		if ( ! ( $post_type instanceof WP_Post_Type ) ) {
			return false;
		}

		$types = array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() );

		if ( in_array( $post_type->name, $types, true ) ) {
			return true;
		}

		return parent::check_is_post_type_allowed( $post_type );
	}
}

/**
 * bbPress permission checks shared by Core and Gutenberg media controllers.
 *
 * @since 2.6.22 bbPress (r8302)
 */
trait BBP_REST_Attachment_Permissions {

	/**
	 * Check the requested bbPress parent before creating or moving media.
	 *
	 * @since 2.6.22 bbPress (r8283)
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @param int             $current_parent_id Current attachment parent ID, if any.
	 * @return true|WP_Error Whether the requested parent is accessible.
	 */
	private function check_requested_parent_permission( $request, $current_parent_id = 0 ) {
		$parent = ! empty( $request['post'] ) ? bbp_get_post_by_id( $request['post'] ) : null;

		if ( empty( $parent ) || ! bbp_is_custom_post_type( $parent ) ) {
			return true;
		}

		if ( ( (int) $current_parent_id !== $parent->ID && ! current_user_can( 'edit_post', $parent->ID ) ) || ! bbp_user_can_view_attachment_parent( $parent ) ) {
			return new WP_Error(
				'bbp_rest_cannot_edit_attachment_parent',
				esc_html__( 'You are not allowed to attach media to this forum content.', 'bbpress' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Check the requested parent when creating media.
	 *
	 * @since 2.6.22 bbPress (r8283)
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error Whether the media may be created.
	 */
	public function create_item_permissions_check( $request ) {
		$retval = parent::create_item_permissions_check( $request );

		return ( true === $retval )
			? $this->check_requested_parent_permission( $request )
			: $retval;
	}

	/**
	 * Check both the current and requested parents when updating media.
	 *
	 * @since 2.6.22 bbPress (r8283)
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error Whether the media may be updated.
	 */
	public function update_item_permissions_check( $request ) {
		$retval = parent::update_item_permissions_check( $request );

		if ( true !== $retval ) {
			return $retval;
		}

		$attachment = bbp_get_post_by_id( $request['id'] );

		return $this->check_requested_parent_permission( $request, $attachment ? $attachment->post_parent : 0 );
	}

	/**
	 * Require current bbPress parent access as well as attachment edit capability.
	 *
	 * @since 2.6.22 bbPress (r8283)
	 *
	 * @param WP_Post $post Attachment post object.
	 * @return bool Whether the attachment can be updated.
	 */
	protected function check_update_permission( $post ) {
		if ( ! parent::check_update_permission( $post ) ) {
			return false;
		}

		$parent = bbp_get_attachment_parent( $post );

		return empty( $parent ) || bbp_user_can_view_attachment_parent( $parent );
	}

	/**
	 * Require current bbPress parent access as well as attachment delete capability.
	 *
	 * @since 2.6.22 bbPress (r8283)
	 *
	 * @param WP_Post $post Attachment post object.
	 * @return bool Whether the attachment can be deleted.
	 */
	protected function check_delete_permission( $post ) {
		if ( ! parent::check_delete_permission( $post ) ) {
			return false;
		}

		$parent = bbp_get_attachment_parent( $post );

		return empty( $parent ) || bbp_user_can_view_attachment_parent( $parent );
	}

	/**
	 * Checks if an attachment can be read.
	 *
	 * @since 2.7.0 bbPress (r7481)
	 *
	 * @param WP_Post $post Attachment post object.
	 * @return bool Whether the attachment can be read.
	 */
	public function check_read_permission( $post ) {
		$post_type = get_post_type_object( $post->post_type );
		if ( ! ( $post_type instanceof WP_Post_Type ) || ! $this->check_is_post_type_allowed( $post_type ) ) {
			return false;
		}

		// Inherit bbPress permissions from the attachment parent
		if ( 'inherit' === $post->post_status ) {
			$parent = bbp_get_attachment_parent( $post );

			if ( $parent ) {
				return bbp_user_can_view_attachment( $post );
			}
		}

		return parent::check_read_permission( $post );
	}
}

/**
 * REST API controller for attachments to bbPress post types.
 *
 * @since 2.7.0 bbPress (r7481)
 */
class BBP_REST_Attachments_Controller extends WP_REST_Attachments_Controller {
	use BBP_REST_Attachment_Permissions;
}

/**
 * Declare the selected Gutenberg bridge after its parent controller loads.
 *
 * @since 2.6.22 bbPress (r8302)
 *
 * @param string $controller_class Gutenberg controller class name.
 * @return void
 */
function bbp_load_gutenberg_rest_attachment_controller( $controller_class ) {
	if ( 'Gutenberg_REST_Attachments_Controller' === $controller_class && class_exists( $controller_class, false ) && ! class_exists( 'BBP_REST_Gutenberg_Attachments_Controller', false ) ) {
		/**
		 * Apply bbPress permissions to Gutenberg's media-processing controller.
		 *
		 * @since 2.6.22 bbPress (r8302)
		 */
		class BBP_REST_Gutenberg_Attachments_Controller extends Gutenberg_REST_Attachments_Controller {
			use BBP_REST_Attachment_Permissions;
		}
	}

	if ( 'Gutenberg_REST_Attachments_Controller_7_1' === $controller_class && class_exists( $controller_class, false ) && ! class_exists( 'BBP_REST_Gutenberg_Attachments_Controller_7_1', false ) ) {
		/**
		 * Apply bbPress permissions to Gutenberg's WordPress 7.1 media controller.
		 *
		 * @since 2.6.22 bbPress (r8302)
		 */
		class BBP_REST_Gutenberg_Attachments_Controller_7_1 extends Gutenberg_REST_Attachments_Controller_7_1 {
			use BBP_REST_Attachment_Permissions;
		}
	}
}
