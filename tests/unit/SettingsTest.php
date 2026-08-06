<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ] = Settings::defaults();
		$GLOBALS['mmb_settings_error'] = array();
		$GLOBALS['mmb_filters'] = array();
	}

	public function test_valid_settings_are_normalized(): void {
		$result = Settings::sanitize(
			array(
				'enabled' => '1', 'exposure_mode' => 'both', 'safe_mode' => '1', 'require_confirmation' => '1', 'schema_verbosity' => 'compact',
				'ability_namespaces' => 'mainwp, vendor-extension', 'allowed_tools' => 'list_sites_v1', 'blocked_tools' => '', 'rate_limit_per_minute' => 900,
			)
		);
		self::assertSame( array( 'mainwp', 'vendor-extension' ), $result['ability_namespaces'] );
		self::assertSame( array( 'list_sites_v1' ), $result['allowed_tools'] );
		self::assertSame( 600, $result['rate_limit_per_minute'] );
		self::assertSame( 'compact', $result['schema_verbosity'] );
		self::assertSame( Settings::EXPOSURE_BOTH, $result['exposure_mode'] );
		self::assertTrue( Settings::uses_existing_server( $result ) );
		self::assertTrue( Settings::uses_dedicated_server( $result ) );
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

	public function test_invalid_exposure_mode_is_rejected(): void {
		$result = Settings::sanitize( array( 'exposure_mode' => 'unknown', 'ability_namespaces' => array( 'mainwp' ) ) );
		self::assertSame( Settings::defaults(), $result );
	}

	public function test_each_exposure_mode_selects_the_expected_server_path(): void {
		$settings = Settings::defaults();
		self::assertFalse( Settings::uses_existing_server( $settings ) );
		self::assertTrue( Settings::uses_dedicated_server( $settings ) );

		$settings['exposure_mode'] = Settings::EXPOSURE_EXISTING;
		self::assertTrue( Settings::uses_existing_server( $settings ) );
		self::assertFalse( Settings::uses_dedicated_server( $settings ) );

		$settings['exposure_mode'] = Settings::EXPOSURE_BOTH;
		self::assertTrue( Settings::uses_existing_server( $settings ) );
		self::assertTrue( Settings::uses_dedicated_server( $settings ) );
	}

	public function test_extension_can_append_a_runtime_namespace_without_weakening_validation(): void {
		add_filter(
			'mainwp_mcp_bridge_ability_namespaces',
			static function ( array $namespaces ): array {
				$namespaces[] = 'novamira-mainwp';
				$namespaces[] = '../invalid';
				return $namespaces;
			}
		);

		$settings = Settings::get();
		self::assertSame( array( 'mainwp', 'novamira-mainwp' ), $settings['ability_namespaces'] );
	}
}
