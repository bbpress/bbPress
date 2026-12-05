<?php

/**
 * bbPress User Options.
 *
 * @package bbPress
 * @subpackage UserOptions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Get the default user options and their values.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @return array<string, mixed> Filtered user option names and values.
 */
function bbp_get_default_user_options() {

	/**
	 * Filters the default user options and their values.
	 *
	 * @since 2.1.0 bbPress (r3911)
	 *
	 * @param array<string, mixed> $value Filtered user option names and values.
	 */
	return (array) apply_filters(
		'bbp_get_default_user_options',
		array(
			'_bbp_last_posted' => '0', // For checking flooding
			'_bbp_topic_count' => '0', // Total topics per site
			'_bbp_reply_count' => '0'  // Total replies per site
		)
	);
}

/**
 * Add default user options.
 *
 * This is destructive, so existing bbPress user options will be overridden.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param int $user_id User ID. Defaults to the user in the current bbPress context.
 * @return void
 */
function bbp_add_user_options( $user_id = 0 ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return;
	}

	// Add default options
	foreach ( bbp_get_default_user_options() as $key => $value ) {
		update_user_option( $user_id, $key, $value );
	}

	// Allow previously activated plugins to append their own user options.
	/**
	 * Fires after a user options is added.
	 *
	 * @since 2.1.0 bbPress (r3911)
	 *
	 * @param int $user_id The user ID.
	 */
	do_action( 'bbp_add_user_options', $user_id );
}

/**
 * Delete default user options.
 *
 * Hooked to bbp_uninstall, it is only called once when bbPress is uninstalled.
 * This is destructive, so existing bbPress user options will be destroyed.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param int $user_id User ID. Defaults to the user in the current bbPress context.
 * @return void
 */
function bbp_delete_user_options( $user_id = 0 ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return;
	}

	// Add default options
	foreach ( array_keys( bbp_get_default_user_options() ) as $key ) {
		delete_user_option( $user_id, $key );
	}

	// Allow previously activated plugins to append their own options.
	/**
	 * Fires after bbPress deletes user options.
	 *
	 * @since 2.1.0 bbPress (r3911)
	 *
	 * @param int $user_id The user ID.
	 */
	do_action( 'bbp_delete_user_options', $user_id );
}

/**
 * Add filters to each bbPress option and allow them to be overloaded from
 * inside the $bbp->options array.
 *
 * @since 2.1.0 bbPress (r3911)
 * @return void
 */
function bbp_setup_user_option_filters() {

	// Add filters to each bbPress option
	foreach ( array_keys( bbp_get_default_user_options() ) as $key ) {
		add_filter( 'get_user_option_' . $key, 'bbp_filter_get_user_option', 10, 3 );
	}

	// Allow previously activated plugins to append their own options.
	/**
	 * Fires when bbPress sets up user option filters.
	 *
	 * @since 2.1.0 bbPress (r3911)
	 */
	do_action( 'bbp_setup_user_option_filters' );
}

/**
 * Filter default options and allow them to be overloaded from inside the
 * $bbp->user_options array.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param mixed       $value  Current option value. Defaults to false.
 * @param string      $option Option name.
 * @param WP_User|int $user   User whose option is being retrieved.
 * @return mixed False if not overloaded, option value if set.
 */
function bbp_filter_get_user_option( $value = false, $option = '', $user = 0 ) {
	$bbp = bbpress();

	// Check the options global for preset value
	if ( isset( $user->ID ) && isset( $bbp->user_options[ $user->ID ] ) && ! empty( $bbp->user_options[ $user->ID ][ $option ] ) ) {
		$value = $bbp->user_options[ $user->ID ][ $option ];
	}

	// Always return a value, even if false
	return $value;
}

/** Post Counts ***************************************************************/

/**
 * Update the topic count for a user.
 *
 * @since 2.6.0 bbPress (r5309)
 * @since 2.6.17 bbPress (r7467) Support atomic count differences.
 *
 * @param int       $user_id    User ID.
 * @param mixed     $count      New topic count.
 * @param int|false $difference Optional. Difference from the previous count.
 * @return int|bool User option ID when added, true when updated, false on failure or no change.
 */
