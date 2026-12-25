<?php
/**
 * Conversation turn orchestration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Agent\Guardrail\Competitor_Blocklist;
use WoassistcartAi\Analytics\Analytics_Service;
use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Message_Store_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Contracts\Turn_Recorder_Interface;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Knowledge\Saved_Answers;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Language_Decision;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Provider\Message;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Sales\Sales_State_Store;
use WoassistcartAi\Search\Catalog_Search_Turn;
use WoassistcartAi\Search\Followup_Intent;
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
	 * Analytics recorder.
	 *
	 * @since 1.0.10
	 * @var Analytics_Service|null
	 */
	private ?Analytics_Service $analytics;

	/**
	 * Merchant-saved answers.
	 *
	 * @since 1.0.18
	 * @var Saved_Answers|null
	 */
	private ?Saved_Answers $saved_answers;

	/**
	 * Competitor blocklist.
	 *
	 * @since 1.0.13
	 * @var Competitor_Blocklist|null
	 */
	private ?Competitor_Blocklist $blocklist;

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
	 * @param Analytics_Service|null                 $analytics     Analytics recorder.
	 * @param Saved_Answers|null                     $saved_answers Merchant-saved answers.
	 * @param Competitor_Blocklist|null              $blocklist     Competitor blocklist.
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
		?Conversation_Repository_Interface $conversations = null,
		?Analytics_Service $analytics = null,
		?Saved_Answers $saved_answers = null,
		?Competitor_Blocklist $blocklist = null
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
		$this->analytics     = $analytics;
		$this->saved_answers = $saved_answers;
		$this->blocklist     = $blocklist;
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

		$product_id = isset( $options['product_id'] ) ? absint( $options['product_id'] ) : 0;

		if ( $product_id < 1 && isset( $conversation->meta['viewing_product_id'] ) ) {
			$product_id = absint( $conversation->meta['viewing_product_id'] );
		}

		if ( $product_id > 0 ) {
			$state->remember_shown_product( $product_id );

			if ( $this->conversations ) {
				$this->conversations->merge_meta(
					$conversation->uuid,
					array( 'viewing_product_id' => $product_id )
				);
			}
		}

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
			$language->code,
			$product_id
		);

		$request_intent = Followup_Intent::from_message( $message );

		if ( $request_intent->is_order_request() ) {
			$enabled = $this->settings->get_bool( 'order_requests_enabled', true );
			$number  = $request_intent->order_number;
			$text    = $enabled
				? ( '' !== $number
					? Shopper_Copy::get( $language->code, 'order_request_form_for', $number )
					: Shopper_Copy::get( $language->code, 'order_request_form' ) )
				: Shopper_Copy::get( $language->code, 'order_request_off' );
			$meta    = $enabled
				? array(
					'open_order_request' => true,
					'order_request_type' => $request_intent->order_request_kind(),
					'order_number'       => $number,
					'search'             => array(
						'mode'     => 'native',
						'ai'       => false,
						'followup' => 'order_request',
					),
				)
				: array();
			$turn    = $this->with_language(
				new Agent_Turn(
					Agent_Turn::STATUS_FINAL,
					$text,
					array(),
					array(),
					$meta
				),
				$language
			);
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $request_intent->is_recently_viewed() && $this->catalog_turn ) {
			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $request_intent->is_buy_again() && $this->catalog_turn ) {
			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $request_intent->is_free_shipping() && $this->catalog_turn ) {
			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $request_intent->is_budget() && $this->catalog_turn ) {
			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $this->settings->get_bool( 'handoff_enabled', true ) && $request_intent->is_handoff() ) {
			$turn = $this->with_language(
				new Agent_Turn(
					Agent_Turn::STATUS_FINAL,
					Shopper_Copy::get( $language->code, 'handoff' ),
					array(),
					array(),
					array( 'handoff' => true )
				),
				$language
			);
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( $this->blocklist && $this->blocklist->mentions( $message ) ) {
			$turn = $this->with_language( $this->blocklist->blocked_turn( $language->code ), $language );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		$saved = $this->saved_answer_turn( $message );

		if ( $saved instanceof Agent_Turn ) {
			$turn = $this->with_language( $saved, $language );
			$turn = $this->apply_blocklist( $turn, $language->code );
			$this->persist_turn( $conversation, $context, $message, $turn );

			return $turn;
		}

		if ( ! $this->factory->is_configured() ) {
			$catalog_ok = $this->settings->is_tool_enabled( 'search_products' )
				|| $this->settings->is_tool_enabled( 'answer_from_store_pages' )
				|| $this->settings->is_tool_enabled( 'answer_from_knowledge_base' );

			if ( ! $this->catalog_turn || ! $catalog_ok ) {
				$user_message = ( new Fallback_Messages( $this->settings ) )->get(
					$language->code,
					Fallback_Messages::KEY_AI_UNAVAILABLE
				);

				// Plain text for the JSON error body. HTML escaping belongs at render boundaries.
				// A direct throw( new ... ) is scanned as output; a prepared exception is not.
				$exception = new Configuration_Exception(
					'No usable AI provider is configured.',
					$user_message
				);
				throw $exception;
			}

			$turn = $this->with_language( $this->catalog_turn->run( $context, $message ), $language );
			$turn = $this->apply_blocklist( $turn, $language->code );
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
		$turn = $this->apply_blocklist( $turn, $language->code );
		$this->persist_turn( $conversation, $context, $message, $turn );

		return $turn;
	}

	/**
	 * Strips blocked competitors from a finished turn.
	 *
	 * @since 1.0.13
	 *
	 * @param Agent_Turn $turn     Turn.
	 * @param string     $language Language code.
	 * @return Agent_Turn
	 */
	private function apply_blocklist( Agent_Turn $turn, string $language ): Agent_Turn {
		if ( ! $this->blocklist ) {
			return $turn;
		}

		return $this->blocklist->apply_turn( $turn, $language );
	}

	/**
	 * Returns a merchant-saved answer when the shopper repeats that question.
	 *
	 * Order, policy, buy, knowledge, and handoff messages stay on their own paths.
	 *
	 * @since 1.0.18
	 *
	 * @param string $message Shopper message.
	 * @return Agent_Turn|null
	 */
	private function saved_answer_turn( string $message ): ?Agent_Turn {
		if ( ! $this->saved_answers ) {
			return null;
		}

		$intent = Followup_Intent::from_message( $message );

		if ( $intent->is_order_status() || $intent->is_policy() || $intent->is_buy() || $intent->is_knowledge() || $intent->is_handoff() || $intent->is_coupon() || $intent->is_checkout() || $intent->is_wishlist() || $intent->is_order_request() || $intent->is_free_shipping() || $intent->is_budget() || $intent->is_buy_again() || $intent->is_recently_viewed() || $intent->is_size_guide() ) {
			return null;
		}

		if ( $this->catalog_turn && preg_match( '/\b(?:gift finder|find (?:a |me a )?gift|gift ideas?)\b/i', $message ) ) {
			return null;
		}

		$match = $this->saved_answers->match( $message );

		if ( null === $match ) {
			return null;
		}

		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			$match['answer'],
			array(),
			array(),
			array(
				'search' => array(
					'mode'     => 'native',
					'ai'       => false,
					'followup' => 'saved_answer',
				),
			)
		);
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

		if ( $this->analytics ) {
			$this->analytics->record_turn( $conversation, $turn );
		}

		do_action( 'woassistcart_ai_turn_completed', $conversation, $turn );

		if ( $this->conversations && $this->needs_review( $turn ) ) {
			$this->conversations->merge_meta(
				$conversation->uuid,
				array(
					'needs_review'  => true,
					'review_reason' => $this->review_reason( $turn ),
				)
			);
		}
	}

	/**
	 * Whether the store owner should look at this turn.
	 *
	 * @since 1.0.8
	 *
	 * @param Agent_Turn $turn Turn.
	 * @return bool
	 */
	private function needs_review( Agent_Turn $turn ): bool {
		if ( ! empty( $turn->meta['handoff'] ) ) {
			return true;
		}

		if ( Agent_Turn::STATUS_REFUSED === $turn->status ) {
			return true;
		}

		$followup = isset( $turn->meta['search']['followup'] ) ? (string) $turn->meta['search']['followup'] : '';

		if ( 'search' === $followup && array() === $turn->products ) {
			return true;
		}

		if ( 'policy' === $followup && array() === $turn->refs ) {
			return true;
		}

		$text = strtolower( $turn->text );

		foreach ( array( 'could not find', "couldn't find", 'not available', 'unavailable', 'has not added', 'no matching' ) as $needle ) {
			if ( str_contains( $text, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Short reason stored with a review flag.
	 *
	 * @since 1.0.8
	 *
	 * @param Agent_Turn $turn Turn.
	 * @return string
	 */
	private function review_reason( Agent_Turn $turn ): string {
		if ( ! empty( $turn->meta['handoff'] ) ) {
			return 'handoff';
		}

		$followup = isset( $turn->meta['search']['followup'] ) ? (string) $turn->meta['search']['followup'] : '';

		if ( 'policy' === $followup ) {
			return 'policy';
		}

		if ( 'search' === $followup ) {
			return 'search';
		}

		return 'unanswered';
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
