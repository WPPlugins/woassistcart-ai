<?php
/**
 * Agent context.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Logging\Trace;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Mutable per-turn bag shared by the loop, tools and guardrails.
 *
 * @since 0.3.0
 */
final class Agent_Context implements Agent_Context_Interface {

	/**
	 * Evidence payloads.
	 *
	 * @since 0.3.0
	 * @var array<int,array<string,mixed>>
	 */
	private array $evidence = array();

	/**
	 * Grounding refs.
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	private array $refs = array();

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Actor  $actor            Actor.
	 * @param int    $conversation_id   Row ID.
	 * @param string $conversation_uuid UUID.
	 * @param string $trace_id         Trace ID.
	 * @param string $channel          Channel.
	 * @param string $currency         Currency.
	 * @param string $locale            Locale.
	 * @param bool        $read_only         Read-only flag.
	 * @param Sales_State $sales             Server-owned sales state.
	 * @param string      $response_language Allow-listed reply language.
	 */
	public function __construct(
		private readonly Actor $actor,
		private readonly int $conversation_id = 0,
		private readonly string $conversation_uuid = '',
		private readonly string $trace_id = '',
		private readonly string $channel = 'widget',
		private readonly string $currency = '',
		private readonly string $locale = '',
		private readonly bool $read_only = true,
		private Sales_State $sales = new Sales_State(),
		private readonly string $response_language = '',
		private readonly int $viewing_product_id = 0
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function get_conversation_id(): int {
		return $this->conversation_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_conversation_uuid(): string {
		return $this->conversation_uuid;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_actor(): Actor {
		return $this->actor;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_logged_in(): bool {
		return $this->actor->is_logged_in();
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_read_only(): bool {
		return $this->read_only;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_trace_id(): string {
		return '' !== $this->trace_id ? $this->trace_id : Trace::id();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_channel(): string {
		return $this->channel;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_currency(): string {
		return $this->currency;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_locale(): string {
		return $this->locale;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_response_language(): string {
		return $this->response_language;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_viewing_product_id(): int {
		return max( 0, $this->viewing_product_id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function add_evidence( Tool_Result $result ): void {
		foreach ( $result->refs as $ref ) {
			if ( is_string( $ref ) && '' !== $ref ) {
				$this->refs[ $ref ] = $ref;
			}
		}

		$this->evidence[] = array(
			'status' => $result->status,
			'refs'   => $result->refs,
			'data'   => $result->data,
			'meta'   => $result->meta,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_refs(): array {
		return array_values( $this->refs );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_evidence(): array {
		return $this->evidence;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_sales_state(): Sales_State {
		return $this->sales;
	}
}
