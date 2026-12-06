<?php

/**
 * bbPress Admin Repair Page.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Helpers *******************************************************************/

/**
 * Repair one bounded batch of topic or parent-forum references.
 *
 * Include orphaned metadata in the same cursor and write budget. Preserve
 * canonical rows, verify completed objects, and retain unfinished checkpoints.
 * Parent-forum references may legitimately be zero for top-level posts.
 *
 * @since 2.7.0 bbPress (r8280)
 *
 * @param string $reference Reference type: 'topic' or 'forum'.
 * @param bool   $dry_run   Whether to preview without writes.
 * @return array<string, mixed> Status code, repair counts, and progress flags.
 */
function bbp_admin_repair_post_reference_batch( $reference = 'topic', $dry_run = false ) {
	$batch = bbp_admin_repair_tool_batch_status(
		array(
			'topics'  => 0,
			'replies' => 0,
			'stale'   => 0,
			'initial' => false,
		)
	);
	if ( ! in_array( $reference, array( 'topic', 'forum' ), true ) ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'callback' );
		return $batch;
	}

	$is_forum = ( 'forum' === $reference );
	$bbp_db   = bbp_db();
	$tool_id  = $is_forum ? 'bbp-sync-forum-meta' : 'bbp-sync-topic-meta';
	$key      = $is_forum ? '_bbp_forum_id' : '_bbp_topic_id';
	$types    = array( bbp_get_topic_post_type(), bbp_get_reply_post_type() );
	if ( $is_forum ) {
		$types[]         = bbp_get_forum_post_type();
		$batch['forums'] = 0;
	}
	$state = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_tool_is_matching_checkpoint', array( 'post_types' => $types ), $dry_run ) ) {
		return $batch;
	}

	$type_slots = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	$batch['initial'] = ( false === $state );
	if ( false === $state ) {
		$upper_id = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(ID) FROM {$bbp_db->posts} WHERE post_type IN ({$type_slots})", $types ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$upper_meta = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(post_id) FROM {$bbp_db->postmeta} WHERE meta_key = %s", $key ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
			return $batch;
		}
		$state = array(
			'cursor'     => 0,
			'upper_id'   => max( $upper_id, $upper_meta ),
			'post_types' => $types
		);
	}
	$fields = array( 'topics', 'replies', 'stale', 'initial', 'batches' );
	if ( $is_forum ) {
		$fields[] = 'forums';
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$metadata      = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : null;
	do {
		// Bound each side before combining source posts and stored references
		$ids = $bbp_db->get_col(
			$bbp_db->prepare(
				"(SELECT ID FROM {$bbp_db->posts} WHERE post_type IN ({$type_slots}) AND ID >= %d AND ID <= %d ORDER BY ID LIMIT %d)
				UNION
				(SELECT post_id AS ID FROM {$bbp_db->postmeta} WHERE meta_key = %s AND post_id >= %d AND post_id <= %d GROUP BY post_id ORDER BY post_id LIMIT %d)
				ORDER BY ID LIMIT %d",
				array_merge( $types, array( $state['cursor'], $state['upper_id'], $size + 1, $key, $state['cursor'], $state['upper_id'], $size + 1, $size + 1 ) )
			)
		);
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$has_more = count( $ids ) > $size;
		$ids      = array_slice( $ids, 0, $size );
		$expected = array();
		if ( ! empty( $ids ) ) {
			// Preserve SQL collation and the existing hierarchy rules for each reference
			if ( $is_forum ) {
				$kind_sql   = "CASE WHEN posts.post_type = %s THEN 'forums' WHEN posts.post_type = %s THEN 'topics' ELSE 'replies' END";
				$kind_args  = array( $types[2], $types[0] );
				$value_sql  = 'CASE WHEN posts.post_type IN (%s, %s) THEN posts.post_parent WHEN posts.post_type = %s AND parent.post_type = %s THEN parent.post_parent ELSE NULL END';
				$value_args = array( $types[2], $types[0], $types[1], $types[0] );
			} else {
				$kind_sql   = "CASE WHEN posts.post_type = %s THEN 'topics' ELSE 'replies' END";
				$kind_args  = array( $types[0] );
				$value_sql  = 'CASE WHEN posts.post_type = %s THEN posts.ID WHEN posts.post_type = %s AND parent.post_type = %s THEN parent.ID ELSE NULL END';
				$value_args = array( $types[0], $types[1], $types[0] );
			}
			$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			$rows  = $bbp_db->get_results(
				$bbp_db->prepare(
					"SELECT posts.ID, {$kind_sql} AS kind, {$value_sql} AS reference_id
					FROM {$bbp_db->posts} AS posts
					LEFT JOIN {$bbp_db->posts} AS parent ON posts.post_parent = parent.ID
					WHERE posts.ID IN ({$slots})",
					array_merge( $kind_args, $value_args, $ids )
				)
			);
			if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			foreach ( $rows as $row ) {
				$expected[ bbp_parse_int( $row->ID ) ] = $row;
			}
		}
		if ( $batch['initial'] && ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
			return $batch;
		}
		$work     = 0;
		$finished = 0;
		$verified = array();
		foreach ( $ids as $id ) {
			if ( $work >= $size ) {
				break;
			}
			$id     = (int) $id;
			$row    = isset( $expected[ $id ] ) ? $expected[ $id ] : null;
			$value  = isset( $row->reference_id ) ? bbp_parse_int( $row->reference_id ) : null;
			$kind   = ( null === $value ) ? 'stale' : $row->kind;
			$valid_kind = is_string( $kind ) && in_array( $kind, array( 'stale', 'forums', 'topics', 'replies' ), true );
			if ( ! $valid_kind ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			$repair = bbp_admin_repair_single_metadata( 'post', $id, $key, $value, $size - $work, $dry_run, $metadata );
			if ( ! empty( $repair['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, ( 2 === $repair['code'] ) ? 'metadata-read' : 'metadata-write' );
				return $batch;
			}
			$work += $repair['work'];
			if ( 'stale' === $kind ) {
				bbp_admin_repair_tool_batch_add( $batch, 'stale', $repair['operations'] );
			} elseif ( $repair['changed'] ) {
				bbp_admin_repair_tool_batch_add( $batch, $kind );
			}
			if ( ! $repair['complete'] ) {
				$state['cursor'] = $id;
				break;
			}

			$verified[ $id ] = $value;
			$state['cursor'] = $id + 1;
			++$finished;
		}
		if ( ! $dry_run ) {
			$mismatches = bbp_admin_repair_metadata_mismatches( 'post', $key, $verified );
			if ( false === $mismatches || ! empty( $mismatches ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, false === $mismatches ? 'metadata-read' : 'verify' );
				return $batch;
			}
		}
		$complete = ! $has_more && ( count( $ids ) === $finished );
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, $fields, array( 'metadata' => $metadata ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Clear cached metadata for a repaired bbPress post type.
 *
 * Repair tools update metadata directly in the database, bypassing the cache
 * invalidation performed by the WordPress metadata API.
 *
 * @since 2.6.17 bbPress (r7453)
 *
 * @param string $post_type Post type name.
 * @return void
 */
function bbp_admin_repair_clean_post_meta_cache( $post_type = '' ) {
	$bbp_db   = bbp_db();
	$query    = $bbp_db->prepare( "SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s", $post_type );
	$post_ids = bbp_parse_id_list( $bbp_db->get_col( $query ) );

	if ( ! empty( $post_ids ) ) {
		wp_cache_delete_multiple( $post_ids, 'post_meta' );
	}
}

/**
 * Admin repair page.
 *
 * @since 2.6.0 bbPress (r6277) Converted from bbPress 1.2
 * @since 2.6.0 bbPress (r5885) Upgraded to list-table UI
 *
 * @todo Use a real list table
 * @return void
 */
function bbp_admin_repair_page() {
	bbp_admin_tools_repair_upgrade_page( 'repair' );
}

/**
 * Recount topic replies.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8222) Added Dry Run support.
 * @since 2.7.0 bbPress (r8265) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_reply_count() {
	return bbp_admin_repair_topic_reply_count_process();
}

/**
 * Preview recounting topic replies.
 *
 * @since 2.7.0 bbPress (r8222)
 * @since 2.7.0 bbPress (r8265) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_reply_count_dry_run() {
	return bbp_admin_repair_topic_reply_count_process( true );
}

/**
 * Recount one batch of public or non-public replies per topic.
 *
 * @since 2.7.0 bbPress (r8265)
 *
 * @param bool $hidden  Whether to count non-public replies.
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired topic count, and completion flag.
 */
function bbp_admin_repair_topic_reply_count_batch( $hidden = false, $dry_run = false ) {
	$bbp_db  = bbp_db();
	$tool_id = $hidden ? 'bbp-topic-hidden-replies' : 'bbp-topic-replies';
	$key     = $hidden ? '_bbp_reply_count_hidden' : '_bbp_reply_count';
	$batch   = bbp_admin_repair_tool_batch_status( array( 'repaired' => 0 ) );
	$state   = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_tool_is_valid_checkpoint', array(), $dry_run ) ) {
		return $batch;
	}

	$tpt = bbp_get_topic_post_type();
	$rpt = bbp_get_reply_post_type();
	if ( false === $state ) {
		$upper_id = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(ID) FROM {$bbp_db->posts} WHERE post_type = %s", $tpt ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => $upper_id
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
			return $batch;
		}
	}

	// Preserve SQL status comparison, including the historical empty-list case
	$topic_statuses = $hidden ? array( '' ) : bbp_get_public_topic_statuses();
	$reply_statuses = $hidden ? bbp_get_non_public_reply_statuses() : bbp_get_public_reply_statuses();
	$topic_statuses = ! empty( $topic_statuses ) ? (array) $topic_statuses : array( '' );
	$reply_statuses = ! empty( $reply_statuses ) ? (array) $reply_statuses : array( '' );
	$topic_slots    = implode( ', ', array_fill( 0, count( $topic_statuses ), '%s' ) );
	$reply_slots    = implode( ', ', array_fill( 0, count( $reply_statuses ), '%s' ) );
	$size           = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state  = bbp_admin_repair_tool_restore_preview( $state, $batch, array( 'repaired', 'batches' ) );
	$metadata       = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : null;
	do {
		$topics         = $bbp_db->get_results(
			$bbp_db->prepare(
				"SELECT ID, post_status IN ({$topic_slots}) AS is_public FROM {$bbp_db->posts}
				WHERE post_type = %s AND ID >= %d AND ID <= %d ORDER BY ID LIMIT %d",
				array_merge( $topic_statuses, array( $tpt, $state['cursor'], $state['upper_id'], $size + 1 ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $topics ) || ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}

		$work     = 0;
		$finished = 0;
		foreach ( $topics as $topic ) {
			if ( $work >= $size ) {
				break;
			}
			$topic_id = bbp_parse_int( $topic['ID'] );
			$count    = null;
			if ( $hidden || ! empty( $topic['is_public'] ) ) {
				$count = (int) $bbp_db->get_var(
					$bbp_db->prepare(
						"SELECT COUNT(*) FROM {$bbp_db->posts} WHERE post_type = %s AND post_status IN ({$reply_slots}) AND post_parent = %d",
						array_merge( array( $rpt ), $reply_statuses, array( $topic_id ) )
					)
				);
				if ( ! empty( $bbp_db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					return $batch;
				}
				// Hidden zero counts have no row; public zero counts retain one
				if ( $hidden && empty( $count ) ) {
					$count = null;
				}
			}

			$repair = bbp_admin_repair_single_metadata( 'post', $topic_id, $key, $count, $size - $work, $dry_run, $metadata );
			if ( ! empty( $repair['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, ( 2 === $repair['code'] ) ? 'metadata-read' : 'metadata-write' );
				return $batch;
			}
			$work += $repair['work'];
			if ( $repair['changed'] ) {
				bbp_admin_repair_tool_batch_add( $batch, 'repaired' );
			}
			if ( ! $repair['complete'] ) {
				$state['cursor'] = $topic_id;
				break;
			}
			$state['cursor'] = $topic_id + 1;
			++$finished;
		}

		$complete = count( $topics ) === $finished;
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, array( 'repaired', 'batches' ), array( 'metadata' => $metadata ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Recount one topic-reply batch or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8222)
 * @since 2.7.0 bbPress (r8265) Added non-public counts and resumable batching.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @param bool $hidden  Whether to count non-public replies.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_reply_count_process( $dry_run = false, $hidden = false ) {
	if ( $hidden ) {
		$no_counts = esc_html__( '0 topic hidden reply counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of pending, spammed, and trashed replies in each topic&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of pending, spammed, and trashed replies in each topic&hellip; %s', 'bbpress' );
		}
	} else {
		$no_counts = esc_html__( '0 topic reply counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of replies in each topic&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of replies in each topic&hellip; %s', 'bbpress' );
		}
	}

	$batch     = bbp_admin_repair_topic_reply_count_batch( $hidden, $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( $hidden ) {
		if ( $dry_run ) {
			/* translators: %d: Number of topics whose hidden reply counts would be repaired */
			$result = sprintf( _n( 'Hidden reply counts would be repaired in %d topic.', 'Hidden reply counts would be repaired in %d topics.', $repaired_count, 'bbpress' ), $repaired_count );
		} else {
			/* translators: %d: Number of topics whose hidden reply counts were repaired */
			$result = sprintf( _n( 'Hidden reply counts repaired in %d topic.', 'Hidden reply counts repaired in %d topics.', $repaired_count, 'bbpress' ), $repaired_count );
		}
	} elseif ( $dry_run ) {
		/* translators: %d: Number of topics whose reply counts would be repaired */
		$result = sprintf( _n( 'Reply counts would be repaired in %d topic.', 'Reply counts would be repaired in %d topics.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		/* translators: %d: Number of topics whose reply counts were repaired */
		$result = sprintf( _n( 'Reply counts repaired in %d topic.', 'Reply counts repaired in %d topics.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run, $dry_run && empty( $repaired_count ), $no_counts );
}

/**
 * Recount topic voices.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8221) Added Dry Run support.
 * @since 2.7.0 bbPress (r8281) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_voice_count() {
	return bbp_admin_repair_topic_voice_count_process();
}

/**
 * Preview recounting topic voices.
 *
 * @since 2.7.0 bbPress (r8221)
 * @since 2.7.0 bbPress (r8281) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_voice_count_dry_run() {
	return bbp_admin_repair_topic_voice_count_process( true );
}

/**
 * Validate the phase and source context of a voice-count checkpoint.
 *
 * @since 2.7.0 bbPress (r8281)
 *
 * @param mixed $state   Saved checkpoint.
 * @param array<string, mixed> $context Current post types and countable statuses.
 * @return bool Whether progress can resume.
 */
function bbp_admin_repair_topic_voice_count_is_valid_checkpoint( $state, $context ) {
	if ( ! bbp_admin_repair_tool_is_valid_checkpoint( $state, array( 'topic_upper' ) )
		|| ! bbp_admin_repair_tool_has_valid_scratch_token( $state )
		|| ! bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'engagements', 'voices', 'batches' ) ) ) {
		return false;
	}
	if ( ! isset( $state['phase'], $state['context'] ) || ( $context !== $state['context'] ) || ! in_array( $state['phase'], array( 'prepare', 'engagements', 'voices', 'cleanup' ), true ) ) {
		return false;
	}
	if ( isset( $state['_preview_state'] ) ) {
		/** @var array{data: array<string, mixed>} $preview Validated by the shared helper. */
		$preview = $state['_preview_state'];
		$data    = $preview['data'];
		if ( array_diff_key( $data, array( 'metadata' => true ) )
			|| ( isset( $data['metadata'] ) && ! is_array( $data['metadata'] ) ) ) {
			return false;
		}
	}

	return ! in_array( $state['phase'], array( 'voices', 'cleanup' ), true ) || ( $state['upper_id'] === $state['topic_upper'] );
}

/**
 * Repair engagements and voice counts within one shared work budget.
 *
 * Reconcile source relationships first, then recount topics. Each phase keeps
 * fixed bounds and saved progress so retries never clear valid relationships.
 *
 * @since 2.7.0 bbPress (r8281)
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repair counts, and progress flags.
 */
function bbp_admin_repair_topic_voice_count_batch( $dry_run = false ) {
	$bbp_db  = bbp_db();
	$tool_id = 'bbp-topic-engagements';
	$tpt     = bbp_get_topic_post_type();
	$context = array( $tpt, bbp_get_reply_post_type(), array_values( (array) bbp_get_public_topic_statuses() ), array_values( (array) bbp_get_public_reply_statuses() ) );
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'engagements' => 0,
			'voices'      => 0,
		)
	);
	$state   = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_topic_voice_count_is_valid_checkpoint', $context, $dry_run ) ) {
		return $batch;
	}

	if ( false === $state ) {
		$upper_id = (int) $bbp_db->get_var( "SELECT MAX(meta_id) FROM {$bbp_db->postmeta} WHERE meta_key IN ('_bbp_topic_id', '_bbp_engagement')" );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$topic_upper = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(ID) FROM {$bbp_db->posts} WHERE post_type = %s", $tpt ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'phase'       => $dry_run && bbp_admin_repair_tool_is_async_dry_run() ? 'prepare' : 'engagements',
			'cursor'      => 0,
			'upper_id'    => $upper_id,
			'topic_upper' => $topic_upper,
			'context'     => $context,
			'token'       => bbp_admin_repair_tool_new_token(),
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
			return $batch;
		}
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$fields        = array( 'engagements', 'voices', 'batches' );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$planned       = array();
	$topics        = array();
	$metadata      = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : null;
	do {
		/** @var array{phase: string, cursor: int, upper_id: int, topic_upper: int, token: string} $state Validated checkpoint. */
		$work   = 0;
		$source = bbp_admin_repair_get_engagements_query( $context[2], $context[3] );
		if ( null === $source ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		if ( 'prepare' === $state['phase'] ) {
			list( $success, $cleanup_work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( $complete ) {
				$state['phase'] = 'engagements';
			}
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
				return $batch;
			}
			continue;
		}
		if ( 'cleanup' === $state['phase'] ) {
			list( $success, $cleanup_work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, $fields ) ) {
				return $batch;
			}
			continue;
		}
		if ( 'engagements' === $state['phase'] ) {
			$rows = $bbp_db->get_results(
				$bbp_db->prepare(
					"SELECT postmeta.meta_id, postmeta.post_id, postmeta.meta_value, (postmeta.meta_key = '_bbp_topic_id') AS is_source
					FROM {$bbp_db->postmeta} AS postmeta
					WHERE postmeta.meta_id > %d AND postmeta.meta_id <= %d
						AND (postmeta.meta_key = '_bbp_topic_id' OR (postmeta.meta_key = '_bbp_engagement'
							AND EXISTS (SELECT 1 FROM {$bbp_db->posts} AS topics WHERE topics.ID = postmeta.post_id AND topics.post_type = %s)))
					ORDER BY postmeta.meta_id LIMIT %d",
					$state['cursor'],
					$state['upper_id'],
					$tpt,
					$size + 1
				)
			);
			if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			$has_more = count( $rows ) > $size;
			$rows     = array_slice( $rows, 0, $size );
			$claim    = $dry_run && bbp_admin_repair_tool_is_async_dry_run()
				? static function ( $topic_id, $user_id ) use ( $tool_id, $state ) {
					return bbp_admin_repair_tool_scratch_claim( $tool_id, $state['token'], 'relationships', array( $topic_id, $user_id ) );
				}
				: null;
			$repair   = bbp_admin_repair_engagement_rows( $rows, $source, $dry_run, $planned, $claim );
			if ( ! empty( $repair['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, $repair['error'] );
				return $batch;
			}
			if ( $dry_run && bbp_admin_repair_tool_is_async_dry_run() ) {
				foreach ( array_keys( $repair['topics'] ) as $topic_id ) {
					list( $saved, $first ) = bbp_admin_repair_tool_scratch_claim( $tool_id, $state['token'], 'topics', $topic_id );
					if ( ! $saved ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
						return $batch;
					}
					bbp_admin_repair_tool_batch_add( $batch, 'engagements', (int) $first );
				}
			} else {
				$topics += $repair['topics'];
				$batch['engagements'] = count( $topics );
			}
			$work                 = count( $rows );
			if ( ! empty( $rows ) ) {
				$state['cursor'] = $repair['cursor'];
			}
			if ( ! $has_more ) {
				$state['phase']    = 'voices';
				$state['cursor']   = 0;
				$state['upper_id'] = $state['topic_upper'];
			}
		}
		if ( ( 'voices' === $state['phase'] ) && ( $work < $size ) ) {
			$remaining = $size - $work;
			$ids       = $bbp_db->get_col( $bbp_db->prepare( "SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s AND ID >= %d AND ID <= %d ORDER BY ID LIMIT %d", $tpt, $state['cursor'], $state['upper_id'], $remaining + 1 ) );
			if ( ! empty( $bbp_db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			$has_more = count( $ids ) > $remaining;
			$ids      = array_slice( $ids, 0, $remaining );
			$counts   = array();
			if ( ! empty( $ids ) ) {
				$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
				$rows  = $bbp_db->get_results(
					'SELECT relations.post_id, COUNT(DISTINCT relations.user_id) AS voice_count FROM (' .
					$source . $bbp_db->prepare( " AND topics.ID IN ({$slots})", $ids ) .
					') AS relations GROUP BY relations.post_id'
				);
				if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					return $batch;
				}
				$counts = wp_list_pluck( $rows, 'voice_count', 'post_id' );
			}
			$finished = 0;
			$verified = array();
			foreach ( $ids as $id ) {
				if ( $work >= $size ) {
					break;
				}
				$id    = (int) $id;
				$count = isset( $counts[ $id ] ) ? bbp_parse_int( $counts[ $id ] ) : 0;
				$value  = $count ? $count : null;
				$repair = bbp_admin_repair_single_metadata( 'post', $id, '_bbp_voice_count', $value, $size - $work, $dry_run, $metadata );
				if ( ! empty( $repair['code'] ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, ( 2 === $repair['code'] ) ? 'metadata-read' : 'metadata-write' );
					return $batch;
				}
				$work += $repair['work'];
				if ( $repair['changed'] ) {
					bbp_admin_repair_tool_batch_add( $batch, 'voices' );
				}
				if ( ! $repair['complete'] ) {
					$state['cursor'] = $id;
					break;
				}
				$verified[ $id ] = $value;
				$state['cursor'] = $id + 1;
				++$finished;
			}
			if ( ! $dry_run ) {
				$mismatches = bbp_admin_repair_metadata_mismatches( 'post', '_bbp_voice_count', $verified );
				if ( false === $mismatches || ! empty( $mismatches ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, false === $mismatches ? 'metadata-read' : 'verify' );
					return $batch;
				}
			}
			$batch['complete'] = ! $has_more && ( count( $ids ) === $finished );
			if ( $batch['complete'] && $dry_run && bbp_admin_repair_tool_is_async_dry_run() ) {
				$state['phase']    = 'cleanup';
				$state['cursor']   = $state['upper_id'];
				$batch['complete'] = false;
			}
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save(
			$tool_id,
			$state,
			$batch,
			$batch['complete'],
			$dry_run,
			$fields,
			array(
				'metadata' => $metadata,
			)
		) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Recount or preview topic voices.
 *
 * @since 2.7.0 bbPress (r8221)
 * @since 2.7.0 bbPress (r8281) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_voice_count_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking the number of voices in each topic&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the counting process */
		$statement = esc_html__( 'Counting the number of voices in each topic&hellip; %s', 'bbpress' );
	}
	$batch     = bbp_admin_repair_topic_voice_count_batch( $dry_run );

	$engagements_count = bbp_admin_repair_tool_batch_count( $batch, 'engagements' );
	$voices_count      = bbp_admin_repair_tool_batch_count( $batch, 'voices' );
	if ( $dry_run ) {
		/* translators: %d: Number of topics whose engagements would be repaired */
		$engagements = sprintf( _n( 'Engagements would be repaired in %d topic.', 'Engagements would be repaired in %d topics.', $engagements_count, 'bbpress' ), $engagements_count );
		/* translators: %d: Number of topics whose voice counts would be repaired */
		$voices = sprintf( _n( 'Voice counts would be repaired in %d topic.', 'Voice counts would be repaired in %d topics.', $voices_count, 'bbpress' ), $voices_count );
	} else {
		/* translators: %d: Number of topics whose engagements were repaired */
		$engagements = sprintf( _n( 'Engagements repaired in %d topic.', 'Engagements repaired in %d topics.', $engagements_count, 'bbpress' ), $engagements_count );
		/* translators: %d: Number of topics whose voice counts were repaired */
		$voices = sprintf( _n( 'Voice counts repaired in %d topic.', 'Voice counts repaired in %d topics.', $voices_count, 'bbpress' ), $voices_count );
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$engagements . "\n" . $voices,
		$dry_run,
		$dry_run && ! $engagements_count && ! $voices_count,
		esc_html__( '0 topic engagements or voice counts to repair.', 'bbpress' )
	);
}

/**
 * Recount non-public replies per topic (pending/spammed/trashed).
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8223) Added Dry Run support.
 * @since 2.7.0 bbPress (r8265) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_hidden_reply_count() {
	return bbp_admin_repair_topic_hidden_reply_count_process();
}

/**
 * Preview recounting non-public replies per topic.
 *
 * @since 2.7.0 bbPress (r8223)
 * @since 2.7.0 bbPress (r8265) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_hidden_reply_count_dry_run() {
	return bbp_admin_repair_topic_hidden_reply_count_process( true );
}

/**
 * Recount or preview non-public replies per topic.
 *
 * @since 2.7.0 bbPress (r8223)
 * @since 2.7.0 bbPress (r8265) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_hidden_reply_count_process( $dry_run = false ) {
	return bbp_admin_repair_topic_reply_count_process( $dry_run, true );
}

/**
 * Recount one bounded batch of forum topics or replies.
 *
 * @since 2.7.0 bbPress (r8284)
 *
 * @param string $type    Count type: topics, replies, or hidden-replies.
 * @param bool   $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired forum count, and progress flags.
 */
function bbp_admin_repair_forum_count_batch( $type = 'topics', $dry_run = false ) {
	$worker = new BBP_Admin_Forum_Counts( $type, $dry_run );
	return $worker->run();
}

/**
 * Format a shared forum recount batch result.
 *
 * @since 2.7.0 bbPress (r8284)
 *
 * @param string $type    Count type.
 * @param bool   $dry_run Whether to preview without writes.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_count_process( $type = 'topics', $dry_run = false ) {
	if ( 'topics' === $type ) {
		$none = esc_html__( '0 forum topic counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of topics in each forum&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of topics in each forum&hellip; %s', 'bbpress' );
		}
	} elseif ( 'hidden-replies' === $type ) {
		$none = esc_html__( '0 forum hidden reply counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of pending, spammed, and trashed replies in each forum&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of pending, spammed, and trashed replies in each forum&hellip; %s', 'bbpress' );
		}
	} else {
		$none = esc_html__( '0 forum reply counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of replies in each forum&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of replies in each forum&hellip; %s', 'bbpress' );
		}
	}
	$batch     = bbp_admin_repair_forum_count_batch( $type, $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( 'topics' === $type ) {
		$result = $dry_run
			/* translators: %d: Number of forums whose topic counts would be repaired */
			? sprintf( _n( 'Topic counts would be repaired in %d forum.', 'Topic counts would be repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of forums whose topic counts were repaired */
			: sprintf( _n( 'Topic counts repaired in %d forum.', 'Topic counts repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count );
	} elseif ( 'hidden-replies' === $type ) {
		$result = $dry_run
			/* translators: %d: Number of forums whose hidden reply counts would be repaired */
			? sprintf( _n( 'Hidden reply counts would be repaired in %d forum.', 'Hidden reply counts would be repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of forums whose hidden reply counts were repaired */
			: sprintf( _n( 'Hidden reply counts repaired in %d forum.', 'Hidden reply counts repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		$result = $dry_run
			/* translators: %d: Number of forums whose reply counts would be repaired */
			? sprintf( _n( 'Reply counts would be repaired in %d forum.', 'Reply counts would be repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of forums whose reply counts were repaired */
			: sprintf( _n( 'Reply counts repaired in %d forum.', 'Reply counts repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run, ! $repaired_count && ( $dry_run || $batch['initial'] ), $none );
}

/**
 * Recount forum topics.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8242) Added Dry Run support.
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_topic_count() {
	return bbp_admin_repair_forum_topic_count_process();
}

/**
 * Preview recounting forum topics.
 *
 * @since 2.7.0 bbPress (r8242)
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_topic_count_dry_run() {
	return bbp_admin_repair_forum_topic_count_process( true );
}

/**
 * Repair or preview repairing forum topic counts.
 *
 * @since 2.7.0 bbPress (r8242)
 * @since 2.7.0 bbPress (r8284) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview the repair without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_topic_count_process( $dry_run = false ) {
	return bbp_admin_repair_forum_count_process( 'topics', $dry_run );
}

/**
 * Recount forum subforums.
 *
 * @since 2.7.0 bbPress (r7971)
 * @since 2.7.0 bbPress (r8243) Added Dry Run support.
 * @since 2.7.0 bbPress (r8274) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_subforum_count() {
	return bbp_admin_repair_forum_subforum_count_process();
}

/**
 * Preview recounting forum subforums.
 *
 * @since 2.7.0 bbPress (r8243)
 * @since 2.7.0 bbPress (r8274) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_subforum_count_dry_run() {
	return bbp_admin_repair_forum_subforum_count_process( true );
}

/**
 * Read direct countable child-forum counts without populating caches.
 *
 * @since 2.7.0 bbPress (r8274)
 *
 * @param list<int|string|null>|null $forum_ids Optional IDs to inspect, or null for all.
 * @return array{code:3}|array{code:0, counts:array<int, int>} Status code and expected counts indexed by forum ID.
 */
function bbp_admin_repair_forum_subforum_counts( $forum_ids = null ) {
	$bbp_db    = bbp_db();
	$fpt       = bbp_get_forum_post_type();
	$eligible  = array_keys( get_post_stati() );
	$countable = bbp_get_unique_array_values( bbp_get_countable_forum_statuses() );
	$statuses  = implode( ', ', array_fill( 0, count( $eligible ), '%s' ) );
	$children  = ! empty( $countable )
		? 'AND `children`.`post_status` IN (' . implode( ', ', array_fill( 0, count( $countable ), '%s' ) ) . ')'
		: 'AND 1 = 0';
	$scope     = '';
	$args      = array_merge( array( $fpt ), $countable, array( $fpt ), $eligible );
	if ( null !== $forum_ids ) {
		$forum_ids = bbp_parse_id_list( $forum_ids );
		$scope     = 'AND 1 = 0';
		if ( ! empty( $forum_ids ) ) {
			$scope = 'AND `forums`.`ID` IN (' . implode( ', ', array_fill( 0, count( $forum_ids ), '%d' ) ) . ')';
			$args  = array_merge( $args, $forum_ids );
		}
	}
	$rows = $bbp_db->get_results(
		$bbp_db->prepare(
			"SELECT `forums`.`ID`, COUNT( `children`.`ID` ) AS `subforum_count`
			FROM `{$bbp_db->posts}` AS `forums`
			LEFT JOIN `{$bbp_db->posts}` AS `children`
				ON `children`.`post_parent` = `forums`.`ID` AND `children`.`post_type` = %s
				{$children}
			WHERE `forums`.`post_type` = %s AND `forums`.`post_status` IN ({$statuses})
				{$scope}
			GROUP BY `forums`.`ID` ORDER BY `forums`.`ID`",
			$args
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
		return array( 'code' => 3 );
	}
	$counts = array();
	foreach ( $rows as $row ) {
		$counts[ bbp_parse_int( $row['ID'] ) ] = bbp_parse_int( $row['subforum_count'] );
	}
	return array(
		'code'   => 0,
		'counts' => $counts
	);
}

/**
 * Compare calculated forum subforum counts with their stored metadata.
 *
 * @since 2.7.0 bbPress (r8243)
 * @since 2.7.0 bbPress (r8274) Accepts a bounded list of forum IDs.
 *
 * @param list<int|string|null>|null $forum_ids Optional IDs to inspect, or null for all.
 * @return array{code:3|4}|array{code:0, forum_ids:list<int>, repair_count:int} Status code, forum IDs, and number of forums to repair.
 */
function bbp_admin_repair_forum_subforum_count_get_status( $forum_ids = null ) {
	$result = bbp_admin_repair_forum_subforum_counts( $forum_ids );
	if ( ! empty( $result['code'] ) ) {
		return $result;
	}
	$mismatches = bbp_admin_repair_metadata_mismatches( 'post', '_bbp_forum_subforum_count', $result['counts'] );
	if ( false === $mismatches ) {
		return array( 'code' => 4 );
	}
	return array(
		'code'         => 0,
		'forum_ids'    => array_keys( $result['counts'] ),
		'repair_count' => count( $mismatches )
	);
}

/**
 * Recount one bounded batch of direct subforum counts.
 *
 * @since 2.7.0 bbPress (r8274)
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired forum count, and progress flags.
 */
function bbp_admin_repair_forum_subforum_count_batch( $dry_run = false ) {
	$bbp_db  = bbp_db();
	$tool_id = 'bbp-forum-subforums';
	$fpt     = bbp_get_forum_post_type();
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'repaired' => 0,
			'initial'  => false,
		)
	);
	$state   = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_tool_is_matching_checkpoint', array( 'post_type' => $fpt ), $dry_run ) ) {
		return $batch;
	}

	$batch['initial'] = ( false === $state );
	if ( false === $state ) {
		$upper_id = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(ID) FROM {$bbp_db->posts} WHERE post_type = %s", $fpt ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'    => 0,
			'upper_id'  => $upper_id,
			'post_type' => $fpt
		);
	}
	$eligible = array_keys( get_post_stati() );
	$slots    = implode( ', ', array_fill( 0, count( $eligible ), '%s' ) );
	$size     = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, array( 'repaired', 'initial', 'batches' ) );
	$metadata = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : null;
	do {
		$ids      = $bbp_db->get_col(
			$bbp_db->prepare(
				"SELECT ID FROM {$bbp_db->posts} WHERE post_type = %s AND post_status IN ({$slots})
				AND ID >= %d AND ID <= %d ORDER BY ID LIMIT %d",
				array_merge( array( $fpt ), $eligible, array( $state['cursor'], $state['upper_id'], $size + 1 ) )
			)
		);
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$has_more = count( $ids ) > $size;
		$ids      = array_slice( $ids, 0, $size );
		$counts   = bbp_admin_repair_forum_subforum_counts( $ids );
		if ( ! empty( $counts['code'] ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		if ( $batch['initial'] && ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
			return $batch;
		}
		$work      = 0;
		$finished  = 0;
		$completed = array();
		foreach ( $counts['counts'] as $id => $count ) {
			if ( $work >= $size ) {
				break;
			}
			$repair = bbp_admin_repair_single_metadata( 'post', $id, '_bbp_forum_subforum_count', $count, $size - $work, $dry_run, $metadata );
			if ( ! empty( $repair['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, ( 2 === $repair['code'] ) ? 'metadata-read' : 'metadata-write' );
				return $batch;
			}
			$work += $repair['work'];
			if ( $repair['changed'] ) {
				bbp_admin_repair_tool_batch_add( $batch, 'repaired' );
			}
			if ( ! $repair['complete'] ) {
				$state['cursor'] = $id;
				break;
			}
			if ( ! $dry_run && $repair['changed'] ) {
				// Preserve the count updater's return filter for completed repairs
				/** This filter is documented in src/includes/forums/functions.php. */
				apply_filters( 'bbp_update_forum_subforum_count', $count, $id );
			}
			$completed[]     = $id;
			$state['cursor'] = $id + 1;
			++$finished;
		}
		if ( ! $dry_run && ! empty( $completed ) ) {
			$status = bbp_admin_repair_forum_subforum_count_get_status( $completed );
			if ( ! empty( $status['code'] ) || ! empty( $status['repair_count'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, ! empty( $status['code'] ) ? ( ( 3 === $status['code'] ) ? 'source-read' : 'metadata-read' ) : 'verify' );
				return $batch;
			}
		}
		$complete = ! $has_more && ( count( $counts['counts'] ) === $finished );
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, array( 'repaired', 'initial', 'batches' ), array( 'metadata' => $metadata ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Repair one subforum-count batch or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8243)
 * @since 2.7.0 bbPress (r8274) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_subforum_count_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking the number of subforums in each forum&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the counting process */
		$statement = esc_html__( 'Counting the number of subforums in each forum&hellip; %s', 'bbpress' );
	}
	$batch     = bbp_admin_repair_forum_subforum_count_batch( $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( $dry_run ) {
		/* translators: %d: Number of forums whose subforum counts would be repaired */
		$result = sprintf( _n( 'Subforum counts would be repaired in %d forum.', 'Subforum counts would be repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		/* translators: %d: Number of forums whose subforum counts were repaired */
		$result = sprintf( _n( 'Subforum counts repaired in %d forum.', 'Subforum counts repaired in %d forums.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$result,
		$dry_run,
		empty( $repaired_count ) && ( $dry_run || $batch['initial'] ),
		esc_html__( '0 forum subforum counts to repair.', 'bbpress' )
	);
}

/**
 * Recount topic in each topic-tag.
 *
 * @since 2.6.0 bbPress (r6256)
 * @since 2.7.0 bbPress (r8244) Added Dry Run support.
 * @since 2.7.0 bbPress (r8267) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_tag_count() {
	return bbp_admin_repair_topic_tag_count_process();
}

/**
 * Preview recounting topics in each topic-tag.
 *
 * @since 2.7.0 bbPress (r8244)
 * @since 2.7.0 bbPress (r8267) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_tag_count_dry_run() {
	return bbp_admin_repair_topic_tag_count_process( true );
}

/**
 * Compare calculated topic-tag counts with their stored taxonomy counts.
 *
 * @since 2.7.0 bbPress (r8244)
 * @since 2.7.0 bbPress (r8267) Accepts a bounded list of term taxonomy IDs.
 *
 * @param WP_Taxonomy $taxonomy         Topic-tag taxonomy object.
 * @param array<int>|null $term_taxonomy_ids Optional IDs to inspect, or null for all.
 * @return array{code:3}|array{code:0, term_taxonomy_ids:list<int>, repair_count:int} Status code, term taxonomy IDs, and number of tags to repair.
 */
function bbp_admin_repair_topic_tag_count_get_status( $taxonomy, $term_taxonomy_ids = null ) {
	$bbp_db          = bbp_db();
	$tax_id          = $taxonomy->name;
	$object_types    = (array) $taxonomy->object_type;
	$object_statuses = bbp_get_unique_array_values( bbp_get_public_topic_statuses() );

	foreach ( $object_types as &$object_type ) {
		list( $object_type ) = explode( ':', $object_type );
	}
	unset( $object_type );

	$object_types = bbp_get_unique_array_values( array_filter( $object_types, 'post_type_exists' ) );
	$type_sql     = 'AND 1 = 0';
	$type_args    = array();

	if ( ! empty( $object_types ) && ! empty( $object_statuses ) ) {
		$status_placeholders = implode( ', ', array_fill( 0, count( $object_statuses ), '%s' ) );
		$type_placeholders   = implode( ', ', array_fill( 0, count( $object_types ), '%s' ) );
		$type_sql            = "AND `content`.`post_status` IN ( {$status_placeholders} )
			AND `content`.`post_type` IN ( {$type_placeholders} )";
		$type_args           = array_merge( $object_statuses, $object_types );
	}

	$id_sql     = '';
	$query_args = array_merge( $type_args, array( $tax_id ) );
	if ( null !== $term_taxonomy_ids ) {
		$term_taxonomy_ids = bbp_parse_id_list( $term_taxonomy_ids );
		$id_sql            = 'AND 1 = 0';
		if ( ! empty( $term_taxonomy_ids ) ) {
			$id_slots   = implode( ', ', array_fill( 0, count( $term_taxonomy_ids ), '%d' ) );
			$id_sql     = "AND `termtaxonomy`.`term_taxonomy_id` IN ({$id_slots})";
			$query_args = array_merge( $query_args, $term_taxonomy_ids );
		}
	}
	$rows       = $bbp_db->get_results(
		$bbp_db->prepare(
			"SELECT `termtaxonomy`.`term_taxonomy_id`, `termtaxonomy`.`count` AS `stored_count`, COUNT( `content`.`ID` ) AS `expected_count`
			FROM `{$bbp_db->term_taxonomy}` AS `termtaxonomy`
			INNER JOIN `{$bbp_db->terms}` AS `terms`
				ON `terms`.`term_id` = `termtaxonomy`.`term_id`
			LEFT JOIN `{$bbp_db->term_relationships}` AS `relationships`
				ON `relationships`.`term_taxonomy_id` = `termtaxonomy`.`term_taxonomy_id`
			LEFT JOIN `{$bbp_db->posts}` AS `content`
				ON `content`.`ID` = `relationships`.`object_id`
				{$type_sql}
			WHERE `termtaxonomy`.`taxonomy` = %s
				{$id_sql}
			GROUP BY `termtaxonomy`.`term_taxonomy_id`, `termtaxonomy`.`count`
			ORDER BY `termtaxonomy`.`term_taxonomy_id`",
			$query_args
		),
		ARRAY_A
	);

	if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
		return array( 'code' => 3 );
	}

	$term_taxonomy_ids = array();
	$repair_count      = 0;
	foreach ( $rows as $row ) {
		$term_taxonomy_ids[] = bbp_parse_int( $row['term_taxonomy_id'] );
		if ( bbp_parse_int( $row['stored_count'] ) !== bbp_parse_int( $row['expected_count'] ) ) {
			++$repair_count;
		}
	}

	return array(
		'code'              => 0,
		'term_taxonomy_ids' => $term_taxonomy_ids,
		'repair_count'      => $repair_count,
	);
}

/**
 * Recount one bounded batch of topic-tags.
 *
 * @since 2.7.0 bbPress (r8267)
 *
 * @param WP_Taxonomy $taxonomy Topic-tag taxonomy object.
 * @param callable $callback Configured term count callback.
 * @param bool     $dry_run  Whether to preview without writes.
 * @return array<string, mixed> Status code, tag counts, and initial/completion flags.
 */
function bbp_admin_repair_topic_tag_count_batch( $taxonomy, $callback, $dry_run = false ) {
	$bbp_db   = bbp_db();
	$tool_id  = 'bbp-topic-tags';
	$standard = ( 'bbp_update_topic_tag_count' === $callback );
	$batch    = bbp_admin_repair_tool_batch_status(
		array(
			'repaired'  => 0,
			'processed' => 0,
			'initial'   => false,
		)
	);
	$state    = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_tool_is_matching_checkpoint', array( 'taxonomy' => $taxonomy->name ), $dry_run ) ) {
		return $batch;
	}

	if ( $dry_run && ! $standard ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'callback' );
		return $batch;
	}
	$batch['initial'] = ( false === $state );
	if ( false === $state ) {
		$upper_id = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT MAX(term_taxonomy_id) FROM {$bbp_db->term_taxonomy} WHERE taxonomy = %s", $taxonomy->name ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => $upper_id,
			'taxonomy' => $taxonomy->name
		);
	}

	$size = bbp_admin_repair_tool_batch_size( $tool_id );
	bbp_admin_repair_tool_restore_preview( $state, $batch, array( 'repaired', 'processed', 'initial', 'batches' ) );
	do {
		$rows = $bbp_db->get_results(
			$bbp_db->prepare(
				"SELECT taxonomy.term_taxonomy_id, taxonomy.term_id
				FROM {$bbp_db->term_taxonomy} AS taxonomy
				INNER JOIN {$bbp_db->terms} AS terms ON terms.term_id = taxonomy.term_id
				WHERE taxonomy.taxonomy = %s AND taxonomy.term_taxonomy_id > %d AND taxonomy.term_taxonomy_id <= %d
				ORDER BY taxonomy.term_taxonomy_id LIMIT %d",
				$taxonomy->name,
				$state['cursor'],
				$state['upper_id'],
				$size + 1
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$complete = count( $rows ) <= $size;
		$rows     = array_slice( $rows, 0, $size );
		$ids      = array_map( 'bbp_parse_int', wp_list_pluck( $rows, 'term_taxonomy_id' ) );
		$term_ids = array_map( 'bbp_parse_int', wp_list_pluck( $rows, 'term_id' ) );

		if ( $standard ) {
			$status = bbp_admin_repair_topic_tag_count_get_status( $taxonomy, $ids );
			if ( ! empty( $status['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			bbp_admin_repair_tool_batch_add( $batch, 'repaired', $status['repair_count'] );
		} elseif ( ! empty( $ids ) ) {
			// Keep the existing term-query filters for custom count callbacks
			$terms = get_terms(
				array(
					'taxonomy'               => $taxonomy->name,
					'hide_empty'             => false,
					'include'                => $term_ids,
					'update_term_meta_cache' => false
				)
			);
			if ( is_wp_error( $terms ) || ! empty( $bbp_db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			$ids = array_values( array_intersect( $ids, bbp_parse_id_list( wp_list_pluck( $terms, 'term_taxonomy_id' ) ) ) );
		}
		bbp_admin_repair_tool_batch_add( $batch, 'processed', count( $ids ) );

		if ( ! $dry_run ) {
			if ( $batch['initial'] && ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
				return $batch;
			}
			if ( ! empty( $ids ) && ( ! $standard || ! empty( $batch['repaired'] ) ) ) {
				$callback_result = call_user_func( $callback, $ids, $taxonomy );
				$failed          = ( false === $callback_result ) || is_wp_error( $callback_result ) || ! empty( $bbp_db->last_error );
			} else {
				$failed = false;
			}
			if ( ! empty( $term_ids ) ) {
				clean_term_cache( $term_ids, $taxonomy->name, false );
			}
			if ( $failed ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'callback' );
				return $batch;
			}
			if ( $standard && ! empty( $batch['repaired'] ) ) {
				$status = bbp_admin_repair_topic_tag_count_get_status( $taxonomy, $ids );
				if ( ! empty( $status['code'] ) || ! empty( $status['repair_count'] ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, ! empty( $status['code'] ) ? 'source-read' : 'verify' );
					return $batch;
				}
			}
		}
		if ( ! empty( $rows ) ) {
			$state['cursor'] = bbp_parse_int( end( $rows )['term_taxonomy_id'] );
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches' );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, array( 'repaired', 'processed', 'initial', 'batches' ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Repair one topic-tag-count batch or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8244)
 * @since 2.7.0 bbPress (r8267) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview the repair without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_tag_count_process( $dry_run = false ) {
	$result   = esc_html__( 'Failed!', 'bbpress' );
	$taxonomy = get_taxonomy( bbp_get_topic_tag_tax_id() );
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking the number of topics in each topic-tag&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the counting process */
		$statement = esc_html__( 'Counting the number of topics in each topic-tag&hellip; %s', 'bbpress' );
	}

	$callback = ! empty( $taxonomy->update_count_callback ) ? $taxonomy->update_count_callback : '_update_post_term_count';
	$standard = ( 'bbp_update_topic_tag_count' === $callback );
	$code     = 0;
	if ( empty( $taxonomy ) ) {
		$code = 1;
	} elseif ( ! is_callable( $callback ) ) {
		$code = 2;
	} elseif ( $standard && empty( $taxonomy->object_type ) ) {
		$code   = 2;
		$result = esc_html__( 'The topic-tag taxonomy has no object types to count.', 'bbpress' );
	} elseif ( $dry_run && ! $standard ) {
		$code   = 2;
		$result = esc_html__( 'Dry Run is unavailable for the configured topic-tag count callback.', 'bbpress' );
	}
	if ( $code ) {
		return array(
			$code,
			sprintf( $statement, $result ),
			'success'  => false,
			'complete' => false
		);
	}

	$batch     = bbp_admin_repair_topic_tag_count_batch( $taxonomy, $callback, $dry_run );

	$processed_count = bbp_admin_repair_tool_batch_count( $batch, 'processed' );
	$repaired_count  = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( $dry_run ) {
		/* translators: %d: Number of topic-tags whose topic counts would be repaired */
		$result = sprintf( _n( 'Topic counts would be repaired in %d topic-tag.', 'Topic counts would be repaired in %d topic-tags.', $repaired_count, 'bbpress' ), $repaired_count );
	} elseif ( $standard ) {
		/* translators: %d: Number of topic-tags whose topic counts were repaired */
		$result = sprintf( _n( 'Topic counts repaired in %d topic-tag.', 'Topic counts repaired in %d topic-tags.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		/* translators: %d: Number of topic-tags passed to the configured count callback */
		$result = sprintf( _n( 'Topic counts recounted in %d topic-tag.', 'Topic counts recounted in %d topic-tags.', $processed_count, 'bbpress' ), $processed_count );
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$result,
		$dry_run,
		$standard && empty( $repaired_count ) && ( $dry_run || $batch['initial'] ),
		esc_html__( '0 topic-tag counts to repair.', 'bbpress' )
	);
}

/**
 * Recount forum replies.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8245) Added Dry Run support.
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_reply_count() {
	return bbp_admin_repair_forum_reply_count_process();
}

/**
 * Preview recounting forum replies.
 *
 * @since 2.7.0 bbPress (r8245)
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_reply_count_dry_run() {
	return bbp_admin_repair_forum_reply_count_process( true );
}

/**
 * Repair or preview repairing forum reply counts.
 *
 * @since 2.7.0 bbPress (r8245)
 * @since 2.7.0 bbPress (r8284) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview the repair without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_reply_count_process( $dry_run = false ) {
	return bbp_admin_repair_forum_count_process( 'replies', $dry_run );
}

/**
 * Recount non-public forum replies.
 *
 * @since 2.6.0 bbPress (r6933)
 * @since 2.6.0 bbPress (r6933) Rename to match the topic reply recount function
 * @since 2.7.0 bbPress (r8246) Added Dry Run support.
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_hidden_reply_count() {
	return bbp_admin_repair_forum_hidden_reply_count_process();
}

/**
 * Preview recounting non-public forum replies.
 *
 * @since 2.7.0 bbPress (r8246)
 * @since 2.7.0 bbPress (r8284) Shares resumable forum recounts.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_hidden_reply_count_dry_run() {
	return bbp_admin_repair_forum_hidden_reply_count_process( true );
}

/**
 * Repair or preview recounting non-public forum replies.
 *
 * @since 2.7.0 bbPress (r8246)
 * @since 2.7.0 bbPress (r8284) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview the repair without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_hidden_reply_count_process( $dry_run = false ) {
	return bbp_admin_repair_forum_count_process( 'hidden-replies', $dry_run );
}

/**
 * Recount one bounded batch of user post counts.
 *
 * Scan public post authors and stored counts together, including orphaned user
 * IDs. Each inspected user or metadata write consumes work. Large duplicate
 * sets resume at the same user, and failed batches can be safely repeated.
 *
 * @since 2.7.0 bbPress (r8265)
 *
 * @param string $tool_id   Repair tool ID.
 * @param string $post_type Post type to count.
 * @param array<array-key, string> $statuses Public post statuses.
 * @param string $key       Site-specific user-meta key.
 * @param bool   $dry_run   Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired user count, and completion flag.
 */
function bbp_admin_repair_user_post_count_batch( $tool_id, $post_type, $statuses, $key, $dry_run = false ) {
	$bbp_db = bbp_db();
	$batch  = bbp_admin_repair_tool_batch_status( array( 'repaired' => 0 ) );
	$state  = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_tool_is_valid_checkpoint', array(), $dry_run ) ) {
		return $batch;
	}

	// An empty status list historically matches only an empty stored status
	$statuses     = ! empty( $statuses ) ? (array) $statuses : array( '' );
	$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$source       = "FROM {$bbp_db->posts} WHERE post_type = %s AND post_status IN ({$placeholders}) AND post_author > 0";
	$source_args  = array_merge( array( $post_type ), $statuses );

	if ( false === $state ) {
		$author_id = $bbp_db->get_var( $bbp_db->prepare( "SELECT post_author {$source} ORDER BY post_author DESC LIMIT 1", $source_args ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$stored_id = $bbp_db->get_var( $bbp_db->prepare( "SELECT user_id FROM {$bbp_db->usermeta} WHERE meta_key = %s ORDER BY user_id DESC LIMIT 1", $key ) );
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => max( (int) $author_id, (int) $stored_id )
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run ) ) {
			return $batch;
		}
	}

	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, array( 'repaired', 'batches' ) );
	$metadata      = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : null;
	do {
		$user_ids = $bbp_db->get_col(
			$bbp_db->prepare(
				"(SELECT post_author AS user_id {$source} AND post_author >= %d AND post_author <= %d
				GROUP BY post_author ORDER BY post_author LIMIT %d)
				UNION
				(SELECT user_id FROM {$bbp_db->usermeta} WHERE meta_key = %s AND user_id >= %d AND user_id <= %d
				GROUP BY user_id ORDER BY user_id LIMIT %d)
				ORDER BY user_id LIMIT %d",
				array_merge( $source_args, array( $state['cursor'], $state['upper_id'], $size + 1, $key, $state['cursor'], $state['upper_id'], $size + 1, $size + 1 ) )
			)
		);
		if ( ! empty( $bbp_db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
			return $batch;
		}

		$work     = 0;
		$finished = 0;
		foreach ( $user_ids as $user_id ) {
			if ( $work >= $size ) {
				break;
			}
			$user_id = (int) $user_id;
			$count   = (int) $bbp_db->get_var( $bbp_db->prepare( "SELECT COUNT(*) {$source} AND post_author = %d", array_merge( $source_args, array( $user_id ) ) ) );
			if ( ! empty( $bbp_db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}

			$repair = bbp_admin_repair_single_metadata( 'user', $user_id, $key, $count > 0 ? $count : null, $size - $work, $dry_run, $metadata );
			if ( ! empty( $repair['code'] ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, ( 2 === $repair['code'] ) ? 'metadata-read' : 'metadata-write' );
				return $batch;
			}
			$work += $repair['work'];
			if ( $repair['changed'] ) {
				bbp_admin_repair_tool_batch_add( $batch, 'repaired' );
			}
			if ( ! $repair['complete'] ) {
				$state['cursor'] = $user_id;
				break;
			}
			$state['cursor'] = $user_id + 1;
			++$finished;
		}

		$complete = count( $user_ids ) === $finished;
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, array( 'repaired', 'batches' ), array( 'metadata' => $metadata ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Format a user topic or reply recount using the shared batch worker.
 *
 * @since 2.7.0 bbPress (r8265)
 *
 * @param string $type    Whether to recount 'topic' or 'reply' posts.
 * @param bool   $dry_run Whether to preview without writes.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_post_count_process( $type, $dry_run = false ) {
	if ( 'topic' === $type ) {
		$tool_id   = 'bbp-user-topics';
		$post_type = bbp_get_topic_post_type();
		$statuses  = bbp_get_public_topic_statuses();
		$key       = bbp_db()->prefix . '_bbp_topic_count';
		$no_counts = esc_html__( '0 user topic counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of topics each user has created&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of topics each user has created&hellip; %s', 'bbpress' );
		}
	} elseif ( 'reply' === $type ) {
		$tool_id   = 'bbp-user-replies';
		$post_type = bbp_get_reply_post_type();
		$statuses  = bbp_get_public_reply_statuses();
		$key       = bbp_db()->prefix . '_bbp_reply_count';
		$no_counts = esc_html__( '0 user reply counts to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking the number of replies each user has created&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the counting process */
			$statement = esc_html__( 'Counting the number of replies each user has created&hellip; %s', 'bbpress' );
		}
	} else {
		return array(
			1,
			esc_html__( 'Failed!', 'bbpress' ),
			'success'  => false,
			'complete' => false
		);
	}

	$batch     = bbp_admin_repair_user_post_count_batch( $tool_id, $post_type, $statuses, $key, $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( $dry_run ) {
		if ( 'topic' === $type ) {
			/* translators: %d: Number of users whose topic counts would be repaired */
			$result = sprintf( _n( 'Topic counts would be repaired for %d user.', 'Topic counts would be repaired for %d users.', $repaired_count, 'bbpress' ), $repaired_count );
		} else {
			/* translators: %d: Number of users whose reply counts would be repaired */
			$result = sprintf( _n( 'Reply counts would be repaired for %d user.', 'Reply counts would be repaired for %d users.', $repaired_count, 'bbpress' ), $repaired_count );
		}
	} elseif ( 'topic' === $type ) {
		/* translators: %d: Number of users whose topic counts were repaired */
		$result = sprintf( _n( 'Topic counts repaired for %d user.', 'Topic counts repaired for %d users.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		/* translators: %d: Number of users whose reply counts were repaired */
		$result = sprintf( _n( 'Reply counts repaired for %d user.', 'Reply counts repaired for %d users.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run, $dry_run && empty( $repaired_count ), $no_counts );
}

/**
 * Recount topics by the users.
 *
 * @since 2.1.0 bbPress (r3890)
 * @since 2.7.0 bbPress (r8224) Added Dry Run support.
 * @since 2.7.0 bbPress (r8265) Process one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_topic_count() {
	return bbp_admin_repair_user_topic_count_process();
}

/**
 * Preview recounting topics by the users.
 *
 * @since 2.7.0 bbPress (r8224)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_topic_count_dry_run() {
	return bbp_admin_repair_user_topic_count_process( true );
}

/**
 * Recount or preview topics by the users.
 *
 * @since 2.7.0 bbPress (r8224)
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_topic_count_process( $dry_run = false ) {
	return bbp_admin_repair_user_post_count_process( 'topic', $dry_run );
}

/**
 * Recount replies by the users.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8225) Added Dry Run support.
 * @since 2.7.0 bbPress (r8265) Process one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_reply_count() {
	return bbp_admin_repair_user_reply_count_process();
}

/**
 * Preview recounting replies by the users.
 *
 * @since 2.7.0 bbPress (r8225)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_reply_count_dry_run() {
	return bbp_admin_repair_user_reply_count_process( true );
}

/**
 * Recount or preview replies by the users.
 *
 * @since 2.7.0 bbPress (r8225)
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_user_reply_count_process( $dry_run = false ) {
	return bbp_admin_repair_user_post_count_process( 'reply', $dry_run );
}

/**
 * Check the saved position and context of a legacy user-list repair.
 *
 * @since 2.7.0 bbPress (r8286)
 * @since 2.7.0 bbPress (r8347) Validate shared source and preview state.
 *
 * @param mixed $state   Saved progress.
 * @param array<string, mixed> $context Current key, post type, and public statuses.
 * @return bool Whether the saved state can be resumed.
 */
function bbp_admin_repair_user_meta_is_valid_checkpoint( $state, $context ) {
	if ( ! bbp_admin_repair_tool_is_valid_user_meta_checkpoint( $state, true )
		|| ! bbp_admin_repair_tool_has_valid_scratch_token( $state )
		|| ! bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'repaired', 'batches' ), array( 'initial' ) ) ) {
		return false;
	}
	if ( ! isset( $state['phase'], $state['context'], $state['row_hash'], $state['ready'], $state['available'], $state['scratch_retry'] )
		|| ! in_array( $state['phase'], array( 'prepare', 'probe', 'repair', 'cleanup' ), true )
		|| ( $context !== $state['context'] ) || ! is_string( $state['row_hash'] )
		|| ! is_bool( $state['ready'] ) || ! is_bool( $state['available'] ) || ! is_bool( $state['scratch_retry'] ) ) {
		return false;
	}
	if ( in_array( $state['phase'], array( 'prepare', 'cleanup' ), true ) ) {
		return 0 === $state['cursor'] && 0 === $state['offset'] && '' === $state['row_hash'] && ! $state['ready'] && ! $state['scratch_retry'];
	}
	if ( '' === $state['row_hash'] ) {
		return ( 0 === $state['offset'] ) && ! $state['ready'] && ! $state['scratch_retry'];
	}
	if ( ! $state['cursor'] || ( 1 !== preg_match( '/^[a-f0-9]{32}$/D', $state['row_hash'] ) ) ) {
		return false;
	}
	return 'repair' === $state['phase'] || ! $state['ready'];
}

/**
 * Materialize one legacy user-list row's bounded scratch chunks.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @param string $tool_id    Repair tool ID.
 * @param string $token      Scratch generation token.
 * @param string $collection Source-row collection.
 * @param int    $length     Source value length in bytes.
 * @return list<int>|false Sorted unique IDs, or false on invalid scratch data.
 */
function bbp_admin_repair_user_meta_values( $tool_id, $token, $collection, $length ) {
	$ids = bbp_admin_repair_tool_scratch_chunks( $tool_id, $token, $collection, 'ids', $length );
	if ( false === $ids ) {
		return false;
	}
	$ids = bbp_parse_id_list( $ids );
	sort( $ids, SORT_NUMERIC );

	return $ids;
}

/**
 * Repair one bounded batch of legacy favorites or subscription lists.
 *
 * Probe for a surviving relationship before changing any rows, preserving the
 * historical all-empty no-op. Parse each legacy CSV value through a byte cursor
 * and keep surviving IDs in bounded scratch chunks. The final publication step
 * materializes one row because the established metadata API stores one string.
 *
 * @since 2.7.0 bbPress (r8286)
 * @since 2.7.0 bbPress (r8347) Share source and worker lifecycle helpers.
 *
 * @param string $type    Favorites, topic-subscriptions, or forum-subscriptions.
 * @param bool   $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired stored lists, and progress flags.
 */
function bbp_admin_repair_user_meta_batch( $type = 'favorites', $dry_run = false ) {
	$db     = bbp_db();
	$config = bbp_admin_get_user_relationship_config( $type );
	$batch  = bbp_admin_repair_tool_batch_status(
		array(
			'repaired' => 0,
			'initial'  => false,
			'empty'    => false,
		)
	);
	if ( false === $config ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'callback' );
		return $batch;
	}
	$tool_id = $config['repair_tool_id'];
	$forum   = 'forum' === $config['object_type'];
	$context = array(
		'key'       => $config['source_key'],
		'post_type' => $forum ? bbp_get_forum_post_type() : bbp_get_topic_post_type(),
		'statuses'  => array_values( array_unique( $forum ? bbp_get_public_forum_statuses() : bbp_get_public_topic_statuses() ) )
	);
	$key      = $context['key'];
	$statuses = $context['statuses'] ? $context['statuses'] : array( '' );
	$slots    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$args     = array_merge( array( $context['post_type'] ), $statuses );
	$source   = "SELECT ID FROM {$db->posts} WHERE post_type = %s AND post_status IN ({$slots})";
	$fields   = array( 'repaired', 'initial', 'batches' );
	$state    = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_user_meta_is_valid_checkpoint', $context, $dry_run ) ) {
		return $batch;
	}
	$batch['initial'] = false === $state;
	if ( false === $state ) {
		$upper = bbp_admin_repair_user_meta_upper_id( $key, $batch );
		if ( false === $upper ) {
			return $batch;
		}
		$live = $db->get_var( $db->prepare( $source . ' LIMIT 1', $args ) );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$has_scratch = bbp_admin_repair_tool_has_scratch( $tool_id );
		if ( null === $has_scratch ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
			return $batch;
		}
		$state = array(
			'cursor'        => 0,
			'upper_id'      => $upper,
			'offset'        => 0,
			'row_hash'      => '',
			'ready'         => false,
			'scratch_retry' => false,
			'available'     => ! empty( $live ),
			'phase'         => ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) || ! $has_scratch ? 'probe' : 'prepare',
			'token'         => bbp_admin_repair_tool_new_token(),
			'context'       => $context
		);
		if ( empty( $live ) && 'prepare' !== $state['phase'] ) {
			$batch['empty'] = true;
			bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, true, $dry_run, $fields );
			return $batch;
		}
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
			return $batch;
		}
	}
	$size = bbp_admin_repair_tool_batch_size( $tool_id );
	bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$planned        = array();
	$scratch_chunks = 0;
	do {
		/** @var array{cursor: int, upper_id: int, offset: int, row_hash: string, ready: bool, scratch_retry: bool, available: bool, phase: string, token: string} $state Validated checkpoint. */
		if ( 'prepare' === $state['phase'] || 'cleanup' === $state['phase'] ) {
			list( $success, $work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( $complete ) {
				if ( 'cleanup' === $state['phase'] || ! $state['available'] ) {
					$batch['complete'] = true;
					$batch['empty']    = ! $state['available'];
				} else {
					$state['phase'] = 'probe';
				}
			}
			bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $batch['complete'], $dry_run, $fields ) ) {
				return $batch;
			}
			continue;
		}
		$work = 0;
		while ( $work < $size && $state['cursor'] <= $state['upper_id'] ) {
			/** @var array{cursor: int, upper_id: int, offset: int, row_hash: string, ready: bool, scratch_retry: bool, available: bool, phase: string, token: string} $state Validated checkpoint. */
			$row = bbp_admin_repair_user_meta_row( $key, $state['cursor'], $state['upper_id'], $batch );
			if ( false === $row ) {
				return $batch;
			}
			if ( empty( $row ) ) {
				if ( 'probe' === $state['phase'] || ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) ) {
					$batch['complete'] = true;
					$batch['empty']    = 'probe' === $state['phase'];
				} else {
					$state['phase']         = 'cleanup';
					$state['cursor']        = $state['offset'] = 0;
					$state['row_hash']      = '';
					$state['ready']         = false;
					$state['scratch_retry'] = false;
				}
				break;
			}
			$id         = bbp_parse_int( $row->umeta_id );
			$hash       = bbp_admin_repair_user_meta_row_hash( $row, true );
			$meta_value = bbp_parse_string( $row->meta_value );
			$length     = strlen( $meta_value );
			$same   = $id === $state['cursor'] && $hash === $state['row_hash']
				&& $state['offset'] <= $length && ( ! $state['ready'] || $state['offset'] === $length );
			if ( ! $same ) {
				$resuming            = $id === $state['cursor'] && '' !== $state['row_hash'];
				$state['cursor']        = $id;
				$state['offset']        = 0;
				$state['row_hash']      = $hash;
				$state['ready']         = false;
				$state['scratch_retry'] = false;
				$batch['restarted'] = $batch['restarted'] || $resuming;
				$planned            = array();
			}
			if ( ! $state['ready'] ) {
				$chunk_start = $state['offset'];
					$parsed      = bbp_admin_repair_user_meta_canonical_id_batch( $meta_value, $chunk_start, $size - $work );
				$next        = $parsed['ids'];
				$valid = array();
				if ( ! empty( $next ) ) {
					$id_slots = implode( ', ', array_fill( 0, count( $next ), '%d' ) );
					$valid    = $db->get_col( $db->prepare( $source . " AND ID IN ({$id_slots}) ORDER BY ID", array_merge( $args, $next ) ) );
					if ( ! empty( $db->last_error ) ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
						return $batch;
					}
				}
				$work += max( 1, $parsed['work'] );
				$state['offset'] = $parsed['offset'];
				if ( 'probe' === $state['phase'] ) {
					if ( ! empty( $valid ) ) {
						$state['phase']    = 'repair';
						$state['cursor']   = $state['offset'] = 0;
						$state['row_hash'] = '';
						$state['scratch_retry'] = false;
						if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
							return $batch;
						}
					} elseif ( $parsed['complete'] ) {
						$state['cursor']   = $id + 1;
						$state['offset']   = 0;
						$state['row_hash'] = '';
						$state['scratch_retry'] = false;
					}
					continue;
				}
				if ( $parsed['work'] && ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() ) ) {
					$collection = 'user_' . md5( $id . '|' . $hash );
					$chunk = array(
						'offset' => $chunk_start,
						'next'   => $parsed['offset'],
						'ids'    => array_map( 'intval', $valid ),
					);
					if ( ! bbp_admin_repair_tool_scratch_set( $tool_id, $state['token'], $collection, $chunk_start, $chunk ) ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
						return $batch;
					}
				} elseif ( $parsed['work'] ) {
					foreach ( $valid as $valid_id ) {
						$planned[ (int) $valid_id ] = true;
					}
					++$scratch_chunks;
				}
				$state['ready'] = $parsed['complete'];
				if ( ! $state['ready'] || $work >= $size ) {
					continue;
				}
			}
			++$work;
			if ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() ) {
				$collection = 'user_' . md5( $id . '|' . $hash );
				$ids        = bbp_admin_repair_user_meta_values( $tool_id, $state['token'], $collection, $length );
			} else {
				$ids = array_keys( $planned );
				sort( $ids, SORT_NUMERIC );
			}
			if ( false === $ids ) {
				if ( bbp_admin_repair_tool_restart_scratch(
					$state,
					$batch,
					array(
						'offset' => 0,
						'ready'  => false,
					)
				) ) {
					$planned = array();
					continue;
				}
				return $batch;
			}
			$value = implode( ',', $ids );
			if ( ! $dry_run ) {
				$code = bbp_admin_repair_metadata_row( 'user', $row, $key, '' === $value ? null : $value );
				if ( $code ) {
					bbp_admin_repair_tool_batch_fail( $batch, 1 === $code ? 'metadata-read' : 'metadata-write' );
					return $batch;
				}
			}
			if ( '' === $value || $row->meta_value !== $value || $row->meta_key !== $key ) {
				bbp_admin_repair_tool_batch_add( $batch, 'repaired' );
			}
			$state['cursor']        = $id + 1;
			$state['offset']        = 0;
			$state['row_hash']      = '';
			$state['ready']         = false;
			$state['scratch_retry'] = false;
			$planned           = array();
		}
		if ( ! $batch['complete'] && 'cleanup' !== $state['phase'] ) {
			$remaining = bbp_admin_repair_user_meta_row( $key, $state['cursor'], $state['upper_id'], $batch );
			if ( false === $remaining ) {
				return $batch;
			}
			if ( empty( $remaining ) ) {
				if ( 'probe' === $state['phase'] || ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) ) {
					$batch['complete'] = true;
				} else {
					$state['phase']         = 'cleanup';
					$state['cursor']        = $state['offset'] = 0;
					$state['row_hash']      = '';
					$state['ready']         = false;
					$state['scratch_retry'] = false;
				}
			}
		}
		$batch['empty']    = $batch['empty'] || ( $batch['complete'] && ( 'probe' === $state['phase'] || ! $state['available'] ) );
		if ( $batch['complete'] && $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() && 'repair' === $state['phase'] ) {
			bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $scratch_chunks / $size ) ) );
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $batch['complete'], $dry_run, $fields ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Format one shared legacy user-list repair batch.
 *
 * @since 2.7.0 bbPress (r8286)
 *
 * @param string $type    Favorites, topic-subscriptions, or forum-subscriptions.
 * @param bool   $dry_run Whether to preview without writes.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_meta_process( $type = 'favorites', $dry_run = false ) {
	if ( 'favorites' === $type ) {
		$none = esc_html__( '0 stored favorite lists to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking unpublished topics in user favorites&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the repair process */
			$statement = esc_html__( 'Removing unpublished topics from user favorites&hellip; %s', 'bbpress' );
		}
	} elseif ( 'forum-subscriptions' === $type ) {
		$none = esc_html__( '0 stored forum subscription lists to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking trashed forums in user subscriptions&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the repair process */
			$statement = esc_html__( 'Removing trashed forums from user subscriptions&hellip; %s', 'bbpress' );
		}
	} else {
		$none = esc_html__( '0 stored topic subscription lists to repair.', 'bbpress' );
		if ( $dry_run ) {
			/* translators: %s: Status of the dry-run process */
			$statement = esc_html__( 'Checking trashed topics in user subscriptions&hellip; %s', 'bbpress' );
		} else {
			/* translators: %s: Status of the repair process */
			$statement = esc_html__( 'Removing trashed topics from user subscriptions&hellip; %s', 'bbpress' );
		}
	}
	$batch     = bbp_admin_repair_user_meta_batch( $type, $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	/** @var array{code:int, complete:bool, restarted:bool, batches:int, initial:bool, empty:bool} $batch */
	$statement = bbp_admin_repair_tool_restart_statement( $statement, $batch['restarted'], $dry_run );
	if ( $batch['code'] ) {
		return bbp_admin_repair_tool_batch_result( $batch, $statement );
	}
	if ( $batch['empty'] || ( $batch['complete'] && ! $repaired_count && ( $dry_run || $batch['initial'] ) ) ) {
		return array(
			$dry_run ? 1 : 0,
			sprintf( $statement, $dry_run ? $none : esc_html__( 'Nothing to remove!', 'bbpress' ) ),
			'complete' => true,
			'batches'  => $batch['batches'],
		);
	}
	if ( 'favorites' === $type ) {
		$result = $dry_run
			/* translators: %d: Number of stored favorite lists that would be repaired */
			? sprintf( _n( '%d stored favorite list would be repaired.', '%d stored favorite lists would be repaired.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of stored favorite lists repaired */
			: sprintf( _n( '%d stored favorite list repaired.', '%d stored favorite lists repaired.', $repaired_count, 'bbpress' ), $repaired_count );
	} elseif ( 'forum-subscriptions' === $type ) {
		$result = $dry_run
			/* translators: %d: Number of stored forum subscription lists that would be repaired */
			? sprintf( _n( '%d stored forum subscription list would be repaired.', '%d stored forum subscription lists would be repaired.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of stored forum subscription lists repaired */
			: sprintf( _n( '%d stored forum subscription list repaired.', '%d stored forum subscription lists repaired.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		$result = $dry_run
			/* translators: %d: Number of stored topic subscription lists that would be repaired */
			? sprintf( _n( '%d stored topic subscription list would be repaired.', '%d stored topic subscription lists would be repaired.', $repaired_count, 'bbpress' ), $repaired_count )
			/* translators: %d: Number of stored topic subscription lists repaired */
			: sprintf( _n( '%d stored topic subscription list repaired.', '%d stored topic subscription lists repaired.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_batch_result( $batch, $statement, $result, $dry_run );
}

/**
 * Repair user favorites.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8226) Added Dry Run support.
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_favorites() {
	return bbp_admin_repair_user_favorites_process();
}

/**
 * Preview repairing user favorites.
 *
 * @since 2.7.0 bbPress (r8226)
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_favorites_dry_run() {
	return bbp_admin_repair_user_favorites_process( true );
}

/**
 * Repair or preview user favorites.
 *
 * @since 2.7.0 bbPress (r8226)
 * @since 2.7.0 bbPress (r8286) Shares legacy user-list repair batching.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_favorites_process( $dry_run = false ) {
	return bbp_admin_repair_user_meta_process( 'favorites', $dry_run );
}

/**
 * Clean the user topic subscriptions.
 *
 * @since 2.5.0 bbPress (r5157)
 * @since 2.7.0 bbPress (r8227) Added Dry Run support.
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_topic_subscriptions() {
	return bbp_admin_repair_user_topic_subscriptions_process();
}

/**
 * Preview cleaning the user topic subscriptions.
 *
 * @since 2.7.0 bbPress (r8227)
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_topic_subscriptions_dry_run() {
	return bbp_admin_repair_user_topic_subscriptions_process( true );
}

/**
 * Clean or preview the user topic subscriptions.
 *
 * @since 2.7.0 bbPress (r8227)
 * @since 2.7.0 bbPress (r8286) Shares legacy user-list repair batching.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_topic_subscriptions_process( $dry_run = false ) {
	return bbp_admin_repair_user_meta_process( 'topic-subscriptions', $dry_run );
}

/**
 * Clean the user forum subscriptions.
 *
 * @since 2.5.0 bbPress (r5157)
 * @since 2.7.0 bbPress (r8228) Added Dry Run support.
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_forum_subscriptions() {
	return bbp_admin_repair_user_forum_subscriptions_process();
}

/**
 * Preview cleaning the user forum subscriptions.
 *
 * @since 2.7.0 bbPress (r8228)
 * @since 2.7.0 bbPress (r8286) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_forum_subscriptions_dry_run() {
	return bbp_admin_repair_user_forum_subscriptions_process( true );
}

/**
 * Clean or preview the user forum subscriptions.
 *
 * @since 2.7.0 bbPress (r8228)
 * @since 2.7.0 bbPress (r8286) Shares legacy user-list repair batching.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_user_forum_subscriptions_process( $dry_run = false ) {
	return bbp_admin_repair_user_meta_process( 'forum-subscriptions', $dry_run );
}

/**
 * This repair tool will map each user of the current site to their respective
 * forums role. By default, Admins will be Keymasters, and every other role
 * will be the default role defined in Settings > Forums (Participant).
 *
 * @since 2.2.0 bbPress (r4341)
 * @since 2.7.0 bbPress (r8229) Added Dry Run support.
 * @since 2.7.0 bbPress (r8288) Process one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Status code, feedback, and completion flag.
 */
function bbp_admin_repair_user_roles() {
	return bbp_admin_repair_user_roles_process();
}

/**
 * Preview all forum role mappings on the current site.
 *
 * @since 2.7.0 bbPress (r8229)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Status code, feedback, and completion flag.
 */
function bbp_admin_repair_user_roles_dry_run() {
	return bbp_admin_repair_user_roles_process( true );
}

/**
 * Plan and verify one forum role assignment through the existing role API.
 *
 * Keep multiple-role ordering and Blocked exclusivity consistent with Run.
 * Dry Run carries a local plan when the same user appears in another role pass.
 * One assignment is a work item; WordPress owns the capability writes it needs.
 *
 * @since 2.7.0 bbPress (r8288)
 *
 * @param int        $user_id User ID.
 * @param string     $role    Target forum role.
 * @param bool       $dry_run Whether to preview without writes.
 * @param list<string>|null $planned Earlier preview of this user's forum roles.
 * @return array{code:int, changed:int, roles:list<string>} Status, changed assignments, and planned forum roles.
 */
function bbp_admin_repair_user_role( $user_id, $role, $dry_run = false, $planned = null ) {
	$db     = bbp_db();
	$result = array(
		'code'    => 0,
		'changed' => 0,
		'roles'   => array()
	);
	if ( ! $dry_run ) {
		wp_cache_delete( $user_id, 'user_meta' );
	}
	$user = get_userdata( $user_id );
	if ( ! empty( $db->last_error ) ) {
		wp_cache_delete( $user_id, 'user_meta' );
		$result['code'] = 2;
		return $result;
	}
	if ( empty( $user ) || ! bbp_is_valid_role( $role ) ) {
		return $result;
	}
	$dynamic = array_keys( bbp_get_dynamic_roles() );
	$roles   = is_array( $planned ) ? $planned : array_values( array_intersect( $user->roles, $dynamic ) );
	$current = is_array( $planned ) ? ( empty( $roles ) ? false : reset( $roles ) ) : bbp_get_user_role( $user_id );
	$blocked = bbp_get_blocked_role();
	$changed = $current !== $role || ( $blocked === $role && array( $blocked ) !== $roles );
	if ( $blocked === $role ) {
		$roles = array( $blocked );
	} elseif ( $current !== $role ) {
		$index = array_search( $current, $roles, true );
		if ( false !== $index ) {
			unset( $roles[ $index ] );
		}
		if ( ! in_array( $role, $roles, true ) ) {
			$roles[] = $role;
		}
	}
	$result['roles'] = array_values( $roles );
	if ( ! $dry_run ) {
		// Preserve the public setter and its filter, including unchanged assignments
		bbp_set_user_role( $user_id, $role );
		wp_cache_delete( $user_id, 'user_meta' );
		if ( $changed ) {
			$key  = $db->get_blog_prefix() . 'capabilities';
			$caps = $db->get_var( $db->prepare( "SELECT meta_value FROM {$db->usermeta} WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id LIMIT 1", $user_id, $key ) );
			if ( ! empty( $db->last_error ) ) {
				$result['code'] = 2;
				return $result;
			}
			$caps = is_string( $caps ) ? maybe_unserialize( $caps ) : null;
			if ( ! is_array( $caps ) || array_values( array_intersect( array_keys( $caps ), $dynamic ) ) !== $result['roles'] ) {
				$result['code'] = 3;
				return $result;
			}
		}
	}
	$result['changed'] = (int) $changed;
	return $result;
}

/**
 * Validate a simulated set of forum roles for one user.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @param mixed $roles Simulated forum roles.
 * @return bool Whether the role plan can be resumed safely.
 * @phpstan-assert-if-true list<string> $roles
 */
function bbp_admin_repair_user_role_plan_is_valid( $roles ) {
	if ( ! is_array( $roles ) || array_values( $roles ) !== $roles ) {
		return false;
	}

	foreach ( $roles as $role ) {
		if ( ! is_string( $role ) || ! bbp_is_valid_role( $role ) ) {
			return false;
		}
	}

	return count( $roles ) === count( array_unique( $roles ) );
}

/**
 * Validate a forum-role mapping checkpoint.
 *
 * @since 2.7.0 bbPress (r8348)
 * @access private
 *
 * @param mixed $state   Saved checkpoint.
 * @param array{roles:array<array-key, mixed>, ...} $context Current role map and site context.
 * @return bool Whether the mapping checkpoint can be resumed.
 */
function bbp_admin_repair_user_roles_is_valid_checkpoint( $state, $context ) {
	$valid = bbp_admin_repair_tool_is_valid_checkpoint( $state, array( 'phase' ) )
		&& bbp_admin_repair_tool_has_valid_scratch_token( $state )
		&& isset( $state['context'] ) && $context === $state['context']
		&& isset( $state['mode'] ) && in_array( $state['mode'], array( 'prepare', 'scan', 'cleanup' ), true )
		&& $state['phase'] <= count( $context['roles'] ) + 1
		&& bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'changed', 'batches' ) );
	if ( ! $valid ) {
		return false;
	}
	if ( isset( $state['_preview_state'] ) ) {
		/** @var array{data:array<array-key, mixed>} $preview Validated by the shared helper. */
		$preview = $state['_preview_state'];
		if ( ! empty( $preview['data'] ) ) {
			return false;
		}
	}

	return ( 'cleanup' !== $state['mode'] ) || ( $state['phase'] > count( $context['roles'] ) );
}

/**
 * Map forum roles in bounded, resumable WordPress-role passes.
 *
 * Preserve WordPress-role order and roleless-user rules. Save a fixed upper user ID
 * and a cursor for each pass, so shrinking selections and retries cannot skip
 * later users. Empty passes also consume work to keep selection queries bounded.
 *
 * @since 2.7.0 bbPress (r8288)
 * @since 2.7.0 bbPress (r8348) Share the procedural worker lifecycle.
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status, changed assignments, and completion flags.
 */
function bbp_admin_repair_user_roles_batch( $dry_run = false ) {
	$db      = bbp_db();
	$tool_id = 'bbp-user-role-map';
	$batch   = bbp_admin_repair_tool_batch_status( array( 'changed' => 0 ) );
	$map     = bbp_get_user_role_map();
	if ( empty( $map ) ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'source-invalid' );
		return $batch;
	}
	$default = bbp_get_default_role();
	$blog_roles = bbp_get_blog_roles();
	if ( ! is_array( $blog_roles ) ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'source-invalid' );
		return $batch;
	}
	$roles = array();
	foreach ( array_keys( $blog_roles ) as $role ) {
		$target = isset( $map[ $role ] ) ? $map[ $role ] : $default;
		if ( is_string( $target ) && bbp_is_valid_role( $target ) ) {
			$roles[ $role ] = $target;
		}
	}
	$phase_count = count( $roles );
	$context     = array(
		'roles'     => $roles,
		'default'   => bbp_is_valid_role( $default ) ? $default : false,
		'blocked'   => bbp_get_blocked_role(),
		'cap_key'   => $db->get_blog_prefix() . 'capabilities',
		'blog_id'   => get_current_blog_id(),
		'multisite' => is_multisite()
	);
	$state       = false;
	$fields      = array( 'changed', 'batches' );
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_user_roles_is_valid_checkpoint', $context, $dry_run ) ) {
		return $batch;
	}
	if ( false === $state ) {
		$upper = (int) $db->get_var( "SELECT MAX(ID) FROM {$db->users}" );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => $upper,
			'phase'    => 0,
			'mode'     => $dry_run && bbp_admin_repair_tool_is_async_dry_run() ? 'prepare' : 'scan',
			'context'  => $context,
			'token'    => bbp_admin_repair_tool_new_token(),
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
			return $batch;
		}
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$planned = array();
	$keys    = array_keys( $roles );
	do {
		/** @var array{cursor: int, upper_id: int, phase: int, mode: string, token: string} $state Validated checkpoint. */
		$work    = 0;
		if ( 'prepare' === $state['mode'] ) {
			list( $success, $cleanup_work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( $complete ) {
				$state['mode'] = 'scan';
			}
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
				return $batch;
			}
			continue;
		}
		if ( 'cleanup' === $state['mode'] ) {
			list( $success, $cleanup_work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, $fields ) ) {
				return $batch;
			}
			continue;
		}
		while ( $work < $size && $state['phase'] <= $phase_count ) {
			if ( isset( $keys[ $state['phase'] ] ) ) {
				$role   = $keys[ $state['phase'] ];
				$target = $roles[ $role ];
				$args   = array( 'role' => $role );
			} else {
				if ( ! $context['default'] ) {
					++$state['phase'];
					break;
				}
				$target = $context['default'];
				$args   = array( 'meta_key' => $context['cap_key'] );
				if ( $context['multisite'] ) {
					$args['meta_value'] = 'a:0:{}';
				} else {
					$args['meta_compare'] = 'NOT EXISTS';
				}
			}
			$remaining = $size - $work;
			$matched   = 0;
			$ids       = bbp_admin_repair_get_users_batch( $args, $state['cursor'], $state['upper_id'], $remaining, $matched );
			if ( false === $ids ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			$more = $matched > $remaining;
			$ids  = array_slice( $ids, 0, $remaining );
			if ( empty( $ids ) ) {
				++$work;
			}
			foreach ( $ids as $user_id ) {
				$previous = null;
				if ( $dry_run && bbp_admin_repair_tool_is_async_dry_run() ) {
					list( $read, $exists, $previous ) = bbp_admin_repair_tool_scratch_get( $tool_id, $state['token'], 'roles', $user_id );
					if ( ! $read ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
						return $batch;
					}
					if ( ! $exists || ! bbp_admin_repair_user_role_plan_is_valid( $previous ) ) {
						$previous = null;
					}
				} elseif ( $dry_run && isset( $planned[ $user_id ] ) ) {
					$previous = $planned[ $user_id ];
				}
				$result   = bbp_admin_repair_user_role( $user_id, $target, $dry_run, $previous );
				if ( $result['code'] ) {
					bbp_admin_repair_tool_batch_fail( $batch, 2 === $result['code'] ? 'metadata-read' : 'verify' );
					return $batch;
				}
				if ( $dry_run && bbp_admin_repair_tool_is_async_dry_run() ) {
					if ( ! bbp_admin_repair_tool_scratch_set( $tool_id, $state['token'], 'roles', $user_id, $result['roles'] ) ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
						return $batch;
					}
				} elseif ( $dry_run ) {
					$planned[ $user_id ] = $result['roles'];
				}
				bbp_admin_repair_tool_batch_add( $batch, 'changed', $result['changed'] );
				$state['cursor']   = $user_id;
				++$work;
			}
			// Repeated metadata matches consume work without hiding the lookahead
			$work += max( 0, min( $matched, $remaining ) - count( $ids ) );
			if ( ! $more ) {
				++$state['phase'];
				$state['cursor'] = 0;
			}
		}
		$complete = $state['phase'] > $phase_count;
		if ( $complete && $dry_run && bbp_admin_repair_tool_is_async_dry_run() ) {
			$state['mode'] = 'cleanup';
			$complete      = false;
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, $fields ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Map or preview mapping each user to their respective forum role.
 *
 * @since 2.7.0 bbPress (r8229)
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Status code, feedback, and completion flag.
 */
function bbp_admin_repair_user_roles_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking forum role mappings for each user on this site&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Remapping forum role for each user on this site&hellip; %s', 'bbpress' );
	}
	$batch     = bbp_admin_repair_user_roles_batch( $dry_run );
	$total = bbp_admin_repair_tool_batch_count( $batch, 'changed' );
	if ( $dry_run ) {
		/* translators: %s: Number of forum role assignments that would change */
		$result = sprintf( _n( '%s forum role assignment would be repaired.', '%s forum role assignments would be repaired.', $total, 'bbpress' ), bbp_number_format( $total ) );
	} else {
		/* translators: %s: Number of repaired forum role assignments */
		$result = sprintf( _n( '%s forum role assignment repaired.', '%s forum role assignments repaired.', $total, 'bbpress' ), bbp_number_format( $total ) );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run, $dry_run && ! $total, $result );
}

/**
 * Repair the last post in every topic and forum.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8241) Added Dry Run support.
 * @since 2.7.0 bbPress (r8299) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_freshness() {
	return bbp_admin_repair_freshness_process();
}

/**
 * Preview repairing the last post in every topic and forum.
 *
 * @since 2.7.0 bbPress (r8241)
 * @since 2.7.0 bbPress (r8299) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_freshness_dry_run() {
	return bbp_admin_repair_freshness_process( true );
}

/**
 * Repair one activity batch or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8299)
 *
 * @param bool $dry_run Whether to preview without updating metadata or progress.
 * @return array<string, mixed> Status, totals, and progress flags.
 */
function bbp_admin_repair_freshness_batch( $dry_run = false ) {
	$repair = new BBP_Admin_Forum_Freshness( $dry_run );
	return $repair->run();
}

/**
 * Repair or preview repairing the last post in every topic and forum.
 *
 * @since 2.7.0 bbPress (r8241)
 *
 * @param bool $dry_run Whether to preview the rebuild without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_freshness_process( $dry_run = false ) {
	$statement = $dry_run
		/* translators: %s: Repair result */
		? esc_html__( 'Checking latest post in every topic and forum&hellip; %s', 'bbpress' )
		/* translators: %s: Repair result */
		: esc_html__( 'Recomputing latest post in every topic and forum&hellip; %s', 'bbpress' );
	$batch     = bbp_admin_repair_freshness_batch( $dry_run );

	$forums_count = bbp_admin_repair_tool_batch_count( $batch, 'forums' );
	$stale_count  = bbp_admin_repair_tool_batch_count( $batch, 'stale' );
	$topics_count = bbp_admin_repair_tool_batch_count( $batch, 'topics' );
	if ( $dry_run ) {
		/* translators: %s: Number of topics */
		$topics = sprintf( esc_html( _n( '%s topic would be recalculated.', '%s topics would be recalculated.', $topics_count, 'bbpress' ) ), bbp_number_format( $topics_count ) );
		/* translators: %s: Number of forums */
		$forums = sprintf( esc_html( _n( '%s forum would be recalculated.', '%s forums would be recalculated.', $forums_count, 'bbpress' ) ), bbp_number_format( $forums_count ) );
		/* translators: %s: Number of orphaned freshness rows */
		$stale = sprintf( esc_html( _n( '%s orphaned freshness row would be removed.', '%s orphaned freshness rows would be removed.', $stale_count, 'bbpress' ) ), bbp_number_format( $stale_count ) );
	} else {
		/* translators: %s: Number of topics */
		$topics = sprintf( esc_html( _n( '%s topic recalculated.', '%s topics recalculated.', $topics_count, 'bbpress' ) ), bbp_number_format( $topics_count ) );
		/* translators: %s: Number of forums */
		$forums = sprintf( esc_html( _n( '%s forum recalculated.', '%s forums recalculated.', $forums_count, 'bbpress' ) ), bbp_number_format( $forums_count ) );
		/* translators: %s: Number of orphaned freshness rows */
		$stale = sprintf( esc_html( _n( '%s orphaned freshness row removed.', '%s orphaned freshness rows removed.', $stale_count, 'bbpress' ) ), bbp_number_format( $stale_count ) );
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$topics . "\n" . $forums . "\n" . $stale,
		$dry_run,
		$batch['initial'] && ! $topics_count && ! $forums_count && ! $stale_count,
		esc_html__( '0 topic or forum freshness records to recalculate.', 'bbpress' )
	);
}

/**
 * Repair sticky topic assignments to their actual parent forums.
 *
 * @since 2.3.0 bbPress (r4695)
 * @since 2.7.0 bbPress (r8219) Added Dry Run support.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_sticky() {
	return bbp_admin_repair_sticky_process();
}

/**
 * Preview the repair of sticky topic assignments.
 *
 * @since 2.7.0 bbPress (r8219)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_sticky_dry_run() {
	return bbp_admin_repair_sticky_process( true );
}

/**
 * Validate a sticky-list checkpoint before resuming it.
 *
 * @since 2.7.0 bbPress (r8303)
 * @since 2.7.0 bbPress (r8348) Validate aggregate preview state.
 *
 * @param mixed $state   Saved checkpoint.
 * @param array<string, mixed> $context Current post type and super-sticky configuration.
 * @return bool
 */
function bbp_admin_repair_sticky_is_valid_checkpoint( $state, $context ) {
	if ( ! bbp_admin_repair_tool_is_valid_checkpoint( $state, array( 'current', 'offset', 'length', 'changed' ) )
		|| ! bbp_admin_repair_tool_has_valid_scratch_token( $state )
		|| ! isset( $state['context'], $state['source_hash'], $state['phase'], $state['ready'], $state['scratch_retry'] )
		|| $state['context'] !== $context || ! is_string( $state['source_hash'] )
		|| ! in_array( $state['phase'], array( 'prepare', 'scan', 'cleanup' ), true ) || ! is_bool( $state['ready'] ) || ! is_bool( $state['scratch_retry'] )
		|| ! bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'repaired', 'batches' ), array( 'initial' ), array( 'metadata' ) )
		|| $state['changed'] > $state['offset'] || $state['offset'] > $state['length']
		|| ( $state['current'] && $state['ready'] && $state['offset'] !== $state['length'] )
		|| ( $state['current'] && ! $state['ready'] && $state['offset'] === $state['length'] )
		|| $state['current'] > $state['upper_id'] ) {
		return false;
	}
	if ( 'scan' !== $state['phase'] ) {
		return 0 === $state['current'] && 0 === $state['length'] && 0 === $state['offset'] && 0 === $state['changed'] && '' === $state['source_hash'] && ! $state['ready'] && ! $state['scratch_retry'];
	}
	return $state['current'] ? $state['current'] > $state['cursor'] && 32 === strlen( $state['source_hash'] )
		: 0 === $state['length'] && 0 === $state['offset'] && 0 === $state['changed'] && '' === $state['source_hash'] && ! $state['ready'] && ! $state['scratch_retry'];
}

/**
 * Materialize one forum's bounded sticky-list chunks for final publication.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @param string $tool_id    Repair tool ID.
 * @param string $token      Scratch generation token.
 * @param string $collection Forum source collection.
 * @param int    $length     Number of source assignments.
 * @return list<mixed>|false Ordered surviving assignments, or false on invalid data.
 */
function bbp_admin_repair_sticky_values( $tool_id, $token, $collection, $length ) {
	return bbp_admin_repair_tool_scratch_chunks( $tool_id, $token, $collection, 'items', $length );
}

/**
 * Repair a bounded selection of sticky assignments and metadata rows.
 *
 * Keep surviving assignments in bounded scratch chunks rather than the main
 * checkpoint. A changed source list starts a new collection, and verified
 * writes can safely be replayed. Serialized lists must be read as a unit, but
 * topic checks and duplicate-row cleanup share the request's work budget.
 *
 * @since 2.7.0 bbPress (r8303)
 * @since 2.7.0 bbPress (r8348) Share the procedural worker lifecycle.
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repaired assignments, and progress flags.
 */
function bbp_admin_repair_sticky_batch( $dry_run = false ) {
	$db      = bbp_db();
	$tool_id = 'bbp-sync-all-topics-sticky';
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'repaired' => 0,
			'initial'  => false,
		)
	);
	list( $read, $super ) = bbp_admin_repair_get_option( '_bbp_super_sticky_topics', array() );
	if ( ! $read ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
		return $batch;
	}
	/** This filter is documented in src/includes/topics/functions.php. */
	$super   = (array) apply_filters( 'bbp_get_super_stickies', is_array( $super ) ? bbp_parse_id_list( $super ) : array() );
	$context = array(
		'forum' => bbp_get_forum_post_type(),
		'super' => md5( serialize( $super ) )
	);
	$state  = false;
	$fields = array( 'repaired', 'initial', 'batches' );
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_sticky_is_valid_checkpoint', $context, $dry_run ) ) {
		return $batch;
	}
	$batch['initial'] = false === $state;
	$reset = array(
		'current'       => 0,
		'length'        => 0,
		'offset'        => 0,
		'changed'       => 0,
		'source_hash'   => '',
		'ready'         => false,
		'scratch_retry' => false,
	);
	if ( false === $state ) {
		$upper = (int) $db->get_var( "SELECT MAX(ID) FROM {$db->posts}" );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$has_scratch = bbp_admin_repair_tool_has_scratch( $tool_id );
		if ( null === $has_scratch ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
			return $batch;
		}
		$state = array_merge(
			$reset,
			array(
				'cursor'   => 0,
				'upper_id' => $upper,
				'context'  => $context,
				'phase'    => ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) || ! $has_scratch ? 'scan' : 'prepare',
				'token'    => bbp_admin_repair_tool_new_token()
			)
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields, array( 'metadata' => array() ) ) ) {
			return $batch;
		}
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$metadata      = isset( $preview_state['metadata'] ) ? $preview_state['metadata'] : array();
	$kept          = array();
	$scratch_chunks = 0;
	do {
		if ( 'prepare' === $state['phase'] || 'cleanup' === $state['phase'] ) {
			list( $success, $work, $complete ) = bbp_admin_repair_tool_cleanup_scratch( $tool_id, $size );
			if ( ! $success ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
				return $batch;
			}
			if ( $complete ) {
				if ( 'cleanup' === $state['phase'] ) {
					$batch['complete'] = true;
				} else {
					$state['phase'] = 'scan';
				}
			}
			bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
			if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $batch['complete'], $dry_run, $fields, array( 'metadata' => $metadata ) ) ) {
				return $batch;
			}
			continue;
		}
		$work = 0;
		while ( $work < $size ) {
			/** @var array{cursor: int, upper_id: int, current: int, length: int, offset: int, changed: int, source_hash: string, ready: bool, scratch_retry: bool, phase: string, token: string, context: array<string, mixed>} $state */
			$id = $state['current'];
			if ( ! $id ) {
				$id = (int) $db->get_var( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_type = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT 1", $context['forum'], $state['cursor'], $state['upper_id'] ) );
				if ( ! empty( $db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					break;
				}
				if ( ! $id ) {
					if ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) {
						$batch['complete'] = true;
					} else {
						$state['phase'] = 'cleanup';
					}
					break;
				}
			}
			$live = $db->get_var( $db->prepare( "SELECT ID FROM {$db->posts} WHERE ID = %d AND post_type = %s", $id, $context['forum'] ) );
			if ( ! empty( $db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				break;
			}
			wp_cache_delete( $id, 'post_meta' );
			$stickies = $live ? get_post_meta( $id, '_bbp_sticky_topics', true ) : array();
			if ( ! empty( $db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
				break;
			}
			$hash         = md5( serialize( $stickies ) );
			$collection   = $state['current'] ? 'sticky_' . md5( $state['current'] . '|' . $state['source_hash'] ) : '';
			$materialized = $state['ready'] && $collection && ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() );
			$expected     = $materialized
				? bbp_admin_repair_sticky_values( $tool_id, $state['token'], $collection, $state['length'] )
				: $kept;
			if ( false === $expected ) {
				if ( bbp_admin_repair_tool_restart_scratch(
					$state,
					$batch,
					array(
						'offset'  => 0,
						'changed' => 0,
						'ready'   => false,
					)
				) ) {
					++$work;
					continue;
				}
				break;
			}
			$expected = $expected ? array_values( $expected ) : '';
			$length   = is_array( $stickies ) ? count( $stickies ) : ( empty( $stickies ) ? 0 : 1 );
			$same     = $id === $state['current'] && ( ( $hash === $state['source_hash'] && $length === $state['length'] ) || ( $state['ready'] && $stickies === $expected ) );
			if ( ! $same ) {
				$batch['restarted'] = $batch['restarted'] || (bool) $state['current'];
				$kept = array();
				$state = array_merge(
					$state,
					$reset,
					array(
						'current'     => $id,
						'length'      => $length,
						'source_hash' => $hash
					)
				);
				$collection   = 'sticky_' . md5( $id . '|' . $hash );
				$materialized = false;
			}
			if ( ! $live || ( ! $state['ready'] && empty( $stickies ) ) ) {
				$state           = array_merge( $state, $reset );
				$state['cursor'] = $id;
				++$work;
				continue;
			}
			if ( ! $state['ready'] ) {
				if ( ! is_array( $stickies ) ) {
					if ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() ) {
						$chunk = array(
							'offset' => 0,
							'next'   => 1,
							'items'  => array(),
						);
						if ( ! bbp_admin_repair_tool_scratch_set( $tool_id, $state['token'], $collection, 0, $chunk ) ) {
							bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
							break;
						}
					} else {
						++$scratch_chunks;
					}
					$state['changed'] = 1;
					$state['offset']  = 1;
					$state['ready']   = true;
					++$work;
				} else {
					$items       = array_values( $stickies );
					$chunk_start = $state['offset'];
					$chunk       = array();
					$next_offset = $state['offset'];
					$next_changed = $state['changed'];
					foreach ( array_slice( $items, $chunk_start, $size - $work ) as $item ) {
						$topic = bbp_get_topic_id( $item );
						wp_cache_delete( $topic, 'posts' );
						wp_cache_delete( $topic, 'post_meta' );
						/** This filter is documented in src/includes/topics/template.php. */
						$is_super = (bool) apply_filters( 'bbp_is_topic_super_sticky', in_array( $topic, $super, true ), $topic );
						$parent   = $is_super ? $id : bbp_get_topic_forum_id( $topic );
						if ( ! empty( $db->last_error ) ) {
							bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
							break 2;
						}
						if ( $parent === $id ) {
							$chunk[] = $item;
						} else {
							++$next_changed;
						}
						++$next_offset;
						++$work;
					}
					if ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() ) {
						$saved = bbp_admin_repair_tool_scratch_set(
							$tool_id,
							$state['token'],
							$collection,
							$chunk_start,
							array(
								'offset' => $chunk_start,
								'next'   => $next_offset,
								'items'  => $chunk,
							)
						);
						if ( ! $saved ) {
							bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
							break;
						}
					} else {
						foreach ( $chunk as $item ) {
							$kept[] = $item;
						}
						++$scratch_chunks;
					}
					$state['offset']  = $next_offset;
					$state['changed'] = $next_changed;
					$state['ready'] = count( $items ) === $state['offset'];
				}
				if ( ! $state['ready'] || $work >= $size ) {
					continue;
				}
			}
			$value = ( ! $dry_run || bbp_admin_repair_tool_is_async_dry_run() )
				? ( $materialized ? $expected : bbp_admin_repair_sticky_values( $tool_id, $state['token'], $collection, $state['length'] ) )
				: $kept;
			if ( false === $value ) {
				if ( bbp_admin_repair_tool_restart_scratch(
					$state,
					$batch,
					array(
						'offset'  => 0,
						'changed' => 0,
						'ready'   => false,
					)
				) ) {
					++$work;
					continue;
				}
				break;
			}
			$value  = $value ? array_values( $value ) : '';
			$repair = bbp_admin_repair_single_metadata( 'post', $id, '_bbp_sticky_topics', $value, $size - $work, $dry_run, $metadata );
			$work  += $repair['work'];
			if ( $repair['code'] ) {
				bbp_admin_repair_tool_batch_fail( $batch, 2 === $repair['code'] ? 'metadata-read' : 'metadata-write' );
				break;
			}
			if ( $repair['complete'] ) {
				if ( ! $dry_run ) {
					$mismatches = bbp_admin_repair_metadata_mismatches( 'post', '_bbp_sticky_topics', array( $id => $value ) );
					if ( false === $mismatches || ! empty( $mismatches ) ) {
						bbp_admin_repair_tool_batch_fail( $batch, false === $mismatches ? 'metadata-read' : 'verify' );
						break;
					}
				}
				bbp_admin_repair_tool_batch_add( $batch, 'repaired', $state['changed'] );
				$state             = array_merge( $state, $reset );
				$state['cursor']   = $id;
				$kept               = array();
			}
		}
		if ( ! $batch['code'] && ! $state['current'] && ! $batch['complete'] ) {
			$next = $db->get_var( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_type = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT 1", $context['forum'], $state['cursor'], $state['upper_id'] ) );
			if ( ! empty( $db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			}
			if ( ! $batch['code'] && ! $next ) {
				if ( $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) {
					$batch['complete'] = true;
				} else {
					$state['phase'] = 'cleanup';
				}
			}
		}
		if ( $batch['complete'] && $dry_run && ! bbp_admin_repair_tool_is_async_dry_run() ) {
			bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $scratch_chunks / $size ) ) );
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $batch['complete'], $dry_run, $fields, array( 'metadata' => $metadata ) ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Repair sticky topic assignments in batches or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8219)
 * @since 2.7.0 bbPress (r8303) Process one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview changes without updating metadata.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Status code, message, and completion flag.
 */
function bbp_admin_repair_sticky_process( $dry_run = false ) {
	$batch = bbp_admin_repair_sticky_batch( $dry_run );

	$repaired_count = bbp_admin_repair_tool_batch_count( $batch, 'repaired' );
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking sticky topic assignments&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Recalculating sticky topic assignments&hellip; %s', 'bbpress' );
	}
	if ( $dry_run ) {
		/* translators: %d: Number of sticky topic assignments that would be repaired */
		$result = sprintf( _n( '%d sticky topic assignment would be repaired.', '%d sticky topic assignments would be repaired.', $repaired_count, 'bbpress' ), $repaired_count );
	} else {
		/* translators: %d: Number of repaired sticky topic assignments */
		$result = sprintf( _n( '%d sticky topic assignment repaired.', '%d sticky topic assignments repaired.', $repaired_count, 'bbpress' ), $repaired_count );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run );
}

/**
 * Repair closed topics.
 *
 * Closed topics that are missing the post-meta "_bbp_status" key value "publish"
 * result in unexpected behavior, primarily this would have only occurred if you
 * had imported forums from another forum package previous to bbPress v2.6,
 * https://bbpress.trac.wordpress.org/ticket/2577
 *
 * @since 2.6.0 bbPress (r5668)
 *
 * @since 2.7.0 bbPress (r8218) Added Dry Run support.
 * @since 2.7.0 bbPress (r8253) Process one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_closed_topics() {
	return bbp_admin_repair_closed_topics_process();
}

/**
 * Preview the repair of closed topics.
 *
 * @since 2.7.0 bbPress (r8218)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_closed_topics_dry_run() {
	return bbp_admin_repair_closed_topics_process( true );
}

/**
 * Validate a closed-topic repair checkpoint.
 *
 * @since 2.7.0 bbPress (r8348)
 * @access private
 *
 * @param mixed $state Saved checkpoint.
 * @return bool Whether the repair checkpoint can be resumed.
 */
function bbp_admin_repair_closed_topics_is_valid_checkpoint( $state ) {
	return bbp_admin_repair_tool_is_valid_checkpoint( $state )
		&& bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'changed', 'processed', 'batches' ) );
}

/**
 * Repair one bounded batch of closed-topic metadata.
 *
 * @since 2.7.0 bbPress (r8348)
 *
 * @param bool $dry_run Whether to preview changes without updating metadata.
 * @return array<string, mixed> Status, repair count, and progress flags.
 */
function bbp_admin_repair_closed_topics_batch( $dry_run = false ) {
	$db      = bbp_db();
	$tool_id = 'bbp-sync-closed-topics';
	$fields  = array( 'changed', 'processed', 'batches' );
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'changed'   => 0,
			'processed' => 0,
		)
	);
	$state   = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_closed_topics_is_valid_checkpoint', array(), $dry_run ) ) {
		return $batch;
	}
	if ( false === $state ) {
		$upper_id = $db->get_var( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_type = %s AND post_status = %s ORDER BY ID DESC LIMIT 1", bbp_get_topic_post_type(), bbp_get_closed_status_id() ) );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => (int) $upper_id,
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields ) ) {
			return $batch;
		}
	}
	bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	$size = bbp_admin_repair_tool_batch_size( $tool_id );
	do {
		$closed_topics = $db->get_col( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_type = %s AND post_status = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT %d", bbp_get_topic_post_type(), bbp_get_closed_status_id(), $state['cursor'], $state['upper_id'], $size + 1 ) );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$complete      = count( $closed_topics ) <= $size;
		$closed_topics = array_map( 'intval', array_slice( $closed_topics, 0, $size ) );
		bbp_admin_repair_tool_batch_add( $batch, 'processed', count( $closed_topics ) );

		// Ensure Run and Dry Run inspect current database values.
		wp_cache_delete_multiple( bbp_parse_id_list( $closed_topics ), 'post_meta' );
		foreach ( $closed_topics as $closed_topic ) {
			$topic_status = get_post_meta( $closed_topic, '_bbp_status', true );
			if ( ! empty( $db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
				return $batch;
			}
			if ( empty( $topic_status ) ) {
				if ( ! $dry_run && ! bbp_admin_repair_metadata_update( 'post', $closed_topic, '_bbp_status', 'publish' ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'metadata-write' );
					return $batch;
				}
				bbp_admin_repair_tool_batch_add( $batch, 'changed' );
			}
		}
		if ( ! $complete ) {
			$state['cursor'] = (int) end( $closed_topics );
		}
		bbp_admin_repair_tool_batch_add( $batch, 'batches' );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, $fields ) ) {
			return $batch;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Repair or preview closed topics.
 *
 * @since 2.7.0 bbPress (r8218)
 * @since 2.7.0 bbPress (r8254) Safely restart malformed checkpoints.
 * @since 2.7.0 bbPress (r8348) Share the procedural worker lifecycle.
 *
 * @param bool $dry_run Whether to preview changes without updating metadata.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_closed_topics_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking closed topics&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Repairing closed topics&hellip; %s', 'bbpress' );
	}
	$batch     = bbp_admin_repair_closed_topics_batch( $dry_run );

	$changed_count = bbp_admin_repair_tool_batch_count( $batch, 'changed' );
	if ( $dry_run ) {
		/* translators: %d: Number of closed topics that would be repaired */
		$result = sprintf( _n( '%d closed topic would be repaired.', '%d closed topics would be repaired.', $changed_count, 'bbpress' ), $changed_count );
	} else {
		/* translators: %d: Number of repaired topics */
		$result = sprintf( _n( '%d closed topic repaired.', '%d closed topics repaired.', $changed_count, 'bbpress' ), $changed_count );
	}
	return bbp_admin_repair_tool_present_batch( $batch, $statement, $result, $dry_run, ! $batch['processed'], esc_html__( '0 closed topics to repair.', 'bbpress' ) );
}

/**
 * Repair the private and hidden forums.
 *
 * @since 2.2.0 bbPress (r4105)
 * @since 2.7.0 bbPress (r8240) Added Dry Run support.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_forum_visibility() {
	return bbp_admin_repair_forum_visibility_process();
}

/**
 * Preview repairing the private and hidden forum options.
 *
 * @since 2.7.0 bbPress (r8240)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_forum_visibility_dry_run() {
	return bbp_admin_repair_forum_visibility_process( true );
}

/**
 * Count changed IDs or malformed values in one visibility option.
 *
 * @since 2.7.0 bbPress (r8304)
 *
 * @param mixed $stored   Existing option value.
 * @param list<int> $expected Expected forum IDs.
 * @return int
 */
function bbp_admin_repair_forum_visibility_changes( $stored, $expected ) {
	$is_default = '' === $stored;
	$valid      = $is_default || ( is_array( $stored ) && array_values( $stored ) === $stored );
	$ids        = is_array( $stored ) ? bbp_get_unique_array_values( bbp_parse_id_list( $stored ) ) : array();
	$count      = count( array_unique( array_merge( array_diff( $ids, $expected ), array_diff( $expected, $ids ) ) ) );
	if ( is_array( $stored ) && $valid ) {
		foreach ( $stored as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				$valid = false;
				break;
			}
		}
		$valid = $valid && count( $stored ) === count( $ids );
	}
	return ! $count && ! $valid ? 1 : $count;
}

/**
 * Read the complete published value for one forum visibility option.
 *
 * The existing visibility API stores each status as one option array, so its
 * publication step necessarily materializes that final value. Scanning and
 * Dry Run progress remain bounded and never serialize this list in a checkpoint.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @param string $post_type Forum post type.
 * @param string $status    Forum visibility status.
 * @param mixed  $upper_id  Fixed post ID bound for this generation.
 * @return list<int>|false Ordered forum IDs, or false on a read failure.
 */
function bbp_admin_repair_forum_visibility_ids( $post_type, $status, $upper_id ) {
	$db       = bbp_db();
	$upper_id = bbp_parse_int( $upper_id );
	$ids      = $db->get_col( $db->prepare( "SELECT ID FROM `{$db->posts}` WHERE `post_type` = %s AND `post_status` = %s AND ID <= %d ORDER BY ID", $post_type, $status, $upper_id ) );

	return empty( $db->last_error ) ? array_map( 'intval', $ids ) : false;
}

/**
 * Validate visibility scan and publication progress.
 *
 * @since 2.7.0 bbPress (r8304)
 * @since 2.7.0 bbPress (r8348) Validate aggregate preview state.
 *
 * @param mixed $state   Saved checkpoint.
 * @param array<string, mixed> $context Current forum post type and visibility statuses.
 * @return bool
 */
function bbp_admin_repair_forum_visibility_is_valid_checkpoint( $state, $context ) {
	if ( ! bbp_admin_repair_tool_is_valid_checkpoint( $state, array( 'phase' ) )
		|| $state['phase'] > 4 || ! isset( $state['context'], $state['sources'], $state['changed'] )
		|| $state['context'] !== $context || ! is_bool( $state['changed'] )
		|| ! bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'private', 'hidden', 'checked', 'batches' ), array( 'changed' ), array( 'evaluated' ) )
		|| ! is_array( $state['sources'] )
		|| array_keys( $state['sources'] ) !== array( 'private', 'hidden' ) ) {
		return false;
	}
	foreach ( $state['sources'] as $source ) {
		if ( ! is_string( $source ) || 32 !== strlen( $source ) || ! ctype_xdigit( $source ) ) {
			return false;
		}
	}
	if ( isset( $state['_preview_state'] ) ) {
		/** @var array{data:array{evaluated:mixed}} $preview Validated by the shared helper. */
		$preview   = $state['_preview_state'];
		$evaluated = $preview['data']['evaluated'];
		if ( ! is_array( $evaluated ) ) {
			return false;
		}
		foreach ( $evaluated as $status ) {
			if ( ! is_string( $status ) ) {
				return false;
			}
		}
		if ( bbp_get_unique_array_values( $evaluated ) !== $evaluated || array_diff( $evaluated, array( 'private', 'hidden' ) ) ) {
			return false;
		}
	}
	if ( $state['phase'] >= 2 ) {
		return 0 === $state['cursor'];
	}
	return true;
}

/**
 * Scan visibility sources in bounded requests, then verify each published option.
 *
 * Keep live options intact until both scans finish. The established option API
 * requires one complete ID array at publication, but checkpoints remain fixed
 * size. Source-option or configuration changes restart the scan; verified
 * writes can be replayed.
 *
 * @since 2.7.0 bbPress (r8304)
 * @since 2.7.0 bbPress (r8348) Share the procedural worker lifecycle.
 *
 * @param bool $dry_run Whether to preview without writes or cache invalidation.
 * @return array<string, mixed> Status, counts and completion flags.
 */
function bbp_admin_repair_forum_visibility_batch( $dry_run = false ) {
	$db      = bbp_db();
	$tool_id = 'bbp-sync-forum-visibility';
	$types   = array( 'private', 'hidden' );
	$context = array(
		'forum'    => bbp_get_forum_post_type(),
		'statuses' => array( bbp_get_private_status_id(), bbp_get_hidden_status_id() ),
	);
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'private'   => 0,
			'hidden'    => 0,
			'checked'   => 0,
			'changed'   => false,
			'evaluated' => array(),
		)
	);
	$fields  = array( 'private', 'hidden', 'checked', 'changed', 'batches' );
	// Read the non-autoloaded stamp directly, bypassing the options preloader
	list( $read, $version ) = bbp_admin_repair_get_option( '_bbp_forum_visibility_version', '' );
	if ( ! $read || ! is_string( $version ) ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
		return $batch;
	}
	if ( '' === $version && ! $dry_run ) {
		if ( ! bbp_update_forum_visibility_version() ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'metadata-write' );
			return $batch;
		}
		list( $read, $version ) = bbp_admin_repair_get_option( '_bbp_forum_visibility_version', '' );
		if ( ! $read || ! is_string( $version ) || '' === $version ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
	}
	$context['version'] = $version;
	$state = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_forum_visibility_is_valid_checkpoint', $context, $dry_run ) ) {
		return $batch;
	}
	/** @var array{cursor:int, upper_id:int, phase:int, sources:array{private:string, hidden:string}, changed:bool, ...}|false $state */
	$stored = array();
	foreach ( $types as $index => $type ) {
		$option = '_bbp_' . $type . '_forums';

		list( $read, $stored[ $type ] ) = bbp_admin_repair_get_option( $option, array() );
		if ( ! $read ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		if ( false !== $state && md5( serialize( $stored[ $type ] ) ) !== $state['sources'][ $type ] ) {
			// A completed scan may have published this option before a failed save
			$expected = $state['phase'] >= 2
				? bbp_admin_repair_forum_visibility_ids( $context['forum'], $context['statuses'][ $index ], $state['upper_id'] )
				: false;
			$same = is_array( $expected ) && bbp_admin_repair_option_matches( $option, $expected );
			if ( ! empty( $db->last_error ) ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				return $batch;
			}
			if ( ! $same ) {
				$state              = false;
				$batch['restarted'] = true;
			}
		}
	}
	if ( false === $state ) {
		$upper = (int) $db->get_var( $db->prepare( "SELECT MAX(ID) FROM `{$db->posts}` WHERE `post_type` = %s", $context['forum'] ) );
		if ( ! empty( $db->last_error ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'   => 0,
			'upper_id' => $upper,
			'phase'    => 0,
			'context'  => $context,
			'sources'  => array(
				'private' => md5( serialize( $stored['private'] ) ),
				'hidden'  => md5( serialize( $stored['hidden'] ) ),
			),
			'changed'  => false,
		);
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, false, $dry_run, $fields, array( 'evaluated' => array() ) ) ) {
			return $batch;
		}
	}
	// Saved visibility checkpoints use named fields.
	$state = array_filter( $state, 'is_string', ARRAY_FILTER_USE_KEY );
	/** @var int $phase Validated or initialized checkpoint phase. */
	$phase     = $state['phase'];
	$evaluated = array();
	foreach ( $types as $index => $type ) {
		if ( $phase > 2 + $index ) {
			$evaluated[] = $type;
		}
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, $fields );
	/** @var array{evaluated?:list<string>, ...} $preview_state */
	if ( isset( $preview_state['evaluated'] ) ) {
		$evaluated = bbp_get_unique_array_values( array_merge( $evaluated, $preview_state['evaluated'] ) );
	}
	do {
		$work = 0;
		while ( $work < $size && $state['phase'] < 4 ) {
			/** @var array{cursor: int, upper_id: int, phase: int, sources: array{private: string, hidden: string}, changed: bool} $state Validated checkpoint. */
			$index  = $state['phase'] % 2;
			$type   = $types[ $index ];
			$option = '_bbp_' . $type . '_forums';
			if ( $state['phase'] < 2 ) {
				$remaining = $size - $work;
				$ids       = $db->get_col( $db->prepare( "SELECT ID FROM `{$db->posts}` WHERE `post_type` = %s AND `post_status` = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT %d", $context['forum'], $context['statuses'][ $index ], $state['cursor'], $state['upper_id'], $remaining + 1 ) );
				if ( ! empty( $db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					break;
				}
				$selected = array_slice( $ids, 0, $remaining );
				if ( ! empty( $selected ) ) {
					$state['cursor'] = (int) end( $selected );
				}
				bbp_admin_repair_tool_batch_add( $batch, 'checked', count( $selected ) );
				$work             += max( 1, count( $selected ) );
				if ( count( $ids ) <= $remaining ) {
					++$state['phase'];
					$state['cursor'] = 0;
				}
				continue;
			}
			list( $read, $current_version ) = bbp_admin_repair_get_option( '_bbp_forum_visibility_version', '' );
			if ( ! $read || $current_version !== $version ) {
				if ( ! $read ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				}
				break;
			}
			$expected = bbp_admin_repair_forum_visibility_ids( $context['forum'], $context['statuses'][ $index ], $state['upper_id'] );
			if ( false === $expected ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
				break;
			}
			$changes = bbp_admin_repair_forum_visibility_changes( $stored[ $type ], $expected );
			if ( ! $dry_run ) {
				if ( $changes && ! bbp_admin_repair_update_option( $option, $expected ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'metadata-write' );
					break;
				}
				if ( ! $changes ) {
					wp_cache_delete_multiple( array( $option, 'alloptions', 'notoptions' ), 'options' );
				}
			}
			$batch[ $type ]   = $changes;
			$evaluated[]      = $type;
			$state['changed'] = $state['changed'] || (bool) $changes;
			++$state['phase'];
			++$work;
		}
		$invalidated = false;
		if ( ! $batch['code'] ) {
			list( $read, $current_version ) = bbp_admin_repair_get_option( '_bbp_forum_visibility_version', '' );
			if ( ! $read ) {
				bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			} else {
				$invalidated = $current_version !== $version;
			}
		}
		$batch['changed']   = $state['changed'];
		$batch['restarted'] = $batch['restarted'] || $invalidated;
		if ( $invalidated ) {
			$evaluated = array();
		}
		$batch['complete']  = ! $batch['code'] && ! $invalidated && 4 === $state['phase'];
		$batch['evaluated'] = $evaluated;
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		if ( ! bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $batch['complete'] || $invalidated, $dry_run, $fields, array( 'evaluated' => $evaluated ) ) ) {
			return $batch;
		}
		if ( $invalidated ) {
			$batch['complete'] = false;
		}
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) && ! $invalidated );

	return $batch;
}

/**
 * Repair forum visibility in batches or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8240)
 * @since 2.7.0 bbPress (r8304) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_visibility_process( $dry_run = false ) {
	$batch = bbp_admin_repair_forum_visibility_batch( $dry_run );

	$checked_count = bbp_admin_repair_tool_batch_count( $batch, 'checked' );
	$hidden_count  = bbp_admin_repair_tool_batch_count( $batch, 'hidden' );
	$private_count = bbp_admin_repair_tool_batch_count( $batch, 'private' );
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking forum visibility&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Recalculating forum visibility&hellip; %s', 'bbpress' );
	}
	/* translators: %s: Number of non-public forums checked in this batch */
	$checked = sprintf( esc_html( _n( '%s non-public forum checked.', '%s non-public forums checked.', $checked_count, 'bbpress' ) ), bbp_number_format( $checked_count ) );
	$details = array( $checked );
	if ( $dry_run ) {
		/* translators: %s: Number of private forum visibility entries */
		$private = _n( '%s private forum visibility entry would be repaired.', '%s private forum visibility entries would be repaired.', $private_count, 'bbpress' );
		/* translators: %s: Number of hidden forum visibility entries */
		$hidden = _n( '%s hidden forum visibility entry would be repaired.', '%s hidden forum visibility entries would be repaired.', $hidden_count, 'bbpress' );
	} else {
		/* translators: %s: Number of private forum visibility entries */
		$private = _n( '%s private forum visibility entry repaired.', '%s private forum visibility entries repaired.', $private_count, 'bbpress' );
		/* translators: %s: Number of hidden forum visibility entries */
		$hidden = _n( '%s hidden forum visibility entry repaired.', '%s hidden forum visibility entries repaired.', $hidden_count, 'bbpress' );
	}
	$messages = array(
		'private' => $private,
		'hidden'  => $hidden,
	);
	$evaluated = isset( $batch['evaluated'] ) ? $batch['evaluated'] : null;
	if ( ! is_array( $evaluated ) ) {
		bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
		$evaluated = array();
	}
	foreach ( $evaluated as $type ) {
		if ( ! is_string( $type ) || ! isset( $messages[ $type ] ) ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'progress' );
			continue;
		}
		$details[] = sprintf( esc_html( $messages[ $type ] ), bbp_number_format( bbp_admin_repair_tool_batch_count( $batch, $type ) ) );
	}
	if ( count( $evaluated ) < 2 ) {
		$details[] = esc_html__( 'Visibility counts are not complete yet.', 'bbpress' );
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		implode( "\n", $details ),
		$dry_run,
		! $batch['changed'],
		esc_html__( '0 forum visibility entries to repair.', 'bbpress' )
	);
}

/**
 * Repair the parent forum reference for each forum, topic, and reply.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8239) Added Dry Run support.
 * @since 2.7.0 bbPress (r8280) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_meta() {
	return bbp_admin_repair_forum_meta_process();
}

/**
 * Preview repairing the parent forum reference for each forum, topic, and reply.
 *
 * @since 2.7.0 bbPress (r8239)
 * @since 2.7.0 bbPress (r8280) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_meta_dry_run() {
	return bbp_admin_repair_forum_meta_process( true );
}

/**
 * Repair one batch of parent-forum references.
 *
 * @since 2.7.0 bbPress (r8280)
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repair counts, and progress flags.
 */
function bbp_admin_repair_forum_meta_batch( $dry_run = false ) {
	return bbp_admin_repair_post_reference_batch( 'forum', $dry_run );
}

/**
 * Repair or preview repairing the parent forum reference for each post.
 *
 * @since 2.7.0 bbPress (r8239)
 * @since 2.7.0 bbPress (r8280) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_forum_meta_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking parent forum references&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Recalculating parent forum references&hellip; %s', 'bbpress' );
	}

	$batch     = bbp_admin_repair_forum_meta_batch( $dry_run );

	$forums_count  = bbp_admin_repair_tool_batch_count( $batch, 'forums' );
	$replies_count = bbp_admin_repair_tool_batch_count( $batch, 'replies' );
	$stale_count   = bbp_admin_repair_tool_batch_count( $batch, 'stale' );
	$topics_count  = bbp_admin_repair_tool_batch_count( $batch, 'topics' );
	$repaired = $forums_count + $topics_count + $replies_count + $stale_count;
	if ( $dry_run ) {
		$forum_result = sprintf(
			/* translators: %s: Number of forum parent references */
			esc_html( _n( '%s forum parent reference would be repaired.', '%s forum parent references would be repaired.', $forums_count, 'bbpress' ) ),
			bbp_number_format( $forums_count )
		);
		$topic_result = sprintf(
			/* translators: %s: Number of topic parent forum references */
			esc_html( _n( '%s topic parent forum reference would be repaired.', '%s topic parent forum references would be repaired.', $topics_count, 'bbpress' ) ),
			bbp_number_format( $topics_count )
		);
		$reply_result = sprintf(
			/* translators: %s: Number of reply parent forum references */
			esc_html( _n( '%s reply parent forum reference would be repaired.', '%s reply parent forum references would be repaired.', $replies_count, 'bbpress' ) ),
			bbp_number_format( $replies_count )
		);
		$stale_result = sprintf(
			/* translators: %s: Number of orphaned parent forum references */
			esc_html( _n( '%s orphaned parent forum reference would be removed.', '%s orphaned parent forum references would be removed.', $stale_count, 'bbpress' ) ),
			bbp_number_format( $stale_count )
		);
	} else {
		$forum_result = sprintf(
			/* translators: %s: Number of forum parent references */
			esc_html( _n( '%s forum parent reference repaired.', '%s forum parent references repaired.', $forums_count, 'bbpress' ) ),
			bbp_number_format( $forums_count )
		);
		$topic_result = sprintf(
			/* translators: %s: Number of topic parent forum references */
			esc_html( _n( '%s topic parent forum reference repaired.', '%s topic parent forum references repaired.', $topics_count, 'bbpress' ) ),
			bbp_number_format( $topics_count )
		);
		$reply_result = sprintf(
			/* translators: %s: Number of reply parent forum references */
			esc_html( _n( '%s reply parent forum reference repaired.', '%s reply parent forum references repaired.', $replies_count, 'bbpress' ) ),
			bbp_number_format( $replies_count )
		);
		$stale_result = sprintf(
			/* translators: %s: Number of orphaned parent forum references */
			esc_html( _n( '%s orphaned parent forum reference removed.', '%s orphaned parent forum references removed.', $stale_count, 'bbpress' ) ),
			bbp_number_format( $stale_count )
		);
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$forum_result . "\n" . $topic_result . "\n" . $reply_result . "\n" . $stale_result,
		$dry_run,
		! $repaired && ( $dry_run || $batch['initial'] ),
		esc_html__( '0 parent forum references to repair.', 'bbpress' )
	);
}

/**
 * Repair the topic reference for each topic and reply.
 *
 * @since 2.1.0 bbPress (r3884)
 * @since 2.7.0 bbPress (r8238) Added Dry Run support.
 * @since 2.7.0 bbPress (r8277) Processes one resumable batch per call.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_meta() {
	return bbp_admin_repair_topic_meta_process();
}

/**
 * Preview repairing the topic reference for each topic and reply.
 *
 * @since 2.7.0 bbPress (r8238)
 * @since 2.7.0 bbPress (r8277) Added resumable batching.
 * @since 2.7.0 bbPress (r8331) Previews the complete operation without changing saved progress.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_meta_dry_run() {
	return bbp_admin_repair_topic_meta_process( true );
}

/**
 * Repair one bounded batch of topic references.
 *
 * Include stored references on unrelated or missing posts so orphan cleanup
 * shares the same cursor and write budget as valid topic and reply references.
 *
 * @since 2.7.0 bbPress (r8277)
 * @since 2.7.0 bbPress (r8280) Shares the post-reference worker.
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status code, repair counts, and progress flags.
 */
function bbp_admin_repair_topic_meta_batch( $dry_run = false ) {
	return bbp_admin_repair_post_reference_batch( 'topic', $dry_run );
}

/**
 * Repair one topic-reference batch or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8238)
 * @since 2.7.0 bbPress (r8277) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview changes without updating data.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_topic_meta_process( $dry_run = false ) {
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking topic references&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Recalculating topic references&hellip; %s', 'bbpress' );
	}
	$batch     = bbp_admin_repair_topic_meta_batch( $dry_run );

	$replies_count = bbp_admin_repair_tool_batch_count( $batch, 'replies' );
	$stale_count   = bbp_admin_repair_tool_batch_count( $batch, 'stale' );
	$topics_count  = bbp_admin_repair_tool_batch_count( $batch, 'topics' );
	if ( $dry_run ) {
		$topics = sprintf(
			/* translators: %s: Number of topic self-references */
			esc_html( _n( '%s topic self-reference would be repaired.', '%s topic self-references would be repaired.', $topics_count, 'bbpress' ) ),
			bbp_number_format( $topics_count )
		);
		$replies = sprintf(
			/* translators: %s: Number of reply parent topic references */
			esc_html( _n( '%s reply parent topic reference would be repaired.', '%s reply parent topic references would be repaired.', $replies_count, 'bbpress' ) ),
			bbp_number_format( $replies_count )
		);
		$stale = sprintf(
			/* translators: %s: Number of orphaned topic references */
			esc_html( _n( '%s orphaned topic reference would be removed.', '%s orphaned topic references would be removed.', $stale_count, 'bbpress' ) ),
			bbp_number_format( $stale_count )
		);
	} else {
		$topics = sprintf(
			/* translators: %s: Number of topic self-references */
			esc_html( _n( '%s topic self-reference repaired.', '%s topic self-references repaired.', $topics_count, 'bbpress' ) ),
			bbp_number_format( $topics_count )
		);
		$replies = sprintf(
			/* translators: %s: Number of reply parent topic references */
			esc_html( _n( '%s reply parent topic reference repaired.', '%s reply parent topic references repaired.', $replies_count, 'bbpress' ) ),
			bbp_number_format( $replies_count )
		);
		$stale = sprintf(
			/* translators: %s: Number of orphaned topic references */
			esc_html( _n( '%s orphaned topic reference removed.', '%s orphaned topic references removed.', $stale_count, 'bbpress' ) ),
			bbp_number_format( $stale_count )
		);
	}
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$topics . "\n" . $replies . "\n" . $stale,
		$dry_run,
		! $topics_count && ! $replies_count && ! $stale_count && ( $dry_run || $batch['initial'] ),
		esc_html__( '0 topic references to repair.', 'bbpress' )
	);
}

/**
 * Recalculate reply menu order.
 *
 * @since 2.6.0 bbPress (r5368)
 * @since 2.7.0 bbPress (r8220) Added Dry Run support.
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_reply_menu_order() {
	return bbp_admin_repair_reply_menu_order_process();
}

/**
 * Preview the recalculation of reply menu order.
 *
 * @since 2.7.0 bbPress (r8220)
 *
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} An array of the status code and the message.
 */
function bbp_admin_repair_reply_menu_order_dry_run() {
	return bbp_admin_repair_reply_menu_order_process( true );
}

/**
 * Get a reply's native position without loading an unfiltered child list.
 *
 * Preserve the complete child-list filter contract when a callback is present.
 * Public replies follow display date and ID order. Filtered child lists retain
 * their custom order, and nonpublic replies have no public position.
 *
 * @since 2.7.0 bbPress (r8305)
 *
 * @param stdClass $reply Current reply row.
 * @param array<int, array<string, mixed>> $ranks Legacy batch cache, retained for compatibility.
 * @param array{error:string, rows:list<stdClass>, cached:array<int, bool>}|null $preview Read-only window context, or null for Run.
 * @param string     $error   Optional semantic failure reason, passed by reference.
 * @return int|false Position, or false after a read failure.
 */
function bbp_admin_repair_reply_menu_order_position( $reply, &$ranks = array(), &$preview = null, &$error = '' ) {
	$db              = bbp_db();
	$dry_run         = is_array( $preview );
	$reply_id        = bbp_parse_int( $reply->ID );
	$reply_parent_id = bbp_parse_int( $reply->post_parent );
	if ( ! $dry_run ) {
		wp_cache_delete( $reply_id, 'posts' );
		wp_cache_delete( $reply_id, 'post_meta' );
	}
	$topic_id = bbp_get_reply_topic_id( $reply_id );
	if ( $dry_run ) {
		if ( ! isset( $preview['cached'][ $topic_id ] ) ) {
			wp_cache_delete( $topic_id, 'posts' );
			wp_cache_delete( $topic_id, 'post_meta' );
			$preview['cached'][ $topic_id ] = true;
		}
	} else {
		wp_cache_delete( $topic_id, 'post_meta' );
	}
	if ( ! bbp_is_reply_public( $reply_id ) ) {
		return 0;
	}
	if ( has_filter( 'bbp_get_all_child_ids' ) ) {
		if ( empty( $topic_id ) || ( $reply_id === $topic_id ) || ( $reply_parent_id !== $topic_id ) ) {
			return 0;
		}
		$limit    = bbp_admin_repair_tool_filter_limit( 'bbp_get_all_child_ids', $topic_id, 'bbp-sync-all-reply-positions' );
		$children = $db->get_col( $db->prepare( "SELECT ID FROM {$db->posts} WHERE post_parent = %d AND post_status NOT IN ('draft', 'future') AND post_type = %s ORDER BY ID DESC LIMIT %d", $topic_id, bbp_get_reply_post_type(), $limit + 1 ) );
		if ( ! empty( $db->last_error ) ) {
			return false;
		}
		if ( count( $children ) > $limit ) {
			$error = 'source-limit';
			return false;
		}
		/** This filter is documented in src/includes/common/functions.php. */
		$child_ids = bbp_parse_id_list( $children );
		$filtered  = apply_filters( 'bbp_get_all_child_ids', $child_ids, $topic_id, bbp_get_reply_post_type() );
		$children  = bbp_parse_filtered_id_list( $child_ids, $filtered );
		$children  = array_values( array_filter( $children, 'bbp_is_reply_public' ) );
		if ( count( $children ) > $limit ) {
			$error = 'source-limit';
			return false;
		}
		$position = array_search( $reply_id, array_reverse( $children ), true );
		return false === $position ? 0 : $position + 1;
	}
	$topic_id = ! empty( $topic_id ) ? bbp_get_topic_id( $topic_id ) : bbp_get_reply_topic_id( $reply_id );
	if ( empty( $topic_id ) || ( $reply_id === $topic_id ) || ( $reply_parent_id !== $topic_id ) ) {
		return 0;
	}
	$last_changed = wp_cache_get_last_changed( 'bbpress_posts' );
	$post_date    = bbp_parse_string( $reply->post_date );
	$query        = bbp_admin_repair_reply_menu_order_query( $topic_id, 0, $reply_id, $reply_id, $post_date );
	if ( null === $query ) {
		unset( $ranks[ $topic_id ] );
		return false;
	}
	$position = $db->get_row( $query );
	if ( ! empty( $db->last_error ) || ! $position || wp_cache_get_last_changed( 'bbpress_posts' ) !== $last_changed ) {
		unset( $ranks[ $topic_id ] );
		return false;
	}
	return $position->included ? bbp_parse_int( $position->reply_position ) : 0;
}

/**
 * Build the public reply-position count query in display order.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param int $topic_id Topic ID.
 * @param int $cursor Legacy lower reply ID, unused.
 * @param int $upper_id Legacy upper reply ID, unused.
 * @param int $reply_id Reply whose inclusion should be checked.
 * @param string $post_date Reply date, or empty to read it.
 * @return string|null Prepared query, or null if WordPress cannot prepare it.
 */
function bbp_admin_repair_reply_menu_order_query( $topic_id, $cursor, $upper_id, $reply_id = 0, $post_date = '' ) {
	$db        = bbp_db();
	$statuses  = bbp_get_public_reply_statuses();
	$slots     = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	$post_date = ! empty( $post_date ) ? $post_date : get_post_field( 'post_date', $reply_id );
	$args      = array_merge( array( $reply_id, $topic_id, bbp_get_reply_post_type() ), $statuses, array( $post_date, $post_date, $reply_id ) );
	return $db->prepare( "SELECT COUNT(*) AS reply_position, MAX(ID = %d) AS included FROM {$db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ( {$slots} ) AND ( post_date < %s OR ( post_date = %s AND ID <= %d ) )", $args );
}

/**
 * Prepare a bounded, read-only source and cache window for reply positions.
 *
 * Every selected reply still runs through the same native position helper as
 * Run. The window bounds source rows and WordPress object-cache memory during
 * a complete Dry Run.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param array<string, mixed> $state Validated scan bounds and phase.
 * @param int   $size Maximum source rows to read.
 * @param array<int, array<string, mixed>> $ranks Native source prefixes shared with the position helper.
 * @param array<string, mixed>|null $preview Source rows, positions, and cache IDs for this window.
 * @param-out array{error:string, rows:list<stdClass>, cached:array<int, bool>} $preview Source rows, positions, and cache IDs for this window.
 * @return void
 */
function bbp_admin_repair_reply_menu_order_preview_window( $state, $size, &$ranks, &$preview ) {
	$db      = bbp_db();
	$preview = array(
		'error'  => '',
		'rows'   => array(),
		'cached' => array(),
	);
	if ( 0 === $state['phase'] ) {
		$rows = $db->get_results( $db->prepare( "SELECT meta_id, post_id, (post_id = meta_value) AS self_reference FROM {$db->postmeta} WHERE meta_key = '_bbp_reply_to' AND meta_id > %d AND meta_id <= %d ORDER BY meta_id LIMIT %d", $state['meta_cursor'], $state['meta_upper'], $size ) );
		if ( ! is_array( $rows ) || ! empty( $db->last_error ) ) {
			$preview['error'] = 'metadata-read';
			return;
		}
		$preview['rows'] = $rows;
		return;
	}
	$rows = $db->get_results( $db->prepare( "SELECT ID, post_parent, post_status, menu_order, post_date FROM {$db->posts} WHERE post_type = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT %d", $state['context'], $state['cursor'], $state['upper_id'], $size ) );
	if ( ! is_array( $rows ) || ! empty( $db->last_error ) ) {
		$preview['error'] = 'source-read';
		return;
	}
	$preview['rows'] = $rows;
	if ( ! $preview['rows'] ) {
		return;
	}
	$ids               = wp_list_pluck( $preview['rows'], 'ID' );
	$parents           = wp_list_pluck( $preview['rows'], 'post_parent' );
	$ranks             = array_intersect_key( $ranks, array_fill_keys( bbp_parse_id_list( $parents ), true ) );
	$ids               = bbp_parse_id_list( array_merge( $ids, $parents ) );
	$preview['cached'] = array_fill_keys( $ids, true );
	wp_cache_delete_multiple( $ids, 'posts' );
	wp_cache_delete_multiple( $ids, 'post_meta' );
	_prime_post_caches( $ids, false, true );
	if ( ! empty( $db->last_error ) ) {
		$preview['error'] = 'source-read';
	}
}

/**
 * Validate the reply and metadata scan cursors.
 *
 * @since 2.7.0 bbPress (r8305)
 *
 * @param mixed $state Saved checkpoint.
 * @return bool
 */
function bbp_admin_repair_reply_menu_order_is_valid_checkpoint( $state ) {
	$valid = bbp_admin_repair_tool_is_valid_checkpoint( $state, array( 'phase', 'meta_cursor', 'meta_upper' ) )
		&& $state['phase'] <= 2 && $state['meta_cursor'] <= $state['meta_upper']
		&& isset( $state['context'], $state['changed'] )
		&& bbp_get_reply_post_type() === $state['context'] && is_bool( $state['changed'] );
	if ( ! $valid || ! isset( $state['_preview_state'] ) ) {
		return $valid && ! isset( $state['_preview'] );
	}

	if ( ! bbp_admin_repair_tool_is_valid_preview_state( $state, array( 'relationships', 'positions', 'batches' ), array(), array( 'ranks' ) ) ) {
		return false;
	}

	/** @var array{data: array{ranks: array<int, mixed>}} $preview Validated by the shared helper. */
	$preview = $state['_preview_state'];
	foreach ( $preview['data']['ranks'] as $topic_id => $rank ) {
		if ( ! is_int( $topic_id ) || $topic_id < 1 || ! is_array( $rank )
			|| ! isset( $rank['cursor'], $rank['position'], $rank['last_changed'] )
			|| ! is_int( $rank['cursor'] ) || $rank['cursor'] < 0
			|| ! is_int( $rank['position'] ) || $rank['position'] < 0
			|| ! is_string( $rank['last_changed'] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Repair self references and reply positions within one work budget.
 *
 * Inspect every reply rather than selecting duplicates that earlier writes can
 * remove from the result set. Both cursors have fixed bounds, and advance only
 * after verified work. No complete reply or metadata list is stored.
 *
 * @since 2.7.0 bbPress (r8305)
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array<string, mixed> Status, counts and completion flags.
 */
function bbp_admin_repair_reply_menu_order_batch( $dry_run = false ) {
	$db      = bbp_db();
	$tool_id = 'bbp-sync-all-reply-positions';
	$batch   = bbp_admin_repair_tool_batch_status(
		array(
			'relationships' => 0,
			'positions'     => 0,
			'changed'       => false,
		)
	);
	$state = false;
	if ( ! bbp_admin_repair_tool_batch_start( $tool_id, $state, $batch, 'bbp_admin_repair_reply_menu_order_is_valid_checkpoint', array(), $dry_run ) ) {
		return $batch;
	}
	if ( false === $state ) {
		$bounds = $db->get_row( "SELECT (SELECT MAX(ID) FROM {$db->posts}) AS upper_id, (SELECT MAX(meta_id) FROM {$db->postmeta}) AS meta_upper" );
		if ( ! empty( $db->last_error ) || ! $bounds ) {
			bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
			return $batch;
		}
		$state = array(
			'cursor'      => 0,
			'upper_id'    => bbp_parse_int( $bounds->upper_id ),
			'meta_cursor' => 0,
			'meta_upper'  => bbp_parse_int( $bounds->meta_upper ),
			'phase'       => 0,
			'context'     => bbp_get_reply_post_type(),
			'changed'     => false,
		);
	}
	$size          = bbp_admin_repair_tool_batch_size( $tool_id );
	$preview_state = bbp_admin_repair_tool_restore_preview( $state, $batch, array( 'relationships', 'positions', 'batches' ) );
	$ranks         = isset( $preview_state['ranks'] ) ? $preview_state['ranks'] : array();
	/** @var array<int, array<string, mixed>> $ranks Validated preview ranks. */
	do {
		$preview     = null;
		$window_rows = array();
		$work        = 0;
		try {
			if ( $dry_run ) {
				bbp_admin_repair_reply_menu_order_preview_window( $state, $size, $ranks, $preview );
				if ( $preview['error'] ) {
					bbp_admin_repair_tool_batch_fail( $batch, $preview['error'] );
					break;
				}
				$window_rows = $preview['rows'];
			}
			for ( $work = 0; $work < $size && $state['phase'] < 2; ++$work ) {
				if ( 0 === $state['phase'] ) {
					if ( $dry_run ) {
						$row = array_shift( $window_rows );
					} else {
						$row = $db->get_row( $db->prepare( "SELECT meta_id, post_id, (post_id = meta_value) AS self_reference FROM {$db->postmeta} WHERE meta_key = '_bbp_reply_to' AND meta_id > %d AND meta_id <= %d ORDER BY meta_id LIMIT 1", $state['meta_cursor'], $state['meta_upper'] ) );
					}
					if ( ! empty( $db->last_error ) ) {
						bbp_admin_repair_tool_batch_fail( $batch, 'metadata-read' );
						break;
					}
					if ( ! $row ) {
						$state['phase'] = 1;
						if ( $dry_run && $work + 1 < $size ) {
							bbp_admin_repair_reply_menu_order_preview_window( $state, $size - $work - 1, $ranks, $preview );
							if ( $preview['error'] ) {
								bbp_admin_repair_tool_batch_fail( $batch, $preview['error'] );
								break;
							}
							$window_rows = $preview['rows'];
						}
						continue;
					}
					if ( $row->self_reference ) {
						if ( ! $dry_run ) {
						wp_cache_delete( bbp_parse_int( $row->post_id ), 'post_meta' );
						}
						if ( ! $dry_run && bbp_admin_repair_metadata_row( 'post', $row, '_bbp_reply_to', null ) ) {
							bbp_admin_repair_tool_batch_fail( $batch, 'metadata-write' );
							break;
						}
						bbp_admin_repair_tool_batch_add( $batch, 'relationships' );
						$state['changed'] = true;
					}
					$state['meta_cursor'] = bbp_parse_int( $row->meta_id );
					continue;
				}
				if ( $dry_run ) {
					$reply = array_shift( $window_rows );
				} else {
					$reply = $db->get_row( $db->prepare( "SELECT ID, post_parent, post_status, menu_order, post_date FROM {$db->posts} WHERE post_type = %s AND ID > %d AND ID <= %d ORDER BY ID LIMIT 1", $state['context'], $state['cursor'], $state['upper_id'] ) );
				}
				if ( ! empty( $db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					break;
				}
				if ( ! $reply ) {
					$state['phase'] = 2;
					continue;
				}
				$reply_id       = bbp_parse_int( $reply->ID );
				$position_error = '';
				$position       = bbp_admin_repair_reply_menu_order_position( $reply, $ranks, $preview, $position_error );
				if ( false === $position ) {
					bbp_admin_repair_tool_batch_fail( $batch, $position_error ? $position_error : 'source-read' );
					break;
				}
				// A getter callback may have moved, converted or deleted the selected reply
				$source = $db->get_row( $db->prepare( "SELECT post_parent, post_status FROM {$db->posts} WHERE ID = %d AND post_type = %s", $reply_id, $state['context'] ) );
				if ( ! empty( $db->last_error ) ) {
					bbp_admin_repair_tool_batch_fail( $batch, 'source-read' );
					break;
				}
				if ( ! $source || $source->post_parent !== $reply->post_parent
					|| $source->post_status !== $reply->post_status ) {
					$ranks           = array();
					$state['cursor'] = $reply_id;
					continue;
				}
				$reply_position = bbp_parse_int( $reply->menu_order );
				if ( $position !== $reply_position ) {
					if ( ! $dry_run ) {
						bbp_update_reply_position( $reply_id, $position );
						$stored = $db->get_var( $db->prepare( "SELECT menu_order FROM {$db->posts} WHERE ID = %d", $reply_id ) );
						if ( empty( $db->last_error ) && null === $stored ) {
							$ranks           = array();
							$state['cursor'] = $reply_id;
							continue;
						}
						if ( ! empty( $db->last_error ) || (int) $stored !== $position ) {
							bbp_admin_repair_tool_batch_fail( $batch, 'verify' );
							break;
						}
					}
					bbp_admin_repair_tool_batch_add( $batch, 'positions' );
					$state['changed'] = true;
				}
				$state['cursor'] = $reply_id;
			}
		} finally {
			if ( $dry_run && ! empty( $preview['cached'] ) ) {
				$ids = array_keys( $preview['cached'] );
				wp_cache_delete_multiple( $ids, 'posts' );
				wp_cache_delete_multiple( $ids, 'post_meta' );
			}
		}

		$batch['changed']  = $state['changed'];
		$complete          = ! $batch['code'] && 2 === $state['phase'];
		bbp_admin_repair_tool_batch_add( $batch, 'batches', max( 1, (int) ceil( $work / $size ) ) );
		bbp_admin_repair_tool_batch_save( $tool_id, $state, $batch, $complete, $dry_run, array( 'relationships', 'positions', 'batches' ), array( 'ranks' => $ranks ) );
	} while ( bbp_admin_repair_tool_batch_continue( $batch, $dry_run ) );

	return $batch;
}

/**
 * Repair reply positions in batches or preview the complete operation.
 *
 * @since 2.7.0 bbPress (r8220)
 * @since 2.7.0 bbPress (r8305) Processes one resumable batch per call.
 *
 * @param bool $dry_run Whether to preview without writes.
 * @return array{0:int, 1:string|WP_Error, success?:bool, complete?:bool, batches?:int, error?:string} Tool result and completion flag.
 */
function bbp_admin_repair_reply_menu_order_process( $dry_run = false ) {
	$batch = bbp_admin_repair_reply_menu_order_batch( $dry_run );

	$positions_count     = bbp_admin_repair_tool_batch_count( $batch, 'positions' );
	$relationships_count = bbp_admin_repair_tool_batch_count( $batch, 'relationships' );
	if ( $dry_run ) {
		/* translators: %s: Status of the dry-run process */
		$statement = esc_html__( 'Checking reply menu order&hellip; %s', 'bbpress' );
	} else {
		/* translators: %s: Status of the repair process */
		$statement = esc_html__( 'Recalculating reply menu order&hellip; %s', 'bbpress' );
	}
	if ( $dry_run ) {
		/* translators: %s: Number of self-referential reply-to references */
		$relationships = _n( '%s self-referential reply-to reference would be removed.', '%s self-referential reply-to references would be removed.', $relationships_count, 'bbpress' );
		/* translators: %s: Number of reply positions */
		$positions = _n( '%s reply position would be recalculated.', '%s reply positions would be recalculated.', $positions_count, 'bbpress' );
	} else {
		/* translators: %s: Number of removed self-referential reply-to references */
		$relationships = _n( '%s self-referential reply-to reference was removed.', '%s self-referential reply-to references were removed.', $relationships_count, 'bbpress' );
		/* translators: %s: Number of recalculated reply positions */
		$positions = _n( '%s reply position was recalculated.', '%s reply positions were recalculated.', $positions_count, 'bbpress' );
	}
	$details = sprintf( esc_html( $relationships ), bbp_number_format( $relationships_count ) ) . "\n"
		. sprintf( esc_html( $positions ), bbp_number_format( $positions_count ) );
	return bbp_admin_repair_tool_present_batch(
		$batch,
		$statement,
		$details,
		$dry_run,
		! $batch['changed'],
		esc_html__( '0 reply positions or reply-to references to repair.', 'bbpress' )
	);
}
