<?php
/**
 * OpenAI chat adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider\OpenAI;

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
 * Maps normalized requests onto OpenAI chat completions (and compatible hosts).
 *
 * @since 0.6.0
 */
class Openai_Provider extends Abstract_Provider {

	public const ID = 'openai';

	private const DEFAULT_BASE = 'https://api.openai.com';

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
		return __( 'OpenAI', 'woassistcart-ai' );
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
			new Model_Descriptor( 'gpt-4.1-mini', 'GPT-4.1 mini', 1047576, 32768, true, true ),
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
		$model    = $this->resolve_model( $request->model );
		$messages = array();

		if ( '' !== $request->system ) {
			$messages[] = array(
				'role'    => 'system',
				'content' => $request->system,
			);
		}

		foreach ( $request->messages as $message ) {
			if ( ! $message instanceof Message ) {
				continue;
			}

			$messages[] = $this->map_message( $message );
		}

		$body = array(
			'model'       => $model,
			'messages'    => $messages,
			'temperature' => $request->temperature,
			'max_tokens'  => $request->max_output_tokens,
		);

		if ( $request->has_tools() ) {
			$body['tools']       = $this->map_tools( $request->tools );
			$body['tool_choice'] = $this->map_tool_choice( $request->tool_choice );
		}

		return $body;
	}

	/**
	 * {@inheritDoc}
	 */
	public function map_response( array $raw, string $model ): Chat_Response {
		$choice = isset( $raw['choices'][0] ) && is_array( $raw['choices'][0] ) ? $raw['choices'][0] : array();
		$msg    = isset( $choice['message'] ) && is_array( $choice['message'] ) ? $choice['message'] : array();
		$text   = isset( $msg['content'] ) && is_string( $msg['content'] ) ? $msg['content'] : '';
		$calls  = array();

		if ( isset( $msg['tool_calls'] ) && is_array( $msg['tool_calls'] ) ) {
			foreach ( $msg['tool_calls'] as $index => $call ) {
				if ( ! is_array( $call ) ) {
					continue;
				}

				$function = isset( $call['function'] ) && is_array( $call['function'] ) ? $call['function'] : array();
				$name     = isset( $function['name'] ) ? (string) $function['name'] : '';
				$args     = $function['arguments'] ?? '';
				$id       = isset( $call['id'] ) && is_string( $call['id'] ) && '' !== $call['id']
					? $call['id']
					: 'call_' . (string) $index;

				if ( '' === $name ) {
					continue;
				}

				$calls[] = Tool_Call::from_vendor( $id, $name, is_string( $args ) || is_array( $args ) ? $args : '' );
			}
		}

		$finish = Finish_Reason::from_vendor( isset( $choice['finish_reason'] ) ? (string) $choice['finish_reason'] : null );

		if ( array() !== $calls ) {
			$finish = Finish_Reason::TOOL_CALLS;
		}

		$usage = $this->map_usage( $raw['usage'] ?? null, $model );

		return new Chat_Response(
			$text,
			$calls,
			$finish,
			$usage,
			isset( $raw['model'] ) && is_string( $raw['model'] ) && '' !== $raw['model'] ? $raw['model'] : $model,
			$this->get_id(),
			$this->keep_raw() ? $raw : array()
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function chat_url( string $model ): string {
		unset( $model );

		$base = $this->resolved_base_url( self::DEFAULT_BASE, array( 'api.openai.com' ) );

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
	protected function auth_headers(): array {
		if ( '' === $this->api_key ) {
			return array();
		}

		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function probe(): void {
		$base = $this->resolved_base_url( self::DEFAULT_BASE, array( 'api.openai.com' ) );
		$url  = ( '/v1' === substr( $base, -3 ) ) ? $base . '/models' : $base . '/v1/models';

		$this->http->get_json( $url, $this->auth_headers(), $this->get_id(), 15, $this->allow_local() );
	}

	/**
	 * Maps one normalized message onto OpenAI's chat shape.
	 *
	 * @since 0.6.0
	 *
	 * @param Message $message Normalized message.
	 * @return array<string,mixed>
	 */
	private function map_message( Message $message ): array {
		if ( Message::ROLE_TOOL === $message->role ) {
			return array(
				'role'         => 'tool',
				'tool_call_id' => $message->tool_call_id,
				'content'      => $message->content,
			);
		}

		if ( Message::ROLE_USER === $message->role && $message->has_image() ) {
			return array(
				'role'    => 'user',
				'content' => array(
					array(
						'type' => 'text',
						'text' => $message->content,
					),
					array(
						'type'      => 'image_url',
						'image_url' => array(
							'url' => 'data:' . $message->image_mime . ';base64,' . $message->image_base64,
						),
					),
				),
			);
		}

		$row = array(
			'role'    => Message::ROLE_ASSISTANT === $message->role ? 'assistant' : 'user',
			'content' => $message->content,
		);

		if ( Message::ROLE_ASSISTANT === $message->role && array() !== $message->tool_calls ) {
			$row['tool_calls'] = array();

			foreach ( $message->tool_calls as $call ) {
				if ( ! $call instanceof Tool_Call ) {
					continue;
				}

				$encoded = wp_json_encode( $call->arguments );

				$row['tool_calls'][] = array(
					'id'       => $call->id,
					'type'     => 'function',
					'function' => array(
						'name'      => $call->name,
						'arguments' => is_string( $encoded ) ? $encoded : '{}',
					),
				);
			}

			if ( '' === $row['content'] ) {
				$row['content'] = null;
			}
		}

		return $row;
	}

	/**
	 * Maps normalized tool specs onto OpenAI function declarations.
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

			$schema = isset( $tool['schema'] ) && is_array( $tool['schema'] ) ? $tool['schema'] : array();

			$out[] = array(
				'type'     => 'function',
				'function' => array(
					'name'        => $name,
					'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
					'parameters'  => $this->vendor_parameters_schema( $schema ),
				),
			);
		}

		return $out;
	}

	/**
	 * Maps the normalized tool-choice policy.
	 *
	 * @since 0.6.0
	 *
	 * @param string|null $choice Policy.
	 * @return string|array<string,mixed>
	 */
	private function map_tool_choice( ?string $choice ): string|array {
		if ( null === $choice || 'auto' === $choice ) {
			return 'auto';
		}

		if ( 'none' === $choice ) {
			return 'none';
		}

		return array(
			'type'     => 'function',
			'function' => array(
				'name' => $choice,
			),
		);
	}

	/**
	 * Maps vendor usage onto Usage.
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
			isset( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0,
			isset( $usage['completion_tokens'] ) ? (int) $usage['completion_tokens'] : 0,
			isset( $usage['total_tokens'] ) ? (int) $usage['total_tokens'] : 0
		);

		$models = $this->get_models();

		return isset( $models[ $model ] ) ? $record->with_cost_from( $models[ $model ] ) : $record;
	}
}
