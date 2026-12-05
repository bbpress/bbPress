<?php

/**
 * bbPress Theme Compatibility.
 *
 * @package bbPress
 * @subpackage Core
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Theme Compat **************************************************************/

/**
 * What follows is an attempt at intercepting the natural page load process
 * to replace the_content() with the appropriate bbPress content.
 *
 * To do this, bbPress does several direct manipulations of global variables
 * and forces them to do what they are not supposed to be doing.
 *
 * Don't try anything you're about to witness here, at home. Ever.
 */

/** Base Class ****************************************************************/

/**
 * Theme Compatibility base class.
 *
 * This is only intended to be extended, and is included here as a basic guide
 * for future Template Packs to use. @link bbp_setup_theme_compat().
 *
 * @since 2.0.0 bbPress (r3507)
 *
 * @property string $id      Template pack ID.
 * @property string $name    Template pack name.
 * @property string $version Asset version.
 * @property string $dir     Template directory.
 * @property string $url     Template URL.
 */
class BBP_Theme_Compat {

	/**
	 * Should be like:
	 *
	 * array(
	 *     'id'      => ID of the theme (should be unique)
	 *     'name'    => Name of the theme (should match style.css)
	 *     'version' => Theme version for cache busting scripts and styling
	 *     'dir'     => Path to theme
	 *     'url'     => URL to theme
	 * );
	 *
	 * @var array<array-key, mixed>
	 */
	private $_data = array(); // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore

	/**
	 * Pass the $properties to the object on creation.
	 *
	 * @since 2.1.0 bbPress (r3927)
	 *
	 * @param array<array-key, mixed> $properties Theme compatibility properties.
	 */
	public function __construct( array $properties = array() ) {
		$this->_data = $properties;
	}

	/**
	 * Set a theme's property.
	 *
	 * @since 2.1.0 bbPress (r3927)
	 *
	 * @param string $property Property name.
	 * @param mixed  $value    Property value.
	 * @return mixed
	 */
	public function __set( $property, $value ) {
		return $this->_data[ $property ] = $value;
	}

	/**
	 * Get a theme's property.
	 *
	 * @since 2.1.0 bbPress (r3927)
	 *
	 * @param string $property Property name.
	 * @return mixed
	 */
	public function __get( $property ) {
		return array_key_exists( $property, $this->_data )
			? $this->_data[ $property ]
			: '';
	}

	/**
	 * Return the template directory.
	 *
	 * @since 2.6.0 bbPress (r6551)
	 *
	 * @return string
	 */
	public function get_dir() {
		return $this->dir;
	}
}

/** Functions *****************************************************************/

/**
 * Setup the active template pack and register it's directory in the stack.
 *
 * @since 2.0.0 bbPress (r3028)
 *
 * @param string|false $theme Registered template pack ID, or false to use the default.
 * @return void
 */
function bbp_setup_theme_compat( $theme = 'default' ) {
	$bbp = bbpress();

	// Bail if something already has this under control
	if ( ! empty( $bbp->theme_compat->theme ) ) {
		return;
	}

	// Fallback for an invalid theme ID
	if ( ! is_string( $theme ) || empty( $theme ) ) {
		$theme = 'default';
	}

	// If the theme is registered, use it and add it to the stack
	$packages = $bbp->theme_compat->packages ?? array();
	if ( ! is_array( $packages ) && ! ( $packages instanceof ArrayAccess ) ) {
		return;
	}

	$package = $packages[ $theme ] ?? null;
	if ( $package instanceof BBP_Theme_Compat ) {
		$bbp->theme_compat->theme = $package;

		// Setup the template stack for the active template pack
		bbp_register_template_stack( array( $bbp->theme_compat->theme, 'get_dir' ) );
	}
}

/**
 * Get the current template pack package.
 *
 * @since 2.6.0 bbPress (r6551)
 *
 * @return BBP_Theme_Compat
 */
function bbp_get_current_template_pack() {
	$bbp = bbpress();

	// Theme was not setup, so fallback to an empty object
	$active_theme = $bbp->theme_compat->theme ?? null;
	if ( ! ( $active_theme instanceof BBP_Theme_Compat ) ) {
		$active_theme             = new BBP_Theme_Compat();
		$bbp->theme_compat->theme = $active_theme;
	}

	/**
	 * Filters the current template pack package.
	 *
	 * @since 2.6.0 bbPress (r6551)
	 *
	 * @param BBP_Theme_Compat $theme The current template pack package.
	 */
	$theme = apply_filters( 'bbp_get_current_template_pack', $active_theme );

	return ( $theme instanceof BBP_Theme_Compat ) ? $theme : $active_theme;
}

/**
 * Gets the id of the bbPress compatible theme used, in the event the
 * currently active WordPress theme does not explicitly support bbPress.
 * This can be filtered or set manually. Tricky theme authors can override the
 * default and include their own bbPress compatibility layers for their themes.
 *
 * @since 2.1.0 bbPress (r3830)
 *
 * @return string
 */
function bbp_get_theme_compat_id() {

	/**
	 * Filters the theme compatibility package ID.
	 *
	 * @since 2.1.0 bbPress (r3830)
	 *
	 * @param string $id The theme compatibility package id.
	 */
	return apply_filters( 'bbp_get_theme_compat_id', bbp_get_current_template_pack()->id );
}

