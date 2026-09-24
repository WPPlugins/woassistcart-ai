<?php
/**
 * Storefront quick-action buttons.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Merchant-configured chips shown above the chat composer.
 *
 * AI Action rows store an instruction server-side. The widget only ever
 * receives an id, label, icon and type — never the prompt.
 *
 * @since 0.11.0
 */
final class Quick_Actions {

	public const MAX          = 3;
	public const MAX_LABEL    = 48;
	public const MAX_MESSAGE  = 400;
	public const MAX_INSTRUCTION = 800;

	/**
	 * Absolute ceiling even when a Pro filter raises the free cap.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public const MAX_HARD = 20;

	/**
	 * Settings.
	 *
	 * @since 0.11.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.11.0
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Button types the admin may choose.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string,string>
	 */
	public static function types(): array {
		$types = array(
			'chat_message'  => __( 'Chat Message', 'woassistcart-ai' ),
			'link'          => __( 'Link', 'woassistcart-ai' ),
			'contact_form'  => __( 'Contact Form', 'woassistcart-ai' ),
			'ai_action'     => __( 'AI Action', 'woassistcart-ai' ),
		);

		/**
		 * Filters available Quick Action button types.
		 *
		 * @since 0.11.0
		 *
		 * @param array<string,string> $types Type key => label.
		 */
		$filtered = apply_filters( 'woassistcart_ai_quick_action_types', $types );

		return is_array( $filtered ) ? $filtered : $types;
	}

	/**
	 * AI Action workflow kinds.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string,string>
	 */
	public static function action_types(): array {
		return array(
			'search'         => __( 'Product Search', 'woassistcart-ai' ),
			'recommendation' => __( 'Product Recommendation', 'woassistcart-ai' ),
			'comparison'     => __( 'Product Comparison', 'woassistcart-ai' ),
			'qa'             => __( 'Product Q&A', 'woassistcart-ai' ),
			'cart'           => __( 'Cart Assistant', 'woassistcart-ai' ),
			'order'          => __( 'Order Assistant', 'woassistcart-ai' ),
			'sales'          => __( 'Sales Assistant', 'woassistcart-ai' ),
			'custom'         => __( 'Custom AI Action', 'woassistcart-ai' ),
		);
	}

	/**
	 * Allowed icon keys.
	 *
	 * @since 0.11.0
	 *
	 * @return array<string,string>
	 */
	public static function icons(): array {
		return array(
			'search'   => __( 'Search', 'woassistcart-ai' ),
			'sparkles' => __( 'Sparkles', 'woassistcart-ai' ),
			'compare'  => __( 'Compare', 'woassistcart-ai' ),
			'package'  => __( 'Package', 'woassistcart-ai' ),
			'dollar'   => __( 'Price', 'woassistcart-ai' ),
			'help'     => __( 'Help', 'woassistcart-ai' ),
			'cart'     => __( 'Cart', 'woassistcart-ai' ),
			'chat'     => __( 'Chat', 'woassistcart-ai' ),
			'link'     => __( 'Link', 'woassistcart-ai' ),
			'mail'     => __( 'Mail', 'woassistcart-ai' ),
			'bolt'     => __( 'AI', 'woassistcart-ai' ),
		);
	}

	/**
	 * Untranslated AI Action template catalog (safe before `init`).
	 *
	 * Stored defaults and activation seeding must not call translation
	 * functions. Admin UI wraps these via {@see templates()}.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array{label:string,icon:string,action_type:string,instruction:string}>
	 */
	public static function templates_catalog(): array {
		return array(
			'find_products'      => array(
				'label'       => 'Find Products',
				'icon'        => 'search',
				'action_type' => 'search',
				'instruction' => 'Help the customer find suitable products from the WooCommerce catalog. Ask clarifying questions when necessary.',
			),
			'help_me_choose'     => array(
				'label'       => 'Help Me Choose',
				'icon'        => 'sparkles',
				'action_type' => 'recommendation',
				'instruction' => 'Act as a shopping assistant. Ask the customer about their requirements, budget and preferences, then recommend the most suitable WooCommerce products.',
			),
			'recommend_products' => array(
				'label'       => 'Recommend Products',
				'icon'        => 'sparkles',
				'action_type' => 'recommendation',
				'instruction' => 'Understand the customer\'s needs and recommend the most suitable products from the actual WooCommerce catalog.',
			),
			'compare_products'   => array(
				'label'       => 'Compare Products',
				'icon'        => 'compare',
				'action_type' => 'comparison',
				'instruction' => 'Help the customer compare relevant WooCommerce products and explain the key differences using verified product information.',
			),
			'product_questions'  => array(
				'label'       => 'Product Questions',
				'icon'        => 'help',
				'action_type' => 'qa',
				'instruction' => 'Answer the customer\'s questions about WooCommerce products using only verified WooCommerce product data.',
			),
			'track_my_order'     => array(
				'label'       => 'Track My Order',
				'icon'        => 'package',
				'action_type' => 'order',
				'instruction' => 'Help the authenticated customer check their order status. Only access orders belonging to the current customer.',
			),
			'shopping_assistant' => array(
				'label'       => 'Shopping Assistant',
				'icon'        => 'bolt',
				'action_type' => 'sales',
				'instruction' => 'Act as an AI shopping assistant and help the customer discover, compare and select suitable products.',
			),
		);
	}

