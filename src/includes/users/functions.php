<?php

/**
 * bbPress User Functions.
 *
 * @package bbPress
 * @subpackage Functions
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Redirect back to $url when attempting to use the login page.
 *
 * @since 2.0.0 bbPress (r2815)
 *
 * @param string $url The url.
 * @param string $raw_url Raw url.
 * @param object|string $user User object or empty string.
 * @return string Login redirect URL.
 */
function bbp_redirect_login( $url = '', $raw_url = '', $user = '' ) {

	// Raw redirect_to was passed, so use it
	if ( ! empty( $raw_url ) ) {
		$url = $raw_url;

	// $url was manually set in wp-login.php to redirect to admin
	} elseif ( admin_url() === $url ) {
		$url = home_url();

	// $url is empty
	} elseif ( empty( $url ) ) {
		$url = home_url();
	}

	/**
	 * Filters the login redirect URL.
	 *
	 * @since 2.0.0 bbPress (r2815)
	 *
	 * @param string $url Login redirect URL.
	 * @param string $raw_url Raw url.
	 * @param object|string $user User object or empty string.
	 */
	return apply_filters( 'bbp_redirect_login', $url, $raw_url, $user );
}

/**
 * Is an anonymous topic/reply being made?
 *
 * @since 2.0.0 bbPress (r2670)
 *
 * @return bool True if anonymous is allowed and user is not logged in, false if
 *               anonymous is not allowed or user is logged in.
 */
function bbp_is_anonymous() {
	$is_anonymous = ( ! is_user_logged_in() && bbp_allow_anonymous() );

	/**
	 * Filters whether an anonymous topic/reply is being made.
	 *
	 * @since 2.0.0 bbPress (r2670)
	 *
	 * @param bool $is_anonymous True if anonymous is allowed and user is not logged in, false if anonymous is not allowed or user is logged in.
	 */
	return (bool) apply_filters( 'bbp_is_anonymous', $is_anonymous );
}

/**
 * Echoes the values for current poster (uses WP comment cookies).
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param string $key Anonymous poster data key to echo.
 *
 * @return void
 */
function bbp_current_anonymous_user_data( $key = '' ) {
	$data = bbp_get_current_anonymous_user_data( $key );
	if ( is_string( $data ) ) {
		echo esc_attr( $data );
	}
}

/**
 * Get the cookies for current poster (uses WP comment cookies).
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param string $key Optional. Which value to get? If not given, then
 *                     an array is returned.
 * @return string|array<string, string> Cookie(s) for current poster.
 */
function bbp_get_current_anonymous_user_data( $key = '' ) {

	// Array of allowed cookie names
	$cookie_names = array(
		'name'  => 'comment_author',
		'email' => 'comment_author_email',
		'url'   => 'comment_author_url',

		// Here just for the sake of them, use the above ones
		'comment_author'       => 'comment_author',
		'comment_author_email' => 'comment_author_email',
		'comment_author_url'   => 'comment_author_url',
	);

	// Get the current poster's info from the cookies
	$bbp_current_poster = wp_get_current_commenter();

	// Sanitize the cookie key being retrieved
	$key = sanitize_key( $key );

	// Maybe return a specific key
	if ( ! empty( $key ) && in_array( $key, array_keys( $cookie_names ), true ) ) {
		return $bbp_current_poster[ $cookie_names[ $key ] ];
	}

	// Return all keys
	return $bbp_current_poster;
}

/**
 * Set the cookies for current poster (uses WP comment cookies).
 *
 * @since 2.0.0 bbPress (r2734)
 *
 * @param array<string, mixed> $anonymous_data Optional - if it's an anonymous post. Do not
 *                              supply if supplying $author_id. Should be
 *                              sanitized (see {@link bbp_filter_anonymous_post_data()}.
 *
 * @return void
 */
function bbp_set_current_anonymous_user_data( $anonymous_data = array() ) {

	// Bail if empty or not an array
	if ( empty( $anonymous_data ) || ! is_array( $anonymous_data ) ) {
		return;
	}

	// Setup cookie expiration
	$filtered_lifetime = apply_filters( 'comment_cookie_lifetime', 30000000 );
	$lifetime          = bbp_parse_int( $filtered_lifetime );
	$expiry            = time() + $lifetime;
	$secure            = ( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) );

	// Set the cookies
	$name    = bbp_get_string_arg( $anonymous_data, 'bbp_anonymous_name' );
	$email   = bbp_get_string_arg( $anonymous_data, 'bbp_anonymous_email' );
	$website = bbp_get_string_arg( $anonymous_data, 'bbp_anonymous_website' );

	setcookie( 'comment_author_'       . COOKIEHASH, $name,    $expiry, COOKIEPATH, COOKIE_DOMAIN, $secure );
	setcookie( 'comment_author_email_' . COOKIEHASH, $email,   $expiry, COOKIEPATH, COOKIE_DOMAIN, $secure );
	setcookie( 'comment_author_url_'   . COOKIEHASH, $website, $expiry, COOKIEPATH, COOKIE_DOMAIN, $secure );
}

/**
 * Get the poster IP address.
 *
 * @since 2.0.0 bbPress (r3120)
 * @since 2.6.0 bbPress (r5609) Added `empty()` check for unit tests
 *
 * @return string
 */
