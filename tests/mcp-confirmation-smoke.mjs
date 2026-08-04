import assert from 'node:assert/strict';

const endpoint = process.env.MCP_ENDPOINT;
const username = process.env.WP_API_USERNAME;
const password = process.env.WP_API_PASSWORD;
const tagName = process.env.MCP_TEST_TAG;
if (!endpoint || !username || !password || !tagName) {
  throw new Error('MCP_ENDPOINT, WP_API_USERNAME, WP_API_PASSWORD, and MCP_TEST_TAG are required.');
}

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
  const envelope = text.startsWith('event:')
    ? JSON.parse(text.split('\n').find(line => line.startsWith('data:'))?.slice(5) ?? '{}')
    : JSON.parse(text);
  assert.ok(!envelope.error, `${method} failed: ${JSON.stringify(envelope.error)}`);
  return envelope.result;
}

function toolPayload(result) {
  if (result.structuredContent && typeof result.structuredContent === 'object') return result.structuredContent;
  for (const content of result.content ?? []) {
    if (content.type !== 'text') continue;
    try {
      return JSON.parse(content.text);
    } catch {
      // Keep looking for the adapter's JSON result block.
    }
  }
  throw new Error(`Tool did not return a JSON payload: ${JSON.stringify(result)}`);
}

await rpc('initialize', {
  protocolVersion: '2025-11-25',
  capabilities: {},
  clientInfo: { name: 'mainwp-mcp-bridge-confirmation-smoke', version: '0.1.0' },
});

const added = toolPayload(await rpc('tools/call', {
  name: 'add_tag_v1',
  arguments: { name: tagName, color: '#3498DB' },
}));
assert.ok(Number.isInteger(added.id) && added.id > 0, `Temporary tag was not created: ${JSON.stringify(added)}`);

const preview = toolPayload(await rpc('tools/call', {
  name: 'delete_tag_v1',
  arguments: { tag_id: added.id, confirm: true },
}));
assert.equal(preview.status, 'CONFIRMATION_REQUIRED');
assert.equal(typeof preview.confirmation_token, 'string');
assert.ok(preview.confirmation_token.length > 10);

const deleted = toolPayload(await rpc('tools/call', {
  name: 'delete_tag_v1',
  arguments: {
    tag_id: added.id,
    user_confirmed: true,
    confirmation_token: preview.confirmation_token,
  },
}));
assert.ok(deleted.deleted === true || deleted.id === added.id || deleted.success === true, `Temporary tag was not deleted: ${JSON.stringify(deleted)}`);

const replay = toolPayload(await rpc('tools/call', {
  name: 'delete_tag_v1',
  arguments: {
    tag_id: added.id,
    user_confirmed: true,
    confirmation_token: preview.confirmation_token,
  },
}));
assert.equal(replay.error, 'PREVIEW_REQUIRED');

const remaining = toolPayload(await rpc('tools/call', {
  name: 'list_tags_v1',
  arguments: { search: tagName, per_page: 100 },
}));
assert.equal(remaining.total, 0, `Temporary tag still exists: ${JSON.stringify(remaining)}`);

console.log(JSON.stringify({
  created_temporary_tag: true,
  preview: preview.status,
  confirmed_delete: true,
  replay: replay.error,
  cleanup_verified: true,
}, null, 2));
