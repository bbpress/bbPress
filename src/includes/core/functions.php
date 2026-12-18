<?php

/**
 * bbPress Core Functions.
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Versions ******************************************************************/

/**
 * Output the bbPress version.
 *
 * @since 2.0.0 bbPress (r3468)
 *
 * @return void
 */
function bbp_version() {
	echo bbp_get_version();
}

/**
 * Return the bbPress version.
 *
 * @since 2.0.0 bbPress (r3468)
 *
 * @return string The bbPress version.
 */
function bbp_get_version() {
	return bbpress()->version;
}

/**
 * Output the bbPress asset version.
 *
 * @since 2.6.7 bbPress (r7190)
 *
 * @return void
 */
function bbp_asset_version() {
	echo bbp_get_asset_version();
}

/**
 * Return the bbPress asset version.
 *
 * @since 2.6.7 bbPress (r7190)
 *
 * @return string The bbPress asset version.
 */
function bbp_get_asset_version() {
	return bbp_doing_script_debug()
		? (string) time()
		: bbp_get_version();
}

/**
 * Output the bbPress database version.
 *
 * @since 2.0.0 bbPress (r3468)
 *
 * @return void
 */
function bbp_db_version() {
	echo bbp_get_db_version();
}

/**
 * Return the bbPress database version.
 *
 * @since 2.0.0 bbPress (r3468)
 *
 * @return string The bbPress version.
 */
function bbp_get_db_version() {
	return bbpress()->db_version;
}

/**
 * Output the bbPress database version directly from the database.
 *
 * @since 2.1.0 bbPress (r3764)
 *
 * @return void
 */
function bbp_db_version_raw() {
	echo bbp_get_db_version_raw();
}

/**
 * Return the bbPress database version directly from the database.
 *
 * @since 2.1.0 bbPress (r3764)
 *
 * @return string The current bbPress version.
 */
function bbp_get_db_version_raw() {
	$version = get_option( '_bbp_db_version', '' );

	return is_scalar( $version ) ? (string) $version : '';
}

/** Post Meta *****************************************************************/

/**
 * Update the forum meta ID of a post.
 *
 * @since 2.0.0 bbPress (r3181)
 *
 * @param int $post_id  The post to update.
 * @param int|string $forum_id The forum ID.
 * @return int Filtered forum ID passed to the post meta update.
 */
function bbp_update_forum_id( $post_id = 0, $forum_id = 0 ) {

	// Allow the forum ID to be updated 'just in time' before save

	/**
	 * Filters the forum ID stored in post metadata.
	 *
	 * @since 2.0.0 bbPress (r3179)
	 *
	 * @param int|string $forum_id The forum ID stored in post metadata.
	 * @param int $post_id Post id.
	 */
	$forum_id = (int) apply_filters( 'bbp_update_forum_id', $forum_id, $post_id );

	// Update the post meta forum ID
	update_post_meta( $post_id, '_bbp_forum_id', $forum_id );

	return $forum_id;
}

/**
 * Update the topic meta ID of a post.
 *
 * @since 2.0.0 bbPress (r3181)
 *
 * @param int $post_id  The post to update.
 * @param int $topic_id The topic id.
 * @return int Filtered topic ID passed to the post meta update.
 */
function bbp_update_topic_id( $post_id = 0, $topic_id = 0 ) {

	// Allow the topic ID to be updated 'just in time' before save

	/**
	 * Filters the topic ID stored in post metadata.
	 *
	 * @since 2.0.0 bbPress (r3179)
	 *
	 * @param int $topic_id The topic ID stored in post metadata.
	 * @param int $post_id Post id.
	 */
	$topic_id = (int) apply_filters( 'bbp_update_topic_id', $topic_id, $post_id );

	// Update the post meta topic ID
	update_post_meta( $post_id, '_bbp_topic_id', $topic_id );

	return $topic_id;
}

/**
 * Update the reply meta ID of a post.
 *
 * @since 2.0.0 bbPress (r3181)
 *
 * @param int $post_id  The post to update.
 * @param int $reply_id The reply id.
 * @return int Filtered reply ID passed to the post meta update.
 */
