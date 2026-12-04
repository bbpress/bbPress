<?php

// Exercise cookie headers under the built-in web server rather than CLI SAPI.
putenv( 'WP_TESTS_SKIP_INSTALL=1' );

// The cli-server SAPI does not populate the PHPUnit bootstrap arguments.
$_SERVER['argv'] = array( __FILE__ );
$_SERVER['argc'] = 1;

if ( '1' === getenv( 'BBP_TEST_MULTISITE' ) ) {
	define( 'WP_TESTS_MULTISITE', true );
}

require dirname( __DIR__, 3 ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/bootstrap.php';

add_filter( 'comment_cookie_lifetime', function () {
	return HOUR_IN_SECONDS;
} );

$anonymous_data = array(
	'bbp_anonymous_name'    => 'Guest User',
	'bbp_anonymous_email'   => 'guest@example.org',
	'bbp_anonymous_website' => 'https://example.org/',
);

if ( isset( $_GET['malformed'] ) ) {
	$anonymous_data = array(
		'bbp_anonymous_name'    => array( 'Guest User' ),
		'bbp_anonymous_email'   => array( 'guest@example.org' ),
		'bbp_anonymous_website' => array( 'https://example.org/' ),
	);
}

bbp_set_current_anonymous_user_data( $anonymous_data );

echo 'cookies-set';
