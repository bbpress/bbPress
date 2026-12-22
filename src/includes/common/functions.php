<?php

/**
 * bbPress Common Functions
 *
 * Common functions are ones that are used by more than one component, like
 * forums, topics, replies, users, topic tags, etc...
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Return array of bbPress registered post types
 *
 * @since 2.6.0 bbPress (r6814)
 *
 * @param array $args Array of arguments to pass into `get_post_types()`
 *
 * @return array
 */
function bbp_get_post_types( $args = array() ) {

	// Parse args
	$r = bbp_parse_args(
		$args,
		array(
			'source' => 'bbpress'
		),
		'get_post_types'
	);

	// Return post types
	return get_post_types( $r );
}

/**
 * Exclude bbPress content from WordPress public author discovery.
 *
 * WordPress counts published posts without checking their forum visibility.
 * A published topic or reply may belong to a private or hidden forum.
 *
 * @since 2.6.19 bbPress (r7710)
 *
 * @param array                $args    User query arguments.
 * @param WP_REST_Request|null $request Optional REST request.
 * @return array Filtered user query arguments.
 */
function bbp_exclude_forum_posts_from_user_query( $args, $request = null ) {
	if ( $request instanceof WP_REST_Request && current_user_can( 'list_users' ) ) {
		return $args;
	}

	if ( empty( $args['has_published_posts'] ) || ! is_array( $args['has_published_posts'] ) ) {
		return $args;
	}

	$args['has_published_posts'] = array_values( array_diff( $args['has_published_posts'], bbp_get_post_types() ) );

	// An empty post-type list would otherwise remove the author restriction.
	if ( empty( $args['has_published_posts'] ) ) {
		$args['include'] = array( 0 );
	}

	return $args;
}

/**
 * Exclude replies from non-public topics in WordPress discovery queries.
 *
 * @since 2.6.22 bbPress (r8276)
 *
 * @param array $query_args Query arguments.
 * @return array Query arguments.
 */
function bbp_exclude_replies_from_non_public_topics( $query_args = array() ) {
	$post_types = bbp_get_string_array_values( isset( $query_args['post_type'] ) ? $query_args['post_type'] : array() );

	if ( in_array( bbp_get_reply_post_type(), $post_types, true ) ) {
		$query_args['_bbp_public_topic_replies'] = true;
	}

	return $query_args;
}

/**
 * Exclude password-protected bbPress posts from WordPress sitemaps.
 *
 * Sitemaps are public listings even when a moderator or keymaster requests
 * them. Use the same password and forum-ancestry checks as bbPress search.
 *
 * @since 2.6.22 bbPress (r8317)
 *
 * @param array  $query_args Query arguments.
 * @param string $post_type  Sitemap post type.
 * @return array Query arguments.
 */
