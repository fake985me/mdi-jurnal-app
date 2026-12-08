import assert from 'node:assert/strict';

// API requests are intercepted. This check never pays real expenses.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0;
const pending = new Map(), errors = [], writes = [], recipientWrites = [];
const record = (id, total, status = 'unpaid') => ({ id, total_amount: total, status,
  expense_number: `EXP-FIXTURE-${id}`, expense_date: '2026-12-07', vendor_name: 'Test PIC',
  reference: 'PROJECT-FIXTURE', files: [],
  installation_entry_id: id,
  installation_entry: { id, project_investment_id: 1, quantity: '2.500', line: { name: 'UTP Cable', unit: 'Meter' } },
  items: [{ id, description: 'UTP Cable', amount: total, total, tax_rate: 0, category: { name: 'Project' } }], payment: {} });
const records = [record(1, 100), record(2, 50, 'paid'), record(3, 200)];
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++sequence; pending.set(id, resolve); ws.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  assert.ok(!response.result.exceptionDetails, JSON.stringify(response.result.exceptionDetails));
  return response.result.result.value;
};
const until = async expression => {
  for (let i = 0; i < 100; i++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error('Timed out: ' + expression);
};
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method !== 'Fetch.requestPaused') return;
  const { requestId, request } = message.params, url = new URL(request.url), path = url.pathname;
  let body = [];
  if (path === '/api/user') body = { id: 1, role: 'superadmin', name: 'Batch Fixture' };
  if (path === '/api/expense-categories') body = [{ id: 1, name: 'Project' }];
  if (path === '/api/bank-accounts') body = [{ id: 1, bank_name: 'Fixture Bank', account_number: '123', currency: 'IDR', current_balance: 1000 }];
  if (path === '/api/expenses') {
    const page = Number(url.searchParams.get('page') || 1);
    body = { data: page === 1 ? records.slice(0, 2) : records.slice(2), current_page: page,
      total: 3, from: page === 1 ? 1 : 3, to: page === 1 ? 2 : 3,
      prev_page_url: page === 2 ? 'previous' : null, next_page_url: page === 1 ? 'next' : null, last_page: 2,
      summary: { total: 350, unpaid: records.filter(row => row.status === 'unpaid').reduce((sum, row) => sum + row.total_amount, 0) } };
  }
  const detailMatch = path.match(/^\/api\/expenses\/(\d+)(\/recipient)?$/);
  if (detailMatch) {
    body = records.find(record => record.id === Number(detailMatch[1]));
    if (request.method === 'PUT') {
      assert.equal(detailMatch[2], '/recipient');
      recipientWrites.push(request.postData);
      body.vendor_name = JSON.parse(request.postData).recipient_name;
    }
  }
  if (request.method === 'POST') {
    writes.push({ path, data: request.postData });
    assert.equal(path, '/api/expenses/pay-selected');
    records[0].status = records[2].status = 'paid';
    body = { reference_number: 'EXP-PAY-FIXTURE', count: 2, total_amount: 300, expense_ids: [1, 3] };
  }
  await call('Fetch.fulfillRequest', { requestId, responseCode: 200,
    responseHeaders: [{ name: 'Content-Type', value: 'application/json' }],
    body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Fetch.enable', { patterns: [{ urlPattern: origin + '/api/*' }] });
  await call('Page.addScriptToEvaluateOnNewDocument', { source: "localStorage.setItem('locale','en');" });
  await call('Page.navigate', { url: origin + '/dashboard/expenses' });
  await until("document.querySelectorAll('tbody tr').length === 2");
  const headings = await evaluate("document.querySelector('thead').innerText.toLowerCase()");
  assert.ok(headings.includes('item / product') && headings.includes('quantity'), headings);
  assert.ok(await evaluate("document.querySelector('tbody').innerText.includes('UTP Cable') && document.querySelector('tbody').innerText.includes('2.5 Meter')"));
  await evaluate("[...document.querySelectorAll('tbody button')].find(button => button.textContent.trim() === 'EXP-FIXTURE-1').click()");
  await until("!!document.querySelector('[role=dialog] form input')");
  await evaluate(`(() => {
    const input = document.querySelector('[role=dialog] form input'); input.value = 'Budi Technician';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    document.querySelector('[role=dialog] form').requestSubmit();
  })()`);
  await until("document.querySelector('[role=dialog]')?.innerText.includes('Budi Technician')");
  assert.equal(recipientWrites.length, 1);
  await until("!document.querySelector('[role=dialog] button[aria-label=Close]').disabled");
  await evaluate("document.querySelector('[role=dialog] button[aria-label=Close]').click()");
  await until("!document.querySelector('[role=dialog]')");
  assert.equal(await evaluate("document.querySelectorAll('tbody input[type=checkbox]').length"), 1);
  await evaluate("document.querySelector('thead input[type=checkbox]').click()");
  await until("document.body.innerText.includes('1 expenses selected')");
  await evaluate("[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Next').click()");
  await until("document.querySelector('tbody')?.innerText.includes('EXP-FIXTURE-3')");
  await evaluate("document.querySelector('tbody input[type=checkbox]').click()");
  await until("document.body.innerText.includes('2 expenses selected')");
  await evaluate("[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Pay selected expenses together').click()");
  await until("document.querySelector('[role=dialog]')?.innerText.includes('EXP-FIXTURE-1')");
  assert.ok(await evaluate("document.querySelector('[role=dialog]').innerText.includes('EXP-FIXTURE-3')"));
  await evaluate(`(() => {
    const selects = [...document.querySelectorAll('[role=dialog] form select')];
    selects[0].value = '1'; selects[0].dispatchEvent(new Event('change', { bubbles: true }));
    selects[1].value = 'cash'; selects[1].dispatchEvent(new Event('change', { bubbles: true }));
  })()`);
  await until("!document.querySelector('[role=dialog]').innerText.includes('Destination bank name')");
  await evaluate(`(() => {
    const input = [...document.querySelectorAll('[role=dialog] label')].find(label => label.textContent.includes('Recipient / employee name')).querySelector('input');
    input.value = 'Budi Technician'; input.dispatchEvent(new Event('input', { bubbles: true }));
  })()`);
  await evaluate("document.querySelector('[role=dialog] form').requestSubmit()");
  await until("document.body.innerText.includes('EXP-PAY-FIXTURE') && !document.querySelector('[role=dialog]')");
  assert.equal(writes.length, 1);
  const data = writes[0].data;
  assert.match(data, /name="expense_ids\[\]"\r\n\r\n1/);
  assert.match(data, /name="expense_ids\[\]"\r\n\r\n3/);
  assert.match(data, /name="expected_total"\r\n\r\n300\.00/);
  assert.match(data, /name="recipient_name"\r\n\r\nBudi Technician/);
  assert.equal(errors.length, 0, JSON.stringify(errors));
  console.log('PASS: item/quantity columns, employee recipient correction, unpaid-only selection across pages, and combined payment with named recipient. Mock API only.');
} finally {
  await call('Fetch.disable'); ws.close();
  await fetch('http://127.0.0.1:9338/json/close/' + target.id);
}
