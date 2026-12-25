<?php
/**
 * Answer feedback endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Feedback_Repository;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/conversations/{uuid}/feedback`
 *
 * @since 1.0.12
 */
final class Feedback_Controller extends Abstract_Controller {

	/**
	 * Sessions.
	 *
	 * @since 1.0.12
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Messages.
	 *
	 * @since 1.0.12
	 * @var Message_Repository
	 */
	private Message_Repository $messages;

	/**
	 * Feedback.
	 *
	 * @since 1.0.12
	 * @var Feedback_Repository
	 */
	private Feedback_Repository $feedback;

	/**
	 * Conversations.
	 *
	 * @since 1.0.12
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Settings.
	 *
	 * @since 1.0.12
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Permissions.
	 *
	 * @since 1.0.12
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.12
	 *
	 * @param Error_Mapper                                              $errors        Errors.
	 * @param Session_Manager                                           $sessions      Sessions.
	 * @param Message_Repository                                        $messages      Messages.
	 * @param Feedback_Repository                                       $feedback      Feedback.
	 * @param Conversation_Repository                                   $conversations Conversations.
	 * @param Settings                                                  $settings      Settings.
	 * @param Permissions                                               $permissions   Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Session_Manager $sessions,
		Message_Repository $messages,
		Feedback_Repository $feedback,
		Conversation_Repository $conversations,
		Settings $settings,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->sessions      = $sessions;
		$this->messages      = $messages;
		$this->feedback      = $feedback;
		$this->conversations = $conversations;
		$this->settings      = $settings;
		$this->permissions   = $permissions;
		$this->rest_base     = 'conversations';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')/feedback',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_feedback' ),
					'args'                => array(
						'uuid'       => $this->uuid_arg(),
						'message_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'rating'     => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'up', 'down' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Saves a shopper rating.
	 *
	 * @since 1.0.12
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				if ( ! $this->settings->get_bool( 'feedback_enabled', true ) ) {
					return new \WP_Error(
						'woassistcart_ai_feedback_disabled',
						__( 'Answer ratings are turned off.', 'woassistcart-ai' ),
						array( 'status' => 403 )
					);
				}

				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$message_id   = (int) $request->get_param( 'message_id' );
				$rating_key   = sanitize_key( (string) $request->get_param( 'rating' ) );
				$message      = $this->messages->find_in_conversation( $message_id, $conversation->id );

				if ( null === $message || Message_Repository::ROLE_ASSISTANT !== (string) ( $message['role'] ?? '' ) ) {
					return new \WP_Error(
						'woassistcart_ai_feedback_message',
						__( 'That answer could not be rated.', 'woassistcart-ai' ),
						array( 'status' => 400 )
					);
				}

				$rating = 'down' === $rating_key ? Feedback_Repository::RATING_DOWN : Feedback_Repository::RATING_UP;
				$saved  = $this->feedback->save( $conversation->id, $message_id, $rating );
				$handoff = false;

				do_action(
					'woassistcart_ai_feedback_received',
					array(
						'conversation' => $conversation->uuid,
						'message_id'   => $message_id,
						'rating'       => $saved['rating'] < 0 ? 'down' : 'up',
					)
				);

				if ( Feedback_Repository::RATING_DOWN === $rating ) {
					$this->conversations->merge_meta(
						$conversation->uuid,
						array(
							'needs_review'  => true,
							'review_reason' => 'feedback',
						)
					);
					$handoff = $this->settings->get_bool( 'handoff_enabled', true );
				}

				return $this->with_rate_limit_headers(
					$this->no_cache(
						$this->respond(
							array(
								'saved'   => true,
								'rating'  => $saved['rating'] < 0 ? 'down' : 'up',
								'handoff' => $handoff,
							)
						)
					),
					$actor,
					$this->permissions->limiter(),
					'feedback'
				);
			}
		);
	}
}
