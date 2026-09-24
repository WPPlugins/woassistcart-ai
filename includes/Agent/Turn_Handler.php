<?php
/**
 * Conversation turn orchestration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Message_Store_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Contracts\Turn_Recorder_Interface;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Language_Decision;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Provider\Message;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Sales\Sales_State_Store;
use WoassistcartAi\Search\Catalog_Search_Turn;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one shopper message through the agent loop and persists the turn.
 *
 * @since 0.6.0
 */
final class Turn_Handler {

	/**
	 * Provider factory.
	 *
	 * @since 0.6.0
	 * @var Provider_Factory
	 */
	private Provider_Factory $factory;

	/**
	 * Tool registry.
	 *
	 * @since 0.6.0
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $tools;

	/**
	 * Tool orchestrator.
	 *
	 * @since 0.6.0
	 * @var Tool_Orchestrator_Interface
	 */
	private Tool_Orchestrator_Interface $executor;

	/**
	 * Prompt composer.
	 *
	 * @since 0.6.0
	 * @var Prompt_Composer
	 */
	private Prompt_Composer $prompts;

	/**
	 * Guardrails.
	 *
	 * @since 0.6.0
	 * @var Guardrail\Guardrail_Chain
	 */
	private Guardrail\Guardrail_Chain $guardrails;

	/**
	 * Grounding builder.
	 *
	 * @since 0.6.0
	 * @var Grounding_Builder
	 */
	private Grounding_Builder $grounding;

	/**
	 * Settings.
	 *
	 * @since 0.6.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Sanitizer.
	 *
	 * @since 0.6.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Logger.
	 *
	 * @since 0.6.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Message store.
	 *
	 * @since 0.6.0
	 * @var Message_Store_Interface
	 */
	private Message_Store_Interface $messages;

	/**
	 * Sessions.
	 *
	 * @since 0.6.0
	 * @var Turn_Recorder_Interface
	 */
	private Turn_Recorder_Interface $sessions;

	/**
	 * Sales state store.
	 *
	 * @since 0.8.0
	 * @var Sales_State_Store|null
	 */
	private ?Sales_State_Store $sales;

	/**
	 * Usage repository.
	 *
	 * @since 0.2.0
	 * @var Usage_Repository|null
	 */
	private ?Usage_Repository $usage;

	/**
	 * Catalog-only turn when no AI provider is configured.
	 *
	 * @since 0.10.0
	 * @var Catalog_Search_Turn|null
	 */
	private ?Catalog_Search_Turn $catalog_turn;

	/**
	 * Response-language resolver.
	 *
	 * @since 0.16.0
	 * @var Language_Resolver
	 */
	private Language_Resolver $languages;

	/**
	 * Conversations, used to remember language on the session.
	 *
	 * @since 0.16.0
	 * @var Conversation_Repository_Interface|null
	 */
	private ?Conversation_Repository_Interface $conversations;

	/**
	 * Constructor.
	 *
	 * @since 0.6.0
	 *
	 * @param Provider_Factory                       $factory       Provider factory.
	 * @param Tool_Registry_Interface                $tools         Tools.
	 * @param Tool_Orchestrator_Interface            $executor      Orchestrator.
	 * @param Prompt_Composer                        $prompts       Prompts.
	 * @param Guardrail\Guardrail_Chain              $guardrails    Guardrails.
	 * @param Grounding_Builder                      $grounding     Grounding.
	 * @param Settings                               $settings      Settings.
	 * @param Content_Sanitizer                      $sanitizer     Sanitizer.
	 * @param Logger_Interface                       $logger        Logger.
	 * @param Message_Store_Interface                $messages      Messages.
	 * @param Turn_Recorder_Interface                $sessions      Sessions.
	 * @param Sales_State_Store|null                 $sales         Sales state store.
	 * @param Usage_Repository|null                  $usage         Usage store.
	 * @param Catalog_Search_Turn|null               $catalog_turn  No-AI catalog turn.
	 * @param Language_Resolver|null                 $languages     Language resolver.
	 * @param Conversation_Repository_Interface|null $conversations Conversation store.
	 */
	public function __construct(
		Provider_Factory $factory,
		Tool_Registry_Interface $tools,
		Tool_Orchestrator_Interface $executor,
		Prompt_Composer $prompts,
		Guardrail\Guardrail_Chain $guardrails,
		Grounding_Builder $grounding,
		Settings $settings,
		Content_Sanitizer $sanitizer,
		Logger_Interface $logger,
		Message_Store_Interface $messages,
		Turn_Recorder_Interface $sessions,
		?Sales_State_Store $sales = null,
		?Usage_Repository $usage = null,
		?Catalog_Search_Turn $catalog_turn = null,
		?Language_Resolver $languages = null,
		?Conversation_Repository_Interface $conversations = null
	) {
		$this->factory       = $factory;
		$this->tools         = $tools;
		$this->executor      = $executor;
		$this->prompts       = $prompts;
		$this->guardrails    = $guardrails;
		$this->grounding     = $grounding;
		$this->settings      = $settings;
		$this->sanitizer     = $sanitizer;
		$this->logger        = $logger;
		$this->messages      = $messages;
		$this->sessions      = $sessions;
		$this->sales         = $sales;
		$this->usage         = $usage;
		$this->catalog_turn  = $catalog_turn;
		$this->languages     = $languages ?? new Language_Resolver( $settings );
		$this->conversations = $conversations;
	}

