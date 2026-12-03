import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// UI fixtures are intercepted in this browser tab only. No database records or
// authentication settings are changed by this check.
const origin = process.argv[2] || 'http://127.0.0.1:8010';
const fixtures = [
  {id: 101, type: 'installation', project_name: 'Instalasi Kantor Jakarta', status: 'pending'},
  {id: 102, type: 'maintenance_service', project_name: 'Maintenance Jaringan Surabaya', status: 'approved'},
  {id: 103, type: 'invest', project_name: 'Investasi Infrastruktur Bandung', status: 'active'},
  {id: 104, type: 'design_build', project_name: 'Instalasi Legacy', status: 'completed'},
].map(row => ({...row, project_code: `PRJ-DEMO-${row.id}`, client_name: 'Klien Pengembangan', client_contact: '-',
  total_value: '1500000.00', items: [], materials: [], tasks: [], progress_logs: [],
  delivery_progress: 0, installation_progress: 0, overall_progress: 0, start_date: '2026-11-12',
  warehouse: {name: 'Gudang Project'}, legacy_transfers: []}));
const target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
let counter = 0, failNextList = false;
const pending = new Map(), errors = [], listRequests = [], createdPayloads = [];
const call = (method, params = {}) => new Promise(resolve => {
  const id = ++counter; pending.set(id, resolve); ws.send(JSON.stringify({id, method, params}));
});
const evaluate = async expression => {
  const response = await call('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
  assert.ok(!response.result?.exceptionDetails, JSON.stringify(response.result?.exceptionDetails));
  return response.result.result.value;
};
const until = async (expression, label) => {
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await evaluate(expression)) return;
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error(`Timed out: ${label}`);
};
const fulfill = (requestId, data, status = 200) => call('Fetch.fulfillRequest', {requestId, responseCode: status,
  responseHeaders: [{name: 'Content-Type', value: 'application/json'}], body: Buffer.from(JSON.stringify(data)).toString('base64')});
