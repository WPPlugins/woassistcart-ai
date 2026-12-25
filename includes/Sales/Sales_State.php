<?php
/**
 * Sales conversation state.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Sales;

use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Server-owned selling memory for one conversation.
 *
 * The model never writes this object. Requirements come from shopper text;
 * product IDs come only from approved catalog tool results.
 *
 * @since 0.8.0
 */
final class Sales_State {

	public const STAGE_DISCOVER   = 'discover';
	public const STAGE_QUALIFY    = 'qualify';
	public const STAGE_SEARCH     = 'search';
	public const STAGE_COMPARE    = 'compare';
	public const STAGE_RECOMMEND  = 'recommend';
	public const STAGE_CLOSE      = 'close';

	public const META_KEY = 'sales';

	/**
	 * Maximum grounded catalog IDs retained.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private const MAX_IDS = 40;

	/**
	 * Canonical priority labels.
	 *
	 * @since 0.8.0
	 * @var array<string,string>
	 */
	private const PRIORITIES = array(
		'performance'  => 'performance',
		'gaming'       => 'performance',
		'speed'        => 'performance',
		'power'        => 'performance',
		'battery'      => 'battery',
		'portability'  => 'portability',
		'portable'     => 'portability',
		'lightweight'  => 'portability',
		'travel'       => 'portability',
		'thin'         => 'portability',
	);

	/**
	 * Category-like query.
	 *
	 * @since 0.8.0
	 * @var string
	 */
	private string $query = '';

	/**
	 * Maximum budget, if known.
	 *
	 * @since 0.8.0
	 * @var float|null
	 */
	private ?float $budget_max = null;

	/**
	 * Whether the shopper waived a maximum price.
	 *
	 * @since 0.9.1
	 * @var bool
	 */
	private bool $budget_open = false;

	/**
	 * Shopper priority, if known.
	 *
	 * @since 0.8.0
	 * @var string
	 */
	private string $priority = '';

	/**
	 * Product IDs returned by catalog tools in this conversation.
	 *
	 * @since 0.8.0
	 * @var int[]
	 */
	private array $product_ids = array();

	/**
	 * Variation IDs returned by variation tools in this conversation.
	 *
	 * @since 0.8.0
	 * @var int[]
	 */
	private array $variation_ids = array();

	/**
	 * Playbook stage.
	 *
	 * @since 0.8.0
	 * @var string
	 */
	private string $stage = self::STAGE_DISCOVER;

	/**
	 * Product IDs from the most recent catalog search in this conversation.
	 *
	 * @since 0.10.0
	 * @var int[]
	 */
	private array $last_shown_ids = array();

	/**
	 * Order number waiting for guest billing-email proof.
	 *
	 * @since 0.10.0
	 * @var string
	 */
	private string $pending_order_number = '';

	/**
	 * Guided-selling need phrase.
	 *
	 * @since 1.0.14
	 * @var string
	 */
	private string $guided_need = '';

	/**
	 * Active playbook name.
	 *
	 * @since 1.0.14
	 * @var string
	 */
	private string $guided_playbook = '';

	/**
	 * Question waiting for the shopper.
	 *
	 * @since 1.0.14
	 * @var string
	 */
	private string $pending_question = '';

	/**
	 * Playbook questions for the current guided chat.
	 *
	 * @since 1.0.14
	 * @var string[]
	 */
	private array $guided_questions = array();

	/**
	 * Answers keyed by question.
	 *
	 * @since 1.0.14
	 * @var array<string,string>
	 */
	private array $guided_answers = array();

	/**
	 * Size collected during guided selling.
	 *
	 * @since 1.0.14
	 * @var string
	 */
	private string $guided_size = '';

