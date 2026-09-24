<?php
/**
 * Tool contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Tools\Tool_Kind;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * A single callable capability exposed to the model.
 *
 * @since 0.3.0
 */
interface Tool_Interface {

	/**
	 * Stable machine name, snake_case.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Short third-person description the model reads.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * JSON Schema (draft 2020-12 subset) for the arguments object.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function get_parameters_schema(): array;

	/**
	 * READ or MUTATE.
	 *
	 * @since 0.3.0
	 *
	 * @return Tool_Kind
	 */
	public function get_kind(): Tool_Kind;

	/**
	 * WordPress capability required, or an empty string for guest-safe tools.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_required_capability(): string;

	/**
	 * Whether this tool needs an explicit customer confirmation before it runs.
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	public function requires_confirmation(): bool;

	/**
	 * Execute with already-validated arguments.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed>      $args    Schema-validated, sanitized arguments.
	 * @param Agent_Context_Interface $context Current turn context.
	 * @return Tool_Result
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result;
}
