<?php
/**
 * Deterministic shopper follow-up intents for no-AI turns.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Classifies buy/order phrases without calling an LLM.
 *
 * @since 0.10.0
 */
final class Followup_Intent {

	public const SEARCH       = 'search';
	public const BUY          = 'buy';
	public const ORDER_STATUS = 'order_status';

	/**
	 * Intent type.
	 *
	 * @since 0.10.0
	 * @var string
	 */
	public readonly string $type;

	/**
	 * Catalog keywords left after stripping buy/order phrases.
	 *
	 * @since 0.10.0
	 * @var string
	 */
	public readonly string $catalog_query;

	/**
	 * Quoted order number or ID, if any.
	 *
	 * @since 0.10.0
	 * @var string
	 */
	public readonly string $order_number;

	/**
	 * Billing email quoted in the same message, if any.
	 *
	 * @since 0.10.0
	 * @var string
	 */
	public readonly string $email;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param string $type          Intent type.
	 * @param string $catalog_query Remaining catalog keywords.
	 * @param string $order_number  Quoted order number.
	 * @param string $email         Quoted billing email.
	 */
	private function __construct( string $type, string $catalog_query = '', string $order_number = '', string $email = '' ) {
		$this->type          = $type;
		$this->catalog_query = $catalog_query;
		$this->order_number  = $order_number;
		$this->email         = $email;
	}

