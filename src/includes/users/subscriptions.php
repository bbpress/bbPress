<?php

/**
 * bbPress User Subscriptions.
 *
 * @package bbPress
 * @subpackage Users
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/** Subscriptions *************************************************************/

/**
 * Get the users who have subscribed.
 *
 * @since 2.6.0 bbPress (r6544)
 *
 * @param int    $object_id Optional. ID of object (forum, topic, or something else).
 * @param string $type Object metadata type. Defaults to post.
 * @return array<int|string, int|string> Subscriber user IDs, or an empty array.
 */
function bbp_get_subscribers( $object_id = 0, $type = 'post' ) {
	$users = bbp_get_users_for_object( $object_id, '_bbp_subscription', $type );

	/**
	 * Filters the users who have subscribed.
	 *
	 * @since 2.6.0 bbPress (r6544)
	 *
	 * @param array<int|string, int|string> $users Subscriber user IDs, or an empty array.
	 * @param int $object_id ID of object (forum, topic, or something else).
	 * @param string $type Object metadata type. Defaults to post.
	 */
	return (array) apply_filters( 'bbp_get_subscribers', $users, $object_id, $type );
}

/**
 * Set up a user's subscribed topic query.
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.0 bbPress (r6619) Signature changed to accept an array of arguments
 *
 * @param array<string, mixed>|int $args Optional. Query arguments or a user ID.
 *
 * @return bool|array<int|string, mixed> Whether subscribed topics are available, or an empty array if no query is built.
 */
function bbp_get_user_topic_subscriptions( $args = array() ) {
	$r     = bbp_get_user_object_query( $args, 'topic_subscriptions', '_bbp_subscription' );
	$query = ! empty( $r )
		? bbp_has_topics( $r )
		: array();

	/**
	 * Filters the query result for a user's subscribed topics.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param bool|array<int|string, mixed> $query Subscribed-topic query result, or an empty array if no query was built.
	 * @param int $user_id Reserved user ID argument, always zero.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Query arguments or a user ID.
	 */
	return apply_filters( 'bbp_get_user_topic_subscriptions', $query, 0, $r, $args );
}

/**
 * Set up a user's subscribed forum query.
 *
 * @since 2.5.0 bbPress (r5156)
 * @since 2.6.0 bbPress (r6619) Signature changed to accept an array of arguments
 *
 * @param array<string, mixed>|int $args Optional. Query arguments or a user ID.
 *
 * @return bool|array<int|string, mixed> Whether subscribed forums are available, or an empty array if no query is built.
 */
function bbp_get_user_forum_subscriptions( $args = array() ) {
	$r     = bbp_get_user_object_query( $args, 'forum_subscriptions', '_bbp_subscription' );
	$query = ! empty( $r )
		? bbp_has_forums( $r )
		: array();

	/**
	 * Filters the query result for a user's subscribed forums.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param bool|array<int|string, mixed> $query Subscribed-forum query result, or an empty array if no query was built.
	 * @param int $user_id Reserved user ID argument, always zero.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Query arguments or a user ID.
	 */
	return apply_filters( 'bbp_get_user_forum_subscriptions', $query, 0, $r, $args );
}

/**
 * Get a user's subscribed terms in a taxonomy.
 *
 * @since 2.7.0 bbPress (r8335)
 *
 * @param array<string, mixed>|int $args Optional. Query arguments or a user ID. The taxonomy
 *                        argument defaults to topic tags.
 * @return bool Whether the user has subscribed terms in the taxonomy.
 */
function bbp_get_user_term_subscriptions( $args = array() ) {
	$taxonomy = is_array( $args ) && ! empty( $args['taxonomy'] )
		? sanitize_key( $args['taxonomy'] )
		: bbp_get_topic_tag_tax_id();

	// Query only when there is a valid taxonomy
	$r = taxonomy_exists( $taxonomy )
		? bbp_get_user_object_query( $args, 'term_subscriptions', '_bbp_subscription', 'term', $taxonomy )
		: array();

	$query = bbp_has_terms( $r );

	/**
	 * Filters a user's subscribed terms in a taxonomy.
	 *
	 * @since 2.7.0 bbPress (r8335)
	 *
	 * @param bool $query Whether the user has subscribed terms in the taxonomy.
	 * @param int $user_id Reserved user ID argument, always zero.
	 * @param array $r Arguments.
	 * @param array<string, mixed>|int $args Query arguments or a user ID. The taxonomy argument defaults to topic tags.
	 */
	return (bool) apply_filters( 'bbp_get_user_term_subscriptions', $query, 0, $r, $args );
}

/**
 * Get topic taxonomies that have active subscriptions.
 *
 * @since 2.7.0 bbPress (r8335)
 *
 * @return array<int|string, string> Taxonomy names.
 */
function bbp_get_topic_subscription_taxonomies() {
	$taxonomies = array();

	foreach ( get_object_taxonomies( bbp_get_topic_post_type(), 'objects' ) as $taxonomy ) {
		if ( bbp_is_subscription_subtype_active( 'term', $taxonomy->name ) ) {
			$taxonomies[] = $taxonomy->name;
		}
	}

	/**
	 * Filters the topic taxonomies that have active subscriptions.
	 *
	 * @since 2.7.0 bbPress (r8335)
	 *
	 * @param array<int|string, string> $taxonomies Taxonomy names.
	 */
	return (array) apply_filters( 'bbp_get_topic_subscription_taxonomies', $taxonomies );
}

