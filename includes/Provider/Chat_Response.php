<?php
/**
 * Normalized completion response.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * A vendor-neutral completion response.
 *
 * Everything in here is untrusted input that happens to have arrived from a
 * remote API. The text is guard-railed before display and the tool calls are
 * schema-validated, sanitized and capability-checked before anything runs.
 *
 * @since 0.2.0
 */
final class Chat_Response {

	/**
	 * Assistant text.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $text;

	/**
	 * Tool calls the model requested.
	 *
	 * @since 0.2.0
	 * @var Tool_Call[]
	 */
	public readonly array $tool_calls;

	/**
	 * Why generation stopped.
	 *
	 * @since 0.2.0
	 * @var Finish_Reason
	 */
	public readonly Finish_Reason $finish_reason;

	/**
	 * Token and cost accounting.
	 *
	 * @since 0.2.0
	 * @var Usage
	 */
	public readonly Usage $usage;

	/**
	 * Model that produced the response.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $model;

	/**
	 * Provider that produced the response.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $provider_id;

	/**
	 * Raw vendor payload, kept only while verbose provider logging is on.
	 *
	 * @since 0.2.0
	 * @var array<string,mixed>
	 */
	public readonly array $raw;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $text          Assistant text.
	 * @param Tool_Call[]         $tool_calls    Requested tool calls.
	 * @param Finish_Reason       $finish_reason Why generation stopped.
	 * @param Usage               $usage         Token accounting.
	 * @param string              $model         Model ID.
	 * @param string              $provider_id   Provider ID.
	 * @param array<string,mixed> $raw           Raw vendor payload.
	 */
	public function __construct(
		string $text,
		array $tool_calls,
		Finish_Reason $finish_reason,
		Usage $usage,
		string $model,
		string $provider_id = '',
		array $raw = array()
	) {
		$this->text          = $text;
		$this->tool_calls    = array_values( array_filter( $tool_calls, static fn( $call ): bool => $call instanceof Tool_Call ) );
		$this->finish_reason = $finish_reason;
		$this->usage         = $usage;
		$this->model         = $model;
		$this->provider_id   = $provider_id;
		$this->raw           = $raw;
	}

	/**
	 * Whether the model requested any tools.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function has_tool_calls(): bool {
		return array() !== $this->tool_calls;
	}
}