function bbp_update_user_topic_count( $user_id = 0, $count = false, $difference = false ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	// Just in time filtering of the user's topic count
	$unfiltered_count = $count;

	/**
	 * Filters the user topic count before updating it.
	 *
	 * @since 2.6.0 bbPress (r5309)
	 *
	 * @param mixed $count The user topic count before updating it.
	 * @param int $user_id User id.
	 */
	$count = apply_filters( 'bbp_update_user_topic_count', $count, $user_id );

	// Bail if no count was passed
	if ( false === $count ) {
		return false;
	}

	// Atomically bump an unfiltered user option
	if ( ( false !== $difference ) && ( $count === $unfiltered_count ) ) {
		$default  = bbp_parse_int( $unfiltered_count ) - $difference;
		$meta_key = bbp_db()->get_blog_prefix() . '_bbp_topic_count';
		$result   = bbp_bump_count_meta( 'user', $user_id, $meta_key, $difference, $default );

		return $result;
	}

	// Return the updated user option
	return update_user_option( $user_id, '_bbp_topic_count', $count );
}

/**
 * Update the reply count for a user.
 *
 * @since 2.6.0 bbPress (r5309)
 * @since 2.6.17 bbPress (r7467) Support atomic count differences.
 *
 * @param int       $user_id    User ID.
 * @param mixed     $count      New reply count.
 * @param int|false $difference Optional. Difference from the previous count.
 * @return int|bool User option ID when added, true when updated, false on failure or no change.
 */
function bbp_update_user_reply_count( $user_id = 0, $count = false, $difference = false ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	// Just in time filtering of the user's reply count
	$unfiltered_count = $count;

	/**
	 * Filters the user reply count before updating it.
	 *
	 * @since 2.6.0 bbPress (r5309)
	 *
	 * @param mixed $count The user reply count before updating it.
	 * @param int $user_id User id.
	 */
	$count = apply_filters( 'bbp_update_user_reply_count', $count, $user_id );

	// Bail if no count was passed
	if ( false === $count ) {
		return false;
	}

	// Atomically bump an unfiltered user option
	if ( ( false !== $difference ) && ( $count === $unfiltered_count ) ) {
		$default  = bbp_parse_int( $unfiltered_count ) - $difference;
		$meta_key = bbp_db()->get_blog_prefix() . '_bbp_reply_count';
		$result   = bbp_bump_count_meta( 'user', $user_id, $meta_key, $difference, $default );

		return $result;
	}

	// Return the updated user option
	return update_user_option( $user_id, '_bbp_reply_count', $count );
}

/**
 * Output a user's topic count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return void
 */
function bbp_user_topic_count( $user_id = 0, $integer = false ) {
	echo esc_html( bbp_get_user_topic_count( $user_id, $integer ) );
}

/**
 * Return a user's topic count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return int|string|false User topic count, or false when unavailable.
 */
function bbp_get_user_topic_count( $user_id = 0, $integer = false ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	$count  = get_user_option( '_bbp_topic_count', $user_id );
	$filter = ( true === $integer )
		? 'bbp_get_user_topic_count_int'
		: 'bbp_get_user_topic_count';

	/**
	 * Filters a user's topic count.
	 *
	 * The hook name is `bbp_get_user_topic_count_int` for integer output and
	 * `bbp_get_user_topic_count` for formatted output.
	 *
	 * @since 2.1.0 bbPress (r3632)
	 * @since 2.2.0 bbPress (r4258) Added the integer topic-count filter.
	 *
	 * @param mixed $count User topic count, or false when unavailable.
	 * @param int $user_id User ID.
	 */
	$count = apply_filters( $filter, $count, $user_id );

	return bbp_parse_count( $count );
}

/**
 * Output a user's reply count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return void
 */
function bbp_user_reply_count( $user_id = 0, $integer = false ) {
	echo esc_html( bbp_get_user_reply_count( $user_id, $integer ) );
}

/**
 * Return a user's reply count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return int|string|false User reply count, or false when unavailable.
 */
