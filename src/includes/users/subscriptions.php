<?php

/**
 * bbPress User Subscriptions
 *
 * @package bbPress
 * @subpackage Users
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Build a subscription endpoint URL before adding any recipient-specific data.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $slug       Route slug including the optional forum root.
 * @param string $rewrite_id Query variable for plain permalinks.
 * @return string
 */
function bbp_get_mail_route_url( $slug, $rewrite_id ) {
	if ( bbp_use_pretty_urls() ) {
		return home_url( user_trailingslashit( bbp_get_root_url() . $slug ) );
	}

	return add_query_arg( $rewrite_id, '1', home_url( '/' ) );
}

/**
 * Return the same front-end subscriptions link for every recipient.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return string Shared subscriptions URL.
 */
function bbp_get_mail_subscriptions_url() {
	$url = bbp_get_mail_route_url( bbp_get_mail_subscriptions_slug(), bbp_get_mail_subscriptions_rewrite_id() );

	/**
	 * Filters the shared link to the current user's subscriptions.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param string $url Subscriptions URL.
	 */
	$filtered = apply_filters( 'bbp_get_mail_subscriptions_url', $url );

	return is_string( $filtered ) ? $filtered : $url;
}

/**
 * Resolve the shared link only after WordPress knows who followed it.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return void
 */
function bbp_manage_email_subscriptions() {
	if ( '1' !== get_query_var( bbp_get_mail_subscriptions_rewrite_id() ) ) {
		return;
	}

	nocache_headers();

	$url = is_user_logged_in()
		? bbp_get_subscriptions_permalink( get_current_user_id() )
		: wp_login_url( bbp_get_mail_subscriptions_url() );

	if ( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Generate a signed subscription-unsubscribe token.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int    $user_id     User ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @param int    $expiration  Optional. Token expiration timestamp.
 * @return string|false Signed token, or false when it cannot be generated.
 */
function bbp_get_subscription_unsubscribe_token( $user_id = 0, $object_id = 0, $object_type = 'post', $expiration = 0 ) {
	$user        = get_userdata( absint( $user_id ) );
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';

	if ( ! ( $user instanceof WP_User ) || empty( $object_id ) || 'post' !== $object_type ) {
		return false;
	}

	if ( empty( $expiration ) ) {

		/**
		 * Filters the lifetime of a subscription unsubscribe token in seconds.
		 *
		 * @since 2.6.25 bbPress (r8803)
		 *
		 * @param int $value The lifetime of a subscription unsubscribe token in seconds.
		 * @param int $user_id User id.
		 * @param int $object_id Object ID.
		 * @param string $object_type Object type.
		 */
		$lifetime = (int) apply_filters( 'bbp_subscription_unsubscribe_token_lifetime', WEEK_IN_SECONDS, $user->ID, $object_id, $object_type );
		$expiration = time() + $lifetime;
	}

	$expiration = absint( $expiration );
	if ( empty( $expiration ) ) {
		return false;
	}

	$pass_frag = substr( $user->user_pass, 8, 4 );
	$data      = implode( '|', array( $user->ID, $object_id, $object_type, $user->user_email, $pass_frag, $expiration ) );
	$hash      = hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) );

	/**
	 * Filters the signed token.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param string|false $value Signed token, or false when it cannot be generated.
	 * @param int $user_id User id.
	 * @param int $object_id Subscribed object ID.
	 * @param string $object_type Registered engagement type.
	 * @param int $expiration Token expiration timestamp.
	 */
	return apply_filters( 'bbp_get_subscription_unsubscribe_token', $user->ID . '|' . $expiration . '|' . $hash, $user->ID, $object_id, $object_type, $expiration );
}

/**
 * Validate a signed subscription-unsubscribe token.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $token       Signed token.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @return int|false User ID when valid, otherwise false.
 */
function bbp_validate_subscription_unsubscribe_token( $token = '', $object_id = 0, $object_type = 'post' ) {
	$parts = is_string( $token )
		? explode( '|', $token )
		: array();

	if ( 3 !== count( $parts ) ) {
		return false;
	}

	list( $user_id, $expiration ) = array_map( 'absint', array_slice( $parts, 0, 2 ) );
	$expected = bbp_get_subscription_unsubscribe_token( $user_id, $object_id, $object_type, $expiration );

	if ( empty( $expected ) || ( $expiration < time() ) || ! hash_equals( $expected, $token ) ) {
		return false;
	}

	return $user_id;
}

