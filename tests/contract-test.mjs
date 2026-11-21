import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const contract = JSON.parse(fs.readFileSync(path.join(root, 'upstream', 'contract.json'), 'utf8'));

assert.equal(contract.upstream.package, '@mainwp/mcp');
assert.match(contract.upstream.version, /^\d+\.\d+\.\d+(?:[-+].+)?$/);
assert.match(contract.upstream.source_sha256, /^[A-F0-9]{64}$/);
assert.equal(contract.abilities.fixture_count, Object.values(contract.abilities.namespace_counts).reduce((sum, count) => sum + count, 0));
assert.equal(contract.abilities.default_mainwp_count, contract.abilities.namespace_counts.mainwp);
if (contract.upstream.version === '1.3.0') {
  assert.equal(contract.upstream.provenance.zip_sha256, 'A953C0CFC88F20116D7EE30EE152E221F4E39AD128B3F3123DA9FC7A70E6495A');
  assert.equal(contract.abilities.fixture_count, 64);
  assert.equal(contract.abilities.default_mainwp_count, 62);
}
assert.equal(contract.prompts.length, 8);
assert.deepEqual(contract.resources, ['mainwp://abilities', 'mainwp://categories', 'mainwp://help', 'mainwp://status']);
for (const protectedAbility of [
  'mainwp/delete-client-v1',
  'mainwp/delete-site-plugins-v1',
  'mainwp/delete-site-themes-v1',
  'mainwp/delete-site-v1',
  'mainwp/delete-tag-v1',
]) assert.ok(contract.abilities.destructive_names.includes(protectedAbility), `Lost destructive annotation for ${protectedAbility}`);
assert.equal(contract.reference_tests.upstream_passing, 664);
assert.equal(contract.settings.bridge_defaults.exposure_mode, 'dedicated');
console.log(`Accepted MCP ${contract.upstream.version}: ${contract.abilities.fixture_count} fixtures, ${contract.abilities.default_mainwp_count} MainWP, ${contract.prompts.length} prompts, ${contract.resources.length} resources.`);
