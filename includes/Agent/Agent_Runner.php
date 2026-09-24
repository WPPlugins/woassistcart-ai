<?php
/**
 * Agent runner.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Agent\Guardrail\Guardrail_Chain;
use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\AI_Provider_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Exceptions\Provider_Exception;
use WoassistcartAi\Provider\Chat_Request;
use WoassistcartAi\Provider\Finish_Reason;
use WoassistcartAi\Provider\Message;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Bounded tool-calling loop for the sales agent and catalog tools.
 *
 * @since 0.3.0
 */
final class Agent_Runner {

	/**
	 * Hard iteration ceiling.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const MAX_ITERATIONS = 5;

	/**
	 * Maximum tool calls per round.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const MAX_TOOLS_PER_ROUND = 4;

	/**
	 * Provider.
	 *
	 * @since 0.3.0
	 * @var AI_Provider_Interface
	 */
	private AI_Provider_Interface $provider;

	/**
	 * Tool registry.
	 *
	 * @since 0.3.0
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $tools;

	/**
	 * Tool orchestrator (the only dispatch path).
	 *
	 * @since 0.3.0
	 * @var Tool_Orchestrator_Interface
	 */
	private Tool_Orchestrator_Interface $executor;

	/**
	 * Prompt composer.
	 *
	 * @since 0.3.0
	 * @var Prompt_Composer
	 */
	private Prompt_Composer $prompts;

	/**
	 * Guardrails.
	 *
	 * @since 0.3.0
	 * @var Guardrail_Chain
	 */
	private Guardrail_Chain $guardrails;

	/**
	 * Grounding builder.
	 *
	 * @since 0.3.0
	 * @var Grounding_Builder
	 */
	private Grounding_Builder $grounding;

	/**
	 * Settings.
	 *
	 * @since 0.3.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Sanitizer.
	 *
	 * @since 0.3.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Logger.
	 *
	 * @since 0.3.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Optional fallback provider used only on transport failures.
	 *
	 * @since 0.6.0
	 * @var AI_Provider_Interface|null
	 */
	private ?AI_Provider_Interface $fallback;

	/**
	 * Usage repository.
	 *
	 * @since 0.2.0
	 * @var Usage_Repository|null
	 */
	private ?Usage_Repository $usage;

	/**
	 * Conversation ID for the current turn, used when recording usage.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private int $usage_conversation_id = 0;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param AI_Provider_Interface      $provider   Provider.
	 * @param Tool_Registry_Interface    $tools      Registry.
	 * @param Tool_Orchestrator_Interface $executor   Orchestrator.
	 * @param Prompt_Composer             $prompts    Composer.
	 * @param Guardrail_Chain             $guardrails Guardrails.
	 * @param Grounding_Builder           $grounding  Grounding.
	 * @param Settings                    $settings   Settings.
	 * @param Content_Sanitizer           $sanitizer  Sanitizer.
	 * @param Logger_Interface            $logger     Logger.
	 * @param AI_Provider_Interface|null  $fallback   Fallback provider.
	 * @param Usage_Repository|null       $usage      Usage store.
	 */
	public function __construct(
		AI_Provider_Interface $provider,
		Tool_Registry_Interface $tools,
		Tool_Orchestrator_Interface $executor,
		Prompt_Composer $prompts,
		Guardrail_Chain $guardrails,
		Grounding_Builder $grounding,
		Settings $settings,
		Content_Sanitizer $sanitizer,
		Logger_Interface $logger,
		?AI_Provider_Interface $fallback = null,
		?Usage_Repository $usage = null
	) {
		$this->provider   = $provider;
		$this->tools      = $tools;
		$this->executor   = $executor;
		$this->prompts    = $prompts;
		$this->guardrails = $guardrails;
		$this->grounding  = $grounding;
		$this->settings   = $settings;
		$this->sanitizer  = $sanitizer;
		$this->logger     = $logger;
		$this->fallback   = $fallback;
		$this->usage      = $usage;
	}

