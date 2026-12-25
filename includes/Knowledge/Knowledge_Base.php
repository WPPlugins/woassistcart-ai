<?php
/**
 * Merchant knowledge base: extra pages and saved notes.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Knowledge;

use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Answers size-chart, care, assembly, and manual questions from approved sources only.
 *
 * @since 1.0.10
 */
final class Knowledge_Base {

	public const MAX_PAGES = 12;
	public const MAX_NOTES = 20;

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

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
	 * @param Settings          $settings  Settings.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Settings $settings, Content_Sanitizer $sanitizer ) {
		$this->settings  = $settings;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Whether knowledge-base answers are switched on.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'knowledge_base_enabled', true )
			&& $this->settings->is_tool_enabled( 'answer_from_knowledge_base' );
	}

	/**
	 * Whether the merchant has added any source.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function has_sources(): bool {
		return array() !== $this->page_ids() || array() !== $this->notes();
	}

	/**
	 * Approved extra page IDs.
	 *
	 * @since 1.0.10
	 *
	 * @return int[]
	 */
	public function page_ids(): array {
		return $this->sanitize_ids( $this->settings->get( 'knowledge_page_ids', array() ) );
	}

	/**
	 * Saved notes.
	 *
	 * @since 1.0.10
	 *
	 * @return array<int,array{title:string,body:string}>
	 */
	public function notes(): array {
		return $this->sanitize_notes( $this->settings->get( 'knowledge_notes', array() ) );
	}

	/**
	 * Finds the closest approved passages for a shopper question.
	 *
	 * @since 1.0.10
	 *
	 * @param string $question Shopper question.
	 * @param int    $limit    Maximum passages.
	 * @return array<int,array{id:string,title:string,url:string,excerpt:string,kind:string}>
	 */
	public function search( string $question, int $limit = 2 ): array {
		if ( ! $this->is_enabled() ) {
			return array();
		}

		$docs   = $this->load_docs();
		$tokens = $this->tokens( $question );
		$scored = array();

		foreach ( $docs as $doc ) {
			$score = $this->score( $doc, $tokens );

			if ( $score <= 0 ) {
				continue;
			}

			$doc['score'] = $score;
			$scored[]     = $doc;
		}

		if ( array() === $scored ) {
			return array();
		}

		usort(
			$scored,
			static fn( array $left, array $right ): int => (int) $right['score'] <=> (int) $left['score']
		);

		$out = array();

		foreach ( array_slice( $scored, 0, max( 1, min( 3, $limit ) ) ) as $doc ) {
			$out[] = array(
				'id'      => (string) $doc['id'],
				'title'   => (string) $doc['title'],
				'url'     => (string) $doc['url'],
				'excerpt' => $this->excerpt( (string) $doc['content'], $tokens ),
				'kind'    => (string) $doc['kind'],
			);
		}

		return $out;
	}

	/**
	 * Keeps only published page IDs, capped.
	 *
	 * @since 1.0.10
	 *
	 * @param mixed $value Raw IDs.
	 * @return int[]
	 */
	public function sanitize_ids( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array();

		foreach ( $value as $id ) {
			$id = absint( $id );

			if ( $id < 1 || in_array( $id, $ids, true ) ) {
				continue;
			}

			if ( function_exists( 'get_post' ) ) {
				$post = get_post( $id );

				if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
					continue;
				}
			}

			$ids[] = $id;

			if ( count( $ids ) >= self::MAX_PAGES ) {
				break;
			}
		}

		return $ids;
	}

	/**
	 * Sanitizes saved notes.
	 *
	 * @since 1.0.10
	 *
	 * @param mixed $value Raw notes.
	 * @return array<int,array{title:string,body:string}>
	 */
	public function sanitize_notes( $value ): array {
		if ( is_string( $value ) ) {
			$value = $this->notes_from_text( $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$title = $this->sanitizer->sanitize( isset( $row['title'] ) ? (string) $row['title'] : '', 80 );
			$body  = $this->sanitizer->sanitize( isset( $row['body'] ) ? (string) $row['body'] : '', 2000 );

			if ( '' === $title || '' === $body ) {
				continue;
			}

			$out[] = array(
				'title' => $title,
				'body'  => $body,
			);

			if ( count( $out ) >= self::MAX_NOTES ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Parses the admin textarea into notes.
	 *
	 * @since 1.0.10
	 *
	 * @param string $text Raw textarea.
	 * @return array<int,array{title:string,body:string}>
	 */
	public function notes_from_text( string $text ): array {
		$blocks = preg_split( "/\n\s*\n/", str_replace( "\r\n", "\n", $text ) );
		$blocks = is_array( $blocks ) ? $blocks : array();
		$out    = array();

		foreach ( $blocks as $block ) {
			$lines = preg_split( "/\n/", trim( (string) $block ) );
			$lines = is_array( $lines ) ? $lines : array();

			if ( array() === $lines ) {
				continue;
			}

			$title = trim( (string) array_shift( $lines ) );
			$body  = trim( implode( "\n", $lines ) );

			if ( '' === $title || '' === $body ) {
				continue;
			}

			$out[] = array(
				'title' => $title,
				'body'  => $body,
			);
		}

		return $out;
	}

	/**
	 * Textarea form of saved notes.
	 *
	 * @since 1.0.10
	 *
	 * @return string
	 */
	public function notes_to_text(): string {
		$chunks = array();

		foreach ( $this->notes() as $note ) {
			$chunks[] = $note['title'] . "\n" . $note['body'];
		}

		return implode( "\n\n", $chunks );
	}

	/**
	 * Loads approved pages and notes.
	 *
	 * @since 1.0.10
	 *
	 * @return array<int,array{id:string,title:string,url:string,content:string,kind:string,score:int}>
	 */
	private function load_docs(): array {
		$out = array();

		foreach ( $this->page_ids() as $id ) {
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
				continue;
			}

			$content = $this->sanitizer->sanitize( (string) $post->post_content, 4000 );

			if ( '' === $content ) {
				continue;
			}

			$out[] = array(
				'id'      => 'P:' . $id,
				'title'   => $this->sanitizer->sanitize( (string) $post->post_title, 120 ),
				'url'     => (string) get_permalink( $post ),
				'content' => $content,
				'kind'    => 'page',
				'score'   => 0,
			);
		}

		foreach ( $this->notes() as $index => $note ) {
			$out[] = array(
				'id'      => 'N:' . $index,
				'title'   => $note['title'],
				'url'     => '',
				'content' => $note['body'],
				'kind'    => 'note',
				'score'   => 0,
			);
		}

		return $out;
	}

	/**
	 * Keyword overlap score.
	 *
	 * @since 1.0.10
	 *
	 * @param array{title:string,content:string} $doc    Document.
	 * @param string[]                           $tokens Query tokens.
	 * @return int
	 */
	private function score( array $doc, array $tokens ): int {
		$haystack = mb_strtolower( $doc['title'] . ' ' . $doc['content'], 'UTF-8' );
		$score    = 0;

		foreach ( $tokens as $token ) {
			if ( str_contains( $haystack, $token ) ) {
				$score += str_contains( mb_strtolower( $doc['title'], 'UTF-8' ), $token ) ? 4 : 2;
			}
		}

		return $score;
	}

	/**
	 * Query tokens worth matching.
	 *
	 * @since 1.0.10
	 *
	 * @param string $question Question.
	 * @return string[]
	 */
	private function tokens( string $question ): array {
		$question = mb_strtolower( $this->sanitizer->sanitize( $question, 400 ), 'UTF-8' );
		$parts    = preg_split( '/[^\p{L}\p{N}]+/u', $question );
		$parts    = is_array( $parts ) ? $parts : array();
		$stop     = array( 'the', 'and', 'for', 'you', 'your', 'what', 'when', 'how', 'can', 'does', 'do', 'is', 'are', 'a', 'an', 'to', 'of', 'in', 'on', 'my', 'me', 'please', 'about' );
		$out      = array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part );

			if ( mb_strlen( $part ) < 3 || in_array( $part, $stop, true ) || in_array( $part, $out, true ) ) {
				continue;
			}

			$out[] = $part;
		}

		return $out;
	}

	/**
	 * Short passage around the first matching token.
	 *
	 * @since 1.0.10
	 *
	 * @param string   $content Page text.
	 * @param string[] $tokens  Query tokens.
	 * @return string
	 */
	private function excerpt( string $content, array $tokens ): string {
		$at = 0;

		foreach ( $tokens as $token ) {
			$found = mb_stripos( $content, $token, 0, 'UTF-8' );

			if ( false !== $found ) {
				$at = max( 0, $found - 80 );
				break;
			}
		}

		$slice = trim( mb_substr( $content, $at, 420 ) );

		if ( $at > 0 ) {
			$slice = '…' . $slice;
		}

		if ( mb_strlen( $content ) > $at + 420 ) {
			$slice .= '…';
		}

		return $slice;
	}
}
