<?php

/**
 * bbPress Signups
 *
 * This file contains functions for assisting with adding forum data to user
 * accounts during signup, account creation, and invitation.
 *
 * @package bbPress
 * @subpackage Signups
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Output the forum-role field when adding a new user.
 *
 * @since 2.6.0 bbPress (r6675)
 * @return void
 */
function bbp_add_user_form_role_field() {

	// Bail if current user cannot promote users
	if ( ! current_user_can( 'promote_users' ) ) {
		return;
	} ?>

	<table class="form-table">
		<tr class="form-field">
			<th scope="row"><label for="bbp-forums-role"><?php esc_html_e( 'Forum Role', 'bbpress' ); ?></label></th>
			<td><?php

				// Default user role
				$default_role  = isset( $_POST['bbp-forums-role'] )
					? sanitize_key( $_POST['bbp-forums-role'] )
					: bbp_get_default_role();

				// Get the forum roles the current user may assign
				$dynamic_roles = bbp_get_user_editable_forum_roles();

				// Only keymasters can set other keymasters
				if ( ! bbp_is_user_keymaster() ) {
					unset( $dynamic_roles[ bbp_get_keymaster_role() ] );
				} ?>

				<select name="bbp-forums-role" id="bbp-forums-role">

					<?php foreach ( $dynamic_roles as $role => $details ) : ?>

						<option <?php selected( $default_role, $role ); ?> value="<?php echo esc_attr( $role ); ?>"><?php echo bbp_translate_user_role( $details['name'] ); ?></option>

					<?php endforeach; ?>

				</select>
			</td>
		</tr>
	</table>

<?php
}

/**
 * Maybe add forum role to signup meta array.
 *
 * @since 2.6.0 bbPress (r6675)
 *
 * @param array<string, mixed> $meta The signup meta.
 *
 * @return array<string, mixed>
 */
function bbp_user_add_role_to_signup_meta( $meta = array() ) {

	// Bail if already added
	if ( ! empty( $meta['bbp_new_role'] ) ) {
		return $meta;
	}

	// Role to validate
	$to_validate = ! empty( $_POST['bbp-forums-role'] ) && is_string( $_POST['bbp-forums-role'] )
		? sanitize_key( $_POST['bbp-forums-role'] )
		: '';

	// Validate the signup role
	$valid_role = bbp_validate_registration_role( $to_validate );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return $meta;
	}

	// Add role to meta
	$meta['bbp_new_role'] = $valid_role;

	// Return meta
	return $meta;
}

/**
 * Add forum meta data when inviting a user to a site.
 *
 * @since 2.6.0 bbPress (r6675)
 *
 * @param int|string $user_id     The invited user's ID, or an empty string.
 * @param string     $role        The role of the invited user.
 * @param string     $newuser_key The key of the invitation.
 *
 * @return void
 */
function bbp_user_add_role_on_invite( $user_id = '', $role = '', $newuser_key = '' ) {

	// Role to validate
	$to_validate = ! empty( $_POST['bbp-forums-role'] ) && is_string( $_POST['bbp-forums-role'] )
		? sanitize_key( $_POST['bbp-forums-role'] )
		: '';

	// Validate the signup role
	$valid_role = bbp_validate_registration_role( $to_validate );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	// Bail if malformed user key
	if ( empty( $newuser_key ) || ! is_string( $newuser_key ) ) {
		return;
	}

	// Option key
	$option_key = 'new_user_' . $newuser_key;

	// Get the user option
	$user_option = get_option( $option_key, array() );
	if ( ! is_array( $user_option ) ) {
		$user_option = array();
	}

	// Add the new role
	$user_option['bbp_new_role'] = $valid_role;

	// Update the invitation
	update_option( $option_key, $user_option );
}

/**
 * Single-site handler for adding a new user.
 *
 * @since 2.6.0 bbPress (r6675)
 *
 * @param int|string $user_id The user ID, or an empty string.
 *
 * @return void
 */
function bbp_user_add_role_on_register( $user_id = '' ) {

	// Role to validate
	$to_validate = ! empty( $_POST['bbp-forums-role'] ) && is_string( $_POST['bbp-forums-role'] )
		? sanitize_key( $_POST['bbp-forums-role'] )
		: '';

	// Validate the signup role
	$valid_role = bbp_validate_registration_role( $to_validate );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	// Set only a valid role; an empty filtered value must not remove one.
	if ( bbp_is_valid_role( $valid_role ) ) {
		bbp_set_user_role( (int) $user_id, $valid_role );
	}
}