/**
 * Get subscription contexts for users subscribed to terms assigned to a topic.
 *
 * The first matching term is used when a user subscribes to more than one term.
 * For emails, use the first term with notifications enabled and include
 * its taxonomy as the subscription subtype.
 *
 * @since 2.7.0 bbPress (r8360)
 * @since 2.7.0 bbPress (r8376) Optionally limit contexts to enabled emails.
 * @since 2.7.0 bbPress (r8808) Include the object subtype for email notifications.
 *
 * @param int  $topic_id Optional. Topic ID.
 * @param bool $for_email Optional. Only include enabled email subscriptions.
 * @return array<int, array{object_id?: int, object_type?: string, object_subtype?: string}> Subscription object data keyed by user ID.
 */
function bbp_get_topic_term_subscription_contexts( $topic_id = 0, $for_email = false ) {
	$topic_id   = bbp_get_topic_id( $topic_id );
	$taxonomies = bbp_get_topic_subscription_taxonomies();
	$term_ids   = ! empty( $topic_id ) && ! empty( $taxonomies )
		? wp_get_object_terms( $topic_id, $taxonomies, array( 'fields' => 'ids' ) )
		: array();
	$term_ids   = ! is_wp_error( $term_ids )
		? bbp_parse_id_list( $term_ids )
		: array();
	$contexts   = array();
	$subtypes   = array();

	foreach ( $term_ids as $term_id ) {
		$user_ids = bbp_get_subscribers( $term_id, 'term' );

		if ( $for_email ) {
			$term = get_term( $term_id );
			if ( ! ( $term instanceof WP_Term ) ) {
				continue;
			}

			$subtypes['term'][ $term_id ] = $term->taxonomy;
			$user_ids                     = bbp_filter_notification_user_ids( $user_ids, 'subscriptions:term:' . $term->taxonomy );
		}

		foreach ( $user_ids as $user_id ) {
			$user_id = (int) $user_id;

			if ( ! isset( $contexts[ $user_id ] ) ) {
				$contexts[ $user_id ] = array(
					'object_id'   => $term_id,
					'object_type' => 'term'
				);
			}
		}
	}

	// Preserve the existing subscriber filter

	/**
	 * Filters users subscribed to the topic's terms.
	 *
	 * @since 2.7.0 bbPress (r8335)
	 *
	 * @param int[] $value Users subscribed to the topic's terms.
	 * @param int $topic_id Topic id.
	 * @param array $term_ids Term ids.
	 * @param array $taxonomies Taxonomies.
	 */
	$user_ids = (array) apply_filters( 'bbp_get_subscribers_for_topic_terms', array_keys( $contexts ), $topic_id, $term_ids, $taxonomies );
	$user_ids = bbp_parse_id_list( $user_ids );

	// Remove filtered users and retain filtered additions without a context
	$contexts = array_intersect_key( $contexts, array_fill_keys( $user_ids, true ) );
	foreach ( $user_ids as $user_id ) {
		if ( ! isset( $contexts[ $user_id ] ) ) {
			$contexts[ $user_id ] = array();
		}
	}

	/**
	 * Filters the subscription contexts for users subscribed to terms assigned to a topic.
	 *
	 * @since 2.7.0 bbPress (r8360)
	 *
	 * @param array<int, array{object_id?: int, object_type?: string}> $contexts Subscription object data keyed by user ID.
	 * @param int $topic_id Topic ID.
	 * @param array<array-key, int> $term_ids Term IDs.
	 * @param array<int|string, string> $taxonomies Taxonomy names.
	 */
	$contexts = (array) apply_filters( 'bbp_get_topic_term_subscription_contexts', $contexts, $topic_id, $term_ids, $taxonomies );

	// Use the taxonomy already checked for email unless a filter changed the object
	if ( $for_email ) {
		foreach ( $contexts as $user_id => $context ) {
			$object_type = $context['object_type'] ?? '';
			$object_id   = bbp_parse_int( $context['object_id'] ?? 0 );

			if ( ! is_string( $object_type ) || empty( $object_type ) || ( $object_id < 1 ) ) {
				continue;
			}

			if ( ! isset( $subtypes[ $object_type ][ $object_id ] ) ) {
				$subtypes[ $object_type ][ $object_id ] = get_object_subtype( $object_type, $object_id );
			}

			$contexts[ $user_id ]['object_subtype'] = $subtypes[ $object_type ][ $object_id ];
		}
	}

	return $contexts;
}

/**
 * Get user IDs subscribed to terms assigned to a topic.
 *
 * @since 2.7.0 bbPress (r8335)
 *
 * @param int $topic_id Optional. Topic ID.
 * @return array<array-key, int> User IDs. Keys may have gaps after WordPress removes duplicates.
 */
function bbp_get_subscribers_for_topic_terms( $topic_id = 0 ) {
	$user_ids = array_keys( bbp_get_topic_term_subscription_contexts( $topic_id ) );

	return bbp_parse_id_list( $user_ids );
}

/**
 * Check whether an object supports subscriptions.
 *
 * With no object ID, this function uses the current queried post or term.
 * An object type is required for non-post objects.
 *
 * @since 2.7.0 bbPress (r8370)
 *
 * @param int    $object_id   Optional. Object ID. Defaults to the queried object.
 * @param string $object_type Optional. Registered engagement type name.
 * @return bool Whether the object supports subscriptions.
 */
