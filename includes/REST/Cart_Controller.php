<?php
/**
 * Session cart endpoints for the widget.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Contracts\Tool_Registry_Interface;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Security\Confirmation_Broker;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\Tools\Cart\Add_To_Cart_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/cart`, `POST /woassistcart-ai/v1/cart/add`, `/update`, `/remove`, `/coupon`, and `/coupon/remove`.
 *
 * Add stages a confirmation through the same broker as the AI path. Quantity,
 * remove, and shopper-typed coupons from the in-chat cart write the shopper's
 * WooCommerce session directly through {@see Cart_Service_Interface}, and only
 * after the per-session cart proof matches that session. The client cannot set
 * a price. Extra body fields are ignored.
 *
 * @since 0.9.0
 */
final class Cart_Controller extends Abstract_Controller {

	/**
	 * Cart service.
	 *
	 * @since 0.9.0
	 * @var Cart_Service_Interface
	 */
	private Cart_Service_Interface $cart;

	/**
	 * Tools.
	 *
	 * @since 0.9.0
	 * @var Tool_Registry_Interface
	 */
	private Tool_Registry_Interface $tools;

	/**
	 * Broker.
	 *
	 * @since 0.9.0
	 * @var Confirmation_Broker
	 */
	private Confirmation_Broker $broker;

