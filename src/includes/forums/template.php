<?php

/**
 * bbPress Forum Template Tags.
 *
 * @package bbPress
 * @subpackage TemplateTags
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Post Type *****************************************************************/

/**
 * Output the unique id of the custom post type for forums.
 *
 * @since 2.0.0 bbPress (r2858)
 *
 * @return void
 */
function bbp_forum_post_type() {
	echo bbp_get_forum_post_type();
}

/**
 * Return the unique id of the custom post type for forums.
 *
 * @since 2.0.0 bbPress (r2858)
 *
 * @return string The unique forum post type id.
 */
function bbp_get_forum_post_type() {

	/**
	 * Filters the forum post type ID.
	 *
	 * @since 2.0.0 bbPress (r2858)
	 *
	 * @param string $forum_post_type The unique forum post type id.
	 */
	return apply_filters( 'bbp_get_forum_post_type', bbpress()->forum_post_type );
}

/**
 * Return array of labels used by the forum post type.
 *
 * @since 2.5.0 bbPress (r5130)
 *
 * @return array<string, string>
 */
function bbp_get_forum_post_type_labels() {

	/**
	 * Filters the array of labels used by the forum post type.
	 *
	 * @since 2.5.0 bbPress (r5130)
	 *
	 * @param array<string, string> $value The array of labels used by the forum post type.
	 */
	return (array) apply_filters(
		'bbp_get_forum_post_type_labels',
		array(
			'name'                     => esc_attr__( 'Forums',                     'bbpress' ),
			'menu_name'                => esc_attr__( 'Forums',                     'bbpress' ),
			'singular_name'            => esc_attr__( 'Forum',                      'bbpress' ),
			'all_items'                => esc_attr__( 'All Forums',                 'bbpress' ),
			'add_new'                  => esc_attr__( 'Add New',                    'bbpress' ),
			'add_new_item'             => esc_attr__( 'Add Forum',                  'bbpress' ),
			'edit'                     => esc_attr__( 'Edit',                       'bbpress' ),
			'edit_item'                => esc_attr__( 'Edit Forum',                 'bbpress' ),
			'new_item'                 => esc_attr__( 'New Forum',                  'bbpress' ),
			'view'                     => esc_attr__( 'View Forum',                 'bbpress' ),
			'view_item'                => esc_attr__( 'View Forum',                 'bbpress' ),
			'view_items'               => esc_attr__( 'View Forums',                'bbpress' ),
			'search_items'             => esc_attr__( 'Search Forums',              'bbpress' ),
			'not_found'                => esc_attr__( 'No forums found',            'bbpress' ),
			'not_found_in_trash'       => esc_attr__( 'No forums found in Trash',   'bbpress' ),
			'filter_items_list'        => esc_attr__( 'Filter forums list',         'bbpress' ),
			'items_list'               => esc_attr__( 'Forums list',                'bbpress' ),
			'items_list_navigation'    => esc_attr__( 'Forums list navigation',     'bbpress' ),
			'parent_item_colon'        => esc_attr__( 'Parent Forum:',              'bbpress' ),
			'archives'                 => esc_attr__( 'Forums',                     'bbpress' ),
			'attributes'               => esc_attr__( 'Forum Attributes',           'bbpress' ),
			'insert_into_item'         => esc_attr__( 'Insert into forum',          'bbpress' ),
			'uploaded_to_this_item'    => esc_attr__( 'Uploaded to this forum',     'bbpress' ),
			'featured_image'           => esc_attr__( 'Forum Image',                'bbpress' ),
			'set_featured_image'       => esc_attr__( 'Set forum image',            'bbpress' ),
			'remove_featured_image'    => esc_attr__( 'Remove forum image',         'bbpress' ),
			'use_featured_image'       => esc_attr__( 'Use as forum image',         'bbpress' ),
			'item_published'           => esc_attr__( 'Forum published.',           'bbpress' ),
			'item_published_privately' => esc_attr__( 'Forum published privately.', 'bbpress' ),
			'item_reverted_to_draft'   => esc_attr__( 'Forum reverted to draft.',   'bbpress' ),
			'item_scheduled'           => esc_attr__( 'Forum scheduled.',           'bbpress' ),
			'item_updated'             => esc_attr__( 'Forum updated.',             'bbpress' )
		)
	);
}

/**
 * Return array of forum post type rewrite settings.
 *
 * @since 2.5.0 bbPress (r5130)
 *
 * @return array<string, mixed>
 */
function bbp_get_forum_post_type_rewrite() {

	/**
	 * Filters the array of forum post type rewrite settings.
	 *
	 * @since 2.5.0 bbPress (r5130)
	 *
	 * @param array<string, mixed> $value The array of forum post type rewrite settings.
	 */
	return (array) apply_filters(
		'bbp_get_forum_post_type_rewrite',
		array(
			'slug'       => bbp_get_forum_slug(),
			'with_front' => false
		)
	);
}

/**
 * Return array of features the forum post type supports.
 *
 * @since 2.5.0 bbPress (r5130)
 *
 * @return array<array-key, string>
 */
function bbp_get_forum_post_type_supports() {

	/**
	 * Filters the array of features the forum post type supports.
	 *
	 * @since 2.5.0 bbPress (r5130)
	 *
	 * @param array<array-key, string> $value The array of features the forum post type supports.
	 */
	return (array) apply_filters(
		'bbp_get_forum_post_type_supports',
		array(
			'title',
			'editor',
			'revisions'
		)
	);
}

/** Forum Loop ****************************************************************/

/**
 * The main forum loop.
 *
 * WordPress makes this easy for us.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param array<array-key, mixed> $args Arguments supported by {@link WP_Query}.
 *
 * @return bool Whether forums are available.
 */
function bbp_has_forums( $args = array() ) {

	// Forum archive only shows root
	if ( bbp_is_forum_archive() ) {
		$default_post_parent = 0;

	// User subscriptions shows any
	} elseif ( bbp_is_subscriptions() ) {
		$default_post_parent = 'any';

	// Could be anything, so look for possible parent ID
	} else {
		$default_post_parent = bbp_get_forum_id();
	}

	$default_forum_search = bbp_sanitize_search_request( 'fs' );

	// Default argument array
	$default = array(
		'post_type'           => bbp_get_forum_post_type(),
		'post_parent'         => $default_post_parent,
		'post_status'         => bbp_get_public_status_id(),
		'posts_per_page'      => get_option( '_bbp_forums_per_page', 50 ),
		'orderby'             => 'menu_order title',
		'order'               => 'ASC',
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,

		// Conditionally prime the cache for last active posts
		'update_post_family_cache' => true
	);

	// Only add 's' arg if searching for forums
	// See https://bbpress.trac.wordpress.org/ticket/2607
	if ( ! empty( $default_forum_search ) ) {
		$default['s'] = $default_forum_search;
	}

	// Parse arguments with default forum query for most circumstances
	$r = bbp_parse_args( $args, $default, 'has_forums' );

	// Run the query
	$bbp              = bbpress();
	$bbp->forum_query = bbp_get_forum_loop_query( $r );

	/**
	 * Filters whether forums are available.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 *
	 * @param bool $value Whether forums are available.
	 * @param WP_Query $forum_query Forum query object.
	 */
	return apply_filters( 'bbp_has_forums', $bbp->forum_query->have_posts(), $bbp->forum_query );
}

/**
 * Query forums for a forum loop.
 *
 * @since 2.7.0 bbPress (r8610)
 *
 * @param array<array-key, mixed> $args Parsed forum query arguments.
 * @return WP_Query Forum loop query.
 */
function bbp_get_forum_loop_query( $args ) {
	$query = new WP_Query( $args );

	// Maybe prime last active posts
	if ( ! empty( $args['update_post_family_cache'] ) && is_array( $query->posts ) ) {
		bbp_update_post_family_caches( $query->posts );
	}

	return $query;
}

/**
 * Whether there are more forums available in the loop.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @return bool Whether another forum is available.
 */
function bbp_forums() {

	// Put into variable to check against next
	$have_posts = bbpress()->forum_query->have_posts();

	// Reset the post data when finished
	if ( empty( $have_posts ) ) {
		wp_reset_postdata();
	}

	return $have_posts;
}

/**
 * Loads up the current forum in the loop.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @return void Sets up the current forum.
 */
function bbp_the_forum() {
	bbpress()->forum_query->the_post();
}

/** Forum *********************************************************************/

/**
 * Output forum id.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int|string $forum_id Optional. Forum ID.
 * @return void
 */
function bbp_forum_id( $forum_id = 0 ) {
	echo bbp_get_forum_id( $forum_id );
}

/**
 * Return the forum id.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param mixed $forum_id Optional. Forum ID. Zero, false, null, or an empty string uses the current forum.
 * @return int The forum id.
 */
function bbp_get_forum_id( $forum_id = 0 ) {
	$bbp      = bbpress();
	$wp_query = bbp_get_wp_query();

	// Easy empty checking
	if ( ! empty( $forum_id ) && is_numeric( $forum_id ) ) {
		$bbp_forum_id = bbp_parse_int( $forum_id );

	// Invalid explicit IDs cannot use the current forum
	} elseif ( ! empty( $forum_id ) || is_array( $forum_id ) ) {
		$bbp_forum_id = 0;

	// Currently inside a forum loop
	} elseif ( ! empty( $bbp->forum_query->in_the_loop ) && isset( $bbp->forum_query->post->ID ) ) {
		$bbp_forum_id = $bbp->forum_query->post->ID;

	// Currently inside a search loop
	} elseif ( ! empty( $bbp->search_query->in_the_loop ) && isset( $bbp->search_query->post->ID ) && bbp_is_forum( $bbp->search_query->post->ID ) ) {
		$bbp_forum_id = $bbp->search_query->post->ID;

	// Currently viewing a forum
	} elseif ( ( bbp_is_single_forum() || bbp_is_forum_edit() ) && ! empty( $bbp->current_forum_id ) ) {
		$bbp_forum_id = $bbp->current_forum_id;

	// Currently viewing a forum
	} elseif ( ( bbp_is_single_forum() || bbp_is_forum_edit() ) && isset( $wp_query->post->ID ) ) {
		$bbp_forum_id = $wp_query->post->ID;

	// Currently viewing a topic
	} elseif ( bbp_is_single_topic() ) {
		$bbp_forum_id = bbp_get_topic_forum_id();

	// Currently viewing a reply
	} elseif ( bbp_is_single_reply() ) {
		$bbp_forum_id = bbp_get_reply_forum_id();

	// Fallback
	} else {
		$bbp_forum_id = 0;
	}

	/**
	 * Filters the forum id.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 *
	 * @param int   $bbp_forum_id The forum id.
	 * @param mixed $forum_id Forum ID. Zero, false, null, or an empty string uses the current forum.
	 */
	return (int) apply_filters( 'bbp_get_forum_id', (int) $bbp_forum_id, $forum_id );
}

/**
 * Gets a forum.
 *
 * @since 2.0.0 bbPress (r2787)
 *
 * @param mixed      $forum Forum ID or post object. Invalid values return null.
 * @param string     $output Optional. OBJECT, ARRAY_A, or ARRAY_N. Default = OBJECT.
 * @param string     $filter Optional Sanitation filter. See {@link sanitize_post()}.
 *
 * @return WP_Post|array<array-key, mixed>|null Forum in the requested format, or null if unavailable.
 * @phpstan-return ($output is 'ARRAY_A'|'ARRAY_N' ? array<array-key, mixed>|null : WP_Post|null)
 */
function bbp_get_forum( $forum, $output = OBJECT, $filter = 'raw' ) {

	// An array cannot identify one forum
	if ( is_array( $forum ) ) {
		return null;
	}

	// Maybe get ID from empty or int
	if ( empty( $forum ) || is_numeric( $forum ) ) {
		$forum = bbp_get_forum_id( $forum );
	}

	// Bail if the ID cannot identify a post
	if ( ! is_object( $forum ) ) {
		$forum = bbp_parse_int( $forum );
		if ( $forum <= 0 ) {
			return null;
		}
	}

	// Bail if no post object
	$forum = get_post( $forum, OBJECT, $filter );
	if ( empty( $forum ) ) {
		return $forum;
	}

	// Bail if not correct post type
	if ( bbp_get_forum_post_type() !== $forum->post_type ) {
		return null;
	}

	// Default return value is OBJECT
	$retval = $forum;

	// Array A
	if ( ARRAY_A === $output ) {
		$retval = get_object_vars( $forum );

	// Array N
	} elseif ( ARRAY_N === $output ) {
		$retval = array_values( get_object_vars( $forum ) );
	}

	/**
	 * Filters a forum.
	 *
	 * @since 2.0.0 bbPress (r2787)
	 *
	 * @param WP_Post|array<array-key, mixed>|null $retval Forum in the requested format, or null if unavailable.
	 * @param int|object $forum forum id or forum object.
	 * @param string $output OBJECT, ARRAY_A, or ARRAY_N. Default = OBJECT.
	 * @param string $filter Optional Sanitation filter. See {@link sanitize_post()}.
	 */
	return apply_filters( 'bbp_get_forum', $retval, $forum, $output, $filter );
}

/**
 * Output the link to the forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int    $forum_id Optional. Forum id.
 * @param string $redirect_to Optional. Pass a redirect value for use with
 *                              shortcodes and other fun things.
 *
 * @return void
 */
function bbp_forum_permalink( $forum_id = 0, $redirect_to = '' ) {
	echo esc_url( bbp_get_forum_permalink( $forum_id, $redirect_to ) );
}

/**
 * Return the link to the forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int    $forum_id Optional. Forum id.
 * @param string $redirect_to Optional. Pass a redirect value for use with
 *                              shortcodes and other fun things.
 *
 * @return string|false Permanent link to forum, or false when unavailable.
 */
