<?php
/**
 * Conversation lifecycle endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Privacy\Chat_Consent;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Create, read and erase a conversation.
 *
 * Turn execution lives on Message_Controller: POST /conversations/{uuid}/messages.
 *
 * @since 0.2.0
 */
final class Conversation_Controller extends Abstract_Controller {

	/**
	 * Session manager.
	 *
	 * @since 0.2.0
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Permission callbacks.
	 *
	 * @since 0.2.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * First-chat privacy consent.
	 *
	 * @since 1.0.41
	 * @var Chat_Consent|null
	 */
	private ?Chat_Consent $consent;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Error_Mapper     $errors      Error mapper.
	 * @param Session_Manager  $sessions    Session manager.
	 * @param Permissions      $permissions Permission callbacks.
	 * @param Chat_Consent|null $consent    First-chat privacy consent.
	 */
	public function __construct( Error_Mapper $errors, Session_Manager $sessions, Permissions $permissions, ?Chat_Consent $consent = null ) {
		parent::__construct( $errors );

		$this->sessions    = $sessions;
		$this->permissions = $permissions;
		$this->consent     = $consent;
		$this->rest_base   = 'conversations';
	}

	/**
	 * Registers the routes.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_create_conversation' ),
					'args'                => array(
						'channel' => array(
							'description'       => __( 'Surface the conversation starts on.', 'woassistcart-ai' ),
							'type'              => 'string',
							'default'           => 'widget',
							'enum'              => array( 'widget', 'block', 'shortcode', 'product' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'privacy_consent' => array(
							'description'       => __( 'Shopper accepted the first-chat privacy notice.', 'woassistcart-ai' ),
							'type'              => 'boolean',
							'required'          => false,
							'default'           => false,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_conversation' ),
					'args'                => array( 'uuid' => $this->uuid_arg() ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this->permissions, 'check_conversation' ),
					'args'                => array( 'uuid' => $this->uuid_arg() ),
				),
			)
		);
	}

	/**
	 * Starts a conversation and issues its ownership token.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor   = $this->permissions->actors()->from_request( $request );
				$channel = (string) $request->get_param( 'channel' );

				if ( $this->consent instanceof Chat_Consent && $this->consent->enabled() && ! $this->consent->accepted_request( $request ) ) {
					return $this->consent->missing_error();
				}

				$conversation = $this->sessions->resume_or_start( $actor, '' === $channel ? 'widget' : $channel );

				if ( $this->consent instanceof Chat_Consent && $this->consent->enabled() ) {
					$this->consent->stamp( $conversation );
				}

				$response = $this->no_cache(
					$this->respond(
						array(
							'conversation' => $conversation->to_array(),
							'token'        => $this->permissions->tokens()->issue( $conversation->uuid, $actor ),
						),
						201
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'session' );
			}
		);
	}

	/**
	 * Returns a conversation the caller owns.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );

				return $this->no_cache(
					$this->respond( array( 'conversation' => $conversation->to_array() ) )
				);
			}
		);
	}

	/**
	 * Erases a conversation at the customer's request.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor = $this->permissions->actors()->from_request( $request );
				$uuid  = (string) $request->get_param( 'uuid' );

				$erased = $this->sessions->erase( $uuid, $actor, 'customer_request' );

				return $this->no_cache(
					$this->respond(
						array(
							'deleted' => $erased,
							'uuid'    => $uuid,
						)
					)
				);
			}
		);
	}
}
