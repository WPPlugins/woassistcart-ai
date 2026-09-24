<?php
/**
 * Input length and control-character guardrail.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guardrail_Interface;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Caps inbound message length.
 *
 * @since 0.3.0
 */
final class Input_Guardrail implements Guardrail_Interface {

	/**
	 * Settings.
	 *
	 * @since 0.3.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Sanitizer.
	 *
	 * @since 0.3.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Settings          $settings  Settings.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Settings $settings, Content_Sanitizer $sanitizer ) {
		$this->settings  = $settings;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'input';
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_input( string $text, Agent_Context_Interface $context ): ?string {
		unset( $context );

		$text = $this->sanitizer->strip_controls( $text );
		$max  = max( 20, min( 4000, $this->settings->get_int( 'max_message_length', 1000 ) ) );

		if ( mb_strlen( $text ) > $max ) {
			return __( 'That message is too long. Please shorten it and try again.', 'woassistcart-ai' );
		}

		if ( '' === trim( $text ) ) {
			return __( 'Please enter a shopping question.', 'woassistcart-ai' );
		}

		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_output( string $text, Agent_Context_Interface $context ): string {
		unset( $context );

		return $this->sanitizer->strip_controls( $text );
	}
}
