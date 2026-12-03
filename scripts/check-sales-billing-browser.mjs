import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// Intercepted UI fixtures only; this script never creates real invoices.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const fixtures = ['open', 'overdue', 'paid', 'cancelled'].map((status, index) => ({
  id: index + 1, invoice_number: `INV-DEMO-${index + 1}`, customer_name: `Client ${index + 1}`, customer_phone: '081234',
  sale_date: '2026-11-12', payment_due_date: status === 'overdue' ? '2026-11-01' : '2026-11-30',
  status: status === 'paid' ? 'completed' : status === 'cancelled' ? 'cancelled' : 'pending',
  sale_kind: 'service', invoice: {id: index + 10}, sales_person: {id: 7, name: index === 1 ? 'Sales Budi' : 'Sales Rina'},
  payment_status: status, balance_due: ['paid', 'cancelled'].includes(status) ? 0 : 100000,
  total_amount: 100000, grand_total: 100000, items: [{description: 'Consulting', quantity: 1}],
}));
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let next = 0, role = 'superadmin';
const pending = new Map(), exceptions = [], submissions = [];
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++next; pending.set(id, resolve); ws.send(JSON.stringify({id, method, params}));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
  assert.ok(!response.result.exceptionDetails, JSON.stringify(response.result.exceptionDetails));
  return response.result.result.value;
};
const until = async (expression, label) => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${label}`);
};
const setField = (selector, value) => evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));return true})()`);
const fulfill = (requestId, body) => call('Fetch.fulfillRequest', {requestId, responseCode: 200,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(body)).toString('base64')});
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) { pending.get(message.id)?.(message); pending.delete(message.id); }
  if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails);
  if (message.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = message.params;
  try {
    const path = new URL(request.url).pathname;
    if (path === '/api/user') return await fulfill(requestId, {id: 1, role, name: 'Billing UI Test', email: 'ui@example.test'});
    if (path === '/api/sales') return await fulfill(requestId, {data: fixtures, total: fixtures.length});
    if (path === '/api/customers') return await fulfill(requestId, [{id: 11, name: 'Client Jakarta', phone: '08123456789', email: 'client@example.test', address: 'Customer office'}]);
    if (path === '/api/sales-people') return await fulfill(requestId, [{id: 7, name: 'Sales Rina', active: true}]);
    if (path === '/api/warehouses') return await fulfill(requestId, {data: []});
    if (path === '/api/products') return await fulfill(requestId, {data: []});
    if (path === '/api/tax-rates/active') return await fulfill(requestId, []);
    if (path === '/api/sales/non-product-invoices' && request.method === 'POST') {
      const data = JSON.parse(request.postData); submissions.push(data);
      const created = {...fixtures[0], id: 99, invoice_number: 'INV-CREATED-99', invoice: {id: 909}, customer_name: 'Client Jakarta',
        grand_total: data.items.reduce((sum, item) => sum + item.amount, 0), items: data.items.map(item => ({description: item.description, quantity: 1})),
        payment_due_date: data.due_date};
      fixtures.unshift(created);
      return await fulfill(requestId, created);
    }
    exceptions.push({unexpectedRequest: request.url});
    await fulfill(requestId, {});
  } catch (error) { exceptions.push({handler: error.message}); }
});
try {
  await call('Runtime.enable');
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`, requestStage: 'Request'}]});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale','id');localStorage.removeItem('auth_token');"});
  await call('Emulation.setDeviceMetricsOverride', {width: 1440, height: 1100, deviceScaleFactor: 1, mobile: false});
  await call('Page.navigate', {url: origin + '/dashboard/sales'});
  await until('document.querySelectorAll("table tbody tr").length === 4', 'sales rows');
  assert.ok(await evaluate(`[...document.querySelectorAll('th')].some(th=>th.textContent.trim()==='Nama sales')`));
  assert.ok(await evaluate(`document.querySelector('table tbody').innerText.includes('Sales Budi')`));
  for (const status of ['open', 'overdue', 'paid', 'cancelled']) {
    await setField('select[aria-label="Status pembayaran"]', status);
    await until('document.querySelectorAll("table tbody tr").length === 1', `payment filter ${status}`);
    assert.ok(await evaluate(`document.querySelector('table tbody').innerText.includes(${JSON.stringify({open:'Unpaid / Open', overdue:'Overdue / Jatuh Tempo', paid:'Paid / Lunas', cancelled:'Dibatalkan'}[status])})`));
  }
  await setField('select[aria-label="Status pembayaran"]', 'all');
  await setField('main input[type=text]', 'Budi');
  await until('document.querySelectorAll("table tbody tr").length === 1', 'salesperson search');
  assert.ok(await evaluate(`document.querySelector('table tbody').innerText.includes('Sales Budi')`));
  await setField('main input[type=text]', '');
  await until('document.querySelectorAll("table tbody tr").length === 4', 'clear search');
  await new Promise(resolve => setTimeout(resolve, 500));
  const salesScreenshot = await call('Page.captureScreenshot', {format: 'png'});
  await writeFile('storage/framework/testing/sales-billing.png', Buffer.from(salesScreenshot.result.data, 'base64'));
  assert.equal(await evaluate(`document.querySelectorAll('a[href="/dashboard/sales/create-invoice"]').length`), 0);
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.trim()==='Buat Sales / Invoice').click()`);
  await until('!!document.querySelector("form input[maxlength]")', 'combined page goods form');
  await setField('form input[maxlength="255"]', 'PO-DRAFT-123');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.trim()==='Invoice Non-Barang').click()`);
  await until('!!document.querySelector("[name=invoice_date]")', 'create invoice page');
  await setField('[name=customer_id]', '11');
  await until(`document.querySelector('[name=customer_phone]').value === '08123456789'`, 'recipient autofill');
  await setField('[name=sales_person_id]', '7');
  await setField('[name=invoice_date]', '2026-11-12');
  await setField('[name=due_date]', '2026-11-30');
  await setField('[name=description-0]', 'Jasa konsultasi');
  await setField('[name=amount-0]', '250000.50');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.innerText==='Tambah Tagihan').click()`);
  await setField('[name=description-1]', 'Biaya administrasi');
  await setField('[name=amount-1]', '10000.25');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.trim()==='Penjualan Barang').click()`);
  await until('!!document.querySelector("form input[maxlength]")', 'switch back to goods');
  assert.equal(await evaluate('document.querySelector("form input[maxlength]").value'), 'PO-DRAFT-123');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.trim()==='Invoice Non-Barang').click()`);
  await until('!!document.querySelector("[name=amount-1]")', 'invoice draft restored');
  assert.equal(await evaluate('document.querySelector("[name=amount-0]").value'), '250000.5');
  assert.equal(await evaluate('document.querySelectorAll("form").length'), 1);
  assert.equal(await evaluate('document.querySelectorAll("form select").length'), 2, 'Only customer and sales selections; no product selector');
  await new Promise(resolve => setTimeout(resolve, 500));
  const formScreenshot = await call('Page.captureScreenshot', {format: 'png'});
  await writeFile('storage/framework/testing/non-product-invoice.png', Buffer.from(formScreenshot.result.data, 'base64'));
  await evaluate('document.querySelector("form").requestSubmit()');
  await until(`location.pathname === '/dashboard/sales' && document.querySelector('table tbody')?.innerText.includes('INV-CREATED-99')`, 'saved invoice appears in sales');
  assert.equal(submissions.length, 1);
  assert.equal(submissions[0].items[0].amount, 250000.5);
  assert.equal(submissions[0].items[1].amount, 10000.25);
  assert.equal(Number(submissions[0].sales_person_id), 7);
  assert.equal(submissions[0].due_date, '2026-11-30');
  assert.ok(submissions[0].items.every(item => !('product_id' in item)));
  assert.ok(await evaluate(`!!document.querySelector('a[href="/api/invoices/909/pdf"]')`));
  await call('Page.navigate', {url: origin + '/dashboard/sales/create-invoice'});
  await until(`location.pathname === '/dashboard/sales/create' && location.search === '?type=invoice' && !!document.querySelector('[name=invoice_date]')`, 'legacy URL redirects to combined form');
  role = 'viewer';
  await call('Page.navigate', {url: origin + '/dashboard/sales/create-invoice'});
  await until('!!document.querySelector("[role=alert]")', 'viewer blocked');
  assert.equal(await evaluate('document.querySelectorAll("form").length'), 0);
  assert.deepEqual(exceptions, []);
  console.log('PASS payment filters, salesperson search, combined sales/invoice form, preserved drafts, legacy redirect, customer autofill, non-product charge submission, saved invoice/PDF link, and viewer restriction. Mock data only.');
} finally {
  await call('Fetch.disable');
  const closed = new Promise(resolve => ws.addEventListener('close', resolve, {once:true}));
  ws.close(); await closed;
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}