function bbp_is_subscribable( $object_id = 0, $object_type = '' ) {
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';

	// Use the current queried post or term when no object ID was passed
	if ( empty( $object_id ) ) {
		$object = get_queried_object();

		if ( ( $object instanceof WP_Post ) && ( empty( $object_type ) || ( 'post' === $object_type ) ) ) {
			$object_id   = $object->ID;
			$object_type = 'post';
		} elseif ( ( $object instanceof WP_Term ) && ( empty( $object_type ) || ( 'term' === $object_type ) ) ) {
			$object_id   = $object->term_id;
			$object_type = 'term';
		}
	}

	// Posts are the default engagement type when an explicit ID is passed
	if ( ! empty( $object_id ) && empty( $object_type ) ) {
		$object_type = 'post';
	}

	// Return whether this object supports subscriptions
	return bbp_object_supports_engagement( $object_id, $object_type, 'subscription' );
}

/**
 * Check if an object (forum or topic) is in user's subscription list or not.
 *
 * @since 2.0.0 bbPress (r2668)
 *
 * @param int|float|string $user_id   Optional. User ID.
 * @param int|string       $object_id Optional. Object ID.
 * @param string $type      Object metadata type. Defaults to post.
 *
 * @return bool True if the object (forum or topic) is in user's subscriptions, otherwise false.
 */
function bbp_is_user_subscribed( $user_id = 0, $object_id = 0, $type = 'post' ) {
	$retval = bbp_is_object_of_user( $object_id, $user_id, '_bbp_subscription', $type );

	/**
	 * Filters whether an object (forum or topic) is in user's subscription list or not.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param bool $retval True if the object (forum or topic) is in user's subscriptions, otherwise false.
	 * @param int|float|string $user_id User ID.
	 * @param int|string $object_id Object ID.
	 * @param string $type Object metadata type. Defaults to post.
	 */
	return (bool) apply_filters( 'bbp_is_user_subscribed', $retval, $user_id, $object_id, $type );
}

/**
 * Add a user subscription.
 *
 * @since 2.0.0 bbPress (r2668)
 * @since 2.6.0 bbPress (r6544) Added $type parameter
 *
 * @param int|float|string $user_id   Optional. User id.
 * @param int|string       $object_id Optional. Object id.
 * @param string $type      Optional. Type of object being subscribed to.
 *
 * @return bool True if the object was added to user subscriptions, otherwise false.
 */
function bbp_add_user_subscription( $user_id = 0, $object_id = 0, $type = 'post' ) {

	// Bail if not enough info
	if ( empty( $user_id ) || empty( $object_id ) ) {
		return false;
	}

	// Bail if already subscribed
	if ( bbp_is_user_subscribed( $user_id, $object_id, $type ) ) {
		return false;
	}

	// Bail if add fails
	if ( ! bbp_add_user_to_object( $object_id, $user_id, '_bbp_subscription', $type ) ) {
		return false;
	}

	/**
	 * Fires after a user subscription is added.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param int|float|string $user_id The user ID passed by the caller.
	 * @param int|string $object_id The object ID passed by the caller.
	 * @param string $type The type.
	 */
	do_action( 'bbp_add_user_subscription', $user_id, $object_id, $type );

	return true;
}

/**
 * Remove a user subscription.
 *
 * @since 2.0.0 bbPress (r2668)
 * @since 2.6.0 bbPress (r6544) Added $type parameter
 *
 * @param int    $user_id   Optional. User id.
 * @param int    $object_id Optional. Object id.
 * @param string $type      Optional. Type of object being subscribed to.
 *
 * @return bool True if the object was removed from user subscriptions, otherwise false.
 */
function bbp_remove_user_subscription( $user_id = 0, $object_id = 0, $type = 'post' ) {

	// Bail if not enough info
	if ( empty( $user_id ) || empty( $object_id ) ) {
		return false;
	}

	// Bail if not subscribed
	if ( ! bbp_is_user_subscribed( $user_id, $object_id, $type ) ) {
		return false;
	}

	// Bail if remove fails
	if ( ! bbp_remove_user_from_object( $object_id, $user_id, '_bbp_subscription', $type ) ) {
		return false;
	}

	/**
	 * Fires after a user subscription is removed.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param int $user_id The user ID.
	 * @param int $object_id The object ID.
	 * @param string $type The type.
	 */
	do_action( 'bbp_remove_user_subscription', $user_id, $object_id, $type );

	return true;
}

/**
 * Get a user's subscription IDs across supported engagement types.
 *
 * Include posts in any status and in forums the current user cannot read,
 * because existing subscriptions remain removable after visibility changes.
 *
 * @since 2.7.0 bbPress (r8762)
 *
 * @param int $user_id User ID.
 * @param array<string, string[]>|null $selected_subtypes Optional subtypes by engagement type, or null for all.
 * @return array<string, int[]> Subscribed IDs by engagement type.
 */
function bbp_get_user_subscription_object_ids( $user_id = 0, $selected_subtypes = null ) {
	$user_id = bbp_get_user_id( $user_id, false, false );

	return bbp_get_objects_of_user_for_engagement( $user_id, '_bbp_subscription', 'subscription', $selected_subtypes );
}

/**
 * Check whether a user has any subscriptions.
 *
 * @since 2.7.0 bbPress (r8762)
 *
 * @param int $user_id User ID.
 * @return bool Whether the user has a subscription.
 */
