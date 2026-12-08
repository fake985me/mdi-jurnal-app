import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map(), errors = [], productWrites = [], purchaseWrites = [];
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
  if (message.method !== 'Fetch.requestPaused') return;
  const {requestId, request} = message.params;
  try {
    const url = new URL(request.url);


    if (request.method === 'POST') {
      const body = JSON.parse(request.postData);
      if (url.pathname === '/api/products') {productWrites.push(body); return await fulfill(requestId, {id: 2, ...body}, 201);}
      if (url.pathname === '/api/purchases') {purchaseWrites.push(body); return await fulfill(requestId, {id: 99, ...body}, 201);}
      throw new Error('Unexpected mutation: ' + url.pathname);
    }
    if (url.pathname === '/api/products') return await fulfill(requestId, {data: [{id:1,title:'Router',brand:'Test',sku:'TEST',price:500}]});
    if (url.pathname === '/api/purchases') return await fulfill(requestId, {data: [], total: 0});

    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'Browser Test', role: 'superadmin'});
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
const set = (selector,value) => evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));})()`);
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Emulation.setDeviceMetricsOverride', {width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale','id');window.alert=()=>{}"});
  await call('Fetch.enable', {patterns:[{urlPattern: origin+'/api/*'}]});
  await call('Page.navigate', {url:origin+'/dashboard/purchases/create'});
  await until(`!!document.querySelector('select option[value="1"]')`, 'purchase form');
  assert.equal(await evaluate(`document.querySelector('select[name=purchase_destination]').value`), 'false', 'Default allocation is resale inventory');
  await set('select[name=purchase_destination]', 'true');
  await until(`!!document.querySelector('.bg-amber-50')`, 'asset allocation explanation');
  await set('select[name=purchase_destination]', 'false');
  await evaluate(`Array.from(document.querySelectorAll('button')).find(e=>e.innerText.includes('Produk Baru')).click()`);
  await until(`!!document.querySelector('.fixed form')`, 'quick product modal');
  await evaluate(`document.querySelector('.fixed input[type=checkbox]').click()`);
  await set('.fixed input:not([type])','Custom cable');
  await set('.fixed input[type=number]',150);
  await evaluate(`document.querySelector('.fixed form').requestSubmit()`);
  await until(`!document.querySelector('.fixed form')`, 'manual item added');
  assert.equal(productWrites.length,0,'Manual addition must not create a product');
  assert.equal(await evaluate(`document.querySelector('input[aria-label="Nama barang"]').value`),'Custom cable');
  await evaluate(`Array.from(document.querySelectorAll('button')).find(e=>e.innerText.includes('Tambah Item')).click()`);
  await until(`document.querySelectorAll('[data-testid=purchase-line-item]').length===2`, 'second row');
  await set('[data-testid=purchase-line-item] select', '1');
  await set('input[required]:not([type])', 'PO-MANUAL-BROWSER');
  await evaluate(`(() => {const form=document.querySelector('main form'); const inputs=[...form.querySelectorAll('input[required]:not([type])')]; const supplier=inputs.find(e=>e.value==='' && !e.hasAttribute('aria-label'));supplier.value='Supplier Test';supplier.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  await evaluate(`document.querySelector('main form').requestSubmit()`);
  await until(`location.pathname==='/dashboard/purchases'`, 'purchase saved');
  assert.equal(purchaseWrites.length,1);
  assert.deepEqual(purchaseWrites[0].items,[{quantity:1,unit_price:150,product_id:null,description:'Custom cable'},{quantity:1,unit_price:500,product_id:1,description:null}]);
  assert.equal(productWrites.length,0);
  await call('Page.navigate', {url:origin+'/dashboard/purchases/create'});
  await until(`!!document.querySelector('select option[value="1"]')`, 'new purchase form');
  await evaluate(`Array.from(document.querySelectorAll('button')).find(e=>e.innerText.includes('Produk Baru')).click()`);
  await until(`!!document.querySelector('.fixed form')`, 'catalog quick-add modal');
  assert.equal(await evaluate(`document.querySelector('.fixed input[type=checkbox]').checked`),true);
  await evaluate(`(() => {const inputs=document.querySelectorAll('.fixed input:not([type])');for(const [i,value] of ['Saved Router','Test Brand'].entries()){inputs[i].value=value;inputs[i].dispatchEvent(new Event('input',{bubbles:true}));}})()`);
  await set('.fixed input[type=number]',250);
  await evaluate(`document.querySelector('.fixed form').requestSubmit()`);
  await until(`!document.querySelector('.fixed form')`, 'catalog product saved');
  assert.equal(productWrites.length,1);
  assert.equal(productWrites[0].title,'Saved Router');
  assert.deepEqual(errors,[]);
  console.log('PASS manual quick-add creates no product; mixed manual/catalog purchase submits names, prices and IDs correctly; catalog quick-add still saves products');
} finally {
  ws.close(); await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
