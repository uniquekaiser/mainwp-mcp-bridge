#!/usr/bin/env node
/**
 * Static upstream contract synchronizer. It deliberately never imports or
 * executes MainWP MCP source code.
 */

import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice(2);
const mode = args.includes('--write') ? 'write' : 'check';
const acceptCritical = args.includes('--accept-critical');
const positional = args.filter(value => !value.startsWith('--'));
if (positional.length !== 1 || (acceptCritical && mode !== 'write')) {
  console.error('Usage: node tools/sync-upstream.mjs <zip|directory|github-tag> [--check|--write [--accept-critical]]');
  process.exit(64);
}

const projectRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'mainwp-mcp-bridge-sync-'));

const sha256 = data => crypto.createHash('sha256').update(data).digest('hex').toUpperCase();
const readText = file => fs.readFileSync(file, 'utf8');
const stable = value => {
  if (Array.isArray(value)) return value.map(stable);
  if (value && typeof value === 'object') {
    return Object.fromEntries(Object.keys(value).sort().map(key => [key, stable(value[key])]));
  }
  return value;
};
const fingerprint = value => sha256(JSON.stringify(stable(value)));

function extractZip(zipPath, destination) {
  fs.mkdirSync(destination, { recursive: true });
  if (process.platform === 'win32') {
    const q = value => `'${value.replaceAll("'", "''")}'`;
    execFileSync('powershell.exe', ['-NoProfile', '-Command', `Expand-Archive -LiteralPath ${q(zipPath)} -DestinationPath ${q(destination)} -Force`], { stdio: 'inherit' });
    return;
  }
  try {
    execFileSync('unzip', ['-q', zipPath, '-d', destination], { stdio: 'inherit' });
  } catch {
    execFileSync('tar', ['-xf', zipPath, '-C', destination], { stdio: 'inherit' });
  }
}

async function resolveSource(input) {
  const local = path.resolve(input);
  if (fs.existsSync(local) && fs.statSync(local).isDirectory()) {
    return { directory: local, provenance: { kind: 'directory', input: path.basename(local) } };
  }
  if (fs.existsSync(local) && fs.statSync(local).isFile()) {
    const bytes = fs.readFileSync(local);
    const destination = path.join(tempRoot, 'extracted');
    extractZip(local, destination);
    return { directory: destination, provenance: { kind: 'zip', input: path.basename(local), zip_sha256: sha256(bytes) } };
  }
  if (!/^v?\d+\.\d+\.\d+(?:[-+].+)?$/.test(input)) {
    throw new Error(`Source does not exist and is not a recognizable GitHub tag: ${input}`);
  }
  const url = `https://github.com/mainwp/mainwp-mcp/archive/refs/tags/${encodeURIComponent(input)}.zip`;
  const response = await fetch(url, { headers: { 'User-Agent': 'mainwp-mcp-bridge-sync' } });
  if (!response.ok) throw new Error(`GitHub tag download failed (${response.status}): ${url}`);
  const bytes = Buffer.from(await response.arrayBuffer());
  const zipPath = path.join(tempRoot, `${input}.zip`);
  fs.writeFileSync(zipPath, bytes);
  const destination = path.join(tempRoot, 'extracted');
  extractZip(zipPath, destination);
  return { directory: destination, provenance: { kind: 'github-tag', input, repository: 'mainwp/mainwp-mcp', zip_sha256: sha256(bytes) } };
}

function findPackageRoot(root, depth = 0) {
  if (depth > 4) return null;
  const packageFile = path.join(root, 'package.json');
  if (fs.existsSync(packageFile)) {
    const pkg = JSON.parse(readText(packageFile));
    if (pkg.name === '@mainwp/mcp') return root;
  }
  for (const entry of fs.readdirSync(root, { withFileTypes: true })) {
    if (!entry.isDirectory() || entry.name === 'node_modules' || entry.name === '.git') continue;
    const found = findPackageRoot(path.join(root, entry.name), depth + 1);
    if (found) return found;
  }
  return null;
}

