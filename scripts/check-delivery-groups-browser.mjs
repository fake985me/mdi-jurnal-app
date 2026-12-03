import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
let role='admin',group=null,nextGroup=1;
const rows=[{id:'sale-10',number:'INV-GROUP-TEST',type:'Penjualan',delivery_id:7,items:[{product:'H660GM-A',quantity:100}],tracking_number:'TRK-INTERNAL'},{id:'material-1',number:'PROJECT / MAT-1',type:'Material Proyek',items:[{product:'Rack 42U',quantity:1}]},{id:'lending-2',number:'LND-GROUP-TEST',type:'Peminjaman',items:[{product:'Loan router',quantity:2}]},{id:'rma-8',number:'RMA-DELIVERED',type:'Pengiriman RMA',status:'delivered',items:[{product:'RMA unit',quantity:1}]}].map(row=>({status:'preparing',party:'Customer Test',destination:'Project site',contact:'081234',courier:'Courier Test',attachments:[],date:'2026-11-25',route:'/dashboard/projects/1',...row}));
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map(), errors = [], writes = [];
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



    if(url.pathname==='/api/user')return await fulfill(requestId,{id:1,name:'Shipment Test',role});
    if(url.pathname==='/api/delivery-requests'){
      let data=rows;
      if(group&&!group.dissolved_at)data=[rows[3],{id:'shipment-'+group.id,number:group.number,type:'Pengiriman Gabungan',party:group.recipient,status:group.status,destination:group.destination,items:group.members.flatMap(m=>m.items),attachments:[],date:'2026-11-25',courier:group.courier,tracking_number:group.tracking_number}];
      return await fulfill(requestId,{data,total:data.length,current_page:1,from:1,to:data.length});
    }
    if(url.pathname==='/api/delivery-groups'&&request.method==='POST'){
      const body=JSON.parse(request.postData);writes.push({path:url.pathname,body});
      group={...body,id:nextGroup++,number:'SHIP-GRP-TEST',status:'preparing',allowed_statuses:['preparing','shipped','in_transit','cancelled'],dissolved_at:null,members:body.request_keys.map(key=>({...rows.find(r=>r.id===key)})),attachments:[]};
      return await fulfill(requestId,group,201);
    }
    if(url.pathname.startsWith('/api/delivery-groups/')){
      if(request.method==='GET')return await fulfill(requestId,group);
      const body=request.postData?JSON.parse(request.postData):{};writes.push({path:url.pathname,body});
      if(url.pathname.endsWith('/dissolve')){group.dissolved_at='2026-11-25';return await fulfill(requestId,{message:'Separated'});}
      Object.assign(group,body);group.allowed_statuses=body.status==='shipped'?['shipped','in_transit','delivered','cancelled']:['delivered'];group.members.forEach(m=>m.status=body.status);return await fulfill(requestId,group);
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
const set=(selector,value)=>evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));})()`);
const combine=async()=>{
  await evaluate(`document.querySelector('main thead input[type=checkbox]').click()`);
  await evaluate(`[...document.querySelectorAll('main button')].find(e=>e.innerText==='Gabungkan pengiriman').click()`);
  await until(`!!document.querySelector('[data-testid=combine-shipments]')`,'combine form');
  await evaluate(`document.querySelector('[data-testid=combine-shipments]').requestSubmit()`);
  await until(`!!document.querySelector('[data-testid=group-status]')`,'group detail page');
};
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id');window.confirm=()=>true"});
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/deliveries'});
  await until(`document.querySelector('main tbody')?.innerText.includes('INV-GROUP-TEST')`,'delivery list');
  assert.equal(await evaluate(`document.querySelectorAll('main tbody input[type=checkbox]:not(:disabled)').length`),3,'All preparing types eligible, including sales with internal tracking references');
  await combine();
  assert.deepEqual(writes[0].body.request_keys,['sale-10','material-1','lending-2']);
  assert.equal(await evaluate(`document.querySelectorAll('main tbody tr').length`),3);
  assert.equal(await evaluate(`document.querySelectorAll('[role=dialog]').length`),0);
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('Rack 42U') && document.querySelector('main').innerText.includes('Loan router')`));
  await evaluate(`[...document.querySelectorAll('main button')].find(e=>e.innerText==='Pisahkan semua pengiriman').click()`);
  await until(`location.pathname==='/dashboard/deliveries' && document.querySelectorAll('main tbody tr').length===4`,'separate back to individual deliveries');
  await combine();
  await set('[name=status]','shipped');await set('[name=tracking_number]','ONE-TRACK');
  await evaluate(`document.querySelector('[data-testid=group-status]').requestSubmit()`);
  await until(`document.querySelector('main')?.innerText.includes('ONE-TRACK') && ![...document.querySelectorAll('main button')].some(e=>e.innerText==='Pisahkan semua pengiriman')`,'group shipped');
  assert.ok(group.members.every(m=>m.status==='shipped'));
  assert.ok(await evaluate(`document.documentElement.scrollWidth<=innerWidth`));
  await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('ONE-TRACK')`,'reload');
  role='viewer';await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('SHIP-GRP-TEST')`,'viewer detail');
  assert.equal(await evaluate(`document.querySelectorAll('[data-testid=group-status]').length`),0);
  assert.deepEqual(errors,[]);
  console.log('PASS mixed-type selection, combine form, group detail, separate before dispatch, shared status/tracking, reload and viewer access');
}finally{ws.close();await fetch('http://127.0.0.1:9338/json/close/'+target.id);}
