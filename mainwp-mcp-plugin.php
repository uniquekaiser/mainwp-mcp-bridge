<?php
/**
 * Plugin Name: MainWP MCP Bridge
 * Plugin URI:  https://github.com/uniquekaiser/mainwp-mcp-bridge
 * Description: Gives AI agents a dedicated, policy-controlled MCP interface for MainWP Dashboard.
 * Version:     0.2.0
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * Requires Plugins: mainwp
 * Author:      Synergetic
 * Author URI:  https://github.com/uniquekaiser
 * Update URI:  https://github.com/uniquekaiser/mainwp-mcp-bridge
 * License:     GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: mainwp-mcp-bridge
 *
 * @package MainWPMCPBridge
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAINWP_MCP_BRIDGE_VERSION', '0.2.0' );
define( 'MAINWP_MCP_BRIDGE_FILE', __FILE__ );
define( 'MAINWP_MCP_BRIDGE_DIR', plugin_dir_path( __FILE__ ) );

require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-settings.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-github-updater.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-dependencies.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-policy.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-rate-limiter.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-confirmation-store.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-responses.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-tool-factory.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-prompts.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-resources.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-admin.php';
require_once MAINWP_MCP_BRIDGE_DIR . 'includes/class-plugin.php';

register_activation_hook(
	__FILE__,
	static function (): void {
		add_option( \MainWP\MCP\Bridge\Settings::OPTION, \MainWP\MCP\Bridge\Settings::defaults() );
	}
);

add_action( 'plugins_loaded', array( \MainWP\MCP\Bridge\GitHub_Updater::class, 'init' ), 20 );

add_action(
	'plugins_loaded',
	static function (): void {
		\MainWP\MCP\Bridge\Plugin::instance()->boot();
	},
	99
);
