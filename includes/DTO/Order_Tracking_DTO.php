<?php
/**
 * Order tracking DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Carrier tracking when a plugin or store meta provides it.
 *
 * @since 0.7.0
 */
final class Order_Tracking_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param string $provider Carrier or plugin label.
	 * @param string $number   Tracking number.
	 * @param string $url      Tracking URL.
	 */
	public function __construct(
		public readonly string $provider,
		public readonly string $number,
		public readonly string $url
	) {}

	/**
	 * JSON form.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'_schema'  => 'order_tracking.v1',
			'provider' => $this->provider,
			'number'   => $this->number,
			'url'      => $this->url,
		);
	}
}
