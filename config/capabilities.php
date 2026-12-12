<?php
/**
 * BoltChat capabilities and the roles that get them on activation.
 *
 * @package StackBolt\BoltChat
 */

defined( 'ABSPATH' ) || exit;

return array(
	'manage_boltchat'             => array( 'administrator' ),
	'view_boltchat_conversations' => array( 'administrator' ),
);
