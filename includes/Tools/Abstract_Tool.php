<?php
/**
 * Abstract tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Tool_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Defaults so a concrete read tool stays small.
 *
 * @since 0.3.0
 */
abstract class Abstract_Tool implements Tool_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_kind(): Tool_Kind {
		return Tool_Kind::READ;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_required_capability(): string {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function requires_confirmation(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	abstract public function get_name(): string;

	/**
	 * {@inheritDoc}
	 */
	abstract public function get_description(): string;

	/**
	 * {@inheritDoc}
	 */
	abstract public function get_parameters_schema(): array;

	/**
	 * {@inheritDoc}
	 */
	abstract public function execute( array $args, Agent_Context_Interface $context ): Tool_Result;

	/**
	 * Reads a positive integer argument.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $args Arguments.
	 * @param string               $key  Key.
	 * @return int
	 */
	protected function absint_arg( array $args, string $key ): int {
		return isset( $args[ $key ] ) ? max( 0, (int) $args[ $key ] ) : 0;
	}
}
