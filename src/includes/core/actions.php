<?php

/**
 * bbPress Actions.
 *
 * This file contains the actions that are used through-out bbPress. They are
 * consolidated here to make searching for them easier, and to help developers
 * understand at a glance the order in which things occur.
 *
 * There are a few common places that additional actions can currently be found
 *
 *  - bbPress: In {@link bbPress::setup_actions()} in bbpress.php
 *  - Admin: More in {@link BBP_Admin::setup_actions()} in admin.php
 *
 * @package bbPress
 * @subpackage Core
 *
 * @see /core/filters.php
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Attach bbPress to WordPress.
 *
 * bbPress uses its own internal actions to help aid in third-party plugin
 * development, and to limit the amount of potential future code changes when
 * updates to WordPress core occur.
 *
 * These actions exist to create the concept of 'plugin dependencies'. They
 * provide a safe way for plugins to execute code *only* when bbPress is
 * installed and activated, without needing to do complicated guesswork.
 *
 * For more information on how this works, see the 'Plugin Dependency' section
 * near the bottom of this file.
 *
 *           v--WordPress Actions        v--bbPress Sub-actions
 */
add_action( 'plugins_loaded',           'bbp_loaded',                 10    );
add_action( 'init',                     'bbp_init',                   0     ); // Early for bbp_register
add_action( 'parse_query',              'bbp_parse_query',            2     ); // Early for overrides
add_action( 'generate_rewrite_rules',   'bbp_generate_rewrite_rules', 10    );
add_action( 'after_setup_theme',        'bbp_after_setup_theme',      10    );
add_action( 'setup_theme',              'bbp_setup_theme',            10    );
add_action( 'set_current_user',         'bbp_setup_current_user',     10    );
add_action( 'profile_update',           'bbp_profile_update',         10, 3 ); // user_id, old_user_data, and userdata
add_action( 'user_register',            'bbp_user_register',          10    );
add_action( 'login_form_login',         'bbp_login_form_login',       10    );
add_action( 'template_redirect',        'bbp_template_redirect',      8     ); // Before BuddyPress's 10 [BB2225]
add_action( 'widgets_init',             'bbp_widgets_init',           10    );
add_action( 'wp_roles_init',            'bbp_roles_init',             10    );
add_action( 'wp_enqueue_scripts',       'bbp_enqueue_scripts',        10    );
add_action( 'wp_head',                  'bbp_head',                   10    );
add_action( 'wp_footer',                'bbp_footer',                 10    );
add_action( 'rest_api_init',            'bbp_rest_api_init',          10    );
add_action( 'xmlrpc_call',              'bbp_xmlrpc_call',            10, 3 );
add_action( 'transition_post_status',   'bbp_transition_post_status', 10, 3 );
add_action( 'post_updated',             'bbp_post_updated',           10, 3 );
add_action( 'shutdown',                 'bbp_shutdown',               10    );

/**
 * bbp_loaded - Attached to 'plugins_loaded' above.
 *
 * Attach various loader actions to the bbp_loaded action.
 * The load order helps to execute code at the correct time.
 *                                                         v---Load order
 */
add_action( 'bbp_loaded', 'bbp_constants',                 2  );
add_action( 'bbp_loaded', 'bbp_boot_strap_globals',        4  );
add_action( 'bbp_loaded', 'bbp_includes',                  6  );
add_action( 'bbp_loaded', 'bbp_setup_globals',             8  );
add_action( 'bbp_loaded', 'bbp_setup_option_filters',      10 );
add_action( 'bbp_loaded', 'bbp_setup_user_option_filters', 12 );
add_action( 'bbp_loaded', 'bbp_pre_load_options',          14 );

/**
 * bbp_init - Attached to 'init' above.
 *
 * Attach various initialization actions to the init action.
 * The load order helps to execute code at the correct time.
 *                                                       v---Load order
 */
add_action( 'bbp_init', 'bbp_load_textdomain',           0   );
add_action( 'bbp_init', 'bbp_register',                  10  );
add_action( 'bbp_init', 'bbp_add_rewrite_tags',          20  );
add_action( 'bbp_init', 'bbp_add_rewrite_rules',         30  );
add_action( 'bbp_init', 'bbp_add_permastructs',          40  );
add_action( 'bbp_init', 'bbp_maybe_flush_rewrite_rules', 45  );
add_action( 'bbp_init', 'bbp_setup_engagements',         50  );
add_action( 'bbp_init', 'bbp_ready',                     999 );

