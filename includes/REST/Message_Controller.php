<?php
/**
 * Conversation message / turn endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Agent\Turn_Handler;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\Frontend\Quick_Actions;
use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Search\Search_Example_Generator;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/conversations/{uuid}/messages` — one assistant turn.
 *
 * @since 0.6.0
 */
final class Message_Controller extends Abstract_Controller {

	/**
	 * Turn handler.
	 *
	 * @since 0.6.0
	 * @var Turn_Handler
	 */
	private Turn_Handler $turns;

	/**
	 * Sessions.
	 *
	 * @since 0.6.0
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Structured UI builder.
	 *
	 * @since 0.9.0
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 0.6.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Quick actions.
	 *
	 * @since 0.11.0
	 * @var Quick_Actions
	 */
	private Quick_Actions $quick_actions;

	/**
	 * Provider factory.
	 *
	 * @since 0.11.0
	 * @var Provider_Factory
	 */
	private Provider_Factory $providers;

	/**
	 * Audit logger.
	 *
	 * @since 0.11.0
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * Fallback copy when AI is not configured.
	 *
	 * @since 0.16.1
	 * @var Fallback_Messages
	 */
	private Fallback_Messages $fallbacks;

	/**
	 * Dynamic catalog search examples for AI-unavailable product shortcuts.
	 *
	 * @since 0.16.2
	 * @var Search_Example_Generator|null
	 */
	private ?Search_Example_Generator $search_examples;

	/**
	 * Existing Multilingual AI resolver.
	 *
	 * @since 0.16.1
	 * @var Language_Resolver|null
	 */
	private ?Language_Resolver $languages;

