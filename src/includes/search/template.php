<?php

/**
 * bbPress Search Template Tags.
 *
 * @package bbPress
 * @subpackage TemplateTags
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Search Loop Functions *****************************************************/

/**
 * The main search loop. WordPress does the heavy lifting.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @param array<array-key, mixed> $args All the arguments supported by {@link WP_Query}.
 * @return bool Whether search results are available.
 */
function bbp_has_search_results( $args = array() ) {

	/** Defaults **************************************************************/

	$default_search_terms = bbp_get_search_terms();
	$default_post_types   = bbp_get_post_types();

	// Default query args
	$default = array(
		'post_type'           => $default_post_types,        // Forums, topics, and replies
		'posts_per_page'      => bbp_get_replies_per_page(), // This many
		'paged'               => bbp_get_paged(),            // On this page
		'orderby'             => 'date',                     // Sorted by date
		'order'               => 'DESC',                     // Most recent first
		'ignore_sticky_posts' => true,                       // Stickies not supported,

		// Conditionally prime the cache for last active posts
		'update_post_family_cache' => true
	);

	// Only set 's' if search terms exist
	// https://bbpress.trac.wordpress.org/ticket/2607
	if ( false !== $default_search_terms ) {
		$default['s'] = $default_search_terms;
	}

	// Default public statuses (topics coincidentally cover all post types)
	$post_statuses = bbp_get_public_topic_statuses();

	// Add support for private status
	if ( current_user_can( 'read_private_topics' ) ) {
		$post_statuses[] = bbp_get_private_status_id();
	}

	// Add support for hidden status
	if ( current_user_can( 'read_hidden_topics' ) ) {
		$post_statuses[] = bbp_get_hidden_status_id();
	}

	// Join post statuses together
	$default['post_status'] = $post_statuses;

	/** Setup *****************************************************************/

	// Parse arguments against default values
	$r = bbp_parse_args( $args, $default, 'has_search_results' );

	// Get bbPress
	$bbp = bbpress();

	// Only call the search query if 's' is not empty
	if ( ! empty( $r['s'] ) ) {
		$r['_bbp_public_topic_replies'] = true;
		$r['_bbp_search_private_topic_replies'] = true;
		$bbp->search_query = new WP_Query( $r );
	}

	// Maybe prime last active posts
	if ( ! empty( $r['update_post_family_cache'] ) && is_array( $bbp->search_query->posts ) ) {
		bbp_update_post_family_caches( $bbp->search_query->posts );
	}

	// Add pagination values to query object
	$bbp->search_query->posts_per_page = bbp_parse_int( $r['posts_per_page'] );
	$bbp->search_query->paged          = bbp_parse_int( $r['paged'] );

	// Never home, regardless of what parse_query says
	$bbp->search_query->is_home        = false;

	// Only add pagination is query returned results
	if ( ! empty( $bbp->search_query->found_posts ) && ! empty( $bbp->search_query->posts_per_page ) ) {

		// Total for pagination boundaries
		$total_pages = ( $bbp->search_query->posts_per_page === $bbp->search_query->found_posts )
			? 1
			: ceil( $bbp->search_query->found_posts / $bbp->search_query->posts_per_page );

		// Pagination settings with filter

		/**
		 * Filters the search results pagination arguments.
		 *
		 * @since 2.3.0 bbPress (r4579)
		 *
		 * @param array $args The search results pagination arguments.
		 */
		$bbp_search_pagination = apply_filters(
			'bbp_search_results_pagination',
			array(
				'base'    => bbp_get_search_pagination_base(),
				'total'   => $total_pages,
				'current' => $bbp->search_query->paged
			)
		);

		// Add pagination to query object
		$bbp->search_query->pagination_links = bbp_paginate_links( $bbp_search_pagination );
	}

	/**
	 * Filters whether search results are available.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param bool $value Whether search results are available.
	 * @param WP_Query $search_query Query object.
	 */
	return apply_filters( 'bbp_has_search_results', $bbp->search_query->have_posts(), $bbp->search_query );
}

/**
 * Whether there are more search results available in the loop.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return bool Whether another search result is available.
 */
function bbp_search_results() {

	// Put into variable to check against next
	$have_posts = bbpress()->search_query->have_posts();

	// Reset the post data when finished
	if ( empty( $have_posts ) ) {
		wp_reset_postdata();
	}

	return $have_posts;
}

