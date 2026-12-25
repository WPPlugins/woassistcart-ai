<?php
/**
 * Lead capture endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Leads\Lead_Book;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/leads`
 *
 * @since 1.0.10
 */
final class Lead_Controller extends Abstract_Controller {

	/**
	 * Lead book.
	 *
	 * @since 1.0.10
	 * @var Lead_Book
	 */
	private Lead_Book $leads;

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Permissions.
	 *
	 * @since 1.0.10
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Error_Mapper $errors      Errors.
	 * @param Lead_Book    $leads       Lead book.
	 * @param Settings     $settings    Settings.
	 * @param Permissions  $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Lead_Book $leads, Settings $settings, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->leads       = $leads;
		$this->settings    = $settings;
		$this->permissions = $permissions;
		$this->rest_base   = 'leads';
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
					'permission_callback' => array( $this->permissions, 'check_lead' ),
					'args'                => array(
						'name'    => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 80,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'email'   => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_email',
						),
						'consent' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Saves a shopper lead.
	 *
	 * @since 1.0.10
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor = $this->permissions->actors()->from_request( $request );

				if ( ! $this->settings->get_bool( 'lead_capture_enabled', false ) ) {
					return new \WP_Error(
						'woassistcart_ai_lead_disabled',
						__( 'Lead capture is turned off.', 'woassistcart-ai' ),
						array( 'status' => 403 )
					);
				}

				$consent = $this->settings->get_bool( 'lead_capture_consent', true )
					&& (bool) $request->get_param( 'consent' );

				$saved = $this->leads->save(
					(string) $request->get_param( 'name' ),
					(string) $request->get_param( 'email' ),
					$consent
				);

				if ( is_wp_error( $saved ) ) {
					return $saved;
				}

				return $this->with_rate_limit_headers(
					$this->no_cache(
						$this->respond(
							array(
								'saved'   => true,
								'consent' => ! empty( $saved['consent'] ),
							)
						)
					),
					$actor,
					$this->permissions->limiter(),
					'lead'
				);
			}
		);
	}
}
