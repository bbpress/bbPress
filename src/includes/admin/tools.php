<?php

/**
 * bbPress Admin Tools Page.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Output a bbPress specific tools box.
 *
 * @since 2.6.0 bbPress (r6274)
 *
 * @return void
 */
function bbp_admin_tools_box() {

	// Bail if user cannot access tools page
	if ( ! current_user_can( 'bbp_tools_page' ) ) {
		return;
	}

	// Get the tools pages
	$links = array();
	$tools = bbp_get_tools_admin_pages(); ?>

	<div class="card">
		<h3 class="title"><?php esc_html_e( 'Forums', 'bbpress' ); ?></h3>
		<p><?php esc_html_e( 'bbPress provides the following tools to help you manage your forums:', 'bbpress' ); ?></p>

		<?php

		// Loop through tools and create links
		foreach ( $tools as $tool ) {

			// Skip if user cannot see this page
			if ( ! current_user_can( $tool['cap'] ) ) {
				continue;
			}

			// Add link to array
			$links[] = sprintf( '<a href="%s">%s</a>', esc_url( add_query_arg( array( 'page' => $tool['page'] ), admin_url( 'tools.php' ) ) ), wp_kses_post( $tool['name'] ) );
		}

		// Output links
		echo '<p class="bbp-tools-links">' . implode( ' &middot; ', $links ) . '</p>';

	?></div>

<?php
}

/**
 * Register an admin area repair tool.
 *
 * @since 2.6.0 bbPress (r5885)
 * @since 2.7.0 bbPress (r8218) Added action-keyed callbacks.
 * @since 2.7.0 bbPress (r8252) Added per-tool cache flushing control.
 *
 * Run callbacks can opt into shared batching by returning a false complete
 * value until their final batch. Legacy results are complete after one call.
 * Batched tools must register on the bbp_register_repair_tools action so AJAX
 * continuation requests can register their callback again.
 * Automatic small-site upgrades use the same result contract and continue
 * successful batches within their request safety limits. Batched callbacks
 * must save their own progress, tolerate retries, and invalidate the cache
 * entries they change between batches. The shared runner flushes the whole
 * cache only around the initial Run request and after a tool's final batch.
 * Browser Run callbacks receive no arguments for legacy compatibility.
 * Browser Dry Run callbacks receive an action array containing the action and
 * registered tool. Other synchronous tools-page actions pass the same action
 * array to their registered callback.
 *
 * @param array<string, mixed> $args Repair tool arguments. The callbacks value maps action
 *                    names to callables. The legacy callback value is used for
 *                    the Run action when callbacks[run] is not provided.
 * @return void
 */
function bbp_register_repair_tool( $args = array() ) {

	// Parse arguments
	$r = bbp_parse_args(
		$args,
		array(
			'id'          => '',
			'type'        => '',
			'title'       => '',
			'description' => '',
			'callback'    => '',
			'callbacks'   => array(),
			'flush_cache' => true,
			'priority'    => 0,
			'overhead'    => 'low',
			'version'     => '',
			'components'  => array(),

			// @todo
			'success'     => esc_html__( 'The repair was completed successfully', 'bbpress' ),
			'failure'     => esc_html__( 'The repair was not successful',         'bbpress' )
		),
		'register_repair_tool'
	);

	// Normalize the legacy callback into the action-keyed callbacks array
	$callbacks = (array) $r['callbacks'];
	if ( ! empty( $r['callback'] ) && empty( $callbacks['run'] ) ) {
		$callbacks['run'] = $r['callback'];
	}

	// Sanitize action names and discard empty callbacks
	$normalized_callbacks = array();
	foreach ( $callbacks as $action => $callback ) {
		$action = sanitize_key( $action );

		if ( is_string( $action ) && ( '' !== $action ) && ! empty( $callback ) ) {
			$normalized_callbacks[ $action ] = $callback;
		}
	}

	// Bail if missing required values
	$tool_id = bbp_get_string_arg( $r, 'id' );
	if ( ( '' === $tool_id ) || empty( $r['priority'] ) || empty( $r['title'] ) || empty( $normalized_callbacks['run'] ) ) {
		return;
	}

	// Build the registered tool
	$tool = array(
		'type'        => $r['type'],
		'title'       => $r['title'],
		'description' => $r['description'],
		'priority'    => $r['priority'],
		'callback'    => $normalized_callbacks['run'],
		'callbacks'   => $normalized_callbacks,
		'flush_cache' => (bool) $r['flush_cache'],
		'overhead'    => $r['overhead'],
		'components'  => $r['components'],
		'version'     => $r['version'],

		// @todo
		'success'     => $r['success'],
		'failure'     => $r['failure'],
	);

	// Retain the original Run callback to detect legacy filter overrides
	$tool['_registered_callback'] = $normalized_callbacks['run'];

	// Add tool to the registered tools array
	bbp_admin()->tools[ $tool_id ] = $tool;
}

