<?php

/**
 * bbPress Converter Base Class.
 *
 * Based on the hard work of Adam Ellis.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BBP_Converter_Base' ) ) :
/**
 * Base class to be extended by specific individual importers.
 *
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @since 2.1.0 bbPress (r3816)
 */
abstract class BBP_Converter_Base {

	/**
	 * Field mapping used during conversion.
	 *
	 * @var array<int, array<string, string>>
	 */
	protected $field_map = array();

	/**
	 * Connection to the WordPress database.
	 *
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * Connection to the source database.
	 *
	 * @var BBP_Converter_DB|null
	 */
	protected $opdb;

	/**
	 * Whether to stop conversion on error.
	 *
	 * @var bool|int
	 */
	protected $halt = 0;

	/**
	 * Maximum rows converted per batch. Defaults to 100.
	 *
	 * @var int
	 */
	protected $max_rows = 100;

	/**
	 * Cached topic to forum ID mappings.
	 *
	 * @var array<int|string, int|string>
	 */
	protected $map_topicid_to_forumid = array();

	/**
	 * Cached source to destination forum ID mappings.
	 *
	 * @var array<int|string, int|string>
	 */
	protected $map_forumid = array();

	/**
	 * Cached source to destination topic ID mappings.
	 *
	 * @var array<int|string, int|string>
	 */
	protected $map_topicid = array();

	/**
	 * Cached source to destination reply ID mappings.
	 *
	 * @var array<int|string, int|string>
	 */
	protected $map_reply_to = array();

	/**
	 * Cached source to destination user ID mappings.
	 *
	 * @var array<int|string, int|string>
	 */
	protected $map_userid = array();

	/**
	 * Character set of the WordPress database.
	 *
	 * @var string
	 */
	public $charset = '';

	/**
	 * Whether the converter mapping table exists.
	 *
	 * @var boolean
	 */
	public $sync_table = false;

	/**
	 * Converter mapping table name.
	 *
	 * @var string
	 */
	public $sync_table_name = '';

	/**
	 * Whether to convert users. Defaults to false.
	 *
	 * @var bool
	 */
	public $convert_users = false;

	/**
	 * Whether to remove old converter data. Defaults to false.
	 *
	 * @var bool
	 */
	public $clean = false;

	/**
	 * BBCode parser property overrides.
	 *
	 * @var array<string, mixed>
	 */
	public $bbcode_parser_properties = array();

	/** Methods ***************************************************************/

	/**
	 * This is the constructor and it connects to the platform databases.
	 */
	public function __construct() {
		$this->init();
		$this->setup_globals();
	}

	/**
	 * Initialize the converter
	 *
	 * @since 2.6.0 bbPress (r6456)
	 *
	 * @return void
	 */
	private function init() {

		/** BBCode Parse Properties *******************************************/

		// Setup smiley URL & path
		$this->bbcode_parser_properties = array(
			'smiley_url' => includes_url( 'images/smilies' ),
			'smiley_dir' => '/' . WPINC . '/images/smilies'
		);

		/** Sanitize Options **************************************************/

		$this->clean         = ! empty( $_POST['_bbp_converter_clean'] );
		$this->convert_users = current_user_can( 'bbp_tools_import_users' ) && (bool) get_option( '_bbp_converter_convert_users', false );
		$this->halt          = (bool) get_option( '_bbp_converter_halt',          0     );
		$this->max_rows      = bbp_parse_int( get_option( '_bbp_converter_rows',          100   ) );

		/** Sanitize Connection ***********************************************/

		$db_user   = $this->string_option( '_bbp_converter_db_user',   DB_USER     );
		$db_pass   = $this->string_option( '_bbp_converter_db_pass',   DB_PASSWORD );
		$db_name   = $this->string_option( '_bbp_converter_db_name',   DB_NAME     );
		$db_host   = $this->string_option( '_bbp_converter_db_server', DB_HOST     );
		$db_port   = $this->string_option( '_bbp_converter_db_port',   ''          );
		$db_prefix = $this->string_option( '_bbp_converter_db_prefix', ''          );

		// Maybe add port to server
		if ( ! empty( $db_port ) && ! empty( $db_host ) && ! strstr( $db_host, ':' ) ) {
			$db_host = "{$db_host}:{$db_port}";
		}

		/** Get database connections ******************************************/

		// Setup WordPress Database
		$this->wpdb = bbp_db();

		// Setup old forum Database
		$this->opdb = new BBP_Converter_DB( $db_user, $db_pass, $db_name, $db_host );

		// Maybe setup the database prefix
		$this->opdb->prefix = $db_prefix;

		/**
		 * Don't wp_die() uncontrollably
		 */
		$this->wpdb->show_errors( false );
		$this->opdb->show_errors( false );

		/**
		 * Syncing
		 */
		$this->sync_table_name = $this->wpdb->prefix . 'bbp_converter_translator';
		$this->sync_table      = $this->sync_table_name === $this->wpdb->get_var( "SHOW TABLES LIKE '{$this->sync_table_name}'" )
			? true
			: false;

		/**
		 * Character set
		 */
		$this->charset = ! empty( $this->wpdb->charset )
			? $this->wpdb->charset
			: 'UTF8';

		/**
		 * Default mapping.
		 */

		/** Forum Section *****************************************************/

		$this->field_map[] = array(
			'to_type'      => 'forum',
			'to_fieldname' => 'post_status',
			'default'      => 'publish'
		);
		$this->field_map[] = array(
			'to_type'      => 'forum',
			'to_fieldname' => 'comment_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'forum',
			'to_fieldname' => 'ping_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'forum',
			'to_fieldname' => 'post_type',
			'default'      => 'forum'
		);

		/** Topic Section *****************************************************/

		$this->field_map[] = array(
			'to_type'      => 'topic',
			'to_fieldname' => 'post_status',
			'default'      => 'publish'
		);
		$this->field_map[] = array(
			'to_type'      => 'topic',
			'to_fieldname' => 'comment_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'topic',
			'to_fieldname' => 'ping_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'topic',
			'to_fieldname' => 'post_type',
			'default'      => 'topic'
		);

		/** Post Section ******************************************************/

		$this->field_map[] = array(
			'to_type'      => 'reply',
			'to_fieldname' => 'post_status',
			'default'      => 'publish'
		);
		$this->field_map[] = array(
			'to_type'      => 'reply',
			'to_fieldname' => 'comment_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'reply',
			'to_fieldname' => 'ping_status',
			'default'      => 'closed'
		);
		$this->field_map[] = array(
			'to_type'      => 'reply',
			'to_fieldname' => 'post_type',
			'default'      => 'reply'
		);

		/** User Section ******************************************************/

		$this->field_map[] = array(
			'to_type'      => 'user',
			'to_fieldname' => 'role',
			'default'      => $this->string_option( 'default_role' )
		);
	}

	/**
	 * Return a converter setting as a string.
	 *
	 * Use the supplied default for non-scalar values, including objects that
	 * could be converted to strings. Converter settings expect scalar values.
	 *
	 * @since 2.7.0 bbPress (r8655)
	 *
	 * @param string $name    Option name.
	 * @param string $default Value used when the option is not scalar.
	 * @return string Converter setting.
	 */
	private function string_option( $name, $default = '' ) {
		$value = get_option( $name, $default );

		return is_scalar( $value ) ? (string) $value : $default;
	}

