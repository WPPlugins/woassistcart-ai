<?php
/**
 * Guided selling and category playbooks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Sales;

use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks playbook questions, then hands a catalog query back to WooCommerce search.
 *
 * Product cards still come from the live catalog. This class never invents products.
 *
 * @since 1.0.14
 */
final class Guided_Selling {

	public const MAX_PLAYBOOKS = 8;
	public const MAX_QUESTIONS = 6;

	/**
	 * Settings.
	 *
	 * @since 1.0.14
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Intent extractor.
	 *
	 * @since 1.0.14
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.14
	 *
	 * @param Settings         $settings  Settings.
	 * @param Intent_Extractor $extractor Intent extractor.
	 */
	public function __construct( Settings $settings, Intent_Extractor $extractor ) {
		$this->settings  = $settings;
		$this->extractor = $extractor;
	}

	/**
	 * Whether guided selling is switched on.
	 *
	 * @since 1.0.14
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'guided_selling_enabled', false )
			&& $this->settings->get_bool( 'sales_ask_clarifying', true );
	}

	/**
	 * Saved playbooks, or the built-in defaults when none are stored.
	 *
	 * @since 1.0.14
	 *
	 * @return array<int,array{name:string,keywords:string[],questions:string[]}>
	 */
	public function playbooks(): array {
		$stored = $this->settings->get( 'sales_playbooks', array() );
		$clean  = $this->sanitize_playbooks( $stored );

		return array() !== $clean ? $clean : $this->default_playbooks();
	}

	/**
	 * Default playbook textarea for the admin screen.
	 *
	 * @since 1.0.14
	 *
	 * @return string
	 */
	public function playbooks_text(): string {
		$stored = $this->settings->get( 'sales_playbooks', array() );
		$books  = $this->sanitize_playbooks( $stored );

		if ( array() === $books ) {
			$books = $this->default_playbooks();
		}

		return $this->playbooks_to_text( $books );
	}

	/**
	 * Built-in starter playbooks.
	 *
	 * @since 1.0.14
	 *
	 * @return array<int,array{name:string,keywords:string[],questions:string[]}>
	 */
	public function default_playbooks(): array {
		return array(
			array(
				'name'      => 'Clothing',
				'keywords'  => array( 'shirt', 'shirts', 'hoodie', 'clothes', 'clothing', 'wear', 't-shirt', 'tshirt' ),
				'questions' => array(
					'What will you wear it for?',
					'What is your budget?',
					'What size do you need?',
				),
			),
			array(
				'name'      => 'Snacks',
				'keywords'  => array( 'snack', 'snacks', 'cookie', 'cookies', 'candy', 'food' ),
				'questions' => array(
					'What kind of snack do you want?',
					'What is your budget?',
				),
			),
		);
	}

