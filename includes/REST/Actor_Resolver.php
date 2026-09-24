<?php
/**
 * Actor resolution.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Session_Bridge_Interface;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Guest_Identity;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the {@see Actor} for a request.
 *
 * Nothing in the request body or query string influences the result. The user
 * ID comes from the authentication cookie that WordPress already validated, and
 * a guest is identified by a salted hash. That is what makes an IDOR check
 * meaningful later: the actor cannot be chosen by the caller.
 *
 * @since 0.2.0
 */
final class Actor_Resolver {

	/**
	 * Guest identity hashing.
	 *
	 * @since 0.2.0
	 * @var Guest_Identity
	 */
	private Guest_Identity $identity;

	/**
	 * WooCommerce session bridge.
	 *
	 * @since 0.2.0
	 * @var Session_Bridge_Interface
	 */
	private Session_Bridge_Interface $bridge;

	/**
	 * Memoized actor for this request.
	 *
	 * @since 0.2.0
	 * @var Actor|null
	 */
	private ?Actor $memo = null;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Guest_Identity           $identity Guest identity hashing.
	 * @param Session_Bridge_Interface $bridge   WooCommerce session bridge.
	 */
	public function __construct( Guest_Identity $identity, Session_Bridge_Interface $bridge ) {
		$this->identity = $identity;
		$this->bridge   = $bridge;
	}

	/**
	 * Resolves the actor for the current request.
	 *
	 * @since 0.2.0
	 *
	 * @return Actor
	 */
	public function current(): Actor {
		if ( null !== $this->memo ) {
			return $this->memo;
		}

		$session_key = $this->bridge->get_customer_id();
		$ip_hash     = $this->identity->hash_client_ip();
		$user_id     = get_current_user_id();

		$this->memo = 0 < $user_id
			? Actor::customer( $user_id, $ip_hash, $session_key, $this->identity->guest_hash( $session_key ) )
			: Actor::guest( $this->identity->guest_hash( $session_key ), $ip_hash, $session_key );

		return $this->memo;
	}

	/**
	 * Resolves the actor for a REST request.
	 *
	 * The request is accepted only so callers read naturally; it is intentionally
	 * unused, because trusting any part of it here would defeat the purpose.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return Actor
	 */
	public function from_request( \WP_REST_Request $request ): Actor {
		unset( $request );

		return $this->current();
	}

	/**
	 * Clears the memoized actor. Intended for tests.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->memo = null;
	}
}