	/**
	 * Read a scalar value from an imported row as text.
	 *
	 * Imported rows use scalar database fields. Do not convert unexpected
	 * objects to strings.
	 *
	 * @since 2.7.0 bbPress (r8655)
	 *
	 * @param array<string, mixed> $row Source row.
	 * @param string               $key Column name.
	 * @return string Source value, or an empty string when it is unavailable.
	 */
	protected function row_string( $row, $key ) {
		$value = isset( $row[ $key ] ) ? $row[ $key ] : null;

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Setup global values.
	 *
	 * @return void
	 */
	public function setup_globals() {}

	/**
	 * Setup fields that require an active source database connection.
	 *
	 * @since 2.6.18 bbPress (r7589)
	 *
	 * @return void
	 */
	protected function setup_source_fields() {}

	/**
	 * Convert Forums.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_forums( $start = 1 ) {
		return $this->convert_table( 'forum', $start );
	}

	/**
	 * Convert Topics / Threads.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_topics( $start = 1 ) {
		return $this->convert_table( 'topic', $start );
	}

	/**
	 * Convert Posts.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_replies( $start = 1 ) {
		return $this->convert_table( 'reply', $start );
	}

	/**
	 * Convert Users.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_users( $start = 1 ) {
		return $this->convert_table( 'user', $start );
	}

	/**
	 * Convert Topic Tags.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_tags( $start = 1 ) {
		return $this->convert_table( 'tags', $start );
	}

	/**
	 * Convert Forum Subscriptions.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_forum_subscriptions( $start = 1 ) {
		return $this->convert_table( 'forum_subscriptions', $start );
	}

	/**
	 * Convert Topic Subscriptions.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_topic_subscriptions( $start = 1 ) {
		return $this->convert_table( 'topic_subscriptions', $start );
	}

	/**
	 * Convert Favorites.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_favorites( $start = 1 ) {
		return $this->convert_table( 'favorites', $start );
	}

	/**
	 * Convert Table.
	 *
	 * @since 2.1.0 bbPress (r3816) Connects to the source database when conversion begins.
	 *
	 * @param string $to_type Destination object type.
	 * @param int    $start   Starting row offset.
	 * @return bool True when no source rows were processed in this batch.
	 */
	public function convert_table( $to_type, $start ) {
		// Without account import, do not create users or user engagements.
		if ( ! $this->convert_users && in_array( $to_type, array( 'user', 'forum_subscriptions', 'topic_subscriptions', 'favorites' ), true ) ) {
			return true;
		}

		// Connect to the source database only when conversion begins. This keeps
		// first-login password upgrades independent of the source database.
		$source_db = $this->opdb;
		if ( ! $source_db || ! $source_db->db_connect( false ) ) {
			$error = new WP_Error( 'bbp_converter_db_connection_failed', esc_html__( 'Database connection failed.', 'bbpress' ) );
			wp_send_json_error( $error );
		}

		// Setup fields that depend on the connected source schema.
		$this->setup_source_fields();

		// Set some defaults
		$has_insert     = false;
		$from_tablename = '';
		$field_list     = $from_tables = $tablefield_array = array();

		// Toggle Table Name based on $to_type (destination)
		switch ( $to_type ) {
			case 'user' :
				$tablename = $this->wpdb->users;
				break;

			case 'tags' :
				$tablename = '';
				break;

			case 'forum_subscriptions' :
				$tablename = $this->wpdb->postmeta;
				break;

			case 'topic_subscriptions' :
				$tablename = $this->wpdb->postmeta;
				break;

			case 'favorites' :
				$tablename = $this->wpdb->postmeta;
				break;

			default :
				$tablename = $this->wpdb->posts;
		}

		// Get the fields from the destination table
		if ( ! empty( $tablename ) ) {
			$tablefield_array = $this->get_fields( $tablename );
		}

		/** Step 1 ************************************************************/

		// Loop through the field maps, and look for to_type matches
		foreach ( $this->field_map as $item ) {

			// Yay a match, and we have a from table, too
			if ( ( $item['to_type'] === $to_type ) && ! empty( $item['from_tablename'] ) ) {

				// $from_tablename was set from a previous loop iteration
				if ( ! empty( $from_tablename ) ) {

					// Doing some joining
					if ( ! in_array( $item['from_tablename'], $from_tables, true ) && in_array( $item['join_tablename'], $from_tables, true ) ) {
						$from_tablename .= ' ' . $item['join_type'] . ' JOIN ' . $source_db->prefix . $item['from_tablename'] . ' AS ' . $item['from_tablename'] . ' ' . $item['join_expression'];
					}

				// $from_tablename needs to be set
				} else {
					$from_tablename = $item['from_tablename'] . ' AS ' . $item['from_tablename'];
				}

				// Specific FROM expression data used
				if ( ! empty( $item['from_expression'] ) ) {

					// No 'WHERE' in expression
					if ( stripos( $from_tablename, 'WHERE' ) === false ) {
						$from_tablename .= ' ' . $item['from_expression'];

					// 'WHERE' in expression, so replace with 'AND'
					} else {
						$from_tablename .= ' ' . str_replace( 'WHERE', 'AND', $item['from_expression'] );
					}
				}

				// Add tablename and fieldname to arrays, formatted for querying
				$from_tables[] = $item['from_tablename'];
				$field_list[]  = 'convert(' . $item['from_tablename'] . '.' . $item['from_fieldname'] . ' USING "' . $this->charset . '") AS ' . $item['from_fieldname'];
			}
		}

		/** Step 2 ************************************************************/

		// We have a $from_tablename, so we want to get some data to convert
		if ( ! empty( $from_tablename ) ) {

			// Update rows
			if ( ! $this->count_rows_by_table( "{$source_db->prefix}{$from_tablename}" ) ) {
				$error = new WP_Error( 'bbp_converter_source_query_failed', esc_html__( 'Could not read the source database.', 'bbpress' ) );
				wp_send_json_error( $error );
			}

			// Get some data from the old forums
			$field_list  = array_unique( $field_list );
			$fields      = implode( ',', $field_list );
			$forum_query = "SELECT {$fields} FROM {$source_db->prefix}{$from_tablename} LIMIT {$start}, {$this->max_rows}";

			// Set this query as the last one ran
			$this->update_query( $forum_query );

			// Get results as an array
			$forum_array = $source_db->get_results( $forum_query, ARRAY_A );
			if ( ! is_array( $forum_array ) || ! empty( $source_db->last_error ) ) {
				$error = new WP_Error( 'bbp_converter_source_query_failed', esc_html__( 'Could not read the source database.', 'bbpress' ) );
				wp_send_json_error( $error );
			}

			// Query returned some results
			if ( ! empty( $forum_array ) ) {

				// Loop through results
				foreach ( (array) $forum_array as $forum ) {

					// Reset some defaults
					$insert_post = $insert_postmeta = $insert_data = array();

					// Loop through field map, again...
					foreach ( $this->field_map as $row ) {

						// Types match and to_fieldname is present. This means
						// we have some work to do here.
						if ( ( $row['to_type'] === $to_type ) && isset( $row['to_fieldname'] ) ) {

							// This row has a destination that matches one of the
							// columns in this table.
							if ( in_array( $row['to_fieldname'], $tablefield_array, true ) ) {
								// Source user IDs must not claim existing WordPress accounts.
								if ( ( 'post_author' === $row['to_fieldname'] ) && ! $this->convert_users ) {
									$insert_post['post_author'] = 0;

								// Allows us to set default fields.
								} elseif ( isset( $row['default'] ) ) {
									$insert_post[ $row['to_fieldname'] ] = $row['default'];

								// Translates a field from the old forum.
								} elseif ( isset( $row['callback_method'] ) ) {
									if ( ( 'callback_userid' === $row['callback_method'] ) && ( false === $this->convert_users ) ) {
										$insert_post[ $row['to_fieldname'] ] = 0;
									} else {
										$insert_post[ $row['to_fieldname'] ] = $this->call_field_callback( $row['callback_method'], $forum[ $row['from_fieldname'] ], $forum );
									}

								// Maps the field from the old forum.
								} else {
									$insert_post[ $row['to_fieldname'] ] = $forum[ $row['from_fieldname'] ];
								}

							// Destination field is not empty, so we might need
							// to do some extra work or set a default.
							} elseif ( ! empty( $row['to_fieldname'] ) ) {

								// Allows us to set default fields.
								if ( isset( $row['default'] ) ) {
									$insert_postmeta[ $row['to_fieldname'] ] = $row['default'];

								// Translates a field from the old forum.
								} elseif ( isset( $row['callback_method'] ) ) {
									if ( ( 'callback_userid' === $row['callback_method'] ) && ( false === $this->convert_users ) ) {
										$insert_postmeta[ $row['to_fieldname'] ] = 0;
									} else {
										$insert_postmeta[ $row['to_fieldname'] ] = $this->call_field_callback( $row['callback_method'], $forum[ $row['from_fieldname'] ], $forum );
									}

								// Maps the field from the old forum.
								} else {
									$insert_postmeta[ $row['to_fieldname'] ] = $forum[ $row['from_fieldname'] ];
								}
							}
						}
					}

					/** Step 3 ************************************************/

					// Something to insert into the destination field
					if ( count( $insert_post ) > 0 || ( 'tags' === $to_type && count( $insert_postmeta ) > 0 ) ) {

						switch ( $to_type ) {

							/** New user **************************************/

							case 'user' :
								$user_login = bbp_get_string_arg( $insert_post, 'user_login' );
								$user_email = bbp_get_string_arg( $insert_post, 'user_email' );
								if ( username_exists( $user_login ) ) {
									$user_login = "imported_{$user_login}";
								}

								if ( email_exists( $user_email ) ) {
									$user_email = "imported_{$user_email}";
								}
								$insert_post['user_login'] = $user_login;
								$insert_post['user_email'] = $user_email;

								if ( empty( $insert_post['user_pass'] ) ) {
									$insert_post['user_pass'] = wp_generate_password();
								}

								// Internally re-calls _exists() checks above.
								// Also checks for existing nicename.
								$post_id = wp_insert_user( $insert_post );

								if ( is_numeric( $post_id ) ) {
									foreach ( $insert_postmeta as $key => $value ) {
										add_user_meta( $post_id, $key, $value, true );

										if ( '_id' === substr( $key, -3 ) && ( true === $this->sync_table ) ) {
											$this->wpdb->insert(
												$this->sync_table_name,
												array(
													'value_type' => 'user',
													'value_id'   => $post_id,
													'meta_key'   => $key,
													'meta_value' => $value
												)
											);
										}
									}
								}
								break;

							/** New Topic-Tag *********************************/

							case 'tags' :
								$object_id = bbp_parse_int( isset( $insert_postmeta['objectid'] ) ? $insert_postmeta['objectid'] : 0 );
								$name      = bbp_get_string_arg( $insert_postmeta, 'name' );
								$post_id   = wp_set_object_terms( $object_id, $name, 'topic-tag', true );
								$term      = get_term_by( 'name', $name, 'topic-tag');
								if ( false !== $term ) {
									wp_update_term(
										$term->term_id,
										'topic-tag',
										array(
											'description' => bbp_get_string_arg( $insert_postmeta, 'description' ),
											'slug'        => bbp_get_string_arg( $insert_postmeta, 'slug' )
										)
									);
								}
								break;

							/** Forum Subscriptions ***************************/

							case 'forum_subscriptions' :
								$user_id = $insert_post['user_id'];
								$items   = wp_list_pluck( $insert_postmeta, '_bbp_forum_subscriptions' );
								if ( is_numeric( $user_id ) && ! empty( $items ) ) {
									foreach ( $items as $value ) {

										// Maybe string with commas
										$value = is_string( $value )
											? explode( ',', $value )
											: (array) $value;

										// Add user ID to forums subscribed users
										foreach ( $value as $fav ) {
											bbp_add_user_subscription( $user_id, $this->callback_forumid( $fav ) );
										}
									}
								}
								break;

							/** Subscriptions *********************************/

							case 'topic_subscriptions' :
								$user_id = $insert_post['user_id'];
								$items   = wp_list_pluck( $insert_postmeta, '_bbp_subscriptions' );
								if ( is_numeric( $user_id ) && ! empty( $items ) ) {
									foreach ( $items as $value ) {

										// Maybe string with commas
										$value = is_string( $value )
											? explode( ',', $value )
											: (array) $value;

										// Add user ID to topics subscribed users
										foreach ( $value as $fav ) {
											bbp_add_user_subscription( $user_id, $this->callback_topicid( $fav ) );
										}
									}
								}
								break;

							/** Favorites *************************************/

							case 'favorites' :
								$user_id = $insert_post['user_id'];
								$items   = wp_list_pluck( $insert_postmeta, '_bbp_favorites' );
								if ( is_numeric( $user_id ) && ! empty( $items ) ) {
									foreach ( $items as $value ) {

										// Maybe string with commas
										$value = is_string( $value )
											? explode( ',', $value )
											: (array) $value;

										// Add user ID to topics favorited users
										foreach ( $value as $fav ) {
											bbp_add_user_favorite( $user_id, $this->callback_topicid( $fav ) );
										}
									}
								}
								break;

							/** Forum, Topic, Reply ***************************/

							default :
								$post_id = $this->insert_post( $insert_post );

								if ( is_numeric( $post_id ) ) {
									foreach ( $insert_postmeta as $key => $value ) {
										add_post_meta( $post_id, $key, $value, true );

										/**
										 * If we are using the sync_table add
										 * the meta '_id' keys to the table
										 *
										 * Forums:  _bbp_old_forum_id         // The old forum ID
										 *          _bbp_old_forum_parent_id  // The old forum parent ID
										 *
										 * Topics:  _bbp_forum_id             // The new forum ID
										 *          _bbp_old_topic_id         // The old topic ID
										 *          _bbp_old_closed_status_id // The old topic open/closed status
										 *          _bbp_old_sticky_status_id // The old topic sticky status
										 *
										 * Replies: _bbp_forum_id             // The new forum ID
										 *          _bbp_topic_id             // The new topic ID
										 *          _bbp_old_reply_id         // The old reply ID
										 *          _bbp_old_reply_to_id      // The old reply to ID
										 */
										if ( '_id' === substr( $key, -3 ) && ( true === $this->sync_table ) ) {
											$this->wpdb->insert(
												$this->sync_table_name,
												array(
													'value_type' => 'post',
													'value_id'   => $post_id,
													'meta_key'   => $key,
													'meta_value' => $value
												)
											);
										}

										/**
										 * Replies need to save their old reply_to ID for
										 * hierarchical replies association. Later we update
										 * the _bbp_reply_to value with the new bbPress
										 * value using convert_reply_to_parents()
										 */
										if ( ( 'reply' === $to_type ) && ( '_bbp_old_reply_to_id' === $key ) ) {
											add_post_meta( $post_id, '_bbp_reply_to', $value );
										}
									}
								}
								break;
						}
						$has_insert = true;
					}
				}
			}
		}

		return ! $has_insert;
	}

	/**
	 * Call a field-map callback with its source value and row.
	 *
	 * @since 2.7.0 bbPress (r8625)
	 *
	 * @param mixed $method Callback method name.
	 * @param mixed $value Source field value.
	 * @param array<array-key, mixed> $row Source row.
	 * @return mixed Callback result.
	 */
	private function call_field_callback( $method, $value, $row ) {
		$callback = array( $this, $method );
		if ( ! is_callable( $callback ) ) {
			throw new BadMethodCallException( 'Invalid converter field callback.' );
		}

		return call_user_func_array( $callback, array( $value, $row ) );
	}

	/**
	 * Insert a converted post without changing imported counts.
	 *
	 * Converter field maps include the source forum and topic counts. Prevent
	 * post-status transition callbacks from incrementing those counts again as
	 * each converted topic and reply is inserted.
	 *
	 * @since 2.6.18 bbPress (r7601)
	 *
	 * @param array<string, mixed> $post_data Converted post data.
	 * @return int|WP_Error Post ID on success, WP_Error on failure.
	 */
	protected function insert_post( $post_data = array() ) {
		// Keep safe source formatting without trusting imported HTML.
		foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
			if ( isset( $post_data[ $field ] ) ) {
				$content             = bbp_get_string_arg( $post_data, $field );
				$post_data[ $field ] = wp_kses_post( $content );
			}
		}
		if ( isset( $post_data['post_title'] ) ) {
			$title                   = bbp_get_string_arg( $post_data, 'post_title' );
			$post_data['post_title'] = wp_strip_all_tags( $title );
		}

		$suppress_count_updates = false === has_filter( 'bbp_pre_update_counts_on_transition_post_status', '__return_false' );
		$suppress_notifications = false === has_filter( 'bbp_is_moderation_notifications_active', '__return_false' );
		$suppress_mentions      = false === has_filter( 'bbp_is_mention_notifications_active', '__return_false' );

		if ( $suppress_count_updates ) {
			add_filter( 'bbp_pre_update_counts_on_transition_post_status', '__return_false' );
		}

		if ( $suppress_notifications ) {
			add_filter( 'bbp_is_moderation_notifications_active', '__return_false' );
		}

		bbp_suspend_moderation_notifications();
		if ( $suppress_mentions ) {
			add_filter( 'bbp_is_mention_notifications_active', '__return_false' );
		}

		try {
			$post_id = wp_insert_post( $post_data, true );
		} finally {
			bbp_resume_moderation_notifications();
			if ( $suppress_mentions ) {
				remove_filter( 'bbp_is_mention_notifications_active', '__return_false' );
			}

			if ( $suppress_count_updates ) {
				remove_filter( 'bbp_pre_update_counts_on_transition_post_status', '__return_false' );
			}

			if ( $suppress_notifications ) {
				remove_filter( 'bbp_is_moderation_notifications_active', '__return_false' );
			}
		}

		return $post_id;
	}

