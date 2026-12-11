// Keep product totals separate from the individual units listed on the packing sheets.
// Items without a database product_id (manual items / project materials) appear in the
// main delivery summary table but are excluded from the Serial Number List appendix.
export function deliveryNoteLayout(items = []) {
  const products = new Map();
  for (const item of items) {
    const hasDatabaseProduct = item.product_id !== null && item.product_id !== undefined && item.product_id !== '';
    const key = hasDatabaseProduct
      ? `product:${item.product_id}`
      : `manual:${item.sku ?? ''}::${item.product ?? ''}::${item.description ?? ''}`;
    if (!products.has(key)) {
      products.set(key, { ...item, hasDatabaseProduct, quantity: 0, units: [], unitsPerBox: null });
    }
    const product = products.get(key);
    const quantity = Math.max(0, Number(item.quantity) || 0);
    product.quantity += quantity;
    if (!hasDatabaseProduct) continue;
    if (Number(item.units_per_box) > 0) product.unitsPerBox = Number(item.units_per_box);
    const serials = String(item.serial ?? '').split(/[,\n]+/).map(value => value.trim()).filter(Boolean);
    for (let index = 0; index < quantity; index++) {
      product.units.push({
        serial: serials[index] || '',
        productNumber: index === 0 ? (item.product_number ?? '') : '',
        box: Number(item.box_number) || null,
      });
    }
  }
  const serialBoxes = [];
  for (const product of products.values()) {
    if (!product.hasDatabaseProduct || !product.units.some(unit => unit.serial !== '')) continue;
    const size = product.unitsPerBox || product.quantity || 1;
    const boxes = new Map();
    // Reserve explicitly packed units before filling remaining slots with missing serials.
    for (const unit of [...product.units.filter(unit => unit.box), ...product.units.filter(unit => !unit.box)]) {
      let number = unit.box || 1;
      if (!unit.box) while ((boxes.get(number)?.length || 0) >= size) number++;
      if (!boxes.has(number)) boxes.set(number, []);
      boxes.get(number).push(unit);
    }
    for (const [number, units] of [...boxes].sort(([a], [b]) => a - b)) {
      serialBoxes.push({ product: product.product, sku: product.sku, number, units });
    }
  }
  return { products: [...products.values()], serialBoxes };
}
