<?php

namespace App\Services;

use App\Exports\DeliverySerialTemplate;
use App\Models\{Delivery, DeliveryItem, Product, Sale, SaleItem};
use Illuminate\Database\Eloquent\Collection;

class ProjectShipmentWorkbookService
{
    public function template(Product $product, int $quantity, array $serials, array $numbers, array $packing, array $sizes): DeliverySerialTemplate
    {
        // Reuse the sales template, including headings, box layout and text formats.
        // These models exist only in memory; no sale or delivery is created.
        $sale = (new Sale)->setRelation('items', new Collection([
            (new SaleItem(['product_id' => $product->id, 'quantity' => $quantity]))->setRelation('product', $product),
        ]));
        $items = new Collection;
        foreach ($serials as $index => $serial) $items->push(new DeliveryItem([
            'product_id' => $product->id, 'quantity' => 1, 'serial_number' => $serial,
            'product_number' => $numbers[$index] ?? null, ...($packing[$index] ?? []),
        ]));
        $delivery = (new Delivery)->setRelation('sale', $sale)->setRelation('items', $items);
        return new DeliverySerialTemplate($delivery, $sizes);
    }

    public function parse(array $rows, Product $product, int $quantity, array $serials, array $numbers, array $packing): array
    {
        $units = [];
        foreach ($serials as $index => $serial) $units[strtolower($serial)] = [
            'serial' => $serial, 'number' => $numbers[$index] ?? null, 'packing' => $packing[$index] ?? [],
        ];
        $incoming = [];
        foreach ($rows as $index => $row) {
            $serial = trim((string) ($row['serial_number'] ?? $row['sn'] ?? ''));
            $number = trim((string) ($row['product_number'] ?? ''));
            if ($serial === '' && $number === '') continue;
            $line = $index + 2;
            $this->check($serial !== '' && mb_strlen($serial) <= 255 && !preg_match('/[,\r\n]/', $serial), "Baris {$line}: isi satu SN per unit (maksimal 255 karakter).");
            $this->check(mb_strlen($number) <= 255, "Baris {$line}: product_number maksimal 255 karakter.");
            $sku = trim((string) ($row['sku'] ?? ''));
            $name = trim((string) ($row['product_name'] ?? ''));
            $this->check($sku !== '' ? $sku === $product->sku : $name === $product->title, "Baris {$line}: SKU/nama harus sesuai produk pada pengiriman.");
            $key = strtolower($serial);
            $this->check(!isset($incoming[$key]), "Baris {$line}: serial number duplikat.");
            $incoming[$key] = ['serial' => $serial, 'number' => array_key_exists('product_number', $row) ? ($number === '' ? null : $number) : ($units[$key]['number'] ?? null),
                'box' => $this->integer($row['box_number'] ?? null, $line), 'size' => $this->integer($row['units_per_box'] ?? null, $line)];
        }
        $this->check(count($incoming) > 0, 'Tidak ada serial number yang diisi.');
        $reset = !array_diff(array_keys($units), array_keys($incoming)) && collect($incoming)->contains(fn ($unit) => $unit['size'] !== null);
        $knownSize = $reset ? null : (collect($units)->pluck('packing.units_per_box')->filter()->first() ?: null);
        $sizes = collect($incoming)->pluck('size')->filter()->unique()->values();
        $this->check($sizes->count() <= 1 && (!$knownSize || $sizes->isEmpty() || $sizes->first() === (int) $knownSize), 'units_per_box harus konsisten untuk produk yang sama.');
        $size = $sizes->first() ?: $knownSize ?: $quantity;
        if ($reset) foreach ($units as &$unit) $unit['packing'] = [];
        unset($unit);
        foreach ($incoming as $key => $unit) {
            $box = $unit['box'] ?? ($units[$key]['packing']['box_number'] ?? null);
            $others = collect($units)->except($key);
            if (!$box) {
                $box = 1;
                while ($others->where('packing.box_number', $box)->count() >= $size) $box++;
            }
            $this->check($others->where('packing.box_number', $box)->count() < $size, "Box {$box} melebihi jumlah isi per box.");
            $units[$key] = ['serial' => $unit['serial'], 'number' => $unit['number'], 'packing' => ['box_number' => $box, 'units_per_box' => $size]];
        }
        $this->check(count($units) <= $quantity, 'Jumlah SN melebihi jumlah barang pada pengiriman.');
        $units = array_values($units);
        return ['serial_numbers' => array_column($units, 'serial'), 'product_numbers' => array_column($units, 'number'),
            'serial_packing' => array_column($units, 'packing'), 'imported_count' => count($incoming)];
    }

    private function integer($value, int $line): ?int
    {
        if ($value === null || $value === '') return null;
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        $this->check($integer && $integer >= 1 && $integer <= 100000, "Baris {$line}: box_number dan units_per_box harus bilangan bulat 1–100000.");
        return $integer;
    }

    private function check(bool $valid, string $message): void
    {
        if (!$valid) throw new \RuntimeException($message);
    }
}