	/**
	 * Sessions.
	 *
	 * @since 0.9.0
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Settings.
	 *
	 * @since 0.9.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * UI payload builder.
	 *
	 * @since 0.9.0
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 0.9.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 0.9.0
	 *
	 * @param Error_Mapper              $errors      Errors.
	 * @param Cart_Service_Interface    $cart        Cart.
	 * @param Tool_Registry_Interface   $tools       Tools.
	 * @param Confirmation_Broker       $broker      Broker.
	 * @param Session_Manager           $sessions    Sessions.
	 * @param Settings                  $settings    Settings.
	 * @param Ui_Payload                $ui          UI payload.
	 * @param Permissions               $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Cart_Service_Interface $cart,
		Tool_Registry_Interface $tools,
		Confirmation_Broker $broker,
		Session_Manager $sessions,
		Settings $settings,
		Ui_Payload $ui,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->cart        = $cart;
		$this->tools       = $tools;
		$this->broker      = $broker;
		$this->sessions    = $sessions;
		$this->settings    = $settings;
		$this->ui          = $ui;
		$this->permissions = $permissions;
		$this->rest_base   = 'cart';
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
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_cart_read' ),
					'args'                => array(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/add',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_cart_mutate' ),
					'args'                => array(
						'uuid'         => $this->uuid_arg(),
						'product_id'   => array(
							'description' => __( 'Catalog product ID.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
						'quantity'     => array(
							'description' => __( 'Quantity to add.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'default'     => 1,
							'minimum'     => 1,
							'maximum'     => 99,
						),
						'variation_id' => array(
							'description' => __( 'Variation ID for variable products.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'default'     => 0,
							'minimum'     => 0,
						),
						'attributes'   => array(
							'description' => __( 'Selected variation attributes.', 'woassistcart-ai' ),
							'type'        => 'object',
							'default'     => array(),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/update',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this->permissions, 'check_cart_session_mutate' ),
					'args'                => array(
						'cart_item_key' => $this->cart_item_key_arg(),
						'quantity'      => array(
							'description' => __( 'New line quantity. Use 0 to remove when removal is enabled.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 0,
							'maximum'     => 99,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/remove',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this->permissions, 'check_cart_session_mutate' ),
					'args'                => array(
						'cart_item_key' => $this->cart_item_key_arg(),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/coupon',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_coupon' ),
					'permission_callback' => array( $this->permissions, 'check_cart_session_mutate' ),
					'args'                => array(
						'code' => $this->coupon_code_arg(),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/coupon/remove',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'remove_coupon' ),
					'permission_callback' => array( $this->permissions, 'check_cart_session_mutate' ),
					'args'                => array(
						'code' => $this->coupon_code_arg(),
					),
				),
			)
		);
	}

	/**
	 * Current session cart.
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor    = $this->permissions->actors()->from_request( $request );
				$response = $this->with_rate_limit_headers(
					$this->cart_payload(),
					$actor,
					$this->permissions->limiter(),
					'cart'
				);

				return $response;
			}
		);
	}

	/**
	 * Updates a line quantity on the shopper's WooCommerce session cart.
	 *
	 * @since 0.15.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$quantity = (int) $request->get_param( 'quantity' );
				$key      = (string) $request->get_param( 'cart_item_key' );

				if ( 1 > $quantity ) {
					return $this->delete_line( $request, $key );
				}

				if ( ! $this->settings->is_tool_enabled( 'update_quantity' ) ) {
					// Reason code + plain-text REST message; HTML escaping belongs at render boundaries.
					// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
					throw new Cart_Exception(
						Cart_Exception::UNAVAILABLE,
						'Quantity updates are disabled.',
						__( 'Updating cart quantity is not available.', 'woassistcart-ai' )
					);
					// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
				}

				$actor = $this->permissions->actors()->from_request( $request );
				$cart  = $this->cart->update_quantity( $key, max( 1, min( 99, $quantity ) ) )->to_array();

				return $this->with_rate_limit_headers(
					$this->cart_payload( $cart ),
					$actor,
					$this->permissions->limiter(),
					'mutate'
				);
			}
		);
	}

	/**
	 * Removes a line from the shopper's WooCommerce session cart.
	 *
	 * @since 0.15.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				return $this->delete_line( $request, (string) $request->get_param( 'cart_item_key' ) );
			}
		);
	}

	/**
	 * Applies a shopper-typed coupon to the WooCommerce session cart.
	 *
	 * @since 1.0.36
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply_coupon( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$this->assert_coupons_available();

				$actor = $this->permissions->actors()->from_request( $request );
				$cart  = $this->cart->apply_coupon( (string) $request->get_param( 'code' ) )->to_array();

				return $this->with_rate_limit_headers(
					$this->cart_payload( $cart ),
					$actor,
					$this->permissions->limiter(),
					'mutate'
				);
			}
		);
	}

	/**
	 * Removes an applied coupon from the WooCommerce session cart.
	 *
	 * @since 1.0.36
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_coupon( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$this->assert_coupons_available();

				$actor = $this->permissions->actors()->from_request( $request );
				$cart  = $this->cart->remove_coupon( (string) $request->get_param( 'code' ) )->to_array();

				return $this->with_rate_limit_headers(
					$this->cart_payload( $cart ),
					$actor,
					$this->permissions->limiter(),
					'mutate'
				);
			}
		);
	}

	/**
	 * Stages an add-to-cart confirmation. Does not mutate the cart.
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				if ( ! $this->settings->is_tool_enabled( 'add_to_cart' ) ) {
					// Reason code + plain-text REST message; HTML escaping belongs at render boundaries.
					// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
					throw new Cart_Exception(
						Cart_Exception::UNAVAILABLE,
						'Add to cart is disabled.',
						__( 'Adding to cart is not available.', 'woassistcart-ai' )
					);
					// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
				}

				$actor        = $this->permissions->actors()->from_request( $request );
				$conversation = $this->sessions->get_owned( (string) $request->get_param( 'uuid' ), $actor );
				$context      = new Agent_Context(
					$actor,
					$conversation->id,
					$conversation->uuid,
					'',
					$conversation->channel,
					$conversation->currency,
					$conversation->locale,
					false
				);

				$attributes = array();
				$raw_attrs  = $request->get_param( 'attributes' );

				if ( is_array( $raw_attrs ) ) {
					foreach ( $raw_attrs as $key => $value ) {
						if ( ! is_scalar( $value ) ) {
							continue;
						}

						$attributes[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
					}
				}

				$args = array(
					'product_id' => absint( $request->get_param( 'product_id' ) ),
					'quantity'   => max( 1, min( 99, (int) $request->get_param( 'quantity' ) ) ),
				);

				$variation_id = absint( $request->get_param( 'variation_id' ) );

				if ( 0 < $variation_id ) {
					$args['variation_id'] = $variation_id;
				}

				if ( array() !== $attributes ) {
					$args['attributes'] = $attributes;
				}

				$tool = $this->tools->get( 'add_to_cart' );

				if ( ! $tool instanceof Add_To_Cart_Tool ) {
					// Reason code + plain-text REST message; HTML escaping belongs at render boundaries.
					// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
					throw new Cart_Exception(
						Cart_Exception::UNAVAILABLE,
						'Add to cart is unavailable.',
						__( 'Adding to cart is not available.', 'woassistcart-ai' )
					);
					// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
				}

				$preview = $tool->preview( $args, $context );

				if ( ! $preview->ok ) {
					$response = $this->no_cache(
						$this->respond(
							array(
								'status' => $preview->status,
								'result' => $preview->to_array(),
								'ui'     => null,
							),
							Tool_Result::STATUS_NOT_FOUND === $preview->status ? 404 : 400
						)
					);

					return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'mutate' );
				}

				$staged = $this->broker->stage( $tool, $args, $context, $preview );

				$response = $this->no_cache(
					$this->respond(
						array(
							'status' => $staged->status,
							'result' => $staged->to_array(),
							'ui'     => $this->ui->from_confirmation( $staged->data ),
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'mutate' );
			}
		);
	}

	/**
	 * Removes a line after the remove-from-cart tool is confirmed enabled.
	 *
	 * @since 0.15.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $key     Cart item key.
	 * @return \WP_REST_Response
	 */
	private function delete_line( \WP_REST_Request $request, string $key ): \WP_REST_Response {
		if ( ! $this->settings->is_tool_enabled( 'remove_from_cart' ) ) {
			// Reason code + plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Cart_Exception(
				Cart_Exception::UNAVAILABLE,
				'Cart item removal is disabled.',
				__( 'Removing cart items is not available.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$actor = $this->permissions->actors()->from_request( $request );
		$cart  = $this->cart->remove_item( $key )->to_array();

		return $this->with_rate_limit_headers(
			$this->cart_payload( $cart ),
			$actor,
			$this->permissions->limiter(),
			'mutate'
		);
	}

	/**
	 * Live cart + widget UI envelope.
	 *
	 * @since 0.15.0
	 *
	 * @param array<string,mixed>|null $cart Pre-projected cart, or null to read WooCommerce.
	 * @return \WP_REST_Response
	 */
	private function cart_payload( ?array $cart = null ): \WP_REST_Response {
		$cart = is_array( $cart ) ? $cart : $this->cart->get_cart()->to_array();

		$response = $this->no_cache(
			$this->respond(
				array(
					'cart' => $cart,
					'ui'   => $this->ui->from_cart( $cart ),
				)
			)
		);

		$this->permissions->cart_proof()->stamp( $response );

		return $response;
	}

	/**
	 * Refuses coupon writes when the tool or WooCommerce coupons are off.
	 *
	 * @since 1.0.36
	 *
	 * @return void
	 */
	private function assert_coupons_available(): void {
		$coupons_on = ! function_exists( 'wc_coupons_enabled' ) || wc_coupons_enabled();

		if ( $this->settings->is_tool_enabled( 'apply_coupon' ) && $coupons_on ) {
			return;
		}

		// Reason code + plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		throw new Cart_Exception(
			Cart_Exception::UNAVAILABLE,
			'Cart coupons are disabled.',
			__( 'Coupons are not available.', 'woassistcart-ai' )
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Shopper-typed coupon code argument.
	 *
	 * @since 1.0.36
	 *
	 * @return array<string,mixed>
	 */
	private function coupon_code_arg(): array {
		return array(
			'description'       => __( 'Existing WooCommerce coupon code typed by the shopper.', 'woassistcart-ai' ),
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * WooCommerce cart item key argument.
	 *
	 * @since 0.15.0
	 *
	 * @return array<string,mixed>
	 */
	private function cart_item_key_arg(): array {
		return array(
			'description'       => __( 'WooCommerce cart item key from GET /cart.', 'woassistcart-ai' ),
			'type'              => 'string',
			'required'          => true,
			'minLength'         => 16,
			'maxLength'         => 64,
			'validate_callback' => static fn( $value ): bool => is_string( $value ) && 1 === preg_match( '/^[a-zA-Z0-9]{16,64}$/', $value ),
			'sanitize_callback' => static fn( $value ): string => sanitize_text_field( (string) $value ),
		);
	}
}