	/**
	 * Sanitizes stored or submitted playbooks.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value Raw playbooks or admin textarea.
	 * @return array<int,array{name:string,keywords:string[],questions:string[]}>
	 */
	public function sanitize_playbooks( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = $this->playbooks_from_text( $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = substr( sanitize_text_field( isset( $row['name'] ) ? (string) $row['name'] : '' ), 0, 80 );
			$keywords = $this->sanitize_keywords( $row['keywords'] ?? array() );
			$questions = $this->sanitize_questions( $row['questions'] ?? array() );

			if ( '' === $name || array() === $keywords || array() === $questions ) {
				continue;
			}

			$out[] = array(
				'name'      => $name,
				'keywords'  => $keywords,
				'questions' => $questions,
			);

			if ( count( $out ) >= self::MAX_PLAYBOOKS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Decides whether this no-AI turn should ask a question or search with answers.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state   Conversation state.
	 * @param string      $message Shopper message.
	 * @return array{action:string,text?:string,query?:string,max_price?:float|null}|null
	 */
	public function next( Sales_State $state, string $message ): ?array {
		if ( ! $this->is_enabled() ) {
			return null;
		}

		$message = trim( $message );

		if ( '' === $message ) {
			return null;
		}

		if ( '' !== $state->get_pending_question() ) {
			if ( $this->is_new_search( $state, $message ) ) {
				$state->clear_guided();
			} else {
				$state->record_guided_answer( $state->get_pending_question(), $message );
				$this->absorb_constraints( $state, $message );

				return $this->continue_or_search( $state );
			}
		}

		$playbook = $this->match_playbook( $message );

		if ( null === $playbook && ! $this->looks_like_need( $message ) ) {
			return null;
		}

		if ( null === $playbook ) {
			$playbook = array(
				'name'      => 'General',
				'keywords'  => array(),
				'questions' => array(
					'What will you use it for?',
					'What is your budget?',
				),
			);
		}

		$need = $this->need_from_message( $message, $playbook );
		$state->start_guided( $need, $playbook['name'], $playbook['questions'] );
		$this->absorb_constraints( $state, $message );

		return $this->continue_or_search( $state );
	}

	/**
	 * Prompt lines for an AI turn.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state Conversation state.
	 * @return string
	 */
	public function prompt( Sales_State $state ): string {
		if ( ! $this->settings->get_bool( 'guided_selling_enabled', false ) ) {
			return '';
		}

		$lines = array(
			'Guided selling is on. For a broad need, ask one short question at a time about use, budget, size, or preference, then search the live catalog. Do not invent products.',
		);

		foreach ( $this->playbooks() as $book ) {
			$lines[] = 'Playbook ' . $book['name'] . ' (' . implode( ', ', $book['keywords'] ) . '): ' . implode( ' / ', $book['questions'] );
		}

		if ( '' !== $state->get_guided_need() ) {
			$lines[] = 'Current need: ' . $state->get_guided_need();
		}

		if ( null !== $state->get_budget_max() ) {
			$lines[] = 'Known budget max: ' . (string) $state->get_budget_max();
		}

		if ( '' !== $state->get_pending_question() ) {
			$lines[] = 'Waiting for the shopper to answer: ' . $state->get_pending_question();
		}

		return implode( "\n", $lines );
	}

	/**
	 * Asks the next unanswered question, or returns search criteria.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state State.
	 * @return array{action:string,text?:string,query?:string,max_price?:float|null}
	 */
	private function continue_or_search( Sales_State $state ): array {
		$question = $this->next_question( $state );

		if ( '' !== $question ) {
			$state->set_pending_question( $question );

			return array(
				'action' => 'ask',
				'text'   => $question,
			);
		}

		$state->set_pending_question( '' );

		return array(
			'action'    => 'search',
			'query'     => $state->search_query_from_guided(),
			'max_price' => $state->get_budget_max(),
		);
	}

	/**
	 * Next unanswered playbook question that is still needed.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state State.
	 * @return string
	 */
	private function next_question( Sales_State $state ): string {
		foreach ( $state->get_guided_questions() as $question ) {
			if ( $state->has_guided_answer( $question ) ) {
				continue;
			}

			if ( $this->is_budget_question( $question ) && $state->has_budget() ) {
				$state->record_guided_answer( $question, 'budget already given' );
				continue;
			}

			return $question;
		}

		return '';
	}

	/**
	 * Matches a playbook from shopper text.
	 *
	 * @since 1.0.14
	 *
	 * @param string $message Message.
	 * @return array{name:string,keywords:string[],questions:string[]}|null
	 */
	private function match_playbook( string $message ): ?array {
		$normalized = $this->normalize( $message );

		foreach ( $this->playbooks() as $book ) {
			foreach ( $book['keywords'] as $keyword ) {
				if ( '' !== $keyword && preg_match( '/\b' . preg_quote( $keyword, '/' ) . '\b/u', $normalized ) ) {
					return $book;
				}
			}
		}

		return null;
	}

	/**
	 * Whether the shopper started a guided need rather than naming one product.
	 *
	 * A bare product name such as "Polo" stays a normal catalog search.
	 *
	 * @since 1.0.14
	 *
	 * @param string $message Message.
	 * @return bool
	 */
	private function looks_like_need( string $message ): bool {
		$normalized = $this->normalize( $message );

		return (bool) preg_match( '/\b(?:i need|i want|looking for|help me find|something for|recommend|what should i)\b/', $normalized );
	}

	/**
	 * Whether a pending guided chat should be abandoned for a new product search.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state   State.
	 * @param string      $message Message.
	 * @return bool
	 */
	private function is_new_search( Sales_State $state, string $message ): bool {
		if ( $this->looks_like_need( $message ) || null !== $this->match_playbook( $message ) ) {
			$need = $this->normalize( $state->get_guided_need() );
			$text = $this->normalize( $message );

			return '' !== $need && ! str_contains( $text, $need ) && $this->looks_like_need( $message );
		}

		$question = $state->get_pending_question();

		if ( $this->is_budget_question( $question ) ) {
			$criteria = $this->extractor->extract( $message );

			return null === $criteria->max_price && ! preg_match( '/\d/', $message ) && ! $this->is_budget_waiver( $message );
		}

		if ( $this->is_size_question( $question ) ) {
			return ! preg_match( '/\b(?:size\s*)?(xxs|xs|s|m|l|xl|xxl|small|medium|large|\d{2})\b/i', $message )
				&& 3 < str_word_count( $message );
		}

		return 8 < str_word_count( $message ) && null !== $this->match_playbook( $message );
	}

	/**
	 * Pulls a short catalog need from the opening message.
	 *
	 * @since 1.0.14
	 *
	 * @param string                                                      $message  Message.
	 * @param array{name:string,keywords:string[],questions:string[]} $playbook Playbook.
	 * @return string
	 */
	private function need_from_message( string $message, array $playbook ): string {
		$normalized = $this->normalize( $message );

		foreach ( $playbook['keywords'] as $keyword ) {
			if ( '' !== $keyword && preg_match( '/\b' . preg_quote( $keyword, '/' ) . '\b/u', $normalized ) ) {
				return $keyword;
			}
		}

		$criteria = $this->extractor->extract( $message );

		if ( '' !== $criteria->query ) {
			return substr( $criteria->query, 0, 80 );
		}

		return substr( sanitize_text_field( $message ), 0, 80 );
	}

	/**
	 * Stores budget or size facts from an answer.
	 *
	 * @since 1.0.14
	 *
	 * @param Sales_State $state   State.
	 * @param string      $message Message.
	 * @return void
	 */
	private function absorb_constraints( Sales_State $state, string $message ): void {
		$state->absorb_message( $message, $this->extractor );

		if ( preg_match( '/\b(?:size\s*)?(xxs|xs|s|m|l|xl|xxl|small|medium|large)\b/i', $message, $match ) ) {
			$state->set_guided_size( strtolower( $match[1] ) );
		}
	}

	/**
	 * Whether a question is asking for budget.
	 *
	 * @since 1.0.14
	 *
	 * @param string $question Question.
	 * @return bool
	 */
	private function is_budget_question( string $question ): bool {
		return (bool) preg_match( '/\b(?:budget|price|cost|spend)\b/i', $question );
	}

	/**
	 * Whether a question is asking for size.
	 *
	 * @since 1.0.14
	 *
	 * @param string $question Question.
	 * @return bool
	 */
	private function is_size_question( string $question ): bool {
		return (bool) preg_match( '/\bsize\b/i', $question );
	}

	/**
	 * Whether the shopper waived a budget.
	 *
	 * @since 1.0.14
	 *
	 * @param string $message Message.
	 * @return bool
	 */
	private function is_budget_waiver( string $message ): bool {
		return (bool) preg_match( '/\b(?:any|no limit|doesn\'t matter|does not matter|not a problem)\b/i', $message );
	}

	/**
	 * Sanitizes keyword lists.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value Keywords.
	 * @return string[]
	 */
	private function sanitize_keywords( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\s*,\s*/', $value ) ?: array();
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $keyword ) {
			$keyword = strtolower( substr( sanitize_text_field( (string) $keyword ), 0, 40 ) );

			if ( '' !== $keyword && ! in_array( $keyword, $out, true ) ) {
				$out[] = $keyword;
			}
		}

		return $out;
	}

	/**
	 * Sanitizes question lists.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value Questions.
	 * @return string[]
	 */
	private function sanitize_questions( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\r\n|\r|\n/', $value ) ?: array();
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $question ) {
			$question = substr( sanitize_text_field( (string) $question ), 0, 160 );

			if ( '' !== $question && ! in_array( $question, $out, true ) ) {
				$out[] = $question;
			}

			if ( count( $out ) >= self::MAX_QUESTIONS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Parses the admin textarea.
	 *
	 * @since 1.0.14
	 *
	 * @param string $text Textarea.
	 * @return array<int,array{name:string,keywords:string,questions:string[]}>
	 */
	private function playbooks_from_text( string $text ): array {
		$blocks = preg_split( '/\n\s*\n/', str_replace( "\r\n", "\n", $text ) ) ?: array();
		$out    = array();

		foreach ( $blocks as $block ) {
			$lines = array_values(
				array_filter(
					array_map( 'trim', explode( "\n", (string) $block ) ),
					static fn( string $line ): bool => '' !== $line
				)
			);

			if ( count( $lines ) < 3 ) {
				continue;
			}

			$name = ltrim( $lines[0], "# \t" );
			$keywords = '';
			$questions = array();

			foreach ( array_slice( $lines, 1 ) as $line ) {
				if ( preg_match( '/^keywords\s*:\s*(.+)$/i', $line, $match ) ) {
					$keywords = $match[1];
					continue;
				}

				$questions[] = $line;
			}

			$out[] = array(
				'name'      => $name,
				'keywords'  => $keywords,
				'questions' => $questions,
			);
		}

		return $out;
	}

	/**
	 * Formats playbooks for the admin textarea.
	 *
	 * @since 1.0.14
	 *
	 * @param array<int,array{name:string,keywords:string[],questions:string[]}> $books Playbooks.
	 * @return string
	 */
	private function playbooks_to_text( array $books ): string {
		$blocks = array();

		foreach ( $books as $book ) {
			$blocks[] = '# ' . $book['name'] . "\nkeywords: " . implode( ', ', $book['keywords'] ) . "\n" . implode( "\n", $book['questions'] );
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * Lowercases text for matching.
	 *
	 * @since 1.0.14
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function normalize( string $text ): string {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );

		return trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
	}
}