function bbp_get_forum_permalink( $forum_id = 0, $redirect_to = '' ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Default return value
	$forum_permalink = '';

	// Use the redirect address
	if ( ! empty( $redirect_to ) ) {
		$forum_permalink = esc_url_raw( $redirect_to );

	// Plain permalinks: maybe build a slug-based URL using the forum query_var
	} elseif ( ! get_option( 'permalink_structure' ) ) {

		// Get the forum object
		$forum = bbp_get_forum( $forum_id );

		// Forum exists
		if ( ! empty( $forum ) ) {

			// Get the post type object from the forum
			$post_type = get_post_type_object( $forum->post_type );

			// Publicly queryable by var
			if ( ! empty( $post_type->query_var ) ) {

				// Use hierarchical path (parent/child/...) when applicable
				$path = ! empty( $post_type->hierarchical )
					? get_page_uri( $forum_id )
					: $forum->post_name;

				// Add path to query var
				$forum_permalink = add_query_arg(
					$post_type->query_var,
					$path,
					home_url( '/' )
				);
			}
		}
	}

	// Fallback to forum permalink
	if ( empty( $forum_permalink ) ) {
		$forum_permalink = get_permalink( $forum_id );
	}

	/**
	 * Filters the link to the forum.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 *
	 * @param mixed $forum_permalink Forum permalink, or false when unavailable.
	 * @param int $forum_id Forum id.
	 */
	$forum_permalink = apply_filters( 'bbp_get_forum_permalink', $forum_permalink, $forum_id );

	return bbp_validate_url( $forum_permalink );
}

/**
 * Output the title of the forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_title( $forum_id = 0 ) {
	echo bbp_get_forum_title( $forum_id );
}

/**
 * Return the title of the forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Title of forum.
 */
function bbp_get_forum_title( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$title    = get_post_field( 'post_title', $forum_id );
	$title    = apply_filters( 'the_title', $title, $forum_id );
	$title    = bbp_parse_string( $title );

	/**
	 * Filters the title of the forum.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 *
	 * @param string $title Title of forum.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( 'bbp_get_forum_title', $title, $forum_id );
}

/**
 * Output the forum archive title.
 *
 * @since 2.0.0 bbPress (r3250)
 *
 * @param string $title Default text to use as title.
 * @return void
 */
function bbp_forum_archive_title( $title = '' ) {
	echo bbp_get_forum_archive_title( $title );
}

/**
 * Return the forum archive title.
 *
 * @since 2.0.0 bbPress (r3250)
 *
 * @param string $title Default text to use as title.
 *
 * @return string The forum archive title.
 */
function bbp_get_forum_archive_title( $title = '' ) {

	// If no title was passed
	if ( empty( $title ) ) {

		// Set root text to page title
		$page = bbp_get_page_by_path( bbp_get_root_slug() );
		if ( ! empty( $page ) ) {
			$title = get_the_title( $page->ID );

		// Default to forum post type name label
		} else {
			$fto    = get_post_type_object( bbp_get_forum_post_type() );
			if ( $fto instanceof WP_Post_Type ) {
				$title = $fto->labels->name;
			}
		}
	}
	$title = bbp_parse_string( $title );

	/**
	 * Filters the forum archive title.
	 *
	 * @since 2.0.0 bbPress (r3250)
	 *
	 * @param string $title The forum archive title.
	 */
	return apply_filters( 'bbp_get_forum_archive_title', $title );
}

/**
 * Output the content of the forum.
 *
 * @since 2.0.0 bbPress (r2794)
 *
 * @param int $forum_id Optional. Topic id.
 * @return void
 */
function bbp_forum_content( $forum_id = 0 ) {
	echo bbp_get_forum_content( $forum_id );
}

/**
 * Return the content of the forum.
 *
 * @since 2.0.0 bbPress (r2794)
 *
 * @param int $forum_id Optional. Topic id.
 *
 * @return string Content of the forum.
 */
function bbp_get_forum_content( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// Check the forum and its ancestors.
	$password_id = bbp_get_password_required_id( $forum_id );
	if ( ! empty( $password_id ) ) {
		return get_the_password_form( $password_id );
	}

	$content = get_post_field( 'post_content', $forum_id );

	/**
	 * Filters the content of the forum.
	 *
	 * @since 2.0.0 bbPress (r2794)
	 *
	 * @param string $content Content of the forum.
	 * @param int $forum_id Topic id.
	 */
	return apply_filters( 'bbp_get_forum_content', $content, $forum_id );
}

/**
 * Allow forum rows to have administrative actions.
 *
 * @since 2.1.0 bbPress (r3654)
 *
 * @todo Links and filter.
 * @return void
 */
function bbp_forum_row_actions() {
	/**
	 * Fires while rendering forum row actions.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 */
	do_action( 'bbp_forum_row_actions' );
}

/**
 * Output the forum's last active ID.
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_active_id( $forum_id = 0 ) {
	echo bbp_get_forum_last_active_id( $forum_id );
}

/**
 * Return the forum's last active ID.
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param int $forum_id Optional. Forum id.
 *                        the last active id and forum id.
 * @return int Forum's last active id.
 */
function bbp_get_forum_last_active_id( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$active_id = bbp_parse_int( get_post_meta( $forum_id, '_bbp_last_active_id', true ) );

	/**
	 * Filters a forum's last active post ID.
	 *
	 * @since 2.0.0 bbPress (r2876)
	 *
	 * @param int $active_id Forum's last active id.
	 * @param int $forum_id Forum id. the last active id and forum id.
	 */
	return (int) apply_filters( 'bbp_get_forum_last_active_id', $active_id, $forum_id );
}

/**
 * Does the forum have an activity time to display?
 *
 * @since 2.6.27 bbPress (r8850)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return bool Whether the filtered activity time is nonempty.
 */
function bbp_has_forum_last_active_time( $forum_id = 0 ) {
	return (bool) bbp_get_forum_last_active_time( $forum_id );
}

/**
 * Output the forum's last update date/time (aka freshness).
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_active_time( $forum_id = 0 ) {
	echo bbp_get_forum_last_active_time( $forum_id );
}

/**
 * Return the forum's last update date/time (aka freshness).
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Forum last update date/time (freshness).
 */
function bbp_get_forum_last_active_time( $forum_id = 0 ) {

	// Verify forum and get last active meta
	$forum_id  = bbp_get_forum_id( $forum_id );
	$active_id = bbp_get_forum_last_active_id( $forum_id );
	if ( empty( $active_id ) ) {
		$active_id = bbp_get_forum_last_reply_id( $forum_id );
	}
	if ( empty( $active_id ) ) {
		$active_id = bbp_get_forum_last_topic_id( $forum_id );
	}

	// Use the checked post for missing dates. Topic times are already formatted.
	$active_time = '';
	if ( empty( $active_id ) || bbp_is_forum_activity_public( $active_id ) ) {
		$last_active = get_post_meta( $forum_id, '_bbp_last_active_time', true );
		if ( empty( $last_active ) && ! empty( $active_id ) && bbp_is_reply( $active_id ) ) {
			$last_active = get_post_field( 'post_date', $active_id );
		}

		$last_active = bbp_parse_string( $last_active );
		if ( ! empty( $last_active ) ) {
			$active_time = bbp_get_time_since( bbp_convert_date( $last_active ) );
		} elseif ( ! empty( $active_id ) && bbp_is_topic( $active_id ) ) {
			$active_time = bbp_get_topic_last_active_time( $active_id );
		}
	}

	/**
	 * Filters the forum's last update date/time (aka freshness).
	 *
	 * @since 2.0.0 bbPress (r2464)
	 * @since 2.6.27 bbPress (r8850) Added the active post ID.
	 *
	 * @param string $active_time Forum last update date/time (freshness).
	 * @param int    $forum_id    Forum being displayed.
	 * @param int    $active_id   Topic or reply supplying the activity time, or zero.
	 */
	$active_time = apply_filters( 'bbp_get_forum_last_active', $active_time, $forum_id, $active_id );

	return bbp_parse_string( $active_time );
}

/**
 * Output link to the most recent activity inside a forum.
 *
 * Outputs a complete link with attributes and content.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return void
 */
function bbp_forum_freshness_link( $forum_id = 0 ) {
	echo bbp_get_forum_freshness_link( $forum_id );
}

/**
 * Is a topic or reply eligible for public forum activity?
 *
 * @since 2.6.19 bbPress (r7631)
 *
 * @param int $post_id Topic or reply ID.
 * @return bool Whether the activity is public.
 */
function bbp_is_forum_activity_public( $post_id = 0 ) {
	$post_id = (int) $post_id;
	if ( empty( $post_id ) ) {
		return false;
	}

	// Hide activity while this post or an ancestor requires a password.
	if ( bbp_get_password_required_id( $post_id ) ) {
		return false;
	}

	if ( bbp_is_topic( $post_id ) ) {
		return bbp_is_topic_public( $post_id );
	}

	if ( bbp_is_reply( $post_id ) ) {
		return bbp_is_reply_public( $post_id ) && bbp_is_topic_public( bbp_get_reply_topic_id( $post_id ) );
	}

	return false;
}

/**
 * Returns link to the most recent activity inside a forum.
 *
 * Returns a complete link with attributes and content.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Link to the forum's latest activity, or fallback text.
 */
function bbp_get_forum_freshness_link( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$active_id = bbp_get_forum_last_active_id( $forum_id );
	$link_url  = $title = '';

	if ( empty( $active_id ) ) {
		$active_id = bbp_get_forum_last_reply_id( $forum_id );
	}

	if ( empty( $active_id ) ) {
		$active_id = bbp_get_forum_last_topic_id( $forum_id );
	}

	// The rendered link may use a different stale forum ID.
	$rendered_id = 0;
	if ( bbp_is_topic( $active_id ) ) {
		$rendered_id = bbp_get_forum_last_topic_id( $forum_id );
	} elseif ( bbp_is_reply( $active_id ) ) {
		$rendered_id = bbp_get_forum_last_reply_id( $forum_id );
		if ( empty( $rendered_id ) ) {
			$rendered_id = bbp_get_forum_last_topic_id( $forum_id );
		}
	}

	// Check the link target before passing its details to the output filter.
	$rendered_is_restricted = ! empty( $rendered_id )
		&& bbp_is_forum_activity_restricted( $rendered_id, get_current_user_id() );

	if (
		! empty( $active_id )
		&& (
			! bbp_is_forum_activity_public( $active_id )
			|| $rendered_is_restricted
			|| ( ! empty( $rendered_id ) && ! bbp_is_forum_activity_public( $rendered_id ) )
		)
	) {
		/** This filter is documented in src/includes/forums/template.php. */
		$link = apply_filters( 'bbp_get_forum_freshness_link', '-', $forum_id, '', '', '', $active_id );
		return bbp_parse_string( $link );
	}

	if ( bbp_is_topic( $active_id ) ) {
		$link_url = bbp_get_forum_last_topic_permalink( $forum_id );
		$title    = bbp_get_forum_last_topic_title( $forum_id );
	} elseif ( bbp_is_reply( $active_id ) ) {
		$link_url = bbp_get_forum_last_reply_url( $forum_id );
		$title    = bbp_get_forum_last_reply_title( $forum_id );
	}

	$time_since = bbp_get_forum_last_active_time( $forum_id );

	if ( ! empty( $time_since ) && ! empty( $link_url ) ) {
		$anchor = '<a href="' . esc_url( $link_url ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $time_since ) . '</a>';
	} else {
		$anchor = esc_html__( 'No Topics', 'bbpress' );
	}

	/**
	 * Filters the link to the most recent activity inside a forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param string $anchor Link to the forum's latest activity, or fallback text.
	 * @param int $forum_id Forum id.
	 * @param string $time_since Human-readable time since activity.
	 * @param string|false $link_url Link URL, or false when unavailable.
	 * @param string $title Title.
	 * @param int $active_id Last active post ID.
	 */
	return apply_filters( 'bbp_get_forum_freshness_link', $anchor, $forum_id, $time_since, $link_url, $title, $active_id );
}

/**
 * Output parent ID of a forum, if exists.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Forum ID.
 * @return void
 */
function bbp_forum_parent_id( $forum_id = 0 ) {
	echo bbp_get_forum_parent_id( $forum_id );
}

/**
 * Return ID of forum parent, if exists.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum parent id.
 */
function bbp_get_forum_parent_id( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$parent_id = (int) get_post_field( 'post_parent', $forum_id );

	// Meta-data fallback
	if ( empty( $parent_id ) ) {
		$parent_id = bbp_parse_int( get_post_meta( $forum_id, '_bbp_forum_id', true ) );
	}

	// Filter
	if ( ! empty( $parent_id ) ) {
		$parent_id = (int) bbp_get_forum_id( $parent_id );
	}

	/**
	 * Filters a forum's parent ID.
	 *
	 * @since 2.1.0 bbPress (r3678)
	 *
	 * @param int $parent_id Forum parent id.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_get_forum_parent_id', $parent_id, $forum_id );
}

/**
 * Return array of parent forums.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return array<array-key, int> Forum ancestors.
 */
function bbp_get_forum_ancestors( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$ancestors = array();
	$forum     = bbp_get_forum( $forum_id );

	if ( ! empty( $forum ) ) {
		while ( 0 !== (int) $forum->post_parent ) {
			$parent = bbp_get_forum( $forum->post_parent );
			if ( empty( $parent ) ) {
				break;
			}

			$ancestors[] = $parent->ID;
			$forum       = $parent;
		}
	}

	/**
	 * Filters the array of parent forums.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param array<array-key, int> $ancestors Forum ancestors.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( 'bbp_get_forum_ancestors', $ancestors, $forum_id );
}

/**
 * Return subforums of given forum.
 *
 * @since 2.0.0 bbPress (r2914)
 *
 * @param array<array-key, mixed>|int|string $args Query arguments or a parent forum ID.
 * @return array<array-key, WP_Post> Subforum posts, or an empty array.
 */
function bbp_forum_get_subforums( $args = array() ) {

	// Default return value
	$retval = array();

	// Use passed integer as post_parent
	if ( is_numeric( $args ) && ! empty( $args ) ) {
		$args = array( 'post_parent' => bbp_get_forum_id( $args ) );
	}

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'post_parent'         => 0,
			'post_type'           => bbp_get_forum_post_type(),
			'posts_per_page'      => get_option( '_bbp_forums_per_page', 50 ),
			'orderby'             => 'menu_order title',
			'order'               => 'ASC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true
		),
		'forum_get_subforums'
	);

	// Ensure post_parent is properly set
	$r['post_parent'] = bbp_get_forum_id( $r['post_parent'] );

	// Query if post_parent has subforums
	if ( ! empty( $r['post_parent'] ) && bbp_get_forum_subforum_count( $r['post_parent'], true ) ) {
		$get_posts = new WP_Query();
		$retval    = $get_posts->query( $r );
	}

	/**
	 * Filters the subforums of given forum.
	 *
	 * @since 2.0.0 bbPress (r2914)
	 *
	 * @param mixed $retval Subforum IDs or posts, or an empty array when none are found.
	 * @param array $r Arguments.
	 * @param array<array-key, mixed>|int|string $args Query arguments or a parent forum ID.
	 */
	$forums = apply_filters( 'bbp_forum_get_subforums', $retval, $r, $args );
	$retval = array();
	foreach ( (array) $forums as $key => $forum ) {
		if ( $forum instanceof WP_Post ) {
			$retval[ $key ] = $forum;
		} else {
			$post = bbp_get_post_by_id( $forum );
			if ( $post instanceof WP_Post ) {
				$retval[ $key ] = $post;
			}
		}
	}

	return $retval;
}

/**
 * Output a list of forums (can be used to list subforums).
 *
 * @since 2.0.0 bbPress (r2708)
 *
 * @param array<string, mixed> $args Supported arguments.
 *  - before: Markup before the list. Defaults to '<ul class="bbp-forums-list">'
 *  - after: Markup after the list. Defaults to '</ul>'
 *  - link_before: Markup before each link. Defaults to '<li class="bbp-forum css-sep">'
 *  - link_after: Markup after each link. Defaults to '</li>'
 *  - sep: Separator between links. Defaults to an empty string
 *  - count_before: Markup before each count. Defaults to ' ('
 *  - count_after: Markup after each count. Defaults to ')'
 *  - count_sep: Separator between counts. Defaults to ', '
 *  - forum_id: Forum ID. Defaults to the current forum
 *  - show_topic_count: Whether to show topic counts. Defaults to true
 *  - show_reply_count: Whether to show reply counts. Defaults to true.
 * @return string|null Forum list markup when returned, or null when echoed.
 */
function bbp_list_forums( $args = array() ) {

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'before'           => '<ul class="bbp-forums-list">',
			'after'            => '</ul>',
			'link_before'      => '<li class="bbp-forum css-sep">',
			'link_after'       => '</li>',
			'sep'              => '',
			'count_before'     => ' (',
			'count_after'      => ')',
			'count_sep'        => ', ',
			'forum_id'         => bbp_get_forum_id(),
			'show_topic_count' => true,
			'show_reply_count' => true,
			'echo'             => true,

			// Retired, use 'sep' instead
			'separator'        => false
		),
		'list_forums'
	);

	/**
	 * Necessary for backwards compatibility.
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2900
	 */
	if ( ! empty( $r['separator'] ) ) {
		$r['sep'] = $r['separator'];
	}

	// Use renderable text for the filtered list wrappers
	$before       = bbp_get_string_arg( $r, 'before' );
	$after        = bbp_get_string_arg( $r, 'after' );
	$link_before  = bbp_get_string_arg( $r, 'link_before' );
	$link_after   = bbp_get_string_arg( $r, 'link_after' );
	$sep          = bbp_get_string_arg( $r, 'sep' );
	$count_before = bbp_get_string_arg( $r, 'count_before' );
	$count_after  = bbp_get_string_arg( $r, 'count_after' );
	$count_sep    = bbp_get_string_arg( $r, 'count_sep' );

	// A query array is also accepted as the subforum source
	$forum_arg = $r['forum_id'];
	if ( ! is_array( $forum_arg ) ) {
		$forum_arg = is_numeric( $forum_arg ) ? (int) $forum_arg : 0;
	}

	// Default values
	$links  = array();
	$output = '';

	// Query for subforums
	$sub_forums = ! empty( $forum_arg )
		? bbp_forum_get_subforums( $forum_arg )
		: array();

	// Loop through forums and create a list
	if ( ! empty( $sub_forums ) ) {
		foreach ( $sub_forums as $sub_forum ) {

			// Get forum details
			$count     = array();
			$permalink = bbp_get_forum_permalink( $sub_forum->ID );
			$title     = bbp_get_forum_title( $sub_forum->ID );

			// Show topic count
			if ( ! empty( $r['show_topic_count'] ) && ! bbp_is_forum_category( $sub_forum->ID ) ) {
				$count['topic'] = bbp_get_forum_topic_count( $sub_forum->ID );
			}

			// Show reply count
			if ( ! empty( $r['show_reply_count'] ) && ! bbp_is_forum_category( $sub_forum->ID ) ) {
				$count['reply'] = bbp_get_forum_reply_count( $sub_forum->ID );
			}

			// Counts to show
			$counts = ! empty( $count )
				? $count_before . implode( $count_sep, $count ) . $count_after
				: '';

			// Subforum classes
			$subforum_classes      = array( 'bbp-forum-link' );

			/**
			 * Filters the classes applied to a subforum in the forum list.
			 *
			 * @since 2.6.0 bbPress (r6315)
			 *
			 * @param array<int, string> $subforum_classes The classes applied to a subforum in the forum list.
			 * @param int $sub_forum_id Subforum ID.
			 */
			$subforum_classes      = apply_filters( 'bbp_list_forums_subforum_classes', $subforum_classes, $sub_forum->ID );

			// This could use bbp_get_forum_class() eventually...
			$subforum_classes_attr = 'class="' . implode( ' ', array_map( 'sanitize_html_class', $subforum_classes ) ) . '"';

			// Build this sub forums link
			$links[] = $link_before . '<a href="' . esc_url( $permalink ) . '" ' . $subforum_classes_attr . '>' . $title . $counts . '</a>' . $link_after;
		}
	}
	// Maybe wrap output
	$output = ! empty( $links )
		? $before . implode( $sep, $links ) . $after
		: '';

	// Filter output

	/**
	 * Filters the rendered list of forums.
	 *
	 * @since 2.0.0 bbPress (r2708)
	 *
	 * @param string $output The rendered list of forums.
	 * @param array $r Parsed arguments.
	 * @param array<string, mixed> $args Original arguments.
	 */
	$the_list = apply_filters( 'bbp_list_forums', $output, $r, $args );

	// Echo or return the forums list
	if ( ! empty( $r['echo'] ) ) {
		echo $the_list;
		return null;
	} else {
		return $the_list;
	}
}

