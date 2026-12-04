import * as XLSX from 'xlsx';

const VALID_KINDS = ['request', 'purchase', 'stock', 'delivery', 'installation', 'testing', 'expense'];
const FINANCIAL_KINDS = ['request', 'purchase', 'stock', 'expense'];

const KIND_ALIASES = {
  request: 'request',
  'funding request': 'request',
  'pengajuan dana': 'request',
  pengajuan: 'request',
  purchase: 'purchase',
  'actual material purchase': 'purchase',
  'realisasi pembelian material': 'purchase',
  'pembelian material': 'purchase',
  pembelian: 'purchase',
  stock: 'stock',
  'office stock usage': 'stock',
  'pemakaian stok kantor': 'stock',
  'stok kantor': 'stock',
  delivery: 'delivery',
  'materials at site': 'delivery',
  'material sampai lokasi': 'delivery',
  'sampai lokasi': 'delivery',
  pengiriman: 'delivery',
  installation: 'installation',
  'installation completed': 'installation',
  'pemasangan selesai': 'installation',
  'pekerjaan terpasang': 'installation',
  pemasangan: 'installation',
  instalasi: 'installation',
  testing: 'testing',
  'testing passed': 'testing',
  'lulus pengujian': 'testing',
  pengujian: 'testing',
  uji: 'testing',
  expense: 'expense',
  'actual material / labor expense': 'expense',
  'biaya aktual material / jasa': 'expense',
  'biaya aktual': 'expense',
  biaya: 'expense',
};

const CATEGORY_ALIASES = {
  material: 'material',
  barang: 'material',
  service: 'service',
  labor: 'service',
  labour: 'service',
  jasa: 'service',
  layanan: 'service',
};

const normText = value => String(value ?? '').replace(/\s+/g, ' ').trim();
const normKey = value => normText(value).toLowerCase();
const roundTo = (num, decimals) => {
  const factor = 10 ** decimals;
  return Math.round(num * factor) / factor;
};

function parseNumber(value, decimals = 2) {
  if (value === null || value === undefined || value === '') return null;
  if (typeof value === 'number') return Number.isFinite(value) ? roundTo(value, decimals) : null;
  let text = normText(value).replace(/^(rp|idr)\s*/i, '');
  if (!text) return null;
  if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(text)) {
    text = text.replace(/\./g, '').replace(',', '.');
  } else if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(text)) {
    text = text.replace(/,/g, '');
  } else if (/^-?\d+,\d+$/.test(text)) {
    text = text.replace(',', '.');
  }
  const parsed = Number(text);
  return Number.isFinite(parsed) ? roundTo(parsed, decimals) : null;
}

function pad2(value) {
  return String(value).padStart(2, '0');
}

export function normalizeExcelDate(value, fallback = '') {
  if (value === null || value === undefined || value === '') return fallback;
  if (value instanceof Date && !Number.isNaN(value.getTime())) {
    return `${value.getFullYear()}-${pad2(value.getMonth() + 1)}-${pad2(value.getDate())}`;
  }
  if (typeof value === 'number' && Number.isFinite(value) && value > 1) {
    const parsed = XLSX.SSF.parse_date_code(value);
    if (parsed && parsed.y && parsed.m && parsed.d) {
      return `${parsed.y}-${pad2(parsed.m)}-${pad2(parsed.d)}`;
    }
  }
  const text = normText(value);
  if (!text) return fallback;
  const isoMatch = text.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})/);
  if (isoMatch) {
    return `${isoMatch[1]}-${pad2(isoMatch[2])}-${pad2(isoMatch[3])}`;
  }
  const slashMatch = text.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
  if (slashMatch) {
    const first = Number(slashMatch[1]);
    const second = Number(slashMatch[2]);
    const year = slashMatch[3];
    // Support both DD/MM/YYYY and US MM/DD/YYYY when second > 12
    const [day, month] = first <= 12 && second > 12 ? [second, first] : [first, second];
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      return `${year}-${pad2(month)}-${pad2(day)}`;
    }
  }
  return fallback;
}

