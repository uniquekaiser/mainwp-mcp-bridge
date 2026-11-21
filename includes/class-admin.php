<?php
/**
 * Compact settings and health page.
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge;

final class Admin {
	public static function menu(): void {
		add_options_page(
			'MainWP MCP Bridge',
			'MainWP MCP Bridge',
			'manage_options',
			'mainwp-mcp-bridge',
			array( self::class, 'render' )
		);
	}

	/** @param array<string, string> $links @return array<string, string> */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=mainwp-mcp-bridge' ) ) . '">' . esc_html__( 'Settings', 'mainwp-mcp-bridge' ) . '</a>' );
		return $links;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this integration.', 'mainwp-mcp-bridge' ) );
		}

		$settings       = Settings::get();
		$dependencies   = Dependencies::status();
		$abilities      = Tool_Factory::discover( $settings );
		$uses_existing  = Settings::uses_existing_server( $settings );
		$uses_dedicated = Settings::uses_dedicated_server( $settings );
		$tool_count     = 0;
		foreach ( $abilities as $ability ) {
			$name = Tool_Factory::ability_name_to_tool_name( (string) $ability->get_name(), (string) $settings['ability_namespaces'][0] );
			if ( Policy::BLOCKED !== Policy::decide( $settings, $name, false, $ability->get_name() ) ) {
				++$tool_count;
			}
		}
		$public_count = Ability_Exposure::public_count( $abilities );
		$tool_options = self::tool_options( $abilities, $settings );
		$endpoint     = rest_url( 'mcp/mainwp' );
		$config       = array(
			'mcpServers' => array(
				'mainwp' => array(
					'command' => 'npx',
					'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
					'env'     => array(
						'WP_API_URL'      => $endpoint,
						'WP_API_USERNAME' => 'YOUR_WORDPRESS_USERNAME',
						'WP_API_PASSWORD' => 'YOUR_APPLICATION_PASSWORD',
					),
				),
			),
		);
		?>
		<div class="wrap mainwp-mcp-bridge">
			<h1><?php esc_html_e( 'MainWP MCP Bridge', 'mainwp-mcp-bridge' ); ?></h1>
			<p><?php esc_html_e( 'Expose live MainWP Abilities through your existing MCP connection, a dedicated policy-rich MainWP endpoint, or both. No MainWP business logic or MCP Adapter vendor code is copied into this plugin.', 'mainwp-mcp-bridge' ); ?></p>
			<p>
				<strong><?php esc_html_e( 'Unofficial community project.', 'mainwp-mcp-bridge' ); ?></strong>
				<?php esc_html_e( 'This plugin is not maintained or supported by the WordPress, Novamira, or MainWP development teams.', 'mainwp-mcp-bridge' ); ?>
				<a href="https://github.com/uniquekaiser/mainwp-mcp-bridge/issues" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Report feedback and issues on GitHub.', 'mainwp-mcp-bridge' ); ?></a>
			</p>

			<div class="mmb-grid">
				<div class="card">
					<h2><?php esc_html_e( 'Runtime status', 'mainwp-mcp-bridge' ); ?></h2>
					<table class="widefat striped"><tbody>
						<?php self::status_row( 'Overall', ! empty( $dependencies['ready'] ) && ! empty( $settings['enabled'] ), ! empty( $settings['enabled'] ) ? self::exposure_mode_label( (string) $settings['exposure_mode'] ) : 'Bridge disabled' ); ?>
						<?php self::status_row( 'MainWP Dashboard', ! empty( $dependencies['mainwp_ok'] ), (string) ( ! empty( $dependencies['mainwp_version'] ) ? $dependencies['mainwp_version'] : 'Not detected' ) ); ?>
						<?php self::status_row( 'Abilities API', ! empty( $dependencies['abilities_ok'] ), ! empty( $dependencies['abilities_ok'] ) ? 'Available' : 'Missing' ); ?>
						<?php self::status_row( 'MCP Adapter', ! empty( $dependencies['adapter_ok'] ), (string) $dependencies['adapter_provider'] . ' ' . (string) $dependencies['adapter_version'] ); ?>
						<?php self::status_row( 'Dashboard updates', GitHub_Updater::is_initialized(), GitHub_Updater::is_initialized() ? 'Connected to public GitHub Releases' : 'Bundled updater unavailable' ); ?>
						<tr><th>Existing server</th><td><?php echo esc_html( $uses_existing ? $public_count . ' MainWP abilities published' : 'MainWP ability publishing disabled' ); ?></td></tr>
						<tr>
							<th>Dedicated endpoint</th>
							<td>
								<?php if ( $uses_dedicated ) : ?>
									<code><?php echo esc_html( $endpoint ); ?></code>
								<?php else : ?>
									<?php esc_html_e( 'Not registered; keep using the existing MCP connection.', 'mainwp-mcp-bridge' ); ?>
								<?php endif; ?>
							</td>
						</tr>
						<tr><th>Discovery</th><td><?php echo esc_html( count( $abilities ) . ' abilities / ' . $tool_count . ' allowed by tool filters' ); ?></td></tr>
					</tbody></table>
				</div>

				<div class="card">
					<?php if ( $uses_dedicated ) : ?>
						<h2><?php esc_html_e( 'Dedicated MCP client configuration', 'mainwp-mcp-bridge' ); ?></h2>
						<p><?php esc_html_e( 'Create a WordPress Application Password for a suitably privileged user, then keep the credentials in environment variables. Use HTTPS outside a local environment.', 'mainwp-mcp-bridge' ); ?></p>
						<textarea id="mmb-config" class="large-text code" rows="13" readonly><?php echo esc_textarea( wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<p><button type="button" class="button" id="mmb-copy"><?php esc_html_e( 'Copy configuration', 'mainwp-mcp-bridge' ); ?></button></p>
					<?php else : ?>
						<h2><?php esc_html_e( 'Use your existing MCP connection', 'mainwp-mcp-bridge' ); ?></h2>
						<p><?php esc_html_e( 'No second client entry is needed. The bridge marks the selected MainWP abilities as MCP-public, so the active Novamira or WordPress MCP Adapter server can discover and execute them through its standard ability tools.', 'mainwp-mcp-bridge' ); ?></p>
						<p><strong><?php esc_html_e( 'Shared-mode safety:', 'mainwp-mcp-bridge' ); ?></strong> <?php esc_html_e( 'Allow/block filters, safe mode, native MainWP confirm/dry_run checks, permissions, and per-user rate limiting are enforced. The dedicated endpoint is required for direct tool names, one-time preview tokens, bridge prompts, and bridge resources.', 'mainwp-mcp-bridge' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'mainwp_mcp_bridge' ); ?>
				<div class="card mmb-settings">
					<h2><?php esc_html_e( 'Policy and discovery', 'mainwp-mcp-bridge' ); ?></h2>
					<table class="form-table" role="presentation"><tbody>
						<?php self::checkbox_row( 'enabled', 'Enable MainWP MCP exposure', (bool) $settings['enabled'] ); ?>
						<tr><th><label for="mmb-exposure-mode"><?php esc_html_e( 'Exposure mode', 'mainwp-mcp-bridge' ); ?></label></th><td><select id="mmb-exposure-mode" name="<?php echo esc_attr( Settings::OPTION ); ?>[exposure_mode]"><option value="existing" <?php selected( $settings['exposure_mode'], Settings::EXPOSURE_EXISTING ); ?>><?php esc_html_e( 'Existing MCP server only', 'mainwp-mcp-bridge' ); ?></option><option value="dedicated" <?php selected( $settings['exposure_mode'], Settings::EXPOSURE_DEDICATED ); ?>><?php esc_html_e( 'Dedicated MainWP server only', 'mainwp-mcp-bridge' ); ?></option><option value="both" <?php selected( $settings['exposure_mode'], Settings::EXPOSURE_BOTH ); ?>><?php esc_html_e( 'Existing and dedicated servers', 'mainwp-mcp-bridge' ); ?></option></select><p class="description"><?php esc_html_e( 'Existing-server mode avoids a second AI-client connection. Dedicated mode provides direct tools, full preview tokens, prompts, and resources.', 'mainwp-mcp-bridge' ); ?></p></td></tr>
						<?php self::checkbox_row( 'safe_mode', 'Safe mode (block destructive execution; allow plain previews on supported MainWP update tools)', (bool) $settings['safe_mode'] ); ?>
						<?php self::checkbox_row( 'require_confirmation', 'Require confirmation for destructive tools', (bool) $settings['require_confirmation'] ); ?>
						<tr><th><label for="mmb-schema">Schema verbosity</label></th><td><select id="mmb-schema" name="<?php echo esc_attr( Settings::OPTION ); ?>[schema_verbosity]"><option value="standard" <?php selected( $settings['schema_verbosity'], 'standard' ); ?>>Standard</option><option value="compact" <?php selected( $settings['schema_verbosity'], 'compact' ); ?>>Compact</option></select></td></tr>
						<?php self::text_row( 'ability_namespaces', 'Ability namespaces', implode( ', ', $settings['ability_namespaces'] ), 'Default: mainwp. The first namespace is primary and is omitted from exposed tool names.' ); ?>
						<?php self::multi_select_row( 'allowed_tools', 'Allowed tools', $tool_options, (array) $settings['allowed_tools'], 'Optional allowlist. Leave every item unselected to allow all discovered tools that are not blocked.' ); ?>
						<?php self::multi_select_row( 'blocked_tools', 'Blocked tools', $tool_options, (array) $settings['blocked_tools'], 'Selected tools are absent from shared-server ability discovery and the dedicated server, and are rejected if invoked.' ); ?>
						<tr><th><label for="mmb-rate">Rate limit</label></th><td><input id="mmb-rate" type="number" min="1" max="600" name="<?php echo esc_attr( Settings::OPTION ); ?>[rate_limit_per_minute]" value="<?php echo esc_attr( (string) $settings['rate_limit_per_minute'] ); ?>"> <span>executions per authenticated user per minute</span></td></tr>
					</tbody></table>
					<?php submit_button(); ?>
				</div>
			</form>
		</div>
		<style>
			.mainwp-mcp-bridge .mmb-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:16px;max-width:1200px}.mainwp-mcp-bridge .card{max-width:none;margin:12px 0;padding:18px}.mainwp-mcp-bridge .mmb-settings{max-width:1200px}.mainwp-mcp-bridge .mmb-ok{color:#008a20;font-weight:600}.mainwp-mcp-bridge .mmb-bad{color:#b32d2e;font-weight:600}.mainwp-mcp-bridge textarea{white-space:pre;overflow:auto}.mainwp-mcp-bridge .mmb-tool-select{width:min(100%,760px);min-height:260px}
		</style>
		<?php if ( $uses_dedicated ) : ?>
			<script>document.getElementById('mmb-copy').addEventListener('click',function(){var field=document.getElementById('mmb-config');navigator.clipboard.writeText(field.value);this.textContent='Copied';});</script>
		<?php endif; ?>
		<?php
	}

	private static function status_row( string $label, bool $ok, string $detail ): void {
		printf( '<tr><th>%s</th><td><span class="%s">%s</span> - %s</td></tr>', esc_html( $label ), $ok ? 'mmb-ok' : 'mmb-bad', $ok ? 'Pass' : 'Needs attention', esc_html( trim( $detail ) ) );
	}

	private static function checkbox_row( string $key, string $label, bool $checked ): void {
		printf( '<tr><th>%s</th><td><label><input type="checkbox" name="%s[%s]" value="1" %s> %s</label></td></tr>', esc_html( $label ), esc_attr( Settings::OPTION ), esc_attr( $key ), checked( $checked, true, false ), esc_html( $label ) );
	}

	private static function text_row( string $key, string $label, string $value, string $description ): void {
		printf( '<tr><th><label for="mmb-%1$s">%2$s</label></th><td><input id="mmb-%1$s" class="large-text" type="text" name="%3$s[%1$s]" value="%4$s"><p class="description">%5$s</p></td></tr>', esc_attr( $key ), esc_html( $label ), esc_attr( Settings::OPTION ), esc_attr( $value ), esc_html( $description ) );
	}

	/**
	 * @param array<string, string> $options Tool name to display label map.
	 * @param array<int, string>    $selected Selected tool names.
	 */
	private static function multi_select_row( string $key, string $label, array $options, array $selected, string $description ): void {
		?>
		<tr>
			<th><label for="mmb-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="mmb-<?php echo esc_attr( $key ); ?>" class="mmb-tool-select" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>][]" multiple size="12">
					<?php foreach ( $options as $name => $option_label ) : ?>
						<option value="<?php echo esc_attr( $name ); ?>" <?php selected( in_array( $name, $selected, true ) ); ?>><?php echo esc_html( $option_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php echo esc_html( $description ); ?> <?php esc_html_e( 'Use Ctrl (Windows/Linux) or Command (macOS) to select multiple tools.', 'mainwp-mcp-bridge' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<int, object>    $abilities Discovered abilities.
	 * @param array<string, mixed> $settings Current settings.
	 * @return array<string, string>
	 */
	private static function tool_options( array $abilities, array $settings ): array {
		$options = array();
		$primary = isset( $settings['ability_namespaces'][0] ) ? (string) $settings['ability_namespaces'][0] : 'mainwp';
		foreach ( $abilities as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) ) {
				continue;
			}
			$name = Tool_Factory::ability_name_to_tool_name( (string) $ability->get_name(), $primary );
			if ( Policy::BLOCKED === Policy::decide( array(), $name, false, $ability->get_name() ) ) {
				continue;
			}
			$label            = method_exists( $ability, 'get_label' ) ? trim( (string) $ability->get_label() ) : '';
			$options[ $name ] = ( '' !== $label ? $label . ' - ' : '' ) . $name;
		}

		$selected = array_merge( (array) ( $settings['allowed_tools'] ?? array() ), (array) ( $settings['blocked_tools'] ?? array() ) );
		foreach ( $selected as $name ) {
			$name = (string) $name;
			if ( '' !== $name && ! isset( $options[ $name ] ) ) {
				$options[ $name ] = $name . ' (currently unavailable)';
			}
		}
		natcasesort( $options );
		return $options;
	}

	private static function exposure_mode_label( string $mode ): string {
		if ( Settings::EXPOSURE_EXISTING === $mode ) {
			return 'Existing MCP server only';
		}
		if ( Settings::EXPOSURE_BOTH === $mode ) {
			return 'Existing and dedicated servers';
		}
		return 'Dedicated MainWP server only';
	}
}