	/**
	 * Runs one turn.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context         Context.
	 * @param string                  $user_message    Shopper message.
	 * @param Message[]               $prior_messages  Earlier normalized messages, oldest first.
	 * @return Agent_Turn
	 */
	public function run( Agent_Context_Interface $context, string $user_message, array $prior_messages = array() ): Agent_Turn {
		$refusal = $this->guardrails->inspect_input( $user_message, $context );

		if ( null !== $refusal ) {
			return new Agent_Turn( Agent_Turn::STATUS_REFUSED, $refusal, array(), array(), $this->ui_meta( $context ) );
		}

		$this->usage_conversation_id = $context->get_conversation_id();
		$this->executor->begin_turn();

		if ( $this->is_over_budget() ) {
			return new Agent_Turn(
				Agent_Turn::STATUS_FINAL,
				__( 'The assistant has reached its daily usage limit. Please browse the catalog or try again tomorrow.', 'woassistcart-ai' ),
				array(),
				array(),
				$this->ui_meta( $context, array( 'error' => 'budget' ) )
			);
		}

		$user_message = $this->sanitizer->strip_controls( $user_message );
		$max          = max( 20, min( 4000, $this->settings->get_int( 'max_message_length', 1000 ) ) );
		$user_message = mb_substr( $user_message, 0, $max );

		$fenced  = $this->sanitizer->fence( 'shopper_message', $user_message );
		$history = array();

		foreach ( array_slice( $prior_messages, -16 ) as $message ) {
			if ( $message instanceof Message ) {
				$history[] = $message;
			}
		}

		$history[] = Message::user( $fenced );
		$seen      = array();
		$deadline  = time() + 45;
		$providers = $this->settings->providers();
		$model     = isset( $providers['model'] ) ? (string) $providers['model'] : 'default';

		for ( $i = 1; $i <= self::MAX_ITERATIONS; $i++ ) {
			if ( time() > $deadline ) {
				break;
			}

			$request = new Chat_Request(
				$model,
				$history,
				$this->prompts->compose( $context ),
				$this->tools->to_specs( $context ),
				isset( $providers['temperature'] ) ? (float) $providers['temperature'] : 0.2,
				isset( $providers['max_output_tokens'] ) ? (int) $providers['max_output_tokens'] : 1024,
				false,
				'auto',
				isset( $providers['timeout'] ) ? (int) $providers['timeout'] : 30,
				$context->get_trace_id()
			);

			try {
				$response = $this->complete( $request );
			} catch ( \Throwable $exception ) {
				$this->logger->error(
					'Provider call failed during a catalog turn.',
					array( 'exception' => $exception )
				);

				return new Agent_Turn(
					Agent_Turn::STATUS_FINAL,
					__( 'I could not reach the assistant just now. Please try again.', 'woassistcart-ai' ),
					$context->get_refs(),
					$this->grounding->products( $context ),
					$this->ui_meta( $context, array( 'error' => 'provider' ) )
				);
			}

			if ( ! $response->finish_reason->is_tool_calls() || array() === $response->tool_calls ) {
				$text = $this->guardrails->inspect_output( $response->text, $context );

				if ( Finish_Reason::CONTENT_FILTER === $response->finish_reason ) {
					$text = __( 'I cannot answer that. Please ask about a product in this store.', 'woassistcart-ai' );
				}

				return new Agent_Turn(
					Agent_Turn::STATUS_FINAL,
					$text,
					$context->get_refs(),
					$this->grounding->products( $context ),
					$this->ui_meta( $context, array( 'iterations' => $i ) )
				);
			}

			$history[] = Message::assistant( $response->text, $response->tool_calls );

			foreach ( array_slice( $response->tool_calls, 0, self::MAX_TOOLS_PER_ROUND ) as $call ) {
				if ( ! $call instanceof Tool_Call ) {
					continue;
				}

				$signature = $call->signature();
				$seen[ $signature ] = isset( $seen[ $signature ] ) ? $seen[ $signature ] + 1 : 1;

				if ( 2 < $seen[ $signature ] ) {
					$result = Tool_Result::error(
						'repeated_call',
						'You already called this tool with these arguments. Use the previous result. Do not invent products.'
					);
				} else {
					$result = $this->executor->execute( $call, $context );
				}

				$history[] = Message::tool_result( $call->id, $call->name, $result->to_json() );

				if ( Tool_Result::STATUS_CONFIRMATION_REQUIRED === $result->status ) {
					return new Agent_Turn(
						Agent_Turn::STATUS_AWAITING_CONFIRMATION,
						(string) ( $result->message ?? __( 'Please confirm this cart change.', 'woassistcart-ai' ) ),
						$context->get_refs(),
						$this->grounding->products( $context ),
						$this->ui_meta(
							$context,
							array(
								'intent_uuid'  => isset( $result->data['intent_uuid'] ) ? (string) $result->data['intent_uuid'] : '',
								'confirmation' => $result->data,
							)
						)
					);
				}
			}
		}

		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			__( 'I could not finish that lookup. Please try a more specific product question.', 'woassistcart-ai' ),
			$context->get_refs(),
			$this->grounding->products( $context ),
			$this->ui_meta( $context, array( 'iterations' => self::MAX_ITERATIONS ) )
		);
	}

	/**
	 * Client UI fragments derived from this turn's evidence.
	 *
	 * @since 0.9.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @param array<string,mixed>     $extra   Extra meta.
	 * @return array<string,mixed>
	 */
	private function ui_meta( Agent_Context_Interface $context, array $extra = array() ): array {
		$comparison = $this->grounding->comparison( $context );
		$cart       = $this->grounding->cart( $context );

		if ( $comparison ) {
			$extra['comparison'] = $comparison;
		}

		if ( $cart ) {
			$extra['cart'] = $cart;
		}

		$orders = $this->grounding->orders( $context );

		if ( array() !== $orders ) {
			$extra['orders'] = $orders;
		}

		return $extra;
	}

	/**
	 * Calls the primary provider, then the fallback on retryable transport failures.
	 *
	 * @since 0.6.0
	 *
	 * @param Chat_Request $request Normalized request.
	 * @return \WoassistcartAi\Provider\Chat_Response
	 * @throws \Throwable When every configured provider fails.
	 */
	private function complete( Chat_Request $request ): \WoassistcartAi\Provider\Chat_Response {
		try {
			$response = $this->provider->chat( $request );
			$this->record_usage( $response, $request, false );

			return $response;
		} catch ( \Throwable $exception ) {
			if ( ! $this->fallback || ! $exception instanceof Provider_Exception || ! $exception->is_retryable() ) {
				throw $exception;
			}

			$this->logger->warning(
				'Primary AI provider failed; trying the fallback.',
				array(
					'provider_id' => $exception->get_provider_id(),
					'exception'   => $exception,
				)
			);

			$response = $this->fallback->chat( $request );
			$this->record_usage( $response, $request, true );

			return $response;
		}
	}

	/**
	 * Whether today's recorded tokens have reached the configured budget.
	 *
	 * A budget of 0 means unlimited.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	private function is_over_budget(): bool {
		if ( ! $this->usage ) {
			return false;
		}

		$budget = $this->settings->get_int( 'daily_token_budget', 200000 );

		if ( 0 >= $budget ) {
			return false;
		}

		$start = function_exists( 'wp_date' )
			? strtotime( (string) wp_date( 'Y-m-d 00:00:00' ) )
			: strtotime( gmdate( 'Y-m-d 00:00:00' ) );

		if ( false === $start ) {
			$start = time() - DAY_IN_SECONDS;
		}

		return $this->usage->tokens_since( $start ) >= $budget;
	}

	/**
	 * Persists token accounting for one provider call.
	 *
	 * @since 0.2.0
	 *
	 * @param \WoassistcartAi\Provider\Chat_Response $response     Response.
	 * @param Chat_Request                  $request      Request.
	 * @param bool                          $was_fallback Whether the fallback provider served this call.
	 * @return void
	 */
	private function record_usage( \WoassistcartAi\Provider\Chat_Response $response, Chat_Request $request, bool $was_fallback ): void {
		if ( ! $this->usage ) {
			return;
		}

		try {
			$this->usage->record(
				array(
					'conversation_id'   => $this->usage_conversation_id,
					'trace_id'          => $request->trace_id,
					'provider_id'       => '' !== $response->provider_id ? $response->provider_id : $this->provider->get_id(),
					'model'             => $response->model,
					'prompt_tokens'     => $response->usage->prompt_tokens,
					'completion_tokens' => $response->usage->completion_tokens,
					'total_tokens'      => $response->usage->total_tokens,
					'cost_micros'       => $response->usage->cost_micros,
					'was_fallback'      => $was_fallback,
				)
			);
		} catch ( \Throwable $exception ) {
			$this->logger->warning(
				'Usage row could not be written.',
				array( 'exception' => $exception )
			);
		}
	}
}
