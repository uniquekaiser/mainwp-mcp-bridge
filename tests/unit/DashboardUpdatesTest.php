<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Ability_Exposure;
use MainWP\MCP\Bridge\Settings;
use MainWP\MCP\Bridge\Tool_Factory;
use PHPUnit\Framework\TestCase;

final class DashboardUpdateFixture {
	public string $name = 'mainwp/run-updates-v1';
	public bool $destructive = true;
	public array $properties = array(
		'confirm'        => array( 'type' => 'boolean' ),
		'dry_run'        => array( 'type' => 'boolean' ),
		'specific_items' => array( 'type' => 'array', 'default' => array() ),
	);
	public array $calls = array();
	public function get_name(): string { return $this->name; }
	public function get_label(): string { return 'Updates'; }
	public function get_description(): string { return 'Review updates'; }
	public function get_meta(): array { return array( 'annotations' => array( 'destructive' => $this->destructive ) ); }
	public function get_input_schema(): array {
		return array( 'type' => 'object', 'additionalProperties' => false, 'properties' => $this->properties );
	}
	public function execute( array $args ): array {
		$this->calls[] = $args;
		return $args;
	}
}

final class DashboardUpdatesTest extends TestCase {
	private DashboardUpdateFixture $ability;

	protected function setUp(): void {
		$this->ability = new DashboardUpdateFixture();
		$GLOBALS['mmb_options'][ Settings::OPTION ] = array_merge( Settings::defaults(), array( 'exposure_mode' => 'both', 'safe_mode' => true, 'ability_namespaces' => array( 'mainwp', 'other' ) ) );
		$GLOBALS['mmb_abilities'] = array();
		$GLOBALS['mmb_transients'] = array();
		$GLOBALS['mmb_prepared_schema_override'] = null;
	}

	private function dedicated( array $args ) {
		$GLOBALS['mmb_abilities'] = array( $this->ability->name => $this->ability );
		$config = Tool_Factory::build( Settings::get() )[0]->config;
		return $config['handler']( $args );
	}

	private function shared( array $args ) {
		$GLOBALS['mmb_abilities'] = array( $this->ability->name => $this->ability );
		return Ability_Exposure::guard_execution( array( 'ability_name' => $this->ability->name, 'parameters' => $args ), 'mcp-adapter-execute-ability' );
	}

	public function test_only_a_plain_supported_core_update_preview_can_run_in_safe_mode(): void {
		$preview = array( 'dry_run' => true );
		foreach ( array( 'run-updates', 'update-all', 'update-site-core', 'update-site-plugins', 'update-site-themes', 'update-site-translations' ) as $slug ) {
			$this->ability->name = 'mainwp/' . $slug . '-v1';
			self::assertSame( $preview, $this->dedicated( $preview ) );
			self::assertSame( $preview, $this->shared( $preview )['parameters'] );
		}
		foreach ( array( array(), array( 'dry_run' => 'true' ), $preview + array( 'user_confirmed' => false ), $preview + array( 'confirm' => true ), $preview + array( 'confirmation_token' => 'x' ) ) as $invalid ) {
			self::assertSame( 'SAFE_MODE_BLOCKED', $this->dedicated( $invalid )['error'] );
			self::assertSame( 'SAFE_MODE_BLOCKED', $this->shared( $invalid )->get_error_code() );
		}
		$this->ability->name = 'other/run-updates-v1';
		self::assertSame( 'SAFE_MODE_BLOCKED', $this->dedicated( $preview )['error'] );
		self::assertSame( 'SAFE_MODE_BLOCKED', $this->shared( $preview )->get_error_code() );
		$this->ability->name = 'mainwp/run-updates-v1';
		$this->ability->destructive = false;
		unset( $this->ability->properties['dry_run'] );
		self::assertSame( 'SAFE_MODE_BLOCKED', $this->dedicated( $preview )['error'] );
		self::assertSame( 'SAFE_MODE_BLOCKED', $this->shared( $preview )->get_error_code() );
		self::assertCount( 6, $this->ability->calls );
	}

	public function test_update_defaults_match_but_changed_scope_invalidates_the_preview(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['safe_mode'] = false;
		$scope = array( 'site_ids_or_domains' => array( 2, 5 ) );
		$token = $this->dedicated( $scope + array( 'confirm' => true ) )['confirmation_token'];
		$commit = array( 'user_confirmed' => true, 'confirmation_token' => $token );
		self::assertSame( $scope + array( 'specific_items' => array(), 'confirm' => true ), $this->dedicated( $scope + array( 'specific_items' => array() ) + $commit ) );
		self::assertSame( 'PREVIEW_REQUIRED', $this->dedicated( $scope + $commit )['error'] );
		$commit['confirmation_token'] = $this->dedicated( $scope + array( 'confirm' => true ) )['confirmation_token'];
		self::assertSame( 'PREVIEW_ARGS_MISMATCH', $this->dedicated( array( 'site_ids_or_domains' => array( 5, 2 ) ) + $commit )['error'] );
		self::assertSame( 'PREVIEW_REQUIRED', $this->dedicated( $scope + $commit )['error'] );
		self::assertCount( 3, $this->ability->calls );
	}

	public function test_blocklist_precedes_preview_and_unconfirmable_shared_write_fails_closed(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['blocked_tools'] = array( 'run_updates_v1' );
		self::assertSame( 'mainwp_mcp_tool_blocked', $this->shared( array( 'dry_run' => true ) )->get_error_code() );
		self::assertSame( array(), Tool_Factory::build( Settings::get() ) );
		$GLOBALS['mmb_options'][ Settings::OPTION ]['blocked_tools'] = array();
		$GLOBALS['mmb_options'][ Settings::OPTION ]['safe_mode'] = false;
		unset( $this->ability->properties['confirm'] );
		self::assertSame( 'CONFIRMATION_UNSUPPORTED', $this->shared( array( 'dry_run' => true ) )->get_error_code() );
	}

	public function test_compaction_keeps_root_and_nested_schema_constraints(): void {
		$GLOBALS['mmb_options'][ Settings::OPTION ]['schema_verbosity'] = 'compact';
		$this->ability->properties['selection'] = array( 'type' => 'object', 'additionalProperties' => false, 'oneOf' => array( array( 'required' => array( 'slug' ) ) ) );
		$GLOBALS['mmb_abilities'] = array( $this->ability );
		$schema = Tool_Factory::build( Settings::get() )[0]->config['inputSchema'];
		self::assertFalse( $schema['additionalProperties'] );
		self::assertSame( $this->ability->properties['selection']['oneOf'], $schema['properties']['selection']['oneOf'] );
		self::assertFalse( $schema['properties']['selection']['additionalProperties'] );
	}

	public function test_delegated_writes_are_not_published_or_executable_even_if_allowlisted(): void {
		$this->ability->name = 'mainwp/run-site-ability-write-v1';
		$this->ability->destructive = false;
		$GLOBALS['mmb_options'][ Settings::OPTION ]['allowed_tools'] = array( 'run_site_ability_write_v1' );
		$GLOBALS['mmb_options'][ Settings::OPTION ]['safe_mode'] = false;
		$GLOBALS['mmb_options'][ Settings::OPTION ]['require_confirmation'] = false;
		$registration = Ability_Exposure::filter_registration_args( array(), $this->ability->name );
		self::assertFalse( $registration['meta']['mcp']['public'] );
		self::assertSame( 'mainwp_mcp_tool_blocked', $this->shared( array() )->get_error_code() );
		self::assertSame( array(), Tool_Factory::build( Settings::get() ) );
	}
}
