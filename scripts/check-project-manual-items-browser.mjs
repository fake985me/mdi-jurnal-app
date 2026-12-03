import assert from 'node:assert/strict';

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
let nextId=2;
const project={id:1,type:'installation',status:'active',project_name:'Manual project test',project_code:'PRJ-MANUAL',client_name:'Client',client_contact:'08123456789',project_location:'Site',start_date:'2026-11-24',tasks:[],progress_logs:[],legacy_transfers:[],items:[{id:1,product_id:1,product:{title:'Router'},quantity:2,unit_price:300,total_price:600,serial_numbers:[],transfers:[]}],materials:[{id:1,name:'Existing Rack',unit:'Unit',quantity_planned:1,unit_price:1200000,total_price:1200000,status:'pending',quantity_received:0,quantity_installed:0}]};
const sync=()=>{project.item_register=[...project.items.map(i=>({...i,register_key:'item-'+i.id,source_type:'inventory',unit:'pcs'})),...project.materials.map(m=>({id:m.id,project_material_id:m.id,register_key:'material-'+m.id,source_type:'material',description:m.name,unit:m.unit,quantity:m.quantity_planned,unit_price:m.unit_price,total_price:m.total_price,serial_numbers:[],transfers:[]}))];project.total_value=project.items.reduce((sum,i)=>sum+i.total_price,0)+project.materials.reduce((sum,m)=>sum+m.total_price,0);};sync();
Object.assign(project,{delivery_progress:100,installation_progress:100,progress_management:{delivery:'installation_report',installation:'installation_report'}});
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



    if(url.pathname==='/api/user')return await fulfill(requestId,{id:1,name:'Project Test',role:'admin'});
    if(url.pathname==='/api/customers')return await fulfill(requestId,[{id:1,name:'Client',phone:'08123456789',address:'Customer office'}]);
    if(url.pathname==='/api/sales-people')return await fulfill(requestId,[{id:1,name:'Sales',active:true}]);
    if(url.pathname==='/api/products'){assert.equal(request.method,'GET');return await fulfill(requestId,{data:[{id:1,title:'Router',stock:10,price:300}]});}
    if(url.pathname==='/api/project-investments'&&request.method==='POST'){
      const body=JSON.parse(request.postData);writes.push({path:url.pathname,body});
      for(const row of body.items)if(row.manual_item)project.materials.push({id:nextId++,name:row.manual_item.name,unit:row.manual_item.unit,quantity_planned:row.quantity,unit_price:row.unit_price,total_price:row.quantity*row.unit_price,status:'pending',quantity_received:0,quantity_installed:0});
      sync();return await fulfill(requestId,project,201);
    }
    if(url.pathname==='/api/project-investments/1'){sync();return await fulfill(requestId,project);}
    if(url.pathname.endsWith('/items-detail'))return await fulfill(requestId,{project,changes:[]});
    if(url.pathname.endsWith('/tasks'))return await fulfill(requestId,{tasks:[],stats:{total:0}});
    if(url.pathname==='/api/project-investments/1/materials'){
      if(request.method==='POST'){const body=JSON.parse(request.postData);writes.push({path:url.pathname,body});const material={...body,id:nextId++,total_price:body.quantity_planned*body.unit_price,status:'pending',quantity_received:0,quantity_installed:0};project.materials.push(material);sync();return await fulfill(requestId,material,201);}
      return await fulfill(requestId,{materials:project.materials,stats:{total_count:project.materials.length,pending:project.materials.length}});
    }
    if(url.pathname.startsWith('/api/project-materials/')&&request.method==='PUT'){const body=JSON.parse(request.postData);writes.push({path:url.pathname,body});const material=project.materials.find(m=>m.id===Number(url.pathname.split('/').at(-1)));Object.assign(material,body);material.total_price=material.quantity_planned*material.unit_price;sync();return await fulfill(requestId,material);}
    if(request.method!=='GET')throw Error('Unexpected mutation '+url.pathname);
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
const tab=async name=>{await until(`[...document.querySelectorAll('main nav button')].some(e=>e.innerText.startsWith(${JSON.stringify(name)}))`,'tab '+name);return evaluate(`[...document.querySelectorAll('main nav button')].find(e=>e.innerText.startsWith(${JSON.stringify(name)})).click()`);};
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id')"});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/projects/new'});
  await until(`!!document.querySelector('[name=customer_id] option[value="1"]')`,'project create options');
  await set('[name=customer_id]',1);await set('[name=sales_person_id]',1);await set('[name=project_name]','Manual project');await set('[name=project_location]','Site');
  await evaluate(`[...document.querySelectorAll('label')].find(e=>e.innerText.includes('Barang manual / di luar stok')).querySelector('input').click()`);
  await set('[name=manual_name_0]','Manual cable');await set('[name=manual_unit_0]','Meter');
  await evaluate(`(()=>{const row=document.querySelector('[name=manual_name_0]').closest('.rounded-xl');const inputs=row.querySelectorAll('input[type=number]');for(const [i,v] of [10,2500].entries()){inputs[i].value=v;inputs[i].dispatchEvent(new Event('input',{bubbles:true}));}})()`);
  await evaluate(`document.querySelector('main form').requestSubmit()`);
  await until(`location.pathname==='/dashboard/projects/1' && document.querySelector('main')?.innerText.includes('Manual project test')`,'manual project created');
  assert.deepEqual(writes[0].body.items,[{quantity:10,unit_price:2500,manual_item:{name:'Manual cable',unit:'Meter'}}]);
  await tab('Item');
  await until(`document.querySelector('main .table-wrapper tbody')?.innerText.includes('Existing Rack')`,'existing materials visible in Items');
  const firstRows=await evaluate(`[...document.querySelector('main .table-wrapper tbody').rows].map(r=>r.innerText)`);
  assert.equal(firstRows.length,3);assert.ok(firstRows.some(t=>t.includes('Manual cable')));
  assert.ok(!firstRows.find(t=>t.includes('Existing Rack')).includes('Catat SN'));
  await evaluate(`[...document.querySelectorAll('main .card-header button')].find(e=>e.innerText.includes('Tambah')).click()`);
  await until(`!!document.querySelector('.fixed form')`,'add item dialog');
  await set('.fixed select','manual');await set('[name=manual_name]','Late ODP');await set('[name=manual_unit]','Unit');
  await evaluate(`(()=>{const inputs=document.querySelectorAll('.fixed input[type=number]');for(const [i,v] of [2,500000].entries()){inputs[i].value=v;inputs[i].dispatchEvent(new Event('input',{bubbles:true}));}})()`);
  await evaluate(`document.querySelector('.fixed form').requestSubmit()`);
  await until(`!document.querySelector('.fixed form') && document.querySelector('main .table-wrapper tbody')?.innerText.includes('Late ODP')`,'late manual item reflected');
  assert.ok(writes.some(w=>w.path==='/api/project-investments/1/materials'&&w.body.name==='Late ODP'));
  await evaluate(`[...document.querySelectorAll('main .table-wrapper tbody tr')].find(e=>e.innerText.includes('Late ODP')).querySelector('button').click()`);
  await until(`!!document.querySelector('.fixed form')`,'manual price form');
  await set('.fixed input[type=number]',550000);await evaluate(`document.querySelector('.fixed form').requestSubmit()`);
  await until(`!document.querySelector('.fixed form') && document.querySelector('main .table-wrapper tbody')?.innerText.includes('550.000')`,'price refreshed');
  assert.ok(writes.some(w=>w.path==='/api/project-materials/3'&&w.body.unit_price===550000));
  await evaluate(`[...document.querySelectorAll('main .table-wrapper tbody tr')].find(e=>e.innerText.includes('Late ODP')).querySelectorAll('button')[1].click()`);
  await until(`[...document.querySelectorAll('main nav button')].find(e=>e.innerText.startsWith('Material'))?.classList.contains('text-purple-600')`,'manage material opens Materials tab');
  await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('Manual project test')`,'project reload');await tab('Item');
  await until(`document.querySelector('main .table-wrapper tbody')?.innerText.includes('Late ODP')`,'materials remain in Items after reload');
  assert.equal(await evaluate(`document.querySelector('main .table-wrapper tbody').rows.length`),4);
  await tab('Ringkasan');
  assert.equal(await evaluate(`[...document.querySelectorAll('main .text-lg.font-bold')].filter(e=>e.innerText==='100%').length`),2,'Both overview stages use synchronized progress');
  await tab('Progres');
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('main input[type=range]')].map(e=>({value:e.value,disabled:e.disabled}))`),[{value:'100',disabled:true},{value:'100',disabled:true}]);
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('Progres otomatis mengikuti perhitungan laporan RAB')`));
  assert.ok(!await evaluate(`[...document.querySelectorAll('main button')].some(e=>e.innerText.includes('Simpan Update'))`));
  project.installation_progress=45;project.progress_management.installation='manual';
  await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('Manual project test')`,'fallback project loaded');await tab('Progres');
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('main input[type=range]')].map(e=>({value:e.value,disabled:e.disabled}))`),[{value:'100',disabled:true},{value:'45',disabled:false}]);
  assert.deepEqual(errors,[]);
  console.log('PASS manual project items and prices, synchronized overview and progress tab, calculated progress locked, manual fallback available, and reload');
}finally{ws.close();await fetch('http://127.0.0.1:9338/json/close/'+target.id);}