function bbp_update_reply_id( $post_id = 0, $reply_id = 0 ) {

	// Allow the reply ID to be updated 'just in time' before save

	/**
	 * Filters the reply ID stored in post metadata.
	 *
	 * @since 2.0.0 bbPress (r3181)
	 *
	 * @param int $reply_id The reply ID stored in post metadata.
	 * @param int $post_id Post id.
	 */
	$reply_id = (int) apply_filters( 'bbp_update_reply_id', $reply_id, $post_id );

	// Update the post meta reply ID
	update_post_meta( $post_id, '_bbp_reply_id', $reply_id );

	return $reply_id;
}

/**
 * Update the reply-to meta ID of a post.
 *
 * @since 2.6.0 bbPress (r5736)
 *
 * @param int $post_id  The post to update.
 * @param int $reply_id The reply id.
 * @return int Filtered reply-to ID passed to the post meta update.
 */
function bbp_update_reply_to_id( $post_id = 0, $reply_id = 0 ) {

	// Allow the reply ID to be updated 'just in time' before save

	/**
	 * Filters the parent reply ID stored in post metadata.
	 *
	 * @since 2.6.0 bbPress (r5736)
	 *
	 * @param int $reply_id The parent reply ID stored in post metadata.
	 * @param int $post_id Post id.
	 */
	$reply_id = (int) apply_filters( 'bbp_update_reply_to_id', $reply_id, $post_id );

	// Update the post meta reply ID
	update_post_meta( $post_id, '_bbp_reply_to', $reply_id );

	return $reply_id;
}

/** Views *********************************************************************/

/**
 * Get the registered views.
 *
 * Does nothing much other than return the {@link $bbp->views} variable.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @return array<string, array{title: string, query: array<array-key, mixed>, feed: bool}> Views.
 */
function bbp_get_views() {
	return bbpress()->views;
}

/**
 * Register a bbPress view.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @param string $view View name.
 * @param string $title View title.
 * @param mixed  $query_args {@link bbp_has_topics()} arguments.
 * @param bool   $feed Have a feed for the view? Defaults to true.
 * @param string $capability Capability that the current user must have.
 *
 * @return array{title: string, query: array<array-key, mixed>, feed: bool}|false Registered view, or false if registration fails.
 */
function bbp_register_view( $view, $title, $query_args = '', $feed = true, $capability = '' ) {

	// Bail if user does not have capability
	if ( ! empty( $capability ) && ! current_user_can( $capability ) ) {
		return false;
	}

	$bbp   = bbpress();
	$view  = sanitize_title( $view );
	$title = esc_html( $title );

	if ( empty( $view ) || empty( $title ) ) {
		return false;
	}

	$query_args = bbp_parse_args( $query_args, '', 'register_view' );

	// Set show_stickies to false if it wasn't supplied
	if ( ! isset( $query_args['show_stickies'] ) ) {
		$query_args['show_stickies'] = false;
	}

	$bbp->views[ $view ] = array(
		'title'  => $title,
		'query'  => $query_args,
		'feed'   => $feed
	);

	return $bbp->views[ $view ];
}

/**
 * Deregister a bbPress view.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @param string $view View name.
 *
 * @return bool False if the view doesn't exist, true on success.
 */
function bbp_deregister_view( $view ) {
	$bbp  = bbpress();
	$view = sanitize_title( $view );

	if ( ! isset( $bbp->views[ $view ] ) ) {
		return false;
	}

	unset( $bbp->views[ $view ] );

	return true;
}

/**
 * Run the query of a topic-view.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @param string $view Optional. View id.
 * @param mixed  $new_args New arguments. See {@link bbp_has_topics()}.
 *
 * @return bool False if the view doesn't exist, otherwise if topics are there.
 */
