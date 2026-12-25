<?php
/**
 * Shopper upsell/cross-sell phrasing.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

defined( 'ABSPATH' ) || exit;

/**
 * Detects recommendation intent from a chat message without an LLM.
 *
 * @since 0.14.0
 */
final class Recommendation_Intent {

	public const UPSELL     = 'upsell';
	public const CROSS_SELL = 'cross_sell';

	/**
	 * Classifies a shopper message, or empty when it is a normal search.
	 *
	 * @since 0.14.0
	 *
	 * @param string $message Shopper message.
	 * @return string upsell|cross_sell|''.
	 */
	public static function from_message( string $message ): string {
		$text = self::normalize( $message );

		if ( '' === $text ) {
			return '';
		}

		if ( self::matches( $text, self::upsell_phrases() ) ) {
			return self::UPSELL;
		}

		if ( self::matches( $text, self::cross_sell_phrases() ) ) {
			return self::CROSS_SELL;
		}

		return '';
	}

	/**
	 * Keywords left after recommendation phrasing is removed.
	 *
	 * @since 1.0.15
	 *
	 * @param string $message Shopper message.
	 * @return string
	 */
	public static function leftover_query( string $message ): string {
		$text = self::normalize( $message );

		if ( '' === $text || '' === self::from_message( $text ) ) {
			return '';
		}

		$phrases = array_merge( self::upsell_phrases(), self::cross_sell_phrases() );
		usort(
			$phrases,
			static function ( string $left, string $right ): int {
				return strlen( $right ) <=> strlen( $left );
			}
		);

		foreach ( $phrases as $phrase ) {
			$text = str_replace( $phrase, ' ', $text );
		}

		$fillers = array(
			'is there',
			'do you have',
			'should i',
			'could i',
			'can i',
			'i get',
			'with this',
			'with the',
			'for this',
			'for the',
			'please',
			'this',
			'that',
			'the',
			'a',
			'an',
			'to',
			'of',
			'for',
			'with',
			'me',
			'my',
			'i',
		);

		foreach ( $fillers as $filler ) {
			$text = preg_replace( '/\b' . preg_quote( $filler, '/' ) . '\b/u', ' ', $text ) ?? $text;
		}

		$text = trim( preg_replace( '/[^\p{L}\p{N}\s\-]+/u', ' ', $text ) ?? $text );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? $text );

		return $text;
	}

	/**
	 * Upsell phrases.
	 *
	 * @since 1.0.15
	 *
	 * @return string[]
	 */
	private static function upsell_phrases(): array {
		return array(
			'better version',
			'better option',
			'better alternative',
			'looking for an upgrade',
			'higher-spec',
			'higher spec',
			'more powerful',
			'more storage',
			'more ram',
			'upgrade',
		);
	}

	/**
	 * Cross-sell phrases.
	 *
	 * @since 1.0.15
	 *
	 * @return string[]
	 */
	private static function cross_sell_phrases(): array {
		return array(
			'what should i buy with',
			'what else should i get',
			'complete the setup',
			'goes well with',
			'buy with this',
			'go with this',
			'pairs with',
			'pair with',
			'goes with',
			'complete the',
			'complete my',
			'accessories',
			'accessory',
			'also need',
			'also want',
			'what else',
			'add-on',
			'addon',
			'ar ki lagbe',
			'sathe ki',
		);
	}

	/**
	 * Lowercases a shopper message.
	 *
	 * @since 1.0.15
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function normalize( string $message ): string {
		return mb_strtolower( trim( $message ), 'UTF-8' );
	}

	/**
	 * Whether any needle appears in the haystack.
	 *
	 * @since 0.14.0
	 *
	 * @param string   $haystack Normalized message.
	 * @param string[] $needles  Phrases.
	 * @return bool
	 */
	private static function matches( string $haystack, array $needles ): bool {
		foreach ( $needles as $needle ) {
			if ( false !== strpos( $haystack, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}
