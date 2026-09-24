<?php
/**
 * List categories tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Catalog;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Category_DTO;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Lists catalog-visible product categories.
 *
 * @since 0.3.0
 */
final class List_Categories_Tool extends Abstract_Tool {

	/**
	 * Search service.
	 *
	 * @since 0.3.0
	 * @var Search_Service_Interface
	 */
	private Search_Service_Interface $search;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Search_Service_Interface $search Search service.
	 */
	public function __construct( Search_Service_Interface $search ) {
		$this->search = $search;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'list_categories';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'List product categories that exist in WooCommerce. Use this to map a shopper category word onto a real slug before searching.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'         => array(
				'limit' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
					'default' => 40,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		$limit      = isset( $args['limit'] ) ? max( 1, min( 100, (int) $args['limit'] ) ) : 40;
		$categories = $this->search->list_categories( $limit );

		if ( array() === $categories ) {
			return Tool_Result::empty( array( 'categories' => array() ) );
		}

		return Tool_Result::ok(
			array(
				'categories' => array_map(
					static fn( Category_DTO $category ): array => $category->to_array(),
					$categories
				),
			)
		);
	}
}
