<?php

/**
 * bbPress Replies Admin Class.
 *
 * @package bbPress
 * @subpackage Administration
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BBP_Replies_Admin' ) ) :
/**
 * Loads bbPress replies admin area.
 *
 * @package bbPress
 * @subpackage Administration
 * @since 2.0.0 bbPress (r3095)
 */
class BBP_Replies_Admin {

	/** Variables *************************************************************/

	/**
	 * Post type for this admin component.
	 *
	 * @var string
	 */
	private $post_type = '';

	/**
	 * Accepted reply moves keyed by reply ID.
	 *
	 * @var array<int, array{old: int, new: int}>
	 */
	private $accepted_topic_moves = array();

	/** Functions *************************************************************/

	/**
	 * The main bbPress admin loader.
	 *
	 * @since 2.0.0 bbPress (r3095)
	 */
	public function __construct() {
		$this->setup_globals();
		$this->setup_actions();
	}

	/**
	 * Setup the admin hooks, actions and filters.
	 *
	 * @since 2.0.0 bbPress (r3376)
	 * @since 2.6.0 bbPress (r6101) Added bulk actions
	 *
	 * @access private
	 *
	 * @return void
	 */
	private function setup_actions() {

		// Messages
		add_filter( 'post_updated_messages', array( $this, 'updated_messages' ) );

		// Reply bulk actions, added in WordPress 4.7, see #WP16031
		if ( bbp_get_major_wp_version() >= 4.7 ) {
			add_filter( 'bulk_actions-edit-reply',        array( $this, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-reply', array( $this, 'handle_bulk_actions' ), 10, 3 );
			add_filter( 'bulk_post_updated_messages',     array( $this, 'bulk_post_updated_messages' ), 10, 2 );
		}

		// Reply column headers.
		add_filter( 'manage_' . $this->post_type . '_posts_columns',  array( $this, 'column_headers' ) );

		// Reply columns (in post row)
		add_action( 'manage_' . $this->post_type . '_posts_custom_column',  array( $this, 'column_data' ), 10, 2 );
		add_filter( 'post_row_actions',                                     array( $this, 'row_actions' ), 10, 2 );

		// Reply meta-box actions
		add_action( 'add_meta_boxes', array( $this, 'attributes_metabox' ) );
		add_action( 'add_meta_boxes', array( $this, 'author_metabox'     ) );
		add_action( 'add_meta_boxes', array( $this, 'mentions_metabox'   ) );
		add_action( 'add_meta_boxes', array( $this, 'comments_metabox'   ) );
		add_action( 'save_post',      array( $this, 'save_meta_boxes'    ) );
		add_filter( 'wp_insert_post_data', array( $this, 'filter_post_data' ), 20, 2 );

		// Check if there are any bbp_toggle_reply_* requests on admin_init, also have a message displayed
		add_action( 'load-edit.php', array( $this, 'toggle_reply'        ) );
		add_action( 'load-edit.php', array( $this, 'toggle_reply_notice' ) );

		// Add ability to filter topics and replies per forum
		add_action( 'restrict_manage_posts', array( $this, 'filter_dropdown'  ) );
		add_filter( 'bbp_request',           array( $this, 'filter_post_rows' ) );

		// Empty spam
		add_action( 'manage_posts_extra_tablenav', array( $this, 'filter_empty_spam' ) );

		// Contextual Help
		add_action( 'load-edit.php',     array( $this, 'edit_help' ) );
		add_action( 'load-post.php',     array( $this, 'new_help'  ) );
		add_action( 'load-post-new.php', array( $this, 'new_help'  ) );

		/** Dependencies ******************************************************/

		// Allow plugins to modify these actions
		/**
		 * Fires after the admin replies component is loaded.
		 *
		 * @since 2.7.0 bbPress (r7382)
		 *
		 * @param object $instance The component instance.
		 */
		do_action_ref_array( 'bbp_admin_replies_loaded', array( &$this ) );
	}

	/**
	 * Admin globals.
	 *
	 * @since 2.0.0 bbPress (r3376)
	 *
	 * @access private
	 *
	 * @return void
	 */
	private function setup_globals() {
		$this->post_type = bbp_get_reply_post_type();
	}

	/** Contextual Help *******************************************************/

	/**
	 * Contextual help for bbPress reply edit page.
	 *
	 * @since 2.1.0 bbPress (r3686)
	 *
	 * @return void
	 */
	public function edit_help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		// Overview
		$screen->add_help_tab(
			array(
				'id'      => 'overview',
				'title'   => __( 'Overview', 'bbpress' ),
				'content' =>
					'<p>' . __( 'This screen provides access to all of your replies. You can customize the display of this screen to suit your workflow.', 'bbpress' ) . '</p>'
			)
		);

		// Screen Content
		$screen->add_help_tab(
			array(
				'id'      => 'screen-content',
				'title'   => __( 'Screen Content', 'bbpress' ),
				'content' =>
					'<p>' . __( 'You can customize the display of this screen&#8217;s contents in a number of ways:', 'bbpress' ) . '</p>' .
					'<ul>' .
						'<li>' . __( 'You can hide/display columns based on your needs and decide how many replies to list per screen using the Screen Options tab.',                                                                         'bbpress' ) . '</li>' .
						'<li>' . __( 'You can filter the list of replies by reply status using the text links in the upper left to show All, Published, Draft, Pending, Trashed, or Spam replies. The default view is to show all replies.',  'bbpress' ) . '</li>' .
						'<li>' . __( 'You can view replies in a simple title list or with an excerpt. Choose the view you prefer by clicking on the icons at the top of the list on the right.',                                              'bbpress' ) . '</li>' .
						'<li>' . __( 'You can refine the list to show only replies in a specific forum or from a specific month by using the dropdown menus above the replies list. Click the Filter button after making your selection.', 'bbpress' ) . '</li>' .
					'</ul>'
			)
		);

		// Available Actions
		$screen->add_help_tab(
			array(
				'id'      => 'action-links',
				'title'   => __( 'Available Actions', 'bbpress' ),
				'content' =>
					'<p>' . __( 'Hovering over a row in the replies list will display action links that allow you to manage your reply. You can perform the following actions:', 'bbpress' ) . '</p>' .
					'<ul>' .
						'<li>' . __( '<strong>Edit</strong> takes you to the editing screen for that reply. You can also reach that screen by clicking on the reply title.',                  'bbpress' ) . '</li>' .
						//'<li>' . __( '<strong>Quick Edit</strong> provides inline access to the metadata of your reply, allowing you to update reply details without leaving this screen.', 'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>Trash</strong> removes your reply from this list and places it in the trash, from which you can permanently delete it.',                        'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>Spam</strong> removes your reply from this list and places it in the spam queue, from which you can permanently delete it.',                    'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>View</strong> will take you to your live site to view the reply.',                                                                              'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>Approve</strong> will change the status from pending to publish.',                                                                              'bbpress' ) . '</li>' .
					'</ul>'
			)
		);

		// Bulk Actions
		$screen->add_help_tab(
			array(
				'id'      => 'bulk-actions',
				'title'   => __( 'Bulk Actions', 'bbpress' ),
				'content' =>
					'<p>' . __( 'You can also edit, spam, or move multiple replies to the trash at once. Select the replies you want to act on using the checkboxes, then select the action you want to take from the Bulk Actions menu and click Apply.',           'bbpress' ) . '</p>' .
					'<p>' . __( 'When using Bulk Edit, you can change the metadata (categories, author, etc.) for all selected replies at once. To remove a reply from the grouping, just click the x next to its name in the Bulk Edit area that appears.', 'bbpress' ) . '</p>'
			)
		);

		// Help Sidebar
		$screen->set_help_sidebar(
			'<p><strong>' . __( 'For more information:', 'bbpress' ) . '</strong></p>' .
			'<p>' . __( '<a href="https://codex.bbpress.org" target="_blank">bbPress Documentation</a>',    'bbpress' ) . '</p>' .
			'<p>' . __( '<a href="https://bbpress.org/forums/" target="_blank">bbPress Support Forums</a>', 'bbpress' ) . '</p>'
		);
	}

	/**
	 * Contextual help for bbPress reply edit page.
	 *
	 * @since 2.1.0 bbPress (r3686)
	 *
	 * @return void
	 */
	public function new_help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$customize_display = '<p>' . __( 'The title field and the big reply editing Area are fixed in place, but you can reposition all the other boxes using drag and drop, and can minimize or expand them by clicking the title bar of each box. Use the Screen Options tab to unhide more boxes (Excerpt, Send Trackbacks, Custom Fields, Discussion, Slug, Author) or to choose a 1- or 2-column layout for this screen.', 'bbpress' ) . '</p>';

		$screen->add_help_tab(
			array(
				'id'      => 'customize-display',
				'title'   => __( 'Customizing This Display', 'bbpress' ),
				'content' => $customize_display,
			)
		);

		$screen->add_help_tab(
			array(
				'id'      => 'title-reply-editor',
				'title'   => __( 'Title and Reply Editor', 'bbpress' ),
				'content' =>
					'<p>' . __( '<strong>Title</strong> - Enter a title for your reply. After you enter a title, you&#8217;ll see the permalink below, which you can edit.', 'bbpress' ) . '</p>' .
					'<p>' . __( '<strong>Reply Editor</strong> - Enter the text for your reply. There are two modes of editing: Visual and HTML. Choose the mode by clicking on the appropriate tab. Visual mode gives you a WYSIWYG editor. Click the last icon in the row to get a second row of controls. The HTML mode allows you to enter raw HTML along with your reply text. You can insert media files by clicking the icons above the reply editor and following the directions. You can go to the distraction-free writing screen via the Fullscreen icon in Visual mode (second to last in the top row) or the Fullscreen button in HTML mode (last in the row). Once there, you can make buttons visible by hovering over the top area. Exit Fullscreen back to the regular reply editor.', 'bbpress' ) . '</p>'
			)
		);

		$publish_box = '<p>' . __( '<strong>Publish</strong> - You can set the terms of publishing your reply in the Publish box. For Status, Visibility, and Publish (immediately), click on the Edit link to reveal more options. Visibility includes options for password-protecting a reply or making it stay at the top of your blog indefinitely (sticky). Publish (immediately) allows you to set a future or past date and time, so you can schedule a reply to be published in the future or backdate a reply.', 'bbpress' ) . '</p>';

		if ( current_theme_supports( 'reply-thumbnails' ) && post_type_supports( bbp_get_reply_post_type(), 'thumbnail' ) ) {
			$publish_box .= '<p>' . __( '<strong>Featured Image</strong> - This allows you to associate an image with your reply without inserting it. This is usually useful only if your theme makes use of the featured image as a reply thumbnail on the home page, a custom header, etc.', 'bbpress' ) . '</p>';
		}

		$screen->add_help_tab(
			array(
				'id'      => 'reply-attributes',
				'title'   => __( 'Reply Attributes', 'bbpress' ),
				'content' =>
					'<p>' . __( 'Select the attributes that your reply should have:', 'bbpress' ) . '</p>' .
					'<ul>' .
						'<li>' . __( '<strong>Forum</strong> shows the forum of the selected topic.', 'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>Topic</strong> determines the parent topic and forum that the reply belongs to.', 'bbpress' ) . '</li>' .
						'<li>' . __( '<strong>Reply To</strong> determines the threading of the reply.', 'bbpress' ) . '</li>' .
					'</ul>'
			)
		);

		$screen->add_help_tab(
			array(
				'id'      => 'publish-box',
				'title'   => __( 'Publish Box', 'bbpress' ),
				'content' => $publish_box,
			)
		);

		$screen->set_help_sidebar(
			'<p><strong>' . __( 'For more information:', 'bbpress' ) . '</strong></p>' .
			'<p>' . __( '<a href="https://codex.bbpress.org" target="_blank">bbPress Documentation</a>',    'bbpress' ) . '</p>' .
			'<p>' . __( '<a href="https://bbpress.org/forums/" target="_blank">bbPress Support Forums</a>', 'bbpress' ) . '</p>'
		);
	}