function safeFileCode(projectCode = 'PROJECT') {
  return normText(projectCode).replace(/[^a-zA-Z0-9_-]+/g, '-') || 'PROJECT';
}

function readStandardBudgetSheet(sheet) {
  const rows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: true });
  if (!rows.length) return null;
  let headerMap = null;
  let headerRowIdx = 0;
  for (let r = 0; r < Math.min(rows.length, 10); r++) {
    const map = {};
    (rows[r] || []).forEach((cell, idx) => {
      const key = normKey(cell);
      if (['material / work', 'material / pekerjaan', 'item material', 'item', 'name', 'nama item'].includes(key)) map.name = idx;
      else if (['unit', 'satuan'].includes(key)) map.unit = idx;
      else if (['quantity', 'qty', 'volume', 'rencana volume', 'jumlah'].includes(key)) map.quantity = idx;
      else if (['material cost', 'material_cost', 'modal material / satuan', 'modal material'].includes(key)) map.material_cost = idx;
      else if (['service cost', 'service_cost', 'labor cost', 'modal jasa / satuan', 'modal jasa'].includes(key)) map.service_cost = idx;
      else if (['material price', 'material_price', 'harga jual material / satuan', 'harga jual material', 'jual material / satuan', 'jual material'].includes(key)) map.material_price = idx;
      else if (['service price', 'service_price', 'labor price', 'harga jual jasa / satuan', 'harga jual jasa', 'jual jasa / satuan', 'jual jasa'].includes(key)) map.service_price = idx;
      else if (['notes', 'catatan', 'keterangan'].includes(key)) map.notes = idx;
    });
    if (['name', 'unit', 'quantity', 'material_cost', 'service_cost', 'material_price', 'service_price'].every(key => map[key] !== undefined)) {
      headerMap = map;
      headerRowIdx = r;
      break;
    }
  }
  if (!headerMap) return null;
  const lines = [];
  const limit = Math.min(rows.length, 50000);
  for (let i = headerRowIdx + 1; i < limit; i++) {
    const row = rows[i] || [];
    const name = normText(row[headerMap.name]);
    const unit = normText(row[headerMap.unit]);
    const qtyRaw = row[headerMap.quantity];
    if (!name && !unit && (qtyRaw === '' || qtyRaw === null || qtyRaw === undefined)) continue;
    if (!name) continue;
    lines.push({
      name,
      unit,
      quantity: parseNumber(qtyRaw, 3) ?? 0,
      material_cost: headerMap.material_cost !== undefined ? (parseNumber(row[headerMap.material_cost], 2) ?? 0) : 0,
      service_cost: headerMap.service_cost !== undefined ? (parseNumber(row[headerMap.service_cost], 2) ?? 0) : 0,
      material_price: headerMap.material_price !== undefined ? (parseNumber(row[headerMap.material_price], 2) ?? 0) : 0,
      service_price: headerMap.service_price !== undefined ? (parseNumber(row[headerMap.service_price], 2) ?? 0) : 0,
      notes: headerMap.notes !== undefined ? normText(row[headerMap.notes]) : '',
    });
  }
  return lines;
}