ws.addEventListener('message', async event => {
  const data = JSON.parse(event.data);
  if (data.id) { pending.get(data.id)?.(data); pending.delete(data.id); }
  if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails);
  if (data.method !== 'Fetch.requestPaused') return;
  try {
    const {requestId, request} = data.params;
    const url = new URL(request.url);
    if (url.pathname === '/api/user') return await fulfill(requestId, {id: 1, name: 'UI Test', role: 'superadmin', email: 'ui@example.test'});
    if (url.pathname === '/api/project-investments') {
      if (request.method === 'POST') {
        createdPayloads.push(JSON.parse(request.postData));
        return await fulfill(requestId, fixtures[0], 201);
      }
      listRequests.push(Object.fromEntries(url.searchParams));
      if (failNextList) { failNextList = false; return await fulfill(requestId, {message: 'Simulated failure'}, 500); }
      const type = url.searchParams.get('type'), status = url.searchParams.get('status');
      const search = (url.searchParams.get('search') || '').toLowerCase();
      const rows = fixtures.filter(row => (!type || row.type === type || (type === 'installation' && row.type === 'design_build'))
        && (!status || row.status === status) && (!search || row.project_name.toLowerCase().includes(search)));
      return await fulfill(requestId, {data: rows, total: rows.length, from: rows.length ? 1 : null, to: rows.length || null,
        current_page: 1, last_page: 1, prev_page_url: null, next_page_url: null});
    }
    const match = url.pathname.match(/^\/api\/project-investments\/(\d+)(?:\/(.*))?$/);
    if (match) {
      const project = fixtures.find(row => row.id === Number(match[1]));
      if (!match[2]) return await fulfill(requestId, project);
      if (match[2] === 'items-detail') return await fulfill(requestId, {changes: []});
      if (match[2] === 'tasks') return await fulfill(requestId, {tasks: [], stats: {total: 0}});
      if (match[2] === 'materials') return await fulfill(requestId, {materials: [], stats: {}});
    }
    if (url.pathname === '/api/customers') return await fulfill(requestId, [{id: 11, name: 'Client Jakarta', company: 'Company Demo', phone: '08123456789', email: 'client@example.test', address: 'Customer office address'}]);
    if (url.pathname === '/api/sales-people') return await fulfill(requestId, [{id: 7, name: 'Sales Demo', active: true}]);
    if (url.pathname === '/api/products') return await fulfill(requestId, {data: [{id: 501, title: 'Router Demo', sku: 'RTR-DEMO', price: 300, stock: 10}]});
    if (url.pathname === '/api/stock/rma-inventory') return await fulfill(requestId, []);
    errors.push({unexpectedRequest: request.url});
    await fulfill(requestId, {message: 'Unmocked UI-test request'}, 500);
  } catch (error) { errors.push({testHandler: error.message}); }
});
const navigateList = async (path = '/dashboard/projects') => {
  await call('Page.navigate', {url: origin + path});
  await until('document.querySelectorAll("table tbody a").length === 4', 'all project rows');
};
const selectType = value => evaluate(`(()=>{const s=[...document.querySelectorAll('select')].find(e=>e.getAttribute('aria-label')==='Jenis Project');s.value=${JSON.stringify(value)};s.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
try {
  await call('Runtime.enable');
  await call('Fetch.enable', {patterns: [{urlPattern: `${origin}/api/*`, requestStage: 'Request'}]});
  await call('Page.addScriptToEvaluateOnNewDocument', {source: "localStorage.setItem('locale','id');localStorage.removeItem('auth_token');"});
  await call('Emulation.setDeviceMetricsOverride', {width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false});
  await navigateList();
  assert.equal(await evaluate('[...document.querySelectorAll("main h2")].some(h=>h.innerText === "Project")'), true);
  assert.equal(await evaluate('[...document.querySelectorAll("table tbody a")].every(a=>a.innerText === "Manage Project")'), true);
  for (const [type, count] of [['installation', 2], ['maintenance_service', 1], ['invest', 1]]) {
    await selectType(type);
    await until(`document.querySelectorAll('table tbody a').length === ${count}`, `filter ${type}`);
  }
  assert.ok(listRequests.every(request => request.page === '1'), 'Filter changes reset pagination to 1');
  await selectType('');
  await until('document.querySelectorAll("table tbody a").length === 4', 'reset filter');
  await evaluate(`(()=>{const s=document.querySelector('input[type=search]');s.value='Missing project';s.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
  await until('document.querySelector("table tbody")?.innerText.includes("Belum ada project")', 'empty state');
  await evaluate(`(()=>{const s=document.querySelector('input[type=search]');s.value='';s.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
  await until('document.querySelectorAll("table tbody a").length === 4', 'reset search');
  failNextList = true;
  await selectType('invest');
  await until('!!document.querySelector("[role=alert]")', 'load error');
  await evaluate('document.querySelector("[role=alert] button").click()');
  await until('document.querySelectorAll("table tbody a").length === 1', 'retry succeeds');
  await selectType('');
  await until('document.querySelectorAll("table tbody a").length === 4', 'all rows after retry');
  await evaluate(`document.querySelector('a[href="/dashboard/projects/new"]').click()`);
  await until(`location.pathname === '/dashboard/projects/new' && document.querySelectorAll('input[name="project-type"]').length === 3`, 'standalone new project page');
  const setField = (selector, value) => evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event(e.tagName==='SELECT'?'change':'input',{bubbles:true}));return true})()`);
  await setField('[name=customer_id]', '11');
  await until(`document.querySelector('[name=client_contact]').value === '08123456789'`, 'customer contact autofill');
  assert.equal(await evaluate(`document.querySelector('[name=client_email]').value`), 'client@example.test');
  assert.equal(await evaluate(`document.querySelector('[name=client_address]').value`), 'Customer office address');
  await setField('[name=sales_person_id]', '7');
  await setField('[name=project_name]', 'New project UI test');
  await setField('[name=project_location]', 'New project site');
  await evaluate(`(()=>{const e=document.querySelector('input[type=checkbox]');e.checked=true;e.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
  await until(`document.body.innerText.includes('Nama produk baru')`, 'inline product editor');
  await evaluate(`(()=>{const label=[...document.querySelectorAll('label')].find(e=>e.textContent.includes('Nama produk baru'));const e=label.querySelector('input');e.value='New switch';e.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
  await setField('input[type=number][min="1"]', '2');
  await setField('input[type=number][min="0"]', '500');
  await evaluate(`(()=>{const e=document.querySelector('input[name="project-type"][value=maintenance_service]');e.checked=true;e.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
  await until(`!!document.querySelector('[name=service_name]')`, 'MSA service fee fields');
  await setField('[name=service_name]', 'Network maintenance');
  await setField('[name=service_fee]', '1500');
  assert.equal(await evaluate('document.querySelectorAll("[role=dialog]").length'), 0);
  await new Promise(resolve => setTimeout(resolve, 300));
  const formScreenshot = await call('Page.captureScreenshot', {format: 'png'});
  await writeFile('storage/framework/testing/project-create.png', Buffer.from(formScreenshot.result.data, 'base64'));
  await evaluate('document.querySelector("form").requestSubmit()');
  await until(`location.pathname === '/dashboard/projects/101'`, 'successful save navigates to detail');
  assert.equal(createdPayloads.length, 1);
  assert.equal(createdPayloads[0].type, 'maintenance_service');
  assert.equal(Number(createdPayloads[0].customer_id), 11);
  assert.equal(Number(createdPayloads[0].sales_person_id), 7);
  assert.equal(createdPayloads[0].service_fee, 1500);
  assert.equal(createdPayloads[0].items[0].new_product.title, 'New switch');
  assert.equal(createdPayloads[0].items[0].unit_price, 500);
  assert.ok(!('stock' in createdPayloads[0].items[0].new_product));
  await navigateList();
  for (const project of fixtures.slice(0, 3)) {
    await evaluate(`document.querySelector('table tbody a[href="/dashboard/projects/${project.id}"]').click()`);
    await until(`location.pathname === '/dashboard/projects/${project.id}' && [...document.querySelectorAll('main h2')].some(h=>h.innerText === ${JSON.stringify(project.project_name)})`, 'correct project detail');
    await evaluate(`[...document.querySelectorAll('a')].find(a=>a.innerText==='Kembali ke Daftar Project').click()`);
    await until('document.querySelectorAll("table tbody a").length === 4', 'back to list');
  }
  await navigateList('/dashboard/project-investments');
  assert.equal(await evaluate('document.querySelector("table tbody a").getAttribute("href")'), '/dashboard/projects/101');
  await call('Page.navigate', {url: origin + '/dashboard/projects'});
  await until('document.querySelectorAll("table tbody a").length === 4', 'final list');
  await new Promise(resolve => setTimeout(resolve, 600));
  const screenshot = await call('Page.captureScreenshot', {format: 'png'});
  await writeFile('storage/framework/testing/project-listing.png', Buffer.from(screenshot.result.data, 'base64'));
  await call('Emulation.setDeviceMetricsOverride', {width: 390, height: 844, deviceScaleFactor: 1, mobile: true});
  assert.equal(await evaluate('document.documentElement.scrollWidth <= window.innerWidth'), true, 'Mobile page does not overflow horizontally');
  assert.deepEqual(errors, []);
  console.log('PASS list filters, standalone creation page, customer autofill, inline new product, MSA fee, save payload/navigation, detail links, legacy route, and mobile layout. UI fixture data only.');
} finally {
  await call('Fetch.disable');
  const closed = new Promise(resolve => ws.addEventListener('close', resolve, {once: true}));
  ws.close();
  await closed;
  await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
}