	/**
	 * Builds state from conversation meta.
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $meta Meta payload.
	 * @return self
	 */
	public static function from_meta( mixed $meta ): self {
		$state = new self();

		if ( ! is_array( $meta ) ) {
			return $state;
		}

		if ( isset( $meta['query'] ) && is_string( $meta['query'] ) ) {
			$state->query = substr( sanitize_text_field( $meta['query'] ), 0, 120 );
		}

		if ( isset( $meta['budget_max'] ) && is_numeric( $meta['budget_max'] ) ) {
			$budget = (float) $meta['budget_max'];

			if ( is_finite( $budget ) && 0 < $budget ) {
				$state->budget_max = min( 100000000, $budget );
			}
		}

		$state->budget_open = ! empty( $meta['budget_open'] );

		if ( isset( $meta['priority'] ) && is_string( $meta['priority'] ) ) {
			$priority = sanitize_key( $meta['priority'] );

			if ( in_array( $priority, array( 'performance', 'battery', 'portability' ), true ) ) {
				$state->priority = $priority;
			}
		}

		$state->product_ids     = self::id_list( $meta['product_ids'] ?? array() );
		$state->variation_ids   = self::id_list( $meta['variation_ids'] ?? array() );
		$state->last_shown_ids  = array_slice( self::id_list( $meta['last_shown_ids'] ?? array() ), 0, 8 );

		if ( isset( $meta['pending_order_number'] ) && is_string( $meta['pending_order_number'] ) ) {
			$state->pending_order_number = substr( sanitize_text_field( $meta['pending_order_number'] ), 0, 64 );
		}

		if ( isset( $meta['stage'] ) && is_string( $meta['stage'] ) ) {
			$stage = sanitize_key( $meta['stage'] );

			if ( in_array( $stage, self::stages(), true ) ) {
				$state->stage = $stage;
			}
		}

		if ( isset( $meta['guided_need'] ) && is_string( $meta['guided_need'] ) ) {
			$state->guided_need = substr( sanitize_text_field( $meta['guided_need'] ), 0, 80 );
		}

		if ( isset( $meta['guided_playbook'] ) && is_string( $meta['guided_playbook'] ) ) {
			$state->guided_playbook = substr( sanitize_text_field( $meta['guided_playbook'] ), 0, 80 );
		}

		if ( isset( $meta['pending_question'] ) && is_string( $meta['pending_question'] ) ) {
			$state->pending_question = substr( sanitize_text_field( $meta['pending_question'] ), 0, 160 );
		}

		if ( isset( $meta['guided_size'] ) && is_string( $meta['guided_size'] ) ) {
			$state->guided_size = substr( sanitize_text_field( $meta['guided_size'] ), 0, 20 );
		}

		$state->guided_questions = self::string_list( $meta['guided_questions'] ?? array(), 6, 160 );
		$state->guided_answers   = self::answer_map( $meta['guided_answers'] ?? array() );

		$state->refresh_stage();

		return $state;
	}

	/**
	 * Merges constraints extracted from the current shopper message.
	 *
	 * @since 0.8.0
	 *
	 * @param string           $message   Shopper message.
	 * @param Intent_Extractor $extractor Search intent helper.
	 * @return void
	 */
	public function absorb_message( string $message, Intent_Extractor $extractor ): void {
		$criteria = $extractor->extract( $message );

		if ( '' !== $criteria->query && ( '' === $this->query || $this->is_broad_query( $this->query ) ) ) {
			$this->query = substr( $criteria->query, 0, 120 );
		} elseif ( '' === $this->query ) {
			$fallback = $this->need_phrase( $message );

			if ( '' !== $fallback ) {
				$this->query = $fallback;
			}
		}

		if ( null !== $criteria->max_price && ( null === $this->budget_max || $criteria->max_price < $this->budget_max ) ) {
			$this->budget_max = $criteria->max_price;
		}

		if ( $this->is_budget_waiver( $message ) ) {
			$this->budget_open = true;
		}

		$priority = $this->detect_priority( $message );

		if ( '' !== $priority ) {
			$this->priority = $priority;
		}

		$this->refresh_stage();
	}

	/**
	 * Records catalog IDs from an approved tool result.
	 *
	 * @since 0.8.0
	 *
	 * @param string      $tool   Tool name.
	 * @param Tool_Result $result Result.
	 * @return void
	 */
	public function record_result( string $tool, Tool_Result $result ): void {
		if ( ! $result->ok ) {
			return;
		}

		$shown = array();

		foreach ( $result->refs as $ref ) {
			if ( ! is_string( $ref ) ) {
				continue;
			}

			if ( preg_match( '/^P:(\d+)$/', $ref, $match ) ) {
				$id = (int) $match[1];
				$this->add_product_id( $id );
				$shown[] = $id;
			}

			if ( preg_match( '/^V:(\d+)$/', $ref, $match ) ) {
				$this->add_variation_id( (int) $match[1] );
			}
		}

		$this->collect_ids( $result->data );

		if ( 'search_products' === $tool && array() !== $shown ) {
			$this->last_shown_ids = array_slice( array_values( array_unique( $shown ) ), 0, 8 );
		}

		if ( 'search_products' === $tool && self::STAGE_CLOSE !== $this->stage ) {
			$this->stage = self::STAGE_SEARCH;
		} elseif ( 'compare_products' === $tool ) {
			$this->stage = self::STAGE_COMPARE;
		} elseif ( 'recommend_products' === $tool ) {
			$this->stage = self::STAGE_RECOMMEND;
		} elseif ( 'add_to_cart' === $tool ) {
			$this->stage = self::STAGE_CLOSE;
		}

		$this->refresh_stage();
	}

