import assert from 'node:assert/strict';
import {writeFile} from 'node:fs/promises';

// Fixtures are intercepted in this tab only; no real lending records are changed.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
let serials = [], numbers = [], shipping = 'preparing', role = 'staff';
const loan = () => ({id: 1, lending_code: 'LND-TEST', quantity: 2, borrower_name: 'Peminjam Test', status: 'borrowed',
  shipping_status: shipping, serials_editable: shipping === 'preparing', product: {title: 'D2224GP', sku: 'LND-RTR'}, serial_numbers: serials, product_numbers: numbers});
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0; const pending = new Map(), submitted = [], errors = [];
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence, timeout = setTimeout(() => {pending.delete(id); reject(new Error(method+' timed out'));}, 15000);
  pending.set(id, message => {clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);});
  ws.send(JSON.stringify({id, method, params}));
});
const fulfill = (requestId, value, responseCode = 200) => call('Fetch.fulfillRequest', {requestId, responseCode,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(value)).toString('base64')});
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) {pending.get(message.id)?.(message); pending.delete(message.id);}
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = message.params;
  try {
    const url = new URL(request.url);
    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'Browser Test', role});
    if (url.pathname === '/api/delivery-requests') return await fulfill(requestId, {data: [{id: 'lending-1', number: 'LND-TEST', status: shipping,
      type: 'Peminjaman', party: 'Peminjam Test', items: [{product: 'D2224GP', quantity: 2}]}], total: 1, current_page: 1});
    if (url.pathname === '/api/lendings/1') return await fulfill(requestId, loan());
    if (url.pathname === '/api/lendings/1/serials') {
      const payload = JSON.parse(request.postData); submitted.push(payload);
      if (payload.serial_numbers[0] === payload.serial_numbers[1]) return await fulfill(requestId, {message: 'SN barang pinjaman tidak boleh duplikat.'}, 422);
      serials = payload.serial_numbers; numbers = payload.product_numbers;
      return await fulfill(requestId, loan());
    }
    await fulfill(requestId, []);
  } catch (error) {errors.push(String(error)); await call('Fetch.failRequest', {requestId, errorReason: 'Failed'});}
});
const evaluate = async expression => {
  const result = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails)); return result.result.value;
};
const until = async (expression, name) => {
  for (let i = 0; i < 100; i++) {if (await evaluate(expression)) return; await new Promise(resolve => setTimeout(resolve, 100));}
  throw new Error('Timed out: '+name);
};
const setValue = (selector, value) => evaluate(`(() => {const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(value)}; input.dispatchEvent(new Event('input', {bubbles: true}));})()`);
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale', 'id')"});
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`}]});
  await call('Emulation.setDeviceMetricsOverride', {width: 1280, height: 1000, deviceScaleFactor: 1, mobile: false});
  await call('Page.navigate', {url: `${origin}/dashboard/deliveries`});
  await until(`document.body.innerText.includes('LND-TEST')`, 'lending shipment row');
  assert.equal(await evaluate(`[...document.querySelectorAll('tbody button')].find(button => button.innerText === 'Nomor Seri').disabled`), false);
  await evaluate(`[...document.querySelectorAll('tbody button')].find(button => button.innerText === 'Nomor Seri').click()`);
  await until(`!!document.querySelector('#lending-serial-1')`, 'lending serial input');
  assert.equal(await evaluate(`document.body.innerText.includes('Peminjam Test')`), true);
  await evaluate(`document.querySelector('form').requestSubmit()`);
  assert.equal(submitted.length, 0, 'Every loaned unit needs a serial');
  await setValue('#lending-serial-0', '000001'); await setValue('#lending-serial-1', '000001');
  await setValue('#lending-number-0', '000-PN-1');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('tidak boleh duplikat')`, 'duplicate serial error');
  assert.equal(await evaluate(`document.querySelector('#lending-serial-0').value`), '000001');
  await setValue('#lending-serial-1', '000002');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('berhasil disimpan')`, 'lending serial saved');
  assert.deepEqual(submitted[1], {serial_numbers: ['000001', '000002'], product_numbers: ['000-PN-1', null]});
  const screenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await writeFile('storage/framework/testing/lending-serials.png', Buffer.from(screenshot.data, 'base64'));
  await evaluate(`document.body.replaceChildren()`); await call('Page.reload'); await until(`!!document.querySelector('#lending-serial-1')`, 'reload saved serials');
  assert.equal(await evaluate(`document.querySelector('#lending-serial-1').value`), '000002');
  shipping = 'shipped'; await evaluate(`document.body.replaceChildren()`); await call('Page.reload'); await until(`!!document.querySelector('#lending-serial-1')`, 'dispatched lending');
  assert.equal(await evaluate(`document.querySelector('#lending-serial-0').disabled`), true);
  assert.equal(await evaluate(`document.querySelector('input[type=file]').disabled`), true);
  role = 'viewer'; shipping = 'preparing'; await evaluate(`document.body.replaceChildren()`); await call('Page.reload'); await until(`!!document.querySelector('#lending-serial-1')`, 'viewer access');
  assert.equal(await evaluate(`document.querySelector('#lending-serial-0').disabled`), true);
  assert.deepEqual(errors, []);
  console.log('PASS: enabled lending Serial Number action, two unit inputs, nullable product numbers, errors/retry, persistence, and dispatch/viewer locks. No real API records changed.');
} finally {ws.close(); await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);}