	/**
	 * This method converts old forum hierarchy to new bbPress hierarchy.
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_forum_parents( $start = 1 ) {
		$has_update = false;
		$count_query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value > 0",           '_bbp_old_forum_parent_id' )
			: $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0", '_bbp_old_forum_parent_id' );
		$query      = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value > 0 ORDER BY value_id, meta_id LIMIT {$start}, {$this->max_rows}",           '_bbp_old_forum_parent_id' )
			: $this->wpdb->prepare( "SELECT post_id AS value_id, meta_value FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0 ORDER BY post_id, meta_id LIMIT {$start}, {$this->max_rows}", '_bbp_old_forum_parent_id' );

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$parent_id = $this->callback_forumid( $row->meta_value );
			$this->query( $this->wpdb->prepare( "UPDATE {$this->wpdb->posts} SET post_parent = %d WHERE ID = %d LIMIT 1", $parent_id, $row->value_id ) );
			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts old topic stickies to new bbPress stickies.
	 *
	 * @since 2.5.0 bbPress (r5170)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_topic_stickies( $start = 1 ) {
		$has_update = false;
		$count_query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s",           '_bbp_old_sticky_status_id', 'sticky' )
			: $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_bbp_old_sticky_status_id', 'sticky' );
		$query      = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s ORDER BY value_id, meta_id LIMIT {$start}, {$this->max_rows}",           '_bbp_old_sticky_status_id', 'sticky' )
			: $this->wpdb->prepare( "SELECT post_id AS value_id, meta_value FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id, meta_id LIMIT {$start}, {$this->max_rows}", '_bbp_old_sticky_status_id', 'sticky' );

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$topic_id = bbp_parse_int( $row->value_id );
			if ( $topic_id <= 0 ) {
				continue;
			}
			bbp_stick_topic( $topic_id );
			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts old topic super stickies to new bbPress super stickies.
	 *
	 * @since 2.5.0 bbPress (r5170)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_topic_super_stickies( $start = 1 ) {
		$has_update = false;
		$count_query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s",           '_bbp_old_sticky_status_id', 'super-sticky' )
			: $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_bbp_old_sticky_status_id', 'super-sticky' );
		$query      = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s ORDER BY value_id, meta_id LIMIT {$start}, {$this->max_rows}",           '_bbp_old_sticky_status_id', 'super-sticky' )
			: $this->wpdb->prepare( "SELECT post_id AS value_id, meta_value FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id, meta_id LIMIT {$start}, {$this->max_rows}", '_bbp_old_sticky_status_id', 'super-sticky' );

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$topic_id = bbp_parse_int( $row->value_id );
			if ( $topic_id <= 0 ) {
				continue;
			}
			$super = true;
			bbp_stick_topic( $topic_id, $super );
			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts old closed topics to bbPress closed topics.
	 *
	 * @since 2.6.0 bbPress (r5425)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_topic_closed_topics( $start = 1 ) {
		$has_update = false;
		$count_query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s",           '_bbp_old_closed_status_id', 'closed' )
			: $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_bbp_old_closed_status_id', 'closed' );
		$query      = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s ORDER BY value_id, meta_id LIMIT {$start}, {$this->max_rows}",           '_bbp_old_closed_status_id', 'closed' )
			: $this->wpdb->prepare( "SELECT post_id AS value_id, meta_value FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id, meta_id LIMIT {$start}, {$this->max_rows}", '_bbp_old_closed_status_id', 'closed' );

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$topic_id = bbp_parse_int( $row->value_id );
			if ( $topic_id <= 0 ) {
				continue;
			}
			bbp_close_topic( $topic_id );
			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts old reply_to post id to new bbPress reply_to post id.
	 *
	 * @since 2.4.0 bbPress (r5093)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_reply_to_parents( $start = 1 ) {
		$has_update = false;
		$count_query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value > 0",           '_bbp_old_reply_to_id' )
			: $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0", '_bbp_old_reply_to_id' );
		$query      = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value > 0 ORDER BY value_id, meta_id LIMIT {$start}, {$this->max_rows}",           '_bbp_old_reply_to_id' )
			: $this->wpdb->prepare( "SELECT post_id AS value_id, meta_value FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0 ORDER BY post_id, meta_id LIMIT {$start}, {$this->max_rows}", '_bbp_old_reply_to_id' );

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$reply_to = $this->callback_reply_to( $row->meta_value );
			$this->query( $this->wpdb->prepare( "UPDATE {$this->wpdb->postmeta} SET meta_value = %s WHERE meta_key = %s AND post_id = %d LIMIT 1", $reply_to, '_bbp_reply_to', $row->value_id ) );
			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts anonymous topics.
	 *
	 * @since 2.6.0 bbPress (r5538)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_anonymous_topic_authors( $start = 1 ) {

		$has_update = false;

		if ( ! empty( $this->sync_table ) ) {
			$count_query = $this->wpdb->prepare( "SELECT COUNT(*)
					FROM {$this->sync_table_name} AS sync_table1
						INNER JOIN {$this->sync_table_name} AS sync_table2
						ON ( sync_table1.value_id = sync_table2.value_id )
					WHERE sync_table1.meta_key = %s
						AND sync_table1.meta_value = %s
						AND sync_table2.meta_key = %s",
				'_bbp_old_is_topic_anonymous_id',
				'true',
				'_bbp_old_topic_author_name_id'
			);
			$query = $this->wpdb->prepare( "SELECT sync_table1.value_id AS topic_id, sync_table1.meta_value AS topic_is_anonymous, sync_table2.meta_value AS topic_author
					FROM {$this->sync_table_name} AS sync_table1
						INNER JOIN {$this->sync_table_name} AS sync_table2
						ON ( sync_table1.value_id = sync_table2.value_id )
					WHERE sync_table1.meta_key = %s
						AND sync_table1.meta_value = %s
						AND sync_table2.meta_key = %s
					ORDER BY sync_table1.value_id, sync_table1.meta_id, sync_table2.meta_id
					LIMIT {$start}, {$this->max_rows}",
				'_bbp_old_is_topic_anonymous_id',
				'true',
				'_bbp_old_topic_author_name_id'
			);
		} else {
			$count_query = $this->wpdb->prepare( "SELECT COUNT(*)
					FROM {$this->wpdb->postmeta} AS wp_postmeta1
						INNER JOIN {$this->wpdb->postmeta} AS wp_postmeta2
						ON ( wp_postmeta1.post_id = wp_postmeta2.post_id )
					WHERE wp_postmeta1.meta_key = %s
						AND wp_postmeta1.meta_value = %s
						AND wp_postmeta2.meta_key = %s",
				'_bbp_old_is_topic_anonymous_id',
				'true',
				'_bbp_old_topic_author_name_id'
			);
			$query = $this->wpdb->prepare( "SELECT wp_postmeta1.post_id AS topic_id, wp_postmeta1.meta_value AS topic_is_anonymous, wp_postmeta2.meta_value AS topic_author
					FROM {$this->wpdb->postmeta} AS wp_postmeta1
						INNER JOIN {$this->wpdb->postmeta} AS wp_postmeta2
						ON ( wp_postmeta1.post_id = wp_postmeta2.post_id )
					WHERE wp_postmeta1.meta_key = %s
						AND wp_postmeta1.meta_value = %s
						AND wp_postmeta2.meta_key = %s
					ORDER BY wp_postmeta1.post_id, wp_postmeta1.meta_id, wp_postmeta2.meta_id
					LIMIT {$start}, {$this->max_rows}",
				'_bbp_old_is_topic_anonymous_id',
				'true',
				'_bbp_old_topic_author_name_id'
			);
		}

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$topic_id = bbp_parse_int( $row->topic_id );
			if ( $topic_id <= 0 ) {
				continue;
			}
			$anonymous_topic_author_id = 0;
			$this->query( $this->wpdb->prepare( "UPDATE {$this->wpdb->posts} SET post_author = %d WHERE ID = %d LIMIT 1", $anonymous_topic_author_id, $topic_id ) );

			update_post_meta( $topic_id, '_bbp_anonymous_name', $row->topic_author );

			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method converts anonymous replies.
	 *
	 * @since 2.6.0 bbPress (r5538)
	 *
	 * @param int $start Starting row offset for this conversion batch.
	 * @return bool True when no rows were processed in this batch.
	 */
	public function convert_anonymous_reply_authors( $start = 1 ) {

		$has_update = false;

		if ( ! empty( $this->sync_table ) ) {
			$count_query = $this->wpdb->prepare( "SELECT COUNT(*)
					FROM {$this->sync_table_name} AS sync_table1
						INNER JOIN {$this->sync_table_name} AS sync_table2
						ON ( sync_table1.value_id = sync_table2.value_id )
					WHERE sync_table1.meta_key = %s
						AND sync_table1.meta_value = %s
						AND sync_table2.meta_key = %s",
				'_bbp_old_is_reply_anonymous_id',
				'true',
				'_bbp_old_reply_author_name_id'
			);
			$query = $this->wpdb->prepare( "SELECT sync_table1.value_id AS reply_id, sync_table1.meta_value AS reply_is_anonymous, sync_table2.meta_value AS reply_author
					FROM {$this->sync_table_name} AS sync_table1
						INNER JOIN {$this->sync_table_name} AS sync_table2
						ON ( sync_table1.value_id = sync_table2.value_id )
					WHERE sync_table1.meta_key = %s
						AND sync_table1.meta_value = %s
						AND sync_table2.meta_key = %s
					ORDER BY sync_table1.value_id, sync_table1.meta_id, sync_table2.meta_id
					LIMIT {$start}, {$this->max_rows}",
				'_bbp_old_is_reply_anonymous_id',
				'true',
				'_bbp_old_reply_author_name_id'
			);
		} else {
			$count_query = $this->wpdb->prepare( "SELECT COUNT(*)
					FROM {$this->wpdb->postmeta} AS wp_postmeta1
						INNER JOIN {$this->wpdb->postmeta} AS wp_postmeta2
						ON ( wp_postmeta1.post_id = wp_postmeta2.post_id )
					WHERE wp_postmeta1.meta_key = %s
						AND wp_postmeta1.meta_value = %s
						AND wp_postmeta2.meta_key = %s",
				'_bbp_old_is_reply_anonymous_id',
				'true',
				'_bbp_old_reply_author_name_id'
			);
			$query = $this->wpdb->prepare( "SELECT wp_postmeta1.post_id AS reply_id, wp_postmeta1.meta_value AS reply_is_anonymous, wp_postmeta2.meta_value AS reply_author
					FROM {$this->wpdb->postmeta} AS wp_postmeta1
						INNER JOIN {$this->wpdb->postmeta} AS wp_postmeta2
						ON ( wp_postmeta1.post_id = wp_postmeta2.post_id )
					WHERE wp_postmeta1.meta_key = %s
						AND wp_postmeta1.meta_value = %s
						AND wp_postmeta2.meta_key = %s
					ORDER BY wp_postmeta1.post_id, wp_postmeta1.meta_id, wp_postmeta2.meta_id
					LIMIT {$start}, {$this->max_rows}",
				'_bbp_old_is_reply_anonymous_id',
				'true',
				'_bbp_old_reply_author_name_id'
			);
		}

		foreach ( $this->count_rows_by_results( $query, $count_query, $start ) as $row ) {
			$reply_id = bbp_parse_int( $row->reply_id );
			if ( $reply_id <= 0 ) {
				continue;
			}
			$anonymous_reply_author_id = 0;
			$this->query( $this->wpdb->prepare( "UPDATE {$this->wpdb->posts} SET post_author = %d WHERE ID = %d LIMIT 1", $anonymous_reply_author_id, $reply_id ) );

			update_post_meta( $reply_id, '_bbp_anonymous_name', $row->reply_author );

			$has_update = true;
		}

		return ! $has_update;
	}

