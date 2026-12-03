import assert from 'node:assert/strict';

// Browser regression with intercepted API responses; no real supplier changes.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0, locale = 'en', empty = false;
const pending = new Map(), errors = [], requests = [];
const supplier = { id: 7, supplier_code: 'SUP-007', name: 'Supplier Fixture', company: 'Fixture Company', type: 'company', is_active: true, purchases_count: 0 };
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++sequence;
  pending.set(id, resolve);
  ws.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
  const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  assert.ok(!result.result.exceptionDetails, JSON.stringify(result.result.exceptionDetails));
  return result.result.result.value;
};
const until = async expression => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${expression}`);
};
const untilRequest = async predicate => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (requests.some(predicate)) return;
    await new Promise(resolve => setTimeout(resolve, 50));
  }
  throw new Error('Expected API request was not received');
};
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'warning' && message.params.args.some(arg => /intlify/.test(arg.value))) errors.push(message.params);
  if (message.method !== 'Fetch.requestPaused') return;
  const { requestId, request } = message.params;
  const url = new URL(request.url);
  requests.push({ path: url.pathname, method: request.method, page: url.searchParams.get('page') });
  let body = [];
  if (url.pathname === '/api/user') body = { id: 1, role: 'superadmin', name: 'UI Fixture', email: 'fixture@example.test' };
  if (url.pathname === '/api/suppliers') body = {
    data: empty ? [] : [supplier], current_page: Number(url.searchParams.get('page') || 1),
    from: empty ? null : 1, to: empty ? null : 1, total: empty ? 0 : 2,
    prev_page_url: null, next_page_url: empty ? null : '?page=2',
  };
  if (url.pathname === '/api/suppliers/summary') body = { total_suppliers: 2, active_suppliers: 2, companies: 2, individuals: 0 };
  if (url.pathname === '/api/suppliers/7') body = supplier;
  await call('Fetch.fulfillRequest', { requestId, responseCode: 200, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
try {
  await call('Runtime.enable');
  await call('Page.enable');
  await call('Fetch.enable', { patterns: [{ urlPattern: `${origin}/api/*` }] });
  for (locale of ['en', 'id']) {
    requests.length = 0;
    const init = await call('Page.addScriptToEvaluateOnNewDocument', { source: `localStorage.setItem('locale','${locale}'); window.open=(url)=>{window.openedUrl=url;}; window.confirm=()=>true;` });
    empty = false;
    await call('Page.navigate', { url: origin + '/dashboard/suppliers' });
    await until(`document.querySelector('tbody')?.innerText.includes('Fixture Company')`);
    assert.equal(await evaluate('document.querySelectorAll("tbody tr").length'), 1);
    await evaluate(`document.querySelectorAll('tbody button')[1].click()`);
    assert.equal(await evaluate('window.openedUrl'), '/dashboard/suppliers?edit=7');
    await evaluate(`document.querySelector('.table-wrapper .btn-secondary:last-child').click()`);
    await untilRequest(request => request.path === '/api/suppliers' && request.page === '2');
    await until(`document.querySelector('tbody')?.innerText.includes('Fixture Company')`);
    await evaluate(`document.querySelectorAll('tbody button')[2].click()`);
    await untilRequest(request => request.method === 'DELETE' && request.path === '/api/suppliers/7');
    await call('Page.navigate', { url: origin + '/dashboard/suppliers?create=1' });
    await until('!!document.querySelector(".tab-form form")');
    assert.equal(await evaluate('document.querySelector("input[required]").value'), '');
    await call('Page.navigate', { url: origin + '/dashboard/suppliers?edit=7' });
    await until(`document.querySelector('input[required]')?.value === 'Supplier Fixture'`);
    empty = true;
    await call('Page.navigate', { url: origin + '/dashboard/suppliers' });
    await until(`!!document.querySelector('tbody td[colspan="9"]')`);
    await call('Page.removeScriptToEvaluateOnNewDocument', { identifier: init.result.identifier });
  }
  assert.ok(!requests.some(request => request.path.includes('undefined') || request.path.includes('[object')));
  assert.deepEqual(errors, []);
  console.log('PASS Suppliers: paginated and empty lists, summary, pagination, edit tab URL, create/edit forms, delete URL; no render errors or missing translations in en/id. Mock API only.');
} finally {
  const closed = new Promise(resolve => ws.addEventListener('close', resolve, { once: true }));
  ws.close();
  await closed;
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
