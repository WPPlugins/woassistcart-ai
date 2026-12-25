<?php
/**
 * Heuristic shopper-language detection.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Detects language from the shopper message without an extra AI request.
 *
 * Script blocks (Arabic, Bengali, Hindi, Chinese, Japanese) are treated as
 * strong signals. Latin languages use distinctive characters plus compact word lists.
 *
 * @since 0.16.0
 */
final class Language_Detector {

	/**
	 * Minimum scored letters before a Latin guess is trusted as a switch.
	 *
	 * @since 0.16.0
	 * @var int
	 */
	private const STRONG_LETTERS = 12;

	/**
	 * Detects a supported language, or empty when the signal is too weak.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Shopper text.
	 * @return string
	 */
	public function detect( string $text ): string {
		$result = $this->inspect( $text );

		return $result['code'];
	}

	/**
	 * Whether the detection is strong enough to override a remembered language.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Shopper text.
	 * @return bool
	 */
	public function is_strong( string $text ): bool {
		$result = $this->inspect( $text );

		return $result['strong'];
	}

	/**
	 * Inspects text and returns a code plus confidence flag.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Shopper text.
	 * @return array{code:string,strong:bool}
	 */
	public function inspect( string $text ): array {
		$text = $this->prepare( $text );

		if ( '' === $text ) {
			return array(
				'code'   => '',
				'strong' => false,
			);
		}

		$script = $this->script_language( $text );

		if ( '' !== $script ) {
			return array(
				'code'   => $script,
				'strong' => true,
			);
		}

		$latin = $this->latin_language( $text );

		return array(
			'code'   => $latin['code'],
			'strong' => $latin['strong'],
		);
	}

	/**
	 * Strips URLs and collapses whitespace so SKUs and links do not dominate.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function prepare( string $text ): string {
		$text = preg_replace( '~https?://\S+~u', ' ', $text ) ?? $text;
		$text = preg_replace( '~\S+@\S+~u', ' ', $text ) ?? $text;
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;

		return trim( $text );
	}

	/**
	 * Maps a dominant non-Latin script onto a supported code.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Prepared text.
	 * @return string
	 */
	private function script_language( string $text ): string {
		$scores = array(
			'ar' => $this->count_script( $text, '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u' ),
			'bn' => $this->count_script( $text, '/[\x{0980}-\x{09FF}]/u' ),
			'hi' => $this->count_script( $text, '/[\x{0900}-\x{097F}]/u' ),
			'ja' => $this->count_script( $text, '/[\x{3040}-\x{30FF}\x{31F0}-\x{31FF}]/u' ),
			'zh' => $this->count_script( $text, '/[\x{4E00}-\x{9FFF}]/u' ),
		);

		if ( $scores['ja'] > 0 ) {
			$scores['ja'] += $scores['zh'];
			$scores['zh']  = 0;
		}

		arsort( $scores );
		$code  = (string) array_key_first( $scores );
		$best  = (int) ( $scores[ $code ] ?? 0 );

		return $best > 0 ? $code : '';
	}

