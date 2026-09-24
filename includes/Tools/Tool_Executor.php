<?php
/**
 * Tool executor.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Data\Repository\Tool_Call_Repository;
use WoassistcartAi\Exceptions\Unknown_Tool_Exception;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Security\Confirmation_Broker;
use WoassistcartAi\Security\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Trust boundary: validate, gate, execute, wrap.
 *
 * Direct use is reserved for confirmation replay. The agent loop must go
 * through {@see Tool_Orchestrator}.
 *
 * @since 0.3.0
 */
final class Tool_Executor implements Tool_Orchestrator_Interface {

	/**
	 * Registry.
	 *
	 * @since 0.3.0
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $registry;

	/**
	 * Schema validator.
	 *
	 * @since 0.3.0
	 * @var Schema_Validator
	 */
	private Schema_Validator $validator;

	/**
	 * Capability gate.
	 *
	 * @since 0.3.0
	 * @var Capability_Gate
	 */
	private Capability_Gate $gate;

	/**
	 * Logger.
	 *
	 * @since 0.3.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Optional persistence.
	 *
	 * @since 0.3.0
	 * @var Tool_Call_Repository|null
	 */
	private ?Tool_Call_Repository $calls;

	/**
	 * Confirmation broker for mutating tools.
	 *
	 * @since 0.5.0
	 * @var Confirmation_Broker|null
	 */
	private ?Confirmation_Broker $confirmations;

	/**
	 * Redactor for persisted tool arguments.
	 *
	 * @since 1.0.0
	 * @var Redactor|null
	 */
	private ?Redactor $redactor = null;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Registry_Interface   $registry       Registry.
	 * @param Schema_Validator          $validator      Validator.
	 * @param Capability_Gate           $gate           Gate.
	 * @param Logger_Interface          $logger         Logger.
	 * @param Tool_Call_Repository|null $calls          Repository.
	 * @param Confirmation_Broker|null  $confirmations  Confirmation broker.
	 * @param Redactor|null             $redactor       Redactor for stored args.
	 */
	public function __construct(
		Tool_Registry_Interface $registry,
		Schema_Validator $validator,
		Capability_Gate $gate,
		Logger_Interface $logger,
		?Tool_Call_Repository $calls = null,
		?Confirmation_Broker $confirmations = null,
		?Redactor $redactor = null
	) {
		$this->registry      = $registry;
		$this->validator     = $validator;
		$this->gate          = $gate;
		$this->logger        = $logger;
		$this->calls         = $calls;
		$this->confirmations = $confirmations;
		$this->redactor      = $redactor;
	}

	/**
	 * {@inheritDoc}
	 */
	public function begin_turn(): void {
	}

	/**
	 * Tool kind for a registered name.
	 *
	 * @since 0.8.0
	 *
	 * @param string $name Tool name.
	 * @return Tool_Kind
	 */
	public function kind_of_name( string $name ): Tool_Kind {
		return $this->kind_of( $name );
	}

