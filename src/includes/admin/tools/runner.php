<?php

/**
 * bbPress Admin Repair and Upgrade Runner.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Return whether an admin repair tool should flush caches when it runs.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param array<string, mixed> $tool Repair tool registration.
 * @return bool Whether the tool should flush caches after running.
 */
function bbp_admin_repair_tool_flushes_cache( $tool = array() ) {
	return ! array_key_exists( 'flush_cache', $tool ) || ! empty( $tool['flush_cache'] );
}

/**
 * Acquire a short-lived lock for one repair tool callback.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $tool_id Repair tool ID.
 * @return array{name:string, value:string}|false Lock owner data, or false when already locked.
 */
function bbp_admin_repair_tool_lock( $tool_id = '' ) {
	$tool_id = sanitize_key( $tool_id );
	return empty( $tool_id ) ? false : bbp_acquire_option_lock( '_bbp_tool_lock_' . md5( $tool_id ) );
}

/**
 * Release a repair tool callback lock.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param array{name?:string, value?:string} $lock Lock owner data.
 * @return void
 */
function bbp_admin_repair_tool_unlock( $lock = array() ) {
	bbp_release_option_lock( $lock );
}

/**
 * Get or set the tool lock owned by the current callback.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @param array{name:string, value:string}|false|null $lock Lock ownership, false to clear, or null to read.
 * @return array{name:string, value:string}|false Current lock ownership.
 */
function bbp_admin_repair_tool_active_lock( $lock = null ) {
	/** @var array{name:string, value:string}|false $active */
	static $active = false;

	if ( null !== $lock ) {
		$active = $lock;
	}

	return $active;
}

/**
 * Refresh the active callback lock at a safe worker boundary.
 *
 * Direct callback calls have no active lock and remain compatible. AJAX and
 * automatic runners stop safely if their exact owner token is no longer stored.
 *
 * @since 2.7.0 bbPress (r8359)
 * @access private
 *
 * @return bool Whether processing may continue under the current lock.
 */
function bbp_admin_repair_tool_refresh_lock() {
	$lock = bbp_admin_repair_tool_active_lock();
	if ( false === $lock ) {
		return true;
	}
	if ( ! bbp_refresh_option_lock( $lock ) ) {
		return false;
	}

	bbp_admin_repair_tool_active_lock( $lock );
	return true;
}

/**
 * Acquire the lock for one action-specific run-state record.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param string $action Tool action.
 * @return array{name:string, value:string}|false Lock owner data, or false when still locked.
 */
function bbp_admin_repair_tool_lock_run_state( $type = '', $action = 'run' ) {
	$action = sanitize_key( $action );
	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! in_array( $action, array( 'run', 'dry-run' ), true ) ) {
		return false;
	}
	$suffix = 'run' === $action ? '' : '-' . $action;

	for ( $attempt = 0; $attempt < 6; $attempt++ ) {
		$lock = bbp_admin_repair_tool_lock( 'bbp-' . $type . $suffix . '-tool-run-state' );
		if ( false !== $lock ) {
			return $lock;
		}

		if ( $attempt < 5 ) {
			usleep( 100000 );
		}
	}

	return false;
}

/**
 * Return the option name for a recoverable repair tool run.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param string $action Tool action.
 * @return string Option name, or an empty string for an invalid type or action.
 */
function bbp_admin_repair_tool_run_state_option_name( $type = '', $action = 'run' ) {
	$type   = sanitize_key( $type );
	$action = sanitize_key( $action );

	return in_array( $type, array( 'repair', 'upgrade' ), true ) && in_array( $action, array( 'run', 'dry-run' ), true )
		? '_bbp_tools_' . ( 'run' === $action ? 'run' : 'dry_run' ) . '_' . $type
		: '';
}

/**
 * Read and normalize one stored run-state record.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string $type     Repair tool type.
 * @param bool   $filtered Whether to apply native option view filters.
 * @param string $action   Tool action.
 * @return array{bool, array{id:string, preview_id:string, tools:list<string>, status:string, started:bool, updated:int}|false} Read success and normalized internal state.
 */
function bbp_admin_repair_tool_read_run_state( $type = '', $filtered = false, $action = 'run' ) {
	$action = sanitize_key( $action );
	$option = bbp_admin_repair_tool_run_state_option_name( $type, $action );
	if ( empty( $option ) ) {
		return array( false, false );
	}
	list( $read, $state ) = bbp_admin_repair_get_option( $option, array(), $filtered );
	if ( ! $read || ! is_array( $state ) || empty( $state['id'] ) || empty( $state['tools'] ) || ! is_scalar( $state['id'] ) ) {
		return array( $read, false );
	}
	$id = (string) $state['id'];
	$id = sanitize_text_field( $id );
	if ( '' === $id ) {
		return array( true, false );
	}
	$tools = array();
	foreach ( (array) $state['tools'] as $tool ) {
		if ( is_scalar( $tool ) ) {
			$tool    = (string) $tool;
			$tools[] = sanitize_key( $tool );
		}
	}
	$tools = bbp_get_unique_array_values( $tools );
	if ( empty( $tools ) ) {
		return array( true, false );
	}
	$status = 'running';
	if ( isset( $state['status'] ) ) {
		if ( is_scalar( $state['status'] ) ) {
			$status = (string) $state['status'];
			$status = sanitize_key( $status );
		} else {
			$status = 'error';
		}
	}
	$started    = ! empty( $state['started'] );
	$preview_id = $id;
	if ( ( 'dry-run' === $action ) && ! empty( $state['preview_id'] ) && is_scalar( $state['preview_id'] ) ) {
		$preview_id = (string) $state['preview_id'];
		$preview_id = sanitize_text_field( $preview_id );
	}
	$updated = 0;
	if ( isset( $state['updated'] ) && is_numeric( $state['updated'] ) ) {
		$updated = (int) $state['updated'];
	}

	return array(
		true,
		array(
			'id'         => $id,
			'preview_id' => $preview_id,
			'tools'      => $tools,
			'status'     => in_array( $status, array( 'running', 'paused', 'discarding', 'error' ), true ) ? $status : 'error',
			'started'    => $started,
			'updated'    => $updated,
		)
	);
}

/**
 * Return a recoverable repair tool run.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param string $action Tool action.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Run state, or false when no valid run exists.
 */
function bbp_admin_repair_tool_get_run_state( $type = '', $action = 'run' ) {
	list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, true, $action );
	if ( is_array( $state ) ) {
		unset( $state['preview_id'], $state['started'] );
	}
	return $state;
}

/**
 * Check ownership and, optionally, the current tool of a normalized run.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param array{id:string, tools:list<string>, status:string, updated:int, preview_id?:string, started?:bool}|false $state Normalized run state.
 * @param string      $run_id  Expected owner.
 * @param string      $tool_id Optional expected first tool.
 * @return bool Whether the run matches the owner and optional first tool.
 * @phpstan-assert-if-true array{id:string, tools:list<string>, status:string, updated:int, preview_id?:string, started?:bool} $state
 */
function bbp_admin_repair_tool_owns_run( $state, $run_id, $tool_id = '' ) {
	return ! empty( $state ) && ! empty( $run_id ) && hash_equals( $state['id'], $run_id )
		&& ( '' === $tool_id || $tool_id === $state['tools'][0] );
}

