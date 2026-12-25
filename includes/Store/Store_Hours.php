<?php
/**
 * Store opening hours and offline chat notice.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Store;

use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads merchant hours in the WordPress timezone and builds shopper copy.
 *
 * Hours stay off until the merchant turns them on. Catalog search still works
 * while the store is closed.
 *
 * @since 1.0.39
 */
final class Store_Hours {

	/**
	 * Settings.
	 *
	 * @since 1.0.39
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.39
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether the merchant published store hours.
	 *
	 * @since 1.0.39
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'offline_hours_enabled', false );
	}

	/**
	 * Whether the store is open at the given instant.
	 *
	 * Disabled hours count as open so the widget stays unchanged.
	 *
	 * @since 1.0.39
	 *
	 * @param \DateTimeImmutable|null $when Instant. Defaults to now.
	 * @return bool
	 */
	public function is_open( ?\DateTimeImmutable $when = null ): bool {
		if ( ! $this->enabled() ) {
			return true;
		}

		$when  = $when ?? new \DateTimeImmutable( 'now', wp_timezone() );
		$hours = $this->hours();
		$dow   = (int) $when->format( 'w' );
		$mins  = ( (int) $when->format( 'G' ) * 60 ) + (int) $when->format( 'i' );
		$today = $hours[ $dow ];

		if ( ! empty( $today['open'] ) ) {
			$start = $this->minutes( (string) $today['start'] );
			$end   = $this->minutes( (string) $today['end'] );

			if ( $end > $start && $mins >= $start && $mins < $end ) {
				return true;
			}

			if ( $end <= $start && $mins >= $start ) {
				return true;
			}
		}

		$yesterday = $hours[ ( $dow + 6 ) % 7 ];

		if ( empty( $yesterday['open'] ) ) {
			return false;
		}

		$start = $this->minutes( (string) $yesterday['start'] );
		$end   = $this->minutes( (string) $yesterday['end'] );

		return $end <= $start && $mins < $end;
	}

	/**
	 * Sanitized weekly hours.
	 *
	 * @since 1.0.39
	 *
	 * @return array<int,array{open:bool,start:string,end:string}>
	 */
	public function hours(): array {
		return self::sanitize_hours( $this->settings->get( 'offline_hours', self::default_hours() ) );
	}

	/**
	 * Default weekday hours.
	 *
	 * @since 1.0.39
	 *
	 * @return array<int,array{open:bool,start:string,end:string}>
	 */
	public static function default_hours(): array {
		$hours = array();

		for ( $day = 0; $day <= 6; $day++ ) {
			$hours[ $day ] = array(
				'open'  => $day >= 1 && $day <= 5,
				'start' => '09:00',
				'end'   => '18:00',
			);
		}

		return $hours;
	}

	/**
	 * Sanitizes a submitted weekly schedule.
	 *
	 * @since 1.0.39
	 *
	 * @param mixed $value Raw hours.
	 * @return array<int,array{open:bool,start:string,end:string}>
	 */
	public static function sanitize_hours( mixed $value ): array {
		$defaults = self::default_hours();
		$source   = is_array( $value ) ? $value : array();
		$hours    = array();

		for ( $day = 0; $day <= 6; $day++ ) {
			$row = isset( $source[ $day ] ) && is_array( $source[ $day ] ) ? $source[ $day ] : array();

			$hours[ $day ] = array(
				'open'  => ! empty( $row['open'] ),
				'start' => self::sanitize_time( $row['start'] ?? $defaults[ $day ]['start'] ),
				'end'   => self::sanitize_time( $row['end'] ?? $defaults[ $day ]['end'] ),
			);
		}

		return $hours;
	}

	/**
	 * Widget bootstrap payload.
	 *
	 * @since 1.0.39
	 *
	 * @param string $code Language code.
	 * @return array{enabled:bool,open:bool,message:string,schedule:string[]}
	 */
	public function widget_payload( string $code ): array {
		if ( ! $this->enabled() ) {
			return array(
				'enabled'  => false,
				'open'     => true,
				'message'  => '',
				'schedule' => array(),
			);
		}

		return array(
			'enabled'  => true,
			'open'     => $this->is_open(),
			'message'  => $this->closed_message( $code ),
			'schedule' => $this->schedule_lines( $code ),
		);
	}

	/**
	 * Shopper answer for a store-hours question.
	 *
	 * @since 1.0.39
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	public function answer( string $code ): string {
		if ( ! $this->enabled() ) {
			return Shopper_Copy::get( $code, 'store_hours_off' );
		}

		$lines = $this->schedule_lines( $code );
		$head  = $this->is_open()
			? Shopper_Copy::get( $code, 'store_hours_open' )
			: $this->closed_message( $code );

		if ( array() === $lines ) {
			return $head;
		}

		return $head . ' ' . Shopper_Copy::get( $code, 'store_hours_schedule' ) . ' ' . implode( '; ', $lines ) . '.';
	}

	/**
	 * Closed notice shown in chat.
	 *
	 * @since 1.0.39
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	public function closed_message( string $code ): string {
		$custom = trim( $this->settings->get_string( 'offline_message', '' ) );

		if ( '' !== $custom ) {
			return $custom;
		}

		return Shopper_Copy::get( $code, 'store_hours_closed' );
	}

	/**
	 * One line per weekday.
	 *
	 * @since 1.0.39
	 *
	 * @param string $code Language code.
	 * @return string[]
	 */
	public function schedule_lines( string $code ): array {
		global $wp_locale;

		$hours  = $this->hours();
		$lines  = array();
		$closed = Shopper_Copy::get( $code, 'store_hours_day_closed' );

		for ( $day = 0; $day <= 6; $day++ ) {
			$label = $wp_locale instanceof \WP_Locale ? $wp_locale->get_weekday( $day ) : (string) $day;
			$row   = $hours[ $day ];

			if ( empty( $row['open'] ) ) {
				$lines[] = $label . ': ' . $closed;
				continue;
			}

			$lines[] = $label . ': ' . $this->format_time( (string) $row['start'] ) . ' – ' . $this->format_time( (string) $row['end'] );
		}

		return $lines;
	}

	/**
	 * HH:MM in 24-hour form.
	 *
	 * @since 1.0.39
	 *
	 * @param mixed $value Raw time.
	 * @return string
	 */
	public static function sanitize_time( mixed $value ): string {
		$time = trim( (string) $value );

		if ( preg_match( '/^([01]\d|2[0-3]):([0-5]\d)/', $time, $match ) ) {
			return $match[1] . ':' . $match[2];
		}

		return '09:00';
	}

	/**
	 * Minutes from midnight.
	 *
	 * @since 1.0.39
	 *
	 * @param string $time HH:MM.
	 * @return int
	 */
	private function minutes( string $time ): int {
		$parts = explode( ':', self::sanitize_time( $time ) );

		return ( (int) $parts[0] * 60 ) + (int) $parts[1];
	}

	/**
	 * Localized clock time.
	 *
	 * @since 1.0.39
	 *
	 * @param string $time HH:MM.
	 * @return string
	 */
	private function format_time( string $time ): string {
		$stamp = \DateTimeImmutable::createFromFormat( 'H:i', self::sanitize_time( $time ), wp_timezone() );

		if ( ! $stamp instanceof \DateTimeImmutable ) {
			return $time;
		}

		return wp_date( (string) get_option( 'time_format', 'g:i a' ), $stamp->getTimestamp() );
	}
}
