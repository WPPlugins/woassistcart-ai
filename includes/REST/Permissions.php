<?php
/**
 * REST permission callbacks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Rate_Limiter_Interface;
use WoassistcartAi\Mcp\Mcp_Server;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Security\Nonce_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Cart_Session_Proof;

defined( 'ABSPATH' ) || exit;

/**
 * Every permission callback the plugin registers.
 *
 * No route in this plugin uses `__return_true`. Even the public callbacks check
 * that the assistant is enabled and that the actor has rate-limit headroom, and
 * conversation routes additionally prove ownership.
 *
 * @since 0.2.0
 */
final class Permissions {

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Nonce manager.
	 *
	 * @since 0.2.0
	 * @var Nonce_Manager
	 */
	private Nonce_Manager $nonces;

	/**
	 * Rate limiter.
	 *
	 * @since 0.2.0
	 * @var Rate_Limiter_Interface
	 */
	private Rate_Limiter_Interface $limiter;

	/**
	 * Actor resolver.
	 *
	 * @since 0.2.0
	 * @var Actor_Resolver
	 */
	private Actor_Resolver $actors;

	/**
	 * Conversation token service.
	 *
	 * @since 0.2.0
	 * @var Conversation_Token
	 */
	private Conversation_Token $tokens;

	/**
	 * Conversation repository.
	 *
	 * @since 0.2.0
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Per-session cart mutation proof.
	 *
	 * @since 1.0.2
	 * @var Cart_Session_Proof
	 */
	private Cart_Session_Proof $cart_proof;

	/**
	 * Credential store.
	 *
	 * @since 1.0.21
	 * @var Credential_Store|null
	 */
	private ?Credential_Store $credentials;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Settings                          $settings      Settings.
	 * @param Nonce_Manager                     $nonces        Nonce manager.
	 * @param Rate_Limiter_Interface            $limiter       Rate limiter.
	 * @param Actor_Resolver                    $actors        Actor resolver.
	 * @param Conversation_Token                $tokens        Conversation token service.
	 * @param Conversation_Repository_Interface $conversations Conversation repository.
	 * @param Cart_Session_Proof                $cart_proof    Per-session cart mutation proof.
	 * @param Credential_Store|null             $credentials   Credential store.
	 */
	public function __construct(
		Settings $settings,
		Nonce_Manager $nonces,
		Rate_Limiter_Interface $limiter,
		Actor_Resolver $actors,
		Conversation_Token $tokens,
		Conversation_Repository_Interface $conversations,
		Cart_Session_Proof $cart_proof,
		?Credential_Store $credentials = null
	) {
		$this->settings      = $settings;
		$this->nonces        = $nonces;
		$this->limiter       = $limiter;
		$this->actors        = $actors;
		$this->tokens        = $tokens;
		$this->conversations = $conversations;
		$this->cart_proof    = $cart_proof;
		$this->credentials   = $credentials;
	}

