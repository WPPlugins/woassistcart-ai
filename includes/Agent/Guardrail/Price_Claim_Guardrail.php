<?php
/**
 * Price-claim guardrail.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guardrail_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Removes monetary amounts that do not appear in this turn's evidence.
 *
 * @since 0.3.0
 */
final class Price_Claim_Guardrail implements Guardrail_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'price_claim';
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_input( string $text, Agent_Context_Interface $context ): ?string {
		unset( $text, $context );

		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_output( string $text, Agent_Context_Interface $context ): string {
		$allowed = $this->allowed_amounts( $context );

		if ( ! preg_match_all( '/(?:[$€£]\s*)(\d[\d,]*(?:[.,]\d{2})?)/u', $text, $matches ) ) {
			return $text;
		}

		foreach ( $matches[1] as $raw ) {
			$normalized = $this->normalize( $raw );

			if ( '' === $normalized ) {
				continue;
			}

			if ( isset( $allowed[ $normalized ] ) ) {
				continue;
			}

			$text = preg_replace(
				'/[$€£]\s*' . preg_quote( $raw, '/' ) . '/',
				'[price from catalog]',
				$text,
				1
			) ?? $text;
		}

		return $text;
	}

	/**
	 * Amounts present in evidence, keyed for lookup.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return array<string,bool>
	 */
	private function allowed_amounts( Agent_Context_Interface $context ): array {
		$json = wp_json_encode( $context->get_evidence() );
		$json = is_string( $json ) ? $json : '';
		$out  = array();

		if ( preg_match_all( '/(\d[\d,]*(?:[.,]\d{2})?)/', $json, $matches ) ) {
			foreach ( $matches[1] as $raw ) {
				$normalized = $this->normalize( $raw );

				if ( '' !== $normalized ) {
					$out[ $normalized ] = true;
				}
			}
		}

		return $out;
	}

	/**
	 * Normalizes a numeric token.
	 *
	 * @since 0.3.0
	 *
	 * @param string $raw Raw token.
	 * @return string
	 */
	private function normalize( string $raw ): string {
		$raw = str_replace( ',', '', $raw );

		if ( ! is_numeric( $raw ) ) {
			return '';
		}

		$float = (float) $raw;

		if ( $float > 100000000 ) {
			return '';
		}

		return sprintf( '%.2f', $float );
	}
}
