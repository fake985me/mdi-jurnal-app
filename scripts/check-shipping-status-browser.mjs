import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
let firstList=true,failDetail=false;
const row={id:'material-3',number:'PROJECT / MAT-3',type:'Material Proyek',party:'Customer',items:[{product:'ODP 24 Core',quantity:10}],status:'cancelled',destination:'Latest address',notes:'Latest note',attachments:[],allowed_statuses:['cancelled','preparing']};
if(process.argv.includes('--installation-request')) Object.assign(row,{id:'installation-6',number:'PROJECT / REQ-6',route:'/dashboard/projects/1/installation',items:[{product:'Kabel DW 1 core',quantity:5000,unit:'Meter'}]});
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map(), errors = [], updates = [];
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



    if(url.pathname==='/api/user')return await fulfill(requestId,{id:1,name:'Shipping Test',role:'admin'});
    if(url.pathname==='/api/delivery-requests'){const displayed=firstList?{...row,status:'preparing',destination:'Stale address'}:row;firstList=false;return await fulfill(requestId,{data:[displayed],total:1,from:1,to:1,current_page:1});}
    if(url.pathname==='/api/delivery-requests/'+row.id){if(failDetail){failDetail=false;return await fulfill(requestId,{message:'Latest shipment unavailable'},500);}return await fulfill(requestId,row);}
    if(url.pathname==='/api/delivery-requests/'+row.id+'/status'){
      assert.equal(request.method,'PUT');const data=JSON.parse(request.postData);updates.push(data);Object.assign(row,data);
      row.allowed_statuses=data.status==='preparing'?['preparing','shipped','in_transit','cancelled']:data.status==='shipped'?['shipped','in_transit','delivered','cancelled']:['delivered'];
      return await fulfill(requestId,row);
    }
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
const open=async()=>{await evaluate(`[...document.querySelectorAll('main tbody button')].find(e=>e.innerText==='Status').click()`);await until(`!!document.querySelector('main .fixed form')`,'fresh status modal');};
const set=(selector,value)=>evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));})()`);
const save=async()=>{await evaluate(`document.querySelector('main .fixed form').requestSubmit()`);await until(`!document.querySelector('main .fixed form')`,'status saved');};
try{
  await call('Page.enable');await call('Runtime.enable');await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en')"});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/deliveries'});
  await until(`document.querySelector('main tbody')?.innerText.includes(${JSON.stringify(row.items[0].product)})`,'shipment list');
  if(process.argv.includes('--installation-request')) assert.ok(await evaluate(`document.querySelector('main tbody').innerText.includes('5000 Meter')`));
  await open();assert.equal(await evaluate(`document.querySelector('main .fixed select').value`),'cancelled','The modal must use the fresh status, not stale Preparing');
  assert.deepEqual(await evaluate(`[...document.querySelector('main .fixed select').options].map(o=>o.value)`),['cancelled','preparing']);
  assert.equal(await evaluate(`document.querySelector('main .fixed textarea').value`),'Latest address');
  await set('main .fixed select','preparing');await save();assert.equal(updates[0].status,'preparing');
  await open();assert.ok(!await evaluate(`[...document.querySelector('main .fixed select').options].some(o=>o.value==='delivered')`),'Cannot receive before dispatch');
  await set('main .fixed select','shipped');await save();
  await open();assert.ok(!await evaluate(`[...document.querySelector('main .fixed select').options].some(o=>o.value==='preparing')`),'Cannot regress a live shipment');
  await evaluate(`(()=>{const e=document.querySelectorAll('main .fixed textarea')[1];e.value='Metadata update';e.dispatchEvent(new Event('input',{bubbles:true}));})()`);await save();
  assert.equal(updates[2].status,'shipped');assert.equal(updates[2].notes,'Metadata update');
  failDetail=true;await evaluate(`[...document.querySelectorAll('main tbody button')].find(e=>e.innerText==='Status').click()`);
  await until(`document.querySelector('main')?.innerText.includes('Latest shipment unavailable')`,'load error');
  assert.equal(await evaluate(`document.querySelectorAll('main .fixed form').length`),0);
  assert.deepEqual(errors,[]);console.log('PASS fresh status loading, cancelled shipment reopening, forward status choices, metadata update and load-error handling');
}finally{const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;await fetch('http://127.0.0.1:9338/json/close/'+target.id);}