	/**
	 * Scores Latin-script languages.
	 *
	 * @since 0.16.0
	 *
	 * @param string $text Prepared text.
	 * @return array{code:string,strong:bool}
	 */
	private function latin_language( string $text ): array {
		$letters = $this->count_script( $text, '/\p{L}/u' );

		if ( $letters < 3 ) {
			return array(
				'code'   => '',
				'strong' => false,
			);
		}

		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$words = preg_split( '/[^\p{L}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY );
		$words = is_array( $words ) ? $words : array();

		$scores = array(
			'es' => $this->score_es( $lower, $words ),
			'fr' => $this->score_fr( $lower, $words ),
			'de' => $this->score_de( $lower, $words ),
			'it' => $this->score_it( $lower, $words ),
			'pt' => $this->score_pt( $lower, $words ),
			'en' => $this->score_en( $lower, $words ),
		);

		arsort( $scores );
		$keys   = array_keys( $scores );
		$top    = (string) ( $keys[0] ?? '' );
		$best   = $scores[ $top ] ?? 0;
		$second = (int) ( array_values( $scores )[1] ?? 0 );

		if ( $best < 2 ) {
			return array(
				'code'   => '',
				'strong' => false,
			);
		}

		$strong = $best >= 4 && $best >= $second + 2 && $letters >= self::STRONG_LETTERS;

		return array(
			'code'   => $top,
			'strong' => $strong,
		);
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_es( string $text, array $words ): int {
		$score = $this->hits( $words, array( 'el', 'la', 'los', 'las', 'una', 'unos', 'que', 'por', 'para', 'con', 'necesito', 'busco', 'quiero', 'zapatos', 'pedido', 'carrito', 'añade', 'anade' ) );
		$score += substr_count( $text, 'ñ' ) * 3;
		$score += (int) ( false !== strpos( $text, '¿' ) || false !== strpos( $text, '¡' ) ) * 3;

		return $score;
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_fr( string $text, array $words ): int {
		$score = $this->hits( $words, array( 'je', 'vous', 'nous', 'les', 'des', 'une', 'pour', 'avec', 'besoin', 'cherche', 'ajoutez', 'panier', 'commande' ) );
		$score += substr_count( $text, 'ç' ) * 2;
		$score += (int) ( false !== strpos( $text, 'œ' ) || false !== strpos( $text, 'æ' ) ) * 3;
		$score += $this->count_chars( $text, array( 'à', 'è', 'ê', 'ë', 'ù', 'û', 'ô' ) );

		return $score;
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_de( string $text, array $words ): int {
		$score = $this->hits( $words, array( 'ich', 'und', 'der', 'die', 'das', 'nicht', 'eine', 'einen', 'bitte', 'suche', 'warenkorb', 'bestellung' ) );
		$score += substr_count( $text, 'ß' ) * 4;
		$score += $this->count_chars( $text, array( 'ä', 'ö', 'ü' ) ) * 2;

		return $score;
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_it( string $text, array $words ): int {
		unset( $text );

		return $this->hits( $words, array( 'il', 'lo', 'gli', 'che', 'per', 'con', 'sono', 'cerco', 'voglio', 'bisogno', 'ordine', 'carrello', 'aggiungi', 'prodotto' ) );
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_pt( string $text, array $words ): int {
		$score = $this->hits( $words, array( 'não', 'nao', 'você', 'voce', 'uma', 'para', 'com', 'preciso', 'procuro', 'quero', 'pedido', 'carrinho', 'obrigado', 'produto' ) );
		$score += substr_count( $text, 'ã' ) * 2;
		$score += substr_count( $text, 'õ' ) * 3;

		return $score;
	}

	/**
	 * @param string $text  Lowercased text.
	 * @param string[] $words Words.
	 * @return int
	 */
	private function score_en( string $text, array $words ): int {
		unset( $text );

		return $this->hits( $words, array( 'the', 'and', 'for', 'with', 'need', 'looking', 'show', 'please', 'order', 'cart', 'add', 'shoes', 'under', 'within' ) );
	}

	/**
	 * @param string[] $words Haystack.
	 * @param string[] $needles Distinctive words.
	 * @return int
	 */
	private function hits( array $words, array $needles ): int {
		if ( array() === $words ) {
			return 0;
		}

		$index = array_fill_keys( $words, true );
		$score = 0;

		foreach ( $needles as $word ) {
			if ( isset( $index[ $word ] ) ) {
				++$score;
			}
		}

		return $score;
	}

	/**
	 * @param string   $text  Haystack.
	 * @param string[] $chars Characters.
	 * @return int
	 */
	private function count_chars( string $text, array $chars ): int {
		$count = 0;

		foreach ( $chars as $char ) {
			$count += substr_count( $text, $char );
		}

		return $count;
	}

	/**
	 * @param string $text  Haystack.
	 * @param string $regex Unicode character class.
	 * @return int
	 */
	private function count_script( string $text, string $regex ): int {
		$count = preg_match_all( $regex, $text );

		return is_int( $count ) ? $count : 0;
	}
}