/**
 * Multi-site handler for adding a new user.
 *
 * @since 2.6.0 bbPress (r6675)
 *
 * @param int    $user_id  User ID.
 * @param string $password User password.
 * @param array<string, mixed>  $meta     Array of metadata.
 *
 * @return void
 */
function bbp_user_add_role_on_activate( $user_id = 0, $password = '', $meta = array() ) {

	// Role to validate
	$to_validate = ! empty( $meta['bbp_new_role'] ) && is_string( $meta['bbp_new_role'] )
		? sanitize_key( $meta['bbp_new_role'] )
		: '';

	// Validate the signup role
	$valid_role = bbp_validate_activation_role( $to_validate );

	// Bail if errors
	if ( bbp_has_errors() ) {
		return;
	}

	// Set only a valid role; an empty filtered value must not remove one.
	if ( bbp_is_valid_role( $valid_role ) ) {
		bbp_set_user_role( $user_id, $valid_role );
	}
}

/** Validators ****************************************************************/

/**
 * Validate the Forum role during signup
 *
 * This helper function performs a number of generic checks, and encapsulates
 * the logic used to validate if a Forum Role is valid, typically during new
 * user registration, but also when adding an existing user to a site in
 * Multisite installations.
 *
 * @since 2.6.5 bbPress (r7086)
 *
 * @param string|false $to_validate A role ID to validate, or false when unavailable.
 *
 * @return string A valid role ID, or empty string on error.
 */
function bbp_validate_signup_role( $to_validate = '' ) {

	// Default return value
	$retval = '';

	// Add error if role is empty
	if ( empty( $to_validate ) ) {
		bbp_add_error( 'bbp_signup_role_empty', __( '<strong>Error</strong>: Empty role.', 'bbpress' ) );
	}

	// Add error if posted role is not a valid role
	if ( ! bbp_is_valid_role( $to_validate ) ) {
		bbp_add_error( 'bbp_signup_role_invalid', __( '<strong>Error</strong>: Invalid role.', 'bbpress' ) );
	}

	// If no errors, set return value to the role to validate
	if ( ! bbp_has_errors() ) {
		$retval = $to_validate;
	}

	/**
	 * Filters the validated signup role.
	 *
	 * @since 2.6.5 bbPress (r7086)
	 *
	 * @param string|false $retval The valid role ID if validation passes; otherwise, an empty string or false.
	 * @param string|false $to_validate The role ID that was validated, or false when unavailable.
	 */
	return (string) apply_filters( 'bbp_validate_signup_role', $retval, $to_validate );
}

/**
 * Validate the Forum role during the registration process.
 *
 * @since 2.6.5 bbPress (r7086)
 *
 * @param string $to_validate A role ID to validate.
 *
 * @return string A valid role ID, or empty string on error.
 */
function bbp_validate_registration_role( $to_validate = '' ) {

	// Default return value
	$retval = bbp_get_default_role();

	/**
	 * Conditionally accept admin-area posted values for capable users. This is
	 * to allow for Site/Network Admins to assign a forum role when inviting
	 * or creating a new User account. Only editable roles may be chosen, and
	 * only keymasters can assign keymasters.
	 */
	if (
		is_admin()
		&& current_user_can( 'promote_users' )
		&& ( bbp_is_user_keymaster() || ( bbp_get_keymaster_role() !== $to_validate ) )
		&& array_key_exists( $to_validate, bbp_get_user_editable_forum_roles() )
	) {
		$retval = $to_validate;
	}

	// Validate & return
	return bbp_validate_signup_role( $retval );
}

/**
 * Validate the Forum role during multisite activation.
 *
 * This function exists simply for parity with registrations, and to maintain an
 * intentional layer of abstraction from the more generic function it uses.
 *
 * Note: this will not fire inside of wp-activate.php unless it is hooked in
 * during sunrise.php, and is considered an advanced use-case.
 *
 * @since 2.6.5 bbPress (r7086)
 *
 * @param string $to_validate A role ID to validate.
 *
 * @return string A valid role ID, or empty string on error.
 */
function bbp_validate_activation_role( $to_validate = '' ) {

	// Validate & return
	return bbp_validate_signup_role( $to_validate );
}
