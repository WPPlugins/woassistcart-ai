<?php
/**
 * Free-edition feature availability.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\License;

use WoassistcartAi\Contracts\Feature_Gate_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Answers whether a named feature ships in this free build.
 *
 * Pro features are a separate plugin. This class does not call a licence
 * server and does not unlock code that is missing from this package.
 *
 * @since 0.12.0
 */
final class Feature_Gate implements Feature_Gate_Interface {

	public const SEARCH          = 'search';
	public const RECOMMENDATIONS = 'recommendations';

	/**
	 * Features included in the free package.
	 *
	 * @since 0.12.0
	 * @var string[]
	 */
	private const FREE = array(
		self::SEARCH,
		self::RECOMMENDATIONS,
	);

	/**
	 * {@inheritDoc}
	 */
	public function is_allowed( string $slug ): bool {
		$slug = sanitize_key( $slug );

		return in_array( $slug, self::FREE, true );
	}
}
