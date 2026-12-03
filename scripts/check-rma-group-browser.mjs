import assert from 'node:assert/strict';
import {writeFile} from 'node:fs/promises';

// Intercepted fixtures only; this browser check never mutates real records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const members = [1, 2, 3].map(id => ({id, quantity: 1, status: 'pending', product_id: 1,
  product: {title: 'H660GM-A'}, recipient_name: 'Customer Test', recipient_address: 'Jakarta',
  damaged_serial_numbers: [`OLD-${id}`], damage_notes: 'Port rusak', serial_numbers: id === 1 ? ['OLD-1'] : [],
  rma: {rma_code: `RMA-TEST-${id}`, status: 'processed', resolution: id === 1 ? 'repair' : 'replace', serial_number: `OLD-${id}`}}));
let grouped = false, failCreate = true, failSave = true, role = 'staff', listLoads = 0;
const group = {id: 1, number: 'SHIP-RMA-GRP-000001', quantity: 3, status: 'pending', recipient_name: 'Customer Test', recipient_address: 'Jakarta', shipments: members};
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0; const pending = new Map(), created = [], saved = [], statuses = [], errors = [];
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence, timeout = setTimeout(() => {pending.delete(id); reject(new Error(method+' timed out'));}, 15000);
  pending.set(id, message => {clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);});
  ws.send(JSON.stringify({id, method, params}));
});
const fulfill = (requestId, value, responseCode = 200) => call('Fetch.fulfillRequest', {requestId, responseCode,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(value)).toString('base64')});
ws.addEventListener('message', async event => {
  const data = JSON.parse(event.data);
  if (data.id) {pending.get(data.id)?.(data); pending.delete(data.id);}
  if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails);
  if (data.method === 'Page.javascriptDialogOpening') {errors.push(data.params.message); await call('Page.handleJavaScriptDialog', {accept: false});}
  if (data.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = data.params;
  try {
    const url = new URL(request.url);
    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'Browser Test', role});
    if (url.pathname === '/api/delivery-requests') {
      listLoads++;
      const rows = grouped ? [{id: 'rmagroup-1', number: group.number, type: 'Pengiriman RMA', party: 'Customer Test', items: [{product: 'H660GM-A', quantity: 3}],
        status: group.status === 'pending' ? 'preparing' : group.status, route: '/dashboard/deliveries/rma-group/1', tracking_number: group.tracking_number}]
        : members.map(member => ({id: `rma-${member.id}`, number: member.rma.rma_code, type: 'Pengiriman RMA', party: 'Customer Test', items: [{product: 'H660GM-A', quantity: 1}], status: 'preparing', route: '/dashboard/rma-shipments'}));
      rows.push({id: 'sale-1', number: 'INV-TEST', type: 'Penjualan', status: 'delivered', items: [], route: '/dashboard/sales'});
      return await fulfill(requestId, {data: rows, total: rows.length, from: 1, to: rows.length, current_page: 1});
    }
    if (url.pathname === '/api/rma-shipment-groups') {
      created.push(JSON.parse(request.postData));
      if (failCreate) {failCreate = false; return await fulfill(requestId, {message: 'Penerima harus sama.'}, 422);}
      grouped = true; return await fulfill(requestId, group, 201);
    }
    if (url.pathname === '/api/rma-shipment-groups/1') return await fulfill(requestId, group);
    if (url.pathname === '/api/rma-shipment-groups/1/serials') {
      const payload = JSON.parse(request.postData); saved.push(payload);
      if (failSave) {failSave = false; return await fulfill(requestId, {message: 'Validation failed', errors: {'items.2': ['SN pengganti duplikat.']}}, 422);}
      Object.assign(group, {courier: payload.courier, tracking_number: payload.tracking_number, notes: payload.notes});
      for (const item of payload.items) Object.assign(members.find(member => member.id === item.id), {...item, serial_numbers: item.serial_numbers || item.damaged_serial_numbers});
      return await fulfill(requestId, group);
    }
    if (url.pathname === '/api/delivery-requests/rmagroup-1/status') {
      const payload = JSON.parse(request.postData); statuses.push(payload); group.status = payload.status;
      return await fulfill(requestId, {status: payload.status});
    }
    await fulfill(requestId, []);
  } catch (error) {errors.push(String(error)); await call('Fetch.failRequest', {requestId, errorReason: 'Failed'});}
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  assert.ok(!response.exceptionDetails, JSON.stringify(response.exceptionDetails)); return response.result.value;
};
const until = async (expression, name) => {
  for (let i = 0; i < 100; i++) {if (await evaluate(expression)) return; await new Promise(resolve => setTimeout(resolve, 100));}
  throw new Error('Timed out: '+name);
};
const setValue = (selector, value) => evaluate(`(() => {const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(value)}; input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'input', {bubbles: true}));})()`);
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`}]});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale', 'id')"});
  await call('Emulation.setDeviceMetricsOverride', {width: 1440, height: 1100, deviceScaleFactor: 1, mobile: false});
  await call('Page.navigate', {url: `${origin}/dashboard/deliveries`});
  await until(`!!document.querySelector('thead input[type=checkbox]')`, 'shipment selection');
  assert.equal(await evaluate(`document.querySelectorAll('.table-wrapper').length`), 1, 'Only Shipment Records should remain');
  assert.equal(await evaluate(`document.body.innerText.includes('Outgoing Item Requests') || document.body.innerText.includes('Permintaan Keluar Barang')`), false);
  assert.equal(listLoads, 1, 'Loading the page should fetch shipment records once');
  assert.equal(await evaluate(`document.querySelectorAll('tbody input[type=checkbox]:disabled').length`), 1);
  await evaluate(`document.querySelector('thead input[type=checkbox]').click()`);
  const combine = `[...document.querySelectorAll('button')].find(button => button.innerText === 'Gabungkan jadi satu pengiriman').click()`;
  await evaluate(combine); await until(`document.body.innerText.includes('Penerima harus sama.')`, 'group validation');
  assert.equal(await evaluate(`document.querySelectorAll('tbody input[type=checkbox]:checked').length`), 3);
  await evaluate(combine); await until(`!!document.querySelector('#replacement-2')`, 'combined serial form');
  assert.deepEqual(created[1], {shipment_ids: [1, 2, 3]});
  assert.equal(await evaluate(`document.querySelectorAll('[data-shipment-id]').length`), 3);
  assert.equal(await evaluate(`!!document.querySelector('#replacement-1')`), false);
  await setValue('#group-courier', 'JNE'); await setValue('#group-tracking', 'ONE-PARCEL');
  await setValue('#replacement-2', 'NEW-2'); await setValue('#replacement-3', 'NEW-3');
  await setValue('#product-number-2', '0000-PN-2');
  await evaluate(`document.querySelector('form').requestSubmit()`); await until(`document.body.innerText.includes('SN pengganti duplikat.')`, 'row validation');
  assert.equal(await evaluate(`document.querySelector('#replacement-2').value`), 'NEW-2');
  await evaluate(`document.querySelector('form').requestSubmit()`); await until(`document.body.innerText.includes('berhasil disimpan')`, 'group serial save');
  assert.equal(saved[1].items.length, 3); assert.equal(saved[1].tracking_number, 'ONE-PARCEL');
  assert.deepEqual(saved[1].items.find(item => item.id === 2).product_numbers, ['0000-PN-2']);
  assert.equal(saved[1].items.find(item => item.id === 3).product_numbers, undefined, 'Blank product number is optional');
  const screenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await writeFile('storage/framework/testing/rma-group-shipment.png', Buffer.from(screenshot.data, 'base64'));
  await evaluate(`[...document.querySelectorAll('a')].find(link => link.innerText.includes('Kembali ke Pengiriman')).click()`);
  await until(`!!document.querySelector('tbody tr') && document.body.innerText.includes('SHIP-RMA-GRP-000001')`, 'one combined shipment row');
  assert.equal(await evaluate(`document.querySelector('.table-wrapper').querySelectorAll('tbody tr').length`), 2);
  await evaluate(`[...document.querySelector('.table-wrapper').querySelectorAll('tbody tr')].find(row => row.innerText.includes('SHIP-RMA-GRP-000001')).querySelector('td:last-child').querySelectorAll('button')[1].click()`);
  await until(`!!document.querySelector('form select')`, 'group status modal');
  await setValue('form select', 'shipped');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.querySelectorAll('form select').length === 0`, 'group dispatched');
  assert.equal(statuses.length, 1); assert.equal(statuses[0].tracking_number, 'ONE-PARCEL');
  assert.deepEqual(errors, []);
  console.log('PASS: eligible RMA selection, one combined row, retained selection/errors, per-claim serials, repair identity, one tracking number and one status request. No real API records changed.');
} finally {ws.close(); await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);}
