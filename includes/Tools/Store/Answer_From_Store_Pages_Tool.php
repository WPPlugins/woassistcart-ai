<?php
/**
 * Store policy and FAQ grounding tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Store;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Knowledge\Store_Knowledge;
use WoassistcartAi\Support\Content_Sanitizer;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Answers shipping, returns and FAQ questions from approved pages only.
 *
 * @since 1.0.8
 */
final class Answer_From_Store_Pages_Tool extends Abstract_Tool {

	/**
	 * Knowledge source.
	 *
	 * @since 1.0.8
	 * @var Store_Knowledge
	 */
	private Store_Knowledge $knowledge;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.8
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Store_Knowledge   $knowledge Knowledge.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Store_Knowledge $knowledge, Content_Sanitizer $sanitizer ) {
		$this->knowledge = $knowledge;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'answer_from_store_pages';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Load approved store policy or FAQ passages for shipping, returns, refunds, warranty, payment, privacy or general store questions. Answer only from returned excerpts. If nothing is returned, say the information is unavailable. Never invent a policy.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'question' ),
			'properties'           => array(
				'question' => array(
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
		unset( $context );

		if ( ! $this->knowledge->is_enabled() ) {
			return Tool_Result::not_permitted( 'Store policy answers are turned off.' );
		}

		if ( array() === $this->knowledge->page_ids() ) {
			return Tool_Result::empty(
				array( 'pages' => array() ),
				array(),
				'No policy or FAQ pages are approved. Say the store has not published that information here. Do not invent a policy.'
			);
		}

		$question = $this->sanitizer->sanitize( (string) ( $args['question'] ?? '' ), 400 );
		$pages    = $this->knowledge->search( $question, 2 );

		if ( array() === $pages ) {
			return Tool_Result::empty(
				array( 'pages' => array() ),
				array(),
				'No approved store page matched that question. Say the information is unavailable. Do not invent a policy.'
			);
		}

		$refs    = array();
		$payload = array();

		foreach ( $pages as $page ) {
			$ref     = 'S:' . $page['id'];
			$refs[]  = $ref;
			$payload[] = array(
				'ref'     => $ref,
				'title'   => $page['title'],
				'url'     => $page['url'],
				'kind'    => $page['kind'],
				'excerpt' => $this->sanitizer->fence( 'store_page', $page['excerpt'] ),
			);
		}

		return Tool_Result::ok(
			array(
				'question' => $question,
				'pages'    => $payload,
			),
			$refs,
			array(),
			'Answer only from these approved store pages. Quote or paraphrase the excerpt. Include the page title. Do not invent shipping times, fees or return windows.'
		);
	}
}
