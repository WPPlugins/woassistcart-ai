<?php
/**
 * Unknown tool exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The model named a tool that is not on the frozen whitelist.
 *
 * @since 0.3.0
 */
class Unknown_Tool_Exception extends Tool_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_unknown_tool';
}