	/**
	 * Editable AI Action templates (translated; call at `init` or later).
	 *
	 * @since 0.11.0
	 *
	 * @return array<string,array{label:string,icon:string,action_type:string,instruction:string}>
	 */
	public static function templates(): array {
		$catalog   = self::templates_catalog();
		$templates = array(
			'find_products'      => array(
				'label'       => __( 'Find Products', 'woassistcart-ai' ),
				'icon'        => $catalog['find_products']['icon'],
				'action_type' => $catalog['find_products']['action_type'],
				'instruction' => __( 'Help the customer find suitable products from the WooCommerce catalog. Ask clarifying questions when necessary.', 'woassistcart-ai' ),
			),
			'help_me_choose'     => array(
				'label'       => __( 'Help Me Choose', 'woassistcart-ai' ),
				'icon'        => $catalog['help_me_choose']['icon'],
				'action_type' => $catalog['help_me_choose']['action_type'],
				'instruction' => __( 'Act as a shopping assistant. Ask the customer about their requirements, budget and preferences, then recommend the most suitable WooCommerce products.', 'woassistcart-ai' ),
			),
			'recommend_products' => array(
				'label'       => __( 'Recommend Products', 'woassistcart-ai' ),
				'icon'        => $catalog['recommend_products']['icon'],
				'action_type' => $catalog['recommend_products']['action_type'],
				'instruction' => __( 'Understand the customer\'s needs and recommend the most suitable products from the actual WooCommerce catalog.', 'woassistcart-ai' ),
			),
			'compare_products'   => array(
				'label'       => __( 'Compare Products', 'woassistcart-ai' ),
				'icon'        => $catalog['compare_products']['icon'],
				'action_type' => $catalog['compare_products']['action_type'],
				'instruction' => __( 'Help the customer compare relevant WooCommerce products and explain the key differences using verified product information.', 'woassistcart-ai' ),
			),
			'product_questions'  => array(
				'label'       => __( 'Product Questions', 'woassistcart-ai' ),
				'icon'        => $catalog['product_questions']['icon'],
				'action_type' => $catalog['product_questions']['action_type'],
				'instruction' => __( 'Answer the customer\'s questions about WooCommerce products using only verified WooCommerce product data.', 'woassistcart-ai' ),
			),
			'track_my_order'     => array(
				'label'       => __( 'Track My Order', 'woassistcart-ai' ),
				'icon'        => $catalog['track_my_order']['icon'],
				'action_type' => $catalog['track_my_order']['action_type'],
				'instruction' => __( 'Help the authenticated customer check their order status. Only access orders belonging to the current customer.', 'woassistcart-ai' ),
			),
			'shopping_assistant' => array(
				'label'       => __( 'Shopping Assistant', 'woassistcart-ai' ),
				'icon'        => $catalog['shopping_assistant']['icon'],
				'action_type' => $catalog['shopping_assistant']['action_type'],
				'instruction' => __( 'Act as an AI shopping assistant and help the customer discover, compare and select suitable products.', 'woassistcart-ai' ),
			),
		);

		/**
		 * Filters predefined AI Action templates.
		 *
		 * @since 0.11.0
		 *
		 * @param array<string,array<string,string>> $templates Templates keyed by id.
		 */
		$filtered = apply_filters( 'woassistcart_ai_ai_action_templates', $templates );

		return is_array( $filtered ) ? $filtered : $templates;
	}