	/**
	 * Classifies a shopper message.
	 *
	 * @since 0.10.0
	 *
	 * @param string $message Shopper message.
	 * @return self
	 */
	public static function from_message( string $message ): self {
		$normalized = self::normalize( $message );
		$email      = self::extract_email( $message );
		$number     = self::extract_order_number( $normalized );

		if ( '' === $normalized && '' === $email ) {
			return new self( self::SEARCH );
		}

		if ( self::looks_like_order_status( $normalized ) || ( '' !== $number && self::has_order_context( $normalized ) ) ) {
			return new self( self::ORDER_STATUS, '', $number, $email );
		}

		if ( '' !== $email && '' === self::strip_buy_phrases( preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', ' ', $normalized ) ?? $normalized ) ) {
			return new self( self::ORDER_STATUS, '', $number, $email );
		}

		$remainder = self::strip_buy_phrases( $normalized );

		if ( $remainder === $normalized ) {
			return new self( self::SEARCH, $normalized, $number, $email );
		}

		if ( '' === $remainder ) {
			return new self( self::BUY, '', $number, $email );
		}

		return new self( self::SEARCH, $remainder, $number, $email );
	}

	/**
	 * Whether this is a purchase follow-up with no extra product keywords.
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	public function is_buy(): bool {
		return self::BUY === $this->type;
	}

	/**
	 * Whether this looks like an order-status request.
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	public function is_order_status(): bool {
		return self::ORDER_STATUS === $this->type;
	}

	/**
	 * Whether sales state should absorb this message as a catalog need.
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	public function should_absorb(): bool {
		if ( self::SEARCH !== $this->type ) {
			return false;
		}

		return '' === $this->email || '' !== $this->catalog_query;
	}

	/**
	 * Text to run through catalog search.
	 *
	 * @since 0.10.0
	 *
	 * @param string $message Original shopper message.
	 * @return string
	 */
	public function search_text( string $message ): string {
		if ( '' !== $this->catalog_query ) {
			return $this->catalog_query;
		}

		return $message;
	}

	/**
	 * Normalizes whitespace and case.
	 *
	 * @since 0.10.0
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function normalize( string $message ): string {
		$text = strtolower( trim( $message ) );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;

		return trim( $text, " \t\n\r\0\x0B.,!?।" );
	}

	/**
	 * Order lookup, not a purchase of the last shown product.
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_order_status( string $text ): bool {
		if ( preg_match( '/#\s*\d{3,}/', $text ) ) {
			return true;
		}

		if ( preg_match( '/\b(?:order|tracking)\s*(?:number|id|no\.?|status|#)/', $text ) ) {
			return true;
		}

		if ( preg_match( '/\b(?:track|tracking)\s+(?:my\s+)?order\b/', $text ) ) {
			return true;
		}

		if ( preg_match( '/\bwhere\s+is\s+my\s+order\b/', $text ) ) {
			return true;
		}

		if ( self::has_order_context( $text ) && preg_match( '/\b\d{3,}\b/', $text ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the message is about an existing order rather than a product.
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function has_order_context( string $text ): bool {
		if ( ! preg_match( '/\border\b/', $text ) ) {
			return false;
		}

		return (bool) preg_match( '/\b(?:id|number|no|status|completed|complete|delivered|shipped|tracking|invoice)\b/', $text );
	}

	/**
	 * Shopper-quoted order number.
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Normalized message.
	 * @return string
	 */
	private static function extract_order_number( string $text ): string {
		if ( preg_match( '/\border\s*(?:number|id|no\.?|#)\s*[:=]?\s*#?([a-z0-9\-]{3,})\b/', $text, $match ) ) {
			return $match[1];
		}

		if ( preg_match( '/#\s*(\d{3,})\b/', $text, $match ) ) {
			return $match[1];
		}

		if ( self::has_order_context( $text ) && preg_match( '/\b(\d{3,})\b/', $text, $match ) ) {
			return $match[1];
		}

		return '';
	}

	/**
	 * Billing email quoted in free text.
	 *
	 * @since 0.10.0
	 *
	 * @param string $message Original message.
	 * @return string
	 */
	private static function extract_email( string $message ): string {
		if ( ! preg_match( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $message, $match ) ) {
			return '';
		}

		$email = sanitize_email( $match[0] );

		return is_email( $email ) ? $email : '';
	}

	/**
	 * Removes purchase phrases. Empty remainder means buy-the-last-product.
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Normalized message.
	 * @return string
	 */
	private static function strip_buy_phrases( string $text ): string {
		$pattern = '/\b(?:'
			. 'order\s*korbo|order\s*kori|order\s*dibo|order\s*kore\s*dao|'
			. 'kinbo|kinte\s*chai|kine\s*nibo|kine\s*felbo|kine\s*dao|'
			. 'cart\s*e\s*(?:dao|add|dibo|koro)|'
			. 'add\s*(?:koro|korbo|to\s*cart|it|this)|'
			. 'buy\s*(?:this|it|now)|'
			. 'i(?:\s*will|\s*\'ll)?\s*(?:take|buy|order)(?:\s*(?:this|it|that))?'
			. '|want\s*to\s*(?:buy|order)(?:\s*(?:this|it|that))?'
			. '|i\'ll\s*take\s*(?:it|this|that)?'
			. '|this\s*one'
			. '|eta\s*nibo|ei\s*ta?\s*nibo|\bnibo\b'
			. '|place\s*(?:the\s+)?order'
			. '|checkout'
			. ')\b'
			. '|অর্ডার\s*করব|কিনব|নিব/u';

		$stripped = preg_replace( $pattern, ' ', $text ) ?? $text;
		$stripped = preg_replace( '/\s+/u', ' ', $stripped ) ?? $stripped;
		$stripped = trim( $stripped, " \t\n\r\0\x0B.,!?।" );

		$stop = array(
			'a',
			'an',
			'the',
			'please',
			'yes',
			'ok',
			'okay',
			'ami',
			'i',
			'now',
			'eta',
			'ei',
			'ta',
			'that',
			'it',
			'this',
		);

		$tokens = preg_split( '/\s+/u', $stripped ) ?: array();
		$kept   = array();

		foreach ( $tokens as $token ) {
			$token = trim( (string) $token, " \t.,!?" );

			if ( '' === $token || in_array( $token, $stop, true ) ) {
				continue;
			}

			$kept[] = $token;
		}

		return implode( ' ', $kept );
	}
}
