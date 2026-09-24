<?php
/**
 * Conversation message value object.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * One role-tagged message in a provider request.
 *
 * System content is carried separately on {@see Chat_Request} rather than as a
 * message, because only some vendors accept a `system` role and the adapters
 * need the freedom to place it where their API expects it.
 *
 * @since 0.2.0
 */
final class Message {

	public const ROLE_USER      = 'user';
	public const ROLE_ASSISTANT = 'assistant';
	public const ROLE_TOOL      = 'tool';

	/**
	 * Message role.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $role;

	/**
	 * Message text.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $content;

	/**
	 * Tool calls requested by an assistant message.
	 *
	 * @since 0.2.0
	 * @var Tool_Call[]
	 */
	public readonly array $tool_calls;

	/**
	 * ID of the tool call a tool message answers.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $tool_call_id;

	/**
	 * Tool name a tool message answers.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $tool_name;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string      $role         Message role.
	 * @param string      $content      Message text.
	 * @param Tool_Call[] $tool_calls   Tool calls requested by the assistant.
	 * @param string      $tool_call_id ID of the tool call being answered.
	 * @param string      $tool_name    Name of the tool being answered.
	 */
	public function __construct(
		string $role,
		string $content,
		array $tool_calls = array(),
		string $tool_call_id = '',
		string $tool_name = ''
	) {
		$this->role         = $role;
		$this->content      = $content;
		$this->tool_calls   = array_values( array_filter( $tool_calls, static fn( $call ): bool => $call instanceof Tool_Call ) );
		$this->tool_call_id = $tool_call_id;
		$this->tool_name    = $tool_name;
	}

	/**
	 * Builds a customer message.
	 *
	 * @since 0.2.0
	 *
	 * @param string $content Message text.
	 * @return self
	 */
	public static function user( string $content ): self {
		return new self( self::ROLE_USER, $content );
	}

	/**
	 * Builds an assistant message.
	 *
	 * @since 0.2.0
	 *
	 * @param string      $content    Message text.
	 * @param Tool_Call[] $tool_calls Tool calls the assistant requested.
	 * @return self
	 */
	public static function assistant( string $content, array $tool_calls = array() ): self {
		return new self( self::ROLE_ASSISTANT, $content, $tool_calls );
	}

	/**
	 * Builds a tool result message.
	 *
	 * @since 0.2.0
	 *
	 * @param string $tool_call_id ID of the tool call being answered.
	 * @param string $tool_name    Tool name.
	 * @param string $content      JSON-encoded, DTO-derived result.
	 * @return self
	 */
	public static function tool_result( string $tool_call_id, string $tool_name, string $content ): self {
		return new self( self::ROLE_TOOL, $content, array(), $tool_call_id, $tool_name );
	}

	/**
	 * Returns the vendor-neutral array form.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		$data = array(
			'role'    => $this->role,
			'content' => $this->content,
		);

		if ( array() !== $this->tool_calls ) {
			$data['tool_calls'] = array_map(
				static fn( Tool_Call $call ): array => $call->to_array(),
				$this->tool_calls
			);
		}

		if ( '' !== $this->tool_call_id ) {
			$data['tool_call_id'] = $this->tool_call_id;
			$data['tool_name']    = $this->tool_name;
		}

		return $data;
	}
}
