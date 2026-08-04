<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ] = Settings::defaults();
		$GLOBALS['mmb_settings_error'] = array();
	}

	public function test_valid_settings_are_normalized(): void {
		$result = Settings::sanitize(
			array(
				'enabled' => '1', 'safe_mode' => '1', 'require_confirmation' => '1', 'schema_verbosity' => 'compact',
				'ability_namespaces' => 'mainwp, vendor-extension', 'allowed_tools' => 'list_sites_v1', 'blocked_tools' => '', 'rate_limit_per_minute' => 900,
			)
		);
		self::assertSame( array( 'mainwp', 'vendor-extension' ), $result['ability_namespaces'] );
		self::assertSame( array( 'list_sites_v1' ), $result['allowed_tools'] );
		self::assertSame( 600, $result['rate_limit_per_minute'] );
		self::assertSame( 'compact', $result['schema_verbosity'] );
	}

	public function test_allow_block_conflict_rejects_whole_document(): void {
		$old = Settings::defaults();
		$result = Settings::sanitize( array( 'ability_namespaces' => array( 'mainwp' ), 'allowed_tools' => array( 'list_sites_v1' ), 'blocked_tools' => array( 'list_sites_v1' ) ) );
		self::assertSame( $old, $result );
		self::assertNotEmpty( $GLOBALS['mmb_settings_error'] );
	}

	public function test_invalid_namespace_is_rejected(): void {
		$result = Settings::sanitize( array( 'ability_namespaces' => array( '../mainwp' ) ) );
		self::assertSame( Settings::defaults(), $result );
	}
}
