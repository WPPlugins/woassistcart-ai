<?php
/**
 * Model metadata.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * What the plugin needs to know about one model.
 *
 * Pricing lives in filterable data rather than in code so a store owner can
 * correct a rate the day a vendor changes it, without waiting for a plugin
 * release.
 *
 * @since 0.2.0
 */
final class Model_Descriptor {

	/**
	 * Vendor model ID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $id;

	/**
	 * Human-readable label.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $label;

	/**
	 * Context window in tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $context_window;

	/**
	 * Maximum output tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $max_output;

	/**
	 * Whether the model supports tool calling.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	public readonly bool $supports_tools;

	/**
	 * Whether the model supports a JSON output mode.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	public readonly bool $supports_json_mode;

	/**
	 * Input price per million tokens, in micro-units.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $input_cost_per_1m;

	/**
	 * Output price per million tokens, in micro-units.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $output_cost_per_1m;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $id                 Vendor model ID.
	 * @param string $label              Human-readable label.
	 * @param int    $context_window     Context window in tokens.
	 * @param int    $max_output         Maximum output tokens.
	 * @param bool   $supports_tools     Whether tool calling works.
	 * @param bool   $supports_json_mode Whether a JSON mode exists.
	 * @param int    $input_cost_per_1m  Input price per million tokens, micro-units.
	 * @param int    $output_cost_per_1m Output price per million tokens, micro-units.
	 */
	public function __construct(
		string $id,
		string $label = '',
		int $context_window = 8192,
		int $max_output = 1024,
		bool $supports_tools = true,
		bool $supports_json_mode = false,
		int $input_cost_per_1m = 0,
		int $output_cost_per_1m = 0
	) {
		$this->id                 = $id;
		$this->label              = '' === $label ? $id : $label;
		$this->context_window     = max( 1024, $context_window );
		$this->max_output         = max( 64, $max_output );
		$this->supports_tools     = $supports_tools;
		$this->supports_json_mode = $supports_json_mode;
		$this->input_cost_per_1m  = max( 0, $input_cost_per_1m );
		$this->output_cost_per_1m = max( 0, $output_cost_per_1m );
	}

	/**
	 * Returns the cost of a call in micro-units.
	 *
	 * @since 0.2.0
	 *
	 * @param int $prompt_tokens     Prompt tokens.
	 * @param int $completion_tokens Completion tokens.
	 * @return int
	 */
	public function cost_micros( int $prompt_tokens, int $completion_tokens ): int {
		$input  = (int) round( ( max( 0, $prompt_tokens ) * $this->input_cost_per_1m ) / 1000000 );
		$output = (int) round( ( max( 0, $completion_tokens ) * $this->output_cost_per_1m ) / 1000000 );

		return $input + $output;
	}

	/**
	 * Returns the array form, for admin screens and REST responses.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'id'                 => $this->id,
			'label'              => $this->label,
			'context_window'     => $this->context_window,
			'max_output'         => $this->max_output,
			'supports_tools'     => $this->supports_tools,
			'supports_json_mode' => $this->supports_json_mode,
			'input_cost_per_1m'  => $this->input_cost_per_1m,
			'output_cost_per_1m' => $this->output_cost_per_1m,
		);
	}
}
