<?php
/**
 * Normalized completion request.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * A vendor-neutral completion request.
 *
 * The adapters' entire job is to make the agent loop unable to tell vendors
 * apart, so this object is the only shape the loop ever builds.
 *
 * @since 0.2.0
 */
final class Chat_Request {

	/**
	 * Model ID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $model;

	/**
	 * Ordered, role-tagged messages.
	 *
	 * @since 0.2.0
	 * @var Message[]
	 */
	public readonly array $messages;

	/**
	 * System instructions, carried separately from the messages.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $system;

	/**
	 * Vendor-neutral tool declarations.
	 *
	 * @since 0.2.0
	 * @var array<int,array{name:string,description:string,schema:array<string,mixed>}>
	 */
	public readonly array $tools;

	/**
	 * Sampling temperature.
	 *
	 * @since 0.2.0
	 * @var float
	 */
	public readonly float $temperature;

	/**
	 * Maximum output tokens.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $max_output_tokens;

	/**
	 * Whether the caller wants a streamed response.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	public readonly bool $stream;

	/**
	 * Tool selection policy: null, `auto`, `none`, or a tool name.
	 *
	 * @since 0.2.0
	 * @var string|null
	 */
	public readonly ?string $tool_choice;

	/**
	 * Read timeout in seconds.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $timeout;

	/**
	 * Trace ID for correlating logs.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $trace_id;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string      $model             Model ID.
	 * @param Message[]   $messages          Ordered messages.
	 * @param string      $system            System instructions.
	 * @param array<int,array{name:string,description:string,schema:array<string,mixed>}> $tools Tool declarations.
	 * @param float       $temperature       Sampling temperature.
	 * @param int         $max_output_tokens Maximum output tokens.
	 * @param bool        $stream            Whether to stream.
	 * @param string|null $tool_choice       Tool selection policy.
	 * @param int         $timeout           Read timeout in seconds.
	 * @param string      $trace_id          Trace ID.
	 */
	public function __construct(
		string $model,
		array $messages,
		string $system = '',
		array $tools = array(),
		float $temperature = 0.2,
		int $max_output_tokens = 1024,
		bool $stream = false,
		?string $tool_choice = null,
		int $timeout = 30,
		string $trace_id = ''
	) {
		$this->model             = $model;
		$this->messages          = array_values( array_filter( $messages, static fn( $message ): bool => $message instanceof Message ) );
		$this->system            = $system;
		$this->tools             = $tools;
		$this->temperature       = max( 0.0, min( 2.0, $temperature ) );
		$this->max_output_tokens = max( 16, $max_output_tokens );
		$this->stream            = $stream;
		$this->tool_choice       = $tool_choice;
		$this->timeout           = max( 5, min( 120, $timeout ) );
		$this->trace_id          = $trace_id;
	}

	/**
	 * Returns a copy with streaming switched on or off.
	 *
	 * @since 0.2.0
	 *
	 * @param bool $stream Whether to stream.
	 * @return self
	 */
	public function with_stream( bool $stream ): self {
		return new self(
			$this->model,
			$this->messages,
			$this->system,
			$this->tools,
			$this->temperature,
			$this->max_output_tokens,
			$stream,
			$this->tool_choice,
			$this->timeout,
			$this->trace_id
		);
	}

	/**
	 * Whether the request declares any tools.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function has_tools(): bool {
		return array() !== $this->tools;
	}
}