/**
 * Register the complete set of repair and upgrade tools.
 *
 * The shared action allows default and third-party batched tools to register
 * for both normal tools page requests and AJAX continuation requests.
 *
 * @since 2.7.0 bbPress (r8252)
 * @return void
 */
function bbp_register_repair_tools() {
	/**
	 * Fires when repair and upgrade tools should be registered.
	 *
	 * @since 2.7.0 bbPress (r8252)
	 */
	do_action( 'bbp_register_repair_tools' );
}

/**
 * Ensure repair and upgrade tools are registered for this request.
 *
 * @since 2.7.0 bbPress (r8632)
 * @return void
 */
function bbp_maybe_register_repair_tools() {
	if ( ! did_action( 'bbp_register_repair_tools' ) || empty( bbp_admin()->tools ) ) {
		bbp_register_repair_tools();
	}
}

/**
 * Describe one built-in legacy user-relationship family.
 *
 * Repair, migration, and cleanup share these identities and stored keys.
 * Resolve filtered post types and statuses in the worker that needs them, so
 * descriptor lookup does not invoke unrelated filters or cache site context.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string $type Favorites, topic-subscriptions, or forum-subscriptions.
 * @return ($type is 'favorites'|'topic-subscriptions'|'forum-subscriptions' ? array<string, string> : false)
 */
function bbp_admin_get_user_relationship_config( $type ) {
	$configs = array(
		'favorites' => array(
			'source_suffix'   => 'favorites',
			'destination_key' => '_bbp_favorite',
			'object_type'     => 'topic',
		),
		'topic-subscriptions' => array(
			'source_suffix'   => 'subscriptions',
			'destination_key' => '_bbp_subscription',
			'object_type'     => 'topic',
		),
		'forum-subscriptions' => array(
			'source_suffix'   => 'forum_subscriptions',
			'destination_key' => '_bbp_subscription',
			'object_type'     => 'forum',
		),
	);
	if ( ! is_string( $type ) || ! isset( $configs[ $type ] ) ) {
		return false;
	}
	$config  = $configs[ $type ];
	$tool_id = 'bbp-user-' . $type;
	return array(
		'repair_tool_id'  => $tool_id,
		'move_tool_id'    => $tool_id . '-move',
		'delete_tool_id'  => $tool_id . '-delete',
		'source_key'      => bbp_db()->prefix . '_bbp_' . $config['source_suffix'],
		'destination_key' => $config['destination_key'],
		'object_type'     => $config['object_type'],
	);
}

/**
 * Register the default repair tools.
 *
 * @since 2.6.0 bbPress (r5885)
 * @return void
 */