function listFiles(root) {
  const files = [];
  const walk = current => {
    for (const entry of fs.readdirSync(current, { withFileTypes: true })) {
      if (['node_modules', '.git', 'graphify-out', 'dist', 'coverage'].includes(entry.name)) continue;
      const absolute = path.join(current, entry.name);
      if (entry.isDirectory()) walk(absolute);
      else files.push(absolute);
    }
  };
  walk(root);
  return files.sort();
}

function sourceFingerprint(root) {
  const included = listFiles(root).filter(file => {
    const relative = path.relative(root, file).replaceAll('\\', '/');
    return relative.startsWith('src/') && relative.endsWith('.ts') || [
      'package.json',
      'settings.schema.json',
      'tests/evals/fixtures/abilities-full.json',
    ].includes(relative);
  });
  const hash = crypto.createHash('sha256');
  for (const file of included) {
    hash.update(path.relative(root, file).replaceAll('\\', '/'));
    hash.update('\0');
    hash.update(fs.readFileSync(file));
    hash.update('\0');
  }
  return { sha256: hash.digest('hex').toUpperCase(), files: included.length };
}

function settingsDefaults(schema) {
  const defaults = {};
  for (const [name, definition] of Object.entries(schema.properties ?? {})) {
    if (Object.hasOwn(definition, 'default')) defaults[name] = definition.default;
  }
  return defaults;
}

function promptContract(source) {
  const starts = [...source.matchAll(/^  \{\r?\n    name: '([^']+)'/gm)];
  return starts.map((match, index) => {
    const block = source.slice(match.index, starts[index + 1]?.index ?? source.indexOf('\n];', match.index));
    const description = block.match(/\n    description: '([^']+)'/)?.[1] ?? '';
    const argumentNames = [...block.matchAll(/name: '([^']+)'/g)].map(item => item[1]).filter(name => name !== match[1]);
    return { name: match[1], description, arguments: [...new Set(argumentNames)], source_sha256: sha256(block) };
  });
}

