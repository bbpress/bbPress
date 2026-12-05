<?php

/**
 * Gutenberg attachment controller symbols for PHPStan.
 *
 * Gutenberg supplies its parent controllers when active. bbPress declares its
 * bridge classes inside a loader after those parents exist. PHPStan scans these
 * symbols without executing this file so it can analyze the bridge methods.
 *
 * @package bbPress
 */

class Gutenberg_REST_Attachments_Controller extends WP_REST_Attachments_Controller {}
class Gutenberg_REST_Attachments_Controller_7_1 extends WP_REST_Attachments_Controller {}
class BBP_REST_Gutenberg_Attachments_Controller extends Gutenberg_REST_Attachments_Controller {}
class BBP_REST_Gutenberg_Attachments_Controller_7_1 extends Gutenberg_REST_Attachments_Controller_7_1 {}
