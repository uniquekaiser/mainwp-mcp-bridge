=== MainWP MCP Bridge ===
Contributors: synergetic
Tags: mainwp, mcp, ai, automation, abilities-api
Requires at least: 6.9
Tested up to: 7.0.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Give AI agents and automation workflows a direct, policy-controlled MCP interface for MainWP Dashboard.

== Description ==

MainWP MCP Bridge registers `/wp-json/mcp/mainwp` through MCP Adapter 0.5+. The adapter can come from the standalone WordPress MCP Adapter plugin or a compatible Novamira installation.

It turns MainWP's live WordPress Abilities into first-class MCP tools instead of making agents work through a generic discovery-and-execution interface. MainWP remains responsible for site-management operations, while the bridge supplies tool naming, schemas, policy, confirmation, prompts, and resources.

Features include dynamic MainWP Ability discovery, namespace-based tool naming, fail-closed destructive classification, safe mode, allow/block policy, cross-request confirmation tokens, per-user rate limiting, eight workflow prompts, four static resources, and a compact status/configuration page.

Remote clients authenticate with WordPress Application Passwords over HTTPS. The plugin stores no remote credentials.

== Installation ==

1. Install MainWP Dashboard 6.0+.
2. Install MCP Adapter 0.5+ directly or activate a compatible Novamira version.
3. Install and activate MainWP MCP Bridge.
4. Open Settings > MainWP MCP Bridge and verify dependency status.
5. Create an Application Password and use the copyable MCP client configuration.

== Frequently Asked Questions ==

= Does this replace or modify Novamira? =

No. Novamira or WordPress MCP Adapter supplies the transport and authentication layer. This plugin adds a dedicated MainWP server and leaves existing endpoints unchanged.

= Does the plugin bundle MCP Adapter? =

No. It uses the active compatible provider at runtime.

= Why are resource templates absent? =

MCP Adapter 0.5 does not expose them. Use `get_site_v1` and `mainwp://help`.

== Changelog ==

= 0.1.0 =
* [NEW] Expose live MainWP Dashboard Abilities as 62 directly callable MCP tools on a dedicated endpoint.
* [NEW] Add eight guided maintenance prompts, four help/status resources, and a dependency health screen.
* [SECURITY] Require fail-closed destructive classification, safe mode, policy filtering, rate limiting, and one-time confirmation tokens.
* [DEV] Add contract drift detection, automated compatibility checks, test workflows, and portable release packaging.
