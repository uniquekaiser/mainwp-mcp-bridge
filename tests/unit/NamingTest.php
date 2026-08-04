<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Tool_Factory;
use PHPUnit\Framework\TestCase;

final class NamingTest extends TestCase {
	public function test_primary_namespace_is_removed(): void {
		self::assertSame( 'list_sites_v1', Tool_Factory::ability_name_to_tool_name( 'mainwp/list-sites-v1', 'mainwp' ) );
	}

	public function test_secondary_namespace_is_encoded(): void {
		self::assertSame( 'vendor_extension__do_thing_v1', Tool_Factory::ability_name_to_tool_name( 'vendor-extension/do-thing-v1', 'mainwp' ) );
	}
}
