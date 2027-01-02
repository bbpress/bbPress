<?php

/**
 * bbPress BuddyPress Group Extension Class.
 *
 * This file is responsible for connecting bbPress to the BuddyPress Groups
 * Component. It's a great example of how to perform both simple and advanced
 * techniques to manipulate the default output provided by both.
 *
 * @package bbPress
 * @subpackage BuddyPress
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BBP_Forums_Group_Extension' ) && class_exists( 'BP_Group_Extension' ) ) :
/**
 * Loads Group Extension for Forums Component.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @package bbPress
 * @subpackage BuddyPress
 *
 * @property string $topic_slug Topic route slug.
 * @property string $reply_slug Reply route slug.
 * @property int    $create_step_position Position of the create step.
 * @property bool   $enable_create_step Whether the create step is enabled.
 * @property bool   $enable_edit_item Whether the edit item is enabled.
 */
class BBP_Forums_Group_Extension extends BP_Group_Extension {

	/**
	 * Published forums attached to BuddyPress groups.
	 *
	 * @since 2.6.21 bbPress (r8091)
	 *
	 * @var array<int>|null
	 */
	private $published_group_forum_ids = null;

	/** Methods ***************************************************************/

	/**
	 * Setup bbPress group extension variables.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 */
	public function __construct() {
		$this->setup_variables();
		$this->setup_actions();
		$this->setup_filters();

		// BuddyPress rewrites resolve the current group after initialization.
		if ( function_exists( 'bp_core_get_query_parser' ) && ( 'rewrites' === bp_core_get_query_parser() ) && ! bp_is_group() ) {
			add_action( 'bp_parse_query', array( $this, 'maybe_unset_forum_menu' ), 11 );
		} else {
			$this->maybe_unset_forum_menu();
		}

		$this->fully_loaded();
	}

	/**
	 * Setup the group forums class variables.
	 *
	 * @since 2.3.0 bbPress (r4553)
	 *
	 * @return void
	 */
	private function setup_variables() {

		// Component Name
		$this->name          = esc_html__( 'Forum', 'bbpress' );
		$this->nav_item_name = esc_html__( 'Forum', 'bbpress' );

		// Group routes use the configured slugs without the bbPress root.
		$this->slug          = bbp_get_slug_option( '_bbp_forum_slug', 'forum' );
		$this->topic_slug    = bbp_get_slug_option( '_bbp_topic_slug', 'topic' );
		$this->reply_slug    = bbp_get_slug_option( '_bbp_reply_slug', 'reply' );

		// Forum component is visible
		$this->visibility = 'public';

		// Set positions towards end
		$this->create_step_position = 15;
		$this->nav_item_position    = 10;

		// Allow create step and show in nav
		$this->enable_create_step   = true;
		$this->enable_nav_item      = true;
		$this->enable_edit_item     = true;

		// Template file to load, and action to hook display on to
		$this->template_file        = 'groups/single/plugins';
		$this->display_hook         = 'bp_template_content';
	}

	/**
	 * Setup the group forums class actions.
	 *
	 * @since 2.3.0 bbPress (r4553)
	 *
	 * @return void
	 */
	private function setup_actions() {

		// Possibly redirect
		add_action( 'bbp_template_redirect',          array( $this, 'redirect_canonical'              ) );

		// Remove group forum cap map when view is done
		add_action( 'bbp_after_group_forum_display',  array( $this, 'remove_group_forum_meta_cap_map' ) );

		// Validate group IDs when editing topics & replies
		add_action( 'bbp_edit_topic_pre_extras',      array( $this, 'validate_topic_forum_id' ) );
		add_action( 'bbp_edit_reply_pre_extras',      array( $this, 'validate_reply_to_id'    ) );

		// Validate group membership when creating topics & replies
		add_action( 'bbp_new_topic_pre_extras',       array( $this, 'validate_new_post'       ), 10, 1 );
		add_action( 'bbp_new_reply_pre_extras',       array( $this, 'validate_new_post'       ), 10, 2 );

		// Check if group-forum attributes should be changed
		add_action( 'groups_group_after_save',        array( $this, 'update_group_forum' ) );

		// bbPress needs to listen to BuddyPress group deletion
		add_action( 'groups_before_delete_group',     array( $this, 'disconnect_forum_from_group'     ) );

		// Adds a bbPress meta-box to the new BuddyPress Group Admin UI
		add_action( 'bp_groups_admin_meta_boxes',     array( $this, 'group_admin_ui_edit_screen'      ) );

		// Saves the bbPress options if they come from the BuddyPress Group Admin UI
		add_action( 'bp_group_admin_edit_after',      array( $this, 'edit_screen_save'                ) );

		// Adds a hidden input value to the "Group Settings" page
		add_action( 'bp_before_group_settings_admin', array( $this, 'group_settings_hidden_field'     ) );
	}

	/**
	 * Setup the group forums class filters.
	 *
	 * @since 2.3.0 bbPress (r4553)
	 *
	 * @return void
	 */
	private function setup_filters() {

		// Group forum pagination
		add_filter( 'bbp_topic_pagination',      array( $this, 'topic_pagination'   ) );
		add_filter( 'bbp_replies_pagination',    array( $this, 'replies_pagination' ) );
		add_filter( 'bbp_get_global_object',     array( $this, 'rewrite_pagination' ), 10, 2 );

		// Tweak the redirect field
		add_filter( 'bbp_new_topic_redirect_to', array( $this, 'new_topic_redirect_to'        ), 10, 3 );
		add_filter( 'bbp_new_reply_redirect_to', array( $this, 'new_reply_redirect_to'        ), 10, 3 );

		// Map forum/topic/reply permalinks to their groups
		add_filter( 'bbp_get_forum_permalink',   array( $this, 'map_forum_permalink_to_group' ), 10, 2 );
		add_filter( 'bbp_get_topic_permalink',   array( $this, 'map_topic_permalink_to_group' ), 10, 2 );
		add_filter( 'bbp_get_reply_permalink',   array( $this, 'map_reply_permalink_to_group' ), 10, 2 );
		add_filter( 'bbp_get_reply_url',         array( $this, 'map_reply_url_to_group'       ), 10, 3 );
		add_filter( 'bbp_get_topic_pagination',  array( $this, 'topic_loop_pagination'        ) );

		// Map topic edit links to their groups
		add_filter( 'bbp_get_topic_edit_url',     array( $this, 'map_topic_edit_url_to_group'  ), 10, 2 );

		// Map reply edit links to their groups
		add_filter( 'bbp_get_reply_edit_url',    array( $this, 'map_reply_edit_url_to_group'  ), 10, 2 );

		// Map assorted template function permalinks
		add_filter( 'post_link',                 array( $this, 'post_link'                    ), 10, 2 );
		add_filter( 'page_link',                 array( $this, 'page_link'                    ), 10, 2 );
		add_filter( 'post_type_link',            array( $this, 'post_type_link'               ), 10, 2 );

		// Map group forum activity items to groups
		add_filter( 'bbp_before_record_activity_parse_args', array( $this, 'map_activity_to_group' ) );

		// Allow group members to receive group forum notifications
		add_filter( 'bbp_subscription_user_can_view_forum', array( $this, 'subscription_user_can_view_forum' ), 10, 3 );

		// Restrict private and hidden group forums outside of group requests
		add_filter( 'bbp_allow_read_without_spectate', array( $this, 'allow_group_forum_read_without_role' ), 10, 4 );
		add_filter( 'bbp_map_meta_caps',              array( $this, 'map_group_forum_read_meta_caps' ), 20, 4 );
		add_filter( 'bbp_get_excluded_forum_ids',     array( $this, 'exclude_group_forum_ids'        ), 20    );
		add_filter( 'bbp_is_forum_restricted_for_user', array( $this, 'restrict_inaccessible_group_forums' ), 10, 3 );
		add_filter( 'bbp_user_can_view_forum',         array( $this, 'filter_user_can_view_forum'       ), 10, 3 );

		// BuddyPress rewrites resolve the group during query parsing.
		if ( function_exists( 'bp_core_get_query_parser' ) && ( 'rewrites' === bp_core_get_query_parser() ) && ! ( bp_is_single_item() && bp_is_group() && bp_is_current_action( $this->slug ) ) ) {
			add_action( 'bp_parse_query', array( $this, 'on_group_forum_page' ), 11 );
		} else {
			$this->on_group_forum_page();
		}
	}

	/**
	 * Add request-specific filters after the group URL has been parsed.
	 *
	 * @since 2.6.20 bbPress (r7833)
	 *
	 * @return void
	 */
	public function on_group_forum_page() {
		/** Caps **************************************************************/

		// Only add these filters if inside a group forum.
		if ( bp_is_single_item() && bp_is_group() && bp_is_current_action( $this->slug ) ) {

			// Ensure bbp_is_single_forum() returns true on group forums.
			add_filter( 'bbp_is_single_forum', array( $this, 'is_single_forum' ) );

			// Ensure bbp_is_single_topic() returns true on group forum topics.
			add_filter( 'bbp_is_single_topic', array( $this, 'is_single_topic' ) );

			// Allow group member to view private/hidden forums
			add_filter( 'bbp_map_meta_caps', array( $this, 'map_group_forum_meta_caps' ), 10, 4 );

			// Group member permissions to view the topic and reply forms
			add_filter( 'bbp_current_user_can_access_create_topic_form', array( $this, 'form_permissions' ) );
			add_filter( 'bbp_current_user_can_access_create_reply_form', array( $this, 'form_permissions' ) );
		}
	}

