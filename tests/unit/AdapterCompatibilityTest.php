<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Dependencies;
use MainWP\MCP\Bridge\Plugin;
use MainWP\MCP\Bridge\Prompts;
use MainWP\MCP\Bridge\Resources;
use MainWP\MCP\Bridge\Settings;
use MainWP\MCP\Bridge\Tool_Factory;
use PHPUnit\Framework\TestCase;

final class AdapterCompatibilityTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_abilities']                         = array();
		$GLOBALS['mmb_filters']                           = array();
		$GLOBALS['mmb_options'][ Settings::OPTION ] = Settings::defaults();
	}

	public function test_detects_standalone_and_novamira_scoped_adapter_contexts(): void {
		$contexts = Dependencies::adapter_contexts();
		self::assertCount( 2, $contexts );

		self::assertSame( 'WP\\MCP\\Core\\McpAdapter', $contexts[0]['adapter_class'] );
		self::assertSame( 'WP\\MCP', $contexts[0]['component_namespace'] );
		self::assertSame( 'mcp_adapter_init', $contexts[0]['init_hook'] );
		self::assertSame( 'mcp_adapter_pre_tool_call', $contexts[0]['pre_tool_call_hook'] );

		self::assertSame( 'Novamira\\Vendor\\WP\\MCP\\Core\\McpAdapter', $contexts[1]['adapter_class'] );
		self::assertSame( 'Novamira\\Vendor\\WP\\MCP', $contexts[1]['component_namespace'] );
		self::assertSame( 'novamira_mcp_adapter_init', $contexts[1]['init_hook'] );
		self::assertSame( 'novamira_mcp_adapter_pre_tool_call', $contexts[1]['pre_tool_call_hook'] );
		self::assertSame( '0.6.1', $contexts[1]['version'] );
		self::assertTrue( $contexts[1]['api_ok'] );

		$resolved = Dependencies::context_for_adapter( new \Novamira\Vendor\WP\MCP\Core\McpAdapter() );
		self::assertIsArray( $resolved );
		self::assertSame( $contexts[1], $resolved );
	}

	public function test_adapter_api_is_part_of_the_dependency_gate(): void {
		self::assertTrue( Dependencies::requirements( '7.1', '8.3', '6.1.8', true, '0.6.1', true )['ready'] );
		self::assertFalse( Dependencies::requirements( '7.1', '8.3', '6.1.8', true, '0.6.1', false )['ready'] );
	}

	public function test_boot_attaches_policy_to_both_provider_hook_families(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['exposure_mode'] = Settings::EXPOSURE_BOTH;
		Plugin::instance()->boot();

		self::assertArrayHasKey( 'mcp_adapter_pre_tool_call', $GLOBALS['mmb_filters'] );
		self::assertArrayHasKey( 'novamira_mcp_adapter_pre_tool_call', $GLOBALS['mmb_filters'] );
		self::assertArrayHasKey( 'mcp_adapter_init', $GLOBALS['mmb_filters'] );
	}

	public function test_dedicated_components_use_the_selected_provider_namespace(): void {
		$GLOBALS['mmb_abilities']['mainwp/list-sites-v1'] = new AdapterCompatibilityAbilityFixture();
		$settings = Settings::get();
		$provider = 'Novamira\\Vendor\\WP\\MCP';

		$tools = Tool_Factory::build( $settings, $provider );
		self::assertCount( 1, $tools );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Tools\McpTool::class, $tools[0] );
		self::assertSame( 'list_sites_v1', $tools[0]->config['name'] );

		$resources = Resources::build( $settings, $provider );
		self::assertCount( 4, $resources );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Resources\McpResource::class, $resources[0] );

		$prompts = Prompts::build( $provider );
		self::assertCount( 8, $prompts );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Prompts\McpPrompt::class, $prompts[0] );
	}

	public function test_dedicated_server_registration_uses_the_scoped_provider_components(): void {
		$GLOBALS['mmb_abilities']['mainwp/list-sites-v1'] = new AdapterCompatibilityAbilityFixture();
		$adapter = new \Novamira\Vendor\WP\MCP\Core\McpAdapter();

		Plugin::instance()->register_server( $adapter );

		self::assertSame( 'mainwp', $adapter->server_args[0] );
		self::assertSame( array( \Novamira\Vendor\WP\MCP\Transport\HttpTransport::class ), $adapter->server_args[6] );
		self::assertSame( \Novamira\Vendor\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class, $adapter->server_args[7] );
		self::assertSame( \Novamira\Vendor\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class, $adapter->server_args[8] );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Tools\McpTool::class, $adapter->server_args[9][0] );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Resources\McpResource::class, $adapter->server_args[10][0] );
		self::assertInstanceOf( \Novamira\Vendor\WP\MCP\Domain\Prompts\McpPrompt::class, $adapter->server_args[11][0] );
	}
}

final class AdapterCompatibilityAbilityFixture {
	public function get_name(): string {
		return 'mainwp/list-sites-v1';
	}

	public function get_label(): string {
		return 'List MainWP Sites';
	}

	public function get_description(): string {
		return 'List MainWP child sites.';
	}

	/** @return array<string, mixed> */
	public function get_meta(): array {
		return array( 'annotations' => array( 'destructive' => false, 'readonly' => true ) );
	}

	/** @return array<string, mixed> */
	public function get_input_schema(): array {
		return array( 'type' => 'object', 'properties' => array() );
	}

	/** @return array<string, mixed> */
	public function get_output_schema(): array {
		return array( 'type' => 'array' );
	}

	public function get_category(): string {
		return 'mainwp-sites';
	}

	/** @param array<string, mixed> $arguments */
	public function check_permissions( array $arguments ): bool {
		unset( $arguments );
		return true;
	}

	/** @param array<string, mixed> $arguments @return array<string, mixed> */
	public function execute( array $arguments ): array {
		unset( $arguments );
		return array( 'sites' => array() );
	}
}
