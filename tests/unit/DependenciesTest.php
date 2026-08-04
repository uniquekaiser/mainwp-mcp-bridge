<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Dependencies;
use PHPUnit\Framework\TestCase;

final class DependenciesTest extends TestCase {
	public function test_provider_matrix(): void {
		self::assertSame( 'Standalone MCP Adapter', Dependencies::provider_from_plugins( array( 'mcp-adapter/mcp-adapter.php' ), true ) );
		self::assertSame( 'Novamira bundled MCP Adapter', Dependencies::provider_from_plugins( array( 'novamira/novamira.php' ), true ) );
		self::assertSame( 'Standalone MCP Adapter and Novamira', Dependencies::provider_from_plugins( array( 'mcp-adapter/mcp-adapter.php', 'novamira/novamira.php' ), true ) );
		self::assertSame( 'Compatible third-party provider', Dependencies::provider_from_plugins( array(), true ) );
		self::assertSame( 'Not detected', Dependencies::provider_from_plugins( array(), false ) );
	}

	public function test_version_and_api_matrix(): void {
		self::assertTrue( Dependencies::requirements( '6.9', '7.4', '6.0', true, '0.5.0' )['ready'] );
		self::assertTrue( Dependencies::requirements( '6.9', '7.4', '6.0.0', true, '0.5.0' )['ready'] );
		self::assertFalse( Dependencies::requirements( '6.8', '7.4', '6.0.0', true, '0.5.0' )['ready'] );
		self::assertFalse( Dependencies::requirements( '6.9', '7.3', '6.0.0', true, '0.5.0' )['ready'] );
		self::assertFalse( Dependencies::requirements( '6.9', '7.4', '5.9.9', true, '0.5.0' )['ready'] );
		self::assertFalse( Dependencies::requirements( '6.9', '7.4', '6.0.0', false, '0.5.0' )['ready'] );
		self::assertFalse( Dependencies::requirements( '6.9', '7.4', '6.0.0', true, '0.4.9' )['ready'] );
	}

	public function test_mainwp_version_uses_wordpress_plugin_metadata(): void {
		self::assertSame(
			'6.1.5',
			Dependencies::mainwp_version_from_plugins(
				array(
					'mainwp/mainwp.php' => array( 'Version' => ' 6.1.5 ' ),
				)
			)
		);
		self::assertSame( '', Dependencies::mainwp_version_from_plugins( array() ) );
	}
}
