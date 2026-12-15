<?php

/**
 * bbPress BuddyPress Component Class.
 *
 * bbPress and BuddyPress are designed to connect together seamlessly and
 * invisibly, and this is the hunk of code necessary to make that happen.
 *
 * The code in this BuddyPress Extension does some pretty complicated stuff,
 * far outside the realm of the simplicity bbPress is traditionally known for.
 *
 * While the rest of bbPress serves as an example of how to write pretty, simple
 * code, what's in these files is pure madness. It should not be used as an
 * example of anything other than successfully juggling chainsaws and puppy-dogs.
 *
 * @package bbPress
 * @subpackage BuddyPress
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BBP_Forums_Component' ) ) :
/**
 * Loads Forums Component.
 *
 * @since 2.1.0 bbPress (r3552)
 *
 * @package bbPress
 * @subpackage BuddyPress
 */
class BBP_Forums_Component extends BP_Component {

	/**
	 * BuddyPress Members component shim.
	 *
	 * @since 2.6.14 bbPress (r7305)
	 *
	 * @var BBP_BuddyPress_Members|null
	 */
	public $members;

	/**
	 * BuddyPress Activity component shim.
	 *
	 * @since 2.6.14 bbPress (r7305)
	 *
	 * @var void|BBP_BuddyPress_Activity
	 */
	public $activity;

	/**
	 * Start the forums component creation process.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 */
	public function __construct() {
		parent::start(
			'forums',
			esc_html__( 'Forums', 'bbpress' ),
			bbpress()->includes_dir . 'extend/buddypress/'
		);
		$this->includes();
		$this->setup_globals();
		$this->setup_actions();
		$this->fully_loaded();
	}

	/**
	 * Include BuddyPress classes and functions.
	 *
	 * @param list<string> $includes Additional files to include.
	 * @return void
	 */
	public function includes( $includes = array() ) {

		// Helper BuddyPress functions
		$includes[] = 'functions.php';

		// Members modifications
		$includes[] = 'members.php';

		// BuddyPress Notifications Extension functions
		if ( bp_is_active( 'notifications' ) ) {
			$includes[] = 'notifications.php';
		}

		// BuddyPress Activity Extension class
		if ( bp_is_active( 'activity' ) ) {
			$includes[] = 'activity.php';
		}

		// BuddyPress Group Extension class
		if ( bbp_is_group_forums_active() && bp_is_active( 'groups' ) ) {
			$includes[] = 'groups.php';
		}

		// Require files if they exist
		foreach ( $includes as $file ) {

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( @is_file( $this->path . $file ) ) {
				require $this->path . $file;
			}
		}

		/**
		 * Hook for plugins to include files, if necessary.
		 *
		 * @since 2.6.0 bbPress (r3552)
		 */
		do_action( "bp_{$this->id}_includes" );
	}

	/**
	 * Setup globals.
	 *
	 * The BP_FORUMS_SLUG constant is deprecated, and only used here for
	 * backwards compatibility.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param array<string, mixed> $args Component arguments replaced with bbPress defaults.
	 * @return void
	 */
	public function setup_globals( $args = array() ) {
		$bp = buddypress();

		// Define the parent forum ID
		if ( ! defined( 'BP_FORUMS_PARENT_FORUM_ID' ) ) {
			define( 'BP_FORUMS_PARENT_FORUM_ID', 1 );
		}

		// Define a slug, if necessary
		if ( ! defined( 'BP_FORUMS_SLUG' ) ) {
			define( 'BP_FORUMS_SLUG', $this->id );
		}

		// Use the legacy BuddyPress directory page slug when it is available.
		$root_slug  = BP_FORUMS_SLUG;
		$pages      = null;
		$forum_page = null;
		if ( isset( $bp->pages ) ) {
			$pages = $bp->pages;
		}
		if ( is_object( $pages ) && isset( $pages->forums ) ) {
			$forum_page = $pages->forums;
		}
		if ( is_object( $forum_page ) && isset( $forum_page->slug ) && is_string( $forum_page->slug ) ) {
			$root_slug = $forum_page->slug;
		}

		// All arguments for forums component
		$args = array(
			'path'          => BP_PLUGIN_DIR,
			'slug'          => BP_FORUMS_SLUG,
			'root_slug'     => $root_slug,
			'has_directory' => false,
			'search_string' => esc_html__( 'Search Forums...', 'bbpress' ),
		);

		parent::setup_globals( $args );
	}

