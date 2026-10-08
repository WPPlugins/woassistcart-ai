<?php
/**
 * Widget bootstrap endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Frontend\Quick_Actions;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Language_Decision;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Search\Search_Example_Generator;
use WoassistcartAi\Security\Nonce_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Cart_Session_Proof;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/config` — everything the widget needs to start.
 *
 * This is the endpoint that solves the page-cache nonce problem: the widget
 * shell ships with no nonce and asks here for a fresh one, so a cached HTML
 * response can never hand a visitor a stale nonce. The response is explicitly
 * uncacheable for the same reason. Cookie authentication is preserved for
 * logged-in shoppers via {@see Cookie_Auth_Bootstrap} so the nonce is minted
 * for the real user, not a demoted guest.
 *
 * It returns feature flags and limits only. No site secret, no key, no provider
 * name, and nothing derived from another visitor's state. `cartProof` is a
 * per-session cart CSRF secret for the shopper whose cookies loaded this
 * request; it is useless without that same session.
 *
 * @since 0.2.0
 */
final class Config_Controller extends Abstract_Controller {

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
	 * Permission callbacks.
	 *
	 * @since 0.2.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Quick actions.
	 *
	 * @since 0.11.0
	 * @var Quick_Actions
	 */
	private Quick_Actions $quick_actions;

	/**
	 * Store catalog phrases for the search panel.
	 *
	 * @since 1.0.6
	 * @var Search_Example_Generator|null
	 */
	private ?Search_Example_Generator $examples;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Error_Mapper                  $errors        Error mapper.
	 * @param Settings                      $settings      Settings.
	 * @param Nonce_Manager                 $nonces        Nonce manager.
	 * @param Permissions                   $permissions   Permission callbacks.
	 * @param Quick_Actions                 $quick_actions Quick actions.
	 * @param Search_Example_Generator|null $examples      Catalog example phrases.
	 */
	public function __construct(
		Error_Mapper $errors,
		Settings $settings,
		Nonce_Manager $nonces,
		Permissions $permissions,
		Quick_Actions $quick_actions,
		?Search_Example_Generator $examples = null
	) {
		parent::__construct( $errors );

		$this->settings      = $settings;
		$this->nonces        = $nonces;
		$this->permissions   = $permissions;
		$this->quick_actions = $quick_actions;
		$this->examples      = $examples;
		$this->rest_base     = 'config';
	}

