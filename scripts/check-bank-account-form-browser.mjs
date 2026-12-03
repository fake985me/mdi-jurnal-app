import assert from 'node:assert/strict';

// All API requests use fixtures; real bank accounts are never modified.
const origin=process.argv[2]||'http://127.0.0.1:8000';
const target=await(await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws=new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0,failEdit=false;
const pending=new Map(),errors=[],saves=[];
const account={id:7,bank_name:'Fixture Bank',account_name:'Fixture Company',account_number:'FIX-007',currency:'IDR',initial_balance:0,current_balance:0,is_active:true,is_default:false};
const call=(method,params={})=>new Promise(resolve=>{const id=++sequence;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const response=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});assert.ok(!response.result.exceptionDetails,JSON.stringify(response.result.exceptionDetails));return response.result.result.value;};
const until=async expression=>{
  for(let i=0;i<100;i++){if(await evaluate(expression))return;await new Promise(resolve=>setTimeout(resolve,100));}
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
  if(path==='/api/bank-accounts')body=[account];
  if(path==='/api/bank-accounts/summary')body={totals:{total_balance:0,total_incoming:0,total_outgoing:0}};
  if(path==='/api/bank-accounts/7'){body=failEdit?{message:'Fixture load failure'}:account;status=failEdit?404:200;}
  if(path==='/api/payments')body={data:[],total:0};
  if(['POST','PUT'].includes(request.method)){
    saves.push({path,method:request.method,body:JSON.parse(request.postData)});body=account;status=200;
  }
  await call('Fetch.fulfillRequest',{requestId,responseCode:status,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  for(const locale of ['en','id']){
    const init=await call('Page.addScriptToEvaluateOnNewDocument',{source:`localStorage.setItem('locale','${locale}');window.open=url=>{window.openedUrl=url;};`});
    await call('Page.navigate',{url:origin+'/dashboard/accounting/transactions'});
    const title=locale==='en'?'Accounting Transactions':'Transaksi Akuntansi';
    await until(`document.querySelector('nav[aria-label="Breadcrumb"] [aria-current=page]')?.textContent.trim()===${JSON.stringify(title)}`);
    await call('Page.navigate',{url:origin+'/dashboard/bank-accounts'});
    await until(`!!document.querySelector('button[title="${locale==='en'?'Edit':'Ubah'}"]')`);
    await evaluate(`document.querySelector('button[title="${locale==='en'?'Edit':'Ubah'}"]').click()`);
    assert.equal(await evaluate('window.openedUrl'),'/dashboard/bank-accounts?edit=7');
    await call('Page.navigate',{url:origin+'/dashboard/bank-accounts?create=1'});
    await until('!!document.querySelector(".tab-form form")');
    assert.equal(await evaluate('document.querySelector(".tab-form input").value'),'');
    await evaluate(`(()=>{for(const [index,value] of ['Fixture New Bank','Fixture Holder','FIX-NEW'].entries()){const input=document.querySelectorAll('.tab-form input')[index];input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}document.querySelector('.tab-form form').requestSubmit();})()`);
    await until(`location.search===''&&!!document.querySelector('button[title="${locale==='en'?'Edit':'Ubah'}"]')`);
    assert.equal(saves.at(-1).method,'POST');assert.equal(saves.at(-1).body.account_number,'FIX-NEW');
    await call('Page.navigate',{url:origin+'/dashboard/bank-accounts?edit=7'});
    await until(`document.querySelector('.tab-form input')?.value==='Fixture Bank'`);
    await evaluate(`document.querySelector('.tab-form form').requestSubmit()`);
    await until(`location.search===''&&!!document.querySelector('button[title="${locale==='en'?'Edit':'Ubah'}"]')`);
    assert.equal(saves.at(-1).method,'PUT');assert.equal(saves.at(-1).path,'/api/bank-accounts/7');
    failEdit=true;
    await call('Page.navigate',{url:origin+'/dashboard/bank-accounts?edit=7'});
    await until(`document.querySelector('.tab-form')?.innerText.includes('Fixture load failure')`);
    assert.equal(await evaluate('document.querySelector(".tab-form button[type=submit]").disabled'),true);
    await evaluate(`document.querySelector('.tab-form .btn-secondary').click()`);
    await until(`location.search===''&&!!document.querySelector('button[title="${locale==='en'?'Edit':'Ubah'}"]')`);
    failEdit=false;
    await call('Page.removeScriptToEvaluateOnNewDocument',{identifier:init.result.identifier});
  }
  assert.deepEqual(errors,[]);
  console.log('PASS en/id: accounting transaction breadcrumb, bank list, edit tab URL, create/edit forms and mock saves, failed edit protection and cancel; no Vue/i18n warnings. No real bank account changes.');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