	/**
	 * Whether a product ID was returned by a catalog tool in this conversation.
	 *
	 * @since 0.8.0
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public function has_product( int $product_id ): bool {
		return 0 < $product_id && in_array( $product_id, $this->product_ids, true );
	}

	/**
	 * Whether a variation ID was returned by a catalog tool in this conversation.
	 *
	 * @since 0.8.0
	 *
	 * @param int $variation_id Variation ID.
	 * @return bool
	 */
	public function has_variation( int $variation_id ): bool {
		return 0 < $variation_id && in_array( $variation_id, $this->variation_ids, true );
	}

	/**
	 * Whether any catalog products have been grounded.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function has_candidates(): bool {
		return array() !== $this->product_ids;
	}

	/**
	 * Whether a budget is known.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function has_budget(): bool {
		return null !== $this->budget_max || $this->budget_open;
	}

	/**
	 * Whether the shopper said they have no maximum price.
	 *
	 * @since 0.9.1
	 *
	 * @return bool
	 */
	public function is_budget_open(): bool {
		return $this->budget_open;
	}

	/**
	 * Whether a priority is known.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function has_priority(): bool {
		return '' !== $this->priority;
	}

	/**
	 * Current query.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public function get_query(): string {
		return $this->query;
	}

	/**
	 * Current budget.
	 *
	 * @since 0.8.0
	 *
	 * @return float|null
	 */
	public function get_budget_max(): ?float {
		return $this->budget_max;
	}

	/**
	 * Current priority.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public function get_priority(): string {
		return $this->priority;
	}

	/**
	 * Grounded product IDs.
	 *
	 * @since 0.8.0
	 *
	 * @return int[]
	 */
	public function get_product_ids(): array {
		return $this->product_ids;
	}

	/**
	 * IDs from the last successful catalog search, or recent grounded IDs.
	 *
	 * @since 0.10.0
	 *
	 * @return int[]
	 */
	public function get_last_shown_ids(): array {
		if ( array() !== $this->last_shown_ids ) {
			return $this->last_shown_ids;
		}

		return array_slice( $this->product_ids, -8 );
	}

	/**
	 * Remembers the product the shopper is viewing.
	 *
	 * @since 1.0.8
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function remember_shown_product( int $product_id ): void {
		if ( $product_id < 1 ) {
			return;
		}

		$this->add_product_id( $product_id );
		$this->last_shown_ids = array( $product_id );
	}

	/**
	 * Order number waiting for guest verification.
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public function get_pending_order_number(): string {
		return $this->pending_order_number;
	}

	/**
	 * Remembers a quoted order number until guest email proof succeeds.
	 *
	 * @since 0.10.0
	 *
	 * @param string $order_number Order number.
	 * @return void
	 */
	public function set_pending_order_number( string $order_number ): void {
		$this->pending_order_number = substr( sanitize_text_field( $order_number ), 0, 64 );
	}

	/**
	 * Clears a pending guest order lookup.
	 *
	 * @since 0.10.0
	 *
	 * @return void
	 */
	public function clear_pending_order_number(): void {
		$this->pending_order_number = '';
	}

	/**
	 * Grounded variation IDs.
	 *
	 * @since 0.8.0
	 *
	 * @return int[]
	 */
	public function get_variation_ids(): array {
		return $this->variation_ids;
	}