/**
 * Gets the name of the bbPress compatible theme used, in the event the
 * currently active WordPress theme does not explicitly support bbPress.
 * This can be filtered or set manually. Tricky theme authors can override the
 * default and include their own bbPress compatibility layers for their themes.
 *
 * @since 2.0.0 bbPress (r3507)
 *
 * @return string
 */
function bbp_get_theme_compat_name() {

	/**
	 * Filters the theme compatibility package name.
	 *
	 * @since 2.0.0 bbPress (r3507)
	 *
	 * @param string $name The theme compatibility package name.
	 */
	return apply_filters( 'bbp_get_theme_compat_name', bbp_get_current_template_pack()->name );
}

/**
 * Gets the version of the bbPress compatible theme used, in the event the
 * currently active WordPress theme does not explicitly support bbPress.
 * This can be filtered or set manually. Tricky theme authors can override the
 * default and include their own bbPress compatibility layers for their themes.
 *
 * @since 2.0.0 bbPress (r3507)
 *
 * @return string
 */
function bbp_get_theme_compat_version() {

	/**
	 * Filters the theme compatibility package version.
	 *
	 * @since 2.0.0 bbPress (r3507)
	 *
	 * @param string $version The theme compatibility package version.
	 */
	return apply_filters( 'bbp_get_theme_compat_version', bbp_get_current_template_pack()->version );
}

/**
 * Gets the bbPress compatible theme used in the event the currently active
 * WordPress theme does not explicitly support bbPress. This can be filtered,
 * or set manually. Tricky theme authors can override the default and include
 * their own bbPress compatibility layers for their themes.
 *
 * @since 2.0.0 bbPress (r3311)
 *
 * @return string
 */
function bbp_get_theme_compat_dir() {

	/**
	 * Filters the theme compatibility package directory.
	 *
	 * @since 2.0.0 bbPress (r3311)
	 *
	 * @param string $dir The theme compatibility package directory.
	 */
	return apply_filters( 'bbp_get_theme_compat_dir', bbp_get_current_template_pack()->dir );
}

/**
 * Gets the bbPress compatible theme used in the event the currently active
 * WordPress theme does not explicitly support bbPress. This can be filtered,
 * or set manually. Tricky theme authors can override the default and include
 * their own bbPress compatibility layers for their themes.
 *
 * @since 2.0.0 bbPress (r3311)
 *
 * @return string
 */
function bbp_get_theme_compat_url() {

	/**
	 * Filters the theme compatibility package URL.
	 *
	 * @since 2.0.0 bbPress (r3311)
	 *
	 * @param string $url The theme compatibility package url.
	 */
	return apply_filters( 'bbp_get_theme_compat_url', bbp_get_current_template_pack()->url );
}

/**
 * Gets true/false if page is currently inside theme compatibility.
 *
 * @since 2.0.0 bbPress (r3311)
 *
 * @return bool
 */
function bbp_is_theme_compat_active() {
	$bbp = bbpress();

	if ( empty( $bbp->theme_compat->active ) ) {
		return false;
	}

	return (bool) $bbp->theme_compat->active;
}

/**
 * Sets true/false if page is currently inside theme compatibility.
 *
 * @since 2.0.0 bbPress (r3311)
 *
 * @param bool $set Whether theme compatibility is active.
 * @return bool
 */
function bbp_set_theme_compat_active( $set = true ) {
	bbpress()->theme_compat->active = $set;

	return (bool) bbpress()->theme_compat->active;
}

/**
 * Set the theme compat templates global.
 *
 * Stash possible template files for the current query. Useful if plugins want
 * to override them, or see what files are being scanned for inclusion.
 *
 * @since 2.0.0 bbPress (r3311)
 * @param array<int, string> $templates Candidate template files.
 * @return array<int, string> Candidate template files.
 */
function bbp_set_theme_compat_templates( $templates = array() ) {
	bbpress()->theme_compat->templates = $templates;

	return bbpress()->theme_compat->templates;
}

/**
 * Set the theme compat template global.
 *
 * Stash the template file for the current query. Useful if plugins want
 * to override it, or see what file is being included.
 *
 * @since 2.0.0 bbPress (r3311)
 * @param string|false $template Selected template file, or false when none is found.
 * @return string|false Selected template file, or false when none is found.
 */
function bbp_set_theme_compat_template( $template = '' ) {
	bbpress()->theme_compat->template = $template;

	return bbpress()->theme_compat->template;
}

/**
 * Set the theme compat original_template global.
 *
 * Stash the original template file for the current query. Useful for checking
 * if bbPress was able to find a more appropriate template.
 *
 * @since 2.1.0 bbPress (r3927)
 * @param string $template Original template file.
 * @return string Original template file.
 */
function bbp_set_theme_compat_original_template( $template = '' ) {
	bbpress()->theme_compat->original_template = $template;

	return bbpress()->theme_compat->original_template;
}

/**
 * Is a template the original_template global.
 *
 * Stash the original template file for the current query. Useful for checking
 * if bbPress was able to find a more appropriate template.
 *
 * @since 2.1.0 bbPress (r3927)
 * @param string $template Template file to compare.
 * @return bool Whether the file is the original template.
 */
