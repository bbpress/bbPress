<?php

/**
 * bbPress Updater.
 *
 * @package bbPress
 * @subpackage Core
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * If there is no raw DB version, this is the first installation.
 *
 * @since 2.1.0 bbPress (r3765)
 *
 * @return bool True if update, False if not.
 */
function bbp_is_install() {
	return ! bbp_get_db_version_raw();
}

/**
 * Compare the bbPress version to the DB version to determine if updating.
 *
 * @since 2.0.0 bbPress (r3421)
 *
 * @return bool True if update, False if not.
 */
function bbp_is_update() {
	$raw    = (int) bbp_get_db_version_raw();
	$cur    = (int) bbp_get_db_version();
	$retval = (bool) ( $raw < $cur );
	return $retval;
}

/**
 * Determine if bbPress is being activated.
 *
 * Note that this function currently is not used in bbPress core and is here
 * for third party plugins to use to check for bbPress activation.
 *
 * @since 2.0.0 bbPress (r3421)
 *
 * @global string $pagenow The filename of the current screen.
 *
 * @param string $basename Plugin base name.
 *
 * @return bool True if activating bbPress, false if not.
 */
function bbp_is_activation( $basename = '' ) {
	global $pagenow;

	$bbp    = bbpress();
	$action = false;

	// Bail if not in admin/plugins
	if ( ! ( is_admin() && ( 'plugins.php' === $pagenow ) ) ) {
		return false;
	}

	if ( ! empty( $_REQUEST['action'] ) && ( '-1' !== $_REQUEST['action'] ) ) {
		$action = $_REQUEST['action'];
	} elseif ( ! empty( $_REQUEST['action2'] ) && ( '-1' !== $_REQUEST['action2'] ) ) {
		$action = $_REQUEST['action2'];
	}

	// Bail if not activating
	if ( empty( $action ) || ! in_array( $action, array( 'activate', 'activate-selected' ), true ) ) {
		return false;
	}

	// The plugin(s) being activated
	if ( 'activate' === $action ) {
		$plugins = isset( $_GET['plugin'] ) ? array( $_GET['plugin'] ) : array();
	} else {
		$plugins = isset( $_POST['checked'] ) ? (array) $_POST['checked'] : array();
	}

	// Set basename if empty
	if ( empty( $basename ) && ! empty( $bbp->basename ) ) {
		$basename = $bbp->basename;
	}

	// Bail if no basename
	if ( empty( $basename ) ) {
		return false;
	}

	// Is bbPress being activated?
	return in_array( $basename, $plugins, true );
}

/**
 * Determine if bbPress is being deactivated.
 *
 * @since 2.0.0 bbPress (r3421)
 *
 * @global string $pagenow The filename of the current screen.
 *
 * @param string $basename Plugin base name.
 *
 * @return bool True if deactivating bbPress, false if not.
 */
function bbp_is_deactivation( $basename = '' ) {
	global $pagenow;

	$bbp    = bbpress();
	$action = false;

	// Bail if not in admin/plugins
	if ( ! ( is_admin() && ( 'plugins.php' === $pagenow ) ) ) {
		return false;
	}

	if ( ! empty( $_REQUEST['action'] ) && ( '-1' !== $_REQUEST['action'] ) ) {
		$action = $_REQUEST['action'];
	} elseif ( ! empty( $_REQUEST['action2'] ) && ( '-1' !== $_REQUEST['action2'] ) ) {
		$action = $_REQUEST['action2'];
	}

	// Bail if not deactivating
	if ( empty( $action ) || ! in_array( $action, array( 'deactivate', 'deactivate-selected' ), true ) ) {
		return false;
	}

	// The plugin(s) being deactivated
	if ( 'deactivate' === $action ) {
		$plugins = isset( $_GET['plugin'] ) ? array( $_GET['plugin'] ) : array();
	} else {
		$plugins = isset( $_POST['checked'] ) ? (array) $_POST['checked'] : array();
	}

	// Set basename if empty
	if ( empty( $basename ) && ! empty( $bbp->basename ) ) {
		$basename = $bbp->basename;
	}

	// Bail if no basename
	if ( empty( $basename ) ) {
		return false;
	}

	// Is bbPress being deactivated?
	return in_array( $basename, $plugins, true );
}

