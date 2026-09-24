<?php
/**
 * Product Q&A grounding tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Product;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Support\Content_Sanitizer;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Supplies sanitized WooCommerce product content. Missing facts stay missing.
 *
 * @since 0.3.0
 */
final class Answer_From_Product_Content_Tool extends Abstract_Tool {

	/**
	 * Product service.
	 *
	 * @since 0.3.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Sanitizer.
	 *
	 * @since 0.3.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Product_Service_Interface $products  Product service.
	 * @param Content_Sanitizer          $sanitizer Sanitizer.
	 */
	public function __construct( Product_Service_Interface $products, Content_Sanitizer $sanitizer ) {
		$this->products  = $products;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'answer_from_product_content';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Load sanitized WooCommerce product content to answer a shopper question. Answer only from returned fields. If a fact is listed in unavailable or is absent, say the information is unavailable. Never invent specifications.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_id', 'question' ),
			'properties'         => array(
				'product_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'question'    => array(
					'type'      => 'string',
					'minLength' => 3,
					'maxLength' => 400,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		$content = $this->products->get_content( $this->absint_arg( $args, 'product_id' ) );

		if ( ! $content ) {
			return Tool_Result::not_found( 'That product is not available. Do not invent an answer.' );
		}

		$question = $this->sanitizer->sanitize( (string) $args['question'], 400 );
		$payload  = $content->to_array();
		$payload['question'] = $question;
		$payload['content']  = $this->sanitizer->fence(
			'product_content',
			$content->description . "\n" . $content->short
		);

		return Tool_Result::ok(
			$payload,
			array( $content->ref ),
			array(
				'unavailable' => $content->unavailable,
			),
			array() === $content->unavailable
				? 'Answer only from this product content.'
				: 'The following fields are unavailable in WooCommerce: ' . implode( ', ', $content->unavailable ) . '. Say so rather than guessing.'
		);
	}
}
