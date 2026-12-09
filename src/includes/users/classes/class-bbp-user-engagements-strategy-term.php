<?php

/**
 * bbPress User Engagements Term Strategy.
 *
 * @package bbPress
 * @subpackage Users
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Term strategy for interfacing with User Engagements.
 *
 * @since 2.6.0 bbPress (r6739)
 */
class BBP_User_Engagements_Term extends BBP_User_Engagements_Base {

	/**
	 * Type of strategy being used.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 *
	 * @var string
	 */
	public $type = 'term';

	/**
	 * Get the taxonomy a relationship is stored in.
	 *
	 * @since 2.7.0 bbPress (r8318)
	 *
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 *
	 * @return non-empty-string Taxonomy name.
	 */
	private function get_tax_key( $meta_key = '', $meta_type = 'post' ) {
		$storage_key = $this->get_storage_key( $meta_key, $meta_type );

		return "{$storage_key}_{$meta_type}";
	}

	/**
	 * Get the slug of a user's relationship term, or its prefix.
	 *
	 * @since 2.7.0 bbPress (r8318)
	 *
	 * @param string     $meta_key  The relationship key.
	 * @param string     $meta_type The relationship type (usually 'post').
	 * @param int|string $user_id   Optional. User ID. Default empty for the prefix.
	 *
	 * @return string Term slug, or slug prefix.
	 */
	private function get_user_key( $meta_key = '', $meta_type = 'post', $user_id = '' ) {
		$storage_key = $this->get_storage_key( $meta_key, $meta_type );

		return "{$storage_key}_user_id_{$user_id}";
	}

	/**
	 * Register an engagement taxonomy just-in-time for immediate use.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 *
	 * @param string $tax_key     Taxonomy key to register.
	 * @param string $object_type Object type for the taxonomy.
	 * @return void
	 */
	private function jit_taxonomy( $tax_key = '', $object_type = 'user' ) {

		// Bail if taxonomy already exists
		if ( taxonomy_exists( $tax_key ) ) {
			return;
		}

		// Register the taxonomy
		register_taxonomy(
			$tax_key,
			'bbp_' . $object_type,
			array(
				'labels'                => array(),
				'description'           => '',
				'public'                => false,
				'bbp_engagement_storage' => true,
				'publicly_queryable'    => false,
				'hierarchical'          => false,
				'show_ui'               => false,
				'show_in_menu'          => false,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => false,
				'show_admin_column'     => false,
				'meta_box_cb'           => false,
				'capabilities'          => array(),
				'rewrite'               => false,
				'query_var'             => '',
				'show_in_rest'          => false,
				'_builtin'              => false
			)
		);
	}

	/**
	 * Add a user id to an object.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 *
	 * @param int    $object_id The object id.
	 * @param int    $user_id   The user id.
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 * @param bool   $unique    Whether meta key should be unique to the object.
	 *
	 * @return bool Returns true on success, false on failure.
	 */
	public function add_user_to_object( $object_id = 0, $user_id = 0, $meta_key = '', $meta_type = 'post', $unique = false ) {
		$user_key = $this->get_user_key( $meta_key, $meta_type, $user_id );
		$tax_key  = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );

		return ! is_wp_error( wp_add_object_terms( $object_id, $user_key, $tax_key ) );
	}

	/**
	 * Remove a user id from an object.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 *
	 * @param int    $object_id The object id.
	 * @param int    $user_id   The user id.
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 *
	 * @return bool Returns true on success, false on failure.
	 */
	public function remove_user_from_object( $object_id = 0, $user_id = 0, $meta_key = '', $meta_type = 'post' ) {
		$user_key = $this->get_user_key( $meta_key, $meta_type, $user_id );
		$tax_key  = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );

		$removed = wp_remove_object_terms( $object_id, $user_key, $tax_key );

		return ! is_wp_error( $removed ) && $removed;
	}

	/**
	 * Remove a user id from all objects.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 * @since 2.6.20 bbPress (r7958) Avoid a warning when the user relationship does not exist.
	 *
	 * @param int    $user_id   The user id.
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 *
	 * @return bool Returns true on success, false on failure.
	 */
	public function remove_user_from_all_objects( $user_id = 0, $meta_key = '', $meta_type = 'post' ) {
		$user_key = $this->get_user_key( $meta_key, $meta_type, $user_id );
		$tax_key  = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );
		$term     = get_term_by( 'slug', $user_key, $tax_key );

		// Bail if term does not exist.
		if ( empty( $term ) ) {
			return false;
		}

		return true === wp_delete_term( $term->term_id, $tax_key );
	}

	/**
	 * Remove an object from all users.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 * @since 2.6.17 bbPress (r7467) Limit removal to the requested relationship taxonomy.
	 * @since 2.6.20 bbPress (r7988) Return true after removing the requested relationships.
	 *
	 * @param int    $object_id The object id.
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 *
	 * @return bool Always returns true; term relationship removal does not report failures.
	 */
	public function remove_object_from_all_users( $object_id = 0, $meta_key = '', $meta_type = 'post' ) {
		$tax_key = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );

		wp_delete_object_term_relationships( $object_id, $tax_key );

		return true;
	}

	/**
	 * Remove all users from all objects.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 * @since 2.6.20 bbPress (r7958) Implement bulk term relationship cleanup.
	 *
	 * @param string $meta_key  The relationship key.
	 * @param string $meta_type The relationship type (usually 'post').
	 *
	 * @return bool Returns true on success, false on failure.
	 */
	public function remove_all_users_from_all_objects( $meta_key = '', $meta_type = 'post' ) {
		$tax_key = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );
		$term_ids = get_terms(
			array(
				'taxonomy'               => $tax_key,
				'hide_empty'             => false,
				'fields'                 => 'ids',
				'orderby'                => 'none',
				'cache_results'          => false,
				'update_term_meta_cache' => false
			)
		);

		// Bail if terms cannot be queried.
		if ( is_wp_error( $term_ids ) ) {
			return false;
		}

		// Delete all relationship terms and their object relationships.
		foreach ( $term_ids as $term_id ) {
			$deleted = wp_delete_term( $term_id, $tax_key );

			if ( true !== $deleted ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get users of an object.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 *
	 * @param int    $object_id The object id.
	 * @param string $meta_key  The key used to index this relationship.
	 * @param string $meta_type The type of meta to look in.
	 *
	 * @return array<int> User IDs, preserving source keys.
	 */
	public function get_users_for_object( $object_id = 0, $meta_key = '', $meta_type = 'post' ) {
		$user_key = $this->get_user_key( $meta_key, $meta_type );
		$tax_key  = $this->get_tax_key( $meta_key, $meta_type );
		$this->jit_taxonomy( $tax_key );

		// Get terms
		$terms = get_terms(
			array(
				'object_ids' => $object_id,
				'taxonomy'   => $tax_key
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		// Slug part to replace
		$user_ids = array();

		// Loop through terms and get the user ID
		foreach ( $terms as $term ) {
			$user_ids[] = str_replace( $user_key, '', $term->slug );
		}

		// Parse & return
		return bbp_parse_id_list( $user_ids );
	}

	/**
	 * Get object IDs stored in a user's relationship term.
	 *
	 * @since 2.7.0 bbPress (r8762)
	 *
	 * @param int    $user_id   User ID.
	 * @param string $meta_key  Relationship key.
	 * @param string $meta_type Relationship type.
	 * @return array<int> Object IDs.
	 */
	public function get_objects_of_user( $user_id = 0, $meta_key = '', $meta_type = 'post' ) {
		$tax_key      = $this->get_tax_key( $meta_key, $meta_type );
		$user_key     = $this->get_user_key( $meta_key, $meta_type, $user_id );
		$last_changed = wp_cache_get_last_changed( 'terms' );
		$cache_key    = 'objects_of_user:' . md5( serialize( array( $tax_key, $user_key, $last_changed ) ) );
		$object_ids   = wp_cache_get( $cache_key, 'bbpress_engagements' );

		if ( is_array( $object_ids ) ) {
			return bbp_parse_id_list( $object_ids );
		}

		$bbp_db = bbp_db();
		$query  = $bbp_db->prepare(
			"SELECT t.term_id FROM {$bbp_db->terms} AS t
			INNER JOIN {$bbp_db->term_taxonomy} AS tt ON tt.term_id = t.term_id
			WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
			$tax_key,
			$user_key
		);
		$term_id = (int) $bbp_db->get_var( $query );
		$object_ids = array();

		if ( ! empty( $term_id ) ) {
			$this->jit_taxonomy( $tax_key );
			$found_ids  = get_objects_in_term( $term_id, $tax_key );
			$object_ids = is_wp_error( $found_ids ) ? array() : bbp_parse_id_list( $found_ids );
		}

		// Core bumps the terms cache version when terms or relationships change.
		wp_cache_set( $cache_key, $object_ids, 'bbpress_engagements', 5 * MINUTE_IN_SECONDS );

		return $object_ids;
	}

	/**
	 * Get the part of the query responsible for JOINing objects to relationships.
	 *
	 * Engagement types whose queries do not support `tax_query` are limited to
	 * the object IDs in the user's term instead.
	 *
	 * @since 2.6.0 bbPress (r6739)
	 * @since 2.7.0 bbPress (r8318) Use object IDs for types without `tax_query`.
	 *
	 * @param array<string, mixed>|int|string $args        User or query arguments.
	 * @param string    $context_key Query context key.
	 * @param string    $meta_key    Relationship key.
	 * @param string    $meta_type   Relationship metadata type.
	 *
	 * @return array<mixed> Query arguments after the bbPress argument filter. An empty array means callers must not run a query.
	 */
	public function get_query( $args = array(), $context_key = '', $meta_key = '', $meta_type = 'post' ) {
		$tax_key  = $this->get_tax_key( $meta_key, $meta_type );
		$user_key = $this->get_user_key( $meta_key, $meta_type );

		// Make sure the taxonomy is registered
		$this->jit_taxonomy( $tax_key );

		// Limit types without taxonomy queries to object IDs
		$type = bbp_get_engagement_type( $meta_type );
		if ( ! empty( $type ) && ! $type->supports_tax_query() ) {
			return $this->get_object_ids_query( $type, $args, $context_key, $tax_key, $user_key );
		}

		// Backwards compat for pre-2.6.0
		if ( is_numeric( $args ) ) {
			$args = array(
				'tax_query' => array(
					array(
						'taxonomy' => $tax_key,
						'terms'    => $user_key . bbp_get_user_id( $args, false, false ),
						'field'    => 'slug'
					)
				)
			);
		}

		// Default arguments
		$defaults = array(
			'tax_query' => array(
				array(
					'taxonomy' => $tax_key,
					'terms'    => $user_key . bbp_get_displayed_user_id(),
					'field'    => 'slug'
				)
			)
		);

		// Parse arguments
		return bbp_parse_args( $args, $defaults, $context_key );
	}

	/**
	 * Get a query limited to the object IDs in a user's term.
	 *
	 * @since 2.7.0 bbPress (r8318)
	 *
	 * @param BBP_User_Engagements_Type       $type        Engagement type.
	 * @param array<string, mixed>|int|string $args        Query arguments, or a user ID.
	 * @param string                          $context_key Context for parsing arguments.
	 * @param string                          $tax_key     Relationship taxonomy.
	 * @param string                          $user_key    User term slug prefix.
	 *
	 * @return array<mixed> Query arguments after the bbPress argument filter.
	 */
	private function get_object_ids_query( $type, $args = array(), $context_key = '', $tax_key = '', $user_key = '' ) {

		// Backwards compat for pre-2.6.0
		$user_id = is_numeric( $args )
			? bbp_get_user_id( $args, false, false )
			: bbp_get_displayed_user_id();

		// Get object IDs from the user's term
		$term       = get_term_by( 'slug', $user_key . $user_id, $tax_key );
		$object_ids = ! empty( $term )
			? get_objects_in_term( $term->term_id, $tax_key )
			: array();
		$object_ids = ! is_wp_error( $object_ids )
			? bbp_parse_id_list( $object_ids )
			: array();

		// Bail if the user has no objects
		if ( empty( $object_ids ) ) {
			return array();
		}

		// Limit the query to these objects
		$defaults = (array) $type->get_query_args( $object_ids );

		// Bail if this type cannot query objects
		if ( empty( $defaults ) ) {
			return array();
		}

		// Parse arguments
		return bbp_parse_args( is_array( $args ) ? $args : array(), $defaults, $context_key );
	}
}