/**
 * Check whether a normalized run was recently active.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param array{id:string, tools:list<string>, status:string, updated:int, preview_id?:string, started?:bool}|false $state Normalized run state.
 * @return bool Whether the run was recently active.
 */
function bbp_admin_repair_tool_run_is_active( $state ) {
	return ! empty( $state ) && 'running' === $state['status']
		&& $state['updated'] >= ( time() - ( 2 * MINUTE_IN_SECONDS ) );
}

/**
 * Return the shared AJAX error for an outdated run owner.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @return array{code:string, message:string} Error code and message for an outdated run.
 */
function bbp_admin_repair_tool_stale_run_error() {
	return array(
		'code'    => 'stale_run',
		'message' => esc_html__( 'This tool run is no longer current.', 'bbpress' )
	);
}

/**
 * Build a raw continuation URL for the selected tools and run owner.
 *
 * Escape this URL where it is printed, keeping JavaScript URLs unencoded.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string $type   Repair tool type.
 * @param list<string> $tools Ordered repair tool IDs.
 * @param string $run_id Run owner.
 * @param string $action Tool action.
 * @return string Unescaped continuation URL for the selected tools.
 */
function bbp_admin_repair_tool_continue_url( $type, $tools, $run_id, $action = 'run' ) {
	return bbp_get_admin_repair_tool_page_url(
		array(
			'page'          => 'bbp-' . $type,
			'action'        => sanitize_key( $action ),
			'checked'       => $tools,
			'bbp-tools-run' => $run_id,
			'_wpnonce'      => wp_create_nonce( 'bbpress-do-counts' )
		)
	);
}

/**
 * Build a URL that discards one recoverable browser run.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param string $type   Repair tool type.
 * @param string $run_id Run owner.
 * @param string $action Tool action.
 * @return string Discard URL.
 */
function bbp_admin_repair_tool_discard_url( $type, $run_id, $action = 'run' ) {
	$action = sanitize_key( $action );
	$run_id = sanitize_text_field( $run_id );

	return add_query_arg(
		'_wpnonce',
		wp_create_nonce( bbp_admin_repair_tool_discard_nonce_action( $run_id, $action ) ),
		bbp_get_admin_repair_tool_page_url(
			array(
				'page'                     => 'bbp-' . sanitize_key( $type ),
				'bbp-tools-discard'        => $run_id,
				'bbp-tools-discard-action' => $action,
			)
		)
	);
}

/**
 * Return the nonce action for discarding one browser run.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param string $run_id Run owner.
 * @param string $action Tool action.
 * @return string Nonce action.
 */
function bbp_admin_repair_tool_discard_nonce_action( $run_id, $action = 'run' ) {
	$action = sanitize_key( $action );
	$run_id = sanitize_text_field( $run_id );

	return 'bbpress-tools-discard-' . ( 'run' === $action ? '' : $action . '-' ) . $run_id;
}

/**
 * Mutate only the requested fields after reading the current owner under lock.
 *
 * Queue progress with a null status preserves an earlier Pause. A status-only
 * update reads the latest queue instead of accepting a caller's older copy.
 * Mutations use persisted state, while public reads retain native option filters.
 * WordPress stores the one record; the shared tool writer verifies it.
 *
 * @since 2.7.0 bbPress (r8315)
 * @access private
 *
 * @param string      $type          Repair tool type.
 * @param list<string>|null $tools    Ordered IDs, or null for status-only changes.
 * @param string      $run_id        Current owner, or empty to create a run.
 * @param string|null $status        running|paused|discarding|error, or null to preserve it.
 * @param bool        $rotate_run_id Whether to replace the exact owner and queue.
 * @param string      $action        Tool action.
 * @param bool|null   $started       Whether the current tool has processed a batch.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Saved public run state, or false on failure.
 */