function bbp_is_theme_compat_original_template( $template = '' ) {
	$bbp = bbpress();

	// Bail if no original template
	if ( empty( $bbp->theme_compat->original_template ) ) {
		return false;
	}

	return (bool) ( $bbp->theme_compat->original_template === $template );
}

/**
 * Register a new bbPress theme package to the active theme packages array.
 *
 * @since 2.1.0 bbPress (r3830)
 *
 * @param array<string, mixed>|BBP_Theme_Compat $theme Template pack properties or object.
 * @param bool                   $override Whether to replace an existing package.
 * @return void
 */
function bbp_register_theme_package( $theme = array(), $override = true ) {

	// Create new BBP_Theme_Compat object from the $theme array
	if ( is_array( $theme ) ) {
		$theme = new BBP_Theme_Compat( $theme );
	}

	// Bail if $theme isn't a proper object
	if ( ! ( $theme instanceof BBP_Theme_Compat ) ) {
		return;
	}

	// Load up bbPress
	$bbp      = bbpress();
	$packages = $bbp->theme_compat->packages ?? array();
	if ( ! is_array( $packages ) && ! ( $packages instanceof ArrayAccess ) ) {
		$packages = array();
	}
	$theme_id = bbp_parse_string( $theme->id );
	if ( '' === $theme_id ) {
		return;
	}

	// Only override if the flag is set and not previously registered
	if ( empty( $packages[ $theme_id ] ) || ( true === $override ) ) {
		$packages[ $theme_id ]      = $theme;
		$bbp->theme_compat->packages = $packages;
	}
}

/**
 * This fun little function fills up some WordPress globals with dummy data to
 * stop your average page template from complaining about it missing.
 *
 * @since 2.0.0 bbPress (r3108)
 *
 * @global WP_Query|null $wp_query WordPress query object, when available.
 * @global WP_Post       $post     Global post object.
 *
 * @param array<string, mixed> $args Dummy post properties.
 * @return void
 */
function bbp_theme_compat_reset_post( $args = array() ) {
	global $wp_query, $post;

	// The dummy post needs a WordPress query to receive it
	if ( ! ( $wp_query instanceof WP_Query ) ) {
		return;
	}

	// Switch defaults if post is set
	if ( $wp_query->post instanceof WP_Post ) {

		// Use primarily Post attributes
		$defaults = array(
			'ID'                    => $wp_query->post->ID,
			'post_status'           => $wp_query->post->post_status,
			'post_author'           => $wp_query->post->post_author,
			'post_parent'           => $wp_query->post->post_parent,
			'post_type'             => $wp_query->post->post_type,
			'post_date'             => $wp_query->post->post_date,
			'post_date_gmt'         => $wp_query->post->post_date_gmt,
			'post_modified'         => $wp_query->post->post_modified,
			'post_modified_gmt'     => $wp_query->post->post_modified_gmt,
			'post_content'          => $wp_query->post->post_content,
			'post_title'            => $wp_query->post->post_title,
			'post_excerpt'          => $wp_query->post->post_excerpt,
			'post_content_filtered' => $wp_query->post->post_content_filtered,
			'post_mime_type'        => $wp_query->post->post_mime_type,
			'post_password'         => $wp_query->post->post_password,
			'post_name'             => $wp_query->post->post_name,
			'guid'                  => $wp_query->post->guid,
			'menu_order'            => $wp_query->post->menu_order,
			'pinged'                => $wp_query->post->pinged,
			'to_ping'               => $wp_query->post->to_ping,
			'ping_status'           => $wp_query->post->ping_status,
			'comment_status'        => $wp_query->post->comment_status,
			'comment_count'         => $wp_query->post->comment_count,
			'filter'                => $wp_query->post->filter,

			'is_404'                => false,
			'is_page'               => false,
			'is_single'             => false,
			'is_archive'            => false,
			'is_tax'                => false
		);
	} else {

		// Get the default zero date value a single time
		$zero_date = bbp_get_empty_datetime();

		// Use primarily empty attributes
		$defaults = array(
			'ID'                    => -9999,
			'post_status'           => bbp_get_public_status_id(),
			'post_author'           => 0,
			'post_parent'           => 0,
			'post_type'             => 'page',
			'post_date'             => $zero_date,
			'post_date_gmt'         => $zero_date,
			'post_modified'         => $zero_date,
			'post_modified_gmt'     => $zero_date,
			'post_content'          => '',
			'post_title'            => '',
			'post_excerpt'          => '',
			'post_content_filtered' => '',
			'post_mime_type'        => '',
			'post_password'         => '',
			'post_name'             => '',
			'guid'                  => '',
			'menu_order'            => 0,
			'pinged'                => '',
			'to_ping'               => '',
			'ping_status'           => '',
			'comment_status'        => 'closed',
			'comment_count'         => 0,
			'filter'                => 'raw',

			'is_404'                => false,
			'is_page'               => false,
			'is_single'             => false,
			'is_archive'            => false,
			'is_tax'                => false
		);
	}

	// Parse & filter
	$dummy = bbp_parse_args( $args, $defaults, 'theme_compat_reset_post' );

	// Bail if the filtered post arguments are unavailable
	if ( ! is_array( $dummy ) || empty( $dummy ) ) {
		return;
	}

	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

	// Set the $post global
	$post = new WP_Post( (object) $dummy );

	// Remember this exact post for excerpt-based theme templates
	bbpress()->theme_compat->post = $post;

	// Copy the new post global into the main $wp_query
	$wp_query->post       = $post;
	$wp_query->posts      = array( $post );

	// Prevent comments form from appearing
	$wp_query->post_count = 1;
	$wp_query->is_404     = ! empty( $dummy['is_404'] );
	$wp_query->is_page    = ! empty( $dummy['is_page'] );
	$wp_query->is_single  = ! empty( $dummy['is_single'] );
	$wp_query->is_archive = ! empty( $dummy['is_archive'] );
	$wp_query->is_tax     = ! empty( $dummy['is_tax'] );

	// Reset is_singular based on page/single args
	// https://bbpress.trac.wordpress.org/ticket/2545
	$wp_query->is_singular = $wp_query->is_single;

	// phpcs:enable

	// Clean up the dummy post
	unset( $dummy );

	// If we are resetting a post, we are in theme compat
	bbp_set_theme_compat_active( true );
}