	/**
	 * Add spam/unspam bulk actions to the bulk action dropdown.
	 *
	 * @since 2.6.0 bbPress (r6101)
	 *
	 * @param array<string, string> $actions The list of bulk actions.
	 * @return array<string, string> The filtered list of bulk actions.
	 */
	public function bulk_actions( $actions ) {

		if ( current_user_can( 'moderate' ) ) {
			if ( bbp_get_spam_status_id() === get_query_var( 'post_status' ) ) {
				$actions['unspam'] = esc_html__( 'Unspam', 'bbpress' );
			} else {
				$actions['spam'] = esc_html__( 'Spam', 'bbpress' );
			}
		}

		return $actions;
	}

	/**
	 * Add custom bulk action updated messages for replies.
	 *
	 * @since 2.6.0 bbPress (r6101)
	 *
	 * @param array<string, array<string, string>> $bulk_messages Arrays of messages, each keyed by the corresponding post type.
	 * @param array<string, int> $bulk_counts   Array of item counts for each message, used to build internationalized strings.
	 * @return array<string, array<string, string>> Bulk action messages with reply results.
	 */
	public function bulk_post_updated_messages( $bulk_messages, $bulk_counts ) {
		/* translators: %s: Number of replies */
		$bulk_messages['reply']['updated'] = _n( '%s reply updated.', '%s replies updated.', $bulk_counts['updated'], 'bbpress');
		$bulk_messages['reply']['locked']  = ( 1 === $bulk_counts['locked'] )
			? __( '1 reply not updated, somebody is editing it.', 'bbpress' )
			/* translators: %s: Number of replies */
			: _n( '%s reply not updated, somebody is editing it.', '%s replies not updated, somebody is editing them.', $bulk_counts['locked'], 'bbpress' );

		return $bulk_messages;
	}

