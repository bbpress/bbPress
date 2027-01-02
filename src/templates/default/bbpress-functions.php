<?php

/**
 * Functions of the Default template-pack
 *
 * @package bbPress
 * @subpackage BBP_Theme_Compat
 * @since 2.1.0 bbPress (r3734)
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Theme Setup ***************************************************************/

if ( ! class_exists( 'BBP_Default' ) ) :

/**
 * Loads bbPress Default Theme functionality
 *
 * This is not a real theme by WordPress standards, and is instead used as the
 * fallback for any WordPress theme that does not have bbPress templates in it.
 *
 * To make your custom theme bbPress compatible and customize the templates, you
 * can copy these files into your theme without needing to merge anything
 * together; bbPress should safely handle the rest.
 *
 * See @link BBP_Theme_Compat() for more.
 *
 * @since 2.1.0 bbPress (r3734)
 *
 * @package bbPress
 * @subpackage BBP_Theme_Compat
 */
class BBP_Default extends BBP_Theme_Compat {

	/**
	 * Whether the filtered notice script is available to enqueue.
	 *
	 * @var bool
	 */
	private $notices_script_registered = false;

	/** Functions *************************************************************/

	/**
	 * The main bbPress (Default) Loader
	 *
	 * @since 2.1.0 bbPress (r3734)
	 *
	 * @param array<string, mixed> $properties Theme compatibility properties.
	 */
	public function __construct( $properties = array() ) {

		parent::__construct(
			bbp_parse_args(
				$properties,
				array(
					'id'      => 'default',
					'name'    => 'bbPress Default',
					'version' => bbp_get_asset_version(),
					'dir'     => trailingslashit( bbpress()->themes_dir . 'default' ),
					'url'     => trailingslashit( bbpress()->themes_url . 'default' ),
				),
				'default_theme'
			)
		);

		$this->setup_actions();
	}