	/**
	 * Default Quick Action buttons shipped on a fresh install.
	 *
	 * Labels/instructions are stored in English (source language). Merchants
	 * may edit them later. No translation calls — safe before `init`.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function defaults(): array {
		$templates = self::templates_catalog();
		$seed      = array(
			'find_products'      => 'qa_a1b2c3d4e5f1',
			'track_my_order'     => 'qa_a1b2c3d4e5f2',
			'shopping_assistant' => 'qa_a1b2c3d4e5f3',
		);
		$out       = array();

		foreach ( $seed as $template_id => $id ) {
			if ( ! isset( $templates[ $template_id ] ) || ! is_array( $templates[ $template_id ] ) ) {
				continue;
			}

			$tpl = $templates[ $template_id ];

			$out[] = array(
				'id'          => $id,
				'type'        => 'ai_action',
				'label'       => (string) ( $tpl['label'] ?? '' ),
				'icon'        => (string) ( $tpl['icon'] ?? 'bolt' ),
				'enabled'     => true,
				'message'     => '',
				'url'         => '',
				'action_type' => (string) ( $tpl['action_type'] ?? 'custom' ),
				'instruction' => (string) ( $tpl['instruction'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * Maximum buttons allowed on this site (free = 3; Pro may raise via filter).
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function max_allowed(): int {
		/**
		 * Filters how many Quick Action buttons may be saved and shown.
		 *
		 * The free plugin defaults to 3. WoAssistCart AI Pro may raise this.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max Maximum buttons.
		 */
		$max = (int) apply_filters( 'woassistcart_ai_quick_actions_max', self::MAX );