	/**
	 * Handle spam/unspam bulk actions.
	 *
	 * @since 2.6.0 bbPress (r6101)
	 *
	 * @param string $sendback The sendback URL.
	 * @param string $doaction The action to be taken.
	 * @param list<int>  $post_ids The post IDS to take the action on.
	 * @return string The sendback URL.
	 */
	public function handle_bulk_actions( $sendback, $doaction, $post_ids ) {

		$sendback = remove_query_arg( array( 'spam', 'unspam' ), $sendback );
		$updated  = $locked = 0;

		if ( 'spam' === $doaction ) {

			foreach ( (array) $post_ids as $post_id ) {
				if ( ! current_user_can( 'moderate', $post_id ) ) {
					wp_die( esc_html__( 'Sorry, you are not allowed to spam this item.', 'bbpress' ) );
				}

				if ( wp_check_post_lock( $post_id ) ) {
					++$locked;
					continue;
				}

				if ( ! bbp_spam_reply( $post_id ) ) {
					wp_die( esc_html__( 'Error in spamming reply.', 'bbpress' ) );
				}

				++$updated;
			}

			$sendback = add_query_arg(
				array(
					'updated' => $updated,
					'ids'     => implode( ',', $post_ids ),
					'locked'  => $locked
				),
				$sendback
			);

		} elseif ( 'unspam' === $doaction ) {

			foreach ( (array) $post_ids as $post_id ) {
				if ( ! current_user_can( 'moderate', $post_id ) ) {
					wp_die( esc_html__( 'Sorry, you are not allowed to unspam this reply.', 'bbpress' ) );
				}

				if ( wp_check_post_lock( $post_id ) ) {
					++$locked;
					continue;
				}

				if ( ! bbp_unspam_reply( $post_id ) ) {
					wp_die( esc_html__( 'Error in unspamming reply.', 'bbpress' ) );
				}

				++$updated;
			}

			$sendback = add_query_arg(
				array(
					'updated' => $updated,
					'ids'     => implode( ',', $post_ids ),
					'locked'  => $locked
				),
				$sendback
			);
		}

		return $sendback;
	}

	/**
	 * Add the reply attributes meta-box.
	 *
	 * @since 2.4.0 bbPress (r4991)
	 *
	 * @return void
	 */
	public function attributes_metabox() {
		add_meta_box(
			'bbp_reply_attributes',
			esc_html__( 'Attributes', 'bbpress' ),
			'bbp_reply_metabox',
			$this->post_type,
			'side',
			'high'
		);
	}

	/**
	 * Add the author info meta-box.
	 *
	 * Allows editing of information about an author.
	 *
	 * @since 2.0.0 bbPress (r3120)
	 *
	 * @return void
	 */
	public function author_metabox() {

		// Bail if post_type is not a reply
		if ( empty( $_GET['action'] ) || ( 'edit' !== $_GET['action'] ) ) {
			return;
		}

		// Add the meta-box
		add_meta_box(
			'bbp_author_metabox',
			esc_html__( 'Author', 'bbpress' ),
			'bbp_author_metabox',
			$this->post_type,
			'side',
			'high'
		);
	}

	/**
	 * Add the mentions meta-box for saved content.
	 *
	 * @since 2.7.0 bbPress (r8264)
	 *
	 * @return void
	 */
	public function mentions_metabox() {

		// Mentions are indexed when content is saved.
		if ( empty( $_GET['action'] ) || ( 'edit' !== $_GET['action'] ) ) {
			return;
		}

		add_meta_box(
			'bbp_mentions_metabox',
			esc_html__( 'Mentions', 'bbpress' ),
			'bbp_mentions_metabox',
			$this->post_type,
			'side',
			'low'
		);
	}

	/**
	 * Remove comments & discussion meta-boxes if comments are not supported.
	 *
	 * @since 2.6.0 bbPress (r6186)
	 *
	 * @return void
	 */
	public function comments_metabox() {
		if ( ! post_type_supports( $this->post_type, 'comments' ) ) {
			remove_meta_box( 'commentstatusdiv', $this->post_type, 'normal' );
			remove_meta_box( 'commentsdiv',      $this->post_type, 'normal' );
		}
	}