	/**
	 * Guards the widget bootstrap endpoint.
	 *
	 * This route deliberately does *not* require a nonce, because it is where
	 * the widget obtains one: the shell renders with no nonce so it can be
	 * page-cached, and a cached stale nonce is the classic cause of every
	 * anonymous visitor getting a 401. Issuing a fresh nonce to an anonymous
	 * caller grants nothing, since nonces are bound to that caller's own
	 * session. The route stays read-only, exposes no secrets, and is
	 * rate-limited.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_config( \WP_REST_Request $request ) {
		$enabled = $this->assert_enabled();

		if ( is_wp_error( $enabled ) ) {
			return $this->filter( $enabled, 'config', $request );
		}

		return $this->filter( $this->assert_rate_limit( 'config' ), 'config', $request );
	}

	/**
	 * Guards conversation creation.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_create_conversation( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'session' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'conversations.create', $request );
			}
		}

		return $this->filter( true, 'conversations.create', $request );
	}

	/**
	 * Guards routes that act on an existing conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_conversation( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'message' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'conversations.read', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'conversations.read', $request );
	}

	/**
	 * Guards shopper live-chat start and poll.
	 *
	 * @since 1.0.17
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_live_chat( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'live_chat' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'live_chat', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'live_chat', $request );
	}

	/**
	 * Guards the MCP catalog endpoint.
	 *
	 * @since 1.0.21
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_mcp( \WP_REST_Request $request ) {
		$enabled = $this->assert_enabled();

		if ( is_wp_error( $enabled ) ) {
			return $this->filter( $enabled, 'mcp', $request );
		}

		if ( ! $this->settings->get_bool( 'mcp_enabled', false ) ) {
			return $this->filter(
				new \WP_Error(
					'woassistcart_ai_mcp_disabled',
					__( 'The MCP server is turned off.', 'woassistcart-ai' ),
					array( 'status' => 403 )
				),
				'mcp',
				$request
			);
		}

		$token = $this->mcp_token( $request );
		$saved = $this->credentials_token();

		if ( '' === $saved || '' === $token || ! hash_equals( $saved, $token ) ) {
			return $this->filter(
				new \WP_Error(
					'woassistcart_ai_mcp_unauthorized',
					__( 'This MCP request is not allowed.', 'woassistcart-ai' ),
					array( 'status' => 401 )
				),
				'mcp',
				$request
			);
		}

		return $this->filter( $this->assert_rate_limit( 'mcp' ), 'mcp', $request );
	}

	/**
	 * Reads the MCP bearer token from the request.
	 *
	 * @since 1.0.21
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private function mcp_token( \WP_REST_Request $request ): string {
		$header = (string) $request->get_header( 'authorization' );

		if ( str_starts_with( strtolower( $header ), 'bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}

		return trim( (string) $request->get_header( 'x_woassistcart_ai_mcp_token' ) );
	}

	/**
	 * Saved MCP token, or an empty string.
	 *
	 * @since 1.0.21
	 *
	 * @return string
	 */
	private function credentials_token(): string {
		return $this->credentials ? $this->credentials->get( Mcp_Server::TOKEN_ID ) : '';
	}