/**
 * Use generated content when the current theme-compatibility post is rendered
 * through an excerpt. Leave the raw excerpt unchanged so themes can use
 * has_excerpt() to decide whether to display both excerpt and content.
 *
 * @since 2.6.21 bbPress (r8130)
 *
 * @param string       $excerpt Post excerpt.
 * @param WP_Post|null $post Optional post object.
 * @return string
 */
function bbp_get_theme_compat_excerpt( $excerpt, $post = null ) {
	if ( ( '' !== $excerpt ) || ! bbp_is_theme_compat_active() || ! ( $post instanceof WP_Post ) ) {
		return $excerpt;
	}

	$theme_compat = bbpress()->theme_compat;
	if ( ! isset( $GLOBALS['post'], $theme_compat->post ) || ( $theme_compat->post !== $post ) || ( $GLOBALS['post'] !== $post ) ) {
		return $excerpt;
	}

	return $post->post_content;
}

/**
 * Filter the content of a forum or topic archive root page.
 *
 * Root pages are ordinary WordPress pages, even though an archive post may be
 * current while their content is filtered. Temporarily use the root page as
 * the current query post so shortcodes restore the correct post data.
 *
 * @since 2.6.20 bbPress (r7847)
 *
 * @global WP_Post $post Global post object.
 *
 * @param WP_Post $page Root page.
 * @return string Filtered page content.
 */
function bbp_get_theme_compat_page_content( $page ) {
	global $post;

	$wp_query = bbp_get_wp_query();
	$content  = ( $page instanceof WP_Post ) ? $page->post_content : '';

	// Fall back to the previous behavior without a valid post and main query.
	if ( ! ( $page instanceof WP_Post ) || ! ( $wp_query instanceof WP_Query ) ) {
		$filtered_content = apply_filters( 'the_content', $content );
		return bbp_parse_string( $filtered_content );
	}

	// The main query post is also the current global post in this call path.
	$original_query_post = $wp_query->post;

	try {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$post           = $page;
		$wp_query->post = $page;
		$wp_query->setup_postdata( $page );

		$filtered_content = apply_filters( 'the_content', $content );
		return bbp_parse_string( $filtered_content );
	} finally {
		$wp_query->post = $original_query_post;
		wp_reset_postdata();
	}
}

/**
 * Reset main query vars and filter 'the_content' to output a bbPress
 * template part as needed.
 *
 * @since 2.0.0 bbPress (r3311)
 * @since 2.6.17 bbPress (r7424) Added support for Block Themes
 *
 * @param string $template Original template file.
 * @return string Template file to include.
 */
