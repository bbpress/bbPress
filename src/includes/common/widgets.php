<?php

/**
 * bbPress Widgets.
 *
 * Contains the forum list, topic list, reply list and login form widgets.
 *
 * @package bbPress
 * @subpackage Widgets
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Get string wrappers supplied by WordPress for a widget.
 *
 * @since 2.7.0 bbPress (r8646)
 * @access private
 *
 * @param array<string, mixed> $args Widget display arguments.
 * @return array{before_widget:string, before_title:string, after_title:string, after_widget:string} Output wrappers.
 */
function bbp_get_widget_wrappers( $args ) {
	return array(
		'before_widget' => bbp_get_string_arg( $args, 'before_widget' ),
		'before_title'  => bbp_get_string_arg( $args, 'before_title' ),
		'after_title'   => bbp_get_string_arg( $args, 'after_title' ),
		'after_widget'  => bbp_get_string_arg( $args, 'after_widget' )
	);
}

/**
 * bbPress Login Widget.
 *
 * Adds a widget which displays the login form.
 *
 * @since 2.0.0 bbPress (r2827)
 */
class BBP_Login_Widget extends WP_Widget {

	/**
	 * bbPress Login Widget.
	 *
	 * Registers the login widget.
	 *
	 * @since 2.1.0 bbPress (r3825)
	 */
	public function __construct() {

		/**
		 * Filters the login widget registration options.
		 *
		 * @since 2.0.0 bbPress (r2827)
		 *
		 * @param array $options The login widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_login_widget_options',
			array(
				'classname'                   => 'bbp_widget_login',
				'description'                 => esc_html__( 'A simple login form with optional links to sign-up and lost password pages.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Login Widget', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.0.0 bbPress (r3391)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Login_Widget' );
	}

	/**
	 * Displays the output, the login form.
	 *
	 * @since 2.0.0 bbPress (r2827)
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param array<string, mixed> $instance Instance.
	 * @return void
	 */
	public function widget( $args = array(), $instance = array() ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title', $settings['title'], $instance, $this->id_base );

		// bbPress filters

		/**
		 * Filters the login widget title.
		 *
		 * @since 2.0.0 bbPress (r2827)
		 *
		 * @param mixed $title The login widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title']    = apply_filters( 'bbp_login_widget_title',    $settings['title'],    $instance, $this->id_base );

		$title = bbp_get_string_arg( $settings, 'title' );

		/**
		 * Filters the registration URL in the login widget.
		 *
		 * @since 2.0.0 bbPress (r3440)
		 *
		 * @param mixed                $register The registration URL in the login widget.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string               $id_base Widget base ID.
		 */
		$settings['register'] = apply_filters( 'bbp_login_widget_register', $settings['register'], $instance, $this->id_base );

		/**
		 * Filters the lost password URL in the login widget.
		 *
		 * @since 2.0.0 bbPress (r3440)
		 *
		 * @param mixed                $lostpass The lost password URL in the login widget.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string               $id_base Widget base ID.
		 */
		$settings['lostpass'] = apply_filters( 'bbp_login_widget_lostpass', $settings['lostpass'], $instance, $this->id_base );

		$register_url = bbp_get_string_arg( $settings, 'register' );
		$lostpass_url = bbp_get_string_arg( $settings, 'lostpass' );

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		}

		if ( ! is_user_logged_in() ) : ?>

			<form method="post" action="<?php bbp_wp_login_action( array( 'context' => 'login_post' ) ); ?>" class="bbp-login-form">
				<fieldset class="bbp-form">
					<legend><?php esc_html_e( 'Log In', 'bbpress' ); ?></legend>

					<div class="bbp-username">
						<label for="user_login"><?php esc_html_e( 'Username', 'bbpress' ); ?>: </label>
						<input type="text" name="log" value="<?php bbp_sanitize_val( 'user_login', 'text' ); ?>" size="20" maxlength="100" id="user_login" autocomplete="off" />
					</div>

					<div class="bbp-password">
						<label for="user_pass"><?php esc_html_e( 'Password', 'bbpress' ); ?>: </label>
						<input type="password" name="pwd" value="" size="20" id="user_pass" autocomplete="off" />
					</div>

					<div class="bbp-remember-me">
						<input type="checkbox" name="rememberme" value="forever" <?php checked( bbp_get_sanitize_val( 'rememberme', 'checkbox' ) ); ?> id="rememberme" />
						<label for="rememberme"><?php esc_html_e( 'Keep me signed in', 'bbpress' ); ?></label>
					</div>

					<?php do_action( 'login_form' ); ?>

					<div class="bbp-submit-wrapper">

						<button type="submit" name="user-submit" id="user-submit" class="button submit user-submit"><?php esc_html_e( 'Log In', 'bbpress' ); ?></button>

						<?php bbp_user_login_fields(); ?>

					</div>

					<?php if ( ! empty( $register_url ) || ! empty( $lostpass_url ) ) : ?>

						<div class="bbp-login-links">

							<?php if ( ! empty( $register_url ) ) : ?>

								<a href="<?php echo esc_url( $register_url ); ?>" title="<?php esc_attr_e( 'Register', 'bbpress' ); ?>" class="bbp-register-link"><?php esc_html_e( 'Register', 'bbpress' ); ?></a>

							<?php endif; ?>

							<?php if ( ! empty( $lostpass_url ) ) : ?>

								<a href="<?php echo esc_url( $lostpass_url ); ?>" title="<?php esc_attr_e( 'Lost Password', 'bbpress' ); ?>" class="bbp-lostpass-link"><?php esc_html_e( 'Lost Password', 'bbpress' ); ?></a>

							<?php endif; ?>

						</div>

					<?php endif; ?>

				</fieldset>
			</form>

		<?php else : ?>

			<div class="bbp-logged-in">
				<a href="<?php bbp_user_profile_url( bbp_get_current_user_id() ); ?>" class="submit user-submit"><?php echo get_avatar( bbp_get_current_user_id(), 40 ); ?></a>
				<h4><?php bbp_user_profile_link( bbp_get_current_user_id() ); ?></h4>

				<?php bbp_logout_link( '', array( 'logout-link' ) ); ?>
			</div>

		<?php endif;

		echo $wrappers['after_widget'];
	}

