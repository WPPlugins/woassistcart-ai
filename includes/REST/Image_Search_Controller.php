<?php
/**
 * Image search endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Search\Image_Search_Service;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/image-search`
 *
 * @since 1.0.13
 */
final class Image_Search_Controller extends Abstract_Controller {

	/**
	 * Image search.
	 *
	 * @since 1.0.13
	 * @var Image_Search_Service
	 */
	private Image_Search_Service $images;

	/**
	 * Card sanitizer.
	 *
	 * @since 1.0.13
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 1.0.13
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Error_Mapper         $errors      Errors.
	 * @param Image_Search_Service $images      Image search.
	 * @param Ui_Payload           $ui          UI payload.
	 * @param Permissions          $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Image_Search_Service $images,
		Ui_Payload $ui,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->images      = $images;
		$this->ui          = $ui;
		$this->permissions = $permissions;
		$this->rest_base   = 'image-search';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_image_search' ),
					'args'                => array(
						'mime'  => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'image' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => array( self::class, 'sanitize_image' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Keeps a base64 image payload intact.
	 *
	 * @since 1.0.13
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_image( $value ): string {
		$value = is_string( $value ) ? $value : '';

		if ( str_starts_with( $value, 'data:' ) ) {
			$comma = strpos( $value, ',' );
			if ( false !== $comma ) {
				$value = substr( $value, $comma + 1 );
			}
		}

		return preg_replace( '/[^A-Za-z0-9+\/=]/', '', $value ) ?? '';
	}

	/**
	 * Searches the catalog from a photo.
	 *
	 * @since 1.0.13
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor  = $this->permissions->actors()->from_request( $request );
				$result = $this->images->search(
					(string) $request->get_param( 'mime' ),
					(string) $request->get_param( 'image' ),
					$actor
				);

				return $this->with_rate_limit_headers(
					$this->no_cache(
						$this->respond(
							array(
								'query'    => (string) ( $result['query'] ?? '' ),
								'products' => $this->ui->cards_from_products( $result['products'] ?? array() ),
							)
						)
					),
					$actor,
					$this->permissions->limiter(),
					'image_search'
				);
			}
		);
	}
}
