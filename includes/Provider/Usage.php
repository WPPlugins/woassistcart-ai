<?php
/**
 * Token usage value object.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Token counts and computed cost for one provider call.
 *
 * Cost is integer micro-currency throughout. Floats would make two sums of the
 * same rows disagree, which is unacceptable in a screen a store owner uses to
 * reconcile a vendor invoice.
 *
 * @since 0.2.0
 */
final class Usage {

	/**
	 * Prompt tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $prompt_tokens;

	/**
	 * Completion tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $completion_tokens;

	/**
	 * Total tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $total_tokens;

	/**
	 * Estimated cost in micro-units of the vendor's billing currency.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $cost_micros;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param int $prompt_tokens     Prompt tokens.
	 * @param int $completion_tokens Completion tokens.
	 * @param int $total_tokens      Total tokens, or 0 to compute from the parts.
	 * @param int $cost_micros       Estimated cost in micro-units.
	 */
	public function __construct(
		int $prompt_tokens = 0,
		int $completion_tokens = 0,
		int $total_tokens = 0,
		int $cost_micros = 0
	) {
		$this->prompt_tokens     = max( 0, $prompt_tokens );
		$this->completion_tokens = max( 0, $completion_tokens );
		$this->total_tokens      = 0 < $total_tokens ? $total_tokens : $this->prompt_tokens + $this->completion_tokens;
		$this->cost_micros       = max( 0, $cost_micros );
	}

	/**
	 * Returns an empty usage record.
	 *
	 * @since 0.2.0
	 *
	 * @return self
	 */
	public static function none(): self {
		return new self();
	}

	/**
	 * Returns a copy with the cost recomputed from a model's pricing.
	 *
	 * @since 0.2.0
	 *
	 * @param Model_Descriptor $model Model whose pricing applies.
	 * @return self
	 */
	public function with_cost_from( Model_Descriptor $model ): self {
		return new self(
			$this->prompt_tokens,
			$this->completion_tokens,
			$this->total_tokens,
			$model->cost_micros( $this->prompt_tokens, $this->completion_tokens )
		);
	}

	/**
	 * Returns the array form.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,int>
	 */
	public function to_array(): array {
		return array(
			'prompt_tokens'     => $this->prompt_tokens,
			'completion_tokens' => $this->completion_tokens,
			'total_tokens'      => $this->total_tokens,
			'cost_micros'       => $this->cost_micros,
		);
	}
}