	/**
	 * Update the login widget options.
	 *
	 * @since 2.0.0 bbPress (r2827)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance, $old_instance ) {

		$title        = bbp_get_string_arg( $new_instance, 'title' );
		$register_url = bbp_get_string_arg( $new_instance, 'register' );
		$lostpass_url = bbp_get_string_arg( $new_instance, 'lostpass' );

		$instance             = $old_instance;
		$instance['title']    = wp_strip_all_tags( $title );
		$instance['register'] = esc_url_raw( $register_url );
		$instance['lostpass'] = esc_url_raw( $lostpass_url );

		return $instance;
	}

	/**
	 * Output the login widget options form.
	 *
	 * @since 2.0.0 bbPress (r2827)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance = array() ) {

		// Get widget settings
		$settings     = $this->parse_settings( $instance );
		$title        = bbp_get_string_arg( $settings, 'title' );
		$register_url = bbp_get_string_arg( $settings, 'register' );
		$lostpass_url = bbp_get_string_arg( $settings, 'lostpass' ); ?>

		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php esc_html_e( 'Title:', 'bbpress' ); ?>
			<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" /></label>
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'register' ); ?>"><?php esc_html_e( 'Register URI:', 'bbpress' ); ?>
			<input class="widefat" id="<?php echo $this->get_field_id( 'register' ); ?>" name="<?php echo $this->get_field_name( 'register' ); ?>" type="text" value="<?php echo esc_url( $register_url ); ?>" /></label>
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'lostpass' ); ?>"><?php esc_html_e( 'Lost Password URI:', 'bbpress' ); ?>
			<input class="widefat" id="<?php echo $this->get_field_id( 'lostpass' ); ?>" name="<?php echo $this->get_field_name( 'lostpass' ); ?>" type="text" value="<?php echo esc_url( $lostpass_url ); ?>" /></label>
		</p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title'    => '',
				'register' => '',
				'lostpass' => ''
			),
			'login_widget_settings'
		);
	}
}

/**
 * bbPress Views Widget.
 *
 * Adds a widget which displays the view list.
 *
 * @since 2.0.0 bbPress (r3020)
 */
class BBP_Views_Widget extends WP_Widget {

