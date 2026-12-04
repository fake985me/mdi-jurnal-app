import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as XLSX from 'xlsx';
import { readInstallationBudget, readInstallationEntries, buildInstallationBudgetTemplateWorkbook, buildInstallationEntriesTemplateWorkbook } from '../resources/js/utils/installationWorkbook.js';

const workbook = XLSX.utils.book_new();
const sheet = { '!ref': 'C3:U9', D3: { t: 's', v: 'Item Material' }, E3: { t: 's', v: 'Satuan' }, G3: { t: 's', v: 'Volume' } };
for (const [row, values] of [[7, { C: 1, D: 'Rack', E: 'Unit', G: 1, M: 100, T: 50, N: 140, U: 80 }],
  [9, { C: 2, D: 'Cable breakdown', E: 'Meter', G: 0.125 }]]) {
  for (const [column, value] of Object.entries(values)) sheet[`${column}${row}`] = { t: typeof value === 'number' ? 'n' : 's', v: value };
}
XLSX.utils.book_append_sheet(workbook, sheet, 'RAB');
const data = XLSX.write(workbook, { type: 'buffer', bookType: 'xlsx' });
const lines = readInstallationBudget(data);
assert.equal(lines.length, 2);
assert.equal(lines[0].service_cost, 50);
assert.equal(lines[0].material_price, 140);
assert.equal(lines[1].material_cost, 0);
assert.equal(lines[1].quantity, 0.125);
assert.throws(() => readInstallationBudget(new Uint8Array()), /unsupported/);

const compact = readInstallationBudget(readFileSync('Template-RAB-Instalasi.xlsx'));
assert.equal(compact.length, 21, 'Zero material-cost service rows must remain included');
assert.deepEqual(compact[0], {name:'Rack 42U',unit:'Unit',quantity:1,material_cost:7280000,service_cost:500000,material_price:11375000,service_price:750000,notes:''});
assert.equal(compact[1].quantity,6);
assert.equal(compact[3].quantity,200);
assert.equal(compact[15].name,'Manhole Aktivasi');
assert.equal(compact[15].quantity,95);
assert.equal(compact[15].service_price,75000);
assert.equal(compact[20].quantity,1);
assert.equal(compact[20].material_cost,650000);
const activities=readInstallationEntries(readFileSync('template-aktivitas-instalasi.xlsx'),compact.map((line,index)=>({...line,id:index+1})));
assert.equal(activities.length,6);
assert.deepEqual(activities.map(entry=>entry.quantity),[1,6,1,200,600,5000]);
assert.ok(activities.every(entry=>['request','purchase','stock','delivery','installation','testing','expense'].includes(entry.kind)));
const generated = readInstallationBudget(XLSX.write(buildInstallationBudgetTemplateWorkbook(),{type:'buffer',bookType:'xlsx'}));
assert.equal(generated.length,2);assert.equal(generated[0].quantity,100);assert.equal(generated[0].material_cost,8500);assert.equal(generated[1].service_price,3500000);

if (process.argv[2]) {
  const source = readFileSync(process.argv[2]);
  const rows = readInstallationBudget(source);
  const report = XLSX.read(source).Sheets.Report;
  const sum = key => rows.reduce((total, row) => total + row.quantity * row[key], 0);
  assert.equal(sum('material_cost'), report.D5.v);
  assert.equal(sum('service_cost'), report.D6.v);
  assert.equal(sum('material_price') + sum('service_price'), report.D11.v);
  console.log(`PASS source workbook: ${rows.length} RAB rows; material, labor and quotation totals match Report`);
}
console.log('PASS workbook mapping, fractional volume, zero-cost breakdown rows and unsupported format');
for (const scope of ['requests', 'realization']) {
  const template = buildInstallationEntriesTemplateWorkbook({lines: [{id: 1, name: 'Cable', unit: 'm', quantity: 10}], entryScope: scope});
  const rows = XLSX.utils.sheet_to_json(template.Sheets.Activities);
  assert.equal(rows[0].Activity, scope === 'requests' ? 'request' : 'purchase');
  const guide = XLSX.utils.sheet_to_json(template.Sheets.Panduan_RAB, {header: 1});
  assert.equal(guide.some(row => row[0] === 'request'), scope === 'requests');
  assert.equal(guide.some(row => row[0] === 'purchase'), scope === 'realization');
}