	/**
	 * Constructor.
	 *
	 * @since 0.6.0
	 *
	 * @param Error_Mapper                 $errors          Errors.
	 * @param Turn_Handler                 $turns           Turn handler.
	 * @param Session_Manager              $sessions        Sessions.
	 * @param Ui_Payload                   $ui              UI payload.
	 * @param Permissions                  $permissions     Permissions.
	 * @param Quick_Actions                $quick_actions   Quick actions.
	 * @param Provider_Factory             $providers       Provider factory.
	 * @param Audit_Logger                 $audit           Audit logger.
	 * @param Fallback_Messages|null       $fallbacks       Fallback messages.
	 * @param Language_Resolver|null       $languages       Language resolver.
	 * @param Search_Example_Generator|null $search_examples Search examples.
	 */
	public function __construct(
		Error_Mapper $errors,
		Turn_Handler $turns,
		Session_Manager $sessions,
		Ui_Payload $ui,
		Permissions $permissions,
		Quick_Actions $quick_actions,
		Provider_Factory $providers,
		Audit_Logger $audit,
		?Fallback_Messages $fallbacks = null,
		?Language_Resolver $languages = null,
		?Search_Example_Generator $search_examples = null
	) {
		parent::__construct( $errors );

		$this->turns           = $turns;
		$this->sessions        = $sessions;
		$this->ui              = $ui;
		$this->permissions     = $permissions;
		$this->quick_actions   = $quick_actions;
		$this->providers       = $providers;
		$this->audit           = $audit;
		$this->fallbacks       = $fallbacks ?? new Fallback_Messages();
		$this->languages       = $languages;
		$this->search_examples = $search_examples;
		$this->rest_base       = 'conversations';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>' . Uuid::route_pattern() . ')/messages',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_conversation' ),
					'args'                => array(
						'uuid'      => $this->uuid_arg(),
						'message'   => array(
							'description'       => __( 'Shopper message.', 'woassistcart-ai' ),
							'type'              => 'string',
							'required'          => false,
							'maxLength'         => 4000,
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'action_id' => array(
							'description'       => __( 'Server-side Quick Action id.', 'woassistcart-ai' ),
							'type'              => 'string',
							'required'          => false,
							'maxLength'         => 20,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Runs one turn.
	 *
	 * @since 0.6.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$action_id    = trim( (string) $request->get_param( 'action_id' ) );

				if ( '' !== $action_id ) {
					return $this->create_from_action( $conversation, $actor, $action_id );
				}

				$message = (string) $request->get_param( 'message' );

				if ( '' === trim( $message ) ) {
					// Plain-text REST message; HTML escaping belongs at render boundaries.
					// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
					throw new \WoassistcartAi\Exceptions\Conversation_Exception(
						'Message is empty.',
						__( 'Please type a message.', 'woassistcart-ai' )
					);
					// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
				}

				$turn = $this->turns->handle( $conversation, $actor, $message );

				return $this->turn_response( $conversation, $actor, $turn );
			}
		);
	}

	/**
	 * Runs a stored AI Action. Client prompt, tools and ids are ignored.
	 *
	 * @since 0.11.0
	 *
	 * @param Conversation $conversation Owned conversation.
	 * @param Actor        $actor        Actor.
	 * @param string       $action_id    Button id.
	 * @return \WP_REST_Response
	 */
	private function create_from_action( Conversation $conversation, Actor $actor, string $action_id ): \WP_REST_Response {
		$action = $this->quick_actions->resolve_ai_action( $action_id );

		if ( null === $action ) {
			$this->audit_action( $actor, $conversation, $action_id, '', false, Audit_Repository::OUTCOME_DENIED );

			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \WoassistcartAi\Exceptions\Conversation_Exception(
				'Unknown or disabled quick action.',
				__( 'That shortcut is not available.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$kind = isset( $action['action_type'] ) ? (string) $action['action_type'] : '';

		if ( ! $this->providers->is_configured() ) {
			$this->audit_action( $actor, $conversation, (string) $action['id'], $kind, false, Audit_Repository::OUTCOME_ALLOWED );

			$stored   = isset( $conversation->meta[ Language_Catalog::META_KEY ] )
				? (string) $conversation->meta[ Language_Catalog::META_KEY ]
				: '';
			$decision = $this->languages
				? $this->languages->resolve( '', $stored, false, $conversation->locale )
				: Language_Catalog::decision( Language_Catalog::sanitize_code( $stored ), 'default' );
			$built    = $this->unavailable_action_copy( $action, $decision->code );
			$turn     = new Agent_Turn(
				Agent_Turn::STATUS_FINAL,
				$built['text'],
				array(),
				array(),
				array(
					'language'        => $decision->code,
					'language_dir'    => $decision->dir,
					'language_source' => $decision->source,
					'search_examples' => $built['examples'],
					'notice'          => 'ai_api',
				)
			);

			return $this->turn_response( $conversation, $actor, $turn );
		}

		try {
			$turn = $this->turns->handle(
				$conversation,
				$actor,
				Quick_Actions::agent_message( $action ),
				array( 'detect_from_message' => false )
			);
		} catch ( \Throwable $exception ) {
			$this->audit_action( $actor, $conversation, (string) $action['id'], $kind, false, Audit_Repository::OUTCOME_FAILED );
			throw $exception;
		}

		$this->audit_action( $actor, $conversation, (string) $action['id'], $kind, true, Audit_Repository::OUTCOME_ALLOWED );

		return $this->turn_response( $conversation, $actor, $turn );
	}

	/**
	 * @param Conversation $conversation Conversation.
	 * @param Actor        $actor        Actor.
	 * @param Agent_Turn   $turn         Turn.
	 * @return \WP_REST_Response
	 */
	private function turn_response( Conversation $conversation, Actor $actor, Agent_Turn $turn ): \WP_REST_Response {
		$data         = $turn->to_array();
		$data['ui']   = $this->ui->from_turn( $turn );
		$response     = $this->no_cache(
			$this->respond(
				array(
					'conversation' => array(
						'uuid' => $conversation->uuid,
					),
					'turn'         => $data,
				)
			)
		);

		return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'message' );
	}

	/**
	 * Unavailable AI Action copy, with optional catalog search examples.
	 *
	 * @since 0.16.2
	 *
	 * @param array<string,mixed> $action Stored action.
	 * @param string              $code   Language code.
	 * @return array{text:string,examples:string[]}
	 */
	private function unavailable_action_copy( array $action, string $code ): array {
		$unavailable = $this->fallbacks->get( $code, Fallback_Messages::KEY_AI_UNAVAILABLE );
		$examples    = array();

		if (
			$this->search_examples
			&& $this->search_examples->enabled()
			&& $this->search_examples->is_product_search_action( $action )
		) {
			$examples = $this->search_examples->examples();
		}

		if ( array() === $examples ) {
			return array(
				'text'     => $unavailable,
				'examples' => array(),
			);
		}

		$hint = $this->fallbacks->get( $code, Fallback_Messages::KEY_SEARCH_EXAMPLES_HINT );
		$text = trim( $unavailable . "\n\n" . $hint );

		return array(
			'text'     => $text,
			'examples' => $examples,
		);
	}

	/**
	 * @param Actor        $actor           Actor.
	 * @param Conversation $conversation    Conversation.
	 * @param string       $action_id       Action id.
	 * @param string       $action_type     Stored action type.
	 * @param bool         $ok              Whether the agent ran.
	 * @param string       $outcome         Audit outcome.
	 * @return void
	 */
	private function audit_action( Actor $actor, Conversation $conversation, string $action_id, string $action_type, bool $ok, string $outcome ): void {
		$this->audit->record(
			'quick_action.ai',
			$actor,
			array(
				'action_id'          => substr( $action_id, 0, 20 ),
				'action_type'        => $action_type,
				'conversation_uuid'  => $conversation->uuid,
				'ok'                 => $ok,
			),
			$outcome
		);
	}
}