/**
 * Loads up the current search result in the loop.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return void Sets up the current search result.
 */
function bbp_the_search_result() {
	bbpress()->search_query->the_post();

	// Reset each current (forum|topic|reply) id
	bbpress()->current_forum_id = bbp_get_forum_id();
	bbpress()->current_topic_id = bbp_get_topic_id();
	bbpress()->current_reply_id = bbp_get_reply_id();
}

/**
 * Output the search page title.
 *
 * @since 2.3.0 bbPress (r4579)
 * @return void
 */
function bbp_search_title() {
	echo bbp_get_search_title();
}

/**
 * Get the search page title.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return string Search page title.
 */
function bbp_get_search_title() {

	// Get search terms
	$search_terms = bbp_get_search_terms();

	// No search terms specified
	if ( empty( $search_terms ) ) {
		$title = esc_html__( 'Search', 'bbpress' );

	// Include search terms in title
	} else {
		/* translators: %s: Search query terms */
		$title = sprintf( esc_html__( "Search Results for '%s'", 'bbpress' ), esc_attr( $search_terms ) );
	}

	/**
	 * Filters the search page title.
	 *
	 * @since 2.4.0 bbPress (r4913)
	 *
	 * @param string $title Search page title.
	 * @param string|false $search_terms Search terms, or false if unavailable.
	 */
	return apply_filters( 'bbp_get_search_title', $title, $search_terms );
}

/**
 * Output the search url.
 *
 * @since 2.3.0 bbPress (r4579)
 * @return void
 */
function bbp_search_url() {
	echo esc_url( bbp_get_search_url() );
}

/**
 * Return the search url.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return string Search url.
 */
function bbp_get_search_url() {

	// Pretty permalinks
	if ( bbp_use_pretty_urls() ) {

		// Run through home_url()
		$url = bbp_get_root_url() . bbp_get_search_slug();
		$url = user_trailingslashit( $url );
		$url = home_url( $url );

	// Unpretty permalinks
	} else {
		$url = add_query_arg(
			array(
				bbp_get_search_rewrite_id() => ''
			),
			home_url( '/' )
		);
	}

	/**
	 * Filters the search url.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param string $url Search url.
	 */
	return apply_filters( 'bbp_get_search_url', $url );
}

/**
 * Output the search results url.
 *
 * @since 2.4.0 bbPress (r4928)
 * @return void
 */
function bbp_search_results_url() {
	echo esc_url( bbp_get_search_results_url() );
}

/**
 * Return the search url.
 *
 * @since 2.4.0 bbPress (r4928)
 *
 * @return string Search url.
 */
function bbp_get_search_results_url() {

	// Get the search terms
	$search_terms = bbp_get_search_terms();

	// Pretty permalinks
	if ( bbp_use_pretty_urls() ) {

		// Root search URL
		$url = bbp_get_root_url() . bbp_get_search_slug();

		// Append search terms
		if ( ! empty( $search_terms ) ) {
			$url = trailingslashit( $url ) . urlencode( $search_terms );
		}

		// Run through home_url()
		$url = user_trailingslashit( $url );
		$url = home_url( $url );

	// Unpretty permalinks
	} else {
		$url = add_query_arg(
			array(
				bbp_get_search_rewrite_id() => ( false !== $search_terms ) ? urlencode( $search_terms ) : ''
			),
			home_url( '/' )
		);
	}

	/**
	 * Filters the search url.
	 *
	 * @since 2.4.0 bbPress (r4928)
	 *
	 * @param string $url Search url.
	 */
	return apply_filters( 'bbp_get_search_results_url', $url );
}

/**
 * Output the search terms.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @param string $search_terms Optional. Search terms.
 * @return void
 */
function bbp_search_terms( $search_terms = '' ) {
	$search_terms = bbp_get_search_terms( $search_terms );
	if ( false !== $search_terms ) {
		echo esc_attr( $search_terms );
	}
}

/**
 * Output the search terms for one search form.
 *
 * @since 2.7.0 bbPress (r8763)
 *
 * @param string $query_arg Search query argument.
 * @return void
 */
function bbp_search_form_terms( $query_arg ) {
	$search_terms = bbp_get_search_form_terms( $query_arg );
	if ( false !== $search_terms ) {
		echo esc_attr( $search_terms );
	}
}

