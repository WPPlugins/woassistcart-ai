<?php
/**
 * Shopper lead records.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Leads;

use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Stores names and emails the shopper chose to leave. Never invents a lead.
 *
 * @since 1.0.10
 */
final class Lead_Book {

	public const OPTION = 'woassistcart_ai_leads';

	public const MAX_ITEMS = 200;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.10
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Saved leads, newest first.
	 *
	 * @since 1.0.10
	 *
	 * @return array<int,array{id:string,name:string,email:string,consent:bool,created:int}>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $row ) {
			$lead = $this->normalize_row( $row );

			if ( null !== $lead ) {
				$out[] = $lead;
			}
		}

		usort(
			$out,
			static function ( array $left, array $right ): int {
				return $right['created'] <=> $left['created'];
			}
		);

		return $out;
	}

	/**
	 * Saves or updates a lead by email.
	 *
	 * @since 1.0.10
	 *
	 * @param string $name    Shopper name.
	 * @param string $email   Shopper email.
	 * @param bool   $consent Marketing consent.
	 * @return array{id:string,name:string,email:string,consent:bool,created:int}|\WP_Error
	 */
	public function save( string $name, string $email, bool $consent ) {
		$name  = $this->sanitizer->sanitize( $name, 80 );
		$email = sanitize_email( $email );

		if ( '' === $name ) {
			return new \WP_Error(
				'woassistcart_ai_lead_name',
				__( 'Enter your name.', 'woassistcart-ai' ),
				array( 'status' => 400 )
			);
		}

		if ( ! is_email( $email ) ) {
			return new \WP_Error(
				'woassistcart_ai_lead_email',
				__( 'Enter a valid email address.', 'woassistcart-ai' ),
				array( 'status' => 400 )
			);
		}

		$email = strtolower( $email );
		$rows  = $this->all();
		$now   = time();
		$saved = null;

		foreach ( $rows as $index => $row ) {
			if ( $row['email'] !== $email ) {
				continue;
			}

			$rows[ $index ] = array(
				'id'      => $row['id'],
				'name'    => $name,
				'email'   => $email,
				'consent' => $consent,
				'created' => $now,
			);
			$saved          = $rows[ $index ];
			break;
		}

		if ( null === $saved ) {
			$saved = array(
				'id'      => substr( md5( $email . '|' . $now . '|' . wp_rand() ), 0, 12 ),
				'name'    => $name,
				'email'   => $email,
				'consent' => $consent,
				'created' => $now,
			);
			array_unshift( $rows, $saved );
		}

		if ( count( $rows ) > self::MAX_ITEMS ) {
			$rows = array_slice( $rows, 0, self::MAX_ITEMS );
		}

		update_option( self::OPTION, array_values( $rows ), false );

		do_action( 'woassistcart_ai_lead_captured', $saved );

		return $saved;
	}

	/**
	 * Deletes one lead.
	 *
	 * @since 1.0.10
	 *
	 * @param string $id Lead id.
	 * @return bool
	 */
	public function delete( string $id ): bool {
		$id   = sanitize_key( $id );
		$rows = $this->all();
		$kept = array();
		$hit  = false;

		foreach ( $rows as $row ) {
			if ( $row['id'] === $id ) {
				$hit = true;
				continue;
			}

			$kept[] = $row;
		}

		if ( $hit ) {
			update_option( self::OPTION, $kept, false );
		}

		return $hit;
	}

	/**
	 * Leads for one email.
	 *
	 * @since 1.0.10
	 *
	 * @param string $email Email.
	 * @return array<int,array{id:string,name:string,email:string,consent:bool,created:int}>
	 */
	public function for_email( string $email ): array {
		$email = strtolower( sanitize_email( $email ) );

		if ( '' === $email ) {
			return array();
		}

		$out = array();

		foreach ( $this->all() as $row ) {
			if ( $row['email'] === $email ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Removes every lead for one email.
	 *
	 * @since 1.0.10
	 *
	 * @param string $email Email.
	 * @return int
	 */
	public function erase_email( string $email ): int {
		$email = strtolower( sanitize_email( $email ) );

		if ( '' === $email ) {
			return 0;
		}

		$rows    = $this->all();
		$kept    = array();
		$removed = 0;

		foreach ( $rows as $row ) {
			if ( $row['email'] === $email ) {
				++$removed;
				continue;
			}

			$kept[] = $row;
		}

		if ( $removed > 0 ) {
			update_option( self::OPTION, $kept, false );
		}

		return $removed;
	}

	/**
	 * Normalizes one stored row.
	 *
	 * @since 1.0.10
	 *
	 * @param mixed $row Raw row.
	 * @return array{id:string,name:string,email:string,consent:bool,created:int}|null
	 */
	private function normalize_row( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}

		$id    = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$name  = $this->sanitizer->sanitize( (string) ( $row['name'] ?? '' ), 80 );
		$email = strtolower( sanitize_email( (string) ( $row['email'] ?? '' ) ) );

		if ( '' === $id || '' === $name || ! is_email( $email ) ) {
			return null;
		}

		return array(
			'id'      => $id,
			'name'    => $name,
			'email'   => $email,
			'consent' => ! empty( $row['consent'] ),
			'created' => isset( $row['created'] ) ? (int) $row['created'] : 0,
		);
	}
}