	/**
	 * Registers the route.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_config' ),
					'args'                => array(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Returns the widget bootstrap payload.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$cart_proof = $this->permissions->cart_proof()->issue();
				$actor      = $this->permissions->actors()->from_request( $request );
				$fallbacks  = new Fallback_Messages( $this->settings );
				$decision   = $this->bootstrap_language();

				$config = array(
					'version'   => defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '',
					'enabled'   => $this->settings->is_enabled( 'widget' ),
					'nonce'     => $this->nonces->create(),
					'cartProof' => $cart_proof,
					'rest_root' => esc_url_raw( rest_url( $this->namespace ) ),
					'transport' => $this->transport(),
					'locale'    => determine_locale(),
					'actor'     => array(
						'is_logged_in' => $actor->is_logged_in(),
					),
					'limits'    => array(
						'max_message_length' => $this->settings->get_int( 'max_message_length', 1000 ),
						'window_seconds'     => $this->settings->get_int( 'rate_limit_window', 300 ),
						'messages_per_window' => $this->settings->get_int( 'rate_limit_message', 20 ),
					),
					'features'  => array(
						'search'    => $this->settings->is_tool_enabled( 'search_products' ),
						'qa'        => $this->settings->is_tool_enabled( 'answer_from_product_content' ),
						'recommend' => $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendProductPage' => $this->settings->get_bool( 'rec_product_page', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendCart' => $this->settings->get_bool( 'rec_cart', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendChat' => $this->settings->get_bool( 'rec_chat', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'compare'   => $this->settings->is_tool_enabled( 'compare_products' ),
						'cart'      => $this->settings->is_tool_enabled( 'add_to_cart' ),
						'cartUpdate' => $this->settings->is_tool_enabled( 'update_quantity' ),
						'cartRemove' => $this->settings->is_tool_enabled( 'remove_from_cart' ),
						'orders'      => $this->settings->is_tool_enabled( 'get_order' )
							|| $this->settings->is_tool_enabled( 'list_my_orders' )
							|| $this->settings->is_tool_enabled( 'verify_guest_order' ),
						'stockAlerts' => false,
						'sales'     => false,
						'ai'        => (bool) apply_filters( 'woassistcart_ai_ai_configured', false ),
						'nlSearch'  => $this->settings->get_bool( 'nl_search_enabled', true )
							&& $this->settings->get_bool( 'nl_search_icon', true )
							&& $this->settings->is_tool_enabled( 'search_products' ),
					),
					'nlSearch'     => $this->nl_search_payload(),
					'appearance'   => $this->settings->widget_appearance(),
					'quickActions' => $this->quick_actions->public_buttons(),
					'language'     => $this->language_config( $decision ),
					'fallbackMessages' => $fallbacks->public_map(),
					'strings'      => $this->strings( $fallbacks, $decision->code ),
				);

				/**
				 * Filters the widget bootstrap payload.
				 *
				 * Never add a site-wide secret here. `cartProof` is the current
				 * shopper's cart CSRF secret and is only meaningful with that
				 * shopper's own session cookie.
				 *
				 * @since 0.2.0
				 *
				 * @param array<string,mixed> $config Bootstrap payload.
				 */
				$config = apply_filters( 'woassistcart_ai_widget_config', $config );

				$response = $this->no_cache( $this->respond( $config ) );
				$response->header( Nonce_Manager::HEADER, $config['nonce'] );

