<?php
/**
 * Merchant-configurable fallback copy when AI cannot reply.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Static fallback messages keyed by the existing Multilingual AI allow-list.
 *
 * Built-in defaults are used until a merchant saves an override. Empty or
 * reset values restore the default. This is not an AI, detector, or search layer.
 *
 * @since 0.16.1
 */
final class Fallback_Messages {

	public const KEY_WELCOME              = 'welcome';
	public const KEY_AI_UNAVAILABLE       = 'ai_unavailable';
	public const KEY_SEARCH_EXAMPLES_HINT = 'search_examples_hint';
	public const KEY_NO_PRODUCTS          = 'no_products';
	public const KEY_ERROR                = 'error';

	public const MAX_LENGTH = 400;

	/**
	 * Settings, when overrides are stored on the main option.
	 *
	 * @since 0.16.1
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Explicit overrides for tests. Null means read from settings.
	 *
	 * @since 0.16.1
	 * @var array<string,array<string,string>>|null
	 */
	private ?array $overrides;

	/**
	 * Constructor.
	 *
	 * @since 0.16.1
	 *
	 * @param Settings|null                            $settings  Settings.
	 * @param array<string,array<string,string>>|null $overrides Optional overrides.
	 */
	public function __construct( ?Settings $settings = null, ?array $overrides = null ) {
		$this->settings  = $settings;
		$this->overrides = null === $overrides ? null : self::sanitize_overrides( $overrides );
	}

	/**
	 * Allow-listed message identifiers.
	 *
	 * @since 0.16.1
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array(
			self::KEY_WELCOME,
			self::KEY_AI_UNAVAILABLE,
			self::KEY_SEARCH_EXAMPLES_HINT,
			self::KEY_NO_PRODUCTS,
			self::KEY_ERROR,
		);
	}

	/**
	 * Whether a value is a supported message identifier.
	 *
	 * @since 0.16.1
	 *
	 * @param string $key Candidate.
	 * @return bool
	 */
	public static function is_key( string $key ): bool {
		return in_array( $key, self::keys(), true );
	}

