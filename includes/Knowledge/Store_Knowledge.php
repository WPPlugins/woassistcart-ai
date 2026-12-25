<?php
/**
 * Approved store policy and FAQ pages.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Knowledge;

use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads only the pages a merchant approved. Never crawls the rest of the site.
 *
 * @since 1.0.8
 */
final class Store_Knowledge {

	public const MAX_PAGES = 12;

	/**
	 * Settings.
	 *
	 * @since 1.0.8
	 * @var Settings
	 */
	private Settings $settings;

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
	 * @param Settings          $settings  Settings.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Settings $settings, Content_Sanitizer $sanitizer ) {
		$this->settings  = $settings;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Whether policy answers are switched on.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'policy_enabled', true )
			&& $this->settings->is_tool_enabled( 'answer_from_store_pages' );
	}

	/**
	 * Approved page IDs, policy pages first.
	 *
	 * @since 1.0.8
	 *
	 * @return int[]
	 */
	public function page_ids(): array {
		return $this->unique_ids(
			array_merge(
				$this->sanitize_ids( $this->settings->get( 'policy_page_ids', array() ) ),
				$this->sanitize_ids( $this->settings->get( 'faq_page_ids', array() ) )
			)
		);
	}

	/**
	 * Finds the closest approved passages for a shopper question.
	 *
	 * @since 1.0.8
	 *
	 * @param string $question Shopper question.
	 * @param int    $limit    Maximum pages.
	 * @return array<int,array{id:int,title:string,url:string,excerpt:string,kind:string}>
	 */
	public function search( string $question, int $limit = 2 ): array {
		if ( ! $this->is_enabled() ) {
			return array();
		}

		$pages = $this->load_pages();

		if ( array() === $pages ) {
			return array();
		}

		$tokens = $this->tokens( $question );
		$scored = array();

		foreach ( $pages as $page ) {
			$score = $this->score( $page, $tokens, $question );

			if ( $score <= 0 ) {
				continue;
			}

			$page['score'] = $score;
			$scored[]      = $page;
		}

		if ( array() === $scored ) {
			$scored = $this->topic_fallback( $pages, $question );
		}

		if ( array() === $scored && 1 === count( $pages ) ) {
			$pages[0]['score'] = 1;
			$scored            = $pages;
		}

		usort(
			$scored,
			static fn( array $left, array $right ): int => (int) $right['score'] <=> (int) $left['score']
		);

		$out = array();

		foreach ( array_slice( $scored, 0, max( 1, min( 3, $limit ) ) ) as $page ) {
			$out[] = array(
				'id'      => (int) $page['id'],
				'title'   => (string) $page['title'],
				'url'     => (string) $page['url'],
				'excerpt' => $this->excerpt( (string) $page['content'], $tokens, $question ),
				'kind'    => (string) $page['kind'],
			);
		}

		return $out;
	}

	/**
	 * Published pages a merchant may approve.
	 *
	 * @since 1.0.8
	 *
	 * @return array<int,array{id:int,title:string}>
	 */
	public function selectable_pages(): array {
		if ( ! function_exists( 'get_pages' ) ) {
			return array();
		}

		$pages = get_pages(
			array(
				'sort_column' => 'post_title',
				'sort_order'  => 'ASC',
				'post_status' => 'publish',
				'number'      => 200,
			)
		);

		if ( ! is_array( $pages ) ) {
			return array();
		}

		$out = array();

		foreach ( $pages as $page ) {
			if ( ! $page instanceof \WP_Post ) {
				continue;
			}

			$out[] = array(
				'id'    => (int) $page->ID,
				'title' => $this->sanitizer->sanitize( (string) $page->post_title, 120 ),
			);
		}

		return $out;
	}

	/**
	 * Keeps only published page IDs, capped.
	 *
	 * @since 1.0.8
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
	 * Loads approved published pages.
	 *
	 * @since 1.0.8
	 *
	 * @return array<int,array{id:int,title:string,url:string,content:string,kind:string,score:int}>
	 */
	private function load_pages(): array {
		$policy = $this->sanitize_ids( $this->settings->get( 'policy_page_ids', array() ) );
		$faq    = $this->sanitize_ids( $this->settings->get( 'faq_page_ids', array() ) );
		$out    = array();

		foreach ( $this->unique_ids( array_merge( $policy, $faq ) ) as $id ) {
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
				continue;
			}

			$content = $this->sanitizer->sanitize( (string) $post->post_content, 4000 );

			if ( '' === $content ) {
				continue;
			}

			$out[] = array(
				'id'      => $id,
				'title'   => $this->sanitizer->sanitize( (string) $post->post_title, 120 ),
				'url'     => (string) get_permalink( $post ),
				'content' => $content,
				'kind'    => in_array( $id, $policy, true ) ? 'policy' : 'faq',
				'score'   => 0,
			);
		}

		return $out;
	}

	/**
	 * Keyword overlap score.
	 *
	 * @since 1.0.8
	 *
	 * @param array{title:string,content:string,kind:string} $page     Page.
	 * @param string[]                                       $tokens   Query tokens.
	 * @param string                                         $question Original question.
	 * @return int
	 */
	private function score( array $page, array $tokens, string $question ): int {
		$haystack = strtolower( $page['title'] . ' ' . $page['content'] );
		$score    = 0;

		foreach ( $tokens as $token ) {
			if ( str_contains( $haystack, $token ) ) {
				$score += str_contains( strtolower( $page['title'] ), $token ) ? 4 : 2;
			}
		}

		$topic = $this->topic( $question );

		if ( $this->title_matches_topic( (string) $page['title'], $topic ) ) {
			$score += 5;
		}

		return $score;
	}

	/**
	 * When keywords miss, use a page whose title matches the topic.
	 *
	 * @since 1.0.8
	 *
	 * @param array<int,array<string,mixed>> $pages    Pages.
	 * @param string                         $question Question.
	 * @return array<int,array<string,mixed>>
	 */
	private function topic_fallback( array $pages, string $question ): array {
		$topic = $this->topic( $question );

		if ( '' === $topic ) {
			return array();
		}

		$out = array();

		foreach ( $pages as $page ) {
			if ( $this->title_matches_topic( (string) $page['title'], $topic ) ) {
				$page['score'] = 3;
				$out[]         = $page;
			}
		}

		return $out;
	}

	/**
	 * Whether a page title matches a coarse topic, including ship/deliver aliases.
	 *
	 * @since 1.0.8
	 *
	 * @param string $title Page title.
	 * @param string $topic Topic stem.
	 * @return bool
	 */
	private function title_matches_topic( string $title, string $topic ): bool {
		if ( '' === $topic ) {
			return false;
		}

		$title   = mb_strtolower( $title, 'UTF-8' );
		$aliases = array(
			'ship'    => array( 'ship', 'deliver' ),
			'deliver' => array( 'deliver', 'ship' ),
		);
		$needles = $aliases[ $topic ] ?? array( $topic );

		foreach ( $needles as $needle ) {
			if ( str_contains( $title, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Short passage around the first matching token.
	 *
	 * @since 1.0.8
	 *
	 * @param string   $content  Page text.
	 * @param string[] $tokens   Query tokens.
	 * @param string   $question Original question.
	 * @return string
	 */
	private function excerpt( string $content, array $tokens, string $question = '' ): string {
		$needles = $tokens;
		$topic   = $this->topic( '' !== $question ? $question : implode( ' ', $tokens ) );

		if ( '' !== $topic ) {
			$needles[] = $topic;
		}

		$at = 0;

		foreach ( $needles as $token ) {
			$found = mb_stripos( $content, $token, 0, 'UTF-8' );

			if ( false !== $found ) {
				$at = max( 0, $found - 80 );
				break;
			}
		}

		if ( $at > 0 ) {
			$space = mb_strpos( $content, ' ', $at, 'UTF-8' );

			if ( false !== $space && $space < $at + 24 ) {
				$at = $space + 1;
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

	/**
	 * Query tokens worth matching.
	 *
	 * @since 1.0.8
	 *
	 * @param string $question Question.
	 * @return string[]
	 */
	private function tokens( string $question ): array {
		$question = strtolower( $this->sanitizer->sanitize( $question, 400 ) );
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
	 * Coarse topic word from the question.
	 *
	 * @since 1.0.8
	 *
	 * @param string $question Question.
	 * @return string
	 */
	private function topic( string $question ): string {
		$question = mb_strtolower( $question, 'UTF-8' );
		$map      = array(
			'ship'       => 'ship',
			'deliver'    => 'deliver',
			'return'     => 'return',
			'refund'     => 'refund',
			'exchange'   => 'exchange',
			'warrant'    => 'warrant',
			'payment'    => 'payment',
			'privacy'    => 'privacy',
			'faq'        => 'faq',
			'শিপিং'      => 'ship',
			'ডেলিভারি'   => 'deliver',
			'রিটার্ন'    => 'return',
			'ফেরত'      => 'return',
			'রিফান্ড'    => 'refund',
			'ওয়ারেন্টি' => 'warrant',
			'পেমেন্ট'    => 'payment',
		);

		foreach ( $map as $needle => $topic ) {
			if ( str_contains( $question, $needle ) ) {
				return $topic;
			}
		}

		return '';
	}

	/**
	 * Unique positive IDs.
	 *
	 * @since 1.0.8
	 *
	 * @param int[] $ids IDs.
	 * @return int[]
	 */
	private function unique_ids( array $ids ): array {
		$out = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}
}
