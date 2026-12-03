import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// API fixtures only affect this tab; no production or development records are changed.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
let resolution = 'replace', status = 'pending', failNext = true;
const fixture = () => ({id: 1, rma_id: 1, product: {title: 'Router Test'}, quantity: 2, status,
  rma: {id: 1, status: 'processed', resolution, serial_number: 'OLD-A, OLD-B', condition: '', sale: {invoice_number: 'INV-TEST'}},
  damaged_serial_numbers: null, damage_notes: null, serial_numbers: []});
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0; const pending = new Map(), submissions = [], errors = [];
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence; const timeout = setTimeout(() => {pending.delete(id); reject(new Error(method+' timed out'));}, 15000);
  pending.set(id, message => {clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);});
  ws.send(JSON.stringify({id, method, params}));
});
const fulfill = (requestId, data, responseCode = 200) => call('Fetch.fulfillRequest', {requestId, responseCode,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(data)).toString('base64')});
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) {pending.get(message.id)?.(message); pending.delete(message.id);}
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = message.params;
  try {
    const url = new URL(request.url);
    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'Browser Test', role: 'staff'});
    if (url.pathname === '/api/rma-shipments/1') return await fulfill(requestId, fixture());
    if (url.pathname === '/api/rma-shipments/1/serials') {
      const data = JSON.parse(request.postData); submissions.push(data);
      if (failNext) {failNext = false; return await fulfill(requestId, {message: 'SN barang rusak harus sesuai klaim RMA.'}, 422);}
      return await fulfill(requestId, {shipment: {...fixture(), damaged_serial_numbers: data.damaged_serial_numbers,
        damage_notes: data.damage_notes, serial_numbers: data.serial_numbers || data.damaged_serial_numbers, product_numbers: data.product_numbers ?? null}});
    }
    await fulfill(requestId, []);
  } catch (error) {errors.push(String(error)); await call('Fetch.failRequest', {requestId, errorReason: 'Failed'});}
});
const evaluate = async expression => {
  const result = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails)); return result.result.value;
};
const until = async (expression, label) => {
  for (let i = 0; i < 100; i++) {if (await evaluate(expression)) return; await new Promise(resolve => setTimeout(resolve, 100));}
  throw new Error('Timed out: '+label);
};
const setValue = (selector, value) => evaluate(`(() => {const input=document.querySelector(${JSON.stringify(selector)}); input.value=${JSON.stringify(value)}; input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
const navigate = async () => {
  await call('Page.navigate', {url: `${origin}/dashboard/deliveries/rma-1/serial-numbers`});
  await until(`!!document.querySelector('#damaged-serials')`, 'RMA shipping fields');
};
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale', 'id')"});
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`}]});
  await call('Emulation.setDeviceMetricsOverride', {width: 1280, height: 1000, deviceScaleFactor: 1, mobile: false});
  await navigate();
  assert.equal(await evaluate(`document.querySelector('#damaged-serials').value`), 'OLD-A\nOLD-B');
  assert.equal(await evaluate(`document.querySelector('#damage-notes').required`), true);
  assert.equal(await evaluate(`document.querySelector('#outgoing-serials').required`), true);
  await evaluate(`document.querySelector('form').requestSubmit()`);
  assert.equal(submissions.length, 0, 'Required damage notes and replacement SN prevent submission');
  await setValue('#damage-notes', 'Port LAN rusak'); await setValue('#outgoing-serials', 'NEW-A\nNEW-B');
  await setValue('#rma-product-numbers', '0000-PN-A\n');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('SN barang rusak harus sesuai klaim RMA.')`, 'server validation error');
  assert.equal(await evaluate(`document.querySelector('#damage-notes').value`), 'Port LAN rusak');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('berhasil disimpan')`, 'replacement save');
  assert.deepEqual(submissions[1], {damaged_serial_numbers: ['OLD-A', 'OLD-B'], damage_notes: 'Port LAN rusak', serial_numbers: ['NEW-A', 'NEW-B'], product_numbers: ['0000-PN-A', null]});
  const screenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await writeFile('storage/framework/testing/rma-shipping-serials.png', Buffer.from(screenshot.data, 'base64'));
  resolution = 'repair'; await navigate();
  assert.equal(await evaluate(`!!document.querySelector('#outgoing-serials')`), false);
  await setValue('#damage-notes', 'Konektor rusak, telah diperbaiki');
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.body.innerText.includes('berhasil disimpan')`, 'repair save');
  assert.deepEqual(submissions[2], {damaged_serial_numbers: ['OLD-A', 'OLD-B'], damage_notes: 'Konektor rusak, telah diperbaiki'});
  status = 'shipped'; await navigate();
  assert.equal(await evaluate(`document.querySelector('#damaged-serials').disabled`), true);
  assert.equal(await evaluate(`document.querySelector('input[type=file]').disabled`), true);
  assert.deepEqual(errors, []);
  console.log('PASS: original serial prefilling, required damage notes, replacement SN entry, retained input after error, repair serial identity, and post-dispatch locks. No real API records changed.');
} finally {
  ws.close(); await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
