<?php
/**
 * Uninstall handler.
 *
 * Data destruction is opt-in. A routine deactivate/reactivate cycle, or removing
 * the plugin to try a different one, must never silently destroy a store's
 * conversation history, analytics or audit trail.
 *
 * @package WoassistcartAi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';

WoassistcartAi\Autoloader::register();

WoassistcartAi\Uninstaller::uninstall();
