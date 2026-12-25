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
	public const POLICY       = 'policy';
	public const HANDOFF      = 'handoff';
	public const KNOWLEDGE    = 'knowledge';
	public const COUPON       = 'coupon';
	public const CHECKOUT     = 'checkout';
	public const WISHLIST     = 'wishlist';
	public const ORDER_REQUEST = 'order_request';
	public const FREE_SHIPPING = 'free_shipping';
	public const BUY_AGAIN    = 'buy_again';
	public const RECENTLY_VIEWED = 'recently_viewed';
	public const SIZE_GUIDE   = 'size_guide';
	public const STORE_HOURS  = 'store_hours';
	public const BUDGET       = 'budget';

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

		if ( self::looks_like_order_request( $normalized ) ) {
			if ( '' === $number && preg_match( '/\b(\d{3,})\b/', $normalized, $match ) ) {
				$number = $match[1];
			}

			return new self( self::ORDER_REQUEST, self::order_request_type( $normalized ), $number, $email );
		}

		if ( self::looks_like_buy_again( $normalized ) ) {
			return new self( self::BUY_AGAIN, $normalized, $number, $email );
		}

		if ( self::looks_like_order_status( $normalized ) || ( '' !== $number && self::has_order_context( $normalized ) ) ) {
			return new self( self::ORDER_STATUS, '', $number, $email );
		}

		if ( self::looks_like_handoff( $normalized ) ) {
			return new self( self::HANDOFF, $normalized, $number, $email );
		}

		if ( self::looks_like_free_shipping( $normalized ) ) {
			return new self( self::FREE_SHIPPING, $normalized, $number, $email );
		}

		if ( self::looks_like_budget( $normalized ) ) {
			return new self( self::BUDGET, $normalized, $number, $email );
		}

		if ( self::looks_like_policy( $normalized ) ) {
			return new self( self::POLICY, $normalized, $number, $email );
		}

		if ( self::looks_like_store_hours( $normalized ) ) {
			return new self( self::STORE_HOURS, $normalized, $number, $email );
		}

		if ( self::looks_like_size_guide( $normalized ) ) {
			return new self( self::SIZE_GUIDE, $normalized, $number, $email );
		}

		if ( self::looks_like_knowledge( $normalized ) ) {
			return new self( self::KNOWLEDGE, $normalized, $number, $email );
		}

		if ( self::looks_like_coupon( $normalized ) ) {
			return new self( self::COUPON, self::coupon_code_from_message( $normalized ), $number, $email );
		}

		if ( self::looks_like_checkout( $normalized ) ) {
			return new self( self::CHECKOUT, '', $number, $email );
		}

		if ( self::looks_like_wishlist( $normalized ) ) {
			return new self( self::WISHLIST, self::wishlist_query_from_message( $normalized ), $number, $email );
		}

		if ( self::looks_like_recently_viewed( $normalized ) ) {
			return new self( self::RECENTLY_VIEWED, $normalized, $number, $email );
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
	 * Whether this looks like a store policy or FAQ question.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	public function is_policy(): bool {
		return self::POLICY === $this->type;
	}

	/**
	 * Whether this looks like a request to talk to a person.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	public function is_handoff(): bool {
		return self::HANDOFF === $this->type;
	}

	/**
	 * Whether this looks like a knowledge-base question.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function is_knowledge(): bool {
		return self::KNOWLEDGE === $this->type;
	}

	/**
	 * Whether this looks like a coupon question or apply request.
	 *
	 * @since 1.0.9
	 *
	 * @return bool
	 */
	public function is_coupon(): bool {
		return self::COUPON === $this->type;
	}

	/**
	 * Whether this looks like a request to check out.
	 *
	 * @since 1.0.22
	 *
	 * @return bool
	 */
	public function is_checkout(): bool {
		return self::CHECKOUT === $this->type;
	}

	/**
	 * Whether this looks like a wishlist or save request.
	 *
	 * @since 1.0.23
	 *
	 * @return bool
	 */
	public function is_wishlist(): bool {
		return self::WISHLIST === $this->type;
	}

	/**
	 * Whether this looks like a cancel or refund request for a person to review.
	 *
	 * @since 1.0.25
	 *
	 * @return bool
	 */
	public function is_order_request(): bool {
		return self::ORDER_REQUEST === $this->type;
	}

	/**
	 * Whether this asks how much is left for free shipping.
	 *
	 * @since 1.0.26
	 *
	 * @return bool
	 */
	public function is_free_shipping(): bool {
		return self::FREE_SHIPPING === $this->type;
	}

	/**
	 * Whether this asks how much budget is left.
	 *
	 * @since 1.0.44
	 *
	 * @return bool
	 */
	public function is_budget(): bool {
		return self::BUDGET === $this->type;
	}

	/**
	 * Whether this asks to buy the last order again.
	 *
	 * @since 1.0.27
	 *
	 * @return bool
	 */
	public function is_buy_again(): bool {
		return self::BUY_AGAIN === $this->type;
	}

	/**
	 * Whether this asks for recently viewed products.
	 *
	 * @since 1.0.28
	 *
	 * @return bool
	 */
	public function is_recently_viewed(): bool {
		return self::RECENTLY_VIEWED === $this->type;
	}

	/**
	 * Whether this asks for a size chart or fit notes.
	 *
	 * @since 1.0.33
	 *
	 * @return bool
	 */
	public function is_size_guide(): bool {
		return self::SIZE_GUIDE === $this->type;
	}

	/**
	 * Whether this asks for store hours.
	 *
	 * @since 1.0.39
	 *
	 * @return bool
	 */
	public function is_store_hours(): bool {
		return self::STORE_HOURS === $this->type;
	}

	/**
	 * cancel or refund when this is an order request.
	 *
	 * @since 1.0.25
	 *
	 * @return string
	 */
	public function order_request_kind(): string {
		if ( ! $this->is_order_request() ) {
			return '';
		}

		return 'refund' === $this->catalog_query ? 'refund' : 'cancel';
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
		$text = mb_strtolower( trim( $message ), 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;

		return self::trim_edges( $text );
	}

	/**
	 * Cancel or refund request, not a policy question or order-status lookup.
	 *
	 * @since 1.0.25
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_order_request( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		if ( (bool) preg_match( '/\b(?:policy|policies|faq|faqs|how (?:do|does|can)|what (?:is|are) your)\b/i', $text )
			|| (bool) preg_match( '/(?:নীতি|পলিসি)/u', $text ) ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:cancel(?:lation)?(?:\s+(?:my|the|this))?\s+order|cancel(?:lation)?\s+request|please\s+cancel|i\s+(?:want|need|would like)\s+to\s+cancel|refund(?:\s+(?:my|the|this))?\s+order|request(?:\s+a)?\s+refund|i\s+(?:want|need)\s+(?:a\s+)?refund|get\s+(?:a\s+)?refund|refund\s+request|return(?:\s+(?:my|the|this))?\s+order)\b/i',
			$text
		) || (bool) preg_match( '/(?:অর্ডার\s*বাতিল|বাতিল\s*কর|রিফান্ড\s*চাই|রিফান্ড\s*দিন|ফেরত\s*চাই)/u', $text );
	}

	/**
	 * cancel or refund from a request phrase.
	 *
	 * @since 1.0.25
	 *
	 * @param string $text Normalized message.
	 * @return string
	 */
	public static function order_request_type( string $text ): string {
		if ( (bool) preg_match( '/\b(?:refund|return)\b/i', $text ) || (bool) preg_match( '/(?:রিফান্ড|ফেরত)/u', $text ) ) {
			return 'refund';
		}

		return 'cancel';
	}

	/**
	 * Request to talk to a person, not a catalog search.
	 *
	 * @since 1.0.8
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_handoff( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:talk to (?:a |an )?(?:human|person|agent|someone)|speak to (?:a |an )?(?:human|person|agent|someone)|real person|customer (?:service|support|care)|contact (?:support|us)|human please|live agent)\b/i',
			$text
		) || (bool) preg_match( '/(?:মানুষের সাথে|কাস্টমার কেয়ার|কাস্টমার সার্ভিস|সাপোর্টে কথা)/u', $text );
	}

	/**
	 * Free-shipping remaining question, not a shipping-policy lookup.
	 *
	 * @since 1.0.26
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_free_shipping( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		if ( preg_match( '/\b(?:refund|return|cancel)\b/i', $text ) || preg_match( '/(?:রিফান্ড|রিটার্ন|বাতিল)/u', $text ) ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:free shipping|free delivery|shipping remaining|left for free shipping|how much (?:more|left).{0,24}(?:free )?shipping)\b/i',
			$text
		) || (bool) preg_match( '/(?:ফ্রি শিপিং|ফ্রি ডেলিভারি)/u', $text );
	}

	/**
	 * Remaining-budget question, not a product search with a price cap.
	 *
	 * @since 1.0.44
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_budget( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:budget (?:left|remaining)|remaining budget|how much (?:budget|money) (?:is )?left|left in (?:my |the )?budget)\b/i',
			$text
		) || (bool) preg_match( '/(?:বাজেট বাকি|বাজেট কত বাকি|কত বাজেট বাকি)/u', $text );
	}

	/**
	 * Policy or FAQ question.
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_policy( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:shipping|delivery|deliver(?:y|ed)?|postage|return policy|returns?|refunds?|exchange|warranty|payment methods?|how (?:can|do) i pay|privacy policy|faqs?|frequently asked)\b/i',
			$text
		) || (bool) preg_match( '/(?:শিপিং|ডেলিভারি|রিটার্ন|রিফান্ড|ফেরত|ওয়ারেন্টি|পেমেন্ট)/u', $text );
	}

	/**
	 * Checkout request with no extra product keywords.
	 *
	 * @since 1.0.22
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_checkout( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		$stripped = preg_replace(
			'/\b(?:please|now|the|my|to|go|proceed|complete|place|pay|order|checkout|check\s*out)\b/i',
			' ',
			$text
		) ?? $text;
		$stripped = preg_replace( '/(?:চেকআউট|অর্ডার\s*শেষ|পেমেন্ট)/u', ' ', $stripped ) ?? $stripped;
		$stripped = preg_replace( '/\s+/u', ' ', $stripped ) ?? $stripped;
		$stripped = self::trim_edges( $stripped );

		if ( '' !== $stripped ) {
			return false;
		}

		return (bool) preg_match( '/\b(?:checkout|check\s*out|place\s+(?:the\s+)?order|proceed\s+to\s+checkout|pay\s+now|complete\s+(?:the\s+)?(?:order|purchase))\b/i', $text )
			|| (bool) preg_match( '/(?:চেকআউট)/u', $text );
	}

	/**
	 * Wishlist view or save request.
	 *
	 * @since 1.0.23
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_wishlist( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		if ( (bool) preg_match( '/\b(?:wish\s*list|wishlist|saved items|add to (?:my )?wish\s*list|save (?:this|it|that))\b/i', $text )
			|| (bool) preg_match( '/(?:উইশলিস্ট|সেভ কর)/u', $text ) ) {
			return true;
		}

		if ( ! preg_match( '/\bsave\b/i', $text ) ) {
			return false;
		}

		$leftover = self::wishlist_query_from_message( $text );

		return '' !== $leftover || (bool) preg_match( '/^\s*save\s*$/i', $text );
	}

	/**
	 * Product words left after stripping wishlist phrases.
	 *
	 * @since 1.0.23
	 *
	 * @param string $text Normalized message.
	 * @return string
	 */
	private static function wishlist_query_from_message( string $text ): string {
		$stripped = preg_replace(
			'/\b(?:please|show|open|view|my|the|this|it|that|to|add|save|saved|items|wish\s*list|wishlist)\b/i',
			' ',
			$text
		) ?? $text;
		$stripped = preg_replace( '/(?:উইশলিস্ট|সেভ কর(?:ো|ুন)?|দেখাও)/u', ' ', $stripped ) ?? $stripped;
		$stripped = preg_replace( '/\s+/u', ' ', $stripped ) ?? $stripped;

		return self::trim_edges( $stripped );
	}

	/**
	 * Coupon question or apply request.
	 *
	 * @since 1.0.9
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_coupon( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:coupons?|promo(?:tion(?:al)?)?\s*codes?|discount\s*codes?|vouchers?|apply\s+(?:the\s+)?(?:coupon|code)|use\s+(?:the\s+)?(?:coupon|code)|apply\s+(?:the\s+)?(?:coupon\s+|code\s+)?[a-z0-9][a-z0-9_-]{1,39})\b/i',
			$text
		) || (bool) preg_match( '/(?:কুপন|প্রোমো কোড|ডিসকাউন্ট কোড)/u', $text );
	}

	/**
	 * Coupon code from an apply/use request, or empty when listing offers.
	 *
	 * @since 1.0.9
	 *
	 * @param string $text Normalized message.
	 * @return string
	 */
	private static function coupon_code_from_message( string $text ): string {
		if ( preg_match( '/\b(?:apply|use)\s+(?:the\s+)?(?:coupon\s+|code\s+)?([a-z0-9_-]{2,40})\b/i', $text, $match ) ) {
			$code = strtolower( (string) $match[1] );

			if ( ! in_array( $code, array( 'coupon', 'code', 'promo', 'discount', 'voucher' ), true ) ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Store hours or open/closed question.
	 *
	 * @since 1.0.39
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_store_hours( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:store hours|shop hours|opening hours|business hours|opening times?|what time (?:do you|are you) (?:open|close)|when (?:do you|are you) (?:open|close)|are you (?:open|closed)|hours of operation)\b/i',
			$text
		) || (bool) preg_match( '/(?:দোকানের সময়|দোকান কখন খোলা|কখন খোলা|কখন বন্ধ|সময়সূচি|দোকান খোলা আছে)/u', $text );
	}

	/**
	 * Size guide or fit question.
	 *
	 * @since 1.0.33
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_size_guide( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:size guide|size chart|sizing chart|sizing guide|what sizes?|which sizes?|available sizes?|sizes available|fit guide|fit notes?|what size)\b/i',
			$text
		) || (bool) preg_match( '/(?:সাইজ গাইড|সাইজ চার্ট|কোন সাইজ|সাইজগুলো)/u', $text );
	}

	/**
	 * Size chart, care, manual, or assembly question.
	 *
	 * @since 1.0.10
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_knowledge( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:size chart|size guide|sizing chart|care instructions?|how (?:do|should) i wash|washing instructions?|assembly|assemble|instruction manual|user manual|compatibility|compatible with|how (?:do|to) (?:use|install))\b/i',
			$text
		) || (bool) preg_match( '/(?:সাইজ চার্ট|যত্ন|ম্যানুয়াল)/u', $text );
	}

	/**
	 * Recently viewed products request.
	 *
	 * @since 1.0.28
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_recently_viewed( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:recently viewed|recently seen|what (?:did|have) i (?:just )?(?:view|see|look at)|products? i (?:viewed|saw|looked at))\b/i',
			$text
		) || (bool) preg_match( '/(?:সম্প্রতি দেখা|এইমাত্র দেখা|যা দেখেছি)/u', $text );
	}

	/**
	 * Buy the last order again, not an order-status lookup.
	 *
	 * @since 1.0.27
	 *
	 * @param string $text Normalized message.
	 * @return bool
	 */
	private static function looks_like_buy_again( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}

		if ( preg_match( '/\b(?:cancel|refund|return|track|tracking|status|where is)\b/i', $text ) ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:buy again|order again|purchase again|reorder|re-order|same as last (?:time|order)|repeat (?:my |the )?last order)\b/i',
			$text
		) || (bool) preg_match( '/(?:আবার কিনুন|আবার কিনব|আবার অর্ডার|রিঅর্ডার|আগের অর্ডার আবার)/u', $text );
	}

	/**
	 * Order status or tracking question.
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

		if ( preg_match( '/(?:অর্ডার|ऑर्डर|注文|订单)/u', $text ) ) {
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

		if ( self::looks_like_order_status( $text ) && preg_match( '/\b(\d{3,})\b/', $text, $match ) ) {
			return $match[1];
		}

		if ( self::looks_like_order_request( $text ) && preg_match( '/\b(\d{3,})\b/', $text, $match ) ) {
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
		$stripped = self::trim_edges( $stripped );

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

	/**
	 * Trims punctuation without breaking multibyte letters.
	 *
	 * PHP trim() treats the character mask as bytes, so a UTF-8 danda would
	 * strip the first byte of letters such as ড.
	 *
	 * @since 1.0.8
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function trim_edges( string $text ): string {
		$trimmed = preg_replace( '/^[\s.,!?।]+|[\s.,!?।]+$/u', '', $text );

		return is_string( $trimmed ) ? $trimmed : $text;
	}
}