	/**
	 * bbPress View Widget.
	 *
	 * Registers the view widget.
	 *
	 * @since 2.1.0 bbPress (r3825)
	 */
	public function __construct() {

		/**
		 * Filters the views widget registration options.
		 *
		 * @since 2.0.0 bbPress (r3020)
		 *
		 * @param array $options The views widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_views_widget_options',
			array(
				'classname'                   => 'widget_display_views',
				'description'                 => esc_html__( 'A list of registered optional topic views.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Topic Views List', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.0.0 bbPress (r3391)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Views_Widget' );
	}

	/**
	 * Displays the output, the view list.
	 *
	 * @since 2.0.0 bbPress (r3020)
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param array<string, mixed> $instance Instance.
	 * @return void
	 */
	public function widget( $args = array(), $instance = array() ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Only output widget contents if views exist
		if ( ! bbp_get_views() ) {
			return;
		}

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',          $settings['title'], $instance, $this->id_base );

		// bbPress filter

		/**
		 * Filters the view widget title.
		 *
		 * @since 2.0.0 bbPress (r3020)
		 *
		 * @param mixed $title The view widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_view_widget_title', $settings['title'], $instance, $this->id_base );

		$title = bbp_get_string_arg( $settings, 'title' );

		// Start an output buffer
		ob_start();

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		} ?>

		<ul class="bbp-views-widget">

			<?php foreach ( array_keys( bbp_get_views() ) as $view ) : ?>

				<li><a class="bbp-view-title" href="<?php bbp_view_url( $view ); ?>"><?php bbp_view_title( $view ); ?></a></li>

			<?php endforeach; ?>

		</ul>

		<?php echo $wrappers['after_widget'];

		// Output the current buffer
		echo ob_get_clean();
	}

	/**
	 * Update the view widget options.
	 *
	 * @since 2.0.0 bbPress (r3020)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance = array(), $old_instance = array() ) {

		$title = bbp_get_string_arg( $new_instance, 'title' );

		$instance          = $old_instance;
		$instance['title'] = wp_strip_all_tags( $title );

		return $instance;
	}

	/**
	 * Output the view widget options form.
	 *
	 * @since 2.0.0 bbPress (r3020)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance = array() ) {

		// Get widget settings
		$settings = $this->parse_settings( $instance );
		$title    = bbp_get_string_arg( $settings, 'title' ); ?>

		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php esc_html_e( 'Title:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
			</label>
		</p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title' => ''
			),
			'view_widget_settings'
		);
	}
}

/**
 * bbPress Search Widget.
 *
 * Adds a widget which displays the forum search form.
 *
 * @since 2.3.0 bbPress (r4579)
 */
class BBP_Search_Widget extends WP_Widget {

	/**
	 * bbPress Search Widget.
	 *
	 * Registers the search widget.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 */
	public function __construct() {

		/**
		 * Filters the search widget registration options.
		 *
		 * @since 2.3.0 bbPress (r4579)
		 *
		 * @param array $options The search widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_search_widget_options',
			array(
				'classname'                   => 'widget_display_search',
				'description'                 => esc_html__( 'The bbPress forum search form.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Forum Search Form', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Search_Widget' );
	}

	/**
	 * Displays the output, the search form.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param array<string, mixed> $args     Widget display arguments.
	 * @param array<string, mixed> $instance Widget settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Bail if search is disabled
		if ( ! bbp_allow_search() ) {
			return;
		}

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',            $settings['title'], $instance, $this->id_base );

		// bbPress filter

		/**
		 * Filters the search widget title.
		 *
		 * @since 2.3.0 bbPress (r4579)
		 *
		 * @param mixed $title The search widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_search_widget_title', $settings['title'], $instance, $this->id_base );

		$title = bbp_get_string_arg( $settings, 'title' );

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		}

		bbp_get_template_part( 'form', 'search' );

		echo $wrappers['after_widget'];
	}

	/**
	 * Update the widget options.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance, $old_instance ) {

		$title = bbp_get_string_arg( $new_instance, 'title' );

		$instance          = $old_instance;
		$instance['title'] = wp_strip_all_tags( $title );

		return $instance;
	}

	/**
	 * Output the search widget options form.
	 *
	 * @since 2.3.0 bbPress (r4579)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance ) {

		// Get widget settings
		$settings = $this->parse_settings( $instance );
		$title    = bbp_get_string_arg( $settings, 'title' ); ?>

		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php esc_html_e( 'Title:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
			</label>
		</p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title' => esc_html__( 'Search Forums', 'bbpress' )
			),
			'search_widget_settings'
		);
	}
}

/**
 * bbPress Forum Widget.
 *
 * Adds a widget which displays the forum list.
 *
 * @since 2.0.0 bbPress (r2653)
 */
class BBP_Forums_Widget extends WP_Widget {

	/**
	 * bbPress Forum Widget.
	 *
	 * Registers the forum widget.
	 *
	 * @since 2.1.0 bbPress (r3825)
	 */
	public function __construct() {

		/**
		 * Filters the forums widget registration options.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param array $options The forums widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_forums_widget_options',
			array(
				'classname'                   => 'widget_display_forums',
				'description'                 => esc_html__( 'A list of forums with an option to set the parent.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Forums List', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.0.0 bbPress (r3391)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Forums_Widget' );
	}

	/**
	 * Displays the output, the forum list.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param array<string, mixed> $instance Instance.
	 * @return void
	 */
	public function widget( $args, $instance ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',           $settings['title'], $instance, $this->id_base );

		// bbPress filter

		/**
		 * Filters the forum widget title.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param mixed $title The forum widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_forum_widget_title', $settings['title'], $instance, $this->id_base );

		$title           = bbp_get_string_arg( $settings, 'title' );
		$parent_forum    = isset( $settings['parent_forum'] ) ? $settings['parent_forum'] : 0;
		$forums_per_page = get_option( '_bbp_forums_per_page', 50 );
		$forums_per_page = is_numeric( $forums_per_page ) ? (int) $forums_per_page : 50;
		if ( ! is_int( $parent_forum ) && ! is_string( $parent_forum ) ) {
			$parent_forum = 0;
		}

		// Note: private and hidden forums will be excluded via the
		// bbp_pre_get_posts_normalize_forum_visibility action and function.
		$widget_query = new WP_Query(
			array(

				// What and how
				'post_type'      => bbp_get_forum_post_type(),
				'post_status'    => bbp_get_public_status_id(),
				'post_parent'    => $parent_forum,
				'posts_per_page' => $forums_per_page,

				// Order
				'orderby' => 'menu_order title',
				'order'   => 'ASC',

				// Performance
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false
			)
		);

		// Bail if no posts
		if ( ! $widget_query->have_posts() ) {
			return;
		}

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		} ?>

		<ul class="bbp-forums-widget">

			<?php while ( $widget_query->have_posts() ) :

				$widget_query->the_post();
				if ( ! ( $widget_query->post instanceof WP_Post ) ) {
					continue;
				} ?>

				<li <?php echo ( bbp_get_forum_id() === $widget_query->post->ID ? ' class="bbp-forum-widget-current-forum"' : '' ); ?>>
					<a class="bbp-forum-title" href="<?php bbp_forum_permalink( $widget_query->post->ID ); ?>">
						<?php bbp_forum_title( $widget_query->post->ID ); ?>
					</a>
				</li>

			<?php endwhile; ?>

		</ul>

		<?php echo $wrappers['after_widget'];

		// Reset the $post global
		wp_reset_postdata();
	}

	/**
	 * Update the forum widget options.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance, $old_instance ) {

		$title        = bbp_get_string_arg( $new_instance, 'title' );
		$parent_forum = bbp_get_string_arg( $new_instance, 'parent_forum' );

		$instance                 = $old_instance;
		$instance['title']        = wp_strip_all_tags( $title );
		$instance['parent_forum'] = sanitize_text_field( $parent_forum );

		// Force to any
		if ( ! empty( $instance['parent_forum'] ) && ! is_numeric( $instance['parent_forum'] ) ) {
			$instance['parent_forum'] = 'any';
		}

		return $instance;
	}

	/**
	 * Output the forum widget options form.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance ) {

		// Get widget settings
		$settings     = $this->parse_settings( $instance );
		$title        = bbp_get_string_arg( $settings, 'title' );
		$parent_forum = bbp_get_string_arg( $settings, 'parent_forum' ); ?>

		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php esc_html_e( 'Title:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
			</label>
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'parent_forum' ); ?>"><?php esc_html_e( 'Parent Forum ID:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'parent_forum' ); ?>" name="<?php echo $this->get_field_name( 'parent_forum' ); ?>" type="text" value="<?php echo esc_attr( $parent_forum ); ?>" />
			</label>

			<br />

			<small><?php esc_html_e( '"0" to show only root - "any" to show all', 'bbpress' ); ?></small>
		</p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title'        => esc_html__( 'Forums', 'bbpress' ),
				'parent_forum' => 0
			),
			'forum_widget_settings'
		);
	}
}

/**
 * bbPress Topic Widget.
 *
 * Adds a widget which displays the topic list.
 *
 * @since 2.0.0 bbPress (r2653)
 */
class BBP_Topics_Widget extends WP_Widget {

	/**
	 * bbPress Topic Widget.
	 *
	 * Registers the topic widget.
	 *
	 * @since 2.1.0 bbPress (r3825)
	 */
	public function __construct() {

		/**
		 * Filters the topics widget registration options.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param array $options The topics widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_topics_widget_options',
			array(
				'classname'                   => 'widget_display_topics',
				'description'                 => esc_html__( 'A list of recent topics, sorted by: newness, popularity, or recent replies.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Recent Topics', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.0.0 bbPress (r3391)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Topics_Widget' );
	}

	/**
	 * Displays the output, the topic list.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $args     Widget display arguments.
	 * @param array<string, mixed> $instance Widget settings.
	 * @return void
	 */
	public function widget( $args = array(), $instance = array() ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',           $settings['title'], $instance, $this->id_base );

		// bbPress filter

		/**
		 * Filters the topic widget title.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param mixed $title The topic widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_topic_widget_title', $settings['title'], $instance, $this->id_base );

		$title        = bbp_get_string_arg( $settings, 'title' );
		$parent_forum = isset( $settings['parent_forum'] ) ? $settings['parent_forum'] : 0;
		$order_by     = bbp_get_string_arg( $settings, 'order_by' );
		$max_shown    = bbp_get_string_arg( $settings, 'max_shown' );
		$show_date    = bbp_get_string_arg( $settings, 'show_date' );
		$show_user    = bbp_get_string_arg( $settings, 'show_user' );
		if ( ! is_int( $parent_forum ) && ! is_string( $parent_forum ) ) {
			$parent_forum = 0;
		}

		// Use the WordPress default to query topics from any forum
		if ( 'any' === $parent_forum ) {
			$parent_forum = '';
		}

		// How do we want to order our results?
		switch ( $order_by ) {

			// Order by most recent replies
			case 'freshness' :
				$topics_query = array(

					// What and how
					'post_type'      => bbp_get_topic_post_type(),
					'post_status'    => bbp_get_public_topic_statuses(),
					'post_parent'    => $parent_forum,
					'posts_per_page' => (int) $max_shown,
					'meta_query'     => array(
						array(
							'key'  => '_bbp_last_active_time',
							'type' => 'DATETIME'
						)
					),

					// Ordering
					'orderby' => 'meta_value',
					'order'   => 'DESC',

					// Performance
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false
				);
				break;

			// Order by total number of replies
			case 'popular' :
				$topics_query = array(

					// What and how
					'post_type'      => bbp_get_topic_post_type(),
					'post_status'    => bbp_get_public_topic_statuses(),
					'post_parent'    => $parent_forum,
					'posts_per_page' => (int) $max_shown,
					'meta_query'     => array(
						array(
							'key'  => '_bbp_reply_count',
							'type' => 'NUMERIC'
						)
					),

					// Ordering
					'orderby' => 'meta_value_num',
					'order'   => 'DESC',

					// Performance
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false
				);
				break;

			// Order by which topic was created most recently
			case 'newness' :
			default :
				$topics_query = array(

					// What and how
					'post_type'      => bbp_get_topic_post_type(),
					'post_status'    => bbp_get_public_topic_statuses(),
					'post_parent'    => $parent_forum,
					'posts_per_page' => (int) $max_shown,

					// Ordering
					'orderby' => 'date',
					'order'   => 'DESC',

					// Performance
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false
				);
				break;
		}

		// Dates inspect the last activity and reply posts for passwords.
		if ( ! empty( $show_date ) ) {
			$topics_query['update_post_meta_cache'] = true;
		}

		// Note: private and hidden forums will be excluded via the
		// bbp_pre_get_posts_normalize_forum_visibility action and function.
		$widget_query = new WP_Query( $topics_query );

		// Bail if no topics are found
		if ( ! $widget_query->have_posts() ) {
			return;
		}

		if ( ! empty( $show_date ) && is_array( $widget_query->posts ) ) {
			bbp_update_post_family_caches( $widget_query->posts );
		}

		// Start an output buffer
		ob_start();

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		} ?>

		<ul class="bbp-topics-widget <?php echo esc_attr( $order_by ); ?>">

			<?php while ( $widget_query->have_posts() ) :

				$widget_query->the_post();
				if ( ! ( $widget_query->post instanceof WP_Post ) ) {
					continue;
				}
				$topic_id    = bbp_get_topic_id( $widget_query->post->ID );
				$author_link = '';

				// Maybe get the topic author
				if ( ! empty( $show_user ) ) :
					$author_link = bbp_get_topic_author_link(
						array(
							'post_id' => $topic_id,
							'type'    => 'both',
							'size'    => 14
						)
					);
				endif; ?>

				<li>
					<a class="bbp-forum-title" href="<?php bbp_topic_permalink( $topic_id ); ?>"><?php bbp_topic_title( $topic_id ); ?></a>

					<?php if ( ! empty( $author_link ) ) : ?>

						<?php
						printf(
							/* translators: %1$s: Topic author link wrapped in span tag */
							esc_html_x( 'by %1$s', 'widgets', 'bbpress' ),
							'<span class="topic-author">' . $author_link . '</span>'
						);
						?>

					<?php endif; ?>

					<?php if ( ! empty( $show_date ) ) : ?>

						<div><?php bbp_topic_last_active_time( $topic_id ); ?></div>

					<?php endif; ?>

				</li>

			<?php endwhile; ?>

		</ul>

		<?php echo $wrappers['after_widget'];

		// Reset the $post global
		wp_reset_postdata();

		// Output the current buffer
		echo ob_get_clean();
	}

	/**
	 * Update the topic widget options.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance = array(), $old_instance = array() ) {

		$title        = bbp_get_string_arg( $new_instance, 'title' );
		$order_by     = bbp_get_string_arg( $new_instance, 'order_by' );
		$parent_forum = bbp_get_string_arg( $new_instance, 'parent_forum' );
		$max_shown    = bbp_get_string_arg( $new_instance, 'max_shown' );

		$instance                 = $old_instance;
		$instance['title']        = wp_strip_all_tags( $title );
		$instance['order_by']     = wp_strip_all_tags( $order_by );
		$instance['parent_forum'] = sanitize_text_field( $parent_forum );
		$instance['max_shown']    = (int) $max_shown;

		// Date
		$instance['show_date'] = isset( $new_instance['show_date'] )
			? (bool) $new_instance['show_date']
			: false;

		// Author
		$instance['show_user'] = isset( $new_instance['show_user'] )
			? (bool) $new_instance['show_user']
			: false;

		// Force to any
		if ( ! empty( $instance['parent_forum'] ) && ! is_numeric( $instance['parent_forum'] ) ) {
			$instance['parent_forum'] = 'any';
		}

		return $instance;
	}

	/**
	 * Output the topic widget options form.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance = array() ) {

		// Get widget settings
		$settings     = $this->parse_settings( $instance );
		$title        = bbp_get_string_arg( $settings, 'title' );
		$max_shown    = bbp_get_string_arg( $settings, 'max_shown' );
		$parent_forum = bbp_get_string_arg( $settings, 'parent_forum' );
		$order_by     = bbp_get_string_arg( $settings, 'order_by' );
		$show_date    = bbp_get_string_arg( $settings, 'show_date' );
		$show_user    = bbp_get_string_arg( $settings, 'show_user' ); ?>

		<p><label for="<?php echo $this->get_field_id( 'title'     ); ?>"><?php esc_html_e( 'Title:',                  'bbpress' ); ?> <input class="widefat" id="<?php echo $this->get_field_id( 'title'     ); ?>" name="<?php echo $this->get_field_name( 'title'     ); ?>" type="text" value="<?php echo esc_attr( $title     ); ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id( 'max_shown' ); ?>"><?php esc_html_e( 'Maximum topics to show:', 'bbpress' ); ?> <input class="widefat" id="<?php echo $this->get_field_id( 'max_shown' ); ?>" name="<?php echo $this->get_field_name( 'max_shown' ); ?>" type="text" value="<?php echo esc_attr( $max_shown ); ?>" /></label></p>

		<p>
			<label for="<?php echo $this->get_field_id( 'parent_forum' ); ?>"><?php esc_html_e( 'Parent Forum ID:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'parent_forum' ); ?>" name="<?php echo $this->get_field_name( 'parent_forum' ); ?>" type="text" value="<?php echo esc_attr( $parent_forum ); ?>" />
			</label>

			<br />

			<small><?php esc_html_e( '"0" to show only root - "any" to show all', 'bbpress' ); ?></small>
		</p>

		<p><label for="<?php echo $this->get_field_id( 'show_date' ); ?>"><?php esc_html_e( 'Show post date:',    'bbpress' ); ?> <input type="checkbox" id="<?php echo $this->get_field_id( 'show_date' ); ?>" name="<?php echo $this->get_field_name( 'show_date' ); ?>" <?php checked( true, $show_date ); ?> value="1" /></label></p>
		<p><label for="<?php echo $this->get_field_id( 'show_user' ); ?>"><?php esc_html_e( 'Show topic author:', 'bbpress' ); ?> <input type="checkbox" id="<?php echo $this->get_field_id( 'show_user' ); ?>" name="<?php echo $this->get_field_name( 'show_user' ); ?>" <?php checked( true, $show_user ); ?> value="1" /></label></p>

		<p>
			<label for="<?php echo $this->get_field_id( 'order_by' ); ?>"><?php esc_html_e( 'Order By:', 'bbpress' ); ?></label>
			<select name="<?php echo $this->get_field_name( 'order_by' ); ?>" id="<?php echo $this->get_field_id( 'order_by' ); ?>">
				<option <?php selected( $order_by, 'newness'   ); ?> value="newness"><?php esc_html_e( 'Newest Topics',                'bbpress' ); ?></option>
				<option <?php selected( $order_by, 'popular'   ); ?> value="popular"><?php esc_html_e( 'Popular Topics',               'bbpress' ); ?></option>
				<option <?php selected( $order_by, 'freshness' ); ?> value="freshness"><?php esc_html_e( 'Topics With Recent Replies', 'bbpress' ); ?></option>
			</select>
		</p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title'        => esc_html__( 'Recent Topics', 'bbpress' ),
				'max_shown'    => 5,
				'show_date'    => false,
				'show_user'    => false,
				'parent_forum' => 'any',
				'order_by'     => false
			),
			'topic_widget_settings'
		);
	}
}

/**
 * bbPress Statistics Widget.
 *
 * Adds a widget which displays the forum statistics.
 *
 * @since 2.3.0 bbPress (r4510)
 */
class BBP_Stats_Widget extends WP_Widget {

	/**
	 * bbPress Statistics Widget.
	 *
	 * Registers the statistics widget.
	 *
	 * @since 2.3.0 bbPress (r4510)
	 */
	public function __construct() {

		/**
		 * Filters the stats widget registration options.
		 *
		 * @since 2.3.0 bbPress (r4510)
		 *
		 * @param array $options The stats widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_stats_widget_options',
			array(
				'classname'                   => 'widget_display_stats',
				'description'                 => esc_html__( 'Some statistics from your forum.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Statistics', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.3.0 bbPress (r4510)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Stats_Widget' );
	}

	/**
	 * Displays the output, the statistics.
	 *
	 * @since 2.3.0 bbPress (r4510)
	 *
	 * @param array<string, mixed> $args     Arguments.
	 * @param array<string, mixed> $instance Instance.
	 * @return void
	 */
	public function widget( $args = array(), $instance = array() ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',           $settings['title'], $instance, $this->id_base );

		// bbPress widget title filter

		/**
		 * Filters the stats widget title.
		 *
		 * @since 2.3.0 bbPress (r4510)
		 *
		 * @param mixed $title The stats widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_stats_widget_title', $settings['title'], $instance, $this->id_base );

		$title = bbp_get_string_arg( $settings, 'title' );

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		}

		bbp_get_template_part( 'content', 'statistics' );

		echo $wrappers['after_widget'];
	}

	/**
	 * Update the statistics widget options.
	 *
	 * @since 2.3.0 bbPress (r4510)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ) {

		$title = bbp_get_string_arg( $new_instance, 'title' );

		$instance          = $old_instance;
		$instance['title'] = wp_strip_all_tags( $title );

		return $instance;
	}

	/**
	 * Output the statistics widget options form.
	 *
	 * @since 2.3.0 bbPress (r4510)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance ) {

		// Get widget settings
		$settings = $this->parse_settings( $instance );
		$title    = bbp_get_string_arg( $settings, 'title' ); ?>

		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php esc_html_e( 'Title:', 'bbpress' ); ?>
				<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>"/>
			</label>
		</p>

	<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title' => esc_html__( 'Forum Statistics', 'bbpress' )
			),
			'stats_widget_settings'
		);
	}
}

/**
 * bbPress Replies Widget.
 *
 * Adds a widget which displays the replies list.
 *
 * @since 2.0.0 bbPress (r2653)
 */
class BBP_Replies_Widget extends WP_Widget {

	/**
	 * bbPress Replies Widget.
	 *
	 * Registers the replies widget.
	 *
	 * @since 2.1.0 bbPress (r3825)
	 */
	public function __construct() {

		/**
		 * Filters the replies widget registration options.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param array $options The replies widget registration options.
		 */
		$widget_ops = apply_filters(
			'bbp_replies_widget_options',
			array(
				'classname'                   => 'widget_display_replies',
				'description'                 => esc_html__( 'A list of the most recent replies.', 'bbpress' ),
				'customize_selective_refresh' => true
			)
		);

		parent::__construct( '', esc_html__( '(bbPress) Recent Replies', 'bbpress' ), $widget_ops );
	}

	/**
	 * Register the widget.
	 *
	 * @since 2.0.0 bbPress (r3391)
	 *
	 * @return void
	 */
	public static function register_widget() {
		register_widget( 'BBP_Replies_Widget' );
	}

	/**
	 * Displays the output, the replies list.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $args     Widget display arguments.
	 * @param array<string, mixed> $instance Widget settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {

		$wrappers = bbp_get_widget_wrappers( $args );

		// Get widget settings
		$settings = $this->parse_settings( $instance );

		// Typical WordPress filter
		$settings['title'] = apply_filters( 'widget_title',             $settings['title'], $instance, $this->id_base );

		// bbPress filter

		/**
		 * Filters the replies widget title.
		 *
		 * @since 2.0.0 bbPress (r2750)
		 *
		 * @param mixed $title The replies widget title.
		 * @param array<string, mixed> $instance Widget instance settings.
		 * @param string $id_base Widget base ID.
		 */
		$settings['title'] = apply_filters( 'bbp_replies_widget_title', $settings['title'], $instance, $this->id_base );

		$title             = bbp_get_string_arg( $settings, 'title' );
		$max_shown         = bbp_get_string_arg( $settings, 'max_shown' );
		$show_date_setting = bbp_get_string_arg( $settings, 'show_date' );
		$show_user         = bbp_get_string_arg( $settings, 'show_user' );

		// Note: private and hidden forums will be excluded via the
		// bbp_pre_get_posts_normalize_forum_visibility action and function.
		$widget_query = new WP_Query(
			array(

				// What and when
				'post_type'      => bbp_get_reply_post_type(),
				'post_status'    => bbp_get_public_reply_statuses(),
				'posts_per_page' => (int) $max_shown,

				// Performance
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false
			)
		);

		// Bail if no replies
		if ( ! $widget_query->have_posts() ) {
			return;
		}

		// Start an output buffer
		ob_start();

		echo $wrappers['before_widget'];

		if ( ! empty( $title ) ) {
			echo $wrappers['before_title'] . $title . $wrappers['after_title'];
		} ?>

		<ul class="bbp-replies-widget">

			<?php while ( $widget_query->have_posts() ) :

				$widget_query->the_post();
				if ( ! ( $widget_query->post instanceof WP_Post ) ) {
					continue;
				}
				$reply_id = bbp_get_reply_id( $widget_query->post->ID );
				$topic_id = bbp_get_reply_topic_id( $reply_id );

				// Skip replies whose topic is not visible to the current user.
				if ( ! bbp_is_topic_public( $topic_id ) && ! current_user_can( 'read_topic', $topic_id ) ) {
					continue;
				} ?>

				<li>

					<?php

					// Verify the reply ID
					$reply_link = '<a class="bbp-reply-topic-title" href="' . esc_url( bbp_get_reply_url( $reply_id ) ) . '" title="' . esc_attr( bbp_get_reply_excerpt( $reply_id, 50 ) ) . '">' . esc_html( bbp_get_reply_topic_title( $reply_id ) ) . '</a>';
					$time       = get_the_time( 'U', $reply_id );
					$timestamp  = (int) $time; // gmdate() needs an integer; keep the original value for bbp_get_time_since().
					$show_date  = '<time datetime="' . gmdate( 'Y-m-d H:i:s', $timestamp ) . '">' . esc_html( bbp_get_time_since( $time ) ) . '</time>';

					// Only query user if showing them
					if ( ! empty( $show_user ) ) :
						$author_link = bbp_get_reply_author_link(
							array(
								'post_id' => $reply_id,
								'type'    => 'both',
								'size'    => 14
							)
						);
					else :
						$author_link = false;
					endif;

					// Reply author, link, and timestamp
					if ( ! empty( $show_date_setting ) && ! empty( $author_link ) ) :

						/* translators: 1: reply author, 2: reply link, 3: reply timestamp */
						printf( esc_html_x( '%1$s on %2$s %3$s', 'widgets', 'bbpress' ), $author_link, $reply_link, $show_date );

					// Reply link and timestamp
					elseif ( ! empty( $show_date_setting ) ) :
						echo $reply_link . ' ' . $show_date;

					// Reply author and title
					elseif ( ! empty( $author_link ) ) :

						/* translators: 1: reply author, 2: reply link */
						printf( esc_html_x( '%1$s on %2$s', 'widgets', 'bbpress' ), $author_link, $reply_link );

					// Only the reply title
					else :
						echo $reply_link;
					endif;

					?>

				</li>

			<?php endwhile; ?>

		</ul>

		<?php echo $wrappers['after_widget'];

		// Reset the $post global
		wp_reset_postdata();

		// Output the current buffer
		echo ob_get_clean();
	}

	/**
	 * Update the reply widget options.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $new_instance The new instance options.
	 * @param array<string, mixed> $old_instance The old instance options.
	 *
	 * @return array<string, mixed> Updated widget settings.
	 */
	public function update( $new_instance = array(), $old_instance = array() ) {

		$title     = bbp_get_string_arg( $new_instance, 'title' );
		$max_shown = bbp_get_string_arg( $new_instance, 'max_shown' );

		$instance              = $old_instance;
		$instance['title']     = wp_strip_all_tags( $title );
		$instance['max_shown'] = (int) $max_shown;

		// Date
		$instance['show_date'] = isset( $new_instance['show_date'] )
			? (bool) $new_instance['show_date']
			: false;

		// Author
		$instance['show_user'] = isset( $new_instance['show_user'] )
			? (bool) $new_instance['show_user']
			: false;

		return $instance;
	}

	/**
	 * Output the reply widget options form.
	 *
	 * @since 2.0.0 bbPress (r2653)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return null
	 */
	public function form( $instance = array() ) {

		// Get widget settings
		$settings  = $this->parse_settings( $instance );
		$title     = bbp_get_string_arg( $settings, 'title' );
		$max_shown = bbp_get_string_arg( $settings, 'max_shown' );
		$show_date = bbp_get_string_arg( $settings, 'show_date' );
		$show_user = bbp_get_string_arg( $settings, 'show_user' ); ?>

		<p><label for="<?php echo $this->get_field_id( 'title'     ); ?>"><?php esc_html_e( 'Title:',                   'bbpress' ); ?> <input class="widefat" id="<?php echo $this->get_field_id( 'title'     ); ?>" name="<?php echo $this->get_field_name( 'title'     ); ?>" type="text" value="<?php echo esc_attr( $title     ); ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id( 'max_shown' ); ?>"><?php esc_html_e( 'Maximum replies to show:', 'bbpress' ); ?> <input class="widefat" id="<?php echo $this->get_field_id( 'max_shown' ); ?>" name="<?php echo $this->get_field_name( 'max_shown' ); ?>" type="text" value="<?php echo esc_attr( $max_shown ); ?>" /></label></p>
		<p><label for="<?php echo $this->get_field_id( 'show_date' ); ?>"><?php esc_html_e( 'Show post date:',          'bbpress' ); ?> <input type="checkbox" id="<?php echo $this->get_field_id( 'show_date' ); ?>" name="<?php echo $this->get_field_name( 'show_date' ); ?>" <?php checked( true, $show_date ); ?> value="1" /></label></p>
		<p><label for="<?php echo $this->get_field_id( 'show_user' ); ?>"><?php esc_html_e( 'Show reply author:',       'bbpress' ); ?> <input type="checkbox" id="<?php echo $this->get_field_id( 'show_user' ); ?>" name="<?php echo $this->get_field_name( 'show_user' ); ?>" <?php checked( true, $show_user ); ?> value="1" /></label></p>

		<?php

		return null;
	}

	/**
	 * Merge the widget settings into defaults array.
	 *
	 * @since 2.3.0 bbPress (r4806)
	 *
	 * @param array<string, mixed> $instance Widget settings.
	 *
	 * @return array<array-key, mixed> Widget settings merged with defaults.
	 */
	public function parse_settings( $instance = array() ) {
		return bbp_parse_args(
			$instance,
			array(
				'title'     => esc_html__( 'Recent Replies', 'bbpress' ),
				'max_shown' => 5,
				'show_date' => false,
				'show_user' => false
			),
			'replies_widget_settings'
		);
	}
}
