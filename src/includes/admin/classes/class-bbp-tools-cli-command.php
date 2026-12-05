<?php

/**
 * bbPress Repair and Upgrade WP-CLI Commands.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Manage the registered forum repair and upgrade tools.
 *
 * @since 2.7.0 bbPress (r8411)
 */
class BBP_Tools_CLI_Command {

	/**
	 * List registered repair and upgrade tools.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Limit results to repair or upgrade tools.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv, yaml, or ids. Defaults to table.
	 *
	 * @subcommand list
	 *
	 * @since 2.7.0 bbPress (r8411)
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function list_tools( $args, $assoc_args ) {
		$this->load_tools();
		$type   = $this->get_type( $assoc_args );
		$this->require_permission( $type );
		$format = bbp_get_string_arg( $assoc_args, 'format', 'table' );
		$rows   = array();

		foreach ( bbp_get_admin_repair_tools( $type ) as $id => $tool ) {
			if ( ! isset( $tool['type'] ) || ! in_array( $tool['type'], array( 'repair', 'upgrade' ), true ) ) {
				continue;
			}
			if ( ! current_user_can( 'bbp_tools_' . $tool['type'] . '_page' ) ) {
				continue;
			}

			$title = '';
			if ( isset( $tool['title'] ) && ( is_string( $tool['title'] ) || is_wp_error( $tool['title'] ) ) ) {
				$title = $tool['title'];
			}

			$rows[] = array(
				'id'          => $id,
				'type'        => $tool['type'],
				'title'       => wp_specialchars_decode( bbp_admin_repair_tool_result_message( $title ), ENT_QUOTES ),
				'overhead'    => $tool['overhead'],
				'dry_run'     => is_callable( bbp_get_admin_repair_tool_callback( $tool, 'dry-run' ) ) ? 'yes' : 'no'
			);
		}

		if ( 'ids' === $format ) {
			$ids = array();
			foreach ( $rows as $row ) {
				$ids[] = bbp_parse_string( $row['id'] );
			}
			WP_CLI::line( implode( ' ', $ids ) );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'type', 'title', 'overhead', 'dry_run' ) );
	}

	/**
	 * Run one registered repair or upgrade tool in resumable batches.
	 *
	 * The command shares saved progress with the browser tools. Repeat it after
	 * interruption, or use --max-batches to stop deliberately. Use --url for one
	 * site on multisite and --user for a forum administrator or keymaster.
	 *
	 * ## OPTIONS
	 *
	 * <tool-id>
	 * : ID reported by `wp bbp tool list`.
	 *
	 * [--dry-run]
	 * : Preview the tool without changing forum data.
	 *
	 * [--batch-size=<number>]
	 * : Work items per batch, from 1 to 1000. Defaults to the registered tool limit.
	 *
	 * [--max-batches=<number>]
	 * : Stop after this many batches. Defaults to zero, which runs until complete.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bbp tool run bbp-topic-replies --user=admin --dry-run
	 *     wp bbp tool run bbp-topic-replies --user=admin --batch-size=100 --max-batches=10
	 *
	 * @since 2.7.0 bbPress (r8411)
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function run( $args, $assoc_args ) {
		$this->load_tools();
		$tool_id = $args[0];
		$tools   = bbp_get_admin_repair_tools();
		if ( sanitize_key( $tool_id ) !== $tool_id || ! isset( $tools[ $tool_id ] ) ) {
			WP_CLI::error( __( 'The requested forum tool is not registered.', 'bbpress' ) );
		}

		$tool   = $tools[ $tool_id ];
		$type   = $tool['type'];
		$action = \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ? 'dry-run' : 'run';
		if ( ! in_array( $type, array( 'repair', 'upgrade' ), true ) || ! current_user_can( 'bbp_tools_' . $type . '_page' ) ) {
			WP_CLI::error( __( 'You are not allowed to run this forum tool. Use --user with a permitted account.', 'bbpress' ) );
		}
		if ( ! is_callable( bbp_get_admin_repair_tool_callback( $tool, $action ) ) ) {
			WP_CLI::error( __( 'This forum tool does not support the requested action.', 'bbpress' ) );
		}

		$has_batch_size      = isset( $assoc_args['batch-size'] );
		$batch_size          = bbp_get_string_arg( $assoc_args, 'batch-size' );
		$max_batches         = bbp_get_string_arg( $assoc_args, 'max-batches', '0' );
		$batch_size_int      = (int) $batch_size;
		$invalid_batch_size  = $has_batch_size && (
			! ctype_digit( $batch_size ) ||
			( $batch_size_int < 1 ) ||
			( $batch_size_int > 1000 )
		);
		$invalid_max_batches = ! ctype_digit( $max_batches );
		if ( $invalid_batch_size || $invalid_max_batches ) {
			WP_CLI::error( __( 'Choose a batch size from 1 to 1000 and a whole-number batch limit.', 'bbpress' ) );
		}

		$flush_runtime = function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' );
		if ( wp_using_ext_object_cache() && ! $flush_runtime && 1 !== (int) $max_batches ) {
			WP_CLI::error( __( 'This object cache cannot clear process-local data. Use --max-batches=1 and repeat the command to keep memory bounded.', 'bbpress' ) );
		}

		list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $type, false, $action );
		if ( ! $read ) {
			WP_CLI::error( __( 'Saved forum tool progress could not be read.', 'bbpress' ) );
		}
		if ( $state ) {
			if ( array( $tool_id ) !== $state['tools'] || bbp_admin_repair_tool_run_is_active( $state ) || 'discarding' === $state['status'] ) {
				WP_CLI::error( __( 'Another forum tool run is active or unfinished. Check `wp bbp tool status` before continuing.', 'bbpress' ) );
			}
			$state = bbp_admin_repair_tool_rotate_run_state( $type, array( $tool_id ), $state['id'], $action );
		} else {
			$state = bbp_admin_repair_tool_save_run_state( $type, array( $tool_id ), '', 'running', false, $action );
		}
		if ( ! $state ) {
			WP_CLI::error( __( 'The forum tool run could not be started or resumed.', 'bbpress' ) );
		}

		$limit = null;
		if ( $has_batch_size ) {
			$limit = static function ( $size, $id ) use ( $tool_id, $batch_size_int ) {
				return $tool_id === $id ? $batch_size_int : $size;
			};
			add_filter( 'bbp_admin_repair_tool_batch_size', $limit, PHP_INT_MAX, 2 );
		}

		try {
			for ( $batch = 0; ; ++$batch ) {
				$response = bbp_admin_repair_tool_process_batch( $type, $action, $tool_id, $state['id'] );
				$data     = is_array( $response['data'] ) ? $response['data'] : array();
				if ( ! $response['success'] ) {
					$message = isset( $data['message'] ) ? bbp_parse_string( $data['message'] ) : '';
					if ( '' === $message ) {
						$message = __( 'The forum tool could not continue.', 'bbpress' );
					}
					WP_CLI::error( $message );
				}

				$title   = isset( $data['title'] ) ? bbp_parse_string( $data['title'] ) : '';
				$message = isset( $data['message'] ) ? bbp_parse_string( $data['message'] ) : '';
				WP_CLI::log( $title . ': ' . $message );

				// Bound process-local cache growth without flushing shared caches.
				if ( $flush_runtime ) {
					wp_cache_flush_runtime();
				} elseif ( ! wp_using_ext_object_cache() ) {
					wp_cache_flush();
				}

				if ( ! empty( $data['complete'] ) ) {
					WP_CLI::success( __( 'Forum tool complete.', 'bbpress' ) );
					break;
				}
				if ( $max_batches && ( $batch + 1 ) >= (int) $max_batches ) {
					if ( ! bbp_admin_repair_tool_update_run_status( $type, $state['id'], 'paused', $action ) ) {
						WP_CLI::error( __( 'The forum tool progress could not be paused.', 'bbpress' ) );
					}
					WP_CLI::success( __( 'Forum tool progress saved. Run the same command to resume.', 'bbpress' ) );
					break;
				}
			}
		} finally {
			if ( null !== $limit ) {
				remove_filter( 'bbp_admin_repair_tool_batch_size', $limit, PHP_INT_MAX );
			}
		}
	}

	/**
	 * Show saved browser or CLI run progress for this site.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Limit results to repair or upgrade tools.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv, or yaml. Defaults to table.
	 *
	 * @since 2.7.0 bbPress (r8411)
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$this->load_tools();
		$type   = $this->get_type( $assoc_args );
		$this->require_permission( $type );
		$format = bbp_get_string_arg( $assoc_args, 'format', 'table' );
		$types  = $type ? array( $type ) : array( 'repair', 'upgrade' );
		$rows   = array();

		foreach ( $types as $current_type ) {
			if ( ! current_user_can( 'bbp_tools_' . $current_type . '_page' ) ) {
				continue;
			}
			foreach ( array( 'run', 'dry-run' ) as $action ) {
				list( $read, $state ) = bbp_admin_repair_tool_read_run_state( $current_type, false, $action );
				if ( ! $read ) {
					WP_CLI::error( __( 'Saved forum tool progress could not be read.', 'bbpress' ) );
				}
				if ( $state ) {
					$rows[] = array(
						'type'    => $current_type,
						'action'  => $action,
						'tool'    => $state['tools'][0],
						'status'  => $state['status'],
						'updated' => gmdate( 'Y-m-d H:i:s', $state['updated'] )
					);
				}
			}
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'type', 'action', 'tool', 'status', 'updated' ) );
	}

	/**
	 * Load the admin tool registry for a WP-CLI request.
	 *
	 * @since 2.7.0 bbPress (r8411)
	 * @access private
	 * @return void
	 */
	private function load_tools() {
		require_once bbpress()->includes_dir . 'admin/actions.php';
		bbp_setup_admin();
		bbp_register_repair_tools();
	}

	/**
	 * Validate an optional tool type.
	 *
	 * @since 2.7.0 bbPress (r8411)
	 * @access private
	 *
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @return string Repair, upgrade, or an empty string.
	 */
	private function get_type( $assoc_args ) {
		$type = isset( $assoc_args['type'] ) ? $assoc_args['type'] : '';
		if ( '' !== $type && ! in_array( $type, array( 'repair', 'upgrade' ), true ) ) {
			WP_CLI::error( __( 'Choose repair or upgrade for --type.', 'bbpress' ) );
		}
		return $type;
	}

	/**
	 * Require access to the requested tool type.
	 *
	 * @since 2.7.0 bbPress (r8411)
	 * @access private
	 *
	 * @param string $type Repair, upgrade, or an empty string for both.
	 * @return void
	 */
	private function require_permission( $type ) {
		$allowed = $type
			? current_user_can( 'bbp_tools_' . $type . '_page' )
			: ( current_user_can( 'bbp_tools_repair_page' ) || current_user_can( 'bbp_tools_upgrade_page' ) );
		if ( ! $allowed ) {
			WP_CLI::error( __( 'You are not allowed to access forum tools. Use --user with a permitted account.', 'bbpress' ) );
		}
	}
}