/** Forum Subscriptions *******************************************************/

/**
 * Output the forum subscription link.
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.0 bbPress (r6307) Add 'redirect_to' support
 *
 * @param array<string, mixed> $args Subscription link arguments.
 * @return void
 */
function bbp_forum_subscription_link( $args = array() ) {
	echo bbp_get_forum_subscription_link( $args );
}

/**
 * Get the forum subscription link.
 *
 * A custom wrapper for bbp_get_user_subscribe_link().
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.0 bbPress (r6307) Add 'redirect_to' support
 *
 * @param array<string, mixed> $args Subscription link arguments.
 * @return string|false|null Subscription link, false when unavailable, or null when subscriptions are inactive.
 */
function bbp_get_forum_subscription_link( $args = array() ) {

	// Defaults
	$retval      = false;
	$user_id     = bbp_is_subscriptions()
		? bbp_get_user_id( 0, true, true )
		: bbp_get_current_user_id();
	$redirect_to = bbp_is_subscriptions()
		? bbp_get_subscriptions_permalink( $user_id )
		: '';

	// Parse the arguments
	$r = bbp_parse_args(
		$args,
		array(
			'user_id'     => $user_id,
			'object_id'   => bbp_get_forum_id(),
			'object_type' => 'post',
			'before'      => '',
			'after'       => '',
			'subscribe'   => esc_html__( 'Subscribe',   'bbpress' ),
			'unsubscribe' => esc_html__( 'Unsubscribe', 'bbpress' ),
			'redirect_to' => $redirect_to
		),
		'get_forum_subscribe_link'
	);

	// No link for categories until we support subscription hierarchy
	// @see https://bbpress.trac.wordpress.org/ticket/2475
	if ( ! bbp_is_forum_category() ) {
		$retval = bbp_get_user_subscribe_link( $r );
	}

	/**
	 * Filters the forum subscription link.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param string|false|null $retval Subscription link, false when unavailable, or null when subscriptions are inactive.
	 * @param array $r Arguments.
	 * @param array<string, mixed> $args Subscription link arguments.
	 */
	return apply_filters( 'bbp_get_forum_subscribe_link', $retval, $r, $args );
}

/** Forum Last Topic **********************************************************/

/**
 * Output the forum's last topic id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_topic_id( $forum_id = 0 ) {
	echo bbp_get_forum_last_topic_id( $forum_id );
}

/**
 * Return the forum's last topic id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum's last topic id.
 */