/**
 * bbp_rest_api_init - Attached to 'rest_api_init' above.
 */
add_action( 'bbp_rest_api_init', 'bbp_register_rest_attachment_controller', 5 );

/**
 * bbp_xmlrpc_call - Attached to 'xmlrpc_call' above.
 */
add_action( 'bbp_xmlrpc_call', 'bbp_validate_xmlrpc_post', 10, 2 );

/**
 * bbp_setup_theme - Attached to 'setup_theme' above.
 *
 * Attach various theme related actions to the setup_theme action.
 * The load order helps to execute code at the correct time.
 *                                                            v---Load order
 */
add_action( 'bbp_setup_theme', 'bbp_register_theme_packages', 2 ); // Lower than 5

/**
 * bbp_roles_init - Attached to 'wp_roles_init' above.
 *
 * Attach various role related actions to the wp_roles_init action.
 * The load order helps to execute code at the correct time.
 *                                                    v---Load order
 */
add_action( 'bbp_roles_init', 'bbp_add_forums_roles', 8 );

/**
 * When setting up the current user, make sure they have a role for the forums.
 *
 * This is multisite aware, thanks to bbp_filter_user_roles_option(), hooked to
 * the 'bbp_loaded' action above.
 */
add_action( 'bbp_setup_current_user', 'bbp_set_current_user_default_role' );

/**
 * bbp_register - Attached to 'init' above on 0 priority.
 *
 * Attach various initialization actions early to the init action.
 * The load order helps to execute code at the correct time.
 *                                                         v---Load order
 */
add_action( 'bbp_register', 'bbp_register_post_types',     2  );
add_action( 'bbp_register', 'bbp_register_post_statuses',  4  );
add_action( 'bbp_register', 'bbp_register_taxonomies',     6  );
add_action( 'bbp_register', 'bbp_register_views',          8  );
add_action( 'bbp_register', 'bbp_register_engagements',    8  );
add_action( 'bbp_register', 'bbp_register_shortcodes',     10 );
add_action( 'bbp_register', 'bbp_register_blocks',         10 );
add_action( 'bbp_register', 'bbp_register_meta',           12 );

// Autoembeds
add_action( 'bbp_init', 'bbp_reply_content_autoembed', 8 );
add_action( 'bbp_init', 'bbp_topic_content_autoembed', 8 );

// <body> class swap from "bbp-no-js" to "bbp-js"
add_action( 'wp_body_open', 'bbp_swap_no_js_body_class' );
add_action( 'bbp_footer',   'bbp_swap_no_js_body_class' );

/**
 * bbp_ready - attached to end 'bbp_init' above.
 *
 * Attach actions to the ready action after bbPress has fully initialized.
 * The load order helps to execute code at the correct time.
 *                                                v---Load order
 */
add_action( 'bbp_ready',  'bbp_setup_akismet',    2  ); // Spam prevention for topics and replies

// Setup BuddyPress using its own hook
add_action( 'bp_init',    'bbp_setup_buddypress', 0  ); // Social network integration

// Try to load the bbpress-functions.php file from the active themes
add_action( 'bbp_after_setup_theme', 'bbp_load_theme_functions', 10 );

// Widgets
// phpcs:disable Universal.WhiteSpace.CommaSpacing.TooMuchSpaceAfter
add_action( 'bbp_widgets_init', array( 'BBP_Login_Widget',   'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Views_Widget',   'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Search_Widget',  'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Forums_Widget',  'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Topics_Widget',  'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Replies_Widget', 'register_widget' ), 10 );
add_action( 'bbp_widgets_init', array( 'BBP_Stats_Widget',   'register_widget' ), 10 );
// phpcs:enable