function bbp_exclude_password_protected_sitemap_posts( $query_args = array(), $post_type = '' ) {
	if ( ! in_array( $post_type, array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return $query_args;
	}

	$query_args['_bbp_password_protected_search']    = true;
	$query_args['_bbp_password_protected_forum_ids'] = bbp_get_password_protected_forum_ids();

	return $query_args;
}

/**
 * Exclude replies in non-public topics from public bbPress queries.
 *
 * Existing bbPress loops use a query flag to opt in. Generic public WordPress
 * main-query listings that include replies are protected automatically.
 *
 * @since 2.6.19 bbPress (r7618)
 * @since 2.6.20 bbPress (r8013) Protect public WordPress reply listings.
 *
 * @param string   $where       SQL WHERE clause.
 * @param WP_Query $posts_query Posts query.
 * @return string SQL WHERE clause.
 */
function bbp_public_topic_replies_where( $where = '', $posts_query = null ) {
	if ( ! $posts_query instanceof WP_Query ) {
		return $where;
	}

	// Existing bbPress loops opt in explicitly.
	$filter_replies = (bool) $posts_query->get( '_bbp_public_topic_replies' );

	// Protect generic public WordPress reply listings.
	if ( ! $filter_replies && $posts_query->is_main_query() && ! is_admin() && ! $posts_query->is_singular() && ! bbp_get_view_all( 'edit_others_replies' ) ) {
		$post_type_query_var = $posts_query->get( 'post_type' );
		$post_types          = bbp_get_string_array_values( $post_type_query_var );

		if ( ( 'any' === $post_type_query_var ) || ( empty( $post_types ) && $posts_query->is_search() ) ) {
			$post_types = get_post_types( array( 'exclude_from_search' => false ) );
		}

		$filter_replies = in_array( bbp_get_reply_post_type(), $post_types, true );
	}

	if ( ! $filter_replies ) {
		return $where;
	}

	$bbp_db   = bbp_db();
	$statuses = bbp_get_public_topic_statuses();
	$include_private = $posts_query->get( '_bbp_search_private_topic_replies' ) || ( $posts_query->is_main_query() && $posts_query->is_search() );
	if ( $include_private && current_user_can( 'read_private_topics' ) && ! is_feed() && ! $posts_query->is_feed() ) {
		$statuses[] = bbp_get_private_status_id();
	}

	if ( empty( $statuses ) ) {
		return $where . $bbp_db->prepare( " AND {$bbp_db->posts}.post_type <> %s", bbp_get_reply_post_type() );
	}

	$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$where .= $bbp_db->prepare(
		" AND ( {$bbp_db->posts}.post_type <> %s OR EXISTS ( SELECT 1 FROM {$bbp_db->posts} AS bbp_parent_topic WHERE bbp_parent_topic.ID = {$bbp_db->posts}.post_parent AND bbp_parent_topic.post_type = %s AND bbp_parent_topic.post_status IN ({$placeholders}) ) )",
		array_merge( array( bbp_get_reply_post_type(), bbp_get_topic_post_type() ), $statuses )
	);

	return $where;
}

/**
 * Exclude password-protected bbPress content from aggregate queries.
 *
 * Searches and sitemaps exclude post passwords and protected forum ancestry.
 * Other public listings exclude protected forum ancestry while leaving forum
 * records available for their password forms.
 *
 * @since 2.6.21 bbPress (r8133)
 * @since 2.6.22 bbPress (r8317) Apply the same checks to WordPress sitemaps.
 *
 * @param string   $where       SQL WHERE clause.
 * @param WP_Query $posts_query Posts query.
 * @return string SQL WHERE clause.
 */
function bbp_password_protected_search_where( $where = '', $posts_query = null ) {
	if ( ! $posts_query instanceof WP_Query ) {
		return $where;
	}

	$search    = (bool) $posts_query->get( '_bbp_password_protected_search' );
	$listing   = (bool) $posts_query->get( '_bbp_password_protected_listing' );
	$forum_ids = wp_parse_id_list( $posts_query->get( '_bbp_password_protected_forum_ids' ) );
	if ( ! $search && ! $listing ) {
		return $where;
	}

	$bbp_db = bbp_db();
	if ( $search ) {
		$where .= $bbp_db->prepare(
			" AND ( {$bbp_db->posts}.post_type NOT IN ( %s, %s, %s ) OR CHAR_LENGTH( {$bbp_db->posts}.post_password ) = 0 )",
			bbp_get_forum_post_type(),
			bbp_get_topic_post_type(),
			bbp_get_reply_post_type()
		);
	}

	// Metadata is a fallback, not a replacement for canonical forum ancestry.
	$topic_forum_sql = '';
	if ( ! empty( $forum_ids ) ) {
		$placeholders = implode( ', ', array_fill( 0, count( $forum_ids ), '%d' ) );
		if ( $search ) {
			$where .= $bbp_db->prepare(
				" AND ( {$bbp_db->posts}.post_type <> %s OR {$bbp_db->posts}.ID NOT IN ({$placeholders}) )",
				array_merge( array( bbp_get_forum_post_type() ), $forum_ids )
			);
		}
		$where .= $bbp_db->prepare(
			" AND ( {$bbp_db->posts}.post_type <> %s OR {$bbp_db->posts}.post_parent NOT IN ({$placeholders}) )",
			array_merge( array( bbp_get_topic_post_type() ), $forum_ids )
		);
		$topic_forum_sql = $bbp_db->prepare( " AND bbp_password_topic.post_parent NOT IN ({$placeholders})", $forum_ids );
	}

	// Follow reply ancestry without changing existing parent-topic status rules.
	$topic_password_sql = $search ? ' AND CHAR_LENGTH( bbp_password_topic.post_password ) = 0' : '';
	$where .= $bbp_db->prepare(
		" AND ( {$bbp_db->posts}.post_type <> %s OR EXISTS ( SELECT 1 FROM {$bbp_db->posts} AS bbp_password_topic WHERE bbp_password_topic.ID = {$bbp_db->posts}.post_parent AND bbp_password_topic.post_type = %s{$topic_password_sql}{$topic_forum_sql} ) )",
		bbp_get_reply_post_type(),
		bbp_get_topic_post_type()
	);

	return $where;
}

/** Password Protection *******************************************************/

/**
 * Return posts whose passwords may restrict a bbPress object.
 *
 * The post path includes the object, its containing topic and forum, and forum
 * ancestors. Other object types may add related posts through a filter.
 *
 * @since 2.6.23 bbPress (r8582)
 *
 * @param int|WP_Post|array<int|WP_Post> $object_id Optional. One or more objects. Defaults to the current post.
 * @param string $object_type Optional. Object type. Defaults to 'post'.
 * @return int[] Post IDs to inspect, from the object outward.
 */
function bbp_get_password_protected_object_ids( $object_id = 0, $object_type = 'post' ) {
	$post_ids        = array();
	$objects         = array();
	$seen_object_ids = array();
	$seen_forum_ids  = array();

	if ( 'post' === $object_type ) {
		if ( is_array( $object_id ) ) {
			$objects = array_filter( $object_id );
		} else {
			$objects[] = $object_id;
		}
	}

	/**
	 * Add post roots that may restrict another object type.
	 *
	 * These roots are appended to the built-in bbPress roots, then each root's
	 * bbPress ancestry is traversed. Extensions cannot remove built-in roots.
	 *
	 * @since 2.6.23 bbPress (r8582)
	 *
	 * @param int[] $additional_ids Related bbPress post IDs.
	 * @param int|WP_Post|array<int|WP_Post> $object_id Source object or objects.
	 * @param string $object_type Source object type.
	 */
	$additional_ids = (array) apply_filters( 'bbp_get_additional_password_protected_object_ids', array(), $object_id, $object_type );
	$objects        = array_merge( $objects, array_filter( $additional_ids ) );

	foreach ( $objects as $object ) {
		$post     = get_post( $object );
		$forum_id = 0;

		if ( ! empty( $post ) && bbp_is_custom_post_type( $post ) ) {
			$post_id = $post->ID;
			if ( isset( $seen_object_ids[ $post_id ] ) ) {
				continue;
			}

			$seen_object_ids[ $post_id ] = true;
			$post_ids[] = $post_id;

			if ( bbp_is_reply( $post_id ) ) {
				$post_ids[] = bbp_get_reply_topic_id( $post_id );
				$forum_id   = bbp_get_reply_forum_id( $post_id );
			} elseif ( bbp_is_topic( $post_id ) ) {
				$forum_id = bbp_get_topic_forum_id( $post_id );
			} elseif ( bbp_is_forum( $post_id ) ) {
				$forum_id = $post_id;
			}

			if ( ! empty( $forum_id ) && ! isset( $seen_forum_ids[ $forum_id ] ) ) {
				$seen_forum_ids[ $forum_id ] = true;
				$post_ids[] = $forum_id;
				$post_ids   = array_merge( $post_ids, bbp_get_forum_ancestors( $forum_id ) );
			}
		}
	}

	$post_ids = wp_parse_id_list( $post_ids );
	$post_ids = array_filter( $post_ids );

	return array_values( $post_ids );
}

/**
 * Check if a bbPress object or any of its parents is password protected.
 *
 * @since 2.6.17 bbPress (r7502)
 * @since 2.6.23 bbPress (r8582) Accept multiple post IDs.
 *
 * @param int|WP_Post|array<int|WP_Post> $object_id Optional. One or more objects. Defaults to the current post.
 * @param string $object_type Optional. Object type. Defaults to 'post'.
 * @return bool True if the object is password protected, otherwise false.
 */
function bbp_is_password_protected( $object_id = 0, $object_type = 'post' ) {
	$retval   = false;
	$post_ids = bbp_get_password_protected_object_ids( $object_id, $object_type );

	// Preserve the normalized ID passed to the existing result filter.
	if ( ( 'post' === $object_type ) && ! is_array( $object_id ) && ! empty( $post_ids ) ) {
		$post = get_post( $object_id );
		if ( ! empty( $post ) && bbp_is_custom_post_type( $post ) ) {
			$object_id = $post->ID;
		}
	}

	foreach ( $post_ids as $post_id ) {
		if ( ! empty( get_post_field( 'post_password', $post_id ) ) ) {
			$retval = true;
			break;
		}
	}

	// Filter & return
	return (bool) apply_filters( 'bbp_is_password_protected', $retval, $object_id, $object_type );
}

/**
 * Get the bbPress object or ancestor whose password is still required.
 *
 * @since 2.6.19 bbPress (r7669)
 * @since 2.6.23 bbPress (r8582) Accept multiple objects and object types.
 *
 * @param int|WP_Post|array<int|WP_Post> $object_id Optional. One or more objects. Defaults to the current post.
 * @param string $object_type Optional. Object type. Defaults to 'post'.
 * @return int Protected post ID, or zero if all passwords are satisfied.
 */
function bbp_get_password_required_id( $object_id = 0, $object_type = 'post' ) {
	static $checking_ids = array();

	$post = null;
	if ( ( 'post' === $object_type ) && ! is_array( $object_id ) ) {
		$post = get_post( $object_id );
	}

	// Avoid recursion while checking this post's own password.
	if ( ! empty( $post ) && isset( $checking_ids[ $post->ID ] ) ) {
		return 0;
	}

	// Check the object and its parents
	foreach ( bbp_get_password_protected_object_ids( $object_id, $object_type ) as $post_id ) {
		if ( isset( $checking_ids[ $post_id ] ) ) {
			continue;
		}
		$checking_ids[ $post_id ] = true;

		try {
			$required = post_password_required( $post_id );
		} finally {
			unset( $checking_ids[ $post_id ] );
		}

		if ( $required ) {
			return $post_id;
		}
	}

	return 0;
}

/**
 * Require passwords inherited from bbPress parent topics and forums.
 *
 * WordPress checks only the current post. Extend that check for bbPress posts
 * so Core content and excerpt rendering preserves the same password boundary
 * as bbPress templates.
 *
 * @since 2.6.21 bbPress (r8058)
 *
 * @param bool         $required Whether the current post requires a password.
 * @param WP_Post|null $post     Post object.
 * @return bool Whether the post or a bbPress ancestor requires a password.
 */
function bbp_filter_post_password_required( $required, $post = null ) {
	if ( $required || ! ( $post instanceof WP_Post ) || ! bbp_is_custom_post_type( $post ) ) {
		return $required;
	}

	return ( 0 !== bbp_get_password_required_id( $post ) );
}

/** URLs **********************************************************************/

/**
 * Return the unescaped redirect_to request value
 *
 * @bbPress (r4655)
 *
 * @return string The URL to redirect to, if set
 */
function bbp_get_redirect_to() {

	// Check 'redirect_to' request parameter
	$retval = ! empty( $_REQUEST['redirect_to'] )
		? $_REQUEST['redirect_to']
		: '';

	// Filter & return
	return apply_filters( 'bbp_get_redirect_to', $retval );
}

/**
 * Append 'view=all' to query string if it's already there from referer
 *
 * @since 2.0.0 bbPress (r2957)
 *
 * @param string $original_link Original Link to be modified
 * @param bool $force Override bbp_get_view_all() check
 * @return string The link with 'view=all' appended if necessary
 */
function bbp_add_view_all( $original_link = '', $force = false ) {

	// Are we appending the view=all vars?
	$link = ( bbp_get_view_all() || ! empty( $force ) )
		? add_query_arg( array( 'view' => 'all' ), $original_link )
		: $original_link;

	// Filter & return
	return apply_filters( 'bbp_add_view_all', $link, $original_link );
}

/**
 * Remove 'view=all' from query string
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param string $original_link Original Link to be modified
 * @return string The link with 'view=all' appended if necessary
 */
function bbp_remove_view_all( $original_link = '' ) {

	// Remove `view' argument
	$link = remove_query_arg( 'view', $original_link );

	// Filter & return
	return apply_filters( 'bbp_remove_view_all', $link, $original_link );
}

/**
 * If current user can and is viewing all topics/replies
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param string $cap Capability used to ensure user can view all
 *
 * @return bool Whether current user can and is viewing all
 */
function bbp_get_view_all( $cap = 'moderate' ) {
	$retval = ( ( ! empty( $_GET['view'] ) && ( 'all' === $_GET['view'] ) && current_user_can( $cap ) ) );

	// Filter & return
	return (bool) apply_filters( 'bbp_get_view_all', (bool) $retval, $cap );
}

/**
 * If current user can view all topics/replies for a specific forum or topic.
 *
 * A global capability or moderation of the object permits the view. The object
 * check must use `moderate`, since editing capabilities can use forum request
 * context instead of the supplied object ID.
 *
 * @since 2.6.22 bbPress (r8308)
 *
 * @param string $cap       Global capability used to ensure user can view all.
 * @param int    $object_id Forum or topic ID. Zero checks the global capability.
 * @return bool Whether current user can and is viewing all for the object.
 */
function bbp_get_view_all_for_object( $cap, $object_id ) {
	$object_id = absint( $object_id );
	if ( empty( $object_id ) ) {
		return bbp_get_view_all( $cap );
	}

	$retval = ! empty( $_GET['view'] ) && ( 'all' === $_GET['view'] ) && ( current_user_can( $cap ) || current_user_can( 'moderate', $object_id ) );

	return (bool) apply_filters( 'bbp_get_view_all', (bool) $retval, $cap );
}

/**
 * Assist pagination by returning correct page number
 *
 * @since 2.0.0 bbPress (r2634)
 *
 * @return int Current page number
 */
function bbp_get_paged() {
	$wp_query = bbp_get_wp_query();

	// Check the query var
	if ( get_query_var( 'paged' ) ) {
		$paged = get_query_var( 'paged' );

	// Check query paged
	} elseif ( ! empty( $wp_query->query['paged'] ) ) {
		$paged = $wp_query->query['paged'];
	}

	// Paged found
	if ( ! empty( $paged ) ) {
		return (int) $paged;
	}

	// Default to first page
	return 1;
}

/** Misc **********************************************************************/

/**
 * Return the unique non-empty values of an array as a list.
 *
 * @since 2.6.0 bbPress (r6481)
 * @since 2.6.22 bbPress (r8341) Return values with consecutive numeric keys.
 *
 * @param array $array Array to get values of
 *
 * @return array
 */
// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.arrayFound -- Preserve the public parameter name for PHP 8 named arguments.
function bbp_get_unique_array_values( $array = array() ) {
	return array_values( array_unique( array_filter( $array ) ) );
}

/**
 * Return the non-empty string values of an array.
 *
 * @since 2.6.17 bbPress (r7506)
 *
 * @param mixed $arr Value or array to get string values of
 *
 * @return list<non-empty-string> Non-empty string values.
 */
function bbp_get_string_array_values( $arr = array() ) {
	$retval = array();

	foreach ( (array) $arr as $value ) {
		if ( is_string( $value ) && ( '' !== $value ) ) {
			$retval[] = $value;
		}
	}

	return $retval;
}

/**
 * Fix date pairs for new topics and replies.
 *
 * WordPress derives the GMT date from the local date, which cannot distinguish
 * between occurrences of a repeated daylight-saving hour. Start with the
 * current GMT date instead, and derive its unambiguous local date.
 *
 * This compatibility shim may become unnecessary if WordPress Core resolves
 * default post dates from GMT instead of local time.
 *
 * @since 2.6.22 bbPress (r8261)
 *
 * @see https://core.trac.wordpress.org/ticket/34435
 *
 * @param array $data                Processed post data.
 * @param array $postarr             Sanitized post data.
 * @param array $unsanitized_postarr Original post data.
 * @param bool  $update              Whether this is an existing post.
 * @return array Filtered post data.
 */
function bbp_fix_new_post_date_pairs( $data = array(), $postarr = array(), $unsanitized_postarr = array(), $update = true ) {
	$zero_date = '0000-00-00 00:00:00';

	if (
		! empty( $update )
		|| ! isset( $data['post_type'], $data['post_status'] )
		|| ! in_array( $data['post_type'], array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true )
		|| ( ! empty( $unsanitized_postarr['post_date'] ) && ( $zero_date !== $unsanitized_postarr['post_date'] ) )
		|| ( ! empty( $unsanitized_postarr['post_date_gmt'] ) && ( $zero_date !== $unsanitized_postarr['post_date_gmt'] ) )
	) {
		return $data;
	}

	$date_floating_statuses = get_post_stati( array( 'date_floating' => true ) );

	if ( ( bbp_get_pending_status_id() !== $data['post_status'] ) && in_array( $data['post_status'], $date_floating_statuses, true ) ) {
		return $data;
	}

	$post_date_gmt = current_time( 'mysql', true );
	$post_date     = get_date_from_gmt( $post_date_gmt );

	$data['post_date']         = $data['post_modified']     = $post_date;
	$data['post_date_gmt']     = $data['post_modified_gmt'] = $post_date_gmt;

	return $data;
}

/**
 * Set the GMT date for pending topics and replies.
 *
 * WordPress leaves the GMT date empty for pending posts, which can cause a
 * later status change to replace the original post date.
 *
 * @since 2.6.21 bbPress (r8038)
 *
 * @param array $data Post data
 * @return array Filtered post data
 */
function bbp_set_pending_post_date_gmt( $data = array() ) {
	if (
		isset( $data['post_type'], $data['post_status'], $data['post_date'], $data['post_date_gmt'] )
		&& in_array( $data['post_type'], array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true )
		&& ( bbp_get_pending_status_id() === $data['post_status'] )
		&& ( '0000-00-00 00:00:00' === $data['post_date_gmt'] )
	) {
		$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
	}

	return $data;
}

/**
 * Fix post author id on post save
 *
 * When a logged in user changes the status of an anonymous reply or topic, or
 * edits it, the post_author field is set to the logged in user's id. This
 * function fixes that.
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array $data Post data
 * @param array $postarr Original post array (includes post id)
 * @return array Data
 */
function bbp_fix_post_author( $data = array(), $postarr = array() ) {

	// Post is not being updated or the post_author is already 0, return
	if ( empty( $postarr['ID'] ) || empty( $data['post_author'] ) ) {
		return $data;
	}

	// Post is not a topic or reply, return
	if ( ! in_array( $data['post_type'], array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return $data;
	}

	// Is the post by an anonymous user?
	if (
		( bbp_get_topic_post_type() === $data['post_type'] && ! bbp_is_topic_anonymous( $postarr['ID'] ) )
		||
		( bbp_get_reply_post_type() === $data['post_type'] && ! bbp_is_reply_anonymous( $postarr['ID'] ) )
	) {
		return $data;
	}

	// The post is being updated. It is a topic or a reply and is written by an anonymous user.
	// Set the post_author back to 0
	$data['post_author'] = 0;

	return $data;
}

/**
 * Remember the status to restore when a topic or reply is unspammed.
 *
 * For new submissions, use the status chosen before the pre-insert filters
 * ran. For existing posts, use the current status.
 *
 * @since 2.6.26 bbPress (r8813)
 *
 * @param int    $post_id Topic or reply ID.
 * @param string $status  Status before the post was marked as spam.
 * @return int|false Meta ID on success, false on failure.
 */
function bbp_save_pre_spam_status( $post_id, $status ) {

	// A post submitted directly as spam has no earlier status to restore.
	if ( bbp_get_spam_status_id() === $status ) {
		$status = bbp_get_public_status_id();
	}

	return add_post_meta( $post_id, '_bbp_spam_meta_status', $status );
}

/**
 * Get the most recently added value for a post meta key.
 *
 * WordPress returns values in order of ascending meta ID. Requesting a
 * single value would give us the oldest one.
 *
 * @since 2.6.26 bbPress (r8815)
 *
 * @param int    $post_id Post ID.
 * @param string $key     Post meta key.
 * @return mixed Most recent value, or false if the key has no values.
 */
function bbp_get_last_post_meta( $post_id, $key ) {
	$values = get_post_meta( $post_id, $key, false );

	return is_array( $values ) ? end( $values ) : $values;
}

/**
 * Get the status immediately before the most recent Spam action.
 *
 * A post in Spam can be trashed and marked as spam again. The earlier
 * status still applies when the original Spam action is undone.
 *
 * @since 2.6.26 bbPress (r8815)
 *
 * @param int $post_id Topic or reply ID.
 * @return string Previous status, falling back to public if no history remains.
 */
function bbp_get_pre_spam_status( $post_id ) {
	$status = bbp_get_last_post_meta( $post_id, '_bbp_spam_meta_status' );

	if ( is_string( $status ) && ! empty( $status ) ) {
		return $status;
	}

	// A saved trash record also tells us where the post came from.
	$trash = bbp_get_last_post_meta( $post_id, '_bbp_spam_meta_trash' );
	if ( is_array( $trash ) && ! empty( $trash['status'] ) ) {
		return bbp_get_trash_status_id();
	}

	// Keep the original fallback for posts without a usable history.
	return bbp_get_public_status_id();
}

/**
 * Remove only the most recent value saved for a Spam action.
 *
 * @since 2.6.26 bbPress (r8815)
 *
 * @param int    $post_id Topic or reply ID.
 * @param string $key     Spam metadata to remove, 'status' or 'trash'.
 * @return void
 */
function bbp_delete_last_spam_meta( $post_id, $key ) {

	// Keep the history if the post could not leave spam.
	if ( empty( $post_id ) || ( bbp_get_spam_status_id() === get_post_status( $post_id ) ) ) {
		return;
	}

	$meta_key = '_bbp_spam_meta_' . $key;
	$values   = get_post_meta( $post_id, $meta_key, false );

	// An ordinary Spam action has just one entry.
	if ( ! is_array( $values ) || ( count( $values ) < 2 ) ) {
		delete_post_meta( $post_id, $meta_key );
		return;
	}

	// Deleting by value would remove every matching row, including older
	// trips through the trash with the same status or timestamp.
	$bbp_db  = bbp_db();
	$meta_id = $bbp_db->get_var(
		$bbp_db->prepare(
			"SELECT meta_id FROM {$bbp_db->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
			$post_id,
			$meta_key
		)
	);

	if ( ! empty( $meta_id ) ) {
		delete_metadata_by_mid( 'post', (int) $meta_id );
	}
}

/**
 * Set missing trash metadata when a topic or reply first enters the Trash.
 *
 * wp_trash_post() skips posts already in the Trash. Give WordPress a date
 * for scheduled cleanup and default to pending moderation on restore.
 *
 * This callback may move from `new_to_trash` to a bbPress action in the future.
 *
 * @since 2.6.26 bbPress (r8818)
 *
 * @param WP_Post|null $post Post object, or null if the post no longer exists.
 * @return void
 */
function bbp_set_initial_trash_meta( $post ) {

	// Most posts leaving spam do not go to the Trash
	if ( ! ( $post instanceof WP_Post ) || ( bbp_get_trash_status_id() !== $post->post_status ) ) {
		return;
	}

	// Bail if this is not a topic or reply
	if ( ! in_array( $post->post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return;
	}

	// Preserve any existing trash date or restore status
	add_post_meta( $post->ID, '_wp_trash_meta_status', bbp_get_pending_status_id(), true );
	add_post_meta( $post->ID, '_wp_trash_meta_time',   time(),                      true );
}

/**
 * Remember how to restore a trashed topic or reply before marking it as spam.
 *
 * WordPress clears trash metadata when a post leaves the trash, even if
 * bbPress only moves it to spam temporarily.
 *
 * @since 2.6.26 bbPress (r8811)
 *
 * @param int $post_id Topic or reply ID.
 * @return void
 */
function bbp_save_trash_meta_before_spam( $post_id = 0 ) {

	// Only trashed posts have a second status to restore
	if ( empty( $post_id ) || ( bbp_get_trash_status_id() !== get_post_status( $post_id ) ) ) {
		return;
	}

	$status = bbp_get_last_post_meta( $post_id, '_wp_trash_meta_status' );
	if ( ! is_string( $status ) || ( '' === $status ) ) {
		return;
	}

	$trash = array(
		'status'   => $status,
		'time'     => bbp_get_last_post_meta( $post_id, '_wp_trash_meta_time' ),
		'comments' => metadata_exists( 'post', $post_id, '_wp_trash_meta_comments_status' ),
	);

	add_post_meta( $post_id, '_bbp_spam_meta_trash', $trash );
}

/**
 * Restore the original trash metadata when a topic or reply returns from spam.
 *
 * @since 2.6.26 bbPress (r8811)
 *
 * @param int $post_id Topic or reply ID.
 * @return void
 */
function bbp_restore_trash_meta_after_spam( $post_id = 0 ) {

	// Bail if the update failed
	if ( empty( $post_id ) ) {
		return;
	}

	$trash = bbp_get_last_post_meta( $post_id, '_bbp_spam_meta_trash' );
	if ( ! is_array( $trash ) ) {

		// A spam filter can delay a new post's first trip to the Trash.
		bbp_set_initial_trash_meta( get_post( $post_id ) );
		return;
	}

	bbp_delete_last_spam_meta( $post_id, 'trash' );

	// Older versions of WordPress leave the original metadata in place
	if ( ( bbp_get_trash_status_id() !== get_post_status( $post_id ) ) || metadata_exists( 'post', $post_id, '_wp_trash_meta_status' ) ) {
		return;
	}

	if ( ! empty( $trash['status'] ) && is_string( $trash['status'] ) ) {
		update_post_meta( $post_id, '_wp_trash_meta_status', $trash['status'] );
	}

	if ( ! empty( $trash['time'] ) ) {
		add_post_meta( $post_id, '_wp_trash_meta_time', $trash['time'], true );
	}

	// WordPress also restored the comments when the post left the trash
	if ( ! empty( $trash['comments'] ) && ! metadata_exists( 'post', $post_id, '_wp_trash_meta_comments_status' ) ) {
		wp_trash_post_comments( $post_id );
	}
}

/**
 * Use the previous status when restoring a forum, topic, or reply.
 *
 * Fixes an issue since WordPress 5.6.0. See
 * {@link https://bbpress.trac.wordpress.org/ticket/3433}.
 *
 * @since 2.6.10 bbPress (r7234)
 *
 * @param string $new_status      New status to use when untrashing. Default: 'draft'
 * @param int    $post_id         Post ID
 * @param string $previous_status Previous post status from '_wp_trash_meta_status' meta key. Default: 'pending'
 */
function bbp_fix_untrash_post_status( $new_status = 'draft', $post_id = 0, $previous_status = 'pending' ) {

	// Bail if not a forum, topic, or reply
	if ( ! bbp_is_forum( $post_id ) && ! bbp_is_topic( $post_id ) && ! bbp_is_reply( $post_id ) ) {
		return $new_status;
	}

	// Older versions of WordPress can keep more than one trip to the trash.
	// Only override the oldest status when an earlier Spam action remains.
	if ( metadata_exists( 'post', $post_id, '_bbp_spam_meta_trash' ) ) {
		$latest = bbp_get_last_post_meta( $post_id, '_wp_trash_meta_status' );
		if ( bbp_get_spam_status_id() === $latest ) {
			return $latest;
		}
	}

	// Prefer the previous status, falling back to the new status
	$retval = ! empty( $previous_status )
		? $previous_status
		: $new_status;

	return $retval;
}

/**
 * Update related counts when a topic or reply is created or changes status.
 *
 * @since 2.6.17 bbPress (r7451)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post $post       Post object.
 */
function bbp_update_counts_on_transition_post_status( $new_status = '', $old_status = '', $post = false ) {

	/**
	 * Short-circuits count updates for a persisted post-status transition.
	 *
	 * Returning a non-null value prevents the normal topic and reply count
	 * updates. This allows integrations with custom post-status lifecycles or
	 * count storage to replace the complete transition operation.
	 *
	 * @since 2.6.17 bbPress (r7478)
	 *
	 * @param null|bool $check      Whether to short-circuit count updates.
	 * @param string    $new_status New post status.
	 * @param string    $old_status Old post status.
	 * @param WP_Post   $post       Post object.
	 */
	$check = apply_filters( 'bbp_pre_update_counts_on_transition_post_status', null, $new_status, $old_status, $post );
	if ( null !== $check ) {
		return (bool) $check;
	}

	// Bail if the status did not change
	if ( $new_status === $old_status ) {
		return;
	}

	$is_new = ( 'new' === $old_status );

	// Topic counts
	if ( bbp_get_topic_post_type() === $post->post_type ) {
		$was_public        = in_array( $old_status, bbp_get_public_topic_statuses(), true );
		$is_public         = in_array( $new_status, bbp_get_public_topic_statuses(), true );
		$was_hidden        = in_array( $old_status, bbp_get_non_public_topic_statuses(), true );
		$is_hidden         = in_array( $new_status, bbp_get_non_public_topic_statuses(), true );
		$public_difference = (int) $is_public - (int) $was_public;
		$hidden_difference = (int) $is_hidden - (int) $was_hidden;

		// A new topic or count boundary crossing changes at least one count
		if ( ! empty( $public_difference ) || ! empty( $hidden_difference ) ) {
			$forum_id = $is_new
				? $post->post_parent
				: bbp_get_topic_forum_id( $post->ID );

			// Update the forum's public topic count
			if ( ! empty( $forum_id ) && ! empty( $public_difference ) ) {
				bbp_bump_forum_topic_count( $forum_id, $public_difference );
			}

			// Update the forum's hidden topic count
			if ( ! empty( $forum_id ) && ! empty( $hidden_difference ) ) {
				bbp_bump_forum_topic_count_hidden( $forum_id, $hidden_difference );
			}

			// User counts only include public topics
			if ( ! empty( $public_difference ) ) {
				bbp_bump_user_topic_count( $post->post_author, $public_difference );
			}

			// Apply every public reply when its topic crosses the public boundary
			if ( ! $is_new && ! empty( $forum_id ) && ! empty( $public_difference ) ) {
				$reply_count      = bbp_get_topic_reply_count( $post->ID, true );
				$reply_difference = $reply_count * $public_difference;

				if ( ! empty( $reply_difference ) ) {
					bbp_bump_forum_reply_count( $forum_id, $reply_difference );
				}
			}
		}

	// Reply counts
	} elseif ( bbp_get_reply_post_type() === $post->post_type ) {
		$was_public        = in_array( $old_status, bbp_get_public_reply_statuses(), true );
		$is_public         = in_array( $new_status, bbp_get_public_reply_statuses(), true );
		$was_hidden        = in_array( $old_status, bbp_get_non_public_reply_statuses(), true );
		$is_hidden         = in_array( $new_status, bbp_get_non_public_reply_statuses(), true );
		$public_difference = (int) $is_public - (int) $was_public;
		$hidden_difference = (int) $is_hidden - (int) $was_hidden;

		// A new reply or count boundary crossing changes at least one count
		if ( ! empty( $public_difference ) || ! empty( $hidden_difference ) ) {
			$topic_id = $is_new
				? $post->post_parent
				: bbp_get_reply_topic_id( $post->ID );
			$forum_id = $is_new
				? bbp_get_topic_forum_id( $topic_id )
				: bbp_get_reply_forum_id( $post->ID );
			$forum_public_difference = bbp_is_topic_public( $topic_id )
				? $public_difference
				: 0;

			// Update the topic's public reply count
			if ( ! empty( $topic_id ) && ! empty( $public_difference ) ) {
				bbp_bump_topic_reply_count( $topic_id, $public_difference );
			}

			// Update the topic's hidden reply count
			if ( ! empty( $topic_id ) && ! empty( $hidden_difference ) ) {
				bbp_bump_topic_reply_count_hidden( $topic_id, $hidden_difference );
			}

			// Update the forum's public reply count
			if ( ! empty( $forum_id ) && ! empty( $forum_public_difference ) ) {
				bbp_bump_forum_reply_count( $forum_id, $forum_public_difference );
			}

			// Update the forum's hidden reply count
			if ( ! empty( $forum_id ) && ! empty( $hidden_difference ) ) {
				bbp_bump_forum_reply_count_hidden( $forum_id, $hidden_difference );
			}

			// User counts only include public replies
			if ( ! empty( $public_difference ) ) {
				bbp_bump_user_reply_count( $post->post_author, $public_difference );
			}
		}
	}
}

/**
 * Check a date against the length of time something can be edited.
 *
 * It is recommended to leave $utc set to true and to work with UTC/GMT dates.
 * Turning this off will use the WordPress offset which is likely undesirable.
 *
 * @since 2.0.0 bbPress (r3134)
 * @since 2.6.0 bbPress (r6868) Inverted some logic and added unit tests
 *
 * @param string  $datetime Gets run through strtotime()
 * @param boolean $utc      Default true. Is the timestamp in UTC?
 *
 * @return bool True by default, if date is past, or editing is disabled.
 */
function bbp_past_edit_lock( $datetime = '', $utc = true ) {

	// Default value
	$retval = true;

	// Check if date and editing is allowed
	if ( bbp_allow_content_edit() ) {

		// Get number of minutes to allow editing for
		$minutes = bbp_get_edit_lock();

		// 0 minutes means forever, so can never be past edit-lock time
		if ( 0 === $minutes ) {
			$retval = false;

		// Checking against a specific datetime
		} elseif ( ! empty( $datetime ) ) {

			// Period of time
			$lockable = "+{$minutes} minutes";
			if ( true === $utc ) {
				$lockable .= ' UTC';
			}

			// Now
			$cur_time = current_time( 'timestamp', $utc ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

			// Get the duration in seconds
			$duration  = strtotime( $lockable ) - $cur_time;

			// Diff the times down to seconds
			$lock_time = strtotime( $lockable, $cur_time );
			$past_time = strtotime( $datetime, $cur_time );
			$diff_time = ( $lock_time - $past_time ) - $duration;

			// Check if less than lock time
			if ( $diff_time < $duration ) {
				$retval = false;
			}
		}
	}

	// Filter & return
	return (bool) apply_filters( 'bbp_past_edit_lock', $retval, $datetime, $utc );
}

/**
 * Get number of days something should remain trashed for before it is cleaned
 * up by WordPress Cron. If set to 0, items will skip trash and be deleted
 * immediately.
 *
 * @since 2.6.0 bbPress (r6432)
 *
 * @param string $context Provide context for additional filtering
 * @return int Number of days items remain in trash
 */
function bbp_get_trash_days( $context = 'forum' ) {

	// Sanitize the context
	$context = sanitize_key( $context );

	// Check the WordPress constant
	$days    = defined( 'EMPTY_TRASH_DAYS' )
		? (int) EMPTY_TRASH_DAYS
		: 30;

	// Filter & return
	return (int) apply_filters( 'bbp_get_trash_days', $days, $context );
}

/** Statistics ****************************************************************/

/**
 * Get the forum statistics
 *
 * @since 2.0.0 bbPress (r2769)
 * @since 2.6.0 bbPress (r6055)  Added:
 *                               `count_pending_topics`
 *                               `count_pending_replies`
 * @since 2.6.10 bbPress (r7235) Renamed:
 *                                `count_trashed_topics`  to `count_trash_topics`
 *                                `count_trashed_replies` to `count_trash_replies`
 *                                `count_spammed_topics`  to `count_spam_topics`
 *                                `count_spammed_replies` to `count_spam_replies`
 *                               Added:
 *                                `count_hidden_topics`
 *                                `count_hidden_replies`
 *
 * @param array $args Optional. The function supports these arguments (all
 *                    default to true):
 *
 *  - count_users:           Count users?
 *  - count_forums:          Count forums?
 *  - count_topics:          Count topics? If set to false, private, spam and
 *                           trash topics are also not counted.
 *  - count_pending_topics:  Count pending topics? (only counted if the current
 *                           user has edit_others_topics cap)
 *  - count_private_topics:  Count private topics? (only counted if the current
 *                           user has read_private_topics cap)
 *  - count_hidden_topics:   Count hidden topics? (only counted if the current
 *                           user has read_hidden_forums cap)
 *  - count_spam_topics:     Count spam topics? (only counted if the current
 *                           user has edit_others_topics cap)
 *  - count_trash_topics:    Count trash topics? (only counted if the current
 *                           user has view_trash cap)
 *  - count_replies:         Count replies? If set to false, private, spam and
 *                           trash replies are also not counted.
 *  - count_pending_replies: Count pending replies? (only counted if the current
 *                           user has edit_others_replies cap)
 *  - count_private_replies: Count private replies? (only counted if the current
 *                           user has read_private_replies cap)
 *  - count_hidden_replies:  Count hidden replies? (only counted if the current
 *                           user has read_hidden_forums cap)
 *  - count_spam_replies:    Count spam replies? (only counted if the current
 *                           user has edit_others_replies cap)
 *  - count_trash_replies:   Count trash replies? (only counted if the current
 *                           user has view_trash cap)
 *  - count_tags:            Count tags? If set to false, empty tags are also
 *                           not counted
 *  - count_empty_tags:      Count empty tags?
 *
 * @return array Array of statistics
 */
function bbp_get_statistics( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(

			// Users
			'count_users'           => true,

			// Forums
			'count_forums'          => true,

			// Topics
			'count_topics'          => true,
			'count_pending_topics'  => true,
			'count_private_topics'  => true,
			'count_spam_topics'     => true,
			'count_trash_topics'    => true,
			'count_hidden_topics'   => true,

			// Replies
			'count_replies'         => true,
			'count_pending_replies' => true,
			'count_private_replies' => true,
			'count_spam_replies'    => true,
			'count_trash_replies'   => true,
			'count_hidden_replies'  => true,

			// Topic tags
			'count_tags'            => true,
			'count_empty_tags'      => true

		),
		'get_statistics'
	);

	// Defaults
	$topic_count        = $topic_count_hidden    = 0;
	$reply_count        = $reply_count_hidden    = 0;
	$topic_tag_count    = $empty_topic_tag_count = 0;
	$hidden_topic_title = $hidden_reply_title    = '';

	// Post statuses
	$publish = bbp_get_public_status_id();
	$closed  = bbp_get_closed_status_id();
	$pending = bbp_get_pending_status_id();
	$private = bbp_get_private_status_id();
	$hidden  = bbp_get_hidden_status_id();
	$spam    = bbp_get_spam_status_id();
	$trash   = bbp_get_trash_status_id();

	// Users
	$user_count = ! empty( $r['count_users'] )
		? bbp_get_total_users()
		: 0;

	// Forums
	$forum_count = ! empty( $r['count_forums'] )
		? wp_count_posts( bbp_get_forum_post_type() )->{$publish}
		: 0;

	// Default capabilities
	$caps = array(
		'view_trash'           => false,
		'read_private_topics'  => false,
		'read_hidden_forums'   => false,
		'edit_others_topics'   => false,
		'read_private_replies' => false,
		'edit_others_replies'  => false,
		'edit_topic_tags'      => false
	);

	// Get capabilities
	foreach ( array_keys( $caps ) as $cap ) {
		$caps[ $cap ] = current_user_can( $cap );
	}

	// Topics
	if ( ! empty( $r['count_topics'] ) ) {

		// Count all topics
		$all_topics  = wp_count_posts( bbp_get_topic_post_type() );

		// Published (publish + closed)
		$topic_count = $all_topics->{$publish} + $all_topics->{$closed};

		// Declare empty arrays
		$topics = $topic_titles = array_fill_keys( bbp_get_non_public_topic_statuses(), '' );

		// Pending
		if ( ! empty( $r['count_pending_topics'] ) && ! empty( $caps['edit_others_topics'] ) ) {
			$topics[ $pending ]       = bbp_number_not_negative( $all_topics->{$pending} );
			/* translators: %s: Number of pending topics */
			$topic_titles[ $pending ] = sprintf( esc_html__( 'Pending: %s', 'bbpress' ), bbp_number_format_i18n( $topics[ $pending ] ) );
		}

		// Private
		if ( ! empty( $r['count_private_topics'] ) && ! empty( $caps['read_private_topics'] ) ) {
			$topics[ $private ]       = bbp_number_not_negative( $all_topics->{$private} );
			/* translators: %s: Number of private topics */
			$topic_titles[ $private ] = sprintf( esc_html__( 'Private: %s', 'bbpress' ), bbp_number_format_i18n( $topics[ $private ] ) );
		}

		// Hidden
		if ( ! empty( $r['count_hidden_topics'] ) && ! empty( $caps['read_hidden_forums'] ) ) {
			$topics[ $hidden ]       = bbp_number_not_negative( $all_topics->{$hidden} );
			/* translators: %s: Number of hidden topics */
			$topic_titles[ $hidden ] = sprintf( esc_html__( 'Hidden: %s', 'bbpress' ), bbp_number_format_i18n( $topics[ $hidden ] ) );
		}

		// Spam
		if ( ! empty( $r['count_spam_topics'] ) && ! empty( $caps['edit_others_topics'] ) ) {
			$topics[ $spam ]       = bbp_number_not_negative( $all_topics->{$spam} );
			/* translators: %s: Number of spam topics */
			$topic_titles[ $spam ] = sprintf( esc_html__( 'Spammed: %s', 'bbpress' ), bbp_number_format_i18n( $topics[ $spam ] ) );
		}

		// Trash
		if ( ! empty( $r['count_trash_topics'] ) && ! empty( $caps['view_trash'] ) ) {
			$topics[ $trash ]       = bbp_number_not_negative( $all_topics->{$trash} );
			/* translators: %s: Number of trashed topics */
			$topic_titles[ $trash ] = sprintf( esc_html__( 'Trashed: %s', 'bbpress' ), bbp_number_format_i18n( $topics[ $trash ] ) );
		}

		// Total hidden (pending, private, hidden, spam, trash)
		$topic_count_hidden = array_sum( array_filter( $topics ) );

		// Compile the hidden topic title
		$hidden_topic_title = implode( ' | ', array_filter( $topic_titles ) );
	}

	// Replies
	if ( ! empty( $r['count_replies'] ) ) {

		// Count all replies
		$all_replies = wp_count_posts( bbp_get_reply_post_type() );

		// Published
		$reply_count = $all_replies->{$publish};

		// Declare empty arrays
		$replies = $reply_titles = array_fill_keys( bbp_get_non_public_reply_statuses(), '' );

		// Pending
		if ( ! empty( $r['count_pending_replies'] ) && ! empty( $caps['edit_others_replies'] ) ) {
			$replies[ $pending ]      = bbp_number_not_negative( $all_replies->{$pending} );
			/* translators: %s: Number of pending replies */
			$reply_titles[ $pending ] = sprintf( esc_html__( 'Pending: %s', 'bbpress' ), bbp_number_format_i18n( $replies[ $pending ] ) );
		}

		// Private
		if ( ! empty( $r['count_private_replies'] ) && ! empty( $caps['read_private_replies'] ) ) {
			$replies[ $private ]      = bbp_number_not_negative( $all_replies->{$private} );
			/* translators: %s: Number of private replies */
			$reply_titles[ $private ] = sprintf( esc_html__( 'Private: %s', 'bbpress' ), bbp_number_format_i18n( $replies[ $private ] ) );
		}

		// Hidden
		if ( ! empty( $r['count_hidden_replies'] ) && ! empty( $caps['read_hidden_forums'] ) ) {
			$replies[ $hidden ]      = bbp_number_not_negative( $all_replies->{$hidden} );
			/* translators: %s: Number of hidden replies */
			$reply_titles[ $hidden ] = sprintf( esc_html__( 'Hidden: %s', 'bbpress' ), bbp_number_format_i18n( $replies[ $hidden ] ) );
		}

		// Spam
		if ( ! empty( $r['count_spam_replies'] ) && ! empty( $caps['edit_others_replies'] ) ) {
			$replies[ $spam ]      = bbp_number_not_negative( $all_replies->{$spam} );
			/* translators: %s: Number of spam replies */
			$reply_titles[ $spam ] = sprintf( esc_html__( 'Spammed: %s', 'bbpress' ), bbp_number_format_i18n( $replies[ $spam ] ) );
		}

		// Trash
		if ( ! empty( $r['count_trash_replies'] ) && ! empty( $caps['view_trash'] ) ) {
			$replies[ $trash ]      = bbp_number_not_negative( $all_replies->{$trash} );
			/* translators: %s: Number of trashed replies */
			$reply_titles[ $trash ] = sprintf( esc_html__( 'Trashed: %s', 'bbpress' ), bbp_number_format_i18n( $replies[ $trash ] ) );
		}

		// Total hidden (pending, private, hidden, spam, trash)
		$reply_count_hidden = array_sum( array_filter( $replies ) );

		// Compile the hidden replies title
		$hidden_reply_title = implode( ' | ', $reply_titles );
	}

	// Topic Tags
	if ( ! empty( $r['count_tags'] ) && bbp_allow_topic_tags() ) {

		// Get the topic-tag taxonomy ID
		$tt_id = bbp_get_topic_tag_tax_id();

		// Get the count
		$topic_tag_count = wp_count_terms(
			array(
				'taxonomy'   => $tt_id,
				'hide_empty' => true
			)
		);

		// Empty tags
		if ( ! empty( $r['count_empty_tags'] ) && ! empty( $caps['edit_topic_tags'] ) ) {
			$empty_topic_tag_count = wp_count_terms( $tt_id ) - $topic_tag_count;
		}
	}

	// Tally the tallies
	$counts = compact(
		'user_count',
		'forum_count',
		'topic_count',
		'topic_count_hidden',
		'reply_count',
		'reply_count_hidden',
		'topic_tag_count',
		'empty_topic_tag_count'
	);

	// Define return value
	$statistics = array();

	// Loop through and store the integer and i18n formatted counts
	foreach ( $counts as $key => $count ) {
		$not_negative               = bbp_number_not_negative( $count );
		$statistics[ $key ]         = bbp_number_format_i18n( $not_negative );
		$statistics[ "{$key}_int" ] = $not_negative;
	}

	// Add the hidden (topic/reply) count title attribute strings
	$statistics['hidden_topic_title'] = $hidden_topic_title;
	$statistics['hidden_reply_title'] = $hidden_reply_title;

	// Filter & return
	return (array) apply_filters( 'bbp_get_statistics', $statistics, $r, $args );
}

/** New/edit topic/reply helpers **********************************************/

/**
 * Set a normal bbPress revision author to the author of its parent post.
 *
 * @since 2.6.21 bbPress (r8078)
 *
 * @param array $data Post data.
 * @return array Post data.
 */
function bbp_filter_revision_post_author( $data = array() ) {
	if ( isset( $data['post_type'], $data['post_parent'] ) && ( 'revision' === $data['post_type'] ) && ! empty( $data['post_parent'] ) ) {
		$parent = get_post( $data['post_parent'] );

		if ( ! empty( $parent ) && in_array( $parent->post_type, bbp_get_post_types(), true ) && ( empty( $data['post_name'] ) || ( false === strpos( $data['post_name'], '-autosave-v1' ) ) ) ) {
			$data['post_author'] = (int) $parent->post_author;
		}
	}

	return $data;
}

/**
 * Save the original bbPress post before its first logged edit.
 *
 * Supports every registered bbPress post type. Autosaves are not counted as
 * normal revisions.
 *
 * @since 2.6.21 bbPress (r8078)
 *
 * @param int $post_id Post ID.
 * @return int|WP_Error|false|null Revision ID on success. False if a normal
 *                                 revision already exists. Null if the ID or
 *                                 post type is invalid, revisions are disabled,
 *                                 or WordPress skips the save. WP_Error on
 *                                 failure.
 */
function bbp_save_initial_post_revision( $post_id = 0 ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 ) {
		return null;
	}

	$post = get_post( $post_id );

	if ( empty( $post ) || ! in_array( $post->post_type, bbp_get_post_types(), true ) ) {
		return null;
	}

	$revisions = wp_get_post_revisions(
		$post_id,
		array(
			'name'           => "{$post_id}-revision-v1",
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	if ( ! empty( $revisions ) ) {
		return false;
	}

	$filter_added = false === has_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' );
	if ( $filter_added ) {
		add_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' );
	}

	try {
		$revision_id = wp_save_post_revision( $post_id );
	} finally {
		if ( $filter_added ) {
			remove_filter( 'wp_insert_post_data', 'bbp_filter_revision_post_author' );
		}
	}

	return $revision_id;
}

/**
 * Filter anonymous post data
 *
 * We use REMOTE_ADDR here directly. If you are behind a proxy, you should
 * ensure that it is properly set, such as in wp-config.php, for your
 * environment. See {@link https://core.trac.wordpress.org/ticket/9235}
 *
 * Note that bbp_pre_anonymous_filters() is responsible for sanitizing each
 * of the filtered core anonymous values here.
 *
 * If there are any errors, those are directly added to {@link bbPress:errors}
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array $args Optional. If no args are there, then $_POST values are
 * @return bool|array False on errors, values in an array on success
 */
function bbp_filter_anonymous_post_data( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'bbp_anonymous_name'    => ! empty( $_POST['bbp_anonymous_name']    ) ? $_POST['bbp_anonymous_name'] : false,
			'bbp_anonymous_email'   => ! empty( $_POST['bbp_anonymous_email']   ) ? $_POST['bbp_anonymous_email'] : false,
			'bbp_anonymous_website' => ! empty( $_POST['bbp_anonymous_website'] ) ? $_POST['bbp_anonymous_website'] : false,
		),
		'filter_anonymous_post_data'
	);

	// Strip invalid characters
	$r = bbp_sanitize_anonymous_post_author( $r );

	// Filter name
	$r['bbp_anonymous_name'] = apply_filters( 'bbp_pre_anonymous_post_author_name', $r['bbp_anonymous_name'] );
	if ( empty( $r['bbp_anonymous_name'] ) ) {
		bbp_add_error( 'bbp_anonymous_name',  __( '<strong>Error</strong>: Invalid author name.', 'bbpress' ) );
	}

	// Filter email address
	$r['bbp_anonymous_email'] = apply_filters( 'bbp_pre_anonymous_post_author_email', $r['bbp_anonymous_email'] );
	if ( empty( $r['bbp_anonymous_email'] ) ) {
		bbp_add_error( 'bbp_anonymous_email', __( '<strong>Error</strong>: Invalid email address.', 'bbpress' ) );
	}

	// Website is optional (can be empty)
	$r['bbp_anonymous_website'] = apply_filters( 'bbp_pre_anonymous_post_author_website', $r['bbp_anonymous_website'] );

	// Filter & return
	return (array) apply_filters( 'bbp_filter_anonymous_post_data', $r, $args );
}

/**
 * Sanitize an array of anonymous post author data
 *
 * @since 2.6.0 bbPress (r6400)
 *
 * @param array $anonymous_data
 * @return array
 */
function bbp_sanitize_anonymous_post_author( $anonymous_data = array() ) {

	// Make sure anonymous data is an array
	if ( ! is_array( $anonymous_data ) ) {
		$anonymous_data = array();
	}

	// Map meta data to comment fields (as guides for stripping invalid text)
	$fields = array(
		'bbp_anonymous_name'    => 'comment_author',
		'bbp_anonymous_email'   => 'comment_author_email',
		'bbp_anonymous_website' => 'comment_author_url'
	);

	// Setup a new return array
	$r = $anonymous_data;

	// Get the database
	$bbp_db = bbp_db();

	// Strip invalid text from fields
	foreach ( $fields as $bbp_field => $comment_field ) {
		if ( ! empty( $r[ $bbp_field ] ) ) {
			$r[ $bbp_field ] = $bbp_db->strip_invalid_text_for_column( $bbp_db->comments, $comment_field, $r[ $bbp_field ] );
		}
	}

	// Filter & return
	return (array) apply_filters( 'bbp_sanitize_anonymous_post_author', $r, $anonymous_data );
}

/**
 * Update the relevant meta-data for an anonymous post author
 *
 * @since 2.6.0 bbPress (r6400)
 *
 * @param int    $post_id
 * @param array  $anonymous_data
 * @param string $post_type
 */
function bbp_update_anonymous_post_author( $post_id = 0, $anonymous_data = array(), $post_type = '' ) {

	// Maybe look for anonymous
	if ( empty( $anonymous_data ) ) {
		$anonymous_data = bbp_filter_anonymous_post_data();
	}

	// Sanitize parameters
	$post_id   = (int) $post_id;
	$post_type = sanitize_key( $post_type );

	// Bail if missing required data
	if ( empty( $post_id ) || empty( $post_type ) || empty( $anonymous_data ) ) {
		return;
	}

	// Parse arguments against default values
	$r = bbp_parse_args(
		$anonymous_data,
		array(
			'bbp_anonymous_name'    => '',
			'bbp_anonymous_email'   => '',
			'bbp_anonymous_website' => '',
		),
		"update_{$post_type}"
	);

	// Update all anonymous metas
	foreach ( $r as $anon_key => $anon_value ) {

		// Update, or delete if empty
		! empty( $anon_value )
			? update_post_meta( $post_id, '_' . $anon_key, (string) $anon_value, false )
			: delete_post_meta( $post_id, '_' . $anon_key );
	}
}

/**
 * Check for duplicate topics/replies
 *
 * Check to make sure that a user is not making a duplicate post
 *
 * @since 2.0.0 bbPress (r2763)
 *
 * @param array $post_data Contains information about the comment
 * @return bool True if it is not a duplicate, false if it is
 */
function bbp_check_for_duplicate( $post_data = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$post_data,
		array(
			'post_author'    => 0,
			'post_type'      => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ),
			'post_parent'    => 0,
			'post_content'   => '',
			'post_status'    => bbp_get_trash_status_id(),
			'anonymous_data' => array()
		),
		'check_for_duplicate'
	);

	// No duplicate checks for those who can throttle
	if ( user_can( (int) $r['post_author'], 'throttle' ) ) {
		return true;
	}

	// Get the DB
	$bbp_db = bbp_db();

	// Default clauses
	$join = $where = '';

	// Check for anonymous post
	if ( empty( $r['post_author'] ) && ( ! empty( $r['anonymous_data'] ) && ! empty( $r['anonymous_data']['bbp_anonymous_email'] ) ) ) {

		// Sanitize the email address for querying
		$email = sanitize_email( $r['anonymous_data']['bbp_anonymous_email'] );

		// Only proceed
		if ( ! empty( $email ) && is_email( $email ) ) {

			// Get the meta SQL
			$clauses = get_meta_sql(
				array(
					array(
						'key'   => '_bbp_anonymous_email',
						'value' => $email,
					)
				),
				'post',
				$bbp_db->posts,
				'ID'
			);

			// Set clauses
			$join  = $clauses['join'];

			// "'", "%", "$" and are valid characters in email addresses
			$where = $bbp_db->remove_placeholder_escape( $clauses['where'] );
		}
	}

	// Unslash $r to pass through DB->prepare()
	//
	// @see: https://bbpress.trac.wordpress.org/ticket/2185/
	// @see: https://core.trac.wordpress.org/changeset/23973/
	$r = wp_unslash( $r );

	// Prepare duplicate check query
	$query  = "SELECT ID FROM {$bbp_db->posts} {$join}";
	$query .= $bbp_db->prepare('WHERE post_type = %s AND post_status != %s AND post_author = %d AND post_content = %s', $r['post_type'], $r['post_status'], $r['post_author'], $r['post_content'] );
	$query .= ! empty( $r['post_parent'] )
		? $bbp_db->prepare( ' AND post_parent = %d', $r['post_parent'] )
		: '';
	$query .= $where;
	$query .= ' LIMIT 1';
	$dupe   = apply_filters( 'bbp_check_for_duplicate_query', $query, $r );

	// Dupe found
	if ( $bbp_db->get_var( $dupe ) ) {
		do_action( 'bbp_check_for_duplicate_trigger', $post_data );
		return false;
	}

	// Dupe not found
	return true;
}