/**
 * Get the unescaped search terms for one search form.
 *
 * @since 2.7.0 bbPress (r8763)
 *
 * @param string $query_arg Search query argument.
 * @return string|false Sanitized search terms, or false when unavailable.
 */
function bbp_get_search_form_terms( $query_arg ) {
	$search_terms = bbp_sanitize_search_request( $query_arg );
	$search_terms = is_string( $search_terms ) ? $search_terms : false;

	// Preserve the filter used by the existing search form template function.
	$search_terms = apply_filters( 'bbp_get_search_terms', $search_terms, '' );

	return is_string( $search_terms ) ? $search_terms : false;
}

/**
 * Output the open attribute when a search form has terms.
 *
 * @since 2.7.0 bbPress (r8763)
 *
 * @param string $query_arg Search query argument.
 * @return void
 */
function bbp_search_form_open( $query_arg ) {
	echo esc_attr( bbp_get_search_form_open( $query_arg ) );
}

/**
 * Get the open attribute when a search form has terms.
 *
 * @since 2.7.0 bbPress (r8763)
 *
 * @param string $query_arg Search query argument.
 * @return string Leading space and open attribute, or an empty string.
 */
function bbp_get_search_form_open( $query_arg ) {
	return bbp_get_search_form_terms( $query_arg ) ? ' open' : '';
}

/**
 * Preserve the profile route when a GET search uses plain permalinks.
 *
 * @since 2.7.0 bbPress (r8763)
 *
 * @return void
 */
function bbp_search_form_profile_fields() {
	if ( bbp_use_pretty_urls() || ! bbp_is_single_user() ) {
		return;
	}

	$route_ids = array(
		bbp_get_user_rewrite_id(),
		bbp_get_user_topics_rewrite_id(),
		bbp_get_user_replies_rewrite_id(),
		bbp_get_user_favorites_rewrite_id(),
		bbp_get_user_subscriptions_rewrite_id(),
		bbp_get_user_engagements_rewrite_id()
	);

	// BuddyPress member tabs use their own query variables with plain URLs.
	if ( function_exists( 'bp_is_user' ) && bp_is_user() && ! empty( buddypress()->members->rewrite_ids ) ) {
		foreach ( buddypress()->members->rewrite_ids as $route_id ) {
			if ( is_string( $route_id ) && '' !== $route_id ) {
				$route_ids[] = $route_id;
			}
		}
	}

	foreach ( array_unique( $route_ids ) as $route_id ) {
		$value = get_query_var( $route_id );

		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			continue;
		}

		printf(
			'<input type="hidden" name="%s" value="%s" />',
			esc_attr( $route_id ),
			esc_attr( (string) $value )
		);
	}
}

/**
 * Get the search terms.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * If search terms are supplied, those are used. Otherwise check the
 * search rewrite id query var.
 *
 * @param string $passed_terms Optional. Search terms.
 * @return string|false Search terms on success, false on failure.
 */
function bbp_get_search_terms( $passed_terms = '' ) {

	// Sanitize terms if they were passed in
	if ( ! empty( $passed_terms ) ) {
		$search_terms = sanitize_title( $passed_terms );

	// Use query variable if not
	} else {

		// Global
		$search_terms = get_query_var( bbp_get_search_rewrite_id(), null );

		// Searching globally
		if ( ! is_null( $search_terms ) ) {
			$search_terms = wp_unslash( $search_terms );

		// Other searches
		} else {

			// Get known search type IDs
			$types = bbp_get_search_type_ids();

			// Filterable, so make sure types exist
			if ( ! empty( $types ) ) {

				// Loop through types
				foreach ( $types as $type ) {

					// Look for search terms
					$terms = bbp_sanitize_search_request( $type );

					// Skip if no terms
					if ( empty( $terms ) ) {
						continue;
					}

					// Set terms if not empty
					$search_terms = $terms;
				}
			}
		}
	}

	// Trim whitespace & decode if non-empty string, or set to false
	$search_terms = ! empty( $search_terms ) && is_string( $search_terms )
		? urldecode( trim( $search_terms ) )
		: false;

	/**
	 * Filters the search terms.
	 *
	 * @since 2.4.0 bbPress (r4912)
	 *
	 * @param string|false $search_terms Search terms on success, false on failure.
	 * @param string $passed_terms Search terms.
	 */
	$search_terms = apply_filters( 'bbp_get_search_terms', $search_terms, $passed_terms );
	return is_string( $search_terms ) ? $search_terms : false;
}

