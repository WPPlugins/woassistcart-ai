<?php
/**
 * Resolves the response language for a turn.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Merchant setting plus optional session memory. Never trusts a client-supplied language.
 *
 * @since 0.16.0
 */
final class Language_Resolver {

	/**
	 * Settings.
	 *
	 * @since 0.16.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Detector.
	 *
	 * @since 0.16.0
	 * @var Language_Detector
	 */
	private Language_Detector $detector;

	/**
	 * Constructor.
	 *
	 * @since 0.16.0
	 *
	 * @param Settings               $settings Settings.
	 * @param Language_Detector|null $detector Detector.
	 */
	public function __construct( Settings $settings, ?Language_Detector $detector = null ) {
		$this->settings = $settings;
		$this->detector = $detector ?? new Language_Detector();
	}

	/**
	 * Merchant language mode: `auto` or a supported code.
	 *
	 * @since 0.16.0
	 *
	 * @return string
	 */
	public function mode(): string {
		return $this->settings->ai_language();
	}

	/**
	 * Whether session memory is enabled.
	 *
	 * @since 0.16.0
	 *
	 * @return bool
	 */
	public function remembers(): bool {
		return $this->settings->remembers_ai_language();
	}

	/**
	 * Whether the resolved language should be stored on the conversation.
	 *
	 * @since 0.16.0
	 *
	 * @return bool
	 */
	public function should_persist(): bool {
		return $this->remembers() && Language_Catalog::MODE_AUTO === $this->mode();
	}

	/**
	 * Resolves the response language for one shopper turn.
	 *
	 * @since 0.16.0
	 *
	 * @param string $message              Shopper or internal message.
	 * @param string $stored               Previously stored allow-listed code.
	 * @param bool   $detect_from_message  Whether this text is shopper-authored.
	 * @param string $wp_locale            Conversation WordPress locale.
	 * @return Language_Decision
	 */
	public function resolve( string $message, string $stored = '', bool $detect_from_message = true, string $wp_locale = '' ): Language_Decision {
		$mode     = $this->mode();
		$stored   = Language_Catalog::sanitize_code( $stored );
		$decision = $this->decide( $message, $mode, $this->remembers(), $stored, $detect_from_message, $wp_locale );

		/**
		 * Filters the resolved AI response language.
		 *
		 * Listeners must return a {@see Language_Decision} for an allow-listed code.
		 * Arbitrary strings are ignored.
		 *
		 * @since 0.16.0
		 *
		 * @param Language_Decision $decision            Decision.
		 * @param string            $message             Shopper message.
		 * @param string            $stored              Stored code.
		 * @param bool              $detect_from_message Whether detection ran.
		 */
		$filtered = apply_filters( 'woassistcart_ai_response_language', $decision, $message, $stored, $detect_from_message );

		if ( $filtered instanceof Language_Decision && Language_Catalog::is_supported( $filtered->code ) ) {
			return $filtered;
		}

		return $decision;
	}

	/**
	 * Core resolution without the filter. Used by tests.
	 *
	 * @since 0.16.0
	 *
	 * @param string $message              Shopper text.
	 * @param string $mode                 auto or a supported code.
	 * @param bool   $remember             Session memory.
	 * @param string $stored               Stored code.
	 * @param bool   $detect_from_message  Detect from this text.
	 * @param string $wp_locale            WordPress locale.
	 * @return Language_Decision
	 */
	public function decide( string $message, string $mode, bool $remember, string $stored, bool $detect_from_message, string $wp_locale = '' ): Language_Decision {
		$mode   = Language_Catalog::sanitize_setting( $mode );
		$stored = Language_Catalog::sanitize_code( $stored );

		if ( Language_Catalog::MODE_AUTO !== $mode ) {
			return Language_Catalog::decision( $mode, 'merchant' );
		}

		if ( $detect_from_message ) {
			$inspected = $this->detector->inspect( $message );
			$detected  = Language_Catalog::sanitize_code( $inspected['code'] );

			if ( $remember && '' !== $stored ) {
				if ( '' === $detected || $detected === $stored ) {
					return Language_Catalog::decision( $stored, 'remembered' );
				}

				if ( ! $inspected['strong'] ) {
					return Language_Catalog::decision( $stored, 'remembered' );
				}

				return Language_Catalog::decision( $detected, 'detected' );
			}

			if ( '' !== $detected ) {
				return Language_Catalog::decision( $detected, 'detected' );
			}
		} elseif ( $remember && '' !== $stored ) {
			return Language_Catalog::decision( $stored, 'remembered' );
		}

		$from_locale = Language_Catalog::from_wp_locale( $wp_locale );

		if ( '' !== $from_locale ) {
			return Language_Catalog::decision( $from_locale, 'default' );
		}

		return Language_Catalog::decision( Language_Catalog::DEFAULT_CODE, 'default' );
	}
}