	/**
	 * This method deletes data from the wp database.
	 *
	 * @since 2.1.0 bbPress (r3816)
	 *
	 * @return bool True when no imported records were deleted.
	 */
	public function clean() {

		// Defaults
		$has_delete = false;

		/** Delete topics/forums/posts ****************************************/

		$esc_like = $this->wpdb->esc_like( '_bbp_' ) . '%';
		$query    = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id FROM {$this->sync_table_name} INNER JOIN {$this->wpdb->posts} ON(value_id = ID) WHERE meta_key LIKE %s AND value_type = %s GROUP BY value_id ORDER BY value_id DESC LIMIT {$this->max_rows}", $esc_like, 'post' )
			: $this->wpdb->prepare( "SELECT postmeta.post_id AS value_id
				FROM {$this->wpdb->postmeta} AS postmeta
					INNER JOIN {$this->wpdb->posts} AS posts ON ( postmeta.post_id = posts.ID )
				WHERE ( posts.post_type = %s AND postmeta.meta_key = %s )
					OR ( posts.post_type = %s AND postmeta.meta_key = %s )
					OR ( posts.post_type = %s AND postmeta.meta_key = %s )
				GROUP BY postmeta.post_id ORDER BY postmeta.post_id DESC LIMIT {$this->max_rows}",
				bbp_get_forum_post_type(),
				'_bbp_old_forum_id',
				bbp_get_topic_post_type(),
				'_bbp_old_topic_id',
				bbp_get_reply_post_type(),
				'_bbp_old_reply_id'
			);

		$posts = $this->get_results( $query, ARRAY_A );

		if ( isset( $posts[0] ) && ! empty( $posts[0]['value_id'] ) ) {
			foreach ( (array) $posts as $value ) {
				$deleted = wp_delete_post( bbp_parse_int( $value['value_id'] ), true );

				// Only flag if not empty or error
				if ( ( false === $has_delete ) && ! empty( $deleted ) && ! is_wp_error( $deleted ) ) {
					$has_delete = true;
				}
			}
		}

		// Imported accounts are network-wide and cannot be owned by one site.
		if ( is_multisite() ) {
			return ! $has_delete;
		}

		/** Delete users ******************************************************/

		$query = ! empty( $this->sync_table )
			? $this->wpdb->prepare( "SELECT value_id FROM {$this->sync_table_name} INNER JOIN {$this->wpdb->users} ON(value_id = ID) WHERE meta_key = %s AND value_type = %s LIMIT {$this->max_rows}", '_bbp_old_user_id', 'user' )
			: $this->wpdb->prepare( "SELECT user_id AS value_id FROM {$this->wpdb->usermeta} WHERE meta_key = %s LIMIT {$this->max_rows}", '_bbp_old_user_id' );

		$users = $this->get_results( $query, ARRAY_A );

		if ( ! empty( $users ) ) {
			foreach ( $users as $value ) {
				$deleted = wp_delete_user( bbp_parse_int( $value['value_id'] ) );

				// Only flag if not empty or error
				if ( ( false === $has_delete ) && ! empty( $deleted ) && ! is_wp_error( $deleted ) ) {
					$has_delete = true;
				}
			}
		}

		unset( $posts );
		unset( $users );

		return ! $has_delete;
	}