/**
 * Check for flooding
 *
 * Check to make sure that a user is not making too many posts in a short amount
 * of time.
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}
 * @param int $author_id Optional. Supply if it's a post by a logged in user.
 *                        Do not supply if supplying $anonymous_data.
 * @return bool True if there is no flooding, false if there is
 */
function bbp_check_for_flood( $anonymous_data = array(), $author_id = 0 ) {

	// Allow for flood check to be skipped
	if ( apply_filters( 'bbp_bypass_check_for_flood', false, $anonymous_data, $author_id ) ) {
		return true;
	}

	// Option disabled. No flood checks.
	$throttle_time = get_option( '_bbp_throttle_time' );
	if ( empty( $throttle_time ) || ! bbp_allow_content_throttle() ) {
		return true;
	}

	// User is anonymous, so check a transient based on the IP
	if ( ! empty( $anonymous_data ) ) {
		$last_posted = get_transient( '_bbp_' . bbp_current_author_ip() . '_last_posted' );

		if ( ! empty( $last_posted ) && ( time() < ( $last_posted + $throttle_time ) ) ) {
			return false;
		}

	// User is logged in, so check their last posted time
	} elseif ( ! empty( $author_id ) ) {
		$author_id   = (int) $author_id;
		$last_posted = bbp_get_user_last_posted( $author_id );

		if ( ! empty( $last_posted ) && ( time() < ( $last_posted + $throttle_time ) ) && ! user_can( $author_id, 'throttle' ) ) {
			return false;
		}
	} else {
		return false;
	}

	return true;
}

