import * as XLSX from 'xlsx';

const normalized = value => String(value ?? '').trim().toLowerCase().replace(/[^a-z0-9]/g, '');
const number = value => {
    if (typeof value === 'number') return Number.isFinite(value) ? value : NaN;
    let text = String(value ?? '').trim().replace(/^(rp\.?|idr)\s*/i, '').replace(/\s/g, '');
    if (!text) return 0;
    if (/^[1-9]\d{0,2}([.,]\d{3})+$/.test(text)) text = text.replace(/[.,]/g, '');
    else if (text.includes(',') && text.includes('.')) {
        const decimal = text.lastIndexOf(',') > text.lastIndexOf('.') ? ',' : '.';
        text = text.replace(decimal === ',' ? /\./g : /,/g, '').replace(',', '.');
    } else text = text.replace(',', '.');
    return /^\d+(\.\d+)?$/.test(text) ? Number(text) : NaN;
};

export function readProjectBoq(data) {
    const book = XLSX.read(data, { type: 'array', cellFormula: true });
    const sheets = [];
    for (const name of book.SheetNames) {
        const sheet = book.Sheets[name];
        if (!sheet['!ref']) continue;
        const range = XLSX.utils.decode_range(sheet['!ref']);
        if (range.e.r > 5000 || range.e.c > 200) throw new Error('tooLarge');
        const grid = XLSX.utils.sheet_to_json(sheet, { header: 1, range: XLSX.utils.encode_range({ s: { r: 0, c: 0 }, e: range.e }), defval: null, raw: true });
        const headerIndex = grid.findIndex((row, index) => index < 100 && row.some(value => ['itemmaterial', 'namaitem', 'itemname'].includes(normalized(value)))
            && row.some(value => ['volume', 'qty', 'quantity'].includes(normalized(value))));
        if (headerIndex < 0) continue;
        const header = grid[headerIndex].map(normalized), subheader = (grid[headerIndex + 1] || []).map(normalized);
        const find = aliases => header.findIndex(value => aliases.includes(value));
        const columns = { name: find(['itemmaterial', 'namaitem', 'itemname']), unit: find(['satuan', 'unit']), quantity: find(['volume', 'qty', 'quantity']) };
        const price = find(['harga', 'price']);
        columns.material = find(['hargamaterial', 'material']);
        columns.service = find(['hargajasa', 'jasa', 'serviceprice', 'labor']);
        if (price >= 0 && subheader[price] === 'material') columns.material = price;
        if (price >= 0 && subheader[price + 1] === 'jasa') columns.service = price + 1;
        if (columns.unit < 0 || (columns.material < 0 && columns.service < 0)) continue;
        const lines = [], errors = [];
        let summaryTotal = null;
        const totalColumn = find(['totalhargamaterialjasa', 'total', 'totalprice']);
        const numeric = (row, col, rowIndex) => {
            if (col < 0) return 0;
            const cell = sheet[XLSX.utils.encode_cell({ r: rowIndex, c: col })];
            if (cell?.t === 'e' || (cell?.f && (cell.v === undefined || cell.v === null || cell.v === ''))) return NaN;
            return number(row[col]);
        };
        for (let index = headerIndex + 1; index < grid.length; index++) {
            const row = grid[index], itemName = String(row[columns.name] ?? '').trim();
            if (!itemName) {
                if (totalColumn >= 0 && row.some(value => /^(grand)?total/.test(normalized(value)))) {
                    const value = number(row[totalColumn]);
                    if (Number.isFinite(value)) summaryTotal = value;
                }
                continue;
            }
            if (index === headerIndex + 1 && subheader[price] === 'material') continue;
            const unit = String(row[columns.unit] ?? '').trim();
            const quantity = numeric(row, columns.quantity, index);
            const material = numeric(row, columns.material, index), service = numeric(row, columns.service, index);
            const addError = (field, code) => errors.push({ row: index + 1, field, code });
            if (itemName.length > 255) addError('name', 'invalidText');
            if (!unit || unit.length > 50) addError('unit', 'invalidText');
            if (!Number.isInteger(quantity) || quantity < 1 || quantity > 1000000) addError('quantity', 'invalidQuantity');
            for (const [field, value] of Object.entries({ material, service })) {
                if (!Number.isFinite(value) || value < 0 || value > 9999999999.99 || Math.abs(value * 100 - Math.round(value * 100)) > 0.0001) addError(field, 'invalidPrice');
            }
            lines.push({ row: index + 1, name: itemName, unit, quantity, material, service });
        }
        if (lines.length) sheets.push({ name, lines, errors, summaryTotal });
    }
    if (!sheets.length) throw new Error('invalidHeader');
    return sheets;
}

export function projectBoqItems(lines) {
    return lines.flatMap(line => {
        const values = { name: line.name, unit: line.unit, quantity: line.quantity };
        const items = [];
        if (line.material > 0 || line.service === 0) items.push({ ...values, kind: 'material', unit_price: line.material });
        if (line.service > 0) items.push({ ...values, kind: 'service', unit_price: line.service });
        return items;
    });
}

export function downloadProjectBoqTemplate() {
    const sheet = XLSX.utils.aoa_to_sheet([
        ['No', 'Item Material', 'Satuan', 'Volume', 'Harga', null, 'Total Harga Material + Jasa'],
        [null, null, null, null, 'Material', 'Jasa', null],
        [1, 'Contoh material', 'Unit', 2, 100000, 25000, 125000],
    ]);
    sheet['!merges'] = [{ s: { r: 0, c: 4 }, e: { r: 0, c: 5 } }];
    sheet['!cols'] = [{ wch: 6 }, { wch: 40 }, { wch: 14 }, { wch: 12 }, { wch: 20 }, { wch: 20 }, { wch: 34 }];
    const book = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(book, sheet, 'BoQ');
    XLSX.writeFile(book, 'Template BoQ Project.xlsx');
}
