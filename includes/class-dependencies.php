<?php
/**
 * Runtime dependency detection.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Dependencies {
	public const MIN_MAINWP  = '6.0.0';
	public const MIN_ADAPTER = '0.5.0';

	/** @return array<string, mixed> */
	public static function status(): array {
		$mainwp_version  = self::mainwp_version();
		$adapter_class   = '\\WP\\MCP\\Core\\McpAdapter';
		$adapter_version = class_exists( $adapter_class ) && defined( $adapter_class . '::VERSION' )
			? (string) constant( $adapter_class . '::VERSION' )
			: '';
		$abilities_ready = function_exists( 'wp_get_abilities' ) && function_exists( 'wp_get_ability' );

		$checks = self::requirements( get_bloginfo( 'version' ), PHP_VERSION, $mainwp_version, $abilities_ready, $adapter_version );

		return array(
			'wordpress_version' => get_bloginfo( 'version' ),
			'wordpress_ok'      => $checks['wordpress_ok'],
			'php_version'       => PHP_VERSION,
			'php_ok'            => $checks['php_ok'],
			'mainwp_version'    => $mainwp_version,
			'mainwp_ok'         => $checks['mainwp_ok'],
			'abilities_ok'      => $abilities_ready,
			'adapter_version'   => $adapter_version,
			'adapter_ok'        => $checks['adapter_ok'],
			'adapter_provider'  => self::adapter_provider(),
			'ready'             => $checks['ready'],
		);
	}

	/** @return array<string, bool> */
	public static function requirements( string $wordpress, string $php, string $mainwp, bool $abilities, string $adapter ): array {
		$checks          = array(
			'wordpress_ok' => version_compare( $wordpress, '6.9', '>=' ),
			'php_ok'       => version_compare( $php, '7.4', '>=' ),
			'mainwp_ok'    => '' !== $mainwp && version_compare( $mainwp, self::MIN_MAINWP, '>=' ),
			'abilities_ok' => $abilities,
			'adapter_ok'   => '' !== $adapter && version_compare( $adapter, self::MIN_ADAPTER, '>=' ),
		);
		$checks['ready'] = ! in_array( false, $checks, true );
		return $checks;
	}

	private static function mainwp_version(): string {
		if ( defined( 'MAINWP_VERSION' ) ) {
			$version = trim( (string) constant( 'MAINWP_VERSION' ) );
			if ( '' !== $version ) {
				return $version;
			}
		}

		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) ) {
			$plugin_api = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_api ) ) {
				require_once $plugin_api;
			}
		}

		if ( function_exists( 'get_plugins' ) ) {
			$version = self::mainwp_version_from_plugins( (array) get_plugins() );
			if ( '' !== $version ) {
				return $version;
			}
		}

		$file = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mainwp/mainwp.php' : '';
		if ( '' !== $file && is_readable( $file ) && function_exists( 'get_file_data' ) ) {
			$data = get_file_data( $file, array( 'Version' => 'Version' ), 'plugin' );
			return isset( $data['Version'] ) ? (string) $data['Version'] : '';
		}

		return '';
	}

	/** @param array<string, array<string, mixed>> $plugins */
	public static function mainwp_version_from_plugins( array $plugins ): string {
		if ( ! isset( $plugins['mainwp/mainwp.php'] ) || ! is_array( $plugins['mainwp/mainwp.php'] ) ) {
			return '';
		}

		$version = $plugins['mainwp/mainwp.php']['Version'] ?? '';
		return is_scalar( $version ) ? trim( (string) $version ) : '';
	}

	private static function adapter_provider(): string {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		return self::provider_from_plugins( $active, class_exists( '\\WP\\MCP\\Core\\McpAdapter' ) );
	}

	/** @param array<int, string> $active */
	public static function provider_from_plugins( array $active, bool $compatible_class ): string {
		$standalone = false;
		$novamira   = false;
		foreach ( $active as $plugin ) {
			$plugin     = (string) $plugin;
			$standalone = $standalone || 0 === strpos( $plugin, 'mcp-adapter/' );
			$novamira   = $novamira || 0 === strpos( $plugin, 'novamira/' );
		}

		if ( $standalone && $novamira ) {
			return 'Standalone MCP Adapter and Novamira';
		}
		if ( $standalone ) {
			return 'Standalone MCP Adapter';
		}
		if ( $novamira ) {
			return 'Novamira bundled MCP Adapter';
		}
		return $compatible_class ? 'Compatible third-party provider' : 'Not detected';
	}
}