	/**
	 * Pass the reply attributes for processing.
	 *
	 * @since 2.6.0 bbPress (r6056)
	 *
	 * @param int $reply_id Reply id.
	 * @return int Parent id.
	 */
	public function save_meta_boxes( $reply_id ) {
		$accepted_move = isset( $this->accepted_topic_moves[ $reply_id ] )
			? $this->accepted_topic_moves[ $reply_id ]
			: array();
		unset( $this->accepted_topic_moves[ $reply_id ] );

		// Revisions can also fire save_post with the metabox nonce.
		if ( ! bbp_is_reply( $reply_id ) ) {
			return $reply_id;
		}

		// Bail if doing an autosave
		if ( bbp_doing_autosave() ) {
			return $reply_id;
		}

		// Bail if not a post request
		if ( ! bbp_is_post_request() ) {
			return $reply_id;
		}

		// Check action exists
		if ( empty( $_POST['action'] ) ) {
			return $reply_id;
		}

		// Nonce check
		$nonce = isset( $_POST['bbp_reply_metabox'] ) && is_string( $_POST['bbp_reply_metabox'] )
			? $_POST['bbp_reply_metabox']
			: '';
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'bbp_reply_metabox_save' ) ) {
			return $reply_id;
		}

		// Bail if current user cannot edit this reply
		if ( ! current_user_can( 'edit_reply', $reply_id ) && empty( $accepted_move ) ) {
			return $reply_id;
		}

		// Use the accepted topic and its forum, rather than independent form values.
		$topic_id = ! empty( $accepted_move )
			? $accepted_move['new']
			: bbp_get_reply_topic_id( $reply_id );
		$forum_id = bbp_get_topic_forum_id( $topic_id );
		$reply_to = ! empty( $_POST['bbp_reply_to'] ) ? bbp_validate_reply_to( $_POST['bbp_reply_to'], $reply_id ) : 0;
		if ( ! empty( $reply_to ) && ( bbp_get_reply_topic_id( $reply_to ) !== $topic_id || ! current_user_can( 'read_reply', $reply_to ) ) ) {
			$reply_to = 0;
		}

		// Get reply author data
		$anonymous_data = bbp_filter_anonymous_post_data();
		$author_id      = bbp_get_reply_author_id( $reply_id );
		$is_edit        = ( isset( $_POST['hidden_post_status'] ) && ( 'draft' !== $_POST['hidden_post_status'] ) );

		// Formally update the reply
		bbp_update_reply( $reply_id, $topic_id, $forum_id, $anonymous_data, $author_id, $is_edit, $reply_to );
		if ( ! empty( $accepted_move['old'] ) ) {
			bbp_update_reply_position( $reply_id );
			bbp_move_reply_count( $reply_id, $accepted_move['old'], $accepted_move['new'] );
		}

		// Allow other fun things to happen
		/**
		 * Fires when saving the reply attributes metabox.
		 *
		 * @since 2.0.0 bbPress (r2746)
		 *
		 * @param int $reply_id The reply ID.
		 * @param int $topic_id The topic ID.
		 * @param int $forum_id The forum ID.
		 * @param int $reply_to The parent reply ID.
		 */
		do_action( 'bbp_reply_attributes_metabox_save', $reply_id, $topic_id, $forum_id, $reply_to );
		/**
		 * Fires when saving the author metabox.
		 *
		 * @since 2.0.0 bbPress (r3120)
		 *
		 * @param int $post_id The topic or reply ID.
		 * @param array $anonymous_data The anonymous data.
		 */
		do_action( 'bbp_author_metabox_save',           $reply_id, $anonymous_data                 );

		return $reply_id;
	}

	/**
	 * Keep admin reply moves within topics the current user may moderate.
	 *
	 * @since 2.6.19 bbPress (r7687)
	 *
	 * @param array<string, mixed> $data    Sanitized post data.
	 * @param array<string, mixed> $postarr Unprocessed post data.
	 * @return array<string, mixed> Filtered post data.
	 */
	public function filter_post_data( $data, $postarr ) {

		// Only filter administration saves of existing replies.
		if ( ! is_admin() || empty( $postarr['ID'] ) || ( bbp_get_reply_post_type() !== $data['post_type'] ) ) {
			return $data;
		}

		$reply_id = bbp_parse_int( $postarr['ID'] );
		if ( $reply_id <= 0 ) {
			return $data;
		}
		$reply = bbp_get_reply( $reply_id );
		if ( empty( $reply ) || bbp_parse_int( $reply->post_parent ) === bbp_parse_int( $data['post_parent'] ) ) {
			return $data;
		}

		$old_topic_id = (int) $reply->post_parent;
		$new_topic_id = bbp_parse_int( $data['post_parent'] );
		$new_topic    = bbp_get_topic( $new_topic_id );
		$new_forum_id = bbp_get_topic_forum_id( $new_topic_id );
		$is_new       = ( 'auto-draft' === $reply->post_status );
		$is_editor    = ! empty( $_POST['action'] ) && ( 'editpost' === $_POST['action'] );

		// Other admin save paths cannot complete a bbPress reply move.
		if ( ! $is_editor && ! $is_new ) {
			$data['post_parent'] = $reply->post_parent;
			return $data;
		}

		// Match the reply move checks before WordPress changes post_parent.
		if (
			! $is_editor
			|| empty( $_POST['bbp_reply_metabox'] )
			|| ! is_string( $_POST['bbp_reply_metabox'] )
			|| ! wp_verify_nonce( $_POST['bbp_reply_metabox'], 'bbp_reply_metabox_save' )
			|| empty( $new_topic )
			|| ! bbp_user_can_move_reply_to_topic( $reply, $new_topic_id, $new_forum_id )
		) {
			if ( $is_new ) {
				wp_die(
					esc_html__( 'The selected topic is not available for this reply.', 'bbpress' ),
					'',
					array(
						'response'  => 403,
						'back_link' => true,
					)
				);
			}
			$data['post_parent'] = $reply->post_parent;
		} else {
			$this->accepted_topic_moves[ $reply->ID ] = array(
				'old' => $old_topic_id,
				'new' => $new_topic_id,
			);
		}

		return $data;
	}

	/**
	 * Toggle reply.
	 *
	 * Handles the admin-side spamming/unspamming of replies.
	 *
	 * @since 2.0.0 bbPress (r3095)
	 *
	 * @return void
	 */
	public function toggle_reply() {

		// Bail if not a topic toggle action
		if ( ! bbp_is_get_request() || empty( $_GET['action'] ) || empty( $_GET['reply_id'] ) ) {
			return;
		}

		// Bail if not an allowed action
		$action = sanitize_key( $_GET['action'] );
		if ( empty( $action ) || ! in_array( $action, $this->get_allowed_action_toggles(), true ) ) {
			return;
		}

		// Get reply and die if empty
		$reply = bbp_get_reply( $_GET['reply_id'] );
		if ( ! $reply ) {
			wp_die( esc_html__( 'The reply was not found.', 'bbpress' ) );
		}
		$reply_id = $reply->ID;

		// What is the user doing here?
		if ( ! current_user_can( 'moderate', $reply_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'bbpress' ) );
		}

		// Defaults
		$post_data = array( 'ID' => $reply_id );
		$message   = '';
		$success   = false;

		switch ( $action ) {
			case 'bbp_toggle_reply_approve' :
				check_admin_referer( 'approve-reply_' . $reply_id );

				$is_approve = bbp_is_reply_public( $reply_id );
				$message    = ( true === $is_approve )
					? 'unapproved'
					: 'approved';
				$success    = ( true === $is_approve )
					? bbp_unapprove_reply( $reply_id )
					: bbp_approve_reply( $reply_id );

				break;

			case 'bbp_toggle_reply_spam' :
				check_admin_referer( 'spam-reply_' . $reply_id );

				$is_spam = bbp_is_reply_spam( $reply_id );
				$message = ( true === $is_spam )
					? 'unspammed'
					: 'spammed';
				$success = ( true === $is_spam )
					? bbp_unspam_reply( $reply_id )
					: bbp_spam_reply( $reply_id );

				break;
		}

		// Setup the message
		$retval = array(
			'bbp_reply_toggle_notice' => $message,
			'reply_id'                => $reply_id
		);

		// Prepare for failure
		if ( empty( $success ) ) {
			$retval['failed'] = '1';
		}

		// Filter all message args

		/**
		 * Filters the notice arguments for an admin reply action.
		 *
		 * @since 2.6.0 bbPress (r6397)
		 *
		 * @param array<string, string|int> $retval The notice arguments for an admin reply action.
		 * @param int $reply_id Reply id.
		 * @param string $action Action.
		 */
		$retval = apply_filters( 'bbp_toggle_reply_action_admin', $retval, $reply_id, $action );

		// Do additional reply toggle actions (admin side)
		/**
		 * Fires after a reply moderation action in the admin.
		 *
		 * @since 2.0.0 bbPress (r2740)
		 *
		 * @param int|false|null $success The updated reply ID, false on failure, or null when no action ran.
		 * @param array $post_data The post data.
		 * @param string $action The action.
		 * @param array<string, string|int> $retval The admin notice arguments.
		 */
		do_action( 'bbp_toggle_reply_admin', $success, $post_data, $action, $retval );

		// Redirect back to the reply
		$redirect = add_query_arg( $retval, remove_query_arg( array( 'action', 'reply_id' ) ) );
		bbp_redirect( $redirect );
	}

	/**
	 * Toggle reply notices.
	 *
	 * Display the success/error notices from
	 * {@link BBP_Admin::toggle_reply()}
	 *
	 * @since 2.0.0 bbPress (r3095)
	 *
	 * @return void
	 */
	public function toggle_reply_notice() {

		// Bail if missing reply toggle action
		if ( ! bbp_is_get_request() || empty( $_GET['reply_id'] ) || empty( $_GET['bbp_reply_toggle_notice'] ) ) {
			return;
		}

		// Bail if not an allowed notice
		$notice = sanitize_key( $_GET['bbp_reply_toggle_notice'] );
		if ( empty( $notice ) || ! in_array( $notice, $this->get_allowed_notice_toggles(), true ) ) {
			return;
		}

		// Bail if no reply_id or notice
		$reply = bbp_get_reply( $_GET['reply_id'] );
		if ( ! $reply ) {
			return;
		}
		$reply_id = $reply->ID;

		// Use the title in the responses
		$reply_title = bbp_get_reply_title( $reply_id );
		$is_failure  = ! empty( $_GET['failed'] );
		$message     = '';

		switch ( $notice ) {
			case 'spammed' :
				$message = ( true === $is_failure )
					/* translators: %s: Reply title */
					? sprintf( esc_html__( 'There was a problem marking the reply "%1$s" as spam.', 'bbpress' ), $reply_title )
					/* translators: %s: Reply title */
					: sprintf( esc_html__( 'Reply "%1$s" successfully marked as spam.',             'bbpress' ), $reply_title );
				break;

			case 'unspammed' :
				$message = ( true === $is_failure  )
					/* translators: %s: Reply title */
					? sprintf( esc_html__( 'There was a problem unmarking the reply "%1$s" as spam.', 'bbpress' ), $reply_title )
					/* translators: %s: Reply title */
					: sprintf( esc_html__( 'Reply "%1$s" successfully unmarked as spam.',             'bbpress' ), $reply_title );
				break;

			case 'approved' :
				$message = ( true === $is_failure  )
					/* translators: %s: Reply title */
					? sprintf( esc_html__( 'There was a problem approving the reply "%1$s".', 'bbpress' ), $reply_title )
					/* translators: %s: Reply title */
					: sprintf( esc_html__( 'Reply "%1$s" successfully approved.',             'bbpress' ), $reply_title );
				break;

			case 'unapproved' :
				$message = ( true === $is_failure )
					/* translators: %s: Reply title */
					? sprintf( esc_html__( 'There was a problem unapproving the reply "%1$s".', 'bbpress' ), $reply_title )
					/* translators: %s: Reply title */
					: sprintf( esc_html__( 'Reply "%1$s" successfully unapproved.',             'bbpress' ), $reply_title );
				break;
		}

		// Do additional reply toggle notice filters (admin side)

		/**
		 * Filters the notice shown after an admin reply action.
		 *
		 * @since 2.0.0 bbPress (r2740)
		 *
		 * @param string $message The notice shown after an admin reply action.
		 * @param int $reply_id Reply id.
		 * @param string $notice Notice.
		 * @param bool $is_failure Is failure.
		 */
		$message = apply_filters( 'bbp_toggle_reply_notice_admin', $message, $reply_id, $notice, $is_failure );
		$class   = ( true === $is_failure )
			? 'error'
			: 'updated';

		// Add the notice
		bbp_admin()->add_notice( $message, $class, true );
	}

	/**
	 * Returns an array of keys used to sort row actions.
	 *
	 * @since 2.6.0 bbPress (r6772)
	 *
	 * @return array<int|string, string>
	 */
	private function get_row_action_sort_order() {

		/**
		 * Filters the row action sort order for replies.
		 *
		 * @since 2.6.0 bbPress (r6772)
		 *
		 * @param array<int|string, string> $order The default sort order.
		 */
		return (array) apply_filters(
			'bbp_admin_reply_row_action_sort_order',
			array(
				'edit',
				'approved',
				'unapproved',
				'spam',
				'unspam',
				'trash',
				'untrash',
				'delete',
				'view'
			)
		);
	}

	/**
	 * Returns an array of notice toggles.
	 *
	 * @since 2.6.0 bbPress (r6397)
	 *
	 * @return array<int|string, string>
	 */
	private function get_allowed_notice_toggles() {

		/**
		 * Filters the allowed notice toggles for replies.
		 *
		 * @since 2.6.0 bbPress (r6397)
		 *
		 * @param array<int|string, string> $toggles The default notice toggles.
		 */
		return (array) apply_filters(
			'bbp_admin_replies_allowed_notice_toggles',
			array(
				'spammed',
				'unspammed',
				'approved',
				'unapproved'
			)
		);
	}

	/**
	 * Returns an array of notice toggles.
	 *
	 * @since 2.6.0 bbPress (r6397)
	 *
	 * @return array<int|string, string>
	 */
	private function get_allowed_action_toggles() {

		/**
		 * Filters the allowed action toggles for replies.
		 *
		 * @since 2.6.0 bbPress (r6397)
		 *
		 * @param array<int|string, string> $toggles The default action toggles.
		 */
		return (array) apply_filters(
			'bbp_admin_replies_allowed_action_toggles',
			array(
				'bbp_toggle_reply_spam',
				'bbp_toggle_reply_approve'
			)
		);
	}

	/**
	 * Manage the column headers for the replies page.
	 *
	 * @since 2.4.0 bbPress (r4991)
	 *
	 * @param array<string, string> $columns The columns.
	 *
	 * @return array<string, string> bbPress reply columns.
	 */
	public function column_headers( $columns ) {
		$columns = array(
			'cb'                => '<input type="checkbox" />',
			'title'             => esc_html__( 'Title',   'bbpress' ),
			'bbp_reply_forum'   => esc_html__( 'Forum',   'bbpress' ),
			'bbp_reply_topic'   => esc_html__( 'Topic',   'bbpress' ),
			'bbp_reply_author'  => esc_html__( 'Author',  'bbpress' ),
			'bbp_reply_created' => esc_html__( 'Created', 'bbpress' ),
		);

		/**
		 * Filters the column headers for the replies page.
		 *
		 * @since 2.0.0 bbPress (r2754)
		 *
		 * @param array<string, string> $columns The column headers.
		 */
		return (array) apply_filters( 'bbp_admin_replies_column_headers', $columns );
	}

	/**
	 * Print extra columns for the replies page.
	 *
	 * @since 2.4.0 bbPress (r4991)
	 *
	 * @param string $column Column.
	 * @param int    $reply_id Reply id.
	 *
	 * @return void
	 */
	public function column_data( $column, $reply_id ) {

		// Get topic ID
		$topic_id = bbp_get_reply_topic_id( $reply_id );

		// Populate Column Data
		switch ( $column ) {

			// Topic
			case 'bbp_reply_topic' :

				// Get title
				$topic_title = ! empty( $topic_id )
					? bbp_get_topic_title( $topic_id )
					: '';

				// Output topic name
				if ( ! empty( $topic_title ) ) {
					echo $topic_title;

				// Output dash
				} else {
					?>
					<span aria-hidden="true">&mdash;</span>
					<span class="screen-reader-text"><?php esc_html_e( 'No topic', 'bbpress' ); ?></span>
					<?php
				}

				break;

			// Forum
			case 'bbp_reply_forum' :

				// Get Forum ID's
				$reply_forum_id = bbp_get_reply_forum_id( $reply_id );

				// Forum Title
				$forum_title = ! empty( $reply_forum_id )
					? bbp_get_forum_title( $reply_forum_id )
					: '';

				// Output forum name
				if ( ! empty( $forum_title ) ) {
					echo $forum_title;

				// Reply has no forum
				} else {
					?>
					<span aria-hidden="true">&mdash;</span>
					<span class="screen-reader-text"><?php esc_html_e( 'No forum', 'bbpress' ); ?></span>
					<?php
				}

				break;

			// Author
			case 'bbp_reply_author' :
				bbp_reply_author_display_name( $reply_id );
				break;

			// Freshness
			case 'bbp_reply_created':

				// Output last activity time and date
				printf( '%1$s <br /> %2$s',
					get_the_date(),
					esc_attr( get_the_time() )
				);

				break;

			// Do action for anything else
			default :
				/**
				 * Fires while rendering data in an admin replies column.
				 *
				 * @since 2.0.0 bbPress (r2577)
				 *
				 * @param string $column The column.
				 * @param int $reply_id The reply ID.
				 */
				do_action( 'bbp_admin_replies_column_data', $column, $reply_id );
				break;
		}
	}

	/**
	 * Reply Row actions.
	 *
	 * Remove the quick-edit action link under the reply title and add the
	 * content and spam link.
	 *
	 * @since 2.4.0 bbPress (r4991)
	 *
	 * @param array<string, string>         $actions Actions.
	 * @param WP_Post|false $reply   Reply object, or false when omitted.
	 *
	 * @return array<string, string> Updated reply row actions.
	 */
	public function row_actions( $actions = array(), $reply = false ) {

		// Disable quick edit (too much to do here)
		unset( $actions['inline hide-if-no-js'] );

		// Bail if there is no reply for these actions
		if ( ! ( $reply instanceof WP_Post ) ) {
			return $actions;
		}

		// View link
		$view_link = bbp_get_reply_url( $reply->ID );

		// Maybe add view=all
		if ( ! in_array( $reply->post_status, array( bbp_get_closed_status_id(), bbp_get_public_status_id() ), true ) ) {
			$view_link = bbp_add_view_all( $view_link, true );
		}

		// Reply view links to topic
		$view_title = sprintf(
			/* translators: %s: Reply title */
			__( 'View &#8220;%s&#8221;', 'bbpress' ),
			bbp_get_reply_title( $reply->ID )
		);

		$actions['view'] = sprintf(
			'<a href="%1$s" title="%2$s" rel="permalink">%3$s</a>',
			esc_url( $view_link ),
			esc_attr( $view_title ),
			esc_html__( 'View', 'bbpress' )
		);

		// User cannot view replies in trash
		if ( ( bbp_get_trash_status_id() === $reply->post_status ) && ! current_user_can( 'view_trash' ) ) {
			unset( $actions['view'] );
		}

		// Only show the actions if the user is capable of viewing them
		if ( current_user_can( 'moderate', $reply->ID ) ) {

			// Show the 'approve' link on non-published posts only and 'unapprove' on published posts only
			$args = array(
				'reply_id' => $reply->ID,
				'action'   => 'bbp_toggle_reply_approve'
			);
			$approve_uri = wp_nonce_url( add_query_arg( $args, remove_query_arg( array( 'bbp_reply_toggle_notice', 'reply_id', 'failed', 'super' ) ) ), 'approve-reply_' . $reply->ID );
			if ( bbp_is_reply_public( $reply->ID ) ) {
				$actions['unapproved'] = '<a href="' . esc_url( $approve_uri ) . '" title="' . esc_attr__( 'Unapprove this reply', 'bbpress' ) . '">' . _x( 'Unapprove', 'Unapprove reply', 'bbpress' ) . '</a>';
			} else {
				$actions['approved']   = '<a href="' . esc_url( $approve_uri ) . '" title="' . esc_attr__( 'Approve this reply',   'bbpress' ) . '">' . _x( 'Approve',   'Approve reply',   'bbpress' ) . '</a>';
			}

			// Show the 'spam' link on published and pending replies and 'not spam' on spammed replies
			if ( in_array( $reply->post_status, array( bbp_get_public_status_id(), bbp_get_trash_status_id(), bbp_get_pending_status_id(), bbp_get_spam_status_id() ), true ) ) {
				$args = array(
					'reply_id' => $reply->ID,
					'action'   => 'bbp_toggle_reply_spam'
				);
				$spam_uri = wp_nonce_url( add_query_arg( $args, remove_query_arg( array( 'bbp_reply_toggle_notice', 'reply_id', 'failed', 'super' ) ) ), 'spam-reply_'  . $reply->ID );
				if ( ! bbp_is_reply_spam( $reply->ID ) ) {
					$actions['spam']   = '<a href="' . esc_url( $spam_uri ) . '" title="' . esc_attr__( 'Mark this reply as spam',    'bbpress' ) . '">' . esc_html__( 'Spam',     'bbpress' ) . '</a>';
				} else {
					$actions['unspam'] = '<a href="' . esc_url( $spam_uri ) . '" title="' . esc_attr__( 'Mark the reply as not spam', 'bbpress' ) . '">' . esc_html__( 'Not Spam', 'bbpress' ) . '</a>';
				}
			}
		}

		// Trash
		if ( current_user_can( 'delete_reply', $reply->ID ) ) {
			$trash_days = bbp_get_trash_days( bbp_get_reply_post_type() );

			if ( bbp_get_trash_status_id() === $reply->post_status ) {
				$post_type_object   = get_post_type_object( bbp_get_reply_post_type() );
				if ( $post_type_object ) {
					$actions['untrash'] = "<a title='" . esc_attr__( 'Restore this item from the Trash', 'bbpress' ) . "' href='" . esc_url( wp_nonce_url( admin_url( sprintf( $post_type_object->_edit_link . '&amp;action=untrash', $reply->ID ) ), 'untrash-post_' . $reply->ID ) ) . "'>" . esc_html__( 'Restore', 'bbpress' ) . '</a>';
				}
			} elseif ( ! empty( $trash_days ) ) {
				$trash_url = get_delete_post_link( $reply->ID );
				if ( is_string( $trash_url ) && ( '' !== $trash_url ) ) {
					$actions['trash'] = "<a class='submitdelete' title='" . esc_attr__( 'Move this item to the Trash', 'bbpress' ) . "' href='" . esc_url( $trash_url ) . "'>" . esc_html__( 'Trash', 'bbpress' ) . '</a>';
				}
			}

			if ( ( bbp_get_trash_status_id() === $reply->post_status ) || empty( $trash_days ) ) {
				$delete_url = get_delete_post_link( $reply->ID, '', true );
				if ( is_string( $delete_url ) && ( '' !== $delete_url ) ) {
					$actions['delete'] = "<a class='submitdelete' title='" . esc_attr__( 'Delete this item permanently', 'bbpress' ) . "' href='" . esc_url( $delete_url ) . "'>" . esc_html__( 'Delete Permanently', 'bbpress' ) . '</a>';
				}
			}
		}

		// Sort & return
		return $this->sort_row_actions( $actions );
	}

	/**
	 * Sort row actions by key.
	 *
	 * @since 2.6.0 bbPress (r6772)
	 *
	 * @param array<string, string> $actions Optional. Row actions to sort.
	 *
	 * @return array<string, string>
	 */
	private function sort_row_actions( $actions = array() ) {

		// Return value
		$retval = array();

		// Known row actions, in sort order
		$known_actions = $this->get_row_action_sort_order();

		// Sort known actions, and keep any unknown ones
		foreach ( $known_actions as $key ) {
			if ( isset( $actions[ $key ] ) ) {
				$retval[ $key ] = $actions[ $key ];
				unset( $actions[ $key ] );
			}
		}

		// Combine & return
		return $retval + $actions;
	}

	/**
	 * Add forum dropdown to topic and reply list table filters.
	 *
	 * @since 2.0.0 bbPress (r3095)
	 *
	 * @return void
	 */
	public function filter_dropdown() {

		// Get which forum is selected
		$selected = ! empty( $_GET['bbp_forum_id'] )
			? bbp_parse_int( $_GET['bbp_forum_id'] )
			: 0;

		// Show the forums dropdown
		echo '<label class="screen-reader-text" for="bbp_forum_id">' . esc_html__( 'Forum', 'bbpress' ) . '</label>';
		bbp_dropdown(
			array(
				'selected'  => $selected,
				'show_none' => esc_html__( 'In all forums', 'bbpress' )
			)
		);
	}

	/**
	 * Add "Empty Spam" button for moderators.
	 *
	 * @since 2.6.0 bbPress (r6791)
	 *
	 * @return void
	 */
	public function filter_empty_spam() {

		// Bail if not viewing spam
		if (
			empty( $_GET['post_status'] )
			|| ( bbp_get_spam_status_id() !== $_GET['post_status'] )
			|| ! current_user_can( 'moderate' )
		) {
			return;
		}

		?>

		<div class="alignleft actions"><?php

			// Output the nonce & button
			wp_nonce_field( 'bulk-destroy', '_destroy_nonce' );
			submit_button(
				esc_attr__( 'Empty Spam', 'bbpress' ),
				'button-secondary apply',
				'delete_all',
				false
			);

		?></div><?php
	}

	/**
	 * Adjust the request query and include the forum id.
	 *
	 * @since 2.0.0 bbPress (r3095)
	 *
	 * @param array<string, mixed> $query_vars Query variables from {@link WP_Query}.
	 * @return array<string, mixed> Processed Query Vars.
	 */
	public function filter_post_rows( $query_vars ) {

		// Add post_parent query_var if one is present
		if ( ! empty( $_GET['bbp_forum_id'] ) ) {
			$query_vars['meta_key']   = '_bbp_forum_id';
			$query_vars['meta_type']  = 'NUMERIC';
			$query_vars['meta_value'] = bbp_parse_int( $_GET['bbp_forum_id'] );
		}

		// Return manipulated query_vars
		return $query_vars;
	}

	/**
	 * Custom user feedback messages for reply post type.
	 *
	 * @since 2.0.0 bbPress (r3097)
	 *
	 * @global int $post_ID ID of the post being edited.
	 *
	 * @param array<string, array<int, string|false>> $messages Existing post update messages.
	 *
	 * @return array<string, array<int, string|false>>
	 */
	public function updated_messages( $messages ) {
		global $post_ID;

		// URL for the current topic
		$topic_url = bbp_get_topic_permalink( bbp_get_reply_topic_id( $post_ID ) );

		// Current reply's post_date
		$post_date = bbp_parse_string( bbp_get_global_post_field( 'post_date', 'raw' ) );

		// Messages array
		$messages[ $this->post_type ] = array(
			0 => '', // Left empty on purpose

			// Updated
			1 => sprintf(
				'%1$s <a href="%2$s">%3$s</a>',
				esc_html__( 'Reply updated.', 'bbpress' ),
				$topic_url,
				esc_html__( 'View topic', 'bbpress' )
			),

			// Custom field updated
			2 => esc_html__( 'Custom field updated.', 'bbpress' ),

			// Custom field deleted
			3 => esc_html__( 'Custom field deleted.', 'bbpress' ),

			// Reply updated
			4 => esc_html__( 'Reply updated.', 'bbpress' ),

			// Restored from revision
			/* translators: %s: date and time of the revision */
			5 => isset( $_GET['revision'] )
					/* translators: %s: Date and time of the revision */
					? sprintf( esc_html__( 'Reply restored to revision from %s', 'bbpress' ), wp_post_revision_title( bbp_parse_int( $_GET['revision'] ), false ) )
					: false,

			// Reply created
			6 => sprintf(
				'%1$s <a href="%2$s">%3$s</a>',
				esc_html__( 'Reply created.', 'bbpress' ),
				$topic_url,
				esc_html__( 'View topic', 'bbpress' )
			),

			// Reply saved
			7 => esc_html__( 'Reply saved.', 'bbpress' ),

			// Reply submitted
			8 => sprintf(
				'%1$s <a href="%2$s" target="_blank">%3$s</a>',
				esc_html__( 'Reply submitted.', 'bbpress' ),
				esc_url( add_query_arg( 'preview', 'true', $topic_url ) ),
				esc_html__( 'Preview topic', 'bbpress' )
			),

			// Reply scheduled
			9 => sprintf(
				'%1$s <a target="_blank" href="%2$s">%3$s</a>',
				sprintf(
					/* translators: Publish box date format, see http://php.net/date */
					esc_html__( 'Reply scheduled for: %s.', 'bbpress' ),
					'<strong>' . date_i18n( __( 'M j, Y @ G:i', 'bbpress' ), strtotime( $post_date ) ) . '</strong>'
				),
				$topic_url,
				esc_html__( 'Preview topic', 'bbpress' )
			),

			// Reply draft updated
			10 => sprintf(
				'%1$s <a href="%2$s" target="_blank">%3$s</a>',
				esc_html__( 'Reply draft updated.', 'bbpress' ),
				esc_url( add_query_arg( 'preview', 'true', $topic_url ) ),
				esc_html__( 'Preview topic', 'bbpress' )
			),
		);

		return $messages;
	}
}
endif; // class_exists check

