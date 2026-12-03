import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';

// All API traffic is mocked. No real expense, receipt or bank balance is changed.
const origin=process.argv[2]||'http://127.0.0.1:8000';
const target=await(await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws=new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0;
const pending=new Map(),errors=[],uploads=[];
const base={expense_number:'EXP-FIXTURE-001',expense_date:'2026-12-02',vendor_name:'Fixture Recipient',status:'paid',subtotal:150000,tax_amount:0,total_amount:150000,notes:'Pembelian kertas',files:[],user:{name:'Finance Fixture'},items:[{id:1,expense_category_id:1,description:'Beli kertas',amount:150000,tax_rate:0,total:150000,category:{name:'Office'}}]};
const records={1:{...base,id:1,destination_bank_name:'Destination Bank',destination_account_number:'987654321',destination_account_name:'Fixture Recipient',payment:{method:'transfer',payment_date:'2026-12-02',bank_account:{bank_name:'Source Bank',account_number:'123'}}},2:{...base,id:2,payment:{method:'cash',payment_date:'2026-12-02',bank_account:{bank_name:'Source Bank',account_number:'123'}}}};
records[3]={...base,id:3,status:'unpaid',payment:{method:null}};
let payBody='';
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
  if(path==='/api/expenses')body={data:Object.values(records),total:2,current_page:1,summary:{paid:300000,count:2}};
  if(path==='/api/expense-categories')body=[{id:1,name:'Office'}];
  if(path==='/api/bank-accounts')body=[{id:1,bank_name:'Source Bank',account_number:'123',currency:'IDR',is_active:true,current_balance:1000000}];
  const match=path.match(/^\/api\/expenses\/(\d+)(\/attachments)?$/);
  if(match){
    body=records[match[1]];
    if(request.method==='POST'){
      assert.equal(match[2],'/attachments');uploads.push(request.postData);
      body.files=[{id:'fixture-proof',name:'signed-receipt.pdf',size:25}];
    }
  }
  if(path==='/api/expenses/3/pay'){
    payBody=request.postData;
    records[3]={...records[1],id:3};body=records[3];
  }
  await call('Fetch.fulfillRequest',{requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id');window.open=()=>{const doc=document.implementation.createHTMLDocument('Receipt');Object.defineProperty(doc,'fonts',{value:{ready:Promise.resolve()}});window.receiptDocument=doc;return {document:doc,closed:false,focus(){},print(){window.receiptPrinted=true;},close(){this.closed=true;}};};"});
  await call('Page.navigate',{url:origin+'/dashboard/expenses?expense=1'});
  await until(`document.querySelector('[role=dialog]')?.innerText.includes('987654321')`);
  assert.ok(await evaluate(`document.querySelector('[role=dialog]').innerText.includes('Destination Bank')`));
  assert.ok(await evaluate(`document.querySelector('[role=dialog]').innerText.includes('Source Bank')`));
  await evaluate(`(()=>{const input=document.querySelector('[role=dialog] input[type=file]'),transfer=new DataTransfer();transfer.items.add(new File(['%PDF-1.4 fixture'],'signed-receipt.pdf',{type:'application/pdf'}));input.files=transfer.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()`);
  await evaluate(`[...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.trim()==='Simpan bukti').click()`);
  await until(`!![...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.trim()==='signed-receipt.pdf')`);
  assert.equal(uploads.length,1);assert.ok(uploads[0].includes('filename="signed-receipt.pdf"'));
  await call('Page.navigate',{url:origin+'/dashboard/expenses?expense=3'});
  await until(`!![...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.trim()==='Bayar biaya' && !button.disabled)`);
  await evaluate(`[...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.trim()==='Bayar biaya').click()`);
  await until(`!![...document.querySelectorAll('[role=dialog] label')].find(label=>label.textContent.includes('Nama bank tujuan'))`);
  await evaluate(`(()=>{for(const [label,value] of [['Nama bank tujuan','Destination Bank'],['Nomor rekening tujuan','987654321'],['Nama pemilik rekening tujuan','Fixture Recipient']]){const input=[...document.querySelectorAll('[role=dialog] label')].find(element=>element.textContent.includes(label)).querySelector('input');input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}const account=[...document.querySelectorAll('[role=dialog] label')].find(element=>element.textContent.includes('Bayar dari')).querySelector('select');account.value='1';account.dispatchEvent(new Event('change',{bubbles:true}));document.querySelector('[role=dialog] form').requestSubmit();})()`);
  await until(`!!document.querySelector('[role=dialog] input[type=file]') && !document.querySelector('[role=dialog] form')`);
  for(const value of ['destination_bank_name','destination_account_number','destination_account_name','987654321'])assert.ok(payBody.includes(value),value);
  await call('Page.navigate',{url:origin+'/dashboard/expenses?expense=2'});
  await until(`!![...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.includes('Cetak nota'))`);
  await evaluate(`[...document.querySelectorAll('[role=dialog] button')].find(button=>button.textContent.includes('Cetak nota')).click()`);
  await until('window.receiptPrinted===true');
  const text=await evaluate('window.receiptDocument.body.innerText || window.receiptDocument.body.textContent');
  assert.ok(text.includes('Gedung TIFA'));
  assert.ok(await evaluate(`window.receiptDocument.querySelector('.letterhead img')?.alt.includes('Moimstone')`));
  for(const expected of ['NOTA PEMBAYARAN TUNAI','EXP-FIXTURE-001','Fixture Recipient','Beli kertas','150.000','Dibayarkan oleh','Diterima oleh'])assert.ok(text.includes(expected),expected);
  let html=await evaluate('window.receiptDocument.documentElement.outerHTML');
  // Embed the same logo for the isolated data: preview, which cannot load localhost images.
  const logoUrl=await evaluate("window.receiptDocument.querySelector('.letterhead img').src");
  const logo=await fetch(logoUrl);assert.equal(logo.status,200);
  html=html.replace(logoUrl,'data:image/svg+xml;base64,'+Buffer.from(await logo.arrayBuffer()).toString('base64'));
  await mkdir('storage/framework/testing',{recursive:true});
  await writeFile('storage/framework/testing/expense-cash-receipt.html','<!doctype html>'+html);
  assert.deepEqual(errors,[]);
  await call('Emulation.setDeviceMetricsOverride',{width:850,height:1100,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:'data:text/html;base64,'+Buffer.from(html).toString('base64')});
  await until(`document.body.innerText.includes('NOTA PEMBAYARAN TUNAI')`);
  await until(`document.querySelector('.letterhead img').complete && document.querySelector('.letterhead img').naturalWidth > 0`);
  const pdf=await call('Page.printToPDF',{preferCSSPageSize:true,printBackground:true,displayHeaderFooter:false});
  const pdfBytes=Buffer.from(pdf.result.data,'base64');
  const pdfText=pdfBytes.toString('latin1');
  const dimensions=pdfText.match(/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)/);
  assert.ok(dimensions,'PDF page dimensions');
  assert.ok(Math.abs(Number(dimensions[1])-595.28)<2,'A5 landscape width: 210 mm');
  assert.ok(Math.abs(Number(dimensions[2])-419.53)<2,'A5 landscape height: 148 mm');
  assert.ok(/\/Count\s+1\b/.test(pdfText),`Typical cash receipt fits one A5 page; height=${await evaluate("document.querySelector('.cash-receipt').getBoundingClientRect().height")}`);
  await writeFile('storage/framework/testing/expense-cash-receipt.pdf',pdfBytes);
  const screenshot=await call('Page.captureScreenshot',{format:'png'});
  await writeFile('storage/framework/testing/expense-cash-receipt.png',Buffer.from(screenshot.result.data,'base64'));
  console.log('PASS transfer recipient/source details, private evidence upload on paid expense, cash receipt content and printable layout. Mock API only.');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