		return max( 1, min( self::MAX_HARD, $max ) );
	}

	/**
	 * Sanitizes a submitted button list.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $input Raw POST value.
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitize( mixed $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		unset( $input['_present'] );

		$out   = array();
		$seen  = array();
		$types = array_keys( self::types() );
		$icons = array_keys( self::icons() );
		$kinds = array_keys( self::action_types() );

		foreach ( $input as $row ) {
			if ( count( $out ) >= self::max_allowed() ) {
				break;
			}

			if ( ! is_array( $row ) ) {
				continue;
			}

			$type = isset( $row['type'] ) ? sanitize_key( (string) $row['type'] ) : 'chat_message';
			if ( ! in_array( $type, $types, true ) ) {
				$type = 'chat_message';
			}

			$icon = isset( $row['icon'] ) ? sanitize_key( (string) $row['icon'] ) : 'chat';
			if ( ! in_array( $icon, $icons, true ) ) {
				$icon = 'ai_action' === $type ? 'bolt' : 'chat';
			}

			$action_type = isset( $row['action_type'] ) ? sanitize_key( (string) $row['action_type'] ) : 'custom';
			if ( ! in_array( $action_type, $kinds, true ) ) {
				$action_type = 'custom';
			}

			$id = self::sanitize_id( isset( $row['id'] ) ? (string) $row['id'] : '' );
			if ( isset( $seen[ $id ] ) ) {
				$id = self::new_id();
			}
			$seen[ $id ] = true;

			$item = array(
				'id'          => $id,
				'type'        => $type,
				'label'       => self::clamp( isset( $row['label'] ) ? (string) $row['label'] : '', self::MAX_LABEL ),
				'icon'        => $icon,
				'enabled'     => ! empty( $row['enabled'] ),
				'message'     => '',
				'url'         => '',
				'action_type' => 'custom',
				'instruction' => '',
			);

			if ( '' === $item['label'] ) {
				continue;
			}

			if ( 'chat_message' === $type ) {
				$item['message'] = self::clamp_textarea( isset( $row['message'] ) ? (string) $row['message'] : $item['label'], self::MAX_MESSAGE );
				if ( '' === $item['message'] ) {
					$item['message'] = $item['label'];
				}
			}

			if ( 'link' === $type || 'contact_form' === $type ) {
				$item['url'] = self::http_url( isset( $row['url'] ) ? (string) $row['url'] : '' );
				if ( '' === $item['url'] ) {
					continue;
				}
			}

			if ( 'ai_action' === $type ) {
				$item['action_type'] = $action_type;
				$item['instruction'] = self::clamp_textarea( isset( $row['instruction'] ) ? (string) $row['instruction'] : '', self::MAX_INSTRUCTION );
				if ( '' === $item['instruction'] ) {
					continue;
				}

				/**
				 * Filters one AI Action configuration before it is stored.
				 *
				 * @since 0.11.0
				 *
				 * @param array<string,mixed> $item Sanitized button.
				 */
				$filtered = apply_filters( 'woassistcart_ai_ai_action_config', $item );
				if ( is_array( $filtered ) ) {
					$item['instruction'] = self::clamp_textarea( isset( $filtered['instruction'] ) ? (string) $filtered['instruction'] : $item['instruction'], self::MAX_INSTRUCTION );
					if ( isset( $filtered['action_type'] ) ) {
						$kind = sanitize_key( (string) $filtered['action_type'] );
						if ( in_array( $kind, $kinds, true ) ) {
							$item['action_type'] = $kind;
						}
					}
				}
			}

			$out[] = $item;
		}

		return $out;
	}

	/**
	 * Buttons safe to send to the storefront widget.
	 *
	 * @since 0.11.0
	 *
	 * @return array<int,array<string,string>>
	 */
	public function public_buttons(): array {
		return self::to_public( $this->all() );
	}

	/**
	 * Public widget payload for a stored list. Never includes instructions.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int,array<string,mixed>> $rows Stored buttons.
	 * @return array<int,array<string,string>>
	 */
	public static function to_public( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['enabled'] ) ) {
				continue;
			}

			$item = array(
				'id'    => (string) ( $row['id'] ?? '' ),
				'type'  => (string) ( $row['type'] ?? '' ),
				'label' => (string) ( $row['label'] ?? '' ),
				'icon'  => (string) ( $row['icon'] ?? '' ),
			);

			if ( 'chat_message' === $item['type'] ) {
				$item['message'] = (string) ( $row['message'] ?? '' );
			}

			if ( 'link' === $item['type'] || 'contact_form' === $item['type'] ) {
				$item['url'] = (string) ( $row['url'] ?? '' );
			}

			$out[] = $item;
		}

		return $out;
	}

	/**
	 * Stored buttons.
	 *
	 * @since 0.11.0
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all(): array {
		$raw = $this->settings->get( 'quick_actions', array() );

		if ( ! is_array( $raw ) || array() === $raw ) {
			return self::defaults();
		}

		return array_values( $raw );
	}

	/**
	 * Writes the default buttons when the stored list is missing or empty.
	 *
	 * Safe to call on boot: never overwrites a merchant-configured non-empty list.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function maybe_seed(): void {
		$stored = get_option( Settings::OPTION_MAIN, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		if ( ! empty( $stored['quick_actions'] ) && is_array( $stored['quick_actions'] ) ) {
			return;
		}

		$stored['quick_actions'] = self::defaults();
		update_option( Settings::OPTION_MAIN, $stored, true );
	}

	/**
	 * Loads an enabled AI Action by id. Never trusts client fields.
	 *
	 * @since 0.11.0
	 *
	 * @param string $id Action id.
	 * @return array<string,mixed>|null
	 */
	public function resolve_ai_action( string $id ): ?array {
		return self::find_enabled_ai_action( $this->all(), $id );
	}

	/**
	 * Finds an enabled AI Action by id. Invalid ids are rejected, not rewritten.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int,array<string,mixed>> $rows Stored buttons.
	 * @param string                         $id   Action id.
	 * @return array<string,mixed>|null
	 */
	public static function find_enabled_ai_action( array $rows, string $id ): ?array {
		$id = strtolower( trim( $id ) );

		if ( 1 !== preg_match( '/^qa_[a-f0-9]{12}$/', $id ) ) {
			return null;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (string) ( $row['id'] ?? '' ) !== $id ) {
				continue;
			}

			if ( 'ai_action' !== ( $row['type'] ?? '' ) || empty( $row['enabled'] ) ) {
				return null;
			}

			if ( '' === trim( (string) ( $row['instruction'] ?? '' ) ) ) {
				return null;
			}

			return $row;
		}

		return null;
	}

	/**
	 * User-message body the agent should receive for an AI Action.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string,mixed> $action Stored action.
	 * @return string
	 */
	public static function agent_message( array $action ): string {
		$label       = isset( $action['label'] ) ? (string) $action['label'] : '';
		$instruction = isset( $action['instruction'] ) ? (string) $action['instruction'] : '';

		return trim(
			sprintf(
				'Shortcut "%1$s". Follow these merchant instructions. Use only approved store tools. Do not invent products, prices, stock or orders.' . "\n\n" . '%2$s',
				$label,
				$instruction
			)
		);
	}

	/**
	 * @param string $value Raw id.
	 * @return string
	 */
	private static function sanitize_id( string $value ): string {
		$value = strtolower( trim( $value ) );

		if ( 1 === preg_match( '/^qa_[a-f0-9]{12}$/', $value ) ) {
			return $value;
		}

		return self::new_id();
	}

	/**
	 * @return string
	 */
	private static function new_id(): string {
		try {
			$hex = bin2hex( random_bytes( 6 ) );
		} catch ( \Exception $e ) {
			$hex = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
		}

		return 'qa_' . $hex;
	}

	/**
	 * @param string $value Text.
	 * @param int    $max   Max length.
	 * @return string
	 */
	private static function clamp( string $value, int $max ): string {
		$value = sanitize_text_field( $value );

		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}

		return $value;
	}

	/**
	 * @param string $value Text.
	 * @param int    $max   Max length.
	 * @return string
	 */
	private static function clamp_textarea( string $value, int $max ): string {
		$value = sanitize_textarea_field( $value );

		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}

		return $value;
	}

	/**
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function http_url( string $url ): string {
		$url = esc_url_raw( trim( $url ) );

		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( (string) $parts['scheme'] );

		return in_array( $scheme, array( 'http', 'https' ), true ) ? $url : '';
	}
}
