<?php

/**
 * bbPress Admin Tools Reset.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Admin reset page.
 *
 * @since 2.6.0 bbPress (r6277)
 * @return void
 */
function bbp_admin_reset_page() {
?>

	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Forum Tools', 'bbpress' ); ?></h1>
		<hr class="wp-header-end">
		<h2 class="nav-tab-wrapper"><?php bbp_tools_admin_tabs( 'bbp-reset' ); ?></h2>
		<p><?php esc_html_e( 'Revert your forums back to a brand new installation, as if bbPress were never installed. This process cannot be undone.', 'bbpress' ); ?></p>

		<form class="settings" method="post" action="">
			<table class="form-table">
				<tbody>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'The following data will be removed:', 'bbpress' ); ?></th>
						<td>
							<?php esc_html_e( 'All Forums',           'bbpress' ); ?><br />
							<?php esc_html_e( 'All Topics',           'bbpress' ); ?><br />
							<?php esc_html_e( 'All Replies',          'bbpress' ); ?><br />
							<?php esc_html_e( 'All Topic Tags',       'bbpress' ); ?><br />
							<?php esc_html_e( 'All Meta Data',        'bbpress' ); ?><br />
							<?php esc_html_e( 'Forum Settings',       'bbpress' ); ?><br />
							<?php esc_html_e( 'Forum Activity',       'bbpress' ); ?><br />
							<?php esc_html_e( 'Forum User Roles',     'bbpress' ); ?><br />
							<?php esc_html_e( 'Forum Moderators',     'bbpress' ); ?><br />
							<?php esc_html_e( 'Importer Helper Data', 'bbpress' ); ?><br />
						</td>
					</tr>
					<?php if ( ! is_multisite() ) : ?>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'Delete imported users?', 'bbpress' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><span><?php esc_html_e( "Say it ain't so!", 'bbpress' ); ?></span></legend>
								<label><input type="checkbox" class="checkbox" name="bbpress-delete-imported-users" id="bbpress-delete-imported-users" value="1" /> <?php esc_html_e( 'This option will delete all previously imported users, and cannot be undone.', 'bbpress' ); ?></label>
								<p class="description"><?php esc_html_e( 'Proceeding without this checked removes the meta-data necessary to delete these users later.', 'bbpress' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<?php endif; ?>
					<tr valign="top">
						<th scope="row"><?php esc_html_e( 'Do you really want to do this?', 'bbpress' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><span><?php esc_html_e( "Say it ain't so!", 'bbpress' ); ?></span></legend>
								<label><input type="checkbox" class="checkbox" name="bbpress-are-you-sure" id="bbpress-are-you-sure" value="1" /> <?php esc_html_e( 'This process cannot be undone.', 'bbpress' ); ?></label>
								<p class="description"><?php esc_html_e( 'Backup your database before proceeding.', 'bbpress' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</tbody>
			</table>

			<fieldset class="submit">
				<input class="button-primary" type="submit" name="submit" value="<?php esc_attr_e( 'Reset bbPress', 'bbpress' ); ?>" />
				<?php wp_nonce_field( 'bbpress-reset' ); ?>
			</fieldset>
		</form>
	</div>

<?php
}

/**
 * Handle a bbPress admin area reset request.
 *
 * @since 2.1.0 bbPress (r3884)
 * @return void
 */
function bbp_admin_reset_handler() {

	// Bail if not resetting.
	if ( ! bbp_is_post_request() || empty( $_POST['bbpress-are-you-sure'] ) ) {
		return;
	}

	// Only keymasters can proceed.
	if ( ! bbp_is_user_keymaster() ) {
		return;
	}

	// Bail if not referred from resetter
	check_admin_referer( 'bbpress-reset' );

	// Reset all of bbPress
	bbp_admin_reset_database( ! empty( $_POST['bbpress-delete-imported-users'] ) );
}

/**
 * Wrapper for determining admin reset query feedback presented to a user.
 *
 * @since 2.6.0 bbPress (r6759)
 *
 * @param array<string, mixed> $args Array of query, message, and possible responses.
 *
 * @return string Formatted reset query feedback.
 */
function bbp_admin_reset_query_feedback( $args = array() ) {
	$result = bbp_admin_reset_query_result( $args );
	return $result['message'];
}

/**
 * Run a reset query and return its result.
 *
 * @since 2.7.0 bbPress (r8552)
 *
 * @param array<string, mixed> $args Array of query, message, and possible responses.
 * @return array{message:string,success:bool} Query feedback and success status.
 */
function bbp_admin_reset_query_result( $args = array() ) {
	/**
	 * @var array{
	 *     query: string,
	 *     message: string,
	 *     responses: array{success: string, failure: string, skipped: string}
	 * }|null $defaults
	 */
	static $defaults = null;

	// Only set defaults one time to avoid hitting the GetText API repeatedly
	if ( null === $defaults ) {
		$defaults = array(
			'query'     => '',
			'message'   => esc_html__( 'Resetting&hellip;', 'bbpress' ),
			'responses' => array(
				'success' => esc_html__( 'Success!', 'bbpress' ),
				'failure' => esc_html__( 'Failed!',  'bbpress' ),
				'skipped' => esc_html__( 'Skipped.', 'bbpress' )
			)
		);
	}

	// Parse arguments
	$r = bbp_parse_args( $args, $defaults, 'admin_reset_query_feedback' );
	if ( ! is_array( $r ) ) {
		$r = $defaults;
	}
	$query         = isset( $r['query'] ) && is_string( $r['query'] ) ? $r['query'] : '';
	$message_value = isset( $r['message'] ) ? $r['message'] : null;
	$message       = is_scalar( $message_value ) ? (string) $message_value : $defaults['message'];
	$responses     = isset( $r['responses'] ) && is_array( $r['responses'] ) ? $r['responses'] : array();

	// Success/Failure based on query error
	if ( ! empty( $query ) ) {
		$result  = bbp_db()->query( $query );
		$success = ( false !== $result ) && ! is_wp_error( $result );
		$status  = $success ? 'success' : 'failure';

	// Skip if empty
	} else {
		$success = true;
		$status  = 'skipped';
	}

	// Return feedback
	$response_value = isset( $responses[ $status ] ) ? $responses[ $status ] : null;
	$response       = is_scalar( $response_value ) ? (string) $response_value : $defaults['responses'][ $status ];
	return array(
		'message' => sprintf( $message, $response ),
		'success' => $success
	);
}

/**
 * Perform a bbPress database reset.
 *
 * @since 2.6.0 bbPress (r6750)
 * @since 2.7.0 bbPress (r8552) Accept explicit options and return results for WP-CLI.
 *
 * @param bool $delete_imported_users Whether to delete previously imported users.
 * @param bool $display_feedback      Whether to add admin notices.
 * @return array{success:bool,messages:array<int,string>} Reset outcome and feedback.
 */
function bbp_admin_reset_database( $delete_imported_users = false, $display_feedback = true ) {

	// Define variables.
	$results  = array();
	$sql_meta = array();
	$bbp_db   = bbp_db();

	// Flush the whole cache; things are about to get ugly.
	wp_cache_flush();

	/** Posts *****************************************************************/

	// Post types and status.
	$fpt = bbp_get_forum_post_type();
	$tpt = bbp_get_topic_post_type();
	$rpt = bbp_get_reply_post_type();

	// Get post IDs
	$sql_posts = $bbp_db->get_results( "SELECT `ID` FROM `{$bbp_db->posts}` WHERE `post_type` IN ('{$fpt}', '{$tpt}', '{$rpt}')", OBJECT_K );
	if ( ! empty( $sql_posts ) ) {

		// Meta data
		foreach ( $sql_posts as $key => $value ) {
			$sql_meta[] = $key;
		}
		$sql_meta = implode( "', '", $sql_meta );

		// Delete posts
		$results[] = bbp_admin_reset_query_result(
			array(
				'query'   => "DELETE FROM `{$bbp_db->posts}` WHERE `post_type` IN ('{$fpt}', '{$tpt}', '{$rpt}')",
				/* translators: %s: Status of the deletion process */
				'message' => esc_html__( 'Removing Forums, Topics, and Replies&hellip; %s', 'bbpress' )
			)
		);

		/** Post Meta *********************************************************/

		$results[] = bbp_admin_reset_query_result(
			array(
				'query'   => "DELETE FROM `{$bbp_db->postmeta}` WHERE `post_id` IN ('{$sql_meta}')",
				/* translators: %s: Status of the meta deletion process */
				'message' => esc_html__( 'Removing Forum, Topic, and Reply Meta Data&hellip; %s', 'bbpress' )
			)
		);

		/** Post Revisions ****************************************************/

		$results[] = bbp_admin_reset_query_result(
			array(
				'query'   => "DELETE FROM `{$bbp_db->posts}` WHERE `post_parent` IN ('{$sql_meta}') AND `post_type` = 'revision'",
				/* translators: %s: Status of the revision deletion process */
				'message' => esc_html__( 'Removing Revision Data&hellip; %s', 'bbpress' )
			)
		);
	}

	// Topic Tags

	$results[] = bbp_admin_reset_query_result(
		array(
			'query'   => "DELETE a,b,c FROM `{$bbp_db->terms}` AS a LEFT JOIN `{$bbp_db->term_taxonomy}` AS c ON a.term_id = c.term_id LEFT JOIN `{$bbp_db->term_relationships}` AS b ON b.term_taxonomy_id = c.term_taxonomy_id WHERE c.taxonomy = 'topic-tag'",
			/* translators: %s: Status of the tag deletion process */
			'message' => esc_html__( 'Deleting Topic Tags&hellip; %s', 'bbpress' )
		)
	);

	// User

	// First, if we're deleting previously imported users, delete them now
	if ( ! is_multisite() && $delete_imported_users ) {
		$sql_users = array_unique( array_map( 'intval', $bbp_db->get_col( "SELECT `user_id` FROM `{$bbp_db->usermeta}` WHERE `meta_key` = '_bbp_old_user_id'" ) ) );

		if ( ! empty( $sql_users ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$deleted = true;
			foreach ( $sql_users as $user_id ) {
				if ( ! wp_delete_user( (int) $user_id ) ) {
					$deleted = false;
				}
			}

			$results[] = array(
				'message' => sprintf(
					/* translators: %s: Status of the user deletion process */
					esc_html__( 'Deleting Imported Users&hellip; %s', 'bbpress' ),
					$deleted ? esc_html__( 'Success!', 'bbpress' ) : esc_html__( 'Failed!', 'bbpress' )
				),
				'success' => $deleted
			);
		}
	}

	// Remove only this site's user options on multisite. Converter metadata is global.
	$meta_key = is_multisite()
		? $bbp_db->get_blog_prefix() . '_bbp_'
		: '_bbp_';
	$like = is_multisite()
		? $bbp_db->esc_like( $meta_key ) . '%'
		: '%' . $bbp_db->esc_like( $meta_key ) . '%';

	$results[] = bbp_admin_reset_query_result(
		array(
			'query'   => $bbp_db->prepare( "DELETE FROM `{$bbp_db->usermeta}` WHERE `meta_key` LIKE %s", $like ),
			/* translators: %s: Status of the user meta deletion process */
			'message' => esc_html__( 'Deleting bbPress Specific User Meta&hellip; %s', 'bbpress' )
		)
	);

	// Converter

	$table_name = $bbp_db->prefix . 'bbp_converter_translator';
	if ( $bbp_db->get_var( "SHOW TABLES LIKE '{$table_name}'" ) === $table_name ) {
		$results[] = bbp_admin_reset_query_result(
			array(
				'query'   => "DROP TABLE {$table_name}",
				/* translators: %s: Status of the table deletion process */
				'message' => esc_html__( 'Dropping Conversion Table&hellip; %s', 'bbpress' )
			)
		);
	}

	// Options

	bbp_delete_options();
	$results[] = array(
		'message' => esc_html__( 'Deleting Settings&hellip; Success!', 'bbpress' ),
		'success' => true
	);

	// Roles

	bbp_remove_roles();
	bbp_remove_caps();
	$results[] = array(
		'message' => esc_html__( 'Removing Roles and Capabilities&hellip; Success!', 'bbpress' ),
		'success' => true
	);

	// Output

	$messages = array();
	foreach ( $results as $result ) {
		$messages[] = $result['message'];
	}
	if ( $display_feedback ) {
		foreach ( $messages as $message ) {
			bbp_admin_tools_feedback( $message );
		}
	}

	return array(
		'success'  => ! in_array( false, wp_list_pluck( $results, 'success' ), true ),
		'messages' => $messages
	);
}
