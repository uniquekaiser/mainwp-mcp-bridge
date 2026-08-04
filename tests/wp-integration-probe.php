<?php
/**
 * WP-CLI integration probe for the disposable WordPress test matrix.
 *
 * @package MainWPMCPBridge
 */

$status  = \MainWP\MCP\Bridge\Dependencies::status();
$tools   = \MainWP\MCP\Bridge\Tool_Factory::build( \MainWP\MCP\Bridge\Settings::get() );
$adapter = \WP\MCP\Core\McpAdapter::instance();
$server  = $adapter->get_server( 'mainwp' );
$routes  = rest_get_server()->get_routes();
$route   = isset( $routes['/mcp/mainwp'] );
$updater = \MainWP\MCP\Bridge\GitHub_Updater::is_initialized();

$result = array(
	'dependencies' => $status,
	'server'       => null !== $server,
	'route'        => $route,
	'tools'        => count( $tools ),
	'updater'      => $updater,
);

echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI diagnostic output.

if ( empty( $status['ready'] ) || null === $server || ! $route || count( $tools ) < 62 || ! $updater ) {
	exit( 1 );
}
