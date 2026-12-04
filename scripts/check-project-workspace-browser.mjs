import assert from 'node:assert/strict';
const origin = 'http://127.0.0.1:8000', writes = [], errors = [];
const materials = [
  {id: 1, name: 'Rack 42U', unit: 'Unit', quantity_planned: 1, quantity_received: 1, quantity_installed: 0, unit_price: 1000, total_price: 1000, status: 'received'},
  {id: 2, name: 'Rack 42U', unit: 'Unit', quantity_planned: 1, quantity_received: 0, quantity_installed: 0, unit_price: 200, total_price: 200, is_service: true, status: 'pending'},
  {id: 3, name: 'Testing', unit: 'Lot', quantity_planned: 1, quantity_received: 0, quantity_installed: 0, unit_price: 300, total_price: 300, is_service: true, status: 'pending'},
];
const project = {id: 1, project_code: 'WORKSPACE-TEST', project_name: 'Workspace fixture', type: 'installation', status: 'active',
  items: [], materials, item_register: [], progress_logs: [], total_value: 1500};
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence = 0, closing = false; const pending = new Map();
const call = (method,params={})=>new Promise((resolve,reject)=>{
  const id=++sequence; const timeout=setTimeout(()=>reject(new Error(method+' timeout')),15000);
  pending.set(id,message=>{clearTimeout(timeout);message.error?reject(new Error(JSON.stringify(message.error))):resolve(message.result);});
  ws.send(JSON.stringify({id,method,params}));
});
ws.addEventListener('message',async event=>{
  const message=JSON.parse(event.data);
  if(message.id){pending.get(message.id)?.(message);pending.delete(message.id);}
  if(message.method==='Runtime.exceptionThrown') errors.push(message.params.exceptionDetails);
  if(message.method!=='Fetch.requestPaused') return;
  if(closing) return;
  const {requestId,request}=message.params, path=new URL(request.url).pathname;
  let data=[];
  if(path==='/api/user') data={id:1,name:'Fixture',role:'superadmin'};
  else if(path==='/api/project-investments/1') data=project;
  else if(path.endsWith('/items-detail')) data={changes:[],items:[]};
  else if(path.endsWith('/materials')) data={materials,stats:{total_count:3}};
  else if(path.endsWith('/tasks')) data={tasks:[{id:1,title:'Install rack',status:'todo',priority:'medium'}],stats:{total:1,todo:1}};
  else if(request.method!=='GET'){
    const body=JSON.parse(request.postData||'{}');writes.push({path,body});
    if(path==='/api/project-materials/2'){Object.assign(materials[1],body);materials[1].total_price=body.unit_price;}
    else errors.push('Unexpected mutation: '+path);
    data=materials[1];
  }
  try {
    await call('Fetch.fulfillRequest',{requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(data)).toString('base64')});
  } catch(error) { if(!closing) errors.push(error.message); }
});
const evaluate=async expression=>{const result=await call('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});assert.ok(!result.exceptionDetails,JSON.stringify(result.exceptionDetails));return result.result.value;};
const until=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await new Promise(resolve=>setTimeout(resolve,100));}throw new Error('Timeout: '+expression);};
try {
  await call('Page.enable');await call('Runtime.enable');
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id')"});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/projects/1'});
  await until(`[...document.querySelectorAll('button')].some(button=>button.innerText.includes('Material & Tugas'))`);
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.innerText.includes('Material & Tugas')).click()`);
  await until(`document.querySelectorAll('[data-testid=project-material-table] tbody tr').length===2`);
  assert.equal(await evaluate(`document.querySelector('[data-testid=project-tasks]').getBoundingClientRect().height>0`),true);
  assert.equal(await evaluate(`document.querySelector('[data-testid=project-tasks]').innerText.includes('Install rack')`),true);
  assert.equal(await evaluate(`document.querySelector('[data-testid=project-material-table] tbody tr').innerText.includes('Rack 42U')`),true);
  assert.equal(await evaluate(`document.querySelectorAll('[data-testid=project-material-table] input[aria-label="Harga jasa / unit"]').length`),2);
  await evaluate(`(()=>{const input=document.querySelector('[data-testid=project-material-table] input[aria-label="Harga jasa / unit"]');input.value='250';input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  await until(`document.querySelector('[data-testid=project-material-table] input[aria-label="Harga jasa / unit"]').value==='250'`);
  for(let i=0;i<100 && !writes.length;i++) await new Promise(resolve=>setTimeout(resolve,50));
  assert.deepEqual(writes,[{path:'/api/project-materials/2',body:{unit_price:250}}]);
  assert.deepEqual(errors,[]);
  console.log('PASS combined tab, paired rows, standalone services, visible tasks and service price edit targeting. Mock API only.');
} finally {
  closing = true;
  for(const callback of pending.values()) callback({result:{}});
  pending.clear();
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));
  ws.close();await closed;await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
