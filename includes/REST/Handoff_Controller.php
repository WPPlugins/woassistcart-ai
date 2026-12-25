<?php
/**
 * Human handoff endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Handoff\Handoff_Service;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/conversations/{uuid}/handoff`
 *
 * @since 1.0.8
 */
final class Handoff_Controller extends Abstract_Controller {

	/**
	 * Handoff service.
	 *
	 * @since 1.0.8
	 * @var Handoff_Service
	 */
	private Handoff_Service $handoff;

	/**
	 * Sessions.
	 *
	 * @since 1.0.8
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Permissions.
	 *
	 * @since 1.0.8
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Audit logger.
	 *
	 * @since 1.0.8
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Error_Mapper    $errors      Errors.
	 * @param Handoff_Service $handoff     Handoff service.
	 * @param Session_Manager $sessions    Sessions.
	 * @param Permissions     $permissions Permissions.
	 * @param Audit_Logger    $audit       Audit logger.
	 */
	public function __construct(
		Error_Mapper $errors,
		Handoff_Service $handoff,
		Session_Manager $sessions,
		Permissions $permissions,
		Audit_Logger $audit
	) {
		parent::__construct( $errors );

		$this->handoff     = $handoff;
		$this->sessions    = $sessions;
		$this->permissions = $permissions;
		$this->audit       = $audit;
		$this->rest_base   = 'conversations';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')/handoff',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_handoff' ),
					'args'                => array(
						'uuid'     => $this->uuid_arg(),
						'name'     => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 80,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'email'    => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_email',
						),
						'question' => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 1000,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Sends the handoff email.
	 *
	 * @since 1.0.8
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$result       = $this->handoff->submit(
					$conversation,
					$actor,
					(string) $request->get_param( 'name' ),
					(string) $request->get_param( 'email' ),
					(string) $request->get_param( 'question' )
				);

				$this->audit->record(
					'handoff.sent',
					$actor,
					array(
						'object_type' => 'conversation',
						'object_id'   => $conversation->id,
					)
				);

				return $this->with_rate_limit_headers(
					$this->no_cache( $this->respond( $result ) ),
					$actor,
					$this->permissions->limiter(),
					'handoff'
				);
			}
		);
	}
}