// Notices
add_action( 'bbp_template_notices', 'bbp_template_notices',                20 );
add_action( 'bbp_template_notices', 'bbp_login_notices'                       );
add_action( 'bbp_template_notices', 'bbp_topic_notices'                       );
add_action( 'bbp_template_notices', 'bbp_notice_edit_user_success'            );
add_action( 'bbp_template_notices', 'bbp_notice_edit_user_pending_email'      );
add_action( 'bbp_template_notices', 'bbp_notice_edit_user_is_super_admin', 2  );

// User subscriptions
add_action( 'bbp_template_notices',            'bbp_notice_user_subscriptions_success' );
add_action( 'bbp_template_user_subscriptions', 'bbp_user_term_subscriptions' );

// Notification preferences
add_action( 'profile_update',              'bbp_save_user_notification_preferences' );
add_action( 'bbp_user_edit_notifications', 'bbp_user_notification_settings' );

// Index mentions on save and send notifications after publication hooks finish
add_action( 'wp_after_insert_post', 'bbp_save_post_mentions', 20, 4 );
add_action( 'before_delete_post',   'bbp_delete_post_mentions' );
add_action( 'bbp_shutdown',         'bbp_send_mention_notifications' );

// Avoid sending a mention email to someone already notified by subscription
add_action( 'bbp_post_notify_subscription_recipients', 'bbp_record_mention_subscription_recipients', 10, 3 );

// Always exclude private/hidden forums if needed
add_action( 'pre_get_posts', 'bbp_pre_get_posts_normalize_forum_visibility', 4 );

// Before Delete/Trash/Untrash Forum
add_action( 'wp_trash_post',      'bbp_trash_forum'   );
add_action( 'trash_post',         'bbp_trash_forum'   );
add_action( 'untrash_post',       'bbp_untrash_forum' );
add_action( 'before_delete_post', 'bbp_delete_forum'  );

// After Deleted/Trashed/Untrashed Forum
add_action( 'trashed_post',   'bbp_trashed_forum'   );
add_action( 'untrashed_post', 'bbp_untrashed_forum' );
add_action( 'deleted_post',   'bbp_deleted_forum', 10, 2 );

// Keep attachments private after permanent deletion
add_action( 'bbp_delete_forum', 'bbp_make_post_attachments_private' );
add_action( 'bbp_delete_topic', 'bbp_make_post_attachments_private' );
add_action( 'bbp_delete_reply', 'bbp_make_post_attachments_private' );

// Auto trash/untrash/delete a forums topics
add_action( 'bbp_delete_forum',  'bbp_delete_forum_topics',  10 );
add_action( 'bbp_trash_forum',   'bbp_trash_forum_topics',   10 );
add_action( 'bbp_untrash_forum', 'bbp_untrash_forum_topics', 10 );

// New/Edit Forum
add_action( 'bbp_new_forum',  'bbp_update_forum', 10 );
add_action( 'bbp_edit_forum', 'bbp_update_forum', 10 );

// Save forum extra metadata
add_action( 'bbp_new_forum_post_extras',         'bbp_save_forum_extras', 2 );
add_action( 'bbp_edit_forum_post_extras',        'bbp_save_forum_extras', 2 );
add_action( 'bbp_forum_attributes_metabox_save', 'bbp_save_forum_extras', 2 );

// New/Edit Reply
add_action( 'bbp_new_reply',  'bbp_update_reply', 10, 7 );
add_action( 'bbp_edit_reply', 'bbp_update_reply', 10, 7 );
add_action( 'bbp_new_reply',  'bbp_update_reply_subscription', 10, 5 );
add_action( 'bbp_edit_reply', 'bbp_update_reply_subscription', 10, 5 );

// Before Delete/Trash/Untrash Reply
add_action( 'wp_trash_post',      'bbp_trash_reply'   );
add_action( 'trash_post',         'bbp_trash_reply'   );
add_action( 'untrash_post',       'bbp_untrash_reply' );
add_action( 'before_delete_post', 'bbp_delete_reply'  );

// After Deleted/Trashed/Untrashed Reply
add_action( 'trashed_post',   'bbp_trashed_reply'   );
add_action( 'untrashed_post', 'bbp_untrashed_reply' );
add_action( 'deleted_post',   'bbp_deleted_reply'   );