	/**
	 * Current stage.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public function get_stage(): string {
		return $this->stage;
	}

	/**
	 * Whether the current need is still a broad category with no constraints.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function needs_qualification(): bool {
		if ( $this->has_candidates() ) {
			return false;
		}

		if ( '' === $this->query ) {
			return false;
		}

		if ( ! $this->is_broad_query( $this->query ) ) {
			return false;
		}

		if ( $this->is_open_browse_query( $this->query ) ) {
			return false;
		}

		return ! $this->has_budget();
	}

	/**
	 * JSON-safe meta payload.
	 *
	 * @since 0.8.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_meta(): array {
		return array(
			'query'           => $this->query,
			'budget_max'      => $this->budget_max,
			'budget_open'     => $this->budget_open,
			'priority'        => $this->priority,
			'product_ids'     => $this->product_ids,
			'variation_ids'   => $this->variation_ids,
			'last_shown_ids'       => $this->last_shown_ids,
			'pending_order_number' => $this->pending_order_number,
			'stage'                => $this->stage,
			'guided_need'          => $this->guided_need,
			'guided_playbook'      => $this->guided_playbook,
			'pending_question'     => $this->pending_question,
			'guided_questions'     => $this->guided_questions,
			'guided_answers'       => $this->guided_answers,
			'guided_size'          => $this->guided_size,
		);
	}

	/**
	 * Starts a guided-selling chat.
	 *
	 * @since 1.0.14
	 *
	 * @param string   $need      Catalog need.
	 * @param string   $playbook  Playbook name.
	 * @param string[] $questions Questions.
	 * @return void
	 */
	public function start_guided( string $need, string $playbook, array $questions ): void {
		$this->guided_need      = substr( sanitize_text_field( $need ), 0, 80 );
		$this->guided_playbook  = substr( sanitize_text_field( $playbook ), 0, 80 );
		$this->guided_questions = self::string_list( $questions, 6, 160 );
		$this->guided_answers   = array();
		$this->pending_question = '';
		$this->guided_size      = '';
		$this->stage            = self::STAGE_QUALIFY;
	}

	/**
	 * Clears guided-selling memory.
	 *
	 * @since 1.0.14
	 *
	 * @return void
	 */
	public function clear_guided(): void {
		$this->guided_need      = '';
		$this->guided_playbook  = '';
		$this->pending_question = '';
		$this->guided_questions = array();
		$this->guided_answers   = array();
		$this->guided_size      = '';
	}

	/**
	 * Current guided need.
	 *
	 * @since 1.0.14
	 *
	 * @return string
	 */
	public function get_guided_need(): string {
		return $this->guided_need;
	}

	/**
	 * Question waiting for an answer.
	 *
	 * @since 1.0.14
	 *
	 * @return string
	 */
	public function get_pending_question(): string {
		return $this->pending_question;
	}

	/**
	 * Sets the question waiting for an answer.
	 *
	 * @since 1.0.14
	 *
	 * @param string $question Question.
	 * @return void
	 */
	public function set_pending_question( string $question ): void {
		$this->pending_question = substr( sanitize_text_field( $question ), 0, 160 );
	}

	/**
	 * Playbook questions for this guided chat.
	 *
	 * @since 1.0.14
	 *
	 * @return string[]
	 */
	public function get_guided_questions(): array {
		return $this->guided_questions;
	}

	/**
	 * Records one guided answer.
	 *
	 * @since 1.0.14
	 *
	 * @param string $question Question.
	 * @param string $answer   Answer.
	 * @return void
	 */
	public function record_guided_answer( string $question, string $answer ): void {
		$question = substr( sanitize_text_field( $question ), 0, 160 );
		$answer   = substr( sanitize_text_field( $answer ), 0, 200 );

		if ( '' === $question || '' === $answer ) {
			return;
		}

		$this->guided_answers[ $question ] = $answer;
	}

	/**
	 * Whether a guided question already has an answer.
	 *
	 * @since 1.0.14
	 *
	 * @param string $question Question.
	 * @return bool
	 */
	public function has_guided_answer( string $question ): bool {
		return isset( $this->guided_answers[ $question ] );
	}

	/**
	 * Stores a collected size.
	 *
	 * @since 1.0.14
	 *
	 * @param string $size Size.
	 * @return void
	 */
	public function set_guided_size( string $size ): void {
		$this->guided_size = substr( sanitize_text_field( $size ), 0, 20 );
	}

	/**
	 * Catalog query after guided answers.
	 *
	 * @since 1.0.14
	 *
	 * @return string
	 */
	public function search_query_from_guided(): string {
		$query = $this->guided_need;

		foreach ( $this->guided_answers as $question => $answer ) {
			if ( preg_match( '/\b(?:budget|price|cost|spend|size)\b/i', (string) $question ) ) {
				continue;
			}

			if ( preg_match( '/\b(?:snack|kind|type)\b/i', (string) $question ) && '' !== $answer ) {
				$query = $answer;
			}
		}

		if ( '' !== $this->guided_size ) {
			$query = trim( $query . ' ' . $this->guided_size );
		}

		return '' !== $query ? $query : $this->query;
	}

