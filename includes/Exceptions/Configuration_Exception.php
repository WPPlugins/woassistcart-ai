<?php
/**
 * Configuration exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when the plugin is misconfigured: no provider selected, no API key, an
 * unusable base URL, or a setting that fails validation.
 *
 * @since 0.2.0
 */
class Configuration_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_configuration_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 500;
}
