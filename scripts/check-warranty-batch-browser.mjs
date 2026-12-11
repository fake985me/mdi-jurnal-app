import assert from 'node:assert/strict';

// All API calls are mocked; this check never activates real warranties.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', { method: 'PUT' })).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, { once: true }));
let sequence = 0;
const pending = new Map(), errors = [], writes = [], requests = [];
const product = { id: 1, title: 'Router fixture', warranty_period_months: 12 };
const sale = { id: 7, invoice_number: 'INV-BATCH-7', sale_date: '2026-12-09', customer_name: 'Warranty fixture', status: 'pending', items: [{ id: 1, product_id: 1, product, quantity: 92 }], rmas: [], payments: [] };
const records = Array.from({ length: 92 }, (_, index) => ({ id: index + 1, sale_id: 7, product_id: 1, product, sale,
  warranty_code: `WRN-${index + 1}`, serial_number: `SN-${index + 1}`, status: 'pending', start_date: null, end_date: null }));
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
  requests.push(path);
  let body = [];
  if (path === '/api/user') body = { id: 1, role: 'superadmin', name: 'Warranty fixture' };
  if (path === '/api/warranties') body = { data: records.slice(0, 15), total: 92, current_page: 1, from: 1, to: 15 };
  if (path === '/api/warranties/batch-edit') {
    assert.equal(url.searchParams.get('sale_id') || (request.method === 'PUT' ? '7' : ''), '7');
    if (request.method === 'PUT') {
      writes.push(JSON.parse(request.postData)); body = { count: writes.at(-1).ids.length };
    } else body = { data: records };
  }
  if (path === '/api/sales') body = { data: [{ ...sale, warranties: records.map(({ sale, ...row }) => row) }] };
  if (path === '/api/warranties/1') body = records[0];
  await call('Fetch.fulfillRequest', { requestId, responseCode: 200,
    responseHeaders: [{ name: 'Content-Type', value: 'application/json' }],
    body: Buffer.from(JSON.stringify(body)).toString('base64') });
});
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Fetch.enable', { patterns: [{ urlPattern: origin + '/api/*' }] });
  await call('Page.addScriptToEvaluateOnNewDocument', { source: "localStorage.setItem('locale','en');" });
  await call('Page.navigate', { url: origin + '/dashboard/warranties' });
  await until("document.body.innerText.includes('INV-BATCH-7')");
  await evaluate("[...document.querySelectorAll('button')].find(b => b.textContent.includes('Edit warranties together')).click()");
  await until("document.querySelectorAll('tbody input[type=checkbox]').length === 92");
  assert.ok(await evaluate("location.pathname.endsWith('/warranties/batch-edit') && location.search.includes('sale_id=7')"));
  await evaluate("document.querySelector('tbody input[type=checkbox]').click()");
  await until("document.body.innerText.includes('91 of 92 warranties selected')");
  await evaluate(`(() => {
    const select = document.querySelector('form select'); select.value = 'active';
    select.dispatchEvent(new Event('change', { bubbles: true }));
  })()`);
  await evaluate(`(() => {
    const dates = document.querySelectorAll('input[type=date]'); dates[0].value = '2026-12-10';
    dates[0].dispatchEvent(new Event('input', { bubbles: true })); dates[0].dispatchEvent(new Event('change', { bubbles: true }));
  })()`);
  await until("document.querySelectorAll('input[type=date]')[1].value === '2027-12-10'");
  await evaluate(`(() => {
    const end = document.querySelectorAll('input[type=date]')[1]; end.value = '2028-01-10';
    end.dispatchEvent(new Event('input', { bubbles: true }));
  })()`);
  await evaluate("document.querySelector('form').requestSubmit()");
  await until("location.pathname.endsWith('/warranties')");
  assert.equal(writes.length, 1);
  assert.deepEqual(writes[0].ids, records.slice(1).map(row => row.id));
  assert.equal(writes[0].end_date, '2028-01-10');
  assert.equal(writes[0].status, 'active');
  await call('Page.navigate', { url: origin + '/dashboard/warranties-copy' });
  await until("document.body.innerText.includes('INV-BATCH-7')");
  await evaluate("[...document.querySelectorAll('tbody button')].find(b => b.textContent.trim() === 'Edit').click()");
  await until("document.querySelectorAll('tbody input[type=checkbox]').length === 92");
  assert.ok(await evaluate("location.search.includes('sale_id=7') && !location.href.toLowerCase().includes('object')"));
  assert.ok(!requests.some(path => path.toLowerCase().includes('object')));
  await call('Page.navigate', { url: origin + '/dashboard/warranties/1/edit' });
  await until("document.querySelector('input[readonly]')?.value === 'WRN-1'");
  assert.equal(errors.length, 0, JSON.stringify(errors));
  console.log('PASS: all 92 units load from a 15-row invoice page, subset bulk edit saves 91 IDs, default year and custom end date work, invoice Edit uses sale_id, individual Edit loads its record. Mock API only.');
} finally {
  await call('Fetch.disable'); ws.close();
  await fetch('http://127.0.0.1:9338/json/close/' + target.id);
}
