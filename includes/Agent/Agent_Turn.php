<?php
/**
 * Agent turn result.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of one bounded agent loop.
 *
 * @since 0.3.0
 */
final class Agent_Turn {

	public const STATUS_FINAL = 'final';
	public const STATUS_REFUSED = 'refused';
	public const STATUS_AWAITING_CONFIRMATION = 'awaiting_confirmation';

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param string               $status      Status.
	 * @param string               $text        Assistant text.
	 * @param string[]            $refs        Grounding refs.
	 * @param array<int,array<string,mixed>> $products Product summaries for the client.
	 * @param array<string,mixed> $meta        Meta.
	 */
	public function __construct(
		public readonly string $status,
		public readonly string $text,
		public readonly array $refs,
		public readonly array $products,
		public readonly array $meta
	) {}

	/**
	 * JSON form.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'status'   => $this->status,
			'text'     => $this->text,
			'refs'     => $this->refs,
			'products' => $this->products,
			'meta'     => $this->meta,
		);
	}
}
