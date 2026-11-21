<?php
/**
 * Pure policy helpers.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Policy {
	public const ALLOW              = 'allow';
	public const BLOCKED            = 'blocked-by-policy';
	public const SAFE_MODE_BLOCKED  = 'safe-mode-blocked';
	public const NEEDS_CONFIRMATION = 'needs-confirmation';

	/** Dashboard 6.5 update handlers which guarantee a non-mutating dry run. */
	private const UPDATE_ABILITIES = array(
		'mainwp/run-updates-v1',
		'mainwp/update-all-v1',
		'mainwp/update-site-core-v1',
		'mainwp/update-site-plugins-v1',
		'mainwp/update-site-themes-v1',
		'mainwp/update-site-translations-v1',
	);

	/** New extension writes rely on Dashboard-specific approval and redaction, not the adapter. */
	private const DELEGATED_WRITES = array(
		'mainwp/run-site-php-v1',
		'mainwp/run-site-wpcli-v1',
		'mainwp/write-site-files-v1',
		'mainwp/run-site-ability-write-v1',
		'mainwp/run-site-ability-destructive-v1',
	);

	public static function is_update_ability( string $ability_name ): bool {
		return in_array( $ability_name, self::UPDATE_ABILITIES, true );
	}

	/**
	 * Execution only. Apply filters first, including when a client asks for a preview.
	 *
	 * @param array<string, mixed> $settings
	 * @param array<string, mixed> $arguments
	 * @param mixed                $properties Raw live schema properties.
	 */
	public static function execution_decision( array $settings, string $tool, string $ability, bool $destructive, array $arguments, $properties ): string {
		$decision = self::decide( $settings, $tool, $destructive || self::is_update_ability( $ability ), $ability );
		if ( self::SAFE_MODE_BLOCKED !== $decision || ! self::is_update_ability( $ability ) || true !== ( $arguments['dry_run'] ?? null ) ) {
			return $decision;
		}
		foreach ( array( 'confirm', 'confirmation_token', 'user_confirmed', 'preview_token' ) as $control ) {
			if ( array_key_exists( $control, $arguments ) ) {
				return $decision;
			}
		}
		return self::declares_usable_boolean( $properties, 'dry_run' ) && self::declares_usable_boolean( $properties, 'confirm' ) ? self::ALLOW : $decision;
	}

	/** @param array<string, mixed> $settings */
	public static function decide( array $settings, string $tool_name, bool $destructive = false, string $ability = '' ): string {
		$blocked = isset( $settings['blocked_tools'] ) && is_array( $settings['blocked_tools'] ) ? $settings['blocked_tools'] : array();
		$allowed = isset( $settings['allowed_tools'] ) && is_array( $settings['allowed_tools'] ) ? $settings['allowed_tools'] : array();

		if ( in_array( $ability, self::DELEGATED_WRITES, true ) || in_array( $tool_name, $blocked, true ) ) {
			return self::BLOCKED;
		}
		if ( ! empty( $allowed ) && ! in_array( $tool_name, $allowed, true ) ) {
			return self::BLOCKED;
		}
		if ( $destructive ) {
			if ( ! empty( $settings['safe_mode'] ) ) {
				return self::SAFE_MODE_BLOCKED;
			}
			if ( ! empty( $settings['require_confirmation'] ) ) {
				return self::NEEDS_CONFIRMATION;
			}
		}

		return self::ALLOW;
	}

	/** @param mixed $annotations */
	public static function is_destructive( $annotations ): bool {
		return ! ( is_array( $annotations ) && array_key_exists( 'destructive', $annotations ) && false === $annotations['destructive'] );
	}

	/** @param mixed $properties */
	public static function declares_usable_boolean( $properties, string $name ): bool {
		if ( ! is_array( $properties ) || ! array_key_exists( $name, $properties ) ) {
			return false;
		}
		$schema = $properties[ $name ];
		if ( true === $schema ) {
			return true;
		}
		if ( false === $schema || ! is_array( $schema ) ) {
			return false;
		}
		if ( isset( $schema['type'] ) && is_string( $schema['type'] ) && 'boolean' !== $schema['type'] ) {
			return false;
		}
		if ( isset( $schema['type'] ) && is_array( $schema['type'] ) && ! in_array( 'boolean', $schema['type'], true ) ) {
			return false;
		}
		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( true, $schema['enum'], true ) ) {
			return false;
		}
		if ( array_key_exists( 'const', $schema ) && true !== $schema['const'] ) {
			return false;
		}
		return true;
	}
}