	/**
	 * Executes one customer turn.
	 *
	 * @since 0.6.0
	 *
	 * @param Conversation        $conversation Owned conversation.
	 * @param Actor               $actor        Server-resolved actor.
	 * @param string              $message      Shopper message.
	 * @param array<string,mixed> $options      Turn options.
	 * @return Agent_Turn
	 * @throws Configuration_Exception When no provider is configured and catalog search is unavailable.
	 */
	public function handle( Conversation $conversation, Actor $actor, string $message, array $options = array() ): Agent_Turn {
		$message = $this->sanitizer->strip_controls( $message );
		$max     = max( 20, min( 4000, $this->settings->get_int( 'max_message_length', 1000 ) ) );
		$message = mb_substr( $message, 0, $max );

		$detect   = ! array_key_exists( 'detect_from_message', $options ) || (bool) $options['detect_from_message'];
		$stored   = isset( $conversation->meta[ Language_Catalog::META_KEY ] )
			? (string) $conversation->meta[ Language_Catalog::META_KEY ]
			: '';
		$language = $this->languages->resolve( $message, $stored, $detect, $conversation->locale );
		$this->remember_language( $conversation, $language );

		$state = $this->sales
			? $this->sales->load( $conversation, $message )
			: new Sales_State();

		$context = new Agent_Context(
			$actor,
			$conversation->id,
			$conversation->uuid,
			'',
			$conversation->channel,
			$conversation->currency,
			$conversation->locale,
			! $this->settings->is_tool_enabled( 'add_to_cart' ),
			$state,
			$language->code
		);

		if ( ! $this->factory->is_configured() ) {
			if ( ! $this->catalog_turn || ! $this->settings->is_tool_enabled( 'search_products' ) ) {
				$user_message = ( new Fallback_Messages( $this->settings ) )->get(
					$language->code,
					Fallback_Messages::KEY_AI_UNAVAILABLE
				);

				// Plain-text customer message for REST/JSON; HTML escaping belongs at render boundaries.
				// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new Configuration_Exception(
					'No usable AI provider is configured.',
					$user_message
				);
				// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}

			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		$runner = new Agent_Runner(
			$this->factory->create(),
			$this->tools,
			$this->executor,
			$this->prompts,
			$this->guardrails,
			$this->grounding,
			$this->settings,
			$this->sanitizer,
			$this->logger,
			$this->factory->create_fallback(),
			$this->usage
		);

		$turn = $this->with_language( $runner->run( $context, $message, $this->prior_messages( $conversation->id ) ), $language );
		$this->persist_turn( $conversation, $context, $message, $turn );

		return $turn;
	}

	/**
	 * Stores the allow-listed response language on the conversation when memory is on.
	 *
	 * @since 0.16.0
	 *
	 * @param Conversation      $conversation Conversation.
	 * @param Language_Decision $language     Decision.
	 * @return void
	 */
	private function remember_language( Conversation $conversation, Language_Decision $language ): void {
		if ( ! $this->conversations || ! $this->languages->should_persist() ) {
			return;
		}

		$this->conversations->merge_meta(
			$conversation->uuid,
			array( Language_Catalog::META_KEY => $language->code )
		);
	}

	/**
	 * Attaches language metadata for the widget and analytics.
	 *
	 * @since 0.16.0
	 *
	 * @param Agent_Turn        $turn     Turn.
	 * @param Language_Decision $language Decision.
	 * @return Agent_Turn
	 */
	private function with_language( Agent_Turn $turn, Language_Decision $language ): Agent_Turn {
		$meta                     = $turn->meta;
		$meta['language']         = $language->code;
		$meta['language_dir']     = $language->dir;
		$meta['language_source']  = $language->source;

		return new Agent_Turn( $turn->status, $turn->text, $turn->refs, $turn->products, $meta );
	}

	/**
	 * Persists the shopper and assistant rows for this turn.
	 *
	 * @since 0.10.0
	 *
	 * @param Conversation  $conversation Conversation.
	 * @param Agent_Context $context      Context.
	 * @param string        $message      Shopper message.
	 * @param Agent_Turn    $turn         Turn.
	 * @return void
	 */
	private function persist_turn( Conversation $conversation, Agent_Context $context, string $message, Agent_Turn $turn ): void {
		if ( $this->sales ) {
			$this->sales->save( $conversation->uuid, $context->get_sales_state() );
		}

		$this->messages->append(
			$conversation->id,
			Message_Repository::ROLE_USER,
			$message,
			array( 'trace_id' => $context->get_trace_id() )
		);

		$this->messages->append(
			$conversation->id,
			Message_Repository::ROLE_ASSISTANT,
			$turn->text,
			array(
				'refs'          => $turn->refs,
				'finish_reason' => $turn->status,
				'trace_id'      => $context->get_trace_id(),
			)
		);

		$this->sessions->record_turn( $conversation );
	}

	/**
	 * Builds provider-neutral history from stored user and assistant rows.
	 *
	 * @since 0.6.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return Message[]
	 */
	private function prior_messages( int $conversation_id ): array {
		$out = array();

		foreach ( $this->messages->get_recent( $conversation_id, 16 ) as $row ) {
			$role    = isset( $row['role'] ) ? (string) $row['role'] : '';
			$content = isset( $row['content'] ) ? (string) $row['content'] : '';

			if ( Message_Repository::ROLE_USER === $role ) {
				if ( false === strpos( $content, '<<shopper_message>>' ) ) {
					$content = $this->sanitizer->fence( 'shopper_message', $content );
				}

				$out[] = Message::user( $content );
				continue;
			}

			if ( Message_Repository::ROLE_ASSISTANT === $role ) {
				$out[] = Message::assistant( $content );
			}
		}

		return $out;
	}
}
