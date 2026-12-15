<?php

/**
 * bbPress Common Functions.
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
 * Return array of bbPress registered post type names.
 *
 * @since 2.6.0 bbPress (r6814)
 *
 * @param array<string, mixed> $args Array of arguments to pass into `get_post_types()`.
 *
 * @return array<string, string> Post type names keyed by post type.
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
 * @since 2.6.19 bbPress (r7709)
 *
 * @param array<string, mixed> $args    User query arguments.
 * @param WP_REST_Request|null $request Optional REST request.
 * @return array<string, mixed> Filtered user query arguments.
 */
function bbp_exclude_forum_posts_from_user_query( $args, $request = null ) {
	if ( $request instanceof WP_REST_Request && current_user_can( 'list_users' ) ) {
		return $args;
	}

	if ( empty( $args['has_published_posts'] ) || ! is_array( $args['has_published_posts'] ) ) {
		return $args;
	}

	$post_types                    = bbp_get_string_array_values( $args['has_published_posts'] );
	$args['has_published_posts'] = array_values( array_diff( $post_types, bbp_get_post_types() ) );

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
 * @param array<string, mixed> $query_args Query arguments.
 * @return array<string, mixed> Query arguments.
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
 * @param array<string, mixed> $query_args Query arguments.
 * @param string $post_type  Sitemap post type.
 * @return array<string, mixed> Query arguments.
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
 * @since 2.6.19 bbPress (r7617)
 * @since 2.6.20 bbPress (r8012) Protect public WordPress reply listings.
 *
 * @param string   $where       SQL WHERE clause.
 * @param WP_Query|null $posts_query Posts query.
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
 * @param WP_Query|null $posts_query Posts query.
 * @return string SQL WHERE clause.
 */
function bbp_password_protected_search_where( $where = '', $posts_query = null ) {
	if ( ! $posts_query instanceof WP_Query ) {
		return $where;
	}

	$search    = (bool) $posts_query->get( '_bbp_password_protected_search' );
	$listing   = (bool) $posts_query->get( '_bbp_password_protected_listing' );
	$forum_ids = bbp_parse_id_list( $posts_query->get( '_bbp_password_protected_forum_ids' ) );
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

	$post_ids = bbp_parse_id_list( $post_ids );
	$post_ids = array_filter( $post_ids );

	return array_values( $post_ids );
}

/**
 * Check if a bbPress object or any of its parents is password protected.
 *
 * @since 2.6.17 bbPress (r7501)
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

	/**
	 * Filters whether a bbPress object or any of its parents is password protected.
	 *
	 * @since 2.6.16 bbPress (r7501)
	 *
	 * @param bool $retval True if the object is password protected, otherwise false.
	 * @param int|WP_Post|array<int|WP_Post> $object_id One or more objects. Defaults to the current post.
	 * @param string $object_type Object type. Defaults to 'post'.
	 */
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
	/** @var array<int, true> $checking_ids */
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
 * @since 2.6.21 bbPress (r8057)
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
 * Return the unescaped redirect_to request value.
 *
 * @since 2.3.0 bbPress (r4655)
 *
 * @return string The URL to redirect to, if set.
 */
function bbp_get_redirect_to() {

	// Check 'redirect_to' request parameter
	$retval = ! empty( $_REQUEST['redirect_to'] )
		? $_REQUEST['redirect_to']
		: '';

	/**
	 * Filters the unescaped redirect_to request value.
	 *
	 * @since 2.3.0 bbPress (r4655)
	 *
	 * @param mixed $retval The URL to redirect to, if set.
	 */
	$retval = apply_filters( 'bbp_get_redirect_to', $retval );

	return bbp_parse_string( $retval );
}

/**
 * Append 'view=all' to query string if it's already there from referer
 *
 * @since 2.0.0 bbPress (r2957)
 *
 * @param string|false $original_link Original link, or false when unavailable.
 * @param bool   $force Override bbp_get_view_all() check.
 * @return string|false The link with 'view=all' appended, or false when unavailable.
 */
function bbp_add_view_all( $original_link = '', $force = false ) {

	// Are we appending the view=all vars?
	$link = ( false !== $original_link && ( bbp_get_view_all() || ! empty( $force ) ) )
		? add_query_arg( array( 'view' => 'all' ), $original_link )
		: $original_link;

	/**
	 * Filters a URL after adding the view-all parameter.
	 *
	 * @since 2.0.0 bbPress (r2957)
	 *
	 * @param string|false $link The link with 'view=all' appended, or false when unavailable.
	 * @param string|false $original_link Original link, or false when unavailable.
	 */
	$link = apply_filters( 'bbp_add_view_all', $link, $original_link );

	return is_string( $link ) ? $link : false;
}

/**
 * Remove 'view=all' from query string.
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param string|false $original_link Original link, or false when unavailable.
 * @return string|false The link without 'view=all', or false when unavailable.
 */
function bbp_remove_view_all( $original_link = '' ) {

	// Remove `view' argument
	$link = ( false !== $original_link )
		? remove_query_arg( 'view', $original_link )
		: false;

	/**
	 * Filters a URL after removing the view-all parameter.
	 *
	 * @since 2.6.0 bbPress (r5691)
	 *
	 * @param string|false $link The link without 'view=all', or false when unavailable.
	 * @param string|false $original_link Original link, or false when unavailable.
	 */
	$link = apply_filters( 'bbp_remove_view_all', $link, $original_link );

	return is_string( $link ) ? $link : false;
}

/**
 * If current user can and is viewing all topics/replies.
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param string $cap Capability used to ensure user can view all.
 * @return bool Whether current user can and is viewing all.
 */
function bbp_get_view_all( $cap = 'moderate' ) {
	$retval = ( ( ! empty( $_GET['view'] ) && ( 'all' === $_GET['view'] ) && current_user_can( $cap ) ) );

	/**
	 * Filters whether current user can and is viewing all.
	 *
	 * @since 2.0.0 bbPress (r3325)
	 *
	 * @param bool $retval Whether current user can and is viewing all.
	 * @param string $cap Capability used to ensure user can view all.
	 */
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

	/** This filter is documented in src/includes/common/functions.php. */
	return (bool) apply_filters( 'bbp_get_view_all', (bool) $retval, $cap );
}

/**
 * Assist pagination by returning correct page number.
 *
 * @since 2.0.0 bbPress (r2634)
 *
 * @return int Current page number.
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
		$page = bbp_parse_int( $paged );
		return ( $page > 0 ) ? $page : 1;
	}

	// Default to first page
	return 1;
}

/** Misc **********************************************************************/

/**
 * Filters whether or not to use the block editor for bbPress post types.
 *
 * As of 2.7.0 this is explicitly false, because the `show_in_rest` property
 * of each post type is now set to true, and because support for blocks in
 * user-facing forum content is not properly handled yet.
 *
 * The default return value of this function is highly likely to change once
 * the block editor is integrated into the Forum/Topic/Reply experience.
 *
 * If you're feeling adventurous or working on this feature, override this
 * filter with
 *
 * @since 2.7.0 bbPress (r7389)
 * @since 2.7.0 bbPress (r8177) Preserve the incoming value for other post types.
 *
 * @param bool   $using     Optional. Default false. If using.
 * @param string $post_type Optional. Default empty string. The post type to check.
 *
 * @return bool
 */
function bbp_filter_use_block_editor_for_post_type( $using = false, $post_type = '' ) {

	// Get bbPress post types
	$bbp_post_types = bbp_get_post_types();

	// Compare post types
	$is_post_type = in_array( $post_type, $bbp_post_types, true );
	$retval       = $is_post_type ? false : (bool) $using;

	/**
	 * Filters whether to use the block editor for a bbPress post type.
	 *
	 * @since 2.7.0 bbPress (r7389)
	 *
	 * @param bool $retval Whether to use the block editor for a bbPress post type.
	 * @param bool $is_post_type Whether the request is for a post type.
	 * @param bool $using Default false. If using.
	 * @param string $post_type Default empty string. The post type to check.
	 */
	return (bool) apply_filters( 'bbp_filter_use_block_editor_for_post_type', $retval, $is_post_type, $using, $post_type );
}

/**
 * Return the unique non-empty values of an array as a list.
 *
 * @since 2.6.0 bbPress (r6481)
 * @since 2.6.22 bbPress (r8341) Return values with consecutive numeric keys.
 *
 * @template TValue
 * @param array<array-key, TValue> $array Array to get values of.
 *
 * @return list<TValue> Unique non-empty scalar values.
 */
// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.arrayFound -- Preserve the public parameter name for PHP 8 named arguments.
function bbp_get_unique_array_values( $array = array() ) {
	$values = array_filter( $array, 'is_scalar' );

	return array_values( array_unique( array_filter( $values ) ) );
}

/**
 * Return the non-empty string values of an array.
 *
 * @since 2.6.17 bbPress (r7505)
 *
 * @param mixed $arr Value or array to get string values of.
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
 * Parse IDs from a value supplied by a filter, option, or query.
 *
 * WordPress accepts lists and strings, but an untyped source can also contain
 * objects or other values that its list parser cannot handle. Keep scalar
 * values that are not negative before WordPress converts IDs to absolute
 * integers.
 *
 * @since 2.7.0 bbPress (r8639)
 * @access private
 *
 * @param mixed $value Value to parse.
 * @return array<int> Sanitized IDs.
 */
function bbp_parse_id_list( $value ) {
	if ( is_array( $value ) ) {
		$values = $value;
	} elseif ( is_scalar( $value ) ) {
		$values = wp_parse_list( (string) $value );
	} else {
		return array();
	}

	// Do not turn negative IDs into existing positive IDs.
	$ids = array();
	foreach ( $values as $key => $id ) {
		if ( is_scalar( $id ) && ( bbp_parse_int( $id ) >= 0 ) ) {
			$ids[ $key ] = $id;
		}
	}

	return wp_parse_id_list( $ids );
}

/**
 * Parse a filtered ID list only when it changes.
 *
 * Keep an already parsed list when its filter leaves it alone, while still
 * accepting filtered strings and lists.
 *
 * @since 2.7.0 bbPress (r8692)
 * @access private
 *
 * @param int[] $ids          Parsed IDs.
 * @param mixed $filtered_ids Filtered IDs.
 * @return int[] Parsed filtered IDs.
 */
function bbp_parse_filtered_id_list( $ids, $filtered_ids ) {
	if ( $filtered_ids === $ids ) {
		return $ids;
	}

	return bbp_parse_id_list( $filtered_ids );
}

/**
 * Convert a renderable value to a string.
 *
 * Filters, options, metadata, and query variables may contain values that
 * cannot be used as text. Keep scalar and stringable values, or use an empty
 * string when no text is available.
 *
 * @since 2.7.0 bbPress (r8687)
 * @access private
 *
 * @param mixed $value Value to convert.
 * @return string Renderable value, or an empty string.
 */
function bbp_parse_string( $value ) {
	if ( is_scalar( $value ) || ( is_object( $value ) && method_exists( $value, '__toString' ) ) ) {
		return (string) $value;
	}

	return '';
}

/**
 * Get a string value from an argument array.
 *
 * Parsed arguments can be changed by filters. Keep scalar and stringable values
 * for rendering, and ignore values that cannot be rendered as strings.
 *
 * @since 2.7.0 bbPress (r8637)
 * @access private
 *
 * @param array<mixed> $args    Argument values.
 * @param string       $key     Argument name.
 * @param string       $default Value for a missing or null argument.
 * @return string Renderable argument value.
 */
function bbp_get_string_arg( $args, $key, $default = '' ) {
	if ( ! isset( $args[ $key ] ) ) {
		return $default;
	}

	return bbp_parse_string( $args[ $key ] );
}

/**
 * Cast a scalar value to an integer.
 *
 * Filters, options, and metadata may contain arrays or objects. Those values
 * cannot represent one integer, so use zero instead of casting them to one.
 *
 * @since 2.7.0 bbPress (r8647)
 * @access private
 *
 * @param mixed $value Value to cast.
 * @return int Integer value, or zero for a non-scalar value.
 */
function bbp_parse_int( $value ) {
	return is_scalar( $value ) ? (int) $value : 0;
}

/**
 * Keep a filtered count as an integer or formatted string.
 *
 * Count getters can return false when a count is unavailable. Preserve those
 * values and ignore arrays or other values that cannot be used as counts.
 *
 * @since 2.7.0 bbPress (r8689)
 * @access private
 *
 * @param mixed $value Filtered count.
 * @return int|string|false Count value, or false when malformed.
 */
function bbp_parse_count( $value ) {
	if ( is_int( $value ) || is_string( $value ) || ( false === $value ) ) {
		return $value;
	}

	return false;
}

/**
 * Get a post by ID without falling back to the global post.
 *
 * WordPress uses the global post when get_post() receives zero. Resolve only
 * positive IDs so malformed values cannot select the current post.
 *
 * @since 2.7.0 bbPress (r8650)
 * @access private
 *
 * @param mixed $post_id Post ID to look up.
 * @return WP_Post|null Post object, or null for an invalid or missing ID.
 */
function bbp_get_post_by_id( $post_id ) {
	$post_id = bbp_parse_int( $post_id );

	return ( $post_id > 0 ) ? get_post( $post_id ) : null;
}

/**
 * Validate an absolute HTTP or HTTPS URL.
 *
 * The host may differ from the current site, as with Multisite or domain mapping.
 *
 * @since 2.7.0 bbPress (r8532)
 *
 * @param mixed $url Value to check.
 * @return string|false The unchanged URL if valid, or false if invalid.
 */
function bbp_validate_url( $url = '' ) {
	if ( ! is_string( $url ) || '' === $url ) {
		return false;
	}

	// Reject unescaped whitespace, unsafe delimiters, and broken percent escapes.
	if ( preg_match( '/[\x00-\x20\x7F<>"\x5C]/', $url ) || preg_match( '/%(?![a-f0-9]{2})/i', $url ) ) {
		return false;
	}

	$parts = wp_parse_url( $url );

	$valid = is_array( $parts )
		&& ! empty( $parts['host'] )
		&& isset( $parts['scheme'] )
		&& in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true );

	return $valid ? $url : false;
}

