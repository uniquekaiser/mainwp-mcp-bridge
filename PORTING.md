# AI-agent upstream porting guide

This workflow updates the parity contract without attempting arbitrary TypeScript-to-PHP translation.

## 1. Generate the port report

Use a release ZIP, extracted checkout, or tag:

```text
node tools/sync-upstream.mjs <source> --write
```

The synchronizer is a static parser. It does not import the package, run its scripts, or execute TypeScript. It writes `upstream/port-report.json` before deciding whether the generated contract may change.

## 2. Interpret compatibility

`compatibility.status: compatible` means critical execution behavior is unchanged. Version, Ability fixtures, settings defaults, prompt/resource definitions, and their fingerprints can be regenerated as data-only contract evidence. Review the draft PR and run the full suite.

`compatibility.status: incompatible` means at least one critical source fingerprint changed in naming, policy, tool schemas, confirmation handling, execution/no-op behavior, or session helpers. The synchronizer exits with code 2 and does not overwrite the committed contract. CI uploads the report and stops. Scheduled automation never accepts critical changes.

Do not bypass this failure by replacing fingerprints manually.

## 3. Critical-change procedure

Read `compatibility.changed_symbols` and `required_php_parity_tests` in the report. Then:

1. Inspect only the changed upstream exports and their tests.
2. Describe the semantic change in the PR before editing PHP.
3. Update the smallest corresponding bridge boundary:
   - naming: `Tool_Factory::ability_name_to_tool_name()`;
   - policy/classification: `Policy`;
   - schema/annotations/descriptions: `Tool_Factory`;
   - preview/token workflow: `Confirmation_Store`, `Tool_Factory::confirmation_flow()`, and `Responses`;
   - no-op behavior: `Tool_Factory::normalize_noop()`.
4. Add a PHP parity test for every item listed in `required_php_parity_tests`.
5. After implementing and testing parity, intentionally accept the reviewed fingerprint with `node tools/sync-upstream.mjs <source> --write --accept-critical`. This explicit flag records the acceptance in the port report and regenerates the contract; it is invalid in check mode.

If the change cannot be represented safely through live WordPress Abilities, stop and request architecture review. Do not copy MainWP business logic or vendor MCP Adapter source into this plugin.

### MainWP MCP 1.3.0 review

The 1.3.0 upstream change adds interactive first-run credential setup and degraded remote-connection recovery to the standalone Node server. Those connection concerns do not apply to this bridge because MainWP Ability discovery and execution are local and in-process, and remote clients authenticate to WordPress itself. The reviewed naming and policy changes only reserve the Node setup-tool names and widen TypeScript policy input types; they do not change the bridge's MainWP tool mapping, safety precedence, confirmation protocol, or no-op contract. The 1.3.0 fingerprint is therefore accepted as an intentional, tested contract baseline without porting Node credential storage or setup tools into WordPress.

### Dashboard 6.5 / MCP v1.6.0 review (November 21, 2026)

Dashboard 6.5 and the published [Node MCP v1.6.0](https://github.com/mainwp/mainwp-mcp/releases/tag/v1.6.0) are separate baselines. The released Node fixture has 83 entries, 81 in `mainwp/`; a clean Dashboard 6.5 installation registered 112 in that namespace. Optional extensions can change that number. Never use the fixture as a runtime allowlist.

The bridge now covers the six core update previews, top-level declared defaults for binding those previews, scope-change invalidation, and shared-server refusal of an unconfirmable destructive operation. It intentionally rejects mixed preview/confirmation controls in safe mode. Native Dashboard OAuth and approval settings are separate from both adapter modes.

The accepted Node parity baseline remains 1.3.0. The candidate report for v1.6.0 is **not** an acceptance: extension-specific pinned confirmation channels, upstream preview-token forwarding, write-only input/result redaction and delegated agent operations require a separate review before declaring parity. Do not route a privileged delegated operation around bridge confirmation. Native Dashboard 6.5 update handlers do not require upstream preview tokens. The 664 upstream tests cited in the old manifest are historical v1.1.0 evidence, not a test run for this candidate.

Local integration coverage: WordPress 7.1.3 / Dashboard 6.5 with standalone MCP Adapter 0.7.2 and, separately, Novamira 1.12.9's bundled adapter 0.6.1. The minimum stack was WordPress 6.9 / Dashboard 6.0 / MCP Adapter 0.5.0. Tests used disposable installations with no managed child sites; they verify bridge behavior, not updates to a real child.

## 4. Required verification

- PHP syntax on PHP 7.4+.
- PHPUnit policy, naming, settings, confirmation, rate-limit, and dependency matrix tests.
- Contract test: 64 fixture Abilities and 62 default MainWP tools for the synchronized upstream baseline.
- PHPCS and PHPStan.
- Disposable WordPress/MainWP/MCP Adapter REST integration.
- Novamira-provider integration separately.
- Application Password JSON-RPC initialization, tools list, safe read, denied user, preview/confirmation, resources, and prompts.
- Distribution inspection proving no `node_modules`, upstream archives, tests, tools, or CI files are shipped.

## 5. Security rules for agents

- Never put Application Passwords in reports, commits, CLI arguments, or workflow logs.
- Never infer user approval or set `user_confirmed:true` on the user's behalf.
- Keep safe-mode precedence above confirmation.
- Treat missing or malformed destructive annotations as destructive.
- Preserve blocked-tool redaction across discovery, documentation, and execution.
- Use a disposable MainWP Dashboard for destructive integration coverage.
