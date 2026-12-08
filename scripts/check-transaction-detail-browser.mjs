import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const payment = {id:1,payable_type_label:'purchase',payable_reference:'PO-DETAIL-BROWSER',payable_party:'Supplier Browser',
  reference_number:'PAY-DETAIL',payment_date:'2026-11-24',payment_type:'dp',amount:200,tax_amount:22,tax_type:'ppn',tax_rate:11,
  method:'transfer',status:'paid',user:{name:'Administrator Test'},bank_account:{bank_name:'Bank Test',account_number:'123456'},
  notes:'Purchase note',payable:{total_amount:1450,items:[
    {id:1,product_id:1,product:{title:'Router Browser',sku:'ROUTER-01'},quantity:2,unit_price:500,subtotal:1000},
    {id:2,product_id:null,product:null,description:'Custom cable Browser',quantity:3,unit_price:150,subtotal:450}]}};
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map(), errors = [], listQueries = [];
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



    assert.equal(request.method,'GET','This check must never mutate application records');
    if (url.pathname === '/api/payments') {
      listQueries.push(url.searchParams.toString());
      return await fulfill(requestId,{data:[payment],total:1,current_page:2,from:1,to:1});
    }
    if (url.pathname === '/api/payments/1') return await fulfill(requestId,payment);
    if (url.pathname === '/api/payments/2') return await fulfill(requestId,{...payment,id:2,payable_type_label:'expense',payable:{expense_number:'EXP-TEST'},payable_reference:'EXP-TEST'});
    if (url.pathname === '/api/payments/404') return await fulfill(requestId,{message:'Not found'},404);
    if (url.pathname === '/api/payments/500') return await fulfill(requestId,{message:'Error'},500);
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
try {
  await call('Page.enable'); await call('Runtime.enable');
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id')"});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions?search=PAY&status=paid&page=2'});
  await until(`document.querySelector('main tbody')?.innerText.includes('PO-DETAIL-BROWSER')`,'transaction list');
  await evaluate(`document.querySelector('main tbody a').click()`);
  await until(`location.pathname.endsWith('/transactions/1') && document.querySelector('main')?.innerText.includes('Custom cable Browser')`,'detail route and line items');
  assert.equal(await evaluate(`document.querySelectorAll('[role=dialog]').length`),0,'Details must be a page');
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('Router Browser') && document.querySelector('main').innerText.includes('Bank Test 123456') && document.querySelector('main').innerText.includes('Administrator Test')`));
  assert.equal(await evaluate(`document.querySelectorAll('main tbody tr').length`),2);
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('Uang Muka')`));
  await evaluate(`window.__transactionBeforeReload = true`);
  await call('Page.reload');
  await until(`!window.__transactionBeforeReload && document.querySelector('main')?.innerText.includes('Custom cable Browser')`,'refresh retains detail');
  assert.ok(await evaluate(`document.documentElement.scrollWidth <= innerWidth`),'No horizontal document overflow');
  await evaluate(`document.querySelector('main a.btn-secondary').click()`);
  await until(`location.pathname.endsWith('/transactions') && document.querySelector('main tbody')?.innerText.includes('PO-DETAIL-BROWSER')`,'back to list');
  assert.ok(listQueries.some(q=>new URLSearchParams(q).get('search')==='PAY' && new URLSearchParams(q).get('status')==='paid' && new URLSearchParams(q).get('page')==='2'));
  assert.equal(await evaluate(`document.querySelector('main input[type=search]').value`),'PAY');
  await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions/2'});
  await until(`document.querySelector('main')?.innerText.includes('EXP-TEST')`,'expense detail');
  assert.equal(await evaluate(`document.querySelectorAll('main table').length`),0,'Non-item transactions remain usable');
  await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions/404'});
  await until(`document.querySelector('[role=alert]')?.innerText.includes('tidak ditemukan')`,'not found state');
  await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions/500'});
  await until(`document.querySelector('[role=alert]')?.innerText.includes('Gagal memuat')`,'error state');
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en')"});
  await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions/1'});
  await until(`document.querySelector('main')?.innerText.includes('Payment information')`,'English detail');
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('Custom cable Browser') && document.querySelector('main').innerText.includes('Down Payment')`));
  assert.deepEqual(errors,[],'No runtime errors');
  console.log('PASS transaction detail page, manual/catalog items, payment metadata, reload, back filters/page, non-item transactions, 404/server errors, Indonesian/English');
} finally {
  ws.close(); await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