	/**
	 * Allowed stages.
	 *
	 * @since 0.8.0
	 *
	 * @return string[]
	 */
	private static function stages(): array {
		return array(
			self::STAGE_DISCOVER,
			self::STAGE_QUALIFY,
			self::STAGE_SEARCH,
			self::STAGE_COMPARE,
			self::STAGE_RECOMMEND,
			self::STAGE_CLOSE,
		);
	}

	/**
	 * Advances the stage from collected facts when a tool has not set it.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	private function refresh_stage(): void {
		if ( in_array( $this->stage, array( self::STAGE_SEARCH, self::STAGE_COMPARE, self::STAGE_RECOMMEND, self::STAGE_CLOSE ), true ) ) {
			return;
		}

		if ( $this->needs_qualification() ) {
			$this->stage = '' === $this->query ? self::STAGE_DISCOVER : self::STAGE_QUALIFY;

			return;
		}

		if ( '' !== $this->query ) {
			$this->stage = self::STAGE_QUALIFY;
		}
	}

	/**
	 * Whether the shopper waived a maximum budget.
	 *
	 * @since 0.9.1
	 *
	 * @param string $message Shopper message.
	 * @return bool
	 */
	private function is_budget_waiver( string $message ): bool {
		$normalized = strtolower( $message );

		$patterns = array(
			'/\bno\s+budget\s+(?:problem|issue|limit|constraint)\b/',
			'/\bbudget\s+(?:is\s+)?(?:not|isn\'t|aint|ain\'t)\s+(?:a\s+)?(?:problem|issue|limit)\b/',
			'/\b(?:any|no)\s+(?:price|budget)\s*(?:limit|problem|issue)?\b/',
			'/\b(?:price|budget)\s+(?:is\s+)?(?:not|isn\'t)\s+(?:a\s+)?(?:problem|issue)\b/',
			'/\b(?:doesn\'t|does not|dont|don\'t)\s+matter\b.{0,24}\b(?:price|budget|cost)\b/',
			'/\b(?:price|budget|cost)\b.{0,24}\b(?:doesn\'t|does not|dont|don\'t)\s+matter\b/',
			'/\bunlimited\s+budget\b/',
			'/\bno\s+(?:price\s+)?limit\b/',
			'/\bwhatever\s+(?:the\s+)?(?:price|budget|cost)\b/',
			'/\bbudget\s+somos[shy]*a\s+n[ae]i\b/',
			'/\bsomos[shy]*a\s+n[ae]i\b.{0,32}\bbudget\b/',
			'/\bbudget\b.{0,32}\bsomos[shy]*a\s+n[ae]i\b/',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $normalized ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Detects a canonical priority from shopper text.
	 *
	 * @since 0.8.0
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function detect_priority( string $message ): string {
		$normalized = strtolower( $message );

		if ( preg_match( '/\bbattery(?:\s+life)?\b/', $normalized ) ) {
			return 'battery';
		}

		foreach ( self::PRIORITIES as $token => $canonical ) {
			if ( 'battery' === $canonical ) {
				continue;
			}

			if ( preg_match( '/\b' . preg_quote( $token, '/' ) . '\b/', $normalized ) ) {
				return $canonical;
			}
		}

		return '';
	}

	/**
	 * Pulls a short need phrase from "I need a laptop".
	 *
	 * @since 0.8.0
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function need_phrase( string $message ): string {
		if ( preg_match( '/\b(?:need|want|looking for|buy|get)\s+(?:a |an |some )?([a-z0-9][a-z0-9 \-]{1,40})/i', $message, $match ) ) {
			return substr( sanitize_text_field( trim( $match[1], " \t.,!?" ) ), 0, 80 );
		}

		return '';
	}

	/**
	 * Whether a query is a short category with no extra constraints.
	 *
	 * @since 0.8.0
	 *
	 * @param string $query Query.
	 * @return bool
	 */
	private function is_broad_query( string $query ): bool {
		$stop = array(
			'a',
			'an',
			'the',
			'some',
			'my',
			'new',
			'i',
			'im',
			'i\'m',
			'me',
			'we',
			'need',
			'want',
			'looking',
			'look',
			'buy',
			'get',
			'please',
			'something',
			'show',
			'find',
			'searching',
			'for',
		);

		$tokens = preg_split( '/\s+/', strtolower( trim( $query ) ) ) ?: array();
		$tokens = array_values(
			array_filter(
				$tokens,
				static fn( string $token ): bool => ! in_array( $token, $stop, true )
			)
		);

		return 2 >= count( $tokens );
	}

	/**
	 * Whether the need is "show me anything" rather than a product type that needs a budget.
	 *
	 * @since 0.9.1
	 *
	 * @param string $query Query.
	 * @return bool
	 */
	private function is_open_browse_query( string $query ): bool {
		$browse = array(
			'any',
			'anything',
			'whatever',
			'popular',
			'bestseller',
			'bestsellers',
			'menu',
			'catalog',
			'products',
			'product',
			'items',
			'item',
			'something',
			'everything',
			'all',
			'food',
			'foods',
			'khabar',
			'some',
			'show',
		);

		$tokens = preg_split( '/\s+/', strtolower( trim( $query ) ) ) ?: array();
		$tokens = array_values(
			array_filter(
				$tokens,
				static fn( string $token ): bool => '' !== $token
			)
		);

		if ( array() === $tokens ) {
			return false;
		}

		foreach ( $tokens as $token ) {
			if ( ! in_array( $token, $browse, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Walks a tool payload for product and variation IDs.
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $node Payload node.
	 * @return void
	 */
	private function collect_ids( mixed $node ): void {
		if ( ! is_array( $node ) ) {
			return;
		}

		if ( isset( $node['id'] ) && is_numeric( $node['id'] ) ) {
			$type = isset( $node['type'] ) ? (string) $node['type'] : '';

			if ( 'variation' === $type ) {
				$this->add_variation_id( (int) $node['id'] );
			} else {
				$this->add_product_id( (int) $node['id'] );
			}
		}

		if ( isset( $node['product_id'] ) && is_numeric( $node['product_id'] ) ) {
			$this->add_product_id( (int) $node['product_id'] );
		}

		if ( isset( $node['variation_id'] ) && is_numeric( $node['variation_id'] ) ) {
			$this->add_variation_id( (int) $node['variation_id'] );
		}

		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				$this->collect_ids( $child );
			}
		}
	}

	/**
	 * Adds a grounded product ID.
	 *
	 * @since 0.8.0
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	private function add_product_id( int $product_id ): void {
		if ( 0 >= $product_id || in_array( $product_id, $this->product_ids, true ) ) {
			return;
		}

		$this->product_ids[] = $product_id;

		if ( count( $this->product_ids ) > self::MAX_IDS ) {
			$this->product_ids = array_slice( $this->product_ids, -self::MAX_IDS );
		}
	}

	/**
	 * Adds a grounded variation ID.
	 *
	 * @since 0.8.0
	 *
	 * @param int $variation_id Variation ID.
	 * @return void
	 */
	private function add_variation_id( int $variation_id ): void {
		if ( 0 >= $variation_id || in_array( $variation_id, $this->variation_ids, true ) ) {
			return;
		}

		$this->variation_ids[] = $variation_id;

		if ( count( $this->variation_ids ) > self::MAX_IDS ) {
			$this->variation_ids = array_slice( $this->variation_ids, -self::MAX_IDS );
		}
	}

	/**
	 * Sanitizes a short string list.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value  Raw list.
	 * @param int   $max    Maximum items.
	 * @param int   $length Maximum item length.
	 * @return string[]
	 */
	private static function string_list( mixed $value, int $max, int $length ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $item ) {
			$item = substr( sanitize_text_field( (string) $item ), 0, $length );

			if ( '' !== $item && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}

			if ( count( $out ) >= $max ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Sanitizes guided answers.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value Raw map.
	 * @return array<string,string>
	 */
	private static function answer_map( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $question => $answer ) {
			$question = substr( sanitize_text_field( (string) $question ), 0, 160 );
			$answer   = substr( sanitize_text_field( (string) $answer ), 0, 200 );

			if ( '' === $question || '' === $answer ) {
				continue;
			}

			$out[ $question ] = $answer;

			if ( count( $out ) >= 6 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Sanitizes a list of positive IDs.
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $value Raw list.
	 * @return int[]
	 */
	private static function id_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array();

		foreach ( $value as $item ) {
			$id = (int) $item;

			if ( 0 < $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}

			if ( count( $ids ) >= self::MAX_IDS ) {
				break;
			}
		}

		return $ids;
	}
}
