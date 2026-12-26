<?php

/**
 * bbPress Admin Metaboxes.
 *
 * @package bbPress
 * @subpackage Administration
 */

/** Dashboard *****************************************************************/

/**
 * Read a display count and its plural selector from filtered statistics.
 *
 * @since 2.7.0 bbPress (r8641)
 * @access private
 *
 * @param array<string, mixed> $statistics Filtered statistics.
 * @param string               $key        Count key.
 * @return array{string, int} Display count and plural selector.
 */
function bbp_admin_get_statistic( $statistics, $key ) {
	$display = isset( $statistics[ $key ] ) ? $statistics[ $key ] : 0;
	$count   = isset( $statistics[ "{$key}_int" ] ) ? $statistics[ "{$key}_int" ] : 0;

	return array(
		is_scalar( $display ) ? (string) $display : '0',
		is_scalar( $count ) ? (int) $count : 0
	);
}

/**
 * Filter the Dashboard "at a glance" items and append bbPress elements to it.
 *
 * @since 2.6.0 bbPress (r5269)
 *
 * @param array<int|string, string> $elements Optional. The existing "at a glance" dashboard items.
 * @return array<int|string, string>
 */
function bbp_filter_dashboard_glance_items( $elements = array() ) {

	// Bail if user cannot spectate
	if ( ! current_user_can( 'spectate' ) ) {
		return $elements;
	}

	// Get the statistics
	$r = bbp_get_statistics(
		array(
			'count_pending_topics'  => false,
			'count_private_topics'  => false,
			'count_spammed_topics'  => false,
			'count_trashed_topics'  => false,
			'count_pending_replies' => false,
			'count_private_replies' => false,
			'count_spammed_replies' => false,
			'count_trashed_replies' => false,
			'count_empty_tags'      => false
		)
	);

	// Users
	if ( isset( $r['user_count'] ) ) {
		list( $display, $count ) = bbp_admin_get_statistic( $r, 'user_count' );
		$link       = admin_url( 'users.php' );
		/* translators: %s: Number of users */
		$text       = sprintf( _n( '%s User', '%s Users', $count, 'bbpress' ), $display );
		$elements[] = current_user_can( 'edit_users' )
			? '<a href="' . esc_url( $link ) . '" class="bbp-glance-users">' . esc_html( $text ) . '</a>'
			: esc_html( $text );
	}

	// Forums
	if ( isset( $r['forum_count'] ) ) {
		list( $display, $count ) = bbp_admin_get_statistic( $r, 'forum_count' );
		$link       = add_query_arg( array( 'post_type' => bbp_get_forum_post_type() ), admin_url( 'edit.php' ) );
		/* translators: %s: Number of forums */
		$text       = sprintf( _n( '%s Forum', '%s Forums', $count, 'bbpress' ), $display );
		$elements[] = current_user_can( 'publish_forums' )
			? '<a href="' . esc_url( $link ) . '" class="bbp-glance-forums">' . esc_html( $text ) . '</a>'
			: esc_html( $text );
	}

	// Topics
	if ( isset( $r['topic_count'] ) ) {
		list( $display, $count ) = bbp_admin_get_statistic( $r, 'topic_count' );
		$link       = add_query_arg( array( 'post_type' => bbp_get_topic_post_type() ), admin_url( 'edit.php' ) );
		/* translators: %s: Number of topics */
		$text       = sprintf( _n( '%s Topic', '%s Topics', $count, 'bbpress' ), $display );
		$elements[] = current_user_can( 'publish_topics' )
			? '<a href="' . esc_url( $link ) . '" class="bbp-glance-topics">' . esc_html( $text ) . '</a>'
			: esc_html( $text );
	}

	// Replies
	if ( isset( $r['reply_count'] ) ) {
		list( $display, $count ) = bbp_admin_get_statistic( $r, 'reply_count' );
		$link       = add_query_arg( array( 'post_type' => bbp_get_reply_post_type() ), admin_url( 'edit.php' ) );
		/* translators: %s: Number of replies */
		$text       = sprintf( _n( '%s Reply', '%s Replies', $count, 'bbpress' ), $display );
		$elements[] = current_user_can( 'publish_replies' )
			? '<a href="' . esc_url( $link ) . '" class="bbp-glance-replies">' . esc_html( $text ) . '</a>'
			: esc_html( $text );
	}

	// Topic Tags
	if ( bbp_allow_topic_tags() && isset( $r['topic_tag_count'] ) ) {
		list( $display, $count ) = bbp_admin_get_statistic( $r, 'topic_tag_count' );
		$args = array(
			'taxonomy'  => bbp_get_topic_tag_tax_id(),
			'post_type' => bbp_get_topic_post_type()
		);
		$link = add_query_arg( $args, admin_url( 'edit-tags.php' ) );
		/* translators: %s: Number of topic tags */
		$text = sprintf( _n( '%s Topic Tag', '%s Topic Tags', $count, 'bbpress' ), $display );

		$elements[] = current_user_can( 'manage_topic_tags' )
			? '<a href="' . esc_url( $link ) . '" class="bbp-glance-topic-tags">' . esc_html( $text ) . '</a>'
			: esc_html( $text );
	}

	/**
	 * Filters the "at a glance" dashboard items.
	 *
	 * @since 2.6.0 bbPress (r5268)
	 *
	 * @param array<int|string, string> $elements The existing "at a glance" dashboard items.
	 * @param array $r        The statistics array.
	 */
	return (array) apply_filters( 'bbp_dashboard_at_a_glance', $elements, $r );
}

