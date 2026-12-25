<?php
/**
 * Order progress steps from live WooCommerce status.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a shopper-facing progress list. Dates and carrier events are not invented.
 *
 * @since 1.0.9
 */
final class Order_Progress {

	/**
	 * Progress payload for one order.
	 *
	 * @since 1.0.9
	 *
	 * @param string $status       Status slug.
	 * @param bool   $has_tracking Whether a tracking number is present.
	 * @return array{current:string,steps:array<int,array{key:string,label:string,state:string}>}
	 */
	public static function for_status( string $status, bool $has_tracking = false ): array {
		$status = sanitize_key( $status );

		if ( in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return array(
				'current' => $status,
				'steps'   => array(
					self::step( 'placed', __( 'Placed', 'woassistcart-ai' ), 'done' ),
					self::step( $status, self::terminal_label( $status ), 'current' ),
				),
			);
		}

		$steps = array(
			self::step( 'placed', __( 'Placed', 'woassistcart-ai' ), 'done' ),
		);

		if ( 'pending' === $status ) {
			$steps[0]['state'] = 'current';
			$steps[]           = self::step( 'processing', __( 'Processing', 'woassistcart-ai' ), 'upcoming' );
			$steps[]           = self::step( 'completed', __( 'Completed', 'woassistcart-ai' ), 'upcoming' );

			return array(
				'current' => 'placed',
				'steps'   => $steps,
			);
		}

		if ( 'on-hold' === $status ) {
			$steps[] = self::step( 'on-hold', __( 'On hold', 'woassistcart-ai' ), 'current' );
			$steps[] = self::step( 'processing', __( 'Processing', 'woassistcart-ai' ), 'upcoming' );
			$steps[] = self::step( 'completed', __( 'Completed', 'woassistcart-ai' ), 'upcoming' );

			return array(
				'current' => 'on-hold',
				'steps'   => $steps,
			);
		}

		$processing_state = 'completed' === $status ? 'done' : 'current';
		$steps[]          = self::step( 'processing', __( 'Processing', 'woassistcart-ai' ), $processing_state );

		if ( $has_tracking ) {
			if ( 'processing' === $status ) {
				$steps[1]['state'] = 'done';
			}
			$steps[] = self::step(
				'shipped',
				__( 'Shipped', 'woassistcart-ai' ),
				'completed' === $status ? 'done' : 'current'
			);
		}

		$steps[] = self::step(
			'completed',
			__( 'Completed', 'woassistcart-ai' ),
			'completed' === $status ? 'done' : 'upcoming'
		);

		$current = 'processing';

		if ( 'completed' === $status ) {
			$current = 'completed';
		} elseif ( $has_tracking ) {
			$current = 'shipped';
		}

		return array(
			'current' => $current,
			'steps'   => $steps,
		);
	}

	/**
	 * One step row.
	 *
	 * @since 1.0.9
	 *
	 * @param string $key   Step key.
	 * @param string $label Label.
	 * @param string $state done|current|upcoming.
	 * @return array{key:string,label:string,state:string}
	 */
	private static function step( string $key, string $label, string $state ): array {
		return array(
			'key'   => $key,
			'label' => $label,
			'state' => $state,
		);
	}

	/**
	 * Terminal status label.
	 *
	 * @since 1.0.9
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	private static function terminal_label( string $status ): string {
		if ( 'cancelled' === $status ) {
			return __( 'Cancelled', 'woassistcart-ai' );
		}

		if ( 'refunded' === $status ) {
			return __( 'Refunded', 'woassistcart-ai' );
		}

		return __( 'Failed', 'woassistcart-ai' );
	}
}
