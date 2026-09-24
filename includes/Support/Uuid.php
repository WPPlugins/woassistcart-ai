<?php
/**
 * UUID helpers.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Support;

defined( 'ABSPATH' ) || exit;

/**
 * RFC 4122 version 4 identifiers.
 *
 * Conversation identifiers are UUIDv4 rather than auto-increment IDs because
 * they are the only identifier ever handed to a browser, and sequential IDs
 * would invite enumeration.
 *
 * @since 0.2.0
 */
final class Uuid {

	/**
	 * Generates a random UUIDv4.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function v4(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}

		$bytes = random_bytes( 16 );

		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0F ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3F ) | 0x80 );

		return implode(
			'-',
			array(
				bin2hex( substr( $bytes, 0, 4 ) ),
				bin2hex( substr( $bytes, 4, 2 ) ),
				bin2hex( substr( $bytes, 6, 2 ) ),
				bin2hex( substr( $bytes, 8, 2 ) ),
				bin2hex( substr( $bytes, 10, 6 ) ),
			)
		);
	}

	/**
	 * Whether a string is a well-formed UUID.
	 *
	 * @since 0.2.0
	 *
	 * @param string $value Candidate value.
	 * @return bool
	 */
	public static function is_valid( string $value ): bool {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', strtolower( $value ) );
	}

	/**
	 * The regular expression fragment used in REST route patterns.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function route_pattern(): string {
		return '[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}';
	}
}
