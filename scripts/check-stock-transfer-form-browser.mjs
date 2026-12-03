import assert from 'node:assert/strict';

// Intercept all API requests; this check never moves real inventory.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0;
const pending = new Map(), errors = [], submissions = [];
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++sequence; pending.set(id, resolve); ws.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  assert.ok(!response.result.exceptionDetails, JSON.stringify(response.result.exceptionDetails));
  return response.result.result.value;
};
const until = async expression => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${expression}`);
};
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method === 'Runtime.consoleAPICalled' && ['warning', 'error'].includes(message.params.type)) errors.push(message.params);
  if (message.method !== 'Fetch.requestPaused') return;
  const { requestId, request } = message.params;
  const path = new URL(request.url).pathname;
  let body = [];
  if (path === '/api/user') body = { id: 1, role: 'superadmin', name: 'Fixture', email: 'fixture@example.test' };
  if (path === '/api/stock-transfers') {
    if (request.method === 'POST') { submissions.push(JSON.parse(request.postData)); body = { id: 99 }; }
    else body = { data: [], total: 0, current_page: 1 };
  }
  if (path === '/api/stock-transfers/statistics') body = { total_transfers: 0 };
  if (path === '/api/warehouses') body = { data: [{ id: 1, name: 'Source' }, { id: 2, name: 'Destination' }] };
  if (path === '/api/stock') body = { data: [{ product_id: 3, quantity: 10, product: { title: 'Fixture Product', sku: 'FIX-3' } }] };
  await call('Fetch.fulfillRequest', { requestId, responseCode: 200, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
try {
  await call('Runtime.enable');
  await call('Page.enable');
  await call('Fetch.enable', { patterns: [{ urlPattern: `${origin}/api/*` }] });
  await call('Page.addScriptToEvaluateOnNewDocument', { source: "localStorage.setItem('locale','en');window.open=url=>{window.openedUrl=url;};" });
  await call('Page.navigate', { url: origin + '/dashboard/stock-transfers' });
  await until('!!document.querySelector("table tbody")');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.includes('New Transfer')).click()`);
  await until('!!window.openedUrl');
  assert.equal(await evaluate('window.openedUrl'), '/dashboard/stock-transfers?create=1');
  for (const query of ['1', 'true']) {
    await call('Page.navigate', { url: origin + '/dashboard/stock-transfers?create=' + query });
    await until('document.querySelector("form select")?.options.length === 3');
    assert.equal(await evaluate('document.querySelector(".tab-form h3").textContent.trim()'), 'New Stock Transfer');
    assert.equal(await evaluate('getComputedStyle(document.querySelector(".form-page > div")).display'), 'none');
  }
  const setSelect = async (index, value) => evaluate(`(()=>{const e=document.querySelectorAll('form select')[${index}];e.value='${value}';e.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  await setSelect(0, 1);
  await until('document.querySelectorAll("form select")[2].options.length === 2');
  assert.equal(await evaluate('document.querySelectorAll("form select")[1].options.length'), 2);
  await setSelect(1, 2);
  await setSelect(2, 3);
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`location.search === '' && !!document.querySelector('table tbody')`);
  assert.deepEqual(submissions, [{ from_warehouse_id: 1, to_warehouse_id: 2, product_id: 3, quantity: 1, notes: '' }]);
  await call('Page.navigate', { url: origin + '/dashboard/stock-transfers?create=1' });
  await until('!!document.querySelector("form .btn-secondary")');
  await evaluate(`document.querySelector('form .btn-secondary').click()`);
  await until(`location.search === '' && !!document.querySelector('table tbody')`);
  assert.deepEqual(errors, []);
  console.log('PASS StockTransfers: list, create tab URL, both query formats, correct title, warehouse stock, mocked save and cancel return to list; no Vue warnings/errors. No real inventory changes.');
} finally {
  const closed = new Promise(resolve => ws.addEventListener('close', resolve, { once: true }));
  ws.close(); await closed;
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
