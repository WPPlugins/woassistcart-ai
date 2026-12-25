<?php
/**
 * MCP HTTP endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Mcp\Mcp_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Streamable HTTP MCP endpoint for catalog tools.
 *
 * @since 1.0.21
 */
final class Mcp_Controller extends Abstract_Controller {

	/**
	 * MCP server.
	 *
	 * @since 1.0.21
	 * @var Mcp_Server
	 */
	private Mcp_Server $server;

	/**
	 * Permissions.
	 *
	 * @since 1.0.21
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.21
	 *
	 * @param Error_Mapper $errors      Errors.
	 * @param Mcp_Server   $server      MCP server.
	 * @param Permissions  $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Mcp_Server $server, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->server      = $server;
		$this->permissions = $permissions;
		$this->rest_base   = 'mcp';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'receive' ),
					'permission_callback' => array( $this->permissions, 'check_mcp' ),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'refuse_get' ),
					'permission_callback' => array( $this->permissions, 'check_mcp' ),
				),
			)
		);

		add_filter( 'rest_pre_serve_request', array( $this, 'serve_notification' ), 10, 4 );
	}

	/**
	 * Serves an empty 202 body for MCP notifications.
	 *
	 * @since 1.0.21
	 *
	 * @param bool             $served  Whether the request was already served.
	 * @param mixed            $result  Response.
	 * @param \WP_REST_Request $request Request.
	 * @param mixed            $server  Server.
	 * @return bool
	 */
	public function serve_notification( $served, $result, $request, $server ) {
		unset( $server );

		if ( $served || ! $request instanceof \WP_REST_Request || ! $result instanceof \WP_REST_Response ) {
			return (bool) $served;
		}

		if ( 'POST' !== $request->get_method() || ! str_ends_with( (string) $request->get_route(), '/mcp' ) ) {
			return false;
		}

		if ( 202 !== $result->get_status() ) {
			return false;
		}

		status_header( 202 );

		return true;
	}

	/**
	 * Handles one MCP POST.
	 *
	 * @since 1.0.21
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function receive( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$payload = $request->get_json_params();

				if ( null === $payload ) {
					return $this->respond(
						array(
							'jsonrpc' => '2.0',
							'id'      => null,
							'error'   => array(
								'code'    => -32700,
								'message' => 'Parse error',
							),
						),
						400
					);
				}

				$reply = $this->server->handle( $payload );

				if ( null === $reply ) {
					return $this->respond( null, 202 );
				}

				return $this->respond( $reply );
			}
		);
	}

	/**
	 * Streamable HTTP GET is unused; this server answers on POST.
	 *
	 * @since 1.0.21
	 *
	 * @return \WP_Error
	 */
	public function refuse_get() {
		return new \WP_Error(
			'woassistcart_ai_mcp_method',
			__( 'This MCP server accepts POST requests.', 'woassistcart-ai' ),
			array( 'status' => 405 )
		);
	}
}
