import assert from 'node:assert/strict';

// API interception prevents real stock, budget or progress changes.
const origin = 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0;
const pending = new Map(), writes = [], errors = [];
const line = { id: 1, name: 'Router fixture', unit: 'Unit', quantity: 10, material_cost: 100, service_cost: 50, material_price: 150, service_price: 75, budget: 1500, entries_count: 4 };
const entries = ['purchase', 'delivery', 'installation', 'testing'].map((kind, index) => ({ id: index + 1, kind, quantity: [6, 6, 5, 4][index], amount: index ? 0 : 600,
  installation_budget_line_id: 1, entry_date: '2026-12-10', reference: index === 1 ? 'DN-INSTALLATION-1' : 'FIXTURE', line }));
const report = { project: { id: 1, project_code: 'PRJ-FIXTURE', status: 'active' }, lines: [line], entries, adjustments: [], progress_sources: [], weights: { delivery: 30, installation: 50, testing: 20 }, summary: {} };
const call = (method, params = {}) => new Promise(resolve => { const id = ++sequence; pending.set(id, resolve); ws.send(JSON.stringify({ id, method, params })); });
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  assert.ok(!response.result.exceptionDetails, JSON.stringify(response.result.exceptionDetails));
  return response.result.result.value;
};
const until = async expression => {
  for (let i = 0; i < 100; i++) { if (await evaluate(expression)) return; await new Promise(resolve => setTimeout(resolve, 100)); }
  throw new Error('Timed out: ' + expression);
};
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method !== 'Fetch.requestPaused') return;
  const { requestId, request } = message.params, path = new URL(request.url).pathname;
  let body = [], status = 200;
  if (path === '/api/user') body = { id: 1, role: 'superadmin', name: 'Fixture' };
  if (path === '/api/project-investments/1/installation') body = report;
  if (path === '/api/products') body = { data: [{ id: 1, title: 'Router fixture' }] };
  if (path === '/api/warehouses') body = [{ id: 1, name: 'Office fixture' }];
  if (path === '/api/warehouses' && request.url.includes('per_page=200')) body = { data: [{ id: 1, name: 'Office fixture', is_default: true }, { id: 2, name: 'Project fixture warehouse', is_default: false }] };
  if (path === '/api/stock') {
    body = { data: [
      { product_id: 1, warehouse_id: 1, warehouse: { name: 'Office fixture' }, product: { id: 1, title: 'Office router', price: 100 }, quantity: 10 },
      { product_id: 45, warehouse_id: 1, warehouse: { name: 'Office fixture' }, product: { id: 45, title: 'CCTV RET-PRJ-1-000001', stock: 0, price: 850000 }, quantity: 0 },
      { product_id: 45, warehouse_id: 2, warehouse: { name: 'Project fixture warehouse' }, product: { id: 45, title: 'CCTV RET-PRJ-1-000001', stock: 0, price: 850000 }, quantity: 5 },
    ] };
  }
  if (path.endsWith('/adjustments') && request.method === 'POST') {
    const payload = JSON.parse(request.postData); writes.push(payload);
    if (writes.length === 1) { status = 422; body = { errors: { quantity: ['Reduce testing first.'] } }; }
    else {
      body = { id: writes.length, ...payload, line, user: { name: 'Fixture' }, details: { budget_quantity_before: 10, budget_quantity_after: 9 } };
      report.adjustments.push(body); status = 201;
      if (payload.cause === 'material_return' && payload.return_destination === 'office' && !payload.product_id) {
        report.project_material_stocks = [{ id: 1, name: 'Router fixture', unit: 'Unit', quantity: '0.000', catalogue_quantity: Number(payload.quantity), product: { sku: 'RET-PRJ-1-000001' }, warehouse: { name: 'Project fixture warehouse' } }];
      }
    }
  }
  await call('Fetch.fulfillRequest', { requestId, responseCode: status, responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
const select = async (index, value) => evaluate(`(() => { const el = document.querySelectorAll('[data-testid=installation-adjustments] select')[${index}]; el.value = ${JSON.stringify(String(value))}; el.dispatchEvent(new Event('change', { bubbles: true })); })()`);
const fill = async (selector, value) => evaluate(`(() => { const el = document.querySelector('[data-testid=installation-adjustments] ${selector}'); el.value = ${JSON.stringify(String(value))}; el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
try {
  await call('Page.enable'); await call('Runtime.enable'); await call('Fetch.enable', { patterns: [{ urlPattern: origin + '/api/*' }] });
  await call('Page.addScriptToEvaluateOnNewDocument', { source: "localStorage.setItem('locale', 'en');" });
  await call('Page.navigate', { url: origin + '/dashboard/projects/1/installation' });
  await until("document.body.innerText.includes('PRJ-FIXTURE')");
  await evaluate("[...document.querySelectorAll('nav button')].find(el => el.textContent.includes('Adjustments / reductions')).click()");
  await until("!!document.querySelector('[data-testid=installation-adjustments]')");
  await select(0, 1); await select(1, 'progress_correction'); await select(2, 3);
  await fill('input[type=number]', 2); await fill('textarea', 'Fix installed quantity');
  await evaluate("document.querySelector('[data-testid=installation-adjustments]').requestSubmit()");
  await until("document.querySelector('[data-testid=installation-adjustments] [role=alert]')?.textContent.includes('Reduce testing first.')");
  await select(2, 4);
  await evaluate("document.querySelector('[data-testid=installation-adjustments]').requestSubmit()");
  await until("document.body.innerText.includes('ADJ-2')");
  assert.equal(writes[1].source_entry_id, 4);
  assert.match(writes[1].request_key, /^[0-9a-f-]{36}$/i);
  await select(1, 'scope_reduction'); await fill('input[type=number]', 1); await fill('textarea', 'Scope revised');
  assert.equal(await evaluate("document.querySelectorAll('[data-testid=installation-adjustments] select').length"), 2);
  await evaluate("document.querySelector('[data-testid=installation-adjustments]').requestSubmit()");
  await until("document.body.innerText.includes('ADJ-3')");
  assert.equal(writes[2].source_entry_id, null);
  assert.notEqual(writes[1].request_key, writes[2].request_key);
  await select(1, 'material_return'); await select(2, 2);
  await until("document.querySelectorAll('[data-testid=installation-adjustments] select')[4]?.value === '1'");
  await select(3, 'supplier');
  await until("!document.querySelector('[data-testid=installation-adjustments]').innerText.includes('Receiving warehouse')");
  await select(3, 'office');
  await until("document.querySelector('[data-testid=installation-adjustments]').innerText.includes('stored in the project warehouse')");
  assert.equal(await evaluate("document.querySelector('[data-testid=installation-adjustments]').innerText.includes('Receiving warehouse')"), false);
  await select(5, 1);
  await until("document.querySelector('[data-testid=installation-adjustments]').innerText.includes('Receiving warehouse')");
  await select(5, '');
  await fill('textarea', 'Unregistered material returned');
  await evaluate("document.querySelector('[data-testid=installation-adjustments]').requestSubmit()");
  await until("document.body.innerText.includes('Project fixture warehouse')");
  assert.equal(writes[3].product_id, null);
  assert.equal(writes[3].warehouse_id, null);
  assert.ok(await evaluate("document.body.innerText.includes('RET-PRJ-1-000001')"));
  await call('Page.navigate', { url: origin + '/dashboard/sales/create' });
  await until("[...document.querySelectorAll('select option')].some(option => option.textContent.includes('Office router'))");
  await until("[...document.querySelectorAll('select option')].some(option => option.textContent.includes('CCTV RET-PRJ-1-000001') && option.textContent.includes('(5)'))");
  await evaluate(`(() => { const select = [...document.querySelectorAll('select')].find(select => [...select.options].some(option => option.value === '45')); select.value = '45'; select.dispatchEvent(new Event('change', { bubbles: true })); })()`);
  await until("document.body.innerText.includes('Source warehouse selected automatically: Project fixture warehouse')");
  assert.equal(await evaluate("[...document.querySelectorAll('select')].find(select => [...select.options].some(option => option.textContent.trim() === 'Project fixture warehouse')).value"), '2');
  await evaluate("[...document.querySelectorAll('button')].find(button => /Add new line/i.test(button.textContent)).click()");
  await evaluate(`(() => { const selects = [...document.querySelectorAll('select')].filter(select => [...select.options].some(option => option.value === '45')); const last = selects.at(-1); last.value = '1'; last.dispatchEvent(new Event('change', { bubbles: true })); })()`);
  await until("document.body.innerText.includes('cannot all be supplied from one warehouse')");
  assert.equal(await evaluate("[...document.querySelectorAll('select')].find(select => [...select.options].some(option => option.textContent.trim() === 'Project fixture warehouse')).value"), '2');
  assert.equal(errors.length, 0, JSON.stringify(errors));
  console.log('PASS: returned product SKU and saleable stock appear in project inventory; switching the sales warehouse loads the returned CCTV (5 units). Mock API only.');
} finally { await call('Fetch.disable'); ws.close(); await fetch('http://127.0.0.1:9338/json/close/' + target.id); }
