<?php
/**
 * Live chat endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\LiveChat\Live_Chat;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Shopper start/poll and admin poll for live chat.
 *
 * @since 1.0.17
 */
final class Live_Chat_Controller extends Abstract_Controller {

	/**
	 * Live chat service.
	 *
	 * @since 1.0.17
	 * @var Live_Chat
	 */
	private Live_Chat $live_chat;

	/**
	 * Sessions.
	 *
	 * @since 1.0.17
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Permissions.
	 *
	 * @since 1.0.17
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Conversations.
	 *
	 * @since 1.0.17
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Constructor.
	 *
	 * @since 1.0.17
	 *
	 * @param Error_Mapper             $errors         Errors.
	 * @param Live_Chat                $live_chat      Live chat.
	 * @param Session_Manager          $sessions       Sessions.
	 * @param Permissions              $permissions    Permissions.
	 * @param Conversation_Repository  $conversations  Conversations.
	 */
	public function __construct(
		Error_Mapper $errors,
		Live_Chat $live_chat,
		Session_Manager $sessions,
		Permissions $permissions,
		Conversation_Repository $conversations
	) {
		parent::__construct( $errors );

		$this->live_chat     = $live_chat;
		$this->sessions      = $sessions;
		$this->permissions   = $permissions;
		$this->conversations = $conversations;
		$this->rest_base     = 'conversations';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')/live-chat',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_live_chat' ),
					'args'                => array(
						'uuid'    => $this->uuid_arg(),
						'message' => array(
							'type'              => 'string',
							'required'          => false,
							'maxLength'         => 1000,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_live_chat' ),
					'args'                => array(
						'uuid'  => $this->uuid_arg(),
						'after' => array(
							'type'              => 'integer',
							'required'          => false,
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/live-inbox',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_inbox' ),
					'permission_callback' => array( $this->permissions, 'check_admin' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/live-chat/(?P<uuid>' . Uuid::route_pattern() . ')/reply',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reply_item' ),
					'permission_callback' => array( $this->permissions, 'check_admin' ),
					'args'                => array(
						'uuid'    => $this->uuid_arg(),
						'message' => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 1000,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/live-chat/(?P<uuid>' . Uuid::route_pattern() . ')',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_admin_item' ),
					'permission_callback' => array( $this->permissions, 'check_admin' ),
					'args'                => array(
						'uuid'  => $this->uuid_arg(),
						'after' => array(
							'type'              => 'integer',
							'required'          => false,
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'seen'  => array(
							'type'              => 'boolean',
							'required'          => false,
							'default'           => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Starts live chat for the shopper who owns the conversation.
	 *
	 * @since 1.0.17
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$turn         = $this->live_chat->start(
					$conversation,
					$actor,
					(string) $request->get_param( 'message' )
				);

				return $this->no_cache(
					$this->respond(
						array(
							'conversation' => array( 'uuid' => $conversation->uuid ),
							'turn'         => $turn->to_array(),
						)
					)
				);
			}
		);
	}

	/**
	 * Polls live-chat messages for the shopper.
	 *
	 * @since 1.0.17
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );

				return $this->no_cache(
					$this->respond( $this->live_chat->poll( $conversation, (int) $request->get_param( 'after' ) ) )
				);
			}
		);
	}

	/**
	 * Polls live-chat messages for a store manager.
	 *
	 * @since 1.0.17
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_admin_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$uuid         = (string) $request->get_param( 'uuid' );
				$conversation = $this->conversations->find( $uuid );

				if ( null === $conversation ) {
					return $this->respond( array( 'live_chat' => '', 'messages' => array() ) );
				}

				if ( ! empty( $request->get_param( 'seen' ) ) ) {
					$this->live_chat->mark_seen( get_current_user_id(), $uuid );
				}

				return $this->no_cache(
					$this->respond( $this->live_chat->poll( $conversation, (int) $request->get_param( 'after' ) ) )
				);
			}
		);
	}

	/**
	 * Lists open live chats for the admin dock.
	 *
	 * @since 1.0.58
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_inbox( $request ) {
		unset( $request );

		return $this->handle(
			function () {
				$threads = $this->live_chat->enabled() ? $this->live_chat->open_threads( get_current_user_id() ) : array();
				$unread  = 0;

				foreach ( $threads as $thread ) {
					$unread += (int) $thread['unread'];
				}

				return $this->no_cache(
					$this->respond(
						array(
							'enabled' => $this->live_chat->enabled(),
							'unread'  => $unread,
							'threads' => $threads,
						)
					)
				);
			}
		);
	}

	/**
	 * Stores an admin reply without leaving the current admin page.
	 *
	 * @since 1.0.58
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reply_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$uuid = (string) $request->get_param( 'uuid' );
				$ok   = $this->live_chat->reply( $uuid, (string) $request->get_param( 'message' ) );

				if ( ! $ok ) {
					return new \WP_Error(
						'woassistcart_ai_live_reply',
						__( 'Could not send that reply.', 'woassistcart-ai' ),
						array( 'status' => 400 )
					);
				}

				$this->live_chat->mark_seen( get_current_user_id(), $uuid );
				$conversation = $this->conversations->find( $uuid );

				return $this->no_cache(
					$this->respond(
						null === $conversation
							? array( 'live_chat' => '', 'messages' => array() )
							: $this->live_chat->poll( $conversation, 0 )
					)
				);
			}
		);
	}
}