/**
 * Check the topic and forum permissions for an administrative reply move.
 *
 * @since 2.6.21 bbPress (r8137)
 *
 * @param WP_Post $reply        Reply being edited.
 * @param int     $topic_id     Destination topic ID.
 * @param int     $forum_id     Destination forum ID.
 * @return bool Whether the current user may move the reply.
 */
function bbp_user_can_move_reply_to_topic( $reply, $topic_id, $forum_id ) {
	if ( ! current_user_can( 'edit_reply', $reply->ID ) ) {
		return false;
	}

	if ( 'auto-draft' === $reply->post_status ) {
		return current_user_can( 'publish_replies' )
			&& current_user_can( 'read_topic', $topic_id )
			&& ( ! bbp_is_topic_closed( $topic_id ) || current_user_can( 'edit_topic', $topic_id ) )
			&& current_user_can( 'read_forum', $forum_id )
			&& ( ! bbp_is_forum_closed( $forum_id ) || current_user_can( 'edit_forum', $forum_id ) );
	}

	$old_topic_id = (int) $reply->post_parent;

	return ( ! $old_topic_id || ( current_user_can( 'moderate', $old_topic_id ) && current_user_can( 'edit_topic', $old_topic_id ) ) )
		&& current_user_can( 'moderate', $topic_id )
		&& current_user_can( 'edit_topic', $topic_id );
}