function bbp_get_forum_last_topic_id( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$topic_id = bbp_parse_int( get_post_meta( $forum_id, '_bbp_last_topic_id', true ) );

	/**
	 * Filters the forum's last topic id.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param int $topic_id Forum's last topic id.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_get_forum_last_topic_id', $topic_id, $forum_id );
}

/**
 * Output the title of the last topic inside a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_topic_title( $forum_id = 0 ) {
	echo bbp_get_forum_last_topic_title( $forum_id );
}

/**
 * Return the title of the last topic inside a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Forum's last topic's title.
 */
function bbp_get_forum_last_topic_title( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$topic_id = bbp_get_forum_last_topic_id( $forum_id );
	$title    = ! empty( $topic_id )
		? bbp_get_topic_title( $topic_id )
		: '';

	/**
	 * Filters the title of the last topic inside a forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param string $title Forum's last topic's title.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( 'bbp_get_forum_last_topic_title', $title, $forum_id );
}

/**
 * Output the link to the last topic in a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_topic_permalink( $forum_id = 0 ) {
	echo esc_url( bbp_get_forum_last_topic_permalink( $forum_id ) );
}

/**
 * Return the link to the last topic in a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string|false Permanent link to topic, or false when unavailable.
 */
function bbp_get_forum_last_topic_permalink( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$topic_id = bbp_get_forum_last_topic_id( $forum_id );
	$link     = bbp_get_topic_permalink( $topic_id );

	/**
	 * Filters the link to the last topic in a forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param string|false $link Permanent link to topic, or false when unavailable.
	 * @param int $forum_id Forum id.
	 * @param int $topic_id Topic id.
	 */
	$link = apply_filters( 'bbp_get_forum_last_topic_permalink', $link, $forum_id, $topic_id );

	return is_string( $link ) ? $link : false;
}

/**
 * Return the author ID of the last topic of a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum's last topic's author id.
 */
function bbp_get_forum_last_topic_author_id( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$topic_id  = bbp_get_forum_last_topic_id( $forum_id );
	$author_id = bbp_get_topic_author_id( $topic_id );

	/**
	 * Filters the author ID of the last topic of a forum.
	 *
	 * @since 2.0.0 bbPress (r2758)
	 *
	 * @param int $author_id Forum's last topic's author id.
	 * @param int $forum_id Forum id.
	 * @param int $topic_id Topic id.
	 */
	return (int) apply_filters( 'bbp_get_forum_last_topic_author_id', (int) $author_id, $forum_id, $topic_id );
}

/**
 * Output link to author of last topic of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_topic_author_link( $forum_id = 0 ) {
	echo bbp_get_forum_last_topic_author_link( $forum_id );
}

/**
 * Return link to author of last topic of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Forum's last topic's author link.
 */
function bbp_get_forum_last_topic_author_link( $forum_id = 0 ) {
	$forum_id    = bbp_get_forum_id( $forum_id );
	$author_id   = bbp_get_forum_last_topic_author_id( $forum_id );
	$author_link = bbp_get_user_profile_link( $author_id );

	/**
	 * Filters the link to author of last topic of forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param mixed $author_link Last topic author link, or false when unavailable.
	 * @param int $forum_id Forum id.
	 */
	$author_link = apply_filters( 'bbp_get_forum_last_topic_author_link', $author_link, $forum_id );

	return bbp_parse_string( $author_link );
}

/** Forum Last Reply **********************************************************/

/**
 * Output the forum's last reply id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_id( $forum_id = 0 ) {
	echo bbp_get_forum_last_reply_id( $forum_id );
}

/**
 * Return the forum's last reply id.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum's last reply id.
 */
function bbp_get_forum_last_reply_id( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$reply_id = bbp_parse_int( get_post_meta( $forum_id, '_bbp_last_reply_id', true ) );

	/**
	 * Filters the forum's last reply id.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param int $reply_id Forum's last reply id.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_get_forum_last_reply_id', $reply_id, $forum_id );
}

/**
 * Output the title of the last reply inside a forum.
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_title( $forum_id = 0 ) {
	echo bbp_get_forum_last_reply_title( $forum_id );
}

/**
 * Return the title of the last reply inside a forum.
 *
 * @param int $forum_id Optional. Forum id.
 * @return string
 */
function bbp_get_forum_last_reply_title( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$reply_id = bbp_get_forum_last_reply_id( $forum_id );
	$title    = bbp_get_reply_title( $reply_id );

	/**
	 * Filters the title of the last reply inside a forum.
	 *
	 * @since 2.0.0 bbPress (r2758)
	 *
	 * @param string $title The title of the last reply inside a forum.
	 * @param int $forum_id Forum id.
	 * @param int $reply_id Reply id.
	 */
	return apply_filters( 'bbp_get_forum_last_reply_title', $title, $forum_id, $reply_id );
}

/**
 * Output the link to the last reply in a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_permalink( $forum_id = 0 ) {
	echo esc_url( bbp_get_forum_last_reply_permalink( $forum_id ) );
}

/**
 * Return the link to the last reply in a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 *
 * @return string|false Permanent link to the forum's last reply, or false when unavailable.
 */
function bbp_get_forum_last_reply_permalink( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$reply_id = bbp_get_forum_last_reply_id( $forum_id );
	$link     = bbp_get_reply_permalink( $reply_id );

	/**
	 * Filters the link to the last reply in a forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param string|false $link Permanent link to the forum's last reply, or false when unavailable.
	 * @param int $forum_id Forum id.
	 * @param int $reply_id Reply id.
	 */
	$link = apply_filters( 'bbp_get_forum_last_reply_permalink', $link, $forum_id, $reply_id );

	return is_string( $link ) ? $link : false;
}

/**
 * Output the url to the last reply in a forum.
 *
 * @since 2.0.0 bbPress (r2684)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_url( $forum_id = 0 ) {
	echo esc_url( bbp_get_forum_last_reply_url( $forum_id ) );
}

/**
 * Return the url to the last reply in a forum.
 *
 * @since 2.0.0 bbPress (r2684)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string|false Paginated URL to latest reply, or false when unavailable.
 */
function bbp_get_forum_last_reply_url( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	// If forum has replies, get the last reply and use its url
	$reply_id = bbp_get_forum_last_reply_id( $forum_id );
	if ( ! empty( $reply_id ) ) {
		$reply_url = bbp_get_reply_url( $reply_id );

	// No replies, so look for topics and use last permalink
	} else {
		$reply_url = bbp_get_forum_last_topic_permalink( $forum_id );

		// No topics either, so set $reply_url as empty string
		if ( empty( $reply_url ) ) {
			$reply_url = '';
		}
	}

	/**
	 * Filters the url to the last reply in a forum.
	 *
	 * @since 2.0.0 bbPress (r2684)
	 *
	 * @param string|false $reply_url Paginated URL to latest reply, or false when unavailable.
	 * @param int $forum_id Forum id.
	 * @param int $reply_id Reply id.
	 */
	$reply_url = apply_filters( 'bbp_get_forum_last_reply_url', $reply_url, $forum_id, $reply_id );

	return is_string( $reply_url ) ? $reply_url : false;
}

/**
 * Output author ID of last reply of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_author_id( $forum_id = 0 ) {
	echo bbp_get_forum_last_reply_author_id( $forum_id );
}

/**
 * Return author ID of last reply of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return int Forum's last reply author id.
 */
function bbp_get_forum_last_reply_author_id( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$reply_id  = bbp_get_forum_last_reply_id( $forum_id );
	$author_id = bbp_get_reply_author_id( $reply_id );

	/**
	 * Filters the author ID of last reply of forum.
	 *
	 * @since 2.0.0 bbPress (r2758)
	 *
	 * @param int $author_id Forum's last reply author id.
	 * @param int $forum_id Forum id.
	 * @param int $reply_id Reply id.
	 */
	return apply_filters( 'bbp_get_forum_last_reply_author_id', $author_id, $forum_id, $reply_id );
}

/**
 * Output link to author of last reply of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_last_reply_author_link( $forum_id = 0 ) {
	echo bbp_get_forum_last_reply_author_link( $forum_id );
}

/**
 * Return link to author of last reply of forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Link to author of last reply of forum.
 */
function bbp_get_forum_last_reply_author_link( $forum_id = 0 ) {
	$forum_id    = bbp_get_forum_id( $forum_id );
	$author_id   = bbp_get_forum_last_reply_author_id( $forum_id );
	$author_link = bbp_get_user_profile_link( $author_id );

	/**
	 * Filters the link to author of last reply of forum.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 *
	 * @param mixed $author_link Last reply author link, or false when unavailable.
	 * @param int $forum_id Forum id.
	 * @param int $author_id Author id.
	 */
	$author_link = apply_filters( 'bbp_get_forum_last_reply_author_link', $author_link, $forum_id, $author_id );

	return bbp_parse_string( $author_link );
}

/** Forum Counts **************************************************************/

/**
 * Output the topics link of the forum.
 *
 * @since 2.0.0 bbPress (r2889)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return void
 */
function bbp_forum_topics_link( $forum_id = 0 ) {
	echo bbp_get_forum_topics_link( $forum_id );
}

/**
 * Return the topics link of the forum.
 *
 * @since 2.0.0 bbPress (r2889)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return string Topic count as a link or plain text.
 */
function bbp_get_forum_topics_link( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$link     = bbp_get_forum_permalink( $forum_id );
	/* translators: %s: Number of topics */
	$topics   = sprintf( _n( '%s topic', '%s topics', bbp_get_forum_topic_count( $forum_id, true, true ), 'bbpress' ), bbp_get_forum_topic_count( $forum_id, true, false ) );

	// First link never has view=all
	$view_all = bbp_get_view_all_for_object( 'edit_others_topics', $forum_id );
	$retval  = esc_html( $topics );
	if ( $view_all ) {
		$public_link = bbp_remove_view_all( $link );
		if ( false !== $public_link ) {
			$retval = "<a href='" . esc_url( $public_link ) . "'>" . esc_html( $topics ) . '</a>';
		}
	}

	// Get deleted topics
	$deleted_int = bbp_get_forum_topic_count_hidden( $forum_id, false, true );

	// This forum has hidden topics
	if ( ! empty( $deleted_int ) && ( current_user_can( 'edit_others_topics' ) || current_user_can( 'moderate', $forum_id ) ) ) {

		// Hidden text
		$deleted_num = bbp_get_forum_topic_count_hidden( $forum_id, false, false );
		/* translators: %s: Number of hidden topics */
		$extra       = ' ' . sprintf( _n( '(+%s hidden)', '(+%s hidden)', $deleted_int, 'bbpress' ), $deleted_num );

		// Hidden link
		$hidden_link = ! $view_all ? bbp_add_view_all( $link, true ) : false;
		if ( false !== $hidden_link ) {
			$retval .= " <a href='" . esc_url( $hidden_link ) . "'>" . esc_html( $extra ) . '</a>';
		} else {
			$retval .= " {$extra}";
		}
	}

	/**
	 * Filters the topics link of the forum.
	 *
	 * @since 2.0.0 bbPress (r2889)
	 *
	 * @param string $retval Topic count as a link or plain text.
	 * @param int $forum_id Forum ID.
	 */
	return apply_filters( 'bbp_get_forum_topics_link', $retval, $forum_id );
}

/**
 * Output total sub-forum count of a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int     $forum_id Optional. Forum id to check.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return void
 */
function bbp_forum_subforum_count( $forum_id = 0, $integer = false ) {
	echo bbp_get_forum_subforum_count( $forum_id, $integer );
}

/**
 * Return total subforum count of a forum.
 *
 * @since 2.0.0 bbPress (r2627)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return int|string Subforum count, formatted by default.
 */
function bbp_get_forum_subforum_count( $forum_id = 0, $integer = false ) {
	$forum_id    = bbp_get_forum_id( $forum_id );
	$forum_count = bbp_parse_int( get_post_meta( $forum_id, '_bbp_forum_subforum_count', true ) );
	$filter      = ( true === $integer )
		? 'bbp_get_forum_subforum_count_int'
		: 'bbp_get_forum_subforum_count';

	/**
	 * Filters a forum's subforum count.
	 *
	 * The hook name is `bbp_get_forum_subforum_count_int` for integer output and
	 * `bbp_get_forum_subforum_count` for formatted output.
	 *
	 * @since 2.0.0 bbPress (r2627)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string $forum_count Unformatted count, or a formatted count after filtering.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $forum_count, $forum_id );
}

/**
 * Output total topic count of a forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return void
 */
function bbp_forum_topic_count( $forum_id = 0, $total_count = true, $integer = false ) {
	echo bbp_get_forum_topic_count( $forum_id, $total_count, $integer );
}

/**
 * Return total topic count of a forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts. Defaults to total.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return ($integer is true ? int : int|string) Forum topic count, formatted by default.
 */
function bbp_get_forum_topic_count( $forum_id = 0, $total_count = true, $integer = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$meta_key = empty( $total_count ) ? '_bbp_topic_count' : '_bbp_total_topic_count';
	$topics   = bbp_parse_int( get_post_meta( $forum_id, $meta_key, true ) );
	$filter   = ( true === $integer )
		? 'bbp_get_forum_topic_count_int'
		: 'bbp_get_forum_topic_count';

	/**
	 * Filters a forum's topic count.
	 *
	 * The hook name is `bbp_get_forum_topic_count_int` for integer output and
	 * `bbp_get_forum_topic_count` for formatted output.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string $topics Unformatted count, or a formatted count after filtering.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $topics, $forum_id );
}

/**
 * Output total reply count of a forum.
 *
 * @since 2.0.0 bbPress (r2615)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return void
 */
function bbp_forum_reply_count( $forum_id = 0, $total_count = true, $integer = false ) {
	echo bbp_get_forum_reply_count( $forum_id, $total_count, $integer );
}

/**
 * Return total reply count of a forum.
 *
 * @since 2.0.0 bbPress (r2615)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return ($integer is true ? int : int|string) Forum reply count, formatted by default.
 */
function bbp_get_forum_reply_count( $forum_id = 0, $total_count = true, $integer = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$meta_key = empty( $total_count ) ? '_bbp_reply_count' : '_bbp_total_reply_count';
	$replies  = bbp_parse_int( get_post_meta( $forum_id, $meta_key, true ) );
	$filter   = ( true === $integer )
		? 'bbp_get_forum_reply_count_int'
		: 'bbp_get_forum_reply_count';

	/**
	 * Filters a forum's reply count.
	 *
	 * The hook name is `bbp_get_forum_reply_count_int` for integer output and
	 * `bbp_get_forum_reply_count` for formatted output.
	 *
	 * @since 2.0.0 bbPress (r2615)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string $replies Unformatted count, or a formatted count after filtering.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $replies, $forum_id );
}

/**
 * Output total post count of a forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return void
 */
function bbp_forum_post_count( $forum_id = 0, $total_count = true, $integer = false ) {
	echo bbp_get_forum_post_count( $forum_id, $total_count, $integer );
}

/**
 * Return total post count of a forum.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param boolean $integer Optional. Whether or not to format the result.
 * @return int|string Forum post count, formatted by default.
 */
function bbp_get_forum_post_count( $forum_id = 0, $total_count = true, $integer = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$topics   = bbp_get_forum_topic_count( $forum_id, $total_count, true );
	$replies  = bbp_get_forum_reply_count( $forum_id, $total_count, true );
	$retval   = ( $replies + $topics );
	$filter   = ( true === $integer )
		? 'bbp_get_forum_post_count_int'
		: 'bbp_get_forum_post_count';

	/**
	 * Filters a forum's total post count.
	 *
	 * The hook name is `bbp_get_forum_post_count_int` for integer output and
	 * `bbp_get_forum_post_count` for formatted output.
	 *
	 * @since 2.0.0 bbPress (r2464)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string $retval Unformatted count, or a formatted count after filtering.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $retval, $forum_id );
}

/**
 * Output total hidden topic count of a forum (hidden includes trashed, spammed,
 * and pending topics).
 *
 * @since 2.0.0 bbPress (r3349)
 * @since 2.6.0 bbPress (r6922) Changed function signature to add total counts
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param bool|null $integer Optional. Whether or not to format the result.
 * @return void
 */
function bbp_forum_topic_count_hidden( $forum_id = 0, $total_count = true, $integer = null ) {
	echo bbp_get_forum_topic_count_hidden( $forum_id, $total_count, $integer );
}

/**
 * Return total hidden topic count of a forum (hidden includes trashed,
 * spammed and pending topics).
 *
 * @since 2.0.0 bbPress (r3349)
 * @since 2.6.0 bbPress (r6922) Changed function signature to add total counts
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param bool|null $integer Optional. Whether or not to format the result.
 * @return ($integer is true ? int : int|string) Forum hidden topic count, formatted by default.
 */
function bbp_get_forum_topic_count_hidden( $forum_id = 0, $total_count = true, $integer = null ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$meta_key = empty( $total_count ) ? '_bbp_topic_count_hidden' : '_bbp_total_topic_count_hidden';
	$topics   = bbp_parse_int( get_post_meta( $forum_id, $meta_key, true ) );
	$filter   = ( true === $integer )
		? 'bbp_get_forum_topic_count_hidden_int'
		: 'bbp_get_forum_topic_count_hidden';

	/**
	 * Filters a forum's hidden topic count.
	 *
	 * The hook name is `bbp_get_forum_topic_count_hidden_int` for integer output and
	 * `bbp_get_forum_topic_count_hidden` for formatted output.
	 *
	 * @since 2.0.0 bbPress (r3349)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string $topics Unformatted count, or a formatted count after filtering.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $topics, $forum_id );
}

/**
 * Output total hidden reply count of a forum (hidden includes trashed, spammed,
 * and pending replies).
 *
 * @since 2.6.0 bbPress (r6923)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param bool    $integer Optional. Whether to use the integer count filter.
 * @return void
 */
function bbp_forum_reply_count_hidden( $forum_id = 0, $total_count = true, $integer = false ) {
	echo bbp_get_forum_reply_count_hidden( $forum_id, $total_count, $integer );
}

/**
 * Return total hidden reply count of a forum (hidden includes trashed,
 * spammed and pending replies).
 *
 * @since 2.6.0 bbPress (r6923)
 *
 * @param int     $forum_id Optional. Forum id.
 * @param bool    $total_count Optional. Whether to include nested forum counts.
 * @param bool    $integer Optional. Whether to use the integer count filter.
 * @return int Forum hidden reply count.
 */
function bbp_get_forum_reply_count_hidden( $forum_id = 0, $total_count = true, $integer = false ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$meta_key = empty( $total_count ) ? '_bbp_reply_count_hidden' : '_bbp_total_reply_count_hidden';
	$replies  = bbp_parse_int( get_post_meta( $forum_id, $meta_key, true ) );
	$filter   = ( true === $integer )
		? 'bbp_get_forum_reply_count_hidden_int'
		: 'bbp_get_forum_reply_count_hidden';

	/**
	 * Filters a forum's hidden reply count.
	 *
	 * The hook name is `bbp_get_forum_reply_count_hidden_int` for integer output and
	 * `bbp_get_forum_reply_count_hidden` for formatted output.
	 *
	 * @since 2.6.0 bbPress (r6923)
	 *
	 * @param int $replies Unformatted reply count passed to the selected filter.
	 * @param int $forum_id Forum id.
	 */
	return apply_filters( $filter, $replies, $forum_id );
}

/**
 * Output the status of the forum.
 *
 * @since 2.0.0 bbPress (r2678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_status( $forum_id = 0 ) {
	echo bbp_get_forum_status( $forum_id );
}

/**
 * Return the status of the forum.
 *
 * @since 2.0.0 bbPress (r2678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Status of forum.
 */
function bbp_get_forum_status( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$status   = get_post_meta( $forum_id, '_bbp_status', true );

	if ( empty( $status ) ) {
		$status = 'open';
	}
	$status = bbp_parse_string( $status );

	/**
	 * Filters the status of the forum.
	 *
	 * @since 2.0.0 bbPress (r2678)
	 *
	 * @param string $status Status of forum.
	 * @param int $forum_id Forum id.
	 */
	$status = apply_filters( 'bbp_get_forum_status', $status, $forum_id );

	return bbp_parse_string( $status );
}

/**
 * Output the visibility of the forum.
 *
 * @since 2.0.0 bbPress (r2998)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_visibility( $forum_id = 0 ) {
	echo bbp_get_forum_visibility( $forum_id );
}

/**
 * Return the visibility of the forum.
 *
 * @since 2.0.0 bbPress (r2998)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Visibility status of forum.
 */
function bbp_get_forum_visibility( $forum_id = 0 ) {
	$forum_id   = bbp_get_forum_id( $forum_id );
	$visibility = ! empty( $forum_id ) ? get_post_status( $forum_id ) : '';

	/**
	 * Filters the visibility of the forum.
	 *
	 * @since 2.0.0 bbPress (r2998)
	 *
	 * @param mixed $visibility Forum visibility status, or false when unavailable.
	 * @param int $forum_id Forum id.
	 */
	$visibility = apply_filters( 'bbp_get_forum_visibility', $visibility, $forum_id );

	return bbp_parse_string( $visibility );
}

/**
 * Check whether a forum's stored status is a valid visibility.
 *
 * Callers check ancestors, user access, and passwords separately.
 *
 * @since 2.6.21 bbPress (r8125)
 *
 * @param int $forum_id Forum ID.
 * @return bool Whether the forum has a valid visibility.
 */
function bbp_is_forum_visibility_valid( $forum_id = 0 ) {
	if ( empty( $forum_id ) || ! bbp_is_forum( $forum_id ) ) {
		return false;
	}

	return in_array( get_post_status( $forum_id ), bbp_get_forum_visibility_ids( $forum_id ), true );
}

/**
 * Output the type of the forum.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_type( $forum_id = 0 ) {
	echo bbp_get_forum_type( $forum_id );
}

/**
 * Return the type of forum (category/forum/etc...)
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Forum type slug.
 */
function bbp_get_forum_type( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$retval   = get_post_meta( $forum_id, '_bbp_forum_type', true );

	if ( empty( $retval ) ) {
		$retval = 'forum';
	}
	$retval = bbp_parse_string( $retval );

	/**
	 * Filters the type of forum (category/forum/etc...).
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $retval Forum type slug.
	 * @param int $forum_id Forum id.
	 */
	$retval = apply_filters( 'bbp_get_forum_type', $retval, $forum_id );

	return bbp_parse_string( $retval );
}

/**
 * Is the forum a category?
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int $forum_id Optional. Forum id.
 * @return bool Whether the forum is a category or not.
 */
function bbp_is_forum_category( $forum_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$type     = bbp_get_forum_type( $forum_id );
	$retval   = bbp_is_forum( $forum_id ) && ( 'category' === $type );

	/**
	 * Filters whether the forum is a category.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param bool $retval Whether the forum is a category or not.
	 * @param int $forum_id Forum id.
	 */
	return (bool) apply_filters( 'bbp_is_forum_category', (bool) $retval, $forum_id );
}

/**
 * Is the forum open?
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Check if the ancestors are open (only
 *                               if they're a category).
 * @return bool Whether the forum is open or not.
 */
function bbp_is_forum_open( $forum_id = 0, $check_ancestors = true ) {
	$forum_id = bbp_get_forum_id( $forum_id );

	return bbp_is_forum( $forum_id ) && ! bbp_is_forum_closed( $forum_id, $check_ancestors );
}

/**
* Is the forum closed?
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Check if the ancestors are closed (only
 *                               if they're a category).
 * @return bool True if closed, false if not.
 */
function bbp_is_forum_closed( $forum_id = 0, $check_ancestors = true ) {

	// Get the forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	// Check if the forum or one of it's ancestors is closed
	$retval   = bbp_is_forum_status( $forum_id, bbp_get_closed_status_id(), $check_ancestors, 'OR' );

	/**
	 * Filters whether the forum is closed.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param bool $retval True if closed, false if not.
	 * @param int $forum_id Forum id.
	 * @param bool $check_ancestors Check if the ancestors are closed (only if they're a category).
	 */
	return (bool) apply_filters( 'bbp_is_forum_closed', (bool) $retval, $forum_id, $check_ancestors );
}

/**
 * Check if the forum status is a specific one, also maybe checking ancestors.
 *
 * @since 2.6.0 bbPress (r5499)
 *
 * @param int    $forum_id        Forum ID.
 * @param string $status_name     Forum status name to check.
 * @param bool   $check_ancestors Whether to check forum ancestors.
 * @param string $operator        Logical operation to perform.
 *      'OR' means only one forum from the tree needs to match;
 *      'AND' means all forums must match. The default is 'AND'.
 * @return bool True if match, false if not.
 */
function bbp_is_forum_status( $forum_id, $status_name, $check_ancestors = true, $operator = 'AND' ) {

	// Setup some default variables
	$count        = 0;
	$retval       = false;
	$operator     = strtoupper( $operator );
	$forum_id     = bbp_get_forum_id( $forum_id );
	$is_forum     = bbp_is_forum( $forum_id );
	$forum_status = bbp_get_forum_status( $forum_id );

	// Quickly compare statuses of first forum ID
	if ( $is_forum && ( $status_name === $forum_status ) ) {
		$retval = true;
		++$count;
	}

	// Let's check the forum's ancestors too
	if ( $is_forum && ! empty( $check_ancestors ) ) {

		// Adjust the ancestor check based on the count
		switch ( $operator ) {
			default:
			case 'AND':
				$check_ancestors = ( $count > 0 );
				break;

			case 'OR':
				$check_ancestors = ( $count < 1 );
				break;
		}

		// Ancestor check passed, so continue looping through them
		if ( ! empty( $check_ancestors ) ) {

			// Loop through the forum ancestors
			foreach ( (array) bbp_get_forum_ancestors( $forum_id ) as $ancestor ) {

				// Check if the forum is a category
				if ( bbp_is_forum_category( $ancestor ) ) {

					// Check the ancestor forum status
					$ancestor_matches = bbp_is_forum_status( $ancestor, $status_name, false );
					if ( true === $ancestor_matches ) {
						++$count;
					}

					// Combine statuses across the category hierarchy.
					$retval = ( 'OR' === $operator )
						? ( $retval || $ancestor_matches )
						: ( $retval && $ancestor_matches );
				}

				// Break when it reach the max count
				if ( ( 'OR' === $operator ) && ( $count >= 1 ) ) {
					break;
				}
			}
		}
	}

	/**
	 * Filters whether the forum status is a specific one, also maybe checking ancestors.
	 *
	 * @since 2.6.0 bbPress (r5499)
	 *
	 * @param bool $retval True if match, false if not.
	 * @param int $count Number of matching forums.
	 * @param int $forum_id Forum ID.
	 * @param string $status_name Forum status name to check.
	 * @param bool $check_ancestors Whether to check forum ancestors.
	 * @param string $operator Logical operation to perform. 'OR' means only one forum from the tree needs to match; 'AND' means all forums must match. The default is 'AND'.
	 */
	return (bool) apply_filters( 'bbp_is_forum_status', $retval, $count, $forum_id, $status_name, $check_ancestors, $operator );
}

/**
 * Is the forum public?
 *
 * @since 2.0.0 bbPress (r2998)
 * @since 2.6.22 bbPress (r8269) Use the filtered public-status list.
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Check if the ancestors are public.
 * @return bool True if public, false if not.
 */
function bbp_is_forum_public( $forum_id = 0, $check_ancestors = true ) {

	// Get the forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	// Check if the forum and all of its ancestors are public
	$forum_ids = bbp_is_forum( $forum_id ) ? array( $forum_id ) : array();
	if ( $check_ancestors && ! empty( $forum_ids ) ) {
		$forum_ids = array_merge( $forum_ids, bbp_get_forum_ancestors( $forum_id ) );
	}

	$public = bbp_get_public_forum_statuses();
	$retval = ! empty( $forum_ids );

	foreach ( $forum_ids as $visibility_id ) {
		// Preserve the direct check, but skip ancestors that are not forums.
		if ( ( $forum_id !== $visibility_id ) && ! bbp_is_forum( $visibility_id ) ) {
			continue;
		}

		$is_public = false;
		foreach ( $public as $public_status ) {
			if ( bbp_is_forum_visibility( $visibility_id, $public_status, false ) ) {
				$is_public = true;
				break;
			}
		}

		if ( ! $is_public ) {
			$retval = false;
			break;
		}
	}

	/**
	 * Filters whether the forum is public.
	 *
	 * @since 2.0.0 bbPress (r2998)
	 *
	 * @param bool $retval True if public, false if not.
	 * @param int $forum_id Forum id.
	 * @param bool $check_ancestors Check if the ancestors are public.
	 */
	return (bool) apply_filters( 'bbp_is_forum_public', $retval, $forum_id, $check_ancestors );
}

/**
 * Is the forum private?
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Check if the ancestors are private.
 * @return bool True if private, false if not.
 */
function bbp_is_forum_private( $forum_id = 0, $check_ancestors = true ) {

	// Get the forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	// Check if the forum or one of it's ancestors is private
	$retval   = bbp_is_forum_visibility( $forum_id, bbp_get_private_status_id(), $check_ancestors, 'OR' );

	/**
	 * Filters whether the forum is private.
	 *
	 * @since 2.0.0 bbPress (r2998)
	 *
	 * @param bool $retval True if private, false if not.
	 * @param int $forum_id Forum id.
	 * @param bool $check_ancestors Check if the ancestors are private.
	 */
	return (bool) apply_filters( 'bbp_is_forum_private', $retval, $forum_id, $check_ancestors );
}

/**
 * Is the forum hidden?
 *
 * @since 2.0.0 bbPress (r2998)
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Check if the ancestors are private (only if
 *                               they're a category).
 * @return bool True if hidden, false if not.
 */
function bbp_is_forum_hidden( $forum_id = 0, $check_ancestors = true ) {

	// Get the forum ID
	$forum_id = bbp_get_forum_id( $forum_id );

	// Check if the forum or one of it's ancestors is hidden
	$retval   = bbp_is_forum_visibility( $forum_id, bbp_get_hidden_status_id(), $check_ancestors, 'OR' );

	/**
	 * Filters whether the forum is hidden.
	 *
	 * @since 2.0.0 bbPress (r2998)
	 *
	 * @param bool $retval True if hidden, false if not.
	 * @param int $forum_id Forum id.
	 * @param bool $check_ancestors Check if the ancestors are private (only if they're a category).
	 */
	return (bool) apply_filters( 'bbp_is_forum_hidden', $retval, $forum_id, $check_ancestors );
}

/**
 * Is the forum unclassified, private, or hidden?
 *
 * @since 2.6.17 bbPress (r7473)
 * @since 2.6.22 bbPress (r8269) Treat unclassified statuses as restricted.
 *
 * @param int  $forum_id Optional. Forum id.
 * @param bool $check_ancestors Whether to check the forum ancestors.
 * @return bool True if unclassified, private, or hidden, false if not.
 */
function bbp_is_forum_restricted( $forum_id = 0, $check_ancestors = false ) {
	$forum_id       = bbp_get_forum_id( $forum_id );
	$visibility_ids = ! empty( $forum_id ) ? array( $forum_id ) : array();
	$unclassified   = false;

	if ( $check_ancestors && ! empty( $forum_id ) ) {
		$visibility_ids = array_merge( $visibility_ids, bbp_get_forum_ancestors( $forum_id ) );
	}

	foreach ( $visibility_ids as $visibility_id ) {
		if ( ! bbp_is_forum( $visibility_id ) ) {
			$unclassified = true;
			break;
		}

		$is_classified = bbp_is_forum_public( $visibility_id, false )
			|| bbp_is_forum_private( $visibility_id, false )
			|| bbp_is_forum_hidden( $visibility_id, false );

		if ( ! $is_classified ) {
			$unclassified = true;
			break;
		}
	}

	$retval = $unclassified
		|| bbp_is_forum_private( $forum_id, $check_ancestors )
		|| bbp_is_forum_hidden( $forum_id, $check_ancestors );

	/**
	 * Filters whether the forum is unclassified, private, or hidden.
	 *
	 * @since 2.6.16 bbPress (r7473)
	 *
	 * @param bool $retval True if unclassified, private, or hidden, false if not.
	 * @param int $forum_id Forum id.
	 * @param bool $check_ancestors Whether to check the forum ancestors.
	 */
	return (bool) apply_filters( 'bbp_is_forum_restricted', $retval, $forum_id, $check_ancestors );
}

/**
 * Is the forum restricted from a user?
 *
 * Checks the forum and its ancestors for unclassified, private, or hidden
 * visibility, and whether the user is a forum moderator or can otherwise read
 * the forum.
 *
 * @since 2.6.17 bbPress (r7503)
 * @since 2.6.22 bbPress (r8269) Treat unclassified statuses as restricted.
 *
 * @param int $forum_id Optional. Forum ID.
 * @param int $user_id  Optional. User ID. Defaults to 0.
 * @return bool True if the forum is restricted from the user, false if not.
 */
function bbp_is_forum_restricted_for_user( $forum_id = 0, $user_id = 0 ) {
	$forum_id = bbp_get_forum_id( $forum_id );
	$user_id  = ! empty( $user_id )
		? bbp_get_user_id( $user_id, false, false )
		: 0;
	$retval   = ! empty( $forum_id )
		&& bbp_is_forum_restricted( $forum_id, true )
		&& ( empty( $user_id ) || ! bbp_is_user_forum_moderator( $user_id, $forum_id ) )
		&& ! user_can( $user_id, 'read_forum', $forum_id );

	/**
	 * Filters whether the forum is restricted from a user.
	 *
	 * @since 2.6.16 bbPress (r7503)
	 *
	 * @param bool $retval True if the forum is restricted from the user, false if not.
	 * @param int $forum_id Forum ID.
	 * @param int $user_id User ID. Defaults to 0.
	 */
	return (bool) apply_filters( 'bbp_is_forum_restricted_for_user', $retval, $forum_id, $user_id );
}

/**
 * Check the forum visibility ID.
 *
 * @since 2.6.0 bbPress (r5499)
 *
 * @param int    $forum_id Optional. Forum id.
 * @param string $status_name The forum visibility name to check.
 * @param bool   $check_ancestors Check the forum ancestors.
 * @param string $operator The logical operation to perform.
 *      'OR' means only one forum from the tree needs to match;
 *      'AND' means all forums must match. The default is 'AND'.
 * @return bool True if match, false if not.
 */
function bbp_is_forum_visibility( $forum_id, $status_name, $check_ancestors = true, $operator = 'AND' ) {

	// Setup some default variables
	$count      = 0;
	$retval     = false;
	$operator   = strtoupper( $operator );
	$forum_id   = bbp_get_forum_id( $forum_id );
	$is_forum   = bbp_is_forum( $forum_id );
	$visibility = bbp_get_forum_visibility( $forum_id );

	// Quickly compare visibility of first forum ID
	if ( $is_forum && ( $status_name === $visibility ) ) {
		$retval = true;
		++$count;
	}

	// Let's check the forum's ancestors too
	if ( $is_forum && ! empty( $check_ancestors ) ) {

		// Adjust the ancestor check based on the count
		switch ( $operator ) {

			// Adjust the ancestor check based on the count
			default:
			case 'AND':
				$check_ancestors = ( $count > 0 );
				break;

			case 'OR':
				$check_ancestors = ( $count < 1 );
				break;
		}

		// Ancestor check passed, so continue looping through them
		if ( ! empty( $check_ancestors ) ) {

			// Loop through the forum ancestors
			foreach ( (array) bbp_get_forum_ancestors( $forum_id ) as $ancestor ) {

				// Check if the forum is not a category
				if ( bbp_is_forum( $ancestor ) ) {

					// Check the forum visibility
					$ancestor_matches = bbp_is_forum_visibility( $ancestor, $status_name, false );
					if ( true === $ancestor_matches ) {
						++$count;
					}

					// Combine visibility across the whole forum hierarchy.
					$retval = ( 'OR' === $operator )
						? ( $retval || $ancestor_matches )
						: ( $retval && $ancestor_matches );
				}

				// Break when it reach the max count
				if ( ( 'OR' === $operator ) && ( $count >= 1 ) ) {
					break;
				}
			}
		}
	}

	/**
	 * Filters whether a forum matches the requested visibility.
	 *
	 * @since 2.6.0 bbPress (r5499)
	 *
	 * @param bool $retval True if match, false if not.
	 * @param int $count Number of matching forums.
	 * @param int $forum_id Forum id.
	 * @param string $status_name The forum visibility name to check.
	 * @param bool $check_ancestors Check the forum ancestors.
	 * @param string $operator The logical operation to perform. 'OR' means only one forum from the tree needs to match; 'AND' means all forums must match. The default is 'AND'.
	 */
	return (bool) apply_filters( 'bbp_is_forum_visibility', $retval, $count, $forum_id, $status_name, $check_ancestors, $operator );
}

/**
 * Output the author ID of the forum.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_author_id( $forum_id = 0 ) {
	echo bbp_get_forum_author_id( $forum_id );
}

/**
 * Return the author ID of the forum.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Optional. Forum id.
 *
 * @return int Author ID of the forum.
 */
function bbp_get_forum_author_id( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$author_id = get_post_field( 'post_author', $forum_id );

	/**
	 * Filters the author ID of the forum.
	 *
	 * @since 2.1.0 bbPress (r3678)
	 *
	 * @param int $author_id Author ID of the forum.
	 * @param int $forum_id Forum id.
	 */
	return (int) apply_filters( 'bbp_get_forum_author_id', (int) $author_id, $forum_id );
}

/**
 * Output the author of the forum.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return void
 */
function bbp_forum_author_display_name( $forum_id = 0 ) {
	echo bbp_get_forum_author_display_name( $forum_id );
}

/**
 * Return the author of the forum.
 *
 * @since 2.1.0 bbPress (r3678)
 *
 * @param int $forum_id Optional. Forum id.
 * @return string Author of forum.
 */
function bbp_get_forum_author_display_name( $forum_id = 0 ) {
	$forum_id  = bbp_get_forum_id( $forum_id );
	$author_id = bbp_get_forum_author_id( $forum_id );
	$author    = get_the_author_meta( 'display_name', $author_id );

	/**
	 * Filters a forum author's display name.
	 *
	 * @since 2.1.0 bbPress (r3678)
	 *
	 * @param string $author Author of forum.
	 * @param int $forum_id Forum id.
	 * @param int $author_id Author id.
	 */
	return apply_filters( 'bbp_get_forum_author_display_name', $author, $forum_id, $author_id );
}

/**
 * Is the forum supplying a topic or reply restricted for this user?
 *
 * @since 2.6.27 bbPress (r8850)
 *
 * @param int $post_id Topic or reply ID.
 * @param int $user_id User ID, or zero for an anonymous visitor.
 * @return bool
 */
function bbp_is_forum_activity_restricted( $post_id, $user_id ) {
	if ( bbp_is_topic( $post_id ) ) {
		$forum_id = bbp_get_topic_forum_id( $post_id );
	} elseif ( bbp_is_reply( $post_id ) ) {
		$forum_id = bbp_get_reply_forum_id( $post_id );
	} else {
		return true;
	}

	return ! bbp_is_forum( $forum_id ) || bbp_is_forum_restricted_for_user( $forum_id, $user_id );
}

/**
 * Replace forum meta details for users that cannot view them.
 *
 * Forum visibility is inherited from every ancestor. A public descendant of a
 * private or hidden forum remains restricted to users who can read the
 * restricting ancestor. Aggregate metadata must therefore be checked against
 * the forum that supplied it, rather than only the forum where it is rendered.
 *
 * @since 2.0.0 bbPress (r3008)
 * @since 2.6.27 bbPress (r8850) Also filters the forum activity time.
 *
 * @param string     $retval     Original forum meta output.
 * @param int        $forum_id   Forum ID.
 * @param string|int $time_since Formatted time on the link filter, active post ID on the time filter.
 * @param string     $link_url   URL for the activity link.
 * @param string     $title      Activity link title.
 * @param int        $active_id  Active post ID on the link filter.
 *
 * @return string
 */
function bbp_suppress_private_forum_meta( $retval, $forum_id, $time_since = '', $link_url = '', $title = '', $active_id = 0 ) {

	// The time filter passes the active post ID as its third argument.
	$filter  = current_filter();
	$is_time = 'bbp_get_forum_last_active' === $filter;
	if ( $is_time ) {
		$active_id = (int) $time_since;
	}

	// Check activity against the visitor, even inside a user loop.
	$user_id    = ( $is_time || ( 'bbp_get_forum_freshness_link' === $filter ) )
		? get_current_user_id()
		: bbp_get_current_user_id();
	$restricted = ! empty( $active_id )
		? bbp_is_forum_activity_restricted( $active_id, $user_id )
		: bbp_is_forum_restricted_for_user( $forum_id, $user_id );

	// The link already filters its own metadata after getting the time.
	if ( $is_time ) {
		return $restricted ? '' : $retval;
	}

	if ( $restricted ) {
		$retval = '-';
	}

	/**
	 * Filters whether to suppress metadata for a private forum.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param string $retval Whether to suppress metadata for a private forum.
	 */
	return apply_filters( 'bbp_suppress_private_forum_meta', $retval );
}

/**
 * Replace forum author details for users that cannot view them.
 *
 * @since 2.0.0 bbPress (r3008)
 *
 * @param string                   $author_link   Original author link.
 * @param array<string, mixed>     $args          Author link arguments.
 * @param array<string, mixed>|int $original_args Original author-link arguments.
 *
 * @return string
 */
function bbp_suppress_private_author_link( $author_link = '', $args = array(), $original_args = array() ) {

	// Assume the author link is the return value
	$retval = $author_link;
	$post_id = ! empty( $args['post_id'] )
		? bbp_parse_int( $args['post_id'] )
		: ( is_numeric( $original_args ) ? (int) $original_args : 0 );

	// Suppress non-public authors unless this user moderates their forum
	if ( ! empty( $post_id ) && ( bbp_is_topic( $post_id ) || bbp_is_reply( $post_id ) ) && ! bbp_is_forum_activity_public( $post_id ) && ! current_user_can( 'moderate', $post_id ) ) {
		$retval = '-';
	}

	// Show the normal author link
	if ( ! empty( $post_id ) ) {

		// What post type are we looking at?
		switch ( get_post_type( $post_id ) ) {

			// Topic
			case bbp_get_topic_post_type() :
				$forum_id = bbp_get_topic_forum_id( $post_id );
				break;

			// Reply
			case bbp_get_reply_post_type() :
				$forum_id = bbp_get_reply_forum_id( $post_id );
				break;

			// Post
			default :
				$forum_id = bbp_get_forum_id( $post_id );
				break;
		}

		// Suppress if this forum or an ancestor is restricted from the current user
		if ( bbp_is_forum_restricted_for_user( $forum_id, bbp_get_current_user_id() ) ) {
			$retval = '';
		}
	}

	/**
	 * Filters whether to suppress the author link for private content.
	 *
	 * @since 2.0.0 bbPress (r3008)
	 *
	 * @param string $retval Whether to suppress the author link for private content.
	 * @param string $author_link Original author link.
	 * @param array<string, mixed> $args Author link arguments.
	 */
	return apply_filters( 'bbp_suppress_private_author_link', $retval, $author_link, $args );
}

/**
 * Output the row class of a forum.
 *
 * @since 2.0.0 bbPress (r2678)
 *
 * @param int   $forum_id Optional. Forum ID.
 * @param array<array-key, string> $classes  Extra classes for the forum.
 * @return void
 */
function bbp_forum_class( $forum_id = 0, $classes = array() ) {
	echo bbp_get_forum_class( $forum_id, $classes );
}

/**
 * Return the row class of a forum.
 *
 * @since 2.0.0 bbPress (r2678)
 *
 * @param int   $forum_id Optional. Forum ID.
 * @param array<array-key, string> $classes  Extra classes for the forum.
 * @return string Row class of the forum.
 */
function bbp_get_forum_class( $forum_id = 0, $classes = array() ) {
	$bbp        = bbpress();
	$forum_id   = bbp_get_forum_id( $forum_id );
	$parent_id  = bbp_get_forum_parent_id( $forum_id );
	$author_id  = bbp_get_forum_author_id( $forum_id );
	$status     = bbp_get_forum_status( $forum_id );
	$visibility = bbp_get_forum_visibility( $forum_id );
	$classes    = array_filter( (array) $classes );
	$count      = isset( $bbp->forum_query->current_post )
		? (int) $bbp->forum_query->current_post
		: 1;

	//  Stripes
	$even_odd = ( $count % 2 )
		? 'even'
		: 'odd';

	// User is moderator of forum
	$forum_moderator = ( ! empty( $author_id ) && ! empty( $forum_id ) && bbp_is_user_forum_moderator( $author_id, $forum_id ) )
		? 'forum-mod'
		: '';

	// Is forum a non-postable category?
	$category = bbp_is_forum_category( $forum_id )
		? 'status-category'
		: '';

	// Forum has children?
	$subs = bbp_get_forum_subforum_count( $forum_id )
		? 'bbp-has-subforums'
		: '';

	// Forum has parent?
	$parent = ! empty( $parent_id )
		? 'bbp-parent-forum-' . $parent_id
		: '';

	// Get forum classes
	$forum_classes = array(
		'loop-item-'            . $count,
		'bbp-forum-status-'     . $status,
		'bbp-forum-visibility-' . $visibility,
		$even_odd,
		$forum_moderator,
		$category,
		$subs,
		$parent
	);

	// Run the topic classes through the post-class filters, which also
	// handles the escaping of each individual class.
	$post_classes = get_post_class( array_merge( $classes, $forum_classes ), $forum_id );

	// Filter

	/**
	 * Filters the CSS classes on a forum row.
	 *
	 * @since 2.0.0 bbPress (r2678)
	 *
	 * @param array<array-key, string> $post_classes The CSS classes on a forum row.
	 * @param int $forum_id Forum id.
	 * @param array<array-key, string> $classes Classes.
	 */
	$new_classes  = apply_filters( 'bbp_get_forum_class', $post_classes, $forum_id, $classes );

	// Return
	return 'class="' . implode( ' ', $new_classes ) . '"';
}

/** Single Forum **************************************************************/

/**
 * Output a fancy description of the current forum, including total topics,
 * total replies, and last activity.
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param array<string, mixed> $args Arguments passed to alter output.
 * @return void
 */
function bbp_single_forum_description( $args = array() ) {
	echo bbp_get_single_forum_description( $args );
}

/**
 * Return a fancy description of the current forum, including total
 * topics, total replies, and last activity.
 *
 * @since 2.0.0 bbPress (r2876)
 *
 * @param array<string, mixed> $args Supported arguments.
 *  - forum_id: Forum id
 *  - before: Before the text
 *  - after: After the text
 *  - size: Size of the avatar
 *  - feed: Whether to describe the forum feed. Defaults to true.
 * @return string Filtered forum description.
 */
function bbp_get_single_forum_description( $args = array() ) {
	$default_before = '<div class="bbp-template-notice info"><ul><li class="bbp-forum-description">';

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'forum_id'  => 0,
			'before'    => $default_before,
			'after'     => '</li></ul></div>',
			'size'      => 14,
			'feed'      => true
		),
		'get_single_forum_description'
	);

	/**
	 * Filters whether to build the single forum description.
	 *
	 * @since 2.7.0 bbPress (r7970)
	 *
	 * @param bool  $use_description Whether to build the description.
	 * @param array $r               Parsed arguments.
	 * @param array<string, mixed> $args            Original arguments.
	 */
	if ( ! apply_filters( 'bbp_use_single_forum_description', true, $r, $args ) ) {
		/** This filter is documented in src/includes/forums/template.php. */
		$description = apply_filters( 'bbp_get_single_forum_description', '', $r, $args );
		return bbp_parse_string( $description );
	}

	// Validate forum_id
	$forum_id = bbp_get_forum_id( $r['forum_id'] );

	// Unhook the 'view all' query var adder
	remove_filter( 'bbp_get_forum_permalink', 'bbp_add_view_all' );

	// Get some forum data
	$tc_int      = bbp_get_forum_topic_count( $forum_id, true, true  );
	$rc_int      = bbp_get_forum_reply_count( $forum_id, true, true  );
	$topic_count = bbp_get_forum_topic_count( $forum_id, true, false );
	$reply_count = bbp_get_forum_reply_count( $forum_id, true, false );
	$last_active = bbp_get_forum_last_active_id( $forum_id );
	if ( ! empty( $last_active ) && ! bbp_is_forum_activity_public( $last_active ) ) {
		$last_active = 0;
	}

	// Has replies
	if ( ! empty( $reply_count ) ) {
		/* translators: %s: Number of replies */
		$reply_text = sprintf( _n( '%s reply', '%s replies', $rc_int, 'bbpress' ), $reply_count );
	}

	// Forum has active data
	if ( ! empty( $last_active ) ) {
		$topic_text      = bbp_get_forum_topics_link( $forum_id );
		$time_since      = bbp_get_forum_freshness_link( $forum_id );
		$last_updated_by = bbp_get_author_link(
			array(
				'post_id' => $last_active,
				'size'    => $r['size']
			)
		);

	// Forum has no last active data
	} else {
		/* translators: %s: Number of topics */
		$topic_text      = sprintf( _n( '%s topic', '%s topics', $tc_int, 'bbpress' ), $topic_count );
	}

	// Forum has active data
	if ( ! empty( $last_active ) ) {

		// Has replies
		if ( ! empty( $reply_count ) ) {
			$retstr = bbp_is_forum_category( $forum_id )
				/* translators: Plural form is selected by topic count. 1: Topics link, 2: Replies text, 3: Last update time, 4: Author link */
				? sprintf( esc_html( _n( 'This category has %1$s, %2$s, and was last updated %3$s by %4$s.', 'This category has %1$s, %2$s, and was last updated %3$s by %4$s.', $tc_int, 'bbpress' ) ), $topic_text, $reply_text, $time_since, $last_updated_by )
				/* translators: Plural form is selected by topic count. 1: Topics link, 2: Replies text, 3: Last update time, 4: Author link */
				: sprintf( esc_html( _n( 'This forum has %1$s, %2$s, and was last updated %3$s by %4$s.', 'This forum has %1$s, %2$s, and was last updated %3$s by %4$s.', $tc_int, 'bbpress' ) ), $topic_text, $reply_text, $time_since, $last_updated_by );

		// Only has topics
		} else {
			$retstr = bbp_is_forum_category( $forum_id )
				/* translators: Plural form is selected by topic count. 1: Topics link, 2: Last update time, 3: Author link */
				? sprintf( esc_html( _n( 'This category has %1$s, and was last updated %2$s by %3$s.', 'This category has %1$s, and was last updated %2$s by %3$s.', $tc_int, 'bbpress' ) ), $topic_text, $time_since, $last_updated_by )
				/* translators: Plural form is selected by topic count. 1: Topics link, 2: Last update time, 3: Author link */
				: sprintf( esc_html( _n( 'This forum has %1$s, and was last updated %2$s by %3$s.', 'This forum has %1$s, and was last updated %2$s by %3$s.', $tc_int, 'bbpress' ) ), $topic_text, $time_since, $last_updated_by );
		}

	// Forum has no last active data (but does have topics & replies)
	} elseif ( ! empty( $reply_count ) ) {
		$retstr = bbp_is_forum_category( $forum_id )
			/* translators: Plural form is selected by topic count. 1: Topics link, 2: Replies text */
			? sprintf( esc_html( _n( 'This category has %1$s and %2$s.', 'This category has %1$s and %2$s.', $tc_int, 'bbpress' ) ), $topic_text, $reply_text )
			/* translators: Plural form is selected by topic count. 1: Topics link, 2: Replies text */
			: sprintf( esc_html( _n( 'This forum has %1$s and %2$s.', 'This forum has %1$s and %2$s.', $tc_int, 'bbpress' ) ), $topic_text, $reply_text );

	// Forum has no last active data or replies (but does have topics)
	} elseif ( ! empty( $topic_count ) ) {
		$retstr = bbp_is_forum_category( $forum_id )
			/* translators: Plural form is selected by topic count. 1: Topics link */
			? sprintf( esc_html( _n( 'This category has %1$s.', 'This category has %1$s.', $tc_int, 'bbpress' ) ), $topic_text )
			/* translators: Plural form is selected by topic count. 1: Topics link */
			: sprintf( esc_html( _n( 'This forum has %1$s.', 'This forum has %1$s.', $tc_int, 'bbpress' ) ), $topic_text );

	// Forum is empty
	} else {
		$retstr = esc_html__( 'This forum is empty.', 'bbpress' );
	}

	// Add the 'view all' filter back
	add_filter( 'bbp_get_forum_permalink', 'bbp_add_view_all' );

	// Combine the elements together
	$before_html = bbp_get_string_arg( $r, 'before' );
	$after_html  = bbp_get_string_arg( $r, 'after' );
	if ( $default_before === $before_html ) {
		$before_html = '<div class="' . bbp_get_template_notice_class( 'info', 'forum-description' ) . '"><ul><li class="bbp-forum-description">';
	}
	$retstr = $before_html . $retstr . $after_html;

	/**
	 * Filters the description of a single forum.
	 *
	 * @since 2.0.0 bbPress (r2876)
	 *
	 * @param string $retstr Filtered forum description.
	 * @param array $r Arguments.
	 * @param array<string, mixed> $args Arguments passed to the function.
	 */
	return apply_filters( 'bbp_get_single_forum_description', $retstr, $r, $args );
}

/** Forms *********************************************************************/

/**
 * Output the value of forum title field.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return void
 */
function bbp_form_forum_title() {
	echo bbp_get_form_forum_title();
}

/**
 * Return the value of forum title field.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return string Value of forum title field.
 */
function bbp_get_form_forum_title() {

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_title'] ) ) {
		$forum_title = bbp_get_string_arg( $_POST, 'bbp_forum_title' );
		$forum_title = wp_unslash( $forum_title );

	// Get edit data
	} elseif ( bbp_is_forum_edit() ) {
		$forum_title = bbp_get_global_post_field( 'post_title', 'raw' );

	// No data
	} else {
		$forum_title = '';
	}
	$forum_title = bbp_parse_string( $forum_title );

	/**
	 * Filters the value of forum title field.
	 *
	 * @since 2.1.0 bbPress (r3551)
	 *
	 * @param string $forum_title Value of forum title field.
	 */
	$forum_title = apply_filters( 'bbp_get_form_forum_title', $forum_title );

	return bbp_parse_string( $forum_title );
}

/**
 * Output the value of forum content field.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return void
 */
function bbp_form_forum_content() {
	echo bbp_get_form_forum_content();
}

/**
 * Return the value of forum content field.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return string Value of forum content field.
 */
function bbp_get_form_forum_content() {

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_content'] ) ) {
		$forum_content = bbp_get_string_arg( $_POST, 'bbp_forum_content' );
		$forum_content = wp_unslash( $forum_content );

	// Get edit data
	} elseif ( bbp_is_forum_edit() ) {
		$forum_content = bbp_get_global_post_field( 'post_content', 'raw' );

	// No data
	} else {
		$forum_content = '';
	}
	$forum_content = bbp_parse_string( $forum_content );

	/**
	 * Filters the value of forum content field.
	 *
	 * @since 2.1.0 bbPress (r3551)
	 *
	 * @param string $forum_content Value of forum content field.
	 */
	$forum_content = apply_filters( 'bbp_get_form_forum_content', $forum_content );

	return bbp_parse_string( $forum_content );
}

/**
 * Output value of forum moderators field.
 *
 * @since 2.6.0 bbPress (r6056)
 *
 * @return void
 */
function bbp_form_forum_moderators() {
	echo bbp_get_form_forum_moderators();
}

/**
 * Return value of forum moderators field.
 *
 * @since 2.6.0 bbPress (r6056)
 *
 * @return string Value of forum moderators field.
 */
function bbp_get_form_forum_moderators() {

	// Default return value
	$forum_mods = '';

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_moderators'] ) ) {
		$forum_mods = bbp_get_string_arg( $_POST, 'bbp_moderators' );
		$forum_mods = wp_unslash( $forum_mods );

	// Get edit data
	} elseif ( bbp_is_single_forum() || bbp_is_forum_edit() ) {

		// Get the forum ID
		$forum_id = bbp_get_forum_id( get_the_ID() );

		// Forum exists
		if ( ! empty( $forum_id ) ) {

			// Get moderator IDs
			$user_ids = bbp_get_moderator_ids( $forum_id );
			if ( ! empty( $user_ids ) ) {
				$user_nicenames = bbp_get_user_nicenames_from_ids( $user_ids );

				// Comma separate user nicenames
				if ( ! empty( $user_nicenames ) ) {
					$forum_mods = implode( ', ', $user_nicenames );
				}
			}
		}
	}

	/**
	 * Filters the value of forum moderators field.
	 *
	 * @since 2.6.0 bbPress (r6056)
	 *
	 * @param string $forum_mods Value of forum moderators field.
	 */
	return apply_filters( 'bbp_get_form_forum_moderators', $forum_mods );
}

/**
 * Output value of forum parent.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return void
 */
function bbp_form_forum_parent() {
	echo bbp_get_form_forum_parent();
}

/**
 * Return value of forum parent.
 *
 * @since 2.1.0 bbPress (r3551)
 *
 * @return int Forum parent ID, or 0 when none is selected.
 */
function bbp_get_form_forum_parent() {

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_id'] ) ) {
		$forum_parent = bbp_parse_int( $_POST['bbp_forum_id'] );

	// Get edit data
	} elseif ( bbp_is_forum_edit() ) {
		$forum_parent = bbp_get_forum_parent_id();

	// No data
	} else {
		$forum_parent = 0;
	}

	/**
	 * Filters the value of forum parent.
	 *
	 * @since 2.1.0 bbPress (r3551)
	 *
	 * @param int $forum_parent Forum parent ID, or 0 when none is selected.
	 */
	return apply_filters( 'bbp_get_form_forum_parent', $forum_parent );
}

/**
 * Output value of forum type.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @return void
 */
function bbp_form_forum_type() {
	echo bbp_get_form_forum_type();
}

/**
 * Return value of forum type.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @return string Selected forum type.
 */
function bbp_get_form_forum_type() {

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_type'] ) ) {
		$forum_type = sanitize_key( $_POST['bbp_forum_type'] );

	// Get edit data
	} elseif ( bbp_is_forum_edit() ) {
		$forum_type = bbp_get_forum_type();

	// No data
	} else {
		$forum_type = 'forum';
	}

	/**
	 * Filters the value of forum type.
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $forum_type Selected forum type.
	 */
	return apply_filters( 'bbp_get_form_forum_type', $forum_type );
}

/**
 * Output value of forum visibility.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @return void
 */
function bbp_form_forum_visibility() {
	echo bbp_get_form_forum_visibility();
}

/**
 * Return value of forum visibility.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @return string Selected forum visibility.
 */
function bbp_get_form_forum_visibility() {

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_visibility'] ) ) {
		$forum_visibility = sanitize_key( $_POST['bbp_forum_visibility'] );

	// Get edit data
	} elseif ( bbp_is_forum_edit() ) {
		$forum_visibility = bbp_get_forum_visibility();

	// No data
	} else {
		$forum_visibility = bbpress()->public_status_id;
	}

	/**
	 * Filters the value of forum visibility.
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $forum_visibility Selected forum visibility.
	 */
	return apply_filters( 'bbp_get_form_forum_visibility', $forum_visibility );
}

