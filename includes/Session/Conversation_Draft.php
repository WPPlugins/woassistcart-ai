<?php
/**
 * New conversation values.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Session;

defined( 'ABSPATH' ) || exit;

/**
 * The values needed to create a conversation.
 *
 * @since 0.2.0
 */
final class Conversation_Draft {

	/**
	 * Owning user ID, or 0 for a guest.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $user_id;

	/**
	 * Salted guest hash.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $guest_hash;

	/**
	 * WooCommerce session customer ID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $session_key;

	/**
	 * Surface the conversation starts on.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $channel;

	/**
	 * Locale.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $locale;

	/**
	 * Currency code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $currency;

	/**
	 * Seconds of inactivity before expiry.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $ttl;

	/**
	 * Meta payload.
	 *
	 * @since 0.2.0
	 * @var array<string,mixed>
	 */
	public readonly array $meta;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param int                 $user_id     Owning user ID.
	 * @param string              $guest_hash  Salted guest hash.
	 * @param string              $session_key WooCommerce session customer ID.
	 * @param string              $channel     Surface label.
	 * @param string              $locale      Locale.
	 * @param string              $currency    Currency code.
	 * @param int                 $ttl         Activity TTL in seconds.
	 * @param array<string,mixed> $meta        Meta payload.
	 */
	public function __construct(
		int $user_id,
		string $guest_hash,
		string $session_key,
		string $channel,
		string $locale,
		string $currency,
		int $ttl,
		array $meta = array()
	) {
		$this->user_id     = max( 0, $user_id );
		$this->guest_hash  = $guest_hash;
		$this->session_key = $session_key;
		$this->channel     = $channel;
		$this->locale      = $locale;
		$this->currency    = $currency;
		$this->ttl         = max( 60, $ttl );
		$this->meta        = $meta;
	}

	/**
	 * Builds a draft for an actor.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor               $actor    Server-resolved actor.
	 * @param string              $channel  Surface label.
	 * @param string              $locale   Locale.
	 * @param string              $currency Currency code.
	 * @param int                 $ttl      Activity TTL in seconds.
	 * @param array<string,mixed> $meta     Meta payload.
	 * @return self
	 */
	public static function for_actor(
		Actor $actor,
		string $channel,
		string $locale,
		string $currency,
		int $ttl,
		array $meta = array()
	): self {
		return new self(
			$actor->user_id,
			$actor->guest_hash,
			$actor->session_key,
			$channel,
			$locale,
			$currency,
			$ttl,
			$meta
		);
	}
}
