<?php

namespace MainWP\MCP\Bridge\Tests;

use MainWP\MCP\Bridge\Tool_Factory;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class SchemaCompatibilityTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_prepared_schema_calls']    = 0;
		$GLOBALS['mmb_prepared_schema_override'] = null;
	}

	public function test_wordpress_71_client_schema_preparation_is_used_for_mcp_tools(): void {
		$GLOBALS['mmb_prepared_schema_override'] = array(
			'type'       => 'object',
			'properties' => array(
				'site_id' => array(
					'type'        => 'integer',
					'description' => 'MainWP site ID.',
				),
			),
			'required'   => array( 'site_id' ),
		);

		$raw = array(
			'type'       => 'object',
			'properties' => array(
				'site_id' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		);

		$method = new ReflectionMethod( Tool_Factory::class, 'input_schema' );
		$method->setAccessible( true );
		$schema = $method->invoke( null, $raw );

		self::assertSame( 1, $GLOBALS['mmb_prepared_schema_calls'] );
		self::assertSame( array( 'site_id' ), $schema['required'] );
		self::assertArrayNotHasKey( 'sanitize_callback', $schema['properties']['site_id'] );
		self::assertArrayNotHasKey( 'required', $schema['properties']['site_id'] );
	}
}
