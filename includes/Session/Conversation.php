<?php
/**
 * Conversation record.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Session;

defined( 'ABSPATH' ) || exit;

/**
 * A stored conversation.
 *
 * Note what {@see self::to_array()} deliberately omits: the internal row ID,
 * the guest hash and the session key. The UUID is the only identifier that ever
 * reaches a browser.
 *
 * @since 0.2.0
 */
final class Conversation {

	public const STATUS_ACTIVE  = 'active';
	public const STATUS_EXPIRED = 'expired';
	public const STATUS_CLOSED  = 'closed';
	public const STATUS_ERASED  = 'erased';

	/**
	 * Row ID.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $id;

	/**
	 * Public identifier.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $uuid;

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
	 * Lifecycle status.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $status;

	/**
	 * Surface the conversation started on.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $channel;

	/**
	 * Locale at creation time.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $locale;

	/**
	 * Currency at creation time.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $currency;

	/**
	 * Number of completed turns.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $turn_count;

	/**
	 * Creation timestamp, UTC.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $started_at;

	/**
	 * Last activity timestamp, UTC.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $last_activity_at;

	/**
	 * Expiry timestamp, UTC.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $expires_at;

	/**
	 * Decoded meta payload.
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
	 * @param int                 $id               Row ID.
	 * @param string              $uuid             Public identifier.
	 * @param int                 $user_id          Owning user ID.
	 * @param string              $guest_hash       Salted guest hash.
	 * @param string              $session_key      WooCommerce session customer ID.
	 * @param string              $status           Lifecycle status.
	 * @param string              $channel          Surface label.
	 * @param string              $locale           Locale.
	 * @param string              $currency         Currency code.
	 * @param int                 $turn_count       Completed turns.
	 * @param string              $started_at       Creation timestamp, UTC.
	 * @param string              $last_activity_at Last activity timestamp, UTC.
	 * @param string              $expires_at       Expiry timestamp, UTC.
	 * @param array<string,mixed> $meta             Decoded meta payload.
	 */
	public function __construct(
		int $id,
		string $uuid,
		int $user_id,
		string $guest_hash,
		string $session_key,
		string $status,
		string $channel,
		string $locale,
		string $currency,
		int $turn_count,
		string $started_at,
		string $last_activity_at,
		string $expires_at,
		array $meta = array()
	) {
		$this->id               = $id;
		$this->uuid             = $uuid;
		$this->user_id          = $user_id;
		$this->guest_hash       = $guest_hash;
		$this->session_key      = $session_key;
		$this->status           = $status;
		$this->channel          = $channel;
		$this->locale           = $locale;
		$this->currency         = $currency;
		$this->turn_count       = $turn_count;
		$this->started_at       = $started_at;
		$this->last_activity_at = $last_activity_at;
		$this->expires_at       = $expires_at;
		$this->meta             = $meta;
	}

	/**
	 * Builds an instance from a database row.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string,mixed> $row Row as returned by the repository.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$meta = array();

		if ( isset( $row['meta_json'] ) && is_string( $row['meta_json'] ) && '' !== $row['meta_json'] ) {
			$decoded = json_decode( $row['meta_json'], true );
			$meta    = is_array( $decoded ) ? $decoded : array();
		}

		return new self(
			isset( $row['id'] ) ? (int) $row['id'] : 0,
			isset( $row['uuid'] ) ? (string) $row['uuid'] : '',
			isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			isset( $row['guest_hash'] ) ? (string) $row['guest_hash'] : '',
			isset( $row['session_key'] ) ? (string) $row['session_key'] : '',
			isset( $row['status'] ) ? (string) $row['status'] : self::STATUS_ACTIVE,
			isset( $row['channel'] ) ? (string) $row['channel'] : 'widget',
			isset( $row['locale'] ) ? (string) $row['locale'] : '',
			isset( $row['currency'] ) ? (string) $row['currency'] : '',
			isset( $row['turn_count'] ) ? (int) $row['turn_count'] : 0,
			isset( $row['started_at'] ) ? (string) $row['started_at'] : '',
			isset( $row['last_activity_at'] ) ? (string) $row['last_activity_at'] : '',
			isset( $row['expires_at'] ) ? (string) $row['expires_at'] : '',
			$meta
		);
	}

	/**
	 * Whether the activity TTL has elapsed.
	 *
	 * @since 0.2.0
	 *
	 * @param int|null $now Unix timestamp to compare against, or null for the current time.
	 * @return bool
	 */
	public function is_expired( ?int $now = null ): bool {
		if ( self::STATUS_ACTIVE !== $this->status ) {
			return true;
		}

		if ( '' === $this->expires_at ) {
			return false;
		}

		$now     = $now ?? time();
		$expires = strtotime( $this->expires_at . ' UTC' );

		return false !== $expires && $expires <= $now;
	}

	/**
	 * Returns the client-safe representation.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'uuid'             => $this->uuid,
			'status'           => $this->status,
			'channel'          => $this->channel,
			'locale'           => $this->locale,
			'currency'         => $this->currency,
			'turn_count'       => $this->turn_count,
			'started_at'       => $this->started_at,
			'last_activity_at' => $this->last_activity_at,
			'expires_at'       => $this->expires_at,
			'is_logged_in'     => 0 < $this->user_id,
		);
	}
}
