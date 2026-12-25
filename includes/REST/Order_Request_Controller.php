<?php
/**
 * Cancel and refund request endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Orders\Order_Request_Desk;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/conversations/{uuid}/order-request`
 *
 * @since 1.0.25
 */
final class Order_Request_Controller extends Abstract_Controller {

	/**
	 * Request desk.
	 *
	 * @since 1.0.25
	 * @var Order_Request_Desk
	 */
	private Order_Request_Desk $desk;

	/**
	 * Sessions.
	 *
	 * @since 1.0.25
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Permissions.
	 *
	 * @since 1.0.25
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Audit logger.
	 *
	 * @since 1.0.25
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * Constructor.
	 *
	 * @since 1.0.25
	 *
	 * @param Error_Mapper       $errors      Errors.
	 * @param Order_Request_Desk $desk        Request desk.
	 * @param Session_Manager    $sessions    Sessions.
	 * @param Permissions        $permissions Permissions.
	 * @param Audit_Logger       $audit       Audit logger.
	 */
	public function __construct(
		Error_Mapper $errors,
		Order_Request_Desk $desk,
		Session_Manager $sessions,
		Permissions $permissions,
		Audit_Logger $audit
	) {
		parent::__construct( $errors );

		$this->desk        = $desk;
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
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')/order-request',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_order_request' ),
					'args'                => array(
						'uuid'         => $this->uuid_arg(),
						'type'         => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
						'order_number' => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 32,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'name'         => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 80,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'email'        => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_email',
						),
						'reason'       => array(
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
	 * Files a cancel or refund request for human review.
	 *
	 * @since 1.0.25
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$result       = $this->desk->submit(
					$conversation,
					$actor,
					(string) $request->get_param( 'type' ),
					(string) $request->get_param( 'order_number' ),
					(string) $request->get_param( 'email' ),
					(string) $request->get_param( 'name' ),
					(string) $request->get_param( 'reason' )
				);

				$this->audit->record(
					'order_request.sent',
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
					'order_request'
				);
			}
		);
	}
}