function bbp_admin_repair_tool_update_run_state( $type = '', $tools = null, $run_id = '', $status = null, $rotate_run_id = false, $action = 'run', $started = null ) {
	$status_only = is_null( $tools );
	$action      = sanitize_key( $action );
	$option      = bbp_admin_repair_tool_run_state_option_name( $type, $action );
	$run_id      = sanitize_text_field( $run_id );
	$status      = is_null( $status ) ? null : sanitize_key( $status );
	if ( ! $status_only ) {
		$tools = bbp_get_unique_array_values( array_map( 'sanitize_key', (array) $tools ) );
	}
	if ( empty( $option ) || array() === $tools || ( $rotate_run_id && empty( $run_id ) )
		|| ( ! is_null( $status ) && ! in_array( $status, array( 'running', 'paused', 'discarding', 'error' ), true ) ) ) {
		return false;
	}
	if ( $status_only && ( empty( $run_id ) || is_null( $status ) || $rotate_run_id ) ) {
		return false;
	}
	$lock = bbp_admin_repair_tool_lock_run_state( $type, $action );
	if ( false === $lock ) {
		return false;
	}
	try {
		list( $read, $existing ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( ! $read ) {
			return false;
		}
		if ( empty( $run_id ) ) {
			if ( $existing ) {
				return false;
			}
			$run_id = wp_generate_uuid4();
		} elseif ( ! bbp_admin_repair_tool_owns_run( $existing, $run_id ) ) {
			return false;
		} elseif ( 'discarding' === $existing['status'] ) {
			return false;
		} elseif ( $rotate_run_id ) {
			if ( $existing['tools'] !== $tools ) {
				return false;
			}
			$run_id = wp_generate_uuid4();
		}
		$state = $existing ? $existing : array(
			'id'      => $run_id,
			'tools'   => array(),
			'status'  => 'running',
			'started' => false,
		);
		$state['id']      = $run_id;
		$state['updated'] = time();
		if ( 'dry-run' === $action && empty( $state['preview_id'] ) ) {
			$state['preview_id'] = $run_id;
		}
		if ( ! $status_only ) {
			$state['tools'] = $tools;
		}
		if ( ! is_null( $status ) ) {
			$state['status'] = $status;
		}
		if ( ! is_null( $started ) ) {
			$state['started'] = (bool) $started;
		}
		if ( ! bbp_admin_repair_tool_save_option( $option, $state ) ) {
			return false;
		}
		unset( $state['preview_id'], $state['started'] );
		return $state;
	} finally {
		bbp_admin_repair_tool_unlock( $lock );
	}
}

/**
 * Save a recoverable repair tool run.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string      $type          Repair tool type.
 * @param list<string> $tools        Ordered repair tool IDs.
 * @param string      $run_id        Existing run ID, or empty to start a new run.
 * @param string|null $status        running|paused|discarding|error, or null to preserve status.
 * @param bool        $rotate_run_id Whether to replace the exact owner and queue.
 * @param string      $action        Tool action.
 * @param bool|null   $started       Whether the current tool has processed a batch.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Saved run state, or false on invalid input.
 */
function bbp_admin_repair_tool_save_run_state( $type = '', $tools = array(), $run_id = '', $status = 'running', $rotate_run_id = false, $action = 'run', $started = null ) {
	return bbp_admin_repair_tool_update_run_state( $type, (array) $tools, $run_id, $status, $rotate_run_id, $action, $started );
}

/**
 * Rotate ownership of the exact saved queue before resuming it.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param list<string> $tools Expected ordered repair tool IDs.
 * @param string $run_id Current run ID.
 * @param string $action Tool action.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Resumed run state, or false on a mismatch.
 */
function bbp_admin_repair_tool_rotate_run_state( $type = '', $tools = array(), $run_id = '', $action = 'run' ) {
	return bbp_admin_repair_tool_save_run_state( $type, $tools, $run_id, 'running', true, $action );
}

/**
 * Update the status of a recoverable repair tool run.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param string $run_id Run ID.
 * @param string $status running|paused|discarding|error.
 * @param string $action Tool action.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Updated run state, or false on a mismatch.
 */
function bbp_admin_repair_tool_update_run_status( $type = '', $run_id = '', $status = 'running', $action = 'run' ) {
	return bbp_admin_repair_tool_update_run_state( $type, null, $run_id, $status, false, $action );
}

/**
 * Delete a recoverable repair tool run.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param string $run_id Optional run ID ownership check.
 * @param string $action Tool action.
 * @return bool Whether the owned run state was deleted.
 */
function bbp_admin_repair_tool_delete_run_state( $type = '', $run_id = '', $action = 'run' ) {
	$action = sanitize_key( $action );
	$option = bbp_admin_repair_tool_run_state_option_name( $type, $action );
	$run_id = sanitize_text_field( $run_id );
	if ( empty( $option ) ) {
		return false;
	}
	$lock = bbp_admin_repair_tool_lock_run_state( $type, $action );
	if ( false === $lock ) {
		return false;
	}
	try {
		list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( ! $read || ! $state || ( ! empty( $run_id ) && ! hash_equals( $state['id'], $run_id ) ) ) {
			return false;
		}
		return bbp_admin_repair_tool_save_option( $option, null, true );
	} finally {
		bbp_admin_repair_tool_unlock( $lock );
	}
}

/**
 * Discard one browser run and its private Dry Run preview state.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param string $type   Repair tool type.
 * @param string $run_id Run owner.
 * @param string $action Tool action.
 * @return bool|null True when discarded, null when more bounded cleanup
 *                   remains, or false on failure.
 */
function bbp_admin_repair_tool_discard_run( $type, $run_id, $action = 'run' ) {
	$action = sanitize_key( $action );
	$run_id = sanitize_text_field( $run_id );
	list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
	if ( ! $read || ! $state || empty( $run_id ) || ! hash_equals( $state['id'], $run_id ) ) {
		return false;
	}

	$execution_id = 'dry-run' === $action ? $state['preview_id'] : $state['id'];
	return bbp_admin_repair_tool_delete_batch_state( $state['tools'], $execution_id, $action, $type, $state['id'] );
}

/**
 * Delete checkpoints and scratch state owned by one browser run.
 *
 * Tool locks prevent a finishing batch from restoring state after Stop or
 * Discard removes it. Dry Run namespaces include the run owner, so one preview
 * cannot remove another preview generation.
 *
 * @since 2.7.0 bbPress (r8350)
 * @access private
 *
 * @param list<string> $tools Repair tool IDs.
 * @param string $run_id Browser-run owner or Dry Run preview namespace.
 * @param string $action Tool action.
 * @param string $type   Repair tool type whose run state should also be deleted.
 * @param string $owner  Active browser-run owner.
 * @return bool|null True when complete, null when more bounded cleanup remains,
 *                   or false on failure.
 */
function bbp_admin_repair_tool_delete_batch_state( $tools, $run_id, $action, $type, $owner ) {
	$db        = bbp_db();
	$success   = true;
	$complete  = true;
	$remaining = bbp_admin_repair_tool_batch_size();
	$locks     = array();
	$action    = sanitize_key( $action );
	$run_id    = sanitize_text_field( $run_id );
	$type      = sanitize_key( $type );
	$tools     = bbp_get_unique_array_values( array_map( 'sanitize_key', (array) $tools ) );
	$queue     = $tools;
	$owner     = sanitize_text_field( $owner );
	$run_lock  = false;

	if ( empty( $run_id ) || empty( $tools ) || empty( $type ) || empty( $owner ) || ! in_array( $action, array( 'run', 'dry-run' ), true ) ) {
		return false;
	}

	sort( $tools, SORT_STRING );
	foreach ( $tools as $tool_id ) {
		$lock = bbp_admin_repair_tool_lock( $tool_id );
		if ( false === $lock ) {
			foreach ( array_reverse( $locks ) as $owned ) {
				bbp_admin_repair_tool_unlock( $owned );
			}
			return false;
		}
		$locks[] = $lock;
	}

	bbp_admin_repair_tool_execution_context( $action, $run_id );
	try {
		$run_lock = bbp_admin_repair_tool_lock_run_state( $type, $action );
		if ( false === $run_lock ) {
			return false;
		}
		list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( ! $read || ! $state || ! hash_equals( $state['id'], $owner ) || $state['tools'] !== $queue ) {
			return false;
		}
		$expected_id = 'dry-run' === $action ? $state['preview_id'] : $state['id'];
		if ( ! hash_equals( $expected_id, $run_id ) ) {
			return false;
		}
		if ( 'discarding' !== $state['status'] ) {
			$state['status']  = 'discarding';
			$state['updated'] = time();
			if ( ! bbp_admin_repair_tool_save_option( bbp_admin_repair_tool_run_state_option_name( $type, $action ), $state ) ) {
				return false;
			}
		}

		$targets = array();
		foreach ( $tools as $tool_id ) {
			$targets[] = array(
				'prefix'          => bbp_admin_repair_tool_batch_option_name( $tool_id ),
				'exclude_preview' => 'run' === $action,
			);
			$targets[] = array(
				'prefix'          => bbp_admin_repair_tool_scratch_namespace( $tool_id ),
				'exclude_preview' => false,
			);
		}
		$last_target = count( $targets ) - 1;
		foreach ( $targets as $index => $target ) {
			$prefix = $target['prefix'];
			$sql    = "SELECT option_name FROM {$db->options} WHERE option_name LIKE %s";
			$args   = array( $db->esc_like( $prefix ) . '%' );
			if ( $target['exclude_preview'] ) {
				$sql   .= ' AND option_name NOT LIKE %s';
				$args[] = $db->esc_like( $prefix . '_preview_' ) . '%';
			}
			$sql    .= ' ORDER BY option_name LIMIT %d';
			$args[] = $remaining + 1;
			$names  = $db->get_col( $db->prepare( $sql, $args ) );
			if ( ! is_array( $names ) || in_array( null, $names, true ) || ! empty( $db->last_error ) ) {
				$success = false;
				break;
			}
			if ( count( $names ) > $remaining ) {
				$complete = false;
				$names    = array_slice( $names, 0, $remaining );
			}
			foreach ( $names as $name ) {
				$success = bbp_admin_repair_tool_save_option( $name, null, true ) && $success;
			}
			$remaining -= count( $names );
			if ( ! $success || ! $remaining ) {
				$complete = $complete && ( $index === $last_target );
				break;
			}
		}
		if ( $success && $complete ) {
			$success = bbp_admin_repair_tool_save_option( bbp_admin_repair_tool_run_state_option_name( $type, $action ), null, true );
		}
	} finally {
		bbp_admin_repair_tool_execution_context( 'run', '' );
		if ( false !== $run_lock ) {
			bbp_admin_repair_tool_unlock( $run_lock );
		}
		foreach ( array_reverse( $locks ) as $lock ) {
			bbp_admin_repair_tool_unlock( $lock );
		}
	}

	return $success ? ( $complete ? true : null ) : false;
}

/**
 * Save one browser queue transition, retrying one transient failure.
 *
 * Tool callbacks delete their completed checkpoint before the queue advances.
 * Retrying the queue write avoids replaying a completed tool when the first
 * option write is lost or rejected transiently.
 *
 * @since 2.7.0 bbPress (r8350)
 * @access private
 *
 * @param string $type          Repair tool type.
 * @param array{id:string, tools:list<string>, status:string, updated:int, preview_id?:string, started?:bool} $state Owned run state.
 * @param string $run_id        Run owner.
 * @param string $action        Tool action.
 * @param bool   $tool_complete Whether the current tool completed.
 * @return bool Whether the queue transition was saved.
 */
function bbp_admin_repair_tool_save_queue_progress( $type, $state, $run_id, $action, $tool_complete ) {
	$tools = $state['tools'];
	if ( $tool_complete ) {
		array_shift( $tools );
	}

	for ( $attempt = 0; $attempt < 2; $attempt++ ) {
		if ( empty( $tools ) ) {
			$saved = bbp_admin_repair_tool_delete_run_state( $type, $run_id, $action );
		} else {
			$saved = false !== bbp_admin_repair_tool_save_run_state( $type, $tools, $run_id, null, false, $action, ! $tool_complete );
		}

		if ( $saved ) {
			return true;
		}
	}

	return false;
}

/**
 * Enqueue the browser runner for an incomplete repair tool batch.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string $type   Repair tool type.
 * @param list<string> $tools Ordered repair tool IDs.
 * @param string $run_id Existing run ID, or empty to start a new run.
 * @param string $action Tool action.
 * @return array{id:string, tools:list<string>, status:string, updated:int}|false Saved run state, or false on invalid input.
 */
function bbp_admin_repair_tool_enqueue_runner( $type = '', $tools = array(), $run_id = '', $action = 'run' ) {
	$type   = sanitize_key( $type );
	$action = sanitize_key( $action );
	$tools  = bbp_get_unique_array_values( array_map( 'sanitize_key', (array) $tools ) );

	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! in_array( $action, array( 'run', 'dry-run' ), true ) || empty( $tools ) ) {
		return false;
	}

	$state = bbp_admin_repair_tool_save_run_state( $type, $tools, $run_id, 'running', false, $action );
	if ( empty( $state ) ) {
		return false;
	}

	$run_id       = $state['id'];
	$return_url   = bbp_get_admin_repair_tool_page_url( array( 'page' => 'bbp-' . $type ) );
	$complete     = end( $tools );
	$complete_url = add_query_arg(
		array(
			'bbp-tools-complete' => $complete,
			'_wpnonce'           => wp_create_nonce( 'bbpress-tools-complete' )
		),
		$return_url
	);

	wp_enqueue_script( 'bbp-admin-tools-js' );
	wp_localize_script(
		'bbp-admin-tools-js',
		'bbpToolsRunner',
		array(
			'url'         => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'bbpress-tools-process' ),
			'statusNonce' => wp_create_nonce( 'bbpress-tools-run-status' ),
			'type'        => $type,
			'action'      => $action,
			'tools'       => $tools,
			'run'         => $run_id,
			'returnUrl'   => $return_url,
			'completeUrl' => $complete_url,
			'stopUrl'     => bbp_admin_repair_tool_discard_url( $type, $run_id, $action ),
			'pause'       => __( 'Pause', 'bbpress' ),
			'resume'      => __( 'Resume', 'bbpress' ),
			'stop'        => __( 'Stop', 'bbpress' ),
			'stopping'    => __( 'Stopping', 'bbpress' ),
			'running'     => ( 'dry-run' === $action ) ? __( 'Checking', 'bbpress' ) : __( 'Running', 'bbpress' ),
			/* translators: 1: Current action, 2: Batch number */
			'progress'    => __( '%1$s batch %2$s', 'bbpress' ),
			'paused'      => __( 'Paused.', 'bbpress' ),
			/* translators: %s: Batch number */
			'pausedBatch' => __( 'Paused on batch %s.', 'bbpress' ),
			'error'       => __( 'The tool could not continue. Resume to try this batch again.', 'bbpress' )
		)
	);

	return $state;
}

