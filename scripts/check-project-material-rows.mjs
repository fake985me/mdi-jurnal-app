import assert from 'node:assert/strict';
import { groupProjectMaterials } from '../resources/js/utils/projectMaterialRows.js';

const rows = [
  {id: 1, name: 'Cable', unit: 'Meter', quantity_planned: 200, total_price: 2000},
  {id: 2, name: 'Cable', unit: 'Meter', quantity_planned: 200, total_price: 500, is_service: true},
  {id: 3, name: ' Cable ', unit: 'Meter', quantity_planned: 600, total_price: 6000},
  {id: 4, name: 'Cable', unit: 'Meter', quantity_planned: 600, total_price: 1500, is_service: true},
  {id: 5, name: 'Testing', unit: 'Lot', quantity_planned: 1, total_price: 1000, is_service: true},
  {id: 6, name: 'Cable', unit: 'Roll', quantity_planned: 200, total_price: 300},
  {id: 7, name: 'Cable', unit: 'Meter', quantity_planned: 200, total_price: 700},
  {id: 8, name: 'Cable', unit: 'Meter', quantity_planned: 200, total_price: 100, is_service: true},
];
const grouped = groupProjectMaterials(rows);
assert.equal(grouped.length, 5);
assert.deepEqual(grouped.filter(row=>row.material).map(row=>[row.material.id,row.service?.id]), [[1,2],[3,4],[6,undefined],[7,8]]);
assert.equal(grouped.at(-1).service.id, 5);
assert.equal(grouped[0].material, rows[0], 'Edits must retain original material identity');
assert.equal(grouped[0].service, rows[1], 'Service edits must target its own record');
assert.equal(grouped.reduce((sum,row)=>sum+Number(row.material?.total_price||0)+Number(row.service?.total_price||0),0), rows.reduce((sum,row)=>sum+row.total_price,0));
console.log('PASS material/service pairing, repeated scopes, service-only work, edit identities and unchanged totals');
