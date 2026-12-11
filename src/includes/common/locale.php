<?php

/**
 * bbPress Localization.
 *
 * @package bbPress
 * @subpackage Localization
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Translates role name.
 *
 * Since the role names are in the database and not in the source there
 * are dummy gettext calls to get them into the POT file and this function
 * properly translates them back.
 *
 * WordPress's translate_user_role() also handles older installs that keep
 * role names in the 'Role name|User role' format.
 *
 * @see translate_user_role()
 *
 * @since 2.6.0 bbPress (r6118)
 *
 * @param string $name The role name.
 * @return string Translated role name on success, original name on failure.
 */
function bbp_translate_user_role( $name ) {
	return translate_user_role( $name, 'bbpress' );
}

/**
 * Dummy gettext calls to get strings in the catalog.
 *
 * @since 2.6.0 bbPress (r6118)
 *
 * @return void
 */
function bbp_dummy_role_names() {

	/* translators: user role */
	_x( 'Keymaster', 'User role', 'bbpress' );

	/* translators: user role */
	_x( 'Moderator', 'User role', 'bbpress' );

	/* translators: user role */
	_x( 'Participant', 'User role', 'bbpress' );

	/* translators: user role */
	_x( 'Spectator', 'User role', 'bbpress' );

	/* translators: user role */
	_x( 'Blocked', 'User role', 'bbpress' );
}