function bbp_register_default_repair_tools() {

	// Topic meta
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-topic-meta',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate topic references', 'bbpress' ),
			'description' => esc_html__( 'Run this if replies appear in the wrong topics.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_topic_meta',
				'dry-run' => 'bbp_admin_repair_topic_meta_dry_run',
			),
			'priority'    => 5,
			'overhead'    => 'low',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Forum meta
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-forum-meta',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate parent forum references', 'bbpress' ),
			'description' => esc_html__( 'Run this if forums, topics, or replies have incorrect parent forums.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_meta',
				'dry-run' => 'bbp_admin_repair_forum_meta_dry_run',
			),
			'priority'    => 10,
			'overhead'    => 'low',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Forum visibility
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-forum-visibility',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate private and hidden forums', 'bbpress' ),
			'description' => esc_html__( 'Run this if non-public forums are publicly visible.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_visibility',
				'dry-run' => 'bbp_admin_repair_forum_visibility_dry_run',
			),
			'priority'    => 15,
			'overhead'    => 'low',
			'components'  => array( bbp_get_forum_post_type() )
		)
	);

	// Sync all topics in all forums
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-all-topics-forums',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate last activity in each topic and forum', 'bbpress' ),
			'description' => esc_html__( 'Run this if freshness appears incorrectly.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_freshness',
				'dry-run' => 'bbp_admin_repair_freshness_dry_run',
			),
			'priority'    => 20,
			'overhead'    => 'high',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Sync all sticky topics in all forums
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-all-topics-sticky',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate sticky topic assignments', 'bbpress' ),
			'description' => esc_html__( 'Run this if sticky topics appear incorrectly.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_sticky',
				'dry-run' => 'bbp_admin_repair_sticky_dry_run',
			),
			'priority'    => 25,
			'overhead'    => 'low',
			'components'  => array( bbp_get_topic_post_type() )
		)
	);

	// Sync all hierarchical reply positions
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-all-reply-positions',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate position of each reply in each topic', 'bbpress' ),
			'description' => esc_html__( 'Run this if replies appear in the wrong order.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_reply_menu_order',
				'dry-run' => 'bbp_admin_repair_reply_menu_order_dry_run',
			),
			'priority'    => 30,
			'overhead'    => 'high',
			'components'  => array( bbp_get_reply_post_type() )
		)
	);

	// Sync all topic engagements for all users
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-topic-engagements',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recalculate engagements in each topic for each user', 'bbpress' ),
			'description' => esc_html__( 'Run this if voices appear incorrectly.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_topic_voice_count',
				'dry-run' => 'bbp_admin_repair_topic_voice_count_dry_run',
			),
			'priority'    => 35,
			'overhead'    => 'high',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	// Update closed topic counts
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-sync-closed-topics',
			'type'        => 'repair',
			'title'       => esc_html__( 'Repair closed topic statuses', 'bbpress' ),
			'description' => esc_html__( 'Run this if closed topics appear incorrectly.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_closed_topics',
				'dry-run' => 'bbp_admin_repair_closed_topics_dry_run',
			),
			'priority'    => 40,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type() )
		)
	);

	// Count topics
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-forum-topics',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount topics in each forum', 'bbpress' ),
			'description' => esc_html__( 'Run this if the number of topics in any forums are incorrect.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_topic_count',
				'dry-run' => 'bbp_admin_repair_forum_topic_count_dry_run',
			),
			'priority'    => 45,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_topic_post_type() )
		)
	);

	// Count subforums
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-forum-subforums',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount subforums in each forum', 'bbpress' ),
			'description' => esc_html__( 'Run this if the number of subforums in any forums are incorrect.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_subforum_count',
				'dry-run' => 'bbp_admin_repair_forum_subforum_count_dry_run',
			),
			'priority'    => 47,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_forum_post_type() )
		)
	);

	// Count topic tags
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-topic-tags',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount topics in each topic-tag', 'bbpress' ),
			'description' => esc_html__( 'Run this if the number of topics in any topic-tags are incorrect.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_topic_tag_count',
				'dry-run' => 'bbp_admin_repair_topic_tag_count_dry_run',
			),
			'priority'    => 50,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_topic_tag_tax_id() )
		)
	);

	// Count forum replies
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-forum-replies',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount replies in each forum', 'bbpress' ),
			'description' => esc_html__( 'Run this if the number of replies in any forums are incorrect.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_reply_count',
				'dry-run' => 'bbp_admin_repair_forum_reply_count_dry_run',
			),
			'priority'    => 55,
			'overhead'    => 'high',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Count non-published replies to each forum
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-forum-hidden-replies',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount pending, spammed, and trashed replies in each forum', 'bbpress' ),
			'description' => esc_html__( 'Run this if non-public replies display incorrectly in forums.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_forum_hidden_reply_count',
				'dry-run' => 'bbp_admin_repair_forum_hidden_reply_count_dry_run',
			),
			'priority'    => 60,
			'overhead'    => 'high',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Count topic replies
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-topic-replies',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount replies in each topic', 'bbpress' ),
			'description' => esc_html__( 'Run this if the number of replies in any topics are incorrect.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_topic_reply_count',
				'dry-run' => 'bbp_admin_repair_topic_reply_count_dry_run',
			),
			'priority'    => 65,
			'overhead'    => 'high',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Count non-published replies to each topic
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-topic-hidden-replies',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount pending, spammed, and trashed replies in each topic', 'bbpress' ),
			'description' => esc_html__( 'Run this if non-public replies display incorrectly in topics.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_topic_hidden_reply_count',
				'dry-run' => 'bbp_admin_repair_topic_hidden_reply_count_dry_run',
			),
			'priority'    => 70,
			'overhead'    => 'high',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Recount topics for each user
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-user-topics',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount topics for each user', 'bbpress' ),
			'description' => esc_html__( 'Run this to get fresh topic counts for all users.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_topic_count',
				'dry-run' => 'bbp_admin_repair_user_topic_count_dry_run',
			),
			'priority'    => 75,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	// Recount topics for each user
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-user-replies',
			'type'        => 'repair',
			'title'       => esc_html__( 'Recount replies for each user', 'bbpress' ),
			'description' => esc_html__( 'Run this to get fresh reply counts for all users.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_reply_count',
				'dry-run' => 'bbp_admin_repair_user_reply_count_dry_run',
			),
			'priority'    => 80,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_reply_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	$favorites           = bbp_admin_get_user_relationship_config( 'favorites' );
	$topic_subscriptions = bbp_admin_get_user_relationship_config( 'topic-subscriptions' );
	$forum_subscriptions = bbp_admin_get_user_relationship_config( 'forum-subscriptions' );

	// Remove unpublished topics from user favorites
	bbp_register_repair_tool(
		array(
			'id'          => $favorites['repair_tool_id'],
			'type'        => 'repair',
			'title'       => esc_html__( 'Remove unpublished topics from user favorites', 'bbpress' ),
			'description' => esc_html__( 'Run this to remove trashed or deleted topics from all user favorites.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_favorites',
				'dry-run' => 'bbp_admin_repair_user_favorites_dry_run',
			),
			'flush_cache' => 'user' === bbp_engagements_strategy(),
			'priority'    => 85,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	// Remove unpublished topics from user subscriptions
	bbp_register_repair_tool(
		array(
			'id'          => $topic_subscriptions['repair_tool_id'],
			'type'        => 'repair',
			'title'       => esc_html__( 'Remove unpublished topics from user subscriptions', 'bbpress' ),
			'description' => esc_html__( 'Run this to remove trashed or deleted topics from all user subscriptions.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_topic_subscriptions',
				'dry-run' => 'bbp_admin_repair_user_topic_subscriptions_dry_run',
			),
			'flush_cache' => 'user' === bbp_engagements_strategy(),
			'priority'    => 90,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	// Remove unpublished forums from user subscriptions
	bbp_register_repair_tool(
		array(
			'id'          => $forum_subscriptions['repair_tool_id'],
			'type'        => 'repair',
			'title'       => esc_html__( 'Remove unpublished forums from user subscriptions', 'bbpress' ),
			'description' => esc_html__( 'Run this to remove trashed or deleted forums from all user subscriptions.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_forum_subscriptions',
				'dry-run' => 'bbp_admin_repair_user_forum_subscriptions_dry_run',
			),
			'flush_cache' => 'user' === bbp_engagements_strategy(),
			'priority'    => 95,
			'overhead'    => 'medium',
			'components'  => array( bbp_get_forum_post_type(), bbp_get_user_rewrite_id() )
		)
	);

	// Remap users to their mapped forum roles
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-user-role-map',
			'type'        => 'repair',
			'title'       => esc_html__( 'Remap all users to default forum roles', 'bbpress' ),
			'description' => esc_html__( 'Run this if users have issues accessing the forums.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_repair_user_roles',
				'dry-run' => 'bbp_admin_repair_user_roles_dry_run',
			),
			'priority'    => 100,
			'overhead'    => 'low',
			'components'  => array( bbp_get_user_rewrite_id() )
		)
	);

	// Upgrade existing mention history in resumable batches.
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-user-mentions',
			'type'        => 'upgrade',
			'flush_cache' => false,
			'title'       => esc_html__( 'Upgrade user mentions', 'bbpress' ),
			'description' => esc_html__( 'Index historical mentions without sending email. Run and Dry Run continue in batches; keep this page open until complete.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_user_mentions',
				'dry-run' => 'bbp_admin_upgrade_user_mentions_dry_run'
			),
			'priority'    => 145,
			'version'     => '2.7.0',
			'overhead'    => 'medium',
			'components'  => array( bbp_get_topic_post_type(), bbp_get_reply_post_type() )
		)
	);

	// Rebuild topic engagements from topic and reply authors
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-user-topic-engagements-move',
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Upgrade user topic engagements', 'bbpress' ),
			'description' => esc_html__( 'Rebuilds topic engagements from topic and reply authors.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_user_engagements',
				'dry-run' => 'bbp_admin_upgrade_user_engagements_dry_run',
			),
			'priority'    => 105,
			'version'     => '2.6.0',
			'overhead'    => 'high',
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_engagements_rewrite_id() )
		)
	);

	// Migrate favorites from user-meta to post-meta
	bbp_register_repair_tool(
		array(
			'id'          => $favorites['move_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Upgrade user topic favorites', 'bbpress' ),
			'description' => esc_html__( 'Copies favorites from user meta to topic meta.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_user_favorites',
				'dry-run' => 'bbp_admin_upgrade_user_favorites_dry_run',
			),
			'priority'    => 110,
			'version'     => '2.6.0',
			'overhead'    => 'high',
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_favorites_rewrite_id() )
		)
	);

	// Migrate topic subscriptions from user-meta to post-meta
	bbp_register_repair_tool(
		array(
			'id'          => $topic_subscriptions['move_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Upgrade user topic subscriptions', 'bbpress' ),
			'description' => esc_html__( 'Copies topic subscriptions from user meta to topic meta.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_user_topic_subscriptions',
				'dry-run' => 'bbp_admin_upgrade_user_topic_subscriptions_dry_run',
			),
			'priority'    => 115,
			'version'     => '2.6.0',
			'overhead'    => 'high',
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_subscriptions_rewrite_id() )
		)
	);

	// Migrate forum subscriptions from user-meta to post-meta
	bbp_register_repair_tool(
		array(
			'id'          => $forum_subscriptions['move_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Upgrade user forum subscriptions', 'bbpress' ),
			'description' => esc_html__( 'Copies forum subscriptions from user meta to forum meta.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_user_forum_subscriptions',
				'dry-run' => 'bbp_admin_upgrade_user_forum_subscriptions_dry_run',
			),
			'priority'    => 120,
			'version'     => '2.6.0',
			'overhead'    => 'high',
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_subscriptions_rewrite_id() )
		)
	);

	// Remove favorites from user-meta
	bbp_register_repair_tool(
		array(
			'id'          => $favorites['delete_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Remove favorites from user-meta', 'bbpress' ),
			'description' => esc_html__( 'Run this to delete old data (after confirming successful favorites upgrade)', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_remove_favorites_from_usermeta',
				'dry-run' => 'bbp_admin_upgrade_remove_favorites_from_usermeta_dry_run',
			),
			'priority'    => 125,
			'version'     => '2.6.1',
			'overhead'    => 'medium',
			'flush_cache' => false,
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_favorites_rewrite_id() )
		)
	);

	// Remove topic subscriptions from user-meta
	bbp_register_repair_tool(
		array(
			'id'          => $topic_subscriptions['delete_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Remove topic subscriptions from user-meta', 'bbpress' ),
			'description' => esc_html__( 'Run this to delete old data (after confirming successful topic subscriptions upgrade)', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta',
				'dry-run' => 'bbp_admin_upgrade_remove_topic_subscriptions_from_usermeta_dry_run',
			),
			'priority'    => 130,
			'version'     => '2.6.1',
			'overhead'    => 'medium',
			'flush_cache' => false,
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_subscriptions_rewrite_id() )
		)
	);

	// Remove forum subscriptions from user-meta
	bbp_register_repair_tool(
		array(
			'id'          => $forum_subscriptions['delete_tool_id'],
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Remove forum subscriptions from user-meta', 'bbpress' ),
			'description' => esc_html__( 'Run this to delete old data (after confirming successful forum subscriptions upgrade)', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta',
				'dry-run' => 'bbp_admin_upgrade_remove_forum_subscriptions_from_usermeta_dry_run',
			),
			'priority'    => 135,
			'version'     => '2.6.1',
			'overhead'    => 'medium',
			'flush_cache' => false,
			'components'  => array( bbp_get_user_rewrite_id(), bbp_get_user_subscriptions_rewrite_id() )
		)
	);

	// Sync all BuddyPress group forum relationships
	bbp_register_repair_tool(
		array(
			'id'          => 'bbp-group-forums',
			'type'        => 'upgrade',
			'title'       => esc_html__( 'Upgrade BuddyPress Group Forum relationships', 'bbpress' ),
			'description' => esc_html__( 'Run this if you just upgraded BuddyPress Forums from Legacy.', 'bbpress' ),
			'callbacks'   => array(
				'run'     => 'bbp_admin_upgrade_group_forum_relationships',
				'dry-run' => 'bbp_admin_upgrade_group_forum_relationships_dry_run',
			),
			'priority'    => 140,
			'version'     => esc_html__( 'Any', 'bbpress' ),
			'overhead'    => 'low',
			'components'  => array( bbp_get_forum_post_type() )
		)
	);
}

