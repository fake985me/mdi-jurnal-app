import assert from 'node:assert/strict';

// Mock API only; no real payments or bank balances are changed.
const origin=process.argv[2]||'http://127.0.0.1:8000';
const target=await(await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws=new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0;
const pending=new Map(),errors=[],writes=[],settlements=[];
const total=3180150;
let rows=[{id:1,payable_type_label:'sale',payable_reference:'INV-DP-FIXTURE',payable_party:'Fixture Client',payment_type:'full',amount:total,status:'unpaid',payment_date:'2026-12-02',tax_type:'ppn',tax_rate:11,tax_amount:total*.11}];
const context=row=>({total,existing_down_payment:rows.find(p=>p.id!==row.id&&p.payment_type==='dp'&&p.status!=='cancelled')||null,paid:rows.filter(p=>p.status==='paid').reduce((sum,p)=>sum+p.amount,0),settlement_amount:total-rows.filter(p=>p.status==='paid').reduce((sum,p)=>sum+p.amount,0),available:total-rows.filter(p=>p.id!==row.id&&p.status==='paid').reduce((sum,p)=>sum+p.amount,0)});
const call=(method,params={})=>new Promise(resolve=>{const id=++sequence;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const response=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});assert.ok(!response.result.exceptionDetails,JSON.stringify(response.result.exceptionDetails));return response.result.result.value;};
const until=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await new Promise(resolve=>setTimeout(resolve,100));}throw new Error('Timed out: '+expression);};
ws.addEventListener('message',async event=>{
  const message=JSON.parse(event.data);
  if(message.id){pending.get(message.id)?.(message);pending.delete(message.id);}
  if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails);
  if(message.method==='Runtime.consoleAPICalled'&&message.params.type==='warning')errors.push(message.params);
  if(message.method!=='Fetch.requestPaused')return;
  const {requestId,request}=message.params,path=new URL(request.url).pathname;
  let body=[];
  if(path==='/api/user')body={id:1,role:'superadmin',name:'Fixture'};
  if(path==='/api/tax-rates/active')body=[{id:1,name:'PPN',code:'ppn',rate:11}];
  if(path==='/api/payments')body={data:rows.map(row=>({...row,payment_balance:context(row)})),total:rows.length,current_page:1,from:1,to:rows.length};
  if(path==='/api/payments/summary')body={total_paid:rows.filter(p=>p.status==='paid').reduce((sum,p)=>sum+p.amount,0),total_unpaid:rows.filter(p=>p.status==='unpaid').reduce((sum,p)=>sum+p.amount,0)};
  if(/^\/api\/payments\/\d+$/.test(path)){
    const id=Number(path.split('/').at(-1)),row=rows.find(p=>p.id===id);
    if(request.method==='PUT'){
      const data=JSON.parse(request.postData);writes.push(data);Object.assign(row,data);
      if(id===1) rows=[row,{...row,id:2,payment_type:'full',status:'unpaid',amount:Math.round((total-row.amount)*100)/100}];
    }
    body={...row,payment_balance:context(row)};
  }
  if(path==='/api/payments/1/settle'){
    assert.equal(request.method,'POST');
    const data=JSON.parse(request.postData);settlements.push(data);
    Object.assign(rows[1],data,{status:'paid'});body=rows[1];
  }
  await call('Fetch.fulfillRequest',{requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
const setField=async(selector,value)=>evaluate(`(()=>{const field=document.querySelector(${JSON.stringify(selector)});field.value=${JSON.stringify(String(value))};field.dispatchEvent(new Event(field.tagName==='SELECT'?'change':'input',{bubbles:true}));})()`);
const openEdit=async index=>{
  await evaluate(`document.querySelectorAll('tbody tr')[${index}].querySelector('button').click()`);
  await until(`!!document.querySelector('input[aria-label="Amount"]')`);
};
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en');"});
  await call('Page.navigate',{url:origin+'/dashboard/accounting'});
  await until(`document.querySelector('tbody')?.innerText.includes('INV-DP-FIXTURE')`);
  await openEdit(0);
  await setField('select[aria-label="Pay Type"]','dp');
  await setField('#dp-input-mode','percentage');
  for(const percent of [30,40,50,37.5]){
    await setField('input[aria-label="DP (%)"]',percent);
    assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),Math.round(total*percent)/100);
  }
  await setField('#dp-input-mode','amount');
  await setField('input[aria-label="Amount"]',1234567.89);
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),1234567.89);
  await setField('#dp-input-mode','percentage');
  await setField('input[aria-label="DP (%)"]',30);
  await evaluate(`(()=>{const select=[...document.querySelectorAll('form select')].find(s=>[...s.options].some(o=>o.value==='paid'));select.value='paid';select.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  await until(`document.querySelector('form').parentElement.innerText.includes('2,226,105')`);
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`document.querySelectorAll('tbody tr').length===2`);
  assert.equal(writes[0].amount,954045);assert.equal(writes[0].payment_type,'dp');assert.equal(writes[0].status,'paid');
  assert.ok(await evaluate(`document.querySelectorAll('tbody tr')[1].innerText.includes('2,226,105')`));
  await openEdit(1);
  assert.equal(await evaluate(`document.querySelector('select[aria-label="Pay Type"] option[value=dp]').disabled`),true);
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),2226105);
  await setField('select[aria-label="Pay Type"]','termin');
  await setField('input[aria-label="Amount"]',100000);
  await setField('select[aria-label="Pay Type"]','full');
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),2226105);
  await evaluate(`document.querySelector('form .btn-secondary').click()`);
  await openEdit(0);
  await setField('select[aria-label="Pay Type"]','full');
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),2226105);
  assert.equal(await evaluate('document.querySelector("input[aria-label=Amount]").readOnly'),true);
  await until(`document.querySelector('form').parentElement.innerText.includes('Rp 0')`);
  await setField('select[aria-label="Pay Type"]','dp');
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),954045);
  await evaluate(`document.querySelector('form .btn-secondary').click()`);
  await evaluate(`[...document.querySelectorAll('tbody tr:first-child button')].find(button=>button.textContent.includes('Settle remaining')).click()`);
  await until(`document.querySelector('input[aria-label=Amount]')?.readOnly === true`);
  assert.equal(await evaluate('Number(document.querySelector("input[aria-label=Amount]").value)'),2226105);
  await evaluate(`document.querySelector('form').requestSubmit()`);
  await until(`!document.querySelector('form') && document.querySelectorAll('tbody tr').length===2`);
  assert.equal(settlements.length,1);assert.equal(settlements[0].amount,2226105);
  assert.equal(rows[0].payment_type,'dp');assert.equal(rows[0].amount,954045);assert.equal(rows[0].status,'paid');
  assert.equal(rows[1].status,'paid');
  rows.push({id:99,payable_id:7,payable_type_label:'expense',payable_reference:'EXP-FIXTURE',payment_type:'full',amount:100000,status:'paid',payment_date:'2026-12-02'});
  await call('Page.reload');
  await until(`document.querySelectorAll('tbody tr').length===3`);
  assert.equal(await evaluate(`document.querySelectorAll('tbody tr:first-child a[href*="expenses"]').length`),0);
  assert.equal(await evaluate(`document.querySelectorAll('tbody tr:nth-child(2) a[href*="expenses"]').length`),0);
  assert.equal(await evaluate(`document.querySelectorAll('tbody tr:nth-child(3) a[href*="expenses"]').length`),1);
  assert.deepEqual(errors,[]);
  console.log('PASS DP percentages/nominal, balance preview, automatic full balance, paid DP to separate settlement, preserved DP history and settlement action. Mock API only.');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
