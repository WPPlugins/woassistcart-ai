<?php
/**
 * Schema validation result.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of validating model-supplied tool arguments.
 *
 * @since 0.3.0
 */
final class Validation_Result {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param bool     $valid    Whether the arguments passed.
	 * @param string[] $errors   LLM-readable error strings.
	 * @param array<string,mixed> $value Coerced arguments.
	 */
	public function __construct(
		public readonly bool $valid,
		public readonly array $errors,
		public readonly array $value
	) {}

	/**
	 * Successful validation.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $value Coerced arguments.
	 * @return self
	 */
	public static function ok( array $value ): self {
		return new self( true, array(), $value );
	}

	/**
	 * Failed validation.
	 *
	 * @since 0.3.0
	 *
	 * @param string[] $errors Errors.
	 * @return self
	 */
	public static function fail( array $errors ): self {
		return new self( false, array_values( $errors ), array() );
	}
}
