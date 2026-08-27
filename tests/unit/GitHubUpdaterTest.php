<?php

declare( strict_types=1 );

use MainWP\MCP\Bridge\GitHub_Updater;
use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase {
	public function test_release_asset_filter_accepts_only_versioned_distribution_zip(): void {
		self::assertTrue( GitHub_Updater::is_release_asset_name( 'mainwp-mcp-bridge-0.2.0.zip' ) );
		self::assertFalse( GitHub_Updater::is_release_asset_name( 'mainwp-mcp-bridge.zip' ) );
		self::assertFalse( GitHub_Updater::is_release_asset_name( 'source-code.zip' ) );
		self::assertFalse( GitHub_Updater::is_release_asset_name( 'mainwp-mcp-bridge-0.2.0-beta.zip' ) );
	}

	public function test_public_repository_is_the_update_source(): void {
		self::assertSame( 'https://github.com/uniquekaiser/mainwp-mcp-bridge/', GitHub_Updater::REPOSITORY_URL );
	}

	public function test_only_the_latest_release_strategy_is_retained(): void {
		$release = static function (): string {
			return 'release';
		};
		$tag     = static function (): string {
			return 'tag';
		};

		self::assertSame(
			array( 'latest_release' => $release ),
			GitHub_Updater::latest_release_only(
				array(
					'latest_release' => $release,
					'latest_tag'     => $tag,
					'branch'         => $tag,
				)
			)
		);
		self::assertSame( array(), GitHub_Updater::latest_release_only( array( 'branch' => $tag ) ) );
	}

	public function test_git_checkout_is_not_treated_as_a_distribution(): void {
		$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mainwp-mcp-bridge-updater-' . uniqid();
		self::assertTrue( mkdir( $root . DIRECTORY_SEPARATOR . '.git', 0777, true ) );

		try {
			self::assertFalse( GitHub_Updater::is_distribution_install( $root ) );
			self::assertTrue( GitHub_Updater::is_distribution_install( $root . '-package' ) );
		} finally {
			rmdir( $root . DIRECTORY_SEPARATOR . '.git' );
			rmdir( $root );
		}
	}
}
