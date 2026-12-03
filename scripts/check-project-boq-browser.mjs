import assert from 'node:assert/strict';
import path from 'node:path';

// Intercept API traffic; import uses the actual local workbook without creating projects.
const origin=process.argv[2]||'http://127.0.0.1:8000';
const target=await(await fetch('http://127.0.0.1:9338/json/new?about:blank',{method:'PUT'})).json();
const ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise(resolve=>ws.addEventListener('open',resolve,{once:true}));
let sequence=0;const pending=new Map(),errors=[],submissions=[];
const call=(method,params={})=>new Promise(resolve=>{const id=++sequence;pending.set(id,resolve);ws.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const response=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});assert.ok(!response.result.exceptionDetails,JSON.stringify(response.result.exceptionDetails));return response.result.result.value;};
const until=async expression=>{for(let i=0;i<100;i++){if(await evaluate(expression))return;await new Promise(resolve=>setTimeout(resolve,100));}throw new Error('Timed out: '+expression);};
ws.addEventListener('message',async event=>{
 const message=JSON.parse(event.data);if(message.id){pending.get(message.id)?.(message);pending.delete(message.id);}
 if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails);
 if(message.method==='Runtime.consoleAPICalled'&&message.params.type==='warning')errors.push(message.params);
 if(message.method!=='Fetch.requestPaused')return;
 const {requestId,request}=message.params,url=new URL(request.url);let body=[],status=200;
 if(url.pathname==='/api/user')body={id:1,role:'superadmin',name:'Fixture'};
 if(url.pathname==='/api/customers')body=[{id:1,name:'Fixture Client',phone:'081234',address:'Fixture Address'}];
 if(url.pathname==='/api/sales-people')body=[{id:1,name:'Fixture Sales',active:true}];
 if(url.pathname==='/api/products')body={data:[]};
 if(url.pathname==='/api/project-investments'&&request.method==='POST'){submissions.push(JSON.parse(request.postData));status=422;body={message:'Fixture submission captured; nothing was saved.'};}
 await call('Fetch.fulfillRequest',{requestId,responseCode:status,responseHeaders:[{name:'Content-Type',value:'application/json'}],body:Buffer.from(JSON.stringify(body)).toString('base64')});
});
const importFile=async()=>{
 const doc=await call('DOM.getDocument');
 const field=await call('DOM.querySelector',{nodeId:doc.result.root.nodeId,selector:'[data-testid=project-boq-upload]'});
 await call('DOM.setFileInputFiles',{nodeId:field.result.nodeId,files:[path.resolve('BoQ Project.xlsx')]});
 await until(`!!document.querySelector('[data-testid=apply-project-boq]')`);
};
try{
 await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:origin+'/api/*'}]});
 await call('Page.addScriptToEvaluateOnNewDocument',{source:"localStorage.setItem('locale','en')"});
 await call('Page.navigate',{url:origin+'/dashboard/projects/new'});
 await until('!!document.querySelector("[data-testid=project-boq-upload]")');
 await importFile();
 assert.equal(await evaluate('document.querySelectorAll("input[name^=manual_name_]").length'),0,'Preview must not change the draft');
 assert.ok(await evaluate(`document.body.innerText.includes('22 BoQ rows') && document.body.innerText.includes('38 items')`));
 assert.ok(await evaluate(`document.body.innerText.includes('differs from Volume')`));
 await evaluate(`document.querySelector('[data-testid=apply-project-boq]').click()`);
 await until('document.querySelectorAll("input[name^=manual_name_]").length+document.querySelectorAll("input[name^=service_name_]").length===38');
 assert.equal(await evaluate('document.querySelector("input[name=manual_name_0]").value'),'Rack 42U');
 assert.equal(await evaluate('document.querySelector("input[name=service_name_1]").value'),'Rack 42U');
 await evaluate(`(()=>{const field=document.querySelector('input[name=manual_name_0]');field.value='Edited Rack';field.dispatchEvent(new Event('input',{bubbles:true}));})()`);
 await importFile();await evaluate(`document.querySelector('[data-testid=apply-project-boq]').click()`);
 await until('document.querySelectorAll("input[name^=manual_name_]").length+document.querySelectorAll("input[name^=service_name_]").length===76');
 assert.equal(await evaluate('document.querySelector("input[name=manual_name_0]").value'),'Edited Rack','Existing draft values must be preserved');
 await evaluate(`(()=>{for(const [name,value] of [['customer_id','1'],['sales_person_id','1'],['project_name','BoQ Fixture'],['project_location','Fixture site']]){const field=document.querySelector('[name='+name+']');field.value=value;field.dispatchEvent(new Event(field.tagName==='SELECT'?'change':'input',{bubbles:true}));}})()`);
 await evaluate(`document.querySelector('form').requestSubmit()`);
 await until(`document.body.innerText.includes('Fixture submission captured')`);
 assert.equal(submissions.length,1);assert.equal(submissions[0].items.length,76);
 assert.equal(submissions[0].items[0].manual_item.name,'Edited Rack');
 assert.equal(submissions[0].items[0].unit_price,11375000);
 assert.equal(submissions[0].items[1].service_item.unit,'Unit');assert.equal(submissions[0].items[1].unit_price,750000);
 assert.equal(submissions[0].items.reduce((sum,item)=>sum+item.quantity*item.unit_price,0),490735000);
 assert.deepEqual(errors,[]);
 console.log('PASS actual BoQ browser upload, preview without mutation, summary warning, material/service mapping, preserved draft on append and validated project payload. Mock API only.');
}finally{
 const closed=new Promise(resolve=>ws.addEventListener('close',resolve,{once:true}));ws.close();await closed;
 await fetch('http://127.0.0.1:9338/json/close/'+target.id);
}
