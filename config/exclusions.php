<?php
/**
 * Default crawl exclusions (path patterns, * = wildcard). Used from Phase 4.
 *
 * @package StackBolt\BoltChat
 */

defined( 'ABSPATH' ) || exit;

return array(
	'/wp-admin*',
	'/wp-login.php*',
	'/wp-json*',
	'*/feed*',
	'/cart*',
	'/checkout*',
	'/my-account*',
	'*?add-to-cart=*',
	'*?s=*',
	'*?replytocom=*',
);