/**
 * Output the tabs in the admin area.
 *
 * @since 2.1.0 bbPress (r3872)
 *
 * @param string $active_tab Name of the tab that is active.
 * @return void
 */
function bbp_tools_admin_tabs( $active_tab = '' ) {
	echo bbp_get_tools_admin_tabs( $active_tab );
}

/**
 * Output the tabs in the admin area.
 *
 * @since 2.1.0 bbPress (r3872)
 *
 * @param string $active_tab Name of the tab that is active.
 *
 * @return string
 */
function bbp_get_tools_admin_tabs( $active_tab = '' ) {

	// Declare local variables
	$tabs_html    = '';
	$idle_class   = 'nav-tab';
	$active_class = 'nav-tab nav-tab-active';

	// Setup core admin tabs
	$tabs = bbp_get_tools_admin_pages();

	// Loop through tabs and build navigation
	foreach ( $tabs as $tab ) {

		// Skip if user cannot visit page
		if ( ! current_user_can( $tab['cap'] ) ) {
			continue;
		}

		// Setup tab HTML
		$is_current = (bool) ( $tab['page'] === $active_tab );
		$tab_class  = $is_current ? $active_class : $idle_class;
		$tab_url    = add_query_arg( array( 'page' => $tab['page'] ), admin_url( 'tools.php' ) );

		// Allow safe markup for the pending-upgrade count
		$tabs_html .= '<a href="' . esc_url( $tab_url ) . '" class="' . esc_attr( $tab_class ) . '">' . wp_kses_post( $tab['name'] ) . '</a>';
	}

	// Output the tabs
	return $tabs_html;
}