	/**
	 * Guards WhatsApp and Telegram webhooks.
	 *
	 * @since 1.0.20
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_channel( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_rate_limit( 'channel' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'channel', $request );
			}
		}

		return $this->filter( true, 'channel', $request );
	}

	/**
	 * Guards human handoff.
	 *
	 * @since 1.0.8
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_handoff( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'handoff' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'handoff', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'handoff', $request );
	}

	/**
	 * Guards cancel and refund requests.
	 *
	 * @since 1.0.25
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_order_request( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'order_request' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'order_request', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'order_request', $request );
	}

	/**
	 * Guards confirmation of a staged cart mutation.
	 *
	 * @since 0.5.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_confirm( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'confirm' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'confirm', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'confirm', $request );
	}

	/**
	 * Guards live product-card refresh.
	 *
	 * @since 0.4.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_product_refresh( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'refresh' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'products.refresh', $request );
			}
		}

		return $this->filter( true, 'products.refresh', $request );
	}

	/**
	 * Guards lazy recommendation reads.
	 *
	 * @since 0.14.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_recommendations( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'recommend' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'products.recommendations', $request );
			}
		}

		return $this->filter( true, 'products.recommendations', $request );
	}

	/**
	 * Guards the storefront search panel.
	 *
	 * @since 1.0.6
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_catalog_search( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'catalog_search' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'products.search', $request );
			}
		}

		return $this->filter( true, 'products.search', $request );
	}

	/**
	 * Guards back-in-stock alert subscriptions.
	 *
	 * @since 0.10.2
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_stock_alert( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'stock_alert' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'stock.alerts', $request );
			}
		}

		return $this->filter( true, 'stock.alerts', $request );
	}

	/**
	 * Guards recently viewed reads and writes.
	 *
	 * @since 1.0.28
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_recently_viewed( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'recent' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'recently_viewed', $request );
			}
		}

		return $this->filter( true, 'recently_viewed', $request );
	}

	/**
	 * Guards wishlist reads and writes.
	 *
	 * @since 1.0.23
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_wishlist( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'wishlist' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'wishlist', $request );
			}
		}

		return $this->filter( true, 'wishlist', $request );
	}

	/**
	 * Guards shopper answer ratings.
	 *
	 * @since 1.0.12
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_feedback( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'feedback' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'feedback', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'feedback', $request );
	}

	/**
	 * Guards lead capture submissions.
	 *
	 * @since 1.0.10
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_lead( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'lead' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'leads', $request );
			}
		}

		return $this->filter( true, 'leads', $request );
	}

	/**
	 * Guards photo catalog search.
	 *
	 * @since 1.0.13
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_image_search( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'image_search' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'image.search', $request );
			}
		}

		return $this->filter( true, 'image.search', $request );
	}

	/**
	 * Guards a live cart read.
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_cart_read( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'cart' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'cart.read', $request );
			}
		}

		return $this->filter( true, 'cart.read', $request );
	}

	/**
	 * Guards a widget-initiated cart mutation (stage only).
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_cart_mutate( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'mutate' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'cart.mutate', $request );
			}
		}

		return $this->filter( $this->assert_ownership( $request ), 'cart.mutate', $request );
	}

	/**
	 * Guards a shopper-initiated WooCommerce session cart mutation.
	 *
	 * Quantity and remove from the in-chat cart act on the current WooCommerce
	 * session, not a conversation-staged AI confirmation. The shared `wp_rest`
	 * guest nonce is not treated as ownership: the caller must also present
	 * the secret stored in that same session.
	 *
	 * @since 0.15.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_cart_session_mutate( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'mutate' ), $this->assert_cart_session_proof( $request ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'cart.session_mutate', $request );
			}
		}

		return $this->filter( true, 'cart.session_mutate', $request );
	}

	/**
	 * Guards the in-chat checkout snapshot.
	 *
	 * @since 1.0.22
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_checkout_read( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'checkout' ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'checkout.read', $request );
			}
		}

		return $this->filter( true, 'checkout.read', $request );
	}

	/**
	 * Guards placing an order from the in-chat checkout form.
	 *
	 * @since 1.0.22
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_checkout_place( \WP_REST_Request $request ) {
		foreach ( array( $this->assert_enabled(), $this->assert_nonce( $request ), $this->assert_rate_limit( 'checkout' ), $this->assert_cart_session_proof( $request ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'checkout.place', $request );
			}
		}

		return $this->filter( true, 'checkout.place', $request );
	}

	/**
	 * Guards operational admin routes.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_admin( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $this->filter( $this->forbidden(), 'admin', $request );
		}

		foreach ( array( $this->assert_nonce( $request ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'admin', $request );
			}
		}

		return $this->filter( true, 'admin', $request );
	}

	/**
	 * Guards admin routes that touch secrets.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_admin_secrets( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->filter( $this->forbidden(), 'admin.secrets', $request );
		}

		foreach ( array( $this->assert_nonce( $request ) ) as $check ) {
			if ( is_wp_error( $check ) ) {
				return $this->filter( $check, 'admin.secrets', $request );
			}
		}

		return $this->filter( true, 'admin.secrets', $request );
	}

	/**
	 * Returns the actor resolver, for controllers.
	 *
	 * @since 0.2.0
	 *
	 * @return Actor_Resolver
	 */
	public function actors(): Actor_Resolver {
		return $this->actors;
	}

	/**
	 * Returns the rate limiter, for response headers.
	 *
	 * @since 0.2.0
	 *
	 * @return Rate_Limiter_Interface
	 */
	public function limiter(): Rate_Limiter_Interface {
		return $this->limiter;
	}

	/**
	 * Returns the conversation token service, for controllers.
	 *
	 * @since 0.2.0
	 *
	 * @return Conversation_Token
	 */
	public function tokens(): Conversation_Token {
		return $this->tokens;
	}

	/**
	 * Returns the cart-session proof service, for controllers that issue it.
	 *
	 * @since 1.0.2
	 *
	 * @return Cart_Session_Proof
	 */
	public function cart_proof(): Cart_Session_Proof {
		return $this->cart_proof;
	}