	/**
	 * Setup the theme hooks
	 *
	 * @since 2.1.0 bbPress (r3734)
	 *
	 * @access private
	 * @return void
	 */
	private function setup_actions() {

		/** Scripts ***********************************************************/

		add_action( 'bbp_enqueue_scripts',         array( $this, 'enqueue_styles'         )     ); // Enqueue theme CSS
		add_action( 'bbp_enqueue_scripts',         array( $this, 'enqueue_scripts'        )     ); // Enqueue theme JS
		add_action( 'bbp_enqueue_scripts',         array( $this, 'localize_topic_script'  )     ); // Enqueue theme script localization
		add_action( 'bbp_template_notices',        array( $this, 'enqueue_notices_script' ), 21 ); // Enqueue the registered notice script
		add_action( 'bbp_ajax_favorite',           array( $this, 'ajax_favorite'          )     ); // Handles the topic ajax favorite/unfavorite
		add_action( 'bbp_ajax_subscription',       array( $this, 'ajax_subscription'      )     ); // Handles the topic ajax subscribe/unsubscribe

		/** Template Wrappers *************************************************/

		add_action( 'bbp_before_main_content',  array( $this, 'before_main_content'   ) ); // Top wrapper HTML
		add_action( 'bbp_after_main_content',   array( $this, 'after_main_content'    ) ); // Bottom wrapper HTML

		/** Override **********************************************************/

		/**
		 * Fires after theme compatibility actions are set up.
		 *
		 * @since 2.1.0 bbPress (r3734)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_theme_compat_actions', array( &$this ) );
	}

	/**
	 * Inserts HTML at the top of the main content area to be compatible with
	 * the Twenty Twelve theme.
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @return void
	 */
	public function before_main_content() {
	?>

		<div id="bbp-container">
			<div id="bbp-content" role="main">

	<?php
	}

	/**
	 * Inserts HTML at the bottom of the main content area to be compatible with
	 * the Twenty Twelve theme.
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @return void
	 */
	public function after_main_content() {
	?>

			</div><!-- #bbp-content -->
		</div><!-- #bbp-container -->

	<?php
	}

	/**
	 * Load the theme CSS
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @return void
	 */
	public function enqueue_styles() {

		// Setup the default styling
		$defaults = array(
			'bbp-default' => array(
				'file'         => 'css/bbpress.css',
				'dependencies' => array()
			)
		);

		// Optionally support an RTL variant
		if ( is_rtl() ) {
			$defaults['bbp-default-rtl'] = array(
				'file'         => 'css/bbpress-rtl.css',
				'dependencies' => array()
			);
		}

		// Get and filter the bbp-default style

		/**
		 * Filters the styles registered by the default theme.
		 *
		 * @since 2.5.0 bbPress (r5183)
		 *
		 * @param array $styles The styles registered by the default theme.
		 */
		$styles = apply_filters( 'bbp_default_styles', $defaults );
		if ( ! is_iterable( $styles ) ) {
			return;
		}

		// Enqueue the styles
		foreach ( $styles as $handle => $attributes ) {
			if ( ! is_array( $attributes ) && ! ( $attributes instanceof ArrayAccess ) ) {
				continue;
			}

			$handle       = bbp_parse_string( $handle );
			$file         = bbp_parse_string( $attributes['file'] ?? '' );
			$dependencies = $attributes['dependencies'] ?? array();
			bbp_enqueue_style( $handle, $file, $dependencies, $this->version );
		}
	}

	/**
	 * Register notice assets and enqueue the required JavaScript files
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @since 2.7.0 bbPress (r8370) Support topic-tag subscription links.
	 * @since 2.7.0 bbPress (r8762) Add subscription profile controls.
	 * @since 2.7.0 bbPress (r8763) Add profile search controls.
	 * @since 2.7.0 bbPress (r8860) Register notices before errors are available.
	 * @return void
	 */
	public function enqueue_scripts() {

		// Register notices even when errors have not been added yet
		$this->notices_script_registered = false;
		$scripts                        = array(
			'bbpress-notices' => array(
				'file'         => 'js/notices.js',
				'dependencies' => array()
			)
		);

		// Editor scripts
		// @see https://bbpress.trac.wordpress.org/ticket/2930
		if ( bbp_use_wp_editor() && is_bbpress() ) {
			$scripts['bbpress-editor'] = array(
				'file'         => 'js/editor.js',
				'dependencies' => array( 'jquery' )
			);
		}

		// Engagement scripts for subscribable objects
		if ( bbp_is_subscribable() ) {
			$scripts['bbpress-engagements'] = array(
				'file'         => 'js/engagements.js',
				'dependencies' => array( 'jquery' )
			);
		}

		// Subscription profile controls
		if ( bbp_is_subscriptions() ) {
			$scripts['bbpress-user-subscriptions'] = array(
				'file'         => 'js/user-subscriptions.js',
				'dependencies' => array( 'jquery' )
			);
		}

		// Profile search controls
		if ( bbp_is_single_user() ) {
			$scripts['bbpress-user-profile-search'] = array(
				'file'         => 'js/user-profile-search.js',
				'dependencies' => array( 'jquery' )
			);
		}

		// Topic-specific scripts
		if ( bbp_is_single_topic() || bbp_is_topic_edit() ) {

			// Engagements
			$scripts['bbpress-engagements'] = array(
				'file'         => 'js/engagements.js',
				'dependencies' => array( 'jquery' )
			);

			// Hierarchical replies
			if ( bbp_thread_replies() ) {
				$scripts['bbpress-reply'] = array(
					'file'         => 'js/reply.js',
					'dependencies' => array( 'jquery' )
				);
			}
		}

		// User Profile edit
		if ( bbp_is_single_user_edit() ) {
			wp_enqueue_script( 'user-profile' );
		}

		// Filter the scripts

		/**
		 * Filters the scripts registered by the default theme.
		 *
		 * @since 2.5.0 bbPress (r5183)
		 *
		 * @param array $scripts The scripts registered by the default theme.
		 */
		$scripts = apply_filters( 'bbp_default_scripts', $scripts );
		if ( ! is_iterable( $scripts ) ) {
			return;
		}

		// Register notices and enqueue the other scripts
		foreach ( $scripts as $handle => $attributes ) {
			if ( ! is_array( $attributes ) && ! ( $attributes instanceof ArrayAccess ) ) {
				continue;
			}

			$handle       = bbp_parse_string( $handle );
			$file         = bbp_parse_string( $attributes['file'] ?? '' );
			$dependencies = $attributes['dependencies'] ?? array();

			if ( 'bbpress-notices' === $handle ) {
				$this->notices_script_registered = (bool) bbp_register_script( $handle, $file, $dependencies, $this->version, true );
			} else {
				bbp_enqueue_script( $handle, $file, $dependencies, $this->version, true );
			}
		}

		$this->enqueue_notices_script();
	}

	/**
	 * Enqueue the registered notice script when errors are available.
	 *
	 * @since 2.7.0 bbPress (r8860)
	 * @return void
	 */
	public function enqueue_notices_script() {
		if ( $this->notices_script_registered && bbp_has_errors() && wp_script_is( 'bbpress-notices', 'registered' ) ) {
			wp_enqueue_script( 'bbpress-notices' );
		}
	}

	/**
	 * Load engagement script localizations.
	 *
	 * These localizations require information that may not be loaded even by init.
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @since 2.7.0 bbPress (r8370) Support topic-tag subscription links.
	 * @return void
	 */
	public function localize_topic_script() {

		// Localize when the engagements script is in use
		if ( wp_script_is( 'bbpress-engagements', 'enqueued' ) ) {
			wp_localize_script(
				'bbpress-engagements',
				'bbpEngagementJS',
				array(
					'object_id'          => get_the_ID(),
					'bbp_ajaxurl'        => bbp_get_ajax_url(),
					'generic_ajax_error' => esc_html__( 'Something went wrong. Refresh your browser and try again.', 'bbpress' ),
				)
			);
		}
	}

	/**
	 * AJAX handler to add or remove a topic from a user's favorites
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @return void
	 */
	public function ajax_favorite() {

		// Bail if favorites are not active
		if ( ! bbp_is_favorites_active() ) {
			bbp_ajax_response( false, esc_html__( 'Favorites are no longer active.', 'bbpress' ), 300 );
		}

		// Bail if user is not logged in
		if ( ! is_user_logged_in() ) {
			bbp_ajax_response( false, esc_html__( 'Please login to favorite.', 'bbpress' ), 301 );
		}

		// Get user and topic data
		$user_id = bbp_get_current_user_id();
		$id      = ! empty( $_POST['id'] ) ? bbp_parse_int( $_POST['id'] ) : 0;
		$type    = 'post';
		if ( ! empty( $_POST['type'] ) ) {
			$type = is_string( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
		}

		// Get the object
		$object = bbp_get_post_by_id( $id );

		// Validate the object before checking its favorite state
		if ( empty( $object ) || ! bbp_current_user_can_toggle_engagement( $object->ID, $type, 'favorite', 'remove', $user_id ) ) {
			bbp_ajax_response( false, esc_html__( 'Favorite failed.', 'bbpress' ), 303 );
		}
		$is_favorite = bbp_is_user_favorite( $user_id, $object->ID );
		$toggle_action = $is_favorite ? 'remove' : 'add';
		if ( ! bbp_current_user_can_toggle_engagement( $object->ID, $type, 'favorite', $toggle_action, $user_id ) ) {
			bbp_ajax_response( false, esc_html__( 'Favorite failed.', 'bbpress' ), 303 );
		}

		// Bail if user did not take this action
		$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? $_POST['nonce'] : '';
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'toggle-favorite_' . $object->ID ) ) {
			bbp_ajax_response( false, esc_html__( 'Are you sure you meant to do that?', 'bbpress' ), 304 );
		}

		// Take action
		$status = $is_favorite
			? bbp_remove_user_favorite( $user_id, $object->ID )
			: bbp_add_user_favorite( $user_id, $object->ID );

		// Bail if action failed
		if ( empty( $status ) ) {
			bbp_ajax_response( false, esc_html__( 'The request was unsuccessful. Please try again.', 'bbpress' ), 305 );
		}

		// Put subscription attributes in convenient array
		$attrs = array(
			'object_id'   => $object->ID,
			'object_type' => $type,
			'user_id'     => $user_id
		);

		// Action succeeded
		bbp_ajax_response( true, bbp_get_user_favorites_link( $attrs, $user_id, false ), 200 );
	}

