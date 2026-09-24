<?php
/**
 * Native WooCommerce search provider.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Search_Provider_Interface;
use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Search_Criteria;

defined( 'ABSPATH' ) || exit;

/**
 * Keyword, taxonomy and price search through WooCommerce APIs.
 *
 * @since 0.10.0
 */
final class WooCommerce_Search_Provider implements Search_Provider_Interface {

	/**
	 * Native catalog search.
	 *
	 * @since 0.10.0
	 * @var Search_Service_Interface
	 */
	private Search_Service_Interface $catalog;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Service_Interface $catalog Native catalog search.
	 */
	public function __construct( Search_Service_Interface $catalog ) {
		$this->catalog = $catalog;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_ids( Search_Criteria $criteria ): array {
		return $this->catalog->search( $criteria )->ids;
	}
}