// New/Edit Topic
add_action( 'bbp_new_topic',  'bbp_update_topic', 10, 5 );
add_action( 'bbp_edit_topic', 'bbp_update_topic', 10, 5 );
add_action( 'bbp_new_topic',  'bbp_update_topic_subscription', 10, 4 );
add_action( 'bbp_edit_topic', 'bbp_update_topic_subscription', 10, 4 );

// Split/Merge Topic
add_action( 'bbp_merged_topic',     'bbp_merge_topic_count', 1, 3 );
add_action( 'bbp_post_split_topic', 'bbp_split_topic_count', 1, 3 );

// Move Reply
add_action( 'bbp_post_move_reply', 'bbp_move_reply_count', 1, 3 );

// Before Delete/Trash/Untrash Topic
add_action( 'wp_trash_post',      'bbp_trash_topic'   );
add_action( 'trash_post',         'bbp_trash_topic'   );
add_action( 'untrash_post',       'bbp_untrash_topic' );
add_action( 'before_delete_post', 'bbp_delete_topic'  );

// After Deleted/Trashed/Untrashed Topic
add_action( 'trashed_post',   'bbp_trashed_topic'   );
add_action( 'untrashed_post', 'bbp_untrashed_topic' );
add_action( 'deleted_post',   'bbp_deleted_topic'   );

// Favorites
add_action( 'bbp_spam_topic',   'bbp_remove_topic_from_all_favorites' );
add_action( 'bbp_trash_topic',  'bbp_remove_topic_from_all_favorites' );
add_action( 'bbp_delete_topic', 'bbp_remove_topic_from_all_favorites' );

// Subscriptions
add_action( 'bbp_spam_topic',   'bbp_remove_topic_from_all_subscriptions' );
add_action( 'bbp_trash_topic',  'bbp_remove_topic_from_all_subscriptions' );
add_action( 'bbp_delete_topic', 'bbp_remove_topic_from_all_subscriptions' );
add_action( 'bbp_trash_forum',  'bbp_remove_forum_from_all_subscriptions' );
add_action( 'bbp_delete_forum', 'bbp_remove_forum_from_all_subscriptions' );

// Subscription notifications
add_action( 'bbp_new_reply', 'bbp_notify_topic_subscribers',        11, 5 );
add_action( 'bbp_new_topic', 'bbp_notify_forum_subscribers',        11, 4 );
add_action( 'bbp_new_reply', 'bbp_defer_subscription_notification', 12 );
add_action( 'bbp_new_topic', 'bbp_defer_subscription_notification', 12 );

// Check for deferred notifications when a topic or reply becomes public
add_action( 'bbp_transition_post_status', 'bbp_notify_forum_subscribers_on_topic_publication', 11, 3 );
add_action( 'bbp_transition_post_status', 'bbp_notify_topic_subscribers_on_reply_publication', 11, 3 );

// Notify subscribers after publication
add_action( 'bbp_deferred_reply_published', 'bbp_notify_topic_subscribers', 11, 5 );
add_action( 'bbp_deferred_topic_published', 'bbp_notify_forum_subscribers', 11, 4 );

// Background subscription delivery
add_action( 'bbp_deliver_subscriptions', 'bbp_deliver_subscriptions', 10, 2 );

// Moderation notifications
add_action( 'bbp_new_reply',    'bbp_notify_moderation_recipients', 13 );
add_action( 'bbp_new_topic',    'bbp_notify_moderation_recipients', 13 );
add_action( 'bbp_insert_reply', 'bbp_notify_moderation_recipients', 13 );
add_action( 'bbp_insert_topic', 'bbp_notify_moderation_recipients', 13 );

// Topics and replies inserted with pending status
add_action( 'wp_after_insert_post', 'bbp_notify_moderation_recipients_on_post_pending', 10, 4 );

// Sticky
add_action( 'bbp_stick_topic',     'bbp_unstick_topic' );
add_action( 'bbp_unapprove_topic', 'bbp_unstick_topic' );
add_action( 'bbp_spam_topic',      'bbp_unstick_topic' );
add_action( 'bbp_trash_topic',     'bbp_unstick_topic' );
add_action( 'bbp_delete_topic',    'bbp_unstick_topic' );

