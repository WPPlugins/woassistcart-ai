<?php
/**
 * Approved tool catalog.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Frozen allow-list of tool names the model may request.
 *
 * Names are data, never PHP callables. A model-supplied string is executed
 * only after it matches this list and a registered {@see \WoassistcartAi\Contracts\Tool_Interface}.
 *
 * @since 0.8.0
 */
final class Approved_Tool_Catalog {

	/**
	 * Core tools the sales agent may orchestrate.
	 *
	 * @since 0.8.0
	 * @var string[]
	 */
	private const CORE = array(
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
		'get_cart',
		'add_to_cart',
		'update_quantity',
		'remove_from_cart',
		'clear_cart',
		'list_available_coupons',
		'apply_coupon',
		'list_my_orders',
		'get_order',
		'verify_guest_order',
	);

	/**
	 * Names that must never be treated as tools, even if an add-on registers them.
	 *
	 * @since 0.8.0
	 * @var string[]
	 */
	private const DENIED = array(
		'eval',
		'assert',
		'exec',
		'system',
		'passthru',
		'shell_exec',
		'proc_open',
		'popen',
		'pcntl_exec',
		'call_user_func',
		'call_user_func_array',
		'create_function',
		'include',
		'include_once',
		'require',
		'require_once',
		'file_get_contents',
		'file_put_contents',
		'fopen',
		'unlink',
		'mail',
		'curl_exec',
		'preg_replace',
		'unserialize',
	);

	/**
	 * Returns the core approved names.
	 *
	 * @since 0.8.0
	 *
	 * @return string[]
	 */
	public static function names(): array {
		$names = self::CORE;

		/**
		 * Filters the approved tool catalog.
		 *
		 * Add-ons that register a tool via `woassistcart_ai_register_tools` must also add
		 * its name here or the orchestrator will refuse to execute it.
		 *
		 * @since 0.8.0
		 *
		 * @param string[] $names Approved tool names.
		 */
		$filtered = apply_filters( 'woassistcart_ai_approved_tool_names', $names );

		if ( ! is_array( $filtered ) ) {
			return self::CORE;
		}

		$out = array();

		foreach ( $filtered as $name ) {
			$normalized = self::normalize( (string) $name );

			if ( null !== $normalized ) {
				$out[] = $normalized;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a model-supplied name is an approved catalog tool.
	 *
	 * @since 0.8.0
	 *
	 * @param string $name Raw name.
	 * @return bool
	 */
	public static function is_approved( string $name ): bool {
		$normalized = self::normalize( $name );

		return null !== $normalized && in_array( $normalized, self::names(), true );
	}

	/**
	 * Returns a safe tool key, or null when the name must not be dispatched.
	 *
	 * The original string must already be a snake_case key. Anything that
	 * sanitizes to a different value (paths, PHP callables, punctuation) is
	 * rejected rather than rewritten into a nearby tool name.
	 *
	 * @since 0.8.0
	 *
	 * @param string $name Raw name.
	 * @return string|null
	 */
	public static function normalize( string $name ): ?string {
		$name = trim( $name );

		if ( '' === $name || 80 < strlen( $name ) ) {
			return null;
		}

		$sanitized = sanitize_key( $name );

		if ( $name !== $sanitized ) {
			return null;
		}

		if ( in_array( $sanitized, self::DENIED, true ) ) {
			return null;
		}

		return $sanitized;
	}
}