/**
 * Checks topics and replies against the discussion moderation of blocked keys
 *
 * @since 2.1.0 bbPress (r3581)
 *
 * @param array $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}
 * @param int $author_id Topic or reply author ID
 * @param string $title The title of the content
 * @param string $content The content being posted
 * @param mixed  $strict  False for moderation_keys. True for disallowed_keys.
 *                        String for custom keys.
 * @return bool True if test is passed, false if fail
 */
function bbp_check_for_moderation( $anonymous_data = array(), $author_id = 0, $title = '', $content = '', $strict = false ) {

	// Custom moderation option key
	if ( is_string( $strict ) ) {
		$strict = sanitize_key( $strict );

		// Use custom key
		if ( ! empty( $strict ) ) {
			$hook_name   = $strict;
			$option_name = "{$strict}_keys";

		// Key was invalid, so default to moderation keys
		} else {
			$strict = false;
		}
	}

	// Strict mode uses WordPress "blacklist" settings
	if ( true === $strict ) {
		$hook_name   = 'blacklist';
		$option_name = 'disallowed_keys';

	// Non-strict uses WordPress "moderation" settings
	} elseif ( false === $strict ) {
		$hook_name   = 'moderation';
		$option_name = 'moderation_keys';
	}

	// Allow for moderation check to be skipped
	if ( apply_filters( "bbp_bypass_check_for_{$hook_name}", false, $anonymous_data, $author_id, $title, $content, $strict ) ) {
		return true;
	}

	// Maybe perform some author-specific capability checks
	if ( ! empty( $author_id ) ) {

		// Bail if user is a keymaster
		if ( bbp_is_user_keymaster( $author_id ) ) {
			return true;

		// Bail if user can moderate
		// https://bbpress.trac.wordpress.org/ticket/2726
		} elseif ( ( false === $strict ) && user_can( $author_id, 'moderate' ) ) {
			return true;
		}
	}

	// Define local variable(s)
	$_post     = array();
	$match_out = '';

	/** Max Links *************************************************************/

	// Only check max_links when not being strict
	if ( false === $strict ) {
		$max_links = get_option( 'comment_max_links' );
		if ( ! empty( $max_links ) ) {

			// How many links?
			$num_links = preg_match_all( '/(http|ftp|https):\/\//i', $content, $match_out );

			// Allow for bumping the max to include the user's URL
			if ( ! empty( $_post['url'] ) ) {
				$num_links = apply_filters( 'comment_max_links_url', $num_links, $_post['url'], $content );
			}

			// Das ist zu viele links!
			if ( $num_links >= $max_links ) {
				return false;
			}
		}
	}

	/** Moderation ************************************************************/

	/**
	 * Filters the bbPress moderation keys.
	 *
	 * @since 2.6.0 bbPress (r6855)
	 *
	 * @param string $moderation List of moderation keys. One per new line.
	 */
	$moderation = apply_filters( "bbp_{$hook_name}_keys", trim( get_option( $option_name ) ) );

	// Bail if no words to look for
	if ( empty( $moderation ) ) {
		return true;
	}

	/** User Data *************************************************************/

	// Map anonymous user data
	if ( ! empty( $anonymous_data ) ) {
		$_post['author'] = $anonymous_data['bbp_anonymous_name'];
		$_post['email']  = $anonymous_data['bbp_anonymous_email'];
		$_post['url']    = $anonymous_data['bbp_anonymous_website'];

	// Map current user data
	} elseif ( ! empty( $author_id ) ) {

		// Get author data
		$user = get_userdata( $author_id );

		// If data exists, map it
		if ( ! empty( $user ) ) {
			$_post['author'] = $user->display_name;
			$_post['email']  = $user->user_email;
			$_post['url']    = $user->user_url;
		}
	}

	// Current user IP and user agent
	$_post['user_ip'] = bbp_current_author_ip();
	$_post['user_ua'] = bbp_current_author_ua();

	// Post title and content
	$_post['title']   = $title;
	$_post['content'] = $content;

	// Ensure HTML tags are not being used to bypass the moderation list.
	$_post['comment_without_html'] = wp_strip_all_tags( $content );

	/** Words *****************************************************************/

	// Get words separated by new lines
	$words = explode( "\n", $moderation );

	// Loop through words
	foreach ( (array) $words as $word ) {

		// Trim the whitespace from the word
		$word = trim( $word );

		// Skip empty lines
		if ( empty( $word ) ) {
			continue;
		}

		// Do some escaping magic so that '#' chars in the
		// spam words don't break things:
		$word    = preg_quote( $word, '#' );
		$pattern = "#{$word}#iu";

		// Loop through post data
		foreach ( $_post as $post_data ) {

			// Check each user data for current word
			if ( preg_match( $pattern, $post_data ) ) {

				// Post does not pass
				return false;
			}
		}
	}

	// Check passed successfully
	return true;
}

