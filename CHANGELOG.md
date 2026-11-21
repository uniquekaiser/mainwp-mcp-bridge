# Changelog

All notable changes to MainWP MCP Bridge are documented here.

## [0.5.0] - 2026-11-21

- [NEW] Preview the six supported MainWP update operations in safe mode without making changes to child sites.
- [SECURITY] Require a new preview if the approved update scope changes. Explicitly supplying an unchanged Dashboard default no longer invalidates approval.
- [SECURITY] Keep delegated child-site writes that require separate Dashboard approval out of bridge discovery, help and execution.
- [FIX] Preserve nested validation rules and valid UTF-8 in compact tool descriptions, and remove server-only schema fields from published resources.
- [IMPROVE] Guide update planning around ignored updates and backup holds. Clarify when to use MainWP’s own connection and when to publish abilities through Novamira.
- [DEV] Check the generated PHP contract for drift and report which upstream behavior files need review.

## [0.4.2] - 2026-09-02

- [FIX] Restore dependency health and dedicated endpoint registration with Novamira 1.11.6+ and its scoped bundled MCP Adapter 0.6.1 runtime.
- [SECURITY] Attach allow/block, safe-mode, confirmation, permission, and rate-limit enforcement to both standalone and Novamira shared-server execution hooks.
- [COMPAT] Build dedicated tools, resources, prompts, and transport classes from the selected adapter provider without bundling, aliasing, or forking adapter code.
- [DEV] Add provider-matrix regression coverage for standalone, Novamira-scoped, and combined installations.

## [0.4.1] - 2026-08-27

- [COMPAT] Verify WordPress 7.1 compatibility and use its client-safe JSON Schema preparation API for dedicated MCP tool declarations while retaining WordPress 6.9 and 7.0 support.
- [FIX] Keep Git/source development checkouts out of the automatic Dashboard update path; packaged release installations continue to receive updates normally.
- [DEV] Add an explicit WordPress 7.1 integration target and refresh the reviewed compatibility fixtures without changing the bridge's local execution or credential model.

## [0.4.0] - 2026-08-06

- [IMPROVE] Allow Dashboard add-ons to append validated ability namespaces at runtime for dedicated and shared-server exposure.
- [IMPROVE] Clarify that this is an unofficial community project and route feedback, bugs, and support requests to GitHub Issues.
- [SECURITY] Require destructive-tool guidance to treat the original operation request as distinct from explicit approval after the user sees the preview or operation description.
- [DEV] Add reviewed critical-contract acceptance and twice-weekly Monday/Friday checks for compatible upstream changes.

## [0.3.0] - 2026-08-04

- [NEW] Add existing-server, dedicated-server, and combined exposure modes.
- [NEW] Publish policy-selected MainWP abilities through an active Novamira or WordPress MCP Adapter connection without requiring a second client configuration.
- [IMPROVE] Replace typed allow/block lists with discovered-tool multi-select controls.
- [SECURITY] Enforce allow/block policy, safe mode, native MainWP confirmation controls, permissions, and per-user rate limits on shared-server execution.
- [DEV] Extend disposable integration coverage across existing-only, dedicated-only, and combined exposure modes, and keep published updater verification reusable.

## [0.2.0] - 2026-08-04

- [NEW] Add native WordPress Dashboard update discovery and installation from public GitHub Releases.
- [SECURITY] Require the exact versioned distribution asset and refuse fallback to generated source archives.
- [COMPAT] Make 0.2.0 the one-time manual updater bootstrap for existing 0.1.0 installations.
- [DEV] Verify every published release through live updater metadata, WordPress update discovery, and an actual disposable-site upgrade.

## [0.1.0] - 2026-08-03

- [NEW] Expose live MainWP Dashboard Abilities as 62 directly callable MCP tools on a dedicated endpoint.
- [NEW] Add eight guided maintenance prompts, four help/status resources, and a dependency health screen.
- [SECURITY] Require fail-closed destructive classification, safe mode, policy filtering, rate limiting, and one-time confirmation tokens.
- [DEV] Add contract drift detection, automated compatibility checks, test workflows, and portable release packaging.

[0.5.0]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.5.0
[0.4.2]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.4.2
[0.4.1]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.4.1
[0.4.0]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.4.0
[0.3.0]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.3.0
[0.2.0]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.2.0
[0.1.0]: https://github.com/uniquekaiser/mainwp-mcp-bridge/releases/tag/v0.1.0
