<?php
/**
 * Shopper-facing catalog copy for the resolved response language.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Translates no-AI catalog replies and core widget labels.
 *
 * Product names, prices and policy excerpts stay as WooCommerce returned them.
 *
 * @since 1.0.16
 */
final class Shopper_Copy {

	/**
	 * Returns one translated string, with optional sprintf replacements.
	 *
	 * @since 1.0.16
	 *
	 * @param string $code Language code.
	 * @param string $key  Copy key.
	 * @param string ...$args Replacement values.
	 * @return string
	 */
	public static function get( string $code, string $key, string ...$args ): string {
		$code  = Language_Catalog::sanitize_code( $code );
		$code  = '' !== $code ? $code : Language_Catalog::DEFAULT_CODE;
		$all   = self::all();
		$text  = $all[ $code ][ $key ] ?? $all[ Language_Catalog::DEFAULT_CODE ][ $key ] ?? '';

		if ( array() === $args ) {
			return $text;
		}

		return vsprintf( $text, $args );
	}

	/**
	 * Widget chrome overrides for one language.
	 *
	 * @since 1.0.16
	 *
	 * @param string $code Language code.
	 * @return array<string,string>
	 */
	public static function widget( string $code ): array {
		return array(
			'placeholder'           => self::get( $code, 'placeholder' ),
			'send'                  => self::get( $code, 'send' ),
			'addToCart'             => self::get( $code, 'add_to_cart' ),
			'viewProduct'           => self::get( $code, 'view_product' ),
			'inStock'               => self::get( $code, 'in_stock_label' ),
			'outOfStock'            => self::get( $code, 'out_of_stock_label' ),
			'backorder'             => self::get( $code, 'backorder_label' ),
			'onlyLeft'              => self::get( $code, 'only_left_label' ),
			'cardRating'            => self::get( $code, 'card_rating_label' ),
			'cardRatingOne'         => self::get( $code, 'card_rating_one_label' ),
			'askProduct'            => self::get( $code, 'ask_product' ),
			'askProductPlaceholder' => self::get( $code, 'ask_product' ),
			'close'                 => self::get( $code, 'close' ),
			'invite'                => self::get( $code, 'invite' ),
			'inviteProduct'         => self::get( $code, 'invite_product' ),
			'inviteDismiss'         => self::get( $code, 'invite_dismiss' ),
			'browsePrev'            => self::get( $code, 'browse_prev' ),
			'browseNext'            => self::get( $code, 'browse_next' ),
			'browseSale'            => self::get( $code, 'browse_sale_label' ),
			'browseFeatured'        => self::get( $code, 'browse_featured_label' ),
			'browseCoupons'         => self::get( $code, 'browse_coupons_label' ),
			'applyCoupon'           => self::get( $code, 'apply_coupon' ),
			'couponApplied'         => self::get( $code, 'coupon_applied' ),
			'couponCode'            => self::get( $code, 'coupon_code' ),
			'couponPlaceholder'     => self::get( $code, 'coupon_placeholder' ),
			'removeCoupon'          => self::get( $code, 'remove_coupon' ),
			'couponRemoved'         => self::get( $code, 'coupon_removed' ),
			'couponApplyError'      => self::get( $code, 'coupon_apply_error' ),
			'cartDiscount'          => self::get( $code, 'cart_discount' ),
			'leadTitle'             => self::get( $code, 'lead_title' ),
			'leadHelp'              => self::get( $code, 'lead_help' ),
			'leadName'              => self::get( $code, 'lead_name' ),
			'leadEmail'             => self::get( $code, 'lead_email' ),
			'leadConsent'           => self::get( $code, 'lead_consent' ),
			'chatConsent'           => self::get( $code, 'chat_consent' ),
			'chatConsentAccept'     => self::get( $code, 'chat_consent_accept' ),
			'chatConsentPolicy'     => self::get( $code, 'chat_consent_policy' ),
			'chatConsentNeeded'     => self::get( $code, 'chat_consent_needed' ),
			'leadSubmit'            => self::get( $code, 'lead_submit' ),
			'leadSkip'              => self::get( $code, 'lead_skip' ),
			'leadSuccess'           => self::get( $code, 'lead_success' ),
			'leadInvalid'           => self::get( $code, 'lead_invalid' ),
			'leadError'             => self::get( $code, 'lead_error' ),
			'feedbackUp'            => self::get( $code, 'feedback_up' ),
			'feedbackDown'          => self::get( $code, 'feedback_down' ),
			'feedbackThanks'        => self::get( $code, 'feedback_thanks' ),
			'feedbackHandoff'       => self::get( $code, 'feedback_handoff' ),
			'feedbackReview'        => self::get( $code, 'feedback_review' ),
			'feedbackError'         => self::get( $code, 'feedback_error' ),
			'youMayAlsoNeed'        => self::get( $code, 'also_need' ),
			'youMayAlsoLike'        => self::get( $code, 'also_like' ),
			'lookingForUpgrade'     => self::get( $code, 'upgrade' ),
			'recommendedForYou'     => self::get( $code, 'recommended' ),
			'completeYourPurchase'  => self::get( $code, 'complete_purchase' ),
			'searchFilters'         => self::get( $code, 'search_filters' ),
			'filterRemove'          => self::get( $code, 'filter_remove' ),
			'cartReceipt'           => self::get( $code, 'cart_receipt' ),
			'cartReceiptTitle'      => self::get( $code, 'cart_receipt_title' ),
			'cartReceiptNote'       => self::get( $code, 'cart_receipt_note' ),
			'cartUpdated'           => self::get( $code, 'cart_updated' ),
		);
	}

	/**
	 * Localized recommendation headline.
	 *
	 * @since 1.0.16
	 *
	 * @param string $code   Language code.
	 * @param string $kind   Recommendation kind.
	 * @param string $source product|cart|chat.
	 * @return string
	 */
	public static function headline( string $code, string $kind, string $source ): string {
		if ( 'cart' === $source && 'cross_sell' === $kind ) {
			return self::get( $code, 'complete_purchase' );
		}

		if ( 'cart' === $source ) {
			return self::get( $code, 'also_like' );
		}

		if ( 'upsell' === $kind ) {
			return self::get( $code, 'upgrade' );
		}

		if ( 'cross_sell' === $kind ) {
			return self::get( $code, 'also_need' );
		}

		return self::get( $code, 'recommended' );
	}

