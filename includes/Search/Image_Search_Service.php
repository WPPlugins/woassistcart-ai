<?php
/**
 * Image-based catalog search.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Exceptions\Image_Search_Exception;
use WoassistcartAi\Provider\Chat_Request;
use WoassistcartAi\Provider\Message;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a shopper photo into a catalog query, then searches WooCommerce.
 *
 * The image is sent only to the configured provider. Product cards still come
 * from the live catalog.
 *
 * @since 1.0.13
 */
final class Image_Search_Service {

	private const MAX_BYTES = 1572864;

	/**
	 * Settings.
	 *
	 * @since 1.0.13
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Provider factory.
	 *
	 * @since 1.0.13
	 * @var Provider_Factory
	 */
	private Provider_Factory $providers;

	/**
	 * Catalog search.
	 *
	 * @since 1.0.13
	 * @var Storefront_Search
	 */
	private Storefront_Search $search;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Settings          $settings  Settings.
	 * @param Provider_Factory  $providers Providers.
	 * @param Storefront_Search $search    Catalog search.
	 */
	public function __construct( Settings $settings, Provider_Factory $providers, Storefront_Search $search ) {
		$this->settings  = $settings;
		$this->providers = $providers;
		$this->search    = $search;
	}

	/**
	 * Whether shoppers may upload a product photo.
	 *
	 * @since 1.0.13
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'image_search_enabled', true );
	}

	/**
	 * Searches the catalog from one image.
	 *
	 * @since 1.0.13
	 *
	 * @param string $mime   Image MIME type.
	 * @param string $base64 Base64 image bytes.
	 * @param Actor  $actor  Actor.
	 * @return array<string,mixed>
	 */
	public function search( string $mime, string $base64, Actor $actor ): array {
		if ( ! $this->is_enabled() ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Image_Search_Exception(
				'Image search is disabled.',
				__( 'Image search is not available right now.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$mime   = strtolower( trim( $mime ) );
		$base64 = preg_replace( '/\s+/', '', $base64 ) ?? '';

		if ( str_starts_with( $base64, 'data:' ) ) {
			$comma = strpos( $base64, ',' );
			if ( false !== $comma ) {
				$base64 = substr( $base64, $comma + 1 );
			}
		}

		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			throw new Image_Search_Exception(
				'Image search MIME type is not allowed.',
				__( 'Use a JPG, PNG or WebP photo.', 'woassistcart-ai' )
			);
		}

		$bytes = base64_decode( $base64, true );

		if ( false === $bytes || '' === $bytes ) {
			throw new Image_Search_Exception(
				'Image search payload is not valid base64.',
				__( 'That photo could not be read.', 'woassistcart-ai' )
			);
		}

		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			throw new Image_Search_Exception(
				'Image search payload is too large.',
				__( 'Use a photo smaller than 1.5 MB.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$query = $this->query_from_image( $mime, $base64 );
		$query = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $query ) ) ?? '' );
		$query = trim( $query, " \t\n\r\0\x0B\"'" );

		if ( function_exists( 'mb_substr' ) ) {
			$query = mb_substr( $query, 0, 80 );
		} else {
			$query = substr( $query, 0, 80 );
		}

		if ( '' === $query ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Image_Search_Exception(
				'Image search produced an empty query.',
				__( 'That photo could not be matched to a product. Try another photo or type a search.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$result          = $this->search->search( $query, $actor );
		$result['query'] = $query;

		return $result;
	}

	/**
	 * Asks the configured provider for a short catalog query.
	 *
	 * @since 1.0.13
	 *
	 * @param string $mime   MIME type.
	 * @param string $base64 Base64 bytes.
	 * @return string
	 */
	private function query_from_image( string $mime, string $base64 ): string {
		/**
		 * Filters the catalog query derived from a shopper photo.
		 *
		 * Return a non-empty string to skip the provider call.
		 *
		 * @since 1.0.13
		 *
		 * @param string $query  Query, empty by default.
		 * @param string $mime   MIME type.
		 * @param string $base64 Base64 image.
		 */
		$filtered = apply_filters( 'woassistcart_ai_image_search_query', '', $mime, $base64 );

		if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
			return $filtered;
		}

		if ( ! $this->providers->is_configured() ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Image_Search_Exception(
				'Image search needs a configured AI provider.',
				__( 'Image search needs an AI provider. Type a product name instead.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		try {
			$provider = $this->providers->create();
			$response = $provider->chat(
				new Chat_Request(
					'',
					array(
						Message::user_image(
							'Look at this product photo. Reply with a short shopping search query of 2 to 8 words using the visible product type, color, and brand if readable. Do not add prices or stock. Reply with the query only.',
							$mime,
							$base64
						),
					),
					'You extract a short catalog search query from a product photo. Reply with the query only.',
					array(),
					0.1,
					40,
					false,
					null,
					30
				)
			);
		} catch ( \Throwable $exception ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Image_Search_Exception(
				'Image search provider call failed: ' . $exception->getMessage(),
				__( 'That photo could not be searched. Please try again or type a product name.', 'woassistcart-ai' ),
				$exception
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return (string) $response->text;
	}
}
