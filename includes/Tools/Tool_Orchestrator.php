<?php
/**
 * Controlled tool orchestrator.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Sales\Sales_Playbook;

defined( 'ABSPATH' ) || exit;

/**
 * Trust boundary between the model and {@see Tool_Executor}.
 *
 * The model decides which approved tool to request. This class decides whether
 * that request may run. It never maps a model string onto a PHP callable.
 *
 * @since 0.8.0
 */
final class Tool_Orchestrator implements Tool_Orchestrator_Interface {

	/**
	 * Executor that actually runs registered tools.
	 *
	 * @since 0.8.0
	 * @var Tool_Executor
	 */
	private Tool_Executor $executor;

	/**
	 * Sales playbook policy.
	 *
	 * @since 0.8.0
	 * @var Sales_Playbook
	 */
	private Sales_Playbook $playbook;

	/**
	 * Argument injection guard.
	 *
	 * @since 0.8.0
	 * @var Tool_Argument_Guard
	 */
	private Tool_Argument_Guard $arguments;

	/**
	 * Per-turn abuse counters.
	 *
	 * @since 0.8.0
	 * @var Tool_Abuse_Guard
	 */
	private Tool_Abuse_Guard $abuse;

	/**
	 * Constructor.
	 *
	 * @since 0.8.0
	 *
	 * @param Tool_Executor            $executor  Executor.
	 * @param Sales_Playbook           $playbook  Playbook.
	 * @param Tool_Argument_Guard|null $arguments Argument guard.
	 * @param Tool_Abuse_Guard|null    $abuse     Abuse guard.
	 */
	public function __construct(
		Tool_Executor $executor,
		Sales_Playbook $playbook,
		?Tool_Argument_Guard $arguments = null,
		?Tool_Abuse_Guard $abuse = null
	) {
		$this->executor  = $executor;
		$this->playbook  = $playbook;
		$this->arguments = $arguments ?? new Tool_Argument_Guard();
		$this->abuse     = $abuse ?? new Tool_Abuse_Guard();
	}

	/**
	 * {@inheritDoc}
	 */
	public function begin_turn(): void {
		$this->abuse->reset();
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( Tool_Call $call, Agent_Context_Interface $context ): Tool_Result {
		$name = Approved_Tool_Catalog::normalize( $call->name );

		if ( null === $name || ! Approved_Tool_Catalog::is_approved( $name ) ) {
			return Tool_Result::error(
				'unknown_tool',
				'That tool is not on the approved catalog. Use a listed shopping tool. Never invent a function name.'
			);
		}

		if ( $name !== $call->name ) {
			return Tool_Result::error( 'unknown_tool', 'That tool is not on the approved catalog.' );
		}

		$kind = $this->executor->kind_of_name( $name );
		$cap  = $this->abuse->refuse( $name, $kind );

		if ( $cap ) {
			return $cap;
		}

		if ( $call->arguments_decoded ) {
			$hostile = $this->arguments->inspect( $call->arguments );

			if ( null !== $hostile ) {
				return Tool_Result::error( 'invalid_arguments', $hostile );
			}
		}

		$policy = $this->playbook->refuse( $name, $call->arguments_decoded ? $call->arguments : array(), $context->get_sales_state() );

		if ( $policy ) {
			return $policy;
		}

		$this->abuse->record( $name, $kind );

		$result = $this->executor->execute( $call, $context );

		if ( $result->ok ) {
			$context->get_sales_state()->record_result( $name, $result );
		}

		return $result;
	}
}
