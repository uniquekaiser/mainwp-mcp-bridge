=== MainWP MCP Bridge ===
Contributors: synergetic
Tags: mainwp, mcp, ai, automation, abilities-api
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Give AI agents and automation workflows policy-controlled MainWP access through an existing MCP connection, a dedicated server, or both.

== Description ==

MainWP MCP Bridge is an unofficial community project. It is not an official WordPress, Novamira, or MainWP product, and it is not maintained or supported by the WordPress, Novamira, or MainWP development teams. Report feedback, bugs, and support requests through the GitHub repository: https://github.com/uniquekaiser/mainwp-mcp-bridge/issues

MainWP MCP Bridge can publish MainWP abilities through an already-configured Novamira or WordPress MCP Adapter server, register its dedicated `/wp-json/mcp/mainwp` endpoint, or do both.

Dedicated mode turns MainWP's live WordPress Abilities into first-class MCP tools; existing-server mode publishes them through the adapter's generic discovery-and-execution interface. MainWP remains responsible for site-management operations, while the bridge supplies exposure and policy controls.

Existing-server mode avoids a second AI-client MCP configuration. Dedicated mode adds direct tool names, cross-request confirmation tokens, eight workflow prompts, and four static resources. Both modes include dynamic MainWP Ability discovery, fail-closed policy, safe mode, underlying permissions, and per-user rate limiting.

MainWP Dashboard 6.5 also includes its own remote MCP server. You do not need the bridge solely to use MainWP's native OAuth connection. Use this plugin for an existing WordPress MCP Adapter or Novamira connection, or for the dedicated bridge workflow. MainWP's native access and approval settings apply only to its own server.

Allowed and blocked tools are populated from live discovery and shown as multi-select controls instead of free-form text fields.

Version 0.2.0 adds WordPress Dashboard updates backed by exact, versioned assets from public GitHub Releases. Existing 0.1.0 installations need one manual update to 0.2.0; later releases can be installed from the Plugins screen.

Remote clients authenticate with WordPress Application Passwords over HTTPS. The plugin stores no remote credentials.

== Installation ==

1. Install MainWP Dashboard 6.0+.
2. Install MCP Adapter 0.5+ directly or activate a compatible Novamira version.
3. Install and activate MainWP MCP Bridge.
4. Open Settings > MainWP MCP Bridge and verify dependency status.
5. Choose existing-server, dedicated-server, or combined exposure. Existing-server mode uses your current client connection; dedicated mode provides a copyable Application Password configuration.

== Frequently Asked Questions ==

= Is this an official WordPress, Novamira, or MainWP plugin? =

No. This is an independently maintained community project. The WordPress, Novamira, and MainWP development teams do not maintain or support it. Please report feedback and issues through https://github.com/uniquekaiser/mainwp-mcp-bridge/issues

= Does this replace or modify Novamira? =

No. Novamira or WordPress MCP Adapter supplies the transport and authentication layer. This plugin can publish MainWP abilities through that existing server and optionally add a dedicated MainWP endpoint.

= Do I need a second MCP connection in my AI client? =

No. Select Existing MCP server only. MainWP abilities will be discoverable through the current provider connection and `/wp-json/mcp/mainwp` will not be registered.

= Does the plugin bundle MCP Adapter? =

No. It uses the active compatible provider at runtime.

= Why are resource templates absent? =

MCP Adapter 0.5 does not expose them. Use `get_site_v1` and `mainwp://help`.

= How do plugin updates work? =

Version 0.2.0 and later check public GitHub Releases through WordPress's normal update system. Only the versioned MainWP MCP Bridge distribution ZIP is accepted. No GitHub token is required or stored.

== Changelog ==

= 0.5.0 =
* [NEW] Preview the six supported MainWP update operations in safe mode without making changes to child sites.
* [SECURITY] Require a new preview if the approved update scope changes. Explicitly supplying an unchanged Dashboard default no longer invalidates approval.
* [SECURITY] Keep delegated child-site writes that require separate Dashboard approval out of bridge discovery, help and execution.
* [FIX] Preserve nested validation rules and valid UTF-8 in compact tool descriptions, and remove server-only schema fields from published resources.
* [IMPROVE] Guide update planning around ignored updates and backup holds. Clarify when to use MainWP’s own connection and when to publish abilities through Novamira.
* [DEV] Check the generated PHP contract for drift and report which upstream behavior files need review.

= 0.4.2 =
* [FIX] Restore dependency health and dedicated endpoint registration with Novamira 1.11.6+ and its scoped bundled MCP Adapter 0.6.1 runtime.
* [SECURITY] Apply shared-server policy controls through both standalone and Novamira Adapter execution hooks.
* [COMPAT] Build dedicated MCP components from the selected provider without bundling or forking adapter code.
* [DEV] Add regression coverage for standalone, Novamira-scoped, and combined provider installations.

= 0.4.1 =
* [COMPAT] Verify WordPress 7.1 compatibility and prepare live Ability schemas with the new client-safe JSON Schema API before publishing dedicated MCP tools.
* [FIX] Keep Git/source development checkouts out of the automatic Dashboard update path; packaged release installations continue to receive updates normally.
* [DEV] Add an explicit WordPress 7.1 integration target and refresh the reviewed compatibility fixtures without changing the bridge's local execution or credential model.

= 0.4.0 =
* [IMPROVE] Let Dashboard add-ons append validated ability namespaces at runtime for dedicated and shared-server exposure.
* [IMPROVE] Clarify that this is an unofficial community project and route feedback, bugs, and support requests to GitHub Issues.
* [SECURITY] Require destructive-tool guidance to treat the original operation request as distinct from explicit approval after the user sees the preview or operation description.
* [DEV] Add reviewed critical-contract acceptance and twice-weekly Monday/Friday checks for compatible upstream changes.

= 0.3.0 =
* [NEW] Add existing-server, dedicated-server, and combined exposure modes.
* [NEW] Let the active Novamira or WordPress MCP Adapter connection discover policy-selected MainWP abilities without a second client configuration.
* [IMPROVE] Replace typed allow/block lists with live discovered-tool multi-select controls.
* [SECURITY] Enforce allow/block policy, safe mode, native MainWP confirmation controls, permissions, and per-user rate limits in shared mode.
* [DEV] Extend disposable integration coverage across existing-only, dedicated-only, and combined exposure modes, and keep published updater verification reusable.

= 0.2.0 =
* [NEW] Add native WordPress Dashboard update discovery and installation from public GitHub Releases.
* [SECURITY] Require the exact versioned distribution asset and refuse fallback to generated source archives.
* [COMPAT] Make 0.2.0 the one-time manual updater bootstrap for existing 0.1.0 installations.
* [DEV] Verify every published release through live updater metadata, WordPress update discovery, and an actual disposable-site upgrade.

= 0.1.0 =
* [NEW] Expose live MainWP Dashboard Abilities as 62 directly callable MCP tools on a dedicated endpoint.
* [NEW] Add eight guided maintenance prompts, four help/status resources, and a dependency health screen.
* [SECURITY] Require fail-closed destructive classification, safe mode, policy filtering, rate limiting, and one-time confirmation tokens.
* [DEV] Add contract drift detection, automated compatibility checks, test workflows, and portable release packaging.