/**
 * Persist the paused state of a browser repair tool runner.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @return void
 */
function bbp_admin_repair_tool_run_status_ajax_handler() {
	if ( ! bbp_is_post_request() ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid request method.', 'bbpress' ) ), 405 );
	}

	$type = '';
	if ( isset( $_POST['type'] ) && is_string( $_POST['type'] ) ) {
		$type = sanitize_key( wp_unslash( $_POST['type'] ) );
	}

	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! current_user_can( 'bbp_tools_' . $type . '_page' ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to update this tool run.', 'bbpress' ) ), 403 );
	}

	$nonce = '';
	if ( isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
	}

	if ( ! wp_verify_nonce( $nonce, 'bbpress-tools-run-status' ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'The request could not be verified.', 'bbpress' ) ), 403 );
	}

	$run_id = '';
	$action = 'run';
	if ( isset( $_POST['run'] ) && is_string( $_POST['run'] ) ) {
		$run_id = sanitize_text_field( wp_unslash( $_POST['run'] ) );
	}
	if ( isset( $_POST['toolAction'] ) && is_string( $_POST['toolAction'] ) ) {
		$action = sanitize_key( wp_unslash( $_POST['toolAction'] ) );
	}

	if ( ! in_array( $action, array( 'run', 'dry-run' ), true ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid tool action.', 'bbpress' ) ), 400 );
	}
	$status = '';
	if ( isset( $_POST['status'] ) && is_string( $_POST['status'] ) ) {
		$status = sanitize_key( wp_unslash( $_POST['status'] ) );
	}

	if ( ! in_array( $status, array( 'running', 'paused', 'discarded' ), true ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid tool run status.', 'bbpress' ) ), 400 );
	}

	if ( 'discarded' === $status ) {
		$discarded = bbp_admin_repair_tool_discard_run( $type, $run_id, $action );
		if ( false !== $discarded ) {
			wp_send_json_success( array( 'complete' => true === $discarded ) );
		}

		list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( $read && bbp_admin_repair_tool_owns_run( $state, $run_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'The tool run could not be discarded. Try again shortly.', 'bbpress' ) ), 503 );
		}

		wp_send_json_error(
			bbp_admin_repair_tool_stale_run_error(),
			409
		);
	}

	if ( ! bbp_admin_repair_tool_update_run_status( $type, $run_id, $status, $action ) ) {
		$state = bbp_admin_repair_tool_get_run_state( $type, $action );
		if ( bbp_admin_repair_tool_owns_run( $state, $run_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'The tool run status could not be saved. Try again shortly.', 'bbpress' ) ), 503 );
		}

		wp_send_json_error(
			bbp_admin_repair_tool_stale_run_error(),
			409
		);
	}

	wp_send_json_success();
}

/**
 * Add completion or recovery feedback on a repair or upgrade tools page.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @return void
 */