/** Pagination ****************************************************************/

/**
 * Return the base URL used inside of pagination links.
 *
 * @since 2.6.0 bbPress (r6680)
 *
 * @return string|false Pagination base, or false when its URL is invalid.
 */
function bbp_get_search_pagination_base() {

	// If pretty permalinks are enabled, make our pagination pretty
	if ( bbp_use_pretty_urls() ) {

		// User mentions
		if ( bbp_is_single_user_mentions() ) {
			$base = bbp_get_user_mentions_url( bbp_get_displayed_user_id() );

		// Any single post (for shortcodes)
		} elseif ( is_singular() ) {
			$base = get_permalink();

		// Default search location
		} else {
			$base = bbp_get_search_results_url();
		}

		// Add pagination base
		$base = bbp_validate_url( $base );
		if ( false !== $base ) {
			$base = trailingslashit( $base ) . user_trailingslashit( bbp_get_paged_slug() . '/%#%/' );
		}

	// Unpretty permalinks
	} else {
		$base = add_query_arg( 'paged', '%#%' );
	}

	/**
	 * Filters the base URL used inside of pagination links.
	 *
	 * @since 2.6.0 bbPress (r6680)
	 *
	 * @param string|false $base Pagination base, or false when its URL is invalid.
	 */
	return apply_filters( 'bbp_get_search_pagination_base', $base );
}

/**
 * Output the search result pagination count.
 *
 * @since 2.3.0 bbPress (r4579)
 * @return void
 */
function bbp_search_pagination_count() {
	echo bbp_get_search_pagination_count();
}

/**
 * Return the search results pagination count.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return string Search pagination count.
 */
function bbp_get_search_pagination_count() {
	$bbp = bbpress();

	// Define local variable(s)
	$retstr = '';

	// Set pagination values
	$total_int = intval( $bbp->search_query->found_posts    );
	$ppp_int   = intval( $bbp->search_query->posts_per_page );
	$start_int = intval( ( $bbp->search_query->paged - 1 ) * $ppp_int ) + 1;
	$to_int    = intval( ( $start_int + ( $ppp_int - 1 ) > $total_int )
			? $total_int
			: $start_int + ( $ppp_int - 1 )
	);

	// Format numbers for display
	$total_num = bbp_number_format( $total_int );
	$from_num  = bbp_number_format( $start_int );
	$to_num    = bbp_number_format( $to_int    );

	// Single page of results
	if ( empty( $to_num ) ) {
		$retstr = sprintf(
			/* translators: %1$s: Number of results */
			_n( 'Viewing %1$s result', 'Viewing %1$s results', $total_int, 'bbpress' ),
			$total_num
		);

	// Several pages of results
	} else {
		$retstr = sprintf(
			/* translators: 1: Number of results being viewed, 2: First result number, 3: Last result number, 4: Total results */
			_n(
				'Viewing %1$s result - %2$s through %3$s (of %4$s total)',
				'Viewing %1$s results - %2$s through %3$s (of %4$s total)',
				$bbp->search_query->post_count,
				'bbpress'
			),
			$bbp->search_query->post_count,
			$from_num,
			$to_num,
			$total_num
		);

	}

	/**
	 * Filters the search results pagination count.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param string $value Search pagination count.
	 */
	return apply_filters( 'bbp_get_search_pagination_count', esc_html( $retstr ) );
}

/**
 * Output search pagination links.
 *
 * @since 2.3.0 bbPress (r4579)
 * @return void
 */
function bbp_search_pagination_links() {
	$pagination_html = bbp_parse_string( bbp_get_search_pagination_links() );
	echo $pagination_html;
}

/**
 * Return search pagination links.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return mixed Search pagination links, or false when unavailable.
 */
function bbp_get_search_pagination_links() {
	$bbp = bbpress();

	if ( ! isset( $bbp->search_query->pagination_links ) || empty( $bbp->search_query->pagination_links ) ) {
		return false;
	}

	/**
	 * Filters the search pagination links.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param mixed $pagination_links Search pagination HTML or a list of links.
	 */
	return apply_filters( 'bbp_get_search_pagination_links', $bbp->search_query->pagination_links );
}
