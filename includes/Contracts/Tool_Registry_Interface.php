<?php
/**
 * Tool registry contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Frozen whitelist of tools the model is allowed to call.
 *
 * @since 0.3.0
 */
interface Tool_Registry_Interface {

	/**
	 * Registers a tool before the registry is frozen.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Interface $tool Tool.
	 * @return void
	 */
	public function register( Tool_Interface $tool ): void;

	/**
	 * Whether a tool is registered.
	 *
	 * @since 0.3.0
	 *
	 * @param string $name Tool name.
	 * @return bool
	 */
	public function has( string $name ): bool;

	/**
	 * Returns a registered tool.
	 *
	 * @since 0.3.0
	 *
	 * @param string $name Tool name.
	 * @return Tool_Interface
	 * @throws \WoassistcartAi\Exceptions\Unknown_Tool_Exception When the name is unknown.
	 */
	public function get( string $name ): Tool_Interface;

	/**
	 * Returns tools enabled for this context, keyed by name.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Current turn context.
	 * @return array<string,Tool_Interface>
	 */
	public function get_available( Agent_Context_Interface $context ): array;

	/**
	 * Vendor-neutral tool declarations for the provider adapters.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Current turn context.
	 * @return array<int,array{name:string,description:string,schema:array<string,mixed>}>
	 */
	public function to_specs( Agent_Context_Interface $context ): array;
}
