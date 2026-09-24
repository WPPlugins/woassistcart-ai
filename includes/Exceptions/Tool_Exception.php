<?php
/**
 * Tool exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a tool cannot run. The executor converts this into a Tool_Result.
 *
 * @since 0.3.0
 */
class Tool_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_tool_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	protected int $status = 400;
}
