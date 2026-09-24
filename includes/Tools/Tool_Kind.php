<?php
/**
 * Tool kind.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Read versus mutate. Mutating cart tools require confirmation.
 *
 * @since 0.3.0
 */
enum Tool_Kind: string {

	case READ   = 'read';
	case MUTATE = 'mutate';
}