/**
 * Deprecated. Use bbp_check_for_moderation() with strict flag set.
 *
 * @since 2.0.0 bbPress (r3447)
 * @since 2.6.0 bbPress (r6854)
 * @deprecated 2.6.0 Use bbp_check_for_moderation() with strict flag set
 */
function bbp_check_for_blacklist( $anonymous_data = array(), $author_id = 0, $title = '', $content = '' ) {
	return bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );
}

/** Login *********************************************************************/

/**
 * Return a clean and reliable logout URL
 *
 * This function is used to filter `logout_url`. If no $redirect_to value is
 * passed, it will default to the request uri, then the forum root.
 *
 * See: `wp_logout_url()`
 *
 * @since 2.0.0 bbPress (r2815)
 *
 * @param string $url URL used to log out
 * @param string $redirect_to Where to redirect to?
 *
 * @return string The url
 */
function bbp_logout_url( $url = '', $redirect_to = '' ) {

	// If there is no redirect in the URL, let's add one...
	if ( ! strstr( $url, 'redirect_to' ) ) {

		// Get the forum root, to maybe use as a default
		$forum_root = bbp_get_root_url();

		// No redirect passed, so use the current request when available
		if ( empty( $redirect_to ) ) {
			if ( ! empty( $_SERVER['HTTP_HOST'] ) && ! empty( $_SERVER['REQUEST_URI'] ) ) {
				$redirect_to = bbp_get_url_scheme() . $_SERVER['HTTP_HOST'];
				$redirect_to .= $_SERVER['REQUEST_URI'];
			} else {
				$redirect_to = $forum_root;
			}
		}

		// Filter the $redirect_to destination
		$filtered  = apply_filters( 'bbp_logout_url_redirect_to', $redirect_to );

		// Validate $redirect_to, default to root
		$validated = wp_validate_redirect( $filtered, $forum_root );

		// Assemble $redirect_to and add it (encoded) to full $url
		$appended  = add_query_arg( array( 'loggedout' => 'true' ), $validated );
		$encoded   = urlencode( $appended );
		$url       = add_query_arg( array( 'redirect_to' => $encoded ), $url       );
	}

	// Filter & return
	return apply_filters( 'bbp_logout_url', $url, $redirect_to );
}