	/**
	 * This method deletes passwords from the wp database.
	 *
	 * @param int $start Current cleanup offset. Zero starts a new pass.
	 * @return bool True when no password rows were processed.
	 */
	public function clean_passwords( $start = 0 ) {
		$has_delete = false;
		$max_rows   = (int) $this->max_rows;

		// Use an immutable cursor because native hashes are moved to user_pass and
		// deleted from usermeta. An offset would skip rows as the result set shrinks.
		$cursor = empty( $start )
			? 0
			: bbp_parse_int( get_option( '_bbp_converter_passwords_cursor', 0 ) );

		$query      = $this->wpdb->prepare( "SELECT umeta_id, user_id, meta_value FROM {$this->wpdb->usermeta} WHERE meta_key = %s AND umeta_id > %d ORDER BY umeta_id ASC LIMIT {$max_rows}", '_bbp_password', $cursor );
		$converted  = $this->get_results( $query, ARRAY_A );

		if ( ! empty( $converted ) ) {
			foreach ( $converted as $value ) {
				$user_id  = bbp_parse_int( $value['user_id'] );
				$password = bbp_get_string_arg( $value, 'meta_value' );
				$cursor   = bbp_parse_int( $value['umeta_id'] );

				if ( $user_id <= 0 ) {
					continue;
				}

				if ( is_serialized( $password ) ) {
					$this->update_password( $user_id, '' );
				} else {
					$this->update_password( $user_id, $password );
					delete_user_meta( $user_id, '_bbp_password' );
				}

				clean_user_cache( $user_id );
			}
			update_option( '_bbp_converter_passwords_cursor', $cursor, false );
			$has_delete = true;
		} else {
			delete_option( '_bbp_converter_passwords_cursor' );
		}

		return ! $has_delete;
	}

