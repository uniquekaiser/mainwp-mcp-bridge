import assert from 'node:assert/strict';
import http from 'node:http';
import https from 'node:https';

const endpoint = process.env.MCP_ENDPOINT;
const username = process.env.WP_API_USERNAME;
const password = process.env.WP_API_PASSWORD;
if (!endpoint || !username || !password) throw new Error('MCP_ENDPOINT, WP_API_USERNAME, and WP_API_PASSWORD are required.');

let id = 0;
let session = '';
const authorization = `Basic ${Buffer.from(`${username}:${password}`).toString('base64')}`;

function post(body, authenticated = true, extraHeaders = {}) {
  const target = new URL(endpoint);
  const transport = target.protocol === 'https:' ? https : http;
  const payload = JSON.stringify(body);

  return new Promise((resolve, reject) => {
    const request = transport.request(target, {
      method: 'POST',
      agent: false,
      headers: {
        Accept: 'application/json, text/event-stream',
        'Content-Type': 'application/json',
        'Content-Length': Buffer.byteLength(payload),
        Connection: 'close',
        ...(authenticated ? { Authorization: authorization } : {}),
        ...extraHeaders,
      },
    }, response => {
      const chunks = [];
      response.on('data', chunk => chunks.push(chunk));
      response.on('end', () => resolve({
        status: response.statusCode ?? 0,
        ok: (response.statusCode ?? 0) >= 200 && (response.statusCode ?? 0) < 300,
        headers: response.headers,
        text: Buffer.concat(chunks).toString('utf8'),
      }));
    });
    request.on('error', reject);
    request.end(payload);
  });
}

async function rpc(method, params = {}) {
  const response = await post(
    { jsonrpc: '2.0', id: ++id, method, params },
    true,
    session ? { 'Mcp-Session-Id': session } : {},
  );
  const sessionHeader = response.headers['mcp-session-id'];
  session ||= Array.isArray(sessionHeader) ? sessionHeader[0] : (sessionHeader ?? '');
  const text = response.text;
  assert.ok(response.ok, `${method} returned HTTP ${response.status}: ${text}`);
  const payload = text.startsWith('event:')
    ? JSON.parse(text.split('\n').find(line => line.startsWith('data:'))?.slice(5) ?? '{}')
    : JSON.parse(text);
  assert.ok(!payload.error, `${method} failed: ${JSON.stringify(payload.error)}`);
  return payload.result;
}

const initialize = await rpc('initialize', {
  protocolVersion: '2025-11-25',
  capabilities: {},
  clientInfo: { name: 'mainwp-mcp-bridge-smoke', version: '0.1.0' },
});
assert.equal(initialize.serverInfo.name, 'MainWP MCP Bridge');

const tools = await rpc('tools/list');
assert.ok(tools.tools.length >= 62, `Expected at least 62 MainWP tools, received ${tools.tools.length}`);
assert.ok(tools.tools.some(tool => tool.name === 'list_sites_v1'));
assert.ok(tools.tools.some(tool => tool.name === 'delete_site_v1' && tool.annotations?.destructiveHint === true));
const serializedSchemas = JSON.stringify(tools.tools.map(tool => tool.inputSchema));
assert.ok(!serializedSchemas.includes('sanitize_callback'), 'MCP schemas must not expose sanitize_callback');
assert.ok(!serializedSchemas.includes('validate_callback'), 'MCP schemas must not expose validate_callback');
assert.ok(!serializedSchemas.includes('arg_options'), 'MCP schemas must not expose arg_options');

const resources = await rpc('resources/list');
assert.deepEqual(resources.resources.map(resource => resource.uri).sort(), ['mainwp://abilities', 'mainwp://categories', 'mainwp://help', 'mainwp://status']);
const status = await rpc('resources/read', { uri: 'mainwp://status' });
assert.equal(status.contents[0].mimeType, 'application/json');
const descriptions = await rpc('resources/read', { uri: 'mainwp://abilities' });
const inventory = JSON.parse(descriptions.contents[0].text);
assert.deepEqual(inventory.map(item => item.tool_name).sort(), tools.tools.map(tool => tool.name).sort());
for (const item of inventory) {
  assert.doesNotMatch(JSON.stringify([item.input_schema, item.output_schema]), /"(sanitize_callback|validate_callback|arg_options)"\s*:/);
}

const prompts = await rpc('prompts/list');
assert.equal(prompts.prompts.length, 8);
const prompt = await rpc('prompts/get', { name: 'maintenance-check', arguments: {} });
assert.ok(prompt.messages[0].content.text.includes('maintenance'));

const listSites = await rpc('tools/call', { name: 'list_sites_v1', arguments: {} });
assert.equal(listSites.isError ?? false, false);

// Opt in only on a disposable 6.5+ Dashboard configured in safe mode.
if (process.env.MCP_TEST_UPDATE_PREVIEW === '1') {
  assert.equal(JSON.parse(status.contents[0].text).safe_mode, true);
  const payload = result => result.structuredContent ?? JSON.parse(result.content[0].text);
  const preview = payload(await rpc('tools/call', { name: 'run_updates_v1', arguments: { dry_run: true } }));
  assert.equal(preview.dry_run, true);
  assert.ok(Array.isArray(preview.would_affect?.sites));
  assert.equal(preview.count, preview.would_affect.summary.item_count);
  const blocked = payload(await rpc('tools/call', { name: 'run_updates_v1', arguments: {} }));
  assert.equal(blocked.error, 'SAFE_MODE_BLOCKED');
}

const anonymous = await post({ jsonrpc: '2.0', id: 999, method: 'tools/list', params: {} }, false);
assert.ok([401, 403].includes(anonymous.status), `Anonymous request unexpectedly returned ${anonymous.status}`);

console.log(JSON.stringify({ protocol: initialize.protocolVersion, tools: tools.tools.length, resources: resources.resources.length, prompts: prompts.prompts.length, safe_read: 'list_sites_v1', anonymous_status: anonymous.status }, null, 2));
