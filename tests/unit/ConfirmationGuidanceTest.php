<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\Responses;
use MainWP\MCP\Bridge\Tool_Factory;
use PHPUnit\Framework\TestCase;

final class ConfirmationGuidanceAbilityFixture {
	public function get_description(): string {
		return 'Delete a managed site.';
	}

	public function get_category(): string {
		return 'mainwp-sites';
	}
}

final class ConfirmationGuidanceTest extends TestCase {
	public function test_confirmation_responses_require_user_authorization_after_disclosure(): void {
		$preview = Responses::confirmation_required( 'delete_site_v1', 'mainwp/delete-site-v1', array( 'site_id' => 7 ), 'token', true );
		self::assertStringContainsString( 'merely requests the operation is not approval', $preview['instructions'] );
		self::assertStringContainsString( 'wait for an approving reply', $preview['instructions'] );

		$without_preview = Responses::confirmation_required( 'delete_site_v1', 'mainwp/delete-site-v1', null, 'token', false );
		self::assertSame( 'confirm_without_preview', $without_preview['next_action'] );
		self::assertStringContainsString( 'after they see that description', $without_preview['instructions'] );
	}

	public function test_unsupported_confirmation_cannot_be_bypassed_with_tool_filters(): void {
		$response = Responses::confirmation_unsupported( 'delete_site_v1', 'mainwp/delete-site-v1' );
		self::assertStringContainsString( 'Tool filtering cannot make it executable', $response['details']['resolution'] );
	}

	public function test_standard_and_compact_descriptions_preserve_the_explicit_approval_gate(): void {
		$method = new ReflectionMethod( Tool_Factory::class, 'description' );
		$method->setAccessible( true );
		$ability = new ConfirmationGuidanceAbilityFixture();

		$standard = $method->invoke( null, $ability, array(), true, true, true, 'standard' );
		self::assertStringContainsString( 'A bare request for the operation is not approval', $standard );
		self::assertStringContainsString( 'explicit prior authorization', $standard );

		$compact_preview = $method->invoke( null, $ability, array(), true, true, true, 'compact' );
		self::assertStringContainsString( 'preview -> show user', $compact_preview );
		self::assertStringContainsString( 'a bare request is not approval', $compact_preview );

		$compact_no_preview = $method->invoke( null, $ability, array(), false, true, true, 'compact' );
		self::assertStringContainsString( 'token, no preview available', $compact_no_preview );
		self::assertStringNotContainsString( '-> preview ->', $compact_no_preview );
	}
}
