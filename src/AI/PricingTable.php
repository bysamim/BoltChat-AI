<?php
/**
 * Admin-editable model prices.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\AI\DTO\Usage;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Estimates the cost of a call. Estimates only.
 */
final class PricingTable {

	/**
	 * Prices: "provider/model" => [input, output] USD per 1M tokens.
	 *
	 * @var array<string, array{input: float, output: float}>
	 */
	private array $models;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>|null $pricing Pricing option value.
	 */
	public function __construct( ?array $pricing = null ) {
		$pricing      = $pricing ?? Options::get( 'boltchat_pricing' );
		$this->models = array();
		foreach ( (array) ( $pricing['models'] ?? array() ) as $key => $price ) {
			if ( is_array( $price ) ) {
				$this->models[ (string) $key ] = array(
					'input'  => (float) ( $price['input'] ?? 0 ),
					'output' => (float) ( $price['output'] ?? 0 ),
				);
			}
		}
	}

	/**
	 * Estimated USD cost, or null when the model has no price.
	 * Thinking tokens are billed as output tokens.
	 *
	 * @param string $provider Provider id.
	 * @param Usage  $usage    Usage.
	 * @param string $model    Configured model id (usage may carry a versioned id).
	 */
	public function estimate( string $provider, Usage $usage, string $model ): ?float {
		$price = $this->models[ $provider . '/' . $model ] ?? null;
		if ( null === $price && '' !== $usage->model ) {
			$price = $this->models[ $provider . '/' . $usage->model ] ?? null;
		}
		if ( null === $price ) {
			return null;
		}
		$cost = ( $usage->input * $price['input'] + ( $usage->output + $usage->thinking ) * $price['output'] ) / 1000000;
		return round( $cost, 6 );
	}

	/**
	 * Prices.
	 *
	 * @return array<string, array{input: float, output: float}>
	 */
	public function models(): array {
		return $this->models;
	}
}
