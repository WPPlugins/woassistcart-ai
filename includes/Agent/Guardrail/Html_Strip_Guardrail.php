<?php
/**
 * HTML stripping guardrail.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guardrail_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Strips HTML from model output.
 *
 * @since 0.3.0
 */
final class Html_Strip_Guardrail implements Guardrail_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'html';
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
		unset( $context );

		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		if ( mb_strlen( $text ) > 4000 ) {
			$text = rtrim( mb_substr( $text, 0, 3999 ) ) . '…';
		}

		return $text;
	}
}
