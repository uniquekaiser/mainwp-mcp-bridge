<?php
/**
 * Per-user fixed-window rate limiting.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Rate_Limiter {
	public static function consume( int $user_id, int $limit ) {
		if ( $user_id < 1 ) {
			return new \WP_Error( 'mainwp_mcp_auth_required', 'Authentication is required.', array( 'status' => 401 ) );
		}

		$window = (int) floor( time() / MINUTE_IN_SECONDS );
		$key    = 'mainwp_mcp_rl_' . $user_id . '_' . $window;
		$count  = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new \WP_Error(
				'rate_limit_exceeded',
				'Rate limit exceeded for this authenticated user.',
				array(
					'status'         => 429,
					'limit'          => $limit,
					'window_seconds' => 60,
				)
			);
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}
}
