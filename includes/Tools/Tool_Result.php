<?php
/**
 * Tool result envelope.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * The single result shape every tool returns to the model.
 *
 * @since 0.3.0
 */
final class Tool_Result {

	public const STATUS_OK                     = 'ok';
	public const STATUS_EMPTY                  = 'empty';
	public const STATUS_INVALID_ARGUMENTS        = 'invalid_arguments';
	public const STATUS_NOT_PERMITTED          = 'not_permitted';
	public const STATUS_NOT_FOUND              = 'not_found';
	public const STATUS_CONFIRMATION_REQUIRED   = 'confirmation_required';
	public const STATUS_ERROR                  = 'error';

	/**
	 * Maximum serialized size in bytes.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public const MAX_BYTES = 8192;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param bool                  $ok      Whether the tool ran successfully.
	 * @param string                 $status  Status code.
	 * @param array<string,mixed>    $data     JSON-safe payload.
	 * @param string[]               $refs    Grounding handles.
	 * @param array<string,mixed>    $meta     Counts and flags.
	 * @param string|null            $message Model-facing message.
	 */
	public function __construct(
		public readonly bool $ok,
		public readonly string $status,
		public readonly array $data,
		public readonly array $refs,
		public readonly array $meta,
		public readonly ?string $message
	) {}

	/**
	 * Successful result.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $data    Payload.
	 * @param string[]            $refs    Refs.
	 * @param array<string,mixed> $meta    Meta.
	 * @param string|null         $message Message.
	 * @return self
	 */
	public static function ok( array $data, array $refs = array(), array $meta = array(), ?string $message = null ): self {
		return self::cap(
			new self( true, self::STATUS_OK, $data, array_values( $refs ), $meta, $message )
		);
	}

	/**
	 * Successful query that matched nothing.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $data    Payload.
	 * @param array<string,mixed> $meta    Meta.
	 * @param string|null         $message Message.
	 * @return self
	 */
	public static function empty( array $data = array(), array $meta = array(), ?string $message = null ): self {
		return new self(
			true,
			self::STATUS_EMPTY,
			$data,
			array(),
			$meta,
			$message ?? 'No matching catalog items were found. Do not invent products.'
		);
	}

	/**
	 * Invalid arguments.
	 *
	 * @since 0.3.0
	 *
	 * @param string[] $messages Validation messages.
	 * @return self
	 */
	public static function invalid_arguments( array $messages ): self {
		return new self(
			false,
			self::STATUS_INVALID_ARGUMENTS,
			array( 'errors' => array_values( $messages ) ),
			array(),
			array(),
			'The tool arguments were invalid. Correct them and try once more. Do not invent catalog data.'
		);
	}

	/**
	 * Resource not found or not visible.
	 *
	 * @since 0.3.0
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function not_found( string $message = 'That item is not available.' ): self {
		return new self( false, self::STATUS_NOT_FOUND, array(), array(), array(), $message );
	}

	/**
	 * Capability or policy refusal.
	 *
	 * @since 0.3.0
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function not_permitted( string $message = 'That action is not available.' ): self {
		return new self( false, self::STATUS_NOT_PERMITTED, array(), array(), array(), $message );
	}

	/**
	 * Human confirmation required. Arguments are already staged server-side.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,mixed> $data    Preview payload including intent_uuid.
	 * @param string[]            $refs    Refs.
	 * @param string              $message Message.
	 * @return self
	 */
	public static function confirmation_required( array $data, array $refs = array(), string $message = 'Please confirm this cart change.' ): self {
		return self::cap(
			new self( true, self::STATUS_CONFIRMATION_REQUIRED, $data, array_values( $refs ), array( 'confirm' => true ), $message )
		);
	}

	/**
	 * Unexpected failure.
	 *
	 * @since 0.3.0
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return self
	 */
	public static function error( string $code, string $message ): self {
		return new self(
			false,
			self::STATUS_ERROR,
			array( 'code' => sanitize_key( $code ) ),
			array(),
			array(),
			$message
		);
	}

	/**
	 * JSON-safe array for the model.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'ok'      => $this->ok,
			'status'  => $this->status,
			'data'    => $this->data,
			'refs'    => $this->refs,
			'meta'    => $this->meta,
			'message' => $this->message,
		);
	}

	/**
	 * JSON string for a tool-result message.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function to_json(): string {
		$encoded = wp_json_encode( $this->to_array() );

		return is_string( $encoded ) ? $encoded : '{"ok":false,"status":"error"}';
	}

	/**
	 * Truncates an oversized payload.
	 *
	 * @since 0.3.0
	 *
	 * @param self $result Result.
	 * @return self
	 */
	private static function cap( self $result ): self {
		$encoded = wp_json_encode( $result->to_array() );

		if ( ! is_string( $encoded ) || strlen( $encoded ) <= self::MAX_BYTES ) {
			return $result;
		}

		$meta = $result->meta;
		$meta['truncated'] = true;

		$data = $result->data;

		if ( isset( $data['products'] ) && is_array( $data['products'] ) ) {
			while ( count( $data['products'] ) > 1 ) {
				array_pop( $data['products'] );
				$encoded = wp_json_encode(
					array(
						'ok'      => true,
						'status'  => $result->status,
						'data'    => $data,
						'refs'    => $result->refs,
						'meta'    => $meta,
						'message' => $result->message,
					)
				);

				if ( is_string( $encoded ) && strlen( $encoded ) <= self::MAX_BYTES ) {
					$refs = array_slice( $result->refs, 0, count( $data['products'] ) );

					return new self( true, $result->status, $data, $refs, $meta, $result->message );
				}
			}
		}

		return new self(
			true,
			$result->status,
			array( 'notice' => 'Result truncated because it exceeded the size cap.' ),
			array_slice( $result->refs, 0, 5 ),
			$meta,
			$result->message
		);
	}
}
