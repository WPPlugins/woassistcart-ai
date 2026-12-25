<?php
/**
 * Order DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

use WoassistcartAi\Order\Order_Progress;

defined( 'ABSPATH' ) || exit;

/**
 * Shopper-visible order projection. Billing street, phone, email and payment
 * account numbers are never included.
 *
 * @since 0.7.0
 */
final class Order_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param int                      $id             Order ID.
	 * @param string                   $ref            Grounding handle.
	 * @param string                   $number         Order number as shown to the shopper.
	 * @param string                   $status         Status slug.
	 * @param string                   $status_label   Human status label.
	 * @param string                   $date_created   ISO-8601 created date.
	 * @param string                   $payment_status paid, unpaid or refunded.
	 * @param string                   $payment_method Payment method title.
	 * @param Money|null               $total          Order total.
	 * @param Order_Item_DTO[]         $items          Line items.
	 * @param Order_Shipping_DTO|null  $shipping       Shipping, or null.
	 * @param Order_Tracking_DTO|null  $tracking       Tracking, or null.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $ref,
		public readonly string $number,
		public readonly string $status,
		public readonly string $status_label,
		public readonly string $date_created,
		public readonly string $payment_status,
		public readonly string $payment_method,
		public readonly ?Money $total,
		public readonly array $items,
		public readonly ?Order_Shipping_DTO $shipping,
		public readonly ?Order_Tracking_DTO $tracking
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
			'_schema'        => 'order.v1',
			'id'             => $this->id,
			'ref'            => $this->ref,
			'number'         => $this->number,
			'status'         => $this->status,
			'status_label'   => $this->status_label,
			'date_created'   => $this->date_created,
			'payment_status' => $this->payment_status,
			'payment_method' => $this->payment_method,
			'total'          => $this->total ? $this->total->to_array() : null,
			'items'          => array_map(
				static fn( Order_Item_DTO $item ): array => $item->to_array(),
				$this->items
			),
			'shipping'       => $this->shipping ? $this->shipping->to_array() : null,
			'tracking'       => $this->tracking ? $this->tracking->to_array() : null,
			'progress'       => Order_Progress::for_status( $this->status, null !== $this->tracking ),
			'notice'         => 'The shopper already sees an order card. Write at most two short sentences. Do not paste status, items, totals or shipping as a paragraph. Do not invent order data.',
		);
	}

	/**
	 * Grounding refs.
	 *
	 * @since 0.7.0
	 *
	 * @return string[]
	 */
	public function refs(): array {
		$refs = array( $this->ref );

		foreach ( $this->items as $item ) {
			if ( '' !== $item->ref ) {
				$refs[] = $item->ref;
			}
		}

		return array_values( array_unique( $refs ) );
	}
}