function bbp_template_include_theme_compat( $template = '' ) {

	/**
	 * Bail if the template already matches a bbPress template. This includes
	 * archive-* and single-* WordPress post_type matches (allowing
	 * themes to use the expected format) as well as all bbPress-specific
	 * template files for users, topics, forums, etc...
	 *
	 * @see https://bbpress.trac.wordpress.org/ticket/1478
	 * @see https://bbpress.trac.wordpress.org/ticket/2429
	 */
	if ( bbp_is_template_included() && ! bbp_is_subscription_unsubscribe() ) {
		return $template;
	}

	/**
	 * If BuddyPress is activated at a network level, the action order is
	 * reversed, which causes the template integration to fail. If we're looking
	 * at a BuddyPress page here, bail to prevent the extra processing.
	 *
	 * This is a bit more brute-force than is probably necessary, but gets the
	 * job done while we work towards something more elegant.
	 */
	if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
		return $template;
	}

	// Define local variable(s)
	$bbp_shortcodes = bbpress()->shortcodes;

	// Bail if shortcodes are unset somehow
	if ( ! ( $bbp_shortcodes instanceof BBP_Shortcodes ) ) {
		return $template;
	}

	/** Subscription Unsubscribe **********************************************/

	if ( bbp_is_subscription_unsubscribe() ) {

		// Use a generic wrapper instead of the subscribed object's template
		bbp_set_template_included( false );
		bbp_set_theme_compat_templates( bbp_get_theme_compat_template_hierarchy() );

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => bbp_buffer_template_part( 'content', 'subscription-unsubscribe', false ),
				'post_type'      => '',
				'post_title'     => bbp_get_subscription_unsubscribe_title(),
				'post_status'    => bbp_get_public_status_id(),
				'is_single'      => true,
				'comment_status' => 'closed'
			)
		);

	/** Users *****************************************************************/

	} elseif ( bbp_is_single_user_edit() || bbp_is_single_user() ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => bbp_buffer_template_part( 'content', 'single-user', false ),
				'post_type'      => '',
				'post_title'     => bbp_get_displayed_user_field( 'display_name' ),
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => false,
				'comment_status' => 'closed'
			)
		);

	/** Forums ****************************************************************/

	// Forum archive
	} elseif ( bbp_is_forum_archive() ) {

		// Page exists where this archive should be
		$page = bbp_get_page_by_path( bbp_get_root_slug() );

		// Should we replace the content...
		if ( empty( $page->post_content ) ) {

			// Use the topics archive
			if ( 'topics' === bbp_show_on_root() ) {
				$new_content = $bbp_shortcodes->display_topic_index();

			// No page so show the archive
			} else {
				$new_content = $bbp_shortcodes->display_forum_index();
			}

		// ...or use the existing page content?
		} else {
			$new_content = bbp_get_theme_compat_page_content( $page );
		}

		// Should we replace the title...
		if ( empty( $page->post_title ) ) {

			// Use the topics archive
			if ( 'topics' === bbp_show_on_root() ) {
				$new_title = bbp_get_topic_archive_title();

			// No page so show the archive
			} else {
				$new_title = bbp_get_forum_archive_title();
			}

		// ...or use the existing page title?
		} else {
			$new_title = apply_filters( 'the_title', $page->post_title, $page->ID );
		}

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => ! empty( $page->ID ) ? $page->ID : 0,
				'post_title'     => $new_title,
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $new_content,
				'post_type'      => bbp_get_forum_post_type(),
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);

	// Single Forum
	} elseif ( bbp_is_forum_edit() ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => bbp_get_forum_id(),
				'post_title'     => bbp_get_forum_title(),
				'post_author'    => bbp_get_forum_author_id(),
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $bbp_shortcodes->display_forum_form(),
				'post_type'      => bbp_get_forum_post_type(),
				'post_status'    => bbp_get_forum_visibility(),
				'is_single'      => true,
				'comment_status' => 'closed'
			)
		);

		// Lock the forum from other edits
		bbp_set_post_lock( bbp_get_forum_id() );

	} elseif ( bbp_is_single_forum() ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => bbp_get_forum_id(),
				'post_title'     => bbp_get_forum_title(),
				'post_author'    => bbp_get_forum_author_id(),
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $bbp_shortcodes->display_forum( array( 'id' => bbp_get_forum_id() ) ),
				'post_type'      => bbp_get_forum_post_type(),
				'post_status'    => bbp_get_forum_visibility(),
				'is_single'      => true,
				'comment_status' => 'closed'
			)
		);

	/** Topics ****************************************************************/

	// Topic archive
	} elseif ( bbp_is_topic_archive() ) {

		// Page exists where this archive should be
		$page = bbp_get_page_by_path( bbp_get_topic_archive_slug() );

		// Should we replace the content...
		if ( empty( $page->post_content ) ) {
			$new_content = $bbp_shortcodes->display_topic_index();

		// ...or use the existing page content?
		} else {
			$new_content = bbp_get_theme_compat_page_content( $page );
		}

		// Should we replace the title...
		if ( empty( $page->post_title ) ) {
			$new_title = bbp_get_topic_archive_title();

		// ...or use the existing page title?
		} else {
			$new_title = apply_filters( 'the_title', $page->post_title, $page->ID );
		}

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => ! empty( $page->ID ) ? $page->ID : 0,
				'post_title'     => $new_title,
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $new_content,
				'post_type'      => bbp_get_topic_post_type(),
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);

	// Single Topic
	} elseif ( bbp_is_topic_edit() || bbp_is_single_topic() ) {

		// Split
		if ( bbp_is_topic_split() ) {
			$new_content = bbp_buffer_template_part( 'form', 'topic-split', false );

		// Merge
		} elseif ( bbp_is_topic_merge() ) {
			$new_content = bbp_buffer_template_part( 'form', 'topic-merge', false );

		// Edit
		} elseif ( bbp_is_topic_edit() ) {
			$new_content = $bbp_shortcodes->display_topic_form();

			// Lock the topic from other edits
			bbp_set_post_lock( bbp_get_topic_id() );

		// Single
		} else {
			$new_content = $bbp_shortcodes->display_topic( array( 'id' => bbp_get_topic_id() ) );
		}

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => bbp_get_topic_id(),
				'post_title'     => bbp_get_topic_title(),
				'post_author'    => bbp_get_topic_author_id(),
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $new_content,
				'post_type'      => bbp_get_topic_post_type(),
				'post_status'    => bbp_get_topic_status(),
				'is_single'      => true,
				'comment_status' => 'closed'
			)
		);

	/** Replies ***************************************************************/

	// Reply archive
	} elseif ( is_post_type_archive( bbp_get_reply_post_type() ) ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_title'     => esc_html__( 'Replies', 'bbpress' ),
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => '',
				'post_type'      => bbp_get_reply_post_type(),
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);

	// Single Reply
	} elseif ( bbp_is_reply_edit() || bbp_is_single_reply() ) {

		// Move
		if ( bbp_is_reply_move() ) {
			$new_content = bbp_buffer_template_part( 'form', 'reply-move', false );

		// Edit
		} elseif ( bbp_is_reply_edit() ) {
			$new_content = $bbp_shortcodes->display_reply_form();

			// Lock the reply from other edits
			bbp_set_post_lock( bbp_get_reply_id() );

		// Single
		} else {
			$new_content = $bbp_shortcodes->display_reply( array( 'id' => get_the_ID() ) );
		}

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => bbp_get_reply_id(),
				'post_title'     => bbp_get_reply_title(),
				'post_author'    => bbp_get_reply_author_id(),
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $new_content,
				'post_type'      => bbp_get_reply_post_type(),
				'post_status'    => bbp_get_reply_status(),
				'is_single'      => true,
				'comment_status' => 'closed'
			)
		);

	/** Views *****************************************************************/

	} elseif ( bbp_is_single_view() ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_title'     => bbp_get_view_title(),
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $bbp_shortcodes->display_view( array( 'id' => get_query_var( bbp_get_view_rewrite_id() ) ) ),
				'post_type'      => '',
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);

	/** Search ****************************************************************/

	} elseif ( bbp_is_search() ) {

		// Reset post
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_title'     => bbp_get_search_title(),
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $bbp_shortcodes->display_search( array( 'search' => get_query_var( bbp_get_search_rewrite_id() ) ) ),
				'post_type'      => '',
				'post_status'    => bbp_get_public_status_id(),
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);

	/** Topic Tags ************************************************************/

	// Topic Tag Edit
	} elseif ( bbp_is_topic_tag_edit() || bbp_is_topic_tag() ) {

		// Stash the current term in a new var
		set_query_var( 'bbp_topic_tag', get_query_var( 'term' ) );
		$new_content = '';

		// Show topics of tag
		if ( bbp_is_topic_tag() ) {
			$new_content = $bbp_shortcodes->display_topics_of_tag( array( 'id' => bbp_get_topic_tag_id() ) );

		// Edit topic tag
		} elseif ( bbp_is_topic_tag_edit() ) {
			$new_content = $bbp_shortcodes->display_topic_tag_form();
		}

		// Reset the post with our new title
		bbp_theme_compat_reset_post(
			array(
				'ID'             => 0,
				'post_author'    => 0,
				'post_date'      => bbp_get_empty_datetime(),
				'post_content'   => $new_content,
				'post_type'      => '',
				/* translators: %s: Topic tag name */
				'post_title'     => sprintf( esc_html__( 'Topic Tag: %s', 'bbpress' ), bbp_get_topic_tag_name() ),
				'post_status'    => bbp_get_public_status_id(),
				'is_tax'         => true,
				'is_archive'     => true,
				'comment_status' => 'closed'
			)
		);
	}

	/**
	 * If we are relying on the built-in theme compatibility API to load
	 * the proper content, we need to intercept the_content, replace the
	 * output, and display ours instead.
	 *
	 * To do this, we remove filters from 'the_content' for the generated
	 * bbPress post. Ordinary posts rendered by theme widgets retain WordPress
	 * embed processing.
	 *
	 * Uses bbp_get_theme_compat_template() to provide fall-backs that
	 * should be coded without superfluous mark-up and logic (prev/next
	 * navigation, comments, date/time, etc...)
	 *
	 * Hook into the 'bbp_get_bbpress_template' filter to override the array of
	 * possible templates, or 'bbp_bbpress_template' to override the result.
	 *
	 * This is Block Theme aware as of 2.7.0 and will use the Canvas file that
	 * block themes expect instead of a theme-compat template.
	 */
	if ( bbp_is_theme_compat_active() ) {
		bbp_remove_all_filters( 'the_content' );

		// Keep WordPress embeds working for ordinary posts in theme widgets.
		$filters = bbpress()->filters->wp_filter ?? array();
		if ( ( is_array( $filters ) || ( $filters instanceof ArrayAccess ) ) && isset( $filters['the_content'] ) ) {
			add_filter( 'the_content', 'bbp_theme_compat_embed_content', 8 );
		}

		// Block themes
		if ( wp_is_block_theme() ) {
			$wp_query = bbp_get_wp_query();

			// Set up Loop globals for the Post Content block
			if ( ( $wp_query instanceof WP_Query ) && ( $wp_query->post instanceof WP_Post ) ) {
				$wp_query->setup_postdata( $wp_query->post );
			}

			$template = bbp_get_theme_canvas_template();

		// Non-block themes
		} else {
			$template = bbp_get_theme_compat_template();
		}
	}

	/**
	 * Filters the template file to include.
	 *
	 * @since 2.0.0 bbPress (r3311)
	 *
	 * @param string $template Template file to include.
	 */
	return apply_filters( 'bbp_template_include_theme_compat', $template );
}