/**
 * Output checked value of forum subscription.
 *
 * @since 2.5.0 bbPress (r5156)
 *
 * @return void
 */
function bbp_form_forum_subscribed() {
	echo bbp_get_form_forum_subscribed();
}

/**
 * Return checked value of forum subscription.
 *
 * @since 2.5.0 bbPress (r5156)
 *
 * @return string Checked value of forum subscription.
 */
function bbp_get_form_forum_subscribed() {

	// Default value
	$forum_subscribed = false;

	// Get _POST data
	if ( bbp_is_forum_form_post_request() && isset( $_POST['bbp_forum_subscription'] ) ) {
		$forum_subscribed = (bool) $_POST['bbp_forum_subscription'];

	// Get edit data
	} elseif ( bbp_is_forum_edit() || bbp_is_reply_edit() ) {
		$post_author      = bbp_parse_int( bbp_get_global_post_field( 'post_author', 'raw' ) );
		$forum_subscribed = bbp_is_user_subscribed( $post_author, bbp_get_forum_id() );

	// Get current status
	} elseif ( bbp_is_single_forum() ) {
		$forum_subscribed = bbp_is_user_subscribed( bbp_get_current_user_id(), bbp_get_forum_id() );
	}

	// Get checked output
	$checked = checked( $forum_subscribed, true, false );

	/**
	 * Filters the checked value of forum subscription.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param string $checked Checked value of forum subscription.
	 * @param bool $forum_subscribed Whether the forum is subscribed.
	 */
	return apply_filters( 'bbp_get_form_forum_subscribed', $checked, $forum_subscribed );
}