/** Queries *******************************************************************/

/**
 * Merge user defined arguments into defaults array.
 *
 * This function is used throughout bbPress to allow for either a string or array
 * to be merged into another array. It is identical to wp_parse_args() except
 * it allows for arguments to be passively or aggressively filtered using the
 * optional $filter_key parameter.
 *
 * @since 2.1.0 bbPress (r3840)
 *
 * @param string|array $args Value to merge with $defaults
 * @param array $defaults Array that serves as the defaults.
 * @param string $filter_key String to key the filters from
 * @return array Merged user defined values with defaults.
 */
function bbp_parse_args( $args, $defaults = array(), $filter_key = '' ) {

	// Setup a temporary array from $args
	if ( is_object( $args ) ) {
		$r = get_object_vars( $args );
	} elseif ( is_array( $args ) ) {
		$r =& $args;
	} else {
		wp_parse_str( $args, $r );
	}

	// Passively filter the args before the parse
	if ( ! empty( $filter_key ) ) {
		$r = apply_filters( "bbp_before_{$filter_key}_parse_args", $r, $args, $defaults );
	}

	// Parse
	if ( is_array( $defaults ) && ! empty( $defaults ) ) {
		$r = array_merge( $defaults, $r );
	}

	// Aggressively filter the args after the parse
	if ( ! empty( $filter_key ) ) {
		$r = apply_filters( "bbp_after_{$filter_key}_parse_args", $r, $args, $defaults );
	}

	// Return the parsed results
	return $r;
}

/**
 * Adds ability to include or exclude specific post_parent ID's
 *
 * @since 2.0.0 bbPress (r2997)
 *
 * @deprecated 2.5.8 bbPress (r5814)
 *
 * @global WP $wp
 * @param string $where
 * @param WP_Query $object
 * @return string
 */
function bbp_query_post_parent__in( $where, $object = '' ) {
	global $wp;

	// Noop if WP core supports this already
	if ( in_array( 'post_parent__in', $wp->private_query_vars, true ) ) {
		return $where;
	}

	// Bail if no object passed
	if ( empty( $object ) ) {
		return $where;
	}

	// Only 1 post_parent so return $where
	if ( is_numeric( $object->query_vars['post_parent'] ) ) {
		return $where;
	}

	// Get the DB
	$bbp_db = bbp_db();

	// Including specific post_parent's
	if ( ! empty( $object->query_vars['post_parent__in'] ) ) {
		$ids    = implode( ',', wp_parse_id_list( $object->query_vars['post_parent__in'] ) );
		$where .= " AND {$bbp_db->posts}.post_parent IN ($ids)";

	// Excluding specific post_parent's
	} elseif ( ! empty( $object->query_vars['post_parent__not_in'] ) ) {
		$ids    = implode( ',', wp_parse_id_list( $object->query_vars['post_parent__not_in'] ) );
		$where .= " AND {$bbp_db->posts}.post_parent NOT IN ($ids)";
	}

	// Return possibly modified $where
	return $where;
}

/**
 * Query the DB and get the last public post_id that has parent_id as post_parent
 *
 * @since 2.0.0 bbPress (r2868)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int The last active post_id
 */
function bbp_get_public_child_last_id( $parent_id = 0, $post_type = 'post' ) {

	// Bail if nothing passed
	if ( empty( $parent_id ) ) {
		return false;
	}

	// Which statuses
	switch ( $post_type ) {

		// Forum
		case bbp_get_forum_post_type() :
			$post_status = bbp_get_public_forum_statuses();
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$post_status = bbp_get_public_topic_statuses();
			break;

		// Reply
		case bbp_get_reply_post_type() :
		default :
			$post_status = bbp_get_public_reply_statuses();
			break;
	}

	$query = new WP_Query(
		array(
			'fields'         => 'ids',
			'post_parent'    => $parent_id,
			'post_status'    => $post_status,
			'post_type'      => $post_type,
			'posts_per_page' => 1,
			'orderby'        => array(
				'post_date' => 'DESC',
				'ID'        => 'DESC'
			),

			// Performance
			'suppress_filters'       => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true
		)
	);
	$child_id = array_shift( $query->posts );
	unset( $query );

	// Filter & return
	return (int) apply_filters( 'bbp_get_public_child_last_id', $child_id, $parent_id, $post_type );
}

/**
 * Query the database for child counts, grouped by type & status
 *
 * @since 2.6.0 bbPress (r6827)
 * @since 2.6.21 bbPress (r8055) Use indexed post relationships for forums and topics.
 *
 * @param int $parent_id
 */
function bbp_get_child_counts( $parent_id = 0 ) {

	// Create cache key
	$parent_id    = absint( $parent_id );
	$key          = md5(
		serialize(
			array(
				'parent_id' => $parent_id,
				'post_type' => bbp_get_post_types()
			)
		)
	);
	$last_changed = wp_cache_get_last_changed( 'bbpress_posts' );
	$cache_key    = "bbp_child_counts:{$key}:{$last_changed}";

	// Check for cache and set if needed
	$retval = wp_cache_get( $cache_key, 'bbpress_posts' );
	if ( false === $retval ) {

		// Setup the DB & query
		$bbp_db    = bbp_db();
		$post_type = get_post_type( $parent_id );

		// Forums contain direct forums/topics and replies through direct topics
		if ( bbp_get_forum_post_type() === $post_type ) {
			$sql = "SELECT
						p.post_type AS type,
						p.post_status AS status,
						COUNT( * ) AS count
					FROM {$bbp_db->posts} AS p
					WHERE p.post_parent = %d
						AND p.post_type IN ( %s, %s )
					GROUP BY p.post_status, p.post_type
					UNION ALL
					SELECT
						r.post_type AS type,
						r.post_status AS status,
						COUNT( * ) AS count
					FROM {$bbp_db->posts} AS r
						INNER JOIN {$bbp_db->posts} AS t
							ON r.post_parent = t.ID
					WHERE t.post_parent = %d
						AND t.post_type = %s
						AND r.post_type = %s
					GROUP BY r.post_status, r.post_type";
			$query = $bbp_db->prepare(
				$sql,
				$parent_id,
				bbp_get_forum_post_type(),
				bbp_get_topic_post_type(),
				$parent_id,
				bbp_get_topic_post_type(),
				bbp_get_reply_post_type()
			);

		// Topics contain direct replies
		} elseif ( bbp_get_topic_post_type() === $post_type ) {
			$sql   = "SELECT
						p.post_type AS type,
						p.post_status AS status,
						COUNT( * ) AS count
					FROM {$bbp_db->posts} AS p
					WHERE p.post_parent = %d
						AND p.post_type = %s
					GROUP BY p.post_status, p.post_type";
			$query = $bbp_db->prepare( $sql, $parent_id, bbp_get_reply_post_type() );

		// Retain metadata relationships for unknown parent types
		} else {
			$sql      = "SELECT
						p.post_type AS type,
						p.post_status AS status,
						COUNT( * ) AS count
					FROM {$bbp_db->posts} AS p
						LEFT JOIN {$bbp_db->postmeta} AS pm
							ON p.ID = pm.post_id
							AND pm.meta_key = %s
					WHERE pm.meta_value = %s
					GROUP BY p.post_status, p.post_type";
			$meta_key = "_bbp_{$post_type}_id";
			$query    = $bbp_db->prepare( $sql, $meta_key, $parent_id );
		}

		/**
		 * Filters the prepared SQL query for child counts.
		 *
		 * @since 2.6.21 bbPress (r8055)
		 *
		 * @param string       $query      Prepared SQL query.
		 * @param int          $parent_id  Parent post ID.
		 * @param string|false $post_type  Parent post type, or false if unknown.
		 */
		$query = apply_filters( 'bbp_get_child_counts_query', $query, $parent_id, $post_type );

		// Get results
		$results = $bbp_db->get_results( $query, ARRAY_A );

		// Setup return value
		$retval    = wp_list_pluck( $results, 'type', 'type' );
		$statuses  = get_post_stati();

		// Loop through results
		foreach ( $results as $row ) {

			// Setup empties
			if ( ! is_array( $retval[ $row['type'] ] ) ) {
				$retval[ $row['type'] ] = array_fill_keys( $statuses, 0 );
			}

			// Set statuses
			$retval[ $row['type'] ][ $row['status'] ] = bbp_number_not_negative( $row['count'] );
		}

		// Always cache the results
		wp_cache_set( $cache_key, $retval, 'bbpress_posts' );
	}

	// Make sure results are INTs
	return (array) apply_filters( 'bbp_get_child_counts', $retval, $parent_id );
}

/**
 * Filter a list of child counts, from `bbp_get_child_counts()`
 *
 * @since 2.6.0 bbPress (r6827)
 *
 * @param int    $parent_id  ID of post to get child counts from
 * @param array  $types      Optional. An array of post types to filter by
 * @param array  $statuses   Optional. An array of post statuses to filter by
 *
 * @return array A list of objects or object fields.
 */
function bbp_filter_child_counts_list( $parent_id = 0, $types = array( 'post' ), $statuses = array() ) {

	// Setup local vars
	$retval   = array();
	$types    = array_flip( (array) $types    );
	$statuses = array_flip( (array) $statuses );
	$counts   = bbp_get_child_counts( $parent_id );

	// Loop through counts by type
	foreach ( $counts as $type => $type_counts ) {

		// Skip if not this type
		if ( ! isset( $types[ $type ] ) ) {
			continue;
		}

		// Maybe filter statuses
		if ( ! empty( $statuses ) ) {
			$type_counts = array_intersect_key( $type_counts, $statuses );
		}

		// Add type counts to return array
		$retval[ $type ] = $type_counts;
	}

	// Filter & return
	return (array) apply_filters( 'bbp_filter_child_counts_list', $retval, $parent_id, $types, $statuses );
}

/**
 * Query the DB and get a count of public children
 *
 * @since 2.0.0 bbPress (r2868)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int The number of children
 */
function bbp_get_public_child_count( $parent_id = 0, $post_type = 'post' ) {

	// Bail if nothing passed
	if ( empty( $post_type ) ) {
		return false;
	}

	// Which statuses
	switch ( $post_type ) {

		// Forum
		case bbp_get_forum_post_type() :
			$post_status = bbp_get_public_forum_statuses();
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$post_status = bbp_get_public_topic_statuses();
			break;

		// Reply
		case bbp_get_reply_post_type() :
		default :
			$post_status = bbp_get_public_reply_statuses();
			break;
	}

	// Get counts
	$counts      = bbp_filter_child_counts_list( $parent_id, $post_type, $post_status );
	$child_count = isset( $counts[ $post_type ] )
		? bbp_number_not_negative( array_sum( array_values( $counts[ $post_type ] ) ) )
		: 0;

	// Filter & return
	return (int) apply_filters( 'bbp_get_public_child_count', $child_count, $parent_id, $post_type );
}
/**
 * Query the DB and get a count of public children
 *
 * @since 2.6.0 bbPress (r6827)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int The number of children
 */
function bbp_get_non_public_child_count( $parent_id = 0, $post_type = 'post' ) {

	// Bail if nothing passed
	if ( empty( $parent_id ) || empty( $post_type ) ) {
		return false;
	}

	// Which statuses
	switch ( $post_type ) {

		// Forum
		case bbp_get_forum_post_type() :
			$post_status = bbp_get_non_public_forum_statuses();
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$post_status = bbp_get_non_public_topic_statuses();
			break;

		// Reply
		case bbp_get_reply_post_type() :
			$post_status = bbp_get_non_public_reply_statuses();
			break;

		// Any
		default :
			$post_status = bbp_get_public_status_id();
			break;
	}

	// Get counts
	$counts      = bbp_filter_child_counts_list( $parent_id, $post_type, $post_status );
	$child_count = isset( $counts[ $post_type ] )
		? bbp_number_not_negative( array_sum( array_values( $counts[ $post_type ] ) ) )
		: 0;

	// Filter & return
	return (int) apply_filters( 'bbp_get_non_public_child_count', $child_count, $parent_id, $post_type );
}

/**
 * Query the database for direct child post IDs with specific statuses.
 *
 * This is an uncached structural lookup that always reads the current database
 * state. It does not apply WP_Query filters, forum visibility normalization,
 * or result filters.
 *
 * @since 2.6.20 bbPress (r8016)
 *
 * @param int          $parent_id   Parent ID.
 * @param string       $post_type   Post type.
 * @param string|array $post_status Post status or statuses.
 * @return array Child post IDs.
 */