/** Redirection ***************************************************************/

/**
 * Prevent canonical redirection when editing forums, topics, topic-tags,
 * replies, and users.
 *
 * @since 2.7.0 bbPress (r7348)
 *
 * @param string $redirect_url The redirect URL.
 *
 * @return string Empty string if cancelling redirection.
 */
function bbp_do_not_redirect_edits( $redirect_url = '' ) {

	// Default return value
	$retval = $redirect_url;

	// Pretty URLs only
	if ( ! bbp_use_pretty_urls() ) {
		return $retval;
	}

	// If editing a forum, topic, topic-tag, reply, or user
	if ( bbp_is_edit() ) {
		$retval = '';
	}

	// Return
	return $retval;
}

/**
 * Prevent canonical redirection of signed subscription-unsubscribe requests.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @param string $redirect_url The redirect URL.
 *
 * @return string Empty string if cancelling redirection.
 */
function bbp_do_not_redirect_subscription_unsubscribes( $redirect_url = '' ) {
	$retval = bbp_is_subscription_unsubscribe()
		? ''
		: $redirect_url;

	// Return
	return $retval;
}

/**
 * Prevent canonical redirection to allow pretty pagination of forums & topics.
 *
 * @since 2.7.0 bbPress (r7348)
 *
 * @param string $redirect_url The redirect URL.
 *
 * @return string Empty string if cancelling redirection.
 */