	/**
	 * Setup the actions.
	 *
	 * @since 2.2.0 bbPress (r4397)
	 *
	 * @access private
	 * @link https://bbpress.trac.wordpress.org/ticket/2176
	 * @return void
	 */
	public function setup_actions() {

		// Setup the components
		add_action( 'bp_init', array( $this, 'setup_components' ), 7 );

		/** Dependencies ******************************************************/

		// Allow plugins to modify these actions
		/**
		 * Fires after the BuddyPress extension is loaded.
		 *
		 * @since 2.7.0 bbPress (r7382)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_extend_buddypress_loaded', array( &$this ) );

		parent::setup_actions();
	}

	/**
	 * Instantiate classes for BuddyPress integration.
	 *
	 * @since 2.6.0 bbPress (r5271)
	 *
	 * @return void
	 */
	public function setup_components() {

		// Always load the members component
		$this->members = new BBP_BuddyPress_Members();

		// Create new activity class
		if ( bp_is_active( 'activity' ) ) {
			$this->activity = new BBP_BuddyPress_Activity();
		}

		// Register the group extension only if groups are active
		if ( bbp_is_group_forums_active() && bp_is_active( 'groups' ) ) {
			bp_register_group_extension( 'BBP_Forums_Group_Extension' );
		}
	}

	/**
	 * Allow the variables, actions, and filters to be modified by third party
	 * plugins and themes.
	 *
	 * @since 2.6.0 bbPress (r5271)
	 *
	 * @return void
	 */
	private function fully_loaded() {
		/**
		 * Fires after the BuddyPress component is loaded.
		 *
		 * @since 2.1.0 bbPress (r3904)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_buddypress_loaded', array( $this ) );
	}

	/**
	 * Setup BuddyBar navigation.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param array<array-key, mixed> $main_nav Main navigation items.
	 * @param array<array-key, mixed> $sub_nav  Secondary navigation items.
	 * @return void
	 */
	public function setup_nav( $main_nav = array(), $sub_nav = array() ) {

		// Prefer the displayed member when viewing another user's profile.
		$user_id = bp_displayed_user_id() ? bp_displayed_user_id() : bp_loggedin_user_id();
		if ( ! $user_id ) {
			return;
		}

		// Add 'Forums' to the main navigation
		$main_nav = array(
			'name'                => esc_html__( 'Forums', 'bbpress' ),
			'slug'                => $this->slug,
			'position'            => 80,
			'screen_function'     => 'bbp_member_forums_screen_topics',
			'default_subnav_slug' => bbp_get_topic_archive_slug(),
			'item_css_id'         => $this->id
		);

		// Legacy BuddyPress sets up navigation before our member filters load.
		$use_member_links = isset( $this->members ) && bp_is_root_blog();
		$forums_link      = false;
		if ( ! function_exists( 'bp_members_get_user_url' ) ) {
			$user_domain = bp_displayed_user_id() ? bp_displayed_user_domain() : bp_loggedin_user_domain();
			$forums_link = trailingslashit( $user_domain . $this->slug );
		}

		// Topics started
		$sub_nav[] = array(
			'name'            => esc_html__( 'Topics Started', 'bbpress' ),
			'slug'            => bbp_get_topic_archive_slug(),
			'link'            => $use_member_links ? bbp_get_user_topics_created_url( $user_id ) : false,
			'parent_url'      => $forums_link,
			'parent_slug'     => $this->slug,
			'screen_function' => 'bbp_member_forums_screen_topics',
			'position'        => 20,
			'item_css_id'     => 'topics'
		);

		// Replies to topics
		$sub_nav[] = array(
			'name'            => esc_html__( 'Replies Created', 'bbpress' ),
			'slug'            => bbp_get_reply_archive_slug(),
			'link'            => $use_member_links ? bbp_get_user_replies_created_url( $user_id ) : false,
			'parent_url'      => $forums_link,
			'parent_slug'     => $this->slug,
			'screen_function' => 'bbp_member_forums_screen_replies',
			'position'        => 40,
			'item_css_id'     => 'replies'
		);

		// Engagements
		if ( bbp_is_engagements_active() ) {
			$sub_nav[] = array(
				'name'            => esc_html__( 'Engagements', 'bbpress' ),
				'slug'            => bbp_get_user_engagements_slug(),
				'link'            => $use_member_links ? bbp_get_user_engagements_url( $user_id ) : false,
				'parent_url'      => $forums_link,
				'parent_slug'     => $this->slug,
				'screen_function' => 'bbp_member_forums_screen_engagements',
				'position'        => 60,
				'item_css_id'     => 'engagements'
			);
		}

		// Mention history is private to the owner and authorized profile editors.
		$sub_nav[] = array(
			'name'            => esc_html__( 'Mentions', 'bbpress' ),
			'slug'            => bbp_get_user_mentions_slug(),
			'link'            => $use_member_links ? bbp_get_user_mentions_url( $user_id ) : false,
			'parent_url'      => $forums_link,
			'parent_slug'     => $this->slug,
			'screen_function' => 'bbp_member_forums_screen_mentions',
			'position'        => 70,
			'item_css_id'     => 'mentions',
			'user_has_access' => bbp_current_user_can_view_mentions( $user_id )
		);

		// Favorite topics
		if ( bbp_is_favorites_active() ) {
			$sub_nav[] = array(
				'name'            => esc_html__( 'Favorites', 'bbpress' ),
				'slug'            => bbp_get_user_favorites_slug(),
				'link'            => $use_member_links ? bbp_get_favorites_permalink( $user_id ) : false,
				'parent_url'      => $forums_link,
				'parent_slug'     => $this->slug,
				'screen_function' => 'bbp_member_forums_screen_favorites',
				'position'        => 80,
				'item_css_id'     => 'favorites'
			);
		}

		// Subscribed topics (my profile only)
		if ( bp_is_my_profile() && bbp_is_subscriptions_active() ) {
			$sub_nav[] = array(
				'name'            => esc_html__( 'Subscriptions', 'bbpress' ),
				'slug'            => bbp_get_user_subscriptions_slug(),
				'link'            => $use_member_links ? bbp_get_subscriptions_permalink( $user_id ) : false,
				'parent_url'      => $forums_link,
				'parent_slug'     => $this->slug,
				'screen_function' => 'bbp_member_forums_screen_subscriptions',
				'position'        => 100,
				'item_css_id'     => 'subscriptions'
			);
		}

		parent::setup_nav( $main_nav, $sub_nav );
	}

	/**
	 * Set up the admin bar.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @param array<array-key, mixed> $wp_admin_nav Admin bar navigation items.
	 * @return void
	 */
	public function setup_admin_bar( $wp_admin_nav = array() ) {

		// Menus for logged in user
		if ( is_user_logged_in() ) {

			$user_id               = bp_loggedin_user_id();
			$my_account_link       = bbp_get_user_profile_url( $user_id );
			$my_topics_link        = bbp_get_user_topics_created_url( $user_id );
			$my_replies_link       = bbp_get_user_replies_created_url( $user_id );
			$my_engagements_link   = bbp_get_user_engagements_url( $user_id );
			$my_favorites_link     = bbp_get_favorites_permalink( $user_id );
			$my_subscriptions_link = bbp_get_subscriptions_permalink( $user_id );

			// Add the "My Account" sub menus
			$wp_admin_nav[] = array(
				'parent' => buddypress()->my_account_menu_id,
				'id'     => 'my-account-' . $this->id,
				'title'  => esc_html__( 'Forums', 'bbpress' ),
				'href'   => $my_account_link
			);

			// Topics
			$wp_admin_nav[] = array(
				'parent' => 'my-account-' . $this->id,
				'id'     => 'my-account-' . $this->id . '-topics',
				'title'  => esc_html__( 'Topics Started', 'bbpress' ),
				'href'   => $my_topics_link
			);

			// Replies
			$wp_admin_nav[] = array(
				'parent' => 'my-account-' . $this->id,
				'id'     => 'my-account-' . $this->id . '-replies',
				'title'  => esc_html__( 'Replies Created', 'bbpress' ),
				'href'   => $my_replies_link
			);

			// Engagements
			if ( bbp_is_engagements_active() ) {
				$wp_admin_nav[] = array(
					'parent' => 'my-account-' . $this->id,
					'id'     => 'my-account-' . $this->id . '-engagements',
					'title'  => esc_html__( 'Engagements', 'bbpress' ),
					'href'   => $my_engagements_link
				);
			}

			// Mentions
			if ( bbp_current_user_can_view_mentions( $user_id ) ) {
				$my_mentions_link = bbp_get_user_mentions_url( $user_id );
				$wp_admin_nav[] = array(
					'parent' => 'my-account-' . $this->id,
					'id'     => 'my-account-' . $this->id . '-mentions',
					'title'  => esc_html__( 'Mentions', 'bbpress' ),
					'href'   => $my_mentions_link
				);
			}

			// Favorites
			if ( bbp_is_favorites_active() ) {
				$wp_admin_nav[] = array(
					'parent' => 'my-account-' . $this->id,
					'id'     => 'my-account-' . $this->id . '-favorites',
					'title'  => esc_html__( 'Favorite Topics', 'bbpress' ),
					'href'   => $my_favorites_link
				);
			}

			// Subscriptions
			if ( bbp_is_subscriptions_active() ) {
				$wp_admin_nav[] = array(
					'parent' => 'my-account-' . $this->id,
					'id'     => 'my-account-' . $this->id . '-subscriptions',
					'title'  => esc_html__( 'Subscribed Topics', 'bbpress' ),
					'href'   => $my_subscriptions_link
				);
			}
		}

		parent::setup_admin_bar( $wp_admin_nav );
	}

	/**
	 * Sets up the title for pages and <title>.
	 *
	 * @since 2.1.0 bbPress (r3552)
	 *
	 * @return void
	 */
	public function setup_title() {
		$bp = buddypress();

		// Adjust title based on view
		if ( bp_is_forums_component() ) {
			if ( bp_is_my_profile() ) {
				$bp->bp_options_title = esc_html__( 'Forums', 'bbpress' );
			} elseif ( bp_is_user() ) {
				$bp->bp_options_avatar = bp_core_fetch_avatar(
					array(
						'item_id' => bp_displayed_user_id(),
						'type'    => 'thumb'
					)
				);
				$bp->bp_options_title  = bp_get_displayed_user_fullname();
			}
		}

		parent::setup_title();
	}
}
endif;
