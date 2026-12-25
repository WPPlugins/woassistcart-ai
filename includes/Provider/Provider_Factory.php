<?php
/**
 * Provider selection.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

use WoassistcartAi\Contracts\AI_Provider_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which provider serves a turn.
 *
 * Selection is a settings concern, not a caller concern: the agent loop asks for
 * "the provider" and gets whatever the store owner configured, so no calling
 * code ever hard-codes a vendor.
 *
 * @since 0.2.0
 */
final class Provider_Factory {

	/**
	 * Provider registry.
	 *
	 * @since 0.2.0
	 * @var Provider_Registry
	 */
	private Provider_Registry $registry;

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Credential store.
	 *
	 * @since 0.2.0
	 * @var Credential_Store
	 */
	private Credential_Store $credentials;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Provider_Registry $registry    Provider registry.
	 * @param Settings          $settings    Settings.
	 * @param Credential_Store  $credentials Credential store.
	 * @param Logger_Interface  $logger      Logger.
	 */
	public function __construct(
		Provider_Registry $registry,
		Settings $settings,
		Credential_Store $credentials,
		Logger_Interface $logger
	) {
		$this->registry    = $registry;
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->logger      = $logger;
	}

	/**
	 * Returns the configured primary provider ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function primary_id(): string {
		$providers = $this->settings->providers();

		return isset( $providers['primary'] ) ? sanitize_key( (string) $providers['primary'] ) : '';
	}

	/**
	 * Returns the configured fallback provider ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function fallback_id(): string {
		$providers = $this->settings->providers();

		return isset( $providers['fallback'] ) ? sanitize_key( (string) $providers['fallback'] ) : '';
	}

	/**
	 * Whether a usable provider is configured.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		$primary = $this->primary_id();

		if ( '' === $primary || ! $this->registry->has( $primary ) ) {
			return false;
		}

		// A local provider legitimately needs no credential.
		$providers = $this->settings->providers();

		if ( 'openai_compatible' === $primary && '' === trim( (string) ( $providers['base_url'] ?? '' ) ) ) {
			return false;
		}

		if ( ! empty( $providers['allow_local_host'] ) ) {
			return true;
		}

		return $this->credentials->has( $primary );
	}

	/**
	 * Returns a provider instance.
	 *
	 * @since 0.2.0
	 *
	 * @param string|null $provider_id Provider ID, or null for the configured primary.
	 * @return AI_Provider_Interface
	 * @throws Configuration_Exception When no usable provider is configured.
	 */
	public function create( ?string $provider_id = null ): AI_Provider_Interface {
		$provider_id = null === $provider_id ? $this->primary_id() : sanitize_key( $provider_id );

		if ( '' === $provider_id ) {
			throw new Configuration_Exception(
				'No AI provider is selected in the plugin settings.',
				esc_html( __( 'The assistant is not available right now.', 'woassistcart-ai' ) )
			);
		}

		$provider = $this->registry->get( $provider_id );

		/**
		 * Filters the resolved provider instance.
		 *
		 * @since 0.2.0
		 *
		 * @param AI_Provider_Interface $provider    Resolved provider.
		 * @param string                $provider_id Provider ID.
		 */
		$filtered = apply_filters( 'woassistcart_ai_provider', $provider, $provider_id );

		return $filtered instanceof AI_Provider_Interface ? $filtered : $provider;
	}

	/**
	 * Returns the fallback provider, when one is configured and distinct.
	 *
	 * @since 0.2.0
	 *
	 * @return AI_Provider_Interface|null
	 */
	public function create_fallback(): ?AI_Provider_Interface {
		$fallback = $this->fallback_id();

		if ( '' === $fallback || $fallback === $this->primary_id() || ! $this->registry->has( $fallback ) ) {
			return null;
		}

		try {
			return $this->create( $fallback );
		} catch ( Configuration_Exception $exception ) {
			$this->logger->warning(
				'Fallback AI provider could not be resolved.',
				array(
					'provider_id' => $fallback,
					'exception'   => $exception,
				)
			);

			return null;
		}
	}

	/**
	 * Returns the registry, for admin screens that list providers.
	 *
	 * @since 0.2.0
	 *
	 * @return Provider_Registry
	 */
	public function registry(): Provider_Registry {
		return $this->registry;
	}
}
