<?php

/**
 * Search Forums
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( bbp_allow_search() ) : ?>

	<div class="bbp-search-form">
		<form role="search" method="get" id="bbp-forum-search-form" action="<?php echo esc_url( get_pagenum_link( 1 ) ); ?>">
			<div>
				<?php bbp_search_form_profile_fields(); ?>
				<label class="screen-reader-text hidden" for="fs"><?php esc_html_e( 'Search forums:', 'bbpress' ); ?></label>
				<input type="text" value="<?php bbp_search_form_terms( 'fs' ); ?>" name="fs" id="fs" />
				<input class="button" type="submit" id="bbp_forum_search_submit" value="<?php esc_attr_e( 'Search', 'bbpress' ); ?>" />
			</div>
		</form>
	</div>

<?php endif;
