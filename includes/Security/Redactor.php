<?php
/**
 * Log redaction.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Strips secrets and personal data from anything on its way to a log.
 *
 * Used exclusively from inside the logger. Redaction that depends on the call
 * site remembering to redact is forgotten exactly once, and then it is a
 * breach.
 *
 * @since 0.2.0
 */
final class Redactor {

	/**
	 * Replacement text.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const MASK = '[redacted]';

	/**
	 * Maximum recursion depth when walking context arrays.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const MAX_DEPTH = 6;

	/**
	 * Context keys whose values are always masked in full.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private const SENSITIVE_KEYS = array(
		'api_key',
		'api-key',
		'apikey',
		'x-api-key',
		'x-goog-api-key',
		'authorization',
		'auth',
		'secret',
		'token',
		'access_token',
		'refresh_token',
		'cart_token',
		'cart_proof',
		'cart-proof',
		'cartproof',
		'password',
		'pass',
		'credential',
		'credentials',
		'license_key',
		'nonce',
		'email',
		'billing_email',
		'phone',
		'billing_phone',
		'address',
		'address_1',
		'address_2',
	);

	/**
	 * Redacts a string.
	 *
	 * @since 0.2.0
	 *
	 * @param string $text Text that may contain secrets or personal data.
	 * @return string
	 */
	public function redact( string $text ): string {
		if ( '' === $text ) {
			return $text;
		}

		foreach ( $this->patterns() as $pattern => $replacement ) {
			$replaced = preg_replace( $pattern, $replacement, $text );

			if ( null !== $replaced ) {
				$text = $replaced;
			}
		}

		return $text;
	}

	/**
	 * Redacts a structured context array.
	 *
	 * @since 0.2.0
	 *
	 * @param array<mixed> $context Context to clean.
	 * @param int          $depth   Current recursion depth.
	 * @return array<mixed>
	 */
	public function redact_context( array $context, int $depth = 0 ): array {
		if ( $depth >= self::MAX_DEPTH ) {
			return array( '_truncated' => true );
		}

		$clean = array();

		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && $this->is_sensitive_key( $key ) ) {
				$clean[ $key ] = self::MASK;
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = $this->redact_context( $value, $depth + 1 );
				continue;
			}

			if ( is_string( $value ) ) {
				$clean[ $key ] = $this->redact( $value );
				continue;
			}

			if ( $value instanceof \Throwable ) {
				$clean[ $key ] = array(
					'class'   => get_class( $value ),
					'message' => $this->redact( $value->getMessage() ),
				);
				continue;
			}

			if ( is_object( $value ) ) {
				$clean[ $key ] = get_class( $value );
				continue;
			}

			$clean[ $key ] = $value;
		}

		return $clean;
	}

	/**
	 * Whether a context key must be masked in full.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key Context key.
	 * @return bool
	 */
	private function is_sensitive_key( string $key ): bool {
		$normalized = strtolower( $key );

		foreach ( self::SENSITIVE_KEYS as $sensitive ) {
			if ( $normalized === $sensitive || false !== strpos( $normalized, $sensitive ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the redaction patterns.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string> Pattern => replacement.
	 */
	private function patterns(): array {
		$patterns = array(
			// Authorization headers and bearer tokens.
			'/Bearer\s+[A-Za-z0-9._\-]{8,}/i'          => 'Bearer ' . self::MASK,
			// Query-string credentials on custom or vendor URLs (Gemini-style ?key=, OpenAI-compatible ?api_key=).
			'/(?<=[?&])(?:api[_-]?key|key|access_token|password)=[^&\s#]*/i' => '[redacted]',
			// Vendor API key shapes: OpenAI/Anthropic/OpenRouter style and Google style.
			'/\b(?:sk|rk|pk)-[A-Za-z0-9_\-]{8,}/'      => self::MASK,
			'/\bAIza[0-9A-Za-z\-_]{10,}/'              => self::MASK,
			'/\bsk_(?:live|test)_[A-Za-z0-9]{8,}/'     => self::MASK,
			// Email addresses.
			'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/' => self::MASK,
			// Card-like digit runs, including spaced or dashed groupings.
			'/\b(?:\d[ \-]?){13,19}\b/'                => self::MASK,
			// Phone-like sequences of nine or more digits with common separators.
			'/\+?\d[\d\s().\-]{8,}\d/'                 => self::MASK,
		);

		/**
		 * Filters the redaction patterns applied to log output.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string,string> $patterns Pattern => replacement.
		 */
		$filtered = apply_filters( 'woassistcart_ai_redaction_patterns', $patterns );

		return is_array( $filtered ) ? $filtered : $patterns;
	}
}