/**
 * Update the DB to the latest version.
 *
 * @since 2.0.0 bbPress (r3421)
 *
 * @return void
 */
function bbp_version_bump() {
	// Remember the original delivery defaults before changing the database version.
	if ( ! get_option( '_bbp_subscription_delivery', array() ) ) {
		update_option( '_bbp_subscription_delivery', bbp_get_subscription_delivery( 'edit' ) );
	}

	update_option( '_bbp_db_version', bbp_get_db_version() );
}

/**
 * Setup the bbPress updater.
 *
 * @since 2.0.0 bbPress (r3419)
 * @since 2.6.19 bbPress (r7644) Moved to "bbp_current_screen" hook
 *
 * @global string $pagenow The filename of the current screen.
 *
 * @param WP_Screen|null $current_screen Current admin screen.
 * @return void
 */
function bbp_setup_updater( $current_screen = null ) {
	global $pagenow;

	// Only run during a real site or network admin screen
	if ( ! $current_screen instanceof WP_Screen ||
		( ! $current_screen->in_admin( 'site' ) && ! $current_screen->in_admin( 'network' ) ) ||
		wp_doing_ajax() ||
		in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
		return;
	}

	// Only forum keymasters and site administrators may start an upgrade
	if ( ! current_user_can( 'bbp_tools_upgrade_page' ) && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Bail if no update needed
	if ( ! bbp_is_update() ) {
		return;
	}

	// Call the automated updater
	bbp_version_updater();
}

/**
 * Runs when a new site is created in a multisite network, and bbPress is active
 * on that site (hooked to `bbp_new_site`).
 *
 * @since 2.6.0 bbPress (r6780)
 *
 * @param int $site_id Side id.
 * @return void
 */
function bbp_setup_new_site( $site_id = 0 ) {

	// Look for initial content
	$create = is_multisite()
		? get_blog_option( $site_id, '_bbp_flag_initial_content', false )
		: get_option( '_bbp_flag_initial_content', false );

	// Maybe create the initial content
	if ( ! empty( $create ) ) {
		bbp_create_initial_content();

		// Disable future initial content creation
		is_multisite()
			? update_blog_option( $site_id, '_bbp_flag_initial_content', false )
			: update_option( '_bbp_flag_initial_content', false );
	}
}

/**
 * Create a default forum, topic, and reply.
 *
 * @since 2.1.0 bbPress (r3768)
 *
 * @param array<string, mixed> $args Arguments to override default values.
 * @return array{forum_id: int|false, topic_id: int|false, reply_id: int|false} Insertion results keyed by type.
 */
function bbp_create_initial_content( $args = array() ) {

	// Cannot use bbp_get_current_user_id() during activation process
	$user_id = get_current_user_id();

	// Parse arguments against default values
	$r = bbp_parse_args(
		$args,
		array(
			'forum_author'  => $user_id,
			'forum_parent'  => 0,
			'forum_status'  => 'publish',
			'forum_title'   => esc_html__( 'General',            'bbpress' ),
			'forum_content' => esc_html__( 'General Discussion', 'bbpress' ),

			'topic_author'  => $user_id,
			'topic_title'   => esc_html__( 'Hello World!',                                  'bbpress' ),
			'topic_content' => esc_html__( 'This is the very first topic in these forums.', 'bbpress' ),

			'reply_author'  => $user_id,
			'reply_content' => esc_html__( 'And this is the very first reply.', 'bbpress' ),
		),
		'create_initial_content'
	);

	// Use the same time for each post
	// phpcs:disable WordPress.DateTime.RestrictedFunctions.date_date
	$current_time = time();
	$forum_time   = date( 'Y-m-d H:i:s', $current_time - 60 * 60 * 80 );
	$topic_time   = date( 'Y-m-d H:i:s', $current_time - 60 * 60 * 60 );
	$reply_time   = date( 'Y-m-d H:i:s', $current_time - 60 * 60 * 40 );
	// phpcs:enable

	// Create the initial forum
	$forum_id = bbp_insert_forum(
		array(
			'post_author'  => $r['forum_author'],
			'post_parent'  => $r['forum_parent'],
			'post_status'  => $r['forum_status'],
			'post_title'   => $r['forum_title'],
			'post_content' => $r['forum_content'],
			'post_date'    => $forum_time
		)
	);

	// Create the initial topic
	$topic_id = bbp_insert_topic(
		array(
			'post_author'  => $r['topic_author'],
			'post_parent'  => $forum_id,
			'post_title'   => $r['topic_title'],
			'post_content' => $r['topic_content'],
			'post_date'    => $topic_time,
		),
		array(
			'forum_id' => $forum_id
		)
	);

	// Create the initial reply
	$reply_id = bbp_insert_reply(
		array(
			'post_author'  => $r['reply_author'],
			'post_parent'  => $topic_id,
			'post_content' => $r['reply_content'],
			'post_date'    => $reply_time
		),
		array(
			'forum_id' => $forum_id,
			'topic_id' => $topic_id
		)
	);

	return array(
		'forum_id' => $forum_id,
		'topic_id' => $topic_id,
		'reply_id' => $reply_id
	);
}

/**
 * The version updater looks at what the current database version is, and
 * runs whatever other code is needed.
 *
 * This is most-often used when the data schema changes, but should also be used
 * to correct issues with bbPress meta-data silently on software update.
 *
 * @since 2.2.0 bbPress (r4105)
 *
 * @return false|null False when an upgrade must remain pending, otherwise null.
 */
function bbp_version_updater() {
	$safe_to_bump = true;

	/**
	 * Filters the shared time budget for automatic tools in one update request.
	 *
	 * A zero value disables the shared deadline. Individual tools retain their
	 * own batch and time limits.
	 *
	 * @since 2.7.0 bbPress (r8350)
	 *
	 * @param float $seconds Maximum elapsed seconds for all automatic tools.
	 */
	$automatic_time_limit = (float) apply_filters( 'bbp_admin_repair_tool_automatic_update_time_limit', 20 );
	bbp_admin_repair_tool_automatic_deadline( $automatic_time_limit > 0 ? microtime( true ) + $automatic_time_limit : 0 );

	// Get the raw database version
	$raw_db_version = (int) bbp_get_db_version_raw();

	// Only run updater if previous installation exists
	if ( ! empty( $raw_db_version ) ) {
		// Discard converter progress SQL saved by older password upgrades.
		if ( $raw_db_version < 264 ) {
			delete_option( '_bbp_converter_query' );
		}

		/** 2.0 Branch ********************************************************/

		// 2.0, 2.0.1, 2.0.2, 2.0.3
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
		if ( $raw_db_version < 200 ) {
			// No changes
		}

		/** 2.1 Branch ********************************************************/

		// 2.1, 2.1.1
		if ( $raw_db_version < 211 ) {

			/**
			 * Repair private and hidden forum data
			 *
			 * @link https://bbpress.trac.wordpress.org/ticket/1891
			 */
			$safe_to_bump = bbp_run_required_upgrade( 'bbp-sync-forum-visibility', 'bbp_admin_repair_forum_visibility' );
		}

		/** 2.2 Branch ********************************************************/

		// 2.2.x
		if ( $raw_db_version < 220 ) {

			// Remove any old bbPress roles
			bbp_remove_roles();

			// Remove capabilities
			bbp_remove_caps();
		}

		/** 2.3 Branch ********************************************************/

		// 2.3.x
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
		if ( $raw_db_version < 230 ) {
			// No changes
		}

		/** 2.4 Branch ********************************************************/

		// 2.4.x
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
		if ( $raw_db_version < 240 ) {
			// No changes
		}

		/** 2.5 Branch ********************************************************/

		// 2.5.x
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
		if ( $raw_db_version < 250 ) {
			// No changes
		}

		/** 2.6 Branch ********************************************************/

		// Smaller installs run the upgrades directly
		if ( ! bbp_is_large_install() ) {

			/**
			 * Upgrade user favorites and subscriptions
			 */
			if ( $raw_db_version < 261 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-favorites-move', 'bbp_admin_upgrade_user_favorites' ) && $safe_to_bump;
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-topic-subscriptions-move', 'bbp_admin_upgrade_user_topic_subscriptions' ) && $safe_to_bump;
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-forum-subscriptions-move', 'bbp_admin_upgrade_user_forum_subscriptions' ) && $safe_to_bump;
			}

			/**
			 * Upgrade user engagements
			 */
			if ( $raw_db_version < 262 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-topic-engagements-move', 'bbp_admin_upgrade_user_engagements' ) && $safe_to_bump;
			}

			/**
			 * Repair forum hidden reply count
			 */
			if ( $raw_db_version < 263 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-forum-hidden-replies', 'bbp_admin_repair_forum_hidden_reply_count' ) && $safe_to_bump;
			}

		// Large installs require manual intervention
		} else {

			/**
			 * Upgrade user favorites and subscriptions
			 */
			if ( $raw_db_version < 261 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-favorites-move' ) && $safe_to_bump;
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-topic-subscriptions-move' ) && $safe_to_bump;
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-forum-subscriptions-move' ) && $safe_to_bump;

				// Set strategy to pre-2.6 on large network
				update_option( '_bbp_engagements_strategy', 'user' );
			}

			/**
			 * Upgrade user engagements
			 */
			if ( $raw_db_version < 262 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-topic-engagements-move' ) && $safe_to_bump;

				// Set strategy to pre-2.6 on large network
				update_option( '_bbp_engagements_strategy', 'user' );
			}

			/**
			 * Upgrade user engagements
			 */
			if ( $raw_db_version < 263 ) {
				$safe_to_bump = bbp_run_required_upgrade( 'bbp-forum-hidden-replies' ) && $safe_to_bump;
			}
		}

		/** 2.7 Branch ********************************************************/

		// Backfill small sites automatically; leave larger or unfinished scans pending.
		if ( $raw_db_version < 270 ) {
			$mentions          = get_option( '_bbp_mention_backfill', array() );
			$backfill_complete = is_array( $mentions ) && ! empty( $mentions['complete'] );
			if ( ! $backfill_complete ) {
				if ( bbp_is_large_install() ) {
					$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-mentions' ) && $safe_to_bump;
				} else {
					$safe_to_bump = bbp_run_required_upgrade( 'bbp-user-mentions', 'bbp_admin_upgrade_user_mentions_automatically' ) && $safe_to_bump;
				}
			}
		}

		// Recalculate stored reply positions left by older hidden replies.
		if ( $raw_db_version < 271 ) {
			$callback     = bbp_is_large_install() ? '' : 'bbp_admin_repair_reply_menu_order';
			$safe_to_bump = bbp_run_required_upgrade( 'bbp-sync-all-reply-positions', $callback ) && $safe_to_bump;
		}
	}

	/** All done! *************************************************************/

	// Do not acknowledge lost pending work by advancing the database version.
	if ( ! $safe_to_bump ) {
		bbp_admin_repair_tool_automatic_deadline( 0 );
		return false;
	}
	bbp_admin_repair_tool_automatic_deadline( 0 );

	// Bump the version
	bbp_version_bump();

	// Delete rewrite rules to force a flush
	bbp_delete_rewrite_rules();

	return null;
}

/**
 * Redirect user to the "What's New" page on activation.
 *
 * @since 2.2.0 bbPress (r4390)
 *
 * @internal Used internally to redirect bbPress to the about page on activation.
 *
 * @return void
 */
function bbp_add_activation_redirect() {

	// Bail if activating from network, or bulk
	if ( is_network_admin() || isset( $_GET['activate-multi'] ) ) {
		return;
	}

	// Add the redirect trigger
	update_user_option( get_current_user_id(), '_bbp_activation_redirect', true );
}

/**
 * Redirect user to "What's New" page on activation.
 *
 * @since 2.2.0 bbPress (r4390)
 *
 * @internal Used internally to redirect bbPress to the about page on activation.
 *
 * @return void
 */
function bbp_do_activation_redirect() {

	// Bail if no redirect trigger
	if ( ! get_user_option( '_bbp_activation_redirect' ) ) {
		return;
	}

	// Delete the redirect trigger
	delete_user_option( get_current_user_id(), '_bbp_activation_redirect' );

	// Bail if activating from network, or bulk
	if ( is_network_admin() || isset( $_GET['activate-multi'] ) ) {
		return;
	}

	// Bail if the current user cannot see the about page
	if ( ! current_user_can( 'bbp_about_page' ) ) {
		return;
	}

	// Redirect to bbPress about page
	bbp_redirect( add_query_arg( array( 'page' => 'bbp-about' ), admin_url( 'index.php' ) ) );
}

/**
 * Hooked to the 'bbp_activate' action, this helper function automatically makes
 * the current user a Keymaster in the forums if they just activated bbPress,
 * regardless of the bbp_allow_global_access() setting.
 *
 * @since 2.4.0 bbPress (r4910)
 *
 * @internal Used to internally make the current user a keymaster on activation.
 *
 * @return void
 */
function bbp_make_current_user_keymaster() {

	// Catch all, to prevent premature user initialization
	if ( ! did_action( 'set_current_user' ) ) {
		return;
	}

	// Bail if not logged in or already a member of this site
	if ( ! is_user_logged_in() ) {
		return;
	}

	// Bail if the current user can't activate plugins since previous pageload
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	// Cannot use bbp_get_current_user_id() during activation process
	$user_id = get_current_user_id();

	// Get the current blog ID, to know if they should be promoted here
	$blog_id = get_current_blog_id();

	// Bail if user is not actually a member of this site
	if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
		return;
	}

	// Bail if the current user already has a forum role to prevent
	// unexpected role and capability escalation.
	if ( bbp_get_user_role( $user_id ) ) {
		return;
	}

	// Make the current user a keymaster
	bbp_set_user_role( $user_id, bbp_get_keymaster_role() );

	// Reload the current user so caps apply immediately
	wp_get_current_user();
}

