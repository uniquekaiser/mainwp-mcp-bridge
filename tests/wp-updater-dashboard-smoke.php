<?php
/**
 * Prove that the GitHub release is injected into WordPress's plugin update list.
 *
 * This file is evaluated by WP-CLI and intentionally omits strict_types.
 *
 * @package MainWPMCPBridge
 */

$expected = getenv( 'EXPECTED_UPDATE_VERSION' );
$checker  = \MainWP\MCP\Bridge\GitHub_Updater::checker();

if ( ! is_object( $checker ) || ! method_exists( $checker, 'checkForUpdates' ) ) {
	exit( 1 );
}

$checker->resetUpdateState();
$checker->checkForUpdates();
$updates = $checker->injectUpdate(
	(object) array(
		'response'  => array(),
		'no_update' => array(),
	)
);

$plugin_key = plugin_basename( MAINWP_MCP_BRIDGE_FILE );
$row        = isset( $updates->response[ $plugin_key ] ) ? $updates->response[ $plugin_key ] : null;
$package    = is_object( $row ) && isset( $row->package ) ? (string) $row->package : '';
$asset      = basename( (string) wp_parse_url( $package, PHP_URL_PATH ) );
$icons      = is_object( $row ) && isset( $row->icons ) ? (array) $row->icons : array();
$result     = array(
	'plugin'        => $plugin_key,
	'new_version'   => is_object( $row ) && isset( $row->new_version ) ? (string) $row->new_version : '',
	'asset'         => $asset,
	'package'       => $package,
	'tested'        => is_object( $row ) && isset( $row->tested ) ? (string) $row->tested : '',
	'requires_php'  => is_object( $row ) && isset( $row->requires_php ) ? (string) $row->requires_php : '',
	'icon_svg'      => isset( $icons['svg'] ) ? (string) $icons['svg'] : '',
);

echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI diagnostic output.

$valid = is_object( $row )
	&& is_string( $expected )
	&& '' !== $expected
	&& $expected === $result['new_version']
	&& \MainWP\MCP\Bridge\GitHub_Updater::is_release_asset_name( $asset )
	&& false !== strpos( $package, '/releases/download/v' . $expected . '/' )
	&& 1 === preg_match( '/^7\.0(?:\.\d+)?$/', $result['tested'] )
	&& '7.4' === $result['requires_php']
	&& '' !== $result['icon_svg'];

if ( ! $valid ) {
	exit( 1 );
}
