import assert from 'node:assert/strict';

// Isolated browser tab; every API request is mocked. No real financial records change.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0;
const pending = new Map(), errors = [], writes = [];
const project = { id: 1, project_code: 'PRJ-FIXTURE', project_name: 'Funding Fixture', client_name: 'Fixture Client',
  type: 'installation', status: 'approved', items: [], materials: [], tasks: [], progress_logs: [], item_register: [],
  legacy_transfers: [], total_value: 1000, delivery_progress: 0, installation_progress: 0,
  sale: { id: 1, invoice_number: 'INV-FIXTURE', grand_total: 1000, total_amount: 1000 } };
const line = { id: 1, name: 'Fixture Cable', unit: 'Meter', quantity: 10, budget: 100, quotation: 200,
  material_cost: 10, service_cost: 0, material_price: 20, service_price: 0, entries_count: 0 };
const report = { project, weights: { delivery: 30, installation: 50, testing: 20 }, lines: [line], entries: [], summary: {}, progress_sources: [] };
const purchase = { id: 1, installation_entry_id: 1, project_investment_id: 1, po_number: 'PR-FIXTURE', transaction_type: 'request',
  status: 'unpaid', supplier_name: null, total_amount: 100, order_date: '2026-12-08', payments: [],
  items: [{ id: 1, product_id: null, description: 'Fixture Cable', quantity: 2.5, unit: 'Meter', unit_price: 40, subtotal: 100 }] };
const expense = { id: 2, expense_number: 'EXP-ROUTE-FIXTURE', installation_entry_id: 2, status: 'unpaid',
  expense_date: '2026-12-08', total_amount: 70, vendor_name: 'Site PIC', reference: project.project_code, files: [],
  items: [{ id: 2, description: 'Fixture Conduit', category: { name: 'Project' } }],
  installation_entry: { id: 2, quantity: '3.500', project_investment_id: 1, line: { name: 'Fixture Conduit', unit: 'Meter' } } };
