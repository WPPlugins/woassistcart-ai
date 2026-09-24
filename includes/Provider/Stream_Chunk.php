<?php
/**
 * Streaming delta.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * One normalized delta from a streaming completion.
 *
 * Vendors disagree completely on wire format — SSE `data:` deltas, typed SSE
 * events, JSON chunks, NDJSON lines — so each adapter's `map_stream_event()`
 * reduces all of them to this.
 *
 * @since 0.2.0
 */
final class Stream_Chunk {

	public const TYPE_TEXT      = 'text';
	public const TYPE_TOOL_CALL = 'tool_call';
	public const TYPE_STATUS    = 'status';
	public const TYPE_DONE      = 'done';

	/**
	 * Chunk type.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $type;

	/**
	 * Text delta, for text chunks.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $text;

	/**
	 * Tool call, for tool-call chunks.
	 *
	 * @since 0.2.0
	 * @var Tool_Call|null
	 */
	public readonly ?Tool_Call $tool_call;

	/**
	 * Status label, for status chunks.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $status;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string         $type      Chunk type.
	 * @param string         $text      Text delta.
	 * @param Tool_Call|null $tool_call Tool call.
	 * @param string         $status    Status label.
	 */
	public function __construct( string $type, string $text = '', ?Tool_Call $tool_call = null, string $status = '' ) {
		$this->type      = $type;
		$this->text      = $text;
		$this->tool_call = $tool_call;
		$this->status    = $status;
	}

	/**
	 * Builds a text delta.
	 *
	 * @since 0.2.0
	 *
	 * @param string $text Text delta.
	 * @return self
	 */
	public static function text( string $text ): self {
		return new self( self::TYPE_TEXT, $text );
	}

	/**
	 * Builds a tool-call chunk.
	 *
	 * @since 0.2.0
	 *
	 * @param Tool_Call $tool_call Tool call.
	 * @return self
	 */
	public static function tool_call( Tool_Call $tool_call ): self {
		return new self( self::TYPE_TOOL_CALL, '', $tool_call );
	}

	/**
	 * Builds a status chunk, used to keep the UI alive during tool rounds.
	 *
	 * @since 0.2.0
	 *
	 * @param string $status Status label.
	 * @return self
	 */
	public static function status( string $status ): self {
		return new self( self::TYPE_STATUS, '', null, $status );
	}

	/**
	 * Builds a terminating chunk.
	 *
	 * @since 0.2.0
	 *
	 * @return self
	 */
	public static function done(): self {
		return new self( self::TYPE_DONE );
	}
}
