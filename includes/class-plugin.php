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
			foreach ( Dependencies::adapter_contexts() as $context ) {
				if ( empty( $context['api_ok'] ) || version_compare( (string) $context['version'], Dependencies::MIN_ADAPTER, '<' ) ) {
					continue;
				}
				add_filter( (string) $context['pre_tool_call_hook'], array( Ability_Exposure::class, 'guard_execution' ), 20, 4 );
			}
		}

		$context = Dependencies::preferred_adapter_context();
		if ( null === $context ) {
			return;
		}

		if ( Settings::uses_dedicated_server( $settings ) ) {
			add_action( (string) $context['init_hook'], array( $this, 'register_server' ), 30 );
		}

		$adapter_class = (string) $context['adapter_class'];
		try {
			call_user_func( array( $adapter_class, 'instance' ) );
		} catch ( \Throwable $error ) {
			$this->registration_error = new \WP_Error( 'mainwp_mcp_adapter_init_failed', $error->getMessage() );
		}
	}

	/** @param mixed $adapter MCP Adapter instance. */
	public function register_server( $adapter ): void {
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) || ! Settings::uses_dedicated_server( $settings ) ) {
			return;
		}
		$context = Dependencies::context_for_adapter( $adapter );
		if ( null === $context ) {
			$this->registration_error = new \WP_Error( 'mainwp_mcp_adapter_provider_unknown', 'The active MCP Adapter provider is not compatible with this bridge.' );
			return;
		}

		$transport      = Dependencies::component_class( $context, 'Transport\\HttpTransport' );
		$error_handler  = Dependencies::component_class( $context, 'Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler' );
		$observability  = Dependencies::component_class( $context, 'Infrastructure\\Observability\\NullMcpObservabilityHandler' );
		$tool_class     = Dependencies::component_class( $context, 'Domain\\Tools\\McpTool' );
		$resource_class = Dependencies::component_class( $context, 'Domain\\Resources\\McpResource' );
		$prompt_class   = Dependencies::component_class( $context, 'Domain\\Prompts\\McpPrompt' );
		foreach ( array( $transport, $error_handler, $observability, $tool_class, $resource_class, $prompt_class ) as $required_class ) {
			if ( ! class_exists( $required_class ) ) {
				$this->registration_error = new \WP_Error( 'mainwp_mcp_adapter_component_missing', 'The active MCP Adapter is missing required component: ' . $required_class );
				return;
			}
		}

		$component_namespace = (string) $context['component_namespace'];

		$result = $adapter->create_server(
			'mainwp',
			'mcp',
			'mainwp',
			'MainWP MCP Bridge',
			'Live MainWP Dashboard abilities with policy, confirmation, prompts, and resources.',
			MAINWP_MCP_BRIDGE_VERSION,
			array( $transport ),
			$error_handler,
			$observability,
			Tool_Factory::build( $settings, $component_namespace ),
			Resources::build( $settings, $component_namespace ),
			Prompts::build( $component_namespace ),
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
