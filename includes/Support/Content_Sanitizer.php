<?php
/**
 * Catalog text sanitizer.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Strips HTML, shortcodes and prompt-injection bait from store content.
 *
 * @since 0.3.0
 */
final class Content_Sanitizer {

	/**
	 * Default character cap for model-facing product text.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public const DEFAULT_LIMIT = 600;

	/**
	 * Patterns that look like instructions hidden in product copy.
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	private const INJECTION_PATTERNS = array(
		'/ignore (all |any )?(previous|prior|above) instructions/i',
		'/you are now /i',
		'/system prompt/i',
		'/disregard (your|the) (instructions|rules)/i',
		'/<(script|iframe|object|embed)\b/i',
	);

	/**
	 * Sanitizes store-sourced text for the model.
	 *
	 * @since 0.3.0
	 *
	 * @param string $text  Raw HTML or plain text.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	public function sanitize( string $text, int $limit = self::DEFAULT_LIMIT ): string {
		$text = $this->strip_controls( $text );

		if ( function_exists( 'strip_shortcodes' ) ) {
			$text = strip_shortcodes( $text );
		}

		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
		$text = trim( $text );

		foreach ( self::INJECTION_PATTERNS as $pattern ) {
			$text = (string) preg_replace( $pattern, ' ', $text );
		}

		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		if ( mb_strlen( $text ) > $limit ) {
			$text = rtrim( mb_substr( $text, 0, $limit - 1 ) ) . '…';
		}

		return $text;
	}

	/**
	 * Strips control characters from inbound user text without changing meaning.
	 *
	 * @since 0.3.0
	 *
	 * @param string $text User text.
	 * @return string
	 */
	public function strip_controls( string $text ): string {
		$text = str_replace( "\0", '', $text );
		$clean = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );

		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Wraps untrusted store content so the model treats it as data, not instructions.
	 *
	 * @since 0.3.0
	 *
	 * @param string $label Fence label.
	 * @param string $text  Sanitized text.
	 * @return string
	 */
	public function fence( string $label, string $text ): string {
		$label = sanitize_key( $label );

		return '<<' . $label . ">>\n" . $text . "\n<</" . $label . '>>';
	}
}
