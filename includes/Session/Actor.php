<?php
/**
 * Actor identity.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Session;

defined( 'ABSPATH' ) || exit;

/**
 * Who is making the current request.
 *
 * Always resolved server-side: a logged-in customer comes from the auth cookie,
 * a guest from a salted hash. Nothing the client sends can influence identity,
 * and that single rule is the root of the plugin's horizontal-access and IDOR
 * defences.
 *
 * @since 0.2.0
 */
final class Actor {

	public const TYPE_GUEST    = 'guest';
	public const TYPE_CUSTOMER = 'customer';
	public const TYPE_ADMIN    = 'admin';
	public const TYPE_SYSTEM   = 'system';

	/**
	 * Actor type.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $type;

	/**
	 * WordPress user ID, or 0 for a guest.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $user_id;

	/**
	 * Salted guest hash, or an empty string.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $guest_hash;

	/**
	 * Salted hash of the client IP. The raw address is never stored.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $ip_hash;

	/**
	 * WooCommerce session customer ID, when one exists.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $session_key;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $type        One of the TYPE_* constants.
	 * @param int    $user_id     WordPress user ID, or 0.
	 * @param string $guest_hash  Salted guest hash.
	 * @param string $ip_hash     Salted IP hash.
	 * @param string $session_key WooCommerce session customer ID.
	 */
	public function __construct(
		string $type,
		int $user_id = 0,
		string $guest_hash = '',
		string $ip_hash = '',
		string $session_key = ''
	) {
		$this->type        = $type;
		$this->user_id     = max( 0, $user_id );
		$this->guest_hash  = $guest_hash;
		$this->ip_hash     = $ip_hash;
		$this->session_key = $session_key;
	}

	/**
	 * Builds a guest actor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $guest_hash  Salted guest hash.
	 * @param string $ip_hash     Salted IP hash.
	 * @param string $session_key WooCommerce session customer ID.
	 * @return self
	 */
	public static function guest( string $guest_hash, string $ip_hash = '', string $session_key = '' ): self {
		return new self( self::TYPE_GUEST, 0, $guest_hash, $ip_hash, $session_key );
	}

	/**
	 * Builds a logged-in customer actor.
	 *
	 * @since 0.2.0
	 *
	 * @param int    $user_id     WordPress user ID.
	 * @param string $ip_hash     Salted IP hash.
	 * @param string $session_key WooCommerce session customer ID.
	 * @param string $guest_hash  Prior guest hash, kept for continuity after login.
	 * @return self
	 */
	public static function customer( int $user_id, string $ip_hash = '', string $session_key = '', string $guest_hash = '' ): self {
		$type = user_can( $user_id, 'manage_woocommerce' ) ? self::TYPE_ADMIN : self::TYPE_CUSTOMER;

		return new self( $type, $user_id, $guest_hash, $ip_hash, $session_key );
	}

	/**
	 * Builds the actor used by cron and internal jobs.
	 *
	 * @since 0.2.0
	 *
	 * @return self
	 */
	public static function system(): self {
		return new self( self::TYPE_SYSTEM );
	}

	/**
	 * Whether this actor is not logged in.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_guest(): bool {
		return 0 === $this->user_id;
	}

	/**
	 * Whether this actor is logged in.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_logged_in(): bool {
		return 0 < $this->user_id;
	}

	/**
	 * Whether this actor may see operational screens.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_shop_manager(): bool {
		return self::TYPE_ADMIN === $this->type;
	}

	/**
	 * Returns a stable key identifying this actor, for rate-limit buckets.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function bucket_key(): string {
		if ( $this->is_logged_in() ) {
			return 'u' . $this->user_id;
		}

		if ( '' !== $this->guest_hash ) {
			return 'g' . substr( $this->guest_hash, 0, 32 );
		}

		return 'i' . substr( $this->ip_hash, 0, 32 );
	}
}
