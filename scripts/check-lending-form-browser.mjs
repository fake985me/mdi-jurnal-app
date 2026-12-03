import assert from 'node:assert/strict';

// Intercepted fixtures only; no application records are changed.
const origin = process.argv[2] || 'http://127.0.0.1:8000';
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method:'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0, failSave=false;
const pending=new Map(), errors=[], submissions=[];
const call=(method,params={})=>new Promise(resolve=>{const id=++sequence;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{
  const response=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
  assert.ok(!response.result.exceptionDetails,JSON.stringify(response.result.exceptionDetails));return response.result.result.value;
};
const until=async expression=>{
  for(let attempt=0;attempt<100;attempt++){
    if(await evaluate(expression))return;
    await new Promise(resolve=>setTimeout(resolve,100));
  }
  throw new Error('Timed out: '+expression);
};
ws.addEventListener('message',async event=>{
  const message=JSON.parse(event.data);
  if(message.id){pending.get(message.id)?.(message);pending.delete(message.id);}
  if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails);
  if(message.method==='Runtime.consoleAPICalled'&&message.params.type==='warning')errors.push(message.params);
  if(message.method!=='Fetch.requestPaused')return;
  const {requestId,request}=message.params,path=new URL(request.url).pathname;
  let body=[],status=200;
  if(path==='/api/user')body={id:1,role:'superadmin',name:'Fixture'};
  if(path==='/api/products')body={data:[{id:3,title:'Fixture Product',stock:10}]};
  if(path==='/api/lendings'){
    body={data:[],total:0};
    if(request.method==='POST'){
      submissions.push(JSON.parse(request.postData));
      body=failSave?{message:'Fixture validation failure'}:{id:99};status=failSave?422:200;
    }
  }
  await call('Fetch.fulfillRequest',{requestId,responseCode:status,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en');window.open=url=>{window.openedUrl=url;};"});
  await call('Page.navigate',{url:origin+'/dashboard/lendings'});
  await until('!!document.querySelector("table tbody")');
  await evaluate(`[...document.querySelectorAll('button')].find(button=>button.textContent.includes('New Lending')).click()`);
  assert.equal(await evaluate('window.openedUrl'),'/dashboard/lendings?create=1');
  for(const query of ['true','1']){
    await call('Page.navigate',{url:origin+'/dashboard/lendings?create='+query});
    await until('document.querySelector(".tab-form select")?.options.length===2');
    assert.ok((await evaluate('document.querySelector(".tab-form input").value')).startsWith('LND-'));
  }
  await evaluate(`(()=>{const form=document.querySelector('.tab-form form');const inputs=form.querySelectorAll('input');for(const [index,value] of [[1,'Fixture Borrower'],[4,'2026-12-01'],[5,'2026-12-10']]){inputs[index].value=value;inputs[index].dispatchEvent(new Event('input',{bubbles:true}));}const product=form.querySelector('select');product.value='3';product.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  failSave=true;
  await evaluate(`document.querySelector('.tab-form form').requestSubmit()`);
  await until(`document.querySelector('.tab-form')?.innerText.includes('Fixture validation failure')`);
  assert.equal(await evaluate('document.querySelectorAll(".tab-form input")[1].value'),'Fixture Borrower');
  failSave=false;
  await evaluate(`document.querySelector('.tab-form form').requestSubmit()`);
  await until(`location.search===''&&!!document.querySelector('table tbody')`);
  assert.equal(submissions.length,2);assert.equal(submissions[1].product_id,3);assert.equal(submissions[1].borrower_name,'Fixture Borrower');
  await call('Page.navigate',{url:origin+'/dashboard/lendings?create=1'});
  await until('!!document.querySelector(".tab-form .btn-secondary")');
  await evaluate(`document.querySelector('.tab-form .btn-secondary').click()`);
  await until(`location.search===''&&!!document.querySelector('table tbody')`);
  assert.deepEqual(errors,[]);
  console.log('PASS lending list, create tab, query variants, code/products, failed save retains draft, successful save and cancel, no Vue warnings. Mock API only.');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
