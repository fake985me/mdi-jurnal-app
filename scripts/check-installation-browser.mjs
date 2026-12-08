import assert from 'node:assert/strict';
import {writeFile} from 'node:fs/promises';
import {readInstallationBudget} from '../resources/js/utils/installationWorkbook.js';
import {readFileSync} from 'node:fs';
import * as XLSX from 'xlsx';
const workbookPath=process.argv[3];
assert.ok(workbookPath,'Pass the workbook path as the third argument');
const sourceRows=readInstallationBudget(readFileSync(workbookPath));

// Intercept every API request in an isolated tab; never change application records.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const writes=[], report={project:{id:1,project_code:'INSTALL-BROWSER',project_name:'Pejaten browser test',client_name:'Test Client',type:'installation',status:'active'},weights:{delivery:30,installation:50,testing:20},lines:[],entries:[],summary:{}};
let role='admin', failNext=false, summaryOverride={};
const summarize=()=>{
  const summary={};for(const key of ['budget','quotation','planned_profit','requested','cash_spent','stock_value','actual_cost','remaining_budget','billing_base','billing_estimate','delivery_progress','installation_progress','testing_progress','cost_progress','billing_progress'])summary[key]=0;
  for(const line of report.lines){line.budget=line.quantity*(Number(line.material_cost)+Number(line.service_cost));line.quotation=line.quantity*(Number(line.material_price)+Number(line.service_price));summary.budget+=line.budget;summary.quotation+=line.quotation;}
  summary.planned_profit=summary.quotation-summary.budget;summary.remaining_budget=summary.budget;report.summary={...summary,...summaryOverride};
};
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let sequence = 0;
const pending = new Map(), errors = [];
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




    if(url.pathname==='/api/user')return await fulfill(requestId,{id:1,name:'Installation Test',role});
    if(url.pathname==='/api/project-investments/1/installation' && request.method==='GET'){summarize();return await fulfill(requestId,report);}
    if(request.method!=='GET'){
      const body=JSON.parse(request.postData);writes.push({path:url.pathname,body});
      if(url.pathname.endsWith('/import-budget')){report.lines=body.lines.map((l,i)=>({...l,id:i+1,entries_count:0,purchased_quantity:0,stock_quantity:0,delivered_quantity:0,installed_quantity:0,tested_quantity:0}));return await fulfill(requestId,{count:report.lines.length},201);}
      if(url.pathname.endsWith('/import-entries')){report.entries=body.entries.map((entry,index)=>({...entry,id:index+1,line:report.lines.find(line=>line.id===entry.installation_budget_line_id),user:{name:'Fixture'}}));return await fulfill(requestId,{count:body.entries.length},201);}
      if(url.pathname.endsWith('/weights')){report.weights=body;return await fulfill(requestId,body);}
      if(url.pathname.endsWith('/progress-source')){const line=report.lines.find(l=>l.id===Number(url.pathname.split('/').at(-2)));line.source_mode=body.progress_source;line.resolved_source=report.progress_sources?.find(s=>s.key===body.progress_source)||null;return await fulfill(requestId,line);}
      if(url.pathname.endsWith('/entries')){
        if(failNext){failNext=false;return await fulfill(requestId,{message:'Quantity exceeds installed volume'},422);}
        const line=report.lines.find(l=>l.id===Number(body.installation_budget_line_id));line.entries_count++;
        const entry={...body,id:report.entries.length+1,line,user:{name:'Installation Test'}};report.entries.unshift(entry);return await fulfill(requestId,entry,201);
      }
      if(url.pathname.endsWith('/void')){const id=Number(url.pathname.split('/').at(-2));const entry=report.entries.find(e=>e.id===id);entry.voided_at='2026-11-24';entry.void_reason=body.reason;entry.voider={name:'Installation Test'};return await fulfill(requestId,entry);}
      throw new Error('Unexpected mutation: '+url.pathname);
    }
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
const set = (selector,value) => evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));})()`);
const tab = async name => {
  await until(`!![...document.querySelectorAll('main nav button')].find(e=>e.innerText.includes(${JSON.stringify(name)}) && !e.disabled)`, 'enabled tab '+name);
  await evaluate(`[...document.querySelectorAll('main nav button')].find(e=>e.innerText.includes(${JSON.stringify(name)})).click()`);
  await until(`document.querySelector('main nav button[aria-current=page]')?.innerText.includes(${JSON.stringify(name)})`, 'tab '+name);
};
try{
  await call('Page.enable');await call('Runtime.enable');
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
  await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','id')"});
  await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
  await call('Page.navigate',{url:origin+'/dashboard/projects/1/installation'});
  await until(`document.querySelector('main')?.innerText.includes('Pejaten browser test')`,'installation report');
  assert.equal(await evaluate(`document.querySelectorAll('[role=dialog]').length`),0);
  await tab('RAB & volume');
  await call('DOM.enable');const doc=await call('DOM.getDocument');const file=await call('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'input[type=file]'});
  await call('DOM.setFileInputFiles',{nodeId:file.nodeId,files:[workbookPath]});
  await until(`document.querySelector('main')?.innerText.includes('Pratinjau')`,'Excel preview');
  assert.equal(await evaluate(`document.querySelectorAll('main input[type=number]').length`),sourceRows.length*5+5);
  assert.equal(writes.length,0,'Preview must not save records');
  if(workbookPath.endsWith('Template-RAB-Instalasi.xlsx')) {
    const rack = await evaluate(`(()=>{const row=[...document.querySelectorAll('main table tbody tr')].find(row=>row.querySelector('input')?.value==='Rack 42U');return [...row.querySelectorAll('input')].map(input=>input.value);})()`);
    assert.deepEqual(rack,['Rack 42U','1','Unit','7280000','500000','11375000','750000']);
  }
  await evaluate(`[...document.querySelectorAll('main button')].find(e=>e.innerText==='Simpan RAB hasil impor').click()`);
  await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'import saved');
  assert.equal(writes[0].body.lines.length,sourceRows.length);
  assert.equal(report.lines.length,sourceRows.length);
  await tab('Laporan');
  const expectedBudget = new Intl.NumberFormat('id-ID').format(sourceRows.reduce((sum,row)=>sum+row.quantity*(row.material_cost+row.service_cost),0));
  const expectedQuotation = new Intl.NumberFormat('id-ID').format(sourceRows.reduce((sum,row)=>sum+row.quantity*(row.material_price+row.service_price),0));
  await until(`document.querySelector('main')?.innerText.includes(${JSON.stringify(expectedBudget)})`,'budget report from imported values');
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes(${JSON.stringify(expectedQuotation)})`));
  if(process.argv.includes('--entries-preview')) {
    await tab('Pengajuan dana');
    const entryDoc=await call('DOM.getDocument');
    const entryFile=await call('DOM.querySelector',{nodeId:entryDoc.root.nodeId,selector:'input[type=file][accept=".xlsx"]'});
    await call('DOM.setFileInputFiles',{nodeId:entryFile.nodeId,files:[workbookPath.replace(/Template-RAB-Instalasi\.xlsx$/i,'template-aktivitas-instalasi.xlsx')]});
    await until(`document.querySelectorAll('main table input[aria-label="Jumlah"]').length===6`,'activity quantity preview');
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('main table input[aria-label="Jumlah"]')].map(input=>Number(input.value))`),[1,6,1,200,600,5000]);
    await evaluate(`[...document.querySelectorAll('main button')].find(button=>button.textContent.trim()==='Simpan aktivitas hasil impor').click()`);
    await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'activity quantities saved');
    assert.deepEqual(writes.at(-1).body.entries.map(entry=>entry.quantity),[1,6,1,200,600,5000]);
  }
  if (!process.argv.includes('--budget-only')) {
  await set('[name=weight_delivery]',20);await set('[name=weight_installation]',60);await set('[name=weight_testing]',20);
  await evaluate(`document.querySelector('main form').requestSubmit()`);
  await until(`document.querySelector('[name=weight_delivery]')?.value==='20'`,'weights form');
  await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'weights saved');
  await tab('Pengajuan dana');
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('[name=kind] option')].map(e=>e.value)`), ['request']);
  await set('[name=notes]', 'Request draft');
  await tab('Realisasi & progres');
  assert.ok(!(await evaluate(`[...document.querySelectorAll('[name=kind] option')].map(e=>e.value)`)).includes('request'));
  await set('[name=notes]', 'Actual draft');
  await tab('Pengajuan dana');
  assert.equal(await evaluate(`document.querySelector('[name=notes]').value`), 'Request draft');
  await tab('Realisasi & progres');
  assert.equal(await evaluate(`document.querySelector('[name=notes]').value`), 'Actual draft');
  for(const kind of ['request','purchase','delivery','installation','testing']){
    await tab(kind === 'request' ? 'Pengajuan dana' : 'Realisasi & progres');
    await set('[name=line_id]',1);await set('[name=kind]',kind);await set('[name=reference]','DOC-BROWSER');
    if(kind==='purchase') await until(`document.querySelector('[data-testid=entry-form]')?.innerText.includes('Dokumen pengiriman material tersedia setelah aktivitas')`, 'actual purchase shipment explanation');
    if(['request','purchase'].includes(kind))await set('[name=amount]',100);
    if(kind!=='request')await set('[data-testid=entry-form] [name=quantity]',1);
    const count=report.entries.length;
    await evaluate(`document.querySelector('[data-testid=entry-form]').requestSubmit()`);
    await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'entry '+kind);
    assert.equal(report.entries.length, count+1);
    const expected=report.entries.filter(entry=>(entry.kind==='request')===(kind==='request')).length;
    assert.equal(await evaluate(`document.querySelectorAll('main tbody tr').length`),expected);
  }
  failNext=true;await set('[name=kind]','testing');await set('[data-testid=entry-form] [name=quantity]',2);
  await evaluate(`document.querySelector('[data-testid=entry-form]').requestSubmit()`);
  await until(`document.querySelector('[role=alert]')?.innerText.includes('Quantity exceeds')`,'server validation feedback');
  assert.equal(report.entries.length,5);
  await set('main tbody tr form input','Wrong entry');
  await evaluate(`document.querySelector('main tbody tr form').requestSubmit()`);
  await until(`document.querySelector('main tbody tr')?.innerText.includes('Dibatalkan')`,'void history');
  await tab('Laporan');
  assert.ok(await evaluate(`document.documentElement.scrollWidth<=innerWidth`),'Report fits viewport');
  const shot=await call('Page.captureScreenshot',{format:'png'});await writeFile('storage/framework/testing/installation-report-browser.png',Buffer.from(shot.data,'base64'));
  await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes(${JSON.stringify(expectedBudget)})`,'report survives reload');
  summaryOverride={delivery_progress:100,installation_progress:45,testing_progress:0,billing_progress:52.5,installation_progress_source:'project_summary'};
  await set('[name=weight_delivery]',100);
  const refresh=()=>evaluate(`[...document.querySelectorAll('main button')].find(e=>e.innerText==='Perbarui').click()`);
  await refresh();
  await until(`document.querySelector('main')?.innerText.includes('ringkasan proyek 45%')`,'updated progress and provenance');
  assert.equal(await evaluate(`document.querySelector('[name=weight_delivery]').value`),'100','Refresh preserves draft weights');
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('180%')`),'Draft weight total shown');
  assert.ok(await evaluate(`document.querySelector('main form button').disabled`),'Invalid total cannot be saved');
  assert.ok(await evaluate(`document.querySelector('main').innerText.includes('belum disimpan')`));
  report.progress_sources=[{key:'material-1',name:report.lines[0].name,unit:report.lines[0].unit,quantity:report.lines[0].quantity}];
  await set('[name=weight_delivery]',20);await refresh();
  await tab('RAB & volume');
  await until(`document.querySelector('main tbody select option[value="material-1"]')`,'progress source choices');
  await set('main tbody select','material-1');
  await until(`document.querySelector('main tbody select')?.value==='material-1' && !document.querySelector('main tbody select').disabled`,'source saved independently from financial history');
  assert.equal(writes.at(-1).path,'/api/project-investments/1/installation/lines/1/progress-source');
  assert.equal(writes.at(-1).body.progress_source,'material-1');
  role='viewer';await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('Register ini hanya dapat dilihat')`,'viewer read only');
  await tab('RAB & volume');assert.equal(await evaluate(`document.querySelectorAll('[data-testid=budget-form]').length`),0);
  await tab('Realisasi & progres');assert.equal(await evaluate(`document.querySelectorAll('[data-testid=entry-form]').length`),0);
  role='admin';await call('Page.reload');await until(`document.querySelector('main')?.innerText.includes('Pejaten browser test')`,'return to editor');
  await tab('Pengajuan dana');
  const mixed = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(mixed, XLSX.utils.aoa_to_sheet([
    ['Line ID','Material / Work','Unit','Activity','Date (YYYY-MM-DD)','Cost Category','Quantity','Amount','Reference','Notes'],
    [1,report.lines[0].name,report.lines[0].unit,'request','2026-12-03','material',1,100,'REQ-MIXED',''],
    [1,report.lines[0].name,report.lines[0].unit,'delivery','2026-12-03','',1,'','DN-MIXED',''],
  ]),'Activities');
  const mixedPath = process.cwd()+'/storage/framework/testing/mixed-installation-tabs.xlsx';
  await writeFile(mixedPath,XLSX.write(mixed,{type:'buffer',bookType:'xlsx'}));
  const mixedDoc=await call('DOM.getDocument');
  const mixedFile=await call('DOM.querySelector',{nodeId:mixedDoc.root.nodeId,selector:'input[type=file][accept=".xlsx"]'});
  await call('DOM.setFileInputFiles',{nodeId:mixedFile.nodeId,files:[mixedPath]});
  await until(`document.querySelectorAll('main table input[aria-label="Jumlah"]').length===1`,'request-only preview');
  assert.equal(await evaluate(`document.querySelector('main table select[aria-label="Jenis aktivitas"]').value`),'request');
  const saveImport=()=>evaluate(`[...document.querySelectorAll('main button')].find(e=>e.innerText==='Simpan aktivitas hasil impor').click()`);
  await saveImport();await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'request-only import');
  assert.deepEqual(writes.at(-1).body.entries.map(entry=>entry.kind),['request']);
  await tab('Realisasi & progres');
  assert.equal(await evaluate(`document.querySelectorAll('main table input[aria-label="Jumlah"]').length`),1,'Actual preview survives saving requests');
  await saveImport();await until(`document.querySelector('main')?.innerText.includes('Data instalasi berhasil disimpan')`,'actual-only import');
  assert.deepEqual(writes.at(-1).body.entries.map(entry=>entry.kind),['delivery']);
  }
  assert.deepEqual(errors,[],'No runtime exceptions');
  console.log(process.argv.includes('--budget-only') ? 'PASS actual RAB workbook browser preview, all 21 rows, exact quantity/cost/selling price mapping, imported payload and report totals. Mock API only.' : 'PASS Excel import, budget/quotation, journal, progress refresh, summary provenance, draft weights preserved, invalid weights blocked, source mapping, audit and viewer access');
}finally{
  const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
  await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