function bbp_get_child_ids_by_status( $parent_id = 0, $post_type = 'post', $post_status = array() ) {
	$parent_id   = absint( $parent_id );
	$post_type   = sanitize_key( $post_type );
	$post_status = bbp_get_string_array_values( $post_status );

	// Bail if nothing passed
	if ( empty( $parent_id ) || empty( $post_type ) || empty( $post_status ) ) {
		return array();
	}

	$bbp_db       = bbp_db();
	$placeholders = implode( ', ', array_fill( 0, count( $post_status ), '%s' ) );
	$query        = $bbp_db->prepare(
		"SELECT ID FROM {$bbp_db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ({$placeholders}) ORDER BY ID DESC",
		array_merge( array( $parent_id, $post_type ), $post_status )
	);

	// Return IDs as integers
	return wp_parse_id_list( $bbp_db->get_col( $query ) );
}

/**
 * Query the DB and get the child id's of public children
 *
 * @since 2.0.0 bbPress (r2891)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 *
 * @return array The array of children
 */
function bbp_get_public_child_ids( $parent_id = 0, $post_type = 'post' ) {

	// Bail if nothing passed
	if ( empty( $parent_id ) || empty( $post_type ) ) {
		return array();
	}

	// Which statuses
	switch ( $post_type ) {

		// Forum
		case bbp_get_forum_post_type() :
			$post_status = bbp_get_public_forum_statuses();
			break;

		// Topic
		case bbp_get_topic_post_type() :
			$post_status = bbp_get_public_topic_statuses();
			break;

		// Reply
		case bbp_get_reply_post_type() :
		default :
			$post_status = bbp_get_public_reply_statuses();
			break;
	}

	$query = new WP_Query(
		array(
			'fields'         => 'ids',
			'post_parent'    => $parent_id,
			'post_status'    => $post_status,
			'post_type'      => $post_type,
			'posts_per_page' => -1,
			'orderby'        => array(
				'post_date' => 'DESC',
				'ID'        => 'DESC'
			),

			// Performance
			'nopaging'               => true,
			'suppress_filters'       => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true
		)
	);

	$child_ids = ! empty( $query->posts )
		? $query->posts
		: array();

	unset( $query );

	// Filter & return
	return (array) apply_filters( 'bbp_get_public_child_ids', $child_ids, $parent_id, $post_type );
}

/**
 * Query the DB and get the child id's of all children
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param int $parent_id  Parent id
 * @param string $post_type Post type. Defaults to 'post'
 *
 * @return array The array of children
 */
function bbp_get_all_child_ids( $parent_id = 0, $post_type = 'post' ) {

	// Bail if nothing passed
	if ( empty( $parent_id ) || empty( $post_type ) ) {
		return array();
	}

	// Make cache key
	$not_in = array( 'draft', 'future' );
	$key    = md5(
		serialize(
			array(
				'parent_id'   => $parent_id,
				'post_type'   => $post_type,
				'post_status' => $not_in
			)
		)
	);

	// Check last changed
	$last_changed = wp_cache_get_last_changed( 'bbpress_posts' );
	$cache_key    = "bbp_child_ids:{$key}:{$last_changed}";

	// Check for cache and set if needed
	$child_ids = wp_cache_get( $cache_key, 'bbpress_posts' );

	// Not already cached
	if ( false === $child_ids ) {

		// Join post statuses to specifically exclude together
		$post_status = "'" . implode( "', '", $not_in ) . "'";
		$bbp_db      = bbp_db();

		// Note that we can't use WP_Query here thanks to post_status assumptions
		$query       = $bbp_db->prepare( "SELECT ID FROM {$bbp_db->posts} WHERE post_parent = %d AND post_status NOT IN ( {$post_status} ) AND post_type = %s ORDER BY ID DESC", $parent_id, $post_type );
		$child_ids   = (array) $bbp_db->get_col( $query );

		// Cache successful results.
		if ( empty( $bbp_db->last_error ) ) {
			wp_cache_set( $cache_key, $child_ids, 'bbpress_posts' );
		}
	}

	// Make sure results are INTs
	$child_ids = wp_parse_id_list( $child_ids );

	// Filter & return
	return (array) apply_filters( 'bbp_get_all_child_ids', $child_ids, $parent_id, $post_type );
}

/**
 * Prime familial post caches.
 *
 * This function uses _prime_post_caches() to prepare the object cache for
 * imminent requests to post objects that aren't naturally cached by the primary
 * WP_Query calls themselves. Post author caches are also primed.
 *
 * This is triggered when a `update_post_family_cache` argument is set to true.
 *
 * Also see: bbp_update_post_author_caches()
 *
 * @since 2.6.0 bbPress (r6700)
 *
 * @param array $objects Array of objects, fresh from a query
 *
 * @return bool True if some IDs were cached
 */
function bbp_update_post_family_caches( $objects = array() ) {

	// Bail if no posts
	if ( empty( $objects ) ) {
		return false;
	}

	// Default value
	$post_ids = array();

	// Filter the types of IDs to prime
	$ids = apply_filters(
		'bbp_update_post_family_caches',
		array(
			'_bbp_last_active_id',
			'_bbp_last_reply_id',
			'_bbp_last_topic_id',
			'_bbp_reply_to'
		),
		$objects
	);

	// Get the last active IDs
	foreach ( $objects as $object ) {
		$object = get_post( $object );

		// Skip if post ID is empty.
		if ( empty( $object->ID ) ) {
			continue;
		}

		// Meta IDs
		foreach ( $ids as $key ) {
			$post_ids[] = get_post_meta( $object->ID, $key, true );
		}

		// This post ID is already cached, but the post author may not be
		$post_ids[] = $object->ID;
	}

	// Unique, non-zero values
	$post_ids = bbp_get_unique_array_values( $post_ids );

	// Bail if no IDs to prime
	if ( empty( $post_ids ) ) {
		return false;
	}

	// Prime post caches
	_prime_post_caches( $post_ids, true, true );

	// Prime post author caches
	bbp_update_post_author_caches( $post_ids );

	// Return
	return true;
}

/**
 * Prime post author caches.
 *
 * This function uses cache_users() to prepare the object cache for
 * imminent requests to user objects that aren't naturally cached by the primary
 * WP_Query calls themselves.
 *
 * This is triggered when a `update_post_author_cache` argument is set to true.
 *
 * @since 2.6.0 bbPress (r6700)
 *
 * @param array $objects Array of objects, fresh from a query
 *
 * @return bool True if some IDs were cached
 */
function bbp_update_post_author_caches( $objects = array() ) {

	// Bail if no posts
	if ( empty( $objects ) ) {
		return false;
	}

	// Default value
	$user_ids = array();

	// Get the user IDs (could use wp_list_pluck() if this is ever a bottleneck)
	foreach ( $objects as $object ) {
		$object = get_post( $object );

		// Skip if post does not have an author ID.
		if ( empty( $object->post_author ) ) {
			continue;
		}

		// If post exists, add post author to the array.
		$user_ids[] = (int) $object->post_author;
	}

	// Unique, non-zero values
	$user_ids = bbp_get_unique_array_values( $user_ids );

	// Bail if no IDs to prime
	if ( empty( $user_ids ) ) {
		return false;
	}

	// Try to prime user caches
	cache_users( $user_ids );

	// Return
	return true;
}

/** Globals *******************************************************************/

/**
 * Get the unfiltered value of a global $post's key
 *
 * Used most frequently when editing a forum/topic/reply
 *
 * @since 2.1.0 bbPress (r3702)
 *
 * @param string $field Name of the key
 * @param string $context How to sanitize - raw|edit|db|display|attribute|js
 * @return string Field value
 */
function bbp_get_global_post_field( $field = 'ID', $context = 'edit' ) {

	// Get the post, and maybe get a field from it
	$post   = get_post();
	$retval = isset( $post->{$field} )
		? sanitize_post_field( $field, $post->{$field}, $post->ID, $context )
		: '';

	// Filter & return
	return apply_filters( 'bbp_get_global_post_field', $retval, $post, $field, $context );
}

/** Nonces ********************************************************************/

/**
 * Makes sure the user requested an action from another page on this site.
 *
 * To avoid security exploits within the theme.
 *
 * @since 2.1.0 bbPress (r4023)
 *
 * @param string $action Action nonce
 * @param string $query_arg where to look for nonce in $_REQUEST
 */
function bbp_verify_nonce_request( $action = '', $query_arg = '_wpnonce' ) {

	/** Home URL **************************************************************/

	// Parse home_url() into pieces to remove query-strings, strange characters,
	// and other funny things that plugins might to do to it.
	$parsed_home = wp_parse_url( home_url( '/', ( is_ssl() ? 'https' : 'http' ) ) );

	// Maybe include the port, if it's included
	if ( isset( $parsed_home['port'] ) ) {
		$parsed_host = $parsed_home['host'] . ':' . $parsed_home['port'];
	} else {
		$parsed_host = $parsed_home['host'];
	}

	// Set the home URL for use in comparisons
	$home_url = trim( strtolower( $parsed_home['scheme'] . '://' . $parsed_host . $parsed_home['path'] ), '/' );

	/** Requested URL *********************************************************/

	// Maybe include the port, if it's included in home_url()
	if ( isset( $parsed_home['port'] ) && false === strpos( $_SERVER['HTTP_HOST'], ':' ) ) {
		$request_host = $_SERVER['HTTP_HOST'] . ':' . $_SERVER['SERVER_PORT'];
	} else {
		$request_host = $_SERVER['HTTP_HOST'];
	}

	// Build the currently requested URL
	$scheme        = bbp_get_url_scheme();
	$requested_url = strtolower( $scheme . $request_host . $_SERVER['REQUEST_URI'] );

	/** Look for match ********************************************************/

	/**
	 * Filters the requested URL being nonce-verified.
	 *
	 * Useful for configurations like reverse proxying.
	 *
	 * @since 2.2.0 bbPress (r4361)
	 *
	 * @param string $requested_url The requested URL.
	 */
	$matched_url = apply_filters( 'bbp_verify_nonce_request_url', $requested_url );

	// Check the nonce
	$result = isset( $_REQUEST[ $query_arg ] )
		? wp_verify_nonce( $_REQUEST[ $query_arg ], $action )
		: false;

	// Nonce check failed
	if ( empty( $result ) || empty( $action ) || ( strpos( $matched_url, $home_url ) !== 0 ) ) {
		$result = false;
	}

	/**
	 * Fires at the end of the nonce verification check.
	 *
	 * @since 2.1.0 bbPress (r4023)
	 *
	 * @param string $action Action nonce.
	 * @param bool   $result Boolean result of nonce verification.
	 */
	do_action( 'bbp_verify_nonce_request', $action, $result );

	return $result;
}

/** Requests ******************************************************************/

/**
 * Remove empty route query variables from a request.
 *
 * Empty route values cannot identify bbPress content. Leaving them in the
 * request may cause WordPress to treat the request as a bbPress route without
 * setting the corresponding post type or taxonomy query.
 *
 * @since 2.6.21 bbPress (r8084)
 *
 * @param array $query_vars Query variables for the request.
 * @return array Query variables for the request.
 */
function bbp_request_remove_empty_query_vars( $query_vars = array() ) {
	$bbp_query_vars = array(
		bbp_get_forum_post_type(),
		bbp_get_topic_post_type(),
		bbp_get_reply_post_type(),
		bbp_get_topic_tag_tax_id(),
		bbp_get_view_rewrite_id(),
	);

	foreach ( $bbp_query_vars as $query_var ) {
		if ( isset( $query_vars[ $query_var ] ) && empty( $query_vars[ $query_var ] ) ) {
			unset( $query_vars[ $query_var ] );
		}
	}

	return $query_vars;
}

/** Feeds *********************************************************************/

/**
 * Escape CDATA terminators in bbPress feed content.
 *
 * Mirrors the handling in WordPress's get_the_content_feed() while preserving
 * bbPress's topic and reply content filters.
 *
 * @since 2.6.19 bbPress (r7620)
 *
 * @param string $content Feed content.
 * @return string Content safe to include in a CDATA section.
 */
function bbp_escape_feed_cdata( $content = '' ) {
	return str_replace( ']]>', ']]&gt;', $content );
}

/**
 * This function is hooked into the WordPress 'request' action and is
 * responsible for sniffing out the query vars and serving up RSS2 feeds if
 * the stars align and the user has requested a feed of any bbPress type.
 *
 * @since 2.0.0 bbPress (r3171)
 *
 * @param array $query_vars
 * @return array
 */