/**
 * Remove unsafe markup from forum, topic, and reply titles before storage.
 *
 * This protects importers and other integrations that write directly through
 * WordPress instead of using the bbPress form handlers.
 *
 * @since 2.7.0 bbPress (r8156)
 *
 * @param array<string, mixed> $data Post data.
 * @return array<string, mixed> Filtered post data.
 */
function bbp_filter_post_title_data( $data = array() ) {
	$post_types = array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() );

	if (
		isset( $data['post_type'], $data['post_title'] )
		&& in_array( $data['post_type'], $post_types, true )
		&& is_string( $data['post_title'] )
	) {
		$data['post_title'] = wp_filter_post_kses( $data['post_title'] );
	}

	return $data;
}

/**
 * Remove unsafe stored markup when a forum, topic, or reply title is displayed.
 *
 * This protects titles that were saved before title storage was normalized.
 * More specific bbPress title filters still run after this callback.
 *
 * @since 2.7.0 bbPress (r8156)
 *
 * @param string $title   Post title.
 * @param int    $post_id Post ID.
 * @return string Filtered post title.
 */
function bbp_filter_post_title( $title = '', $post_id = 0 ) {
	$post_types = array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() );

	if ( in_array( get_post_type( $post_id ), $post_types, true ) ) {
		$title = wp_kses_post( $title );
	}

	return $title;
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
 * @param array<string, mixed> $data                Processed post data.
 * @param array<string, mixed> $postarr             Sanitized post data.
 * @param array<string, mixed> $unsanitized_postarr Original post data.
 * @param bool  $update              Whether this is an existing post.
 * @return array<string, mixed> Filtered post data.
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
 * @since 2.6.21 bbPress (r8036)
 *
 * @param array<string, mixed> $data Post data.
 * @return array<string, mixed> Filtered post data.
 */
function bbp_set_pending_post_date_gmt( $data = array() ) {
	if (
		isset( $data['post_type'], $data['post_status'], $data['post_date'], $data['post_date_gmt'] )
		&& in_array( $data['post_type'], array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true )
		&& ( bbp_get_pending_status_id() === $data['post_status'] )
		&& ( '0000-00-00 00:00:00' === $data['post_date_gmt'] )
		&& is_string( $data['post_date'] )
	) {
		$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
	}

	return $data;
}

/**
 * Fix post author id on post save.
 *
 * When a logged in user changes the status of an anonymous reply or topic, or
 * edits it, the post_author field is set to the logged in user's id. This
 * function fixes that.
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array<string, mixed> $data Post data.
 * @param array<string, mixed> $postarr Original post array (includes post id).
 * @return array<string, mixed> Data.
 */
