<?php
/**
 * Tool call value object.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * A tool invocation requested by the model.
 *
 * Argument normalization happens here on purpose, and it is a security step
 * rather than a convenience: OpenAI returns `arguments` as a JSON *string*
 * which may be truncated or malformed, while Anthropic and Gemini return an
 * object. Every adapter must hand the tool layer a plain array, and a decode
 * failure is a normal, expected outcome that becomes feedback to the model —
 * never a fatal error.
 *
 * @since 0.2.0
 */
final class Tool_Call {

	/**
	 * Vendor-assigned call ID, used to correlate the result.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $id;

	/**
	 * Requested tool name. Untrusted until matched against the registry.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $name;

	/**
	 * Decoded arguments. Untrusted until schema-validated and sanitized.
	 *
	 * @since 0.2.0
	 * @var array<string,mixed>
	 */
	public readonly array $arguments;

	/**
	 * Whether the vendor's arguments decoded cleanly.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	public readonly bool $arguments_decoded;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $id                Vendor call ID.
	 * @param string              $name              Tool name.
	 * @param array<string,mixed> $arguments         Decoded arguments.
	 * @param bool                $arguments_decoded Whether decoding succeeded.
	 */
	public function __construct( string $id, string $name, array $arguments = array(), bool $arguments_decoded = true ) {
		$this->id                = $id;
		$this->name              = $name;
		$this->arguments         = $arguments;
		$this->arguments_decoded = $arguments_decoded;
	}

	/**
	 * Builds a call from a vendor payload that may hold arguments as a JSON string.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $id        Vendor call ID.
	 * @param string              $name      Tool name.
	 * @param string|array<mixed> $arguments Raw arguments, string or array.
	 * @return self
	 */
	public static function from_vendor( string $id, string $name, string|array $arguments ): self {
		if ( is_array( $arguments ) ) {
			return new self( $id, $name, $arguments, true );
		}

		$trimmed = trim( $arguments );

		if ( '' === $trimmed ) {
			return new self( $id, $name, array(), true );
		}

		$decoded = json_decode( $trimmed, true );

		if ( ! is_array( $decoded ) ) {
			return new self( $id, $name, array(), false );
		}

		return new self( $id, $name, $decoded, true );
	}

	/**
	 * Returns the array form.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'id'        => $this->id,
			'name'      => $this->name,
			'arguments' => $this->arguments,
		);
	}

	/**
	 * Returns a stable hash of name and arguments.
	 *
	 * Used by the agent loop's repeated-call detector: without it, models loop
	 * on empty search results.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function signature(): string {
		$arguments = $this->arguments;

		ksort( $arguments );

		$encoded = wp_json_encode( $arguments );

		return hash( 'sha256', $this->name . '|' . ( is_string( $encoded ) ? $encoded : '' ) );
	}
}
