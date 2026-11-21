<?php
/**
 * Static MCP resources.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Resources {
	/**
	 * @param array<string, mixed> $settings Bridge settings.
	 * @param string               $component_namespace Adapter component namespace.
	 * @return array<int, object>
	 */
	public static function build( array $settings, string $component_namespace = 'WP\\MCP' ): array {
		$definitions = array(
			array(
				'uri'         => 'mainwp://abilities',
				'name'        => 'MainWP abilities',
				'description' => 'Live MainWP abilities visible under bridge policy.',
				'handler'     => static function () use ( $settings ) {
										return self::abilities( $settings ); },
			),
			array(
				'uri'         => 'mainwp://categories',
				'name'        => 'MainWP ability categories',
				'description' => 'Categories represented by the live exposed MainWP abilities.',
				'handler'     => static function () use ( $settings ) {
										return self::categories( $settings ); },
			),
			array(
				'uri'         => 'mainwp://status',
				'name'        => 'MainWP MCP Bridge status',
				'description' => 'Dependency, endpoint, contract, and discovery status.',
				'handler'     => static function () use ( $settings ) {
										return self::status( $settings ); },
			),
			array(
				'uri'         => 'mainwp://help',
				'name'        => 'MainWP MCP Bridge help',
				'description' => 'Tool documentation and confirmation workflow guidance.',
				'handler'     => static function () use ( $settings ) {
										return self::help( $settings ); },
			),
		);

		$resource_class = trim( $component_namespace, '\\' ) . '\\Domain\\Resources\\McpResource';
		if ( ! is_callable( array( $resource_class, 'fromArray' ) ) ) {
			return array();
		}

		$result = array();
		foreach ( $definitions as $definition ) {
			$handler  = $definition['handler'];
			$resource = call_user_func(
				array( $resource_class, 'fromArray' ),
				array(
					'uri'         => $definition['uri'],
					'name'        => $definition['name'],
					'title'       => $definition['name'],
					'description' => $definition['description'],
					'mimeType'    => 'application/json',
					'permission'  => static function (): bool {
						return is_user_logged_in(); },
					'handler'     => static function () use ( $handler, $definition ): array {
						return array(
							array(
								'uri'      => $definition['uri'],
								'mimeType' => 'application/json',
								'text'     => wp_json_encode( $handler(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
							),
						);
					},
				)
			);
			if ( ! is_wp_error( $resource ) ) {
				$result[] = $resource;
			}
		}
		return $result;
	}

	/** @param array<string, mixed> $settings @return \Generator<string, object> */
	private static function visible( array $settings ): \Generator {
		$primary = (string) $settings['ability_namespaces'][0];
		foreach ( Tool_Factory::discover( $settings ) as $ability ) {
			$tool = Tool_Factory::ability_name_to_tool_name( (string) $ability->get_name(), $primary );
			if ( Policy::BLOCKED !== Policy::decide( $settings, $tool, false, $ability->get_name() ) ) {
				yield $tool => $ability;
			}
		}
	}

	/** @param array<string, mixed> $settings @return array<int, array<string, mixed>> */
	private static function abilities( array $settings ): array {
		$result = array();
		foreach ( self::visible( $settings ) as $tool => $ability ) {
			$result[] = array(
				'name'          => $ability->get_name(),
				'tool_name'     => $tool,
				'label'         => $ability->get_label(),
				'description'   => $ability->get_description(),
				'category'      => method_exists( $ability, 'get_category' ) ? $ability->get_category() : '',
				'input_schema'  => Tool_Factory::client_schema( $ability->get_input_schema() ),
				'output_schema' => Tool_Factory::client_schema( $ability->get_output_schema() ),
				'meta'          => $ability->get_meta(),
			);
		}
		return $result;
	}

	/** @param array<string, mixed> $settings @return array<int, array<string, mixed>> */
	private static function categories( array $settings ): array {
		$slugs = array();
		foreach ( self::visible( $settings ) as $ability ) {
			$slug = method_exists( $ability, 'get_category' ) ? (string) $ability->get_category() : '';
			if ( '' !== $slug ) {
				$slugs[] = $slug;
			}
		}
		$slugs  = array_values( array_unique( $slugs ) );
		$result = array();
		foreach ( $slugs as $slug ) {
			$category = function_exists( 'wp_get_ability_category' ) ? wp_get_ability_category( $slug ) : null;
			$result[] = array(
				'slug'        => $slug,
				'label'       => is_object( $category ) && method_exists( $category, 'get_label' ) ? $category->get_label() : $slug,
				'description' => is_object( $category ) && method_exists( $category, 'get_description' ) ? $category->get_description() : '',
			);
		}
		return $result;
	}

	/** @param array<string, mixed> $settings @return array<string, mixed> */
	private static function status( array $settings ): array {
		$dependencies = Dependencies::status();
		$count        = iterator_count( self::visible( $settings ) );
		$contract     = is_readable( MAINWP_MCP_BRIDGE_DIR . 'generated/upstream-contract.php' ) ? require MAINWP_MCP_BRIDGE_DIR . 'generated/upstream-contract.php' : array();
		return array(
			'connected'         => ! empty( $dependencies['ready'] ),
			'exposure_mode'     => (string) ( $settings['exposure_mode'] ?? Settings::EXPOSURE_DEDICATED ),
			'existing_server'   => Settings::uses_existing_server( $settings ),
			'endpoint'          => Settings::uses_dedicated_server( $settings ) ? rest_url( 'mcp/mainwp' ) : null,
			'adapter_provider'  => $dependencies['adapter_provider'],
			'adapter_version'   => $dependencies['adapter_version'],
			'mainwp_version'    => $dependencies['mainwp_version'],
			'abilities_count'   => $count,
			'tools_count'       => $count,
			'safe_mode'         => (bool) $settings['safe_mode'],
			'confirmation'      => (bool) $settings['require_confirmation'],
			'upstream_contract' => $contract['upstream'] ?? array(),
		);
	}

	/** @param array<string, mixed> $settings @return array<string, mixed> */
	private static function help( array $settings ): array {
		$tools = array();
		foreach ( self::abilities( $settings ) as $ability ) {
			$annotations = isset( $ability['meta']['annotations'] ) && is_array( $ability['meta']['annotations'] ) ? $ability['meta']['annotations'] : array();
			$tools[]     = array(
				'name'        => $ability['tool_name'],
				'ability'     => $ability['name'],
				'description' => $ability['description'],
				'destructive' => Policy::is_destructive( $annotations ) || Policy::is_update_ability( $ability['name'] ),
				'input'       => $ability['input_schema'],
			);
		}
		return array(
			'name'               => 'MainWP MCP Bridge',
			'exposure_mode'      => (string) ( $settings['exposure_mode'] ?? Settings::EXPOSURE_DEDICATED ),
			'endpoint'           => rest_url( 'mcp/mainwp' ),
			'authentication'     => 'WordPress Application Passwords over HTTPS',
			'confirmation_flow'  => array(
				'preview' => 'Call a destructive tool with confirm:true.',
				'approve' => 'Show the returned preview or exact operation to the user and obtain explicit approval.',
				'execute' => 'Call again with user_confirmed:true and the returned confirmation_token within five minutes.',
			),
			'resource_templates' => 'MCP Adapter 0.5 does not expose resource templates. Use get_site_v1 for a site and this document for per-tool help.',
			'tools'              => $tools,
		);
	}
}