/** Pending Upgrades **********************************************************/

/**
 * Return the number of pending upgrades.
 *
 * @since 2.6.0 bbPress (r6896)
 *
 * @param string $type Type of pending upgrades (upgrade|repair|empty).
 *
 * @return int
 */
function bbp_get_pending_upgrade_count( $type = '' ) {
	return count( (array) bbp_get_pending_upgrades( $type ) );
}

/**
 * Return an array of pending upgrades.
 *
 * @since 2.6.0 bbPress (r6896)
 *
 * @param string $type Type of pending upgrades (upgrade|repair|empty).
 *
 * @return array<array-key, string> Pending upgrade IDs.
 */
function bbp_get_pending_upgrades( $type = '' ) {

	// Get the pending upgrades
	$retval = array_filter( (array) get_option( '_bbp_db_pending_upgrades', array() ), 'is_string' );

	// Looking for a specific type?
	if ( ! empty( $type ) ) {
		$tools   = bbp_get_admin_repair_tools( $type );
		$plucked = array_keys( wp_list_pluck( $tools, 'type' ) );
		$retval  = array_intersect( $retval, $plucked );
	}

	return (array) $retval;
}

/**
 * Serialize pending-list mutations and verify the complete stored result.
 *
 * Public add/remove helpers retain their changed/not-changed return values.
 * Internal callers can distinguish an already-correct list from a failed write.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string $upgrade_id Upgrade ID.
 * @param string $action     Add, remove, or clear.
 * @return array{saved: bool, changed: bool} Whether storage is correct and whether it changed.
 */