function bbp_admin_tools_repair_upgrade_notices() {
	$type = bbp_get_admin_repair_tool_page_id();

	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! current_user_can( 'bbp_tools_' . $type . '_page' ) ) {
		return;
	}

	// A completion request and an unfinished-run notice are mutually exclusive.
	if ( ! empty( $_GET['bbp-tools-complete'] ) ) {
		if ( empty( $_GET['_wpnonce'] ) ) {
			return;
		}

		$tool_id = sanitize_key( wp_unslash( $_GET['bbp-tools-complete'] ) );
		$nonce   = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'bbpress-tools-complete' ) ) {
			return;
		}

		$tools = bbp_get_admin_repair_tools( $type );

		if ( isset( $tools[ $tool_id ] ) ) {
			$message = bbp_admin_repair_tool_notice_message(
				$tools[ $tool_id ],
				esc_html__( 'Completed successfully.', 'bbpress' )
			);
		} else {
			$message = esc_html__( 'The selected tools completed successfully.', 'bbpress' );
		}

		bbp_admin_tools_feedback( $message );
		return;
	}

	if ( ! bbp_is_get_request() || ! empty( $_GET['action'] ) || ! empty( $_GET['action2'] ) ) {
		return;
	}

	$discard        = isset( $_GET['bbp-tools-discard'] )
		? sanitize_text_field( wp_unslash( $_GET['bbp-tools-discard'] ) )
		: '';
	$discard_action = isset( $_GET['bbp-tools-discard-action'] )
		? sanitize_key( wp_unslash( $_GET['bbp-tools-discard-action'] ) )
		: 'run';
	$recoveries     = array();
	foreach ( array( 'run', 'dry-run' ) as $action ) {
		list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( ! $read || empty( $state ) ) {
			continue;
		}

		$discard_nonce = bbp_admin_repair_tool_discard_nonce_action( $state['id'], $action );
		if ( ! empty( $discard ) && $action === $discard_action && hash_equals( $state['id'], $discard ) && check_admin_referer( $discard_nonce ) ) {
			$discarded = bbp_admin_repair_tool_discard_run( $type, $state['id'], $action );
			if ( true === $discarded ) {
				bbp_admin_tools_feedback( esc_html__( 'The previous forum tool run was discarded.', 'bbpress' ) );
				continue;
			} elseif ( false === $discarded ) {
				bbp_admin_tools_feedback( esc_html__( 'The previous forum tool run could not be discarded. Try again shortly.', 'bbpress' ), 'error' );
				continue;
			}

			list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
			if ( ! $read || empty( $state ) ) {
				continue;
			}
		}
		$is_recent = bbp_admin_repair_tool_run_is_active( $state );
		if ( 'discarding' === $state['status'] ) {
			$discard_url  = bbp_admin_repair_tool_discard_url( $type, $state['id'], $action );
			$recoveries[] = array(
				'url'       => $discard_url,
				'id'        => $state['id'],
				'action'    => $action,
				'automatic' => true,
			);

			$message = ( 'dry-run' === $action )
				? esc_html__( 'Discarding the previous Dry Run of the forum tools...', 'bbpress' )
				: esc_html__( 'Discarding the previous forum tool run...', 'bbpress' );
			$message .= '<br><a href="' . esc_url( $discard_url ) . '">' . esc_html__( 'Continue', 'bbpress' ) . '</a>';
		} elseif ( $is_recent ) {
			$message = ( 'dry-run' === $action )
				? esc_html__( 'A Dry Run of the forum tools is still active.', 'bbpress' )
				: esc_html__( 'A forum tool run is still active.', 'bbpress' );
		} else {
			$url          = bbp_admin_repair_tool_continue_url( $type, $state['tools'], $state['id'], $action );
			$discard_url  = bbp_admin_repair_tool_discard_url( $type, $state['id'], $action );
			$recoveries[] = array(
				'url'       => $discard_url,
				'id'        => $state['id'],
				'action'    => $action,
				'automatic' => false,
			);

			$message = ( 'dry-run' === $action )
				? '<strong>' . esc_html__( 'A previous Dry Run of the forum tools did not finish.', 'bbpress' ) . '</strong><br>'
				: '<strong>' . esc_html__( 'A previous forum tool run did not finish.', 'bbpress' ) . '</strong><br>';
			$message .= '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Resume', 'bbpress' ) . '</a> | ';
			$message .= '<a href="' . esc_url( $discard_url ) . '">' . esc_html__( 'Discard', 'bbpress' ) . '</a>';
		}

		bbp_admin_tools_feedback( $message, 'warning', false );
	}

	if ( $recoveries ) {
		wp_enqueue_script( 'bbp-admin-tools-js' );
		wp_localize_script(
			'bbp-admin-tools-js',
			'bbpToolsRecovery',
			array(
				'url'         => admin_url( 'admin-ajax.php' ),
				'statusNonce' => wp_create_nonce( 'bbpress-tools-run-status' ),
				'type'        => $type,
				'returnUrl'   => bbp_get_admin_repair_tool_page_url( array( 'page' => 'bbp-' . $type ) ),
				'runs'        => $recoveries,
				'discard'     => __( 'Discard', 'bbpress' ),
				'discarding'  => __( 'Discarding...', 'bbpress' ),
				'error'       => __( 'The tool run could not be discarded. Try again shortly.', 'bbpress' ),
			)
		);
	}
}

/**
 * Start or resume one browser-managed Run or Dry Run.
 *
 * Page rendering only validates and saves the queue. Tool callbacks execute
 * through the AJAX runner so a slow batch cannot block the tools screen.
 *
 * @since 2.7.0 bbPress (r8331)
 * @access private
 *
 * @param string $type              Repair or upgrade tool type.
 * @param string $action            Tool action.
 * @param list<string>                       $selected_tool_ids Selected repair tool IDs.
 * @param array<string, array<string, mixed>> $registered_tools  Registered repair tools.
 * @param string $run_id            Existing run owner, or empty for a new run.
 * @return void
 */