/**
 * Preview the forum that will be saved with a selected reply topic.
 *
 * @since 2.6.21 bbPress (r8137)
 *
 * @return void
 */
function bbp_ajax_reply_topic_forum() {
	$reply_id = isset( $_POST['reply_id'] ) ? bbp_parse_int( wp_unslash( $_POST['reply_id'] ) ) : 0;
	$topic_id = isset( $_POST['topic_id'] ) ? bbp_parse_int( wp_unslash( $_POST['topic_id'] ) ) : 0;
	$reply_id = absint( $reply_id );
	$topic_id = absint( $topic_id );

	if ( ! bbp_is_post_request() || ! bbp_is_reply( $reply_id ) ) {
		wp_send_json_error( array( 'message' => __( 'The reply is not available.', 'bbpress' ) ), 400 );
	}

	check_ajax_referer( 'bbp_reply_topic_forum_' . $reply_id );

	if ( ! $topic_id || ! bbp_is_topic( $topic_id ) ) {
		wp_send_json_error( array( 'message' => __( 'The selected topic is not available for this reply.', 'bbpress' ) ), 400 );
	}

	$forum_id = bbp_get_topic_forum_id( $topic_id );
	$reply = bbp_get_reply( $reply_id );
	if ( ! $reply || ! bbp_user_can_move_reply_to_topic( $reply, $topic_id, $forum_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot move this reply.', 'bbpress' ) ), 403 );
	}

	// Send plain text for the JavaScript option label.
	$forum_title = $forum_id
		? ( bbp_is_forum( $forum_id ) ? bbp_get_forum_title( $forum_id ) : (string) $forum_id )
		: esc_html__( 'No forum', 'bbpress' );
	$forum_title = html_entity_decode( $forum_title, ENT_QUOTES, get_bloginfo( 'charset' ) );

	wp_send_json_success(
		array(
			'forum_id'          => $forum_id,
			'forum_title'       => $forum_title,
			'reply_to_dropdown' => bbp_get_reply_to_dropdown( $reply_id, $topic_id )
		)
	);
}

/**
 * Setup bbPress Replies Admin.
 *
 * This is currently here to make hooking and unhooking of the admin UI easy.
 * It could use dependency injection in the future, but for now this is easier.
 *
 * @since 2.0.0 bbPress (r3343)
 *
 * @param WP_Screen $current_screen Current screen object.
 *
 * @return void
 */
function bbp_admin_replies( $current_screen ) {

	// Bail if not in site admin
	if ( ! is_blog_admin() ) {
		return;
	}

	// Bail if not a forum screen
	if ( empty( $current_screen->post_type ) || ( bbp_get_reply_post_type() !== $current_screen->post_type ) ) {
		return;
	}

	// Init the replies admin
	bbp_admin()->replies = new BBP_Replies_Admin();
}
