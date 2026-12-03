import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';

// API fixtures only: never update real products.
const origin=process.argv[2]||'http://127.0.0.1:8000';
const target=await(await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws=new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0;
const pending=new Map(),errors=[];
const products=Array.from({length:20},(_,index)=>({id:index+25,module:'A',sku:'L3-S.00'+index,title:'V8607',subtitle:'Core Switch',brand:'dasan',stock:10,is_active:true,category_pairs:[{category_name:'SWITCH',sub_category_name:'BACKBONE'}],descriptions:'Core switch with a long description to verify bounded columns and consistent row alignment.',spec1:'60 port 40G/100G',spec2:'240 port 1G/10G',sort_order:index}));
const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,message=>message.error?reject(new Error(message.error.message)):resolve(message.result));ws.send(JSON.stringify({id,method,params}));});
ws.addEventListener('message',async event=>{
  const message=JSON.parse(event.data);
  if(message.id){pending.get(message.id)?.(message);pending.delete(message.id);}
  if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails);
  if(message.method!=='Fetch.requestPaused')return;
  const {requestId,request}=message.params,path=new URL(request.url).pathname;
  let body=[];
  if(path==='/api/user')body={id:1,role:'superadmin',name:'Table Fixture'};
  if(path==='/api/public-products')body={data:products,total:20,from:1,to:20,current_page:1,last_page:1};
  if(path.endsWith('/filters/categories'))body=[{id:1,name:'SWITCH'}];
  if(path.endsWith('/filters/brands'))body=['dasan'];
  assert.equal(request.method,'GET','No mutations permitted');
  await call('Fetch.fulfillRequest',{requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
const evaluate=async expression=>{const response=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});assert.ok(!response.exceptionDetails,JSON.stringify(response.exceptionDetails));return response.result.value;};
const until=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await new Promise(resolve=>setTimeout(resolve,100));}throw new Error('Timed out: '+expression);};
const geometry=()=>evaluate(`(()=>{
  const container=document.querySelector('.table-container'),table=container.querySelector('table');
  const rect=element=>{const r=element.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height,right:r.right};};
  return {container:rect(container),scrollWidth:container.scrollWidth,clientWidth:container.clientWidth,pageWidth:document.documentElement.scrollWidth,viewport:innerWidth,
    headers:[...table.querySelectorAll('th')].slice(0,2).map(rect),
    rows:[...table.querySelectorAll('tbody tr')].slice(0,3).map(row=>[...row.cells].slice(0,3).map(rect)),
    actionDisplay:getComputedStyle(table.querySelector('tbody td')).display,
    headerCount:table.querySelectorAll('th').length,cellCount:table.querySelector('tbody tr').cells.length};
})()`);
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en');localStorage.setItem('theme','light');"});
  await call('Emulation.setDeviceMetricsOverride',{width:1644,height:960,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:origin+'/dashboard/cms/website-content'});
  await until(`!![...document.querySelectorAll('nav button')].find(button=>button.textContent.trim().includes('Products'))`);
  await evaluate(`[...document.querySelectorAll('nav button')].find(button=>button.textContent.trim().includes('Products')).click()`);
  await until(`document.querySelector('.products-table tbody tr')?.cells.length>50 && document.querySelector('.table-container').clientWidth>0`);
  const before=await geometry();
  assert.equal(before.actionDisplay,'table-cell');
  assert.equal(before.headerCount,before.cellCount);
  assert.ok(before.scrollWidth>before.clientWidth);
  assert.ok(before.pageWidth<=before.viewport+1,'Only table should scroll horizontally');
  for(const row of before.rows){assert.ok(Math.abs(row[0].height-row[1].height)<1);assert.ok(Math.abs(row[0].y-row[1].y)<1);assert.ok(row[1].x>=row[0].right-1);}
  await evaluate(`document.querySelector('.table-container').scrollLeft=600;document.querySelector('.table-container').scrollTop=120`);
  await new Promise(resolve=>setTimeout(resolve,100));
  const scrolled=await geometry();
  assert.ok(Math.abs(before.headers[0].x-scrolled.headers[0].x)<1);
  assert.ok(Math.abs(before.headers[1].x-scrolled.headers[1].x)<1);
  assert.ok(Math.abs(before.headers[0].y-scrolled.headers[0].y)<1);
  assert.ok(Math.abs(scrolled.rows[0][0].x-scrolled.headers[0].x)<1);
  await evaluate(`document.querySelector('.table-container').scrollLeft=0;document.querySelector('.table-container').scrollTop=0`);
  await mkdir('storage/framework/testing',{recursive:true});
  for(const [name,width] of [['desktop',1644],['mobile',390]]){
    await call('Emulation.setDeviceMetricsOverride',{width,height:960,deviceScaleFactor:1,mobile:width<600});
    await new Promise(resolve=>setTimeout(resolve,100));
    const metrics=await geometry();assert.ok(metrics.pageWidth<=metrics.viewport+1,`${name} page overflow`);
    const shot=await call('Page.captureScreenshot',{format:'png'});
    await writeFile(`storage/framework/testing/public-products-table-${name}.png`,Buffer.from(shot.data,'base64'));
  }
  await evaluate(`document.documentElement.classList.add('dark')`);
  await new Promise(resolve=>setTimeout(resolve,500));
  const dark=await call('Page.captureScreenshot',{format:'png'});
  await writeFile('storage/framework/testing/public-products-table-dark.png',Buffer.from(dark.data,'base64'));
  assert.deepEqual(errors,[]);
  console.log('PASS aligned action/data cells, sticky columns and header while scrolling, desktop/mobile containment, and dark mode rendering. Mock API only.');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