// Read either the supplied Pejaten RAB layout or the standard downloadable RAB template; ignore formulas, macros and instructions.
export function readInstallationBudget(data) {
  if (!data || (data.byteLength !== undefined && data.byteLength === 0) || (data.length !== undefined && data.length === 0)) {
    throw new Error('unsupported');
  }
  const workbook = XLSX.read(data, { type: 'array' });
  // A sheet named RAB can use either layout. Explicit column headers take priority.
  for (const sheetName of workbook.SheetNames || []) {
    const candidate = workbook.Sheets[sheetName];
    if (!candidate || !candidate['!ref']) continue;
    const lines = readStandardBudgetSheet(candidate);
    if (lines) {
      if (!lines.length || lines.length > 5000) throw new Error('unsupported');
      return lines;
    }
  }
  const rabSheet = workbook.Sheets.RAB;
  if (rabSheet && rabSheet['!ref'] && XLSX.utils.decode_range(rabSheet['!ref']).e.c >= 20 && String(rabSheet.D3?.v || '').trim() === 'Item Material') {
    const lines = [];
    const lastRow = Math.min(XLSX.utils.decode_range(rabSheet['!ref']).e.r + 1, 50000);
    for (let row = 6; row <= lastRow; row++) {
      const value = column => rabSheet[`${column}${row}`]?.v;
      const name = normText(value('D'));
      if (!name || /^(item\s*material|uraian|deskripsi|sub\s*total|subtotal|total|grand\s*total|jumlah|ppn|pph|pajak|rekap|catatan|note)\b/i.test(name)) {
        continue;
      }
      const rawNo = value('C');
      const hasItemNo = typeof rawNo === 'number'
        ? (Number.isFinite(rawNo) && rawNo > 0)
        : /^\d+([.,]\d+|[a-z])?$/i.test(normText(rawNo));
      const unit = normText(value('E'));
      const quantity = parseNumber(value('G'), 3) ?? 0;
      if (quantity <= 0 || (!hasItemNo && !unit)) continue;
      lines.push({
        name,
        unit: unit || 'Unit',
        quantity,
        material_cost: parseNumber(value('M'), 2) ?? 0,
        service_cost: parseNumber(value('T'), 2) ?? 0,
        material_price: parseNumber(value('N'), 2) ?? 0,
        service_price: parseNumber(value('U'), 2) ?? 0,
        notes: '',
      });
    }
    if (!lines.length || lines.length > 5000) throw new Error('unsupported');
    return lines;
  }

  throw new Error('unsupported');
}

export function buildInstallationBudgetTemplateWorkbook(projectCode = 'PROJECT') {
  const wb = XLSX.utils.book_new();
  const dataRows = [
    ['Material / Work', 'Unit', 'Quantity', 'Material Cost', 'Service Cost', 'Material Price', 'Service Price', 'Notes'],
    ['UTP Cat6 Cable', 'Meter', 100, 8500, 3500, 12500, 5500, 'Contoh barang + jasa pasang'],
    ['Jasa Instalasi & Konfigurasi', 'Lot', 1, 0, 2500000, 0, 3500000, 'Contoh item murni jasa (Material Cost = 0)'],
  ];
  const sheet = XLSX.utils.aoa_to_sheet(dataRows);
  sheet['!cols'] = [
    { wch: 34 }, { wch: 14 }, { wch: 12 }, { wch: 16 },
    { wch: 16 }, { wch: 16 }, { wch: 16 }, { wch: 38 },
  ];
  XLSX.utils.book_append_sheet(wb, sheet, 'RAB_Template');

  const guideRows = [
    ['Panduan Impor RAB Instalasi / Installation Budget Import Guide', `Proyek: ${projectCode}`],
    [],
    ['Kolom / Column', 'Wajib', 'Keterangan / Description'],
    ['Material / Work', 'Ya', 'Nama material atau pekerjaan jasa (maks. 255 karakter).'],
    ['Unit', 'Ya', 'Satuan seperti Meter, Unit, Titik, Lot, Paket (maks. 30 karakter).'],
    ['Quantity', 'Ya', 'Volume rencana (0,001 s/d 1.000.000; pecahan > 3 angka di belakang koma dibulatkan otomatis).'],
    ['Material Cost', 'Ya', 'Modal material per satuan. Isi 0 jika pekerjaan murni jasa.'],
    ['Service Cost', 'Ya', 'Modal jasa per satuan. Isi 0 jika hanya pengadaan material.'],
    ['Material Price', 'Ya', 'Harga jual material per satuan.'],
    ['Service Price', 'Ya', 'Harga jual jasa per satuan.'],
    ['Notes', 'Opsional', 'Catatan tambahan untuk baris RAB.'],
  ];
  const guideSheet = XLSX.utils.aoa_to_sheet(guideRows);
  guideSheet['!cols'] = [{ wch: 24 }, { wch: 12 }, { wch: 68 }];
  XLSX.utils.book_append_sheet(wb, guideSheet, 'Panduan');
  return wb;
}