function bbp_fix_post_author( $data = array(), $postarr = array() ) {
	$post_id = bbp_parse_int( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	// Post is not being updated or the post_author is already 0, return
	if ( ( $post_id <= 0 ) || empty( $data['post_author'] ) ) {
		return $data;
	}

	// Post is not a topic or reply, return
	if ( ! isset( $data['post_type'] ) || ! in_array( $data['post_type'], array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return $data;
	}

	// Is the post by an anonymous user?
	if (
		( bbp_get_topic_post_type() === $data['post_type'] && ! bbp_is_topic_anonymous( $post_id ) )
		||
		( bbp_get_reply_post_type() === $data['post_type'] && ! bbp_is_reply_anonymous( $post_id ) )
	) {
		return $data;
	}

	// The post is being updated. It is a topic or a reply and is written by an anonymous user.
	// Set the post_author back to 0
	$data['post_author'] = 0;

	return $data;
}

/**
 * Use the previous status when restoring a forum, topic, or reply.
 *
 * Fixes an issue since WordPress 5.6.0. See
 * {@link https://bbpress.trac.wordpress.org/ticket/3433}.
 *
 * @since 2.6.10 bbPress (r7235)
 *
 * @param string $new_status      New status to use when untrashing. Default: 'draft'.
 * @param int    $post_id         Post ID.
 * @param string $previous_status Previous post status from '_wp_trash_meta_status' meta key. Default: 'pending'.
 * @return string Status to use when restoring the post.
 */
function bbp_fix_untrash_post_status( $new_status = 'draft', $post_id = 0, $previous_status = 'pending' ) {

	// Bail if not a forum, topic, or reply
	if ( ! bbp_is_forum( $post_id ) && ! bbp_is_topic( $post_id ) && ! bbp_is_reply( $post_id ) ) {
		return $new_status;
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
 * @since 2.6.17 bbPress (r7449)
 *
 * @param string  $new_status New post status.
 * @param string  $old_status Old post status.
 * @param WP_Post|false $post Post object.
 * @return bool|null Short-circuit result, or null when updates run normally.
 */
function bbp_update_counts_on_transition_post_status( $new_status = '', $old_status = '', $post = false ) {
	// Bail if there is no post to update
	if ( ! ( $post instanceof WP_Post ) ) {
		return null;
	}

	/**
	 * Short-circuits count updates for a persisted post-status transition.
	 *
	 * Returning a non-null value prevents the normal topic and reply count
	 * updates. This allows integrations with custom post-status lifecycles or
	 * count storage to replace the complete transition operation.
	 *
	 * @since 2.6.17 bbPress (r7475)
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
		return null;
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

	return null;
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
 * @param string  $datetime Gets run through strtotime().
 * @param boolean $utc      Whether the timestamp is in UTC. Defaults to true.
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
			$cur_time = empty( $utc )
				? (int) wp_date( 'U' )
				: time();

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

	/**
	 * Filters whether the edit lock has expired.
	 *
	 * @since 2.0.0 bbPress (r3134)
	 *
	 * @param bool $retval True by default, if date is past, or editing is disabled.
	 * @param string $datetime Gets run through strtotime().
	 * @param boolean $utc Whether the timestamp is in UTC. Defaults to true.
	 */
	return (bool) apply_filters( 'bbp_past_edit_lock', $retval, $datetime, $utc );
}

/**
 * Get number of days something should remain trashed for before it is cleaned
 * up by WordPress Cron. If set to 0, items will skip trash and be deleted
 * immediately.
 *
 * @since 2.6.0 bbPress (r6432)
 *
 * @param string $context Provide context for additional filtering.
 * @return int Number of days items remain in trash.
 */
function bbp_get_trash_days( $context = 'forum' ) {

	// Sanitize the context
	$context = sanitize_key( $context );

	// Check the WordPress constant
	$days    = defined( 'EMPTY_TRASH_DAYS' )
		? (int) EMPTY_TRASH_DAYS
		: 30;

	/**
	 * Filters the number of days something should remain trashed for before it is cleaned.
	 *
	 * @since 2.6.0 bbPress (r6432)
	 *
	 * @param int $days Number of days items remain in trash.
	 * @param string $context Provide context for additional filtering.
	 */
	return (int) apply_filters( 'bbp_get_trash_days', $days, $context );
}

/** Statistics ****************************************************************/

/**
 * Get the forum statistics.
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
 * @param array<string, mixed> $args Optional. The function supports these arguments (all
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
 *  - count_empty_tags:      Whether to count empty tags.
 *
 * @return array{
 *     user_count:string,
 *     forum_count:string,
 *     topic_count:string,
 *     topic_count_hidden:string,
 *     reply_count:string,
 *     reply_count_hidden:string,
 *     topic_tag_count:string,
 *     empty_topic_tag_count:string,
 *     hidden_topic_title:string,
 *     hidden_reply_title:string,
 *     ...<string, mixed>
 * } Array of statistics.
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

	// Users with a forum role on the current site
	$user_count = ! empty( $r['count_users'] )
		? bbp_get_total_forum_users()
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
		$published_count = bbp_parse_int( $all_topics->{$publish} );
		$closed_count    = bbp_parse_int( $all_topics->{$closed} );
		$topic_count     = $published_count + $closed_count;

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
		$tag_count = wp_count_terms(
			array(
				'taxonomy'   => $tt_id,
				'hide_empty' => true
			)
		);

		if ( ! is_wp_error( $tag_count ) ) {
			$topic_tag_count = $tag_count;

			// Empty tags
			if ( ! empty( $r['count_empty_tags'] ) && ! empty( $caps['edit_topic_tags'] ) ) {
				$all_tag_count = wp_count_terms( array( 'taxonomy' => $tt_id ) );
				if ( ! is_wp_error( $all_tag_count ) ) {
					$empty_topic_tag_count = $all_tag_count - $topic_tag_count;
				}
			}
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
	foreach ( $counts as $key => $count ) {
		$counts[ $key ] = is_scalar( $count ) ? absint( $count ) : 0;
	}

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

	/**
	 * Filters the forum statistics.
	 *
	 * @since 2.0.0 bbPress (r2769)
	 *
	 * @param array<string, mixed> $statistics Array of statistics.
	 * @param array $r Arguments.
	 * @param array<string, mixed> $args Requested statistics.
	 */
	$statistics = (array) apply_filters( 'bbp_get_statistics', $statistics, $r, $args );

	// Keep the display values safe for templates after filtering.
	foreach ( array_keys( $counts ) as $key ) {
		$value              = isset( $statistics[ $key ] ) ? $statistics[ $key ] : 0;
		$statistics[ $key ] = is_scalar( $value ) ? (string) $value : '0';
	}
	$statistics['hidden_topic_title'] = bbp_get_string_arg( $statistics, 'hidden_topic_title' );
	$statistics['hidden_reply_title'] = bbp_get_string_arg( $statistics, 'hidden_reply_title' );

	return $statistics;
}

/** New/edit topic/reply helpers **********************************************/

/**
 * Set a normal bbPress revision author to the author of its parent post.
 *
 * @since 2.6.21 bbPress (r8078)
 *
 * @param array<string, mixed> $data Post data.
 * @return array<string, mixed> Post data.
 */
function bbp_filter_revision_post_author( $data = array() ) {
	if ( isset( $data['post_type'], $data['post_parent'] ) && ( 'revision' === $data['post_type'] ) && ! empty( $data['post_parent'] ) ) {
		$parent = bbp_get_post_by_id( $data['post_parent'] );
		$name   = isset( $data['post_name'] ) ? $data['post_name'] : '';
		if ( is_scalar( $name ) ) {
			$name = (string) $name;
		}

		if ( ! empty( $parent ) && in_array( $parent->post_type, bbp_get_post_types(), true ) && ( empty( $name ) || ( is_string( $name ) && ( false === strpos( $name, '-autosave-v1' ) ) ) ) ) {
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
 * Filter anonymous post data.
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
 * @param array<string, mixed> $args Optional. If no args are there, then $_POST values are.
 * @return array<string, mixed> Filtered anonymous author data.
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

	/**
	 * Filters an anonymous author's name before saving a post.
	 *
	 * @since 2.0.0 bbPress (r2734)
	 *
	 * @param string $bbp_anonymous_name An anonymous author's name before saving a post.
	 */
	$name                    = bbp_get_string_arg( $r, 'bbp_anonymous_name' );
	$name                    = apply_filters( 'bbp_pre_anonymous_post_author_name', $name );
	$r['bbp_anonymous_name'] = bbp_parse_string( $name );
	if ( empty( $r['bbp_anonymous_name'] ) ) {
		bbp_add_error( 'bbp_anonymous_name',  __( '<strong>Error</strong>: Invalid author name.', 'bbpress' ) );
	}

	// Filter email address

	/**
	 * Filters an anonymous author's email before saving a post.
	 *
	 * @since 2.0.0 bbPress (r2734)
	 *
	 * @param string $bbp_anonymous_email An anonymous author's email before saving a post.
	 */
	$email                    = bbp_get_string_arg( $r, 'bbp_anonymous_email' );
	$email                    = apply_filters( 'bbp_pre_anonymous_post_author_email', $email );
	$r['bbp_anonymous_email'] = bbp_parse_string( $email );
	if ( empty( $r['bbp_anonymous_email'] ) ) {
		bbp_add_error( 'bbp_anonymous_email', __( '<strong>Error</strong>: Invalid email address.', 'bbpress' ) );
	}

	// Website is optional (can be empty)

	/**
	 * Filters an anonymous author's website before saving a post.
	 *
	 * @since 2.0.0 bbPress (r2734)
	 *
	 * @param string $bbp_anonymous_website An anonymous author's website before saving a post.
	 */
	$website                    = bbp_get_string_arg( $r, 'bbp_anonymous_website' );
	$website                    = apply_filters( 'bbp_pre_anonymous_post_author_website', $website );
	$r['bbp_anonymous_website'] = bbp_parse_string( $website );

	/**
	 * Filters the filtered anonymous author data.
	 *
	 * @since 2.0.0 bbPress (r2734)
	 *
	 * @param array<array-key, mixed> $r Filtered anonymous author data.
	 * @param array<string, mixed> $args If no args are there, then $_POST values are.
	 */
	$r = (array) apply_filters( 'bbp_filter_anonymous_post_data', $r, $args );

	return array_filter( $r, 'is_string', ARRAY_FILTER_USE_KEY );
}

/**
 * Sanitize an array of anonymous post author data.
 *
 * @since 2.6.0 bbPress (r6400)
 *
 * @param array<array-key, mixed> $anonymous_data Anonymous author data to sanitize.
 * @return array<array-key, mixed> Sanitized anonymous author data.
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
			$value = $r[ $bbp_field ];
			$r[ $bbp_field ] = is_scalar( $value )
				? $bbp_db->strip_invalid_text_for_column( $bbp_db->comments, $comment_field, (string) $value )
				: '';
		}
	}

	/**
	 * Filters the sanitized anonymous author data.
	 *
	 * @since 2.6.0 bbPress (r6400)
	 *
	 * @param array<array-key, mixed> $r Sanitized anonymous author data.
	 * @param array<array-key, mixed> $anonymous_data Anonymous author data to sanitize.
	 */
	return (array) apply_filters( 'bbp_sanitize_anonymous_post_author', $r, $anonymous_data );
}

/**
 * Update the relevant meta-data for an anonymous post author.
 *
 * @since 2.6.0 bbPress (r6400)
 *
 * @param int    $post_id        Post ID.
 * @param array<string, mixed> $anonymous_data Anonymous author data.
 * @param string $post_type      Post type.
 * @return void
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
		$anon_value = is_scalar( $anon_value ) ? (string) $anon_value : '';

		// Update, or delete if empty
		! empty( $anon_value )
			? update_post_meta( $post_id, '_' . $anon_key, $anon_value, false )
			: delete_post_meta( $post_id, '_' . $anon_key );
	}
}

/**
 * Check for duplicate topics/replies.
 *
 * Check to make sure that a user is not making a duplicate post.
 *
 * @since 2.0.0 bbPress (r2763)
 *
 * @param array<string, mixed> $post_data Contains information about the comment.
 * @return bool True if it is not a duplicate, false if it is.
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
	$author_id = bbp_parse_int( $r['post_author'] );
	if ( user_can( $author_id, 'throttle' ) ) {
		return true;
	}

	// Get the DB
	$bbp_db = bbp_db();

	// Default clauses
	$join = $where = '';

	// Check for anonymous post
	$anonymous = isset( $r['anonymous_data'] ) && is_array( $r['anonymous_data'] ) ? $r['anonymous_data'] : array();
	$email     = isset( $anonymous['bbp_anonymous_email'] ) && is_scalar( $anonymous['bbp_anonymous_email'] )
		? (string) $anonymous['bbp_anonymous_email']
		: '';
	if ( empty( $r['post_author'] ) && ( '' !== $email ) ) {

		// Sanitize the email address for querying
		$email = sanitize_email( $email );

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
			if ( false === $clauses ) {
				return false;
			}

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

	/**
	 * Filters the query used to find duplicate posts.
	 *
	 * @since 2.0.0 bbPress (r2763)
	 *
	 * @param string $query The query used to find duplicate posts.
	 * @param array $r Parsed arguments.
	 */
	$dupe   = apply_filters( 'bbp_check_for_duplicate_query', $query, $r );

	// Dupe found
	if ( $bbp_db->get_var( $dupe ) ) {
		/**
		 * Fires when bbPress detects duplicate post content.
		 *
		 * @since 2.0.0 bbPress (r2763)
		 *
		 * @param array $post_data The post data.
		 */
		do_action( 'bbp_check_for_duplicate_trigger', $post_data );
		return false;
	}

	// Dupe not found
	return true;
}

/**
 * Check for flooding.
 *
 * Check to make sure that a user is not making too many posts in a short amount
 * of time.
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}).
 * @param int   $author_id Optional. Supply if it's a post by a logged in user.
 *                          Do not supply if supplying $anonymous_data.
 * @return bool True if there is no flooding, false if there is.
 */
function bbp_check_for_flood( $anonymous_data = array(), $author_id = 0 ) {

	// Allow for flood check to be skipped

	/**
	 * Filters whether to skip the posting flood check.
	 *
	 * @since 2.6.0 bbPress (r6442)
	 *
	 * @param bool $value Whether to skip the posting flood check.
	 * @param array<string, mixed> $anonymous_data Anonymous data.
	 * @param int $author_id Author id.
	 */
	if ( apply_filters( 'bbp_bypass_check_for_flood', false, $anonymous_data, $author_id ) ) {
		return true;
	}

	// Option disabled. No flood checks.
	$throttle_time = bbp_parse_int( get_option( '_bbp_throttle_time' ) );
	if ( ( $throttle_time <= 0 ) || ! bbp_allow_content_throttle() ) {
		return true;
	}

	// User is anonymous, so check a transient based on the IP
	if ( ! empty( $anonymous_data ) ) {
		$last_posted = bbp_parse_int( get_transient( '_bbp_' . bbp_current_author_ip() . '_last_posted' ) );

		if ( ! empty( $last_posted ) && ( time() < ( $last_posted + $throttle_time ) ) ) {
			return false;
		}

	// User is logged in, so check their last posted time
	} elseif ( ! empty( $author_id ) ) {
		$author_id   = (int) $author_id;
		$last_posted = bbp_parse_int( bbp_get_user_last_posted( $author_id ) );

		if ( ! empty( $last_posted ) && ( time() < ( $last_posted + $throttle_time ) ) && ! user_can( $author_id, 'throttle' ) ) {
			return false;
		}
	} else {
		return false;
	}

	return true;
}

/**
 * Checks topics and replies against the discussion moderation of blocked keys.
 *
 * @since 2.1.0 bbPress (r3581)
 *
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                               supply if supplying $author_id. Should be
 *                               sanitized (see {@link bbp_filter_anonymous_post_data()}).
 * @param int    $author_id Topic or reply author ID.
 * @param string $title The title of the content.
 * @param string $content The content being posted.
 * @param mixed  $strict  False for moderation_keys. True for disallowed_keys.
 *                        String for custom keys. Other values use moderation_keys.
 * @return bool True if test is passed, false if fail.
 */
function bbp_check_for_moderation( $anonymous_data = array(), $author_id = 0, $title = '', $content = '', $strict = false ) {
	if ( ! is_bool( $strict ) && ! is_string( $strict ) ) {
		$strict = false;
	}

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

	// Strict mode uses WordPress "disallow" settings
	if ( true === $strict ) {
		$hook_name   = 'blacklist';
		$option_name = 'disallowed_keys';

	// Non-strict uses WordPress "moderation" settings
	} elseif ( false === $strict ) {
		$hook_name   = 'moderation';
		$option_name = 'moderation_keys';
	}

	// Allow for moderation check to be skipped

	/**
	 * Filters whether to skip a moderation check.
	 *
	 * The hook name uses the moderation key in place of `{$hook_name}`.
	 *
	 * @since 2.6.0 bbPress (r6855)
	 *
	 * @param bool $value Whether to skip a moderation check.
	 * @param array<string, mixed> $anonymous_data Anonymous data.
	 * @param int $author_id Author id.
	 * @param string $title Title.
	 * @param string $content Content.
	 * @param bool|string $strict Moderation check mode or custom key.
	 */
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
	if ( ( false === $strict ) && bbp_allow_moderation_links() ) {
		$max_links = bbp_get_moderation_link_limit();
		if ( ! empty( $max_links ) ) {

			// How many links?
			$num_links = preg_match_all( '/(http|ftp|https):\/\//i', $content, $match_out );

			// Allow for bumping the max to include the user's URL
			$author_url = '';
			if ( ! empty( $anonymous_data ) ) {
				if ( ! empty( $anonymous_data['bbp_anonymous_website'] ) ) {
					$author_url = $anonymous_data['bbp_anonymous_website'];
				}
			} elseif ( ! empty( $author_id ) ) {
				$link_user = get_userdata( $author_id );
				if ( ! empty( $link_user ) ) {
					$author_url = $link_user->user_url;
				}
			}

			if ( ! empty( $author_url ) ) {
				$num_links = apply_filters( 'comment_max_links_url', $num_links, $author_url, $content );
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
	 * The hook name uses the moderation key in place of `{$hook_name}`.
	 *
	 * @since 2.6.0 bbPress (r6855)
	 *
	 * @param string $moderation List of moderation keys. One per new line.
	 */
	$moderation = get_option( $option_name );
	$moderation = is_scalar( $moderation ) ? trim( (string) $moderation ) : '';
	$moderation = apply_filters( "bbp_{$hook_name}_keys", $moderation );

	// Bail if no words to look for
	if ( empty( $moderation ) ) {
		return true;
	}
	if ( ! is_string( $moderation ) ) {
		return false;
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
			if ( ! is_scalar( $post_data ) ) {
				return false;
			}

			// Check each user data for current word
			if ( preg_match( $pattern, (string) $post_data ) ) {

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
 *
 * @param array<string, mixed> $anonymous_data Optional anonymous author data.
 * @param int    $author_id      Topic or reply author ID.
 * @param string $title          Content title.
 * @param string $content        Content being posted.
 * @return bool Whether the content passes the moderation check.
 */
function bbp_check_for_blacklist( $anonymous_data = array(), $author_id = 0, $title = '', $content = '' ) {
	return bbp_check_for_moderation( $anonymous_data, $author_id, $title, $content, true );
}

/** Subscriptions *************************************************************/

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
 * Send a subscription email to each recipient with an unsubscribe link.
 *
 * @since 2.6.24 bbPress (r8786)
 * @since 2.7.0 bbPress (r8349) Add personal unsubscribe links.
 *
 * @param array<array-key, mixed>           $email_addresses Email addresses.
 * @param string                           $subject         Email subject.
 * @param string                           $message         Email message.
 * @param mixed                            $headers         Email headers supplied by a filter.
 * @param array<int|string, array<string, mixed>> $subscriptions   Subscription object data keyed by user ID.
 * @return bool Whether any email was sent.
 */
function bbp_send_subscription_emails( $email_addresses = array(), $subject = '', $message = '', $headers = array(), $subscriptions = array() ) {
	$shared_headers = ! empty( $headers ) ? bbp_parse_mail_headers( $headers ) : array();

	if ( ! empty( $shared_headers ) ) {
		// Keep each delivery private. Drop an entry if any line starts with a
		// To, Cc, or Bcc field, ignoring case and spacing. Keep Reply-To.
		$shared_headers = preg_grep( '/^\s*(?:to|cc|bcc)\s*:/im', $shared_headers, PREG_GREP_INVERT );
	}

	if ( false === $shared_headers ) {
		return false;
	}

	$sent         = false;
	$valid_emails = array();
	foreach ( (array) $email_addresses as $key => $email_address ) {
		if ( is_string( $email_address ) ) {
			$valid_emails[ $key ] = $email_address;
		}
	}
	$email_addresses = $valid_emails;
	$subscriptions   = bbp_get_subscription_email_contexts( $subscriptions, $email_addresses );

	foreach ( $email_addresses as $recipient ) {
		$email_address = bbp_get_subscription_email_address( $recipient );
		if ( '' === $email_address ) {
			continue;
		}

		$user          = get_user_by( 'email', $email_address );
		$user_id       = ( $user instanceof WP_User )
			? $user->ID
			: 0;
		$subscription  = ! empty( $user_id ) && ! empty( $subscriptions[ $user_id ] )
			? wp_parse_args(
				$subscriptions[ $user_id ],
				array(
					'object_id'   => 0,
					'object_type' => 'post'
				)
			)
			: array();
		$object_id     = 0;
		if ( ! empty( $subscription['object_id'] ) && is_scalar( $subscription['object_id'] ) ) {
			$object_id = absint( $subscription['object_id'] );
		}
		$object_type   = ! empty( $subscription['object_type'] ) && is_string( $subscription['object_type'] )
			? sanitize_key( $subscription['object_type'] )
			: 'post';
		$receipt       = bbp_get_subscription_email_receipt( $user_id, $object_id, $object_type );
		$unsubscribe   = ! empty( $object_id )
			? bbp_get_subscription_unsubscribe_url( $user_id, $object_id, $object_type )
			: false;
		$email_headers = $shared_headers;
		$email_message = ! empty( $receipt )
			? $message . "\n\n" . $receipt
			: $message;

		if ( ! empty( $unsubscribe ) ) {
			$email_message  .= "\n\n" . __( 'Unsubscribe from this subscription:', 'bbpress' );
			$email_message  .= "\n" . $unsubscribe;
			$email_headers[] = 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe ) . '>';
			$email_headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		} else {
			$email_message .= "\n\n" . __( 'Login and visit your subscriptions to unsubscribe from these emails.', 'bbpress' );
		}

		$email = array(
			'to'          => trim( $recipient ),
			'subject'     => $subject,
			'message'     => $email_message,
			'headers'     => $email_headers,
			'attachments' => array()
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
		$email = (array) apply_filters( 'bbp_subscription_email', $email, $user_id, $object_id, $object_type );

		if ( empty( $email['to'] ) || empty( $email['subject'] ) || empty( $email['message'] ) ) {
			continue;
		}

		$to           = $email['to'];
		$mail_subject = bbp_parse_string( $email['subject'] );
		$mail_body    = bbp_parse_string( $email['message'] );
		$mail_headers = $email['headers'] ?? array();
		$attachments  = $email['attachments'] ?? array();
		if ( is_array( $to ) ) {
			$to = bbp_get_string_array_values( $to );
		} elseif ( ! is_string( $to ) ) {
			continue;
		}
		if ( is_array( $attachments ) ) {
			$attachments = bbp_get_string_array_values( $attachments );
		} elseif ( empty( $attachments ) ) {
			$attachments = array();
		} elseif ( ! is_string( $attachments ) ) {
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

		$sent = wp_mail( $to, $mail_subject, $mail_body, $mail_headers, $attachments ) || $sent;
	}

	return $sent;
}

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

	// Bail if topic and taxonomy subscriptions are turned off
	$topic_subscriptions = bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() );
	$term_subscriptions  = bbp_get_topic_subscription_taxonomies();

	if ( empty( $topic_subscriptions ) && empty( $term_subscriptions ) ) {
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

	// Get topic and taxonomy subscribers
	$topic_email_type = 'subscriptions:post:' . bbp_get_topic_post_type();
	$topic_user_ids   = ! empty( $topic_subscriptions )
		? bbp_filter_notification_user_ids( bbp_get_subscribers( $topic_id ), $topic_email_type )
		: array();
	$term_contexts    = ! empty( $term_subscriptions )
		? bbp_get_topic_term_subscription_contexts( $topic_id, true )
		: array();
	$term_user_ids    = array_keys( $term_contexts );

	// Prefer topic subscriptions for shared users, and remove the reply author
	$term_user_ids  = bbp_parse_id_list( array_diff( $term_user_ids, $topic_user_ids, array( (int) $reply_author ) ) );
	$topic_user_ids = bbp_parse_id_list( array_diff( $topic_user_ids, array( (int) $reply_author ) ) );
	$user_ids       = bbp_parse_id_list( array_merge( $topic_user_ids, $term_user_ids ) );

	/**
	 * Filters the user IDs that receive a new-reply subscription email.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 * @since 2.7.0 bbPress (r8360) Add topic and term subscriber IDs.
	 *
	 * @param array $user_ids       Subscriber user IDs.
	 * @param int   $reply_id       Reply ID.
	 * @param int   $topic_id       Topic ID.
	 * @param array $topic_user_ids Topic subscriber user IDs.
	 * @param array $term_user_ids  Term-only subscriber user IDs.
	 */
	$user_ids = (array) apply_filters( 'bbp_topic_subscription_user_ids', $user_ids, $reply_id, $topic_id, $topic_user_ids, $term_user_ids );

	// Remove subscribers who cannot read the notification content
	$user_ids = bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id, $reply_id );

	// Subscriber filters may add recipients without a term context
	$topic_recipients = array_fill_keys( $topic_user_ids, true );
	foreach ( $user_ids as $key => $subscriber_id ) {
		if ( ! isset( $topic_recipients[ $subscriber_id ] ) && empty( $term_contexts[ $subscriber_id ] ) && ! bbp_is_user_notification_enabled( $subscriber_id, $topic_email_type ) ) {
			unset( $user_ids[ $key ] );
		}
	}

	// Bail of the reply author was the only one subscribed.
	if ( empty( $user_ids ) ) {
		return false;
	}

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
		$reply_content     = bbp_make_plain_text( bbp_get_reply_content( $reply_id ) );
		$message           = sprintf(

			/* translators: 1: Reply author name, 2: Reply content, 3: Reply URL */
			esc_html__(
				'%1$s wrote:

%2$s

Post Link: %3$s

-----------',
				'bbpress'
			),
			$reply_author_name,
			$reply_content,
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
	if ( empty( $message ) ) {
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
	if ( empty( $subject ) ) {
		bbp_restore_all_filters( 'bbp_get_reply_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	/** Send it ***************************************************************/

	$mail = bbp_get_subscription_mail_args( $email_addresses );

	// Identify the topic or term subscription represented by each email
	$subscriptions = array();
	$recipients    = array_fill_keys( $user_ids, true );

	foreach ( array_intersect( $user_ids, $topic_user_ids ) as $subscriber_id ) {
		$subscriptions[ $subscriber_id ] = array(
			'object_id'   => $topic_id,
			'object_type' => 'post'
		);
	}

	foreach ( $term_contexts as $subscriber_id => $subscription ) {
		if ( isset( $recipients[ $subscriber_id ] ) && ! isset( $subscriptions[ $subscriber_id ] ) && ! empty( $subscription ) ) {
			$subscriptions[ $subscriber_id ] = $subscription;
		}
	}

	// Preserve topic context for subscriber filters that add recipients
	foreach ( $user_ids as $subscriber_id ) {
		if ( ! isset( $subscriptions[ $subscriber_id ] ) ) {
			$subscriptions[ $subscriber_id ] = array(
				'object_id'   => $topic_id,
				'object_type' => 'post'
			);
		}
	}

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

	// Send notification emails
	bbp_send_subscription_emails( $mail['recipients'], $subject, $message, $mail['headers'], $subscriptions );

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

	$forum_subscriptions = bbp_is_subscription_subtype_active( 'post', bbp_get_forum_post_type() );
	$term_subscriptions  = bbp_get_topic_subscription_taxonomies();

	// Bail if forum and taxonomy subscriptions are turned off
	if ( empty( $forum_subscriptions ) && empty( $term_subscriptions ) ) {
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

	/**
	 * Necessary for backwards compatibility
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2620
	 */
	$user_id  = 0;

	/** Topic *****************************************************************/

	// Bail if topic is not public (both open/closed are public)
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	// Poster name
	$topic_author_name = bbp_get_topic_author_display_name( $topic_id );

	/** Users *****************************************************************/

	// Get forum and taxonomy subscribers
	$forum_email_type = 'subscriptions:post:' . bbp_get_forum_post_type();
	$forum_user_ids   = ! empty( $forum_subscriptions )
		? bbp_filter_notification_user_ids( bbp_get_subscribers( $forum_id ), $forum_email_type )
		: array();
	$term_contexts    = ! empty( $term_subscriptions )
		? bbp_get_topic_term_subscription_contexts( $topic_id, true )
		: array();
	$term_user_ids    = array_keys( $term_contexts );

	// Prefer forum subscriptions for shared users, and remove the topic author
	$term_user_ids  = bbp_parse_id_list( array_diff( $term_user_ids, $forum_user_ids, array( (int) $topic_author ) ) );
	$forum_user_ids = bbp_parse_id_list( array_diff( $forum_user_ids, array( (int) $topic_author ) ) );
	$user_ids       = bbp_parse_id_list( array_merge( $forum_user_ids, $term_user_ids ) );

	/**
	 * Filters the user IDs that receive a new-topic subscription email.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 * @since 2.7.0 bbPress (r8335) Add forum and term subscriber IDs.
	 *
	 * @param array $user_ids       Subscriber user IDs.
	 * @param int   $topic_id       Topic ID.
	 * @param int   $forum_id       Forum ID.
	 * @param array $forum_user_ids Forum subscriber user IDs.
	 * @param array $term_user_ids  Term-only subscriber user IDs.
	 */
	$user_ids = (array) apply_filters( 'bbp_forum_subscription_user_ids', $user_ids, $topic_id, $forum_id, $forum_user_ids, $term_user_ids );

	// Remove subscribers who cannot read the notification content
	$user_ids = bbp_filter_subscription_user_ids( $user_ids, $forum_id, $topic_id );

	// Subscriber filters may add recipients without a term context
	$forum_recipients = array_fill_keys( $forum_user_ids, true );
	foreach ( $user_ids as $key => $subscriber_id ) {
		if ( ! isset( $forum_recipients[ $subscriber_id ] ) && empty( $term_contexts[ $subscriber_id ] ) && ! bbp_is_user_notification_enabled( $subscriber_id, $forum_email_type ) ) {
			unset( $user_ids[ $key ] );
		}
	}

	// Bail of the reply author was the only one subscribed.
	if ( empty( $user_ids ) ) {
		return false;
	}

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
		$topic_content     = bbp_make_plain_text( bbp_get_topic_content( $topic_id ) );
		$message           = sprintf(

			/* translators: 1: Topic author name, 2: Topic content, 3: Topic URL */
			esc_html__(
				'%1$s wrote:

%2$s

Topic Link: %3$s

-----------',
				'bbpress'
			),
			$topic_author_name,
			$topic_content,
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
	if ( empty( $message ) ) {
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
	if ( empty( $subject ) ) {
		bbp_restore_all_filters( 'bbp_get_topic_content' );
		bbp_restore_all_filters( 'bbp_get_topic_title'   );
		bbp_restore_all_filters( 'the_title'             );
		return null;
	}

	/** Send it ***************************************************************/

	$mail = bbp_get_subscription_mail_args( $email_addresses );

	// Identify the forum or term subscription represented by each email
	$subscriptions = array();
	$recipients    = array_fill_keys( $user_ids, true );

	foreach ( array_intersect( $user_ids, $forum_user_ids ) as $subscriber_id ) {
		$subscriptions[ $subscriber_id ] = array(
			'object_id'   => $forum_id,
			'object_type' => 'post'
		);
	}

	foreach ( $term_contexts as $subscriber_id => $subscription ) {
		if ( isset( $recipients[ $subscriber_id ] ) && ! isset( $subscriptions[ $subscriber_id ] ) && ! empty( $subscription ) ) {
			$subscriptions[ $subscriber_id ] = $subscription;
		}
	}

	// Preserve forum context for subscriber filters that add recipients
	foreach ( $user_ids as $subscriber_id ) {
		if ( ! isset( $subscriptions[ $subscriber_id ] ) ) {
			$subscriptions[ $subscriber_id ] = array(
				'object_id'   => $forum_id,
				'object_type' => 'post'
			);
		}
	}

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

	// Send notification emails
	bbp_send_subscription_emails( $mail['recipients'], $subject, $message, $mail['headers'], $subscriptions );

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
	/** This filter is documented in src/includes/common/functions.php. */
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
 * Split bbPress emails with many Bcc recipients into chunks.
 *
 * Moderation notifications still use Bcc headers. Subscription notifications
 * send individual messages with unsubscribe links.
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

	// Get the maximum number of Bcc's per chunk

	/**
	 * Filters the maximum number of email recipients in one Bcc chunk.
	 *
	 * @since 2.6.0 bbPress (r6919)
	 *
	 * @param int $limit The maximum number of email recipients in one Bcc chunk.
	 * @param array<string, mixed> $args Original arguments.
	 */
	$max_num = (int) apply_filters( 'bbp_get_bcc_chunk_limit', 40, $args );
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
	$match       = '/^bcc: (\w+)/i';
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

/** Login *********************************************************************/

/**
 * Return a clean and reliable logout URL.
 *
 * This function is used to filter `logout_url`. If no $redirect_to value is
 * passed, it will default to the request uri, then the forum root.
 *
 * See: `wp_logout_url()`
 *
 * @since 2.0.0 bbPress (r2815)
 *
 * @param string $url URL used to log out.
 * @param string $redirect_to URL to redirect to after logout.
 *
 * @return string The url.
 */
function bbp_logout_url( $url = '', $redirect_to = '' ) {

	// If there is no redirect in the URL, let's add one...
	if ( ! strstr( $url, 'redirect_to' ) ) {

		// Get the forum root, to maybe use as a default
		$forum_root = bbp_get_root_url();

		// No redirect passed, so use the current request when available
		if ( empty( $redirect_to ) ) {
			$request_host = bbp_get_string_arg( $_SERVER, 'HTTP_HOST' );
			$request_uri  = bbp_get_string_arg( $_SERVER, 'REQUEST_URI' );
			if ( '' !== $request_host && '' !== $request_uri ) {
				$redirect_to = bbp_get_url_scheme() . $request_host . $request_uri;
			} else {
				$redirect_to = $forum_root;
			}
		}

		// Filter the $redirect_to destination

		/**
		 * Filters the redirect URL after logging out.
		 *
		 * @since 2.6.0 bbPress (r6863)
		 *
		 * @param string $redirect_to The redirect URL after logging out.
		 */
		$filtered  = apply_filters( 'bbp_logout_url_redirect_to', $redirect_to );

		// Validate $redirect_to, default to root
		$validated = wp_validate_redirect( $filtered, $forum_root );

		// Assemble $redirect_to and add it (encoded) to full $url
		$appended  = add_query_arg( array( 'loggedout' => 'true' ), $validated );
		$encoded   = urlencode( $appended );
		$url       = add_query_arg( array( 'redirect_to' => $encoded ), $url );
	}

	/**
	 * Filters a clean and reliable logout URL.
	 *
	 * @since 2.0.0 bbPress (r2815)
	 *
	 * @param string $url The url.
	 * @param string $redirect_to URL to redirect to after logout.
	 */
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
 * @param mixed $args Value to merge with $defaults.
 * @param array<array-key, mixed>|string       $defaults Array of defaults, or an empty string for none.
 * @param string              $filter_key String to key the filters from.
 * @return array<array-key, mixed> Merged user defined values with defaults.
 */
function bbp_parse_args( $args, $defaults = array(), $filter_key = '' ) {

	// Setup a temporary array from $args
	if ( is_object( $args ) ) {
		$r = get_object_vars( $args );
	} elseif ( is_array( $args ) ) {
		$r =& $args;
	} else {
		$input = is_scalar( $args ) ? (string) $args : '';
		wp_parse_str( $input, $r );
	}

	// Passively filter the args before the parse
	if ( ! empty( $filter_key ) ) {

		/**
		 * Filters arguments before merging them with defaults.
		 *
		 * The hook name uses the caller-supplied key in place of `{$filter_key}`.
		 *
		 * @since 2.1.0 bbPress (r3840)
		 *
		 * @param array $r Arguments before merging them with defaults.
		 * @param mixed $args Original arguments.
		 * @param array<array-key, mixed>|string $defaults Defaults.
		 */
		$r = apply_filters( "bbp_before_{$filter_key}_parse_args", $r, $args, $defaults );
	}

	// Parse
	if ( is_array( $defaults ) && ! empty( $defaults ) ) {
		$r = array_merge( $defaults, $r );
	}

	// Aggressively filter the args after the parse
	if ( ! empty( $filter_key ) ) {

		/**
		 * Filters arguments after merging them with defaults.
		 *
		 * The hook name uses the caller-supplied key in place of `{$filter_key}`.
		 *
		 * @since 2.1.0 bbPress (r3840)
		 *
		 * @param array $r Arguments after merging them with defaults.
		 * @param mixed $args Original arguments.
		 * @param array<array-key, mixed>|string $defaults Defaults.
		 */
		$r = apply_filters( "bbp_after_{$filter_key}_parse_args", $r, $args, $defaults );
	}

	// Return the parsed results
	return $r;
}

/**
 * Adds ability to include or exclude specific post_parent ID's.
 *
 * @since 2.0.0 bbPress (r2997)
 *
 * @deprecated 2.5.8 bbPress (r5814)
 *
 * @global WP $wp Current WordPress environment instance.
 *
 * @param string          $where Existing SQL WHERE clause.
 * @param object|string $query Query with parent arguments, or an empty string.
 * @return string
 */
function bbp_query_post_parent__in( $where, $query = '' ) {
	global $wp;

	// Noop if WP core supports this already
	if ( in_array( 'post_parent__in', $wp->private_query_vars, true ) ) {
		return $where;
	}

	// Bail if no query arguments are available
	if ( ! is_object( $query ) || ! isset( $query->query_vars ) || ! is_array( $query->query_vars ) ) {
		return $where;
	}

	// Only 1 post_parent so return $where
	if ( is_numeric( $query->query_vars['post_parent'] ) ) {
		return $where;
	}

	// Get the DB
	$bbp_db = bbp_db();

	// Including specific post_parent's
	if ( ! empty( $query->query_vars['post_parent__in'] ) ) {
		$ids = bbp_parse_id_list( $query->query_vars['post_parent__in'] );
		if ( empty( $ids ) ) {
			$where .= ' AND 1 = 0';
		} else {
			$where .= " AND {$bbp_db->posts}.post_parent IN (" . implode( ',', $ids ) . ')';
		}

	// Excluding specific post_parent's
	} elseif ( ! empty( $query->query_vars['post_parent__not_in'] ) ) {
		$ids = bbp_parse_id_list( $query->query_vars['post_parent__not_in'] );
		if ( ! empty( $ids ) ) {
			$where .= " AND {$bbp_db->posts}.post_parent NOT IN (" . implode( ',', $ids ) . ')';
		}
	}

	// Return possibly modified $where
	return $where;
}

/**
 * Query the DB and get the last public post_id that has parent_id as post_parent.
 *
 * @since 2.0.0 bbPress (r2868)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int|false Last active child post ID, or false without a parent.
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
	$posts    = $query->posts;
	$child_id = is_array( $posts ) ? array_shift( $posts ) : null;
	unset( $query );

	/**
	 * Filters the last active child post ID.
	 *
	 * @since 2.0.0 bbPress (r2868)
	 *
	 * @param mixed $child_id Last active child post ID or post object, or null when none is found.
	 * @param int $parent_id Parent id.
	 * @param string $post_type Post type. Defaults to 'post'.
	 */
	$child_id = apply_filters( 'bbp_get_public_child_last_id', $child_id, $parent_id, $post_type );
	if ( $child_id instanceof WP_Post ) {
		return $child_id->ID;
	}

	return bbp_parse_int( $child_id );
}

/**
 * Query the database for child counts, grouped by type & status.
 *
 * @since 2.6.0 bbPress (r6827)
 * @since 2.6.21 bbPress (r8055) Use indexed post relationships for forums and topics.
 *
 * @param int $parent_id Parent forum or topic ID.
 * @return array<array-key, mixed> Filtered child counts, which extensions may reshape.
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
	if ( ! is_array( $retval ) ) {
		$retval = false;
	}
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
		 * @param string|null  $query      Prepared SQL query, or null on failure.
		 * @param int          $parent_id  Parent post ID.
		 * @param string|false $post_type  Parent post type, or false if unknown.
		 */
		$query = apply_filters( 'bbp_get_child_counts_query', $query, $parent_id, $post_type );

		// Get results
		$results = is_string( $query ) && '' !== $query
			? $bbp_db->get_results( $query, ARRAY_A )
			: null;
		$retval = array();

		// Only cache a successful read with usable rows.
		if ( is_array( $results ) && empty( $bbp_db->last_error ) ) {
			$statuses = get_post_stati();
			$valid    = true;

			foreach ( $results as $row ) {
				$valid_row = is_array( $row )
					&& isset( $row['type'], $row['status'], $row['count'] )
					&& is_string( $row['type'] )
					&& is_string( $row['status'] )
					&& ( is_int( $row['count'] ) || is_float( $row['count'] ) || is_string( $row['count'] ) );
				if ( ! $valid_row ) {
					$valid  = false;
					$retval = array();
					break;
				}

				if ( ! isset( $retval[ $row['type'] ] ) ) {
					$retval[ $row['type'] ] = array_fill_keys( $statuses, 0 );
				}
				$retval[ $row['type'] ][ $row['status'] ] = bbp_number_not_negative( $row['count'] );
			}

			if ( $valid ) {
				wp_cache_set( $cache_key, $retval, 'bbpress_posts' );
			}
		}
	}

	/**
	 * Filters the counts of a forum's child posts.
	 *
	 * @since 2.6.0 bbPress (r6827)
	 *
	 * @param array $retval The counts of a forum's child posts.
	 * @param int $parent_id Parent id.
	 */
	return (array) apply_filters( 'bbp_get_child_counts', $retval, $parent_id );
}

/**
 * Filter a list of child counts, from `bbp_get_child_counts()`.
 *
 * @since 2.6.0 bbPress (r6827)
 *
 * @param int          $parent_id ID of post to get child counts from.
 * @param array<array-key, string>|string $types     Optional. Post types to filter by.
 * @param array<array-key, string>|string $statuses  Optional. Post statuses to filter by.
 *
 * @return array<string, array<string, int>> Child counts grouped by post type and status.
 */
function bbp_filter_child_counts_list( $parent_id = 0, $types = array( 'post' ), $statuses = array() ) {

	// Setup local vars
	$retval   = array();
	$types    = array_flip( (array) $types    );
	$statuses = array_flip( (array) $statuses );
	$counts   = bbp_get_child_counts( $parent_id );

	// Loop through counts by type
	foreach ( $counts as $type => $type_counts ) {

		// Skip malformed or unrequested types.
		if ( ! is_string( $type ) || ! isset( $types[ $type ] ) || ! is_array( $type_counts ) ) {
			continue;
		}
		$valid_counts = array();
		foreach ( $type_counts as $status => $count ) {
			if ( ! is_string( $status ) || ! is_numeric( $count ) ) {
				continue;
			}

			$count                   = bbp_parse_int( $count );
			$valid_counts[ $status ] = max( 0, $count );
		}

		// Maybe filter statuses
		if ( ! empty( $statuses ) ) {
			$valid_counts = array_intersect_key( $valid_counts, $statuses );
		}

		// Add type counts to return array
		$retval[ $type ] = $valid_counts;
	}

	/**
	 * Filters the child counts grouped by post type and status.
	 *
	 * @since 2.6.0 bbPress (r6827)
	 *
	 * @param array<string, array<string, int>> $retval Child counts grouped by post type and status.
	 * @param int $parent_id ID of post to get child counts from.
	 * @param array<array-key, string>|string $types Post types to filter by.
	 * @param array<array-key, string>|string $statuses Post statuses to filter by.
	 */
	return (array) apply_filters( 'bbp_filter_child_counts_list', $retval, $parent_id, $types, $statuses );
}

/**
 * Sum a filtered child-count group without using malformed values.
 *
 * @since 2.7.0 bbPress (r8749)
 * @access private
 *
 * @param array<array-key, mixed> $counts Filtered count groups.
 * @param string $post_type Post type to sum.
 * @return int Nonnegative child count.
 */
function bbp_sum_child_counts( $counts, $post_type ) {
	if ( ! isset( $counts[ $post_type ] ) || ! is_array( $counts[ $post_type ] ) ) {
		return 0;
	}

	$total = 0;
	foreach ( $counts[ $post_type ] as $count ) {
		if ( is_numeric( $count ) ) {
			$total += bbp_parse_int( $count );
		}
	}

	return bbp_number_not_negative( $total );
}

/**
 * Query the DB and get a count of public children.
 *
 * @since 2.0.0 bbPress (r2868)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int|false Child count, or false when the post type is missing.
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
	$child_count = bbp_sum_child_counts( $counts, $post_type );

	/**
	 * Filters the child count.
	 *
	 * @since 2.0.0 bbPress (r2868)
	 *
	 * @param int|false $child_count Child count, or false when the post type is missing.
	 * @param int $parent_id Parent id.
	 * @param string $post_type Post type. Defaults to 'post'.
	 */
	return (int) apply_filters( 'bbp_get_public_child_count', $child_count, $parent_id, $post_type );
}
/**
 * Query the DB and get a count of public children.
 *
 * @since 2.6.0 bbPress (r6827)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects.
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 * @return int|false Child count, or false when required arguments are missing.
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
	$child_count = bbp_sum_child_counts( $counts, $post_type );

	/**
	 * Filters the child count.
	 *
	 * @since 2.6.0 bbPress (r6827)
	 *
	 * @param int|false $child_count Child count, or false when required arguments are missing.
	 * @param int $parent_id Parent id.
	 * @param string $post_type Post type. Defaults to 'post'.
	 */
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
 * @param string|array<array-key, string> $post_status Post status or statuses.
 * @return array<int, int> Child post IDs.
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
	return array_values( bbp_parse_id_list( $bbp_db->get_col( $query ) ) );
}

/**
 * Query the DB and get the child id's of public children.
 *
 * @since 2.0.0 bbPress (r2891)
 * @since 2.6.0 bbPress (r5954) Replace direct queries with WP_Query() objects
 *
 * @param int    $parent_id Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 *
 * @return array<array-key, int> Child post IDs.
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

	/**
	 * Filters the child post IDs.
	 *
	 * @since 2.0.0 bbPress (r2891)
	 *
	 * @param mixed $child_ids Child post IDs or post objects returned by the query.
	 * @param int $parent_id Parent id.
	 * @param string $post_type Post type. Defaults to 'post'.
	 */
	$filtered_ids = apply_filters( 'bbp_get_public_child_ids', $child_ids, $parent_id, $post_type );
	if ( ! is_array( $filtered_ids ) ) {
		return bbp_parse_id_list( $filtered_ids );
	}

	$retval = array();
	foreach ( $filtered_ids as $key => $id ) {
		if ( $id instanceof WP_Post ) {
			$id = $id->ID;
		}
		if ( ! is_scalar( $id ) || ( bbp_parse_int( $id ) < 0 ) ) {
			continue;
		}
		$id = absint( $id );
		if ( $id > 0 ) {
			$retval[ $key ] = $id;
		}
	}

	return $retval;
}

/**
 * Query the DB and get the child id's of all children.
 *
 * @since 2.0.0 bbPress (r3325)
 *
 * @param int    $parent_id  Parent id.
 * @param string $post_type Post type. Defaults to 'post'.
 *
 * @return array<array-key, int> Child post IDs.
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
	$child_ids = bbp_parse_id_list( $child_ids );

	/**
	 * Filters the child post IDs.
	 *
	 * @since 2.0.0 bbPress (r3325)
	 *
	 * @param array<array-key, int> $child_ids Child post IDs.
	 * @param int $parent_id Parent id.
	 * @param string $post_type Post type. Defaults to 'post'.
	 */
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
 * @param array<array-key, WP_Post|int> $objects Posts or post IDs, fresh from a query.
 *
 * @return bool True if some IDs were cached.
 */
function bbp_update_post_family_caches( $objects = array() ) {

	// Bail if no posts
	if ( empty( $objects ) ) {
		return false;
	}

	// Default value
	$post_ids = array();

	// Filter the types of IDs to prime

	/**
	 * Filters the metadata keys used to prime post family caches.
	 *
	 * @since 2.6.0 bbPress (r6700)
	 *
	 * @param array $meta_keys The metadata keys used to prime post family caches.
	 * @param array<array-key, WP_Post|int> $objects Objects.
	 */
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
	$ids = bbp_get_string_array_values( $ids );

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
	$post_ids = bbp_parse_id_list( $post_ids );
	$post_ids = array_values( array_filter( $post_ids ) );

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
 * @param array<array-key, WP_Post|int> $objects Posts or post IDs, fresh from a query.
 *
 * @return bool True if some IDs were cached.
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
 * Get the unfiltered value of a global $post's key.
 *
 * Used most frequently when editing a forum/topic/reply.
 *
 * @since 2.1.0 bbPress (r3702)
 *
 * @param string $field Name of the key.
 * @param string $context How to sanitize - raw|edit|db|display|attribute|js.
 * @return mixed Field value.
 */
function bbp_get_global_post_field( $field = 'ID', $context = 'edit' ) {

	// Get the post, and maybe get a field from it
	$post   = get_post();
	$retval = isset( $post->{$field} )
		? sanitize_post_field( $field, $post->{$field}, $post->ID, $context )
		: '';

	/**
	 * Filters a field from the global post object.
	 *
	 * @since 2.1.0 bbPress (r3702)
	 *
	 * @param mixed $retval Field value.
	 * @param WP_Post|null $post Post object.
	 * @param string $field Name of the key.
	 * @param string $context How to sanitize - raw|edit|db|display|attribute|js.
	 */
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
 * @param string $action Action nonce.
 * @param string $query_arg where to look for nonce in $_REQUEST.
 * @return int|false 1 or 2 for a valid nonce, false on failure.
 */
function bbp_verify_nonce_request( $action = '', $query_arg = '_wpnonce' ) {

	/** Home URL **************************************************************/

	// Parse home_url() into pieces to remove query-strings, strange characters,
	// and other funny things that plugins might to do to it.
	$parsed_home = wp_parse_url( home_url( '/', ( is_ssl() ? 'https' : 'http' ) ) );

	$home_url = false;
	if ( is_array( $parsed_home ) && ! empty( $parsed_home['scheme'] ) && ! empty( $parsed_home['host'] ) ) {
		// Maybe include the port, if it's included
		$parsed_host = isset( $parsed_home['port'] )
			? $parsed_home['host'] . ':' . $parsed_home['port']
			: $parsed_home['host'];

		// Set the home URL for use in comparisons
		$home_url = trim( strtolower( $parsed_home['scheme'] . '://' . $parsed_host . ( $parsed_home['path'] ?? '' ) ), '/' );
	}

	/** Requested URL *********************************************************/
	$request_host = bbp_get_string_arg( $_SERVER, 'HTTP_HOST' );
	$request_uri  = bbp_get_string_arg( $_SERVER, 'REQUEST_URI' );
	$request_port = bbp_get_string_arg( $_SERVER, 'SERVER_PORT' );
	if ( '' === $request_host || '' === $request_uri ) {
		$home_url = false;
	}

	// Maybe include the port, if it's included in home_url()
	if ( is_array( $parsed_home ) && isset( $parsed_home['port'] ) && false === strpos( $request_host, ':' ) ) {
		if ( '' === $request_port ) {
			$home_url = false;
		} else {
			$request_host .= ':' . $request_port;
		}
	}

	// Build the currently requested URL
	$scheme        = bbp_get_url_scheme();
	$requested_url = strtolower( $scheme . $request_host . $request_uri );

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
	$result = isset( $_REQUEST[ $query_arg ] ) && is_string( $_REQUEST[ $query_arg ] )
		? wp_verify_nonce( $_REQUEST[ $query_arg ], $action )
		: false;

	// Nonce check failed
	if ( empty( $result ) || empty( $action ) || false === $home_url || ( strpos( $matched_url, $home_url ) !== 0 ) ) {
		$result = false;
	}

	/**
	 * Fires at the end of the nonce verification check.
	 *
	 * @since 2.1.0 bbPress (r4023)
	 *
	 * @param string    $action Action nonce.
	 * @param int|false $result Nonce verification result, or false on failure.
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
 * @param array<string, mixed> $query_vars Query variables for the request.
 * @return array<string, mixed> Query variables for the request.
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
 * @since 2.6.19 bbPress (r7619)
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
 * @since 2.7.0 bbPress (r8529) Add user profile topics and replies feeds.
 *
 * @param array<string, mixed> $query_vars Query variables for the request.
 * @return array<string, mixed> Query variables for the request.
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
			$view = bbp_parse_string( $query_vars[ $view_id ] );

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

		// User Topics/Replies Feed
		} elseif ( isset( $query_vars[ bbp_get_user_rewrite_id() ] ) ) {
			$user_id    = bbp_get_user_rewrite_id();
			$topics_id  = bbp_get_user_topics_rewrite_id();
			$replies_id = bbp_get_user_replies_rewrite_id();

			// Only topics and replies have profile feeds
			if ( ! empty( $query_vars[ $topics_id ] ) || ! empty( $query_vars[ $replies_id ] ) ) {
				$bbp_user = $query_vars[ $user_id ];
				$the_user = false;

				// Look up the user the same way bbp_parse_query() does
				if ( is_int( $bbp_user ) || is_string( $bbp_user ) ) {
					if ( get_option( 'permalink_structure' ) ) {
						$the_user = get_user_by( 'slug', $bbp_user );
					} elseif ( is_numeric( $bbp_user ) ) {
						$the_user = get_user_by( 'id', $bbp_user );
					}
				}

				// Return a 404 for users without a profile
				if ( empty( $the_user->ID ) || ! bbp_user_has_profile( $the_user->ID ) ) {
					unset( $query_vars[ $user_id ], $query_vars[ $topics_id ], $query_vars[ $replies_id ] );
					$query_vars['error'] = 404;

				// Topics started
				} elseif ( ! empty( $query_vars[ $topics_id ] ) ) {

					// The query
					$the_query = array(
						// WordPress
						'author'                         => $the_user->ID,
						'feed'                           => true,
						'post_parent'                    => 'any',
						'post_status'                    => bbp_get_public_topic_statuses(),
						'posts_per_page'                 => bbp_get_topics_per_rss_page(),
						'show_stickies'                  => false,

						// bbPress: omit password-protected items from this public listing
						'_bbp_password_protected_search' => true
					);

					// Output the feed
					bbp_display_topics_feed_rss2( $the_query );

				// Replies created
				} else {

					// The query
					$the_query = array(
						// WordPress
						'author'                         => $the_user->ID,
						'feed'                           => true,
						'post_type'                      => bbp_get_reply_post_type(),
						'post_parent'                    => 'any',
						'post_status'                    => bbp_get_public_reply_statuses(),
						'posts_per_page'                 => bbp_get_replies_per_rss_page(),
						'order'                          => 'DESC',

						// bbPress: omit password-protected items from this public listing
						'_bbp_password_protected_search' => true
					);

					// Output the feed
					bbp_display_replies_feed_rss2( $the_query );
				}
			}
		}
	}

	// No feed so continue on
	return $query_vars;
}

/** Templates ******************************************************************/

/**
 * Used to guess if page exists at requested path.
 *
 * @since 2.0.0 bbPress (r3304)
 *
 * @param string $path Page path to resolve.
 * @return WP_Post|false Page object, or false if no public page exists.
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

	/**
	 * Filters the page object.
	 *
	 * @since 2.0.0 bbPress (r3304)
	 *
	 * @param WP_Post|false $retval Page object, or false if no public page exists.
	 * @param string $path Page path to resolve.
	 */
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
 * @since 2.6.17 bbPress (r7499)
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

	$post_types   = (array) get_query_var( 'post_type' );
	$request_path = ( $wp instanceof WP ) ? $wp->request : '';
	$request      = is_string( $request_path )
		? strtolower( urldecode( $request_path ) )
		: '';
	$route_roots  = array_map( 'urldecode', bbp_get_route_root_slugs() );
	$route_roots  = array_map( 'strtolower', $route_roots );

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
 * @param WP_Query|null $query Query to set to 404, or null for the current query.
 *
 * @return void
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
	if ( $query instanceof WP_Query ) {
		$query->set_404();
		bbp_reset_404_query( $query );
	}

	// WordPress may still send feed headers after handling this 404.
	if ( $is_main_feed ) {
		$GLOBALS['wp']->query_vars['feed'] = '';
	}

	// Setup request
	status_header( 404 );
	nocache_headers();

	// Replace feed headers if WordPress sent them before this 404.
	if ( $is_main_feed && ! headers_sent() ) {
		$content_type = get_option( 'html_type' );
		$charset      = get_option( 'blog_charset' );
		$content_type = is_string( $content_type ) && '' !== $content_type ? $content_type : 'text/html';
		$charset      = is_string( $charset ) && '' !== $charset ? $charset : 'UTF-8';
		header( 'Content-Type: ' . $content_type . '; charset=' . $charset );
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
 * @since 2.6.23 bbPress (r8664)
 *
 * @param WP_Query|null $query Query to reset.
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
 *
 * @return void
 */
function bbp_set_200() {
	status_header( 200 );
}

/**
 * Maybe handle the default 404 handling for some bbPress conditions.
 *
 * Some conditions (like private/hidden forums and edits) have their own checks
 * on `bbp_template_redirect` and are not currently 404s.
 *
 * @since 2.6.0 bbPress (r6554)
 *
 * @param bool     $override Whether to override the default handler.
 * @param WP_Query|false $wp_query The posts query being referenced.
 *
 * @return bool False to leave alone, true to override.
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
 * @param mixed          $posts Default null. Array of posts (possibly empty).
 * @param WP_Query|false $wp_query Query being short-circuited.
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
 * Uses mb_strlen() in `utf-8` mode to treat strings as is. This differs from
 * the behavior present in Comments, PHPMailer, RandomCompat, and others,
 * because the database column used by titles (posts.post_title) is
 * TEXT (characters) and not VARCHAR (bytes).
 *
 * @since 2.6.0 bbPress (r6784)
 *
 * @param string $title Title to check.
 * @return bool
 */
function bbp_is_title_too_long( $title = '' ) {
	$max    = bbp_get_title_max_length();
	$len    = mb_strlen( $title, 'utf-8' );
	$result = ( $len > $max );

	/**
	 * Filters whether a title exceeds its maximum length.
	 *
	 * @since 2.6.0 bbPress (r6784)
	 *
	 * @param bool $result Whether a title exceeds its maximum length.
	 * @param string $title Title to check.
	 * @param int $max Maximum allowed length.
	 * @param int $len Title length.
	 */
	return (bool) apply_filters( 'bbp_is_title_too_long', $result, $title, $max, $len );
}
