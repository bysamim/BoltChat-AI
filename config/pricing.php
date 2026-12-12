<?php
/**
 * Seeded, admin-editable model prices in USD per 1M tokens.
 * Estimates only: the provider's invoice is authoritative.
 *
 * @package StackBolt\BoltChat
 */

defined( 'ABSPATH' ) || exit;

return array(
	'as_of'  => '2026-12-08',
	'models' => array(
		'gemini/gemini-3.5-flash-lite' => array(
			'input'  => 0.30,
			'output' => 2.50,
		),
		'gemini/gemini-3.1-flash-lite' => array(
			'input'  => 0.25,
			'output' => 1.50,
		),
		'gemini/gemini-3.6-flash'      => array(
			'input'  => 0.75,
			'output' => 3.75,
		),
		'gemini/gemini-3.8-flash'      => array(
			'input'  => 0.75,
			'output' => 3.75,
		),
	),
);