function bbp_view_query( $view = '', $new_args = '' ) {

	// Get view, or bail
	$view = bbp_get_view_id( $view );
	if ( empty( $view ) ) {
		return false;
	}

	$query_args = bbp_get_view_query_args( $view );
	$views      = bbp_get_views();
	if ( ! isset( $views[ $view ] ) && empty( $query_args ) ) {
		return false;
	}

	if ( ! empty( $new_args ) ) {
		$new_args   = bbp_parse_args( $new_args, '', 'view_query' );
		$query_args = array_merge( $query_args, $new_args );
	}

	return bbp_has_topics( $query_args );
}

/**
 * Return the query arguments of a topic-view.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @param string $view View name.
 *
 * @return array<array-key, mixed> Query arguments.
 */
function bbp_get_view_query_args( $view = '' ) {
	$bbp    = bbpress();
	$view   = bbp_get_view_id( $view );
	$retval = ! empty( $view ) && ! empty( $bbp->views[ $view ] )
		? $bbp->views[ $view ]['query']
		: array();

	/**
	 * Filters the query arguments of a topic-view.
	 *
	 * @since 2.1.0 bbPress (r3702)
	 *
	 * @param array<array-key, mixed> $retval Query arguments.
	 * @param string $view View name.
	 */
	return (array) apply_filters( 'bbp_get_view_query_args', $retval, $view );
}

/** Errors ********************************************************************/

/**
 * Adds an error message to later be output in the theme.
 *
 * @since 2.0.0 bbPress (r3382)
 *
 * @see WP_Error()
 *
 * @param string $code Unique code for the error message.
 * @param string $message Translated error message.
 * @param mixed  $data Any additional data passed with the error message.
 * @return void
 */
function bbp_add_error( $code = '', $message = '', $data = '' ) {
	bbpress()->errors->add( $code, $message, $data );
}

/**
 * Check if error messages exist in queue.
 *
 * The error queue and filters can change between calls.
 *
 * @since 2.0.0 bbPress (r3382)
 *
 * @see WP_Error()
 * @return bool Whether errors are queued.
 *
 * @phpstan-impure
 */
function bbp_has_errors() {
	$has_errors = bbpress()->errors->get_error_codes()
		? true
		: false;

	/**
	 * Filters whether bbPress has queued errors.
	 *
	 * @since 2.0.0 bbPress (r3382)
	 *
	 * @param bool $has_errors Whether bbPress has queued errors.
	 * @param WP_Error $errors bbPress error collection.
	 */
	return (bool) apply_filters( 'bbp_has_errors', $has_errors, bbpress()->errors );
}

/** Mentions ******************************************************************/

/**
 * Set the pattern used for matching usernames for mentions.
 *
 * Moved into its own function to allow filtering of the regex pattern
 * anywhere mentions might be used.
 *
 * @since 2.4.0 bbPress (r4998)
 * @deprecated 2.6.0 bbp_make_clickable()
 *
 * @return string Pattern to match usernames with.
 */
function bbp_find_mentions_pattern() {

	/**
	 * Filters the regular expression used to find mentions.
	 *
	 * @since 2.4.0 bbPress (r4998)
	 *
	 * @param string $value Pattern to match usernames with.
	 */
	return apply_filters( 'bbp_find_mentions_pattern', '/[@]+([A-Za-z0-9-_\.@]+)\b/' );
}

/**
 * Searches through the content to locate usernames, designated by an @ sign.
 *
 * @since 2.2.0 bbPress (r4323)
 * @deprecated 2.6.0 bbp_make_clickable()
 *
 * @param string $content The content.
 *
 * @return array<array-key, string>|false Usernames found, or false when there are no matches.
 */
function bbp_find_mentions( $content = '' ) {
	$pattern   = bbp_find_mentions_pattern();
	preg_match_all( $pattern, $content, $usernames );
	$usernames = array_unique( array_filter( $usernames[1] ) );

	// Bail if no usernames
	if ( empty( $usernames ) ) {
		$usernames = false;
	}

	/**
	 * Filters the mentioned usernames found in content.
	 *
	 * @since 2.4.0 bbPress (r4998)
	 *
	 * @param array<array-key, string>|false $usernames Usernames found, or false when there are no matches.
	 * @param string $pattern Mention matching pattern.
	 * @param string $content The content.
	 */
	return apply_filters( 'bbp_find_mentions', $usernames, $pattern, $content );
}

