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

	/** @param array<string, mixed> $settings */
	public static function decide( array $settings, string $tool_name, bool $destructive = false ): string {
		$blocked = isset( $settings['blocked_tools'] ) && is_array( $settings['blocked_tools'] ) ? $settings['blocked_tools'] : array();
		$allowed = isset( $settings['allowed_tools'] ) && is_array( $settings['allowed_tools'] ) ? $settings['allowed_tools'] : array();

		if ( in_array( $tool_name, $blocked, true ) ) {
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
