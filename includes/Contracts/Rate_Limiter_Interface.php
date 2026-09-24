<?php
/**
 * Rate limiter contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Session\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Token-bucket admission control, per actor and per bucket.
 *
 * A commercial plugin whose failure mode is an unbounded third-party API bill is
 * a support catastrophe, so admission control is part of the contract rather
 * than an optional extra.
 *
 * @since 0.2.0
 */
interface Rate_Limiter_Interface {

	/**
	 * Consumes one token, returning whether the request is admitted.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name, e.g. `message`, `mutate`, `confirm`.
	 * @return bool
	 */
	public function allow( Actor $actor, string $bucket ): bool;

	/**
	 * Returns the number of tokens left without consuming one.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	public function remaining( Actor $actor, string $bucket ): int;

	/**
	 * Returns the number of seconds until the bucket refills.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	public function retry_after( Actor $actor, string $bucket ): int;
}
