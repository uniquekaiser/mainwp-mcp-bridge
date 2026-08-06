<?php
/**
 * Settings storage and validation.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Settings {
	public const OPTION             = 'mainwp_mcp_bridge_settings';
	public const EXPOSURE_EXISTING  = 'existing';
	public const EXPOSURE_DEDICATED = 'dedicated';
	public const EXPOSURE_BOTH      = 'both';

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'enabled'               => true,
			'exposure_mode'         => self::EXPOSURE_DEDICATED,
			'safe_mode'             => false,
			'require_confirmation'  => true,
			'schema_verbosity'      => 'standard',
			'ability_namespaces'    => array( 'mainwp' ),
			'allowed_tools'         => array(),
			'blocked_tools'         => array(),
			'rate_limit_per_minute' => 60,
		);
	}

	/** @return array<string, mixed> */
	public static function get(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}

		$settings   = array_merge( self::defaults(), $value );
		$namespaces = self::normalize_list( $settings['ability_namespaces'] ?? array( 'mainwp' ) );
		if ( function_exists( 'apply_filters' ) ) {
			$namespaces = self::normalize_list( apply_filters( 'mainwp_mcp_bridge_ability_namespaces', $namespaces ) );
		}
		$settings['ability_namespaces'] = array_values(
			array_filter(
				$namespaces,
				static function ( string $ability_namespace ): bool {
					return 1 === preg_match( '/^[a-z0-9][a-z0-9-]*$/', $ability_namespace );
				}
			)
		);
		if ( empty( $settings['ability_namespaces'] ) ) {
			$settings['ability_namespaces'] = array( 'mainwp' );
		}

		return $settings;
	}

	/** @param array<string, mixed> $settings */
	public static function uses_existing_server( array $settings ): bool {
		$mode = isset( $settings['exposure_mode'] ) ? (string) $settings['exposure_mode'] : self::EXPOSURE_DEDICATED;
		return in_array( $mode, array( self::EXPOSURE_EXISTING, self::EXPOSURE_BOTH ), true );
	}

	/** @param array<string, mixed> $settings */
	public static function uses_dedicated_server( array $settings ): bool {
		$mode = isset( $settings['exposure_mode'] ) ? (string) $settings['exposure_mode'] : self::EXPOSURE_DEDICATED;
		return in_array( $mode, array( self::EXPOSURE_DEDICATED, self::EXPOSURE_BOTH ), true );
	}

	public static function register(): void {
		register_setting(
			'mainwp_mcp_bridge',
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => self::defaults(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Validate the single settings document. Invalid submissions are rejected
	 * wholesale so an administrator never unknowingly weakens policy.
	 *
	 * @param mixed $raw Submitted value.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw ): array {
		$old = self::get();
		if ( ! is_array( $raw ) ) {
			self::error( 'invalid_settings', 'Settings must be an object.' );
			return $old;
		}

		$next                          = self::defaults();
		$next['enabled']               = ! empty( $raw['enabled'] );
		$next['exposure_mode']         = isset( $raw['exposure_mode'] ) && is_scalar( $raw['exposure_mode'] )
			? strtolower( trim( (string) $raw['exposure_mode'] ) )
			: self::EXPOSURE_DEDICATED;
		$next['safe_mode']             = ! empty( $raw['safe_mode'] );
		$next['require_confirmation']  = ! empty( $raw['require_confirmation'] );
		$next['schema_verbosity']      = isset( $raw['schema_verbosity'] ) && 'compact' === $raw['schema_verbosity'] ? 'compact' : 'standard';
		$next['rate_limit_per_minute'] = isset( $raw['rate_limit_per_minute'] )
			? max( 1, min( 600, (int) $raw['rate_limit_per_minute'] ) )
			: 60;

		$next['ability_namespaces'] = self::normalize_list( $raw['ability_namespaces'] ?? array( 'mainwp' ) );
		$next['allowed_tools']      = self::normalize_list( $raw['allowed_tools'] ?? array() );
		$next['blocked_tools']      = self::normalize_list( $raw['blocked_tools'] ?? array() );

		$errors = array();
		if ( ! in_array( $next['exposure_mode'], array( self::EXPOSURE_EXISTING, self::EXPOSURE_DEDICATED, self::EXPOSURE_BOTH ), true ) ) {
			$errors[] = 'Invalid MCP exposure mode.';
		}
		if ( empty( $next['ability_namespaces'] ) ) {
			$errors[] = 'At least one ability namespace is required.';
		}

		foreach ( $next['ability_namespaces'] as $namespace ) {
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9-]*$/', $namespace ) ) {
				$errors[] = sprintf( 'Invalid namespace: %s', $namespace );
			}
		}

		foreach ( array_merge( $next['allowed_tools'], $next['blocked_tools'] ) as $tool ) {
			if ( 1 !== preg_match( '/^[a-z0-9_]+(?:__[a-z0-9_]+)?$/', $tool ) ) {
				$errors[] = sprintf( 'Invalid exposed tool name: %s', $tool );
			}
		}

		$conflicts = array_intersect( $next['allowed_tools'], $next['blocked_tools'] );
		if ( ! empty( $conflicts ) ) {
			$errors[] = 'A tool cannot appear in both the allow and block lists: ' . implode( ', ', $conflicts );
		}

		if ( ! empty( $errors ) ) {
			self::error( 'invalid_policy', implode( ' ', $errors ) );
			return $old;
		}

		return $next;
	}

	/** @param mixed $value @return list<string> */
	private static function normalize_list( $value ): array {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/[\s,]+/', $value );
			$value = false === $parts ? array() : $parts;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = strtolower( trim( (string) $item ) );
			if ( '' !== $item ) {
				$result[] = $item;
			}
		}

		return array_values( array_unique( $result ) );
	}

	private static function error( string $code, string $message ): void {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, $code, $message, 'error' );
		}
	}
}
