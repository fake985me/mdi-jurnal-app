import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const asset={id:1,asset_code:'AST-SCHEDULE',name:'Laptop Lenovo',purchase_price:18000000,current_value:18000000,accumulated_depreciation:0,residual_value:400000,useful_life_months:36,depreciation_method:'straight_line',depreciation_start_date:'2026-11-24',purchase_date:'2026-11-19',status:'in_use',condition:'fair',depreciations:[]};
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0, failEdit = false;
const pending = new Map(), errors = [], posts = [], saves = [];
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



    if(url.pathname==='/api/user')return await fulfill(requestId,{id:1,name:'Asset Test',role:'admin'});
    if(url.pathname==='/api/assets/filter-options')return await fulfill(requestId,{categories:[],locations:[],products:[],purchase_items:[]});
    if (['/api/assets', '/api/assets/1'].includes(url.pathname) && ['POST', 'PUT'].includes(request.method)) {
      saves.push({ method: request.method, body: JSON.parse(request.postData) });
      return await fulfill(requestId, asset);
    }
    if(url.pathname==='/api/assets')return await fulfill(requestId,{data:[asset],total:1,from:1,to:1,current_page:1,summary:{count:1,cost:18000000,depreciation:0,book_value:18000000}});
    if(url.pathname==='/api/assets/1')return await fulfill(requestId,failEdit ? {message:'Fixture load failure'} : asset, failEdit ? 404 : 200);
    if(url.pathname==='/api/assets/1/depreciate'){posts.push(JSON.parse(request.postData));return await fulfill(requestId,{posted:0,asset});}
    if(request.method!=='GET')throw Error('Unexpected write '+url.pathname);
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
try{
  await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id');window.open=url=>{window.openedUrl=url;};"});
  await call('Page.navigate',{url:origin+'/dashboard/assets'});
  await until(`document.querySelector('main tbody')?.innerText.includes('AST-SCHEDULE')`,'asset list');
  await evaluate(`document.querySelector('main tbody button').click()`);
  await until(`!!document.querySelector('[data-testid=depreciation-schedule]')`,'schedule');
  const schedule=await evaluate(`document.querySelector('[data-testid=depreciation-schedule]').innerText`);
  assert.ok(schedule.includes('30/11/2026'),schedule);assert.ok(schedule.includes('488.888,89'),schedule);
  await evaluate(`[...document.querySelectorAll('[role=dialog] button')].find(e=>e.innerText==='Catat penyusutan').click()`);
  await evaluate(`(()=>{const e=document.querySelector('[role=dialog] form input[type=date]');e.value='2026-11-25';e.dispatchEvent(new Event('input',{bubbles:true}));document.querySelector('[role=dialog] form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));})()`);
  await until(`document.querySelector('[role=dialog]')?.innerText.includes('Belum ada periode baru yang berakhir')`,'no due period explanation');
  assert.equal(posts.length,1);assert.equal(posts[0].as_of,'2026-11-25');assert.deepEqual(errors,[]);
  await call('Page.navigate',{url:origin+'/dashboard/assets'});
  await until(`document.querySelector('main tbody')?.innerText.includes('AST-SCHEDULE')`,'asset list');
  await evaluate(`[...document.querySelectorAll('main tbody button')].find(button=>button.textContent.trim()==='Ubah').click()`);
  assert.equal(await evaluate('window.openedUrl'), '/dashboard/assets?edit=1');
  await call('Page.navigate',{url:origin+'/dashboard/assets?create=1'});
  await until(`!!document.querySelector('.tab-form form')`,'create form');
  assert.equal(await evaluate(`document.querySelector('.tab-form input[required]').value`),'');
  await evaluate(`document.querySelector('.tab-form form button[type=button]').click()`);
  await until(`!!document.querySelector('.product-modal')`,'quick product modal');
  assert.equal(await evaluate(`getComputedStyle(document.querySelector('.product-modal')).display`),'flex');
  await evaluate(`document.querySelector('.product-modal .btn-secondary').click()`);
  await evaluate(`(()=>{const e=document.querySelector('.tab-form input[required]');e.value='Fixture New Asset';e.dispatchEvent(new Event('input',{bubbles:true}));document.querySelector('.tab-form form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));})()`);
  await until(`location.search === '' && !!document.querySelector('main tbody')`,'saved create returns to list');
  assert.equal(saves[0].method,'POST');assert.equal(saves[0].body.name,'Fixture New Asset');
  await call('Page.navigate',{url:origin+'/dashboard/assets?edit=1'});
  await until(`document.querySelector('.tab-form input[required]')?.value === 'Laptop Lenovo'`,'loaded edit form');
  await evaluate(`document.querySelector('.tab-form form').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))`);
  await until(`location.search === '' && !!document.querySelector('main tbody')`,'saved edit returns to list');
  assert.equal(saves[1].method,'PUT');assert.equal(saves[1].body.name,'Laptop Lenovo');
  failEdit = true;
  await call('Page.navigate',{url:origin+'/dashboard/assets?edit=1'});
  await until(`document.querySelector('.tab-form [role=alert]')?.innerText.includes('Fixture load failure')`,'failed edit is visible');
  assert.equal(await evaluate(`document.querySelector('.tab-form button[type=submit]').disabled`),true);
  await evaluate(`document.querySelector('.tab-form .btn-secondary').click()`);
  await until(`location.search === '' && !!document.querySelector('main tbody')`,'cancel returns to list');
  assert.deepEqual(errors,[]);
  console.log('PASS depreciation schedule, create/edit tabs and saves, quick product modal visibility, failed edit protection, cancel, and no Vue warnings. Mock API only.');
}finally{
  const closed = new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));
  ws.close();await closed;await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