	/**
	 * Check whether a user can view a group forum.
	 *
	 * @since 2.7.0 bbPress (r7495)
	 * @since 2.6.21 bbPress (r8091) Enforce BuddyPress community visibility.
	 *
	 * @param int $user_id  User ID.
	 * @param int $forum_id Forum ID.
	 * @return bool|null Whether the user can view the group forum, or null when
	 *                   normal bbPress permissions apply.
	 */
	public function user_can_view_group_forum( $user_id = 0, $forum_id = 0 ) {
		$user_id   = bbp_get_user_id( $user_id, false, false, false );
		$forum_id  = bbp_get_forum_id( $forum_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		// Keep normal bbPress permissions for other forums.
		if ( empty( $group_ids ) ) {
			return null;
		}

		// Enforce BuddyPress community visibility for group forums.
		if ( function_exists( 'bp_get_community_visibility' ) && ! bp_user_can( $user_id, 'bp_view', array( 'bp_component' => 'groups' ) ) ) {
			return false;
		}

		// Keep normal bbPress permissions for public group forums.
		if ( ! bbp_is_forum_restricted( $forum_id, true ) ) {
			return null;
		}

		// Preserve access for global and per-forum moderators
		if ( bbp_is_user_forum_moderator( $user_id, $forum_id ) ) {
			return true;
		}

		// Allow current, non-banned members of any attached group
		foreach ( $group_ids as $group_id ) {
			if ( false === groups_is_user_banned( $user_id, $group_id ) && false !== groups_is_user_member( $user_id, $group_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Include BuddyPress group visibility in forum read restrictions.
	 *
	 * Public group forums can be unreadable when the community is Members Only.
	 * Check attached ancestors as well as the requested forum so their public
	 * descendants cannot bypass the group decision.
	 *
	 * @since 2.6.21 bbPress (r8123)
	 *
	 * @param bool $restricted Whether bbPress already restricts the forum.
	 * @param int  $forum_id   Forum ID.
	 * @param int  $user_id    User ID.
	 * @return bool Whether the forum is restricted from the user.
	 */
	public function restrict_inaccessible_group_forums( $restricted, $forum_id, $user_id ) {
		if ( $restricted || empty( $forum_id ) || ! function_exists( 'bp_get_community_visibility' ) || bp_user_can( $user_id, 'bp_view', array( 'bp_component' => 'groups' ) ) ) {
			return $restricted;
		}

		$forum_ids = array_merge( array( $forum_id ), bbp_get_forum_ancestors( $forum_id ) );
		foreach ( $forum_ids as $candidate_id ) {
			if ( false === $this->user_can_view_group_forum( $user_id, $candidate_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Apply the same group decision to public forum template reads.
	 *
	 * @since 2.6.21 bbPress (r8123)
	 *
	 * @param bool $can_view Whether bbPress allows the forum to be viewed.
	 * @param int  $forum_id Forum ID.
	 * @param int  $user_id  User ID.
	 * @return bool Whether the forum can be viewed.
	 */
	public function filter_user_can_view_forum( $can_view, $forum_id, $user_id ) {
		return $can_view && ! $this->restrict_inaccessible_group_forums( false, $forum_id, $user_id );
	}

	/**
	 * Allow an active group member without a bbPress role past the spectate gate.
	 *
	 * @since 2.6.20 bbPress (r7833)
	 *
	 * @param bool   $allow   Whether to bypass the spectate gate.
	 * @param int    $user_id User ID.
	 * @param int    $post_id Object ID.
	 * @param string $cap     Requested read capability.
	 * @return bool Whether this member may read the group content.
	 */
	public function allow_group_forum_read_without_role( $allow, $user_id, $post_id, $cap ) {
		if ( $allow || ( $user_id <= 0 ) || bbp_get_user_role( $user_id ) || ! bbp_is_user_active( $user_id ) ) {
			return $allow;
		}

		switch ( $cap ) {
			case 'read_forum' :
				$forum_id = bbp_is_forum( $post_id ) ? (int) $post_id : 0;
				break;

			case 'read_topic' :
				$forum_id = bbp_is_topic( $post_id ) ? bbp_get_topic_forum_id( $post_id ) : 0;
				break;

			case 'read_reply' :
				$forum_id = bbp_is_reply( $post_id ) ? bbp_get_reply_forum_id( $post_id ) : 0;
				break;

			default :
				$forum_id = 0;
				break;
		}

		if ( ! empty( $forum_id ) && ( true === $this->user_can_view_group_forum( $user_id, $forum_id ) ) ) {
			$allow = ( 'read_forum' === $cap ) || user_can( $user_id, 'read_forum', $forum_id );
		}

		return $allow;
	}

	/**
	 * Map read access for private and hidden group forums in every request.
	 *
	 * @since 2.7.0 bbPress (r7495)
	 *
	 * @param array<int, string> $caps    Capabilities for the meta capability.
	 * @param string             $cap     Capability name.
	 * @param int                $user_id User ID.
	 * @param array<int, mixed>  $args    Arguments.
	 * @return array<int, string> Actual capabilities for the meta capability.
	 */
	public function map_group_forum_read_meta_caps( $caps = array(), $cap = '', $user_id = 0, $args = array() ) {
		if ( ! in_array( $cap, array( 'read_forum', 'read_topic', 'read_reply' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}

		// Preserve an earlier hard denial, including inactive users and
		// restricted ancestors the user cannot read.
		if ( in_array( 'do_not_allow', $caps, true ) ) {
			return $caps;
		}

		$post_id  = bbp_parse_int( $args[0] );
		$forum_id = $post_id;
		if ( 'read_topic' === $cap ) {
			$forum_id = bbp_get_topic_forum_id( $post_id );
		} elseif ( 'read_reply' === $cap ) {
			$forum_id = bbp_get_reply_forum_id( $post_id );
		}
		$can_view = $this->user_can_view_group_forum( $user_id, $forum_id );
		$no_role  = ( $user_id > 0 ) && ( true === $can_view ) && ! bbp_get_user_role( $user_id );

		if ( ( 'read_forum' !== $cap ) && ( false === $can_view ) ) {
			return array( 'do_not_allow' );
		}

		// Group membership grants read access even without a bbPress role.
		if ( $no_role ) {
			if ( 'read_forum' === $cap ) {
				foreach ( bbp_get_forum_ancestors( $forum_id ) as $ancestor_id ) {
					if ( bbp_is_forum_restricted( $ancestor_id, false ) && ! user_can( $user_id, 'read_forum', $ancestor_id ) ) {
						return $caps;
					}
				}
			} else {
				if ( ! in_array( 'spectate', $caps, true ) || ! user_can( $user_id, 'read_forum', $forum_id ) || ( bbp_get_public_status_id() !== get_post_status( $post_id ) ) ) {
					return $caps;
				}

				if ( ( 'read_reply' === $cap ) && ! user_can( $user_id, 'read_topic', bbp_get_reply_topic_id( $post_id ) ) ) {
					return $caps;
				}
			}

			return array( 'exist' );
		}

		if ( ( 'read_forum' === $cap ) && ( null !== $can_view ) ) {
			$caps = $can_view
				? array( 'participate' )
				: array( 'do_not_allow' );
		}

		return $caps;
	}

	/**
	 * Get published forums attached to BuddyPress groups.
	 *
	 * @since 2.6.21 bbPress (r8091)
	 *
	 * @return array<int> Published group forum IDs.
	 */
	private function get_published_group_forum_ids() {
		if ( null === $this->published_group_forum_ids ) {
			$bbp_db = bbp_db();

			$this->published_group_forum_ids = bbp_parse_id_list(
				$bbp_db->get_col(
					$bbp_db->prepare(
						"SELECT DISTINCT p.ID FROM {$bbp_db->posts} AS p INNER JOIN {$bbp_db->postmeta} AS pm ON pm.post_id = p.ID WHERE p.post_type = %s AND p.post_status = %s AND pm.meta_key = %s",
						bbp_get_forum_post_type(),
						bbp_get_public_status_id(),
						'_bbp_group_ids'
					)
				)
			);
		}

		return $this->published_group_forum_ids;
	}

	/**
	 * Exclude group forums a user cannot view.
	 *
	 * @since 2.7.0 bbPress (r7495)
	 * @since 2.6.19 bbPress (r7677) Exclude unreadable descendants.
	 * @since 2.6.21 bbPress (r8091) Enforce BuddyPress community visibility.
	 *
	 * @param array<array-key, mixed> $forum_ids Forum IDs already excluded.
	 * @return array<array-key, mixed> Forum IDs the user cannot view.
	 */
	public function exclude_group_forum_ids( $forum_ids ) {
		$forum_ids    = bbp_parse_id_list( $forum_ids );
		$user_id      = bbp_get_current_user_id();
		$restricted   = array_merge( bbp_get_private_forum_ids(), bbp_get_hidden_forum_ids() );

		// Include public group forums when BuddyPress hides the community.
		if ( function_exists( 'bp_get_community_visibility' ) && ! bp_current_user_can( 'bp_view', array( 'bp_component' => 'groups' ) ) ) {
			$restricted = array_merge( $restricted, $this->get_published_group_forum_ids() );
		}

		$restricted   = bbp_parse_id_list( $restricted );
		$excluded     = array_fill_keys( $forum_ids, true );
		$group_forums = array();

		// Inheritance checks need both forum posts and their group metadata.
		foreach ( array_chunk( $restricted, 500 ) as $batch ) {
			_prime_post_caches( $batch, false, true );
			update_meta_cache( 'post', $batch );
		}

		foreach ( $restricted as $forum_id ) {
			if ( ! empty( bbp_get_forum_inherited_group_ids( $forum_id ) ) ) {
				$group_forums[] = $forum_id;
			}
		}

		foreach ( $group_forums as $forum_id ) {
			if ( ! user_can( $user_id, 'read_forum', $forum_id ) ) {
				// Core already excluded this forum and all its descendants.
				if ( isset( $excluded[ $forum_id ] ) ) {
					continue;
				}

				// Exclude descendants too, except those this user can read.
				$parents    = array( $forum_id );
				$seen       = array( $forum_id => true );
				$readable   = array();
				$forum_ids[] = $forum_id;

				while ( ! empty( $parents ) ) {
					$parent_id = array_shift( $parents );

					foreach ( bbp_forum_query_all_subforum_ids( $parent_id ) as $child_id ) {
						$child_id = (int) $child_id;

						if ( isset( $seen[ $child_id ] ) ) {
							continue;
						}

						$seen[ $child_id ] = true;
						$parents[]         = $child_id;

						if ( user_can( $user_id, 'read_forum', $child_id ) ) {
							$readable[] = $child_id;
						} else {
							$forum_ids[] = $child_id;
						}
					}
				}

				$forum_ids = array_diff( $forum_ids, $readable );
				continue;
			}

			// Include readable descendants that inherited this restriction
			$readable = array( $forum_id );
			foreach ( $forum_ids as $excluded_id ) {
				if ( in_array( $forum_id, bbp_get_forum_ancestors( $excluded_id ), true ) ) {
					$readable[] = $excluded_id;
				}
			}

			foreach ( $readable as $readable_id ) {
				if ( user_can( $user_id, 'read_forum', $readable_id ) ) {
					$forum_ids = array_diff( $forum_ids, array( $readable_id ) );
				}
			}
		}

		return array_unique( $forum_ids );
	}

	/**
	 * Allow a group member to receive notifications from an attached forum.
	 *
	 * Unlike the request-specific capability mapping, this check accepts an
	 * explicit user ID so it can validate subscription recipients.
	 *
	 * @since 2.6.17 bbPress (r7493)
	 *
	 * @param bool $retval   Whether the user can view the forum.
	 * @param int  $user_id  User ID.
	 * @param int  $forum_id Forum ID.
	 * @return bool Whether the user can view the forum.
	 */
	public function subscription_user_can_view_forum( $retval, $user_id, $forum_id ) {
		$can_view = $this->user_can_view_group_forum( $user_id, $forum_id );

		return ( null === $can_view ) ? $retval : ( $retval && $can_view );
	}

	/**
	 * Allow the variables, actions, and filters to be modified by third party
	 * plugins and themes.
	 *
	 * @since 2.6.0 bbPress (r6808)
	 *
	 * @return void
	 */
	private function fully_loaded() {
		/**
		 * Fires after the BuddyPress groups component is loaded.
		 *
		 * @since 2.6.0 bbPress (r6808)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_buddypress_groups_loaded', array( $this ) );
	}

	/**
	 * Ensure that bbp_is_single_forum() returns true on group forum pages.
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2974
	 *
	 * @since 2.6.0 bbPress (r6367)
	 *
	 * @param  bool $retval Current boolean.
	 * @return bool
	 */
	public function is_single_forum( $retval = false ) {

		// Additional BuddyPress specific single-forum conditionals
		if ( ( false === $retval ) && ! bp_is_action_variable( $this->topic_slug, 0 ) ) {
			$retval = true;
		}

		return $retval;
	}

	/**
	 * Ensure that bbp_is_single_topic() returns true on group forum topic pages.
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/2974
	 *
	 * @since 2.6.0 bbPress (r6220)
	 *
	 * @param  bool $retval Current boolean.
	 * @return bool
	 */
	public function is_single_topic( $retval = false ) {

		// Additional BuddyPress specific single-topic conditionals
		if ( ( false === $retval ) && bp_is_action_variable( $this->topic_slug, 0 ) && bp_action_variable( 1 ) ) {
			$retval = true;
		}

		return $retval;
	}

	/**
	 * The primary display function for group forums.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param int|null $group_id ID of the current group. Available only on BP 2.2+.
	 * @return void
	 */
	public function display( $group_id = null ) {

		// Prevent Topic Parent from appearing
		add_action( 'bbp_theme_before_topic_form_forum', array( $this, 'ob_start'     ) );
		add_action( 'bbp_theme_after_topic_form_forum',  array( $this, 'ob_end_clean' ) );
		add_action( 'bbp_theme_after_topic_form_forum',  array( $this, 'topic_parent' ) );

		// Prevent Forum Parent from appearing
		add_action( 'bbp_theme_before_forum_form_parent', array( $this, 'ob_start'     ) );
		add_action( 'bbp_theme_after_forum_form_parent',  array( $this, 'ob_end_clean' ) );
		add_action( 'bbp_theme_after_forum_form_parent',  array( $this, 'forum_parent' ) );

		// Hide breadcrumb
		add_filter( 'bbp_no_breadcrumb', '__return_true' );

		$this->display_forums( 0 );
	}

	/**
	 * Maybe unset the group forum nav item if group does not have a forum.
	 *
	 * @since 2.3.0 bbPress (r4553)
	 *
	 * @return void
	 */
	public function maybe_unset_forum_menu() {

		// Bail if not viewing a single group
		if ( ! bp_is_group() ) {
			return;
		}

		// Are forums enabled for this group?
		$checked = bp_get_new_group_enable_forum() || groups_get_groupmeta( bp_get_new_group_id(), 'forum_id' );

		// Tweak the nav item variable based on if group has forum or not
		$this->enable_nav_item = (bool) $checked;
	}

	/**
	 * Allow group members to have advanced privileges in group forum topics.
	 *
	 * @since 2.3.0 bbPress (r4716)
	 *
	 * @param array<int, string> $caps    Mapped capabilities.
	 * @param string             $cap     Requested capability.
	 * @param int                $user_id User ID.
	 * @param array<int, mixed>  $args    Capability arguments.
	 * @return array<int, mixed>
	 */
	public function map_group_forum_meta_caps( $caps = array(), $cap = '', $user_id = 0, $args = array() ) {
		// Group request state only describes the logged-in user
		if ( bbp_get_current_user_id() !== (int) $user_id ) {
			return $this->filter_group_forum_meta_caps( $caps, $cap, $user_id, $args );
		}

		// Never replace an earlier hard denial
		if ( in_array( 'do_not_allow', $caps, true ) ) {
			return $this->filter_group_forum_meta_caps( $caps, $cap, $user_id, $args );
		}

		// Explicit objects must belong to the current group
		if ( ! empty( $args[0] ) ) {
			$post_id   = bbp_parse_int( $args[0] );
			$post_type = get_post_type( $post_id );

			switch ( $post_type ) {
				case bbp_get_forum_post_type() :
					$forum_id = $post_id;
					break;

				case bbp_get_topic_post_type() :
					$forum_id = bbp_get_topic_forum_id( $post_id );
					break;

				case bbp_get_reply_post_type() :
					$forum_id = bbp_get_reply_forum_id( $post_id );
					break;

				default :
					$forum_id = 0;
					break;
			}

			if ( ! bbp_is_forum_in_group( $forum_id ) ) {
				return $this->filter_group_forum_meta_caps( $caps, $cap, $user_id, $args );
			}
		}

		switch ( $cap ) {

			// If user is a group mmember, allow them to create content.
			case 'publish_replies'     :
			case 'publish_topics'      :
				if ( bbp_group_is_banned() ) {
					$caps = array( 'do_not_allow' );
				} elseif ( bbp_group_is_member() || bbp_group_is_mod() || bbp_group_is_admin() ) {
					$caps = array( 'participate' );
				}
				break;

			// If user is a group mod ar admin, map to participate cap.
			case 'moderate'            :
			case 'edit_topic'          :
			case 'edit_reply'          :
			case 'view_trash'          :
			case 'edit_others_replies' :
			case 'edit_others_topics'  :
				if ( ! empty( $args[0] ) && ( bbp_group_is_mod() || bbp_group_is_admin() ) ) {
					$caps = array( 'participate' );
				}
				break;

			// If user is a group admin, allow them to delete topics and replies.
			case 'delete_topic' :
			case 'delete_reply' :
				if ( ! empty( $args[0] ) && bbp_group_is_admin() ) {
					$caps = array( 'participate' );
				}
				break;

			// If user is a group admin, allow them to manage forum attributes.
			case 'manage_forum_attributes' :
				$forum_id = ! empty( $args[0] ) ? bbp_get_forum_id( $args[0] ) : 0;
				if ( bbp_is_forum( $forum_id ) && bbp_group_is_admin() && bbp_is_forum_in_group( $forum_id ) ) {
					$caps = array( 'participate' );
				}
				break;
		}

		return $this->filter_group_forum_meta_caps( $caps, $cap, $user_id, $args );
	}

	/**
	 * Apply the group forum capability filter.
	 *
	 * @since 2.7.0 bbPress (r8741)
	 *
	 * @param array<int, string> $caps    Capabilities for the meta capability.
	 * @param string             $cap     Capability name.
	 * @param int                $user_id User ID.
	 * @param array<int, mixed>  $args    Arguments.
	 * @return array<int, mixed> Filtered capabilities.
	 */
	private function filter_group_forum_meta_caps( $caps, $cap, $user_id, $args ) {
		/**
		 * Filters the Group Forum Topic meta capabilities.
		 *
		 * @since 2.2.0 bbPress (r4435)
		 *
		 * @param array<int, string> $caps    Capabilities for the meta capability.
		 * @param string             $cap     Capability name.
		 * @param int                $user_id User ID.
		 * @param array<int, mixed>  $args    Arguments.
		 */
		return (array) apply_filters( 'bbp_map_group_forum_topic_meta_caps', $caps, $cap, $user_id, $args );
	}

	/**
	 * Remove the topic meta cap map, so it doesn't interfere with sidebars.
	 *
	 * @since 2.3.0 bbPress (r4717)
	 *
	 * @return void
	 */
	public function remove_group_forum_meta_cap_map() {
		remove_filter( 'bbp_map_meta_caps', array( $this, 'map_group_forum_meta_caps' ), 10 );
	}

	/**
	 * Validate group membership before creating a topic or reply.
	 *
	 * @since 2.6.21 bbPress (r8103)
	 *
	 * @param int $object_id Forum ID for topics, or topic ID for replies.
	 * @param int $forum_id  Forum ID for replies.
	 * @return void
	 */
	public function validate_new_post( $object_id = 0, $forum_id = 0 ) {
		$forum_id = ! empty( $forum_id ) ? bbp_get_forum_id( $forum_id ) : bbp_get_forum_id( $object_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		// Keep normal bbPress permissions for other forums and anonymous posting.
		if ( empty( $group_ids ) || bbp_is_anonymous() ) {
			return;
		}

		$user_id = bbp_get_current_user_id();

		// Preserve access for global and per-forum moderators.
		if ( bbp_is_user_forum_moderator( $user_id, $forum_id ) ) {
			return;
		}

		// Allow current, non-banned members of any attached group.
		foreach ( $group_ids as $group_id ) {
			if ( false === groups_is_user_banned( $user_id, $group_id ) && false !== groups_is_user_member( $user_id, $group_id ) ) {
				return;
			}
		}

		bbp_add_error( 'bbp_group_forum_permission', __( '<strong>Error</strong>: You do not have permission to create content in this forum.', 'bbpress' ) );
	}

	/**
	 * Validate the forum ID for a topic in a group forum.
	 *
	 * This method ensures that when a topic is saved, it is only allowed to be
	 * saved to a forum that is either:
	 *
	 * - A forum in the current group
	 * - A forum the current user can moderate outside of this group
	 *
	 * If all checks fail, an error gets added to prevent the topic from saving.
	 *
	 * @since 2.6.14 bbPress (r7060)
	 *
	 * @param int $topic_id Topic id.
	 * @return void
	 */
	public function validate_topic_forum_id( $topic_id = 0 ) {

		// Bail if no topic
		if ( empty( $topic_id ) ) {
			return;
		}

		// Get current forum ID
		$forum_id = bbp_get_topic_forum_id( $topic_id );

		// Bail if not a group forum
		if ( empty( bbp_get_forum_inherited_group_ids( $forum_id ) ) ) {
			return;
		}

		// Get current group ID
		$group_id = bp_get_current_group_id();

		// Bail if unknown group ID
		if ( empty( $group_id ) ) {
			return;
		}

		// Get group forum IDs
		$forum_ids = bbp_get_group_forum_ids_with_descendants( $group_id );

		// Get posted forum ID
		$new_forum_id = ! empty( $_POST['bbp_forum_id'] )
			? abs( bbp_parse_int( $_POST['bbp_forum_id'] ) )
			: 0;

		// Bail if new forum ID is a forum in this group
		if ( in_array( $new_forum_id, $forum_ids, true ) ) {
			return;
		}

		// Get the current user ID
		$user_id = bbp_get_current_user_id();

		// Bail if current user can moderate the new forum ID
		if ( bbp_is_user_forum_moderator( $user_id, $new_forum_id ) ) {
			return;
		}

		// If everything else has failed, then something is wrong and we need
		// to add an error to prevent this topic from saving.
		bbp_add_error( 'bbp_topic_forum_id', __( '<strong>Error</strong>: Forum ID is invalid.', 'bbpress' ) );
	}

	/**
	 * Validate the reply to for a reply in a group forum.
	 *
	 * This method ensures that when a reply to is saved, it is only allowed to
	 * be saved to the current topic.
	 *
	 * If all checks fail, an error gets added to prevent the reply from saving.
	 *
	 * @since 2.6.14 bbPress (r7060)
	 *
	 * @param int $reply_id Reply id.
	 * @return void
	 */
	public function validate_reply_to_id( $reply_id = 0 ) {

		// Bail if no reply
		if ( empty( $reply_id ) ) {
			return;
		}

		// Get posted reply to
		$new_reply_to = ! empty( $_POST['bbp_reply_to'] )
			? abs( bbp_parse_int( $_POST['bbp_reply_to'] ) )
			: 0;

		// Bail if no reply to (assumes topic ID)
		if ( empty( $new_reply_to ) ) {
			return;
		}

		// Get current forum ID
		$forum_id = bbp_get_reply_forum_id( $reply_id );

		// Bail if not a group forum
		if ( empty( bbp_get_forum_inherited_group_ids( $forum_id ) ) ) {
			return;
		}

		// Get current group ID
		$group_id = bp_get_current_group_id();

		// Bail if unknown group ID
		if ( empty( $group_id ) ) {
			return;
		}

		// Get current topic ID
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Get topic reply IDs
		$reply_ids = bbp_get_public_child_ids( $topic_id, bbp_get_reply_post_type() );

		// Avoid recursion
		unset( $reply_ids[ $reply_id ] );

		// Bail if new reply parent ID is in this topic
		if ( in_array( $new_reply_to, $reply_ids, true ) ) {
			return;
		}

		// Add an error to prevent this reply from saving.
		bbp_add_error( 'bbp_reply_to_id', __( '<strong>Error</strong>: Reply To is invalid.', 'bbpress' ) );
	}

	/** Edit ******************************************************************/

	/**
	 * Show forums and new forum form when editing a group.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param object|int|null|false $group Group being edited, if available.
	 * @return void
	 */
	public function edit_screen( $group = false ) {
		$forum_id  = 0;
		$group_id  = is_object( $group ) && isset( $group->id )
			? bbp_parse_int( $group->id )
			: bbp_parse_int( $group );
		if ( $group_id <= 0 ) {
			$group_id = bp_get_new_group_id();
		}
		$forum_ids = bbp_get_group_forum_ids( $group_id );

		// Get the first forum ID
		if ( ! empty( $forum_ids ) ) {
			$forum_id = $forum_ids[0];
		}

		// Should box be checked already?
		$checked = is_admin() ? bp_group_is_forum_enabled( $group_id ) : bp_get_new_group_enable_forum() || bp_group_is_forum_enabled( bp_get_group_id() ); ?>

		<h2><?php esc_html_e( 'Group Forum Settings', 'bbpress' ); ?></h2>

		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Group Forum Settings', 'bbpress' ); ?></legend>
			<p><?php esc_html_e( 'Create a discussion forum to allow members of this group to communicate in a structured, bulletin-board style fashion.', 'bbpress' ); ?></p>

			<div class="field-group">
				<div class="checkbox">
					<label for="bbp-edit-group-forum"><input type="checkbox" name="bbp-edit-group-forum" id="bbp-edit-group-forum" value="1"<?php checked( $checked ); ?> /> <?php esc_html_e( 'Yes. I want this group to have a forum.', 'bbpress' ); ?></label>
				</div>

				<p class="description"><?php esc_html_e( 'Saying no will not delete existing forum content.', 'bbpress' ); ?></p>
			</div>

			<?php if ( bbp_is_user_keymaster() ) : ?>
				<div class="field-group">
					<label for="bbp_group_forum_id"><?php esc_html_e( 'Group Forum:', 'bbpress' ); ?></label>
					<?php
						bbp_dropdown(
							array(
								'select_id' => 'bbp_group_forum_id',
								'show_none' => esc_html__( '&mdash; No forum &mdash;', 'bbpress' ),
								'selected'  => $forum_id
							)
						);
					?>
					<p class="description"><?php esc_html_e( 'Network administrators can reconfigure which forum belongs to this group.', 'bbpress' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! is_admin() ) : ?>
				<input type="submit" value="<?php esc_attr_e( 'Save Settings', 'bbpress' ); ?>" />
			<?php endif; ?>

		</fieldset>

		<?php

		// Verify intent
		if ( is_admin() ) {
			wp_nonce_field( 'groups_edit_save_' . $this->slug, 'forum_group_admin_ui' );
		} else {
			wp_nonce_field( 'groups_edit_save_' . $this->slug );
		}
	}

	/**
	 * Save the Group Forum data on edit.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param int $group_id (to handle Group Admin UI hook bp_group_admin_edit_after).
	 * @return void
	 */
	public function edit_screen_save( $group_id = 0 ) {

		// Bail if not a POST action
		if ( ! bbp_is_post_request() ) {
			return;
		}

		$valid_nonce = true;

		// Admin Nonce check
		if ( is_admin() ) {
			check_admin_referer( 'groups_edit_save_' . $this->slug, 'forum_group_admin_ui' );

		// Theme-side Nonce check
		} else {
			$valid_nonce = bbp_verify_nonce_request( 'groups_edit_save_' . $this->slug );
			if ( ! $valid_nonce ) {
				bbp_add_error( 'bbp_edit_group_forum_screen_save', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
			}
		}

		if ( bbp_has_errors() || ! $valid_nonce ) {
			return;
		}

		$edit_forum       = ! empty( $_POST['bbp-edit-group-forum'] ) ? true : false;
		$forum_id         = 0;
		$group_id         = ! empty( $group_id ) ? $group_id : bp_get_current_group_id();
		$restoring_forums = false;

		// Keymasters have the ability to reconfigure forums
		if ( bbp_is_user_keymaster() ) {
			$forum_ids = ! empty( $_POST['bbp_group_forum_id'] ) ? (array) bbp_parse_int( $_POST['bbp_group_forum_id'] ) : array();

		// Use the existing forum IDs
		} else {
			$forum_ids = array_values( bbp_get_group_forum_ids( $group_id ) );
		}

		// Normalize group forum relationships now
		if ( ! empty( $forum_ids ) ) {

			// Loop through forums, and make sure they exist
			foreach ( $forum_ids as $index => $forum_id ) {

				// Look for forum
				$forum = bbp_get_forum( $forum_id );

				// No forum exists, so break the relationship
				if ( empty( $forum ) ) {
					$this->remove_forum(
						array(
							'forum_id' => $forum_id,
							'group_id' => $group_id
						)
					);
					unset( $forum_ids[ $index ] );
				}
			}

			// No support for multiple forums yet
			$forum_ids = array_values( $forum_ids );
			$forum_id  = ! empty( $forum_ids ) ? (int) $forum_ids[0] : 0;
		}

		// Reconnect forums saved when the group forum was disabled.
		if ( $edit_forum && empty( $forum_ids ) ) {
			$previous_ids = bbp_parse_id_list( groups_get_groupmeta( $group_id, '_bbp_previous_forum_ids' ) );

			foreach ( $previous_ids as $previous_id ) {
				if ( bbp_is_forum( $previous_id ) && 'trash' !== get_post_status( $previous_id ) ) {
					$forum_ids[] = $previous_id;
				}
			}

			$forum_id = ! empty( $forum_ids ) ? (int) $forum_ids[0] : 0;
			$restoring_forums = ! empty( $forum_ids );
		}

		// Update the group ID and forum ID relationships
		bbp_update_group_forum_ids( $group_id, (array) $forum_ids );
		if ( $restoring_forums ) {
			foreach ( $forum_ids as $attached_id ) {
				bbp_add_group_id_to_forum( $attached_id, $group_id );
			}
		} elseif ( ! empty( $forum_id ) ) {
			bbp_update_forum_group_ids( $forum_id, (array) $group_id );
		}

		// Update the group forum setting
		$group = $this->toggle_group_forum( $group_id, $edit_forum );
		if ( ! ( $group instanceof BP_Groups_Group ) ) {
			return;
		}

		// Create a new forum
		if ( empty( $forum_id ) && ( true === $edit_forum ) ) {

			// Set the default forum status
			switch ( $group->status ) {
				case 'hidden'  :
					$status = bbp_get_hidden_status_id();
					break;
				case 'private' :
					$status = bbp_get_private_status_id();
					break;
				case 'public'  :
				default        :
					$status = bbp_get_public_status_id();
					break;
			}

			// Create the initial forum
			$forum_id = bbp_insert_forum(
				array(
					'post_parent'  => bbp_get_group_forums_root_id(),
					'post_title'   => $group->name,
					'post_content' => $group->description,
					'post_status'  => $status
				)
			);

			// Setup forum args with forum ID
			$new_forum_args = array( 'forum_id' => $forum_id );

			// If in admin, also include the group ID
			if ( is_admin() && ! empty( $group_id ) ) {
				$new_forum_args['group_id'] = $group_id;
			}

			// Run the BP-specific functions for new groups
			$this->new_forum( $new_forum_args );
		}

		// A later enable should not restore forums replaced by this save.
		if ( $edit_forum && ! empty( $forum_id ) && bbp_is_forum( $forum_id ) ) {
			groups_delete_groupmeta( $group_id, '_bbp_previous_forum_ids' );
		}

		// Redirect after save when not in admin
		if ( ! is_admin() ) {
			bp_core_redirect( trailingslashit( $this->group_url( buddypress()->groups->current_group ) . '/admin/' . $this->slug ) );
		}
	}

	/**
	 * Adds a meta-box to BuddyPress Group Admin UI.
	 *
	 * @since 2.3.0 bbPress (r4815)
	 *
	 * @return void
	 */
	public function group_admin_ui_edit_screen() {
		$screen = get_current_screen();
		if ( ! ( $screen instanceof WP_Screen ) ) {
			return;
		}

		add_meta_box(
			'bbpress_group_admin_ui_meta_box',
			esc_html_x( 'Forum', 'group admin edit screen', 'bbpress' ),
			array( $this, 'group_admin_ui_display_metabox' ),
			$screen->id,
			'side',
			'core'
		);
	}

	/**
	 * Displays the bbPress meta-box in BuddyPress Group Admin UI.
	 *
	 * @since 2.3.0 bbPress (r4815)
	 *
	 * @param object $item (group object).
	 * @return void
	 */
	public function group_admin_ui_display_metabox( $item ) {
		$this->edit_screen( $item );
	}

	/** Create ****************************************************************/

	/**
	 * Show forums and new forum form when creating a group.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param int $group_id Group being created.
	 * @return false|null False when this is not the creation step; otherwise outputs the form.
	 */
	public function create_screen( $group_id = 0 ) {

		// Bail if not looking at this screen
		if ( ! bp_is_group_creation_step( $this->slug ) ) {
			return false;
		}

		// Check for possibly empty group_id
		if ( empty( $group_id ) ) {
			$group_id = bp_get_new_group_id();
		}

		$checked = bp_get_new_group_enable_forum() || groups_get_groupmeta( $group_id, 'forum_id' ); ?>

		<h2><?php esc_html_e( 'Group Forum', 'bbpress' ); ?></h2>

		<p><?php esc_html_e( 'Create a discussion forum to allow members of this group to communicate in a structured, bulletin-board style fashion.', 'bbpress' ); ?></p>

		<div class="checkbox">
			<label for="bbp-create-group-forum"><input type="checkbox" name="bbp-create-group-forum" id="bbp-create-group-forum" value="1"<?php checked( $checked ); ?> /> <?php esc_html_e( 'Yes. I want this group to have a forum.', 'bbpress' ); ?></label>
		</div>

		<?php
		return null;
	}

	/**
	 * Save the Group Forum data on create.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param int $group_id Group being created.
	 * @return void
	 */
	public function create_screen_save( $group_id = 0 ) {

		// Nonce check
		$valid_nonce = bbp_verify_nonce_request( 'groups_create_save_' . $this->slug );
		if ( ! $valid_nonce ) {
			bbp_add_error( 'bbp_create_group_forum_screen_save', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
		}

		if ( bbp_has_errors() || ! $valid_nonce ) {
			return;
		}

		// Check for possibly empty group_id
		if ( empty( $group_id ) ) {
			$group_id = bp_get_new_group_id();
		}

		$create_forum = ! empty( $_POST['bbp-create-group-forum'] ) ? true : false;
		$forum_id     = 0;
		$forum_ids    = bbp_get_group_forum_ids( $group_id );

		if ( ! empty( $forum_ids ) ) {
			$forum_id = (int) is_array( $forum_ids ) ? $forum_ids[0] : $forum_ids;
		}

		// Create a forum, or not
		switch ( $create_forum ) {
			case true  :

				// Bail if initial content was already created
				if ( ! empty( $forum_id ) ) {
					return;
				}

				// Set the default forum status
				switch ( bp_get_new_group_status() ) {
					case 'hidden'  :
						$status = bbp_get_hidden_status_id();
						break;
					case 'private' :
						$status = bbp_get_private_status_id();
						break;
					case 'public'  :
					default        :
						$status = bbp_get_public_status_id();
						break;
				}

				// Create the initial forum
				$forum_id = bbp_insert_forum(
					array(
						'post_parent'  => bbp_get_group_forums_root_id(),
						'post_title'   => bp_get_new_group_name(),
						'post_content' => bp_get_new_group_description(),
						'post_status'  => $status
					)
				);

				// Run the BP-specific functions for new groups
				$this->new_forum( array( 'forum_id' => $forum_id ) );

				// Update forum active
				groups_update_groupmeta( bp_get_new_group_id(), '_bbp_forum_enabled_' . $forum_id, true );

				// Toggle forum on
				$this->toggle_group_forum( bp_get_new_group_id(), true );

				break;
			case false :

				// Forum was created but is now being undone
				if ( ! empty( $forum_id ) ) {

					// Delete the forum
					wp_delete_post( $forum_id, true );

					// Delete meta values
					groups_delete_groupmeta( bp_get_new_group_id(), 'forum_id' );
					groups_delete_groupmeta( bp_get_new_group_id(), '_bbp_forum_enabled_' . $forum_id );

					// Toggle forum off
					$this->toggle_group_forum( bp_get_new_group_id(), false );
				}

				break;
		}
	}

	/**
	 * Used to start an output buffer.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @return void
	 */
	public function ob_start() {
		ob_start();
	}

	/**
	 * Used to end an output buffer.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @return void
	 */
	public function ob_end_clean() {
		ob_end_clean();
	}

	/**
	 * Creating a group forum or category (including root for group).
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array<string, mixed> $forum_args Forum and group IDs to connect.
	 *
	 * @return void
	 */
	public function new_forum( $forum_args = array() ) {

		// Bail if no forum_id was passed
		if ( empty( $forum_args['forum_id'] ) ) {
			return;
		}

		// Validate forum_id
		$forum_id = bbp_get_forum_id( $forum_args['forum_id'] );
		$group_id = ! empty( $forum_args['group_id'] )
			? bbp_parse_int( $forum_args['group_id'] )
			: bp_get_current_group_id();

		bbp_add_forum_id_to_group( $group_id, $forum_id );
		bbp_add_group_id_to_forum( $forum_id, $group_id );
	}

	/**
	 * Removing a group forum or category (including root for group).
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param array<string, mixed> $forum_args Forum and group IDs to disconnect.
	 *
	 * @return void
	 */
	public function remove_forum( $forum_args = array() ) {

		// Bail if no forum_id was passed
		if ( empty( $forum_args['forum_id'] ) ) {
			return;
		}

		// Validate forum_id
		$forum_id = bbp_get_forum_id( $forum_args['forum_id'] );
		$group_id = ! empty( $forum_args['group_id'] )
			? bbp_parse_int( $forum_args['group_id'] )
			: bp_get_current_group_id();

		bbp_remove_forum_id_from_group( $group_id, $forum_id );
		bbp_remove_group_id_from_forum( $forum_id, $group_id );

		// A private group forum must not become a regular private forum when
		// its last group relationship is removed.
		if ( empty( bbp_get_forum_group_ids( $forum_id ) ) && bbp_is_forum_private( $forum_id, false ) ) {
			bbp_hide_forum( $forum_id, bbp_get_private_status_id() );
		}
	}

	/**
	 * Listening to BuddyPress Group deletion to remove the forum.
	 *
	 * @since 2.3.0 bbPress (r4815)
	 *
	 * @param int $group_id The group ID.
	 * @return void
	 */
	public function disconnect_forum_from_group( $group_id = 0 ) {

		// Bail if no group ID available
		if ( empty( $group_id ) ) {
			return;
		}

		// Get the forums for the current group
		$forum_ids = bbp_get_group_forum_ids( $group_id );

		// Bail if no forum IDs available
		if ( empty( $forum_ids ) ) {
			return;
		}

		foreach ( (array) $forum_ids as $forum_id ) {
			$this->remove_forum(
				array(
					'forum_id' => (int) $forum_id,
					'group_id' => $group_id
				)
			);
		}
	}

	/**
	 * Update forum attributes to match those of the associated group.
	 *
	 * Fired whenever a group is saved.
	 *
	 * @since 2.6.7 bbPress (r7210)
	 *
	 * @param BP_Groups_Group $group Group object.
	 * @return void
	 */
	public static function update_group_forum( BP_Groups_Group $group ) {

		// Get group forum IDs
		$forum_ids = bbp_get_group_forum_ids( $group->id );

		// Bail if no forum IDs available
		if ( empty( $forum_ids ) ) {
			return;
		}

		// Loop through forum IDs
		foreach ( $forum_ids as $forum_id ) {

			// Get forum from ID
			$forum = bbp_get_forum( $forum_id );
			if ( ! ( $forum instanceof WP_Post ) ) {
				continue;
			}

			// Check for change
			if ( $group->status !== $forum->post_status ) {
				switch ( $group->status ) {

					// Changed to hidden
					case 'hidden' :
						bbp_hide_forum( $forum_id, $forum->post_status );
						break;

					// Changed to private
					case 'private' :
						bbp_privatize_forum( $forum_id, $forum->post_status );
						break;

					// Changed to public
					case 'public' :
					default :
						bbp_publicize_forum( $forum_id, $forum->post_status );
						break;
				}
			}
		}

		// Maybe update the first group forum title, content, and slug
		if ( ! empty( $forum_ids[0] ) ) {

			// Get forum from ID
			$forum = bbp_get_forum( $forum_ids[0] );
			if ( ! ( $forum instanceof WP_Post ) ) {
				return;
			}

			// Only update the forum if changes are being made
			if (

				// Title
				( $forum->post_title !== $group->name )

				||

				// Content
				( $forum->post_content !== $group->description )

				||

				// Slug
				( $forum->post_name !== $group->slug )
			) {
				wp_update_post(
					array(
						'ID'           => $forum->ID,
						'post_title'   => $group->name,
						'post_content' => $group->description,
						'post_name'    => $group->slug
					)
				);
			}
		}
	}

	/**
	 * Toggle the enable_forum group setting on or off.
	 *
	 * @since 2.3.0 bbPress (r4613)
	 *
	 * @param int  $group_id Group ID to update.
	 * @param bool $enabled  Whether to enable the group forum.
	 * @return BP_Groups_Group|false Updated group, or false if not found.
	 */
	public function toggle_group_forum( $group_id = 0, $enabled = false ) {

		// Get the group
		$group = groups_get_group( array( 'group_id' => $group_id ) );

		// Bail if group cannot be found
		if ( empty( $group ) ) {
			return false;
		}

		// Set forum enabled status
		$group->enable_forum = (int) $enabled;

		// Save the group
		$group->save();

		// Maybe disconnect forum from group
		if ( empty( $enabled ) ) {
			$forum_ids = bbp_get_group_forum_ids( $group_id );

			if ( ! empty( $forum_ids ) ) {
				groups_update_groupmeta( $group_id, '_bbp_previous_forum_ids', $forum_ids );
			}

			$this->disconnect_forum_from_group( $group_id );
		}

		// Update internal private and forum ID variables
		bbp_repair_forum_visibility();

		// Return the group
		return $group;
	}

	/** Display Methods *******************************************************/

	/**
	 * Output the forums for a group in the edit screens.
	 *
	 * As of right now, bbPress only supports 1-to-1 group forum relationships.
	 * In the future, many-to-many should be allowed.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 * @since 2.6.20 bbPress (r8026) Match topics with a non-singular slug query.
	 *
	 * @param int $offset Forum display offset.
	 * @return void
	 */
	public function display_forums( $offset = 0 ) {

		// Allow actions immediately before group forum output
		/**
		 * Fires before a BuddyPress group forum is displayed.
		 *
		 * @since 2.2.0 bbPress (r4435)
		 */
		do_action( 'bbp_before_group_forum_display' );

		// Load up bbPress once
		$bbp = bbpress();

		/** Query Resets ******************************************************/

		// Forum data
		$forum_action = bp_action_variable( $offset );
		$forum_id     = bbp_get_group_forum_route_forum_id();

		// Never let an empty forum ID become an unrestricted forum query.
		if ( empty( $forum_id ) ) {
			if ( isset( $_GET['bbp_group_forum_id'] ) || ! empty( $forum_action ) ) {
				bp_do_404();
			} else {
				echo '<div id="bbpress-forums" class="bbpress-wrapper"><div id="message" class="info"><p>' . esc_html__( 'This group does not currently have a forum.', 'bbpress' ) . '</p></div></div>';
			}

			/**
			 * Fires after a BuddyPress group forum is displayed.
			 *
			 * @since 2.2.0 bbPress (r4435)
			 */
			do_action( 'bbp_after_group_forum_display' );
			return;
		}

		// Always load up the group forum
		bbp_has_forums(
			array(
				'p'           => $forum_id,
				'post_parent' => null
			)
		);

		// Set the global forum ID
		$bbp->current_forum_id = $forum_id;

		// Assume forum query
		bbp_set_query_name( 'bbp_single_forum' ); ?>

		<div id="bbpress-forums" class="bbpress-wrapper">

			<?php switch ( $forum_action ) :

				/** Single Forum **********************************************/

				case false  :
				case 'page' :

					// Strip the super stickies from topic query
					add_filter( 'bbp_get_super_stickies', array( $this, 'no_super_stickies'  ), 10, 1 );

					// Unset the super sticky option on topic form
					add_filter( 'bbp_get_topic_types',    array( $this, 'unset_super_sticky' ), 10, 1 );

					// Query forums and show them if they exist
					if ( bbp_forums() ) :

						// Setup the forum
						bbp_the_forum();

						// Only wrap title in H2 if not empty
						$title = bbp_get_forum_title();
						if ( ! empty( $title ) ) {
							echo '<h2>' . $title . '</h2>';
						}

						// Output forum
						bbp_get_template_part( 'content', 'single-forum' );

					// No forums found
					else : ?>

						<div id="message" class="info">
							<p><?php esc_html_e( 'This group does not currently have a forum.', 'bbpress' ); ?></p>
						</div>

					<?php endif;

					break;

				/** Single Topic **********************************************/

				case $this->topic_slug :

					// hide the 'to front' admin links
					add_filter( 'bbp_get_topic_stick_link', array( $this, 'hide_super_sticky_admin_link' ), 10, 2 );

					// The route page belongs to the nested replies query.
					$topic_args = array(
						'post_name__in'  => array( bp_action_variable( $offset + 1 ) ),
						'post_parent'    => $forum_id,
						'posts_per_page' => 1,
						'paged'          => 1,
						'show_stickies'  => false
					);

					// Pending topics use an explicit ID within their group route.
					if ( bbp_is_group_pending_topic() ) {
						$topic_id                  = bbp_get_group_pending_topic_id();
						$topic_args['post_parent'] = $forum_id;
						$topic_args['post_status'] = bbp_get_pending_status_id();

						if ( ! empty( $topic_id ) ) {
							$topic_args['p'] = $topic_id;
						} else {
							$topic_args['post__in'] = array( 0 );
						}

						unset( $topic_args['post_name__in'] );
					}

					// Get the topic
					bbp_has_topics( $topic_args );

					// If no topic, 404
					if ( ! bbp_topics() ) {
						bp_do_404();

						// Only wrap title in H2 if not empty
						$title = bbp_get_forum_title();
						if ( ! empty( $title ) ) {
							echo '<h2>' . $title . '</h2>';
						}

						// No topics
						bbp_get_template_part( 'feedback', 'no-topics' );
						break;
					}

					// Setup the topic
					bbp_the_topic();

					// Only wrap title in H2 if not empty
					$title = bbp_get_topic_title();
					if ( ! empty( $title ) ) {
						echo '<h2>' . $title . '</h2>';
					}

					// Topic edit
					if ( bp_action_variable( $offset + 2 ) === bbp_get_edit_slug() ) :

						// Unset the super sticky link on edit topic template
						add_filter( 'bbp_get_topic_types', array( $this, 'unset_super_sticky' ), 10, 1 );

						// Get the main query object
						$wp_query = bbp_get_wp_query();

						// Set the edit switches
						if ( $wp_query instanceof WP_Query ) {
							$wp_query->bbp_is_edit       = true;
							$wp_query->bbp_is_topic_edit = true;
						}

						// Setup the global forum ID
						$bbp->current_topic_id = bbp_get_topic_id();

						// Merge
						if ( bbp_is_get_action( array( 'merge', 'bbp-merge-topic' ) ) ) :
							bbp_set_query_name( 'bbp_topic_merge' );
							bbp_get_template_part( 'form', 'topic-merge' );

						// Split
						elseif ( bbp_is_get_action( array( 'split', 'bbp-split-topic' ) ) ) :
							bbp_set_query_name( 'bbp_topic_split' );
							bbp_get_template_part( 'form', 'topic-split' );

						// Edit
						else :
							bbp_set_query_name( 'bbp_topic_form' );
							bbp_get_template_part( 'form', 'topic' );

						endif;

					// Single Topic
					else :
						bbp_set_query_name( 'bbp_single_topic' );
						bbp_get_template_part( 'content', 'single-topic' );
					endif;
					break;

				/** Single Reply **********************************************/

				case $this->reply_slug :

					// Get the reply
					bbp_has_replies(
						array(
							'name'           => bp_action_variable( $offset + 1 ),
							'posts_per_page' => 1
						)
					);

					// Check the reply and its topic before rendering either one.
					$reply_visible = bbp_replies();
					$reply = $bbp->reply_query->post;
					if ( $reply_visible && ( $reply instanceof WP_Post ) ) {
						$reply_id = bbp_get_reply_id( $reply->ID );
						$topic_id = bbp_get_reply_topic_id( $reply_id );
						$reply_visible = ( bbp_get_reply_forum_id( $reply_id ) === $forum_id ) && ( bbp_is_reply_public( $reply_id ) || current_user_can( 'read_reply', $reply_id ) ) && ( bbp_is_topic_public( $topic_id ) || current_user_can( 'read_topic', $topic_id ) );
					} else {
						$reply_visible = false;
					}

					// If no topic, 404
					if ( ! $reply_visible ) {
						bp_do_404();

						// Only wrap title in H2 if not empty
						$title = bbp_get_forum_title();
						if ( ! empty( $title ) ) {
							echo '<h2>' . $title . '</h2>';
						}

						// No replies
						bbp_get_template_part( 'feedback', 'no-replies' );
						break;
					}

					// Setup the reply
					bbp_the_reply();

					// Only wrap title in H2 if not empty
					$title = bbp_get_reply_title();
					if ( ! empty( $title ) ) {
						echo '<h2>' . $title . '</h2>';
					}

					if ( bp_action_variable( $offset + 2 ) === bbp_get_edit_slug() ) :

						// Get the main query object
						$wp_query = bbp_get_wp_query();

						// Set the edit switches
						if ( $wp_query instanceof WP_Query ) {
							$wp_query->bbp_is_edit       = true;
							$wp_query->bbp_is_reply_edit = true;
						}

						// Setup the global reply ID
						$bbp->current_reply_id = bbp_get_reply_id();

						// Move
						if ( bbp_is_get_action( array( 'move', 'bbp-move-reply' ) ) ) :
							bbp_set_query_name( 'bbp_reply_move' );
							bbp_get_template_part( 'form', 'reply-move' );

						// Edit
						else :
							bbp_set_query_name( 'bbp_reply_form' );
							bbp_get_template_part( 'form', 'reply' );
						endif;
					endif;
					break;
			endswitch;

			// Reset the query
			// phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query
			wp_reset_query(); ?>

		</div><!-- #bbpress-forums -->

		<?php

		// Allow actions immediately after group forum output
		/** This action is documented in src/includes/extend/buddypress/groups.php. */
		do_action( 'bbp_after_group_forum_display' );
	}

	/** Super sticky filters ***************************************************/

	/**
	 * Strip super stickies from the topic query.
	 *
	 * @since 2.3.0 bbPress (r4809)
	 *
	 * @access private
	 * @param array<array-key, mixed> $super the super sticky post ID's.
	 * @return array<array-key, mixed> (empty)
	 */
	public function no_super_stickies( $super = array() ) {
		$super = array();
		return $super;
	}

	/**
	 * Unset the type super sticky from topic type.
	 *
	 * @since 2.3.0 bbPress (r4809)
	 *
	 * @access private
	 * @param array<string, mixed> $args Topic link arguments.
	 * @return array<string, mixed> Arguments without the to-front link.
	 */
	public function unset_super_sticky( $args = array() ) {
		if ( isset( $args['super'] ) ) {
			unset( $args['super'] );
		}
		return $args;
	}

	/**
	 * Ugly preg_replace to hide the to front admin link.
	 *
	 * @since 2.3.0 bbPress (r4809)
	 *
	 * @access private
	 * @param string               $retval Topic admin link markup.
	 * @param array<string, mixed> $args   Topic link arguments.
	 * @return string Markup without the to-front link.
	 */
	public function hide_super_sticky_admin_link( $retval = '', $args = array() ) {
		if ( strpos( $retval, '(' ) ) {
			$replacement = preg_replace( '/(\(.+?)+(\))/i', '', $retval );
			if ( null !== $replacement ) {
				$retval = $replacement;
			}
		}

		return $retval;
	}

	/** Redirect Helpers ******************************************************/

	/**
	 * Redirect to the group forum screen.
	 *
	 * @since 2.1.0 bbPress (r3789)
	 *
	 * @param string $redirect_url Current redirect URL.
	 * @param string $redirect_to  Unused redirect target.
	 * @param int    $topic_id     Created topic ID.
	 * @return string Redirect URL for the created topic.
	 */
	public function new_topic_redirect_to( $redirect_url = '', $redirect_to = '', $topic_id = 0 ) {
		if ( bp_is_group() && ! bbp_is_topic_pending( $topic_id ) ) {
			$redirect_url = $this->maybe_map_permalink_to_group( $topic_id, $redirect_url ) . '#post-' . $topic_id;
		}

		return $redirect_url;
	}

	/**
	 * Redirect to the group forum screen.
	 *
	 * @since 2.1.0 bbPress (r3799)
	 *
	 * @param string $redirect_url Current redirect URL.
	 * @param string $redirect_to  Unused redirect target.
	 * @param int    $reply_id     Created reply ID.
	 * @return string Redirect URL for the created reply.
	 */
	public function new_reply_redirect_to( $redirect_url = '', $redirect_to = '', $reply_id = 0 ) {

		if ( bp_is_group() && ! bbp_is_topic_pending( bbp_get_reply_topic_id( $reply_id ) ) ) {
			$topic_id       = bbp_get_reply_topic_id( $reply_id );
			$forum_id       = bbp_get_topic_forum_id( $topic_id );
			$group_ids      = bbp_get_forum_inherited_group_ids( $forum_id );
			$reply_position = bbp_get_reply_position( $reply_id, $topic_id );
			$reply_page     = ceil( (int) $reply_position / (int) bbp_get_replies_per_page() );
			$reply_hash     = '#post-' . $reply_id;
			$topic_url      = remove_query_arg( 'bbp_group_forum_id', $this->maybe_map_permalink_to_group( $topic_id, $redirect_url ) );

			// Don't include pagination if on first page
			if ( 1 >= $reply_page ) {
				$redirect_url = trailingslashit( $topic_url );

			// Include pagination
			} else {
				$redirect_url = trailingslashit( $topic_url ) . trailingslashit( bbp_get_paged_slug() ) . trailingslashit( (string) $reply_page );
			}

			if ( ! empty( $group_ids ) ) {
				$redirect_url = $this->add_subforum_route_id( $redirect_url, $forum_id, $group_ids[0] );
			}

			// BuddyPress query-parser routes need page parts as action variables.
			if ( ! empty( $group_ids ) && false !== strpos( $redirect_url, 'bbp_group_forum_id=' ) ) {
				$parts = array( $this->topic_slug, get_post_field( 'post_name', $topic_id ) );
				if ( 1 < $reply_page ) {
					$parts[] = bbp_get_paged_slug();
					$parts[] = $reply_page;
				}
				$redirect_url = $this->add_subforum_route_id( $this->group_forum_url( $group_ids[0], $parts ), $forum_id, $group_ids[0] );
			}

			// Add topic view query arg back to end if it is set
			if ( bbp_get_view_all_for_object( 'moderate', $topic_id ) ) {
				$redirect_url = bbp_add_view_all( $redirect_url, true );
			}

			$redirect_url .= $reply_hash;
		}

		return $redirect_url;
	}

	/**
	 * Redirect to the group admin forum edit screen.
	 *
	 * @since 2.1.0 bbPress (r3654)
	 *
	 * @param string $redirect_url Current redirect URL.
	 * @return string Redirect URL for the group forum settings.
	 */
	public function edit_redirect_to( $redirect_url = '' ) {

		// Get the current group, if there is one
		$group = groups_get_current_group();

		// If this is a group of any kind, empty out the redirect URL
		if ( bp_is_group_admin_screen( $this->slug ) && ( $group instanceof BP_Groups_Group ) ) {
			$redirect_url = trailingslashit( bp_get_root_domain() . '/' . bp_get_groups_root_slug() . '/' . $group->slug . '/admin/' . $this->slug );
		}

		return $redirect_url;
	}

	/** Form Helpers **********************************************************/

	/**
	 * Make Forum Parent a hidden field instead of a selectable one.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @return void
	 */
	public function forum_parent() {
	?>

		<input type="hidden" name="bbp_forum_parent_id" id="bbp_forum_parent_id" value="<?php bbp_group_forums_root_id(); ?>" />

	<?php
	}

	/**
	 * Output a dropdown for picking which group forum this topic is for.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @return void
	 */
	public function topic_parent() {

		// Get the group ID
		$gid       = bp_get_current_group_id();

		// Get the forum IDs for this group
		$forum_ids = bbp_get_group_forum_ids_with_descendants( $gid );
		if ( empty( $forum_ids ) ) {
			return;
		}

		// Attempt to get the current topic forum ID
		$topic_id  = bbp_get_topic_id();
		$forum_id  = bbp_get_topic_forum_id( $topic_id );

		// Setup the query arguments - note that these may be overridden later
		// by various bbPress visibility and capability filters.
		$args = array(
			'post_type'   => bbp_get_forum_post_type(),
			'post_status' => array_merge( bbp_get_public_forum_statuses(), array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ) ),
			'include'     => $forum_ids,
			'numberposts' => -1,
			'orderby'     => 'menu_order',
			'order'       => 'ASC',
		);

		// Get the forum objects for these forum IDs
		$forums = array();
		$posts  = get_posts( $args );
		foreach ( $posts as $forum ) {
			if ( current_user_can( 'read_forum', $forum->ID ) ) {
				$forums[] = $forum;
			}
		}
		if ( empty( $forums ) ) {
			return;
		}

		// Setup the dropdown arguments
		$dd_args = array(
			'posts'    => $forums,
			'selected' => $forum_id,
		); ?>

		<p>
			<label for="bbp_forum_id"><?php esc_html_e( 'Forum:', 'bbpress' ); ?></label><br />
			<?php bbp_dropdown( $dd_args ); ?>
		</p>

	<?php
	}

	/**
	 * Permissions to view the 'New Topic'/'Reply To' form in a BuddyPress group.
	 *
	 * @since 2.3.0 bbPress (r4609)
	 *
	 * @param bool $retval Whether the reply form is currently allowed.
	 *
	 * @return bool
	 */
	public function form_permissions( $retval = false ) {
		// Do not restore a creation form denied by the site-wide status.
		if ( ! $retval && ! bbp_current_user_can_post_in_forums() ) {
			return false;
		}

		// Bail if user is not logged in
		if ( ! is_user_logged_in() ) {
			return $retval;

		// Keymasters can always pass go
		} elseif ( bbp_is_user_keymaster() ) {
			$retval = true;

		// Non-members cannot see forms
		} elseif ( ! bbp_group_is_member() ) {
			$retval = false;

		// Banned users cannot see forms
		} elseif ( bbp_group_is_banned() ) {
			$retval = false;
		}

		return $retval;
	}

	/**
	 * Add a hidden input field on the group settings page if the group forum is
	 * enabled.
	 *
	 * Due to the way BuddyPress' group admin settings page saves its settings,
	 * we need to let BP know that bbPress added a forum.
	 *
	 * @since 2.4.0 bbPress (r5027)
	 *
	 * @link https://bbpress.trac.wordpress.org/ticket/2339/
	 * @see groups_screen_group_admin_settings()
	 * @return void
	 */
	public function group_settings_hidden_field() {

		// if a forum is not enabled, we don't need to add this field
		if ( ! bp_group_is_forum_enabled() ) {
			return;
		} ?>

		<input type="hidden" name="group-show-forum" id="group-show-forum" value="1" />

	<?php
	}

	/** Permalink Mappers *****************************************************/

	/**
	 * Get the URL for a group.
	 *
	 * @since 2.6.14 bbPress (r7316)
	 *
	 * @param int|BP_Groups_Group $group_id Group ID or group object.
	 * @return string
	 */
	private function group_url( $group_id = 0 ) {

		// Default return value
		$retval = '';

		// BuddyPress 12.0 and newer (rewrite rules)
		if ( function_exists( 'bp_get_group_url' ) ) {
			$retval = bp_get_group_url( $group_id );

		// BuddyPress before 12.0 (deprecated code is intentionally included)
		} elseif ( function_exists( 'bp_get_group_permalink' ) ) {
			$retval = bp_get_group_permalink( $group_id );
		}

		// Return
		return $retval;
	}

	/**
	 * Get a forum route URL for a group.
	 *
	 * @since 2.6.20 bbPress (r7878)
	 *
	 * @param int|BP_Groups_Group $group_id         Group ID or group object.
	 * @param array<int, mixed>   $action_variables Group forum route parts.
	 * @return string
	 */
	private function group_forum_url( $group_id = 0, $action_variables = array() ) {

		// BuddyPress 12.0 and newer support URLs built from route parts.
		if ( function_exists( 'bp_get_group_url' ) ) {
			return bp_get_group_url(
				$group_id,
				array(
					'single_item_action'           => $this->slug,
					'single_item_action_variables' => $action_variables,
				)
			);
		}

		// BuddyPress before 12.0 uses path-based group URLs.
		if ( ! is_object( $group_id ) ) {
			$group_id = groups_get_group( array( 'group_id' => $group_id ) );
		}

		$retval = trailingslashit( $this->group_url( $group_id ) ) . trailingslashit( $this->slug );

		foreach ( $action_variables as $action_variable ) {
			$retval .= trailingslashit( bbp_parse_string( $action_variable ) );
		}

		return user_trailingslashit( $retval );
	}

	/**
	 * Keep descendant forum URLs within their BuddyPress group.
	 *
	 * @since 2.7.0 bbPress (r8409)
	 *
	 * @param string $url      Group forum URL.
	 * @param int    $forum_id Forum ID.
	 * @param int    $group_id Group ID.
	 * @return string Group forum URL.
	 */
	private function add_subforum_route_id( $url, $forum_id, $group_id ) {
		$forum_ids = bbp_get_group_forum_ids( $group_id );

		if ( (int) reset( $forum_ids ) === (int) $forum_id ) {
			return $url;
		}

		// add_query_arg() treats the pagination placeholder's hash as a fragment.
		$url = str_replace( '%#%', '__bbp_group_page__', $url );
		$url = add_query_arg( 'bbp_group_forum_id', $forum_id, $url );

		return str_replace( '__bbp_group_page__', '%#%', $url );
	}

	/**
	 * Get the management URL for a group.
	 *
	 * @since 2.6.14 bbPress (r7316)
	 *
	 * @param int|BP_Groups_Group $group_id Group ID or group object.
	 * @return string
	 */
	private function group_manage_url( $group_id = 0 ) {

		// Default return value
		$retval = '';

		// BuddyPress < 12.0 (deprecated code is intentionally included)
		if ( function_exists( 'bp_get_group_admin_permalink' ) ) {
			$retval = bp_get_group_admin_permalink( $group_id );

		// BuddyPress > 12.0 (rewrite rules)
		} elseif ( function_exists( 'bp_get_group_manage_url' ) ) {
			$retval = bp_get_group_manage_url( $group_id );
		}

		// Return
		return $retval;
	}

	/**
	 * Maybe map a bbPress forum/topic/reply permalink to the corresponding group.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param int          $post_id Post ID to map.
	 * @param string|false $url     Original URL, or false when none is supplied.
	 * @return string|false Group URL, or the original URL when no mapping exists.
	 */
	private function maybe_map_permalink_to_group( $post_id = 0, $url = false ) {
		$pending_topic_id = 0;

		switch ( get_post_type( $post_id ) ) {

			// Reply
			case bbp_get_reply_post_type() :
				$forum_id = bbp_get_reply_forum_id( $post_id );
				$url_end  = trailingslashit( $this->reply_slug ) . get_post_field( 'post_name', $post_id );
				$route_parts = array( $this->reply_slug, get_post_field( 'post_name', $post_id ) );
				break;

			// Topic
			case bbp_get_topic_post_type() :
				$forum_id = bbp_get_topic_forum_id( $post_id );

				// Pending topics use an explicit ID instead of an empty post name.
				if ( bbp_is_topic_pending( $post_id ) ) {
					$pending_topic_id = $post_id;
					$url_end          = trailingslashit( $this->topic_slug ) . bbp_get_pending_status_id();
					$route_parts      = array( $this->topic_slug, bbp_get_pending_status_id() );

				// Published topics use their post name.
				} else {
					$url_end = trailingslashit( $this->topic_slug ) . get_post_field( 'post_name', $post_id );
					$route_parts = array( $this->topic_slug, get_post_field( 'post_name', $post_id ) );
				}
				break;

			// Forum
			case bbp_get_forum_post_type() :
				$forum_id = $post_id;
				$url_end  = ''; //get_post_field( 'post_name', $post_id );
				$route_parts = array();
				break;

			// Unknown
			default :
				return $url;
		}

		// Get group ID's for this forum
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		// Bail if the post isn't associated with a group
		if ( empty( $group_ids ) ) {
			return $url;
		}

		// @todo Multiple group forums/forum groups
		$group_id = $group_ids[0];
		$group    = groups_get_group( array( 'group_id' => $group_id ) );

		// Build the group route.
		if ( ! empty( $pending_topic_id ) ) {
			$retval = $this->group_forum_url(
				$group,
				array( $this->topic_slug, bbp_get_pending_status_id() )
			);
		} else {
			$group_permalink = bp_is_group_admin_screen( $this->slug )
				? $this->group_manage_url( $group )
				: $this->group_url( $group );

			$retval = trailingslashit( trailingslashit( trailingslashit( $group_permalink ) . $this->slug ) . $url_end );

			// Preserve BuddyPress's route parts when a child needs a query argument.
			$direct_forum_ids = bbp_get_group_forum_ids( $group_id );
			if ( (int) reset( $direct_forum_ids ) !== (int) $forum_id ) {
				$retval = $this->group_forum_url( $group, $route_parts );
			}
		}

		// Add the pending topic ID without overloading its post name.
		if ( ! empty( $pending_topic_id ) ) {
			$retval = add_query_arg( 'bbp_topic_id', $pending_topic_id, $retval );
			$retval = bbp_add_view_all( $retval, true );
		}
		if ( false === $retval ) {
			return false;
		}

		return $this->add_subforum_route_id( $retval, $forum_id, $group_id );
	}

	/**
	 * Map a forum permalink to its corresponding group.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @param string $url       Original permalink.
	 * @param int    $forum_id Forum ID.
	 * @return string|false
	 */
	public function map_forum_permalink_to_group( $url, $forum_id ) {
		return $this->maybe_map_permalink_to_group( $forum_id, $url );
	}

	/**
	 * Map a topic permalink to its group forum.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @param string $url       Original permalink.
	 * @param int    $topic_id Topic ID.
	 * @return string|false
	 */
	public function map_topic_permalink_to_group( $url, $topic_id ) {
		return $this->maybe_map_permalink_to_group( $topic_id, $url );
	}

	/**
	 * Map a reply permalink to its group forum.
	 *
	 * @since 2.1.0 bbPress (r3746)
	 *
	 * @param string $url       Original permalink.
	 * @param int    $reply_id Reply ID.
	 * @return string|false
	 */
	public function map_reply_permalink_to_group( $url, $reply_id ) {
		return $this->maybe_map_permalink_to_group( bbp_get_reply_topic_id( $reply_id ), $url );
	}

	/**
	 * Keep reply anchors and pages inside the child's group route.
	 *
	 * @since 2.7.0 bbPress (r8409)
	 *
	 * @param string $url         Reply URL.
	 * @param int    $reply_id    Reply ID.
	 * @param string $redirect_to Optional redirect target.
	 * @return string Reply URL.
	 */
	public function map_reply_url_to_group( $url, $reply_id, $redirect_to = '' ) {
		$topic_id  = bbp_is_topic( $reply_id ) ? $reply_id : bbp_get_reply_topic_id( $reply_id );
		$forum_id  = bbp_get_topic_forum_id( $topic_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );
		$forum_ids = ! empty( $group_ids ) ? bbp_get_group_forum_ids( $group_ids[0] ) : array();

		if ( empty( $group_ids ) || bbp_is_topic_pending( $topic_id ) || ( (int) reset( $forum_ids ) === (int) $forum_id ) ) {
			return $url;
		}

		$parts = array( $this->topic_slug, get_post_field( 'post_name', $topic_id ) );
		$page  = bbp_thread_replies()
			? 1
			: ceil( (int) bbp_get_reply_position( $reply_id, $topic_id ) / (int) bbp_get_replies_per_page() );

		if ( 1 < $page ) {
			$parts[] = bbp_get_paged_slug();
			$parts[] = $page;
		}

		$url = $this->group_forum_url( $group_ids[0], $parts );
		$url = $this->add_subforum_route_id( $url, $forum_id, $group_ids[0] );

		if ( bbp_get_view_all_for_object( 'edit_others_replies', $topic_id ) ) {
			$url = bbp_add_view_all( $url, true );
		}

		return $url . '#post-' . $reply_id;
	}

	/**
	 * Fix child topic page links within a forum's topic list.
	 *
	 * @since 2.7.0 bbPress (r8409)
	 *
	 * @param array<string, mixed>|string $pagination Pagination arguments or rendered links.
	 * @return array<string, mixed>|string Pagination arguments or rendered links.
	 */
	public function topic_loop_pagination( $pagination ) {
		if ( ! is_array( $pagination ) || empty( $pagination['base'] ) || ! is_string( $pagination['base'] ) || false === strpos( $pagination['base'], 'bbp_group_forum_id=' ) ) {
			return $pagination;
		}

		$topic_id  = bbp_get_topic_id();
		$forum_id  = bbp_get_topic_forum_id( $topic_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		if ( empty( $group_ids ) || bbp_is_topic_pending( $topic_id ) ) {
			return $pagination;
		}

		$pagination['base'] = $this->group_forum_url(
			$group_ids[0],
			array( $this->topic_slug, get_post_field( 'post_name', $topic_id ), bbp_get_paged_slug(), '%#%' )
		);
		$pagination['base'] = $this->add_subforum_route_id( $pagination['base'], $forum_id, $group_ids[0] );

		return $pagination;
	}

	/**
	 * Map a topic edit URL to its group forum.
	 *
	 * @since 2.6.20 bbPress (r7878)
	 *
	 * @param string $url      Topic edit URL.
	 * @param int    $topic_id Topic ID.
	 * @return string|false Topic edit URL, or false when unavailable.
	 */
	public function map_topic_edit_url_to_group( $url, $topic_id ) {

		$forum_id  = bbp_get_topic_forum_id( $topic_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		if ( empty( $group_ids ) ) {
			return $url;
		}

		$pending = bbp_is_topic_pending( $topic_id );
		$slug    = $pending ? bbp_get_pending_status_id() : get_post_field( 'post_name', $topic_id );
		$url     = $this->group_forum_url( $group_ids[0], array( $this->topic_slug, $slug, bbp_get_edit_slug() ) );

		if ( $pending ) {
			$url = add_query_arg( 'bbp_topic_id', $topic_id, $url );
		}

		$url = bbp_add_view_all( $url, $pending );
		if ( false === $url ) {
			return false;
		}

		return $this->add_subforum_route_id( $url, $forum_id, $group_ids[0] );
	}

	/**
	 * Map a reply edit link to its group forum.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param string $url       Original permalink.
	 * @param int    $reply_id Reply ID.
	 * @return string
	 */
	public function map_reply_edit_url_to_group( $url, $reply_id ) {
		$new = $this->maybe_map_permalink_to_group( $reply_id );

		if ( empty( $new ) ) {
			return $url;
		}

		$forum_id  = bbp_get_reply_forum_id( $reply_id );
		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );
		$forum_ids = ! empty( $group_ids ) ? bbp_get_group_forum_ids( $group_ids[0] ) : array();

		if ( ! empty( $group_ids ) && ( (int) reset( $forum_ids ) !== (int) $forum_id ) ) {
			$new = $this->group_forum_url( $group_ids[0], array( $this->reply_slug, get_post_field( 'post_name', $reply_id ), bbp_get_edit_slug() ) );
			return $this->add_subforum_route_id( $new, $forum_id, $group_ids[0] );
		}

		return trailingslashit( $new ) . bbp_get_edit_slug() . '/';
	}

	/**
	 * Map a post link to its group forum.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param string  $url  Original post URL.
	 * @param WP_Post $post Post to map.
	 * @return string|false
	 */
	public function post_link( $url, $post ) {
		return $this->maybe_map_permalink_to_group( $post->ID, $url );
	}

	/**
	 * Map a page link to its group forum.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param string $url     Original page URL.
	 * @param int    $post_id Page ID.
	 * @return string|false
	 */
	public function page_link( $url, $post_id ) {
		return $this->maybe_map_permalink_to_group( $post_id, $url );
	}

	/**
	 * Map a custom post type link to its group forum.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param string  $url  Original post type URL.
	 * @param WP_Post $post Post to map.
	 * @return string|false
	 */
	public function post_type_link( $url, $post ) {
		return $this->maybe_map_permalink_to_group( $post->ID, $url );
	}

	/**
	 * Fix pagination of topics on forum view.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param array<string, mixed> $args Topic pagination arguments.
	 * @return array<string, mixed>
	 */
	public function topic_pagination( $args ) {
		$forum_id = bbp_get_forum_id();
		$new      = $this->maybe_map_permalink_to_group( $forum_id );

		if ( empty( $new ) ) {
			return $args;
		}

		$group_ids    = bbp_get_forum_inherited_group_ids( $forum_id );
		$args['base'] = trailingslashit( remove_query_arg( 'bbp_group_forum_id', $new ) ) . bbp_get_paged_slug() . '/%#%/';
		if ( ! empty( $group_ids ) ) {
			$args['base'] = $this->add_subforum_route_id( $args['base'], $forum_id, $group_ids[0] );
			if ( false !== strpos( $args['base'], 'bbp_group_forum_id=' ) ) {
				$args['base'] = $this->add_subforum_route_id(
					$this->group_forum_url( $group_ids[0], array( bbp_get_paged_slug(), '%#%' ) ),
					$forum_id,
					$group_ids[0]
				);
			}
		}

		return $args;
	}

	/**
	 * Fix pagination of replies on topic view.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @param array<string, mixed> $args Reply pagination arguments.
	 * @return array<string, mixed>
	 */
	public function replies_pagination( $args ) {
		$topic_id = bbp_get_topic_id();
		$forum_id = bbp_get_topic_forum_id( $topic_id );
		$new      = $this->maybe_map_permalink_to_group( $topic_id );
		if ( empty( $new ) ) {
			return $args;
		}

		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );
		$args['base'] = bbp_is_topic_pending()
			? add_query_arg( 'paged', '%#%', $new )
			: trailingslashit( remove_query_arg( 'bbp_group_forum_id', $new ) ) . bbp_get_paged_slug() . '/%#%/';

		if ( ! bbp_is_topic_pending() && ! empty( $group_ids ) ) {
			$args['base'] = $this->add_subforum_route_id( $args['base'], $forum_id, $group_ids[0] );
			if ( false !== strpos( $args['base'], 'bbp_group_forum_id=' ) ) {
				$args['base'] = $this->add_subforum_route_id(
					$this->group_forum_url( $group_ids[0], array( $this->topic_slug, get_post_field( 'post_name', $topic_id ), bbp_get_paged_slug(), '%#%' ) ),
					$forum_id,
					$group_ids[0]
				);
			}
		}

		return $args;
	}

	/**
	 * Fixes rewrite pagination in BuddyPress Group Forums & Topics.
	 *
	 * Required for compatibility with BuddyPress > 12.0, where the /groups/
	 * rewrite rule will be caught before bbPress's /page/ rule.
	 *
	 * @since 2.6.14 bbPress (r7316)
	 *
	 * @param  object $query  Verified query object.
	 * @param  string $type   Type of variable to compare to.
	 * @return mixed  Verified object if valid, Default or null if invalid.
	 */
	public function rewrite_pagination( $query, $type = '' ) {

		// Bail if wrong global
		if ( 'wp_query' !== $type ) {
			return $query;
		}

		// Bail if not inside a BuddyPress Group
		if ( ! bp_is_group() ) {
			return $query;
		}

		// Bail if not inside a BuddyPress Group Forum
		if ( ! bp_is_current_action( 'forum' ) ) {
			return $query;
		}

		// Default "paged" value
		$page_number = null;

		// Can't use bbp_is_single_topic() because it triggers a loop.
		$is_single_topic = bp_is_action_variable( 'topic', 0 );

		// Single Topic
		if ( true === $is_single_topic ) {

			// Get the page number from 3rd position
			if ( bp_is_action_variable( 'page', 2 ) ) {
				$page_number = bp_action_variable( 3 );
			}

		// Default (Single Forum)
		} elseif ( bp_is_action_variable( 'page', 0 ) ) {
			$page_number = bp_action_variable( 1 );
		}

		// Bail if no page number
		if ( empty( $page_number ) ) {
			return $query;
		}

		// Set the 'paged' WP_Query var to the new action-based value
		if ( $query instanceof WP_Query ) {
			$query->set( 'paged', $page_number );
		}

		// Return the filtered/modified object
		return $query;
	}

	/**
	 * Ensure that forum content associated with a BuddyPress group can only be
	 * viewed via the group URL.
	 *
	 * @since 2.2.0 bbPress (r4395)
	 *
	 * @return void
	 */
	public function redirect_canonical() {

		// Bail if on a RSS feed
		if ( is_feed() ) {
			return;
		}

		$is_topic = bbp_is_single_topic();
		$topic_id = 0;
		$slug     = '';

		// Viewing a single forum
		if ( bbp_is_single_forum() ) {
			$forum_id  = get_the_ID();
			if ( false === $forum_id ) {
				return;
			}
			$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		// Viewing a single topic
		} elseif ( $is_topic ) {
			$topic_id  = get_the_ID();
			if ( false === $topic_id ) {
				return;
			}
			$slug      = bbp_is_topic_pending( $topic_id )
				? bbp_get_pending_status_id()
				: get_post_field( 'post_name', $topic_id );
			$forum_id  = bbp_get_topic_forum_id( $topic_id );
			$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		// Not a forum or topic
		} else {
			return;
		}

		// Bail if not a group forum
		if ( empty( $group_ids ) ) {
			return;
		}

		// Use the first group ID
		$group_id = $group_ids[0];
		$group    = groups_get_group( array( 'group_id' => $group_id ) );

		if ( $is_topic && bbp_is_topic_pending( $topic_id ) ) {
			$redirect_to = $this->group_forum_url(
				$group,
				array( $this->topic_slug, bbp_get_pending_status_id() )
			);
		} else {
			$group_link  = trailingslashit( $this->group_url( $group ) );
			$redirect_to = trailingslashit( $group_link . $this->slug );
		}

		// Add topic slug to URL
		if ( $is_topic && ! bbp_is_topic_pending( $topic_id ) ) {
			$redirect_to  = trailingslashit( $redirect_to . $this->topic_slug . '/' . $slug );
		}

		if ( $is_topic && bbp_is_topic_pending( $topic_id ) ) {
			$redirect_to = add_query_arg( 'bbp_topic_id', $topic_id, $redirect_to );
			$redirect_to = bbp_add_view_all( $redirect_to, true );
		}

		if ( false === $redirect_to ) {
			return;
		}

		$redirect_to = $this->add_subforum_route_id( $redirect_to, $forum_id, $group_id );

		bp_core_redirect( $redirect_to );
	}

	/** Activity **************************************************************/

	/**
	 * Map a forum post to its corresponding group in the group activity stream.
	 *
	 * @since 2.2.0 bbPress (r4399)
	 *
	 * @param array<string, mixed> $args Arguments from BBP_BuddyPress_Activity::record_activity().
	 *
	 * @return array<string, mixed>
	 */
	public function map_activity_to_group( $args = array() ) {
		$parent_id = ! empty( $args['secondary_item_id'] ) ? abs( bbp_parse_int( $args['secondary_item_id'] ) ) : 0;
		$forum_id = empty( $parent_id )
			? 0
			: ( bbp_is_forum( $parent_id ) ? $parent_id : bbp_get_topic_forum_id( $parent_id ) );

		if ( empty( $forum_id ) ) {
			return $args;
		}

		$group_ids = bbp_get_forum_inherited_group_ids( $forum_id );

		if ( empty( $group_ids ) ) {
			return $args;
		}

		$group = groups_get_group( array( 'group_id' => $group_ids[0] ) );
		if ( empty( $group->id ) ) {
			return $args;
		}

		// Set the component to 'groups' so the activity item shows up in the group
		$args['component']         = buddypress()->groups->id;

		// Move the forum post ID to the secondary item ID
		$args['secondary_item_id'] = $args['item_id'];

		// Set the item ID to the group ID so the activity item shows up in the group
		$args['item_id']           = $group->id;
		$args['hide_sitewide']     = ! empty( $args['hide_sitewide'] ) || ( 'public' !== $group->status ) || ! bbp_is_forum_public( $forum_id );

		// Update the group's last activity
		groups_update_last_activity( $group->id );

		return $args;
	}
}
endif;