/**
 * Finds and links @-mentioned users in the content.
 *
 * @since 2.2.0 bbPress (r4323)
 * @deprecated 2.6.0 bbp_make_clickable()
 *
 * @param string $content Content to link mentions in.
 * @return string Content filtered for mentions.
 */
function bbp_mention_filter( $content = '' ) {

	// Get Usernames and bail if none exist
	$usernames = bbp_find_mentions( $content );
	if ( empty( $usernames ) ) {
		return $content;
	}

	// Loop through usernames and link to profiles
	foreach ( (array) $usernames as $username ) {

		// Skip if username does not exist or user is not active
		$user = get_user_by( 'slug', $username );
		if ( empty( $user->ID ) || bbp_is_user_inactive( $user->ID ) ) {
			continue;
		}

		// Link
		$profile_url = bbp_validate_url( bbp_get_user_profile_url( $user->ID ) );
		if ( false === $profile_url ) {
			continue;
		}
		$profile_link = sprintf( '<a href="%1$s">@%2$s</a>', esc_url( $profile_url ), esc_html( $username ) );
		$no_followed  = bbp_rel_nofollow( $profile_link );
		$pattern      = "/(@{$username}\b)/";

		// Replace name in content
		$content = preg_replace( $pattern, $no_followed, $content ) ?? $content;
	}

	// Return modified content
	return $content;
}

/** Post Statuses *************************************************************/

/**
 * Return the public post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_public_status_id() {
	return bbpress()->public_status_id;
}

/**
 * Return the pending post status ID.
 *
 * @since 2.1.0 bbPress (r3581)
 *
 * @return string
 */
function bbp_get_pending_status_id() {
	return bbpress()->pending_status_id;
}

/**
 * Return the private post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_private_status_id() {
	return bbpress()->private_status_id;
}

/**
 * Return the hidden post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_hidden_status_id() {
	return bbpress()->hidden_status_id;
}

/**
 * Return the closed post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_closed_status_id() {
	return bbpress()->closed_status_id;
}

/**
 * Return the spam post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_spam_status_id() {
	return bbpress()->spam_status_id;
}

/**
 * Return the trash post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_trash_status_id() {
	return bbpress()->trash_status_id;
}

/**
 * Return the orphan post status ID.
 *
 * @since 2.0.0 bbPress (r3505)
 *
 * @return string
 */
function bbp_get_orphan_status_id() {
	return bbpress()->orphan_status_id;
}

/** Rewrite IDs ***************************************************************/

/**
 * Return the unique ID for user profile rewrite rules.
 *
 * @since 2.1.0 bbPress (r3762)
 *
 * @return string
 */
function bbp_get_user_rewrite_id() {
	return bbpress()->user_id;
}

/**
 * Return the unique ID for all edit rewrite rules (forum|topic|reply|tag|user)
 *
 * @since 2.1.0 bbPress (r3762)
 *
 * @return string
 */
function bbp_get_edit_rewrite_id() {
	return bbpress()->edit_id;
}

/**
 * Return the unique ID for all search rewrite rules.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return string
 */
function bbp_get_search_rewrite_id() {
	return bbpress()->search_id;
}

/**
 * Return the unique ID for user topics rewrite rules.
 *
 * @since 2.2.0 bbPress (r4321)
 *
 * @return string
 */
function bbp_get_user_topics_rewrite_id() {
	return bbpress()->tops_id;
}

/**
 * Return the unique ID for user replies rewrite rules.
 *
 * @since 2.2.0 bbPress (r4321)
 *
 * @return string
 */
function bbp_get_user_replies_rewrite_id() {
	return bbpress()->reps_id;
}

/**
 * Return the unique ID for user favorites rewrite rules.
 *
 * @since 2.2.0 bbPress (r4189)
 *
 * @return string
 */
