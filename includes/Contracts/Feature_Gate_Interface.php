<?php
/**
 * Named-feature availability gate.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Answers whether a named feature ships in this package.
 *
 * This free build does not contact a licence server. Features that are not
 * part of the free package are simply absent.
 *
 * @since 0.12.0
 */
interface Feature_Gate_Interface {

	/**
	 * Whether the named feature is allowed.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Feature slug.
	 * @return bool
	 */
	public function is_allowed( string $slug ): bool;
}
