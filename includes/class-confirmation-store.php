<?php
/**
 * Persistent, one-time confirmation tokens.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Confirmation_Store {
	public const TTL         = 300;
	public const MAX_PENDING = 100;

	/** @param array<string, mixed> $arguments */
	public static function issue( int $user_id, string $tool_name, array $arguments ): string {
		$index = self::index( $user_id );
		$now   = time();
		$hash  = self::arguments_hash( $arguments );

		foreach ( $index as $existing_token => $item ) {
			if ( ! is_array( $item ) || (int) ( $item['created'] ?? 0 ) + self::TTL < $now ) {
				delete_transient( self::token_key( (string) $existing_token ) );
				unset( $index[ $existing_token ] );
				continue;
			}
			if ( ( $item['tool'] ?? '' ) === $tool_name && ( $item['arguments_hash'] ?? '' ) === $hash ) {
				delete_transient( self::token_key( (string) $existing_token ) );
				unset( $index[ $existing_token ] );
			}
		}

		uasort(
			$index,
			static function ( $left, $right ): int {
				$left_time  = is_array( $left ) ? (int) ( $left['created'] ?? 0 ) : 0;
				$right_time = is_array( $right ) ? (int) ( $right['created'] ?? 0 ) : 0;
				return $left_time <=> $right_time;
			}
		);
		while ( count( $index ) >= self::MAX_PENDING ) {
			$oldest = (string) array_key_first( $index );
			delete_transient( self::token_key( $oldest ) );
			unset( $index[ $oldest ] );
		}

		$token = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
		$data  = array(
			'user_id'        => $user_id,
			'site_hash'      => self::site_hash(),
			'tool'           => $tool_name,
			'arguments_hash' => $hash,
			'created'        => $now,
		);
		set_transient( self::token_key( $token ), $data, self::TTL );
		$index[ $token ] = array(
			'created'        => $now,
			'tool'           => $tool_name,
			'arguments_hash' => $hash,
		);
		set_transient( self::index_key( $user_id ), $index, 2 * self::TTL );

		return $token;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return true|\WP_Error
	 */
	public static function validate( string $token, int $user_id, string $tool_name, array $arguments ) {
		$index = self::index( $user_id );
		$item  = isset( $index[ $token ] ) && is_array( $index[ $token ] ) ? $index[ $token ] : null;
		$data  = get_transient( self::token_key( $token ) );

		if ( ! is_array( $data ) ) {
			if ( is_array( $item ) && (int) ( $item['created'] ?? 0 ) + self::TTL <= time() ) {
				unset( $index[ $token ] );
				set_transient( self::index_key( $user_id ), $index, 2 * self::TTL );
				return new \WP_Error( 'PREVIEW_EXPIRED', 'Preview has expired. Please request a new preview.' );
			}
			return new \WP_Error( 'PREVIEW_REQUIRED', 'No valid preview was found for this confirmation token.' );
		}

		if ( (int) ( $data['user_id'] ?? 0 ) !== $user_id
			|| ! hash_equals( self::site_hash(), (string) ( $data['site_hash'] ?? '' ) )
			|| ! hash_equals( $tool_name, (string) ( $data['tool'] ?? '' ) ) ) {
			return new \WP_Error( 'PREVIEW_REQUIRED', 'No valid preview was found for this confirmation token.' );
		}
		if ( (int) ( $data['created'] ?? 0 ) + self::TTL <= time() ) {
			self::consume( $token, $user_id );
			return new \WP_Error( 'PREVIEW_EXPIRED', 'Preview has expired. Please request a new preview.' );
		}

		if ( ! hash_equals( self::arguments_hash( $arguments ), (string) ( $data['arguments_hash'] ?? '' ) ) ) {
			self::consume( $token, $user_id );
			return new \WP_Error( 'PREVIEW_ARGS_MISMATCH', 'Arguments changed after the preview. Request a new preview.' );
		}
		return true;
	}

	public static function consume( string $token, int $user_id ): void {
		delete_transient( self::token_key( $token ) );
		$index = self::index( $user_id );
		unset( $index[ $token ] );
		set_transient( self::index_key( $user_id ), $index, 2 * self::TTL );
	}

	/** @param array<string, mixed> $arguments */
	public static function arguments_hash( array $arguments ): string {
		foreach ( array( 'confirm', 'user_confirmed', 'dry_run', 'confirmation_token' ) as $control ) {
			unset( $arguments[ $control ] );
		}
		return hash( 'sha256', (string) wp_json_encode( self::canonicalize( $arguments ) ) );
	}

	/** @param mixed $value @return mixed */
	private static function canonicalize( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( self::is_list( $value ) ) {
			return array_map( array( self::class, 'canonicalize' ), $value );
		}
		ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::canonicalize( $item );
		}
		return $value;
	}

	/** @param array<mixed> $value */
	private static function is_list( array $value ): bool {
		$index = 0;
		foreach ( $value as $key => $unused ) {
			if ( $key !== $index++ ) {
				return false;
			}
		}
		return true;
	}

	/** @return array<string, array<string, mixed>> */
	private static function index( int $user_id ): array {
		$value = get_transient( self::index_key( $user_id ) );
		return is_array( $value ) ? $value : array();
	}

	private static function site_hash(): string {
		return hash( 'sha256', (string) get_current_blog_id() . '|' . home_url( '/' ) );
	}

	private static function token_key( string $token ): string {
		return 'mainwp_mcp_cf_' . substr( hash( 'sha256', $token ), 0, 40 );
	}

	private static function index_key( int $user_id ): string {
		return 'mainwp_mcp_ci_' . $user_id;
	}
}