function bbp_get_user_reply_count( $user_id = 0, $integer = false ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	$count  = get_user_option( '_bbp_reply_count', $user_id );
	$filter = ( true === $integer )
		? 'bbp_get_user_reply_count_int'
		: 'bbp_get_user_reply_count';

	/**
	 * Filters a user's reply count.
	 *
	 * The hook name is `bbp_get_user_reply_count_int` for integer output and
	 * `bbp_get_user_reply_count` for formatted output.
	 *
	 * @since 2.1.0 bbPress (r3632)
	 * @since 2.6.0 bbPress (r5309) Added the integer-count filter.
	 *
	 * @param mixed $count Unformatted count, or a formatted count after filtering.
	 * @param int $user_id User id.
	 */
	$count = apply_filters( $filter, $count, $user_id );

	return bbp_parse_count( $count );
}

/**
 * Output a user's total post count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return void
 */
function bbp_user_post_count( $user_id = 0, $integer = false ) {
	echo esc_html( bbp_get_user_post_count( $user_id, $integer ) );
}

/**
 * Return a user's total post count.
 *
 * @since 2.1.0 bbPress (r3632)
 *
 * @param int     $user_id User ID.
 * @param boolean $integer Optional. Whether or not to format the result.
 *
 * @return int|string|false User post count, or false when unavailable.
 */
function bbp_get_user_post_count( $user_id = 0, $integer = false ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	$topics  = bbp_get_user_topic_count( $user_id, true );
	$replies = bbp_get_user_reply_count( $user_id, true );
	$count   = (int) $topics + (int) $replies;
	$filter  = ( true === $integer )
		? 'bbp_get_user_post_count_int'
		: 'bbp_get_user_post_count';

	/**
	 * Filters a user's total post count.
	 *
	 * The hook name is `bbp_get_user_post_count_int` for integer output and
	 * `bbp_get_user_post_count` for formatted output.
	 *
	 * @since 2.1.0 bbPress (r3632)
	 * @since 2.2.0 bbPress (r4258) Added the integer-count filter.
	 *
	 * @param int|string|false $count Unformatted count, or a formatted count after filtering.
	 * @param int $user_id User id.
	 */
	$count = apply_filters( $filter, $count, $user_id );

	return bbp_parse_count( $count );
}

/** Last Posted ***************************************************************/

/**
 * Update a user's last posted time, for use with post throttling.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param mixed $user_id User ID, validated before use.
 * @param int   $time    Time in time() format.
 * @return int|bool User option ID when added, true when updated, false on failure or no change.
 */
function bbp_update_user_last_posted( $user_id = 0, $time = 0 ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	// Set time to now if nothing is passed
	if ( empty( $time ) ) {
		$time = time();
	}

	return update_user_option( $user_id, '_bbp_last_posted', $time );
}

/**
 * Output the raw value of the last posted time.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param int $user_id User ID to retrieve value for.
 * @return void
 */
function bbp_user_last_posted( $user_id = 0 ) {
	$last_posted = bbp_parse_string( bbp_get_user_last_posted( $user_id ) );
	echo esc_html( $last_posted );
}

/**
 * Return the raw value of the last posted time.
 *
 * @since 2.1.0 bbPress (r3911)
 *
 * @param int $user_id User ID to retrieve value for.
 * @return int|string|false Last posted time, or false when unavailable.
 */
function bbp_get_user_last_posted( $user_id = 0 ) {

	// Validate user id
	$user_id = bbp_get_user_id( $user_id );
	if ( empty( $user_id ) ) {
		return false;
	}

	$time = get_user_option( '_bbp_last_posted', $user_id );

	/**
	 * Filters the raw value of the last posted time.
	 *
	 * @since 2.1.0 bbPress (r3911)
	 *
	 * @param mixed $time False if no user, time() format if exists.
	 * @param int $user_id User ID to retrieve value for.
	 */
	$time = apply_filters( 'bbp_get_user_last_posted', $time, $user_id );

	return ( is_int( $time ) || is_string( $time ) ) ? $time : false;
}
