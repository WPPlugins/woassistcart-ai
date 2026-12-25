<?php
/**
 * MCP server for store catalog tools.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Mcp;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Contracts\Tool_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;
use WoassistcartAi\Tools\Tool_Executor;
use WoassistcartAi\Tools\Tool_Kind;

defined( 'ABSPATH' ) || exit;

/**
 * Answers MCP JSON-RPC requests with WooCommerce-backed catalog tools.
 *
 * Cart mutations, order lookups and shopper identity stay off this surface.
 * Prices and stock still come from WooCommerce.
 *
 * @since 1.0.21
 */
final class Mcp_Server {

	public const TOKEN_ID = 'mcp';

	/**
	 * Protocol versions this server can speak.
	 *
	 * @since 1.0.21
	 * @var string[]
	 */
	private const PROTOCOLS = array(
		'2024-11-05',
		'2025-03-26',
		'2025-06-18',
		'2025-11-25',
	);

	/**
	 * Catalog and knowledge tools that are safe without a shopper session.
	 *
	 * @since 1.0.21
	 * @var string[]
	 */
	private const TOOLS = array(
		'search_products',
		'list_categories',
		'get_product_details',
		'list_product_variations',
		'check_availability',
		'answer_from_product_content',
		'answer_from_store_pages',
		'answer_from_knowledge_base',
		'recommend_products',
		'compare_products',
		'list_available_coupons',
	);

	/**
	 * Settings.
	 *
	 * @since 1.0.21
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Tool registry.
	 *
	 * @since 1.0.21
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $registry;

	/**
	 * Tool executor.
	 *
	 * @since 1.0.21
	 * @var Tool_Executor
	 */
	private Tool_Executor $executor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.21
	 *
	 * @param Settings                $settings Settings.
	 * @param Tool_Registry_Interface $registry Registry.
	 * @param Tool_Executor           $executor Executor.
	 */
	public function __construct( Settings $settings, Tool_Registry_Interface $registry, Tool_Executor $executor ) {
		$this->settings = $settings;
		$this->registry = $registry;
		$this->executor = $executor;
	}

	/**
	 * Whether the merchant turned the MCP server on.
	 *
	 * @since 1.0.21
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'mcp_enabled', false );
	}

	/**
	 * Handles one JSON-RPC message or a batch.
	 *
	 * @since 1.0.21
	 *
	 * @param mixed $payload Decoded JSON body.
	 * @return array<string,mixed>|array<int,array<string,mixed>>|null Null when every message was a notification.
	 */
	public function handle( mixed $payload ): ?array {
		if ( is_array( $payload ) && $this->is_list( $payload ) ) {
			$replies = array();

			foreach ( $payload as $message ) {
				$reply = $this->handle_one( $message );
				if ( null !== $reply ) {
					$replies[] = $reply;
				}
			}

			return array() === $replies ? null : $replies;
		}

		return $this->handle_one( $payload );
	}

	/**
	 * Handles one JSON-RPC object.
	 *
	 * @since 1.0.21
	 *
	 * @param mixed $message Decoded message.
	 * @return array<string,mixed>|null
	 */
	private function handle_one( mixed $message ): ?array {
		if ( ! is_array( $message ) ) {
			return $this->error( null, -32600, 'Invalid Request' );
		}

		$id     = $message['id'] ?? null;
		$method = isset( $message['method'] ) ? (string) $message['method'] : '';
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
		$notify = ! array_key_exists( 'id', $message );

		if ( '' === $method ) {
			return $notify ? null : $this->error( $id, -32600, 'Invalid Request' );
		}

		if ( str_starts_with( $method, 'notifications/' ) ) {
			return null;
		}

		$result = match ( $method ) {
			'initialize' => $this->initialize( $params ),
			'ping'       => array(),
			'tools/list' => $this->list_tools(),
			'tools/call' => $this->call_tool( $params ),
			default      => null,
		};

		if ( null === $result ) {
			return $notify ? null : $this->error( $id, -32601, 'Method not found' );
		}

		if ( isset( $result['__error'] ) ) {
			return $notify ? null : $this->error( $id, (int) $result['__error'], (string) $result['message'] );
		}

		if ( $notify ) {
			return null;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * MCP initialize result.
	 *
	 * @since 1.0.21
	 *
	 * @param array<string,mixed> $params Client params.
	 * @return array<string,mixed>
	 */
	private function initialize( array $params ): array {
		$requested = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
		$version   = in_array( $requested, self::PROTOCOLS, true ) ? $requested : '2025-03-26';

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				'tools' => array(
					'listChanged' => false,
				),
			),
			'serverInfo'      => array(
				'name'    => 'woassistcart-ai',
				'version' => defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '1.0.21',
			),
			'instructions'    => 'Search this WooCommerce store with the listed tools. Prices, stock and product IDs come from WooCommerce. Do not invent products.',
		);
	}

