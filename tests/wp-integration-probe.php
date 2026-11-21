<?php
/**
 * WP-CLI integration probe for the disposable WordPress test matrix.
 *
 * @package MainWPMCPBridge
 */

$status   = \MainWP\MCP\Bridge\Dependencies::status();
$settings = \MainWP\MCP\Bridge\Settings::get();
$context  = \MainWP\MCP\Bridge\Dependencies::preferred_adapter_context();
if ( empty( $context['api_ok'] ) ) {
	throw new RuntimeException( 'No compatible adapter available for this integration probe.' );
}
$tools    = \MainWP\MCP\Bridge\Tool_Factory::build( $settings, $context['component_namespace'] );
$abilities = \MainWP\MCP\Bridge\Tool_Factory::discover( $settings );
$adapter = $context['adapter_class']::instance();
$server  = $adapter->get_server( 'mainwp' );
$routes  = rest_get_server()->get_routes();
$route   = isset( $routes['/mcp/mainwp'] );
$updater = \MainWP\MCP\Bridge\GitHub_Updater::is_initialized();
$public  = \MainWP\MCP\Bridge\Ability_Exposure::public_count( $abilities );
$dedicated = \MainWP\MCP\Bridge\Settings::uses_dedicated_server( $settings );
$existing  = \MainWP\MCP\Bridge\Settings::uses_existing_server( $settings );

$result = array(
	'dependencies' => $status,
	'server'       => null !== $server,
	'route'        => $route,
	'tools'        => count( $tools ),
	'public'       => $public,
	'exposure_mode' => $settings['exposure_mode'],
	'updater'      => $updater,
);

echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI diagnostic output.

$dedicated_failed = $dedicated ? ( null === $server || ! $route ) : ( null !== $server || $route );
$existing_failed  = $existing ? $public < 62 : $public > 0;
if ( empty( $status['ready'] ) || $dedicated_failed || $existing_failed || count( $tools ) < 62 || ! $updater ) {
	exit( 1 );
}
