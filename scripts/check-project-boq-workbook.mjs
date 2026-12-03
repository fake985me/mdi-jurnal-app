import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as XLSX from 'xlsx';
import { readProjectBoq, projectBoqItems } from '../resources/js/utils/projectBoqWorkbook.js';

const actual=readProjectBoq(readFileSync('BoQ Project.xlsx'))[0];
assert.equal(actual.lines.length,22);assert.equal(actual.errors.length,0);
assert.deepEqual(actual.lines[0],{row:5,name:'Rack 42U',unit:'Unit',quantity:1,material:11375000,service:750000});
const items=projectBoqItems(actual.lines);
assert.equal(items.length,38);assert.equal(items.reduce((sum,item)=>sum+item.quantity*item.unit_price,0),245367500);
assert.equal(actual.summaryTotal,25626750);
assert.ok(items.some(item=>item.name==='APAR Thermatic'&&item.unit_price===0));
assert.ok(items.some(item=>item.name==='Manhole Aktivasi'&&item.kind==='service'));
assert.ok(!items.some(item=>item.name.startsWith('Total')));

function workbook(rows){const book=XLSX.utils.book_new();XLSX.utils.book_append_sheet(book,XLSX.utils.aoa_to_sheet(rows),'BoQ');return XLSX.write(book,{type:'buffer',bookType:'xlsx'});}
const header=['No','Item Material','Satuan','Volume','Harga',null,'Total Harga Material + Jasa'];
const subheader=[null,null,null,null,'Material','Jasa',null];
const valid=readProjectBoq(workbook([header,subheader,[1,'Cable','Meter',2,'Rp 1.000,50','250,25',1250.75]]))[0];
assert.equal(valid.errors.length,0);assert.equal(valid.lines[0].material,1000.5);assert.equal(valid.lines[0].service,250.25);
const invalid=readProjectBoq(workbook([header,subheader,[1,'Cable','Meter',1.25,-1,20,19],[2,'Cable','',0,10,0,10]]))[0];
assert.ok(invalid.errors.some(issue=>issue.row===3&&issue.field==='quantity'));
assert.ok(invalid.errors.some(issue=>issue.field==='material'));
assert.ok(invalid.errors.some(issue=>issue.row===4&&issue.field==='unit'));
const fractional=readProjectBoq(workbook([header,subheader,[1,'Fraction','Meter','0.125',10,0,10]]))[0];
assert.ok(fractional.errors.some(issue=>issue.field==='quantity'));
assert.throws(()=>readProjectBoq(workbook([['Wrong','Columns']])) ,/invalidHeader/);
console.log('PASS actual BoQ: offset/merged header, 22 rows/38 material-service items, quantity totals, summary mismatch, zero prices, service-only lines, localized prices and invalid rows.');
