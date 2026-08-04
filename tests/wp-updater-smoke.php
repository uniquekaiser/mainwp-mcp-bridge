<?php
/**
 * Query the live GitHub update provider from a disposable WordPress install.
 *
 * This file is evaluated by WP-CLI and intentionally omits strict_types.
 *
 * @package MainWPMCPBridge
 */

$expected = getenv( 'EXPECTED_UPDATE_VERSION' );
$expected_tested = getenv( 'EXPECTED_TESTED_WP' );
if ( ! is_string( $expected_tested ) || '' === $expected_tested ) {
	$expected_tested = '7.0.2';
}
$checker  = \MainWP\MCP\Bridge\GitHub_Updater::checker();
$info     = is_object( $checker ) && method_exists( $checker, 'requestInfo' ) ? $checker->requestInfo() : null;

$asset_name = '';
if ( is_object( $info ) && isset( $info->download_url ) ) {
	$path       = (string) wp_parse_url( (string) $info->download_url, PHP_URL_PATH );
	$asset_name = basename( $path );
}

$icons    = is_object( $info ) && isset( $info->icons ) ? (array) $info->icons : array();
$sections = is_object( $info ) && isset( $info->sections ) ? (array) $info->sections : array();
$result   = array(
	'initialized'    => \MainWP\MCP\Bridge\GitHub_Updater::is_initialized(),
	'version'        => is_object( $info ) && isset( $info->version ) ? (string) $info->version : '',
	'asset'          => $asset_name,
	'download_url'   => is_object( $info ) && isset( $info->download_url ) ? (string) $info->download_url : '',
	'requires'       => is_object( $info ) && isset( $info->requires ) ? (string) $info->requires : '',
	'tested'         => is_object( $info ) && isset( $info->tested ) ? (string) $info->tested : '',
	'requires_php'   => is_object( $info ) && isset( $info->requires_php ) ? (string) $info->requires_php : '',
	'icon_svg'       => isset( $icons['svg'] ) ? (string) $icons['svg'] : '',
	'has_changelog'  => ! empty( $sections['changelog'] ),
);

echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI diagnostic output.

$valid = is_object( $info )
	&& is_string( $expected )
	&& '' !== $expected
	&& $expected === $result['version']
	&& \MainWP\MCP\Bridge\GitHub_Updater::is_release_asset_name( $asset_name )
	&& false !== strpos( $result['download_url'], '/releases/download/v' . $expected . '/' )
	&& '6.9' === $result['requires']
	&& $expected_tested === $result['tested']
	&& '7.4' === $result['requires_php']
	&& '' !== $result['icon_svg']
	&& $result['has_changelog'];

if ( ! $valid ) {
	exit( 1 );
}
