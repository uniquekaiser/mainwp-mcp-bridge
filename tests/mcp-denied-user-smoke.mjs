import assert from 'node:assert/strict';

const endpoint = process.env.MCP_ENDPOINT;
const username = process.env.WP_API_USERNAME;
const password = process.env.WP_API_PASSWORD;
if (!endpoint || !username || !password) throw new Error('MCP_ENDPOINT, WP_API_USERNAME, and WP_API_PASSWORD are required.');

let id = 0;
let session = '';
const authorization = `Basic ${Buffer.from(`${username}:${password}`).toString('base64')}`;

async function rpc(method, params = {}) {
  const response = await fetch(endpoint, {
    method: 'POST',
    headers: {
      Authorization: authorization,
      Accept: 'application/json, text/event-stream',
      'Content-Type': 'application/json',
      ...(session ? { 'Mcp-Session-Id': session } : {}),
    },
    body: JSON.stringify({ jsonrpc: '2.0', id: ++id, method, params }),
  });
  session ||= response.headers.get('Mcp-Session-Id') ?? '';
  const text = await response.text();
  assert.ok(response.ok, `${method} returned HTTP ${response.status}: ${text}`);
  return text.startsWith('event:')
    ? JSON.parse(text.split('\n').find(line => line.startsWith('data:'))?.slice(5) ?? '{}')
    : JSON.parse(text);
}

const initialized = await rpc('initialize', {
  protocolVersion: '2025-11-25',
  capabilities: {},
  clientInfo: { name: 'mainwp-mcp-bridge-denied-user-smoke', version: '0.1.0' },
});
assert.ok(!initialized.error, `Subscriber could not authenticate: ${JSON.stringify(initialized.error)}`);

const call = await rpc('tools/call', { name: 'list_sites_v1', arguments: {} });
const denied = Boolean(call.error) || call.result?.isError === true;
assert.equal(denied, true, `Subscriber unexpectedly executed list_sites_v1: ${JSON.stringify(call)}`);

console.log(JSON.stringify({ authenticated_subscriber: true, mainwp_permission_denied: true }, null, 2));
