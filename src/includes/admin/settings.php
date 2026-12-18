<?php

/**
 * bbPress Admin Settings.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Sections ******************************************************************/

/**
 * Get the Forums settings sections.
 *
 * @since 2.1.0 bbPress (r4002)
 *
 * @return array<string, array<string, mixed>> Settings sections keyed by ID.
 */
function bbp_admin_get_settings_sections() {

	/**
	 * Filters the Forums settings sections.
	 *
	 * @since 2.1.0 bbPress (r3998)
	 *
	 * @param array<string, array<string, mixed>> $value Settings sections keyed by ID.
	 */
	return (array) apply_filters(
		'bbp_admin_get_settings_sections',
		array(

			// Settings
			'bbp_settings_status' => array(
				'title'    => esc_html__( 'Forum Status', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_status_section',
				'page'     => 'discussion'
			),
			'bbp_settings_users' => array(
				'title'    => esc_html__( 'Forum User Settings', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_user_section',
				'page'     => 'discussion'
			),
			'bbp_settings_moderation_notifications' => array(
				'title'    => esc_html__( 'Forum Moderation Notifications', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_moderation_notifications_section',
				'page'     => 'discussion'
			),
			'bbp_settings_features' => array(
				'title'    => esc_html__( 'Forum Features', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_features_section',
				'page'     => 'discussion'
			),
			'bbp_settings_subscriptions' => array(
				'title'    => esc_html__( 'Subscriptions', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_subscriptions_section',
				'page'     => 'discussion'
			),
			'bbp_settings_topic_tags' => array(
				'title'    => esc_html__( 'Topic Tags', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_topic_tags_section',
				'page'     => 'discussion'
			),
			'bbp_settings_theme_compat' => array(
				'title'    => esc_html__( 'Forum Theme Packages', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_subtheme_section',
				'page'     => 'general'
			),
			'bbp_settings_per_page' => array(
				'title'    => esc_html__( 'Topics and Replies Per Page', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_per_page_section',
				'page'     => 'reading'
			),
			'bbp_settings_per_rss_page' => array(
				'title'    => esc_html__( 'Topics and Replies Per RSS Page', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_per_rss_page_section',
				'page'     => 'reading',
			),
			'bbp_settings_root_slugs' => array(
				'title'    => esc_html__( 'Forum Root Slug', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_root_slug_section',
				'page'     => 'permalink'
			),
			'bbp_settings_single_slugs' => array(
				'title'    => esc_html__( 'Forum Single Slugs', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_single_slug_section',
				'page'     => 'permalink',
			),
			'bbp_settings_user_slugs' => array(
				'title'    => esc_html__( 'Forum User Slugs', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_user_slug_section',
				'page'     => 'permalink',
			),

			// Extend
			'bbp_settings_buddypress' => array(
				'title'    => esc_html__( 'Forum Integration for BuddyPress', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_buddypress_section',
				'page'     => 'buddypress',
			),
			'bbp_settings_akismet' => array(
				'title'    => esc_html__( 'Forum Integration for Akismet', 'bbpress' ),
				'callback' => 'bbp_admin_setting_callback_akismet_section',
				'page'     => 'discussion'
			),

			// Converter
			'bbp_converter_connection' => array(
				'title'    => esc_html__( 'Database Settings', 'bbpress' ),
				'callback' => 'bbp_converter_setting_callback_main_section',
				'page'     => 'converter'
			),
			'bbp_converter_options' => array(
				'title'    => esc_html__( 'Options', 'bbpress' ),
				'callback' => 'bbp_converter_setting_callback_options_section',
				'page'     => 'converter'
			)
		)
	);
}

/**
 * Get all of the settings fields.
 *
 * @since 2.1.0 bbPress (r4002)
 *
 * @return array<string, array<string, array<string, mixed>>> Settings fields grouped by section.
 */
function bbp_admin_get_settings_fields() {

	/**
	 * Filters all of the settings fields.
	 *
	 * @since 2.1.0 bbPress (r4002)
	 *
	 * @param array<string, array<string, array<string, mixed>>> $value Settings fields grouped by section.
	 */
	return (array) apply_filters(
		'bbp_admin_get_settings_fields',
		array(

			/** Status Section ***************************************************/

			'bbp_settings_status' => array(
				'_bbp_forums_status' => array(
					'title'             => esc_html__( 'Status', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_forums_status',
					'sanitize_callback' => 'bbp_admin_sanitize_forums_status',
					'args'              => array( 'label_for' => '_bbp_forums_status' )
				)
			),

			/** User Section **************************************************/

			'bbp_settings_users' => array(

				// Default role setting
				'_bbp_default_role' => array(
					'sanitize_callback' => 'bbp_admin_sanitize_default_role',
					'args'              => array()
				),

				// Automatic forum role behavior
				'_bbp_allow_global_access' => array(
					'title'             => esc_html__( 'Roles', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_global_access',
					'sanitize_callback' => 'bbp_admin_sanitize_global_access',
					'args'              => array()
				),

				// Allow content throttling
				'_bbp_allow_content_throttle' => array(
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Throttle setting
				'_bbp_throttle_time' => array(
					'title'             => esc_html__( 'Flooding', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_throttle',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow link moderation
				'_bbp_allow_moderation_links' => array(
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Link moderation setting
				'_bbp_moderation_links' => array(
					'title'             => esc_html__( 'Links', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_moderation_links',
					'sanitize_callback' => 'bbp_admin_sanitize_moderation_links',
					'args'              => array()
				),

				// Allow content editing
				'_bbp_allow_content_edit' => array(
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Edit lock setting
				'_bbp_edit_lock' => array(
					'title'             => esc_html__( 'Editing', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_editlock',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow anonymous posting setting
				'_bbp_allow_anonymous' => array(
					'title'             => esc_html__( 'Anonymous', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_anonymous',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Blocked user actions
				'_bbp_user_block_actions' => array(
					'title'             => esc_html__( 'Blocking', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_user_block_actions',
					'sanitize_callback' => 'bbp_admin_sanitize_user_block_actions',
					'args'              => array()
				)
			),

			/** Moderation Notifications Section *******************************/

			'bbp_settings_moderation_notifications' => array(
				'_bbp_moderation_notification_recipient_types' => array(
					'title'             => esc_html__( 'Recipients', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_moderation_notification_recipient_types',
					'sanitize_callback' => 'bbp_admin_sanitize_moderation_notification_recipient_types',
					'args'              => array()
				)
			),

			/** Features Section **********************************************/

			'bbp_settings_features' => array(

				// Allow auto embedding setting
				'_bbp_use_autoembed' => array(
					'title'             => esc_html__( 'Auto-embed links', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_use_autoembed',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Set reply threading level
				'_bbp_thread_replies_depth' => array(
					'title'             => esc_html__( 'Reply Threading', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_thread_replies_depth',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow threaded replies
				'_bbp_allow_threaded_replies' => array(
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow topic and reply revisions
				'_bbp_allow_revisions' => array(
					'title'             => esc_html__( 'Revisions', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_revisions',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow favorites setting
				'_bbp_enable_favorites' => array(
					'title'             => esc_html__( 'Favorites', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_favorites',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow engagements setting
				'_bbp_enable_engagements' => array(
					'title'             => esc_html__( 'Engagements', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_engagements',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow search
				'_bbp_allow_search' => array(
					'title'             => esc_html__( 'Search', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_search',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow fancy editor setting
				'_bbp_use_wp_editor' => array(
					'title'             => esc_html__( 'Post Formatting', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_use_wp_editor',
					'args'              => array(),
					'sanitize_callback' => 'intval'
				),

				// Allow per-forum moderators
				'_bbp_allow_forum_mods' => array(
					'title'             => esc_html__( 'Per-Forum Moderators', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_forum_mods',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Allow moderators to edit users
				'_bbp_allow_super_mods' => array(
					'title'             => esc_html__( 'Super Moderators', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_super_mods',
					'sanitize_callback' => 'intval',
					'capability'        => 'edit_users',
					'args'              => array()
				)
			),

			/** Subscriptions *************************************************/

			'bbp_settings_subscriptions' => array(

				// Allow subscriptions setting
				'_bbp_enable_subscriptions' => array(
					'title'             => esc_html__( 'Allow subscriptions', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_subscriptions',
					'sanitize_callback' => 'bbp_admin_sanitize_subscription_subtypes',
					'args'              => array()
				),

				// Subscription email delivery. The controls share one validated option.
				'_bbp_subscription_delivery' => array(
					'title'             => esc_html__( 'Email delivery', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_subscription_delivery',
					'sanitize_callback' => 'bbp_admin_sanitize_subscription_delivery',
					'args'              => array()
				),

				'bbp_delivery_to' => array(
					'title'      => esc_html__( 'Group “To” address', 'bbpress' ),
					'callback'   => 'bbp_admin_setting_callback_subscription_delivery',
					'register'   => false,
					'args'       => array(
						'row'       => 'to',
						'label_for' => 'bbp-delivery-group-to'
					)
				),

				'bbp_delivery_link' => array(
					'title'      => esc_html__( 'Unsubscribe link', 'bbpress' ),
					'callback'   => 'bbp_admin_setting_callback_subscription_delivery',
					'register'   => false,
					'args'       => array( 'row' => 'link' )
				),

				'bbp_delivery_background' => array(
					'title'      => esc_html__( 'Timing', 'bbpress' ),
					'callback'   => 'bbp_admin_setting_callback_subscription_delivery',
					'register'   => false,
					'args'       => array( 'row' => 'background' )
				),

				'bbp_delivery_summary' => array(
					'title'      => esc_html__( 'What to expect', 'bbpress' ),
					'callback'   => 'bbp_admin_setting_callback_subscription_delivery',
					'register'   => false,
					'args'       => array( 'row' => 'summary' )
				),

				'bbp_delivery_test' => array(
					'title'      => esc_html__( 'Test recipient', 'bbpress' ),
					'callback'   => 'bbp_admin_setting_callback_subscription_delivery',
					'register'   => false,
					'capability' => 'manage_options',
					'args'       => array(
						'row'       => 'test',
						'label_for' => 'bbp-test-recipient'
					)
				)
			),

			/** Theme Packages ************************************************/

			'bbp_settings_theme_compat' => array(

				// Theme package setting
				'_bbp_theme_package_id' => array(
					'title'             => esc_html__( 'Current Package', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_subtheme_id',
					'sanitize_callback' => 'bbp_admin_sanitize_theme_package_id',
					'args'              => array()
				)
			),

			/** Per Page Section **********************************************/

			'bbp_settings_per_page' => array(

				// Topics per page setting
				'_bbp_topics_per_page' => array(
					'title'             => esc_html__( 'Topics', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topics_per_page',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_topics_per_page' )
				),

				// Replies per page setting
				'_bbp_replies_per_page' => array(
					'title'             => esc_html__( 'Replies', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_replies_per_page',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_replies_per_page' )
				)
			),

			/** Per RSS Page Section ******************************************/

			'bbp_settings_per_rss_page' => array(

				// Topics per page setting
				'_bbp_topics_per_rss_page' => array(
					'title'             => esc_html__( 'Topics', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topics_per_rss_page',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_topics_per_rss_page' )
				),

				// Replies per page setting
				'_bbp_replies_per_rss_page' => array(
					'title'             => esc_html__( 'Replies', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_replies_per_rss_page',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_replies_per_rss_page' )
				)
			),

			/** Front Slugs ***************************************************/

			'bbp_settings_root_slugs' => array(

				// Root slug setting
				'_bbp_root_slug' => array(
					'title'             => esc_html__( 'Forum Root', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_root_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_root_slug' )
				),

				// Include root setting
				'_bbp_include_root' => array(
					'title'             => esc_html__( 'Forum Prefix', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_include_root',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// What to show on Forum Root
				'_bbp_show_on_root' => array(
					'title'             => esc_html__( 'Forum root should show', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_show_on_root',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_show_on_root' )
				),
			),

			/** Single Slugs **************************************************/

			'bbp_settings_single_slugs' => array(

				// Forum slug setting
				'_bbp_forum_slug' => array(
					'title'             => esc_html__( 'Forum', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_forum_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_forum_slug' )
				),

				// Topic slug setting
				'_bbp_topic_slug' => array(
					'title'             => esc_html__( 'Topic', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topic_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_topic_slug' )
				),

				// Topic tag slug setting
				'_bbp_topic_tag_slug' => array(
					'title'             => esc_html__( 'Topic Tag', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topic_tag_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_topic_tag_slug' )
				),

				// View slug setting
				'_bbp_view_slug' => array(
					'title'             => esc_html__( 'Topic View', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_view_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_view_slug' )
				),

				// Reply slug setting
				'_bbp_reply_slug' => array(
					'title'             => _x( 'Reply', 'noun', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_reply_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_reply_slug' )
				),

				// Edit slug setting
				'_bbp_edit_slug' => array(
					'title'             => esc_html__( 'Edit', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_edit_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_edit_slug' )
				),

				// Search slug setting
				'_bbp_search_slug' => array(
					'title'             => esc_html__( 'Search', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_search_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_search_slug' )
				),

				// Subscription unsubscribe slug setting
				'_bbp_unsubscribe_slug' => array(
					'title'             => esc_html__( 'Unsubscribe', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_unsubscribe_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_unsubscribe_slug' )
				)
			),

			/** User Slugs ****************************************************/

			'bbp_settings_user_slugs' => array(

				// User slug setting
				'_bbp_user_slug' => array(
					'title'             => esc_html__( 'User Base', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_user_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_user_slug' )
				),

				// Topics slug setting
				'_bbp_topic_archive_slug' => array(
					'title'             => esc_html__( 'Topics Started', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topic_archive_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_topic_archive_slug' )
				),

				// Replies slug setting
				'_bbp_reply_archive_slug' => array(
					'title'             => esc_html__( 'Replies Created', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_reply_archive_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_reply_archive_slug' )
				),

				// Favorites slug setting
				'_bbp_user_favs_slug' => array(
					'title'             => esc_html__( 'Favorite Topics', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_user_favs_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_user_favs_slug' )
				),

				// Subscriptions slug setting
				'_bbp_user_subs_slug' => array(
					'title'             => esc_html__( 'Subscriptions', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_user_subs_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_user_subs_slug' )
				),

				// Engagements slug setting
				'_bbp_user_engs_slug' => array(
					'title'             => esc_html__( 'Engagements', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_user_engagements_slug',
					'sanitize_callback' => 'bbp_sanitize_slug',
					'args'              => array( 'label_for' => '_bbp_user_engs_slug' )
				)
			),

			/** Topic Tags ***************************************************/

			'bbp_settings_topic_tags' => array(
				'_bbp_allow_topic_tags' => array(
					'title'             => esc_html__( 'Enable', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topic_tags',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),
				'_bbp_topic_tag_edit_scope' => array(
					'title'             => esc_html__( 'Tag Changes', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_topic_tag_edit_scope',
					'sanitize_callback' => 'bbp_admin_sanitize_topic_tag_edit_scope',
					'args'              => array()
				)
			),

			/** BuddyPress ****************************************************/

			'bbp_settings_buddypress' => array(

				// Are group forums enabled?
				'_bbp_enable_group_forums' => array(
					'title'             => esc_html__( 'Group Forums', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_group_forums',
					'sanitize_callback' => 'intval',
					'args'              => array()
				),

				// Group forums parent forum ID
				'_bbp_group_forums_root_id' => array(
					'title'             => esc_html__( 'Primary Forum', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_group_forums_root_id',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_group_forums_root_id' )
				)
			),

			/** Akismet *******************************************************/

			'bbp_settings_akismet' => array(

				// Should we use Akismet
				'_bbp_enable_akismet' => array(
					'title'             => esc_html__( 'Use Akismet', 'bbpress' ),
					'callback'          => 'bbp_admin_setting_callback_akismet',
					'sanitize_callback' => 'intval',
					'args'              => array()
				)
			),

			/** Converter Page ************************************************/

			// Connection
			'bbp_converter_connection' => array(

				// System Select
				'_bbp_converter_platform' => array(
					'title'             => esc_html__( 'Select Platform', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_platform',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_platform' )
				),

				// Database Server
				'_bbp_converter_db_server' => array(
					'title'             => esc_html__( 'Database Server', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbserver',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_db_server' )
				),

				// Database Server Port
				'_bbp_converter_db_port' => array(
					'title'             => esc_html__( 'Database Port', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbport',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_db_port' )
				),

				// Database Name
				'_bbp_converter_db_name' => array(
					'title'             => esc_html__( 'Database Name', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbname',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_db_name' )
				),

				// Database User
				'_bbp_converter_db_user' => array(
					'title'             => esc_html__( 'Database User', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbuser',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_db_user' )
				),

				// Database Password
				'_bbp_converter_db_pass' => array(
					'title'             => esc_html__( 'Database Password', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbpass',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_db_pass' )
				),

				// Database Prefix
				'_bbp_converter_db_prefix' => array(
					'title'             => esc_html__( 'Table Prefix', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_dbprefix',
					'sanitize_callback' => 'sanitize_text_field',
					'args'              => array( 'label_for' => '_bbp_converter_db_prefix' )
				)
			),

			// Options
			'bbp_converter_options' => array(

				// Rows Limit
				'_bbp_converter_rows' => array(
					'title'             => esc_html__( 'Rows Limit', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_rows',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_rows' )
				),

				// Delay Time
				'_bbp_converter_delay_time' => array(
					'title'             => esc_html__( 'Delay Time', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_delay_time',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_delay_time' )
				),

				// Convert Users
				'_bbp_converter_convert_users' => array(
					'title'             => esc_html__( 'Convert Users', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_convert_users',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_convert_users' )
				),

				// Halt
				'_bbp_converter_halt' => array(
					'title'             => esc_html__( 'Stop on Error', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_halt',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_halt' )
				),

				// Restart
				'_bbp_converter_restart' => array(
					'title'             => esc_html__( 'Start Over', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_restart',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_restart' )
				),

				// Clean
				'_bbp_converter_clean' => array(
					'title'             => esc_html__( 'Helper Data', 'bbpress' ),
					'callback'          => 'bbp_converter_setting_callback_clean',
					'sanitize_callback' => 'intval',
					'args'              => array( 'label_for' => '_bbp_converter_clean' )
				)
			)
		)
	);
}

/**
 * Keep the default forum role within the roles offered by bbPress.
 *
 * @since 2.6.19 bbPress (r7707)
 *
 * @param mixed $role Submitted role ID.
 * @return string Valid role ID.
 */
function bbp_admin_sanitize_default_role( $role ) {
	$roles = bbp_get_dynamic_roles();

	if ( is_string( $role ) && isset( $roles[ $role ] ) ) {
		return $role;
	}

	$current = get_option( '_bbp_default_role', bbp_get_participant_role() );

	return is_string( $current ) && isset( $roles[ $current ] )
		? $current
		: bbp_get_participant_role();
}

/**
 * Keep the automatic forum role choice within its three supported values.
 *
 * @since 2.7.0 bbPress (r8585)
 *
 * @param mixed $mode Submitted mode.
 * @return int Valid option value.
 */
function bbp_admin_sanitize_global_access( $mode ) {
	if ( is_bool( $mode ) ) {
		$mode = (int) $mode;
	}

	if ( is_scalar( $mode ) && ctype_digit( (string) $mode ) ) {
		$mode = (int) $mode;

		if ( in_array( $mode, array( 0, 1, 2 ), true ) ) {
			// Compare current access with a fresh user that has only stored caps.
			if (
				( 2 === $mode )
				&& current_user_can( 'keep_gate' )
				&& ! user_can( new WP_User( bbp_get_current_user_id() ), 'keep_gate' )
			) {
				add_settings_error(
					'_bbp_allow_global_access',
					'bbp_auto_role_self_lockout',
					__( 'Do nothing was not saved because it would remove your access to forum settings. Have a user with an assigned Keymaster role save this change.', 'bbpress' )
				);

				return bbp_parse_int( get_option( '_bbp_allow_global_access', 1 ) );
			}

			return $mode;
		}
	}

	return bbp_parse_int( get_option( '_bbp_allow_global_access', 1 ) );
}

/**
 * Check whether a blocking action can appear in the settings field.
 *
 * @since 2.7.0 bbPress (r8131)
 *
 * @param array<string, mixed> $action Registered action details.
 * @return bool Whether this action can be selected by the current user.
 */
function bbp_admin_is_user_block_action_visible( $action ) {
	return is_array( $action )
		&& ! empty( $action['name'] )
		&& bbp_is_user_block_action_available( $action );
}

/**
 * Keep blocked user actions within the actions registered with bbPress.
 *
 * @since 2.7.0 bbPress (r8131)
 *
 * @param mixed $action_ids Submitted action IDs.
 * @return list<string> Valid action IDs.
 */
function bbp_admin_sanitize_user_block_actions( $action_ids ) {
	$actions = bbp_get_user_block_actions();
	$retval  = array();

	$submitted = is_array( $action_ids ) ? $action_ids : array();

	foreach ( $submitted as $action_id ) {
		if (
			is_string( $action_id )
			&& isset( $actions[ $action_id ] )
			&& bbp_admin_is_user_block_action_visible( $actions[ $action_id ] )
		) {
			$retval[] = $action_id;
		}
	}

	// A settings-page save must not clear actions hidden from this user.
	foreach ( (array) get_option( '_bbp_user_block_actions', array() ) as $action_id ) {
		if (
			is_string( $action_id )
			&& isset( $actions[ $action_id ] )
			&& bbp_is_user_block_action_available( $actions[ $action_id ], false )
			&& ! bbp_admin_is_user_block_action_visible( $actions[ $action_id ] )
		) {
			$retval[] = $action_id;
		}
	}

	return array_values( array_unique( $retval ) );
}

/**
 * Sanitize the forum moderation link limit.
 *
 * An empty value inherits the WordPress comment moderation limit.
 *
 * @since 2.7.0 bbPress (r7974)
 *
 * @param mixed $limit Submitted forum moderation link limit.
 * @return int|false Positive link limit, or false to inherit WordPress.
 */
function bbp_admin_sanitize_moderation_links( $limit ) {
	if ( false === $limit || null === $limit || ( is_string( $limit ) && '' === trim( $limit ) ) ) {
		return false;
	}

	return is_scalar( $limit )
		? max( 1, intval( $limit ) )
		: false;
}

/**
 * Keep moderation notification recipient types within the available choices.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @param mixed $types Submitted recipient type IDs.
 * @return list<string> Valid recipient type IDs.
 */
function bbp_admin_sanitize_moderation_notification_recipient_types( $types ) {
	if ( ! is_array( $types ) ) {
		return array();
	}

	$available = bbp_get_moderation_notification_recipient_type_labels();
	$types     = array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );

	return array_values( array_intersect( $types, array_keys( $available ) ) );
}

/**
 * Keep subscription subtypes within the available or stored choices.
 *
 * @since 2.7.0 bbPress (r8330)
 *
 * @param mixed $subtypes Submitted subscription subtype IDs.
 * @return int|list<string> Legacy scalar value, or valid subscription subtype IDs.
 */
function bbp_admin_sanitize_subscription_subtypes( $subtypes ) {
	if ( ! is_array( $subtypes ) ) {
		return bbp_parse_int( $subtypes );
	}

	$available = array_keys( bbp_get_subscription_subtype_labels() );
	$stored    = get_option( '_bbp_enable_subscriptions', array() );

	// Preserve stored subtypes that are temporarily unavailable.
	if ( is_array( $stored ) ) {
		$stored    = array_filter( $stored, 'is_string' );
		$stored    = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $stored ) ) ) );
		$available = array_values( array_unique( array_merge( $available, $stored ) ) );
	}

	$subtypes  = array_filter( $subtypes, 'is_string' );
	$subtypes  = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $subtypes ) ) ) );

	return array_values( array_intersect( $subtypes, $available ) );
}

/**
 * Keep the site-wide forums status within its supported values.
 *
 * @since 2.6.20 bbPress (r7851)
 *
 * @param mixed $status Submitted status.
 * @return string Valid forums status.
 */
function bbp_admin_sanitize_forums_status( $status ) {
	$statuses = bbp_get_forums_statuses();

	if ( is_string( $status ) && isset( $statuses[ $status ] ) ) {
		return $status;
	}

	return bbp_get_forums_status();
}

/**
 * Keep the topic tag edit scope within its supported values.
 *
 * @since 2.7.0 bbPress (r8615)
 *
 * @param mixed $scope Submitted scope.
 * @return string Valid topic tag edit scope.
 */
function bbp_admin_sanitize_topic_tag_edit_scope( $scope ) {
	return in_array( $scope, array( 'all_participants', 'authors_only' ), true )
		? $scope
		: bbp_topic_tag_edit_scope();
}

/**
 * Keep the active theme package within the registered packages.
 *
 * @since 2.6.19 bbPress (r7707)
 *
 * @param mixed $package Submitted package ID.
 * @return string Valid package ID.
 */
function bbp_admin_sanitize_theme_package_id( $package ) {
	$packages = (array) bbpress()->theme_compat->packages;

	if ( is_string( $package ) && isset( $packages[ $package ] ) ) {
		return $package;
	}

	$current = get_option( '_bbp_theme_package_id', 'default' );

	return is_string( $current ) && isset( $packages[ $current ] )
		? $current
		: 'default';
}

/**
 * Get settings fields by section.
 *
 * @since 2.1.0 bbPress (r4002)
 *
 * @param string $section_id ID of the section to get fields for.
 * @staticvar array<string, array<string, array<string, mixed>>> $fields All of the available fields.
 * @return array<string, array<array-key, mixed>>|false Section fields, or false if the section ID is empty.
 */
function bbp_admin_get_settings_fields_for_section( $section_id = '' ) {
	static $fields = array();

	// Default return value
	$retval = array();

	// Bail if section is empty
	if ( empty( $section_id ) ) {
		return false;
	}

	// Get all of the fields (so we can snag one section of them)
	if ( empty( $fields ) ) {
		$fields = bbp_admin_get_settings_fields();
	}

	// Get the field by section
	if ( is_array( $fields ) && isset( $fields[ $section_id ] ) && is_array( $fields[ $section_id ] ) ) {
		foreach ( $fields[ $section_id ] as $field_id => $field ) {
			if ( is_string( $field_id ) && is_array( $field ) ) {
				$retval[ $field_id ] = $field;
			}
		}
	}

	/**
	 * Filters the settings fields for a section.
	 *
	 * @since 2.1.0 bbPress (r4002)
	 *
	 * @param array<string, array<array-key, mixed>> $retval Section fields.
	 * @param string $section_id ID of the section to get fields for.
	 */
	return (array) apply_filters( 'bbp_admin_get_settings_fields_for_section', $retval, $section_id );
}

/** Status Section ************************************************************/

/**
 * Site-wide forums status section description.
 *
 * @since 2.6.20 bbPress (r7851)
 *
 * @return void
 */
function bbp_admin_setting_callback_status_section() {
	?>
	<p><?php esc_html_e( 'Control posting and editing across all forums.', 'bbpress' ); ?></p>
	<?php
}

/**
 * Site-wide forums status setting.
 *
 * @since 2.6.20 bbPress (r7851)
 *
 * @return void
 */
function bbp_admin_setting_callback_forums_status() {
	$status = bbp_get_forums_status();
	?>
	<select name="_bbp_forums_status" id="_bbp_forums_status" <?php bbp_maybe_admin_setting_disabled( '_bbp_forums_status' ); ?>>
		<?php foreach ( bbp_get_forums_statuses() as $value => $label ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
		<?php endforeach; ?>
	</select>
	<p class="description"><?php esc_html_e( 'Set how forums handle new topics, replies, and edits.', 'bbpress' ); ?></p>
	<?php
}

/** User Section **************************************************************/

/**
 * User settings section description for the settings page.
 *
 * @since 2.4.0 bbPress (r4968)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_section() {
?>

	<p><?php esc_html_e( 'Setting time limits and other user posting capabilities', 'bbpress' ); ?></p>

<?php
}

/**
 * Blocked user actions setting field.
 *
 * @since 2.7.0 bbPress (r8131)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_block_actions() {
	$actions  = bbp_get_user_block_actions();
	$selected = bbp_get_user_block_action_ids();
	$visible  = array();

	foreach ( $actions as $action_id => $details ) {
		if ( bbp_admin_is_user_block_action_visible( $details ) ) {
			$details['name']        = bbp_get_string_arg( $details, 'name' );
			$details['description'] = bbp_get_string_arg( $details, 'description' );
			$visible[ $action_id ]  = $details;
		}
	}

	if ( empty( $visible ) ) {
		echo '<p class="description">' . esc_html__( 'No additional blocking actions are available.', 'bbpress' ) . '</p>';
		return;
	}
	?>

	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Actions to run when blocking a user', 'bbpress' ); ?></legend>
		<input name="_bbp_user_block_actions[]" type="hidden" value=""<?php bbp_maybe_admin_setting_disabled( '_bbp_user_block_actions' ); ?> />

		<?php foreach ( $visible as $action_id => $details ) : ?>

			<label for="_bbp_user_block_actions_<?php echo esc_attr( $action_id ); ?>">
				<input name="_bbp_user_block_actions[]" id="_bbp_user_block_actions_<?php echo esc_attr( $action_id ); ?>" type="checkbox" value="<?php echo esc_attr( $action_id ); ?>" <?php checked( in_array( $action_id, $selected, true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_user_block_actions' ); ?> />
				<?php echo esc_html( $details['name'] ); ?>
			</label><br />

			<?php if ( ! empty( $details['description'] ) ) : ?>
				<p class="description"><?php echo esc_html( $details['description'] ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
	</fieldset>

	<p class="description"><?php esc_html_e( 'Perform these actions when a user has their role set to Blocked.', 'bbpress' ); ?></p>

	<?php
}


/**
 * Edit lock setting field.
 *
 * @since 2.0.0 bbPress (r2737)
 *
 * @return void
 */
function bbp_admin_setting_callback_editlock() {

	// Start the output buffer for the second option
	ob_start(); ?>

	</label>
	<label for="_bbp_edit_lock">
		<input name="_bbp_edit_lock" id="_bbp_edit_lock" type="number" min="0" step="1" value="<?php bbp_form_option( '_bbp_edit_lock', '5' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_edit_lock' ); ?> />

	<?php $select = ob_get_clean(); ?>

	<label for="_bbp_allow_content_edit">
		<input name="_bbp_allow_content_edit" id="_bbp_allow_content_edit" type="checkbox" value="1" <?php checked( bbp_allow_content_edit( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_content_edit' ); ?> />
		<?php
		printf(
			/* translators: %s: Total minutes to edit a post */
			esc_html__( 'Allow users to edit their content for %s minutes after posting', 'bbpress' ),
			$select
		);
		?>
	</label>
	<p class="description"><?php esc_html_e( 'If checked, setting to "0 minutes" allows editing forever.', 'bbpress' ); ?></p>

<?php
}

/**
 * Throttle setting field.
 *
 * @since 2.0.0 bbPress (r2737)
 *
 * @return void
 */
function bbp_admin_setting_callback_throttle() {

	// Start the output buffer for the second option
	ob_start(); ?>

	</label>
	<label for="_bbp_throttle_time">
		<input name="_bbp_throttle_time" id="_bbp_throttle_time" type="number" min="0" step="1" value="<?php bbp_form_option( '_bbp_throttle_time', '10' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_throttle_time' ); ?> />

	<?php $select = ob_get_clean(); ?>

	<label for="_bbp_allow_content_throttle">
		<input name="_bbp_allow_content_throttle" id="_bbp_allow_content_throttle" type="checkbox" value="1" <?php checked( bbp_allow_content_throttle( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_content_throttle' ); ?> />
		<?php
		printf(
			/* translators: %s: Total seconds to throttle a user */
			esc_html__( 'Allow flood protection by throttling users for %s seconds after posting', 'bbpress' ),
			$select
		);
		?>
	</label>
	<p class="description"><?php esc_html_e( 'Use this to discourage users from spamming your forums.', 'bbpress' ); ?></p>

<?php
}

/**
 * Moderation link limit setting field.
 *
 * @since 2.7.0 bbPress (r7974)
 *
 * @return void
 */
function bbp_admin_setting_callback_moderation_links() {
	$limit         = get_option( '_bbp_moderation_links', false );
	if ( ( false === $limit ) || ! is_scalar( $limit ) ) {
		$limit = '';
	} else {
		$limit = bbp_parse_int( $limit );
	}
	$default_limit = bbp_parse_int( get_option( 'comment_max_links', 0 ) );
	$placeholder   = 0 < $default_limit ? $default_limit : '';

	// Start the output buffer for the link limit option
	ob_start(); ?>

	</label>
	<label for="_bbp_moderation_links">
		<input name="_bbp_moderation_links" id="_bbp_moderation_links" type="number" min="1" step="1" value="<?php echo esc_attr( $limit ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_moderation_links' ); ?> />

	<?php $input = ob_get_clean(); ?>

	<label for="_bbp_allow_moderation_links">
		<input name="_bbp_allow_moderation_links" id="_bbp_allow_moderation_links" type="checkbox" value="1" <?php checked( bbp_allow_moderation_links( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_moderation_links' ); ?> />
		<?php
		printf(
			/* translators: %s: Forum moderation link limit input */
			esc_html__( 'Hold topics and replies with %s or more links for moderation', 'bbpress' ),
			$input
		);
		?>
	</label>
	<p class="description">
		<?php
		if ( 0 < $default_limit ) {
			printf(
				/* translators: %s: WordPress comment moderation link limit */
				esc_html__( 'Leave the number empty to use the WordPress Discussion setting, currently %s.', 'bbpress' ),
				esc_html( (string) $default_limit )
			);
		} else {
			esc_html_e( 'Leave the number empty to use the WordPress Discussion setting, which currently has no link limit.', 'bbpress' );
		}
		?>
	</p>

	<?php
}

/**
 * Allow anonymous posting setting field.
 *
 * @since 2.0.0 bbPress (r2737)
 *
 * @return void
 */
function bbp_admin_setting_callback_anonymous() {
?>

	<input name="_bbp_allow_anonymous" id="_bbp_allow_anonymous" type="checkbox" value="1" <?php checked( bbp_allow_anonymous( false ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_anonymous' ); ?> />
	<label for="_bbp_allow_anonymous"><?php esc_html_e( 'Allow guest users without accounts to create topics and replies', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'Works best on intranets or paired with antispam measures like Akismet.', 'bbpress' ); ?></p>

<?php
}

/**
 * Automatic forum role setting field.
 *
 * @since 2.0.0 bbPress (r3378)
 *
 * @return void
 */
function bbp_admin_setting_callback_global_access() {

	// Get the selected mode and default role once.
	$mode         = bbp_get_auto_role_mode();
	$default_role = bbp_get_default_role();
	$roles        = bbp_get_dynamic_roles();

	// Keep both sentences translatable around their selects.
	ob_start();
	?>
	<select name="_bbp_allow_global_access" id="_bbp_allow_global_access" <?php bbp_maybe_admin_setting_disabled( '_bbp_allow_global_access' ); ?>>
		<option value="1" <?php selected( $mode, 'save' ); ?>><?php esc_html_e( 'save one to their account', 'bbpress' ); ?></option>
		<option value="0" <?php selected( $mode, 'dynamic' ); ?>><?php esc_html_e( 'grant one without saving', 'bbpress' ); ?></option>
		<option value="2" <?php selected( $mode, 'none' ); ?>><?php esc_html_e( 'do nothing', 'bbpress' ); ?></option>
	</select>
	<?php
	$mode_select = ob_get_clean();

	ob_start();
	?>
	<select name="_bbp_default_role" id="_bbp_default_role" <?php bbp_maybe_admin_setting_disabled( '_bbp_default_role' ); ?>>
	<?php foreach ( $roles as $role => $details ) : ?>
		<option <?php selected( $default_role, $role ); ?> value="<?php echo esc_attr( $role ); ?>"><?php echo bbp_translate_user_role( $details['name'] ); ?></option>
	<?php endforeach; ?>
	</select>
	<?php
	$role_select = ob_get_clean();
	?>
	<p>
		<label for="_bbp_allow_global_access">
			<?php
			printf(
				/* translators: %s: Automatic forum role behavior selector. */
				esc_html__( 'For users without a forum role, %s when they visit.', 'bbpress' ),
				$mode_select
			);
			?>
		</label>
	</p>
	<p>
		<label for="_bbp_default_role">
			<?php
			printf(
				/* translators: %s: Default forum role selector. */
				esc_html__( 'Use %s as the default forum role for non-administrators and sign-ups.', 'bbpress' ),
				$role_select
			);
			?>
		</label>
	</p>
	<p class="description"><?php esc_html_e( 'Existing forum roles stay in place. Plugins may change these role mappings.', 'bbpress' ); ?></p>

<?php
}

/** Features Section **********************************************************/

/**
 * Features settings section description for the settings page.
 *
 * @since 2.4.0 bbPress (r4968)
 *
 * @return void
 */
function bbp_admin_setting_callback_features_section() {
?>

	<p><?php esc_html_e( 'Forum features that can be toggled on and off', 'bbpress' ); ?></p>

<?php
}

/**
 * Topic Tags settings section description.
 *
 * @since 2.7.0 bbPress (r8615)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_tags_section() {
?>

	<p><?php esc_html_e( 'Control topic tags and who can change them on existing topics.', 'bbpress' ); ?></p>

<?php
}

/**
 * Moderation notification settings section description.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @return void
 */
function bbp_admin_setting_callback_moderation_notifications_section() {
?>

	<p><?php esc_html_e( 'Choose who receives an email when a new topic or reply is held for moderation.', 'bbpress' ); ?></p>

<?php
}

/**
 * Moderation notification recipient types setting field.
 *
 * @since 2.7.0 bbPress (r8089)
 *
 * @return void
 */
function bbp_admin_setting_callback_moderation_notification_recipient_types() {
	$selected = bbp_get_moderation_notification_recipient_types();
	$labels   = bbp_get_moderation_notification_recipient_type_labels();
?>

	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Moderation notification recipients', 'bbpress' ); ?></legend>
		<input name="_bbp_moderation_notification_recipient_types[]" type="hidden" value=""<?php bbp_maybe_admin_setting_disabled( '_bbp_moderation_notification_recipient_types' ); ?> />
		<?php foreach ( $labels as $type => $label ) : ?>
			<label for="_bbp_moderation_notification_recipient_types_<?php echo esc_attr( $type ); ?>">
				<input name="_bbp_moderation_notification_recipient_types[]" id="_bbp_moderation_notification_recipient_types_<?php echo esc_attr( $type ); ?>" type="checkbox" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $selected, true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_moderation_notification_recipient_types' ); ?> />
				<?php echo esc_html( $label ); ?>
			</label><br />
		<?php endforeach; ?>
	</fieldset>
	<p class="description"><?php esc_html_e( 'Leave all boxes unchecked to disable moderation notification emails.', 'bbpress' ); ?></p>

<?php
}

/**
 * Allow favorites setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_favorites() {
?>

	<input name="_bbp_enable_favorites" id="_bbp_enable_favorites" type="checkbox" value="1" <?php checked( bbp_is_favorites_active( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_enable_favorites' ); ?> />
	<label for="_bbp_enable_favorites"><?php esc_html_e( 'Allow users to mark topics as favorites', 'bbpress' ); ?></label>

<?php
}

/**
 * Describe the Subscriptions section of the forum settings.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return void
 */
function bbp_admin_setting_callback_subscriptions_section() {
?>

	<p><?php esc_html_e( 'Choose how members receive email updates about new topics and replies.', 'bbpress' ); ?></p>

	<?php if ( bbp_get_subscription_delivery( 'edit' ) !== bbp_get_subscription_delivery() ) : ?>
		<p class="description"><?php esc_html_e( 'A plugin or theme is overriding some of these settings. Your choices will still be saved.', 'bbpress' ); ?></p>
	<?php endif; ?>

<?php
}

/**
 * Allow subscriptions setting field.
 *
 * @since 2.0.0 bbPress (r2737)
 * @since 2.7.0 bbPress (r8330) List registered subscription subtypes.
 *
 * @return void
 */
function bbp_admin_setting_callback_subscriptions() {
	$selected    = bbp_get_subscription_subtypes();
	$labels      = bbp_get_subscription_subtype_labels();
	$stored      = get_option( '_bbp_enable_subscriptions', array() );
	$sanitized   = is_array( $stored ) ? bbp_admin_sanitize_subscription_subtypes( $stored ) : array();
	$unavailable = is_array( $sanitized ) ? array_diff( $sanitized, array_keys( $labels ) ) : array();
?>

	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Allow users to subscribe to:', 'bbpress' ); ?></legend>
		<input name="_bbp_enable_subscriptions[]" type="hidden" value=""<?php bbp_maybe_admin_setting_disabled( '_bbp_enable_subscriptions' ); ?> />
		<?php foreach ( $unavailable as $subtype ) : ?>
			<input name="_bbp_enable_subscriptions[]" type="hidden" value="<?php echo esc_attr( $subtype ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_enable_subscriptions' ); ?> />
		<?php endforeach; ?>
		<?php foreach ( $labels as $subtype => $label ) : ?>
			<label for="_bbp_enable_subscriptions_<?php echo esc_attr( str_replace( ':', '_', $subtype ) ); ?>">
				<input name="_bbp_enable_subscriptions[]" id="_bbp_enable_subscriptions_<?php echo esc_attr( str_replace( ':', '_', $subtype ) ); ?>" type="checkbox" value="<?php echo esc_attr( $subtype ); ?>" <?php checked( in_array( $subtype, $selected, true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_enable_subscriptions' ); ?> />
				<?php echo esc_html( $label ); ?>
			</label><br />
		<?php endforeach; ?>
	</fieldset>

<?php
}

/**
 * Sanitize all delivery controls together, including changes made without JavaScript.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param mixed $input Submitted subscription email settings.
 * @return array{mode: string, link: string, to: string, background: bool} Validated preferences.
 */
function bbp_admin_sanitize_subscription_delivery( $input ) {
	$current = bbp_get_subscription_delivery( 'edit' );
	if ( ! is_array( $input ) ) {
		return $current;
	}

	$mode = isset( $input['mode'] ) ? $input['mode'] : '';
	$link = isset( $input['link'] ) ? $input['link'] : '';
	$to   = isset( $input['to'] ) && is_string( $input['to'] ) ? trim( $input['to'] ) : $current['to'];

	if ( ! in_array( $mode, array( 'individual', 'group' ), true ) || ! in_array( $link, array( 'none', 'shared', 'personal' ), true ) ) {
		return $current;
	}

	if ( 'individual' === $mode ) {
		$to = $current['to'];
	} elseif ( 'personal' === $link ) {
		$link = 'shared';
	}

	if ( ( '' !== $to ) && ! is_email( $to ) ) {
		add_settings_error( '_bbp_subscription_delivery', 'bbp_invalid_mailbox', __( 'Enter a valid group address or leave it blank. Your email settings are unchanged.', 'bbpress' ) );
		return $current;
	}

	return array(
		'mode'       => $mode,
		'link'       => $link,
		'to'         => $to,
		'background' => ! empty( $input['background'] )
	);
}

/**
 * Show an example public reply without reading a discussion or signing a link.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{mode: string, link: string, to: string, background: bool} $delivery Delivery preferences.
 * @return void
 */
function bbp_admin_subscription_email_example( $delivery ) {
	$group   = 'group' === $delivery['mode'];
	$mailbox = bbp_get_subscription_group_address( $delivery );
	$member  = 'member@example.org';
	?>
	<figure class="bbp-email-example">
		<figcaption>
			<span class="dashicons dashicons-email" aria-hidden="true"></span>
			<?php esc_html_e( 'Example email to a subscriber', 'bbpress' ); ?>
		</figcaption>
		<div class="bbp-example-headers">
			<strong>
				<?php
				/* translators: “alot” is intentional. See WordPress Core Trac ticket #13237. */
				esc_html_e( '[bbPress] We have alot of emails', 'bbpress' );
				?>
			</strong>
			<dl>
				<dt><?php esc_html_e( 'From', 'bbpress' ); ?></dt>
				<dd><?php echo esc_html( get_bloginfo( 'name' ) . ' <' . bbp_get_do_not_reply_address() . '>' ); ?></dd>
				<dt><?php esc_html_e( 'To', 'bbpress' ); ?></dt>
				<dd id="bbp-example-to" data-member="<?php echo esc_attr( $member ); ?>"><?php echo esc_html( $group ? $mailbox : $member ); ?></dd>
			</dl>
		</div>
		<div class="bbp-example-body">
			<p>
				<?php
				/* translators: Alot is the name of the person replying. */
				esc_html_e( 'Alot wrote:', 'bbpress' );
				?>
			</p>
			<p><?php esc_html_e( 'I can reproduce this. Every time I reply to this topic, 800 people get an email.', 'bbpress' ); ?></p>
			<p>
				<?php
				/* translators: The author just realized that this reply also emailed all 800 subscribers. */
				esc_html_e( 'Oh.', 'bbpress' );
				?>
			</p>
			<p><?php esc_html_e( 'Post Link:', 'bbpress' ); ?> <span class="bbp-example-url">https://forums.example.org/topic/we-have-alot-of-emails/#post-13237</span></p>
			<hr />
			<p><?php esc_html_e( 'To reply, visit the above link and log in.', 'bbpress' ); ?><br />
				<?php esc_html_e( 'Replies to this email will be ignored.', 'bbpress' ); ?></p>
			<p data-mode="group"<?php echo $group ? '' : ' hidden'; ?>><?php esc_html_e( 'You are receiving this email because of a forum subscription.', 'bbpress' ); ?></p>
			<p data-mode="individual"<?php echo $group ? ' hidden' : ''; ?>>
				<?php
				/* translators: “alot” is intentional. See WordPress Core Trac ticket #13237. */
				esc_html_e( 'You are receiving this email because you subscribed to the topic: We have alot of emails.', 'bbpress' );
				?>
			</p>
			<p data-link="none"<?php echo ( 'none' !== $delivery['link'] ) ? ' hidden' : ''; ?>><?php echo esc_html( bbp_get_subscription_instructions( 'none' ) ); ?></p>
			<p data-link="shared"<?php echo ( 'shared' !== $delivery['link'] ) ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Sign in to manage your subscriptions:', 'bbpress' ); ?><br />
				<span class="bbp-example-url"><?php echo esc_html( bbp_get_mail_subscriptions_url() ); ?></span>
			</p>
			<p data-link="personal"<?php echo ( 'personal' !== $delivery['link'] ) ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Unsubscribe from this subscription:', 'bbpress' ); ?><br />
				<span class="bbp-example-url">https://forums.example.org/forums/unsubscribe/?…</span>
			</p>
		</div>
		<div class="bbp-example-note">
			<span data-mode="group"<?php echo $group ? '' : ' hidden'; ?>><?php esc_html_e( 'Subscribers receive a blind copy (Bcc). They see the group address above, and no other subscribers’ addresses.', 'bbpress' ); ?></span>
			<span data-mode="individual"<?php echo $group ? ' hidden' : ''; ?>><?php esc_html_e( 'Each subscriber sees their own email address in the To field.', 'bbpress' ); ?></span>
		</div>
	</figure>
	<?php
}

/**
 * Render one subscription email setting.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param array{row?: string} $args Settings field arguments.
 * @return void
 */
function bbp_admin_setting_callback_subscription_delivery( $args = array() ) {
	$delivery = bbp_get_subscription_delivery( 'edit' );
	$row      = isset( $args['row'] ) ? $args['row'] : 'mode';

	switch ( $row ) {
		case 'mode':
			wp_enqueue_script( 'bbp-admin-delivery-js' );

			$legend  = __( 'How should subscribers receive emails?', 'bbpress' );
			$choices = array(
				'group'      => array( 'groups', __( 'In groups', 'bbpress' ), __( 'Send one email to several people at a time.', 'bbpress' ), __( 'Subscribers can’t see each other’s addresses.', 'bbpress' ) ),
				'individual' => array( 'email-alt', __( 'Individually', 'bbpress' ), __( 'Send a separate email to each subscriber.', 'bbpress' ), __( 'Large lists can take longer to send.', 'bbpress' ) )
			);
			break;

		case 'link':
			$legend  = __( 'How can subscribers unsubscribe?', 'bbpress' );
			$choices = array(
				'none'     => array( 'admin-users', __( 'No link', 'bbpress' ), __( 'Members sign in and find the discussion under Subscriptions in their profile.', 'bbpress' ) ),
				'shared'   => array( 'admin-links', __( 'Link to subscriptions', 'bbpress' ), __( 'Members go straight to their subscriptions after signing in.', 'bbpress' ) ),
				'personal' => array( 'unlock', __( 'Personal link', 'bbpress' ), __( 'Members can unsubscribe without signing in. Requires individual emails.', 'bbpress' ) )
			);
			break;

		case 'to':
			?>
			<input type="email" class="regular-text" id="bbp-delivery-group-to" name="_bbp_subscription_delivery[to]" value="<?php echo esc_attr( $delivery['to'] ); ?>" placeholder="<?php echo esc_attr( bbp_get_do_not_reply_address() ); ?>" aria-describedby="bbp-delivery-group-help" <?php bbp_maybe_admin_setting_disabled( '_bbp_subscription_delivery' ); ?> />
			<p class="description" id="bbp-delivery-group-help"><?php esc_html_e( 'Optional. Subscribers see this address, and it gets a copy of each group email. Leave it blank to use the default.', 'bbpress' ); ?></p>
			<?php
			return;

		case 'background':
			?>
			<label><input type="checkbox" id="bbp-delivery-background" name="_bbp_subscription_delivery[background]" value="1" <?php checked( $delivery['background'] ); ?> <?php bbp_maybe_admin_setting_disabled( '_bbp_subscription_delivery' ); ?> />
				<?php esc_html_e( 'Send in the background', 'bbpress' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Members can publish topics and replies without waiting for emails to send. Notifications may arrive later on quieter sites.', 'bbpress' ); ?></p>
			<?php
			return;

		case 'summary':
			?>
			<p>
				<?php
				/* translators: “alot” is intentional. See WordPress Core Trac ticket #13237. */
				esc_html_e( 'Imagine 800 people subscribe to a public topic called “We have alot of emails”.', 'bbpress' );
				?>
			</p>
			<ul id="bbp-delivery-summary" class="ul-disc" aria-live="polite">
				<li data-mode="group"<?php echo ( 'group' !== $delivery['mode'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'One reply sends 20 emails to groups of 40 subscribers.', 'bbpress' ); ?></li>
				<li data-mode="individual"<?php echo ( 'individual' !== $delivery['mode'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'One reply sends 800 emails, one per subscriber.', 'bbpress' ); ?></li>
				<li data-timing="immediate"<?php echo ( $delivery['background'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Publishing topics and replies may take longer while emails are sent.', 'bbpress' ); ?></li>
				<li data-timing="background"<?php echo ( ! $delivery['background'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Members can post without waiting. Sending all the emails can take several minutes.', 'bbpress' ); ?></li>
				<li data-mode="group"<?php echo ( 'group' !== $delivery['mode'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'The group mailbox gets a copy of each group email.', 'bbpress' ); ?></li>
				<li data-mode="individual"<?php echo ( 'individual' !== $delivery['mode'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'The group mailbox receives no copies.', 'bbpress' ); ?></li>
				<li><?php esc_html_e( 'bbPress uses the group address set here only for public discussions without a password.', 'bbpress' ); ?></li>
				<li><?php esc_html_e( 'Your provider may count each recipient toward your sending limit.', 'bbpress' ); ?></li>
			</ul>
			<?php
			bbp_admin_subscription_email_example( $delivery );
			return;

		case 'test':
			if ( current_user_can( 'manage_options' ) ) {
				?>
				<input type="email" id="bbp-test-recipient" class="regular-text" form="bbp-delivery-test" autocomplete="off" aria-describedby="bbp-test-help" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" required />
				<button type="button" class="button" id="bbp-test-delivery" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bbp_test_delivery' ) ); ?>" data-error="<?php esc_attr_e( 'The test could not be completed. Please try again.', 'bbpress' ); ?>"><?php esc_html_e( 'Send a Test Email', 'bbpress' ); ?></button>
				<span role="status" id="bbp-test-result"></span>
				<p class="description" id="bbp-test-help"><?php esc_html_e( 'Send one sample now to this address only. It won’t change your settings or anyone’s subscriptions.', 'bbpress' ); ?></p>
				<?php
			}
			return;

		default:
			return;
	}
	?>
	<fieldset>
		<legend class="screen-reader-text"><?php echo esc_html( $legend ); ?></legend>
		<div class="bbp-delivery" id="bbp-delivery-<?php echo esc_attr( $row ); ?>">
			<?php foreach ( $choices as $value => $choice ) : ?>
				<label>
					<input type="radio" name="_bbp_subscription_delivery[<?php echo esc_attr( $row ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $delivery[ $row ], $value ); ?> <?php bbp_maybe_admin_setting_disabled( '_bbp_subscription_delivery' ); ?> />
					<span class="dashicons dashicons-<?php echo esc_attr( $choice[0] ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( $choice[1] ); ?></strong>
					<span><?php echo esc_html( $choice[2] ); ?></span>
					<?php if ( isset( $choice[3] ) ) : ?>
						<br /><span><?php echo esc_html( $choice[3] ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
		</div>
	</fieldset>
	<?php
}

/**
 * Accept one plain mailbox for the test without storing it as a setting.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param mixed $address Submitted test address.
 * @return string|false A single email address, or false if invalid.
 */
function bbp_admin_test_recipient( $address ) {
	if ( ! is_string( $address ) || false !== strpbrk( $address, ",;\r\n" ) ) {
		return false;
	}

	return is_email( trim( $address ) );
}

/**
 * Test the configured mail transport without sending to the group or modifying a subscription.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return void
 */
function bbp_admin_test_delivery() {
	check_ajax_referer( 'bbp_test_delivery' );
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( bbp_admin()->minimum_capability ) ) {
		wp_send_json_error( __( 'You cannot send a test email.', 'bbpress' ), 403 );
	}

	$address = isset( $_POST['recipient'] ) ? bbp_admin_test_recipient( wp_unslash( $_POST['recipient'] ) ) : false;
	if ( ! $address ) {
		wp_send_json_error( __( 'Enter one valid email address for the test.', 'bbpress' ) );
	}

	$message = __( 'This is a sample forum notification. Your subscriptions have not changed.', 'bbpress' );
	$link    = isset( $_POST['link'] ) && is_string( $_POST['link'] ) ? sanitize_key( $_POST['link'] ) : 'none';
	$message .= "\n\n" . ( 'personal' === $link
		? __( 'A real notification would include a personal unsubscribe link here.', 'bbpress' )
		: bbp_get_subscription_instructions( $link ) );

	if ( wp_mail( $address, __( 'Forum notification test', 'bbpress' ), $message, array( bbp_get_email_header() ) ) ) {
		wp_send_json_success( __( 'WordPress accepted the test email. Check the recipient’s inbox and spam folder.', 'bbpress' ) );
	}

	wp_send_json_error( __( 'WordPress could not send the test email. Check your email settings.', 'bbpress' ) );
}

/**
 * Allow engagements setting field.
 *
 * @since 2.6.0 bbPress (r6321)
 *
 * @return void
 */
function bbp_admin_setting_callback_engagements() {
?>

	<input name="_bbp_enable_engagements" id="_bbp_enable_engagements" type="checkbox" value="1" <?php checked( bbp_is_engagements_active( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_enable_engagements' ); ?> />
	<label for="_bbp_enable_engagements"><?php esc_html_e( 'Allow tracking of topics each user engages in', 'bbpress' ); ?></label>

<?php
}

/**
 * Allow topic tags setting field.
 *
 * @since 2.2.0 bbPress (r4098)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_tags() {
?>

	<input name="_bbp_allow_topic_tags" id="_bbp_allow_topic_tags" type="checkbox" value="1" <?php checked( bbp_allow_topic_tags( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_topic_tags' ); ?> />
	<label for="_bbp_allow_topic_tags"><?php esc_html_e( 'Allow topics to have tags', 'bbpress' ); ?></label>

<?php
}

/**
 * Existing topic tag permissions setting field.
 *
 * @since 2.7.0 bbPress (r8615)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_tag_edit_scope() {
?>

	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Who can add or remove tags on existing topics?', 'bbpress' ); ?></legend>
		<label for="_bbp_topic_tag_edit_scope_all">
			<input name="_bbp_topic_tag_edit_scope" id="_bbp_topic_tag_edit_scope_all" type="radio" value="all_participants" <?php checked( bbp_topic_tag_edit_scope(), 'all_participants' ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_topic_tag_edit_scope' ); ?> />
			<?php esc_html_e( 'All participants', 'bbpress' ); ?>
		</label><br />
		<label for="_bbp_topic_tag_edit_scope_author">
			<input name="_bbp_topic_tag_edit_scope" id="_bbp_topic_tag_edit_scope_author" type="radio" value="authors_only" <?php checked( bbp_topic_tag_edit_scope(), 'authors_only' ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_topic_tag_edit_scope' ); ?> />
			<?php esc_html_e( 'Topic authors', 'bbpress' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'When topic tags are enabled, moderators can always add or remove them on a topic.', 'bbpress' ); ?></p>
	</fieldset>

<?php
}

/**
 * Allow forum-mods setting field.
 *
 * @since 2.6.0 bbPress (r5834)
 *
 * @return void
 */
function bbp_admin_setting_callback_forum_mods() {
?>

	<input name="_bbp_allow_forum_mods" id="_bbp_allow_forum_mods" type="checkbox" value="1" <?php checked( bbp_allow_forum_mods( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_forum_mods' ); ?> />
	<label for="_bbp_allow_forum_mods"><?php esc_html_e( 'Allow forums to have dedicated moderators', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'This does not include the ability to edit users.', 'bbpress' ); ?></p>

<?php
}

/**
 * Allow super-mods setting field.
 *
 * @since 2.6.0 bbPress (r6563)
 *
 * @return void
 */
function bbp_admin_setting_callback_super_mods() {
?>

	<input name="_bbp_allow_super_mods" id="_bbp_allow_super_mods" type="checkbox" value="1" <?php checked( bbp_allow_super_mods( false ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_super_mods' ); ?> />
	<label for="_bbp_allow_super_mods"><?php esc_html_e( 'Allow Moderators and Keymasters to edit users', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'In forum profiles, this includes: names, contact info, about, and forum roles.', 'bbpress' ); ?></p>

<?php
}

/**
 * Allow forum wide search.
 *
 * @since 2.4.0 bbPress (r4971)
 *
 * @return void
 */
function bbp_admin_setting_callback_search() {
?>

	<input name="_bbp_allow_search" id="_bbp_allow_search" type="checkbox" value="1" <?php checked( bbp_allow_search( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_search' ); ?> />
	<label for="_bbp_allow_search"><?php esc_html_e( 'Allow forum wide search', 'bbpress' ); ?></label>

<?php
}

/**
 * Hierarchical reply maximum depth level setting field.
 *
 * Replies will be threaded if depth is 2 or greater.
 *
 * @since 2.4.0 bbPress (r4944)
 *
 * @return void
 */
function bbp_admin_setting_callback_thread_replies_depth() {

	// Set maximum depth for dropdown

	/**
	 * Filters the maximum depth for threaded replies.
	 *
	 * @since 2.4.0 bbPress (r4944)
	 *
	 * @param int $value The maximum depth for threaded replies.
	 */
	$max_depth     = (int) apply_filters( 'bbp_thread_replies_depth_max', 10 );
	$current_depth = bbp_thread_replies_depth();

	// Start an output buffer for the select dropdown
	ob_start(); ?>

	</label>
	<label for="_bbp_thread_replies_depth">
		<select name="_bbp_thread_replies_depth" id="_bbp_thread_replies_depth" <?php bbp_maybe_admin_setting_disabled( '_bbp_thread_replies_depth' ); ?>>
		<?php for ( $i = 2; $i <= $max_depth; $i++ ) : ?>

			<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $i, $current_depth ); ?>><?php echo esc_html( (string) $i ); ?></option>

		<?php endfor; ?>
		</select>

	<?php $select = ob_get_clean(); ?>

	<label for="_bbp_allow_threaded_replies">
		<input name="_bbp_allow_threaded_replies" id="_bbp_allow_threaded_replies" type="checkbox" value="1"
			<?php
			checked( '1', bbp_allow_threaded_replies( false ) );
			bbp_maybe_admin_setting_disabled( '_bbp_allow_threaded_replies' );
			?>
		/>
		<?php
		printf(
			/* translators: %s: Depth level input field HTML */
			esc_html__( 'Enable threaded (nested) replies %s levels deep', 'bbpress' ),
			$select
		);
		?>
	</label>

<?php
}

/**
 * Allow topic and reply revisions.
 *
 * @since 2.0.0 bbPress (r3416)
 *
 * @return void
 */
function bbp_admin_setting_callback_revisions() {
?>

	<input name="_bbp_allow_revisions" id="_bbp_allow_revisions" type="checkbox" value="1" <?php checked( bbp_allow_revisions( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_allow_revisions' ); ?> />
	<label for="_bbp_allow_revisions"><?php esc_html_e( 'Allow topic and reply revision logging', 'bbpress' ); ?></label>

<?php
}

/**
 * Use the WordPress editor setting field.
 *
 * @since 2.1.0 bbPress (r3586)
 *
 * @return void
 */
function bbp_admin_setting_callback_use_wp_editor() {
?>

	<input name="_bbp_use_wp_editor" id="_bbp_use_wp_editor" type="checkbox" value="1" <?php checked( bbp_use_wp_editor( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_use_wp_editor' ); ?> />
	<label for="_bbp_use_wp_editor"><?php esc_html_e( 'Add toolbar & buttons to textareas to help with HTML formatting', 'bbpress' ); ?></label>

<?php
}

/**
 * Main subtheme section.
 *
 * @since 2.1.0 bbPress (r3830)
 *
 * @return void
 */
function bbp_admin_setting_callback_subtheme_section() {
?>

	<p><?php esc_html_e( 'How your forum content is displayed within your existing theme.', 'bbpress' ); ?></p>

<?php
}

/**
 * Use the WordPress editor setting field.
 *
 * @since 2.1.0 bbPress (r3830)
 *
 * @return void
 */
function bbp_admin_setting_callback_subtheme_id() {

	// Declare locale variable
	$theme_options   = '';
	$current_package = bbp_get_theme_package_id( 'default' );

	// Note: This should never be empty. /templates/ is the
	// canonical backup if no other packages exist. If there's an error here,
	// something else is wrong.
	//
	// @see bbPress::register_theme_packages()
	foreach ( (array) bbpress()->theme_compat->packages as $id => $theme ) {
		if ( ! ( $theme instanceof BBP_Theme_Compat ) ) {
			continue;
		}

		$theme_id      = bbp_parse_string( $theme->id );
		$theme_name    = bbp_parse_string( $theme->name );
		$theme_options .= '<option value="' . esc_attr( $id ) . '"' . selected( $theme_id, $current_package, false ) . '>' . esc_html( $theme_name ) . '</option>';
	}

	if ( ! empty( $theme_options ) ) : ?>

		<select name="_bbp_theme_package_id" id="_bbp_theme_package_id" <?php bbp_maybe_admin_setting_disabled( '_bbp_theme_package_id' ); ?>><?php echo $theme_options; ?></select>
		<label for="_bbp_theme_package_id"><?php esc_html_e( 'will serve all bbPress templates', 'bbpress' ); ?></label>

	<?php else : ?>

		<p><?php esc_html_e( 'No template packages available.', 'bbpress' ); ?></p>

	<?php endif;
}

/**
 * Allow oEmbed in replies.
 *
 * @since 2.1.0 bbPress (r3753)
 *
 * @return void
 */
function bbp_admin_setting_callback_use_autoembed() {
?>

	<input name="_bbp_use_autoembed" id="_bbp_use_autoembed" type="checkbox" value="1" <?php checked( bbp_use_autoembed( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_use_autoembed' ); ?> />
	<label for="_bbp_use_autoembed"><?php esc_html_e( 'Embed media (YouTube, Twitter, Flickr, etc...) directly into topics and replies', 'bbpress' ); ?></label>

<?php
}

/** Per Page Section **********************************************************/

/**
 * Per page settings section description for the settings page.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_per_page_section() {
?>

	<p><?php esc_html_e( 'How many topics and replies to show per page', 'bbpress' ); ?></p>

<?php
}

/**
 * Topics per page setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_topics_per_page() {
?>

	<input name="_bbp_topics_per_page" id="_bbp_topics_per_page" type="number" min="1" step="1" value="<?php bbp_form_option( '_bbp_topics_per_page', '15' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_topics_per_page' ); ?> />
	<?php esc_html_e( 'per page', 'bbpress' ); ?>

<?php
}

/**
 * Replies per page setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_replies_per_page() {
?>

	<input name="_bbp_replies_per_page" id="_bbp_replies_per_page" type="number" min="1" step="1" value="<?php bbp_form_option( '_bbp_replies_per_page', '15' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_replies_per_page' ); ?> />
	<?php esc_html_e( 'per page', 'bbpress' ); ?>

<?php
}

/** Per RSS Page Section ******************************************************/

/**
 * Per page settings section description for the settings page.
 *
 * @since 2.0.0 bbPress (r3170)
 *
 * @return void
 */
function bbp_admin_setting_callback_per_rss_page_section() {
?>

	<p><?php esc_html_e( 'How many topics and replies to show per RSS page', 'bbpress' ); ?></p>

<?php
}

/**
 * Topics per RSS page setting field.
 *
 * @since 2.0.0 bbPress (r3170)
 *
 * @return void
 */
function bbp_admin_setting_callback_topics_per_rss_page() {
?>

	<input name="_bbp_topics_per_rss_page" id="_bbp_topics_per_rss_page" type="number" min="1" step="1" value="<?php bbp_form_option( '_bbp_topics_per_rss_page', '25' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_topics_per_rss_page' ); ?> />
	<?php esc_html_e( 'per page', 'bbpress' ); ?>

<?php
}

/**
 * Replies per RSS page setting field.
 *
 * @since 2.0.0 bbPress (r3170)
 *
 * @return void
 */
function bbp_admin_setting_callback_replies_per_rss_page() {
?>

	<input name="_bbp_replies_per_rss_page" id="_bbp_replies_per_rss_page" type="number" min="1" step="1" value="<?php bbp_form_option( '_bbp_replies_per_rss_page', '25' ); ?>" class="small-text"<?php bbp_maybe_admin_setting_disabled( '_bbp_replies_per_rss_page' ); ?> />
	<?php esc_html_e( 'per page', 'bbpress' ); ?>

<?php
}

/** Slug Section **************************************************************/

/**
 * Slugs settings section description for the settings page.
 *
 * @since 2.0.0 bbPress (r3170)
 *
 * @return void
 */
function bbp_admin_setting_callback_root_slug_section() {

	// Flush rewrite rules when this section is saved
	if ( isset( $_GET['settings-updated'] ) && isset( $_GET['page'] ) ) {
		flush_rewrite_rules();
	} ?>

	<p><?php esc_html_e( 'Customize your Forums root. Partner with a WordPress Page and use Shortcodes for more flexibility.', 'bbpress' ); ?></p>

<?php
}

/**
 * Root slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_root_slug() {
?>

	<input name="_bbp_root_slug" id="_bbp_root_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_root_slug', 'forums', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_root_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_root_slug', 'forums' );
}

/**
 * Include root slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_include_root() {
?>

	<input name="_bbp_include_root" id="_bbp_include_root" type="checkbox" value="1" <?php checked( bbp_include_root_slug() ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_include_root' ); ?> />
	<label for="_bbp_include_root"><?php esc_html_e( 'Prefix all forum content with the Forum Root slug (Recommended)', 'bbpress' ); ?></label>

<?php
}

/**
 * Include root slug setting field.
 *
 * @since 2.4.0 bbPress (r4932)
 *
 * @return void
 */
function bbp_admin_setting_callback_show_on_root() {

	// Current setting
	$show_on_root = bbp_show_on_root();

	// Options for forum root output
	$root_options = array(
		'forums' => array(
			'name' => esc_attr__( 'Forum Index', 'bbpress' )
		),
		'topics' => array(
			'name' => esc_attr__( 'Topics by Last Post', 'bbpress' )
		)
	); ?>

	<select name="_bbp_show_on_root" id="_bbp_show_on_root" <?php bbp_maybe_admin_setting_disabled( '_bbp_show_on_root' ); ?>>

		<?php foreach ( $root_options as $option_id => $details ) : ?>

			<option <?php selected( $show_on_root, $option_id ); ?> value="<?php echo esc_attr( $option_id ); ?>"><?php echo esc_html( $details['name'] ); ?></option>

		<?php endforeach; ?>

	</select>

	<?php

	// Look for theme support
	$forum_archive = basename( bbp_get_forum_archive_template() );

	// This setting doesn't work if the theme has an archive-forum.php template.
	if ( ! empty( $forum_archive ) ) : ?>

		<p class="description">
			<?php
			printf(
				/* translators: %s: Forum archive template file path */
				esc_html__( 'This setting will be ignored because %s was found in your theme.', 'bbpress' ),
				'<code>' . $forum_archive . '</code>'
			);
			?>
		</p>

	<?php endif;
}

/** User Slug Section *********************************************************/

/**
 * Slugs settings section description for the settings page.
 *
 * @since 2.4.0 bbPress (r4932)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_slug_section() {
?>

	<p><?php esc_html_e( 'Customize your user profile slugs.', 'bbpress' ); ?></p>

<?php
}

/**
 * User slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_slug() {
?>

	<input name="_bbp_user_slug" id="_bbp_user_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_user_slug', 'users', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_user_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_user_slug', 'users' );
}

/**
 * Topic archive slug setting field.
 *
 * @since 2.0.0 bbPress (r3186)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_archive_slug() {
?>

	<input name="_bbp_topic_archive_slug" id="_bbp_topic_archive_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_topic_archive_slug', 'topics', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_topic_archive_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_topic_archive_slug', 'topics' );
}

/**
 * Reply archive slug setting field.
 *
 * @since 2.4.0 bbPress (r4932)
 *
 * @return void
 */
function bbp_admin_setting_callback_reply_archive_slug() {
?>

	<input name="_bbp_reply_archive_slug" id="_bbp_reply_archive_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_reply_archive_slug', 'replies', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_reply_archive_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_reply_archive_slug', 'replies' );
}

/**
 * Favorites slug setting field.
 *
 * @since 2.4.0 bbPress (r4932)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_favs_slug() {
?>

	<input name="_bbp_user_favs_slug" id="_bbp_user_favs_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_user_favs_slug', 'favorites', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_user_favs_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_user_favs_slug', 'favorites' );
}

/**
 * Subscriptions slug setting field.
 *
 * @since 2.4.0 bbPress (r4932)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_subs_slug() {
?>

	<input name="_bbp_user_subs_slug" id="_bbp_user_subs_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_user_subs_slug', 'subscriptions', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_user_subs_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_user_subs_slug', 'subscriptions' );
}

/**
 * Engagements slug setting field.
 *
 * @since 2.6.0 bbPress (r6320)
 *
 * @return void
 */
function bbp_admin_setting_callback_user_engagements_slug() {
?>

	<input name="_bbp_user_engs_slug" id="_bbp_user_engs_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_user_engs_slug', 'engagements', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_user_engs_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_user_engs_slug', 'engagements' );
}

/** Single Slugs **************************************************************/

/**
 * Slugs settings section description for the settings page.
 *
 * @since 2.0.0 bbPress (r3170)
 *
 * @return void
 */
function bbp_admin_setting_callback_single_slug_section() {
?>

	<p><?php printf( esc_html__( 'Custom slugs for single forums, topics, replies, tags, views, edit, and search.', 'bbpress' ), get_admin_url( null, 'options-permalink.php' ) ); ?></p>

<?php
}

/**
 * Forum slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_forum_slug() {
?>

	<input name="_bbp_forum_slug" id="_bbp_forum_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_forum_slug', 'forum', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_forum_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_forum_slug', 'forum' );
}

/**
 * Topic slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_slug() {
?>

	<input name="_bbp_topic_slug" id="_bbp_topic_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_topic_slug', 'topic', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_topic_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_topic_slug', 'topic' );
}

/**
 * Reply slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_reply_slug() {
?>

	<input name="_bbp_reply_slug" id="_bbp_reply_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_reply_slug', 'reply', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_reply_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_reply_slug', 'reply' );
}

/**
 * Topic tag slug setting field.
 *
 * @since 2.0.0 bbPress (r2786)
 *
 * @return void
 */
function bbp_admin_setting_callback_topic_tag_slug() {
?>

	<input name="_bbp_topic_tag_slug" id="_bbp_topic_tag_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_topic_tag_slug', 'topic-tag', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_topic_tag_slug' ); ?> />

<?php

	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_topic_tag_slug', 'topic-tag' );
}

/**
 * View slug setting field.
 *
 * @since 2.0.0 bbPress (r2789)
 *
 * @return void
 */
function bbp_admin_setting_callback_view_slug() {
?>

	<input name="_bbp_view_slug" id="_bbp_view_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_view_slug', 'view', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_view_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_view_slug', 'view' );
}

/**
 * Search slug setting field.
 *
 * @since 2.3.0 bbPress (r4579)
 *
 * @return void
 */
function bbp_admin_setting_callback_search_slug() {
?>

	<input name="_bbp_search_slug" id="_bbp_search_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_search_slug', 'search', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_search_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_search_slug', 'search' );
}

/**
 * Subscription unsubscribe slug setting field.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @return void
 */
function bbp_admin_setting_callback_unsubscribe_slug() {
?>

	<input name="_bbp_unsubscribe_slug" id="_bbp_unsubscribe_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_unsubscribe_slug', 'unsubscribe', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_unsubscribe_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_unsubscribe_slug', 'unsubscribe' );
}

/**
 * Edit slug setting field.
 *
 * @since 2.6.2 bbPress (r6967)
 *
 * @return void
 */
function bbp_admin_setting_callback_edit_slug() {
?>

	<input name="_bbp_edit_slug" id="_bbp_edit_slug" type="text" class="regular-text code" value="<?php bbp_form_option( '_bbp_edit_slug', 'edit', true ); ?>"<?php bbp_maybe_admin_setting_disabled( '_bbp_edit_slug' ); ?> />

<?php
	// Slug Check
	bbp_form_slug_conflict_check( '_bbp_edit_slug', 'edit' );
}

/** BuddyPress ****************************************************************/

/**
 * Extension settings section description for the settings page.
 *
 * @since 2.1.0 bbPress (r3575)
 *
 * @return void
 */
function bbp_admin_setting_callback_buddypress_section() {
?>

	<p><?php esc_html_e( 'Forum settings for BuddyPress', 'bbpress' ); ?></p>

<?php
}

/**
 * Allow BuddyPress group forums setting field.
 *
 * @since 2.1.0 bbPress (r3575)
 *
 * @return void
 */
function bbp_admin_setting_callback_group_forums() {
?>

	<input name="_bbp_enable_group_forums" id="_bbp_enable_group_forums" type="checkbox" value="1" <?php checked( bbp_is_group_forums_active( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_enable_group_forums' ); ?> />
	<label for="_bbp_enable_group_forums"><?php esc_html_e( 'Allow BuddyPress Groups to have their own forums', 'bbpress' ); ?></label>

<?php
}

/**
 * Replies per page setting field.
 *
 * @since 2.1.0 bbPress (r3575)
 *
 * @return void
 */
function bbp_admin_setting_callback_group_forums_root_id() {

	// Group root ID
	$group_root = bbp_get_group_forums_root_id();
	if ( ! bbp_get_forum( $group_root ) ) {
		delete_option( '_bbp_group_forums_root_id' );
		$group_root = 0;
	}

	// Output the dropdown for all forums
	$select = bbp_get_dropdown(
		array(
			'selected'           => $group_root,
			'show_none'          => esc_html__( '&mdash; No parent &mdash;', 'bbpress' ),
			'orderby'            => 'title',
			'order'              => 'ASC',
			'select_id'          => '_bbp_group_forums_root_id',
			'disable_categories' => false,
			'disabled'           => '_bbp_group_forums_root_id'
		)
	);

	// Check cap one time
	$can_add_new = current_user_can( 'publish_forums' );
	$button = '';

	// Text variations based on configuration
	if ( empty( $group_root ) && ( true === $can_add_new ) ) {

		// New URL
		$new_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'   => 'bbpress',
					'create' => 'bbp-group-forum-root'
				),
				admin_url( 'options-general.php' )
			),
			'_bbp_group_forums_root_id'
		);

		// Button & text
		$button = '<a href="' . esc_url( $new_url ) . '">' . esc_html__( 'create a new one', 'bbpress' ) . '</a>';
		/* translators: 1: Forum select dropdown HTML, 2: Create new forum link HTML */
		$text   = esc_html__( 'Use %1$s to contain your group forums, or %2$s', 'bbpress' );
	} else {
		/* translators: %s: Forum select dropdown HTML */
		$text = esc_html__( 'Use %s to contain your group forums', 'bbpress' );
	}

	// Output
	printf( $text, $select, $button ); ?>
	<p class="description"><?php esc_html_e( 'Changing this will not move existing forums.', 'bbpress' ); ?></p>

<?php
}

/** Akismet *******************************************************************/

/**
 * Extension settings section description for the settings page.
 *
 * @since 2.1.0 bbPress (r3575)
 *
 * @return void
 */
function bbp_admin_setting_callback_akismet_section() {
?>

	<p><?php esc_html_e( 'Forum settings for Akismet', 'bbpress' ); ?></p>

<?php
}


/**
 * Allow Akismet setting field.
 *
 * @since 2.1.0 bbPress (r3575)
 *
 * @return void
 */
function bbp_admin_setting_callback_akismet() {
?>

	<input name="_bbp_enable_akismet" id="_bbp_enable_akismet" type="checkbox" value="1" <?php checked( bbp_is_akismet_active( true ) ); ?><?php bbp_maybe_admin_setting_disabled( '_bbp_enable_akismet' ); ?> />
	<label for="_bbp_enable_akismet"><?php esc_html_e( 'Allow Akismet to actively prevent forum spam.', 'bbpress' ); ?></label>

<?php
}

/** Settings Page *************************************************************/

/**
 * The main settings page.
 *
 * @since 2.0.0 bbPress (r2594)
 *
 * @return void
 */
function bbp_admin_settings() {
?>

	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Forums Settings', 'bbpress' ); ?></h1>
		<hr class="wp-header-end">

		<?php bbp_admin_slug_translation_panel(); ?>

		<form action="options.php" method="post">

			<?php settings_fields( 'bbpress' ); ?>

			<?php do_settings_sections( 'bbpress' ); ?>

			<p class="submit">
				<input type="submit" name="submit" class="button-primary" value="<?php esc_attr_e( 'Save Changes', 'bbpress' ); ?>" />
			</p>
		</form>
	</div>

<?php
}

/** Converter Section *********************************************************/

/**
 * Main settings section description for the settings page.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_main_section() {
?>

	<p><?php esc_html_e( 'Information about the database for your previous forums so they can be converted.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Platform setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_platform() {

	// Converters
	$current    = get_option( '_bbp_converter_platform' );
	$converters = bbp_get_converters();
	$options    = '';

	// Put options together
	foreach ( $converters as $name => $file ) {
		$options .= '<option value="' . esc_attr( $name ) . '"' . selected( $name, $current, false ) . '>' . esc_html( $name ) . '</option>';
	} ?>

	<select name="_bbp_converter_platform" id="_bbp_converter_platform"><?php echo $options; ?></select>
	<p class="description"><?php esc_html_e( 'The previous forum software', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Database Server setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_dbserver() {
?>
	<input
		name="_bbp_converter_db_server"
		id="_bbp_converter_db_server"
		type="text"
		class="code"
		value="<?php bbp_form_option( '_bbp_converter_db_server', 'localhost' ); ?>"
		<?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_server' ); ?>
	/>
	<p class="description">
		<?php
		printf(
			/* translators: %s: Default value wrapped in code tags */
			esc_html__( 'Use default %s if same server, or IP or hostname', 'bbpress' ),
			'<code>localhost</code>'
		);
		?>
	</p>
	<?php
}

/**
 * Edit Database Server Port setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_dbport() {
	?>
	<input
		name="_bbp_converter_db_port"
		id="_bbp_converter_db_port"
		type="text"
		class="code"
		value="<?php bbp_form_option( '_bbp_converter_db_port', '3306' ); ?>"
		<?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_port' ); ?>
	/>
	<p class="description">
		<?php

		printf(
			/* translators: %s: Default port number wrapped in code tags */
			esc_html__( 'Use default %s if unsure', 'bbpress' ),
			'<code>3306</code>'
		);
		?>
	</p>
	<?php
}

/**
 * Edit Database User setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_dbuser() {
?>

	<input name="_bbp_converter_db_user" id="_bbp_converter_db_user" type="text" class="code" value="<?php bbp_form_option( '_bbp_converter_db_user' ); ?>" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_user' ); ?> />
	<p class="description"><?php esc_html_e( 'User to access the database', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Database Pass setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 * @since 2.6.19 bbPress (r7739) Stop displaying the saved source password.
 *
 * @return void
 */
function bbp_converter_setting_callback_dbpass() {
?>

	<span class="bbp-converter-db-password-wrapper">
		<input name="_bbp_converter_db_pass" id="_bbp_converter_db_pass" class="bbp-converter-db-pass code" type="password" value="" autocomplete="off" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_pass' ); ?> />
		<button type="button" class="bbp-db-pass-toggle password">
			<span class="screen-reader-text"><?php esc_html_e( 'Toggle', 'bbpress' ); ?></span>
			<span class="toggle-indicator" aria-hidden="true"></span>
		</button>
	</span>
	<p class="description"><?php esc_html_e( 'Leave blank to keep the saved password.', 'bbpress' ); ?></p>
	<label for="_bbp_converter_db_pass_clear">
		<input name="_bbp_converter_db_pass_clear" id="_bbp_converter_db_pass_clear" type="checkbox" value="1" />
		<?php esc_html_e( 'Clear the saved password to use no password.', 'bbpress' ); ?>
	</label>

<?php
}

/**
 * Edit Database Name setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_dbname() {
?>

	<input name="_bbp_converter_db_name" id="_bbp_converter_db_name" type="text" class="code" value="<?php bbp_form_option( '_bbp_converter_db_name' ); ?>" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_name' ); ?> />
	<p class="description"><?php esc_html_e( 'Name of the database with your old forum data', 'bbpress' ); ?></p>

<?php
}

/**
 * Main settings section description for the settings page.
 *
 * @since 2.1.0 bbPress (r3872)
 *
 * @return void
 */
function bbp_converter_setting_callback_options_section() {
?>

	<p><?php esc_html_e( 'Some optional parameters to help tune the conversion process.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Table Prefix setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_dbprefix() {
?>

	<input name="_bbp_converter_db_prefix" id="_bbp_converter_db_prefix" type="text" class="code" value="<?php bbp_form_option( '_bbp_converter_db_prefix' ); ?>" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_db_prefix' ); ?> />
	<p class="description">
		<?php printf(
			/* translators: %s: Database prefix example wrapped in code tags */
			esc_html__( 'Use %s if converting from BuddyPress Legacy', 'bbpress' ),
			'<code>wp_bb_</code>'
		);
		?>
	</p>

<?php
}

/**
 * Edit Rows Limit setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_rows() {
?>

	<input name="_bbp_converter_rows" id="_bbp_converter_rows" type="number" min="1" max="5000" value="<?php bbp_form_option( '_bbp_converter_rows', '100' ); ?>" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_rows' ); ?> />
	<label for="_bbp_converter_rows"><?php esc_html_e( 'entry maximum when querying for data to convert', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'Keep this low if you experience out-of-memory issues.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Delay Time setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_delay_time() {
?>

	<input name="_bbp_converter_delay_time" id="_bbp_converter_delay_time" type="number" min="2" max="3600" value="<?php bbp_form_option( '_bbp_converter_delay_time', '2' ); ?>" <?php bbp_maybe_admin_setting_disabled( '_bbp_converter_delay_time' ); ?> />
	<label for="_bbp_converter_delay_time"><?php esc_html_e( 'second delay between each query of rows above', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'Keep this high to prevent too-many-connection issues.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Halt setting field.
 *
 * @since 2.6.0 bbPress (r6600)
 *
 * @return void
 */
function bbp_converter_setting_callback_halt() {
?>

	<input name="_bbp_converter_halt" id="_bbp_converter_halt" type="checkbox" value="1" <?php checked( get_option( '_bbp_converter_halt', false ) ); ?> />
	<label for="_bbp_converter_halt"><?php esc_html_e( 'Halt the conversion if an error occurs', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'This is helpful if you want to debug problems.', 'bbpress' ); ?></p>

<?php
}


/**
 * Edit Restart setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_restart() {
?>

	<input name="_bbp_converter_restart" id="_bbp_converter_restart" type="checkbox" value="1" <?php checked( get_option( '_bbp_converter_restart', false ) ); ?> />
	<label for="_bbp_converter_restart"><?php esc_html_e( 'Restart the converter from the beginning', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'This forces all steps back to 0. Avoid duplicate data by purging or resetting first.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Clean setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_clean() {
?>

	<input name="_bbp_converter_clean" id="_bbp_converter_clean" type="checkbox" value="1" <?php checked( get_option( '_bbp_converter_clean', false ) ); ?> />
	<label for="_bbp_converter_clean"><?php esc_html_e( 'Purge all meta-data from a previous import', 'bbpress' ); ?></label>
	<p class="description"><?php esc_html_e( 'Use this if an import failed, or you just want to remove the relationship data.', 'bbpress' ); ?></p>

<?php
}

/**
 * Edit Convert Users setting field.
 *
 * @since 2.1.0 bbPress (r3816)
 *
 * @return void
 */
function bbp_converter_setting_callback_convert_users() {
	$network_users_only = ! current_user_can( 'bbp_tools_import_users' );
?>

	<input name="_bbp_converter_convert_users" id="_bbp_converter_convert_users" type="checkbox" value="1" <?php checked( ! $network_users_only && get_option( '_bbp_converter_convert_users', false ) ); ?> <?php disabled( $network_users_only || isset( bbpress()->options['_bbp_converter_convert_users'] ) ); ?> />
	<label for="_bbp_converter_convert_users"><?php esc_html_e( 'Import user accounts from previous forums', 'bbpress' ); ?></label>
	<?php if ( $network_users_only ) : ?>
		<p class="description"><?php esc_html_e( 'A network administrator is required to import user accounts.', 'bbpress' ); ?></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Passwords remain encrypted, and are converted as individual users log in.', 'bbpress' ); ?></p>
	<?php endif; ?>

<?php
}

/** Converter Page ************************************************************/

/**
 * The main settings page.
 *
 * @since 2.6.0 bbPress (r6277)
 *
 * @return void
 */
function bbp_converter_settings_page() {

	// Status
	$step = bbp_parse_int( get_option( '_bbp_converter_step', 0 ) );
	$max  = (int) bbp_setup_converter()->max_steps;

	// Starting or continuing?
	$status_text = ! empty( $step )
		/* translators: %s: Current step number */
		? sprintf( esc_html__( 'Up next: step %s', 'bbpress' ), $step )
		: esc_html__( 'Ready', 'bbpress' );

	// Starting or continuing?
	$start_text = ! empty( $step )
		? esc_html__( 'Resume', 'bbpress' )
		: esc_html__( 'Start',  'bbpress' );

	// Starting or continuing?
	$progress_text = ! empty( $step )
		/* translators: 1: Current step number, 2: Total number of steps */
		? sprintf( esc_html__( 'Previously stopped at step %1$d of %2$d', 'bbpress' ), $step, $max )
		: esc_html__( 'Ready to go.', 'bbpress' ); ?>

	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Forum Tools', 'bbpress' ); ?></h1>
		<hr class="wp-header-end">
		<h2 class="nav-tab-wrapper"><?php bbp_tools_admin_tabs( 'bbp-converter' ); ?></h2>

		<div class="bbp-converter-wrap">
			<div id="poststuff" class="bbp-converter-monitor-wrap">
				<div id="post-body" class="metabox-holder columns-1">
					<div id="postbox-container-1" class="postbox-container">
						<div id="normal-sortables" class="meta-box-sortables ui-sortable">
							<div id="bbp-converter-monitor" class="postbox">
								<button type="button" class="handlediv" aria-expanded="true">
									<span class="screen-reader-text"><?php esc_html_e( 'Toggle panel: Import Status', 'bbpress' ); ?></span>
									<span class="toggle-indicator" aria-hidden="true"></span>
								</button>
								<h2 class="hndle ui-sortable-handle">
									<span><?php esc_html_e( 'Import Monitor', 'bbpress' ); ?></span>
									<span id="bbp-converter-status"><?php echo esc_html( $status_text ); ?></span>
									<span id="bbp-converter-step-percentage" class="bbp-progress-bar"></span>
									<span id="bbp-converter-total-percentage" class="bbp-progress-bar"></span>
								</h2>
								<div class="inside">
									<div id="bbp-converter-message" class="bbp-converter-log">
										<p><?php echo esc_html( $progress_text ); ?></p>
									</div>
								</div>
								<div class="actions">
									<input type="button" name="submit" class="button-primary" id="bbp-converter-start" value="<?php echo esc_attr( $start_text ); ?>" />
									<input type="button" name="submit" class="button-primary" id="bbp-converter-stop" value="<?php esc_attr_e( 'Pause', 'bbpress' ); ?>" />
									<span class="spinner" id="bbp-converter-spinner"></span>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<form action="#" method="post" id="bbp-converter-settings" class="bbp-converter-settings-wrap"><?php

				// Fields
				settings_fields( 'converter' );

				// Sections
				do_settings_sections( 'converter' );

			?></form>
		</div>
	</div>
<?php
}

/** Helpers *******************************************************************/

/**
 * Contextual help for Forums settings page.
 *
 * @since 2.0.0 bbPress (r3119)
 *
 * @return void
 */
function bbp_admin_settings_help() {

	$current_screen = get_current_screen();

	// Bail if current screen could not be found
	if ( empty( $current_screen ) ) {
		return;
	}

	// Overview
	$current_screen->add_help_tab(
		array(
			'id'      => 'overview',
			'title'   => esc_html__( 'Overview', 'bbpress' ),
			'content' =>
						'<p>' . esc_html__( 'This screen provides access to all of the Forums settings.',                          'bbpress' ) . '</p>' .
						'<p>' . esc_html__( 'Use the other Help tabs for more information about selected settings sections.', 'bbpress' ) . '</p>'
		)
	);

	// Forum Status
	$current_screen->add_help_tab(
		array(
			'id'      => 'forum_status',
			'title'   => esc_html__( 'Forum Status', 'bbpress' ),
			'content' =>
						'<ul>' .
							'<li>' . esc_html__( 'Open follows the permissions of each forum and topic.', 'bbpress' ) . '</li>' .
							'<li>' . esc_html__( 'Closed allows Keymasters and Moderators to add topics and replies.', 'bbpress' ) . '</li>' .
						'<li>' . esc_html__( 'Frozen stops new topics and replies, and new forums other than BuddyPress Group Forums. Only Keymasters and Moderators may edit existing content.', 'bbpress' ) . '</li>' .
						'</ul>' .
						'<p>' . esc_html__( 'Forum creation in Open and Closed follows existing permissions.', 'bbpress' ) . '</p>'
		)
	);

	// Forum User Settings
	$user_settings_help =
		'<p>' . esc_html__( 'Forum User Settings include:', 'bbpress' ) . '</p>' .
		'<ul>' .
			'<li>' . esc_html__( 'Automatic forum roles, posting limits, editing, and anonymous posting.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'For users without a forum role, automatic assignment can save a role to their account, grant one for a visit without saving, or do nothing.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'The selected default role is normally assigned to non-administrators without a forum role when automatic roles are enabled, and is preselected in sign-up forms.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'Blocking removes forum access. Selected actions run when a user is assigned the Blocked forum role.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'Plugins may add blocking actions with their own effects and reversal behavior.', 'bbpress' ) . '</li>';

	if ( is_multisite() ) {
		$user_settings_help .=
			'<li>' . esc_html__( 'When a network administrator unblocks a user after the cross-site action set their default forum role to Blocked, bbPress clears that override and removes Blocked forum roles on other sites.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'Previous forum roles are not restored; automatic role assignment may apply on a later visit.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'If the blocking action marked the account as spam, unblocking uses the normal WordPress unspam transition and restores spammed forum content for that user.', 'bbpress' ) . '</li>' .
			'<li>' . esc_html__( 'A pre-existing spam status is left alone.', 'bbpress' ) . '</li>';
	}

	$user_settings_help .=
			'<li>' . esc_html__( 'Signing the user out cannot be reversed; they must sign in again.', 'bbpress' ) . '</li>' .
		'</ul>' .
		'<p>' . esc_html__( 'Click Save Changes for new settings to take effect.', 'bbpress' ) . '</p>';

	$current_screen->add_help_tab(
		array(
			'id'      => 'main_settings',
			'title'   => esc_html__( 'Forum User Settings', 'bbpress' ),
			'content' => $user_settings_help,
		)
	);

	// Forum Features
	$current_screen->add_help_tab(
		array(
			'id'      => 'features',
			'title'   => esc_html__( 'Forum Features', 'bbpress' ),
			'content' => '<p>' . esc_html__( 'When enabled, revisions save previous versions of topics and replies when they are edited.', 'bbpress' ) . '</p>'
		)
	);

	// Subscriptions
	$current_screen->add_help_tab(
		array(
			'id'      => 'subscriptions',
			'title'   => esc_html__( 'Subscriptions', 'bbpress' ),
			'content' =>
						'<p>' . esc_html__( 'Members can subscribe to forums for new topics and to topics for new replies.', 'bbpress' ) . '</p>' .
						'<ul>' .
							'<li>' . esc_html__( 'Group emails hide subscriber addresses using Bcc. The group “To” address gets a copy of every group email, so use a mailbox that can receive them.', 'bbpress' ) . '</li>' .
							'<li>' . esc_html__( 'Individual emails go to one subscriber at a time. bbPress uses the group address set here only for public discussions without a password.', 'bbpress' ) . '</li>' .
							'<li>' . esc_html__( 'With no link, members manage subscriptions in their profiles. A shared link takes them there after sign-in. A personal link lets them unsubscribe without signing in and requires individual delivery.', 'bbpress' ) . '</li>' .
							'<li>' . esc_html__( 'Background delivery lets members post without waiting for email. Large lists and quieter sites can take longer.', 'bbpress' ) . '</li>' .
						'</ul>' .
						'<p>' . esc_html__( 'A test email goes only to the test recipient. It does not change any subscriptions.', 'bbpress' ) . '</p>'
		)
	);

	// Theme Package
	$current_screen->add_help_tab(
		array(
			'id'      => 'theme_packages',
			'title'   => esc_html__( 'Theme Packages', 'bbpress' ),
			'content' =>
						'<p>' . esc_html__( 'The "Theme Packages" section allows you to choose which theme package should be used.', 'bbpress' ) . '</p>' .
							'<ul>' .
								'<li>' . esc_html__( 'The "bbPress Default" package is installed by default.',      'bbpress' ) . '</li>' .
								'<li>' . esc_html__( 'Some themes may choose to ignore this setting entirely.',     'bbpress' ) . '</li>' .
								'<li>' . esc_html__( 'Packages can be stacked to allow for intelligent fallbacks.', 'bbpress' ) . '</li>' .
							'</ul>'
		)
	);

	// Per Page
	$current_screen->add_help_tab(
		array(
			'id'      => 'per_page',
			'title'   => esc_html__( 'Per Page', 'bbpress' ),
			'content' =>
						'<p>' . esc_html__( 'The "Per Page" section allows you to control the number of topics and replies appear on each page.',                                                    'bbpress' ) . '</p>' .
							'<ul>' .
								'<li>' . esc_html__( 'This is comparable to the WordPress "Reading Settings" page, where you can set the number of posts that should show on blog pages and in feeds.', 'bbpress' ) . '</li>' .
								'<li>' . esc_html__( 'These are broken up into two separate groups: one for what appears in your theme, another for RSS feeds.',                                        'bbpress' ) . '</li>' .
							'</ul>'
		)
	);

	// Slugs
	$current_screen->add_help_tab(
		array(
			'id'      => 'slugs',
			'title'   => esc_html__( 'Slugs', 'bbpress' ),
			'content' =>
						'<p>' . esc_html__( 'The "Slugs" section allows you to control the permalink structure for your forums.',                                                                                                            'bbpress' ) . '</p>' .
							'<ul>' .
								'<li>' . esc_html__( '"Archive Slugs" are used as the "root" for your forums and topics. If you combine these values with existing page slugs, bbPress will attempt to output the most correct title and content.', 'bbpress' ) . '</li>' .
								'<li>' . esc_html__( '"Single Slugs" are used as a prefix when viewing an individual forum, topic, reply, user, or view.',                                                                                          'bbpress' ) . '</li>' .
								'<li>' . esc_html__( 'In the event of a slug collision with WordPress or BuddyPress, a warning will appear next to the problem slug(s).', 'bbpress' ) . '</li>' .
								'<li>' . esc_html__( 'When the site language has translated defaults, bbPress can suggest new URL slugs. URLs change only if you apply the suggestions.', 'bbpress' ) . '</li>' .
							'</ul>' .
						bbp_admin_slug_translation_help_link()
		)
	);

	// Help Sidebar
	$current_screen->set_help_sidebar(
		'<p><strong>' . esc_html__( 'For more information:', 'bbpress' ) . '</strong></p>' .
		'<p>' . __( '<a href="https://codex.bbpress.org" target="_blank">bbPress Documentation</a>',    'bbpress' ) . '</p>' .
		'<p>' . __( '<a href="https://bbpress.org/forums/" target="_blank">bbPress Support Forums</a>', 'bbpress' ) . '</p>'
	);
}

/**
 * Disable a settings field if it is forcibly set in the global options array.
 *
 * @since 2.2.0 bbPress (r4348)
 *
 * @param string $option_key Option name to check for a forced value.
 * @return void
 */
function bbp_maybe_admin_setting_disabled( $option_key = '' ) {
	disabled( isset( bbpress()->options[ $option_key ] ) );
}

/**
 * Output settings API option.
 *
 * @since 2.0.0 bbPress (r3203)
 *
 * @param string $option  Option name to display.
 * @param string $default Fallback value for an unset or empty option.
 * @param bool   $slug    Whether to apply editable slug formatting.
 * @return void
 */
function bbp_form_option( $option, $default = '', $slug = false ) {
	echo bbp_get_form_option( $option, $default, $slug );
}

/**
 * Return settings API option.
 *
 * @since 2.0.0 bbPress (r3203)
 *
 * @param string $option  Option name to retrieve.
 * @param string $default Fallback value for an unset or empty option.
 * @param bool   $is_slug Whether to apply editable slug formatting.
 *
 * @return string Escaped option value or its default.
 */
function bbp_get_form_option( $option, $default = '', $is_slug = false ) {

	// Get the option and sanitize it
	$value = get_option( $option, $default );

	// Slug?
	if ( true === $is_slug ) {
		$value = apply_filters( 'editable_slug', $value );
	}
	$value = is_scalar( $value ) ? (string) $value : '';
	$value = esc_attr( $value );

	// Fallback to default, unless numeric (allow zero)
	if ( empty( $value ) && ! is_numeric( $value ) ) {
		$value = $default;
	}

	/**
	 * Filters the settings API option.
	 *
	 * @since 2.0.0 bbPress (r3203)
	 *
	 * @param string $value Escaped option value or its default.
	 * @param string $option Option name to retrieve.
	 * @param string $default Fallback value for an unset or empty option.
	 * @param bool $is_slug Whether to apply editable slug formatting.
	 */
	return apply_filters( 'bbp_get_form_option', $value, $option, $default, $is_slug );
}

/**
 * Used to check if a bbPress slug conflicts with an existing known slug.
 *
 * @since 2.0.0 bbPress (r3306)
 *
 * @param string $slug    Option name for the slug being checked.
 * @param string $default Default slug value.
 * @return void
 */
function bbp_form_slug_conflict_check( $slug, $default ) {

	// Only set the slugs once ver page load
	static $the_core_slugs = array();

	// Get the form value
	$this_slug = bbp_get_form_option( $slug, $default, true );

	if ( empty( $the_core_slugs ) ) {

		// Slugs to check

		/**
		 * Filters the slugs checked for conflicts.
		 *
		 * @since 2.0.0 bbPress (r3306)
		 *
		 * @param array $slugs The slugs checked for conflicts.
		 */
		$core_slugs = apply_filters(
			'bbp_slug_conflict_check',
			array(

				/** WordPress Core ********************************************/

				// Core Post Types
				'post_base' => array(
					'name'    => esc_html__( 'Posts', 'bbpress' ),
					'default' => 'post',
					'context' => 'WordPress'
				),
				'page_base' => array(
					'name'    => esc_html__( 'Pages', 'bbpress' ),
					'default' => 'page',
					'context' => 'WordPress'
				),
				'revision_base' => array(
					'name'    => esc_html__( 'Revisions', 'bbpress' ),
					'default' => 'revision',
					'context' => 'WordPress'
				),
				'attachment_base' => array(
					'name'    => esc_html__( 'Attachments', 'bbpress' ),
					'default' => 'attachment',
					'context' => 'WordPress'
				),
				'nav_menu_base' => array(
					'name'    => esc_html__( 'Menus', 'bbpress' ),
					'default' => 'nav_menu_item',
					'context' => 'WordPress'
				),

				// Post Tags
				'tag_base' => array(
					'name'    => esc_html__( 'Tag base', 'bbpress' ),
					'default' => 'tag',
					'context' => 'WordPress'
				),

				// Post Categories
				'category_base' => array(
					'name'    => esc_html__( 'Category base', 'bbpress' ),
					'default' => 'category',
					'context' => 'WordPress'
				),

				/** bbPress Core **********************************************/

				// Forum archive slug
				'_bbp_root_slug' => array(
					'name'    => esc_html__( 'Forums base', 'bbpress' ),
					'default' => 'forums',
					'context' => 'bbPress'
				),

				// Topic archive slug
				'_bbp_topic_archive_slug' => array(
					'name'    => esc_html__( 'Topics base', 'bbpress' ),
					'default' => 'topics',
					'context' => 'bbPress'
				),

				// Forum slug
				'_bbp_forum_slug' => array(
					'name'    => esc_html__( 'Forum slug', 'bbpress' ),
					'default' => 'forum',
					'context' => 'bbPress'
				),

				// Topic slug
				'_bbp_topic_slug' => array(
					'name'    => esc_html__( 'Topic slug', 'bbpress' ),
					'default' => 'topic',
					'context' => 'bbPress'
				),

				// Reply slug
				'_bbp_reply_slug' => array(
					'name'    => esc_html__( 'Reply slug', 'bbpress' ),
					'default' => 'reply',
					'context' => 'bbPress'
				),

				// Edit slug
				'_bbp_edit_slug' => array(
					'name'    => esc_html__( 'Edit slug', 'bbpress' ),
					'default' => 'edit',
					'context' => 'bbPress'
				),

				// User profile slug
				'_bbp_user_slug' => array(
					'name'    => esc_html__( 'User base', 'bbpress' ),
					'default' => 'users',
					'context' => 'bbPress'
				),

				// View slug
				'_bbp_view_slug' => array(
					'name'    => esc_html__( 'View base', 'bbpress' ),
					'default' => 'view',
					'context' => 'bbPress'
				),

				// Topic tag slug
				'_bbp_topic_tag_slug' => array(
					'name'    => esc_html__( 'Topic tag slug', 'bbpress' ),
					'default' => 'topic-tag',
					'context' => 'bbPress'
				),

				// Subscription unsubscribe slug
				'_bbp_unsubscribe_slug' => array(
					'name'    => esc_html__( 'Unsubscribe slug', 'bbpress' ),
					'default' => 'unsubscribe',
					'context' => 'bbPress'
				),
			)
		);

		/** BuddyPress Core ***************************************************/

		if ( defined( 'BP_VERSION' ) ) {
			$bp = buddypress();

			// Loop through root slugs and check for conflict
			if ( is_object( $bp ) && ! empty( $bp->pages ) && ( is_array( $bp->pages ) || is_object( $bp->pages ) ) ) {
				foreach ( (array) $bp->pages as $page => $page_data ) {
					if ( ! is_object( $page_data ) ) {
						continue;
					}
					$page_key   = bbp_parse_string( $page );
					$page_title = isset( $page_data->title ) ? bbp_parse_string( $page_data->title ) : '';
					$page_slug  = isset( $page_data->slug ) ? bbp_parse_string( $page_data->slug ) : '';
					if ( ( '' === $page_key ) || ( '' === $page_title ) || ( '' === $page_slug ) ) {
						continue;
					}
					$page_base = $page_key . '_base';
					/* translators: %s: BuddyPress page title */
					$page_title = sprintf( esc_html__( '%s page', 'bbpress' ), $page_title );
					$core_slugs[ $page_base ] = array(
						'name'    => $page_title,
						'default' => $page_slug,
						'context' => 'BuddyPress'
					);
				}
			}
		}

		// Set the static

		/**
		 * Filters the slugs that conflict with bbPress rewrite rules.
		 *
		 * @since 2.0.0 bbPress (r3306)
		 *
		 * @param array $core_slugs The slugs that conflict with bbPress rewrite rules.
		 */
		$filtered_slugs = apply_filters( 'bbp_slug_conflict', $core_slugs );
		$the_core_slugs = is_array( $filtered_slugs ) ? $filtered_slugs : array();
	}

	// Loop through slugs to check
	if ( ! is_array( $the_core_slugs ) ) {
		$the_core_slugs = array();
	}
	foreach ( $the_core_slugs as $key => $value ) {
		if ( ! is_string( $key ) || ! is_array( $value ) ) {
			continue;
		}
		$slug_default = bbp_get_string_arg( $value, 'default' );
		$context      = bbp_get_string_arg( $value, 'context' );
		$name         = bbp_get_string_arg( $value, 'name' );
		if ( ( '' === $slug_default ) || ( '' === $context ) || ( '' === $name ) ) {
			continue;
		}

		// Get the slug
		$slug_check = bbp_get_form_option( $key, $slug_default, true );

		// Compare
		if ( ( $slug !== $key ) && ( $slug_check === $this_slug ) ) :
			?>
			<span class="attention">
				<?php
				printf(
					/* translators: 1: Context (e.g., "BuddyPress"), 2: Name of the conflicting item */
					esc_html__( 'Possible %1$s conflict: %2$s', 'bbpress' ),
					esc_html( $context ),
					'<strong>' . esc_html( $name ) . '</strong>'
				);
				?>
			</span>
			<?php
		endif;
	}
}