// Topics and replies created directly in the Trash
add_action( 'new_to_trash', 'bbp_set_initial_trash_meta' );

// Preserve trash metadata when marking a topic or reply as spam
add_action( 'bbp_spam_topic',      'bbp_save_trash_meta_before_spam'   );
add_action( 'bbp_spam_reply',      'bbp_save_trash_meta_before_spam'   );
add_action( 'bbp_unspammed_topic', 'bbp_restore_trash_meta_after_spam' );
add_action( 'bbp_unspammed_reply', 'bbp_restore_trash_meta_after_spam' );

// Update topic branch
add_action( 'bbp_trashed_topic',    'bbp_update_topic_walker' );
add_action( 'bbp_untrashed_topic',  'bbp_update_topic_walker' );
add_action( 'bbp_deleted_topic',    'bbp_update_topic_walker' );
add_action( 'bbp_spammed_topic',    'bbp_update_topic_walker' );
add_action( 'bbp_unspammed_topic',  'bbp_update_topic_walker' );
add_action( 'bbp_approved_topic',   'bbp_update_topic_walker' );
add_action( 'bbp_unapproved_topic', 'bbp_update_topic_walker' );

// Update reply branch
add_action( 'bbp_trashed_reply',    'bbp_update_reply_walker' );
add_action( 'bbp_untrashed_reply',  'bbp_update_reply_walker' );
add_action( 'bbp_deleted_reply',    'bbp_update_reply_walker' );
add_action( 'bbp_spammed_reply',    'bbp_update_reply_walker' );
add_action( 'bbp_unspammed_reply',  'bbp_update_reply_walker' );
add_action( 'bbp_approved_reply',   'bbp_update_reply_walker' );
add_action( 'bbp_unapproved_reply', 'bbp_update_reply_walker' );

// Update visibility and counts from persisted post status changes
add_action( 'bbp_transition_post_status', 'bbp_update_forum_visibility_on_transition_post_status', 5, 3 );
add_action( 'bbp_transition_post_status', 'bbp_update_reply_forum_id_on_status_change',          5, 3 );
add_action( 'bbp_transition_post_status', 'bbp_update_counts_on_transition_post_status', 10, 3 );
add_action( 'bbp_transition_post_status', 'bbp_update_forum_subforum_count_on_transition_post_status', 10, 3 );
add_action( 'bbp_transition_post_status', 'bbp_update_reply_positions_on_status_change', 11, 3 );

// Track visibility membership after post type changes and permanent deletion
add_action( 'bbp_deleted_forum', 'bbp_update_forum_visibility_version', 10, 0 );
add_action( 'bbp_post_updated',  'bbp_update_forum_visibility_version_on_post_updated', 10, 3 );

// Update parent subforum counts after updates and permanent deletion
add_action( 'bbp_deleted_forum',   'bbp_reparent_forum_subforums', 9, 2 );
add_action( 'bbp_deleted_forum',   'bbp_update_parent_forum_subforum_count', 10, 2 );
add_action( 'bbp_post_updated',    'bbp_update_forum_subforum_counts_on_post_updated', 10, 3 );

// Update user topic & reply counts
add_action( 'bbp_deleted_topic', 'bbp_decrease_user_topic_count' );
add_action( 'bbp_deleted_reply', 'bbp_decrease_user_reply_count' );
add_action( 'bbp_post_updated',  'bbp_update_counts_on_post_author_change', 10, 3 );
add_action( 'bbp_post_updated',  'bbp_recalculate_engagements_on_post_author_change', 20, 3 );

// Update counts and engagements after WordPress reassigns a deleted user's posts
add_action( 'delete_user',  'bbp_update_counts_on_user_reassignment', 10, 2 );
add_action( 'deleted_user', 'bbp_update_counts_on_user_reassignment', 10, 2 );

// Topic status transition helpers for replies
add_action( 'bbp_trash_topic',   'bbp_trash_topic_replies'   );
add_action( 'bbp_untrash_topic', 'bbp_untrash_topic_replies' );
add_action( 'bbp_delete_topic',  'bbp_delete_topic_replies'  );
add_action( 'bbp_spam_topic',    'bbp_spam_topic_replies'    );
add_action( 'bbp_unspam_topic',  'bbp_unspam_topic_replies'  );