function bbp_do_not_redirect_paginations( $redirect_url = '' ) {

	// Default return value
	$retval = $redirect_url;

	// Pretty URLs only
	if ( ! bbp_use_pretty_urls() ) {
		return $retval;
	}

	// If viewing beyond page 1 of several
	if ( 1 < bbp_get_paged() ) {

		// Only on single topics...
		if ( bbp_is_single_topic() ) {
			$retval = '';

		// ...and single forums...
		} elseif ( bbp_is_single_forum() ) {
			$retval = '';

		// ...and single replies...
		} elseif ( bbp_is_single_reply() ) {
			$retval = '';

		// ...and any single anything else...
		//
		// @todo - Find a more accurate way to disable paged canonicals for
		//          paged shortcode usage within other posts.
		} elseif ( is_page() || is_singular() ) {
			$retval = '';
		}
	}

	// Return
	return $retval;
}

/** Filters *******************************************************************/

/**
 * Process embeds in ordinary posts displayed alongside theme-compat content.
 *
 * WordPress themes may render posts in widgets through the_content(). The
 * original content filters are removed for bbPress's generated page, but the
 * current post in a widget is different from that generated post.
 *
 * @since 2.7.0 bbPress (r8618)
 *
 * @global WP_Embed $wp_embed WordPress Embed object.
 *
 * @param string $content Post content.
 * @return string
 */
function bbp_theme_compat_embed_content( $content ) {
	global $wp_embed;

	$post     = get_post();
	$bbp      = bbpress();
	$filters  = $bbp->filters->wp_filter ?? array();
	$original = null;
	if ( ( is_array( $filters ) || ( $filters instanceof ArrayAccess ) ) && isset( $filters['the_content'] ) ) {
		$original = $filters['the_content'];
	}

	if ( ( $post instanceof WP_Post ) &&
		( $wp_embed instanceof WP_Embed ) &&
		( $original instanceof WP_Hook ) &&
		isset( $bbp->theme_compat->post ) &&
		( $post !== $bbp->theme_compat->post ) ) {
		if ( false !== $original->has_filter( 'the_content', array( $wp_embed, 'run_shortcode' ) ) ) {
			$content = $wp_embed->run_shortcode( $content );
		}

		if ( false !== $original->has_filter( 'the_content', array( $wp_embed, 'autoembed' ) ) ) {
			$content = $wp_embed->autoembed( $content );
		}
	}

	return $content;
}

/**
 * Removes all filters from a WordPress filter, and stashes them in the bbPress
 * instance in the event they need to be restored later.
 *
 * @since 2.0.0 bbPress (r3251)
 *
 * @global WP_Hook[] $wp_filter      Stores all of the filters and actions.
 * @global array<string, mixed> $merged_filters Tracks the tags that need to be merged for later.
 *
 * @param string    $tag      Filter tag.
 * @param int|false $priority Optional filter priority, or false for all priorities.
 * @return bool
 */
function bbp_remove_all_filters( $tag, $priority = false ) {
	global $wp_filter, $merged_filters;

	$bbp = bbpress();

	// Filters exist
	if ( isset( $wp_filter[ $tag ] ) ) {

		// Filters exist in this priority
		if ( ! empty( $priority ) && isset( $wp_filter[ $tag ][ $priority ] ) ) {

			// Store filters in a backup
			$bbp->filters->wp_filter[ $tag ][ $priority ] = $wp_filter[ $tag ][ $priority ];

			// Unset the filters
			unset( $wp_filter[ $tag ][ $priority ] );

		// Priority is empty
		} else {

			// Store filters in a backup
			$bbp->filters->wp_filter[ $tag ] = $wp_filter[ $tag ];

			// Unset the filters
			unset( $wp_filter[ $tag ] );
		}
	}

	// Check merged filters
	if ( isset( $merged_filters[ $tag ] ) ) {

		// Store filters in a backup
		$bbp->filters->merged_filters[ $tag ] = $merged_filters[ $tag ];

		// Unset the filters
		unset( $merged_filters[ $tag ] );
	}

	return true;
}