	/**
	 * This method implements the authentication for the different forums.
	 *
	 * @param string $password Password.
	 * @param string $hash Password hash.
	 * @return bool True if legacy authentication succeeds, false otherwise.
	 */
	abstract protected function authenticate_pass( $password, $hash );

	/**
	 * Info
	 *
	 * @return string Converter information.
	 */
	abstract protected function info();

	/**
	 * This method grabs appropriate fields from the table specified.
	 *
	 * @param string $tablename The table name to grab fields from.
	 * @return string[] Destination table field names.
	 */
	private function get_fields( $tablename = '' ) {
		$retval      = array();
		$field_array = $this->get_results( "DESCRIBE {$tablename}", ARRAY_A );

		// Bail if no fields
		if ( empty( $field_array ) ) {
			return $retval;
		}

		// Add fields to array
		foreach ( $field_array as $field ) {
			if ( is_array( $field ) && isset( $field['Field'] ) && is_string( $field['Field'] ) && ( '' !== $field['Field'] ) ) {
				$retval[] = $field['Field'];
			}
		}

		// Add social fields for users table
		if ( $tablename === $this->wpdb->users ) {
			$retval[] = 'role';
			$retval[] = 'yim';
			$retval[] = 'aim';
			$retval[] = 'jabber';
		}

		return $retval;
	}

	/** Database Wrappers *****************************************************/

	/**
	 * Update the last query option and return results.
	 *
	 * @param string|null $query SQL query to run.
	 * @return stdClass|null Matching row, if found.
	 */
	private function get_row( $query = '' ) {
		$query = $this->require_query( $query );
		$this->update_query( $query );

		return $this->wpdb->get_row( $query ); // phpcs:ignore
	}

	/**
	 * Update the last query option and return results.
	 *
	 * @param string|null $query SQL query to run.
	 * @param 'OBJECT'|'ARRAY_A' $output Result format. Defaults to OBJECT.
	 * @return ($output is 'ARRAY_A' ? array<int, array<array-key, mixed>> : array<int, stdClass>) Query rows.
	 */
	private function get_results( $query = '', $output = OBJECT ) {
		$query = $this->require_query( $query );
		$this->update_query( $query );

		return (array) $this->wpdb->get_results( $query, $output ); // phpcs:ignore
	}

	/**
	 * Update the last query option and do a general query.
	 *
	 * @param string|null $query SQL query to run.
	 * @return int|bool Number of rows, or false on error.
	 */
	private function query( $query = '' ) {
		$query = $this->require_query( $query );
		$this->update_query( $query );

		return $this->wpdb->query( $query ); // phpcs:ignore
	}

