<?php
/**
 * Confirmation preview for a cart mutation.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Live WooCommerce facts shown on a confirm card. Arguments are canonical.
 *
 * @since 0.5.0
 */
final class Cart_Preview {

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param string               $action          add|update_quantity|remove|clear.
	 * @param array<string,mixed>  $canonical_args  Sanitized tool arguments.
	 * @param array<string,mixed>  $card            Live product card, if any.
	 * @param string               $summary         Human summary.
	 * @param string[]             $refs            Grounding refs.
	 * @param array<string,mixed>  $availability    Live stock/price, if any.
	 */
	public function __construct(
		public readonly string $action,
		public readonly array $canonical_args,
		public readonly array $card,
		public readonly string $summary,
		public readonly array $refs,
		public readonly array $availability = array()
	) {}

	/**
	 * JSON form for the model and widget.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'_schema'         => 'cart_preview.v1',
			'action'          => $this->action,
			'canonical_args'  => $this->canonical_args,
			'card'            => $this->card,
			'summary'         => $this->summary,
			'availability'    => $this->availability,
			'notice'          => 'Confirm against these WooCommerce prices and stock. The model cannot change them.',
		);
	}
}
