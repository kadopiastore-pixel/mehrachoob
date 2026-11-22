<?php
/**
 * Uninstall: removes roles and custom caps only.
 *
 * Business data (tables, options) is deliberately kept: deleting the plugin must
 * never destroy price history, leads or the audit log. Drop tables by hand if needed.
 *
 * @package Woodshop\Core
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Roles/Capabilities.php';

\Woodshop\Core\Roles\Capabilities::uninstall();