function bbp_current_author_ip() {

	// Check for remote address
	$remote_address = ! empty( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
		? wp_unslash( $_SERVER['REMOTE_ADDR'] )
		: '127.0.0.1';

	// Remove any unsavory bits
	$retval = preg_replace( '/[^0-9a-fA-F:., ]/', '', $remote_address ) ?? '';

	/**
	 * Filters the poster IP address.
	 *
	 * @since 2.0.0 bbPress (r3120)
	 *
	 * @param string $retval The poster ip address.
	 * @param string $remote_address Remote IP address.
	 */
	return apply_filters( 'bbp_current_author_ip', $retval, $remote_address );
}

/**
 * Get the poster user agent.
 *
 * @since 2.0.0 bbPress (r3447)
 *
 * @return string
 */
function bbp_current_author_ua() {
	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
	$user_agent = bbp_parse_string( $user_agent );
	$retval     = mb_substr( wp_unslash( $user_agent ), 0, 254 );

	/**
	 * Filters the poster user agent.
	 *
	 * @since 2.0.0 bbPress (r3447)
	 *
	 * @param string $retval The poster user agent.
	 */
	return apply_filters( 'bbp_current_author_ua', $retval );
}

/** Edit **********************************************************************/

/**
 * Filter user profile data according to the current user's field permissions.
 *
 * @since 2.6.17 bbPress (r7513)
 * @since 2.6.20 bbPress (r7891) Preserve the nickname when profile fields cannot be edited.
 *
 * @param array<array-key, mixed> $data    Submitted user profile data.
 * @param int                     $user_id User being edited.
 * @return array<array-key, mixed> Filtered user profile data.
 */
function bbp_filter_user_edit_post_data( $data = array(), $user_id = 0 ) {
	$user_id = bbp_get_user_id( $user_id, false, false );
	$user    = get_userdata( $user_id );

	// Remove general profile fields.
	if ( ! bbp_current_user_can_edit_user_field( 'profile', $user_id ) ) {
		unset(
			$data['first_name'],
			$data['last_name'],
			$data['nickname'],
			$data['display_name'],
			$data['url'],
			$data['description'],
			$data['locale']
		);

		// Keep the stored nickname, which edit_user() requires.
		if ( ! empty( $user ) ) {
			$data['nickname'] = ! empty( $user->nickname )
				? $user->nickname
				: $user->user_login;
		}

		// Remove dynamic WordPress contact methods.
		if ( ! empty( $user ) ) {
			foreach ( array_keys( wp_get_user_contact_methods( $user ) ) as $contact_method ) {
				unset( $data[ $contact_method ] );
			}
		}
	}

	// Preserve the existing email address.
	if ( ! bbp_current_user_can_edit_user_field( 'email', $user_id ) ) {
		$data['email'] = ! empty( $user->user_email )
			? $user->user_email
			: '';
	}

	// Remove password fields.
	if ( ! bbp_current_user_can_edit_user_field( 'password', $user_id ) ) {
		unset( $data['pass1'], $data['pass2'] );
	}

	// Remove the WordPress site role.
	if ( ! bbp_current_user_can_edit_user_field( 'site_role', $user_id ) ) {
		unset( $data['role'] );
	}

	/**
	 * Filters the edited user profile data.
	 *
	 * @since 2.6.16 bbPress (r7513)
	 *
	 * @param array<array-key, mixed> $data Filtered user profile data.
	 * @param int $user_id User being edited.
	 * @param int $current_user_id Current user id.
	 */
	return (array) apply_filters( 'bbp_filter_user_edit_post_data', $data, $user_id, bbp_get_current_user_id() );
}

/**
 * Return whether an email change requires confirmation from the edited user.
 *
 * Self-service changes require confirmation by default, while privileged edits
 * to another user update the address directly.
 *
 * @since 2.6.17 bbPress (r7513)
 *
 * @param int $user_id User being edited.
 * @return bool Whether confirmation is required.
 */
function bbp_user_email_change_requires_confirmation( $user_id = 0 ) {
	$user_id = bbp_get_user_id( $user_id, false, false );
	$retval  = ( bbp_get_current_user_id() === $user_id );

	/**
	 * Filters whether an email change requires confirmation from the edited user.
	 *
	 * @since 2.6.16 bbPress (r7513)
	 *
	 * @param bool $retval Whether confirmation is required.
	 * @param int $user_id User being edited.
	 * @param int $current_user_id Current user id.
	 */
	return (bool) apply_filters( 'bbp_user_email_change_requires_confirmation', $retval, $user_id, bbp_get_current_user_id() );
}

/**
 * Update a user's network role when the profile form submitted that field.
 *
 * A missing checkbox is ambiguous unless the form also submits its presence
 * marker. Continue accepting checked boxes from older custom templates.
 *
 * @since 2.6.19 bbPress (r7696)
 *
 * @param int                     $user_id User being edited.
 * @param array<array-key, mixed> $data    Submitted profile fields.
 *
 * @return void
 */
function bbp_maybe_update_user_super_admin( $user_id = 0, $data = array() ) {
	if ( ! is_multisite() || bbp_is_user_home_edit() || ! current_user_can( 'manage_network_options' ) || ! is_super_admin() ) {
		return;
	}

	if ( ! isset( $data['bbp_super_admin_present'] ) && ! isset( $data['super_admin'] ) ) {
		return;
	}

	if ( empty( $data['super_admin'] ) ) {
		revoke_super_admin( $user_id );
	} else {
		grant_super_admin( $user_id );
	}
}

/**
 * Handles the front end user editing from POST requests.
 *
 * @since 2.0.0 bbPress (r2688)
 *
 * @param string $action The requested action to compare this function to.
 *
 * @return void
 */
function bbp_edit_user_handler( $action = '' ) {

	// Bail if action is not `bbp-update-user`
	if ( 'bbp-update-user' !== $action ) {
		return;
	}

	// Bail if in wp-admin
	if ( is_admin() ) {
		return;
	}

	// Get the displayed user ID
	$user_id = bbp_get_displayed_user_id();

	// Request and capability checks
	$valid_request = bbp_is_user_profile_form_post_request( $user_id );
	$can_edit_user = current_user_can( 'edit_user', $user_id );

	if ( ! $valid_request ) {
		bbp_add_error( 'bbp_update_user_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	if ( ! $can_edit_user ) {
		bbp_add_error( 'bbp_update_user_capability', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	// Do not read or save profile data after a failed request or capability check.
	if ( ! $valid_request || ! $can_edit_user ) {
		return;
	}

	// Enforce field-level profile permissions before validating and saving.
	$_POST = bbp_filter_user_edit_post_data( $_POST, $user_id );

	$new_email   = isset( $_POST['email'] ) ? $_POST['email'] : '';
	$user_email  = bbp_get_displayed_user_field( 'user_email', 'raw' );
	$reset_email = false;

	// Empty email check
	if ( empty( $new_email ) ) {
		bbp_add_error( 'bbp_user_email_empty', __( '<strong>Error</strong>: That is not a valid email address.', 'bbpress' ), array( 'form-field' => 'email' ) );
		$reset_email = true;

	// Validate a changed email address
	} elseif ( $user_email !== $new_email ) {

		// Check that new email address is valid
		if ( ! is_string( $new_email ) || ! is_email( $new_email ) ) {
			bbp_add_error( 'bbp_user_email_invalid', __( '<strong>Error</strong>: That is not a valid email address.', 'bbpress' ), array( 'form-field' => 'email' ) );
			$reset_email = true;

		// Check if email address is already in use
		} elseif ( email_exists( $new_email ) ) {
			bbp_add_error( 'bbp_user_email_taken', __( '<strong>Error</strong>: That email address is already in use.', 'bbpress' ), array( 'form-field' => 'email' ) );
			$reset_email = true;

		} elseif ( bbp_user_email_change_requires_confirmation( $user_id ) ) {
			$reset_email = true;

			// A confirmation email needs a usable profile edit URL.
			if ( false === bbp_validate_url( bbp_get_user_profile_edit_url( $user_id ) ) ) {
				bbp_add_error( 'bbp_user_email_invalid_url', __( '<strong>Error</strong>: An error occurred while updating your email address.', 'bbpress' ), array( 'form-field' => 'email' ) );
			} else {
				// Update the option.
				$option = array(
					'hash'     => md5( $new_email . time() . wp_rand() ),
					'newemail' => $new_email,
				);
				update_user_meta( $user_id, '_new_email', $option );

				// Attempt to notify the user of email address change.
				bbp_edit_user_email_send_notification( $user_id, $option );
			}
		}
	}

	// Keep hooks and edit_user() on the stored email when this change cannot be saved yet.
	if ( $reset_email ) {
		$_POST['email'] = $user_email;
	}

	// Do action based on who's profile you're editing
	$edit_action = bbp_is_user_home_edit()
		? 'personal_options_update'
		: 'edit_user_profile_update';

	do_action( $edit_action, $user_id );

	// Prevent edit_user() from wiping out the user's Toolbar on front setting
	if ( ! isset( $_POST['admin_bar_front'] ) && _get_admin_bar_pref( 'front', $user_id ) ) {
		$_POST['admin_bar_front'] = 1;
	}

	// Bail if errors already exist
	if ( bbp_has_errors() ) {
		return;
	}

	// Handle user edit
	$edit_user = edit_user( $user_id );

	// Error(s) editing the user, so copy them into the global.
	if ( is_wp_error( $edit_user ) ) {
		bbpress()->errors = $edit_user;

	// Successful edit to redirect
	} elseif ( is_int( $edit_user ) ) {

		// Maybe update super admin ability
		bbp_maybe_update_user_super_admin( $edit_user, $_POST );

		// Redirect
		$args     = array( 'updated' => 'true' );
		$user_url = bbp_validate_url( bbp_get_user_profile_edit_url( $edit_user ) );
		$redirect = ( false !== $user_url ) ? add_query_arg( $args, $user_url ) : false;

		bbp_redirect( $redirect );
	}
}

/**
 * Handles user email address updating from GET requests.
 *
 * @since 2.6.0 bbPress (r5663)
 *
 * @param string $action Requested user action.
 *
 * @return void
 */
function bbp_user_email_change_handler( $action = '' ) {

	// Bail if action is not `bbp-update-user-email`
	if ( 'bbp-update-user-email' !== $action ) {
		return;
	}

	// Bail if not attempting to modify user email address
	if ( empty( $_GET['newuseremail'] ) && empty( $_GET['dismiss'] ) ) {
		return;
	}

	// Get the displayed user ID
	$user_id = bbp_get_displayed_user_id();

	// Only the account owner may confirm a change; email editors may cancel it
	if ( ! bbp_is_user_home_edit() && ( ! empty( $_GET['newuseremail'] ) || ! bbp_is_single_user_edit() || ! bbp_current_user_can_edit_user_field( 'email', $user_id ) ) ) {
		return;
	}

	$key         = '_new_email';
	$redirect_to = bbp_validate_url( bbp_get_user_profile_edit_url( $user_id ) );

	// Execute confirmed email change.
	if ( ! empty( $_GET['newuseremail'] ) ) {

		// Check for email address change option
		$new_email = get_user_meta( $user_id, $key, true );

		// Redirect if *no* email address change exists
		if ( false === $new_email ) {
			bbp_redirect( $redirect_to );
		}

		// Cleanup & redirect if *invalid* email address change exists
		if ( ! is_array( $new_email )
			|| empty( $new_email['hash'] )
			|| ! is_string( $new_email['hash'] )
			|| empty( $new_email['newemail'] )
			|| ! is_string( $new_email['newemail'] ) ) {
			delete_user_meta( $user_id, $key );

			bbp_redirect( $redirect_to );
		}

		// Compare hashes, and update user if hashes match
		$requested_hash = $_GET['newuseremail'];
		if ( is_string( $requested_hash ) && hash_equals( $new_email['hash'], $requested_hash ) ) {

			// Does another user have this email address already?
			if ( email_exists( $new_email['newemail'] ) ) {
				delete_user_meta( $user_id, $key );

				bbp_add_error( 'bbp_user_email_taken', __( '<strong>Error</strong>: That email address is already in use.', 'bbpress' ), array( 'form-field' => 'email' ) );

			// Email address is good to change to
			} else {

				// Create a stdClass (for easy call to wp_update_user())
				$user             = new stdClass();
				$user->ID         = $user_id;
				$user->user_email = esc_html( trim( $new_email['newemail'] ) );

				// Attempt to update user email
				$update_user = wp_update_user( $user );

				// Error(s) editing the user, so copy them into the global
				if ( is_wp_error( $update_user ) ) {
					bbpress()->errors = $update_user;

				// All done, so redirect and show the updated message
				} else {

					// Update signups table, if signups table & entry exists
					// For Multisite & BuddyPress compatibility
					$bbp_db = bbp_db();
					if ( ! empty( $bbp_db->signups ) && $bbp_db->get_var( $bbp_db->prepare( "SELECT user_login FROM {$bbp_db->signups} WHERE user_login = %s", bbp_get_displayed_user_field( 'user_login', 'raw' ) ) ) ) {
						$query = $bbp_db->prepare( "UPDATE {$bbp_db->signups} SET user_email = %s WHERE user_login = %s", $user->user_email, bbp_get_displayed_user_field( 'user_login', 'raw' ) );
						if ( null !== $query ) {
							$bbp_db->query( $query );
						}
					}

					delete_user_meta( $user_id, $key );

					$redirect = ( false !== $redirect_to ) ? add_query_arg( array( 'updated' => 'true' ), $redirect_to ) : false;
					bbp_redirect( $redirect );
				}
			}
		}

	// Delete new email address from user options
	} elseif ( ! empty( $_GET['dismiss'] ) && ( "{$user_id}{$key}" === $_GET['dismiss'] ) ) {
		$valid_nonce = bbp_verify_nonce_request( "dismiss-{$user_id}{$key}" );
		if ( ! $valid_nonce ) {
			bbp_add_error( 'bbp_dismiss_new_email_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
		}

		if ( bbp_has_errors() || ! $valid_nonce ) {
			return;
		}

		delete_user_meta( $user_id, $key );
		bbp_redirect( $redirect_to );
	}
}

/**
 * Sends an email when an email address change occurs on POST requests.
 *
 * @since 2.6.0 bbPress (r5663)
 *
 * @see send_confirmation_on_profile_email()
 *
 * @param int   $user_id ID of the user requesting an email change.
 * @param array<string, string> $args    Notification arguments.
 *
 * @return void
 */
function bbp_edit_user_email_send_notification( $user_id = 0, $args = array() ) {

	// Parse args
	$r = bbp_parse_args(
		$args,
		array(
			'hash'     => '',
			'newemail' => '',
		)
	);
	$hash      = is_string( $r['hash'] ) ? $r['hash'] : '';
	$new_email = is_string( $r['newemail'] ) ? $r['newemail'] : '';

	// Check relevant parameters
	if ( empty( $user_id ) || empty( $hash ) || empty( $new_email ) ) {
		bbp_add_error( 'bbp_user_email_invalid_hash', __( '<strong>Error</strong>: An error occurred while updating your email address.', 'bbpress' ), array( 'form-field' => 'email' ) );
	}

	// Check the confirmation URL
	$user_url = bbp_validate_url( bbp_get_user_profile_edit_url( $user_id ) );
	if ( false === $user_url ) {
		bbp_add_error( 'bbp_user_email_invalid_url', __( '<strong>Error</strong>: An error occurred while updating your email address.', 'bbpress' ), array( 'form-field' => 'email' ) );
	}

	// Bail after collecting errors
	if ( bbp_has_errors() ) {
		return;
	}

	// Build the confirmation URL
	$user_login  = bbp_get_displayed_user_field_text( 'user_login', 'raw' );
	$confirm_url = add_query_arg(
		array(
			'action'       => 'bbp-update-user-email',
			'newuseremail' => $hash
		),
		$user_url
	);

	/* translators: 1: Username, 2: Confirmation URL, 3: New email address, 4: Site name, 5: Site URL */
	$email_text = __(
		'%1$s

Someone requested a change to the email address on your account.

Please click the following link to confirm this change:
%2$s

If you did not request this, you can safely ignore and delete this notification.

This email was sent to: %3$s

Regards,
The %4$s Team
%5$s',
		'bbpress'
	);

	/**
	 * Filter the email text sent when a user changes emails.
	 *
	 * The following strings have a special meaning and will get replaced dynamically:
	 *
	 * %1$s - The current user's username
	 * %2$s - The link to click on to confirm the email change
	 * %3$s - The new email
	 * %4$s - The name of the site
	 * %5$s - The URL to the site
	 *
	 * @param string $email_text Text in the email.
	 * @param array  $r          New user email data, including the newemail address.
	 */

	/**
	 * Filters the email message sent after a user's address changes.
	 *
	 * @since 2.6.0 bbPress (r5665)
	 *
	 * @param string $email_text The email message sent after a user's address changes.
	 * @param array $r Parsed arguments.
	 */
	$content = apply_filters( 'bbp_user_email_update_content', $email_text, $r );

	// Build the email message
	$content   = bbp_parse_string( $content );
	$site_name = bbp_parse_string( get_site_option( 'site_name' ) );
	$message   = sprintf( $content, $user_login, $confirm_url, $new_email, $site_name, network_home_url() );

	// Build the email subject
	$blog_name = get_option( 'blogname' );
	$blog_name = is_scalar( $blog_name ) ? (string) $blog_name : '';
	/* translators: %s: Site name */
	$subject   = sprintf( __( '[%s] New Email Address', 'bbpress' ), wp_specialchars_decode( $blog_name ) );

	// Send the email
	wp_mail( $new_email, $subject, $message );
}

/**
 * Conditionally hook the core WordPress output actions to the end of the
 * default user's edit profile template.
 *
 * This allows clever plugin authors to conditionally unhook the WordPress core
 * output actions if they don't want any unexpected junk to appear there, and
 * also avoids needing to pollute the templates with additional logic and actions.
 *
 * @since 2.2.0 bbPress (r4274)
 *
 * @return void
 */
function bbp_user_edit_after() {
	$action = bbp_is_user_home_edit() ? 'show_user_profile' : 'edit_user_profile';

	do_action( $action, get_userdata( bbp_get_displayed_user_id() ) );
}

/** User Queries **************************************************************/

/**
 * Get the topics that a user created.
 *
 * @since 2.0.0 bbPress (r2660)
 * @since 2.6.0 bbPress (r6619) Signature changed to accept an array of arguments
 * @since 2.6.20 bbPress (r7910) Include pending topics on the current user's profile.
 *
 * @param array<string, mixed>|int $args Optional. Query arguments or a user ID.
 *
 * @return bool True if user has started topics, otherwise false.
 */
function bbp_get_user_topics_started( $args = array() ) {

	// Backwards compat for pre-2.6.0
	if ( is_numeric( $args ) ) {
		$args = array(
			'author' => bbp_get_user_id( $args, false, false )
		);
	}

	// Default arguments
	$defaults = array(
		'author' => bbp_get_displayed_user_id()
	);

	// Parse arguments
	$r = bbp_parse_args( $args, $defaults, 'get_user_topics_started' );

	// Include the current user's pending topics on their own profile
	if ( ! isset( $r['post_status'] )
		&& is_user_logged_in()
		&& is_numeric( $r['author'] )
		&& ( get_current_user_id() === (int) $r['author'] )
		&& ! bbp_get_view_all( 'edit_others_topics' )
	) {
		$r['post_status'] = bbp_get_public_topic_statuses();
		$r['post_status'][] = bbp_get_private_status_id();
		$r['post_status'][] = bbp_get_pending_status_id();
	}

	// Get the topics
	$query   = bbp_has_topics( $r );
	$user_id = $r['author'];

	/**
	 * Filters the topics that a user created.
	 *
	 * @since 2.1.0 bbPress (r3696)
	 *
	 * @param bool $query True if user has started topics, otherwise false.
	 * @param mixed $user_id User ID from parsed query arguments.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Query arguments or a user ID.
	 */
	return apply_filters( 'bbp_get_user_topics_started', $query, $user_id, $r, $args );
}

/**
 * Get the replies that a user created.
 *
 * @since 2.2.0 bbPress (r4228)
 * @since 2.6.0 bbPress (r6619) Signature changed to accept an array of arguments
 * @since 2.6.20 bbPress (r7910) Include pending replies on the current user's profile.
 *
 * @param array<string, mixed>|int $args Optional. Query arguments or a user ID.
 *
 * @return bool True if user has created replies, otherwise false.
 */
function bbp_get_user_replies_created( $args = array() ) {

	// Backwards compat for pre-2.6.0
	if ( is_numeric( $args ) ) {
		$args = array(
			'author' => bbp_get_user_id( $args, false, false ),
			'post_type' => bbp_get_reply_post_type(),
			'order'     => 'DESC'
		);
	}

	// Default arguments
	$defaults = array(
		'author'    => bbp_get_displayed_user_id(),
		'post_type' => bbp_get_reply_post_type(),
		'order'     => 'DESC'
	);

	// Parse arguments
	$r = bbp_parse_args( $args, $defaults, 'get_user_replies_created' );

	// Include the current user's pending replies on their own profile
	if ( ! isset( $r['post_status'] )
		&& is_user_logged_in()
		&& is_numeric( $r['author'] )
		&& ( get_current_user_id() === (int) $r['author'] )
		&& ! bbp_get_view_all( 'edit_others_replies' )
	) {
		$r['post_status'] = bbp_get_public_reply_statuses();
		$r['post_status'][] = bbp_get_private_status_id();
		$r['post_status'][] = bbp_get_pending_status_id();
	}

	$r['_bbp_public_topic_replies'] = ! bbp_get_view_all( 'edit_others_replies' );
	unset( $r['_bbp_search_private_topic_replies'] );

	// Get the replies
	$query   = bbp_has_replies( $r );
	$user_id = $r['author'];

	/**
	 * Filters the replies that a user created.
	 *
	 * @since 2.2.0 bbPress (r4228)
	 *
	 * @param bool $query True if user has created replies, otherwise false.
	 * @param mixed $user_id User ID from parsed query arguments.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Query arguments or a user ID.
	 */
	return apply_filters( 'bbp_get_user_replies_created', $query, $user_id, $r, $args );
}

/**
 * Get user IDs from nicenames.
 *
 * This function is primarily used when saving object moderators.
 *
 * @since 2.6.0 bbPress (r6056)
 *
 * @param mixed $user_nicenames User nicenames to resolve.
 * @return array<int|string, int>
 */
function bbp_get_user_ids_from_nicenames( $user_nicenames = array() ) {

	// Default value
	$retval = array();

	// Only query if nicenames
	if ( ! empty( $user_nicenames ) ) {

		// Maybe explode by comma
		$user_nicenames = ( is_string( $user_nicenames ) && strstr( $user_nicenames, ',' ) )
			? explode( ',', $user_nicenames )
			: (array) $user_nicenames;

		// Sanitize each nicename in the array
		$user_nicenames = array_map( 'bbp_parse_string', $user_nicenames );
		$user_nicenames = array_map( 'sanitize_title', $user_nicenames );

		// Get users
		$users = get_users(
			array(
				'nicename__in' => $user_nicenames
			)
		);

		// Pluck or empty
		if ( ! empty( $users ) ) {
			$retval = bbp_parse_id_list( wp_list_pluck( $users, 'ID' ) );
		}
	}

	/**
	 * Filters the user IDs from nicenames.
	 *
	 * @since 2.6.0 bbPress (r6056)
	 *
	 * @param array<int|string, int> $retval The user ids from nicenames.
	 * @param mixed $user_nicenames User nicenames to resolve.
	 */
	return (array) apply_filters( 'bbp_get_user_ids_from_nicenames', $retval, $user_nicenames );
}

/**
 * Get user nicenames from IDs.
 *
 * This function is primarily used when saving object moderators.
 *
 * @since 2.6.0 bbPress (r6056)
 *
 * @param mixed $user_ids User ids.
 * @return array<int|string, string>
 */
function bbp_get_user_nicenames_from_ids( $user_ids = array() ) {

	// Default value
	$retval   = array();
	$user_ids = bbp_parse_id_list( $user_ids );

	// Only query if nicenames
	if ( ! empty( $user_ids ) ) {

		// Get users
		$users = get_users(
			array(
				'include' => $user_ids
			)
		);

		// Pluck or empty
		if ( ! empty( $users ) ) {
			$retval = bbp_get_string_array_values( wp_list_pluck( $users, 'user_nicename' ) );
		}
	}

	/**
	 * Filters the user nicenames from IDs.
	 *
	 * @since 2.6.0 bbPress (r6056)
	 *
	 * @param array<int|string, string> $retval The user nicenames from ids.
	 * @param mixed $user_ids User ids.
	 */
	return (array) apply_filters( 'bbp_get_user_nicenames_from_ids', $retval, $user_ids );
}

/** Post Counts ***************************************************************/

/**
 * Return the raw database count of topics by a user.
 *
 * @since 2.1.0 bbPress (r3633)
 *
 * @param int $user_id User ID to get count for.
 *
 * @return int Raw DB count of topics.
 */
function bbp_get_user_topic_count_raw( $user_id = 0 ) {
	$user_id = bbp_get_user_id( $user_id );
	$bbp_db  = bbp_db();
	$statii  = "'" . implode( "', '", bbp_get_public_topic_statuses() ) . "'";
	$sql     = "SELECT COUNT(*)
			FROM {$bbp_db->posts}
			WHERE post_type = %s
				AND post_status IN ({$statii})
				AND post_author = %d";

	$query   = $bbp_db->prepare( $sql, bbp_get_topic_post_type(), $user_id );
	$count   = (int) $bbp_db->get_var( $query );

	/**
	 * Filters the raw database count of topics by a user.
	 *
	 * @since 2.1.0 bbPress (r3633)
	 *
	 * @param int $count Raw DB count of topics.
	 * @param int $user_id User ID to get count for.
	 */
	return (int) apply_filters( 'bbp_get_user_topic_count_raw', $count, $user_id );
}

/**
 * Return the raw database count of replies by a user.
 *
 * @since 2.1.0 bbPress (r3633)
 *
 * @param int $user_id User ID to get count for.
 *
 * @return int Raw DB count of replies.
 */
function bbp_get_user_reply_count_raw( $user_id = 0 ) {
	$user_id = bbp_get_user_id( $user_id );
	$bbp_db  = bbp_db();
	$statii  = "'" . implode( "', '", bbp_get_public_reply_statuses() ) . "'";
	$sql     = "SELECT COUNT(*)
			FROM {$bbp_db->posts}
			WHERE post_type = %s
				AND post_status IN ({$statii})
				AND post_author = %d";

	$query   = $bbp_db->prepare( $sql, bbp_get_reply_post_type(), $user_id );
	$count   = (int) $bbp_db->get_var( $query );

	/**
	 * Filters the raw database count of replies by a user.
	 *
	 * @since 2.1.0 bbPress (r3633)
	 *
	 * @param int $count Raw DB count of replies.
	 * @param int $user_id User ID to get count for.
	 */
	return (int) apply_filters( 'bbp_get_user_reply_count_raw', $count, $user_id );
}

/**
 * Bump the topic count for a user by a certain amount.
 *
 * @since 2.6.0 bbPress (r5309)
 * @since 2.6.17 bbPress (r7449) Rebuild the count when the user option is missing.
 *
 * @param int|string $user_id    Explicit user ID. Empty IDs do not update counts.
 * @param int        $difference Optional. Default 1. Number to bump.
 *
 * @return int|bool
 */
function bbp_bump_user_topic_count( $user_id = 0, $difference = 1 ) {

	// Bail if no user or bump
	if ( empty( $user_id ) || empty( $difference ) ) {
		return false;
	}

	// Validate user ID
	$user_id = bbp_get_user_id( $user_id, false, false, false );
	if ( empty( $user_id ) ) {
		return false;
	}

	// Get the current count, accounting for persisted changes if it is missing
	$difference = (int) $difference;
	$count      = ( false === get_user_option( '_bbp_topic_count', $user_id ) )
		? bbp_get_user_topic_count_raw( $user_id ) - $difference
		: bbp_get_user_topic_count( $user_id, true );
	if ( ! is_numeric( $count ) ) {
		return false;
	}
	$count = (int) $count;

	$user_topic_count = (int) bbp_number_not_negative( $count + $difference );

	// Add them up and filter them

	/**
	 * Filters a user's topic count after adjusting it.
	 *
	 * @since 2.6.0 bbPress (r5309)
	 *
	 * @param int|bool $user_topic_count A user's topic count after adjusting it.
	 * @param int|string $user_id User id.
	 * @param int $difference Difference.
	 * @param int $count Count.
	 */
	$new_count = (int) apply_filters( 'bbp_bump_user_topic_count', $user_topic_count, $user_id, $difference, $count );

	// Preserve absolute count filters before using the atomic difference
	$difference = ( $new_count === $user_topic_count )
		? $new_count - $count
		: false;

	return bbp_update_user_topic_count( $user_id, $new_count, $difference );
}

/**
 * Bump the reply count for a user by a certain amount.
 *
 * @since 2.6.0 bbPress (r5309)
 * @since 2.6.17 bbPress (r7449) Rebuild the count when the user option is missing.
 *
 * @param int|string $user_id    Explicit user ID. Empty IDs do not update counts.
 * @param int        $difference Optional. Default 1. Number to bump.
 *
 * @return int|bool
 */
function bbp_bump_user_reply_count( $user_id = 0, $difference = 1 ) {

	// Bail if no user or bump
	if ( empty( $user_id ) || empty( $difference ) ) {
		return false;
	}

	// Validate user ID
	$user_id = bbp_get_user_id( $user_id, false, false, false );
	if ( empty( $user_id ) ) {
		return false;
	}

	// Get the current count, accounting for persisted changes if it is missing
	$difference = (int) $difference;
	$count      = ( false === get_user_option( '_bbp_reply_count', $user_id ) )
		? bbp_get_user_reply_count_raw( $user_id ) - $difference
		: bbp_get_user_reply_count( $user_id, true );
	if ( ! is_numeric( $count ) ) {
		return false;
	}
	$count = (int) $count;

	$user_reply_count = (int) bbp_number_not_negative( $count + $difference );

	// Add them up and filter them

	/**
	 * Filters a user's reply count after adjusting it.
	 *
	 * @since 2.6.0 bbPress (r5309)
	 *
	 * @param int|bool $user_reply_count A user's reply count after adjusting it.
	 * @param int|string $user_id User id.
	 * @param int $difference Difference.
	 * @param int $count Count.
	 */
	$new_count = (int) apply_filters( 'bbp_bump_user_reply_count', $user_reply_count, $user_id, $difference, $count );

	// Preserve absolute count filters before using the atomic difference
	$difference = ( $new_count === $user_reply_count )
		? $new_count - $count
		: false;

	return bbp_update_user_reply_count( $user_id, $new_count, $difference );
}

/**
 * Update user counts when a topic or reply changes authors.
 *
 * @since 2.6.17 bbPress (r7467)
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post|false $post_after  Post object following the update.
 * @param WP_Post|false $post_before Post object before the update.
 *
 * @return void
 */
function bbp_update_counts_on_post_author_change( $post_id = 0, $post_after = false, $post_before = false ) {
	// Bail if the post update has no complete object pair
	if ( ! ( $post_after instanceof WP_Post ) || ! ( $post_before instanceof WP_Post ) ) {
		return;
	}

	// Bail if the author or post type did not change as expected
	if ( ( $post_after->post_author === $post_before->post_author ) || ( $post_after->post_type !== $post_before->post_type ) ) {
		return;
	}

	// Set topic public membership
	if ( bbp_get_topic_post_type() === $post_after->post_type ) {
		$public_statuses = bbp_get_public_topic_statuses();
		$was_public      = in_array( $post_before->post_status, $public_statuses, true );
		$is_public       = in_array( $post_after->post_status,  $public_statuses, true );
		$is_topic        = true;

	// Set reply public membership
	} elseif ( bbp_get_reply_post_type() === $post_after->post_type ) {
		$public_statuses = bbp_get_public_reply_statuses();
		$was_public      = in_array( $post_before->post_status, $public_statuses, true );
		$is_public       = in_array( $post_after->post_status,  $public_statuses, true );
		$is_topic        = false;

	// Bail if this is not a topic or reply
	} else {
		return;
	}

	// The transition callback already handles posts that were not public
	if ( ! $was_public ) {
		return;
	}

	// Transfer a public contribution between authors
	if ( $is_public ) {
		if ( $is_topic ) {
			bbp_bump_user_topic_count( $post_before->post_author, -1 );
			bbp_bump_user_topic_count( $post_after->post_author,   1 );
		} else {
			bbp_bump_user_reply_count( $post_before->post_author, -1 );
			bbp_bump_user_reply_count( $post_after->post_author,   1 );
		}

	// Repair both authors after the transition callback targeted the new author
	} else {
		foreach ( bbp_get_unique_array_values( array( $post_before->post_author, $post_after->post_author ) ) as $user_id ) {
			if ( empty( $user_id ) ) {
				continue;
			}
			$user_id = (int) $user_id;
			if ( $is_topic ) {
				bbp_update_user_topic_count( $user_id, bbp_get_user_topic_count_raw( $user_id ) );
			} else {
				bbp_update_user_reply_count( $user_id, bbp_get_user_reply_count_raw( $user_id ) );
			}
		}
	}
}

/**
 * Update topic engagements when a topic or reply changes authors.
 *
 * @since 2.6.17 bbPress (r7467)
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post|false $post_after  Post object following the update.
 * @param WP_Post|false $post_before Post object before the update.
 *
 * @return void
 */
function bbp_recalculate_engagements_on_post_author_change( $post_id = 0, $post_after = false, $post_before = false ) {
	// Bail if the post update has no complete object pair
	if ( ! ( $post_after instanceof WP_Post ) || ! ( $post_before instanceof WP_Post ) ) {
		return;
	}

	// Bail if the author did not change
	if ( $post_after->post_author === $post_before->post_author ) {
		return;
	}

	// Get the topic ID from a topic or reply
	if ( bbp_get_topic_post_type() === $post_after->post_type ) {
		$topic_id = $post_id;
	} elseif ( bbp_get_reply_post_type() === $post_after->post_type ) {
		$topic_id = bbp_get_reply_topic_id( $post_id );
	} else {
		return;
	}

	// Recalculate engagements and their count
	bbp_recalculate_topic_engagements( $topic_id );
	bbp_update_topic_voice_count( $topic_id );
}

/**
 * Update counts and engagements when a deleted user's posts are reassigned.
 *
 * WordPress reassigns post authors directly in the database, bypassing the
 * normal post update actions. Record affected topics before that write, then
 * repair the replacement user's counts and those topics after it completes.
 *
 * @since 2.6.17 bbPress (r7467)
 *
 * @param int      $user_id  ID of the user being deleted.
 * @param int|null $reassign ID of the user receiving the posts.
 *
 * @return void
 */
function bbp_update_counts_on_user_reassignment( $user_id = 0, $reassign = null ) {
	/** @var array<string, array<int>> $topic_ids */
	static $topic_ids = array();

	$user_id = (int) $user_id;
	$reassign = (int) $reassign;

	// Bail if posts are not being reassigned to another user
	if ( empty( $user_id ) || empty( $reassign ) || ( $user_id === $reassign ) ) {
		return;
	}

	$key = get_current_blog_id() . ':' . $user_id . ':' . $reassign;

	// Record affected topics before WordPress changes their authors directly
	if ( 'delete_user' === current_filter() ) {
		$bbp_db     = bbp_db();
		$topic_type = bbp_get_topic_post_type();
		$reply_type = bbp_get_reply_post_type();
		$query      = $bbp_db->prepare(
			"SELECT DISTINCT CASE WHEN post_type = %s THEN ID ELSE post_parent END FROM {$bbp_db->posts} WHERE post_author = %d AND post_type IN ( %s, %s )",
			$topic_type,
			$user_id,
			$topic_type,
			$reply_type
		);

		$rows              = $bbp_db->get_col( $query );
		$topic_ids[ $key ] = array();
		if ( is_array( $rows ) ) {
			$topic_ids[ $key ] = bbp_parse_id_list( array_filter( $rows ) );
		}
		return;
	}

	// Bail unless WordPress completed the reassignment recorded above
	if ( ( 'deleted_user' !== current_filter() ) || ! isset( $topic_ids[ $key ] ) ) {
		return;
	}

	$affected_topic_ids = $topic_ids[ $key ];
	unset( $topic_ids[ $key ] );

	// Bail if the deleted user did not author any topics or replies
	if ( empty( $affected_topic_ids ) ) {
		return;
	}

	// Recount contributions for the replacement user
	bbp_update_user_topic_count( $reassign, bbp_get_user_topic_count_raw( $reassign ) );
	bbp_update_user_reply_count( $reassign, bbp_get_user_reply_count_raw( $reassign ) );

	// Rebuild engagements and voices for each affected topic
	foreach ( $affected_topic_ids as $topic_id ) {
		bbp_recalculate_topic_engagements( $topic_id, true );
		bbp_update_topic_voice_count( $topic_id );
	}
}

/**
 * Helper function used to increase (by one) the count of topics for a user when
 * a topic is published.
 *
 * @since 2.6.0 bbPress (r5309)
 *
 * @param int $topic_id Topic ID.
 * @return int|bool Result of the user option update or count bump.
 */
function bbp_increase_user_topic_count( $topic_id = 0 ) {

	// Bail if topic is not public
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	$user_id = bbp_get_topic_author_id( $topic_id );
	return bbp_bump_user_topic_count( $user_id, 1 );
}

/**
 * Helper function used to increase (by one) the count of replies for a user when
 * a reply is published.
 *
 * @since 2.6.0 bbPress (r5309)
 *
 * @param int $reply_id Reply ID.
 * @return int|bool Result of the user option update or count bump.
 */
function bbp_increase_user_reply_count( $reply_id = 0 ) {

	// Bail if reply is not public
	if ( ! bbp_is_reply_public( $reply_id ) ) {
		return false;
	}

	$user_id = bbp_get_reply_author_id( $reply_id );
	return bbp_bump_user_reply_count( $user_id, 1 );
}

/**
 * Helper function used to decrease (by one) the count of topics for a user when
 * a topic is unpublished.
 *
 * @since 2.6.0 bbPress (r5309)
 *
 * @param int $topic_id Topic ID.
 * @return int|bool Result of the user option update or count bump.
 */
function bbp_decrease_user_topic_count( $topic_id = 0 ) {

	// Bail if topic is not public
	if ( ! bbp_is_topic_public( $topic_id ) ) {
		return false;
	}

	$user_id = bbp_get_topic_author_id( $topic_id );
	return bbp_bump_user_topic_count( $user_id, -1 );
}

/**
 * Helper function used to decrease (by one) the count of replies for a user when
 * a reply is unpublished.
 *
 * @since 2.6.0 bbPress (r5309)
 *
 * @param int $reply_id Reply ID.
 * @return int|bool Result of the user option update or count bump.
 */
function bbp_decrease_user_reply_count( $reply_id = 0 ) {

	// Bail if reply is not public
	if ( ! bbp_is_reply_public( $reply_id ) ) {
		return false;
	}

	$user_id = bbp_get_reply_author_id( $reply_id );
	return bbp_bump_user_reply_count( $user_id, -1 );
}

/** Permissions ***************************************************************/

/**
 * Redirect if unauthorized user is attempting to edit another user.
 *
 * This is hooked to 'bbp_template_redirect' and controls the conditions under
 * which a user can edit another user (or themselves.) If these conditions are
 * met, we assume a user cannot perform this task, and look for ways they can
 * earn the ability to access this template.
 *
 * @since 2.1.0 bbPress (r3607)
 *
 * @return void
 */
function bbp_check_user_edit() {

	// Bail if not editing a user
	if ( ! bbp_is_single_user_edit() ) {
		return;
	}

	// Default to false
	$redirect = true;
	$user_id  = bbp_get_displayed_user_id();

	// Allow user to edit their own profile
	if ( bbp_is_user_home_edit() ) {
		$redirect = false;

	// Allow if current user can edit the displayed user
	} elseif ( current_user_can( 'edit_user', $user_id ) ) {
		$redirect = false;

	// Allow if user can manage network users, or edit-any is enabled
	} elseif ( current_user_can( 'manage_network_users' ) || apply_filters( 'enable_edit_any_user_configuration', false ) ) {
		$redirect = false;
	}

	// Allow conclusion to be overridden

	/**
	 * Filters whether the user-edit request should redirect.
	 *
	 * @since 2.0.2 bbPress (r3605)
	 *
	 * @param bool $redirect Whether the user-edit request should redirect.
	 * @param int $user_id User id.
	 */
	$redirect = (bool) apply_filters( 'bbp_check_user_edit', $redirect, $user_id );

	// Bail if not redirecting
	if ( false === $redirect ) {
		return;
	}

	// Filter redirect URL
	$profile_url = bbp_get_user_profile_url( $user_id );

	/**
	 * Filters the redirect URL after editing a user.
	 *
	 * @since 2.6.0 bbPress (r5657)
	 *
	 * @param string|false $profile_url The redirect URL after editing a user.
	 * @param int $user_id User id.
	 */
	$redirect_to = apply_filters( 'bbp_check_user_edit_redirect_to', $profile_url, $user_id );

	// Redirect
	bbp_redirect( $redirect_to );
}

/**
 * Check if a user is blocked, or cannot spectate the forums.
 *
 * @since 2.2.0 bbPress (r4316)
 *
 * @return void
 */
function bbp_forum_enforce_blocked() {

	// Bail if not logged in or keymaster
	if ( ! is_user_logged_in() || bbp_is_user_keymaster() ) {
		return;
	}

	// Set 404 if in bbPress and user cannot spectate
	if ( is_bbpress() && ! current_user_can( 'spectate' ) ) {
		bbp_set_404();
	}
}

/** Sanitization **************************************************************/

/**
 * Sanitize displayed user data, when viewing and editing any user.
 *
 * This somewhat monolithic function handles the escaping and sanitization of
 * user data for a bbPress profile. There are two reasons this all happens here:
 *
 * 1. bbPress took a similar approach to WordPress, and funnels all user profile
 *    data through a central helper. This eventually calls sanitize_user_field()
 *    which applies a few context based filters, which some third party plugins
 *    might be relying on bbPress to play nicely with.
 *
 * 2. Early versions of bbPress 2.x templates did not escape this data meaning
 *    a backwards compatible approach like this one was necessary to protect
 *    existing installations that may have custom template parts.
 *
 * @since 2.6.0 bbPress (r5369)
 *
 * @param string $value   User field value.
 * @param string $field   User field name.
 * @param string $context Sanitization context.
 * @return string
 */
function bbp_sanitize_displayed_user_field( $value = '', $field = '', $context = 'display' ) {

	// Bail if not editing or displaying (maybe we'll do more here later)
	if ( ! in_array( $context, array( 'edit', 'display' ), true ) ) {
		return $value;
	}

	// By default, no filter set (consider making this an array later)
	$filter = false;

	// Big switch statement to decide which user field we're sanitizing and how
	switch ( $field ) {

		// Description is a paragraph
		case 'description' :
			$filter = ( 'edit' === $context ) ? '' : 'wp_kses_data';
			break;

		// Email addresses are sanitized with a specific function
		case 'user_email'  :
			$filter = 'sanitize_email';
			break;

		// Name & login fields
		case 'user_login'   :
		case 'display_name' :
		case 'first_name'   :
		case 'last_name'    :
		case 'nickname'     :
			$filter = ( 'edit' === $context ) ? 'esc_attr' : 'esc_html';
			break;

		// wp-includes/default-filters.php escapes this for us via esc_url()
		case 'user_url' :
			break;
	}

	// Run any applicable filters on the value
	if ( ! empty( $filter ) ) {
		$value = call_user_func( $filter, $value );
	}

	return $value;
}

/** Converter *****************************************************************/

/**
 * Convert passwords from previous platform encryption to WordPress encryption.
 *
 * @since 2.1.0 bbPress (r4072)
 * @since 2.6.10 bbPress (r7245) Switched from direct query to get_user_by()
 * @since 2.6.18 bbPress (r7547) Improved input handling and email login support.
 *
 * @return void
 */
function bbp_user_maybe_convert_pass() {

	// Sanitize login
	$login = isset( $_POST['log'] ) && is_string( $_POST['log'] )
		? sanitize_user( wp_unslash( $_POST['log'] ) )
		: '';

	// Unslash password without changing its literal value
	$wp_pass = isset( $_POST['pwd'] ) && is_string( $_POST['pwd'] )
		? $_POST['pwd']
		: '';
	$pass    = wp_unslash( $wp_pass );

	// Match WordPress's default password limit before invoking a legacy converter.
	if ( strlen( $wp_pass ) > 4096 ) {
		return;
	}

	// Bail if no username or password
	if ( '' === $login || '' === $pass ) {
		return;
	}

	// Get user by login...
	$user = get_user_by( 'login', $login );

	// ...or get user by email
	if ( empty( $user ) && strpos( $login, '@' ) ) {
		$user = get_user_by( 'email', $login );
	}

	// Bail if no user
	if ( empty( $user ) ) {
		return;
	}

	// Get converter class from usermeta
	$class             = get_user_meta( $user->ID, '_bbp_class', true );
	$has_password_meta = metadata_exists( 'user', $user->ID, '_bbp_password' );
	$user_pass_class   = false;

	// Older imports may have password metadata without a converter class. Use
	// the saved import platform as a candidate; its password callback still
	// needs to verify the stored legacy hash before changing the account.
	if ( empty( $class ) && $has_password_meta ) {
		$class = get_option( '_bbp_converter_platform' );
	}

	// Completed Drupal 7 and PHPWind imports stored source data directly in
	// user_pass and removed temporary password metadata. Their callbacks must
	// verify the legacy value before changing the account.
	if ( ! $has_password_meta ) {
		if ( empty( $class ) && in_array( get_option( '_bbp_converter_platform' ), array( 'Drupal7', 'PHPWind' ), true ) ) {
			$class = get_option( '_bbp_converter_platform' );
		}

		$user_pass_class = in_array( $class, array( 'Drupal7', 'PHPWind' ), true );
	}

	// Bail if no converter class
	if ( empty( $class ) || ! is_string( $class ) ) {
		return;
	}

	// Setup the converter
	bbp_setup_converter();

	// Try to instantiate the converter class
	$converter = bbp_new_converter( $class );

	// Bail if no converter
	if ( empty( $converter ) ) {
		return;
	}

	// Try to upgrade a password stored directly in the users table
	if ( $user_pass_class && ( $converter instanceof BBP_Converter_Base ) && method_exists( $converter, 'callback_user_pass' ) ) {
		$converter->callback_user_pass( $user, $pass, $wp_pass );

	// Try to call the password conversion callback method
	} elseif ( $converter instanceof BBP_Converter_Base ) {
		$converter->callback_pass( $user->user_login, $pass, $wp_pass );
	}
}
