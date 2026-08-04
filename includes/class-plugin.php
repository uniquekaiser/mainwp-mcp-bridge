<?php
/**
 * Plugin coordinator and MCP server bootstrap.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Plugin {
	private static ?self $instance = null;

	/** @var \WP_Error|null */
	private $registration_error = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_notices', array( $this, 'admin_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MAINWP_MCP_BRIDGE_FILE ), array( Admin::class, 'action_links' ) );

		$status   = Dependencies::status();
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) || empty( $status['ready'] ) ) {
			return;
		}

		if ( Settings::uses_existing_server( $settings ) ) {
			add_filter( 'mcp_adapter_pre_tool_call', array( Ability_Exposure::class, 'guard_execution' ), 20, 4 );
		}

		\WP\MCP\Core\McpAdapter::instance();
		if ( Settings::uses_dedicated_server( $settings ) ) {
			add_action( 'mcp_adapter_init', array( $this, 'register_server' ), 30 );
		}
	}

	/** @param \WP\MCP\Core\McpAdapter $adapter */
	public function register_server( $adapter ): void {
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) || ! Settings::uses_dedicated_server( $settings ) ) {
			return;
		}

		$result = $adapter->create_server(
			'mainwp',
			'mcp',
			'mainwp',
			'MainWP MCP Bridge',
			'Live MainWP Dashboard abilities with policy, confirmation, prompts, and resources.',
			MAINWP_MCP_BRIDGE_VERSION,
			array( \WP\MCP\Transport\HttpTransport::class ),
			\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
			\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class,
			Tool_Factory::build( $settings ),
			Resources::build( $settings ),
			Prompts::build(),
			static function (): bool {
				return is_user_logged_in();
			}
		);

		if ( is_wp_error( $result ) ) {
			$this->registration_error = $result;
		}
		do_action( 'mainwp_mcp_bridge_server_registered', $result );
	}

	public function admin_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = Dependencies::status();
		if ( ! empty( $status['ready'] ) && null === $this->registration_error ) {
			return;
		}

		$issues = array();
		if ( empty( $status['wordpress_ok'] ) ) {
			$issues[] = 'WordPress 6.9 or newer is required.';
		}
		if ( empty( $status['php_ok'] ) ) {
			$issues[] = 'PHP 7.4 or newer is required.';
		}
		if ( empty( $status['mainwp_ok'] ) ) {
			$issues[] = 'Install and activate MainWP Dashboard 6.0 or newer.';
		}
		if ( empty( $status['abilities_ok'] ) ) {
			$issues[] = 'The WordPress Abilities API is unavailable.';
		}
		if ( empty( $status['adapter_ok'] ) ) {
			$issues[] = 'Activate MCP Adapter 0.5+ either directly or through Novamira. No adapter code is bundled by this bridge.';
		}
		if ( null !== $this->registration_error ) {
			$issues[] = 'Dedicated MCP server registration failed: ' . $this->registration_error->get_error_message();
		}

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'MainWP MCP Bridge needs attention.', 'mainwp-mcp-bridge' ),
			esc_html( implode( ' ', $issues ) ),
			esc_url( admin_url( 'options-general.php?page=mainwp-mcp-bridge' ) ),
			esc_html__( 'View status', 'mainwp-mcp-bridge' )
		);
	}
}