/**
 * Restores filters from the bbPress instance that were removed using
 * bbp_remove_all_filters().
 *
 * @since 2.0.0 bbPress (r3251)
 *
 * @global WP_Hook[] $wp_filter      Stores all of the filters and actions.
 * @global array<string, mixed> $merged_filters Tracks the tags that need to be merged for later.
 *
 * @param string    $tag      Filter tag.
 * @param int|false $priority Optional filter priority, or false for all priorities.
 * @return bool
 */
function bbp_restore_all_filters( $tag, $priority = false ) {
	global $wp_filter, $merged_filters;

	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited

	$bbp = bbpress();

	// Filters exist
	if ( isset( $bbp->filters->wp_filter[ $tag ] ) ) {

		// Filters exist in this priority
		if ( ! empty( $priority ) && isset( $bbp->filters->wp_filter[ $tag ][ $priority ] ) ) {

			// Restore through WP_Hook to preserve priority order
			if ( empty( $wp_filter[ $tag ] ) || ! ( $wp_filter[ $tag ] instanceof WP_Hook ) ) {
				$wp_filter[ $tag ] = new WP_Hook();
			}

			$wp_filter[ $tag ]->remove_all_filters( $priority );
			foreach ( $bbp->filters->wp_filter[ $tag ][ $priority ] as $callback ) {
				$wp_filter[ $tag ]->add_filter( $tag, $callback['function'], $priority, $callback['accepted_args'] );
			}

			// Unset the filters
			unset( $bbp->filters->wp_filter[ $tag ][ $priority ] );
			if ( empty( $bbp->filters->wp_filter[ $tag ] ) ) {
				unset( $bbp->filters->wp_filter[ $tag ] );
			}

		// Priority is empty
		} else {

			// Store filters in a backup
			$wp_filter[ $tag ] = $bbp->filters->wp_filter[ $tag ];

			// Unset the filters
			unset( $bbp->filters->wp_filter[ $tag ] );
		}
	}

	// Check merged filters
	if ( isset( $bbp->filters->merged_filters[ $tag ] ) ) {

		// Store filters in a backup
		$merged_filters[ $tag ] = $bbp->filters->merged_filters[ $tag ];

		// Unset the filters
		unset( $bbp->filters->merged_filters[ $tag ] );
	}

	// phpcs:enable

	return true;
}

/**
 * Force comments_status to 'closed' for bbPress post types.
 *
 * @since 2.1.0 bbPress (r3589)
 *
 * @param bool $open    Whether comments are currently open.
 * @param int  $post_id Post ID to check.
 * @return bool Whether comments are open.
 */
function bbp_force_comment_status( $open = false, $post_id = 0 ) {

	// Default return value is what is passed in $open
	$retval = (bool) $open;

	// Get the post type of the post ID
	$post_type = get_post_type( $post_id );

	// Only force for bbPress post types
	if ( in_array( $post_type, bbp_get_post_types(), true ) ) {
		$retval = false;
	}

	/**
	 * Filters whether comments are open.
	 *
	 * @since 2.1.0 bbPress (r3589)
	 *
	 * @param bool $retval Whether comments are open.
	 * @param bool $open Whether comments are currently open.
	 * @param int $post_id Post ID to check.
	 * @param string|false $post_type Post type ID, or false when unavailable.
	 */
	return (bool) apply_filters( 'bbp_force_comment_status', $retval, $open, $post_id, $post_type );
}

/**
 * Remove WordPress adjacent-post links from bbPress pages.
 *
 * WordPress automatically generates relational links in <head>, and themes or
 * blocks may render adjacent-post navigation. bbPress does not support this
 * navigation model.
 *
 * @since 2.6.5 bbPress (r7072)
 * @since 2.6.22 bbPress (r8320) Disable adjacent-post navigation.
 *
 * @return void
 */
function bbp_remove_adjacent_posts() {

	// Bail if not a bbPress page
	if ( ! is_bbpress() ) {
		return;
	}

	// Remove the WordPress core action for adjacent posts
	remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );

	// Disable adjacent-post navigation
	add_filter( 'get_next_post_where',     'bbp_filter_adjacent_post_where', 10, 0 );
	add_filter( 'get_previous_post_where', 'bbp_filter_adjacent_post_where', 10, 0 );
	add_filter( 'next_post_link',         '__return_empty_string', 10 );
	add_filter( 'previous_post_link',     '__return_empty_string', 10 );
	add_filter( 'next_post_rel_link',     '__return_empty_string', 10 );
	add_filter( 'previous_post_rel_link', '__return_empty_string', 10 );
}

/**
 * Prevent WordPress adjacent-post queries from resolving posts.
 *
 * @since 2.6.22 bbPress (r8320)
 *
 * @return string An impossible adjacent-post query WHERE clause.
 */
function bbp_filter_adjacent_post_where() {
	return 'WHERE 1 = 0';
}
