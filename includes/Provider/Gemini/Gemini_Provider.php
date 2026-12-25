<?php
/**
 * Google Gemini adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider\Gemini;

use WoassistcartAi\Provider\Abstract_Provider;
use WoassistcartAi\Provider\Chat_Request;
use WoassistcartAi\Provider\Chat_Response;
use WoassistcartAi\Provider\Finish_Reason;
use WoassistcartAi\Provider\Message;
use WoassistcartAi\Provider\Model_Descriptor;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Provider\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Maps normalized requests onto Gemini generateContent.
 *
 * @since 0.6.0
 */
final class Gemini_Provider extends Abstract_Provider {

	public const ID = 'gemini';

	private const DEFAULT_BASE = 'https://generativelanguage.googleapis.com';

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
		return __( 'Google Gemini', 'woassistcart-ai' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_model(): string {
		return 'gemini-2.0-flash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		$models = array(
			new Model_Descriptor( 'gemini-2.0-flash', 'Gemini 2.0 Flash', 1048576, 8192, true, true ),
			new Model_Descriptor( 'gemini-2.5-flash', 'Gemini 2.5 Flash', 1048576, 65536, true, true ),
			new Model_Descriptor( 'gemini-1.5-flash', 'Gemini 1.5 Flash', 1048576, 8192, true, true ),
			new Model_Descriptor( 'gemini-1.5-pro', 'Gemini 1.5 Pro', 2097152, 8192, true, true ),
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
	public function map_request( Chat_Request $request ): array {
		$body = array(
			'contents'         => $this->map_contents( $request->messages ),
			'generationConfig' => array(
				'temperature'     => $request->temperature,
				'maxOutputTokens' => $request->max_output_tokens,
			),
		);

		if ( '' !== $request->system ) {
			$body['systemInstruction'] = array(
				'parts' => array(
					array( 'text' => $request->system ),
				),
			);
		}

		if ( $request->has_tools() ) {
			$body['tools']      = array(
				array(
					'functionDeclarations' => $this->map_tools( $request->tools ),
				),
			);
			$body['toolConfig'] = array(
				'functionCallingConfig' => $this->map_tool_choice( $request->tool_choice ),
			);
		}

		return $body;
	}

	/**
	 * {@inheritDoc}
	 */
	public function map_response( array $raw, string $model ): Chat_Response {
		if ( isset( $raw['promptFeedback']['blockReason'] ) && '' !== (string) $raw['promptFeedback']['blockReason'] ) {
			return new Chat_Response(
				'',
				array(),
				Finish_Reason::CONTENT_FILTER,
				$this->map_usage( $raw['usageMetadata'] ?? null, $model ),
				$model,
				$this->get_id(),
				$this->keep_raw() ? $raw : array()
			);
		}

		$candidate = isset( $raw['candidates'][0] ) && is_array( $raw['candidates'][0] ) ? $raw['candidates'][0] : array();
		$content   = isset( $candidate['content'] ) && is_array( $candidate['content'] ) ? $candidate['content'] : array();
		$parts     = isset( $content['parts'] ) && is_array( $content['parts'] ) ? $content['parts'] : array();
		$text      = '';
		$calls     = array();

		foreach ( $parts as $index => $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}

			if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$text .= $part['text'];
			}

			if ( isset( $part['functionCall'] ) && is_array( $part['functionCall'] ) ) {
				$call = $part['functionCall'];
				$name = isset( $call['name'] ) ? (string) $call['name'] : '';

				if ( '' === $name ) {
					continue;
				}

				$args = isset( $call['args'] ) && is_array( $call['args'] ) ? $call['args'] : array();
				$id   = 'call_' . substr( hash( 'sha256', $name . '|' . (string) $index . '|' . wp_json_encode( $args ) ), 0, 16 );

				$calls[] = Tool_Call::from_vendor( $id, $name, $args );
			}
		}

		$finish = Finish_Reason::from_vendor( isset( $candidate['finishReason'] ) ? (string) $candidate['finishReason'] : null );

		if ( array() !== $calls ) {
			$finish = Finish_Reason::TOOL_CALLS;
		}

		return new Chat_Response(
			$text,
			$calls,
			$finish,
			$this->map_usage( $raw['usageMetadata'] ?? null, $model ),
			$model,
			$this->get_id(),
			$this->keep_raw() ? $raw : array()
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function chat_url( string $model ): string {
		$model = preg_replace( '#^models/#', '', $model ) ?? $model;
		$base  = $this->resolved_base_url( self::DEFAULT_BASE, array( 'generativelanguage.googleapis.com' ) );

		return $base . '/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function auth_headers(): array {
		if ( '' === $this->api_key ) {
			return array();
		}

		return array(
			'x-goog-api-key' => $this->api_key,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function probe(): void {
		$base = $this->resolved_base_url( self::DEFAULT_BASE, array( 'generativelanguage.googleapis.com' ) );

		$this->http->get_json( $base . '/v1beta/models', $this->auth_headers(), $this->get_id(), 15, $this->allow_local() );
	}

	/**
	 * Maps normalized messages onto Gemini contents.
	 *
	 * @since 0.6.0
	 *
	 * @param Message[] $messages Normalized messages.
	 * @return array<int,array<string,mixed>>
	 */
	private function map_contents( array $messages ): array {
		$contents = array();
		$pending  = array();

		$flush_tools = static function () use ( &$contents, &$pending ): void {
			if ( array() === $pending ) {
				return;
			}

			$contents[] = array(
				'role'  => 'user',
				'parts' => $pending,
			);
			$pending    = array();
		};

		foreach ( $messages as $message ) {
			if ( ! $message instanceof Message ) {
				continue;
			}

			if ( Message::ROLE_TOOL === $message->role ) {
				$pending[] = array(
					'functionResponse' => array(
						'name'     => $message->tool_name,
						'response' => $this->tool_response_object( $message->content ),
					),
				);
				continue;
			}

			$flush_tools();

			if ( Message::ROLE_USER === $message->role ) {
				$parts = array(
					array( 'text' => $message->content ),
				);

				if ( $message->has_image() ) {
					$parts[] = array(
						'inlineData' => array(
							'mimeType' => $message->image_mime,
							'data'     => $message->image_base64,
						),
					);
				}

				$contents[] = array(
					'role'  => 'user',
					'parts' => $parts,
				);
				continue;
			}

			$parts = array();

			if ( '' !== $message->content ) {
				$parts[] = array( 'text' => $message->content );
			}

			foreach ( $message->tool_calls as $call ) {
				if ( ! $call instanceof Tool_Call ) {
					continue;
				}

				$parts[] = array(
					'functionCall' => array(
						'name' => $call->name,
						'args' => $call->arguments,
					),
				);
			}

			if ( array() === $parts ) {
				$parts[] = array( 'text' => '' );
			}

			$contents[] = array(
				'role'  => 'model',
				'parts' => $parts,
			);
		}

		$flush_tools();

		return $contents;
	}

	/**
	 * Maps normalized tool specs onto Gemini functionDeclarations.
	 *
	 * @since 0.6.0
	 *
	 * @param array<int,array{name?:string,description?:string,schema?:array<string,mixed>}> $tools Tool specs.
	 * @return array<int,array<string,mixed>>
	 */
	private function map_tools( array $tools ): array {
		$out = array();

		foreach ( $tools as $tool ) {
			$name = isset( $tool['name'] ) ? (string) $tool['name'] : '';

			if ( '' === $name ) {
				continue;
			}

			$schema = isset( $tool['schema'] ) && is_array( $tool['schema'] )
				? $this->sanitize_json_schema( $tool['schema'] )
				: $this->vendor_parameters_schema( array() );

			$out[] = array(
				'name'        => $name,
				'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
				'parameters'  => $schema,
			);
		}

		return $out;
	}

	/**
	 * Maps the normalized tool-choice policy onto Gemini functionCallingConfig.
	 *
	 * @since 0.6.0
	 *
	 * @param string|null $choice Policy.
	 * @return array<string,mixed>
	 */
	private function map_tool_choice( ?string $choice ): array {
		if ( 'none' === $choice ) {
			return array( 'mode' => 'NONE' );
		}

		if ( null === $choice || 'auto' === $choice ) {
			return array( 'mode' => 'AUTO' );
		}

		return array(
			'mode'                 => 'ANY',
			'allowedFunctionNames' => array( $choice ),
		);
	}

	/**
	 * Coerces a tool-result JSON string into a Gemini response object.
	 *
	 * @since 0.6.0
	 *
	 * @param string $content Tool result JSON.
	 * @return array<string,mixed>
	 */
	private function tool_response_object( string $content ): array {
		$decoded = json_decode( $content, true );

		if ( is_array( $decoded ) && ! $this->is_list_array( $decoded ) ) {
			return $decoded;
		}

		if ( is_array( $decoded ) ) {
			return array( 'items' => $decoded );
		}

		return array( 'result' => $content );
	}

	/**
	 * Whether an array is a list (0-based sequential keys).
	 *
	 * @since 1.0.0
	 *
	 * @param array<mixed> $value Value to check.
	 * @return bool
	 */
	private function is_list_array( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}

		$expected = 0;

		foreach ( $value as $key => $_unused ) {
			if ( $key !== $expected ) {
				return false;
			}

			++$expected;
		}

		return true;
	}

	/**
	 * Maps Gemini usageMetadata onto Usage.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed  $usage Vendor usage object.
	 * @param string $model Model ID.
	 * @return Usage
	 */
	private function map_usage( mixed $usage, string $model ): Usage {
		if ( ! is_array( $usage ) ) {
			return Usage::none();
		}

		$record = new Usage(
			isset( $usage['promptTokenCount'] ) ? (int) $usage['promptTokenCount'] : 0,
			isset( $usage['candidatesTokenCount'] ) ? (int) $usage['candidatesTokenCount'] : 0,
			isset( $usage['totalTokenCount'] ) ? (int) $usage['totalTokenCount'] : 0
		);

		$models = $this->get_models();

		return isset( $models[ $model ] ) ? $record->with_cost_from( $models[ $model ] ) : $record;
	}
}
