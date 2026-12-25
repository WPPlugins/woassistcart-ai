<?php
/**
 * Merchant-saved answers for questions the assistant could not answer.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Knowledge;

use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Stores approved question-and-answer pairs and matches later shopper questions.
 *
 * Answers come only from the store owner. Catalog search, orders, and policy
 * pages stay on their own paths.
 *
 * @since 1.0.18
 */
final class Saved_Answers {

	public const OPTION = 'woassistcart_ai_saved_answers';

	public const MAX_ITEMS = 50;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.18
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.18
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Saved pairs, newest first.
	 *
	 * @since 1.0.18
	 *
	 * @return array<int,array{id:string,question:string,answer:string,updated:int}>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id       = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
			$question = $this->sanitizer->sanitize( (string) ( $row['question'] ?? '' ), 240 );
			$answer   = $this->sanitizer->sanitize( (string) ( $row['answer'] ?? '' ), 2000 );

			if ( '' === $id || '' === $question || '' === $answer ) {
				continue;
			}

			$out[] = array(
				'id'       => $id,
				'question' => $question,
				'answer'   => $answer,
				'updated'  => isset( $row['updated'] ) ? (int) $row['updated'] : 0,
			);
		}

		return $out;
	}

	/**
	 * Finds a saved answer for a shopper message.
	 *
	 * @since 1.0.18
	 *
	 * @param string $message Shopper message.
	 * @return array{id:string,question:string,answer:string,updated:int}|null
	 */
	public function match( string $message ): ?array {
		$needle = $this->normalize( $message );

		if ( '' === $needle ) {
			return null;
		}

		$best       = null;
		$best_score = 0;

		foreach ( $this->all() as $row ) {
			$saved = $this->normalize( $row['question'] );

			if ( '' === $saved || ! $this->usable_question( $saved ) ) {
				continue;
			}

			$score = 0;

			if ( $needle === $saved ) {
				$score = 100;
			} elseif ( mb_strlen( $saved ) >= 16 && str_contains( $needle, $saved ) ) {
				$score = 80;
			}

			if ( $score > $best_score ) {
				$best       = $row;
				$best_score = $score;
			}
		}

		return $best;
	}

	/**
	 * Saves or updates one approved answer.
	 *
	 * @since 1.0.18
	 *
	 * @param string $question Shopper question.
	 * @param string $answer   Merchant answer.
	 * @return array{ok:bool,message:string}
	 */
	public function save( string $question, string $answer ): array {
		$question = $this->sanitizer->sanitize( $question, 240 );
		$answer   = $this->sanitizer->sanitize( $answer, 2000 );
		$normalized = $this->normalize( $question );

		if ( ! $this->usable_question( $normalized ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Enter the shopper question in a little more detail.', 'woassistcart-ai' ),
			);
		}

		if ( mb_strlen( $answer ) < 3 ) {
			return array(
				'ok'      => false,
				'message' => __( 'Enter the answer shoppers should see.', 'woassistcart-ai' ),
			);
		}

		$rows    = $this->all();
		$updated = false;

		foreach ( $rows as $index => $row ) {
			if ( $this->normalize( $row['question'] ) === $normalized ) {
				$rows[ $index ]['question'] = $question;
				$rows[ $index ]['answer']   = $answer;
				$rows[ $index ]['updated']  = time();
				$updated                    = true;
				$moved                      = $rows[ $index ];
				unset( $rows[ $index ] );
				array_unshift( $rows, $moved );
				$rows = array_values( $rows );
				break;
			}
		}

		if ( ! $updated ) {
			array_unshift(
				$rows,
				array(
					'id'       => substr( md5( $normalized . '|' . microtime( true ) ), 0, 12 ),
					'question' => $question,
					'answer'   => $answer,
					'updated'  => time(),
				)
			);
		}

		$rows = array_slice( $rows, 0, self::MAX_ITEMS );
		update_option( self::OPTION, $rows, false );

		return array(
			'ok'      => true,
			'message' => __( 'Saved answer stored. The assistant will use it the next time a shopper asks this.', 'woassistcart-ai' ),
		);
	}

	/**
	 * Deletes one saved answer.
	 *
	 * @since 1.0.18
	 *
	 * @param string $id Answer ID.
	 * @return bool
	 */
	public function delete( string $id ): bool {
		$id   = sanitize_key( $id );
		$rows = $this->all();
		$kept = array();
		$hit  = false;

		foreach ( $rows as $row ) {
			if ( $row['id'] === $id ) {
				$hit = true;
				continue;
			}

			$kept[] = $row;
		}

		if ( $hit ) {
			update_option( self::OPTION, $kept, false );
		}

		return $hit;
	}

	/**
	 * Lowercases and strips edge punctuation without breaking UTF-8.
	 *
	 * @since 1.0.18
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function normalize( string $text ): string {
		$text = mb_strtolower( $text );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
		$text = preg_replace( '/^[\s.,!?¿¡।]+|[\s.,!?¿¡।]+$/u', '', $text );

		return is_string( $text ) ? $text : '';
	}

	/**
	 * Whether a normalized question is specific enough to reuse.
	 *
	 * @since 1.0.18
	 *
	 * @param string $normalized Normalized question.
	 * @return bool
	 */
	private function usable_question( string $normalized ): bool {
		if ( mb_strlen( $normalized ) < 8 ) {
			return false;
		}

		return str_contains( $normalized, ' ' ) || mb_strlen( $normalized ) >= 12;
	}
}