// Topic engagements on user creation
add_action( 'bbp_new_topic', 'bbp_update_topic_engagements', 20 );
add_action( 'bbp_new_reply', 'bbp_update_topic_engagements', 20 );

add_action( 'bbp_new_reply', 'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_new_topic', 'bbp_update_topic_voice_count', 30 );

// Topic engagements on code insert (unit tests)
add_action( 'bbp_insert_topic', 'bbp_update_topic_engagements', 20 );
add_action( 'bbp_insert_reply', 'bbp_update_topic_engagements', 20 );

// Topic engagement counts on code insert (unit tests)
add_action( 'bbp_insert_topic', 'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_insert_reply', 'bbp_update_topic_voice_count', 30 );

// Recalculate engagements
add_action( 'bbp_trashed_reply',    'bbp_recalculate_topic_engagements' );
add_action( 'bbp_untrashed_reply',  'bbp_recalculate_topic_engagements' );
add_action( 'bbp_spammed_reply',    'bbp_recalculate_topic_engagements' );
add_action( 'bbp_unspammed_reply',  'bbp_recalculate_topic_engagements' );
add_action( 'bbp_approved_reply',   'bbp_recalculate_topic_engagements' );
add_action( 'bbp_unapproved_reply', 'bbp_recalculate_topic_engagements' );
add_action( 'bbp_deleted_reply',    'bbp_recalculate_topic_engagements' );
add_action( 'bbp_trashed_topic',    'bbp_recalculate_topic_engagements' );
add_action( 'bbp_untrashed_topic',  'bbp_recalculate_topic_engagements' );
add_action( 'bbp_spammed_topic',    'bbp_recalculate_topic_engagements' );
add_action( 'bbp_unspammed_topic',  'bbp_recalculate_topic_engagements' );
add_action( 'bbp_approved_topic',   'bbp_recalculate_topic_engagements' );
add_action( 'bbp_unapproved_topic', 'bbp_recalculate_topic_engagements' );
add_action( 'bbp_deleted_topic',    'bbp_recalculate_topic_engagements' );

// Update engagement counts
add_action( 'bbp_trashed_reply',    'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_untrashed_reply',  'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_spammed_reply',    'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_unspammed_reply',  'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_approved_reply',   'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_unapproved_reply', 'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_deleted_reply',    'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_trashed_topic',    'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_untrashed_topic',  'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_spammed_topic',    'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_unspammed_topic',  'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_approved_topic',   'bbp_update_topic_voice_count', 30 );
add_action( 'bbp_unapproved_topic', 'bbp_update_topic_voice_count', 30 );

// User status
// @todo make these sub-actions
add_action( 'make_ham_user',  'bbp_make_ham_user'  );
add_action( 'make_ham_user',  'bbp_clear_user_block_spam_marker', 20 );
add_action( 'make_spam_user', 'bbp_make_spam_user' );

// User role
add_action( 'bbp_profile_update', 'bbp_restore_user_role',                  5, 3 );
add_action( 'bbp_profile_update', 'bbp_profile_update_role',                10   );
add_action( 'bbp_profile_update', 'bbp_profile_update_auto_role_exclusion', 10   );
add_action( 'bbp_transition_user_role', 'bbp_run_user_block_actions', 10, 3 );
add_action( 'bbp_transition_user_role', 'bbp_clear_user_default_role_on_unblock', 10, 3 );
add_action( 'bbp_transition_user_role', 'bbp_unspam_user_after_unblock', 10, 3 );

// Hook WordPress admin actions to bbPress profiles on save
add_action( 'bbp_user_edit_after', 'bbp_user_edit_after' );

// Clean bbPress post caches when WordPress's is cleaned
add_action( 'clean_post_cache', 'bbp_clean_post_cache', 10, 2 );

// Invalidate forum-user counts after users or their capabilities change
add_action( 'clean_user_cache',  'bbp_clean_user_count_cache' );
add_action( 'added_user_meta',   'bbp_clean_user_count_cache_on_meta_change', 10, 3 );
add_action( 'updated_user_meta', 'bbp_clean_user_count_cache_on_meta_change', 10, 3 );
add_action( 'deleted_user_meta', 'bbp_clean_user_count_cache_on_meta_change', 10, 3 );