const financial = { project_id: 1, project_code: project.project_code, invoice_number: 'INV-FIXTURE', invoice_total: 1000,
  summary: { received: 300, spent: 20, pending: 100, net: 280 }, rows: [
    { key: 'sale-1', type: 'sale', direction: 'in', document_number: 'INV-FIXTURE', payment_id: 1, document_id: 1,
      status: 'paid', amount: 300, date: '2026-12-08', payment_type: 'dp', items: [], party: 'Fixture Client' },
    { key: 'expense-1', type: 'expense', direction: 'out', document_number: 'EXP-FIXTURE', payment_id: 2, document_id: 1,
      status: 'paid', amount: 20, date: '2026-12-08', items: [{ name: 'Technician', quantity: 1, unit: 'Lot' }], party: 'Site PIC' },
    { key: 'purchase-1', type: 'purchase', direction: 'out', document_number: purchase.po_number, payment_id: 3, document_id: 1,
      status: 'unpaid', amount: 100, date: '2026-12-08', items: [{ name: 'Fixture Cable', quantity: 2.5, unit: 'Meter' }], party: 'Fixture Supplier' },
  ] };
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence, timeout = setTimeout(() => reject(new Error(method + ' timed out')), 15000);
  pending.set(id, message => { clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result); });
  ws.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
  const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails)); return result.result.value;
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
  let body = [];
  if (path === '/api/user') body = { id: 1, name: 'Funding Fixture', role: 'admin' };
  if (path === '/api/project-investments/1') body = project;
  if (path === '/api/project-investments/1/items-detail') body = { project, changes: [] };
  if (path === '/api/project-investments/1/installation') body = report;
  if (path === '/api/project-investments/1/financial-history') body = financial;
  if (path === '/api/purchases') body = { data: [purchase], current_page: 1, total: 1, summary: { count: 1, total: 100 } };
  if (path === '/api/purchases/1') body = purchase;
  if (path === '/api/expenses') body = { data: [expense], total: 1, current_page: 1, summary: { unpaid: expense.status === 'unpaid' ? 70 : 0 } };
  if (request.method === 'POST') {
    const data = JSON.parse(request.postData); writes.push({ path, data });
    if (path.endsWith('/installation/entries')) { report.entries.push({ ...data, id: 1, line, user: { name: 'Fixture' } }); body = report.entries[0]; }
    else if (path === '/api/purchases/1/convert-request') { purchase.transaction_type = 'order'; purchase.supplier_name = data.supplier_name; purchase.payments = [{ id: 3, amount: 100, status: 'unpaid' }]; body = purchase; }
    else if (path === '/api/expenses/request-purchase') { expense.status = 'cancelled'; body = { count: 1, purchases: [{ id: 2, po_number: 'PR-EXP-FIXTURE', project_investment_id: 1 }] }; }
    else { errors.push('Unexpected write: ' + path); }
  }
  await call('Fetch.fulfillRequest', { requestId, responseCode: request.method === 'POST' && path.endsWith('/entries') ? 201 : 200,
    responseHeaders: [{ name: 'Content-Type', value: 'application/json' }], body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Fetch.enable', { patterns: [{ urlPattern: origin + '/api/*' }] });
  await call('Page.addScriptToEvaluateOnNewDocument', { source: "localStorage.setItem('locale','en');" });
  await call('Page.navigate', { url: origin + '/dashboard/projects/1/installation?tab=requests' });
  await until("!!document.querySelector('select[name=funding_route]')");
  await evaluate(`(() => {
    for (const [selector,value] of [['select[name=funding_route]','purchase'], ['select[name=line_id]','1'], ['input[name=quantity]','2.5'], ['input[name=amount]','100']]) {
      const input = document.querySelector(selector); input.value = value; input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
    }
    document.querySelector('[data-testid=entry-form]').requestSubmit();
  })()`);
  await until("document.querySelector('tbody')?.innerText.includes('Fixture Cable')");
  await until("!!document.querySelector('form[data-testid=entry-form] button:not([disabled])')");
  assert.equal(writes[0]?.data.funding_route, 'purchase'); assert.equal(writes[0]?.data.quantity, 2.5);
  await call('Page.navigate', { url: origin + '/dashboard/purchases?type=request&purchase=1' });
  await until("!!document.querySelector('[role=dialog] form input')");
  await evaluate(`(() => { const input = document.querySelector('[role=dialog] form input'); input.value = 'Fixture Supplier'; input.dispatchEvent(new Event('input', { bubbles: true })); document.querySelector('[role=dialog] form').requestSubmit(); })()`);
  await until("!document.querySelector('[role=dialog] form')");
  assert.equal(writes[1]?.path, '/api/purchases/1/convert-request');
  assert.equal(writes[1]?.data.supplier_name, 'Fixture Supplier');
  await call('Page.navigate', { url: origin + '/dashboard/projects/1' });
  await until("document.querySelector('[data-testid=project-financial-history]')?.innerText.includes('PR-FIXTURE')");
  const text = await evaluate("document.querySelector('[data-testid=project-financial-history]').innerText");
  for (const value of ['INV-FIXTURE', 'EXP-FIXTURE', 'PR-FIXTURE', 'Site PIC', 'Fixture Cable', '2.5 Meter']) assert.ok(text.includes(value), value);
  await call('Page.navigate', { url: origin + '/dashboard/expenses' });
  await until("!!document.querySelector('tbody input[type=checkbox]')");
  await evaluate("document.querySelector('tbody input[type=checkbox]').click()");
  await until("!![...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Request purchase' && !button.disabled)");
  await evaluate("[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Request purchase').click()");
  await until("document.querySelector('[role=dialog]')?.innerText.includes('EXP-ROUTE-FIXTURE')");
  await evaluate("document.querySelector('[role=dialog] form').requestSubmit()");
  await until("!document.querySelector('[role=dialog]') && document.body.innerText.includes('Created 1 Purchase Requests')");
  assert.equal(writes[2]?.path, '/api/expenses/request-purchase');
  assert.deepEqual(writes[2]?.data.expense_ids, [2]);
  assert.equal(writes.length, 3);
  assert.equal(errors.length, 0, JSON.stringify(errors));
  console.log('PASS: project funding route, expense selection to PR, supplier/order conversion, and unified invoice/project history. Mock API only.');
} finally {
  await call('Fetch.disable'); const closed = new Promise(resolve => ws.addEventListener('close', resolve, { once: true })); ws.close(); await closed;
  await fetch('http://127.0.0.1:9338/json/close/' + target.id);
}
