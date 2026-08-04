<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Ability_Exposure;
use MainWP\MCP\Bridge\Settings;
use PHPUnit\Framework\TestCase;

final class AbilityExposureTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ] = array_merge(
			Settings::defaults(),
			array( 'exposure_mode' => Settings::EXPOSURE_EXISTING )
		);
		$GLOBALS['mmb_abilities'] = array();
		$GLOBALS['mmb_current_user_id'] = 1;
	}

	public function test_selected_mainwp_ability_is_published_to_existing_server(): void {
		$args = Ability_Exposure::filter_registration_args( array( 'meta' => array( 'show_in_rest' => true ) ), 'mainwp/list-sites-v1' );
		self::assertTrue( $args['meta']['mcp']['public'] );
		self::assertSame( 'tool', $args['meta']['mcp']['type'] );
	}

	public function test_blocked_or_unselected_ability_is_not_published(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['blocked_tools'] = array( 'delete_site_v1' );
		$blocked = Ability_Exposure::filter_registration_args( array(), 'mainwp/delete-site-v1' );
		$other   = Ability_Exposure::filter_registration_args( array(), 'other/list-sites-v1' );
		self::assertFalse( $blocked['meta']['mcp']['public'] );
		self::assertArrayNotHasKey( 'meta', $other );
	}

	public function test_dedicated_only_mode_does_not_change_ability_metadata(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['exposure_mode'] = Settings::EXPOSURE_DEDICATED;
		$args = Ability_Exposure::filter_registration_args( array( 'meta' => array( 'show_in_rest' => true ) ), 'mainwp/list-sites-v1' );
		self::assertArrayNotHasKey( 'mcp', $args['meta'] );
	}

	public function test_shared_execution_honors_safe_mode(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['safe_mode'] = true;
		$GLOBALS['mmb_abilities']['mainwp/delete-site-v1'] = new AbilityExposureFixture(
			array( 'annotations' => array( 'destructive' => true ) ),
			array( 'type' => 'object', 'properties' => array( 'confirm' => array( 'type' => 'boolean' ) ) )
		);
		$result = Ability_Exposure::guard_execution(
			array( 'ability_name' => 'mainwp/delete-site-v1', 'parameters' => array( 'confirm' => true ) ),
			'mcp-adapter-execute-ability'
		);
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'SAFE_MODE_BLOCKED', $result->get_error_code() );
	}

	public function test_shared_execution_requires_native_confirmation(): void {
		$GLOBALS['mmb_abilities']['mainwp/delete-site-v1'] = new AbilityExposureFixture(
			array( 'annotations' => array( 'destructive' => true ) ),
			array( 'type' => 'object', 'properties' => array( 'confirm' => array( 'type' => 'boolean' ), 'dry_run' => array( 'type' => 'boolean' ) ) )
		);
		$args = array( 'ability_name' => 'mainwp/delete-site-v1', 'parameters' => array() );
		$result = Ability_Exposure::guard_execution( $args, 'mcp-adapter-execute-ability' );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'CONFIRMATION_REQUIRED', $result->get_error_code() );

		$args['parameters']['dry_run'] = true;
		self::assertSame( $args, Ability_Exposure::guard_execution( $args, 'mcp-adapter-execute-ability' ) );
	}
}

final class AbilityExposureFixture {
	/** @var array<string, mixed> */
	private array $meta;
	/** @var array<string, mixed> */
	private array $schema;

	/** @param array<string, mixed> $meta @param array<string, mixed> $schema */
	public function __construct( array $meta, array $schema ) {
		$this->meta   = $meta;
		$this->schema = $schema;
	}

	/** @return array<string, mixed> */
	public function get_meta(): array {
		return $this->meta;
	}

	/** @return array<string, mixed> */
	public function get_input_schema(): array {
		return $this->schema;
	}
}