function bbp_request_feed_trap( $query_vars = array() ) {

	// Looking at a feed
	if ( isset( $query_vars['feed'] ) ) {

		// Forum/Topic/Reply Feed
		if ( isset( $query_vars['post_type'] ) ) {

			// Matched post type
			$post_type = false;

			// Post types to check
			$post_types = array(
				bbp_get_forum_post_type(),
				bbp_get_topic_post_type(),
				bbp_get_reply_post_type()
			);

			// Cast query vars as array outside of foreach loop
			$qv_array = (array) $query_vars['post_type'];

			// Check if this query is for a bbPress post type
			foreach ( $post_types as $bbp_pt ) {
				if ( in_array( $bbp_pt, $qv_array, true ) ) {
					$post_type = $bbp_pt;
					break;
				}
			}

			// Looking at a bbPress post type
			if ( ! empty( $post_type ) ) {

				// Supported select query vars
				$select_query_vars = array(
					'p'        => false,
					'name'     => false,
					$post_type => false,
				);

				// Setup matched variables to select
				foreach ( $query_vars as $key => $value ) {
					if ( isset( $select_query_vars[ $key ] ) ) {
						$select_query_vars[ $key ] = $value;
					}
				}

				// Remove any empties
				$select_query_vars = array_filter( $select_query_vars );

				// What bbPress post type are we looking for feeds on?
				switch ( $post_type ) {

					// Forum
					case bbp_get_forum_post_type() :

						// Define local variable(s)
						$meta_query = array();

						// Single forum
						if ( ! empty( $select_query_vars ) ) {

							// Load up our own query
							// phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts
							query_posts(
								array_merge(
									array(
										'post_type' => bbp_get_forum_post_type(),
										'feed'      => true
									),
									$select_query_vars
								)
							);
							bbp_reset_post_query_flags( bbp_get_wp_query() );

							// Restrict to specific forum ID
							$meta_query = array(
								array(
									'key'     => '_bbp_forum_id',
									'value'   => bbp_get_forum_id(),
									'type'    => 'NUMERIC',
									'compare' => '='
								)
							);
						}

						// Only forum replies
						if ( ! empty( $_GET['type'] ) && ( bbp_get_reply_post_type() === $_GET['type'] ) ) {

							// The query
							$the_query = array(
								'author'         => 0,
								'feed'           => true,
								'post_type'      => bbp_get_reply_post_type(),
								'post_parent'    => 'any',
								'post_status'    => bbp_get_public_reply_statuses(),
								'posts_per_page' => bbp_get_replies_per_rss_page(),
								'order'          => 'DESC',
								'meta_query'     => $meta_query
							);

							// Output the feed
							bbp_display_replies_feed_rss2( $the_query );

						// Only forum topics
						} elseif ( ! empty( $_GET['type'] ) && ( bbp_get_topic_post_type() === $_GET['type'] ) ) {

							// The query
							$the_query = array(
								'author'         => 0,
								'feed'           => true,
								'post_type'      => bbp_get_topic_post_type(),
								'post_parent'    => bbp_get_forum_id(),
								'post_status'    => bbp_get_public_topic_statuses(),
								'posts_per_page' => bbp_get_topics_per_rss_page(),
								'order'          => 'DESC'
							);

							// Output the feed
							bbp_display_topics_feed_rss2( $the_query );

						// All forum topics and replies
						} else {

							// Exclude private/hidden forums if not looking at single
							if ( empty( $select_query_vars ) ) {
								$meta_query = array( bbp_exclude_forum_ids( 'meta_query' ) );
							}

							// The query
							$the_query = array(
								'author'         => 0,
								'feed'           => true,
								'post_type'      => array( bbp_get_reply_post_type(), bbp_get_topic_post_type() ),
								'post_parent'    => 'any',
								'post_status'    => bbp_get_public_topic_statuses(),
								'posts_per_page' => bbp_get_replies_per_rss_page(),
								'order'          => 'DESC',
								'meta_query'     => $meta_query
							);

							// Output the feed
							bbp_display_replies_feed_rss2( $the_query );
						}

						break;

					// Topic feed - Show replies
					case bbp_get_topic_post_type() :

						// Single topic
						if ( ! empty( $select_query_vars ) ) {

							// Load up our own query
							// phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts
							query_posts(
								array_merge(
									array(
										'post_type' => bbp_get_topic_post_type(),
										'feed'      => true
									),
									$select_query_vars
								)
							);
							bbp_reset_post_query_flags( bbp_get_wp_query() );

							// Output the feed
							bbp_display_replies_feed_rss2( array( 'feed' => true ) );

						// All topics
						} else {

							// The query
							$the_query = array(
								'author'         => 0,
								'feed'           => true,
								'post_parent'    => 'any',
								'posts_per_page' => bbp_get_topics_per_rss_page(),
								'show_stickies'  => false
							);

							// Output the feed
							bbp_display_topics_feed_rss2( $the_query );
						}

						break;

					// Replies
					case bbp_get_reply_post_type() :

						// The query
						$the_query = array(
							'posts_per_page' => bbp_get_replies_per_rss_page(),
							'meta_query'     => array( array() ),
							'feed'           => true
						);

						// All replies
						if ( empty( $select_query_vars ) ) {
							bbp_display_replies_feed_rss2( $the_query );
						}

						break;
				}
			}

		// Single Topic View
		} elseif ( isset( $query_vars[ bbp_get_view_rewrite_id() ] ) ) {
			$view_id = bbp_get_view_rewrite_id();

			// Get the view
			$view = $query_vars[ $view_id ];

			// We have a view to display a feed
			if ( ! empty( $view ) ) {

				// Get the view query
				$the_query = bbp_get_view_query_args( $view );

				// Output the feed if view exists
				if ( ! empty( $the_query ) ) {
					bbp_display_topics_feed_rss2( $the_query );

				// Return a 404 for unregistered views
				} else {
					unset( $query_vars[ $view_id ] );
					$query_vars['error'] = 404;
				}
			}
		}

		// @todo User profile feeds
	}

	// No feed so continue on
	return $query_vars;
}

/** Templates ******************************************************************/

/**
 * Used to guess if page exists at requested path
 *
 * @since 2.0.0 bbPress (r3304)
 *
 * @param string $path
 * @return mixed False if no page, Page object if true
 */
function bbp_get_page_by_path( $path = '' ) {

	// Default to false
	$retval = false;

	// Path is not empty
	if ( ! empty( $path ) ) {

		// Pretty permalinks are on so path might exist
		if ( get_option( 'permalink_structure' ) ) {
			$page = get_page_by_path( $path );

			// Only public pages can provide archive titles and content.
			if ( ! empty( $page ) && ( 'page' === $page->post_type ) && is_post_publicly_viewable( $page ) && empty( $page->post_password ) ) {
				$retval = $page;
			}
		}
	}

	// Filter & return
	return apply_filters( 'bbp_get_page_by_path', $retval, $path );
}

/**
 * Prevent WordPress from guessing permalinks for bbPress requests.
 *
 * bbPress post types are excluded from search because their visibility depends
 * on forum access. Older versions of WordPress may otherwise guess a restricted
 * forum or topic permalink from a partial slug and expose its full title.
 *
 * Incomplete bbPress route roots and malformed requests beneath them do not
 * match their rewrite rules, so WordPress may also treat them as ordinary post
 * slugs and redirect to unrelated content.
 *
 * @since 2.6.17 bbPress (r7500)
 * @since 2.6.21 bbPress (r8065) Prevent guessing for incomplete route roots.
 * @since 2.6.21 bbPress (r8094) Prevent guessing for malformed route children.
 * @since 2.6.21 bbPress (r8097) Match route roots case-insensitively.
 *
 * @param bool $do_redirect_guess Whether to attempt to guess a redirect URL.
 *
 * @return bool Whether to attempt to guess a redirect URL.
 */
function bbp_do_not_guess_404_permalink( $do_redirect_guess = true ) {
	global $wp;

	$post_types = (array) get_query_var( 'post_type' );
	$request    = isset( $wp->request )
		? strtolower( urldecode( $wp->request ) )
		: '';
	$route_roots = array_map( 'urldecode', bbp_get_route_root_slugs() );
	$route_roots = array_map( 'strtolower', $route_roots );

	if ( bbp_is_custom_post_type( $post_types ) || in_array( $request, $route_roots, true ) ) {
		$do_redirect_guess = false;
	} else {
		foreach ( $route_roots as $route_root ) {
			if ( 0 === strpos( $request, trailingslashit( $route_root ) ) ) {
				$do_redirect_guess = false;
				break;
			}
		}
	}

	return $do_redirect_guess;
}

/**
 * Sets the 404 status and resets the query.
 *
 * Used for denied bbPress content and custom 404 routes.
 *
 * @since 2.0.0 bbPress (r3051)
 * @since 2.6.0 bbPress (r6583) Use status_header() & nocache_headers()
 * @since 2.6.23 bbPress (r8644) Reset query state and correct feed headers.
 *
 * @param WP_Query $query  The query being checked
 *
 * @return bool Always returns true
 */
function bbp_set_404( $query = null ) {

	// Global fallback
	if ( empty( $query ) ) {
		$query = bbp_get_wp_query();
	}

	$is_main_feed =
		( $query instanceof WP_Query ) &&
		$query->is_feed &&
		isset( $GLOBALS['wp'], $GLOBALS['wp_query'] ) &&
		( $GLOBALS['wp'] instanceof WP ) &&
		( $query === $GLOBALS['wp_query'] );

	// Setup environment
	$query->set_404();
	bbp_reset_404_query( $query );

	// WordPress may still send feed headers after handling this 404.
	if ( $is_main_feed ) {
		$GLOBALS['wp']->query_vars['feed'] = '';
	}

	// Setup request
	status_header( 404 );
	nocache_headers();

	// Replace feed headers if WordPress sent them before this 404.
	if ( $is_main_feed && ! headers_sent() ) {
		header( 'Content-Type: ' . get_option( 'html_type' ) . '; charset=' . get_option( 'blog_charset' ) );
		header_remove( 'ETag' );
	}
}

/**
 * Reset a query after setting its 404 status.
 * Also clear the matching global post copied by WordPress before template redirect.
 *
 * @since 2.6.23 bbPress (r8644)
 *
 * @param WP_Query $query Query to reset.
 * @return void
 */
function bbp_reset_404_query( $query ) {
	if ( ! ( $query instanceof WP_Query ) ) {
		return;
	}

	if (
		isset( $GLOBALS['wp_query'], $GLOBALS['post'] ) &&
		( $query === $GLOBALS['wp_query'] ) &&
		( $query->post instanceof WP_Post ) &&
		( $GLOBALS['post'] instanceof WP_Post ) &&
		( (int) $query->post->ID === (int) $GLOBALS['post']->ID )
	) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['post'] = null;
	}

	$query->is_feed           = false;
	$query->is_embed          = false;
	$query->posts             = array();
	$query->post              = null;
	$query->post_count        = 0;
	$query->found_posts       = 0;
	$query->max_num_pages     = 0;
	$query->queried_object    = null;
	$query->queried_object_id = 0;

	$query->bbp_is_edit             = false;
	$query->bbp_is_forum_edit       = false;
	$query->bbp_is_topic_edit       = false;
	$query->bbp_is_reply_edit       = false;
	$query->bbp_is_topic_tag_edit   = false;
	$query->bbp_is_single_user_edit = false;
}

/**
 * Reset post-specific flags when a singular query has no posts.
 *
 * @since 2.6.23 bbPress (r8665)
 *
 * @param WP_Query $query Query to reset.
 * @return void
 */
function bbp_reset_post_query_flags( $query ) {
	if ( ! ( $query instanceof WP_Query ) || ! empty( $query->posts ) || ! $query->is_singular ) {
		return;
	}

	$query->is_single       = false;
	$query->is_page         = false;
	$query->is_attachment   = false;
	$query->is_singular     = false;
	$query->is_preview      = false;
	$query->is_embed        = false;
	$query->is_comment_feed = false;
}

/**
 * Sets the 200 status header.
 *
 * @since 2.6.0 bbPress (r6583)
 */
function bbp_set_200() {
	status_header( 200 );
}

/**
 * Maybe handle the default 404 handling for some bbPress conditions
 *
 * Some conditions (like private/hidden forums and edits) have their own checks
 * on `bbp_template_redirect` and are not currently 404s.
 *
 * @since 2.6.0 bbPress (r6554)
 *
 * @param bool $override Whether to override the default handler
 * @param WP_Query $wp_query The posts query being referenced
 *
 * @return bool False to leave alone, true to override
 */
function bbp_pre_handle_404( $override = false, $wp_query = false ) {

	// Handle a bbPress 404 condition
	if ( isset( $wp_query->bbp_is_404 ) ) {

		// Either force a 404 when 200, or a 200 when 404
		if ( true === $wp_query->bbp_is_404 ) {
			bbp_set_404( $wp_query );
		} else {
			bbp_reset_post_query_flags( $wp_query );
			bbp_set_200();
		}

		// Overridden
		$override = true;
	}

	// Return, maybe overridden
	return $override;
}

/**
 * Maybe pre-assign the posts that are returned from a WP_Query.
 *
 * This effectively short-circuits the default query for posts, which is
 * currently only used to avoid calling the main query when it's not necessary.
 *
 * @since 2.6.0 bbPress (r6583)
 *
 * @param mixed $posts Default null. Array of posts (possibly empty)
 * @param WP_Query $wp_query
 *
 * @return mixed Null if no override. Array if overridden.
 */
function bbp_posts_pre_query( $posts = null, $wp_query = false ) {

	// Custom 404 handler is set, so set posts to empty array to avoid 2 queries
	if ( ! empty( $wp_query->bbp_is_404 ) ) {
		$posts = array();
	}

	// Return, maybe overridden
	return $posts;
}

/**
 * Get scheme for a URL based on is_ssl() results.
 *
 * @since 2.6.0 bbPress (r6760)
 *
 * @return string https:// if is_ssl(), otherwise http://
 */
function bbp_get_url_scheme() {
	return is_ssl()
		? 'https://'
		: 'http://';
}

/** Titles ********************************************************************/

/**
 * Is a title longer that the maximum title length?
 *
 * Uses mb_strlen() in `8bit` mode to treat strings as raw. This matches the
 * behavior present in Comments, PHPMailer, RandomCompat, and others.
 *
 * @since 2.6.0 bbPress (r6784)
 *
 * @param string $title
 * @return bool
 */
function bbp_is_title_too_long( $title = '' ) {
	$max    = bbp_get_title_max_length();
	$len    = mb_strlen( $title, '8bit' );
	$result = ( $len > $max );

	// Filter & return
	return (bool) apply_filters( 'bbp_is_title_too_long', $result, $title, $max, $len );
}