function bbp_update_pending_upgrade( $upgrade_id, $action = 'add' ) {
	$result = array(
		'saved'   => false,
		'changed' => false,
	);
	$lock   = bbp_acquire_option_lock( '_bbp_pending_upgrades_lock' );
	if ( false === $lock ) {
		return $result;
	}
	try {
		list( $read, $pending ) = bbp_get_raw_option( '_bbp_db_pending_upgrades', array() );
		if ( ! $read || ! in_array( $action, array( 'add', 'remove', 'clear' ), true ) ) {
			return $result;
		}
		$pending = (array) $pending;
		$current = $pending;
		$index   = array_search( $upgrade_id, $pending, true );
		if ( 'add' === $action && false === $index ) {
			$pending[] = $upgrade_id;
		} elseif ( 'remove' === $action && false !== $index ) {
			unset( $pending[ $index ] );
		}
		if ( get_option( '_bbp_db_pending_upgrades', array() ) !== $current ) {
			wp_cache_delete_multiple( array( '_bbp_db_pending_upgrades', 'alloptions', 'notoptions' ), 'options' );
		}
		$changed = 'clear' === $action ? delete_option( '_bbp_db_pending_upgrades' ) : update_option( '_bbp_db_pending_upgrades', $pending );
		list( $read, $stored, $exists ) = bbp_get_raw_option( '_bbp_db_pending_upgrades', array() );
		$result['saved']   = $read && ( 'clear' === $action ? ! $exists : $pending === $stored );
		$result['changed'] = $result['saved'] && $changed;
		if ( ! $result['saved'] ) {
			wp_cache_delete_multiple( array( '_bbp_db_pending_upgrades', 'alloptions', 'notoptions' ), 'options' );
		}
		return $result;
	} finally {
		bbp_release_option_lock( $lock );
	}
}

