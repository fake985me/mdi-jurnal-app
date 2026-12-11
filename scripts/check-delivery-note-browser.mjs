import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { inflateSync } from 'node:zlib';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { parse } from '@vue/compiler-sfc';
import { deliveryNotePrintStyles } from '../resources/js/utils/deliveryNotePrintStyles.js';

globalThis.localStorage = { getItem: () => 'en', setItem() {}, removeItem() {} };
const server = await createServer({configFile: false, cacheDir: 'node_modules/.vite-delivery-note',
  plugins: [vue()], server: {middlewareMode: true, hmr: false}, appType: 'custom', ssr: {noExternal: ['vue-i18n']}});
let ws, target;
try {
  const {default: DeliveryNote} = await server.ssrLoadModule('/resources/js/components/print/DeliveryNote.vue');
  const {default: i18n} = await server.ssrLoadModule('/resources/js/i18n.js');
  const note = {number: 'DN-SALE-000009', type: 'Penjualan', date: '2026-11-18', recipient: 'Customer no 1',
    destination: 'Jalan customer no 1, Jakarta', contact: '987654321', po: 'PO.001test01', courier: 'JNE',
    tracking: 'TRK-20261118-0009', notes: 'Handle with care', totalQuantity: 80,
    items: Array.from({length: 80}, (_, index) => ({product_id: 1, product: 'DASAN GPON ONU H660GM-A',
      sku: 'GONT.001', specification: 'Dual band GPON ONT, 4 Gigabit LAN ports, Wi-Fi', description: 'DASAN',
      quantity: 1, serial: `0000${String(index + 1).padStart(4, '0')}`, product_number: index % 3 ? null : `0000-PN-${index + 1}`,
      units_per_box: 14, box_number: Math.floor(index / 14) + 1}))};
  const longItems = process.argv.includes('--long-items');
  const shortNote = process.argv.includes('--short');
  const singleSerial = process.argv.includes('--single-serial');
  const twoBoxes = process.argv.includes('--two-boxes');
  const overflowBoxes = process.argv.includes('--overflow-boxes');
  const oversizedBox = process.argv.includes('--oversized-box');
  const noSerials = process.argv.includes('--no-serials');
  const longNoSerials = process.argv.includes('--long-no-serials');
  const edgeNoSerials = process.argv.includes('--edge-no-serials');
  const withoutSerials = noSerials || longNoSerials || edgeNoSerials;
  if (longItems) {
    note.items = note.items.slice(0, 20).map((item, index) => ({...item, product_id: index + 1,
      product: `${item.product} ${index + 1}`, units_per_box: 1, box_number: 1}));
    note.totalQuantity = 20;
  }
  if (shortNote) {
    note.items = [{product: 'Rack 42U', description: 'Unit | PRJ-20261202-2S4BKNS2 / REQ-1', quantity: 1}];
    note.totalQuantity = 1;
  }
  if (singleSerial) {
    note.items = [{...note.items[0], quantity: 1}];
    note.totalQuantity = 1;
  }
  if (twoBoxes || overflowBoxes) {
    const quantity = overflowBoxes ? 20 : 1;
    note.items = [{...note.items[0], product_id: 1, quantity, units_per_box: quantity, box_number: 1},
      {...note.items[0], product_id: 2, quantity: 2, units_per_box: 2, box_number: 1}];
    note.totalQuantity = quantity + 2;
  }
  if (oversizedBox) {
    note.items = [{...note.items[0], quantity: 100, units_per_box: 100, box_number: 1}];
    note.totalQuantity = 100;
  }
  if (withoutSerials) {
    note.items = Array.from({length: longNoSerials ? 20 : edgeNoSerials ? 9 : 1}, (_, index) => ({
      ...note.items[0], product_id: index + 1, product: `Router ${index + 1}`, quantity: 20, serial: null, product_number: null,
    }));
    note.totalQuantity = note.items.length * 20;
  }
  const app = createSSRApp(DeliveryNote, {note}); app.use(i18n);
  const html = await renderToString(app);
  const {descriptor} = parse(await fs.readFile('resources/js/components/print/DeliveryNote.vue', 'utf8'));
  target = await (await fetch('http://127.0.0.1:9338/json/new?about:blank', {method: 'PUT'})).json();
  ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise(resolve => ws.addEventListener('open', resolve, {once: true}));
  let sequence = 0; const pending = new Map();
  ws.addEventListener('message', event => {const message = JSON.parse(event.data); if (message.id) {
    pending.get(message.id)?.(message); pending.delete(message.id);
  }});
  const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence; const timeout = setTimeout(() => {pending.delete(id); reject(new Error(method+' timed out'));}, 15000);
    pending.set(id, message => {clearTimeout(timeout); message.error ? reject(new Error(JSON.stringify(message.error))) : resolve(message.result);});
    ws.send(JSON.stringify({id, method, params}));
  });
  await call('Emulation.setDeviceMetricsOverride', {width: 800, height: 1000, deviceScaleFactor: 1, mobile: false});
  await call('Page.enable');
  const {frameTree} = await call('Page.getFrameTree');
  await call('Page.setDocumentContent', {frameId: frameTree.frame.id, html: `<!doctype html><html><head><base href="http://127.0.0.1:8000/"><style>@page{size:A4;margin:14mm}body{margin:0;padding:0}${descriptor.styles[0].content}</style></head><body>${html}</body></html>`});
  const evaluate = async expression => {
    const result = await call('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
    assert.ok(!result.exceptionDetails, JSON.stringify(result.exceptionDetails)); return result.result.value;
  };
  await evaluate(`Promise.all([...document.images].map(image => image.complete ? Promise.resolve() : new Promise(resolve => { image.onload = resolve; image.onerror = resolve; })))`);
  const layout = await evaluate(`({headers: document.querySelector('.items thead').innerText,
    rows: document.querySelectorAll('.items tbody tr').length,
    boxes: [...document.querySelectorAll('.serial-table')].map(table => ({count: table.tBodies[0].rows.length, first: table.tBodies[0].rows[0].cells[0].innerText})),
    overflow: [...document.querySelectorAll('.items, .serial-table, .meta')].some(table => table.getBoundingClientRect().right > document.querySelector('main').getBoundingClientRect().right + 1)})`);
  assert.equal(layout.rows, longItems || longNoSerials ? 20 : edgeNoSerials ? 9 : (twoBoxes || overflowBoxes) ? 2 : 1);
  assert.deepEqual(layout.boxes.map(box => box.count), shortNote || withoutSerials ? [] : singleSerial ? [1] : twoBoxes ? [1, 2] : overflowBoxes ? [20, 2] : oversizedBox ? [100] : longItems ? Array(20).fill(1) : [14, 14, 14, 14, 14, 10]);
  assert.ok(layout.boxes.every(box => box.first === '1'));
  assert.equal(layout.overflow, false);
  if (!shortNote && !withoutSerials) {
  assert.equal(await evaluate(`document.querySelector('.serial-table thead').innerText.includes('Product Number')`), true);
  assert.equal(await evaluate(`document.querySelector('.serial-table tbody tr').cells[2].innerText`), '0000-PN-1');
  if (!longItems && !singleSerial && !twoBoxes) assert.equal(await evaluate(`document.querySelector('.serial-table tbody tr:nth-child(2)').cells[2].innerText`), '');
  }
  const screenshot = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await fs.writeFile('storage/framework/testing/delivery-note-packing.png', Buffer.from(screenshot.data, 'base64'));
  // Exercise the production snapshot path: its inline screen styles must not
  // prevent the letterhead from repeating in print media.
  const printModule = (await fs.readFile('resources/js/utils/printDocument.js')).toString('base64');
  const paginationModule = (await fs.readFile('resources/js/utils/paginateDeliveryNote.js', 'utf8')).replace("'./printDocument'", `'data:text/javascript;base64,${printModule}'`);
  const paginationUrl = 'data:text/javascript;base64,' + Buffer.from(paginationModule).toString('base64');
  await evaluate(`(async () => {
    const { printVueDocument } = await import('data:text/javascript;base64,${printModule}');
    const { paginateDeliveryNote } = await import(${JSON.stringify(paginationUrl)});
    await paginateDeliveryNote(document.querySelector('.delivery-note'));
    window.print = () => {}; window.focus = () => {};
    await printVueDocument(document.querySelector('.delivery-note'), {
      printWindow: window, title: 'Delivery note packing check', buttonLabel: 'Print',
      printStyles: ${JSON.stringify(deliveryNotePrintStyles)}
    });
  })()`);
  await call('Emulation.setEmulatedMedia', {media: 'print'});
  const repeated = await evaluate(`({sheets: document.querySelectorAll('.note-page').length,
    headers: document.querySelectorAll('.note-page > .letterhead').length,
    footers: document.querySelectorAll('.note-page > .company-footer').length,
    signatures: document.querySelectorAll('.document-footer').length,
    signaturesOnFirst: !!document.querySelector('.note-page:first-child > .document-footer'),
    signaturesOnLast: !!document.querySelector('.note-page:last-child > .document-footer'),
    serialsOnFirst: document.querySelectorAll('.note-page:first-child .serial-table tbody tr').length,
    totalSerialRows: document.querySelectorAll('.note-page .serial-table tbody tr').length,
    totalProductRows: document.querySelectorAll('.note-page .items tbody tr').length,
    bodyOverflow: [...document.querySelectorAll('.note-body')].some(body => body.scrollHeight > body.clientHeight + 1),
    imagesLoaded: [...document.images].every(image => image.complete && image.naturalWidth > 0)})`);
  assert.equal(repeated.headers, repeated.sheets);
  assert.equal(repeated.footers, repeated.sheets);
  assert.equal(repeated.signatures, 1);
  if (!shortNote && !withoutSerials) assert.equal(repeated.signaturesOnFirst, true);
  else assert.equal(repeated.signaturesOnLast, true);
  if (withoutSerials) {
    assert.equal(await evaluate("document.querySelectorAll('.serial-heading, .serial-appendix').length"), 0);
    const numbers = await evaluate("[...document.querySelectorAll('.items tbody tr')].map(row => Number(row.cells[0].innerText))");
    assert.deepEqual(numbers, Array.from({length: layout.rows}, (_, index) => index + 1));
  }
  assert.equal(repeated.totalSerialRows, layout.boxes.reduce((sum, box) => sum + box.count, 0));
  assert.equal(repeated.totalProductRows, layout.rows);
  assert.equal(repeated.bodyOverflow, false);
  assert.equal(repeated.imagesLoaded, true);
  const pdf = await call('Page.printToPDF', {printBackground: true, preferCSSPageSize: true});
  const binary = Buffer.from(pdf.data, 'base64');
  const variant = noSerials ? 'no-serials' : longNoSerials ? 'long-no-serials' : edgeNoSerials ? 'edge-no-serials' : shortNote ? 'short' : singleSerial ? 'single-serial' : twoBoxes ? 'two-boxes' : overflowBoxes ? 'overflow-boxes' : oversizedBox ? 'oversized-box' : longItems ? 'long-items' : 'packing';
  await fs.writeFile(`storage/framework/testing/delivery-note-${variant}.pdf`, binary);
  const preview = await call('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  await fs.writeFile(`storage/framework/testing/delivery-note-${variant}.png`, Buffer.from(preview.data, 'base64'));
  const objects = new Map([...binary.toString('latin1').matchAll(/(\d+) 0 obj\b([\s\S]*?)endobj/g)].map(match => [match[1], match[2]]));
  let pages = 0;
  for (const body of objects.values()) {
    if (!/\/Type \/Page\b/.test(body)) continue;
    pages++;
    const reference = body.match(/\/Contents (\d+) 0 R/);
    const stream = objects.get(reference?.[1])?.match(/stream\r?\n([\s\S]*?)\r?\nendstream/);
    assert.ok(stream, 'PDF page content must be readable');
    const content = inflateSync(Buffer.from(stream[1], 'latin1')).toString('latin1');
    assert.equal([...content.matchAll(/\/\S+ Do/g)].length, 2, `Page ${pages}: both header logo images must be printed`);
    assert.ok(content.includes('18 24 m'), `Page ${pages}: footer address graphic must be printed`);
    // Follow PDF transforms to check the actual printed footer position, rather
    // than relying on the browser's unpaginated screen bounding rectangle.
    let matrix = [1, 0, 0, 1, 0, 0]; const stack = [];
    const number = '-?(?:\\d*\\.)?\\d+';
    const commands = new RegExp(`(?:${number}\\s+){6}cm|\\bq\\b|\\bQ\\b|18 24 m`, 'g');
    for (const match of content.matchAll(commands)) {
      const command = match[0];
      if (command === 'q') stack.push([...matrix]);
      else if (command === 'Q') matrix = stack.pop();
      else if (command.endsWith('cm')) {
        const [a, b, c, d, e, f] = command.split(/\s+/).slice(0, 6).map(Number);
        const [A, B, C, D, E, F] = matrix;
        matrix = [A*a+C*b, B*a+D*b, A*c+C*d, B*c+D*d, A*e+C*f+E, B*e+D*f+F];
      } else {
        const fromBottomMm = (matrix[1]*18 + matrix[3]*24 + matrix[5]) * 25.4 / 72;
        assert.ok(fromBottomMm > 25 && fromBottomMm < 40,
          `Page ${pages}: address rule must stay near the page bottom (${fromBottomMm.toFixed(1)}mm)`);
      }
    }
  }
  assert.equal(pages, repeated.sheets, 'Each measured sheet must produce exactly one PDF page without trailing blanks');
  if (shortNote || singleSerial || twoBoxes || noSerials) assert.equal(pages, 1, 'Short delivery notes including their serial list must fit on one sheet');
  else assert.ok(pages > 1, 'Fixture must exercise multiple printed pages');
  if (overflowBoxes) {
    assert.equal(pages, 2);
    assert.equal(repeated.serialsOnFirst, 0);
  }
  console.log(JSON.stringify({layout, repeated, pages, letterheadOnEveryPage: true}, null, 2));
} finally {
  ws?.close();
  if (target) await fetch(`http://127.0.0.1:9338/json/close/${target.id}`);
  await server.close();
}