/**
 * Return possible tools pages.
 *
 * @since 2.6.0 bbPress (r6274)
 *
 * @return array<array-key, array{page:string, func:callable|'', cap:string, name:string, href?:mixed}>
 */
function bbp_get_tools_admin_pages() {

	// Get tools URL one time & use in each tab
	$tools_url = admin_url( 'tools.php' );

	/**
	 * Filters the tools admin pages.
	 *
	 * @since 2.1.0 bbPress (r3872)
	 *
	 * @param array $pages The default array of tools pages.
	 */
	$pages = (array) apply_filters(
		'bbp_tools_admin_tabs',
		array(
			array(
				'page' => 'bbp-repair',
				'func' => 'bbp_admin_repair_page',
				'cap'  => 'bbp_tools_repair_page',
				'name' => bbp_maybe_append_pending_upgrade_count( esc_html__( 'Repair Forums', 'bbpress' ), 'repair' ),

				// Deprecated 2.6.0
				'href' => add_query_arg( array( 'page' => 'bbp-repair' ), $tools_url )
			),
			array(
				'page' => 'bbp-upgrade',
				'func' => 'bbp_admin_upgrade_page',
				'cap'  => 'bbp_tools_upgrade_page',
				'name' => bbp_maybe_append_pending_upgrade_count( esc_html__( 'Upgrade Forums', 'bbpress' ), 'upgrade' ),

				// Deprecated 2.6.0
				'href' => add_query_arg( array( 'page' => 'bbp-upgrade' ), $tools_url )
			),
			array(
				'page' => 'bbp-converter',
				'func' => 'bbp_converter_settings_page',
				'cap'  => 'bbp_tools_import_page',
				'name' => esc_html__( 'Import Forums', 'bbpress' ),

				// Deprecated 2.6.0
				'href' => add_query_arg( array( 'page' => 'bbp-converter' ), $tools_url )
			),
			array(
				'page' => 'bbp-reset',
				'func' => 'bbp_admin_reset_page',
				'cap'  => 'bbp_tools_reset_page',
				'name' => esc_html__( 'Reset Forums', 'bbpress' ),

				// Deprecated 2.6.0
				'href' => add_query_arg( array( 'page' => 'bbp-reset' ), $tools_url )
			)
		)
	);

	// Keep malformed filtered pages out of menus, tabs, and the tools box.
	$valid_pages = array();
	foreach ( $pages as $key => $page ) {
		if ( ! is_array( $page ) ) {
			continue;
		}

		$name     = $page['name'] ?? null;
		$cap      = $page['cap'] ?? null;
		$slug     = $page['page'] ?? null;
		$callback = $page['func'] ?? null;

		$has_details  = is_string( $name ) && is_string( $cap ) && is_string( $slug );
		$has_callback = ( '' === $callback ) || is_callable( $callback );
		if ( ! $has_details || ! $has_callback ) {
			continue;
		}

		$valid_pages[ $key ] = array_replace(
			$page,
			array(
				'name' => $name,
				'cap'  => $cap,
				'page' => $slug,
				'func' => $callback
			)
		);
	}

	return $valid_pages;
}