function bbp_get_user_favorites_rewrite_id() {
	return bbpress()->favs_id;
}

/**
 * Return the unique ID for user subscriptions rewrite rules.
 *
 * @since 2.2.0 bbPress (r4189)
 *
 * @return string
 */
function bbp_get_user_subscriptions_rewrite_id() {
	return bbpress()->subs_id;
}

/**
 * Return the unique ID for user engagement rewrite rules.
 *
 * @since 2.6.0 bbPress (r6320)
 *
 * @return string
 */
function bbp_get_user_engagements_rewrite_id() {
	return bbpress()->engagements_id;
}

/**
 * Return the user mentions rewrite ID.
 *
 * @since 2.7.0 bbPress (r8264)
 *
 * @return string
 */
function bbp_get_user_mentions_rewrite_id() {
	return bbpress()->mentions_id;
}

/**
 * Return the unique ID for topic view rewrite rules.
 *
 * @since 2.1.0 bbPress (r3762)
 *
 * @return string
 */
function bbp_get_view_rewrite_id() {
	return bbpress()->view_id;
}

/**
 * Return the unique ID for the shared subscriptions link in subscription emails.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return string
 */
function bbp_get_mail_subscriptions_rewrite_id() {
	return bbpress()->mail_subs_id;
}

/**
 * Return the unique ID for the unsubscribe link in subscription emails.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return string
 */
function bbp_get_mail_unsubscribe_rewrite_id() {
	return bbpress()->mail_unsub_id;
}

/**
 * Return the email unsubscribe rewrite ID for existing callers.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @return string
 */
function bbp_get_subscription_unsubscribe_rewrite_id() {
	return bbp_get_mail_unsubscribe_rewrite_id();
}

/** Rewrite Extras ************************************************************/

/**
 * Get the id used for paginated requests.
 *
 * @since 2.4.0 bbPress (r4927)
 *
 * @return string
 */
function bbp_get_paged_rewrite_id() {
	return bbpress()->paged_id;
}

/**
 * Match a subscription path with or without an index.php prefix.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $slug Subscription route slug.
 * @return string
 */
function bbp_get_mail_rewrite_rule( $slug ) {
	$root   = bbp_get_root_url();
	$prefix = '' !== $root ? '(?:' . preg_quote( $root, '#' ) . ')?' : '';

	return $prefix . preg_quote( $slug, '#' ) . '/?$';
}

/**
 * Delete a blogs rewrite rules, so that they are automatically rebuilt on
 * the subsequent page load.
 *
 * @since 2.2.0 bbPress (r4198)
 *
 * @return void
 */
function bbp_delete_rewrite_rules() {
	delete_option( 'rewrite_rules' );
}

/**
 * Refresh stored rewrite rules when required bbPress rules are missing or stale.
 *
 * WordPress rebuilds an absent rules option automatically. Check saved rules
 * only when pretty permalinks are active and rules have already been stored.
 * Add future rules that need a refresh to the list below.
 *
 * @since 2.7.0 bbPress (r8529)
 *
 * @return void
 */
function bbp_maybe_flush_rewrite_rules() {
	$rewrite = bbp_rewrite();
	if ( ! ( $rewrite instanceof WP_Rewrite ) || ! $rewrite->using_permalinks() ) {
		return;
	}

	$stored_rules = get_option( 'rewrite_rules' );
	if ( ! is_array( $stored_rules ) || empty( $stored_rules ) ) {
		return;
	}

	$required_rules = array(
		bbp_get_mail_rewrite_rule( bbp_get_mail_subscriptions_slug() ),
		bbp_get_mail_rewrite_rule( bbp_get_mail_unsubscribe_slug() ),
		bbp_get_user_slug() . '/([^/]+)/' . bbp_get_topic_archive_slug() . '/feed/?$',
		bbp_get_user_slug() . '/([^/]+)/' . bbp_get_reply_archive_slug() . '/feed/?$'
	);

	foreach ( $required_rules as $regex ) {
		// Compare with the rule registered on this request, including its target.
		if ( isset( $rewrite->extra_rules_top[ $regex ] ) && ( ! isset( $stored_rules[ $regex ] ) || $stored_rules[ $regex ] !== $rewrite->extra_rules_top[ $regex ] ) ) {
			bbp_delete_rewrite_rules();
			return;
		}
	}
}