/**
 * bbPress Dashboard Right Now Widget.
 *
 * Adds a dashboard widget with forum statistics.
 *
 * @since 2.0.0 bbPress (r2770)
 *
 * @deprecated 2.6.0 bbPress (r5268)
 * @return void
 */
function bbp_dashboard_widget_right_now() {

	// Get the statistics
	$r = bbp_get_statistics(); ?>

	<div class="table table_content">

		<p class="sub"><?php esc_html_e( 'Discussion', 'bbpress' ); ?></p>

		<table>

			<tr class="first">

				<?php
					list( $num, $count ) = bbp_admin_get_statistic( $r, 'forum_count' );
					$text = _n( 'Forum', 'Forums', $count, 'bbpress' );
					if ( current_user_can( 'publish_forums' ) ) {
						$link = add_query_arg( array( 'post_type' => bbp_get_forum_post_type() ), admin_url( 'edit.php' ) );
						$num  = '<a href="' . esc_url( $link ) . '">' . $num  . '</a>';
						$text = '<a href="' . esc_url( $link ) . '">' . $text . '</a>';
					}
				?>

				<td class="first b b-forums"><?php echo $num; ?></td>
				<td class="t forums"><?php echo $text; ?></td>

			</tr>

			<tr>

				<?php
					list( $num, $count ) = bbp_admin_get_statistic( $r, 'topic_count' );
					$text = _n( 'Topic', 'Topics', $count, 'bbpress' );
					if ( current_user_can( 'publish_topics' ) ) {
						$link = add_query_arg( array( 'post_type' => bbp_get_topic_post_type() ), admin_url( 'edit.php' ) );
						$num  = '<a href="' . esc_url( $link ) . '">' . $num  . '</a>';
						$text = '<a href="' . esc_url( $link ) . '">' . $text . '</a>';
					}
				?>

				<td class="first b b-topics"><?php echo $num; ?></td>
				<td class="t topics"><?php echo $text; ?></td>

			</tr>

			<tr>

				<?php
					list( $num, $count ) = bbp_admin_get_statistic( $r, 'reply_count' );
					$text = _n( 'Reply', 'Replies', $count, 'bbpress' );
					if ( current_user_can( 'publish_replies' ) ) {
						$link = add_query_arg( array( 'post_type' => bbp_get_reply_post_type() ), admin_url( 'edit.php' ) );
						$num  = '<a href="' . esc_url( $link ) . '">' . $num  . '</a>';
						$text = '<a href="' . esc_url( $link ) . '">' . $text . '</a>';
					}
				?>

				<td class="first b b-replies"><?php echo $num; ?></td>
				<td class="t replies"><?php echo $text; ?></td>

			</tr>

			<?php if ( bbp_allow_topic_tags() ) : ?>

				<tr>

					<?php
						list( $num, $count ) = bbp_admin_get_statistic( $r, 'topic_tag_count' );
						$text = _n( 'Topic Tag', 'Topic Tags', $count, 'bbpress' );
						if ( current_user_can( 'manage_topic_tags' ) ) {
							$args = array(
								'taxonomy'  => bbp_get_topic_tag_tax_id(),
								'post_type' => bbp_get_topic_post_type()
							);
							$link = add_query_arg( $args, admin_url( 'edit-tags.php' ) );
							$num  = '<a href="' . esc_url( $link ) . '">' . $num  . '</a>';
							$text = '<a href="' . esc_url( $link ) . '">' . $text . '</a>';
						}
					?>

					<td class="first b b-topic_tags"><span class="total-count"><?php echo $num; ?></span></td>
					<td class="t topic_tags"><?php echo $text; ?></td>

				</tr>

			<?php endif; ?>

			<?php
			/**
			 * Fires after the content table in the bbPress dashboard widget.
			 *
			 * @since 2.0.0 bbPress (r2770)
			 */
			do_action( 'bbp_dashboard_widget_right_now_content_table_end' ); ?>

		</table>

	</div>


	<div class="table table_discussion">

		<p class="sub"><?php esc_html_e( 'Users &amp; Moderation', 'bbpress' ); ?></p>

		<table>

			<tr class="first">

				<?php
					list( $num, $count ) = bbp_admin_get_statistic( $r, 'user_count' );
					$text = _n( 'User', 'Users', $count, 'bbpress' );
					if ( current_user_can( 'edit_users' ) ) {
						$link = admin_url( 'users.php' );
						$num  = '<a href="' . $link . '">' . $num  . '</a>';
						$text = '<a href="' . $link . '">' . $text . '</a>';
					}
				?>

				<td class="b b-users"><span class="total-count"><?php echo $num; ?></span></td>
				<td class="last t users"><?php echo $text; ?></td>

			</tr>

			<?php if ( isset( $r['topic_count_hidden'] ) ) : ?>

				<tr>

					<?php
						list( $num, $count ) = bbp_admin_get_statistic( $r, 'topic_count_hidden' );
						$title = isset( $r['hidden_topic_title'] ) && is_scalar( $r['hidden_topic_title'] ) ? (string) $r['hidden_topic_title'] : '';
						$text  = _n( 'Hidden Topic', 'Hidden Topics', $count, 'bbpress' );
						$link = add_query_arg( array( 'post_type' => bbp_get_topic_post_type() ), admin_url( 'edit.php' ) );
						if ( '0' !== $num ) {
							$link = add_query_arg( array( 'post_status' => bbp_get_spam_status_id() ), $link );
						}
						$num  = '<a href="' . esc_url( $link ) . '" title="' . esc_attr( $title ) . '">' . $num  . '</a>';
						$text = '<a class="waiting" href="' . esc_url( $link ) . '" title="' . esc_attr( $title ) . '">' . $text . '</a>';
					?>

					<td class="b b-hidden-topics"><?php echo $num; ?></td>
					<td class="last t hidden-replies"><?php echo $text; ?></td>

				</tr>

			<?php endif; ?>

			<?php if ( isset( $r['reply_count_hidden'] ) ) : ?>

				<tr>

					<?php
						list( $num, $count ) = bbp_admin_get_statistic( $r, 'reply_count_hidden' );
						$title = isset( $r['hidden_reply_title'] ) && is_scalar( $r['hidden_reply_title'] ) ? (string) $r['hidden_reply_title'] : '';
						$text  = _n( 'Hidden Reply', 'Hidden Replies', $count, 'bbpress' );
						$link = add_query_arg( array( 'post_type' => bbp_get_reply_post_type() ), admin_url( 'edit.php' ) );
						if ( '0' !== $num ) {
							$link = add_query_arg( array( 'post_status' => bbp_get_spam_status_id() ), $link );
						}
						$num  = '<a href="' . esc_url( $link ) . '" title="' . esc_attr( $title ) . '">' . $num  . '</a>';
						$text = '<a class="waiting" href="' . esc_url( $link ) . '" title="' . esc_attr( $title ) . '">' . $text . '</a>';
					?>

					<td class="b b-hidden-replies"><?php echo $num; ?></td>
					<td class="last t hidden-replies"><?php echo $text; ?></td>

				</tr>

			<?php endif; ?>

			<?php if ( bbp_allow_topic_tags() && isset( $r['empty_topic_tag_count'] ) ) : ?>

				<tr>

					<?php
						list( $num, $count ) = bbp_admin_get_statistic( $r, 'empty_topic_tag_count' );
						$text = _n( 'Empty Topic Tag', 'Empty Topic Tags', $count, 'bbpress' );
						$args = array(
							'taxonomy'  => bbp_get_topic_tag_tax_id(),
							'post_type' => bbp_get_topic_post_type()
						);
						$link = add_query_arg( $args, admin_url( 'edit-tags.php' ) );
						$num  = '<a href="' . esc_url( $link ) . '">' . $num  . '</a>';
						$text = '<a class="waiting" href="' . esc_url( $link ) . '">' . $text . '</a>';
					?>

					<td class="b b-hidden-topic-tags"><?php echo $num; ?></td>
					<td class="last t hidden-topic-tags"><?php echo $text; ?></td>

				</tr>

			<?php endif; ?>

			<?php
			/**
			 * Fires after the discussion table in the bbPress dashboard widget.
			 *
			 * @since 2.0.0 bbPress (r2770)
			 */
			do_action( 'bbp_dashboard_widget_right_now_discussion_table_end' ); ?>

		</table>

	</div>

	<?php
	/**
	 * Fires after the tables in the bbPress dashboard widget.
	 *
	 * @since 2.0.0 bbPress (r2770)
	 */
	do_action( 'bbp_dashboard_widget_right_now_table_end' ); ?>

	<div class="versions">

		<span id="wp-version-message">
			<?php
			printf(
				/* translators: %s: bbPress version */
				__( 'You are using <span class="b">bbPress %s</span>.', 'bbpress' ),
				bbp_get_version()
			);
			?>
		</span>

	</div>

	<br class="clear" />

	<?php

	/**
	 * Fires at the end of the bbPress dashboard widget.
	 *
	 * @since 2.0.0 bbPress (r2770)
	 */
	do_action( 'bbp_dashboard_widget_right_now_end' );
}