function resourceContract(source) {
  return [...new Set([...source.matchAll(/'mainwp:\/\/[^']+'/g)].map(match => match[0].slice(1, -1)))]
    .filter(uri => ['mainwp://abilities', 'mainwp://categories', 'mainwp://status', 'mainwp://help'].includes(uri))
    .sort();
}

function exportedFunctions(source) {
  return [...source.matchAll(/export\s+(?:async\s+)?function\s+([A-Za-z0-9_]+)/g)].map(match => match[1]).sort();
}

function phpExport(value, indent = 0) {
  const pad = '\t'.repeat(indent);
  if (value === null) return 'null';
  if (value === true) return 'true';
  if (value === false) return 'false';
  if (typeof value === 'number') return String(value);
  if (typeof value === 'string') return `'${value.replaceAll('\\', '\\\\').replaceAll("'", "\\'")}'`;
  if (Array.isArray(value)) {
    if (!value.length) return 'array()';
    return `array(\n${value.map(item => `${pad}\t${phpExport(item, indent + 1)},`).join('\n')}\n${pad})`;
  }
  const entries = Object.entries(value);
  if (!entries.length) return 'array()';
  return `array(\n${entries.map(([key, item]) => `${pad}\t${phpExport(key)} => ${phpExport(item, indent + 1)},`).join('\n')}\n${pad})`;
}

function compare(oldContract, nextContract) {
  if (!oldContract) return { status: 'compatible', change_kind: 'initial', changed: ['initial_contract'], required_php_parity_tests: [] };
  const changed = [];
  for (const section of ['upstream', 'settings', 'abilities', 'prompts', 'resources']) {
    if (fingerprint(oldContract[section]) !== fingerprint(nextContract[section])) changed.push(section);
  }
  const criticalChanged = oldContract.behavior?.fingerprint !== nextContract.behavior.fingerprint;
  if (criticalChanged) changed.push('critical_behavior');
  return {
    status: criticalChanged ? 'incompatible' : 'compatible',
    change_kind: criticalChanged ? 'critical_behavior' : changed.length ? 'data_only' : 'no_changes',
    changed,
    changed_files: criticalChanged ? [...new Set([
      ...Object.keys(oldContract.behavior?.files ?? {}),
      ...Object.keys(nextContract.behavior.files),
    ])].sort().filter(name =>
      oldContract.behavior?.files?.[name]?.sha256 !== nextContract.behavior.files[name]?.sha256
    ) : [],
    changed_symbols: criticalChanged ? {
      old: oldContract.behavior?.symbols ?? {},
      next: nextContract.behavior.symbols,
    } : {},
    required_php_parity_tests: criticalChanged ? [
      'Tool name mapping and secondary namespace encoding',
      'Blocked/allowlist, safe-mode, and confirmation precedence',
      'Fail-closed destructive classification and usable boolean detection',
      'Standard/compact tool schemas, annotations, and safety descriptions',
      'Cross-request preview/token/expiry/replay/argument-swap behavior',
      'Idempotent no-op normalization and error codes',
    ] : [],
  };
}

try {
  const input = positional[0];
  const source = await resolveSource(input);
  const root = findPackageRoot(source.directory);
  if (!root) throw new Error('Could not find @mainwp/mcp package.json in the supplied source.');

  const pkg = JSON.parse(readText(path.join(root, 'package.json')));
  const schema = JSON.parse(readText(path.join(root, 'settings.schema.json')));
  const fixturePath = path.join(root, 'tests', 'evals', 'fixtures', 'abilities-full.json');
  if (!fs.existsSync(fixturePath)) throw new Error('Required ability fixture is missing: tests/evals/fixtures/abilities-full.json');
  const abilities = JSON.parse(readText(fixturePath));
  if (!Array.isArray(abilities)) throw new Error('Ability fixture must be an array.');

  const sourceFiles = sourceFingerprint(root);
  const promptsSource = readText(path.join(root, 'src', 'prompts.ts'));
  const resourcesSource = readText(path.join(root, 'src', 'resources.ts'));
  const criticalNames = ['naming.ts', 'policy.ts', 'tool-schema.ts', 'confirmation.ts', 'confirmation-responses.ts', 'tools.ts', 'session.ts'];
  // Introduced after 1.3.0. Changes here can alter what a tool executes or discloses.
  criticalNames.push(...['agent-bridge.ts', 'update-plan.ts', 'write-only.ts'].filter(name => fs.existsSync(path.join(root, 'src', name))));
  const criticalFiles = Object.fromEntries(criticalNames.map(name => {
    const text = readText(path.join(root, 'src', name));
    return [name, { sha256: sha256(text), exports: exportedFunctions(text) }];
  }));
  const namespaceCounts = {};
  for (const ability of abilities) {
    const namespace = String(ability.name ?? '').split('/', 1)[0];
    namespaceCounts[namespace] = (namespaceCounts[namespace] ?? 0) + 1;
  }

  const contract = {
    format_version: 1,
    upstream: {
      package: pkg.name,
      version: pkg.version,
      repository: 'mainwp/mainwp-mcp',
      source_sha256: sourceFiles.sha256,
      source_file_count: sourceFiles.files,
      provenance: source.provenance,
    },
    settings: {
      schema_sha256: sha256(readText(path.join(root, 'settings.schema.json'))),
      defaults: settingsDefaults(schema),
      bridge_defaults: {
        enabled: true,
        exposure_mode: 'dedicated',
        safe_mode: false,
        require_confirmation: true,
        schema_verbosity: 'standard',
        ability_namespaces: ['mainwp'],
        allowed_tools: [],
        blocked_tools: [],
        rate_limit_per_minute: 60,
      },
      intentionally_inapplicable: ['dashboardUrl', 'username', 'appPassword', 'apiToken', 'skipSslVerify', 'allowHttp', 'requestTimeout', 'maxResponseSize', 'maxSessionData', 'retryEnabled', 'maxRetries', 'retryBaseDelay', 'retryMaxDelay', 'responseFormat'],
    },
    abilities: {
      fixture_count: abilities.length,
      namespace_counts: namespaceCounts,
      default_mainwp_count: namespaceCounts.mainwp ?? 0,
      names_sha256: fingerprint(abilities.map(ability => ability.name).sort()),
      schemas_sha256: fingerprint(abilities.map(ability => ({ name: ability.name, input: ability.input_schema ?? null, output: ability.output_schema ?? null }))),
      annotations_sha256: fingerprint(abilities.map(ability => ({ name: ability.name, annotations: ability.meta?.annotations ?? null }))),
      destructive_names: abilities.filter(ability => ability.meta?.annotations?.destructive === true).map(ability => ability.name).sort(),
    },
    prompts: promptContract(promptsSource),
    resources: resourceContract(resourcesSource),
    behavior: {
      files: criticalFiles,
      symbols: Object.fromEntries(Object.entries(criticalFiles).map(([name, data]) => [name, data.exports])),
      fingerprint: fingerprint(criticalFiles),
    },
    reference_tests: { upstream_passing: 664, fixture_total: 64, default_mainwp_tools: 62 },
  };

  const jsonPath = path.join(projectRoot, 'upstream', 'contract.json');
  const phpPath = path.join(projectRoot, 'generated', 'upstream-contract.php');
  const reportPath = path.join(projectRoot, 'upstream', 'port-report.json');
  const oldContract = fs.existsSync(jsonPath) ? JSON.parse(readText(jsonPath)) : null;
  const compatibility = compare(oldContract, contract);
  const report = {
    format_version: 1,
    upstream_version: contract.upstream.version,
    compatibility,
    source: contract.upstream.provenance,
    candidate: {
      source_sha256: contract.upstream.source_sha256,
      fixtures: contract.abilities.fixture_count,
      mainwp_fixtures: contract.abilities.default_mainwp_count,
      schemas_sha256: contract.abilities.schemas_sha256,
      annotations_sha256: contract.abilities.annotations_sha256,
    },
    contract_sha256: fingerprint(contract),
    accepted_critical_behavior: acceptCritical && compatibility.status === 'incompatible',
  };
  const generatedPhp = `<?php\n/** Generated by tools/sync-upstream.mjs. Do not edit manually. */\n\ndeclare( strict_types=1 );\n\nreturn ${phpExport(contract)};\n`;
  const matches = Boolean(oldContract && fingerprint(oldContract) === fingerprint(contract)
    && fs.existsSync(phpPath) && readText(phpPath).replaceAll('\r\n', '\n') === generatedPhp);

  if (mode === 'write') {
    if (matches) {
      console.log(JSON.stringify({ ...report, check: 'clean' }, null, 2));
    } else {
      fs.mkdirSync(path.dirname(reportPath), { recursive: true });
      fs.writeFileSync(reportPath, `${JSON.stringify(report, null, 2)}\n`);
      if (report.compatibility.status === 'incompatible' && !acceptCritical) {
        console.error(JSON.stringify(report, null, 2));
        process.exitCode = 2;
      } else {
        fs.writeFileSync(jsonPath, `${JSON.stringify(contract, null, 2)}\n`);
        fs.writeFileSync(phpPath, generatedPhp);
        console.log(JSON.stringify(report, null, 2));
      }
    }
  } else {
    console.log(JSON.stringify({ ...report, check: matches ? 'clean' : 'drift' }, null, 2));
    if (report.compatibility.status === 'incompatible') process.exitCode = 2;
    else if (!matches) process.exitCode = 1;
  }
} catch (error) {
  console.error(JSON.stringify({ status: 'error', message: error instanceof Error ? error.message : String(error) }, null, 2));
  process.exitCode = 1;
} finally {
  fs.rmSync(tempRoot, { recursive: true, force: true });
}
