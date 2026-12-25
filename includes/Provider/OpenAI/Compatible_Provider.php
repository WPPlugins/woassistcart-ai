<?php
/**
 * OpenAI-compatible endpoint adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider\OpenAI;

use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Provider\Model_Descriptor;

defined( 'ABSPATH' ) || exit;

/**
 * Chat completions against a merchant-supplied OpenAI-compatible host.
 *
 * @since 1.0.15
 */
final class Compatible_Provider extends Openai_Provider {

	public const ID = 'openai_compatible';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'OpenAI-compatible', 'woassistcart-ai' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_model(): string {
		return 'gpt-4o-mini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		$models = array(
			new Model_Descriptor( 'gpt-4o-mini', 'GPT-4o mini', 128000, 16384, true, true ),
			new Model_Descriptor( 'gpt-4o', 'GPT-4o', 128000, 16384, true, true ),
			new Model_Descriptor( 'llama-3.3-70b-instruct', 'Llama 3.3 70B Instruct', 128000, 8192, true, true ),
		);

		$out = array();

		foreach ( $models as $model ) {
			$out[ $model->id ] = $model;
		}

		return $out;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function chat_url( string $model ): string {
		unset( $model );

		$base = $this->compatible_base();

		if ( '/chat/completions' === substr( $base, -17 ) ) {
			return $base;
		}

		if ( '/v1' === substr( $base, -3 ) ) {
			return $base . '/chat/completions';
		}

		return $base . '/v1/chat/completions';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function probe(): void {
		$base = $this->compatible_base();
		$url  = ( '/v1' === substr( $base, -3 ) ) ? $base . '/models' : $base . '/v1/models';

		$this->http->get_json( $url, $this->auth_headers(), $this->get_id(), 15, $this->allow_local() );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function assert_ready(): void {
		parent::assert_ready();

		if ( '' === $this->configured_base_url() ) {
			throw new Configuration_Exception(
				'No base URL configured for the OpenAI-compatible provider.',
				esc_html( __( 'Enter the OpenAI-compatible base URL in AI Provider settings.', 'woassistcart-ai' ) )
			);
		}
	}

	/**
	 * Merchant-supplied compatible origin.
	 *
	 * @since 1.0.15
	 *
	 * @return string
	 * @throws Configuration_Exception When the base URL is missing.
	 */
	private function compatible_base(): string {
		$base = $this->configured_base_url();

		if ( '' === $base ) {
			throw new Configuration_Exception(
				'No base URL configured for the OpenAI-compatible provider.',
				esc_html( __( 'Enter the OpenAI-compatible base URL in AI Provider settings.', 'woassistcart-ai' ) )
			);
		}

		return $base;
	}
}