	/**
	 * Checks that the assistant is switched on.
	 *
	 * @since 0.2.0
	 *
	 * @return true|\WP_Error
	 */
	private function assert_enabled() {
		if ( $this->settings->is_enabled( 'rest' ) ) {
			return true;
		}

		return new \WP_Error(
			'woassistcart_ai_disabled',
			__( 'The assistant is unavailable.', 'woassistcart-ai' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Checks the per-session cart proof.
	 *
	 * A valid `wp_rest` nonce is still required. For guests that nonce is
	 * shared, so it cannot prove that this browser owns the WooCommerce
	 * session whose cart is about to change.
	 *
	 * @since 1.0.2
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	private function assert_cart_session_proof( \WP_REST_Request $request ) {
		$proof = $request->get_header( Cart_Session_Proof::HEADER );

		if ( is_string( $proof ) && $this->cart_proof->verify( $proof ) ) {
			return true;
		}

		return new \WP_Error(
			'woassistcart_ai_cart_session',
			__( 'Your cart session expired. Please reload the page.', 'woassistcart-ai' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Checks the CSRF nonce.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	private function assert_nonce( \WP_REST_Request $request ) {
		if ( $this->nonces->verify( $request ) ) {
			return true;
		}

		return new \WP_Error(
			'woassistcart_ai_bad_nonce',
			__( 'Your session expired. Please reload the page.', 'woassistcart-ai' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Checks rate-limit headroom for a bucket.
	 *
	 * @since 0.2.0
	 *
	 * @param string $bucket Bucket name.
	 * @return true|\WP_Error
	 */
	private function assert_rate_limit( string $bucket ) {
		$actor = $this->actors->current();

		if ( $this->limiter->allow( $actor, $bucket ) ) {
			return true;
		}

		return new \WP_Error(
			'woassistcart_ai_rate_limited',
			__( 'Too many requests. Please wait a moment and try again.', 'woassistcart-ai' ),
			array(
				'status'      => 429,
				'retry_after' => $this->limiter->retry_after( $actor, $bucket ),
			)
		);
	}

	/**
	 * Checks the conversation token and the stored owner.
	 *
	 * Both are required: the token proves the browser was handed this
	 * conversation, and the repository check proves the row still belongs to
	 * this actor. A missing conversation and someone else's conversation return
	 * the same error, so the route is not an enumeration oracle.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	private function assert_ownership( \WP_REST_Request $request ) {
		$uuid  = (string) $request->get_param( 'uuid' );
		$actor = $this->actors->from_request( $request );

		$token = $request->get_header( Conversation_Token::HEADER );

		if ( ! is_string( $token ) || '' === $token || ! $this->tokens->verify( $token, $uuid, $actor ) ) {
			return $this->not_found();
		}

		if ( null === $this->conversations->find_for_actor( $uuid, $actor ) ) {
			return $this->not_found();
		}

		return true;
	}

	/**
	 * Returns the shared "not yours or not there" error.
	 *
	 * @since 0.2.0
	 *
	 * @return \WP_Error
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error(
			'woassistcart_ai_conversation_not_found',
			__( 'That conversation is no longer available.', 'woassistcart-ai' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Returns the shared capability error.
	 *
	 * @since 0.2.0
	 *
	 * @return \WP_Error
	 */
	private function forbidden(): \WP_Error {
		return new \WP_Error(
			'woassistcart_ai_forbidden',
			__( 'You are not allowed to do that.', 'woassistcart-ai' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Lets integrations tighten a permission decision.
	 *
	 * @since 0.2.0
	 *
	 * @param true|\WP_Error   $result  Decision so far.
	 * @param string           $route   Route identifier.
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	private function filter( $result, string $route, \WP_REST_Request $request ) {
		/**
		 * Filters a REST permission decision.
		 *
		 * @since 0.2.0
		 *
		 * @param true|\WP_Error   $result  Decision so far.
		 * @param string           $route   Route identifier.
		 * @param \WP_REST_Request $request Incoming request.
		 */
		$filtered = apply_filters( 'woassistcart_ai_rest_permission', $result, $route, $request );

		if ( is_wp_error( $filtered ) || true === $filtered ) {
			return $filtered;
		}

		return $this->forbidden();
	}
}
