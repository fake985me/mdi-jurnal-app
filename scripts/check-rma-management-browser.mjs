import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0, authenticated = true;
const pending = new Map(), errors = [], requests = [];
const call = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++sequence;
  const timeout = setTimeout(() => {pending.delete(id); reject(new Error(`${method} timed out`));}, 15000);
  pending.set(id, message => {
    clearTimeout(timeout);
    message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);
  });
  ws.send(JSON.stringify({id, method, params}));
});
const fulfill = (requestId, value, responseCode = 200) => call('Fetch.fulfillRequest', {
  requestId, responseCode, responseHeaders: [{name: 'Content-Type', value: 'application/json'}],
  body: Buffer.from(JSON.stringify(value)).toString('base64'),
});
ws.addEventListener('message', async event => {
  const message = JSON.parse(event.data);
  if (message.id) {pending.get(message.id)?.(message); pending.delete(message.id);}
  if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'warning') errors.push(message.params);
  if (message.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = message.params;
  try {
    const url = new URL(request.url);
    requests.push(url.pathname + url.search);
    assert.equal(request.method, 'GET', 'This check must not submit mutations');
    if (url.pathname === '/api/user') return await fulfill(requestId,
      authenticated ? {id: 1, name: 'Browser Test', role: 'superadmin'} : {message: 'Unauthenticated.'}, authenticated ? 200 : 401);
    if (url.pathname === '/api/rmas/sales-with-warranty') return await fulfill(requestId, []);
    if (url.pathname === '/api/rmas') return await fulfill(requestId, {
      data: [{id: 1, rma_code: 'RMA-REGRESSION', status: 'pending', quantity: 1,
        reason: 'warranty_claim', customer_name: 'Test Customer', product: {title: 'Test Product'},
        claim_summary: {serial_number: 'TEST-SN'}, claim_details: {notes: 'Test damage'}}],
      total: 1, from: 1, to: 1, current_page: 1,
    });
    if (url.pathname === '/api/rma-shipments') return await fulfill(requestId, {
      data: [{id: 1, shipment_code: 'SHIP-REGRESSION', status: 'pending', quantity: 1,
        recipient_name: 'Test Recipient', product: {title: 'Test Product'}, rma: {rma_code: 'RMA-REGRESSION'}}],
      total: 1, from: 1, to: 1, current_page: 1,
    });
    await fulfill(requestId, []);
  } catch (error) {
    errors.push(String(error));
    await call('Fetch.failRequest', {requestId, errorReason: 'Failed'});
  }
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  assert.ok(!response.exceptionDetails, JSON.stringify(response.exceptionDetails));
  return response.result.value;
};
const until = async (expression, label) => {
  for (let i = 0; i < 100; i++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${label}`);
};
try {
  await call('Page.enable');
  await call('Runtime.enable');
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`}]});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "window.open=url=>{window.openedUrl=url;};"});
  await call('Page.navigate', {url: `${origin}/dashboard/rmas`});
  await until(`document.querySelector('[role=tabpanel]')?.innerText.includes('RMA-REGRESSION')`, 'claims list');
  assert.equal(await evaluate(`document.querySelectorAll('[role=tab]').length`), 2);
  assert.equal(await evaluate(`document.querySelector('[role=tabpanel] h2') === null`), true, 'Embedded claims should hide their standalone heading');
  await evaluate(`document.querySelector('[role=tabpanel] > div > div button').click()`);
  assert.equal(await evaluate('window.openedUrl'), '/dashboard/rmas?create=1');
  for (const query of ['1', 'true']) {
    await call('Page.navigate', {url: `${origin}/dashboard/rmas?create=${query}`});
    await until(`!!document.querySelector('.tab-form form')`, 'create RMA form');
    assert.equal(await evaluate(`getComputedStyle(document.querySelector('.form-page > div')).display`), 'none');
    assert.equal(await evaluate(`document.querySelectorAll('.tab-form form').length`), 1);
    await evaluate(`document.querySelector('.tab-form .btn-secondary').click()`);
    await until(`location.search === '' && document.querySelector('[role=tabpanel]')?.innerText.includes('RMA-REGRESSION')`, 'cancel returns to claims');
  }
  await evaluate(`(() => {const input = document.querySelector('[role=tabpanel] input[type=text]'); input.value = 'search-probe'; input.dispatchEvent(new Event('input', {bubbles:true}));})()`);
  await until(`document.querySelector('[role=tabpanel] tbody')?.innerText.includes('RMA-REGRESSION')`, 'filtered list');
  assert.ok(requests.some(url => url.startsWith('/api/rmas?') && url.includes('search=search-probe')));
  await evaluate(`document.querySelector('#rma-tab-shipments').click()`);
  await until(`document.querySelector('[role=tabpanel]')?.innerText.includes('SHIP-REGRESSION')`, 'shipment tab');
  assert.equal(await evaluate(`new URL(location.href).searchParams.get('tab')`), 'shipments');
  await evaluate(`document.querySelector('#rma-tab-shipments').dispatchEvent(new KeyboardEvent('keydown', {key:'Home', bubbles:true}))`);
  await until(`document.querySelector('#rma-tab-claims')?.getAttribute('aria-selected') === 'true' && document.activeElement?.id === 'rma-tab-claims'`, 'keyboard tab selection');
  await call('Page.navigate', {url: `${origin}/dashboard/rma-shipments?search=legacy&status=pending`});
  await until(`document.querySelector('[role=tabpanel]')?.innerText.includes('SHIP-REGRESSION')`, 'legacy shipment URL');
  assert.equal(await evaluate('location.pathname'), '/dashboard/rmas');
  assert.equal(await evaluate(`new URL(location.href).searchParams.get('search')`), 'legacy');
  assert.ok(requests.some(url => url.startsWith('/api/rma-shipments?') && url.includes('search=legacy') && url.includes('status=pending')));
  await call('Page.reload');
  await until(`document.querySelector('[role=tabpanel]')?.innerText.includes('SHIP-REGRESSION')`, 'shipment tab after reload');
  authenticated = false;
  await call('Page.navigate', {url: `${origin}/dashboard/rmas`});
  await until(`location.pathname === '/login' && !!document.querySelector('input[type=email]')`, 'expired session redirects to login');
  assert.deepEqual(errors, [], 'Navigation must not produce runtime exceptions');
  console.log('PASS RMA claims, create tab and query variants, cancel, filtering, shipment tab, keyboard navigation, legacy URL, reload, and expired-session redirect; no Vue warnings. Mock API only.');
} finally {
  const closed = new Promise(resolve => ws.addEventListener('close', resolve, {once:true}));
  ws.close();
  await closed;
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
