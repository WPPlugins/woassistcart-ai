<?php
/**
 * Image search exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a shopper image cannot be searched.
 *
 * @since 1.0.13
 */
final class Image_Search_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 1.0.13
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_image_search';

	/**
	 * HTTP status.
	 *
	 * @since 1.0.13
	 * @var int
	 */
	protected int $status = 400;
}