/** Requests ******************************************************************/

/**
 * Return the sanitized action for the current POST request.
 *
 * @since 2.6.20 bbPress (r7969)
 *
 * @return string
 */
function bbp_get_post_action() {
	return ! empty( $_POST['action'] ) && is_string( $_POST['action'] )
		? sanitize_key( $_POST['action'] )
		: '';
}

/**
 * Return true|false if this is a POST request for one of the given actions.
 *
 * @since 2.6.20 bbPress (r7969)
 *
 * @param string|array<int, string> $action Action or actions to check.
 * @return bool
 */
function bbp_is_post_action( $action = '' ) {
	$post_action = bbp_get_post_action();

	return ! empty( $post_action ) && bbp_is_post_request() && in_array( $post_action, (array) $action, true );
}

/**
 * Return true|false if this is a POST request.
 *
 * @since 2.3.0 bbPress (r4791)
 *
 * @return bool
 */
function bbp_is_post_request() {
	return isset( $_SERVER['REQUEST_METHOD'] )
		&& is_string( $_SERVER['REQUEST_METHOD'] )
		&& ( 'POST' === strtoupper( $_SERVER['REQUEST_METHOD'] ) );
}

/**
 * Return true|false if this is a GET request.
 *
 * @since 2.3.0 bbPress (r4791)
 *
 * @return bool
 */
function bbp_is_get_request() {
	return isset( $_SERVER['REQUEST_METHOD'] )
		&& is_string( $_SERVER['REQUEST_METHOD'] )
		&& ( 'GET' === strtoupper( $_SERVER['REQUEST_METHOD'] ) );
}

/**
 * Return true|false if the GET action matches one of the given actions.
 *
 * @since 2.6.20 bbPress (r7985)
 *
 * @param string|array<int, string> $action Action or actions to check.
 * @return bool
 */
function bbp_is_get_action( $action = '' ) {
	$get_action = ! empty( $_GET['action'] ) && is_string( $_GET['action'] )
		? sanitize_key( $_GET['action'] )
		: '';

	return ! empty( $get_action ) && in_array( $get_action, (array) $action, true );
}

/** Redirection ***************************************************************/

/**
 * Perform a safe, local redirect somewhere inside the current site.
 *
 * On some setups, passing the value of wp_get_referer() may result in an empty
 * value for $location, which results in an error on redirection. If $location
 * is empty, we can safely redirect back to the forum root. This might change
 * in a future version, possibly to the site root.
 *
 * @since 2.6.0 bbPress (r5658)
 *
 * @see  bbp_redirect_to_field()
 *
 * @param mixed $location The URL to redirect the user to, or false to use the forum root.
 * @param int    $status   Optional. The numeric code to give in the redirect
 *                         headers. Default: 302.
 * @return never This function redirects and exits.
 */
function bbp_redirect( $location = '', $status = 302 ) {

	// Prevent errors from empty $location
	if ( ! is_string( $location ) || empty( $location ) ) {
		$location = bbp_get_forums_url();
	}

	// Setup the safe redirect
	wp_safe_redirect( $location, $status );

	// Exit so the redirect takes place immediately
	exit();
}

/** Global Helpers ************************************************************/

/**
 * Return if debugging scripts or not.
 *
 * @since 2.6.7 bbPress (r7190)
 *
 * @return bool True if debugging scripts. False if not debugging scripts.
 */
function bbp_doing_script_debug() {
	return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;
}

/**
 * Return if auto-saving or not.
 *
 * @since 2.6.7 bbPress (r7190)
 *
 * @return bool True if mid auto-save. False if not mid auto-save.
 */
function bbp_doing_autosave() {
	return defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE;
}