	/**
	 * Lists the catalog tools exposed over MCP.
	 *
	 * @since 1.0.21
	 *
	 * @return array{tools:array<int,array<string,mixed>>}
	 */
	private function list_tools(): array {
		$context = $this->context();
		$tools   = array();

		foreach ( $this->registry->get_available( $context ) as $tool ) {
			if ( ! $this->allowed( $tool ) ) {
				continue;
			}

			$tools[] = array(
				'name'        => $tool->get_name(),
				'description' => $tool->get_description(),
				'inputSchema' => $tool->get_parameters_schema(),
			);
		}

		return array( 'tools' => $tools );
	}

	/**
	 * Runs one MCP tool call.
	 *
	 * @since 1.0.21
	 *
	 * @param array<string,mixed> $params Call params.
	 * @return array<string,mixed>
	 */
	private function call_tool( array $params ): array {
		$name = isset( $params['name'] ) ? sanitize_key( (string) $params['name'] ) : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		if ( '' === $name || ! in_array( $name, self::TOOLS, true ) ) {
			return array(
				'__error' => -32602,
				'message' => 'Unknown tool',
			);
		}

		$result = $this->executor->execute( new Tool_Call( 'mcp', $name, $args, true ), $this->context() );
		$text   = wp_json_encode( $this->plain_payload( $result->to_array() ) );
		$text   = is_string( $text ) ? $text : $result->to_json();

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			),
			'isError' => ! $result->ok,
		);
	}

	/**
	 * Whether a registered tool may be listed over MCP.
	 *
	 * @since 1.0.21
	 *
	 * @param Tool_Interface $tool Tool.
	 * @return bool
	 */
	private function allowed( Tool_Interface $tool ): bool {
		return in_array( $tool->get_name(), self::TOOLS, true )
			&& Tool_Kind::READ === $tool->get_kind()
			&& ! $tool->requires_confirmation();
	}

	/**
	 * Read-only guest context for MCP calls.
	 *
	 * @since 1.0.21
	 *
	 * @return Agent_Context
	 */
	private function context(): Agent_Context {
		return new Agent_Context(
			Actor::guest( hash_hmac( 'sha256', 'mcp', wp_salt( 'auth' ) ) ),
			0,
			'',
			'',
			'mcp',
			function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
			determine_locale(),
			true
		);
	}

	/**
	 * Decodes catalog HTML entities so MCP clients see plain prices.
	 *
	 * @since 1.0.21
	 *
	 * @param mixed $value Tool payload.
	 * @return mixed
	 */
	private function plain_payload( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		$plain = array();

		foreach ( $value as $key => $item ) {
			$plain[ $key ] = $this->plain_payload( $item );
		}

		return $plain;
	}

	/**
	 * JSON-RPC error object.
	 *
	 * @since 1.0.21
	 *
	 * @param mixed  $id      Request ID.
	 * @param int    $code    Error code.
	 * @param string $message Error message.
	 * @return array<string,mixed>
	 */
	private function error( mixed $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Whether a decoded array is a JSON list.
	 *
	 * @since 1.0.21
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private function is_list( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}

		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