export function downloadInstallationBudgetTemplate(projectCode = 'PROJECT') {
  const wb = buildInstallationBudgetTemplateWorkbook(projectCode);
  XLSX.writeFile(wb, `${safeFileCode(projectCode)}-template-rab-instalasi.xlsx`);
}

export function buildInstallationEntriesTemplateWorkbook({
  lines = [],
  projectCode = 'PROJECT',
  projectStatus = 'active',
  defaultDate = '',
  entryScope = 'all',
} = {}) {
  const wb = XLSX.utils.book_new();
  const dateStr = defaultDate || new Date().toISOString().slice(0, 10);
  const activityHeaders = [
    'Line ID',
    'Material / Work',
    'Unit',
    'Activity',
    'Date (YYYY-MM-DD)',
    'Cost Category',
    'Quantity',
    'Amount',
    'Reference',
    'Notes',
  ];

  const starterRows = lines.length
    ? lines.map(line => {
      const isServiceOnly = Number(line.material_cost) <= 0 && Number(line.service_cost) > 0;
      const defaultKind = entryScope === 'requests' || (entryScope === 'all' && projectStatus === 'pending')
        ? 'request'
        : (isServiceOnly ? 'installation' : 'purchase');
      return [
        line.id,
        line.name,
        line.unit,
        defaultKind,
        dateStr,
        isServiceOnly ? 'service' : 'material',
        '',
        '',
        '',
        '',
      ];
    })
    : [['', '', '', entryScope === 'realization' ? 'purchase' : 'request', dateStr, 'material', '', '', '', '']];

  const activitySheet = XLSX.utils.aoa_to_sheet([activityHeaders, ...starterRows]);
  activitySheet['!cols'] = [
    { wch: 10 }, { wch: 32 }, { wch: 12 }, { wch: 18 }, { wch: 18 },
    { wch: 16 }, { wch: 14 }, { wch: 18 }, { wch: 24 }, { wch: 34 },
  ];
  XLSX.utils.book_append_sheet(wb, activitySheet, 'Activities');

  const guideRows = [
    ['Panduan Impor Pengajuan, Realisasi & Progres / Activity Import Guide', `Proyek: ${projectCode}`],
    ['Catatan Penting:', 'Baris pada sheet Activities yang kolom Quantity, Amount, Reference, dan Notes-nya dikosongkan akan dilewati otomatis. Anda dapat menggandakan baris untuk mencatat beberapa aktivitas sekaligus (maks. 5.000 baris, maks. ukuran file 60 MB).'],
    [],
    ['Kode Activity (Kolom Activity)', 'Nama Aktivitas (ID / EN)', 'Cost Category', 'Quantity', 'Amount', 'Reference'],
    ['request', 'Pengajuan dana / Funding request', 'material / service (Wajib)', 'Opsional (jumlah pengajuan)', 'Wajib (> 0)', 'Opsional'],
    ['purchase', 'Realisasi pembelian material / Actual material purchase', 'Otomatis material', 'Wajib (> 0)', 'Wajib (> 0)', 'Wajib (No. PO/Nota)'],
    ['stock', 'Pemakaian stok kantor / Office stock usage', 'Otomatis material', 'Wajib (> 0)', 'Wajib (>= 0)', 'Wajib (No. Dokumen)'],
    ['delivery', 'Material sampai lokasi / Materials at site', 'Kosongkan', 'Wajib (> 0)', 'Kosongkan', 'Opsional (No. SJ)'],
    ['installation', 'Pemasangan selesai / Installation completed', 'Kosongkan', 'Wajib (> 0)', 'Kosongkan', 'Opsional'],
    ['testing', 'Lulus pengujian / Testing passed', 'Kosongkan', 'Wajib (> 0)', 'Kosongkan', 'Opsional (No. BAST/Uji)'],
    ['expense', 'Biaya aktual material / jasa / Actual material / labor expense', 'material / service (Wajib)', 'Opsional (jumlah biaya)', 'Wajib (> 0)', 'Opsional'],
    [],
    ['Daftar Baris RAB Proyek Ini (Referensi Line ID & Nama Item)'],
    ['Line ID', 'Material / Work', 'Unit', 'Planned Qty', 'Material Cost / Unit', 'Service Cost / Unit'],
    ...lines.map(line => [
      line.id,
      line.name,
      line.unit,
      Number(line.quantity || 0),
      Number(line.material_cost || 0),
      Number(line.service_cost || 0),
    ]),
  ];
  const guideSheet = XLSX.utils.aoa_to_sheet(guideRows.filter(row =>
    !VALID_KINDS.includes(row[0]) || entryScope === 'all' || (row[0] === 'request') === (entryScope === 'requests')));
  guideSheet['!cols'] = [
    { wch: 16 }, { wch: 46 }, { wch: 24 }, { wch: 16 }, { wch: 20 }, { wch: 24 },
  ];
  XLSX.utils.book_append_sheet(wb, guideSheet, 'Panduan_RAB');
  return wb;
}

