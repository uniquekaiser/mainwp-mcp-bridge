<?php
/**
 * Live Ability discovery and MCP tool conversion.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Tool_Factory {
	/** @var list<string> */
	private static array $build_errors = array();

	/**
	 * Discover on every server build; no runtime ability inventory is committed.
	 *
	 * @param array<string, mixed> $settings
	 * @param string               $component_namespace Adapter component namespace.
	 * @return array<int, object>
	 */
	public static function build( array $settings, string $component_namespace = 'WP\\MCP' ): array {
		self::$build_errors = array();
		$tools              = array();
		foreach ( self::discover( $settings ) as $ability ) {
			$name      = $ability->get_name();
			$tool_name = self::ability_name_to_tool_name( $name, (string) $settings['ability_namespaces'][0] );
			if ( Policy::BLOCKED === Policy::decide( $settings, $tool_name, false, $name ) ) {
				continue;
			}

			$tool = self::from_ability( $ability, $tool_name, $settings, $component_namespace );
			if ( is_wp_error( $tool ) ) {
				self::$build_errors[] = $name . ': ' . $tool->get_error_message();
				continue;
			}
			$tools[] = $tool;
		}

		return $tools;
	}

	/** @param array<string, mixed> $settings @return array<int, object> */
	public static function discover( array $settings ): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$namespaces = isset( $settings['ability_namespaces'] ) && is_array( $settings['ability_namespaces'] ) ? $settings['ability_namespaces'] : array( 'mainwp' );
		$result     = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) ) {
				continue;
			}
			$parts = explode( '/', (string) $ability->get_name(), 2 );
			if ( 2 === count( $parts ) && in_array( $parts[0], $namespaces, true ) ) {
				$result[] = $ability;
			}
		}
		return $result;
	}

	/** @return list<string> */
	public static function build_errors(): array {
		return self::$build_errors;
	}

	public static function ability_name_to_tool_name( string $ability_name, string $primary_namespace ): string {
		$parts     = explode( '/', $ability_name, 2 );
		$namespace = isset( $parts[0] ) ? $parts[0] : '';
		$slug      = isset( $parts[1] ) ? $parts[1] : $ability_name;
		$slug      = str_replace( '-', '_', $slug );
		if ( $namespace === $primary_namespace ) {
			return $slug;
		}
		return str_replace( '-', '_', $namespace ) . '__' . $slug;
	}

	/**
	 * @param object               $ability Ability object.
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $settings Bridge settings.
	 * @param string               $component_namespace Adapter component namespace.
	 * @return object|\WP_Error
	 */
	private static function from_ability( $ability, string $tool_name, array $settings, string $component_namespace ) {
		$meta        = is_array( $ability->get_meta() ) ? $ability->get_meta() : array();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		$input       = $ability->get_input_schema();
		$schema      = self::input_schema( $input );
		$raw_props   = $input['properties'] ?? null;
		$has_confirm = Policy::declares_usable_boolean( $raw_props, 'confirm' );
		$has_dry_run = Policy::declares_usable_boolean( $raw_props, 'dry_run' );
		$destructive = Policy::is_destructive( $annotations ) || Policy::is_update_ability( $ability->get_name() );

		if ( $destructive && $has_confirm ) {
			$schema['properties']['user_confirmed']     = array(
				'type'        => 'boolean',
				'description' => 'Set only after explicit user approval and include the confirmation_token returned by confirm:true.',
			);
			$schema['properties']['confirmation_token'] = array(
				'type'        => 'string',
				'description' => 'One-time token returned by the confirm:true response; bound to this user, site, tool, and arguments.',
			);
		}

		if ( 'compact' === ( $settings['schema_verbosity'] ?? 'standard' ) ) {
			$schema = self::compress_schema( $schema );
		}

		$config = array(
			'name'        => $tool_name,
			'title'       => self::bounded_text( (string) $ability->get_label(), 200 ),
			'description' => self::description( $ability, $annotations, $has_dry_run, $has_confirm, $destructive, (string) ( $settings['schema_verbosity'] ?? 'standard' ) ),
			'inputSchema' => $schema,
			'annotations' => array(
				'title'           => self::bounded_text( (string) $ability->get_label(), 200 ),
				'readOnlyHint'    => true === ( $annotations['readonly'] ?? null ) && ! $destructive,
				'destructiveHint' => $destructive,
				'idempotentHint'  => true === ( $annotations['idempotent'] ?? null ),
				'openWorldHint'   => true,
			),
			'permission'  => static function ( $arguments ) use ( $ability ) {
				$args = is_array( $arguments ) ? $arguments : array();
				unset( $args['user_confirmed'], $args['confirmation_token'] );
				try {
					return $ability->check_permissions( $args );
				} catch ( \Throwable $error ) {
					return new \WP_Error( 'mainwp_mcp_permission_failed', $error->getMessage() );
				}
			},
			'handler'     => static function ( $arguments ) use ( $ability, $tool_name, $settings, $annotations, $destructive ) {
				return self::execute( $ability, $tool_name, $settings, $annotations, $destructive, $arguments );
			},
		);

		$tool_class = trim( $component_namespace, '\\' ) . '\\Domain\\Tools\\McpTool';
		if ( ! is_callable( array( $tool_class, 'fromArray' ) ) ) {
			return new \WP_Error( 'mainwp_mcp_tool_class_missing', 'The active MCP Adapter does not provide a compatible McpTool class.' );
		}

		return call_user_func( array( $tool_class, 'fromArray' ), $config );
	}

	/**
	 * @param object $ability
	 * @param array<string, mixed> $settings
	 * @param array<string, mixed> $annotations
	 * @param mixed $arguments
	 * @return mixed
	 */
	private static function execute( $ability, string $tool_name, array $settings, array $annotations, bool $destructive, $arguments ) {
		$args       = is_array( $arguments ) ? $arguments : array();
		$ability_id = (string) $ability->get_name();
		$user_id    = get_current_user_id();
		$decision   = Policy::execution_decision( $settings, $tool_name, $ability_id, $destructive, $args, $ability->get_input_schema()['properties'] ?? null );
		if ( Policy::BLOCKED === $decision ) {
			return new \WP_Error( 'mainwp_mcp_tool_blocked', 'Tool is blocked by bridge policy.', array( 'status' => 403 ) );
		}
		if ( Policy::SAFE_MODE_BLOCKED === $decision ) {
			return Responses::safe_mode_blocked( $tool_name, $ability_id );
		}
		$rate = Rate_Limiter::consume( $user_id, (int) $settings['rate_limit_per_minute'] );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$effective = $args;
		unset( $effective['user_confirmed'], $effective['confirmation_token'] );
		$validated_token = '';

		if ( Policy::NEEDS_CONFIRMATION === $decision ) {
			$flow = self::confirmation_flow( $ability, $tool_name, $args, $effective );
			if ( isset( $flow['response'] ) ) {
				return $flow['response'];
			}
			$effective       = $flow['arguments'];
			$validated_token = isset( $flow['validated_token'] ) ? (string) $flow['validated_token'] : '';
		}

		try {
			$result = $ability->execute( $effective );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'mainwp_mcp_execution_failed', $error->getMessage(), array( 'exception' => get_class( $error ) ) );
		}

		if ( is_wp_error( $result ) ) {
			$noop = self::normalize_noop( $result, $tool_name, $ability_id, $annotations );
			if ( null !== $noop ) {
				if ( '' !== $validated_token ) {
					Confirmation_Store::consume( $validated_token, $user_id );
				}
				return $noop;
			}
			return $result;
		}

		if ( '' !== $validated_token ) {
			Confirmation_Store::consume( $validated_token, $user_id );
		}
		return $result;
	}

	/**
	 * @param object $ability
	 * @param array<string, mixed> $args
	 * @param array<string, mixed> $effective
	 * @return array<string, mixed>
	 */
	private static function confirmation_flow( $ability, string $tool_name, array $args, array $effective ): array {
		$ability_id  = (string) $ability->get_name();
		$input       = $ability->get_input_schema();
		$properties  = is_array( $input ) && isset( $input['properties'] ) ? $input['properties'] : null;
		$has_confirm = Policy::declares_usable_boolean( $properties, 'confirm' );
		$has_dry_run = Policy::declares_usable_boolean( $properties, 'dry_run' );

		if ( ! $has_confirm ) {
			return array( 'response' => Responses::confirmation_unsupported( $tool_name, $ability_id ) );
		}
		if ( true === ( $args['user_confirmed'] ?? false ) && true === ( $args['dry_run'] ?? false ) ) {
			return array( 'response' => Responses::conflicting_parameters( $tool_name, $ability_id ) );
		}

		if ( true === ( $args['dry_run'] ?? false ) ) {
			if ( ! $has_dry_run ) {
				return array( 'response' => Responses::dry_run_not_supported( $tool_name, $ability_id ) );
			}
			unset( $effective['confirm'] );
			return array( 'arguments' => $effective );
		}

		if ( true === ( $args['confirm'] ?? false ) && true !== ( $args['user_confirmed'] ?? false ) ) {
			$preview = null;
			if ( $has_dry_run ) {
				$preview_args            = $effective;
				$preview_args['dry_run'] = true;
				unset( $preview_args['confirm'] );
				try {
					$preview = $ability->execute( $preview_args );
				} catch ( \Throwable $error ) {
					return array( 'response' => new \WP_Error( 'mainwp_mcp_preview_failed', $error->getMessage() ) );
				}
				if ( is_wp_error( $preview ) ) {
					return array( 'response' => $preview );
				}
			}
			$token = Confirmation_Store::issue( get_current_user_id(), $ability_id, self::binding_args( $ability_id, $args, $properties ) );
			return array( 'response' => Responses::confirmation_required( $tool_name, $ability_id, $preview, $token, $has_dry_run ) );
		}

		if ( true === ( $args['user_confirmed'] ?? false ) ) {
			$token = isset( $args['confirmation_token'] ) && is_string( $args['confirmation_token'] ) ? $args['confirmation_token'] : '';
			if ( '' === $token ) {
				return array( 'response' => Responses::preview_required( $tool_name, $ability_id, 'A confirmation_token is required.' ) );
			}
			$valid = Confirmation_Store::validate( $token, get_current_user_id(), $ability_id, self::binding_args( $ability_id, $args, $properties ) );
			if ( is_wp_error( $valid ) ) {
				if ( 'PREVIEW_EXPIRED' === $valid->get_error_code() ) {
					return array( 'response' => Responses::preview_expired( $tool_name, $ability_id ) );
				}
				if ( 'PREVIEW_ARGS_MISMATCH' === $valid->get_error_code() ) {
					return array( 'response' => Responses::preview_args_mismatch( $tool_name, $ability_id ) );
				}
				return array( 'response' => Responses::preview_required( $tool_name, $ability_id, $valid->get_error_message() ) );
			}
			unset( $effective['user_confirmed'], $effective['confirmation_token'], $effective['dry_run'] );
			$effective['confirm'] = true;
			return array(
				'arguments'       => $effective,
				'validated_token' => $token,
			);
		}

		return array( 'response' => Responses::preview_required( $tool_name, $ability_id, 'No confirmation parameters were supplied.' ) );
	}

	/** @param array<string, mixed> $args @param mixed $properties @return array<string, mixed> */
	private static function binding_args( string $ability, array $args, $properties ): array {
		if ( Policy::is_update_ability( $ability ) && is_array( $properties ) ) {
			foreach ( $properties as $name => $schema ) {
				if ( ! array_key_exists( $name, $args ) && is_array( $schema ) && array_key_exists( 'default', $schema ) ) {
					$args[ $name ] = $schema['default'];
				}
			}
		}
		return $args;
	}

	/** @param \WP_Error $error @param array<string, mixed> $annotations @return array<string, mixed>|null */
	private static function normalize_noop( \WP_Error $error, string $tool, string $ability, array $annotations ): ?array {
		if ( true !== ( $annotations['idempotent'] ?? null ) ) {
			return null;
		}
		$descriptions = array(
			'already_active'       => 'Already active - no action needed',
			'already_inactive'     => 'Already inactive - no action needed',
			'already_installed'    => 'Already installed - no action needed',
			'already_connected'    => 'Already connected - no action needed',
			'already_disconnected' => 'Already disconnected - no action needed',
			'already_suspended'    => 'Already suspended - no action needed',
			'already_unsuspended'  => 'Already unsuspended - no action needed',
			'no_updates_available' => 'No updates available',
			'nothing_to_update'    => 'Nothing to update',
		);
		$code         = (string) $error->get_error_code();
		$data         = $error->get_error_data();
		$status       = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( ! isset( $descriptions[ $code ] ) || $status < 400 || $status > 499 ) {
			return null;
		}
		return Responses::no_change( $tool, $ability, $code, $descriptions[ $code ] );
	}

	/** @param mixed $raw @return array<string, mixed> */
	private static function input_schema( $raw ): array {
		$raw = self::client_schema( $raw );

		$properties = isset( $raw['properties'] ) && is_array( $raw['properties'] ) ? $raw['properties'] : array();
		$clean      = array();
		foreach ( $properties as $name => $property ) {
			if ( is_bool( $property ) ) {
				$clean[ $name ] = $property;
				continue;
			}
			$property = is_array( $property ) ? $property : array();
			if ( ! isset( $property['description'] ) || ! is_string( $property['description'] ) || '' === trim( $property['description'] ) ) {
				$property['description'] = self::parameter_description( (string) $name );
			}
			$clean[ (string) $name ] = $property;
		}
		$required          = isset( $raw['required'] ) && is_array( $raw['required'] ) ? array_values( array_filter( $raw['required'], 'is_string' ) ) : array();
		$raw['type']       = 'object';
		$raw['properties'] = $clean;
		$raw['required']   = $required;
		return $raw;
	}

	/** @param mixed $raw @return array<string, mixed> */
	public static function client_schema( $raw ): array {
		if ( ! is_array( $raw ) || ! $raw ) {
			return array();
		}
		$prepared = function_exists( 'wp_prepare_json_schema_for_client' ) ? wp_prepare_json_schema_for_client( $raw ) : $raw;
		return self::schema_node( $prepared, $raw, false );
	}

	/** @param array<string, mixed> $schema @return array<string, mixed> */
	private static function compress_schema( array $schema ): array {
		return self::schema_node( $schema, $schema, true );
	}

	/**
	 * Visit schema nodes only: never interpret property names or literal defaults as keywords.
	 * Keep the pre-7.1 fallback client-safe and restore the MCP keywords absent from WP's draft-04 profile.
	 *
	 * @param array<mixed> $schema
	 * @param array<mixed> $raw
	 * @return array<mixed>
	 */
	private static function schema_node( array $schema, array $raw, bool $compact ): array {
		$keywords = array( '$schema', '$ref', 'id', 'title', 'description', 'default', 'enum', 'type', 'format', 'required', 'properties', 'patternProperties', 'definitions', 'items', 'additionalItems', 'additionalProperties', 'allOf', 'anyOf', 'oneOf', 'not', 'dependencies', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minItems', 'maxItems', 'uniqueItems', 'minProperties', 'maxProperties', 'minLength', 'maxLength', 'pattern' );
		$schema   = array_intersect_key( $schema, array_flip( $keywords ) ) + array_intersect_key( $raw, array_flip( array( 'const', 'writeOnly', 'readOnly' ) ) );
		if ( $compact && isset( $schema['description'] ) && is_string( $schema['description'] ) ) {
			$schema['description'] = self::truncate_description( $schema['description'] );
		}
		if ( isset( $schema['required'] ) && ! is_array( $schema['required'] ) ) {
			unset( $schema['required'] );
		}
		foreach ( array( 'properties', 'patternProperties', 'definitions', 'dependencies', 'allOf', 'anyOf', 'oneOf', 'items', 'additionalItems', 'additionalProperties', 'not' ) as $key ) {
			if ( ! isset( $schema[ $key ] ) || ! is_array( $schema[ $key ] ) ) {
				continue;
			}
			if ( in_array( $key, array( 'additionalItems', 'additionalProperties', 'not' ), true ) || ( 'items' === $key && ! isset( $schema[ $key ][0] ) ) ) {
				$schema[ $key ] = self::schema_node( $schema[ $key ], $raw[ $key ] ?? array(), $compact );
				continue;
			}
			foreach ( $schema[ $key ] as $name => $child ) {
				if ( is_array( $child ) && ! ( 'dependencies' === $key && ( ! $child || isset( $child[0] ) ) ) ) {
					if ( 'properties' === $key && ! isset( $raw['required'] ) && true === ( $child['required'] ?? false ) ) {
						$schema['required'][] = (string) $name;
					}
					$schema[ $key ][ $name ] = self::schema_node( $child, $raw[ $key ][ $name ] ?? array(), $compact );
				}
			}
		}
		return $schema;
	}

	/** @param object $ability @param array<string, mixed> $annotations */
	private static function description( $ability, array $annotations, bool $has_dry_run, bool $has_confirm, bool $destructive, string $verbosity ): string {
		$base = self::bounded_text( (string) $ability->get_description(), 4000 );
		if ( 'compact' === $verbosity ) {
			$tags = array();
			if ( $destructive ) {
				$tags[] = 'destructive';
			}
			if ( $has_confirm ) {
				$tags[] = 'confirm';
			}
			if ( $has_dry_run ) {
				$tags[] = 'dry_run';
			}
			$result = self::truncate_description( $base ) . ( empty( $tags ) ? '' : ' [' . implode( ', ', $tags ) . ']' );
			if ( $destructive && $has_confirm ) {
				$result .= $has_dry_run
					? ' FLOW: confirm:true -> preview -> show user; a bare request is not approval; on explicit approval -> user_confirmed:true + confirmation_token'
					: ' FLOW: confirm:true -> token, no preview available -> describe operation; a bare request is not approval; on explicit approval -> user_confirmed:true + confirmation_token';
			}
			return $result;
		}

		$category = method_exists( $ability, 'get_category' ) ? str_replace( array( 'mainwp-', '-' ), array( '', ' ' ), (string) $ability->get_category() ) : '';
		$result   = '' !== $category ? '[' . $category . '] ' . $base : $base;
		if ( isset( $annotations['instructions'] ) && is_string( $annotations['instructions'] ) ) {
			$result .= ' ' . self::bounded_text( $annotations['instructions'], 600 );
		}
		if ( $destructive ) {
			$result .= ' [DESTRUCTIVE' . ( $has_confirm ? ', Requires two-step confirmation' : '' ) . ( $has_dry_run ? ', Supports dry_run' : '' ) . ( true === ( $annotations['idempotent'] ?? null ) ? '' : ', Not idempotent' ) . ']';
		} elseif ( true === ( $annotations['readonly'] ?? null ) ) {
			$result .= ' Read-only. Safe to call without confirmation.';
		} else {
			$result .= ' Write operation.';
		}
		if ( $destructive && $has_confirm ) {
			$result .= "\n\nCONFIRMATION FLOW: ";
			$result .= $has_dry_run
				? '1) Call with confirm:true to preview what will be affected. 2) Show the preview to the user and ask for confirmation. '
				: '1) Call with confirm:true to receive a confirmation token (no preview available). 2) Describe the operation to the user and ask for confirmation. ';
			$result .= '3) If confirmed, call again with user_confirmed:true and the returned confirmation_token. A bare request for the operation is not approval: require explicit prior authorization to proceed through confirmation, or an approving reply after step 2.';
		}
		return $result;
	}

	private static function parameter_description( string $name ): string {
		$words = str_ireplace( ' id', ' ID', ' ' . str_replace( '_', ' ', $name ) );
		return ucfirst( trim( $words ) ) . '.';
	}

	private static function truncate_description( string $description ): string {
		$description = trim( $description );
		if ( strlen( $description ) <= 60 ) {
			return $description;
		}
		if ( preg_match( '/^[^.!?]+[.!?](?:\s|$)/', $description, $match ) && strlen( trim( $match[0] ) ) <= 65 ) {
			return trim( $match[0] );
		}
		return self::utf8_prefix( $description, 57 ) . '...';
	}

	private static function bounded_text( string $value, int $limit ): string {
		$value = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags( $value ) );
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return self::utf8_prefix( trim( (string) $value ), $limit );
	}

	private static function utf8_prefix( string $value, int $limit ): string {
		$prefix = substr( $value, 0, $limit );
		while ( '' !== $prefix && 1 !== preg_match( '//u', $prefix ) ) {
			$prefix = substr( $prefix, 0, -1 );
		}
		return $prefix;
	}
}
