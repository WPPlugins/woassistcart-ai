<?php
/**
 * Allow-listed AI response languages.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Supported shopper-facing AI languages. WordPress admin i18n is a separate system.
 *
 * @since 0.16.0
 */
final class Language_Catalog {

	public const MODE_AUTO = 'auto';

	public const META_KEY = 'ai_language';

	public const DEFAULT_CODE = 'en';

	/**
	 * ISO 639-1 codes available in this package.
	 *
	 * @since 0.16.0
	 * @var string[]
	 */
	private const CODES = array( 'en', 'es', 'fr', 'de', 'it', 'pt', 'ar', 'bn', 'hi', 'zh', 'ja' );

	/**
	 * English names used in privileged system instructions. Never customer text.
	 *
	 * @since 0.16.0
	 * @var array<string,string>
	 */
	private const ENGLISH_NAMES = array(
		'en' => 'English',
		'es' => 'Spanish',
		'fr' => 'French',
		'de' => 'German',
		'it' => 'Italian',
		'pt' => 'Portuguese',
		'ar' => 'Arabic',
		'bn' => 'Bengali',
		'hi' => 'Hindi',
		'zh' => 'Chinese',
		'ja' => 'Japanese',
	);

	/**
	 * Right-to-left response languages.
	 *
	 * @since 0.16.0
	 * @var string[]
	 */
	private const RTL = array( 'ar' );

	/**
	 * Supported response codes.
	 *
	 * @since 0.16.0
	 *
	 * @return string[]
	 */
	public static function codes(): array {
		return self::CODES;
	}

	/**
	 * Whether a value is a supported response language.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code Candidate.
	 * @return bool
	 */
	public static function is_supported( string $code ): bool {
		return in_array( $code, self::CODES, true );
	}

	/**
	 * Whether the setting value is Auto Detect or a supported code.
	 *
	 * @since 0.16.0
	 *
	 * @param string $value Setting value.
	 * @return bool
	 */
	public static function is_setting( string $value ): bool {
		return self::MODE_AUTO === $value || self::is_supported( $value );
	}

	/**
	 * Whether the language is written right-to-left.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code Language code.
	 * @return bool
	 */
	public static function is_rtl( string $code ): bool {
		return in_array( $code, self::RTL, true );
	}

	/**
	 * `ltr` or `rtl` for a response language.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	public static function dir( string $code ): string {
		return self::is_rtl( $code ) ? 'rtl' : 'ltr';
	}

	/**
	 * Allow-listed English name for system prompts.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	public static function english_name( string $code ): string {
		return self::ENGLISH_NAMES[ $code ] ?? self::ENGLISH_NAMES[ self::DEFAULT_CODE ];
	}

	/**
	 * Translated admin label for a response language.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	public static function label( string $code ): string {
		$labels = array(
			'en' => __( 'English', 'woassistcart-ai' ),
			'es' => __( 'Spanish', 'woassistcart-ai' ),
			'fr' => __( 'French', 'woassistcart-ai' ),
			'de' => __( 'German', 'woassistcart-ai' ),
			'it' => __( 'Italian', 'woassistcart-ai' ),
			'pt' => __( 'Portuguese', 'woassistcart-ai' ),
			'ar' => __( 'Arabic', 'woassistcart-ai' ),
			'bn' => __( 'Bengali', 'woassistcart-ai' ),
			'hi' => __( 'Hindi', 'woassistcart-ai' ),
			'zh' => __( 'Chinese', 'woassistcart-ai' ),
			'ja' => __( 'Japanese', 'woassistcart-ai' ),
		);

		return $labels[ $code ] ?? $code;
	}

	/**
	 * Admin select choices including Auto Detect.
	 *
	 * @since 0.16.0
	 *
	 * @return array<string,string>
	 */
	public static function setting_choices(): array {
		$choices = array(
			self::MODE_AUTO => __( 'Auto Detect', 'woassistcart-ai' ),
		);

		foreach ( self::CODES as $code ) {
			$choices[ $code ] = self::label( $code );
		}

		return $choices;
	}

	/**
	 * Sanitizes a merchant setting. Invalid values become Auto Detect.
	 *
	 * @since 0.16.0
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_setting( string $value ): string {
		$value = self::normalize( $value );

		return self::is_setting( $value ) ? $value : self::MODE_AUTO;
	}

	/**
	 * Sanitizes a response language code. Invalid values become empty.
	 *
	 * @since 0.16.0
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_code( string $value ): string {
		$value = self::normalize( $value );

		return self::is_supported( $value ) ? $value : '';
	}

	/**
	 * Maps a WordPress locale onto a supported response code.
	 *
	 * @since 0.16.0
	 *
	 * @param string $locale WordPress locale, e.g. `es_ES`.
	 * @return string
	 */
	public static function from_wp_locale( string $locale ): string {
		$locale = strtolower( str_replace( '-', '_', trim( $locale ) ) );

		if ( '' === $locale ) {
			return '';
		}

		$prefix = substr( $locale, 0, 2 );

		return self::is_supported( $prefix ) ? $prefix : '';
	}

	/**
	 * Builds a language decision for a supported code.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code   Response code.
	 * @param string $source merchant, detected, remembered, or default.
	 * @return Language_Decision
	 */
	public static function decision( string $code, string $source ): Language_Decision {
		$code = self::sanitize_code( $code );
		$code = '' !== $code ? $code : self::DEFAULT_CODE;

		return new Language_Decision( $code, $source, self::dir( $code ) );
	}

	/**
	 * Normalizes a language token.
	 *
	 * @since 0.16.0
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function normalize( string $value ): string {
		$value = strtolower( trim( $value ) );

		if ( 1 !== preg_match( '/^[a-z]{2,8}$/', $value ) ) {
			return '';
		}

		return $value;
	}
}