function bbp_admin_repair_tool_start_browser_run( $type, $action, $selected_tool_ids, $registered_tools, $run_id = '' ) {
	$type = sanitize_key( $type );
	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) ) {
		bbp_admin_tools_feedback( esc_html__( 'The selected forum tools cannot run on this page.', 'bbpress' ), 'error' );
		return;
	}
	list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
	if ( ! $read ) {
		bbp_admin_tools_feedback( esc_html__( 'Saved forum tool progress could not be read. Try again shortly.', 'bbpress' ), 'error' );
		return;
	}

	$queue = array();
	foreach ( $selected_tool_ids as $tool_id ) {
		if ( isset( $registered_tools[ $tool_id ] ) && $type === $registered_tools[ $tool_id ]['type']
			&& is_callable( bbp_get_admin_repair_tool_callback( $registered_tools[ $tool_id ], $action ) ) ) {
			$queue[] = $tool_id;
		}
	}
	$queue = bbp_get_unique_array_values( $queue );
	if ( empty( $queue ) ) {
		if ( ! empty( $run_id ) && bbp_admin_repair_tool_owns_run( $state, $run_id ) ) {
			bbp_admin_repair_tool_update_run_status( $type, $run_id, 'error', $action );
			$message = esc_html__( 'An unfinished forum tool is no longer available. Restore it or discard this run.', 'bbpress' );
		} else {
			$message = esc_html__( 'None of the selected forum tools support this action.', 'bbpress' );
		}
		bbp_admin_tools_feedback( $message, 'error' );
		return;
	}

	if ( ! empty( $run_id ) ) {
		if ( ! bbp_admin_repair_tool_owns_run( $state, $run_id ) || $queue !== $state['tools'] ) {
			bbp_admin_tools_feedback( esc_html__( 'This forum tool run is no longer current.', 'bbpress' ), 'error' );
			return;
		}

		$state = bbp_admin_repair_tool_rotate_run_state( $type, $queue, $run_id, $action );
		if ( empty( $state ) ) {
			bbp_admin_tools_feedback( esc_html__( 'This forum tool run could not be resumed.', 'bbpress' ), 'error' );
			return;
		}
		$run_id = $state['id'];
	} else {
		if ( bbp_admin_repair_tool_run_is_active( $state ) ) {
			$message = 'dry-run' === $action
				? esc_html__( 'A Dry Run of the forum tools is still active.', 'bbpress' )
				: esc_html__( 'A forum tool run is still active.', 'bbpress' );
			bbp_admin_tools_feedback( $message, 'error' );
			return;
		}

		if ( ! empty( $state ) ) {
			if ( 'discarding' === $state['status'] ) {
				$message = 'dry-run' === $action
					? esc_html__( 'The previous Dry Run is still being discarded. Continue that cleanup before starting another.', 'bbpress' )
					: esc_html__( 'The previous forum tool run is still being discarded. Continue that cleanup before starting another.', 'bbpress' );
			} else {
				$message = 'dry-run' === $action
					? esc_html__( 'A previous Dry Run did not finish. Resume or discard it before starting another.', 'bbpress' )
					: esc_html__( 'A previous forum tool run did not finish. Resume or discard it before starting another.', 'bbpress' );
			}
			bbp_admin_tools_feedback( $message, 'error' );
			return;
		}
	}

	$state = bbp_admin_repair_tool_enqueue_runner( $type, $queue, $run_id, $action );
	if ( empty( $state ) ) {
		bbp_admin_tools_feedback( esc_html__( 'The forum tool run could not be started. Try again shortly.', 'bbpress' ), 'error' );
		return;
	}

	$tool         = $registered_tools[ $queue[0] ];
	$continue_url = bbp_admin_repair_tool_continue_url( $type, $queue, $state['id'], $action );
	$continue     = '<a href="' . esc_url( $continue_url ) . '">' . esc_html__( 'Continue', 'bbpress' ) . '</a>';
	$message      = bbp_admin_repair_tool_notice_message( $tool );
	$message     .= ' <span class="bbp-tools-runner"></span> <span class="hide-if-js">' . $continue . '</span>';
	bbp_admin_tools_feedback( $message, 'updated', false );
}

/**
 * Handle the processing and feedback of the admin tools page.
 *
 * @since 2.1.0 bbPress (r3884)
 *
 * @return void
 */
function bbp_admin_repair_handler() {

	// Bail if not an actionable request
	if ( ! bbp_is_get_request() ) {
		return;
	}

	// Filtering and searching must never run a selected tool action
	if ( ! empty( $_GET['filter_action'] ) || ! empty( $_GET['search_action'] ) ) {
		return;
	}

	// Bail on an ambiguous bulk-action request
	$first_button  = ! empty( $_GET['doaction'] );
	$second_button = ! empty( $_GET['doaction2'] );
	if ( $first_button && $second_button ) {
		return;
	}

	// Get the action belonging to the clicked button, or a row-action URL
	$first_action  = '';
	$second_action = '';
	if ( ! empty( $_GET['action'] ) && is_string( $_GET['action'] ) ) {
		$first_action = $_GET['action'];
	}
	if ( ! empty( $_GET['action2'] ) && is_string( $_GET['action2'] ) ) {
		$second_action = $_GET['action2'];
	}
	if ( $second_button ) {
		$action = $second_action;
	} elseif ( $first_button || ( '' !== $first_action ) ) {
		$action = $first_action;
	} else {
		$action = $second_action;
	}
	if ( '' === $action ) {
		return;
	}
	$action = sanitize_key( $action );

	// Bail if no tools were selected
	if ( empty( $_GET['checked'] ) ) {
		return;
	}

	check_admin_referer( 'bbpress-do-counts' );

	$type = bbp_get_admin_repair_tool_page_id();
	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! current_user_can( 'bbp_tools_' . $type . '_page' ) ) {
		bbp_admin_tools_feedback( esc_html__( 'You are not allowed to run forum tools on this page.', 'bbpress' ), 'error' );
		return;
	}

	// Parse list of checked repairs
	$checked_ids       = bbp_get_string_array_values( $_GET['checked'] );
	$selected_tool_ids = array_values( array_map( 'sanitize_key', $checked_ids ) );

	// Get only the tools registered for this page
	$registered_tools = bbp_get_admin_repair_tools( $type );

	$run_id = '';
	if ( isset( $_GET['bbp-tools-run'] ) && is_string( $_GET['bbp-tools-run'] ) ) {
		$run_id = sanitize_text_field( wp_unslash( $_GET['bbp-tools-run'] ) );
	}
	if ( in_array( $action, array( 'run', 'dry-run' ), true ) ) {
		bbp_admin_repair_tool_start_browser_run( $type, $action, $selected_tool_ids, $registered_tools, $run_id );
		return;
	}

	$messages = array();
	foreach ( $selected_tool_ids as $tool_id ) {
		if ( ! isset( $registered_tools[ $tool_id ] ) ) {
			continue;
		}

		$tool              = $registered_tools[ $tool_id ];
		$callbacks         = bbp_get_admin_repair_tool_callbacks( $tool );
		$tool['id']        = $tool_id;
		$tool['callback']  = isset( $callbacks['run'] ) ? $callbacks['run'] : false;
		$tool['callbacks'] = $callbacks;
		$callback          = isset( $callbacks[ $action ] ) ? $callbacks[ $action ] : false;
		$tool_title        = '';
		if ( isset( $tool['title'] ) && is_string( $tool['title'] ) ) {
			$tool_title = $tool['title'];
		}
		unset( $tool['_registered_callback'] );

		if ( ! is_callable( $callback ) ) {
			/* translators: %1$s: Repair tool title; %2$s: Action label */
			$message    = esc_html__( '%1$s does not support the %2$s action.', 'bbpress' );
			$messages[] = array( 1, sprintf( $message, $tool_title, bbp_admin_repair_tool_action_label( $action ) ) );
			continue;
		}

		$result     = bbp_admin_repair_tool_invoke_callback( $callback, $action, $tool );
		$normalized = bbp_admin_repair_tool_normalize_result( $result );
		if ( false === $normalized ) {
			/* translators: %1$s: Repair tool title; %2$s: Action label */
			$message    = esc_html__( '%1$s did not return a valid result for the %2$s action.', 'bbpress' );
			$messages[] = array( 1, sprintf( $message, $tool_title, bbp_admin_repair_tool_action_label( $action ) ) );
			continue;
		}

		$notice_class = false;
		$dismissible  = true;
		if ( is_array( $result ) ) {
			if ( isset( $result['class'] ) && is_string( $result['class'] ) ) {
				$notice_class = $result['class'];
			}
			if ( isset( $result['dismissible'] ) && is_bool( $result['dismissible'] ) ) {
				$dismissible = $result['dismissible'];
			}
		}
		$messages[] = array(
			1             => bbp_admin_repair_tool_notice_message( $tool, $normalized['message'] ),
			'class'       => $notice_class,
			'dismissible' => $dismissible,
		);
	}

	// Feedback
	if ( count( $messages ) ) {
		foreach ( $messages as $message ) {
			$class       = isset( $message['class'] ) ? $message['class'] : false;
			$dismissible = isset( $message['dismissible'] ) ? $message['dismissible'] : true;
			bbp_admin_tools_feedback( $message[1], $class, $dismissible );
		}
	}
}

