<?php

/**
 * bbPress Admin Forum Recounts.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Resumable, post-order forum recounts shared by topic and reply tools.
 *
 * Nodes live in non-autoloaded options so a request need not load the complete
 * hierarchy. Default child discovery is paginated. A custom child-list filter
 * still receives its complete list, as required by that existing API.
 * Recount nodes also keep direct counts so they can be checked again before
 * writing accumulated totals.
 *
 * @since 2.7.0 bbPress (r8284)
 * @access private
 * @extends BBP_Admin_Forum_Repair<array{forum:string, topic:string, reply:string, forums:list<string>, topics:list<string>, hidden:list<string>, replies:list<string>, filtered:bool}>
 */
class BBP_Admin_Forum_Counts extends BBP_Admin_Forum_Repair {

	/**
	 * Direct counts already recalculated for one posts-cache generation.
	 *
	 * @since 2.7.0 bbPress (r8359)
	 *
	 * @var array<int, array{last_changed:string, values:array<string, int>}>
	 */
	private $validated_counts = array();

	/**
	 * Set up one forum recount worker.
	 *
	 * @since 2.7.0 bbPress (r8284)
	 *
	 * @param string $type    Count type. Accepts 'topics', 'replies', or 'hidden-replies'.
	 * @param bool   $dry_run Whether to inspect the recount without changing data.
	 */
	public function __construct( $type, $dry_run = false ) {
		$this->db        = bbp_db();
		$this->type      = $type;
		$this->dry_run   = $dry_run;
		$this->tool_id   = 'bbp-forum-' . $type;
		$this->meta_keys = ( 'topics' === $type )
			? array( '_bbp_topic_count', '_bbp_total_topic_count', '_bbp_topic_count_hidden', '_bbp_total_topic_count_hidden' )
			: array( '_bbp_reply_count', '_bbp_total_reply_count' );
		if ( 'hidden-replies' === $type ) {
			$this->meta_keys = array( '_bbp_reply_count_hidden', '_bbp_total_reply_count_hidden' );
		}
		$this->context = array(
			'forum'    => bbp_get_forum_post_type(),
			'topic'    => bbp_get_topic_post_type(),
			'reply'    => bbp_get_reply_post_type(),
			'forums'   => bbp_get_string_array_values( bbp_get_countable_forum_statuses() ),
			'topics'   => bbp_get_unique_array_values( bbp_get_public_topic_statuses() ),
			'hidden'   => bbp_get_unique_array_values( bbp_get_non_public_topic_statuses() ),
			'replies'  => array_values( array_unique( ( 'hidden-replies' === $type ) ? bbp_get_non_public_reply_statuses() : array_filter( bbp_get_public_reply_statuses() ) ) ),
			'filtered' => false !== has_filter( 'bbp_forum_query_subforum_ids' )
		);
	}

