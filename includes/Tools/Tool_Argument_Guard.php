<?php
/**
 * Tool argument injection guard.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Rejects tool arguments that look like code or instruction overrides.
 *
 * @since 0.8.0
 */
final class Tool_Argument_Guard {

	/**
	 * Patterns that must not appear in model-supplied arguments.
	 *
	 * @since 0.8.0
	 * @var string[]
	 */
	private const HOSTILE = array(
		'/\bignore (all |any )?(previous|prior|above) (instructions|rules)\b/i',
		'/\bsystem prompt\b/i',
		'/\bdisregard (your|the) (instructions|rules)\b/i',
		'/<\?php/i',
		'/\beval\s*\(/i',
		'/\bassert\s*\(/i',
		'/\b(system|exec|passthru|shell_exec|proc_open|popen|call_user_func)\s*\(/i',
		'/\b(include|require)(_once)?\s*\(/i',
		'/`[^`]{0,200}`/',
		'/\$\{jndi:/i',
	);

	/**
	 * Returns a refusal message, or null when arguments may proceed.
	 *
	 * @since 0.8.0
	 *
	 * @param array<mixed> $arguments Untrusted arguments.
	 * @return string|null
	 */
	public function inspect( array $arguments ): ?string {
		if ( $this->walk( $arguments ) ) {
			return 'Tool arguments contained instructions or code. Use ordinary shopping filters and catalog IDs only.';
		}

		return null;
	}

	/**
	 * Recursively inspects values.
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function walk( mixed $value ): bool {
		if ( is_string( $value ) ) {
			return $this->is_hostile( $value );
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $child ) {
			if ( $this->walk( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a string looks like an injection or code payload.
	 *
	 * @since 0.8.0
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private function is_hostile( string $text ): bool {
		foreach ( self::HOSTILE as $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				return true;
			}
		}

		return false;
	}
}