/**
 * Get a signed URL that unsubscribes a user without requiring authentication.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int    $user_id     User ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @return string|false Unsubscribe URL, or false when unavailable.
 */
function bbp_get_mail_unsubscribe_url( $user_id = 0, $object_id = 0, $object_type = 'post' ) {
	$user_id     = absint( $user_id );
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';

	if ( empty( $user_id ) || empty( $object_id ) || 'post' !== $object_type || ! bbp_is_user_subscribed( $user_id, $object_id, $object_type ) ) {
		return false;
	}

	$token = bbp_get_subscription_unsubscribe_token( $user_id, $object_id, $object_type );
	if ( empty( $token ) ) {
		return false;
	}

	$url = bbp_get_mail_route_url( bbp_get_mail_unsubscribe_slug(), bbp_get_mail_unsubscribe_rewrite_id() );

	$url = add_query_arg(
		array(
			'action'                 => 'bbp_email_unsubscribe',
			'object_id'              => $object_id,
			'object_type'            => $object_type,
			'bbp_subscription_token' => $token
		),
		$url
	);

	/**
	 * Filters a signed URL that unsubscribes a user without requiring authentication.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param string|false $url Unsubscribe URL, or false when unavailable.
	 * @param int $user_id User ID.
	 * @param int $object_id Subscribed object ID.
	 * @param string $object_type Registered engagement type.
	 */
	return apply_filters( 'bbp_get_mail_unsubscribe_url', $url, $user_id, $object_id, $object_type );
}

/**
 * Confirm browser clicks. A signed one-click POST needs no WordPress session.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return void
 */
function bbp_subscription_unsubscribe_handler() {
	if ( empty( get_query_var( bbp_get_mail_unsubscribe_rewrite_id() ) ) ) {
		return;
	}

	if ( ! isset( $_GET['action'] ) || 'bbp_email_unsubscribe' !== $_GET['action'] ) {
		return;
	}

	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'Referrer-Policy: no-referrer' );
	}

	$token     = isset( $_GET['bbp_subscription_token'] ) && is_string( $_GET['bbp_subscription_token'] ) ? wp_unslash( $_GET['bbp_subscription_token'] ) : '';
	$object_id = isset( $_GET['object_id'] ) && is_string( $_GET['object_id'] ) ? absint( $_GET['object_id'] ) : 0;
	$user_id   = bbp_validate_subscription_unsubscribe_token( $token, $object_id );

	if ( ! $user_id ) {
		wp_die( esc_html__( 'This unsubscribe link is invalid or expired.', 'bbpress' ), '', array( 'response' => 403 ) );
	}

	if ( ! bbp_is_post_request() ) {
		$form = '<form method="post"><button type="submit" name="List-Unsubscribe" value="One-Click">' . esc_html__( 'Confirm unsubscribe', 'bbpress' ) . '</button></form>';
		wp_die( $form, esc_html__( 'Unsubscribe', 'bbpress' ), array( 'response' => 200 ) );
	}

	if ( ! isset( $_POST['List-Unsubscribe'] ) || 'One-Click' !== $_POST['List-Unsubscribe'] ) {
		wp_die( esc_html__( 'Invalid unsubscribe request.', 'bbpress' ), '', array( 'response' => 403 ) );
	}

	$success = ! bbp_is_user_subscribed( $user_id, $object_id ) || bbp_remove_user_subscription( $user_id, $object_id );
	do_action( 'bbp_subscriptions_handler', $success, $user_id, $object_id, 'bbp_unsubscribe', 'post' );

	if ( ! $success ) {
		wp_die( esc_html__( 'Unable to unsubscribe. Please try again.', 'bbpress' ), '', array( 'response' => 500 ) );
	}

	wp_die( esc_html__( 'You have unsubscribed.', 'bbpress' ), '', array( 'response' => 200 ) );
}