/**
 * Require either completed automatic work or a durably pending upgrade.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string          $tool_id  Upgrade ID.
 * @param callable|string $callback Optional automatic callback, or empty string for manual work.
 * @return bool Whether a database-version bump can safely acknowledge this tool.
 */
function bbp_run_required_upgrade( $tool_id, $callback = '' ) {
	if ( ! empty( $callback ) && bbp_admin_repair_tool_run_automatically( $tool_id, $callback ) ) {
		return true;
	}
	if ( empty( $callback ) ) {
		bbp_add_pending_upgrade( $tool_id );
	}
	list( $read, $pending ) = bbp_get_raw_option( '_bbp_db_pending_upgrades', array() );
	return $read && is_array( $pending ) && in_array( $tool_id, $pending, true );
}

/**
 * Add an upgrade ID to pending upgrades array.
 *
 * @since 2.6.0 bbPress (r6896)
 *
 * @param string $upgrade_id Upgrade identifier to add.
 * @return bool True if the pending upgrades option changed, false otherwise.
 */
function bbp_add_pending_upgrade( $upgrade_id = '' ) {
	$result = bbp_update_pending_upgrade( $upgrade_id, 'add' );
	return $result['changed'];
}

/**
 * Remove an upgrade ID from the pending upgrades array.
 *
 * @since 2.6.0 bbPress (r6896)
 *
 * @param string $upgrade_id Upgrade identifier to remove.
 * @return bool True if the pending upgrades option changed, false otherwise.
 */
