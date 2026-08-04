<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Rate_Limiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase {
	protected function setUp(): void { $GLOBALS['mmb_transients'] = array(); }

	public function test_rate_limit_is_per_user(): void {
		self::assertTrue( Rate_Limiter::consume( 20, 2 ) );
		self::assertTrue( Rate_Limiter::consume( 20, 2 ) );
		self::assertSame( 'rate_limit_exceeded', Rate_Limiter::consume( 20, 2 )->get_error_code() );
		self::assertTrue( Rate_Limiter::consume( 21, 2 ) );
	}

	public function test_anonymous_execution_is_rejected(): void {
		self::assertSame( 'mainwp_mcp_auth_required', Rate_Limiter::consume( 0, 60 )->get_error_code() );
	}
}
