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
		$text = strtolower( trim( $message ) );

		if ( '' === $text ) {
			return '';
		}

		if ( self::matches(
			$text,
			array(
				'better version',
				'better option',
				'better alternative',
				'upgrade',
				'more powerful',
				'higher spec',
				'higher-spec',
				'more ram',
				'more storage',
				'looking for an upgrade',
			)
		) ) {
			return self::UPSELL;
		}

		if ( self::matches(
			$text,
			array(
				'what else',
				'what should i buy with',
				'buy with this',
				'go with this',
				'goes with',
				'pair with',
				'pairs with',
				'accessories',
				'accessory',
				'also need',
				'also want',
				'complete the',
				'complete my',
				'buy with this',
				'ar ki lagbe',
				'sathe ki',
			)
		) ) {
			return self::CROSS_SELL;
		}

		return '';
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