/** Form Dropdowns ************************************************************/

/**
 * Output value forum type dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_type
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 *
 * @return void
 */
function bbp_form_forum_type_dropdown( $args = array() ) {
	echo bbp_get_form_forum_type_dropdown( $args );
}

/**
 * Return the forum type dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_type
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 * @return string HTML select list for selecting forum type
 */
function bbp_get_form_forum_type_dropdown( $args = array() ) {

	// Backpat for handling passing of a forum ID as integer
	if ( is_int( $args ) ) {
		$forum_id = (int) $args;
		$args     = array();
	} else {
		$forum_id = 0;
	}

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'select_id'    => 'bbp_forum_type',
			'select_class' => 'bbp_dropdown',
			'tab'          => false,
			'forum_id'     => $forum_id,
			'selected'     => false
		),
		'forum_type_select'
	);

	// Use valid field names and IDs from the parsed arguments
	$select_id    = bbp_get_string_arg( $r, 'select_id' );
	$select_class = bbp_get_string_arg( $r, 'select_class' );
	$forum_arg    = is_numeric( $r['forum_id'] ) ? $r['forum_id'] : 0;
	$forum_id     = (int) $forum_arg;

	// No specific selected value passed
	if ( empty( $r['selected'] ) ) {

		// Post value is passed
		if ( bbp_is_forum_form_post_request() && isset( $_POST[ $select_id ] ) ) {
			$r['selected'] = sanitize_key( $_POST[ $select_id ] );

		// Edit topic
		} elseif ( bbp_is_forum_edit() ) {
			$forum_id = bbp_get_forum_id( $forum_arg );
			$r['forum_id'] = $forum_id;
			$r['selected'] = bbp_get_forum_type( $forum_id );

		// New forum
		} else {
			$r['selected'] = 'forum';
		}
	}

	// Start an output buffer, we'll finish it after the select loop
	ob_start(); ?>

	<select name="<?php echo esc_attr( $select_id ); ?>" id="<?php echo esc_attr( $select_id ); ?>_select" class="<?php echo esc_attr( $select_class ); ?>"<?php bbp_tab_index_attribute( $r['tab'] ); ?>>

		<?php foreach ( bbp_get_forum_types( $forum_id ) as $key => $label ) : ?>

			<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $key, $r['selected'] ); ?>><?php echo esc_html( $label ); ?></option>

		<?php endforeach; ?>

	</select>

	<?php

	/**
	 * Filters the forum type dropdown.
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $value Forum type dropdown markup.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Arguments passed to the function.
	 */
	$dropdown = (string) ob_get_clean();

	$dropdown = apply_filters( 'bbp_get_form_forum_type_dropdown', $dropdown, $r, $args );
	return bbp_parse_string( $dropdown );
}