// User Registration
add_action( 'added_existing_user', 'bbp_user_add_role_on_register', 10, 1 );
add_action( 'bbp_user_register',   'bbp_user_add_role_on_register', 10, 1 );

// Invite a New User
add_action( 'invite_user',         'bbp_user_add_role_on_invite',   10, 3 );

// Multisite Activation (does not work in wp-activate.php)
add_action( 'wpmu_activate_user',  'bbp_user_add_role_on_activate', 10, 3 );

/**
 * bbPress needs to redirect the user around in a few different circumstances:
 *
 * 1. POST and GET requests
 * 2. Accessing private or hidden content (forums/topics/replies)
 * 3. Editing forums, topics, replies, users, and tags
 * 4. bbPress specific AJAX requests
 */
add_action( 'bbp_template_redirect', 'bbp_forum_enforce_blocked',     1 );
add_action( 'bbp_template_redirect', 'bbp_forum_enforce_hidden',      1 );
add_action( 'bbp_template_redirect', 'bbp_forum_enforce_private',     1 );
add_action( 'bbp_template_redirect', 'bbp_forum_enforce_attachments', 1 );
add_action( 'bbp_template_redirect', 'bbp_reply_enforce_visibility',  1 );

// Subscription email links
add_action( 'bbp_template_redirect', 'bbp_subscription_unsubscribe_handler', 9 );
add_action( 'bbp_template_redirect', 'bbp_manage_email_subscriptions',       9 );

// POST and GET requests
add_action( 'bbp_template_redirect', 'bbp_post_request', 10 );
add_action( 'bbp_template_redirect', 'bbp_get_request',  10 );

// Edit screens
add_action( 'bbp_template_redirect', 'bbp_check_user_edit',      10 );
add_action( 'bbp_template_redirect', 'bbp_check_forum_edit',     10 );
add_action( 'bbp_template_redirect', 'bbp_check_topic_edit',     10 );
add_action( 'bbp_template_redirect', 'bbp_check_reply_edit',     10 );
add_action( 'bbp_template_redirect', 'bbp_check_topic_tag_edit', 10 );

// Must be after bbp_template_include_theme_compat
add_action( 'bbp_template_redirect', 'bbp_remove_adjacent_posts', 10 );

// Theme-side POST requests
add_action( 'bbp_post_request', 'bbp_do_ajax',                1  );
add_action( 'bbp_post_request', 'bbp_edit_topic_tag_handler', 1  );
add_action( 'bbp_post_request', 'bbp_edit_user_handler',      1  );
add_action( 'bbp_post_request', 'bbp_edit_forum_handler',     1  );
add_action( 'bbp_post_request', 'bbp_edit_reply_handler',     1  );
add_action( 'bbp_post_request', 'bbp_edit_topic_handler',     1  );
add_action( 'bbp_post_request', 'bbp_merge_topic_handler',    1  );
add_action( 'bbp_post_request', 'bbp_split_topic_handler',    1  );
add_action( 'bbp_post_request', 'bbp_move_reply_handler',     1  );
add_action( 'bbp_post_request', 'bbp_new_forum_handler',      10 );
add_action( 'bbp_post_request', 'bbp_new_reply_handler',      10 );
add_action( 'bbp_post_request', 'bbp_new_topic_handler',      10 );

// Subscription POST requests
add_action( 'bbp_post_request', 'bbp_remove_user_subscriptions_handler', 1 );

// Theme-side GET requests
add_action( 'bbp_get_request', 'bbp_toggle_topic_handler',        1  );
add_action( 'bbp_get_request', 'bbp_toggle_reply_handler',        1  );
add_action( 'bbp_get_request', 'bbp_favorites_handler',           1  );
add_action( 'bbp_get_request', 'bbp_subscriptions_handler',       1  );
add_action( 'bbp_get_request', 'bbp_user_email_change_handler',   1  );
add_action( 'bbp_get_request', 'bbp_search_results_redirect',     10 );

// Maybe convert the users password
add_action( 'bbp_login_form_login', 'bbp_user_maybe_convert_pass' );
