<?php
/**
 * WordPress Dashboard updates backed by public GitHub Releases.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

final class GitHub_Updater {
	public const REPOSITORY_URL              = 'https://github.com/uniquekaiser/mainwp-mcp-bridge/';
	public const RELEASE_ASSET_REGEX         = '/^mainwp-mcp-bridge-\d+\.\d+\.\d+\.zip$/i';
	private const DISTRIBUTION_GIT_DIRECTORY = '.git';

	/** @var object|null */
	private static $checker = null;

	public static function init(): void {
		if ( null !== self::$checker || ! self::is_distribution_install() ) {
			return;
		}

		$library = MAINWP_MCP_BRIDGE_DIR . 'vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';
		if ( ! is_readable( $library ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_library_notice' ) );
			return;
		}

		require_once $library;
		if ( ! class_exists( PucFactory::class ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_library_notice' ) );
			return;
		}

		$checker = PucFactory::buildUpdateChecker(
			self::REPOSITORY_URL,
			MAINWP_MCP_BRIDGE_FILE,
			'mainwp-mcp-bridge'
		);
		$checker->setBranch( 'main' );

		$api = $checker->getVcsApi();
		if ( ! is_object( $api ) || ! method_exists( $api, 'enableReleaseAssets' ) || ! method_exists( $checker, 'addFilter' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_library_notice' ) );
			return;
		}

		$preference = 2;
		$parent     = get_parent_class( $api );
		if ( is_string( $parent ) && defined( $parent . '::REQUIRE_RELEASE_ASSETS' ) ) {
			$preference = (int) constant( $parent . '::REQUIRE_RELEASE_ASSETS' );
		}
		$api->enableReleaseAssets( self::RELEASE_ASSET_REGEX, $preference );
		$checker->addFilter( 'vcs_update_detection_strategies', array( self::class, 'latest_release_only' ) );

		self::$checker = $checker;
	}

	/**
	 * Prevent Plugin Update Checker from falling back to tag or branch archives.
	 *
	 * @param array<string, callable> $strategies Available update lookup strategies.
	 * @return array<string, callable>
	 */
	public static function latest_release_only( array $strategies ): array {
		if ( ! isset( $strategies['latest_release'] ) ) {
			return array();
		}

		return array( 'latest_release' => $strategies['latest_release'] );
	}

	/** @return object|null */
	public static function checker() {
		return self::$checker;
	}

	public static function is_initialized(): bool {
		return null !== self::$checker;
	}

	public static function is_release_asset_name( string $name ): bool {
		return 1 === preg_match( self::RELEASE_ASSET_REGEX, $name );
	}

	public static function is_distribution_install( ?string $directory = null ): bool {
		$directory = null === $directory ? MAINWP_MCP_BRIDGE_DIR : $directory;
		return ! file_exists( rtrim( $directory, '/\\' ) . DIRECTORY_SEPARATOR . self::DISTRIBUTION_GIT_DIRECTORY );
	}

	public static function missing_library_notice(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'MainWP MCP Bridge automatic updates are unavailable.', 'mainwp-mcp-bridge' ),
			esc_html__( 'The bundled update component is missing. Reinstall the plugin from an official GitHub release.', 'mainwp-mcp-bridge' )
		);
	}
}
