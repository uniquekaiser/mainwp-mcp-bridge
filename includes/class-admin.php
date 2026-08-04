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

		$settings     = Settings::get();
		$dependencies = Dependencies::status();
		$abilities    = Tool_Factory::discover( $settings );
		$tool_count   = 0;
		foreach ( $abilities as $ability ) {
			$name = Tool_Factory::ability_name_to_tool_name( (string) $ability->get_name(), (string) $settings['ability_namespaces'][0] );
			if ( Policy::BLOCKED !== Policy::decide( $settings, $name ) ) {
				++$tool_count;
			}
		}
		$endpoint = rest_url( 'mcp/mainwp' );
		$config   = array(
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
			<p><?php esc_html_e( 'A dedicated, local MCP server over the live MainWP Abilities API. No MainWP business logic or MCP Adapter vendor code is copied into this plugin.', 'mainwp-mcp-bridge' ); ?></p>

			<div class="mmb-grid">
				<div class="card">
					<h2><?php esc_html_e( 'Runtime status', 'mainwp-mcp-bridge' ); ?></h2>
					<table class="widefat striped"><tbody>
						<?php self::status_row( 'Overall', ! empty( $dependencies['ready'] ) && ! empty( $settings['enabled'] ), ! empty( $settings['enabled'] ) ? 'Ready when all checks pass' : 'Bridge disabled' ); ?>
						<?php self::status_row( 'MainWP Dashboard', ! empty( $dependencies['mainwp_ok'] ), (string) ( ! empty( $dependencies['mainwp_version'] ) ? $dependencies['mainwp_version'] : 'Not detected' ) ); ?>
						<?php self::status_row( 'Abilities API', ! empty( $dependencies['abilities_ok'] ), ! empty( $dependencies['abilities_ok'] ) ? 'Available' : 'Missing' ); ?>
						<?php self::status_row( 'MCP Adapter', ! empty( $dependencies['adapter_ok'] ), (string) $dependencies['adapter_provider'] . ' ' . (string) $dependencies['adapter_version'] ); ?>
						<?php self::status_row( 'Dashboard updates', GitHub_Updater::is_initialized(), GitHub_Updater::is_initialized() ? 'Connected to public GitHub Releases' : 'Bundled updater unavailable' ); ?>
						<tr><th>Endpoint</th><td><code><?php echo esc_html( $endpoint ); ?></code></td></tr>
						<tr><th>Discovery</th><td><?php echo esc_html( count( $abilities ) . ' abilities / ' . $tool_count . ' exposed tools' ); ?></td></tr>
					</tbody></table>
				</div>

				<div class="card">
					<h2><?php esc_html_e( 'MCP client configuration', 'mainwp-mcp-bridge' ); ?></h2>
					<p><?php esc_html_e( 'Create a WordPress Application Password for a suitably privileged user, then keep the credentials in environment variables. Use HTTPS outside a local environment.', 'mainwp-mcp-bridge' ); ?></p>
					<textarea id="mmb-config" class="large-text code" rows="13" readonly><?php echo esc_textarea( wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
					<p><button type="button" class="button" id="mmb-copy"><?php esc_html_e( 'Copy configuration', 'mainwp-mcp-bridge' ); ?></button></p>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'mainwp_mcp_bridge' ); ?>
				<div class="card mmb-settings">
					<h2><?php esc_html_e( 'Policy and discovery', 'mainwp-mcp-bridge' ); ?></h2>
					<table class="form-table" role="presentation"><tbody>
						<?php self::checkbox_row( 'enabled', 'Enable the dedicated MainWP MCP endpoint', (bool) $settings['enabled'] ); ?>
						<?php self::checkbox_row( 'safe_mode', 'Safe mode (block every destructive tool)', (bool) $settings['safe_mode'] ); ?>
						<?php self::checkbox_row( 'require_confirmation', 'Require two-step confirmation for destructive tools', (bool) $settings['require_confirmation'] ); ?>
						<tr><th><label for="mmb-schema">Schema verbosity</label></th><td><select id="mmb-schema" name="<?php echo esc_attr( Settings::OPTION ); ?>[schema_verbosity]"><option value="standard" <?php selected( $settings['schema_verbosity'], 'standard' ); ?>>Standard</option><option value="compact" <?php selected( $settings['schema_verbosity'], 'compact' ); ?>>Compact</option></select></td></tr>
						<?php self::text_row( 'ability_namespaces', 'Ability namespaces', implode( ', ', $settings['ability_namespaces'] ), 'Default: mainwp. The first namespace is primary and is omitted from exposed tool names.' ); ?>
						<?php self::text_row( 'allowed_tools', 'Allowed tools', implode( ', ', $settings['allowed_tools'] ), 'Optional allowlist of exposed MCP names. Empty allows every discovered tool not blocked.' ); ?>
						<?php self::text_row( 'blocked_tools', 'Blocked tools', implode( ', ', $settings['blocked_tools'] ), 'Blocked tools are absent from discovery, help, resources, and invocation.' ); ?>
						<tr><th><label for="mmb-rate">Rate limit</label></th><td><input id="mmb-rate" type="number" min="1" max="600" name="<?php echo esc_attr( Settings::OPTION ); ?>[rate_limit_per_minute]" value="<?php echo esc_attr( (string) $settings['rate_limit_per_minute'] ); ?>"> <span>executions per authenticated user per minute</span></td></tr>
					</tbody></table>
					<?php submit_button(); ?>
				</div>
			</form>
		</div>
		<style>
			.mainwp-mcp-bridge .mmb-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:16px;max-width:1200px}.mainwp-mcp-bridge .card{max-width:none;margin:12px 0;padding:18px}.mainwp-mcp-bridge .mmb-settings{max-width:1200px}.mainwp-mcp-bridge .mmb-ok{color:#008a20;font-weight:600}.mainwp-mcp-bridge .mmb-bad{color:#b32d2e;font-weight:600}.mainwp-mcp-bridge textarea{white-space:pre;overflow:auto}
		</style>
		<script>document.getElementById('mmb-copy').addEventListener('click',function(){var field=document.getElementById('mmb-config');navigator.clipboard.writeText(field.value);this.textContent='Copied';});</script>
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
}