	/**
	 * Update a converted password without saving its hash in the last query option.
	 *
	 * @since 2.6.19 bbPress (r7640)
	 *
	 * @param int    $user_id  User ID.
	 * @param string $password Password hash or an empty string.
	 * @return int|bool Number of rows, or false on error.
	 */
	private function update_password( $user_id, $password ) {
		$query = $this->wpdb->prepare( "UPDATE {$this->wpdb->users} SET user_pass = %s WHERE ID = %d", $password, $user_id );
		$query = $this->require_query( $query );

		return $this->wpdb->query( $query ); // phpcs:ignore
	}

	/**
	 * Stop an import when WordPress cannot prepare a database query.
	 *
	 * @param string|null $query Prepared SQL query.
	 * @return string Prepared SQL query.
	 */
	private function require_query( $query ) {
		if ( ! is_string( $query ) || '' === $query ) {
			$error = new WP_Error( 'bbp_converter_query_failed', esc_html__( 'Could not prepare a database query.', 'bbpress' ) );
			wp_send_json_error( $error );
		}

		return $query;
	}

	/**
	 * Update the last query ran.
	 *
	 * @since 2.6.0 bbPress (r6638)
	 *
	 * @param string $query The literal MySQL query.
	 * @return bool Whether the saved query option was updated.
	 */
	private function update_query( $query = '' ) {
		return update_option( '_bbp_converter_query', $query );
	}

	/**
	 * Update the number of rows in the current step.
	 *
	 * @since 2.6.0 bbPress (r6681)
	 * @since 2.6.20 bbPress (r7920) Count complete result sets across batches.
	 *
	 * @param string|null $query       The literal MySQL results query.
	 * @param string|null $count_query The literal MySQL count query.
	 * @param int    $start       Current conversion offset.
	 * @return array<int, stdClass> Rows returned for this conversion batch.
	 */
	private function count_rows_by_results( $query = '', $count_query = '', $start = 0 ) {
		$query       = $this->require_query( $query );
		$count_query = $this->require_query( $count_query );
		$results      = $this->get_results( $query );
		$saved_count  = bbp_parse_int( get_option( '_bbp_converter_rows_in_step', 0 ) );
		$result_count = count( $results );

		if ( empty( $start ) || ! $saved_count || ( $result_count && ( $start + $result_count > $saved_count ) ) ) {
			$count = (int) $this->wpdb->get_var( $count_query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			update_option( '_bbp_converter_rows_in_step', $count );
		}

		return $results;
	}

	/**
	 * Update the number of rows in the current step.
	 *
	 * @since 2.6.0 bbPress (r6681)
	 *
	 * @param string $table_name The literal MySQL query.
	 * @return bool Whether the source row count was read.
	 */
	private function count_rows_by_table( $table_name = '' ) {
		if ( ! $this->opdb ) {
			return false;
		}

		$count = $this->opdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );
		if ( null === $count || ! empty( $this->opdb->last_error ) ) {
			return false;
		}

		update_option( '_bbp_converter_rows_in_step', (int) $count );

		return true;
	}

	/** Callbacks *************************************************************/

	/**
	 * Unserialize imported password metadata as an array.
	 *
	 * @since 2.6.18 bbPress (r7589)
	 *
	 * @param string $serialized_pass Serialized password metadata.
	 * @return array<int|string, mixed>|false Password metadata, or false when invalid.
	 */
	protected function unserialize_pass( $serialized_pass = '' ) {
		if ( ! is_string( $serialized_pass ) || ! is_serialized( $serialized_pass ) || $this->serialized_pass_has_object( $serialized_pass ) ) {
			return false;
		}

		// Malformed source metadata may still warn after is_serialized().
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$pass_array = @unserialize(
			$serialized_pass,
			array(
				'allowed_classes' => false,
				'max_depth'       => 1,
			)
		);

		return is_array( $pass_array )
			? $pass_array
			: false;
	}

	/**
	 * Check serialized password metadata for object tokens without instantiating it.
	 *
	 * Serialized strings are skipped by their declared byte length so object-like
	 * text inside a hash or salt does not cause a false positive.
	 *
	 * @since 2.6.18 bbPress (r7589)
	 *
	 * @param string $serialized_pass Serialized password metadata.
	 * @return bool True when the value contains an object or is unsafe to parse.
	 */
	private function serialized_pass_has_object( $serialized_pass = '' ) {
		$length = strlen( $serialized_pass );

		for ( $offset = 0; $offset < $length; ++$offset ) {
			$token = $serialized_pass[ $offset ];

			if ( in_array( $token, array( 'O', 'C', 'E' ), true ) && isset( $serialized_pass[ $offset + 1 ] ) && ':' === $serialized_pass[ $offset + 1 ] ) {
				return true;
			}

			if ( 's' !== $token || ! isset( $serialized_pass[ $offset + 1 ] ) || ':' !== $serialized_pass[ $offset + 1 ] ) {
				continue;
			}

			$length_end = strpos( $serialized_pass, ':"', $offset + 2 );
			if ( false === $length_end ) {
				return true;
			}

			$string_length = substr( $serialized_pass, $offset + 2, $length_end - $offset - 2 );
			$string_start  = $length_end + 2;
			if ( '' === $string_length || ! ctype_digit( $string_length ) || (int) $string_length > $length - $string_start ) {
				return true;
			}

			$string_end = $string_start + (int) $string_length;
			if ( ! isset( $serialized_pass[ $string_end ] ) || '"' !== $serialized_pass[ $string_end ] ) {
				return true;
			}

			$offset = $string_end;
		}

		return false;
	}

	/**
	 * Run password through wp_hash_password().
	 *
	 * @since 2.1.0 bbPress (r3866) Added the `$wp_password` parameter.
	 *
	 * @param string      $username    User login.
	 * @param string      $password    Password from the source platform.
	 * @param string|null $wp_password Optional slashed password for WordPress.
	 * @return void
	 */
	public function callback_pass( $username = '', $password = '', $wp_password = null ) {

		// Password upgrades run during login, outside of converter progress.
		// Avoid writing these lookups to the last query option on every attempt.

		// Get user – Bail if not found
		$user = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->users} WHERE user_login = %s AND user_pass = '' LIMIT 1", $username ) ); // phpcs:ignore
		if ( empty( $user ) ) {
			return;
		}
		$user_id = bbp_parse_int( $user->ID );
		if ( $user_id <= 0 ) {
			return;
		}

