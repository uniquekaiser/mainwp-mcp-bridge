import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const contract = JSON.parse(fs.readFileSync(path.join(root, 'upstream', 'contract.json'), 'utf8'));

assert.equal(contract.upstream.package, '@mainwp/mcp');
assert.equal(contract.upstream.version, '1.2.0');
assert.equal(contract.upstream.provenance.zip_sha256, 'C98EB59027C302C19A4BCBC83C52314F64645D8DAB1435F33D0DA7D5A04859A0');
assert.equal(contract.abilities.fixture_count, 64);
assert.equal(contract.abilities.default_mainwp_count, 62);
assert.equal(contract.prompts.length, 8);
assert.deepEqual(contract.resources, ['mainwp://abilities', 'mainwp://categories', 'mainwp://help', 'mainwp://status']);
assert.deepEqual(contract.abilities.destructive_names, [
  'mainwp/delete-client-v1',
  'mainwp/delete-site-plugins-v1',
  'mainwp/delete-site-themes-v1',
  'mainwp/delete-site-v1',
  'mainwp/delete-tag-v1',
]);
assert.equal(contract.reference_tests.upstream_passing, 664);
assert.equal(contract.settings.bridge_defaults.exposure_mode, 'dedicated');
console.log('Contract baseline verified: 64 fixtures, 62 default MainWP tools, 8 prompts, 4 resources.');
