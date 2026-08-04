<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Policy;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase {
	public function test_destructive_classification_fails_closed(): void {
		self::assertFalse( Policy::is_destructive( array( 'destructive' => false ) ) );
		self::assertTrue( Policy::is_destructive( array() ) );
		self::assertTrue( Policy::is_destructive( array( 'destructive' => 0 ) ) );
		self::assertTrue( Policy::is_destructive( array( 'destructive' => 'false' ) ) );
	}

	public function test_policy_precedence(): void {
		$settings = array( 'blocked_tools' => array( 'delete_site_v1' ), 'allowed_tools' => array(), 'safe_mode' => true, 'require_confirmation' => true );
		self::assertSame( Policy::BLOCKED, Policy::decide( $settings, 'delete_site_v1', true ) );
		$settings['blocked_tools'] = array();
		self::assertSame( Policy::SAFE_MODE_BLOCKED, Policy::decide( $settings, 'delete_site_v1', true ) );
		$settings['safe_mode'] = false;
		self::assertSame( Policy::NEEDS_CONFIRMATION, Policy::decide( $settings, 'delete_site_v1', true ) );
		self::assertSame( Policy::ALLOW, Policy::decide( $settings, 'list_sites_v1', false ) );
	}

	public function test_usable_boolean_schema_detection(): void {
		self::assertTrue( Policy::declares_usable_boolean( array( 'confirm' => array( 'type' => 'boolean' ) ), 'confirm' ) );
		self::assertTrue( Policy::declares_usable_boolean( array( 'confirm' => array() ), 'confirm' ) );
		self::assertFalse( Policy::declares_usable_boolean( array( 'confirm' => false ), 'confirm' ) );
		self::assertFalse( Policy::declares_usable_boolean( array( 'confirm' => array( 'type' => 'string' ) ), 'confirm' ) );
		self::assertFalse( Policy::declares_usable_boolean( array( 'confirm' => array( 'enum' => array( false ) ) ), 'confirm' ) );
	}
}
