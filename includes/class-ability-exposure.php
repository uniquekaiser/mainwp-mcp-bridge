<?php
/**
 * Publish selected MainWP abilities through an existing MCP Adapter server.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Ability_Exposure {
	/**
	 * Add MCP Adapter visibility metadata while MainWP registers an ability.
	 *
	 * @param array<string, mixed> $args Ability registration arguments.
	 * @return array<string, mixed>
	 */
	public static function filter_registration_args( array $args, string $ability_name ): array {
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) || ! Settings::uses_existing_server( $settings ) || ! self::is_selected_namespace( $ability_name, $settings ) ) {
			return $args;
		}

		$primary   = isset( $settings['ability_namespaces'][0] ) ? (string) $settings['ability_namespaces'][0] : 'mainwp';
		$tool_name = Tool_Factory::ability_name_to_tool_name( $ability_name, $primary );
		$is_public = Policy::BLOCKED !== Policy::decide( $settings, $tool_name, false, $ability_name );
		$meta      = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
		$mcp       = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();

		$mcp['public'] = $is_public;
		$mcp['type']   = 'tool';
		$meta['mcp']   = $mcp;
		$args['meta']  = $meta;

		return $args;
	}

	/**
	 * Enforce bridge policy when the adapter's generic execute-ability tool is used.
	 *
	 * The dedicated server retains the richer preview-token flow. The shared
	 * server uses MainWP's native confirm/dry_run controls because the adapter's
	 * generic dispatcher cannot advertise bridge-specific per-ability schemas.
	 *
	 * @param mixed  $args Tool arguments.
	 * @param string $tool_name MCP tool name.
	 * @param mixed  $mcp_tool MCP tool instance.
	 * @param mixed  $server MCP server instance.
	 * @return mixed
	 */
	public static function guard_execution( $args, string $tool_name, $mcp_tool = null, $server = null ) {
		unset( $mcp_tool, $server );

		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) || ! Settings::uses_existing_server( $settings ) || ! is_array( $args ) ) {
			return $args;
		}

		$ability_name = isset( $args['ability_name'] ) && is_string( $args['ability_name'] ) ? $args['ability_name'] : '';
		if ( '' === $ability_name || ! self::is_execute_ability_tool( $tool_name ) || ! self::is_selected_namespace( $ability_name, $settings ) ) {
			return $args;
		}

		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability_name ) : null;
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) || ! method_exists( $ability, 'get_input_schema' ) ) {
			return new \WP_Error( 'mainwp_mcp_ability_unavailable', 'MainWP ability is unavailable.' );
		}

		$primary     = isset( $settings['ability_namespaces'][0] ) ? (string) $settings['ability_namespaces'][0] : 'mainwp';
		$exposed     = Tool_Factory::ability_name_to_tool_name( $ability_name, $primary );
		$meta        = is_array( $ability->get_meta() ) ? $ability->get_meta() : array();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		$destructive = Policy::is_destructive( $annotations );
		$parameters  = isset( $args['parameters'] ) && is_array( $args['parameters'] ) ? $args['parameters'] : array();
		$schema      = $ability->get_input_schema();
		$properties  = $schema['properties'] ?? null;
		$decision    = Policy::execution_decision( $settings, $exposed, $ability_name, $destructive, $parameters, $properties );

		if ( Policy::BLOCKED === $decision ) {
			return new \WP_Error( 'mainwp_mcp_tool_blocked', 'Tool is blocked by bridge policy.', array( 'status' => 403 ) );
		}
		if ( Policy::SAFE_MODE_BLOCKED === $decision ) {
			return new \WP_Error( 'SAFE_MODE_BLOCKED', 'SAFE_MODE_BLOCKED: Destructive MainWP abilities are disabled by bridge safe mode.', array( 'status' => 403 ) );
		}

		if ( Policy::NEEDS_CONFIRMATION === $decision ) {
			$has_confirm = Policy::declares_usable_boolean( $properties, 'confirm' );
			$has_dry_run = Policy::declares_usable_boolean( $properties, 'dry_run' );
			$confirmed   = true === ( $parameters['confirm'] ?? false );
			$dry_run     = true === ( $parameters['dry_run'] ?? false );

			if ( $confirmed && $dry_run ) {
				return new \WP_Error( 'CONFLICTING_PARAMETERS', 'CONFLICTING_PARAMETERS: Use confirm or dry_run, not both.' );
			}
			if ( $dry_run && ! $has_dry_run ) {
				return new \WP_Error( 'DRY_RUN_NOT_SUPPORTED', 'DRY_RUN_NOT_SUPPORTED: This MainWP ability does not support dry_run.' );
			}
			if ( ! $has_confirm ) {
				return new \WP_Error( 'CONFIRMATION_UNSUPPORTED', 'CONFIRMATION_UNSUPPORTED: This destructive MainWP ability cannot be safely invoked through the shared server.' );
			}
			if ( ! $dry_run && ! $confirmed ) {
				return new \WP_Error( 'CONFIRMATION_REQUIRED', 'CONFIRMATION_REQUIRED: Obtain explicit user approval, then call again with parameters.confirm=true; use dry_run=true first when available.' );
			}
		}

		$rate = Rate_Limiter::consume( get_current_user_id(), (int) $settings['rate_limit_per_minute'] );
		return is_wp_error( $rate ) ? $rate : $args;
	}

	/** @param array<int, object> $abilities */
	public static function public_count( array $abilities ): int {
		$count = 0;
		foreach ( $abilities as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) ) {
				continue;
			}
			$meta = $ability->get_meta();
			if ( is_array( $meta ) && true === ( $meta['mcp']['public'] ?? false ) ) {
				++$count;
			}
		}
		return $count;
	}

	/** @param array<string, mixed> $settings */
	private static function is_selected_namespace( string $ability_name, array $settings ): bool {
		$parts      = explode( '/', $ability_name, 2 );
		$namespaces = isset( $settings['ability_namespaces'] ) && is_array( $settings['ability_namespaces'] ) ? $settings['ability_namespaces'] : array( 'mainwp' );
		return 2 === count( $parts ) && in_array( $parts[0], $namespaces, true );
	}

	private static function is_execute_ability_tool( string $tool_name ): bool {
		return 'execute-ability' === $tool_name || 'mcp-adapter-execute-ability' === $tool_name;
	}
}
