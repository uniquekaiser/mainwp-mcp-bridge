<?php
/**
 * Runtime dependency detection.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Dependencies {
	public const MIN_MAINWP  = '6.0';
	public const MIN_ADAPTER = '0.5.0';

	private const STANDALONE_ADAPTER_CLASS = 'WP\\MCP\\Core\\McpAdapter';
	private const NOVAMIRA_ADAPTER_CLASS   = 'Novamira\\Vendor\\WP\\MCP\\Core\\McpAdapter';

	/** @return array<string, mixed> */
	public static function status(): array {
		$mainwp_version  = self::mainwp_version();
		$adapter         = self::preferred_adapter_context();
		$adapter_version = null !== $adapter ? (string) $adapter['version'] : '';
		$adapter_api     = null !== $adapter && ! empty( $adapter['api_ok'] );
		$abilities_ready = function_exists( 'wp_get_abilities' ) && function_exists( 'wp_get_ability' );

		$checks = self::requirements( get_bloginfo( 'version' ), PHP_VERSION, $mainwp_version, $abilities_ready, $adapter_version, $adapter_api );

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
			'adapter_class'     => null !== $adapter ? (string) $adapter['adapter_class'] : '',
			'adapter_hook'      => null !== $adapter ? (string) $adapter['init_hook'] : '',
			'ready'             => $checks['ready'],
		);
	}

	/** @return array<string, bool> */
	public static function requirements( string $wordpress, string $php, string $mainwp, bool $abilities, string $adapter, bool $adapter_api = true ): array {
		$checks          = array(
			'wordpress_ok' => version_compare( $wordpress, '6.9', '>=' ),
			'php_ok'       => version_compare( $php, '7.4', '>=' ),
			'mainwp_ok'    => '' !== $mainwp && version_compare( $mainwp, self::MIN_MAINWP, '>=' ),
			'abilities_ok' => $abilities,
			'adapter_ok'   => $adapter_api && '' !== $adapter && version_compare( $adapter, self::MIN_ADAPTER, '>=' ),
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

	/**
	 * Return every supported adapter runtime that is actually loaded.
	 *
	 * The standalone package retains the WP\\MCP namespace and standard hooks.
	 * Novamira 1.11.6+ intentionally scopes its bundled copy and prefixes its
	 * hooks, so both the class namespace and hook family must travel together.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function adapter_contexts(): array {
		$contexts   = array();
		$standalone = self::context_for_class( self::STANDALONE_ADAPTER_CLASS, 'mcp_adapter', 'Standalone MCP Adapter' );
		if ( null !== $standalone ) {
			$contexts[] = $standalone;
		}

		$novamira_class = self::NOVAMIRA_ADAPTER_CLASS;
		if ( defined( 'NOVAMIRA_MCP_ADAPTER_CLASS' ) ) {
			$declared = constant( 'NOVAMIRA_MCP_ADAPTER_CLASS' );
			if ( is_string( $declared ) && '' !== trim( $declared ) ) {
				$novamira_class = trim( $declared, '\\' );
			}
		}

		if ( 0 !== strcasecmp( $novamira_class, self::STANDALONE_ADAPTER_CLASS ) ) {
			$novamira = self::context_for_class( $novamira_class, 'novamira_mcp_adapter', 'Novamira bundled MCP Adapter' );
			if ( null !== $novamira ) {
				$contexts[] = $novamira;
			}
		}

		return $contexts;
	}

	/** @return array<string, mixed>|null */
	public static function preferred_adapter_context(): ?array {
		$contexts = self::adapter_contexts();
		foreach ( $contexts as $context ) {
			if ( ! empty( $context['api_ok'] ) && version_compare( (string) $context['version'], self::MIN_ADAPTER, '>=' ) ) {
				return $context;
			}
		}
		return isset( $contexts[0] ) ? $contexts[0] : null;
	}

	/**
	 * @param mixed $adapter Adapter object.
	 * @return array<string, mixed>|null
	 */
	public static function context_for_adapter( $adapter ): ?array {
		if ( ! is_object( $adapter ) ) {
			return null;
		}

		foreach ( self::adapter_contexts() as $context ) {
			if ( is_a( $adapter, (string) $context['adapter_class'] ) ) {
				return $context;
			}
		}
		return null;
	}

	/** @param array<string, mixed> $context */
	public static function component_class( array $context, string $relative_class ): string {
		return trim( (string) ( $context['component_namespace'] ?? '' ), '\\' ) . '\\' . trim( $relative_class, '\\' );
	}

	/** @return array<string, mixed>|null */
	private static function context_for_class( string $adapter_class, string $hook_prefix, string $provider ): ?array {
		$adapter_class = trim( $adapter_class, '\\' );
		try {
			if ( '' === $adapter_class || ! class_exists( $adapter_class ) ) {
				return null;
			}
		} catch ( \Throwable $error ) {
			unset( $error );
			return null;
		}

		$suffix = '\\Core\\McpAdapter';
		if ( strlen( $adapter_class ) <= strlen( $suffix ) || substr( $adapter_class, -strlen( $suffix ) ) !== $suffix ) {
			return null;
		}

		$version = defined( $adapter_class . '::VERSION' ) ? trim( (string) constant( $adapter_class . '::VERSION' ) ) : '';
		return array(
			'provider'              => $provider,
			'adapter_class'         => $adapter_class,
			'component_namespace'   => substr( $adapter_class, 0, -strlen( $suffix ) ),
			'version'               => $version,
			'api_ok'                => method_exists( $adapter_class, 'instance' ) && method_exists( $adapter_class, 'create_server' ),
			'init_hook'             => $hook_prefix . '_init',
			'pre_tool_call_hook'    => $hook_prefix . '_pre_tool_call',
			'tool_call_result_hook' => $hook_prefix . '_tool_call_result',
		);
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

		return self::provider_from_plugins( $active, ! empty( self::adapter_contexts() ) );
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