				if ( is_string( $config['cartProof'] ?? null ) && '' !== $config['cartProof'] ) {
					$response->header( Cart_Session_Proof::HEADER, $config['cartProof'] );
				}

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'config' );
			}
		);
	}

	/**
	 * Returns the response schema.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function get_item_schema(): array {
		if ( isset( $this->schema ) && is_array( $this->schema ) ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'woassistcart-ai-config',
			'type'       => 'object',
			'properties' => array(
				'version'   => array(
					'description' => __( 'Plugin version.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'enabled'   => array(
					'description' => __( 'Whether the assistant is available.', 'woassistcart-ai' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'nonce'     => array(
					'description' => __( 'Fresh REST nonce for subsequent calls.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'cartProof' => array(
					'description' => __( 'Per-session secret required to update or remove the current cart.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'transport' => array(
					'description' => __( 'Preferred transport for assistant turns.', 'woassistcart-ai' ),
					'type'        => 'string',
					'enum'        => array( 'post', 'sse' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'limits'    => array(
					'description' => __( 'Client-side limits mirroring the server.', 'woassistcart-ai' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Returns the transport the widget should use.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function transport(): string {
		$transport = $this->settings->get_string( 'transport', 'post' );
		$transport = in_array( $transport, array( 'post', 'sse' ), true ) ? $transport : 'post';

		/**
		 * Filters the transport offered to the widget.
		 *
		 * @since 0.2.0
		 *
		 * @param string $transport Either `post` or `sse`.
		 */
		$filtered = apply_filters( 'woassistcart_ai_transport', $transport );

		return in_array( $filtered, array( 'post', 'sse' ), true ) ? $filtered : $transport;
	}

	/**
	 * Widget copy. Fetched live so a cached shell never freezes translations.
	 *
	 * @since 0.9.0
	 *
	 * @param Fallback_Messages $fallbacks Fallback resolver.
	 * @param string            $code      Resolved bootstrap language.
	 * @return array<string,string>
	 */
	private function strings( Fallback_Messages $fallbacks, string $code ): array {
		$appearance = $this->settings->widget_appearance();
		$custom     = $this->settings->get_string( 'widget_greeting', '' );
		$greeting   = '' !== $custom
			? $appearance['greeting']
			: $fallbacks->get( $code, Fallback_Messages::KEY_WELCOME );

		return array(
			'title'            => $appearance['title'],
			'greeting'         => $greeting,
			'placeholder'      => $this->search_placeholder(),
			'aiUnderstands'    => $this->ai_understands_copy(),
			'send'             => __( 'Send', 'woassistcart-ai' ),
			'open'             => __( 'Open shopping assistant', 'woassistcart-ai' ),
			'close'            => __( 'Close shopping assistant', 'woassistcart-ai' ),
			'typing'           => __( 'Assistant is typing', 'woassistcart-ai' ),
			'loading'          => __( 'Loading…', 'woassistcart-ai' ),
			'error'            => $fallbacks->get( $code, Fallback_Messages::KEY_ERROR ),
			'unavailable'      => $fallbacks->get( $code, Fallback_Messages::KEY_AI_UNAVAILABLE ),
			'empty'            => __( 'Please type a message.', 'woassistcart-ai' ),
			'addToCart'        => __( 'Add to cart', 'woassistcart-ai' ),
			'chooseOptions'    => __( 'Choose options', 'woassistcart-ai' ),
			'quantity'         => __( 'Quantity', 'woassistcart-ai' ),
			'decreaseQty'      => __( 'Decrease quantity', 'woassistcart-ai' ),
			'increaseQty'      => __( 'Increase quantity', 'woassistcart-ai' ),
			'viewProduct'      => __( 'View product', 'woassistcart-ai' ),
			'inStock'          => __( 'In stock', 'woassistcart-ai' ),
			'outOfStock'       => __( 'Out of stock', 'woassistcart-ai' ),
			'notifyMe'         => __( 'Notify me', 'woassistcart-ai' ),
			'notifyTitle'      => __( 'Notify when available', 'woassistcart-ai' ),
			'notifyEmail'      => __( 'Your email', 'woassistcart-ai' ),
			'notifySubmit'     => __( 'Notify me', 'woassistcart-ai' ),
			'notifySuccess'    => __( 'We’ll email you when this product is back in stock.', 'woassistcart-ai' ),
			'notifyInvalidEmail' => __( 'Enter a valid email address.', 'woassistcart-ai' ),
			'notifyError'      => __( 'Could not save that alert. Please try again.', 'woassistcart-ai' ),
			'onSale'           => __( 'Sale', 'woassistcart-ai' ),
			/* translators: %d: number of products. */
			'nProducts'        => __( '%d products', 'woassistcart-ai' ),
			'youMayAlsoNeed'   => __( 'You may also need', 'woassistcart-ai' ),
			'youMayAlsoLike'   => __( 'You may also like', 'woassistcart-ai' ),
			'lookingForUpgrade'=> __( 'Looking for an upgrade?', 'woassistcart-ai' ),
			'recommendedForYou'=> __( 'Recommended for you', 'woassistcart-ai' ),
			'completeYourSetup'=> __( 'Complete your setup', 'woassistcart-ai' ),
			/* translators: %d: number of orders. */
			'nOrders'          => __( '%d orders', 'woassistcart-ai' ),
			'order'            => __( 'Order', 'woassistcart-ai' ),
			'orderDate'        => __( 'Date', 'woassistcart-ai' ),
			'orderTotal'       => __( 'Total', 'woassistcart-ai' ),
			'orderPayment'     => __( 'Payment', 'woassistcart-ai' ),
			'orderItems'       => __( 'Items', 'woassistcart-ai' ),
			'orderShipping'    => __( 'Shipping', 'woassistcart-ai' ),
			'orderTracking'    => __( 'Tracking', 'woassistcart-ai' ),
			'compare'          => __( 'Compare', 'woassistcart-ai' ),
			'compareSelected'  => __( 'Compare selected', 'woassistcart-ai' ),
			'selectToCompare'  => __( 'Select for comparison', 'woassistcart-ai' ),
			'closeCompare'     => __( 'Close comparison', 'woassistcart-ai' ),
			'confirm'          => __( 'Confirm', 'woassistcart-ai' ),
			'cancel'           => __( 'Cancel', 'woassistcart-ai' ),
			'cart'             => __( 'Cart', 'woassistcart-ai' ),
			'checkout'         => __( 'Checkout', 'woassistcart-ai' ),
			'proceedToCheckout' => __( 'Proceed to Checkout', 'woassistcart-ai' ),
			'viewCart'         => __( 'View cart', 'woassistcart-ai' ),
			'yourCart'         => __( 'Your Cart', 'woassistcart-ai' ),
			'continueShopping' => __( 'Continue Shopping', 'woassistcart-ai' ),
			'backToChat'       => __( 'Back to chat', 'woassistcart-ai' ),
			'subtotal'         => __( 'Subtotal', 'woassistcart-ai' ),
			'cartTotal'        => __( 'Total', 'woassistcart-ai' ),
			'removeItem'       => __( 'Remove', 'woassistcart-ai' ),
			/* translators: %s: product name. */
			'removeNamedItem'  => __( 'Remove %s from cart', 'woassistcart-ai' ),
			'retry'            => __( 'Retry', 'woassistcart-ai' ),
			'cartUpdateError'  => __( 'Sorry, we couldn\'t update your cart. Please try again.', 'woassistcart-ai' ),
			'cartLoadError'    => __( 'Sorry, we couldn\'t load your cart. Please try again.', 'woassistcart-ai' ),
			'cartUpdating'     => __( 'Updating cart…', 'woassistcart-ai' ),
			'cartLoading'      => __( 'Loading cart…', 'woassistcart-ai' ),
			'completeYourPurchase' => __( 'Complete your purchase', 'woassistcart-ai' ),
			/* translators: %d: number of items in the cart. */
			'cartItems'        => __( '%d in cart', 'woassistcart-ai' ),
			'cartEmpty'        => __( 'Your cart is empty.', 'woassistcart-ai' ),
			'privacy'          => apply_filters(
				'woassistcart_ai_ai_configured',
				false
			)
				? __( 'Messages are sent to the store’s AI provider to answer shopping questions. Order lookups may include details you type, such as an order number or billing email.', 'woassistcart-ai' )
				: __( 'Product search uses this store’s WooCommerce catalog. No AI API is configured.', 'woassistcart-ai' ),
			'sessionExpired'   => __( 'Your session expired. Please reload the page.', 'woassistcart-ai' ),
			'you'              => __( 'You', 'woassistcart-ai' ),
			'assistant'        => __( 'Assistant', 'woassistcart-ai' ),
			'variationNeeded'  => __( 'Select options before adding this product.', 'woassistcart-ai' ),
			'compareNeedTwo'   => __( 'Select two products to compare.', 'woassistcart-ai' ),
			'added'            => __( 'Added to your cart.', 'woassistcart-ai' ),
			'cancelled'        => __( 'Cancelled.', 'woassistcart-ai' ),
			'aiUnavailable'    => $fallbacks->get( $code, Fallback_Messages::KEY_AI_UNAVAILABLE ),
			'searchExamples'   => __( 'Suggested searches', 'woassistcart-ai' ),
			'chatMenu'         => __( 'Chat options', 'woassistcart-ai' ),
			'clearChat'        => __( 'Clear chat', 'woassistcart-ai' ),
			'clearChatHelp'    => __( 'Resets your chat and improves responses.', 'woassistcart-ai' ),
			'searchOpen'       => __( 'Search products', 'woassistcart-ai' ),
			'searchClose'      => __( 'Close search', 'woassistcart-ai' ),
			'searchPlaceholder'=> __( 'Search for products…', 'woassistcart-ai' ),
			'searchSubmit'     => __( 'Search', 'woassistcart-ai' ),
			'searchTry'        => __( 'Try one of these', 'woassistcart-ai' ),
			'searchLoading'    => __( 'Searching the catalog…', 'woassistcart-ai' ),
			'searchNoResults'  => __( 'No products found.', 'woassistcart-ai' ),
			'searchNoHint'     => __( 'Try a broader search or remove a price or color restriction.', 'woassistcart-ai' ),
			'searchSimilar'    => __( 'No exact matches. Here are some similar products.', 'woassistcart-ai' ),
			'searchError'      => __( 'Search could not be completed. Please try again.', 'woassistcart-ai' ),
			/* translators: %s: shopper search phrase. */
			'searchResultsFor' => __( 'Search results for “%s”', 'woassistcart-ai' ),
			'searchAlt'        => __( 'Try these alternatives', 'woassistcart-ai' ),
		);
	}

	/**
	 * Copy for the search panel. Empty merchant fields use translated defaults.
	 *
	 * @since 1.0.6
	 *
	 * @return array<string,mixed>
	 */
	private function nl_search_payload(): array {
		$heading = $this->settings->get_string( 'nl_search_heading', '' );
		$copy    = $this->settings->get_string( 'nl_search_description', '' );
		$stored  = $this->settings->get( 'nl_search_examples', array() );
		$examples = array();

		if ( is_array( $stored ) ) {
			foreach ( $stored as $line ) {
				if ( is_string( $line ) && '' !== $line ) {
					$examples[] = $line;
				}
			}
		}

		if ( array() === $examples && $this->examples ) {
			$examples = $this->examples->panel_examples();
		}

		return array(
			'heading'     => '' !== $heading ? $heading : __( 'Search the way you shop', 'woassistcart-ai' ),
			'description' => '' !== $copy ? $copy : __( 'Tell us what you\'re looking for in plain words. Add a price, color, size, occasion, or anything else.', 'woassistcart-ai' ),
			'examples'    => $examples,
			'explain'     => $this->settings->get_bool( 'nl_search_explain', true ),
		);
	}

	/**
	 * Bootstrap language from the existing Multilingual AI resolver. No extra detection.
	 *
	 * @since 0.16.1
	 *
	 * @return Language_Decision
	 */
	private function bootstrap_language(): Language_Decision {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : '';

		return ( new Language_Resolver( $this->settings ) )->resolve( '', '', false, is_string( $locale ) ? $locale : '' );
	}

	/**
	 * Public language payload. `code` remains the merchant setting.
	 *
	 * @since 0.16.1
	 *
	 * @param Language_Decision $decision Resolved bootstrap language.
	 * @return array<string,mixed>
	 */
	private function language_config( Language_Decision $decision ): array {
		return array(
			'code'     => $this->settings->ai_language(),
			'remember' => $this->settings->remembers_ai_language(),
			'rtl'      => Language_Catalog::is_rtl( $decision->code ),
			'resolved' => $decision->code,
		);
	}

	/**
	 * Widget input placeholder. Mentions AI only when a provider is actually configured.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	private function search_placeholder(): string {
		if ( $this->search_ai_active() ) {
			return __( 'Try: comfortable black running shoes under $100', 'woassistcart-ai' );
		}

		return __( 'Ask about products…', 'woassistcart-ai' );
	}

	/**
	 * Optional caption. Empty when AI search is not actually on.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	private function ai_understands_copy(): string {
		if ( ! $this->search_ai_active() ) {
			return '';
		}

		return __( 'AI understands natural-language product searches. Results always come from this store’s catalog.', 'woassistcart-ai' );
	}

	/**
	 * Whether shoppers should be told that AI interprets catalog searches.
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	private function search_ai_active(): bool {
		return false;
	}
}
