<?php

/**
 * User Profile Reply Search
 *
 * @package bbPress
 * @subpackage Theme
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

if ( ! bbp_allow_search() ) {
	return;
}

?>
<details class="bbp-profile-search"<?php bbp_search_form_open( 'rs' ); ?>>
	<summary>
		<span class="screen-reader-text"><?php esc_html_e( 'Search replies', 'bbpress' ); ?></span>
		<?php // Match the search icon used by the WordPress Search block. ?>
		<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false">
			<path d="M13 5c-3.3 0-6 2.7-6 6 0 1.4.5 2.7 1.3 3.7l-3.8 3.8 1.1 1.1 3.8-3.8c1 .8 2.3 1.3 3.7 1.3 3.3 0 6-2.7 6-6S16.3 5 13 5zm0 10.5c-2.5 0-4.5-2-4.5-4.5s2-4.5 4.5-4.5 4.5 2 4.5 4.5-2 4.5-4.5 4.5z"></path>
		</svg>
	</summary>
	<?php bbp_get_template_part( 'form', 'reply-search' ); ?>
</details>