function bbp_remove_pending_upgrade( $upgrade_id = '' ) {
	$result = bbp_update_pending_upgrade( $upgrade_id, 'remove' );
	return $result['changed'];
}

/**
 * Delete all pending upgrades.
 *
 * @since 2.6.0 bbPress (r6896)
 *
 * @return bool True if the pending upgrades option changed, false otherwise.
 */
function bbp_clear_pending_upgrades() {
	$result = bbp_update_pending_upgrade( '', 'clear' );
	return $result['changed'];
}

/**
 * Maybe append an upgrade count to a string.
 *
 * @since 2.6.0 bbPress (r6897)
 *
 * @param string $string Text to append count to.
 * @param string $type Type of pending upgrades (upgrade|repair|empty).
 *
 * @return string
 */
// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.stringFound -- Preserve the public parameter name for PHP 8 named arguments.
function bbp_maybe_append_pending_upgrade_count( $string = '', $type = '' ) {

	// Look for an upgrade count
	$count = bbp_get_pending_upgrade_count( $type );

	// Append the count to the string
	if ( ! empty( $count ) ) {
		$count_i18n = bbp_number_format_i18n( $count );
		if ( 'repair' === $type ) {
			/* translators: %s: Number of pending repairs. */
			$text = sprintf( _n( '%s pending repair', '%s pending repairs', $count, 'bbpress' ), $count_i18n );
		} elseif ( 'upgrade' === $type ) {
			/* translators: %s: Number of pending upgrades. */
			$text = sprintf( _n( '%s pending upgrade', '%s pending upgrades', $count, 'bbpress' ), $count_i18n );
		} else {
			/* translators: %s: Number of pending forum maintenance tasks. */
			$text = sprintf( _n( '%s pending forum maintenance task', '%s pending forum maintenance tasks', $count, 'bbpress' ), $count_i18n );
		}
		$suffix      = ' <span class="awaiting-mod bbp-menu-count count-' . absint( $count ) . '"><span class="pending-count" aria-hidden="true">' . esc_html( $count_i18n ) . '</span><span class="screen-reader-text">' . esc_html( $text ) . '</span></span>';
		$string      = "{$string}{$suffix}";
	}

	// Return the text, maybe with a count
	return $string;
}