/**
 * Process one repair or upgrade tool batch over AJAX.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @return void
 */
function bbp_admin_repair_ajax_handler() {
	if ( ! bbp_is_post_request() ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid request method.', 'bbpress' ) ), 405 );
	}

	$type = '';
	if ( isset( $_POST['type'] ) && is_string( $_POST['type'] ) ) {
		$type = sanitize_key( wp_unslash( $_POST['type'] ) );
	}

	if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid tool type.', 'bbpress' ) ), 400 );
	}

	if ( ! current_user_can( 'bbp_tools_' . $type . '_page' ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to run this tool.', 'bbpress' ) ), 403 );
	}

	$nonce = '';
	if ( isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
	}

	if ( ! wp_verify_nonce( $nonce, 'bbpress-tools-process' ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'The request could not be verified.', 'bbpress' ) ), 403 );
	}

	$tool_id = '';
	$run_id  = '';
	$action  = 'run';
	if ( isset( $_POST['tool'] ) && is_string( $_POST['tool'] ) ) {
		$tool_id = sanitize_key( wp_unslash( $_POST['tool'] ) );
	}
	if ( isset( $_POST['run'] ) && is_string( $_POST['run'] ) ) {
		$run_id = sanitize_text_field( wp_unslash( $_POST['run'] ) );
	}
	if ( isset( $_POST['toolAction'] ) && is_string( $_POST['toolAction'] ) ) {
		$action = sanitize_key( wp_unslash( $_POST['toolAction'] ) );
	}

	if ( ! in_array( $action, array( 'run', 'dry-run' ), true ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Invalid tool action.', 'bbpress' ) ), 400 );
	}

	$response = bbp_admin_repair_tool_process_batch( $type, $action, $tool_id, $run_id );
	if ( ! $response['success'] ) {
		$status = 500;
		if ( isset( $response['status'] ) && is_int( $response['status'] ) ) {
			$status = $response['status'];
		}
		wp_send_json_error( $response['data'], $status );
	}

	wp_send_json_success( $response['data'] );
}

/**
 * Process one registered tool batch for the browser or WP-CLI.
 *
 * The caller checks its own request and capability before reaching this shared
 * runner. The run-state owner, callback lock, worker checkpoint, and result
 * contract are the same for both transports.
 *
 * @since 2.7.0 bbPress (r8411)
 * @access private
 *
 * @param string $type    Tool type.
 * @param string $action  Run or Dry Run.
 * @param string $tool_id Registered tool ID.
 * @param string $run_id  Current run-state owner.
 * @return array<string, mixed> Success flag, response data, and error status.
 */
function bbp_admin_repair_tool_process_batch( $type, $action, $tool_id, $run_id ) {
	bbp_register_repair_tools();
	$registered_tools = bbp_get_admin_repair_tools( $type );

	list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
	if ( ! $read || ! bbp_admin_repair_tool_owns_run( $state, $run_id, $tool_id ) ) {
		return array(
			'success' => false,
			'data'    => bbp_admin_repair_tool_stale_run_error(),
			'status'  => 409
		);
	}

	if ( ! isset( $registered_tools[ $tool_id ] ) ) {
		bbp_admin_repair_tool_update_run_status( $type, $run_id, 'error', $action );
		return array(
			'success' => false,
			'data'    => array( 'message' => esc_html__( 'The requested tool is not available.', 'bbpress' ) ),
			'status'  => 404
		);
	}

	$tool              = $registered_tools[ $tool_id ];
	$callbacks         = bbp_get_admin_repair_tool_callbacks( $tool );
	$callback          = isset( $callbacks[ $action ] ) ? $callbacks[ $action ] : false;
	$tool['id']        = $tool_id;
	$tool['callback']  = isset( $callbacks['run'] ) ? $callbacks['run'] : false;
	$tool['callbacks'] = $callbacks;
	unset( $tool['_registered_callback'] );

	if ( ! is_callable( $callback ) ) {
		bbp_admin_repair_tool_update_run_status( $type, $run_id, 'error', $action );
		return array(
			'success' => false,
			'data'    => array( 'message' => esc_html__( 'The requested tool cannot be run.', 'bbpress' ) ),
			'status'  => 400
		);
	}

	$lock = bbp_admin_repair_tool_lock( $tool_id );
	if ( false === $lock ) {
		return array(
			'success' => false,
			'data'    => array(
				'code'    => 'locked',
				'message' => esc_html__( 'This tool is temporarily unavailable. Waiting to try again.', 'bbpress' )
			),
			'status'  => 409
		);
	}

	$error        = false;
	$error_status = 500;
	$title        = '';
	$message      = '';
	$lock_expired = false;

	// Recheck ownership and Pause after acquiring the callback lock
	list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
	if ( ! $read || ! bbp_admin_repair_tool_owns_run( $state, $run_id, $tool_id ) ) {
		$error = bbp_admin_repair_tool_stale_run_error();
	} elseif ( 'running' !== $state['status'] ) {
		$error = array(
			'code'    => 'paused',
			'message' => esc_html__( 'This tool run is paused. Resume to continue.', 'bbpress' )
		);
	}

	if ( false !== $error ) {
		bbp_admin_repair_tool_unlock( $lock );
		return array(
			'success' => false,
			'data'    => $error,
			'status'  => 409
		);
	}

	$previous_lock = bbp_admin_repair_tool_active_lock();
	bbp_admin_repair_tool_active_lock( $lock );
	try {
		$execution_id = 'dry-run' === $action ? $state['preview_id'] : $run_id;
		bbp_admin_repair_tool_execution_context( $action, $execution_id, $state['started'] );
		$result = bbp_admin_repair_tool_invoke_callback( $callback, $action, $tool );
		$normalized = bbp_admin_repair_tool_normalize_result( $result );
		if ( ! bbp_admin_repair_tool_refresh_lock() ) {
			$lock_expired = true;
			$normalized = array(
				'success'  => false,
				'complete' => false,
				'message'  => esc_html__( 'The tool could not continue because its exclusive lock expired. Resume to retry this batch.', 'bbpress' ),
				'batches'  => 0,
			);
		}

		// Keep the callback lock through final cache flushing and the queue save
		if ( 'run' === $action && ( false !== $normalized ) && $normalized['success'] && $normalized['complete'] && bbp_admin_repair_tool_flushes_cache( $tool ) ) {
			wp_cache_flush();
		}

		if ( false === $normalized ) {
			bbp_admin_repair_tool_update_run_status( $type, $run_id, 'error', $action );
			$error = array( 'message' => esc_html__( 'The tool did not return a valid result.', 'bbpress' ) );
		} else {
			$tool_title = '';
			if ( isset( $tool['title'] ) && ( is_string( $tool['title'] ) || is_wp_error( $tool['title'] ) ) ) {
				$tool_title = $tool['title'];
			}
			$title      = bbp_admin_repair_tool_result_message( $tool_title );
			$title      = wp_specialchars_decode( $title, ENT_QUOTES );
			$message    = bbp_admin_repair_tool_result_detail( $normalized['message'] );
			$message    = wp_specialchars_decode( $message, ENT_QUOTES );
			if ( 'dry-run' === $action ) {
				$message     = bbp_admin_repair_tool_dry_run_message(
					$message,
					$normalized['success'],
					$normalized['batches'],
					$normalized['complete']
				);
				$message = wp_specialchars_decode( $message, ENT_QUOTES );
			}

			if ( ! $normalized['success'] ) {
				if ( $lock_expired ) {
					// A replacement owner may already be working. Do not change its
					// shared queue status from this expired callback.
					$error_status = 409;
				} else {
					bbp_admin_repair_tool_update_run_status( $type, $run_id, 'error', $action );
				}
				$error = array(
					'title'   => $title,
					'message' => $message
				);
			} else {
				list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
				$queue_saved = $read && bbp_admin_repair_tool_owns_run( $state, $run_id, $tool_id );

				if ( $queue_saved ) {
					$queue_saved = bbp_admin_repair_tool_save_queue_progress( $type, $state, $run_id, $action, $normalized['complete'] );
				}

				if ( ! $queue_saved ) {
					$state = bbp_admin_repair_tool_get_run_state( $type, $action );
					if ( bbp_admin_repair_tool_owns_run( $state, $run_id ) ) {
						$error = array( 'message' => esc_html__( 'Progress could not be saved. Resume to try this batch again.', 'bbpress' ) );
					} else {
						$error_status = 409;
						$error        = bbp_admin_repair_tool_stale_run_error();
					}
				} elseif ( $normalized['complete'] && 'run' === $action ) {
					bbp_remove_pending_upgrade( $tool_id );
				}
			}
		}
	} finally {
		bbp_admin_repair_tool_execution_context( 'run', '' );
		$active_lock = bbp_admin_repair_tool_active_lock();
		bbp_admin_repair_tool_active_lock( $previous_lock );
		bbp_admin_repair_tool_unlock( $active_lock ? $active_lock : $lock );
	}

	if ( ( false !== $error ) || ( false === $normalized ) ) {
		return array(
			'success' => false,
			'data'    => $error,
			'status'  => $error_status
		);
	}

	return array(
		'success' => true,
		'data'    => array(
			'complete' => $normalized['complete'],
			'batches'  => $normalized['batches'],
			'title'    => $title,
			'message'  => $message,
			'tool'     => $tool_id
		),
		'status'  => 200
	);
}

