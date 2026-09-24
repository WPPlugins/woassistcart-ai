<?php
/**
 * Order shipping DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping method and destination region. No street, name, phone or email.
 *
 * @since 0.7.0
 */
final class Order_Shipping_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param string $method   Shipping method title.
	 * @param string $city     City.
	 * @param string $state    State / region code.
	 * @param string $postcode Postcode.
	 * @param string $country  Country code.
	 */
	public function __construct(
		public readonly string $method,
		public readonly string $city,
		public readonly string $state,
		public readonly string $postcode,
		public readonly string $country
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
			'_schema'  => 'order_shipping.v1',
			'method'   => $this->method,
			'city'     => $this->city,
			'state'    => $this->state,
			'postcode' => $this->postcode,
			'country'  => $this->country,
		);
	}
}