	/**
	 * Built-in defaults for every supported response language.
	 *
	 * Runtime AI language, not WordPress admin UI translation.
	 *
	 * @since 0.16.1
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function defaults(): array {
		return array(
			'en' => array(
				self::KEY_WELCOME              => 'Hi! How can I help you find the right product?',
				self::KEY_AI_UNAVAILABLE       => 'No AI API is connected. AI replies are unavailable until an API is connected.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'You can still find products by describing what you\'re looking for. Try something like:',
				self::KEY_NO_PRODUCTS          => 'Sorry, I couldn\'t find any matching products.',
				self::KEY_ERROR                => 'Something went wrong. Please try again.',
			),
			'es' => array(
				self::KEY_WELCOME              => '¡Hola! ¿Cómo puedo ayudarte a encontrar el producto adecuado?',
				self::KEY_AI_UNAVAILABLE       => 'No hay ninguna API de IA conectada. Las respuestas de IA no están disponibles hasta que se conecte una API.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'Aún puedes encontrar productos describiendo lo que buscas. Prueba algo como:',
				self::KEY_NO_PRODUCTS          => 'Lo siento, no encontré productos coincidentes.',
				self::KEY_ERROR                => 'Algo salió mal. Inténtalo de nuevo.',
			),
			'fr' => array(
				self::KEY_WELCOME              => 'Bonjour ! Comment puis-je vous aider à trouver le bon produit ?',
				self::KEY_AI_UNAVAILABLE       => 'Aucune API d’IA n’est connectée. Les réponses IA restent indisponibles tant qu’une API n’est pas connectée.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'Vous pouvez toujours trouver des produits en décrivant ce que vous cherchez. Essayez par exemple :',
				self::KEY_NO_PRODUCTS          => 'Désolé, je n’ai trouvé aucun produit correspondant.',
				self::KEY_ERROR                => 'Une erreur s’est produite. Veuillez réessayer.',
			),
			'de' => array(
				self::KEY_WELCOME              => 'Hallo! Wie kann ich Ihnen helfen, das richtige Produkt zu finden?',
				self::KEY_AI_UNAVAILABLE       => 'Es ist keine KI-API verbunden. KI-Antworten sind nicht verfügbar, bis eine API verbunden ist.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'Sie können weiterhin Produkte finden, indem Sie beschreiben, wonach Sie suchen. Probieren Sie zum Beispiel:',
				self::KEY_NO_PRODUCTS          => 'Leider konnte ich keine passenden Produkte finden.',
				self::KEY_ERROR                => 'Etwas ist schiefgelaufen. Bitte versuchen Sie es erneut.',
			),
			'ar' => array(
				self::KEY_WELCOME              => 'مرحبًا! كيف يمكنني مساعدتك في العثور على المنتج المناسب؟',
				self::KEY_AI_UNAVAILABLE       => 'لا توجد واجهة API للذكاء الاصطناعي متصلة. ردود الذكاء الاصطناعي غير متاحة حتى يتم توصيل واجهة API.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'لا يزال بإمكانك العثور على المنتجات بوصف ما تبحث عنه. جرّب شيئًا مثل:',
				self::KEY_NO_PRODUCTS          => 'عذرًا، لم أجد أي منتجات مطابقة.',
				self::KEY_ERROR                => 'حدث خطأ ما. يُرجى المحاولة مرة أخرى.',
			),
			'it' => array(
				self::KEY_WELCOME              => 'Ciao! Come posso aiutarti a trovare il prodotto giusto?',
				self::KEY_AI_UNAVAILABLE       => 'Nessuna API IA è collegata. Le risposte IA non sono disponibili finché non viene collegata un’API.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'Puoi comunque trovare prodotti descrivendo cosa cerchi. Prova ad esempio:',
				self::KEY_NO_PRODUCTS          => 'Mi dispiace, non ho trovato prodotti corrispondenti.',
				self::KEY_ERROR                => 'Qualcosa è andato storto. Riprova.',
			),
			'pt' => array(
				self::KEY_WELCOME              => 'Olá! Como posso ajudar você a encontrar o produto certo?',
				self::KEY_AI_UNAVAILABLE       => 'Nenhuma API de IA está conectada. As respostas de IA ficam indisponíveis até uma API ser conectada.',
				self::KEY_SEARCH_EXAMPLES_HINT => 'Você ainda pode encontrar produtos descrevendo o que procura. Tente algo como:',
				self::KEY_NO_PRODUCTS          => 'Desculpe, não encontrei produtos correspondentes.',
				self::KEY_ERROR                => 'Algo deu errado. Tente novamente.',
			),
			'bn' => array(
				self::KEY_WELCOME              => 'হ্যালো! সঠিক পণ্য খুঁজে পেতে আমি কীভাবে সাহায্য করতে পারি?',
				self::KEY_AI_UNAVAILABLE       => 'কোনো AI API যুক্ত নেই। API যুক্ত না হওয়া পর্যন্ত AI উত্তর পাওয়া যাবে না।',
				self::KEY_SEARCH_EXAMPLES_HINT => 'আপনি যা খুঁজছেন তা লিখে এখনও পণ্য খুঁজে পেতে পারেন। যেমন:',
				self::KEY_NO_PRODUCTS          => 'দুঃখিত, মিল আছে এমন কোনো পণ্য পাইনি।',
				self::KEY_ERROR                => 'কিছু একটা ভুল হয়েছে। আবার চেষ্টা করুন।',
			),
			'hi' => array(
				self::KEY_WELCOME              => 'नमस्ते! सही उत्पाद खोजने में मैं कैसे मदद कर सकता हूँ?',
				self::KEY_AI_UNAVAILABLE       => 'कोई AI API जुड़ी नहीं है। API जुड़ने तक AI उत्तर उपलब्ध नहीं हैं।',
				self::KEY_SEARCH_EXAMPLES_HINT => 'आप जो खोज रहे हैं उसका वर्णन करके अभी भी उत्पाद पा सकते हैं। उदाहरण:',
				self::KEY_NO_PRODUCTS          => 'क्षमा करें, कोई मेल खाता उत्पाद नहीं मिला।',
				self::KEY_ERROR                => 'कुछ गलत हो गया। कृपया फिर कोशिश करें।',
			),
			'zh' => array(
				self::KEY_WELCOME              => '你好！我可以怎样帮你找到合适的商品？',
				self::KEY_AI_UNAVAILABLE       => '尚未连接 AI API。连接 API 之前无法提供 AI 回复。',
				self::KEY_SEARCH_EXAMPLES_HINT => '你仍可以通过描述需求来查找商品。例如：',
				self::KEY_NO_PRODUCTS          => '抱歉，没有找到匹配的商品。',
				self::KEY_ERROR                => '出错了，请再试一次。',
			),
			'ja' => array(
				self::KEY_WELCOME              => 'こんにちは。ぴったりの商品探しをお手伝いします。',
				self::KEY_AI_UNAVAILABLE       => 'AI API が接続されていません。API を接続するまで AI の返答は利用できません。',
				self::KEY_SEARCH_EXAMPLES_HINT => '探している内容を書けば、商品を見つけられます。例:',
				self::KEY_NO_PRODUCTS          => '一致する商品は見つかりませんでした。',
				self::KEY_ERROR                => '問題が発生しました。もう一度お試しください。',
			),
		);
	}

	/**
	 * Built-in default for one language and message type.
	 *
	 * @since 0.16.1
	 *
	 * @param string $code Language code.
	 * @param string $key  Message identifier.
	 * @return string
	 */
	public static function default_for( string $code, string $key ): string {
		$code = Language_Catalog::sanitize_code( $code );
		$code = '' !== $code ? $code : Language_Catalog::DEFAULT_CODE;
		$key  = self::is_key( $key ) ? $key : self::KEY_ERROR;
		$all  = self::defaults();

		if ( isset( $all[ $code ][ $key ] ) && is_string( $all[ $code ][ $key ] ) && '' !== $all[ $code ][ $key ] ) {
			return $all[ $code ][ $key ];
		}

		return $all[ Language_Catalog::DEFAULT_CODE ][ $key ] ?? '';
	}