/**
 * Get or set the shared deadline for one automatic update sequence.
 *
 * Direct automatic-tool calls retain their per-tool budget. The version
 * updater sets one request-wide deadline so several eligible tools cannot each
 * consume the complete PHP request budget.
 *
 * @since 2.7.0 bbPress (r8350)
 * @access private
 *
 * @param float|null $deadline Absolute microtime deadline, zero to clear, or null to read.
 * @return float Current absolute deadline, or zero when disabled.
 */
function bbp_admin_repair_tool_automatic_deadline( $deadline = null ) {
	/** @var float $current */
	static $current = 0.0;

	if ( null !== $deadline ) {
		$current = max( 0, (float) $deadline );
	}

	return $current;
}

/**
 * Run every batch of a repair or upgrade during a small-site update.
 *
 * Legacy callbacks complete after one call. Batched callbacks continue until
 * they report completion, fail, or reach the safety limit. An unfinished tool
 * remains available on the administration upgrade screen.
 *
 * @since 2.7.0 bbPress (r8252)
 *
 * @param string          $tool_id  Repair tool ID.
 * @param callable|string $callback Repair tool callback, or empty string when unavailable.
 * @return bool True when the tool completed, false when manual work remains.
 */
function bbp_admin_repair_tool_run_automatically( $tool_id = '', $callback = '' ) {
	$tool_id         = sanitize_key( $tool_id );
	$started         = microtime( true );
	$shared_deadline = bbp_admin_repair_tool_automatic_deadline();

	/**
	 * Filters the maximum number of automatic batches for one small-site tool.
	 *
	 * @since 2.7.0 bbPress (r8252)
	 *
	 * @param int             $batch_limit Maximum number of batches.
	 * @param string          $tool_id     Repair tool ID.
	 * @param callable|string $callback Repair tool callback, or empty string.
	 */
	$batch_limit = (int) apply_filters( 'bbp_admin_repair_tool_automatic_batch_limit', 1000, $tool_id, $callback );

	/**
	 * Filters the time budget for one tool's automatic batches.
	 *
	 * A zero value disables the time budget. Individual callbacks are allowed to
	 * finish, and the budget is checked before starting the next batch.
	 *
	 * @since 2.7.0 bbPress (r8252)
	 *
	 * @param float           $seconds  Maximum elapsed seconds.
	 * @param string          $tool_id  Repair tool ID.
	 * @param callable|string $callback Repair tool callback, or empty string.
	 */
	$time_limit = (float) apply_filters( 'bbp_admin_repair_tool_automatic_time_limit', 20, $tool_id, $callback );
	$tool_deadline = $time_limit > 0 ? $started + $time_limit : 0;
	$shared_limit  = $shared_deadline > 0 && ( ! $tool_deadline || $shared_deadline < $tool_deadline );
	$deadline      = $shared_limit ? $shared_deadline : $tool_deadline;

	if ( empty( $tool_id ) ) {
		return false;
	}

	if ( ! is_callable( $callback ) || ( $batch_limit < 1 ) ) {
		bbp_add_pending_upgrade( $tool_id );
		return false;
	}

	$lock = bbp_admin_repair_tool_lock( $tool_id );
	if ( false === $lock ) {
		bbp_add_pending_upgrade( $tool_id );
		return false;
	}

	$previous_lock = bbp_admin_repair_tool_active_lock();
	bbp_admin_repair_tool_active_lock( $lock );
	try {
		for ( $batch = 0; $batch < $batch_limit; $batch++ ) {
			if ( $deadline > 0 && microtime( true ) >= $deadline && ( $batch > 0 || $shared_limit ) ) {
				break;
			}

			$result     = call_user_func( $callback );
			$normalized = bbp_admin_repair_tool_normalize_result( $result );

			if ( ! bbp_admin_repair_tool_refresh_lock() ) {
				return false;
			}

			if ( ( false === $normalized ) || ! $normalized['success'] ) {
				bbp_add_pending_upgrade( $tool_id );
				return false;
			}

			if ( $normalized['complete'] ) {
				$pending = bbp_update_pending_upgrade( $tool_id, 'remove' );
				return $pending['saved'];
			}
		}
	} finally {
		$active_lock = bbp_admin_repair_tool_active_lock();
		bbp_admin_repair_tool_active_lock( $previous_lock );
		bbp_admin_repair_tool_unlock( $active_lock ? $active_lock : $lock );
	}

	bbp_add_pending_upgrade( $tool_id );
	return false;
}
