<?php

/**
 * bbPress User Engagements Term Type.
 *
 * @package bbPress
 * @subpackage Users
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Engagement type for taxonomy terms.
 *
 * @since 2.7.0 bbPress (r8323)
 */
class BBP_User_Engagements_Type_Term extends BBP_User_Engagements_Type {

	/**
	 * Clean up subscriptions after a term is deleted.
	 *
	 * Cleanup also applies when a taxonomy is no longer opted in, because it
	 * may still have subscriptions stored from when it was.
	 *
	 * @since 2.7.0 bbPress (r8390)
	 * @return void
	 */
	public function register_cleanup() {
		add_action( 'delete_term', array( $this, 'cleanup_deleted_term' ), 10, 3 );
	}

	/**
	 * Stop cleaning up terms when this type is replaced or deregistered.
	 *
	 * @since 2.7.0 bbPress (r8390)
	 * @return void
	 */
	public function unregister_cleanup() {
		remove_action( 'delete_term', array( $this, 'cleanup_deleted_term' ) );
	}

	/**
	 * Remove subscriptions to a deleted term.
	 *
	 * @since 2.7.0 bbPress (r8390)
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return void
	 */
	public function cleanup_deleted_term( $term_id = 0, $tt_id = 0, $taxonomy = '' ) {
		$tax = get_taxonomy( $taxonomy );

		// Storage terms are not subscribed objects
		if ( ( $tax instanceof WP_Taxonomy ) && ! empty( $tax->bbp_engagement_storage ) ) {
			return;
		}

		bbp_remove_object_from_all_users( $term_id, '_bbp_subscription', 'term' );
	}

	/**
	 * Check whether a term supports an engagement.
	 *
	 * Terms may only be subscribed to when their taxonomy opts in with the
	 * `bbp_subscriptions` registration argument.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 * @since 2.7.0 bbPress (r8330) Check the taxonomy subtype setting.
	 *
	 * @param string $engagement Favorite or subscription.
	 * @param int    $object_id  Term ID.
	 * @return bool Whether the term supports the engagement.
	 */
	public function supports( $engagement = '', $object_id = 0 ) {
		$term = $this->get_term( $object_id );

		if ( ! ( $term instanceof WP_Term ) ) {
			return false;
		}

		$taxonomy = get_taxonomy( $term->taxonomy );

		return ( 'subscription' === $engagement )
			&& ( $taxonomy instanceof WP_Taxonomy )
			&& ! empty( $taxonomy->bbp_subscriptions )
			&& bbp_is_subscription_subtype_active( 'term', $term->taxonomy );
	}

	/**
	 * Check whether the current user can read a term.
	 *
	 * Reading a term requires its taxonomy to be viewable, and the same access
	 * as reading forum content.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 *
	 * @param int $object_id Term ID.
	 * @return bool Whether the current user can read the term.
	 */
	public function current_user_can_read( $object_id = 0 ) {
		$term = $this->get_term( $object_id );

		return ( $term instanceof WP_Term )
			&& is_taxonomy_viewable( $term->taxonomy )
			&& current_user_can( 'spectate' );
	}

	/**
	 * Check whether term queries support `tax_query`.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 *
	 * @return bool False, because WP_Term_Query does not support `tax_query`.
	 */
	public function supports_tax_query() {
		return false;
	}

	/**
	 * Get query arguments that limit results to specific terms.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 *
	 * @param array<int> $object_ids Term IDs, preserving source keys.
	 * @return array<string, mixed> Query arguments.
	 */
	public function get_query_args( $object_ids = array() ) {
		return array(
			'include' => $object_ids
		);
	}

	/**
	 * Get query arguments that limit results to a taxonomy.
	 *
	 * @since 2.7.0 bbPress (r8335)
	 *
	 * @param string $object_subtype Taxonomy name.
	 * @return array<string, mixed> Query arguments.
	 */
	public function get_subtype_query_args( $object_subtype = '' ) {
		$object_subtype = is_string( $object_subtype )
			? sanitize_key( $object_subtype )
			: '';

		return ! empty( $object_subtype )
			? array(
				'taxonomy' => $object_subtype
			)
			: array();
	}

	/**
	 * Get taxonomies registered for an engagement, including inactive ones.
	 *
	 * @since 2.7.0 bbPress (r8762)
	 *
	 * @param string $engagement Favorite or subscription.
	 * @return string[] Supported taxonomy names.
	 */
	public function get_supported_subtypes( $engagement = '' ) {
		if ( 'subscription' !== $engagement ) {
			return array();
		}

		$subtypes = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( isset( $taxonomy->bbp_subscriptions ) ) {
				$subtypes[] = $taxonomy->name;
			}
		}

		return $subtypes;
	}

	/**
	 * Restrict stored IDs to terms of a registered taxonomy.
	 *
	 * @since 2.7.0 bbPress (r8762)
	 *
	 * @param array<int> $object_ids Stored term IDs.
	 * @param string|string[] $object_subtype Taxonomy name or names.
	 * @return array<int> Matching term IDs in source order.
	 */
	public function get_subtype_object_ids( $object_ids = array(), $object_subtype = '' ) {
		$object_ids = array_values( array_filter( bbp_parse_id_list( $object_ids ) ) );
		$subtypes   = is_array( $object_subtype ) ? $object_subtype : array( $object_subtype );
		$subtypes   = array_filter( $subtypes, 'is_string' );
		$subtypes   = array_values( array_unique( array_filter( array_map( 'sanitize_key', $subtypes ), 'taxonomy_exists' ) ) );

		if ( empty( $object_ids ) || empty( $subtypes ) ) {
			return array();
		}

		$found_ids = array();
		_prime_term_caches( $object_ids, false );

		foreach ( $object_ids as $object_id ) {
			$term = WP_Term::get_instance( $object_id );
			if ( ( $term instanceof WP_Term ) && in_array( $term->taxonomy, $subtypes, true ) ) {
				$found_ids[] = $object_id;
			}
		}

		return $found_ids;
	}

	/**
	 * Get a taxonomy's plural label.
	 *
	 * @since 2.7.0 bbPress (r8762)
	 *
	 * @param string $object_subtype Taxonomy name.
	 * @return string Plural label, or an empty string when unavailable.
	 */
	public function get_subtype_label( $object_subtype = '' ) {
		$taxonomy = get_taxonomy( $object_subtype );

		return ( ( $taxonomy instanceof WP_Taxonomy ) && is_string( $taxonomy->labels->name ) )
			? $taxonomy->labels->name
			: '';
	}

	/**
	 * Get the URL of a term.
	 *
	 * Topic tags use their own link, so its filter still applies.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 *
	 * @param int $object_id Term ID.
	 * @return string|false Term archive URL, or false if the term does not exist.
	 */
	public function get_url( $object_id = 0 ) {
		$term = $this->get_term( $object_id );

		if ( ! ( $term instanceof WP_Term ) ) {
			return false;
		}

		// Topic tags use their own link
		$url = ( bbp_get_topic_tag_tax_id() === $term->taxonomy )
			? bbp_get_topic_tag_link( $term->slug )
			: get_term_link( $term );

		return ( ! empty( $url ) && ! is_wp_error( $url ) )
			? $url
			: false;
	}

	/**
	 * Get a term by ID.
	 *
	 * @since 2.7.0 bbPress (r8323)
	 *
	 * @param int $object_id Term ID.
	 * @return WP_Term|null|WP_Error The term, or nothing if it does not exist.
	 */
	private function get_term( $object_id = 0 ) {
		return ! empty( $object_id )
			? get_term( (int) $object_id )
			: null;
	}
}