	/**
	 * Read child counts through the existing filters without shared-cache writes.
	 *
	 * @since 2.7.0 bbPress (r8284)
	 *
	 * @param int    $id       Forum ID.
	 * @param string $type     Child post type.
	 * @param string[] $statuses Post statuses to count.
	 * @param bool   $hidden   Whether the count is for non-public children.
	 * @return int Filtered child count.
	 */
	protected function child_count( $id, $type, $statuses, $hidden ) {
		$read_error = $hidden ? 'hidden-reply-count-read' : 'public-topic-count-read';
		$sql = "SELECT p.post_type AS type, p.post_status AS status, COUNT(*) AS count
			FROM {$this->db->posts} AS p WHERE p.post_parent = %d AND p.post_type IN (%s, %s)
			GROUP BY p.post_status, p.post_type UNION ALL
			SELECT r.post_type AS type, r.post_status AS status, COUNT(*) AS count
			FROM {$this->db->posts} AS r INNER JOIN {$this->db->posts} AS t ON r.post_parent = t.ID
			WHERE t.post_parent = %d AND t.post_type = %s AND r.post_type = %s GROUP BY r.post_status, r.post_type";
		$query = $this->db->prepare( $sql, $id, $this->context['forum'], $this->context['topic'], $id, $this->context['topic'], $this->context['reply'] );
		/** This filter is documented in src/includes/common/functions.php. */
		$query = apply_filters( 'bbp_get_child_counts_query', $query, $id, $this->context['forum'] );
		if ( ! is_string( $query ) || ( '' === $query ) ) {
			$this->fail( $read_error );
			return 0;
		}
		$rows = $this->db->get_results( $query, ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $this->db->last_error ) ) {
			$this->fail( $read_error );
			return 0;
		}
		$counts = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['type'], $row['status'], $row['count'] )
				|| ! is_string( $row['type'] ) || ! is_string( $row['status'] )
				|| ( ! is_int( $row['count'] ) && ! is_float( $row['count'] ) && ! is_string( $row['count'] ) ) ) {
				$this->fail( $read_error );
				return 0;
			}
			if ( ! isset( $counts[ $row['type'] ] ) ) {
				$counts[ $row['type'] ] = array_fill_keys( get_post_stati(), 0 );
			}
			$counts[ $row['type'] ][ $row['status'] ] = bbp_number_not_negative( $row['count'] );
		}
		/** This filter is documented in src/includes/common/functions.php. */
		$counts   = (array) apply_filters( 'bbp_get_child_counts', $counts, $id );
		$types    = array_flip( array( $type ) );
		$lookup   = array_flip( $statuses );
		$filtered = array();
		foreach ( $counts as $key => $values ) {
			if ( isset( $types[ $key ] ) ) {
				if ( ! is_array( $values ) ) {
					$this->fail( $read_error );
					return 0;
				}
				$filtered[ $key ] = empty( $lookup ) ? $values : array_intersect_key( $values, $lookup );
			}
		}
		/** This filter is documented in src/includes/common/functions.php. */
		$filtered = (array) apply_filters( 'bbp_filter_child_counts_list', $filtered, $id, $types, $lookup );
		$selected = array();
		if ( isset( $filtered[ $type ] ) ) {
			$selected = $filtered[ $type ];
			if ( ! is_array( $selected ) ) {
				$this->fail( $read_error );
				return 0;
			}
			foreach ( $selected as $value ) {
				if ( null !== $value && ! is_scalar( $value ) ) {
					$this->fail( $read_error );
					return 0;
				}
			}
		}
		$count = bbp_number_not_negative( array_sum( $selected ) );
		/** These filters are documented in src/includes/common/functions.php. */
		if ( $hidden ) {
			$filtered_count = apply_filters( 'bbp_get_non_public_child_count', $count, $id, $type );
		} else {
			$filtered_count = apply_filters( 'bbp_get_public_child_count', $count, $id, $type );
		}
		return bbp_parse_int( $filtered_count );
	}

	/**
	 * Calculate the direct metadata values for one forum.
	 *
	 * @since 2.7.0 bbPress (r8284)
	 *
	 * @param int         $id   Forum ID.
	 * @param stdClass|null $post Forum source row. Unused by recounts.
	 * @return array<string, int> Metadata values keyed by metadata name.
	 */
	protected function values( $id, $post ) {
		if ( 'topics' === $this->type ) {
			$public = $this->child_count( $id, $this->context['topic'], $this->context['topics'], false );
			$hidden = 0;
			if ( ! $this->error && ! empty( $this->context['hidden'] ) ) {
				$slots  = implode( ', ', array_fill( 0, count( $this->context['hidden'] ), '%s' ) );
				$hidden = $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM {$this->db->posts} WHERE post_parent = %d AND post_type = %s AND post_status IN ({$slots})", array_merge( array( $id, $this->context['topic'] ), $this->context['hidden'] ) ) );
				if ( null === $hidden || ! empty( $this->db->last_error ) ) {
					$this->fail( 'count-rows-read' );
					return array();
				}
				$hidden = (int) $hidden;
			}
			return array(
				'_bbp_topic_count'              => $public,
				'_bbp_total_topic_count'        => $public,
				'_bbp_topic_count_hidden'       => $hidden,
				'_bbp_total_topic_count_hidden' => $hidden,
			);
		}
		$forum_type = $this->db->get_var( $this->db->prepare( "SELECT meta_value FROM {$this->db->postmeta} WHERE post_id = %d AND BINARY meta_key = '_bbp_forum_type' ORDER BY meta_id LIMIT 1", $id ) );
		if ( ! empty( $this->db->last_error ) ) {
			$this->fail( $this->meta_error() );
			return array();
		}
		$forum_type = is_string( $forum_type ) ? maybe_unserialize( $forum_type ) : '';
		/** This filter is documented in src/includes/forums/template.php. */
		$forum_type = apply_filters( 'bbp_get_forum_type', empty( $forum_type ) ? 'forum' : $forum_type, $id );
		/** This filter is documented in src/includes/forums/template.php. */
		$category   = (bool) apply_filters( 'bbp_is_forum_category', ! empty( $forum_type ) && ( 'category' === $forum_type ), $id );
		$count    = 0;
		if ( ! $category ) {
			if ( 'hidden-replies' === $this->type ) {
				$count = $this->child_count( $id, $this->context['reply'], $this->context['replies'], true );
			} elseif ( ! empty( $this->context['topics'] ) && ! empty( $this->context['replies'] ) ) {
				$topics  = implode( ', ', array_fill( 0, count( $this->context['topics'] ), '%s' ) );
				$replies = implode( ', ', array_fill( 0, count( $this->context['replies'] ), '%s' ) );
				$query   = $this->db->prepare(
					"SELECT COUNT(*) FROM {$this->db->posts} AS replies INNER JOIN {$this->db->posts} AS topics ON replies.post_parent = topics.ID
					WHERE topics.post_parent = %d AND topics.post_type = %s AND topics.post_status IN ({$topics}) AND replies.post_type = %s AND replies.post_status IN ({$replies})",
					array_merge( array( $id, $this->context['topic'] ), $this->context['topics'], array( $this->context['reply'] ), $this->context['replies'] )
				);
				$count = $this->db->get_var( $query );
				if ( null === $count || ! empty( $this->db->last_error ) ) {
					$this->fail( 'count-rows-read' );
					return array();
				}
				$count = bbp_number_not_negative( $count );
			}
		}
		$key = ( 'hidden-replies' === $this->type ) ? '_bbp_reply_count_hidden' : '_bbp_reply_count';
		$total = ( 'hidden-replies' === $this->type ) ? '_bbp_total_reply_count_hidden' : '_bbp_total_reply_count';
		return array(
			$key   => (int) $count,
			$total => (int) $count,
		);
	}

	/**
	 * Add direct-count values to a traversal node.
	 *
	 * @since 2.7.0 bbPress (r8315)
	 *
	 * @param array<string, mixed> $node Traversal node.
	 * @param stdClass $post Forum source row.
	 * @return array<string, mixed> Prepared traversal node.
	 */
	protected function prepare_node( $node, $post ) {
		$node           = parent::prepare_node( $node, $post );
		$node['direct'] = $node['values'];
		return $node;
	}

	/**
	 * Validate recount-specific fields in a traversal node.
	 *
	 * @since 2.7.0 bbPress (r8315)
	 *
	 * @param array<string, mixed> $node Traversal node.
	 * @return bool Whether the recount fields are valid.
	 */
	protected function valid_extra_node( $node ) {
		if ( ! parent::valid_extra_node( $node ) ) {
			return false;
		}
		/** @var array{source:array{type:string, ...}, counted:bool, direct:mixed, ...} $validated Validated shared node fields. */
		$validated = $node;
		if ( ! is_array( $validated['direct'] ) || array_keys( $validated['direct'] ) !== $this->meta_keys
			|| $validated['source']['type'] !== $this->context['forum'] ) {
			return false;
		}
		foreach ( $validated['direct'] as $key => $value ) {
			if ( ! $this->valid_value( $key, $value, $validated['counted'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Revalidate direct counts immediately before writing a node.
	 *
	 * @since 2.7.0 bbPress (r8315)
	 *
	 * @param array<string, mixed> $node Traversal node, passed by reference.
	 * @return bool Whether the node remains safe to write.
	 */
	protected function before_write( &$node ) {
		if ( ! parent::before_write( $node ) ) {
			return false;
		}
		if ( $node['counted'] ) {
			/** @var array{id:int, direct:array<string, int>, values:array<string, int>, counted:true} $node */
			$last_changed = wp_cache_get_last_changed( 'posts' );
			if ( ! isset( $this->validated_counts[ $node['id'] ] ) || $last_changed !== $this->validated_counts[ $node['id'] ]['last_changed'] ) {
				$this->validated_counts[ $node['id'] ] = array(
					'last_changed' => $last_changed,
					'values'       => $this->values( $node['id'], null ),
				);
				if ( $this->error ) {
					return false;
				}
			}
			$direct = $this->validated_counts[ $node['id'] ]['values'];
			if ( $direct !== $node['direct'] ) {
				foreach ( $this->meta_keys as $key ) {
					$node['values'][ $key ] += $direct[ $key ] - $node['direct'][ $key ];
				}
				$node['direct'] = $direct;
				$node['phase']  = 'write';
				$node['key']    = 0;
			}
		}
		return true;
	}

	/**
	 * Return the failure reason for a metadata read failure.
	 *
	 * @since 2.7.0 bbPress (r8284)
	 *
	 * @return string Semantic failure reason.
	 */
	protected function meta_error() {
		return ( 'hidden-replies' === $this->type )
			? 'hidden-reply-metadata-read'
			: 'forum-metadata-read';
	}

	/**
	 * Merge one completed child forum into its parent totals.
	 *
	 * @since 2.7.0 bbPress (r8284)
	 *
	 * @param array{values:array<string, int>} $parent_node Parent traversal node, passed by reference.
	 * @param array{id:int, values:array<string, int>} $child Completed child traversal node.
	 * @param int                  $edge        Child forum ID used by the parent edge.
	 * @return void
	 */
	protected function merge_child( &$parent_node, $child, $edge ) {
		$total_key = $this->meta_keys[1];
		if ( 'topics' === $this->type ) {
			$total_hidden_key = $this->meta_keys[3];
			/** This filter is documented in src/includes/forums/functions.php. */
			$topic_count = apply_filters( 'bbp_update_forum_topic_count', $child['values'][ $total_key ], $edge );
			$parent_node['values'][ $total_key ] += bbp_parse_int( $topic_count );

			/** This filter is documented in src/includes/forums/template.php. */
			$hidden_count = apply_filters( 'bbp_get_forum_topic_count_hidden_int', $child['values'][ $total_hidden_key ], $edge );
			$parent_node['values'][ $total_hidden_key ] += bbp_parse_int( $hidden_count );
		} else {
			$hook = ( 'hidden-replies' === $this->type ) ? 'bbp_update_forum_reply_count_hidden' : 'bbp_update_forum_reply_count';
			/** These filters are documented in src/includes/forums/functions.php. */
			$reply_count = apply_filters( $hook, $child['values'][ $total_key ], $child['id'] );
			$parent_node['values'][ $total_key ] += bbp_parse_int( $reply_count );
		}
	}

	/**
	 * Check whether the configured count type is supported.
	 *
	 * @since 2.7.0 bbPress (r8299)
	 *
	 * @return bool Whether the count type is valid.
	 */
	protected function valid_type() {
		return in_array( $this->type, array( 'topics', 'replies', 'hidden-replies' ), true );
	}
}