		// Get usermeta – Bail if not found
		$usermeta = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->usermeta} WHERE meta_key = %s AND user_id = %d LIMIT 1", '_bbp_password', $user_id ) ); // phpcs:ignore
		if ( empty( $usermeta ) ) {
			return;
		}

		// Bail if meta is not a string
		$hash = isset( $usermeta->meta_value ) ? $usermeta->meta_value : '';
		if ( ! is_string( $hash ) || empty( $hash ) || ! is_serialized( $hash ) ) {
			return;
		}

		// Bail if meta is suspiciously long
		if ( strlen( $hash ) > 512 ) {
			return;
		}

		// Bail if platform-specific auth fails
		if ( ! $this->authenticate_pass( $password, $hash ) ) {
			return;
		}

		// Hash the password
		$new_pass = wp_hash_password( is_null( $wp_password ) ? $password : $wp_password );
		if ( ! is_string( $new_pass ) || '' === $new_pass ) {
			return;
		}

		// Update
		$this->update_password( $user_id, $new_pass );

		// Clean up
		unset( $new_pass );
		delete_user_meta( $user_id, '_bbp_password' );
		delete_user_meta( $user_id, '_bbp_class'    );

		// Clean the cache for this user since their password was
		// upgraded from the old platform to the new.
		clean_user_cache( $user_id );
	}

	/**
	 * Read an ID from a database row without changing its scalar type.
	 *
	 * @since 2.7.0 bbPress (r8727)
	 *
	 * @param stdClass|null $row Database row.
	 * @param string $key ID column name.
	 * @return int|string ID, or zero when unavailable.
	 */
	private function read_mapped_id( $row, $key = 'value_id' ) {
		if ( ! is_object( $row ) || ! isset( $row->{$key} ) ) {
			return 0;
		}

		$id = $row->{$key};
		return ( is_int( $id ) || is_string( $id ) ) ? $id : 0;
	}

	/**
	 * A mini cache system to reduce database calls to forum ID's.
	 *
	 * @param mixed $field Source forum ID to map.
	 * @return int|string Mapped forum ID, or 0 when absent.
	 */
	private function callback_forumid( $field ) {
		$field = bbp_parse_string( $field );
		if ( ! isset( $this->map_forumid[ $field ] ) ) {
			$row = ! empty( $this->sync_table )
				? $this->get_row( $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_forum_id', $field ) )
				: $this->get_row( $this->wpdb->prepare( "SELECT post_id AS value_id FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_forum_id', $field ) );

			$this->map_forumid[ $field ] = $this->read_mapped_id( $row );
		}

		return $this->map_forumid[ $field ];
	}

	/**
	 * A mini cache system to reduce database calls to topic ID's.
	 *
	 * @param mixed $field Source topic ID to map.
	 * @return int|string Mapped topic ID, or 0 when absent.
	 */
	private function callback_topicid( $field ) {
		$field = bbp_parse_string( $field );
		if ( ! isset( $this->map_topicid[ $field ] ) ) {
			$row = ! empty( $this->sync_table )
				? $this->get_row( $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_topic_id', $field ) )
				: $this->get_row( $this->wpdb->prepare( "SELECT post_id AS value_id FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_topic_id', $field ) );

			$this->map_topicid[ $field ] = $this->read_mapped_id( $row );
		}

		return $this->map_topicid[ $field ];
	}

	/**
	 * A mini cache system to reduce database calls to reply_to post id.
	 *
	 * @since 2.4.0 bbPress (r5093)
	 *
	 * @param mixed $field Source reply ID to map.
	 * @return int|string Mapped reply ID, or 0 when absent.
	 */
	private function callback_reply_to( $field ) {
		$field = bbp_parse_string( $field );
		if ( ! isset( $this->map_reply_to[ $field ] ) ) {
			$row = ! empty( $this->sync_table )
				? $this->get_row( $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_reply_id', $field ) )
				: $this->get_row( $this->wpdb->prepare( "SELECT post_id AS value_id FROM {$this->wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_reply_id', $field ) );

			$this->map_reply_to[ $field ] = $this->read_mapped_id( $row );
		}

		return $this->map_reply_to[ $field ];
	}

	/**
	 * A mini cache system to reduce database calls to user ID's.
	 *
	 * @param mixed $field Source user ID to map.
	 * @return int|string Mapped or source user ID, or 0 when unavailable.
	 */
	private function callback_userid( $field ) {
		// Source IDs must never resolve to unrelated network users.
		if ( ! $this->convert_users ) {
			return 0;
		}
		$field = bbp_parse_string( $field );

		if ( ! isset( $this->map_userid[ $field ] ) ) {
			$row = ! empty( $this->sync_table )
				? $this->get_row( $this->wpdb->prepare( "SELECT value_id, meta_value FROM {$this->sync_table_name} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_user_id', $field ) )
				: $this->get_row( $this->wpdb->prepare( "SELECT user_id AS value_id FROM {$this->wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_bbp_old_user_id', $field ) );

			if ( ! is_null( $row ) ) {
				$this->map_userid[ $field ] = $this->read_mapped_id( $row );
			} else {
				$this->map_userid[ $field ] = ( true === $this->convert_users )
					? 0
					: $field;
			}
		}

		return $this->map_userid[ $field ];
	}

	/**
	 * Check if the topic or reply author is anonymous.
	 *
	 * @since 2.6.0 bbPress (r5544)
	 *
	 * @param  string $field Source author ID to check.
	 * @return string The literal 'true' or 'false'.
	 */
	protected function callback_check_anonymous( $field ) {
		$field = ! $this->callback_userid( $field )
			? 'true'
			: 'false';

		return $field;
	}

	/**
	 * A mini cache system to reduce database calls map topics ID's to forum ID's.
	 *
	 * @param string $field Source topic ID whose forum is needed.
	 * @return int|string Mapped forum ID, or 0 when absent.
	 */
	protected function callback_topicid_to_forumid( $field ) {
		$topicid = $this->callback_topicid( $field );
		if ( empty( $topicid ) ) {
			$this->map_topicid_to_forumid[ $topicid ] = 0;
		} elseif ( ! isset( $this->map_topicid_to_forumid[ $topicid ] ) ) {
			$row = $this->get_row( $this->wpdb->prepare( "SELECT post_parent FROM {$this->wpdb->posts} WHERE ID = %d LIMIT 1", $topicid ) );

			$this->map_topicid_to_forumid[ $topicid ] = $this->read_mapped_id( $row, 'post_parent' );
		}

		return $this->map_topicid_to_forumid[ $topicid ];
	}

	/**
	 * Sanitize a source slug.
	 *
	 * @param string $field Source slug.
	 * @return string Sanitized slug.
	 */
	protected function callback_slug( $field ) {
		return sanitize_title( $field );
	}

	/**
	 * Replace a negative source value with zero.
	 *
	 * @param int|float|string $field Source numeric value.
	 * @return int|float|string Nonnegative value.
	 */
	protected function callback_negative( $field ) {
		return ( $field < 0 )
			? 0
			: $field;
	}

	/**
	 * Replace converter text without discarding it after a PCRE error.
	 *
	 * @since 2.7.0 bbPress (r8549)
	 *
	 * @param string $pattern     Regular expression.
	 * @param string $replacement Replacement text.
	 * @param string $subject     Text to update.
	 * @return string Updated or original text.
	 */
	protected function replace_string( $pattern, $replacement, $subject ) {
		$replaced = preg_replace( $pattern, $replacement, $subject );

		return ( null === $replaced ) ? $subject : $replaced;
	}

	/**
	 * Convert source BBCode to HTML.
	 *
	 * @param string $field Source BBCode.
	 * @return string Converted HTML.
	 */
	protected function callback_html( $field ) {
		require_once bbp_setup_admin()->admin_dir . 'parser.php';

		// Setup the BBCode parser
		$bbcode = BBCode::getInstance();

		// Pass BBCode properties to the parser
		foreach ( $this->bbcode_parser_properties as $prop => $value ) {
			$bbcode->{$prop} = $value;
		}

		return $bbcode->Parse( $field );
	}

	/**
	 * Replace a null source value with an empty string.
	 *
	 * @param mixed $field Source value.
	 * @return mixed Original value, or an empty string for null.
	 */
	protected function callback_null( $field ) {
		return is_null( $field )
			? ''
			: $field;
	}

	/**
	 * Format a source date for WordPress.
	 *
	 * @param int|string $field Source timestamp or date.
	 * @return string Formatted date and time.
	 */
	protected function callback_datetime( $field ) {
		// phpcs:disable WordPress.DateTime.RestrictedFunctions.date_date
		$timestamp = is_numeric( $field ) ? (int) $field : (int) strtotime( $field );
		return date( 'Y-m-d H:i:s', $timestamp );
		// phpcs:enable
	}
}
endif;
