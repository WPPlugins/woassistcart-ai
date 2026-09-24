<?php
/**
 * Resolved response language for one turn.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Allow-listed language the assistant should reply in.
 *
 * @since 0.16.0
 */
final class Language_Decision {

	/**
	 * Constructor.
	 *
	 * @since 0.16.0
	 *
	 * @param string $code   ISO 639-1 code.
	 * @param string $source merchant, detected, remembered, or default.
	 * @param string $dir    ltr or rtl.
	 */
	public function __construct(
		public readonly string $code,
		public readonly string $source,
		public readonly string $dir
	) {}

	/**
	 * Whether assistant text should be laid out right-to-left.
	 *
	 * @since 0.16.0
	 *
	 * @return bool
	 */
	public function is_rtl(): bool {
		return 'rtl' === $this->dir;
	}
}
