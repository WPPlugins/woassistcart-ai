<?php
/**
 * Confirmation endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Analytics\Analytics_Service;
use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Exceptions\Unknown_Tool_Exception;
use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Security\Confirmation_Broker;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;
use WoassistcartAi\Tools\Tool_Kind;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Redeems a staged cart mutation. Request body cannot change product or quantity.
 *
 * @since 0.5.0
 */
final class Confirm_Controller extends Abstract_Controller {

	/**
	 * Broker.
	 *
	 * @since 0.5.0
	 * @var Confirmation_Broker
	 */
	private Confirmation_Broker $broker;

	/**
	 * Tool registry.
	 *
	 * @since 0.5.0
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $tools;

	/**
	 * Sessions.
	 *
	 * @since 0.5.0
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * UI payload.
	 *
	 * @since 0.9.0
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 0.5.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Analytics recorder.
	 *
	 * @since 1.0.10
	 * @var Analytics_Service|null
	 */
	private ?Analytics_Service $analytics;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Error_Mapper              $errors      Errors.
	 * @param Confirmation_Broker       $broker      Broker.
	 * @param Tool_Registry_Interface   $tools       Tools.
	 * @param Session_Manager           $sessions    Sessions.
	 * @param Ui_Payload                $ui          UI payload.
	 * @param Permissions               $permissions Permissions.
	 * @param Analytics_Service|null    $analytics   Analytics recorder.
	 */
	public function __construct(
		Error_Mapper $errors,
		Confirmation_Broker $broker,
		Tool_Registry_Interface $tools,
		Session_Manager $sessions,
		Ui_Payload $ui,
		Permissions $permissions,
		?Analytics_Service $analytics = null
	) {
		parent::__construct( $errors );

		$this->broker      = $broker;
		$this->tools       = $tools;
		$this->sessions    = $sessions;
		$this->ui          = $ui;
		$this->permissions = $permissions;
		$this->analytics   = $analytics;
		$this->rest_base   = 'confirm';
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
					'permission_callback' => array( $this->permissions, 'check_confirm' ),
					'args'                => array(
						'intent_uuid' => array(
							'description'       => __( 'Staged intent identifier.', 'woassistcart-ai' ),
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => static fn( $value ): bool => is_string( $value ) && Uuid::is_valid( $value ),
							'sanitize_callback' => static fn( $value ): string => strtolower( sanitize_text_field( (string) $value ) ),
						),
						'uuid'        => $this->uuid_arg(),
						'cancel'      => array(
							'description' => __( 'Cancel the staged intent instead of executing it.', 'woassistcart-ai' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Confirms or cancels a staged cart mutation.
	 *
	 * Extra body fields such as product_id or quantity are ignored.
	 *
	 * @since 0.5.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$context      = new Agent_Context(
					$actor,
					$conversation->id,
					$conversation->uuid,
					'',
					$conversation->channel,
					$conversation->currency,
					$conversation->locale,
					false
				);

				$intent = (string) $request->get_param( 'intent_uuid' );

				if ( $request->get_param( 'cancel' ) ) {
					$cancelled = $this->broker->cancel( $intent, $context );

					return $this->with_rate_limit_headers(
						$this->no_cache(
							$this->respond(
								array(
									'cancelled' => $cancelled,
									'intent_uuid' => $intent,
									'ui'        => null,
								)
							)
						),
						$actor,
						$this->permissions->limiter(),
						'confirm'
					);
				}

				$redeemed = $this->broker->redeem( $intent, $context );

				if ( $redeemed instanceof Tool_Result ) {
					$response = $this->no_cache(
						$this->respond(
							array(
								'status' => $redeemed->status,
								'result' => $redeemed->to_array(),
								'ui'     => null,
							),
							$redeemed->ok ? 200 : 409
						)
					);

					return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'mutate' );
				}

				try {
					$tool = $this->tools->get( $redeemed['tool'] );
				} catch ( Unknown_Tool_Exception $exception ) {
					unset( $exception );

					return $this->intent_unavailable( $actor );
				}

				if ( Tool_Kind::MUTATE !== $tool->get_kind() || ! $tool->requires_confirmation() ) {
					return $this->intent_unavailable( $actor );
				}

				$result = $tool->execute( $redeemed['args'], $context );
				$this->broker->remember( $redeemed['uuid'], $redeemed['tool'], $result );

				if ( $this->analytics && $result->ok ) {
					$product_id = isset( $redeemed['args']['product_id'] ) ? (int) $redeemed['args']['product_id'] : 0;
					$this->analytics->record_cart( $conversation->id, $actor->user_id, (string) $redeemed['tool'], $product_id );
				}

				$ui = null;

				if ( $result->ok && isset( $result->data['_schema'] ) && 'cart.v1' === $result->data['_schema'] ) {
					$ui = $this->ui->from_cart( $result->data );
				}

				$response = $this->no_cache(
					$this->respond(
						array(
							'status'  => $result->status,
							'tool'    => (string) $redeemed['tool'],
							'result'  => $result->to_array(),
							'ui'      => $ui,
							'message' => (string) $result->message,
						),
						$result->ok ? 200 : 409
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'mutate' );
			}
		);
	}

	/**
	 * Shared 404 for a confirmation that cannot be executed.
	 *
	 * @since 0.9.1
	 *
	 * @param \WoassistcartAi\Session\Actor $actor Actor.
	 * @return \WP_REST_Response
	 */
	private function intent_unavailable( \WoassistcartAi\Session\Actor $actor ): \WP_REST_Response {
		return $this->with_rate_limit_headers(
			$this->no_cache(
				$this->respond(
					array(
						'status' => Tool_Result::STATUS_NOT_FOUND,
						'result' => Tool_Result::not_found( 'That confirmation is no longer available.' )->to_array(),
						'ui'     => null,
					),
					404
				)
			),
			$actor,
			$this->permissions->limiter(),
			'mutate'
		);
	}
}