/**
 * Output value forum status dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_status
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 *
 * @return void
 */
function bbp_form_forum_status_dropdown( $args = array() ) {
	echo bbp_get_form_forum_status_dropdown( $args );
}

/**
 * Return the forum status dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_status
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 * @return string HTML select list for selecting forum status.
 */
function bbp_get_form_forum_status_dropdown( $args = array() ) {

	// Backpat for handling passing of a forum ID
	if ( is_int( $args ) ) {
		$forum_id = (int) $args;
		$args     = array();
	} else {
		$forum_id = 0;
	}

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'select_id'    => 'bbp_forum_status',
			'select_class' => 'bbp_dropdown',
			'tab'          => false,
			'forum_id'     => $forum_id,
			'selected'     => false
		),
		'forum_status_select'
	);

	// Use valid field names and IDs from the parsed arguments
	$select_id    = bbp_get_string_arg( $r, 'select_id' );
	$select_class = bbp_get_string_arg( $r, 'select_class' );
	$forum_arg    = is_numeric( $r['forum_id'] ) ? $r['forum_id'] : 0;
	$forum_id     = (int) $forum_arg;

	// No specific selected value passed
	if ( empty( $r['selected'] ) ) {

		// Post value is passed
		if ( bbp_is_forum_form_post_request() && isset( $_POST[ $select_id ] ) ) {
			$r['selected'] = sanitize_key( $_POST[ $select_id ] );

		// Edit topic
		} elseif ( bbp_is_forum_edit() ) {
			$forum_id = bbp_get_forum_id( $forum_arg );
			$r['forum_id'] = $forum_id;
			$r['selected'] = bbp_get_forum_status( $forum_id );

		// New topic
		} else {
			$r['selected'] = bbp_get_public_status_id();
		}
	}

	// Start an output buffer, we'll finish it after the select loop
	ob_start(); ?>

	<select name="<?php echo esc_attr( $select_id ); ?>" id="<?php echo esc_attr( $select_id ); ?>_select" class="<?php echo esc_attr( $select_class ); ?>"<?php bbp_tab_index_attribute( $r['tab'] ); ?>>

		<?php foreach ( bbp_get_forum_statuses( $forum_id ) as $key => $label ) : ?>

			<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $key, $r['selected'] ); ?>><?php echo esc_html( $label ); ?></option>

		<?php endforeach; ?>

	</select>

	<?php

	/**
	 * Filters the forum status dropdown.
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $value Forum status dropdown markup.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Arguments passed to the function.
	 */
	$dropdown = (string) ob_get_clean();

	$dropdown = apply_filters( 'bbp_get_form_forum_status_dropdown', $dropdown, $r, $args );
	return bbp_parse_string( $dropdown );
}

