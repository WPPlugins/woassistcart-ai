<?php
/**
 * Encryption exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when credentials cannot be encrypted or decrypted.
 *
 * The plugin fails closed here: if AES-256-GCM is unavailable it refuses to
 * store an API key rather than quietly writing it to the database in plain
 * text.
 *
 * @since 0.2.0
 */
class Encryption_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_encryption_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 500;
}