	/**
	 * AJAX handler to Subscribe/Unsubscribe a user from an object.
	 *
	 * @since 2.1.0 bbPress (r3734)
	 * @since 2.7.0 bbPress (r8323) Validate objects through their engagement type,
	 *                              and require a type-scoped nonce for non-posts.
	 * @return void
	 */
	public function ajax_subscription() {

		// Bail if subscriptions are not active
		if ( ! bbp_is_subscriptions_active() ) {
			bbp_ajax_response( false, esc_html__( 'Subscriptions are no longer active.', 'bbpress' ), 300 );
		}

		// Bail if user is not logged in
		if ( ! is_user_logged_in() ) {
			bbp_ajax_response( false, esc_html__( 'Please login to subscribe.', 'bbpress' ), 301 );
		}

		// Get user and topic data
		$user_id = bbp_get_current_user_id();
		$id      = ! empty( $_POST['id'] ) ? bbp_parse_int( $_POST['id'] ) : 0;
		$type    = 'post';
		if ( ! empty( $_POST['type'] ) ) {
			$type = is_string( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
		}

		// Validate the object through its engagement type before checking its subscription state
		if ( empty( $id ) || ! bbp_current_user_can_toggle_engagement( $id, $type, 'subscription', 'remove', $user_id ) ) {
			bbp_ajax_response( false, esc_html__( 'Subscription failed.', 'bbpress' ), 303 );
		}
		$is_subscribed = bbp_is_user_subscribed( $user_id, $id, $type );
		$toggle_action = $is_subscribed ? 'remove' : 'add';
		if ( ! bbp_current_user_can_toggle_engagement( $id, $type, 'subscription', $toggle_action, $user_id ) ) {
			bbp_ajax_response( false, esc_html__( 'Subscription failed.', 'bbpress' ), 303 );
		}

		// Bail if user did not take this action
		$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? $_POST['nonce'] : '';
		if ( empty( $nonce ) || ( ! wp_verify_nonce( $nonce, 'toggle-subscription_' . $type . '_' . $id ) && ( ( 'post' !== $type ) || ! wp_verify_nonce( $nonce, 'toggle-subscription_' . $id ) ) ) ) {
			bbp_ajax_response( false, esc_html__( 'Are you sure you meant to do that?', 'bbpress' ), 304 );
		}

		// Take action
		$status = $is_subscribed
			? bbp_remove_user_subscription( $user_id, $id, $type )
			: bbp_add_user_subscription( $user_id, $id, $type );

		// Bail if action failed
		if ( empty( $status ) ) {
			bbp_ajax_response( false, esc_html__( 'The request was unsuccessful. Please try again.', 'bbpress' ), 305 );
		}

		// Put subscription attributes in convenient array
		$attrs = array(
			'object_id'   => $id,
			'object_type' => $type,
			'user_id'     => $user_id
		);

		// Add separator to topic if favorites is active
		if ( ( 'post' === $type ) && ( bbp_get_topic_post_type() === get_post_type( $id ) ) && bbp_is_favorites_active() ) {
			$attrs['before'] = '&nbsp;|&nbsp;';
		}

		// Action succeeded
		bbp_ajax_response( true, bbp_get_user_subscribe_link( $attrs, $user_id, false ), 200 );
	}
}
new BBP_Default();

endif; // class_exists check
