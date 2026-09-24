<?php
/**
 * Provider registry.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

use WoassistcartAi\Contracts\AI_Provider_Interface;
use WoassistcartAi\Exceptions\Configuration_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * The set of AI vendors available to this site.
 *
 * Registration happens once, on `woassistcart_ai_register_providers`, after which the
 * registry is frozen. Freezing matters for the same reason the tool registry is
 * frozen: nothing should be able to introduce a new outbound destination in the
 * middle of a turn.
 *
 * Providers may be registered lazily so that listing them in the admin — which
 * needs only IDs and labels — does not construct every adapter, nor read every
 * credential.
 *
 * @since 0.2.0
 */
final class Provider_Registry {

	/**
	 * Lazy factories keyed by provider ID.
	 *
	 * @since 0.2.0
	 * @var array<string,callable>
	 */
	private array $factories = array();

	/**
	 * Resolved provider instances keyed by provider ID.
	 *
	 * @since 0.2.0
	 * @var array<string,AI_Provider_Interface>
	 */
	private array $resolved = array();

	/**
	 * Labels keyed by provider ID, known without resolving.
	 *
	 * @since 0.2.0
	 * @var array<string,string>
	 */
	private array $labels = array();

	/**
	 * Whether registration has closed.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	private bool $frozen = false;

	/**
	 * Registers an already-constructed provider.
	 *
	 * @since 0.2.0
	 *
	 * @param AI_Provider_Interface $provider Provider instance.
	 * @return void
	 * @throws Configuration_Exception When the registry is frozen.
	 */
	public function register( AI_Provider_Interface $provider ): void {
		$this->assert_open();

		$id = $provider->get_id();

		$this->resolved[ $id ] = $provider;
		$this->labels[ $id ]   = $provider->get_label();
	}

	/**
	 * Registers a provider that is constructed on first use.
	 *
	 * @since 0.2.0
	 *
	 * @param string   $provider_id Provider ID.
	 * @param string   $label       Human-readable label.
	 * @param callable $factory     Returns an AI_Provider_Interface.
	 * @return void
	 * @throws Configuration_Exception When the registry is frozen.
	 */
	public function register_lazy( string $provider_id, string $label, callable $factory ): void {
		$this->assert_open();

		$provider_id = sanitize_key( $provider_id );

		$this->factories[ $provider_id ] = $factory;
		$this->labels[ $provider_id ]    = $label;
	}

	/**
	 * Whether a provider is registered.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return bool
	 */
	public function has( string $provider_id ): bool {
		return isset( $this->resolved[ $provider_id ] ) || isset( $this->factories[ $provider_id ] );
	}

	/**
	 * Returns a provider.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return AI_Provider_Interface
	 * @throws Configuration_Exception When the provider is unknown or its factory misbehaves.
	 */
	public function get( string $provider_id ): AI_Provider_Interface {
		if ( isset( $this->resolved[ $provider_id ] ) ) {
			return $this->resolved[ $provider_id ];
		}

		if ( ! isset( $this->factories[ $provider_id ] ) ) {
			throw new Configuration_Exception(
				sprintf( 'AI provider "%s" is not registered.', esc_html( $provider_id ) ),
				esc_html( __( 'The assistant is not configured yet.', 'woassistcart-ai' ) )
			);
		}

		$provider = ( $this->factories[ $provider_id ] )();

		if ( ! $provider instanceof AI_Provider_Interface ) {
			throw new Configuration_Exception(
				sprintf( 'Factory for AI provider "%s" did not return an AI_Provider_Interface.', esc_html( $provider_id ) )
			);
		}

		$this->resolved[ $provider_id ] = $provider;

		return $provider;
	}

	/**
	 * Returns every registered provider ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_values( array_unique( array_merge( array_keys( $this->resolved ), array_keys( $this->factories ) ) ) );
	}

	/**
	 * Returns provider labels without constructing anything.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string>
	 */
	public function labels(): array {
		return $this->labels;
	}

	/**
	 * Closes registration.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function freeze(): void {
		$this->frozen = true;
	}

	/**
	 * Whether registration has closed.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_frozen(): bool {
		return $this->frozen;
	}

	/**
	 * Guards against late registration.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 * @throws Configuration_Exception When the registry is frozen.
	 */
	private function assert_open(): void {
		if ( $this->frozen ) {
			throw new Configuration_Exception(
				'The provider registry is frozen. Register providers on the woassistcart_ai_register_providers action.'
			);
		}
	}
}
