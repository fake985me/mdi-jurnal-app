import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';

const origin = process.argv[2];
assert.ok(origin, 'Pass the preview origin');
const manifest = JSON.parse(await readFile('public/build/manifest.json', 'utf8'));
const entry = manifest['resources/js/app.js'].file;
const html = await (await fetch(origin)).text();
assert.ok(html.includes(`/build/${entry}`), 'HTML must use this checkout build');
const remote = Buffer.from(await (await fetch(`${origin}/build/${entry}`)).arrayBuffer());
const local = await readFile(`public/build/${entry}`);
assert.equal(createHash('sha256').update(remote).digest('hex'), createHash('sha256').update(local).digest('hex'));
console.log('PASS current checkout build matches preview');
const loginResponse = await fetch(origin + '/login');
assert.equal(loginResponse.headers.get('x-frame-options'), 'DENY');
assert.ok(loginResponse.headers.get('content-security-policy')?.includes("script-src 'self'"));
assert.ok(!loginResponse.headers.has('x-powered-by'));
const csrfResponse = await fetch(origin + '/sanctum/csrf-cookie');
assert.equal(csrfResponse.status, 204);
const cookies = csrfResponse.headers.getSetCookie();
assert.ok(cookies.every(cookie => /;\s*secure(?:;|$)/i.test(cookie)), 'HTTPS cookies must be Secure');
assert.ok(cookies.some(cookie => !cookie.startsWith('XSRF-TOKEN=') && /;\s*httponly(?:;|$)/i.test(cookie)));
const csrfCookie = cookies.find(cookie => cookie.startsWith('XSRF-TOKEN='));
const browserHeaders = {Accept: 'application/json', 'Content-Type': 'application/json',
  Referer: origin + '/login', Origin: origin, Cookie: cookies.map(cookie => cookie.split(';')[0]).join('; ')};
assert.equal((await fetch(origin + '/api/login', {method: 'POST', headers: browserHeaders, body: '{}'})).status, 419);
browserHeaders['X-XSRF-TOKEN'] = decodeURIComponent(csrfCookie.slice('XSRF-TOKEN='.length).split(';')[0]);
for (const path of ['/api/guest/categories', '/api/guest/solutions', '/api/guest/projects', '/api/guest/public-products']) {
  const response = await fetch(origin + path);
  assert.equal(response.status, 200, path);
  await response.json();
  console.log(`PASS ${path}`);
}
for (const path of ['/.env', '/build/manifest.json']) {
  assert.equal((await fetch(origin + path)).status, 403, path);
}
for (const path of ['/api/user', '/api/dashboard/stats', '/api/products', '/api/users']) {
  assert.equal((await fetch(origin + path, {headers: {Accept: 'application/json'}})).status, 401, path);
}
for (const path of ['/login', '/verify-2fa', '/dashboard', '/dashboard/products']) {
  assert.equal((await fetch(origin + path)).status, 200, path);
}
for (const [path, body] of [
  ['/api/login', {email: 'preview-nonexistent-user@example.invalid', password: 'invalid-preview-password'}],
  ['/api/verify-2fa', {challenge: 'x'.repeat(64), code: '000000'}],
]) {
  const response = await fetch(origin + path, {method: 'POST', headers: browserHeaders, body: JSON.stringify(body)});
  assert.equal(response.status, 422, path);
}
console.log('PASS login pages available; unauthenticated API access and invalid login/2FA rejected');
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let id = 0;
const pending = new Map();
const errors = [];
const failed = [];
ws.addEventListener('message', event => {
  const data = JSON.parse(event.data);
  if (data.id) { pending.get(data.id)?.(data); pending.delete(data.id); }
  if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails);
  if (data.method === 'Network.responseReceived' && data.params.response.status >= 400 && !data.params.response.url.endsWith('/favicon.ico') && !(data.params.response.status === 401 && data.params.response.url.endsWith('/api/user'))) failed.push({url: data.params.response.url, status: data.params.response.status});
});
const call = (method, params = {}) => new Promise(resolve => {
  const next = ++id; pending.set(next, resolve); ws.send(JSON.stringify({ id: next, method, params }));
});
try {
  await call('Runtime.enable');
  await call('Network.enable');
  await call('Network.setCacheDisabled', { cacheDisabled: true });
  for (const path of ['/', '/login', '/dashboard', '/dashboard/products']) {
    await call('Page.navigate', { url: origin + path });
    await new Promise(resolve => setTimeout(resolve, 3500));
    const result = await call('Runtime.evaluate', { expression: '({text:document.body.innerText.length,title:document.title})', returnByValue: true });
    assert.ok(result.result.result.value.text > (path === '/' ? 100 : 20), `Rendered content ${path}: ${JSON.stringify(result.result.result.value)}`);
    console.log(`PASS browser ${path}: ${result.result.result.value.text} characters`);
    if (path !== '/') {
      const auth = await call('Runtime.evaluate', {expression: '({path:location.pathname,email:!!document.querySelector("input[type=email]"),password:!!document.querySelector("input[type=password]"),text:document.body.innerText})', returnByValue: true});
      assert.equal(auth.result.result.value.path, '/login');
      assert.ok(auth.result.result.value.email && auth.result.result.value.password);
      assert.ok(!auth.result.result.value.text.includes('/ password'));
    }
  }
  assert.deepEqual(errors, [], 'Browser runtime exceptions');
  const purify = await readFile('node_modules/dompurify/dist/purify.min.js', 'utf8');
  await call('Runtime.evaluate', {expression: purify});
  const sanitizerSource = (await readFile('resources/js/utils/sanitizeHtml.js', 'utf8')).replace(/^import .*;\r?\n/m, '').replace('export function', 'function');
  const sanitizerResult = await call('Runtime.evaluate', {expression: `(()=>{const DOMPurify=window.DOMPurify;${sanitizerSource};const clean=sanitizeHtml('<strong>Allowed</strong><img src=x onerror="alert(1)"><script>alert(1)</script><a href="javascript:alert(1)">link</a><svg onload="alert(1)"></svg>');return {clean,token:localStorage.getItem('auth_token')}})()`, returnByValue: true});
  assert.ok(sanitizerResult.result.result.value.clean.includes('<strong>Allowed</strong>'));
  assert.ok(!/onerror|onload|<script|javascript:|<svg/.test(sanitizerResult.result.result.value.clean));
  assert.equal(sanitizerResult.result.result.value.token, null);
  console.log('PASS sanitizer removes executable content; no bearer token in localStorage');
  for (const request of failed) {
    const path = new URL(request.url).pathname;
    assert.ok(request.status === 404 && path.startsWith('/assets/'), `Failed request: ${JSON.stringify(request)}`);
    await assert.rejects(readFile(`public${path}`), { code: 'ENOENT' });
  }
  if (failed.length) console.log('Existing missing project images:', [...new Set(failed.map(request => new URL(request.url).pathname))]);
  console.log('PASS no runtime exceptions; all remaining missing images are absent in the checkout itself');
} finally {
  ws.close();
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