/** Forums ********************************************************************/

/**
 * Forum meta-box.
 *
 * The meta-box that holds all of the additional forum information.
 *
 * @since 2.0.0 bbPress (r2746)
 *
 * @param WP_Post $post The current forum post object.
 * @return void
 */
function bbp_forum_metabox( $post ) {

	// Post ID
	$post_parent = bbp_get_global_post_field( 'post_parent', 'raw'  );
	$menu_order  = bbp_get_global_post_field( 'menu_order',  'edit' );
	$menu_order  = bbp_parse_string( $menu_order );

	/** Type ******************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Type:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_forum_type_select"><?php esc_html_e( 'Type:', 'bbpress' ); ?></label>
		<?php bbp_form_forum_type_dropdown( array( 'forum_id' => $post->ID ) ); ?>
	</p>

	<?php

	/** Status ****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Status:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_forum_status_select"><?php esc_html_e( 'Status:', 'bbpress' ); ?></label>
		<?php bbp_form_forum_status_dropdown( array( 'forum_id' => $post->ID ) ); ?>
	</p>

	<?php

	/** Visibility ************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Visibility:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_forum_visibility_select"><?php esc_html_e( 'Visibility:', 'bbpress' ); ?></label>
		<?php bbp_form_forum_visibility_dropdown( array( 'forum_id' => $post->ID ) ); ?>
	</p>

	<hr />

	<?php

	/** Parent ****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Parent:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="parent_id"><?php esc_html_e( 'Forum Parent', 'bbpress' ); ?></label>
		<?php
		bbp_dropdown(
			array(
				'post_type'          => bbp_get_forum_post_type(),
				'selected'           => $post_parent,
				'numberposts'        => -1,
				'orderby'            => 'title',
				'order'              => 'ASC',
				'walker'             => '',
				'exclude'            => $post->ID,

				// Output-related
				'select_id'          => 'parent_id',
				'options_only'       => false,
				'show_none'          => esc_html__( '&mdash; No parent &mdash;', 'bbpress' ),
				'disable_categories' => false,
				'disabled'           => ''
			)
		);
		?>
	</p>

	<p>
		<strong class="label"><?php esc_html_e( 'Order:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="menu_order"><?php esc_html_e( 'Forum Order', 'bbpress' ); ?></label>
		<input name="menu_order" type="number" step="1" size="4" id="menu_order" value="<?php echo esc_attr( $menu_order ); ?>" />
	</p>

	<input name="ping_status" type="hidden" id="ping_status" value="open" />

	<?php
	wp_nonce_field( 'bbp_forum_metabox_save', 'bbp_forum_metabox' );
	/**
	 * Fires while rendering the forum metabox.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_forum_metabox', $post );
}

/** Topics ********************************************************************/

/**
 * Topic meta-box.
 *
 * The meta-box that holds all of the additional topic information.
 *
 * @since 2.0.0 bbPress (r2464)
 *
 * @param WP_Post $post The current topic post object.
 * @return void
 */
function bbp_topic_metabox( $post ) {

	/** Type ******************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Type:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_stick_topic_select"><?php esc_html_e( 'Topic Type', 'bbpress' ); ?></label>
		<?php bbp_form_topic_type_dropdown( array( 'topic_id' => $post->ID ) ); ?>
	</p>

	<?php

	/** Status ****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Status:', 'bbpress' ); ?></strong>
		<input type="hidden" name="hidden_post_status" id="hidden_post_status" value="<?php echo esc_attr( ( 'auto-draft' === $post->post_status ) ? 'draft' : $post->post_status ); ?>" />
		<label class="screen-reader-text" for="post_status_select"><?php esc_html_e( 'Select whether to open or close the topic.', 'bbpress' ); ?></label>
		<?php bbp_form_topic_status_dropdown(
			array(
				'select_id' => 'post_status',
				'topic_id'  => $post->ID
			)
		); ?>
	</p>

	<?php

	/** Parent *****************************************************************/

	?>

	<hr />

	<p>
		<strong class="label"><?php esc_html_e( 'Forum:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="parent_id"><?php esc_html_e( 'Forum', 'bbpress' ); ?></label>
		<?php
		bbp_dropdown(
			array(
				'post_type'          => bbp_get_forum_post_type(),
				'selected'           => bbp_get_topic_forum_id( $post->ID ),
				'numberposts'        => -1,
				'orderby'            => 'title',
				'order'              => 'ASC',
				'walker'             => '',
				'exclude'            => '',

				// Output-related
				'select_id'          => 'parent_id',
				'options_only'       => false,
				'show_none'          => esc_html__( '&mdash; No forum &mdash;', 'bbpress' ),
				'disable_categories' => current_user_can( 'edit_forums' ),
				'disabled'           => ''
			)
		);
		?>
	</p>

	<input name="ping_status" type="hidden" id="ping_status" value="open" />

	<?php
	wp_nonce_field( 'bbp_topic_metabox_save', 'bbp_topic_metabox' );
	/**
	 * Fires while rendering the topic metabox.
	 *
	 * @since 2.0.0 bbPress (r2479)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_topic_metabox', $post );
}

/** Replies *******************************************************************/

/**
 * Reply meta-box.
 *
 * The meta-box that holds all of the additional reply information.
 *
 * @since 2.0.0 bbPress (r2614)
 *
 * @param WP_Post $post The current reply post object.
 * @return void
 */
function bbp_reply_metabox( $post ) {

	// Get some meta
	$reply_topic_id = bbp_get_reply_topic_id( $post->ID );
	$topic_forum_id = bbp_get_topic_forum_id( $reply_topic_id );
	$forum_title    = $topic_forum_id
		? ( bbp_is_forum( $topic_forum_id ) ? bbp_get_forum_title( $topic_forum_id ) : (string) $topic_forum_id )
		: '';

	/** Status ****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Status:', 'bbpress' ); ?></strong>
		<input type="hidden" name="hidden_post_status" id="hidden_post_status" value="<?php echo esc_attr( ( 'auto-draft' === $post->post_status ) ? 'draft' : $post->post_status ); ?>" />
		<label class="screen-reader-text" for="post_status_select"><?php esc_html_e( 'Select what status to give the reply.', 'bbpress' ); ?></label>
		<?php bbp_form_reply_status_dropdown(
			array(
				'select_id' => 'post_status',
				'reply_id'  => $post->ID
			)
		); ?>
	</p>

	<hr />

	<?php

	/** Forum *****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Forum:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_forum_id"><?php esc_html_e( 'Forum', 'bbpress' ); ?></label>
		<select id="bbp_forum_id" class="bbp_dropdown" disabled="disabled" data-forum-title="<?php echo esc_attr( $forum_title ); ?>">
			<option value="" <?php selected( $topic_forum_id, 0 ); ?>><?php esc_html_e( 'No forum', 'bbpress' ); ?></option>
			<?php if ( $topic_forum_id ) : ?>
				<option value="<?php echo esc_attr( (string) $topic_forum_id ); ?>" selected="selected"><?php echo esc_html( $forum_title ); ?></option>
			<?php endif; ?>
		</select>
		<span class="bbp-reply-forum-status" role="status" aria-live="polite"></span>
	</p>

	<?php

	/** Topic *****************************************************************/

	?>

	<p>
		<strong class="label"><?php esc_html_e( 'Topic:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_topic_id"><?php esc_html_e( 'Topic', 'bbpress' ); ?></label>
		<input name="parent_id" id="bbp_topic_id" type="text" value="<?php echo esc_attr( (string) $reply_topic_id ); ?>" data-saved-topic-id="<?php echo esc_attr( (string) $reply_topic_id ); ?>" data-forum-id="<?php echo esc_attr( (string) $topic_forum_id ); ?>" data-reply-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-forum-nonce="<?php echo esc_attr( wp_create_nonce( 'bbp_reply_topic_forum_' . $post->ID ) ); ?>" data-preview-error="<?php esc_attr_e( 'The forum could not be previewed.', 'bbpress' ); ?>" data-ajax-url="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'bbp_suggest_topic' ), admin_url( 'admin-ajax.php', 'relative' ) ), 'bbp_suggest_topic_nonce' ) ); ?>" />
	</p>

	<?php

	/** Reply To **************************************************************/

	// Only show reply-to drop-down when editing an existing reply
	if ( ! empty( $reply_topic_id ) ) : ?>

		<p>
			<strong class="label"><?php esc_html_e( 'Reply To:', 'bbpress' ); ?></strong>
			<label class="screen-reader-text" for="bbp_reply_to"><?php esc_html_e( 'Reply To', 'bbpress' ); ?></label>
			<?php bbp_reply_to_dropdown( $post->ID ); ?>
		</p>

	<?php

	endif;

	?>

	<input name="ping_status" type="hidden" id="ping_status" value="open" />

	<?php
	wp_nonce_field( 'bbp_reply_metabox_save', 'bbp_reply_metabox' );
	/**
	 * Fires while rendering the reply metabox.
	 *
	 * @since 2.0.0 bbPress (r2746)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_reply_metabox', $post );
}

/**
 * Output the topic replies meta-box.
 *
 * @since 2.6.0 bbPress (r5886)
 *
 * @param WP_Post|bool $topic Optional. The current topic post object.
 *
 * @return void
 */
function bbp_topic_replies_metabox( $topic = false ) {

	// Bail if no topic to load replies for
	if ( ! ( $topic instanceof WP_Post ) ) {
		return;
	}

	// Pull in the list table class
	if ( ! class_exists( 'BBP_Topic_Replies_List_Table' ) ) {
		require_once bbp_admin()->admin_dir . '/classes/class-bbp-topic-replies-list-table.php';
	}

	// Look for pagination value
	$page = isset( $_REQUEST['page'] )
		? bbp_parse_int( $_REQUEST['page'] )
		: 0;

	// Load up the list table
	$replies_list_table = new BBP_Topic_Replies_List_Table();
	$replies_list_table->prepare_items( $topic->ID ); ?>

	<form id="bbp-topic-replies" method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( (string) $page ); ?>" />

		<?php $replies_list_table->display(); ?>
	</form>

	<?php
}

/** Users *********************************************************************/

/**
 * Anonymous user information meta-box.
 *
 * @since 2.0.0 bbPress (r3120)
 *
 * @param WP_Post $post The current post object.
 * @return void
 */
function bbp_author_metabox( $post ) {
	$author_ip = get_post_meta( $post->ID, '_bbp_author_ip', true );
	$author_ip = is_scalar( $author_ip ) ? (string) $author_ip : '';

	// Show extra bits if topic/reply is anonymous
	if ( bbp_is_reply_anonymous( $post->ID ) || bbp_is_topic_anonymous( $post->ID ) ) :
		$author_name    = get_post_meta( $post->ID, '_bbp_anonymous_name', true );
		$author_email   = get_post_meta( $post->ID, '_bbp_anonymous_email', true );
		$author_website = get_post_meta( $post->ID, '_bbp_anonymous_website', true );
		$author_name    = is_scalar( $author_name ) ? (string) $author_name : '';
		$author_email   = is_scalar( $author_email ) ? (string) $author_email : '';
		$author_website = is_scalar( $author_website ) ? (string) $author_website : '';
		?>

		<p>
			<strong class="label"><?php esc_html_e( 'Name:', 'bbpress' ); ?></strong>
			<label class="screen-reader-text" for="bbp_anonymous_name"><?php esc_html_e( 'Name', 'bbpress' ); ?></label>
			<input type="text" id="bbp_anonymous_name" name="bbp_anonymous_name" value="<?php echo esc_attr( $author_name ); ?>" />
		</p>

		<p>
			<strong class="label"><?php esc_html_e( 'Email:', 'bbpress' ); ?></strong>
			<label class="screen-reader-text" for="bbp_anonymous_email"><?php esc_html_e( 'Email', 'bbpress' ); ?></label>
			<input type="text" id="bbp_anonymous_email" name="bbp_anonymous_email" value="<?php echo esc_attr( $author_email ); ?>" />
		</p>

		<p>
			<strong class="label"><?php esc_html_e( 'Website:', 'bbpress' ); ?></strong>
			<label class="screen-reader-text" for="bbp_anonymous_website"><?php esc_html_e( 'Website', 'bbpress' ); ?></label>
			<input type="text" id="bbp_anonymous_website" name="bbp_anonymous_website" value="<?php echo esc_attr( $author_website ); ?>" />
		</p>

	<?php else :
		$author_id = bbp_parse_int( bbp_get_global_post_field( 'post_author' ) );
		?>

		<p>
			<strong class="label"><?php esc_html_e( 'ID:', 'bbpress' ); ?></strong>
			<label class="screen-reader-text" for="bbp_author_id"><?php esc_html_e( 'ID', 'bbpress' ); ?></label>
			<input type="text" id="bbp_author_id" name="post_author_override" value="<?php echo esc_attr( $author_id ); ?>" data-ajax-url="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'bbp_suggest_user' ), admin_url( 'admin-ajax.php', 'relative' ) ), 'bbp_suggest_user_nonce' ) ); ?>" />
		</p>

	<?php endif; ?>

	<p>
		<strong class="label"><?php esc_html_e( 'IP:', 'bbpress' ); ?></strong>
		<label class="screen-reader-text" for="bbp_author_ip_address"><?php esc_html_e( 'IP Address', 'bbpress' ); ?></label>
		<input type="text" id="bbp_author_ip_address" name="bbp_author_ip_address" value="<?php echo esc_attr( $author_ip ); ?>" disabled="disabled" />
	</p>

	<?php

	/**
	 * Fires while rendering the author metabox.
	 *
	 * @since 2.0.0 bbPress (r3120)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_author_metabox', $post );
}

/**
 * Moderator assignment meta-box.
 *
 * @since 2.6.0 bbPress (r6056)
 *
 * @param WP_Post $post The current forum post object.
 * @return void
 */
function bbp_moderator_assignment_metabox( $post ) {

	// Get nicenames
	$user_ids       = bbp_get_moderator_ids( $post->ID );
	$user_nicenames = bbp_get_user_nicenames_from_ids( $user_ids );
	$moderators     = ! empty( $user_nicenames )
		? implode( ', ', array_map( 'esc_attr', $user_nicenames ) )
		: ''; ?>

	<label class="screen-reader-text" for="bbp_moderators"><?php esc_html_e( 'Moderators', 'bbpress' ); ?></label>
	<input type="text" id="bbp_moderators" name="bbp_moderators" value="<?php echo esc_attr( $moderators ); ?>" />
	<p class="howto"><?php esc_html_e( 'Separate user-names with commas', 'bbpress' ); ?></p>

	<?php

	/**
	 * Fires while rendering the moderator assignment metabox.
	 *
	 * @since 2.6.0 bbPress (r6056)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_moderator_assignment_metabox', $post );
}

/**
 * See who engaged with a topic.
 *
 * @since 2.6.0 bbPress (r6334)
 *
 * @param WP_Post $post The current topic post object.
 * @return void
 */
function bbp_topic_engagements_metabox( $post ) {

	// Get user IDs
	$user_ids = bbp_get_topic_engagements( $post->ID );

	// Output
	?><p><?php

		// Relationships
		$args = array(
			'include' => $user_ids
		);

		// Users were found
		if ( ! empty( $user_ids ) && bbp_has_users( $args ) ) :
			bbp_metabox_user_links();

		// No users
		else :
			esc_html_e( 'No users have engaged to this topic.', 'bbpress' );
		endif;

	?></p><?php

	/**
	 * Fires while rendering the topic engagements metabox.
	 *
	 * @since 2.6.0 bbPress (r6334)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_topic_engagements_metabox', $post );
}

/**
 * See who is mentioned in a saved topic or reply.
 *
 * Relationships follow the post content and cannot be edited independently.
 *
 * @since 2.7.0 bbPress (r8264)
 *
 * @param WP_Post $post Topic or reply being edited.
 * @return void
 */
function bbp_mentions_metabox( $post ) {
	$cap = ( bbp_get_reply_post_type() === $post->post_type ) ? 'edit_reply' : 'edit_topic';

	// Only editors of this content may inspect its saved relationships.
	if ( ! in_array( $post->post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) || ! current_user_can( $cap, $post->ID ) ) {
		return;
	}

	$user_ids = bbp_get_users_for_object( $post->ID, '_bbp_mention' );
	$args     = array(
		'include' => $user_ids
	);

	?><p><?php

		if ( ! empty( $user_ids ) && bbp_has_users( $args ) ) :
			bbp_metabox_user_links();
		else :
			esc_html_e( 'No users are mentioned in this post.', 'bbpress' );
		endif;

	?></p><?php

	/**
	 * Fires while rendering the mentions metabox.
	 *
	 * @since 2.7.0 bbPress (r8264)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_mentions_metabox', $post );
}

/**
 * See who marked a topic as a favorite.
 *
 * @since 2.6.0 bbPress (r6197)
 * @since 2.6.0 bbPress (r6334) Updated to use BBP_User_Query
 *
 * @param WP_Post $post The current topic post object.
 * @return void
 */
function bbp_topic_favorites_metabox( $post ) {

	// Get user IDs
	$user_ids = bbp_get_topic_favoriters( $post->ID );

	// Output
	?><p><?php

		// Relationships
		$args = array(
			'include' => $user_ids
		);

		// Users were found
		if ( ! empty( $user_ids ) && bbp_has_users( $args ) ) :
			bbp_metabox_user_links();

		// No users
		else :
			esc_html_e( 'No users have favorited this topic.', 'bbpress' );
		endif;

	?></p><?php

	/**
	 * Fires while rendering the favorites metabox.
	 *
	 * @since 2.6.0 bbPress (r6197)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_favorites_metabox', $post );
}

/**
 * See who is subscribed to a topic.
 *
 * @since 2.6.0 bbPress (r6197)
 * @since 2.6.0 bbPress (r6334) Updated to use BBP_User_Query
 *
 * @param WP_Post $post The current topic post object.
 * @return void
 */
function bbp_topic_subscriptions_metabox( $post ) {

	// Get user IDs
	$user_ids = bbp_get_subscribers( $post->ID );

	// Output
	?><p><?php

		// Relationships
		$args = array(
			'include' => $user_ids
		);

		// Users were found
		if ( ! empty( $user_ids ) && bbp_has_users( $args ) ) :
			bbp_metabox_user_links();

		// No users
		else :
			esc_html_e( 'No users have subscribed to this topic.', 'bbpress' );
		endif;

	?></p><?php

	/**
	 * Fires while rendering the subscriptions metabox.
	 *
	 * @since 2.6.0 bbPress (r6197)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_subscriptions_metabox', $post );
}

/**
 * See who is subscribed to a forum.
 *
 * @since 2.6.0 bbPress (r6197)
 * @since 2.6.0 bbPress (r6334) Updated to use BBP_User_Query
 *
 * @param WP_Post $post The current forum post object.
 * @return void
 */
function bbp_forum_subscriptions_metabox( $post ) {

	// Get user IDs
	$user_ids = bbp_get_subscribers( $post->ID );

	// Output
	?><p><?php

		// Relationships
		$args = array(
			'include' => $user_ids
		);

		// Users were found
		if ( ! empty( $user_ids ) && bbp_has_users( $args ) ) :
			bbp_metabox_user_links();

		// No users
		else :
			esc_html_e( 'No users have subscribed to this forum.', 'bbpress' );
		endif;

	?></p><?php

	/**
	 * Fires while rendering the forum subscriptions metabox.
	 *
	 * @since 2.6.0 bbPress (r6197)
	 *
	 * @param WP_Post $post The post object.
	 */
	do_action( 'bbp_forum_subscriptions_metabox', $post );
}

/**
 * Loop through queried metabox users, and output links to their avatars.
 *
 * Developers Note: This function may change in a future release to include
 * additional actions, so do not use this function in any third party plugin.
 *
 * @since 2.6.0 bbPress (r6914)
 * @return void
 */
function bbp_metabox_user_links() {

	// Loop through users
	while ( bbp_users() ) {

		// Set the iterator
		bbp_the_user();

		// Get the user ID, URL, and Avatar
		$user_id     = bbp_get_user_id();
		$user_url    = bbp_validate_url( bbp_get_user_profile_url( $user_id ) );
		$user_avatar = get_avatar(
			$user_id,
			32,
			'',
			'',
			array(
				'force_display' => true
			)
		);

		// Output a link to the user avatar when the profile URL is valid
		echo ( false !== $user_url )
			? '<a href="' . esc_url( $user_url ) . '">' . $user_avatar . '</a>'
			: $user_avatar;
	}
}
