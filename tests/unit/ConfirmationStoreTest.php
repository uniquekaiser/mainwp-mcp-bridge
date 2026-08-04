<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Confirmation_Store;
use PHPUnit\Framework\TestCase;

final class ConfirmationStoreTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['mmb_transients'] = array();
		$GLOBALS['mmb_uuid_counter'] = 0;
	}

	public function test_token_is_bound_and_one_time(): void {
		$args = array( 'site_id' => 7, 'confirm' => true, 'nested' => array( 'b' => 2, 'a' => 1 ) );
		$token = Confirmation_Store::issue( 11, 'delete_site_v1', $args );
		self::assertTrue( Confirmation_Store::validate( $token, 11, 'delete_site_v1', array( 'nested' => array( 'a' => 1, 'b' => 2 ), 'site_id' => 7, 'user_confirmed' => true, 'confirmation_token' => $token ) ) );
		self::assertInstanceOf( WP_Error::class, Confirmation_Store::validate( $token, 12, 'delete_site_v1', $args ) );
		self::assertInstanceOf( WP_Error::class, Confirmation_Store::validate( $token, 11, 'delete_tag_v1', $args ) );
		self::assertInstanceOf( WP_Error::class, Confirmation_Store::validate( $token, 11, 'delete_site_v1', array( 'site_id' => 8 ) ) );
		Confirmation_Store::consume( $token, 11 );
		self::assertSame( 'PREVIEW_REQUIRED', Confirmation_Store::validate( $token, 11, 'delete_site_v1', $args )->get_error_code() );
	}

	public function test_expired_index_returns_explicit_code(): void {
		$token = 'expired-token';
		set_transient( 'mainwp_mcp_ci_5', array( $token => array( 'created' => time() - 301, 'tool' => 'delete_site_v1', 'arguments_hash' => 'x' ) ), 600 );
		$error = Confirmation_Store::validate( $token, 5, 'delete_site_v1', array() );
		self::assertSame( 'PREVIEW_EXPIRED', $error->get_error_code() );
	}

	public function test_pending_tokens_are_capped_per_user(): void {
		for ( $i = 1; $i <= 105; ++$i ) {
			Confirmation_Store::issue( 9, 'delete_site_v1', array( 'site_id' => $i ) );
		}
		$index = get_transient( 'mainwp_mcp_ci_9' );
		self::assertCount( 100, $index );
	}
}
