<?php
/**
 * Anthropic Claude adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider\Claude;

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
 * Maps normalized requests onto the Anthropic Messages API.
 *
 * Thinking stays off on the listed models so the vendor-neutral agent loop can
 * round-trip tool calls without preserving Claude thinking blocks.
 *
 * @since 1.0.15
 */
final class Claude_Provider extends Abstract_Provider {

	public const ID = 'claude';

	private const DEFAULT_BASE = 'https://api.anthropic.com';

	private const API_VERSION = '2026-10-21';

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
		return __( 'Claude', 'woassistcart-ai' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_model(): string {
		return 'claude-haiku-5-5';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_models(): array {
		$models = array(
			new Model_Descriptor( 'claude-haiku-5-5', 'Claude Haiku 5.5', 1000000, 128000, true, true ),
			new Model_Descriptor( 'claude-sonnet-5', 'Claude Sonnet 5', 1000000, 128000, true, true ),
			new Model_Descriptor( 'claude-opus-5', 'Claude Opus 5', 1000000, 128000, true, true ),
			new Model_Descriptor( 'claude-haiku-4-5', 'Claude Haiku 4.5', 200000, 64000, true, true ),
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
			'model'      => $this->resolve_model( $request->model ),
			'messages'   => $this->map_messages( $request->messages ),
			'max_tokens' => $request->max_output_tokens,
			'thinking'   => array( 'type' => 'disabled' ),
		);

		if ( '' !== $request->system ) {
			$body['system'] = $request->system;
		}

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
		$blocks = isset( $raw['content'] ) && is_array( $raw['content'] ) ? $raw['content'] : array();
		$text   = '';
		$calls  = array();

		foreach ( $blocks as $index => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$type = isset( $block['type'] ) ? (string) $block['type'] : '';

			if ( 'text' === $type && isset( $block['text'] ) && is_string( $block['text'] ) ) {
				$text .= $block['text'];
			}

			if ( 'tool_use' !== $type ) {
				continue;
			}

			$name = isset( $block['name'] ) ? (string) $block['name'] : '';

			if ( '' === $name ) {
				continue;
			}

			$id   = isset( $block['id'] ) && is_string( $block['id'] ) && '' !== $block['id']
				? $block['id']
				: 'call_' . (string) $index;
			$args = isset( $block['input'] ) && is_array( $block['input'] ) ? $block['input'] : array();

			$calls[] = Tool_Call::from_vendor( $id, $name, $args );
		}

		$finish = Finish_Reason::from_vendor( isset( $raw['stop_reason'] ) ? (string) $raw['stop_reason'] : null );

		if ( array() !== $calls ) {
			$finish = Finish_Reason::TOOL_CALLS;
		}

		return new Chat_Response(
			$text,
			$calls,
			$finish,
			$this->map_usage( $raw['usage'] ?? null, $model ),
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

		return $this->endpoint_base() . '/v1/messages';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function auth_headers(): array {
		$headers = array(
			'anthropic-version' => self::API_VERSION,
		);

		if ( '' !== $this->api_key ) {
			$headers['x-api-key'] = $this->api_key;
		}

		return $headers;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function probe(): void {
		$this->http->get_json(
			$this->endpoint_base() . '/v1/models',
			$this->auth_headers(),
			$this->get_id(),
			15,
			$this->allow_local()
		);
	}

	/**
	 * Claude API origin, honouring a matching custom or local base URL.
	 *
	 * @since 1.0.15
	 *
	 * @return string
	 */
	private function endpoint_base(): string {
		return $this->resolved_base_url( self::DEFAULT_BASE, array( 'api.anthropic.com' ) );
	}

	/**
	 * Maps normalized messages onto Anthropic roles and content blocks.
	 *
	 * @since 1.0.15
	 *
	 * @param Message[] $messages Normalized messages.
	 * @return array<int,array<string,mixed>>
	 */
	private function map_messages( array $messages ): array {
		$out     = array();
		$pending = array();

		$flush_tools = static function () use ( &$out, &$pending ): void {
			if ( array() === $pending ) {
				return;
			}

			$out[]   = array(
				'role'    => 'user',
				'content' => $pending,
			);
			$pending = array();
		};

		foreach ( $messages as $message ) {
			if ( ! $message instanceof Message ) {
				continue;
			}

			if ( Message::ROLE_TOOL === $message->role ) {
				$pending[] = array(
					'type'        => 'tool_result',
					'tool_use_id' => $message->tool_call_id,
					'content'     => $message->content,
				);
				continue;
			}

			$flush_tools();

			if ( Message::ROLE_USER === $message->role ) {
				if ( $message->has_image() ) {
					$out[] = array(
						'role'    => 'user',
						'content' => array(
							array(
								'type' => 'text',
								'text' => $message->content,
							),
							array(
								'type'   => 'image',
								'source' => array(
									'type'       => 'base64',
									'media_type' => $message->image_mime,
									'data'       => $message->image_base64,
								),
							),
						),
					);
					continue;
				}

				$out[] = array(
					'role'    => 'user',
					'content' => $message->content,
				);
				continue;
			}

			$content = array();

			if ( '' !== $message->content ) {
				$content[] = array(
					'type' => 'text',
					'text' => $message->content,
				);
			}

			foreach ( $message->tool_calls as $call ) {
				if ( ! $call instanceof Tool_Call ) {
					continue;
				}

				$content[] = array(
					'type'  => 'tool_use',
					'id'    => $call->id,
					'name'  => $call->name,
					'input' => $call->arguments,
				);
			}

			if ( array() === $content ) {
				$content[] = array(
					'type' => 'text',
					'text' => '',
				);
			}

			$out[] = array(
				'role'    => 'assistant',
				'content' => $content,
			);
		}

		$flush_tools();

		return $out;
	}

	/**
	 * Maps normalized tool specs onto Anthropic tool declarations.
	 *
	 * @since 1.0.15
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
				'name'         => $name,
				'description'  => isset( $tool['description'] ) ? (string) $tool['description'] : '',
				'input_schema' => $this->vendor_parameters_schema( $schema ),
			);
		}

		return $out;
	}

	/**
	 * Maps the normalized tool-choice policy.
	 *
	 * @since 1.0.15
	 *
	 * @param string|null $choice Policy.
	 * @return array<string,string>
	 */
	private function map_tool_choice( ?string $choice ): array {
		if ( 'none' === $choice ) {
			return array( 'type' => 'none' );
		}

		if ( null !== $choice && 'auto' !== $choice && '' !== $choice ) {
			return array(
				'type' => 'tool',
				'name' => $choice,
			);
		}

		return array( 'type' => 'auto' );
	}

	/**
	 * Maps vendor usage onto Usage.
	 *
	 * @since 1.0.15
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
			isset( $usage['input_tokens'] ) ? (int) $usage['input_tokens'] : 0,
			isset( $usage['output_tokens'] ) ? (int) $usage['output_tokens'] : 0
		);

		$models = $this->get_models();

		return isset( $models[ $model ] ) ? $record->with_cost_from( $models[ $model ] ) : $record;
	}
}
