<?php
/**
 * Tool registry.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Tool_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Exceptions\Unknown_Tool_Exception;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Frozen whitelist of tools.
 *
 * @since 0.3.0
 */
final class Tool_Registry implements Tool_Registry_Interface {

	/**
	 * Registered tools.
	 *
	 * @since 0.3.0
	 * @var array<string,Tool_Interface>
	 */
	private array $tools = array();

	/**
	 * Whether further registration is forbidden.
	 *
	 * @since 0.3.0
	 * @var bool
	 */
	private bool $frozen = false;

	/**
	 * Settings.
	 *
	 * @since 0.3.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Tool_Interface $tool ): void {
		if ( $this->frozen ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Configuration_Exception(
				'Tool registration is closed for this request.',
				__( 'The assistant is not available right now.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$name = $tool->get_name();

		if ( '' === $name || $name !== sanitize_key( $name ) ) {
			throw new Configuration_Exception( 'Tool names must be snake_case keys.' );
		}

		$this->tools[ $name ] = $tool;
	}

	/**
	 * Prevents further registration.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public function freeze(): void {
		$this->frozen = true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has( string $name ): bool {
		return isset( $this->tools[ $name ] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( string $name ): Tool_Interface {
		if ( ! isset( $this->tools[ $name ] ) ) {
			throw new Unknown_Tool_Exception( sprintf( 'Unknown tool "%s".', esc_html( $name ) ) );
		}

		return $this->tools[ $name ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_available( Agent_Context_Interface $context ): array {
		$available = array();

		foreach ( $this->tools as $name => $tool ) {
			if ( ! Approved_Tool_Catalog::is_approved( $name ) ) {
				continue;
			}

			if ( Tool_Kind::MUTATE === $tool->get_kind() && $context->is_read_only() ) {
				continue;
			}

			if ( ! $this->settings->is_tool_enabled( $name ) ) {
				continue;
			}

			$capability = $tool->get_required_capability();

			if ( '' !== $capability && ! current_user_can( $capability ) ) {
				continue;
			}

			/**
			 * Filters whether a tool is available in this context.
			 *
			 * @since 0.3.0
			 *
			 * @param bool                     $available Whether the tool is available.
			 * @param Tool_Interface           $tool      Tool.
			 * @param Agent_Context_Interface $context    Context.
			 */
			if ( ! (bool) apply_filters( 'woassistcart_ai_tool_is_available', true, $tool, $context ) ) {
				continue;
			}

			$available[ $name ] = $tool;
		}

		return $available;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_specs( Agent_Context_Interface $context ): array {
		$specs = array();

		foreach ( $this->get_available( $context ) as $tool ) {
			$specs[] = array(
				'name'        => $tool->get_name(),
				'description' => $tool->get_description(),
				'schema'      => $tool->get_parameters_schema(),
			);
		}

		return $specs;
	}
}