export function downloadInstallationEntriesTemplate(options = {}) {
  const wb = buildInstallationEntriesTemplateWorkbook(options);
  const label = options.entryScope === 'requests' ? 'pengajuan' : options.entryScope === 'realization' ? 'realisasi' : 'aktivitas';
  XLSX.writeFile(wb, `${safeFileCode(options.projectCode)}-template-${label}-instalasi.xlsx`);
}

function matchBudgetLineId(rawLineId, rawItemName, lines) {
  if (rawLineId !== '' && rawLineId !== null && rawLineId !== undefined) {
    const idNum = Number(rawLineId);
    if (Number.isInteger(idNum) && lines.some(line => Number(line.id) === idNum)) {
      return idNum;
    }
  }
  const target = normKey(rawItemName);
  if (!target) return '';
  const exactMatches = lines.filter(line => normKey(line.name) === target || normKey(`${line.name} (${line.unit})`) === target);
  if (exactMatches.length === 1) return Number(exactMatches[0].id);
  const stripped = target.replace(/\s*\([^)]*\)\s*$/, '').trim();
  const strippedMatches = lines.filter(line => normKey(line.name) === stripped);
  if (strippedMatches.length === 1) return Number(strippedMatches[0].id);
  return exactMatches[0] ? Number(exactMatches[0].id) : '';
}