	/**
	 * Executes one model-requested tool call.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Call               $call    Untrusted call.
	 * @param Agent_Context_Interface $context Context.
	 * @return Tool_Result
	 */
	public function execute( Tool_Call $call, Agent_Context_Interface $context ): Tool_Result {
		$started = microtime( true );

		if ( ! Approved_Tool_Catalog::is_approved( $call->name ) ) {
			return $this->finish(
				$call,
				$context,
				Tool_Result::error( 'unknown_tool', 'That tool is not available. Use a listed catalog tool instead.' ),
				$started
			);
		}

		if ( ! $call->arguments_decoded ) {
			return $this->finish( $call, $context, Tool_Result::invalid_arguments( array( 'arguments: could not be decoded as JSON' ) ), $started );
		}

		try {
			$tool = $this->registry->get( $call->name );
		} catch ( Unknown_Tool_Exception $exception ) {
			unset( $exception );

			return $this->finish(
				$call,
				$context,
				Tool_Result::error( 'unknown_tool', 'That tool is not available. Use a listed catalog tool instead.' ),
				$started
			);
		}

		$refusal = $this->gate->assert( $tool, $context );

		if ( $refusal ) {
			return $this->finish( $call, $context, $refusal, $started );
		}

		$validation = $this->validator->validate( $call->arguments, $tool->get_parameters_schema() );

		if ( ! $validation->valid ) {
			return $this->finish( $call, $context, Tool_Result::invalid_arguments( $validation->errors ), $started );
		}

		try {
			if ( $tool->requires_confirmation() && $this->confirmations ) {
				$preview = $this->preview( $tool, $validation->value, $context );

				if ( ! $preview->ok || Tool_Result::STATUS_OK !== $preview->status ) {
					$result = $preview;
				} else {
					$result = $this->confirmations->stage( $tool, $validation->value, $context, $preview );
				}
			} else {
				$result = $tool->execute( $validation->value, $context );
			}
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Tool execution failed.',
				array(
					'tool'      => $tool->get_name(),
					'exception' => $exception,
				)
			);

			return $this->finish(
				$call,
				$context,
				Tool_Result::error( 'tool_failed', 'The catalog lookup failed. Do not invent products.' ),
				$started
			);
		}

		$context->add_evidence( $result );

		return $this->finish( $call, $context, $result, $started );
	}

	/**
	 * Records the call when a repository is wired.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Call               $call    Call.
	 * @param Agent_Context_Interface $context Context.
	 * @param Tool_Result              $result  Result.
	 * @param float                    $started Microtime.
	 * @return Tool_Result
	 */
	private function finish( Tool_Call $call, Agent_Context_Interface $context, Tool_Result $result, float $started ): Tool_Result {
		if ( $this->calls ) {
			try {
				$args = $call->arguments;

				if ( ! is_array( $args ) ) {
					$args = array();
				}

				if ( $this->redactor ) {
					$args = $this->redactor->redact_context( $args );
				}

				$this->calls->record(
					array(
						'conversation_id' => $context->get_conversation_id(),
						'tool_name'       => $call->name,
						'kind'            => Tool_Kind::MUTATE === $this->kind_of( $call->name ) ? 'mutate' : 'read',
						'args'            => $args,
						'result'          => $result->to_array(),
						'status'          => $result->status,
						'duration_ms'     => (int) round( ( microtime( true ) - $started ) * 1000 ),
						'trace_id'        => $context->get_trace_id(),
					)
				);
			} catch ( \Throwable $exception ) {
				$this->logger->warning(
					'Could not persist a tool-call row.',
					array( 'exception' => $exception )
				);
			}
		}

		return $result;
	}

	/**
	 * Live preview used for the confirmation card.
	 *
	 * @since 0.5.0
	 *
	 * @param \WoassistcartAi\Contracts\Tool_Interface $tool    Tool.
	 * @param array<string,mixed>              $args    Args.
	 * @param Agent_Context_Interface          $context Context.
	 * @return Tool_Result
	 */
	private function preview( \WoassistcartAi\Contracts\Tool_Interface $tool, array $args, Agent_Context_Interface $context ): Tool_Result {
		if ( is_callable( array( $tool, 'preview' ) ) ) {
			$result = $tool->preview( $args, $context );

			return $result instanceof Tool_Result ? $result : Tool_Result::error( 'tool_failed', 'The cart lookup failed.' );
		}

		return Tool_Result::ok( array( 'summary' => 'Confirm this cart change.' ) );
	}

	/**
	 * Tool kind for persistence.
	 *
	 * @since 0.5.0
	 *
	 * @param string $name Tool name.
	 * @return Tool_Kind
	 */
	private function kind_of( string $name ): Tool_Kind {
		try {
			return $this->registry->get( $name )->get_kind();
		} catch ( Unknown_Tool_Exception $exception ) {
			unset( $exception );

			return Tool_Kind::READ;
		}
	}
}
