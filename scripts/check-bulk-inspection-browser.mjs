import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// All API responses are isolated to this tab. This check never writes real RMA data.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const fixtures = [1, 2, 3, 4].map(id => ({id, rma_code: `RMA-TEST-${id}`, product_id: 1,
  product: {title: 'Router Test'}, sale: {invoice_number: 'INV-TEST'}, customer_name: 'Test Customer',
  quantity: id === 2 ? 2 : 1, serial_number: id === 2 ? 'OLD-2, OLD-3' : `OLD-${id}`,
  status: ({1: 'pending', 2: 'received', 3: 'processed', 4: 'approved'})[id]}));
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0, role = 'staff', failBatch = true;
const pending = new Map(), submissions = [], errors = [];
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence;
  const timeout = setTimeout(() => {pending.delete(id); reject(new Error(`${method} timed out`));}, 15000);
  pending.set(id, message => {clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);});
  ws.send(JSON.stringify({id, method, params}));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
  assert.ok(!response.exceptionDetails, JSON.stringify(response.exceptionDetails));
  return response.result.value;
};
const until = async (expression, label) => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${label}`);
};
const fulfill = (requestId, data, status = 200) => call('Fetch.fulfillRequest', {requestId, responseCode: status,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(data)).toString('base64')});
ws.addEventListener('message', async event => {
  const data = JSON.parse(event.data);
  if (data.id) {pending.get(data.id)?.(data); pending.delete(data.id);}
  if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails);
  if (data.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = data.params;
  try {
    const url = new URL(request.url);
    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'Browser Test', email: 'fixture@example.test', role});
    if (url.pathname === '/api/rma-shipments') return await fulfill(requestId, {data: [{id: 11, shipment_code: 'SHIP-TAB-TEST',
      status: 'delivered', rma: {rma_code: 'RMA-TEST-1', status: 'completed'}, product: {title: 'Router Test'}, quantity: 1,
      recipient_name: 'Test Customer', tracking_number: 'TAB-TRACK'}], current_page: 1, total: 1});
    if (url.pathname === '/api/delivery-requests') return await fulfill(requestId, {data: [], total: 0, pending_rma_inspections: {total: 3, ids: [1, 2, 4]}});
    if (url.pathname === '/api/rmas/1') return await fulfill(requestId, fixtures[0]);
    if (url.pathname === '/api/rmas/1/inspect') {
      submissions.push(JSON.parse(request.postData));
      return await fulfill(requestId, {rma: {...fixtures[0], status: 'processed'}});
    }
    if (url.pathname === '/api/rmas') {
      const page = Number(url.searchParams.get('page')) || 1;
      return await fulfill(requestId, {data: page === 1 ? fixtures.slice(0, 3) : fixtures.slice(3),
        current_page: page, from: page === 1 ? 1 : 4, to: page === 1 ? 3 : 4, total: 4,
        prev_page_url: page === 2 ? '?page=1' : null, next_page_url: page === 1 ? '?page=2' : null});
    }
    if (url.pathname === '/api/rmas/batch-inspection') {
      if (request.method === 'GET') {
        const ids = [...url.searchParams.entries()].filter(([key]) => key.startsWith('ids')).map(([, value]) => Number(value));
        return await fulfill(requestId, {rmas: ids.map(id => fixtures.find(row => row.id === id))});
      }
      submissions.push(JSON.parse(request.postData));
      if (failBatch) {
        failBatch = false;
        return await fulfill(requestId, {message: 'Validation failed', errors: {'items.1.condition': ['Catatan pemeriksaan perlu dilengkapi.']}}, 422);
      }
      return await fulfill(requestId, {processed_count: 2, results: []});
    }
    return await fulfill(requestId, []);
  } catch (error) { errors.push(String(error)); await call('Fetch.failRequest', {requestId, errorReason: 'Failed'}); }
});
const setValue = (selector, value) => evaluate(`(() => {
  const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(value)};
  input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'input', {bubbles: true}));
})()`);
try {
  await call('Runtime.enable'); await call('Page.enable');
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`} ]});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale', 'id')"});
  await call('Emulation.setDeviceMetricsOverride', {width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false});
  await call('Page.navigate', {url: `${origin}/dashboard/rma-shipments?search=TAB-TRACK`});
  await until(`document.querySelector('#rma-tab-shipments')?.getAttribute('aria-selected') === 'true' && document.body.innerText.includes('SHIP-TAB-TEST')`, 'legacy shipment URL redirects to management tab');
  assert.equal(await evaluate(`location.pathname`), '/dashboard/rmas');
  assert.equal(await evaluate(`new URLSearchParams(location.search).get('tab')`), 'shipments');
  assert.equal(await evaluate(`document.querySelector('input[type=text]').value`), 'TAB-TRACK');
  assert.equal(await evaluate(`document.querySelectorAll('aside a[href="/dashboard/rma-shipments"]').length`), 0);
  await evaluate(`document.body.replaceChildren()`); await call('Page.reload');
  await until(`document.querySelector('#rma-tab-shipments')?.getAttribute('aria-selected') === 'true' && document.body.innerText.includes('SHIP-TAB-TEST')`, 'shipment tab survives reload');
  await evaluate(`document.querySelector('#rma-tab-claims').click()`);
  await until(`!!document.querySelector('thead input[type=checkbox]')`, 'claims tab');
  await evaluate(`document.querySelector('#rma-tab-claims').dispatchEvent(new KeyboardEvent('keydown', {key: 'ArrowRight', bubbles: true}))`);
  await until(`document.querySelector('#rma-tab-shipments')?.getAttribute('aria-selected') === 'true' && document.body.innerText.includes('SHIP-TAB-TEST')`, 'keyboard tab switching');
  const tabScreenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await writeFile('storage/framework/testing/rma-management-tabs.png', Buffer.from(tabScreenshot.data, 'base64'));
  await evaluate(`document.body.replaceChildren()`);
  await call('Page.navigate', {url: `${origin}/dashboard/rmas`});
  await until(`!!document.querySelector('thead input[type=checkbox]')`, 'RMA selection');
  assert.equal(await evaluate(`document.querySelectorAll('tbody input[type=checkbox]:disabled').length`), 1);
  await evaluate(`document.querySelector('thead input[type=checkbox]').click()`);
  await until(`document.body.innerText.includes('2 RMA dipilih')`, 'select current page');
  await evaluate(`document.querySelector('.table-wrapper > div:last-child button:last-child').click()`);
  await until(`document.body.innerText.includes('RMA-TEST-4')`, 'next page');
  await evaluate(`document.querySelector('tbody input[type=checkbox]').click()`);
  await until(`document.body.innerText.includes('3 RMA dipilih')`, 'selection across pages');
  await evaluate(`[...document.querySelectorAll('button')].find(button => button.innerText === 'Inspeksi Massal').click()`);
  await until(`document.querySelectorAll('[data-rma-id]').length === 3`, 'bulk inspection form');
  await evaluate(`document.querySelector('[data-rma-id="4"] button').click()`);
  await until(`document.querySelectorAll('[data-rma-id]').length === 2`, 'remove selection');
  await setValue('#result-1', 'normal'); await setValue('#notes-1', 'Sudah berfungsi normal');
  await setValue('#result-2', 'replace'); await setValue('#notes-2', '   ');
  assert.equal(await evaluate(`!!document.querySelector('#serials-2')`), false, 'Replacement serial entry belongs in shipping');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('Catatan inspeksi wajib diisi')`, 'inspection notes validation');
  assert.equal(submissions.length, 0);
  await setValue('#notes-2', 'Rusak total');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('Catatan pemeriksaan perlu dilengkapi.')`, 'server row error');
  assert.equal(await evaluate(`document.querySelector('#notes-2').value`), 'Rusak total');
  const screenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await writeFile('storage/framework/testing/bulk-inspection.png', Buffer.from(screenshot.data, 'base64'));
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('2 hasil inspeksi berhasil disimpan')`, 'successful retry');
  assert.deepEqual(submissions[1].items, [
    {id: 1, result: 'normal', condition: 'Sudah berfungsi normal'},
    {id: 2, result: 'replace', condition: 'Rusak total'},
  ]);
  await call('Page.navigate', {url: `${origin}/dashboard/rmas/1/inspection`});
  await until(`!!document.querySelector('form textarea')`, 'single inspection');
  await setValue('form select', 'replace');
  await setValue('form textarea', 'Rusak tunggal');
  assert.equal(await evaluate(`document.querySelectorAll('form textarea').length`), 1, 'Initial inspection must only ask for notes');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('Hasil pengecekan disimpan')`, 'single inspection saved');
  assert.deepEqual(submissions[2], {result: 'replace', condition: 'Rusak tunggal'});
  await call('Page.navigate', {url: `${origin}/dashboard/deliveries`});
  await until(`document.body.innerText.includes('Ada 3 RMA yang belum selesai diinspeksi')`, 'pending inspection notice in deliveries');
  await evaluate(`[...document.querySelectorAll('a')].find(link => link.innerText.includes('Inspeksi RMA yang menunggu')).click()`);
  await until(`document.querySelectorAll('[data-rma-id]').length === 3`, 'delivery notice opens selected RMA inspections');
  role = 'viewer';
  await call('Page.navigate', {url: `${origin}/dashboard/rmas`});
  await until(`document.body.innerText.includes('RMA-TEST-1')`, 'viewer list');
  assert.equal(await evaluate(`document.querySelectorAll('thead input[type=checkbox]').length`), 0);
  assert.equal(await evaluate(`[...document.querySelectorAll('button')].some(button => button.innerText === 'Inspeksi Massal')`), false);
  assert.deepEqual(errors, []);
  console.log('PASS: eligibility, selection across pages, mixed results, notes validation, retained input, retry, single/bulk inspection without replacement SN entry, and viewer controls. No real API data changed.');
} finally {
  ws.close();
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