	/**
	 * Sanitizes a merchant override tree. Equal-to-default values are dropped.
	 *
	 * @since 0.16.1
	 *
	 * @param mixed $raw Raw submitted or stored value.
	 * @return array<string,array<string,string>>
	 */
	public static function sanitize_overrides( mixed $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();

		foreach ( $raw as $code => $messages ) {
			$code = Language_Catalog::sanitize_code( (string) $code );

			if ( '' === $code || ! is_array( $messages ) ) {
				continue;
			}

			$row = array();

			foreach ( $messages as $key => $value ) {
				$key = sanitize_key( (string) $key );

				if ( ! self::is_key( $key ) ) {
					continue;
				}

				$text = self::clamp_message( is_string( $value ) ? $value : '' );

				if ( '' === $text || $text === self::default_for( $code, $key ) ) {
					continue;
				}

				$row[ $key ] = $text;
			}

			if ( array() !== $row ) {
				$clean[ $code ] = $row;
			}
		}

		return $clean;
	}

	/**
	 * Stored merchant overrides only.
	 *
	 * @since 0.16.1
	 *
	 * @return array<string,array<string,string>>
	 */
	public function overrides(): array {
		if ( null !== $this->overrides ) {
			return $this->overrides;
		}

		if ( ! $this->settings ) {
			return array();
		}

		$raw = $this->settings->get( 'ai_fallback_messages', array() );

		return self::sanitize_overrides( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Resolves one fallback message for an already-resolved language code.
	 *
	 * @since 0.16.1
	 *
	 * @param string $code Allow-listed language, or empty for English.
	 * @param string $key  Message identifier.
	 * @return string
	 */
	public function get( string $code, string $key ): string {
		$code = Language_Catalog::sanitize_code( $code );
		$code = '' !== $code ? $code : Language_Catalog::DEFAULT_CODE;
		$key  = self::is_key( $key ) ? $key : self::KEY_ERROR;

		$overrides = $this->overrides();

		if ( isset( $overrides[ $code ][ $key ] ) && is_string( $overrides[ $code ][ $key ] ) && '' !== $overrides[ $code ][ $key ] ) {
			return $overrides[ $code ][ $key ];
		}

		return self::default_for( $code, $key );
	}

	/**
	 * Resolved messages for one language.
	 *
	 * @since 0.16.1
	 *
	 * @param string $code Language code.
	 * @return array<string,string>
	 */
	public function for_language( string $code ): array {
		$out = array();

		foreach ( self::keys() as $key ) {
			$out[ $key ] = $this->get( $code, $key );
		}

		return $out;
	}

	/**
	 * Resolved map for the storefront widget. No secrets.
	 *
	 * @since 0.16.1
	 *
	 * @return array<string,array<string,string>>
	 */
	public function public_map(): array {
		$out = array();

		foreach ( Language_Catalog::codes() as $code ) {
			$out[ $code ] = $this->for_language( $code );
		}

		return $out;
	}

	/**
	 * Clamps and sanitizes one message body.
	 *
	 * @since 0.16.1
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function clamp_message( string $value ): string {
		$value = sanitize_textarea_field( $value );

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $value ) > self::MAX_LENGTH ) {
				$value = mb_substr( $value, 0, self::MAX_LENGTH );
			}

			return $value;
		}

		if ( strlen( $value ) > self::MAX_LENGTH ) {
			$value = substr( $value, 0, self::MAX_LENGTH );
		}

		return $value;
	}
}
