<?php
/**
 * Knowledge-base grounding tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Store;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Knowledge\Knowledge_Base;
use WoassistcartAi\Support\Content_Sanitizer;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Answers size-chart, care, assembly, and manual questions from approved sources.
 *
 * @since 1.0.10
 */
final class Answer_From_Knowledge_Tool extends Abstract_Tool {

	/**
	 * Knowledge base.
	 *
	 * @since 1.0.10
	 * @var Knowledge_Base
	 */
	private Knowledge_Base $knowledge;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.10
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Knowledge_Base    $knowledge Knowledge base.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Knowledge_Base $knowledge, Content_Sanitizer $sanitizer ) {
		$this->knowledge = $knowledge;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'answer_from_knowledge_base';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Load approved knowledge-base passages for size charts, care instructions, manuals, assembly, or compatibility. Answer only from returned excerpts. If nothing is returned, say the information is unavailable. Never invent a specification.';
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
			return Tool_Result::not_permitted( 'Knowledge base answers are turned off.' );
		}

		if ( ! $this->knowledge->has_sources() ) {
			return Tool_Result::empty(
				array( 'passages' => array() ),
				array(),
				'No knowledge-base pages or notes are approved. Say the store has not published that information here. Do not invent a specification.'
			);
		}

		$question = $this->sanitizer->sanitize( (string) ( $args['question'] ?? '' ), 400 );
		$passages = $this->knowledge->search( $question, 2 );

		if ( array() === $passages ) {
			return Tool_Result::empty(
				array( 'passages' => array() ),
				array(),
				'No approved knowledge-base passage matched that question. Say the information is unavailable. Do not invent a specification.'
			);
		}

		$refs    = array();
		$payload = array();

		foreach ( $passages as $passage ) {
			$ref       = 'K:' . $passage['id'];
			$refs[]    = $ref;
			$payload[] = array(
				'ref'     => $ref,
				'title'   => $passage['title'],
				'url'     => $passage['url'],
				'kind'    => $passage['kind'],
				'excerpt' => $this->sanitizer->fence( 'knowledge', $passage['excerpt'] ),
			);
		}

		return Tool_Result::ok(
			array(
				'question' => $question,
				'passages' => $payload,
			),
			$refs,
			array(),
			'Answer only from these approved knowledge-base passages. Quote or paraphrase the excerpt. Include the source title. Do not invent sizes, care steps or compatibility.'
		);
	}
}
