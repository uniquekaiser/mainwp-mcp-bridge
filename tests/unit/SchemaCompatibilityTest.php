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

	public function test_mcp_preserves_write_only_and_literal_data_without_publishing_callbacks(): void {
		$raw = array(
			'type' => 'object',
			'properties' => array(
				'field' => array( 'type' => 'string', 'writeOnly' => true, 'validate_callback' => 'private_validator' ),
				'sanitize_callback' => array( 'type' => 'string', 'const' => 'literal' ),
			),
			'default' => array( 'sanitize_callback' => 'literal value' ),
		);
		$prepared = $raw;
		unset( $prepared['properties']['field']['writeOnly'], $prepared['properties']['field']['validate_callback'], $prepared['properties']['sanitize_callback']['const'] );
		$GLOBALS['mmb_prepared_schema_override'] = $prepared;
		$schema = Tool_Factory::client_schema( $raw );
		self::assertSame( array( 'type' => 'string', 'writeOnly' => true ), $schema['properties']['field'] );
		self::assertSame( 'literal', $schema['properties']['sanitize_callback']['const'] );
		self::assertSame( $raw['default'], $schema['default'] );
	}

	public function test_compact_description_truncation_does_not_split_utf8(): void {
		$method = new ReflectionMethod( Tool_Factory::class, 'compress_schema' );
		$method->setAccessible( true );
		$schema = $method->invoke( null, array( 'description' => str_repeat( 'é', 48 ) ) );
		self::assertSame( str_repeat( 'é', 28 ) . '...', $schema['description'] );
	}
}