	/**
	 * All copy keyed by language then message.
	 *
	 * @since 1.0.16
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function all(): array {
		return array(
			'en' => self::en(),
			'es' => self::es(),
			'fr' => self::fr(),
			'de' => self::de(),
			'it' => self::it(),
			'pt' => self::pt(),
			'ar' => self::ar(),
			'bn' => self::bn(),
			'hi' => self::hi(),
			'zh' => self::zh(),
			'ja' => self::ja(),
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function en(): array {
		return array(
			'closest'            => 'Here are the closest matches.',
			'similar'            => 'No exact matches found. Here are some similar products you may like.',
			'in_stock'           => '%s is in stock.',
			'out_of_stock'       => '%s is currently out of stock.',
			'oos_alternatives'   => '%s is currently out of stock. Here are nearby in-stock products from the same category.',
			'oos_others'         => '%1$s is currently out of stock. Still available: %2$s. Nearby in-stock products from the same category are below.',
			'oos_option'         => '%1$s %2$s is currently out of stock. Still in stock: %3$s. Nearby products from the same category are below.',
			'oos_option_nearby'  => '%1$s %2$s is currently out of stock. Nearby in-stock products from the same category are below.',
			'cart_receipt'       => 'Here is your cart from WooCommerce.',
			'cart_receipt_title' => 'Cart receipt',
			'cart_receipt_note'  => 'These amounts come from your live WooCommerce cart.',
			'cart_updated'       => 'Your cart was updated.',
			'backorder'          => '%s is out of stock, but you can still order it. It will ship when stock returns.',
			'price_is'           => '%1$s is %2$s.',
			'price_unavailable'  => 'The price for this product is unavailable.',
			'listing'            => 'From the store listing for %1$s: %2$s',
			'catalog_product'    => 'Here is %s from the store catalog.',
			'policy_unavailable' => 'Store policy answers are not available right now.',
			'policy_missing'     => 'The store has not added shipping, return or FAQ pages for the assistant yet.',
			'policy_not_found'   => 'I could not find that in the store policy or FAQ pages.',
			'policy_from'        => 'From “%1$s”: %2$s %3$s',
			'knowledge_unavailable' => 'Knowledge base answers are not available right now.',
			'knowledge_missing'  => 'The store has not added size charts, manuals or care notes for the assistant yet.',
			'knowledge_not_found'=> 'I could not find that in the store knowledge base.',
			'knowledge_from'     => 'From “%1$s”: %2$s',
			'order_need_number'  => 'Share your order number to look it up. You can also search for a product by name.',
			'order_not_found'    => 'No matching order was found.',
			'order_need_email'   => 'Enter the billing email used at checkout.',
			'order_failed'       => 'I could not look up that order right now.',
			'order_email_for'    => 'I can look up order #%s. Reply with the billing email used at checkout.',
			'order_status_step'  => 'Order #%1$s is %2$s. Current step: %3$s.',
			'order_status'       => 'Order #%1$s is %2$s.',
			'checkout_open'      => 'You can check out here. Prices and payment methods come from the store.',
			'checkout_empty'     => 'Your cart is empty. Add a product before checking out.',
			'wishlist_open'      => 'Here is your wishlist. Prices come from the store.',
			'wishlist_empty'     => 'Your wishlist is empty. Save a product from a card.',
			'wishlist_saved'     => '%s is on your wishlist.',
			'wishlist_already'   => '%s is already on your wishlist.',
			'wishlist_need_item' => 'Search for a product first, then ask to save it.',
			'wishlist_off'       => 'The wishlist is not available right now.',
			'wishlist_choose'    => 'Which of these should I save? Use Save on a card.',
			'buy_which'          => 'Which of these would you like to order? Use Add to cart on a card.',
			'buy_options'        => 'Choose options on %s, then add it to the cart.',
			'buy_unavailable'    => '%s cannot be added to the cart right now.',
			'buy_use_card'       => 'Use Add to cart on %s to place your order.',
			'buy_confirm'        => 'Please confirm this cart change.',
			'rec_need_seed'      => 'Search for a product first, then ask for an upgrade or something that goes with it.',
			'rec_none'           => 'No matching products were found.',
			'recommended'        => 'Recommended for you',
			'upgrade'            => 'Looking for an upgrade?',
			'also_need'          => 'You may also need',
			'also_like'          => 'You may also like',
			'complete_purchase'  => 'Complete your purchase',
			'handoff'            => 'Leave your name, email and question. The store team will reply by email.',
			'order_request_form' => 'A person from the store will review a cancel or refund request. Fill in the form. The assistant will not cancel or refund the order.',
			'order_request_form_for' => 'A person from the store will review a cancel or refund request for order #%s. Fill in the form. The assistant will not cancel or refund the order.',
			'order_request_off'  => 'Cancel and refund requests are not available in chat right now.',
			'free_shipping_off'  => 'Free shipping remaining is not available right now.',
			'free_shipping_none' => 'This store does not have a free-shipping minimum set in WooCommerce.',
			'free_shipping_coupon' => 'Free shipping needs a free-shipping coupon on the cart.',
			'free_shipping_left' => 'Add %s more for free shipping.',
			'free_shipping_empty' => 'Add %s to your cart for free shipping.',
			'free_shipping_reached' => 'Your cart qualifies for free shipping.',
			'budget_off'         => 'Budget remaining is not available right now.',
			'budget_none'        => 'Tell me your budget first, for example “under $80”.',
			'budget_left'        => '%1$s left of your %2$s budget.',
			'budget_reached'     => 'Your cart has used the full %s budget.',
			'budget_over'        => 'Your cart is %1$s, which is over the %2$s budget.',
			'budget_suggest'     => 'These products fit in the remaining budget.',
			'filter_under'       => 'Under %s',
			'filter_over'        => 'Over %s',
			'filter_around'      => 'Around %s',
			'filter_in_stock'    => 'In stock',
			'filter_out_of_stock'=> 'Out of stock',
			'filter_on_sale'     => 'On sale',
			'filter_featured'    => 'Featured',
			'filter_size'        => 'Size %s',
			'filter_men'         => 'Men',
			'filter_women'       => 'Women',
			'filter_kids'        => 'Kids',
			'filter_remove'      => 'Remove %s',
			'search_filters'     => 'Active filters',
			'buy_again_off'      => 'Buy again is not available right now.',
			'buy_again_login'    => 'Sign in to buy items from your last order again.',
			'buy_again_none'     => 'No previous order was found for this account.',
			'buy_again_unavailable' => 'Those products cannot be added to the cart right now.',
			'buy_again_choose'   => 'These items are from order #%s. Use Add to cart on a card.',
			'recently_viewed'    => 'These are products you viewed recently.',
			'recently_viewed_empty' => 'You have not viewed any products in this session yet.',
			'recently_viewed_off' => 'Recently viewed products are not available right now.',
			'gift_finder_off'    => 'Gift finder is not available right now.',
			'gift_finder_who'    => 'Who is the gift for?',
			'gift_finder_budget' => 'What is your budget?',
			'gift_finder_occasion' => 'What is the occasion?',
			'gift_finder_results' => 'Here are gift ideas from this store.',
			'browse_gift_label'  => 'Gift finder',
			'size_guide_off'     => 'Size guide is not available right now.',
			'size_guide_need_product' => 'Which product should I check sizes for?',
			'size_guide_none'    => '%s has no size or fit attributes in this store.',
			'size_guide_from'    => '%1$s sizes and fit: %2$s.',
			'store_hours_off'    => 'Store hours are not listed. You can keep shopping here.',
			'store_hours_open'   => 'The store is open right now.',
			'store_hours_closed' => 'The store is closed right now. You can still shop here.',
			'store_hours_schedule' => 'Hours:',
			'store_hours_day_closed' => 'Closed',
			'live_chat_wait'     => 'A person from the store will reply here. You can keep typing.',
			'live_chat_sent'     => 'Your message was sent to the store team.',
			'live_chat_closed'   => 'The store team ended this chat. You can keep shopping with the assistant.',
			'placeholder'        => 'Ask about products…',
			'send'               => 'Send',
			'add_to_cart'        => 'Add to cart',
			'view_product'       => 'View product',
			'in_stock_label'     => 'In stock',
			'out_of_stock_label' => 'Out of stock',
			'backorder_label'    => 'Available on backorder',
			'only_left_label'    => 'Only %d left',
			'card_rating_label'  => '%1$s · %2$d reviews',
			'card_rating_one_label' => '%s · 1 review',
			'ask_product'        => 'Ask about this product',
			'close'              => 'Close shopping assistant',
			'invite'             => 'Need help finding a product? Ask the shopping assistant.',
			'invite_product'     => 'Questions about this product? Ask the shopping assistant.',
			'invite_dismiss'     => 'Dismiss invitation',
			'browse_sale'        => 'Here are products currently on sale.',
			'browse_featured'    => 'Here are featured products.',
			'browse_category'    => 'Here are products in %s.',
			'browse_popular'     => 'Here are popular products.',
			'browse_new'         => 'Here are newer products.',
			'browse_prev'        => 'Previous',
			'browse_next'        => 'Next',
			'browse_sale_label'  => 'On sale',
			'browse_featured_label' => 'Featured',
			'browse_popular_label' => 'Best sellers',
			'browse_new_label'   => 'New',
			'browse_coupons_label' => 'Coupons',
			'apply_coupon'       => 'Apply',
			'coupon_list'        => 'These coupons are available from the store.',
			'coupon_none'        => 'There are no valid coupons available right now.',
			'coupon_invalid'     => 'That coupon is not available.',
			'coupon_confirm'     => 'Please confirm applying this coupon.',
			'coupon_applied'     => 'Coupon applied to your cart.',
			'coupon_code'        => 'Coupon code',
			'coupon_placeholder' => 'Enter coupon code',
			'remove_coupon'      => 'Remove coupon',
			'coupon_removed'     => 'Coupon removed from your cart.',
			'coupon_apply_error' => 'That coupon could not be applied.',
			'cart_discount'      => 'Discount',
			'lead_title'         => 'Stay in touch',
			'lead_help'          => 'Leave your name and email so the store can follow up.',
			'lead_name'          => 'Your name',
			'lead_email'         => 'Your email',
			'lead_consent'       => 'Email me about products and offers',
			'chat_consent'       => 'This chat stores your messages so the store can answer and review them. Accept to start chatting.',
			'chat_consent_accept' => 'Accept and continue',
			'chat_consent_policy' => 'Privacy policy',
			'chat_consent_needed' => 'Please accept the privacy notice before chatting.',
			'lead_submit'        => 'Save',
			'lead_skip'          => 'Skip',
			'lead_success'       => 'Thanks. The store has your details.',
			'lead_invalid'       => 'Enter your name and a valid email.',
			'lead_error'         => 'Could not save those details. Please try again.',
			'feedback_up'        => 'Helpful',
			'feedback_down'      => 'Not helpful',
			'feedback_thanks'    => 'Thanks for the feedback.',
			'feedback_handoff'   => 'Sorry that answer missed. You can send this to the store team.',
			'feedback_review'    => 'Thanks. The store will review this answer.',
			'feedback_error'     => 'Could not save that rating. Please try again.',
			'blocklist'          => 'I can only help with products and information from this store. What are you looking for here?',
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function es(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'Estas son las coincidencias más cercanas.',
				'similar'            => 'No hay coincidencias exactas. Estos productos similares pueden interesarte.',
				'in_stock'           => '%s está en stock.',
				'out_of_stock'       => '%s no está disponible ahora.',
				'price_is'           => '%1$s cuesta %2$s.',
				'price_unavailable'  => 'El precio de este producto no está disponible.',
				'listing'            => 'De la ficha de %1$s: %2$s',
				'catalog_product'    => 'Este es %s del catálogo de la tienda.',
				'policy_from'        => 'De “%1$s”: %2$s %3$s',
				'knowledge_from'     => 'De “%1$s”: %2$s',
				'order_need_number'  => 'Comparte el número de pedido para consultarlo. También puedes buscar un producto por nombre.',
				'order_not_found'    => 'No se encontró ningún pedido coincidente.',
				'order_need_email'   => 'Escribe el correo de facturación usado en el pago.',
				'checkout_open'      => 'Puedes pagar aquí. Los precios y métodos de pago vienen de la tienda.',
				'checkout_empty'     => 'Tu carrito está vacío. Añade un producto antes de pagar.',
				'wishlist_open'      => 'Esta es tu lista de deseos. Los precios vienen de la tienda.',
				'wishlist_empty'     => 'Tu lista de deseos está vacía. Guarda un producto desde una tarjeta.',
				'wishlist_saved'     => '%s está en tu lista de deseos.',
				'wishlist_already'   => '%s ya está en tu lista de deseos.',
				'wishlist_need_item' => 'Busca primero un producto y luego pide guardarlo.',
				'wishlist_off'       => 'La lista de deseos no está disponible ahora.',
				'wishlist_choose'    => '¿Cuál de estos guardo? Usa Guardar en una tarjeta.',
				'buy_which'          => '¿Cuál quieres pedir? Usa Añadir al carrito en una tarjeta.',
				'buy_use_card'       => 'Usa Añadir al carrito en %s para hacer el pedido.',
				'rec_need_seed'      => 'Busca primero un producto y luego pide una mejora o algo que combine.',
				'upgrade'            => '¿Buscas una mejora?',
				'also_need'          => 'También puedes necesitar',
				'placeholder'        => 'Pregunta por productos…',
				'send'               => 'Enviar',
				'add_to_cart'        => 'Añadir al carrito',
				'view_product'       => 'Ver producto',
				'in_stock_label'     => 'En stock',
				'out_of_stock_label' => 'Agotado',
				'only_left_label'    => 'Solo quedan %d',
				'card_rating_label'  => '%1$s · %2$d reseñas',
				'card_rating_one_label' => '%s · 1 reseña',
				'ask_product'        => 'Preguntar sobre este producto',
				'close'              => 'Cerrar el asistente de compras',
				'invite'             => '¿Necesitas ayuda para encontrar un producto? Pregunta al asistente.',
				'invite_product'     => '¿Preguntas sobre este producto? Pregunta al asistente.',
				'invite_dismiss'     => 'Cerrar invitación',
				'browse_sale'        => 'Estos productos están en oferta.',
				'browse_featured'    => 'Estos son los productos destacados.',
				'browse_category'    => 'Estos son productos de %s.',
				'browse_popular'     => 'Estos son productos populares.',
				'browse_new'         => 'Estos son productos nuevos.',
				'browse_sale_label'  => 'Ofertas',
				'browse_featured_label' => 'Destacados',
				'browse_popular_label' => 'Más vendidos',
				'browse_new_label'   => 'Nuevos',
				'browse_coupons_label' => 'Cupones',
				'apply_coupon'       => 'Aplicar',
				'coupon_list'        => 'Estos cupones están disponibles en la tienda.',
				'coupon_none'        => 'Ahora mismo no hay cupones válidos.',
				'coupon_invalid'     => 'Ese cupón no está disponible.',
				'coupon_confirm'     => 'Confirma para aplicar este cupón.',
				'coupon_applied'     => 'Cupón aplicado al carrito.',
				'handoff'            => 'Deja tu nombre, correo y pregunta. El equipo de la tienda responderá por correo.',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function fr(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'Voici les correspondances les plus proches.',
				'similar'            => 'Aucune correspondance exacte. Voici des produits similaires.',
				'in_stock'           => '%s est en stock.',
				'out_of_stock'       => '%s est actuellement en rupture de stock.',
				'price_is'           => '%1$s coûte %2$s.',
				'price_unavailable'  => 'Le prix de ce produit n’est pas disponible.',
				'listing'            => 'D’après la fiche de %1$s : %2$s',
				'catalog_product'    => 'Voici %s du catalogue de la boutique.',
				'policy_from'        => 'D’après « %1$s » : %2$s %3$s',
				'knowledge_from'     => 'D’après « %1$s » : %2$s',
				'buy_which'          => 'Lequel voulez-vous commander ? Utilisez Ajouter au panier sur une fiche.',
				'buy_use_card'       => 'Utilisez Ajouter au panier sur %s pour commander.',
				'upgrade'            => 'Vous cherchez une version supérieure ?',
				'also_need'          => 'Vous pourriez aussi avoir besoin de',
				'placeholder'        => 'Demandez des produits…',
				'send'               => 'Envoyer',
				'add_to_cart'        => 'Ajouter au panier',
				'view_product'       => 'Voir le produit',
				'in_stock_label'     => 'En stock',
				'out_of_stock_label' => 'Rupture de stock',
				'only_left_label'    => 'Plus que %d',
				'card_rating_label'  => '%1$s · %2$d avis',
				'card_rating_one_label' => '%s · 1 avis',
				'ask_product'        => 'Poser une question sur ce produit',
				'close'              => 'Fermer l’assistant d’achat',
				'invite'             => 'Besoin d’aide pour trouver un produit ? Demandez à l’assistant.',
				'invite_product'     => 'Des questions sur ce produit ? Demandez à l’assistant.',
				'invite_dismiss'     => 'Fermer l’invitation',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function de(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'Hier sind die nächsten Treffer.',
				'similar'            => 'Keine genauen Treffer. Hier sind ähnliche Produkte.',
				'in_stock'           => '%s ist auf Lager.',
				'out_of_stock'       => '%s ist derzeit nicht auf Lager.',
				'price_is'           => '%1$s kostet %2$s.',
				'price_unavailable'  => 'Der Preis für dieses Produkt ist nicht verfügbar.',
				'listing'            => 'Aus dem Shop-Eintrag zu %1$s: %2$s',
				'catalog_product'    => 'Hier ist %s aus dem Shop-Katalog.',
				'policy_from'        => 'Aus „%1$s“: %2$s %3$s',
				'knowledge_from'     => 'Aus „%1$s“: %2$s',
				'buy_which'          => 'Welches möchten Sie bestellen? Nutzen Sie In den Warenkorb auf einer Karte.',
				'buy_use_card'       => 'Nutzen Sie In den Warenkorb bei %s, um zu bestellen.',
				'upgrade'            => 'Suchen Sie ein Upgrade?',
				'also_need'          => 'Das könnte auch passen',
				'placeholder'        => 'Nach Produkten fragen…',
				'send'               => 'Senden',
				'add_to_cart'        => 'In den Warenkorb',
				'view_product'       => 'Produkt ansehen',
				'in_stock_label'     => 'Auf Lager',
				'out_of_stock_label' => 'Nicht auf Lager',
				'only_left_label'    => 'Nur noch %d',
				'card_rating_label'  => '%1$s · %2$d Bewertungen',
				'card_rating_one_label' => '%s · 1 Bewertung',
				'ask_product'        => 'Zu diesem Produkt fragen',
				'close'              => 'Einkaufsassistent schließen',
				'invite'             => 'Hilfe bei der Produktsuche? Fragen Sie den Assistenten.',
				'invite_product'     => 'Fragen zu diesem Produkt? Fragen Sie den Assistenten.',
				'invite_dismiss'     => 'Einladung schließen',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function it(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'Ecco i risultati più vicini.',
				'similar'            => 'Nessuna corrispondenza esatta. Ecco prodotti simili.',
				'in_stock'           => '%s è disponibile.',
				'out_of_stock'       => '%s al momento non è disponibile.',
				'price_is'           => '%1$s costa %2$s.',
				'catalog_product'    => 'Ecco %s dal catalogo del negozio.',
				'upgrade'            => 'Cerchi un upgrade?',
				'also_need'          => 'Potresti aver bisogno anche di',
				'placeholder'        => 'Chiedi dei prodotti…',
				'send'               => 'Invia',
				'add_to_cart'        => 'Aggiungi al carrello',
				'view_product'       => 'Vedi prodotto',
				'in_stock_label'     => 'Disponibile',
				'out_of_stock_label' => 'Esaurito',
				'only_left_label'    => 'Ne restano solo %d',
				'card_rating_label'  => '%1$s · %2$d recensioni',
				'card_rating_one_label' => '%s · 1 recensione',
				'ask_product'        => 'Chiedi di questo prodotto',
				'close'              => 'Chiudi l’assistente acquisti',
				'invite'             => 'Ti serve aiuto per trovare un prodotto? Chiedi all’assistente.',
				'invite_product'     => 'Domande su questo prodotto? Chiedi all’assistente.',
				'invite_dismiss'     => 'Chiudi invito',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function pt(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'Aqui estão as correspondências mais próximas.',
				'similar'            => 'Nenhuma correspondência exata. Aqui estão produtos semelhantes.',
				'in_stock'           => '%s está em estoque.',
				'out_of_stock'       => '%s está esgotado no momento.',
				'price_is'           => '%1$s custa %2$s.',
				'catalog_product'    => 'Aqui está %s do catálogo da loja.',
				'upgrade'            => 'Procura um upgrade?',
				'also_need'          => 'Você também pode precisar de',
				'placeholder'        => 'Pergunte sobre produtos…',
				'send'               => 'Enviar',
				'add_to_cart'        => 'Adicionar ao carrinho',
				'view_product'       => 'Ver produto',
				'in_stock_label'     => 'Em estoque',
				'out_of_stock_label' => 'Esgotado',
				'only_left_label'    => 'Restam apenas %d',
				'card_rating_label'  => '%1$s · %2$d avaliações',
				'card_rating_one_label' => '%s · 1 avaliação',
				'ask_product'        => 'Perguntar sobre este produto',
				'close'              => 'Fechar o assistente de compras',
				'invite'             => 'Precisa de ajuda para encontrar um produto? Pergunte ao assistente.',
				'invite_product'     => 'Dúvidas sobre este produto? Pergunte ao assistente.',
				'invite_dismiss'     => 'Dispensar convite',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function ar(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'هذه أقرب النتائج.',
				'similar'            => 'لا توجد نتائج مطابقة تمامًا. هذه منتجات مشابهة.',
				'in_stock'           => '%s متوفر.',
				'out_of_stock'       => '%s غير متوفر حاليًا.',
				'price_is'           => '%1$s سعره %2$s.',
				'catalog_product'    => 'هذا %s من كتالوج المتجر.',
				'upgrade'            => 'هل تبحث عن ترقية؟',
				'also_need'          => 'قد تحتاج أيضًا إلى',
				'placeholder'        => 'اسأل عن المنتجات…',
				'send'               => 'إرسال',
				'add_to_cart'        => 'أضف إلى السلة',
				'view_product'       => 'عرض المنتج',
				'in_stock_label'     => 'متوفر',
				'out_of_stock_label' => 'غير متوفر',
				'only_left_label'    => 'متبقي %d فقط',
				'card_rating_label'  => '%1$s · %2$d تقييمات',
				'card_rating_one_label' => '%s · تقييم واحد',
				'ask_product'        => 'اسأل عن هذا المنتج',
				'close'              => 'إغلاق مساعد التسوق',
				'invite'             => 'هل تحتاج مساعدة في العثور على منتج؟ اسأل مساعد التسوق.',
				'invite_product'     => 'أسئلة حول هذا المنتج؟ اسأل مساعد التسوق.',
				'invite_dismiss'     => 'إغلاق الدعوة',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function bn(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'সবচেয়ে কাছের মিলগুলো এখানে।',
				'similar'            => 'হুবহু মিল পাওয়া যায়নি। কাছাকাছি কিছু পণ্য এখানে।',
				'in_stock'           => '%s স্টকে আছে।',
				'out_of_stock'       => '%s এখন স্টকে নেই।',
				'oos_alternatives'   => '%s এখন স্টকে নেই। একই ক্যাটাগরির কাছাকাছি দামের স্টকে থাকা পণ্য এখানে।',
				'oos_others'         => '%1$s এখন স্টকে নেই। এখনো পাওয়া যায়: %2$s। একই ক্যাটাগরির কাছাকাছি পণ্য নিচে।',
				'oos_option'         => '%1$s-এর %2$s এখন স্টকে নেই। স্টকে আছে: %3$s। একই ক্যাটাগরির কাছাকাছি পণ্য নিচে।',
				'oos_option_nearby'  => '%1$s-এর %2$s এখন স্টকে নেই। একই ক্যাটাগরির কাছাকাছি দামের স্টকে থাকা পণ্য নিচে।',
				'cart_receipt'       => 'WooCommerce কার্ট থেকে আপনার রসিদ এখানে।',
				'cart_receipt_title' => 'কার্ট রসিদ',
				'cart_receipt_note'  => 'এই অঙ্কগুলো আপনার লাইভ WooCommerce কার্ট থেকে এসেছে।',
				'cart_updated'       => 'আপনার কার্ট আপডেট হয়েছে।',
				'backorder'          => '%s এখন স্টকে নেই, কিন্তু অর্ডার করা যায়। স্টক ফিরলে পাঠানো হবে।',
				'price_is'           => '%1$s-এর দাম %2$s।',
				'price_unavailable'  => 'এই পণ্যের দাম এখন জানা যাচ্ছে না।',
				'listing'            => '%1$s-এর স্টোর তালিকা থেকে: %2$s',
				'catalog_product'    => 'স্টোর ক্যাটালগ থেকে %s।',
				'policy_unavailable' => 'স্টোর নীতির উত্তর এখন পাওয়া যাচ্ছে না।',
				'policy_missing'     => 'সহকারীর জন্য শিপিং, রিটার্ন বা FAQ পেজ এখনো যোগ করা হয়নি।',
				'policy_not_found'   => 'স্টোর নীতি বা FAQ পেজে সেটি পাইনি।',
				'policy_from'        => '“%1$s” থেকে: %2$s %3$s',
				'knowledge_unavailable' => 'নলেজ বেসের উত্তর এখন পাওয়া যাচ্ছে না।',
				'knowledge_missing'  => 'সাইজ চার্ট, ম্যানুয়াল বা কেয়ার নোট এখনো যোগ করা হয়নি।',
				'knowledge_not_found'=> 'স্টোর নলেজ বেসে সেটি পাইনি।',
				'knowledge_from'     => '“%1$s” থেকে: %2$s',
				'order_need_number'  => 'অর্ডার দেখতে অর্ডার নম্বর দিন। পণ্যের নাম দিয়েও খুঁজতে পারেন।',
				'order_not_found'    => 'মিল আছে এমন কোনো অর্ডার পাইনি।',
				'order_need_email'   => 'চেকআউটে ব্যবহার করা বিলিং ইমেইল লিখুন।',
				'order_failed'       => 'এই অর্ডার এখন দেখা যাচ্ছে না।',
				'order_email_for'    => 'অর্ডার #%s দেখতে পারি। চেকআউটের বিলিং ইমেইল লিখুন।',
				'order_status_step'  => 'অর্ডার #%1$s এখন %2$s। বর্তমান ধাপ: %3$s।',
				'order_status'       => 'অর্ডার #%1$s এখন %2$s।',
				'checkout_open'      => 'এখান থেকেই চেকআউট করতে পারেন। দাম ও পেমেন্ট পদ্ধতি স্টোর থেকে আসে।',
				'checkout_empty'     => 'কার্ট খালি। চেকআউটের আগে একটি পণ্য যোগ করুন।',
				'wishlist_open'      => 'এটা আপনার উইশলিস্ট। দাম স্টোর থেকে আসে।',
				'wishlist_empty'     => 'উইশলিস্ট খালি। কার্ড থেকে একটি পণ্য সেভ করুন।',
				'wishlist_saved'     => '%s উইশলিস্টে আছে।',
				'wishlist_already'   => '%s আগে থেকেই উইশলিস্টে আছে।',
				'wishlist_need_item' => 'আগে একটি পণ্য খুঁজুন, তারপর সেভ করতে বলুন।',
				'wishlist_off'       => 'উইশলিস্ট এখন চালু নেই।',
				'wishlist_choose'    => 'এগুলোর কোনটি সেভ করব? কার্ডে Save ব্যবহার করুন।',
				'buy_which'          => 'কোনটি অর্ডার করতে চান? কার্ডে Add to cart ব্যবহার করুন।',
				'buy_options'        => '%s-এর অপশন বেছে নিন, তারপর কার্টে যোগ করুন।',
				'buy_unavailable'    => '%s এখন কার্টে যোগ করা যাচ্ছে না।',
				'buy_use_card'       => 'অর্ডার করতে %s-এ Add to cart ব্যবহার করুন।',
				'buy_confirm'        => 'কার্ট পরিবর্তন নিশ্চিত করুন।',
				'rec_need_seed'      => 'আগে একটি পণ্য খুঁজুন, তারপর আপগ্রেড বা সাথে মানানসই কিছু জিজ্ঞেস করুন।',
				'rec_none'           => 'মিল আছে এমন কোনো পণ্য পাইনি।',
				'recommended'        => 'আপনার জন্য সাজেস্টেড',
				'upgrade'            => 'আরও ভালো কিছু খুঁজছেন?',
				'also_need'          => 'এগুলোও লাগতে পারে',
				'also_like'          => 'এগুলোও পছন্দ হতে পারে',
				'complete_purchase'  => 'কেনাকাটা সম্পূর্ণ করুন',
				'handoff'            => 'নাম, ইমেইল ও প্রশ্ন লিখুন। স্টোর টিম ইমেইলে উত্তর দেবে।',
				'order_request_form' => 'বাতিল বা রিফান্ডের অনুরোধ স্টোরের একজন দেখবেন। ফর্মটি পূরণ করুন। অ্যাসিস্ট্যান্ট অর্ডার বাতিল বা রিফান্ড করবে না।',
				'order_request_form_for' => 'অর্ডার #%s-এর বাতিল বা রিফান্ডের অনুরোধ স্টোরের একজন দেখবেন। ফর্মটি পূরণ করুন। অ্যাসিস্ট্যান্ট অর্ডার বাতিল বা রিফান্ড করবে না।',
				'order_request_off'  => 'চ্যাটে বাতিল বা রিফান্ডের অনুরোধ এখন নেওয়া হচ্ছে না।',
				'free_shipping_off'  => 'ফ্রি শিপিংয়ের বাকি অঙ্ক এখন দেখানো হচ্ছে না।',
				'free_shipping_none' => 'WooCommerce-এ ফ্রি শিপিংয়ের ন্যূনতম অঙ্ক সেট করা নেই।',
				'free_shipping_coupon' => 'ফ্রি শিপিংয়ের জন্য কার্টে ফ্রি-শিপিং কুপন লাগবে।',
				'free_shipping_left' => 'ফ্রি শিপিং পেতে আরও %s যোগ করুন।',
				'free_shipping_empty' => 'ফ্রি শিপিং পেতে কার্টে %s যোগ করুন।',
				'free_shipping_reached' => 'আপনার কার্ট ফ্রি শিপিংয়ের যোগ্য।',
				'budget_off'         => 'বাজেটের বাকি অঙ্ক এখন দেখানো হচ্ছে না।',
				'budget_none'        => 'আগে বাজেট বলুন, যেমন “৮০ ডলারের মধ্যে”।',
				'budget_left'        => 'আপনার %2$s বাজেটের মধ্যে আর %1$s বাকি।',
				'budget_reached'     => 'কার্ট আপনার %s বাজেট পুরো ব্যবহার করেছে।',
				'budget_over'        => 'কার্ট %1$s, যা %2$s বাজেটের বেশি।',
				'budget_suggest'     => 'এই পণ্যগুলো বাকি বাজেটের মধ্যে পড়ে।',
				'filter_under'       => '%s-এর নিচে',
				'filter_over'        => '%s-এর উপরে',
				'filter_around'      => 'প্রায় %s',
				'filter_in_stock'    => 'স্টকে আছে',
				'filter_out_of_stock'=> 'স্টকে নেই',
				'filter_on_sale'     => 'সেলে',
				'filter_featured'    => 'ফিচার্ড',
				'filter_size'        => 'সাইজ %s',
				'filter_men'         => 'পুরুষ',
				'filter_women'       => 'নারী',
				'filter_kids'        => 'শিশু',
				'filter_remove'      => '%s সরান',
				'search_filters'     => 'চালু ফিল্টার',
				'buy_again_off'      => 'আবার কেনার সুবিধা এখন নেই।',
				'buy_again_login'    => 'শেষ অর্ডারের পণ্য আবার কিনতে সাইন ইন করুন।',
				'buy_again_none'     => 'এই অ্যাকাউন্টে আগের কোনো অর্ডার পাওয়া যায়নি।',
				'buy_again_unavailable' => 'সেই পণ্যগুলো এখন কার্টে যোগ করা যাচ্ছে না।',
				'buy_again_choose'   => 'এগুলো অর্ডার #%s-এর পণ্য। কার্ড থেকে Add to cart ব্যবহার করুন।',
				'recently_viewed'    => 'এগুলো আপনি সম্প্রতি দেখেছেন।',
				'recently_viewed_empty' => 'এই সেশনে এখনো কোনো পণ্য দেখা হয়নি।',
				'recently_viewed_off' => 'সম্প্রতি দেখা পণ্য এখন দেখানো হচ্ছে না।',
				'gift_finder_off'    => 'গিফট ফাইন্ডার এখন নেই।',
				'gift_finder_who'    => 'উপহারটি কার জন্য?',
				'gift_finder_budget' => 'বাজেট কত?',
				'gift_finder_occasion' => 'কোন উপলক্ষ?',
				'gift_finder_results' => 'এই স্টোর থেকে উপহারের আইডিয়া এখানে।',
				'browse_gift_label'  => 'গিফট ফাইন্ডার',
				'size_guide_off'     => 'সাইজ গাইড এখন নেই।',
				'size_guide_need_product' => 'কোন পণ্যের সাইজ দেখব?',
				'size_guide_none'    => '%s-এ এই স্টোরে সাইজ বা ফিট অ্যাট্রিবিউট নেই।',
				'size_guide_from'    => '%1$s-এর সাইজ ও ফিট: %2$s।',
				'store_hours_off'    => 'দোকানের সময়সূচি দেওয়া নেই। আপনি এখানে কেনাকাটা চালিয়ে যেতে পারেন।',
				'store_hours_open'   => 'দোকান এখন খোলা।',
				'store_hours_closed' => 'দোকান এখন বন্ধ। আপনি এখনও এখানে কেনাকাটা করতে পারেন।',
				'store_hours_schedule' => 'সময়সূচি:',
				'store_hours_day_closed' => 'বন্ধ',
				'live_chat_wait'     => 'স্টোরের একজন এখানে উত্তর দেবেন। আপনি লিখতে থাকতে পারেন।',
				'live_chat_sent'     => 'আপনার মেসেজ স্টোর টিমের কাছে গেছে।',
				'live_chat_closed'   => 'স্টোর টিম এই চ্যাট শেষ করেছে। অ্যাসিস্ট্যান্ট দিয়ে কেনাকাটা চালিয়ে যেতে পারেন।',
				'placeholder'        => 'পণ্য সম্পর্কে জিজ্ঞেস করুন…',
				'send'               => 'পাঠান',
				'add_to_cart'        => 'কার্টে যোগ করুন',
				'view_product'       => 'পণ্য দেখুন',
				'in_stock_label'     => 'স্টকে আছে',
				'out_of_stock_label' => 'স্টকে নেই',
				'backorder_label'    => 'ব্যাকঅর্ডারে অর্ডার করা যায়',
				'only_left_label'    => 'মাত্র %dটা বাকি',
				'card_rating_label'  => '%1$s · %2$dটি রিভিউ',
				'card_rating_one_label' => '%s · ১টি রিভিউ',
				'ask_product'        => 'এই পণ্য সম্পর্কে জিজ্ঞেস করুন',
				'close'              => 'শপিং সহকারী বন্ধ করুন',
				'invite'             => 'পণ্য খুঁজতে সাহায্য লাগবে? শপিং সহকারীকে জিজ্ঞেস করুন।',
				'invite_product'     => 'এই পণ্য নিয়ে প্রশ্ন আছে? শপিং সহকারীকে জিজ্ঞেস করুন।',
				'invite_dismiss'     => 'আমন্ত্রণ বন্ধ করুন',
				'browse_sale'        => 'এখন সেলে থাকা পণ্যগুলো এখানে।',
				'browse_featured'    => 'ফিচার্ড পণ্যগুলো এখানে।',
				'browse_category'    => '%s ক্যাটাগরির পণ্যগুলো এখানে।',
				'browse_popular'     => 'জনপ্রিয় পণ্যগুলো এখানে।',
				'browse_new'         => 'নতুন পণ্যগুলো এখানে।',
				'browse_sale_label'  => 'সেল',
				'browse_featured_label' => 'ফিচার্ড',
				'browse_popular_label' => 'জনপ্রিয়',
				'browse_new_label'   => 'নতুন এসেছে',
				'browse_coupons_label' => 'কুপন',
				'apply_coupon'       => 'প্রয়োগ করুন',
				'coupon_list'        => 'স্টোরের বৈধ কুপনগুলো এখানে।',
				'coupon_none'        => 'এখন কোনো বৈধ কুপন নেই।',
				'coupon_invalid'     => 'এই কুপনটি পাওয়া যাচ্ছে না।',
				'coupon_confirm'     => 'এই কুপন প্রয়োগ করতে নিশ্চিত করুন।',
				'coupon_applied'     => 'কুপন কার্টে প্রয়োগ হয়েছে।',
				'coupon_code'        => 'কুপন কোড',
				'coupon_placeholder' => 'কুপন কোড লিখুন',
				'remove_coupon'      => 'কুপন সরান',
				'coupon_removed'     => 'কুপন কার্ট থেকে সরানো হয়েছে।',
				'coupon_apply_error' => 'এই কুপন প্রয়োগ করা যায়নি।',
				'cart_discount'      => 'ছাড়',
				'lead_title'         => 'যোগাযোগ রাখুন',
				'lead_help'          => 'স্টোর যেন পরে যোগাযোগ করতে পারে, নাম ও ইমেইল দিন।',
				'lead_name'          => 'আপনার নাম',
				'lead_email'         => 'আপনার ইমেইল',
				'lead_consent'       => 'পণ্য ও অফারের ইমেইল পাঠান',
				'chat_consent'       => 'এই চ্যাট আপনার মেসেজ রাখে, যাতে স্টোর উত্তর দিতে ও দেখতে পারে। চ্যাট শুরু করতে সম্মতি দিন।',
				'chat_consent_accept' => 'সম্মতি দিয়ে চালিয়ে যান',
				'chat_consent_policy' => 'প্রাইভেসি নীতি',
				'chat_consent_needed' => 'চ্যাট করার আগে প্রাইভেসি নোটিশ গ্রহণ করুন।',
				'lead_submit'        => 'সেভ করুন',
				'lead_skip'          => 'এড়িয়ে যান',
				'lead_success'       => 'ধন্যবাদ। স্টোর আপনার তথ্য পেয়েছে।',
				'lead_invalid'       => 'নাম ও একটি বৈধ ইমেইল দিন।',
				'lead_error'         => 'তথ্য সেভ করা যায়নি। আবার চেষ্টা করুন।',
				'browse_prev'        => 'আগের',
				'browse_next'        => 'পরের',
				'feedback_up'        => 'কাজে লেগেছে',
				'feedback_down'      => 'কাজে লাগেনি',
				'feedback_thanks'    => 'মতামতের জন্য ধন্যবাদ।',
				'feedback_handoff'   => 'দুঃখিত, উত্তরটি মেলেনি। স্টোর টিমকে পাঠাতে পারেন।',
				'feedback_review'    => 'ধন্যবাদ। স্টোর এই উত্তরটি দেখবে।',
				'feedback_error'     => 'রেটিং সেভ করা যায়নি। আবার চেষ্টা করুন।',
				'blocklist'          => 'আমি শুধু এই স্টোরের পণ্য ও তথ্য নিয়ে সাহায্য করতে পারি। এখানে কী খুঁজছেন?',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function hi(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => 'ये सबसे करीबी परिणाम हैं।',
				'similar'            => 'सटीक मेल नहीं मिला। मिलते-जुलते उत्पाद ये हैं।',
				'in_stock'           => '%s स्टॉक में है।',
				'out_of_stock'       => '%s अभी स्टॉक में नहीं है।',
				'price_is'           => '%1$s की कीमत %2$s है।',
				'catalog_product'    => 'स्टोर कैटलॉग से %s।',
				'upgrade'            => 'क्या आप बेहतर विकल्प ढूँढ रहे हैं?',
				'also_need'          => 'आपको ये भी चाहिए हो सकते हैं',
				'placeholder'        => 'उत्पादों के बारे में पूछें…',
				'send'               => 'भेजें',
				'add_to_cart'        => 'कार्ट में जोड़ें',
				'view_product'       => 'उत्पाद देखें',
				'in_stock_label'     => 'स्टॉक में',
				'out_of_stock_label' => 'स्टॉक में नहीं',
				'only_left_label'    => 'केवल %d बचे हैं',
				'card_rating_label'  => '%1$s · %2$d समीक्षाएँ',
				'card_rating_one_label' => '%s · 1 समीक्षा',
				'ask_product'        => 'इस उत्पाद के बारे में पूछें',
				'close'              => 'शॉपिंग सहायक बंद करें',
				'invite'             => 'उत्पाद खोजने में मदद चाहिए? शॉपिंग सहायक से पूछें।',
				'invite_product'     => 'इस उत्पाद के बारे में सवाल हैं? शॉपिंग सहायक से पूछें।',
				'invite_dismiss'     => 'निमंत्रण बंद करें',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function zh(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => '以下是最接近的结果。',
				'similar'            => '没有完全匹配的商品。这些相似商品可供参考。',
				'in_stock'           => '%s 有货。',
				'out_of_stock'       => '%s 目前缺货。',
				'price_is'           => '%1$s 的价格是 %2$s。',
				'catalog_product'    => '这是商店目录中的 %s。',
				'upgrade'            => '想看看更高配置的选择吗？',
				'also_need'          => '你可能还需要',
				'placeholder'        => '询问商品…',
				'send'               => '发送',
				'add_to_cart'        => '加入购物车',
				'view_product'       => '查看商品',
				'in_stock_label'     => '有货',
				'out_of_stock_label' => '缺货',
				'only_left_label'    => '仅剩 %d 件',
				'card_rating_label'  => '%1$s · %2$d 条评价',
				'card_rating_one_label' => '%s · 1 条评价',
				'ask_product'        => '询问此商品',
				'close'              => '关闭购物助手',
				'invite'             => '需要帮助寻找商品吗？问问购物助手。',
				'invite_product'     => '对这件商品有疑问？问问购物助手。',
				'invite_dismiss'     => '关闭邀请',
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function ja(): array {
		return array_merge(
			self::en(),
			array(
				'closest'            => '近い商品はこちらです。',
				'similar'            => '完全一致はありません。近い商品はこちらです。',
				'in_stock'           => '%s は在庫があります。',
				'out_of_stock'       => '%s は現在在庫切れです。',
				'price_is'           => '%1$s の価格は %2$s です。',
				'catalog_product'    => 'ストアカタログの %s です。',
				'upgrade'            => '上位モデルをお探しですか？',
				'also_need'          => 'こちらも必要かもしれません',
				'placeholder'        => '商品について質問…',
				'send'               => '送信',
				'add_to_cart'        => 'カートに追加',
				'view_product'       => '商品を見る',
				'in_stock_label'     => '在庫あり',
				'out_of_stock_label' => '在庫切れ',
				'only_left_label'    => '残り%d点',
				'card_rating_label'  => '%1$s · レビュー%2$d件',
				'card_rating_one_label' => '%s · レビュー1件',
				'ask_product'        => 'この商品について質問',
				'close'              => 'ショッピングアシスタントを閉じる',
				'invite'             => '商品探しのお手伝いが必要ですか？アシスタントに聞いてください。',
				'invite_product'     => 'この商品について質問がありますか？アシスタントに聞いてください。',
				'invite_dismiss'     => '案内を閉じる',
			)
		);
	}
}