/**
 * Output value forum visibility dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_visibility
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 *
 * @return void
 */
function bbp_form_forum_visibility_dropdown( $args = array() ) {
	echo bbp_get_form_forum_visibility_dropdown( $args );
}

/**
 * Return the forum visibility dropdown.
 *
 * @since 2.1.0 bbPress (r3563)
 *
 * @param array<string, mixed>|int $args Supported dropdown arguments or a forum ID.
 *  - select_id: Select id. Defaults to bbp_forum_visibility
 *  - tab: Deprecated. Tabindex
 *  - forum_id: Forum id
 *  - selected: Override the selected option.
 * @return string HTML select list for selecting forum visibility.
 */
function bbp_get_form_forum_visibility_dropdown( $args = array() ) {

	// Backpat for handling passing of a forum ID
	if ( is_int( $args ) ) {
		$forum_id = (int) $args;
		$args     = array();
	} else {
		$forum_id = 0;
	}

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'select_id'    => 'bbp_forum_visibility',
			'select_class' => 'bbp_dropdown',
			'tab'          => false,
			'forum_id'     => $forum_id,
			'selected'     => false
		),
		'forum_type_select'
	);

	// Use valid field names and IDs from the parsed arguments
	$select_id    = bbp_get_string_arg( $r, 'select_id' );
	$select_class = bbp_get_string_arg( $r, 'select_class' );
	$forum_arg    = is_numeric( $r['forum_id'] ) ? $r['forum_id'] : 0;
	$forum_id     = (int) $forum_arg;

	// No specific selected value passed
	if ( empty( $r['selected'] ) ) {

		// Post value is passed
		if ( bbp_is_forum_form_post_request() && isset( $_POST[ $select_id ] ) ) {
			$r['selected'] = sanitize_key( $_POST[ $select_id ] );

		// Edit topic
		} elseif ( bbp_is_forum_edit() ) {
			$forum_id = bbp_get_forum_id( $forum_arg );
			$r['forum_id'] = $forum_id;
			$r['selected'] = bbp_get_forum_visibility( $forum_id );

		// New topic
		} else {
			$r['selected'] = bbp_get_public_status_id();
		}
	}

	// Start an output buffer, we'll finish it after the select loop
	ob_start(); ?>

	<select name="<?php echo esc_attr( $select_id ); ?>" id="<?php echo esc_attr( $select_id ); ?>_select" class="<?php echo esc_attr( $select_class ); ?>"<?php bbp_tab_index_attribute( $r['tab'] ); ?>>

		<?php foreach ( bbp_get_forum_visibilities( $forum_id ) as $key => $label ) : ?>

			<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $key, $r['selected'] ); ?>><?php echo esc_html( $label ); ?></option>

		<?php endforeach; ?>

	</select>

	<?php

	// Preserve the existing type filter for visibility dropdowns.
	/** This filter is documented in src/includes/forums/template.php. */
	$dropdown = (string) ob_get_clean();
	$html     = apply_filters( 'bbp_get_form_forum_type_dropdown', $dropdown, $r, $args );
	$html     = bbp_parse_string( $html );

	/**
	 * Filters the forum visibility dropdown.
	 *
	 * @since 2.1.0 bbPress (r3563)
	 *
	 * @param string $html HTML select list for selecting forum visibility.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Arguments passed to the function.
	 */
	return apply_filters( 'bbp_get_form_forum_visibility_dropdown', $html, $r, $args );
}

/**
 * Verify if a POST request came from a failed forum attempt.
 *
 * Used to avoid cross-site request forgeries when checking posted forum form
 * content.
 *
 * @see bbp_forum_form_fields()
 *
 * @since 2.6.0 bbPress (r5558)
 *
 * @return boolean True if is a post request with valid nonce.
 */
function bbp_is_forum_form_post_request() {

	// Bail if not a post request
	if ( ! bbp_is_post_request() ) {
		return false;
	}

	$action = bbp_get_post_action();

	// Bail if not a forum form action
	if ( ! bbp_is_post_action( array( 'bbp-new-forum', 'bbp-edit-forum' ) ) ) {
		return false;
	}

	// Creating a new forum
	if ( ( 'bbp-new-forum' === $action ) && bbp_verify_nonce_request( 'bbp-new-forum' ) ) {
		return true;
	}

	// Editing an existing forum
	if ( ( 'bbp-edit-forum' === $action ) && bbp_verify_nonce_request( 'bbp-edit-forum_' . bbp_get_forum_id() ) ) {
		return true;
	}

	return false;
}

/** Feeds *********************************************************************/

/**
 * Output the link for the forum feed.
 *
 * @since 2.0.0 bbPress (r3172)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return void
 */
function bbp_forum_topics_feed_link( $forum_id = 0 ) {
	echo bbp_get_forum_topics_feed_link( $forum_id );
}

/**
 * Retrieve the link for the forum feed.
 *
 * @since 2.0.0 bbPress (r3172)
 *
 * @param int $forum_id Optional. Forum ID.
 *
 * @return string
 */
function bbp_get_forum_topics_feed_link( $forum_id = 0 ) {

	// Validate forum id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Define local variables for the feed link filter
	$link = '';
	$url  = '';

	// Forum is valid
	if ( ! empty( $forum_id ) ) {

		// Pretty permalinks
		if ( get_option( 'permalink_structure' ) ) {

			// Forum link
			$forum_url = bbp_get_forum_permalink( $forum_id );
			if ( false !== $forum_url ) {
				$url = trailingslashit( $forum_url ) . 'feed';
				$url = user_trailingslashit( $url, 'single_feed' );
			}

			// Unpretty permalinks
		} else {
			$url = home_url(
				add_query_arg(
					array(
						'feed'                    => 'rss2',
						bbp_get_forum_post_type() => get_post_field( 'post_name', $forum_id )
					)
				)
			);
		}

		if ( '' !== $url ) {
			$link = '<a href="' . esc_url( $url ) . '" class="bbp-forum-rss-link topics"><span>' . esc_attr__( 'Topics', 'bbpress' ) . '</span></a>';
		}
	}

	/**
	 * Filters the link for the forum feed.
	 *
	 * @since 2.0.0 bbPress (r3172)
	 *
	 * @param string $link The link for the forum feed.
	 * @param string $url URL.
	 * @param int $forum_id Forum ID.
	 */
	return apply_filters( 'bbp_get_forum_topics_feed_link', $link, $url, $forum_id );
}

/**
 * Output the link for the forum replies feed.
 *
 * @since 2.0.0 bbPress (r3172)
 *
 * @param int $forum_id Optional. Forum ID.
 * @return void
 */
function bbp_forum_replies_feed_link( $forum_id = 0 ) {
	echo bbp_get_forum_replies_feed_link( $forum_id );
}

/**
 * Retrieve the link for the forum replies feed.
 *
 * @since 2.0.0 bbPress (r3172)
 *
 * @param int $forum_id Optional. Forum ID.
 *
 * @return string
 */
function bbp_get_forum_replies_feed_link( $forum_id = 0 ) {

	// Validate forum id
	$forum_id = bbp_get_forum_id( $forum_id );

	// Define local variables for the feed link filter
	$link = '';
	$url  = '';

	// Forum is valid
	if ( ! empty( $forum_id ) ) {

		// Pretty permalinks
		if ( get_option( 'permalink_structure' ) ) {

			// Forum link
			$forum_url = bbp_get_forum_permalink( $forum_id );
			if ( false !== $forum_url ) {
				$url = trailingslashit( $forum_url ) . 'feed';
				$url = user_trailingslashit( $url, 'single_feed' );
				$url = add_query_arg( array( 'type' => 'reply' ), $url );
			}

		// Unpretty permalinks
		} else {
			$url = home_url(
				add_query_arg(
					array(
						'type'                    => 'reply',
						'feed'                    => 'rss2',
						bbp_get_forum_post_type() => get_post_field( 'post_name', $forum_id )
					)
				)
			);
		}

		if ( '' !== $url ) {
			$link = '<a href="' . esc_url( $url ) . '" class="bbp-forum-rss-link replies"><span>' . esc_html__( 'Replies', 'bbpress' ) . '</span></a>';
		}
	}

	/**
	 * Filters the link for the forum replies feed.
	 *
	 * @since 2.0.0 bbPress (r3172)
	 *
	 * @param string $link The link for the forum replies feed.
	 * @param string $url URL.
	 * @param int $forum_id Forum ID.
	 */
	return apply_filters( 'bbp_get_forum_replies_feed_link', $link, $url, $forum_id );
}
