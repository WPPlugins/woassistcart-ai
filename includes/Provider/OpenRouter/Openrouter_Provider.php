<?php
/**
 * OpenRouter adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider\OpenRouter;

use WoassistcartAi\Provider\Model_Descriptor;
use WoassistcartAi\Provider\OpenAI\Openai_Provider;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI-compatible chat completions through OpenRouter.
 *
 * @since 1.0.15
 */
final class Openrouter_Provider extends Openai_Provider {

	public const ID = 'openrouter';

	private const OPENROUTER_BASE = 'https://openrouter.ai/api/v1';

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
		return __( 'OpenRouter', 'woassistcart-ai' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_model(): string {
		return 'openai/gpt-4o-mini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		$models = array(
			new Model_Descriptor( 'openai/gpt-4o-mini', 'OpenAI GPT-4o mini', 128000, 16384, true, true ),
			new Model_Descriptor( 'openai/gpt-4.1-mini', 'OpenAI GPT-4.1 mini', 1047576, 32768, true, true ),
			new Model_Descriptor( 'google/gemini-2.5-flash', 'Google Gemini 2.5 Flash', 1048576, 65536, true, true ),
			new Model_Descriptor( 'anthropic/claude-sonnet-5', 'Claude Sonnet 5', 1000000, 128000, true, true ),
			new Model_Descriptor( 'meta-llama/llama-3.3-70b-instruct', 'Llama 3.3 70B Instruct', 128000, 8192, true, true ),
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

		return $this->openrouter_base() . '/chat/completions';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function auth_headers(): array {
		$headers = parent::auth_headers();

		$headers['HTTP-Referer']                = home_url( '/' );
		$headers['X-OpenRouter-Title']          = 'WoAssistCart AI';
		$headers['X-OpenRouter-App-Visibility'] = 'hidden';

		return $headers;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function probe(): void {
		$this->http->get_json(
			$this->openrouter_base() . '/models',
			$this->auth_headers(),
			$this->get_id(),
			15,
			$this->allow_local()
		);
	}

	/**
	 * OpenRouter API origin.
	 *
	 * @since 1.0.15
	 *
	 * @return string
	 */
	private function openrouter_base(): string {
		$base = $this->resolved_base_url( self::OPENROUTER_BASE, array( 'openrouter.ai' ) );

		if ( '/chat/completions' === substr( $base, -17 ) ) {
			return substr( $base, 0, -17 );
		}

		if ( '/v1' === substr( $base, -3 ) ) {
			return $base;
		}

		return $base . '/api/v1';
	}
}
