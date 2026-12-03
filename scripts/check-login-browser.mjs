import assert from 'node:assert/strict';

const origin = process.argv[2] || 'http://127.0.0.1:8010';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map();
const requests = [];
ws.addEventListener('message', event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Network.requestWillBeSent' && /csrf-cookie|api\/login/.test(message.params.request.url)) {
    requests.push({url: message.params.request.url, method: message.params.request.method});
  }
});
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++sequence; pending.set(id, resolve); ws.send(JSON.stringify({id, method, params}));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  assert.ok(!response.result?.exceptionDetails, JSON.stringify(response.result?.exceptionDetails));
  return response.result.result.value;
};
try {
  await call('Network.enable');
  await call('Page.navigate', {url: `${origin}/login`});
  let ready = false;
  for (let i = 0; i < 100; i++) {
    ready = await evaluate('!!document.querySelector("input[type=email]")');
    if (ready) break;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  assert.ok(ready, 'Login form must load');
  await evaluate(`(() => {
    for (const [type, value] of [['email', 'login-probe@example.invalid'], ['password', 'invalid-probe-password']]) {
      const input = document.querySelector('input[type=' + type + ']');
      input.value = value; input.dispatchEvent(new Event('input', {bubbles: true}));
    }
    document.querySelector('form').requestSubmit();
  })()`);
  let message = '';
  for (let i = 0; i < 100; i++) {
    message = await evaluate('document.querySelector("form .bg-red-500\\\\/20")?.innerText || ""');
    if (message) break;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  console.log(JSON.stringify({origin, requests, message}, null, 2));
  assert.ok(requests.some(request => request.url === `${origin}/sanctum/csrf-cookie`), 'CSRF initialization must use the page origin');
  assert.ok(requests.some(request => request.url === `${origin}/api/login`), 'Login must reach the same origin API');
  assert.match(message, /credentials|kredensial|email|kata sandi/i, 'Invalid credentials must reach validation');
} finally {
  ws.close();
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