function bbp_has_user_subscriptions( $user_id = 0 ) {
	$ids = bbp_get_user_subscription_object_ids( $user_id );

	foreach ( $ids as $object_ids ) {
		if ( ! empty( $object_ids ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Remove a user's subscriptions from selected supported subtypes.
 *
 * @since 2.7.0 bbPress (r8762)
 *
 * @param int $user_id User ID.
 * @param array<string, string[]>|null $selected_subtypes Subtypes by engagement type, or null for all.
 * @return bool Whether every subscription was removed. Returns false when
 *              there are no subscriptions or a removal fails.
 */
function bbp_remove_user_subscriptions( $user_id = 0, $selected_subtypes = null ) {
	$user_id = bbp_get_user_id( $user_id, false, false );
	$ids     = bbp_get_user_subscription_object_ids( $user_id, $selected_subtypes );
	$total   = array_sum( array_map( 'count', $ids ) );

	if ( empty( $total ) ) {
		return false;
	}

	$removed = 0;
	foreach ( $ids as $object_type => $object_ids ) {
		foreach ( $object_ids as $object_id ) {
			if ( bbp_remove_user_subscription( $user_id, $object_id, $object_type ) ) {
				++$removed;
			}
		}
	}

	return $total === $removed;
}

/**
 * Remove all of a user's supported subscriptions.
 *
 * @since 2.7.0 bbPress (r8762)
 *
 * @param int $user_id User ID.
 * @return bool Whether every subscription was removed.
 */
function bbp_remove_all_user_subscriptions( $user_id = 0 ) {
	return bbp_remove_user_subscriptions( $user_id );
}

/**
 * Build a subscription endpoint URL before adding any recipient-specific data.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param string $slug       Route slug including the optional forum root.
 * @param string $rewrite_id Query variable for plain permalinks.
 * @return string
 */
function bbp_get_mail_route_url( $slug, $rewrite_id ) {
	if ( bbp_use_pretty_urls() ) {
		return home_url( user_trailingslashit( bbp_get_root_url() . $slug ) );
	}

	return add_query_arg( $rewrite_id, '1', home_url( '/' ) );
}

/**
 * Return the same front-end subscriptions link for every recipient.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return string Shared subscriptions URL.
 */
function bbp_get_mail_subscriptions_url() {
	$url = bbp_get_mail_route_url( bbp_get_mail_subscriptions_slug(), bbp_get_mail_subscriptions_rewrite_id() );

	/**
	 * Filters the shared link to the current user's subscriptions.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param string $url Subscriptions URL.
	 */
	$filtered = apply_filters( 'bbp_get_mail_subscriptions_url', $url );

	return is_string( $filtered ) ? $filtered : $url;
}

/**
 * Resolve the shared link only after WordPress knows who followed it.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @return void
 */
function bbp_manage_email_subscriptions() {
	if ( '1' !== get_query_var( bbp_get_mail_subscriptions_rewrite_id() ) ) {
		return;
	}

	nocache_headers();

	$url = is_user_logged_in()
		? bbp_get_subscriptions_permalink( get_current_user_id() )
		: wp_login_url( bbp_get_mail_subscriptions_url() );

	if ( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Generate a signed subscription-unsubscribe token.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @param int    $user_id     User ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @param int    $expiration  Optional. Token expiration timestamp.
 * @return string|false Signed token, or false when it cannot be generated.
 */
function bbp_get_subscription_unsubscribe_token( $user_id = 0, $object_id = 0, $object_type = 'post', $expiration = 0 ) {
	$user        = get_userdata( absint( $user_id ) );
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';

	if ( ! ( $user instanceof WP_User ) || empty( $object_id ) || empty( bbp_get_engagement_type( $object_type ) ) ) {
		return false;
	}

	if ( empty( $expiration ) ) {

		/**
		 * Filters the lifetime of a subscription unsubscribe token in seconds.
		 *
		 * @since 2.7.0 bbPress (r8349)
		 *
		 * @param int $value The lifetime of a subscription unsubscribe token in seconds.
		 * @param int $user_id User id.
		 * @param int $object_id Object ID.
		 * @param string $object_type Object type.
		 */
		$lifetime = (int) apply_filters( 'bbp_subscription_unsubscribe_token_lifetime', WEEK_IN_SECONDS, $user->ID, $object_id, $object_type );
		$expiration = time() + $lifetime;
	}

	$expiration = absint( $expiration );
	if ( empty( $expiration ) ) {
		return false;
	}

	$pass_frag = substr( $user->user_pass, 8, 4 );
	$data      = implode( '|', array( $user->ID, $object_id, $object_type, $user->user_email, $pass_frag, $expiration ) );
	$hash      = hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) );

	/**
	 * Filters the signed token.
	 *
	 * @since 2.7.0 bbPress (r8349)
	 *
	 * @param string|false $value Signed token, or false when it cannot be generated.
	 * @param int $user_id User id.
	 * @param int $object_id Subscribed object ID.
	 * @param string $object_type Registered engagement type.
	 * @param int $expiration Token expiration timestamp.
	 */
	return apply_filters( 'bbp_get_subscription_unsubscribe_token', $user->ID . '|' . $expiration . '|' . $hash, $user->ID, $object_id, $object_type, $expiration );
}

/**
 * Validate a signed subscription-unsubscribe token.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @param string $token       Signed token.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @return int|false User ID when valid, otherwise false.
 */
function bbp_validate_subscription_unsubscribe_token( $token = '', $object_id = 0, $object_type = 'post' ) {
	$parts = is_string( $token )
		? explode( '|', $token )
		: array();

	if ( 3 !== count( $parts ) ) {
		return false;
	}

	list( $user_id, $expiration ) = array_map( 'absint', array_slice( $parts, 0, 2 ) );
	$expected = bbp_get_subscription_unsubscribe_token( $user_id, $object_id, $object_type, $expiration );

	if ( empty( $expected ) || ( $expiration < time() ) || ! hash_equals( $expected, $token ) ) {
		return false;
	}

	return $user_id;
}

/**
 * Get a signed URL that unsubscribes a user without requiring authentication.
 *
 * @since 2.6.25 bbPress (r8803)
 *
 * @param int    $user_id     User ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @return string|false Unsubscribe URL, or false when unavailable.
 */
function bbp_get_mail_unsubscribe_url( $user_id = 0, $object_id = 0, $object_type = 'post' ) {
	$user_id     = absint( $user_id );
	$object_id   = absint( $object_id );
	$object_type = is_string( $object_type )
		? sanitize_key( $object_type )
		: '';
	$type        = bbp_get_engagement_type( $object_type );

	if ( empty( $user_id ) || empty( $object_id ) || empty( $type ) || ! bbp_is_user_subscribed( $user_id, $object_id, $object_type ) ) {
		return false;
	}

	$token = bbp_get_subscription_unsubscribe_token( $user_id, $object_id, $object_type );
	if ( empty( $token ) ) {
		return false;
	}

	$url = bbp_get_mail_route_url( bbp_get_mail_unsubscribe_slug(), bbp_get_mail_unsubscribe_rewrite_id() );

	$url = add_query_arg(
		array(
			'action'                 => 'bbp_email_unsubscribe',
			'object_id'              => $object_id,
			'object_type'            => $object_type,
			'bbp_subscription_token' => $token
		),
		$url
	);

	/**
	 * Filters a signed URL that unsubscribes a user without requiring authentication.
	 *
	 * @since 2.7.0 bbPress (r8349)
	 *
	 * @param string|false $url Unsubscribe URL, or false when unavailable.
	 * @param int $user_id User ID.
	 * @param int $object_id Subscribed object ID.
	 * @param string $object_type Registered engagement type.
	 */
	$url = apply_filters( 'bbp_get_subscription_unsubscribe_url', $url, $user_id, $object_id, $object_type );

	/**
	 * Filters the signed unsubscribe URL in subscription emails.
	 *
	 * @since 2.6.25 bbPress (r8803)
	 *
	 * @param string|false $url         Unsubscribe URL, or false when unavailable.
	 * @param int          $user_id     User ID.
	 * @param int          $object_id   Subscribed object ID.
	 * @param string       $object_type Registered engagement type.
	 */
	return apply_filters( 'bbp_get_mail_unsubscribe_url', $url, $user_id, $object_id, $object_type );
}

/**
 * Return the signed unsubscribe URL for existing callers.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @param int    $user_id     User ID.
 * @param int    $object_id   Subscribed object ID.
 * @param string $object_type Optional. Registered engagement type.
 * @return string|false Unsubscribe URL, or false when unavailable.
 */
function bbp_get_subscription_unsubscribe_url( $user_id = 0, $object_id = 0, $object_type = 'post' ) {
	return bbp_get_mail_unsubscribe_url( $user_id, $object_id, $object_type );
}

/**
 * Handle a signed subscription-unsubscribe request.
 *
 * Normal GET requests show a confirmation form. One-click email clients and
 * that form submit `List-Unsubscribe=One-Click` with POST.
 *
 * @since 2.7.0 bbPress (r8349)
 *
 * @return void
 */
function bbp_subscription_unsubscribe_handler() {
	if ( empty( get_query_var( bbp_get_mail_unsubscribe_rewrite_id() ) ) ) {
		return;
	}

	// Do not cache unsubscribe tokens or their results.
	nocache_headers();
	set_query_var( 'bbp_subscription_unsubscribe', 'invalid' );

	if (
		empty( $_GET['bbp_subscription_token'] ) ||
		empty( $_GET['object_id'] ) ||
		empty( $_GET['action'] ) ||
		! is_string( $_GET['action'] ) ||
		( 'bbp_email_unsubscribe' !== sanitize_key( $_GET['action'] ) )
	) {
		status_header( 403 );
		return;
	}

	$token       = sanitize_text_field( wp_unslash( $_GET['bbp_subscription_token'] ) );
	$object_id   = bbp_parse_int( $_GET['object_id'] );
	$object_id   = absint( $object_id );
	$object_type = ! empty( $_GET['object_type'] ) && is_string( $_GET['object_type'] )
		? sanitize_key( $_GET['object_type'] )
		: 'post';
	$user_id     = bbp_validate_subscription_unsubscribe_token( $token, $object_id, $object_type );

	if ( empty( $user_id ) ) {
		status_header( 403 );
		return;
	}

	// Confirm normal link clicks before changing the subscription.
	if ( ! bbp_is_post_request() ) {
		set_query_var( 'bbp_subscription_unsubscribe', 'confirm' );
		status_header( 200 );
		return;
	}

	// The signed token replaces a nonce and only authorizes unsubscription.
	$one_click = isset( $_POST['List-Unsubscribe'] ) && is_string( $_POST['List-Unsubscribe'] )
		? sanitize_text_field( wp_unslash( $_POST['List-Unsubscribe'] ) )
		: ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( 'One-Click' !== $one_click ) {
		status_header( 403 );
		return;
	}

	$success = ! bbp_is_user_subscribed( $user_id, $object_id, $object_type )
		|| bbp_remove_user_subscription( $user_id, $object_id, $object_type );

	/**
	 * Fires after a subscription action is handled.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param bool $success Whether success.
	 * @param int $user_id The user ID.
	 * @param int $object_id The object ID.
	 * @param string $type The content type.
	 * @param string $object_type The object type.
	 */
	do_action( 'bbp_subscriptions_handler', $success, $user_id, $object_id, 'bbp_unsubscribe', $object_type );

	if ( empty( $success ) ) {
		set_query_var( 'bbp_subscription_unsubscribe', 'failed' );
		status_header( 500 );
		return;
	}

	set_query_var( 'bbp_subscription_unsubscribe', 'success' );
	status_header( 200 );
}

/**
 * Apply a topic form's subscription choice for its author.
 *
 * @since 2.6.20 bbPress (r7765)
 *
 * @param int $author_id Topic or reply author ID.
 * @param int $topic_id Topic ID.
 *
 * @return void
 */
function bbp_update_user_topic_subscription( $author_id = 0, $topic_id = 0 ) {

	// Bail if topic subscriptions are disabled or the form has no valid target
	if ( ! bbp_is_subscription_subtype_active( 'post', bbp_get_topic_post_type() ) || empty( $author_id ) || empty( $topic_id ) ) {
		return;
	}

	$subscribed = bbp_is_user_subscribed( $author_id, $topic_id );
	$subscheck  = ! empty( $_POST['bbp_topic_subscription'] ) && ( 'bbp_subscribe' === $_POST['bbp_topic_subscription'] );

	if ( $subscribed && ! $subscheck ) {
		bbp_remove_user_subscription( $author_id, $topic_id );
	} elseif ( ! $subscribed && $subscheck ) {
		bbp_add_user_subscription( $author_id, $topic_id );
	}
}

/**
 * Apply a topic form's subscription choice after saving the topic.
 *
 * @since 2.6.20 bbPress (r7765)
 *
 * @param int   $topic_id Topic ID.
 * @param int   $forum_id Forum ID.
 * @param array<string, mixed> $anonymous_data Anonymous author data.
 * @param int   $author_id Topic author ID.
 *
 * @return void
 */
function bbp_update_topic_subscription( $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0 ) {
	bbp_update_user_topic_subscription( $author_id, $topic_id );
}

/**
 * Apply a reply form's subscription choice after saving the reply.
 *
 * @since 2.6.20 bbPress (r7765)
 *
 * @param int   $reply_id Reply ID.
 * @param int   $topic_id Topic ID.
 * @param int   $forum_id Forum ID.
 * @param array<string, mixed> $anonymous_data Anonymous author data.
 * @param int   $author_id Reply author ID.
 *
 * @return void
 */
function bbp_update_reply_subscription( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0 ) {
	bbp_update_user_topic_subscription( $author_id, $topic_id );
}

/**
 * Handles the front end toggling of user subscriptions.
 *
 * @since 2.0.0 bbPress (r2668)
 * @since 2.6.0 bbPress (r6544)
 * @since 2.6.20 bbPress (r8024) Use the displayed user on subscriptions views.
 * @since 2.7.0 bbPress (r8306) Use the engagement type for the fallback redirect.
 * @since 2.7.0 bbPress (r8323) Require a type-scoped nonce for non-posts.
 *
 * @param string $action The requested action to compare this function to.
 * @return bool Whether the subscription was added or removed.
 */
function bbp_subscriptions_handler( $action = '' ) {

	// Default
	$success = false;

	// Bail if subscriptions not active
	if ( ! bbp_is_subscriptions_active() ) {
		return $success;
	}

	// Bail if no object ID is passed
	if ( empty( $_GET['object_id'] ) ) {
		return $success;
	}

	// Setup possible get actions
	$possible_actions = array(
		'bbp_subscribe',
		'bbp_unsubscribe'
	);

	// Bail if actions aren't meant for this function
	if ( ! in_array( $action, $possible_actions, true ) ) {
		return $success;
	}

	// Get required data
	$user_id     = bbp_is_subscriptions()
		? bbp_get_displayed_user_id()
		: bbp_get_current_user_id();
	$object_id   = bbp_parse_int( $_GET['object_id'] );
	$object_id   = absint( $object_id );
	$object_type = 'post';
	if ( ! empty( $_GET['object_type'] ) ) {
		$object_type = is_string( $_GET['object_type'] ) ? sanitize_key( $_GET['object_type'] ) : '';
	}
	$toggle_action = ( 'bbp_unsubscribe' === $action ) ? 'remove' : 'add';

	// Check for empty topic
	if ( empty( $object_id ) || ! bbp_current_user_can_toggle_engagement( $object_id, $object_type, 'subscription', $toggle_action ) ) {
		bbp_add_error( 'bbp_subscription_object_id', __( '<strong>Error</strong>: Not found. What are you subscribing/unsubscribing to?', 'bbpress' ) );

	// Check nonce
	} elseif ( ! bbp_verify_nonce_request( 'toggle-subscription_' . $object_type . '_' . $object_id ) && ( ( 'post' !== $object_type ) || ! bbp_verify_nonce_request( 'toggle-subscription_' . $object_id ) ) ) {
		bbp_add_error( 'bbp_subscription_object_id', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );

	// Check current user's ability to edit the user
	} elseif ( ! bbp_current_user_can_manage_engagements( 'subscription', $user_id ) ) {
		bbp_add_error( 'bbp_subscription_permission', __( '<strong>Error</strong>: You do not have permission to edit subscriptions of that user.', 'bbpress' ) );
	}

	// Bail if we have errors
	if ( bbp_has_errors() ) {
		return $success;
	}

	/** No errors *************************************************************/

	if ( 'bbp_unsubscribe' === $action ) {
		$success = bbp_remove_user_subscription( $user_id, $object_id, $object_type );
	} elseif ( 'bbp_subscribe' === $action ) {
		$success = bbp_add_user_subscription( $user_id, $object_id, $object_type );
	}

	// Do additional subscriptions actions
	/** This action is documented in src/includes/users/subscriptions.php. */
	do_action( 'bbp_subscriptions_handler', $success, $user_id, $object_id, $action, $object_type );

	// Success!
	if ( true === $success ) {

		// Redirect back from whence we came
		if ( ! empty( $_REQUEST['redirect_to'] ) ) {
			$redirect = $_REQUEST['redirect_to']; // Validated later
		} elseif ( bbp_is_subscriptions() ) {
			$redirect = bbp_get_subscriptions_permalink( $user_id );
		} elseif ( bbp_is_single_user() ) {
			$redirect = bbp_get_user_profile_url();
		} elseif ( is_singular( bbp_get_topic_post_type() ) ) {
			$redirect = bbp_get_topic_permalink( $object_id );
		} elseif ( is_singular( bbp_get_forum_post_type() ) ) {
			$redirect = bbp_get_forum_permalink( $object_id );
		} elseif ( is_single() || is_page() ) {
			$redirect = get_permalink();
		} else {
			$engagement_type = bbp_get_engagement_type( $object_type );
			$redirect = $engagement_type
				? $engagement_type->get_url( $object_id )
				: false;
		}

		if ( ( 'bbp_unsubscribe' === $action ) && bbp_is_subscriptions() && is_string( $redirect ) && ! empty( $redirect ) ) {
			$redirect = add_query_arg( 'subscriptions', 'removed', $redirect );
		}

		bbp_redirect( $redirect );

	// Fail! Handle errors
	} elseif ( 'bbp_unsubscribe' === $action ) {
		bbp_add_error( 'bbp_unsubscribe', __( '<strong>Error</strong>: There was a problem unsubscribing.', 'bbpress' ) );
	} elseif ( 'bbp_subscribe' === $action ) {
		bbp_add_error( 'bbp_subscribe',   __( '<strong>Error</strong>: There was a problem subscribing.', 'bbpress' ) );
	}

	return (bool) $success;
}

/**
 * Handle unsubscribing from the selected kinds of content.
 *
 * @since 2.7.0 bbPress (r8762)
 *
 * @param string $action Requested action.
 * @return void Redirects on success.
 */
function bbp_remove_user_subscriptions_handler( $action = '' ) {
	if ( 'bbp-remove-user-subscriptions' !== $action || ! bbp_is_subscriptions_active() ) {
		return;
	}

	$user_id = bbp_get_displayed_user_id();
	if ( empty( $user_id ) ) {
		return;
	}

	if ( ! bbp_verify_nonce_request( 'remove-user-subscriptions_' . $user_id ) ) {
		bbp_add_error( 'bbp_remove_user_subscriptions_nonce', __( '<strong>Error</strong>: Are you sure you wanted to do that?', 'bbpress' ) );
	}

	if ( ! bbp_current_user_can_manage_engagements( 'subscription', $user_id ) ) {
		bbp_add_error( 'bbp_remove_user_subscriptions_permission', __( '<strong>Error</strong>: You do not have permission to edit subscriptions of that user.', 'bbpress' ) );
	}

	$everything = isset( $_POST['bbp_subscription_all'] ) && ( '1' === wp_unslash( $_POST['bbp_subscription_all'] ) );
	$selected   = array();
	$posted     = isset( $_POST['bbp_subscription_subtypes'] )
		? wp_unslash( $_POST['bbp_subscription_subtypes'] )
		: array();

	if ( is_array( $posted ) ) {
		foreach ( $posted as $object_type => $subtypes ) {
			if ( ! is_string( $object_type ) || ! is_array( $subtypes ) ) {
				continue;
			}

			foreach ( $subtypes as $subtype ) {
				if ( is_string( $subtype ) ) {
					$selected[ sanitize_key( $object_type ) ][] = sanitize_key( $subtype );
				}
			}
		}
	}

	if ( ! $everything && empty( $selected ) ) {
		bbp_add_error( 'bbp_remove_user_subscriptions_selection', __( '<strong>Error</strong>: Choose what to unsubscribe from.', 'bbpress' ) );
	}

	if ( bbp_has_errors() ) {
		return;
	}

	$success = bbp_remove_user_subscriptions( $user_id, $everything ? null : $selected );

	/**
	 * Fires after attempting to remove a user's subscriptions.
	 *
	 * @since 2.7.0 bbPress (r8762)
	 *
	 * @param bool $success Whether every subscription was removed.
	 * @param int  $user_id User ID.
	 */
	do_action( 'bbp_remove_user_subscriptions_handler', $success, $user_id );

	if ( true === $success ) {
		$redirect = add_query_arg( 'subscriptions', 'removed', bbp_get_subscriptions_permalink( $user_id ) );
		bbp_redirect( $redirect );
	}

	$remaining = bbp_get_user_subscription_object_ids( $user_id, $everything ? null : $selected );
	$remaining = array_sum( array_map( 'count', $remaining ) );

	if ( $remaining ) {
		bbp_add_error( 'bbp_remove_user_subscriptions', __( '<strong>Error</strong>: Some subscriptions could not be removed.', 'bbpress' ) );
	} else {
		bbp_add_error( 'bbp_remove_user_subscriptions_none', __( 'There is nothing left to unsubscribe from.', 'bbpress' ), 'message' );
	}
}

/**
 * Get a user's subscribed forum ids.
 *
 * @since 2.5.0 bbPress (r5156)
 *
 * @param int $user_id Optional. User id.
 *
 * @return array<array-key, int|WP_Post> Forum IDs, or posts when query fields are overridden.
 */
function bbp_get_user_subscribed_forum_ids( $user_id = 0 ) {
	return bbp_get_user_object_ids(
		array(
			'user_id'     => $user_id,
			'rel_key'     => '_bbp_subscription',
			'object_type' => bbp_get_forum_post_type(),
			'filter'      => 'user_subscribed_forum_ids'
		)
	);
}

/**
 * Get a user's subscribed topic ids.
 *
 * @since 2.0.0 bbPress (r2668)
 *
 * @param int $user_id Optional. User id.
 *
 * @return array<array-key, int|WP_Post> Topic IDs, or posts when query fields are overridden.
 */
function bbp_get_user_subscribed_topic_ids( $user_id = 0 ) {
	return bbp_get_user_object_ids(
		array(
			'user_id' => $user_id,
			'rel_key' => '_bbp_subscription',
			'filter'  => 'user_subscribed_topic_ids'
		)
	);
}

/** Deprecated ****************************************************************/

/**
 * Get a user's subscribed topics.
 *
 * @since 2.0.0 bbPress (r2668)
 * @deprecated 2.5.0 bbPress (r5156)
 *
 * @param int $user_id Optional. User id.
 *
 * @return bool|array<int|string, mixed> Whether subscribed topics are available, or an empty array if no query is built.
 */
function bbp_get_user_subscriptions( $user_id = 0 ) {
	_deprecated_function( __FUNCTION__, '2.5', 'bbp_get_user_topic_subscriptions()' );
	$query = bbp_get_user_topic_subscriptions( $user_id );

	/**
	 * Filters a user's subscribed topics.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param bool|array<int|string, mixed> $query Whether subscribed topics are available, or an empty array if no query is built.
	 * @param int $user_id User id.
	 */
	return apply_filters( 'bbp_get_user_subscriptions', $query, $user_id );
}

/**
 * Get the users who have subscribed to the forum.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $forum_id Optional. forum id.
 *
 * @return array<int|string, int|string> Forum subscribers, or an empty array.
 */
function bbp_get_forum_subscribers( $forum_id = 0 ) {
	$users = bbp_get_users_for_object( $forum_id, '_bbp_subscription' );

	/**
	 * Filters the users who have subscribed to the forum.
	 *
	 * @since 2.5.0 bbPress (r5156)
	 *
	 * @param array<int|string, int|string> $users Forum subscribers, or an empty array.
	 * @param int $forum_id forum id.
	 */
	return (array) apply_filters( 'bbp_get_forum_subscribers', $users, $forum_id );
}

/**
 * Get the users who have subscribed to the topic.
 *
 * @since 2.0.0 bbPress (r2668)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $topic_id Optional. Topic id.
 *
 * @return array<int|string, int|string> Topic subscribers, or an empty array.
 */
function bbp_get_topic_subscribers( $topic_id = 0 ) {
	$users = bbp_get_users_for_object( $topic_id, '_bbp_subscription' );

	/**
	 * Filters the users who have subscribed to the topic.
	 *
	 * @since 2.0.0 bbPress (r2668)
	 *
	 * @param array<int|string, int|string> $users Topic subscribers, or an empty array.
	 * @param int $topic_id Topic id.
	 */
	return (array) apply_filters( 'bbp_get_topic_subscribers', $users, $topic_id );
}

/**
 * Check if a forum is in user's subscription list or not.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $user_id  Optional. User id.
 * @param int $forum_id Optional. Forum id.
 *
 * @return bool True if the forum is in user's subscriptions, otherwise false.
 */
function bbp_is_user_subscribed_to_forum( $user_id = 0, $forum_id = 0 ) {
	return bbp_is_user_subscribed( $user_id, $forum_id );
}

/**
 * Check if a topic is in user's subscription list or not.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543) Use bbp_is_user_subscribed()
 *
 * @param int $user_id Optional. User id.
 * @param int $topic_id Optional. Topic id.
 * @return bool True if the topic is in user's subscriptions, otherwise false.
 */
function bbp_is_user_subscribed_to_topic( $user_id = 0, $topic_id = 0 ) {
	return bbp_is_user_subscribed( $user_id, $topic_id );
}

/**
 * Remove a forum from user's subscriptions.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $user_id Optional. User id.
 * @param int $forum_id Optional. forum id.
 * @return bool True if the forum was removed from user's subscriptions,
 *               otherwise false.
 */
function bbp_remove_user_forum_subscription( $user_id = 0, $forum_id = 0 ) {
	return bbp_remove_user_subscription( $user_id, $forum_id );
}

/**
 * Remove a topic from user's subscriptions.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $user_id Optional. User id.
 * @param int $topic_id Optional. Topic id.
 * @return bool True if the topic was removed from user's subscriptions,
 *               otherwise false.
 */
function bbp_remove_user_topic_subscription( $user_id = 0, $topic_id = 0 ) {
	return bbp_remove_user_subscription( $user_id, $topic_id );
}

/**
 * Add a forum to user's subscriptions.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $user_id Optional. User id.
 * @param int $forum_id Optional. forum id.
 * @return bool Always true.
 */
function bbp_add_user_forum_subscription( $user_id = 0, $forum_id = 0 ) {
	return bbp_add_user_subscription( $user_id, $forum_id );
}

/**
 * Add a topic to user's subscriptions.
 *
 * Note that both the User and Topic should be verified to exist before using
 * this function. Originally both were validated, but because this function is
 * frequently used within a loop, those verifications were moved upstream to
 * improve performance on topics with many engaged users.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param int $user_id Optional. User id.
 * @param int $topic_id Optional. Topic id.
 * @return bool Always true.
 */
function bbp_add_user_topic_subscription( $user_id = 0, $topic_id = 0 ) {
	return bbp_add_user_subscription( $user_id, $topic_id );
}

/**
 * Handles the front end toggling of forum subscriptions.
 *
 * @since 2.5.0 bbPress (r5156)
 * @deprecated 2.6.0 bbPress (r6543)
 *
 * @param string $action Subscription action to handle.
 * @return bool Whether the subscription was added or removed.
 */
function bbp_forum_subscriptions_handler( $action = '' ) {
	return bbp_subscriptions_handler( $action );
}