export function readInstallationEntries(data, lines = [], fallbackDate = '') {
  if (!data || (data.byteLength !== undefined && data.byteLength === 0) || (data.length !== undefined && data.length === 0)) {
    throw new Error('unsupported');
  }
  const workbook = XLSX.read(data, { type: 'array' });
  let targetRows = null;
  let headerMap = null;
  let headerRowIdx = 0;

  for (const sheetName of workbook.SheetNames || []) {
    const sheet = workbook.Sheets[sheetName];
    if (!sheet || !sheet['!ref']) continue;
    const rows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: true });
    if (!rows.length) continue;
    for (let r = 0; r < Math.min(rows.length, 10); r++) {
      const map = {};
      (rows[r] || []).forEach((cell, idx) => {
        const key = normKey(cell);
        if (['line id', 'line_id', 'id baris', 'id'].includes(key)) map.lineId = idx;
        else if (['material / work', 'material / pekerjaan', 'budget item', 'item', 'nama item', 'material'].includes(key)) map.item = idx;
        else if (['activity', 'jenis aktivitas', 'aktivitas', 'kind'].includes(key)) map.kind = idx;
        else if (['date', 'date (yyyy-mm-dd)', 'tanggal', 'entry_date', 'entry date'].includes(key)) map.date = idx;
        else if (['cost category', 'kategori biaya', 'category', 'kategori'].includes(key)) map.category = idx;
        else if (['quantity', 'qty', 'volume', 'jumlah', 'tambahan volume'].includes(key)) map.quantity = idx;
        else if (['amount', 'nominal', 'nilai', 'biaya'].includes(key)) map.amount = idx;
        else if (['reference', 'nomor dokumen / referensi', 'referensi', 'no dokumen', 'document'].includes(key)) map.reference = idx;
        else if (['notes', 'catatan', 'keterangan'].includes(key)) map.notes = idx;
      });
      if (map.kind !== undefined && (map.lineId !== undefined || map.item !== undefined)) {
        targetRows = rows;
        headerMap = map;
        headerRowIdx = r;
        break;
      }
    }
    if (targetRows) break;
  }

  if (!targetRows || !headerMap) {
    // Check if the user accidentally uploaded a RAB budget workbook on the Activities tab
    try {
      if (readInstallationBudget(data)?.length) throw new Error('rab_file');
    } catch (inner) {
      if (inner?.message === 'rab_file') throw inner;
    }
    throw new Error('unsupported');
  }

  const defaultDate = fallbackDate || new Date().toISOString().slice(0, 10);
  const entries = [];
  const limit = Math.min(targetRows.length, 50000);

  for (let i = headerRowIdx + 1; i < limit; i++) {
    const row = targetRows[i] || [];
    const rawLineId = headerMap.lineId !== undefined ? row[headerMap.lineId] : '';
    const rawItem = headerMap.item !== undefined ? row[headerMap.item] : '';
    const rawKind = headerMap.kind !== undefined ? row[headerMap.kind] : '';
    const rawDate = headerMap.date !== undefined ? row[headerMap.date] : '';
    const rawCategory = headerMap.category !== undefined ? row[headerMap.category] : '';
    const rawQuantity = headerMap.quantity !== undefined ? row[headerMap.quantity] : '';
    const rawAmount = headerMap.amount !== undefined ? row[headerMap.amount] : '';
    const rawReference = headerMap.reference !== undefined ? row[headerMap.reference] : '';
    const rawNotes = headerMap.notes !== undefined ? row[headerMap.notes] : '';

    const hasValueInput = [rawQuantity, rawAmount, rawReference, rawNotes].some(val => normText(val) !== '');
    if (!hasValueInput) continue;

    const kindKey = normKey(rawKind);
    const kind = KIND_ALIASES[kindKey] || (VALID_KINDS.includes(kindKey) ? kindKey : '');
    const matchedLineId = matchBudgetLineId(rawLineId, rawItem, lines);
    const matchedLine = lines.find(line => Number(line.id) === Number(matchedLineId));
    const categoryKey = normKey(rawCategory);
    const defaultCategory = matchedLine && Number(matchedLine.material_cost) <= 0 && Number(matchedLine.service_cost) > 0 ? 'service' : 'material';
    const category = CATEGORY_ALIASES[categoryKey] || defaultCategory;

    const parsedQty = parseNumber(rawQuantity, 3);
    const parsedAmt = parseNumber(rawAmount, 2);

    entries.push({
      installation_budget_line_id: matchedLineId,
      item_label: normText(rawItem),
      kind: kind || 'request',
      kind_unrecognized: Boolean(kindKey && !kind),
      entry_date: normalizeExcelDate(rawDate, defaultDate),
      category: ['purchase', 'stock'].includes(kind) ? 'material' : category,
      quantity: parsedQty ?? '',
      amount: FINANCIAL_KINDS.includes(kind) ? (parsedAmt ?? '') : 0,
      reference: normText(rawReference),
      notes: normText(rawNotes),
    });
  }

  if (entries.length > 5000) throw new Error('unsupported');
  if (!entries.length) throw new Error('empty');
  return entries;
}
