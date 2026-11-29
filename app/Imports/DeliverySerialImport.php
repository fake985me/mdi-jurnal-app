<?php

namespace App\Imports;

use App\Models\{Delivery, DeliveryItem};
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\{ToArray, WithHeadingRow};

class DeliverySerialImport implements ToArray, WithHeadingRow
{
    protected array $errors = [];
    protected int $importedCount = 0;

    public function __construct(protected Delivery $delivery) {}

    public function array(array $rows)
    {
        DB::transaction(function () use ($rows) {
            $delivery = Delivery::whereKey($this->delivery->id)->lockForUpdate()->firstOrFail();
            $delivery->load('sale.items.product');
            if (!$delivery->sale || $delivery->sale->trashed() || $delivery->sale->status === 'cancelled') {
                throw new \RuntimeException('Penjualan tidak aktif. Serial number tidak dapat diimpor.');
            }
            // Manual material lines are billed on the sale, but are dispatched
            // separately and have no inventory product to receive serials.
            $products = $delivery->sale->items->whereNotNull('product_id')->groupBy('product_id');
            $resetPacking = false;
            // A complete re-import can safely replace the packing layout. Keep the old
            // layout intact on any error so a rejected row cannot lose its box.
            foreach ($products as $productId => $saleItems) {
                $product = $saleItems->first()->product;
                $incoming = collect($rows)->filter(function ($row) use ($product) {
                    $sku = trim((string) ($row['sku'] ?? ''));
                    return $sku !== '' ? $sku === $product?->sku
                        : trim((string) ($row['product_name'] ?? '')) === $product?->title;
                });
                $serials = $incoming->map(fn ($row) => strtolower(trim((string) ($row['serial_number'] ?? $row['sn'] ?? ''))))->filter()->all();
                $existing = DeliveryItem::where('delivery_id', $delivery->id)->where('product_id', $productId)->get()
                    ->filter(fn ($item) => trim((string) $item->serial_number) !== '');
                if ($existing->isNotEmpty() && $incoming->contains(fn ($row) => !empty($row['units_per_box'])) &&
                    $existing->every(fn ($item) => in_array(strtolower(trim($item->serial_number)), $serials, true))) {
                    DeliveryItem::whereIn('id', $existing->pluck('id'))->update(['box_number' => null, 'units_per_box' => null]);
                    $resetPacking = true;
                }
            }
            $seen = [];
            foreach ($rows as $index => $row) {
                $line = $index + 2;
                $serial = trim((string) ($row['serial_number'] ?? $row['sn'] ?? ''));
                $productNumber = trim((string) ($row['product_number'] ?? ''));
                if ($serial === '' && $productNumber === '') continue;
                try {
                    if ($serial === '' || strlen($serial) > 255 || preg_match('/[,\r\n]/', $serial)) {
                        throw new \RuntimeException('Isi satu serial number per baris (maksimal 255 karakter).');
                    }
                    if (mb_strlen($productNumber) > 255) throw new \RuntimeException('product_number maksimal 255 karakter dan boleh kosong.');
                    $sku = trim((string) ($row['sku'] ?? ''));
                    $name = trim((string) ($row['product_name'] ?? ''));
                    $matches = $products->filter(fn ($items) => $sku !== ''
                        ? $items->first()->product?->sku === $sku
                        : ($name !== '' && $items->first()->product?->title === $name));
                    if ($matches->count() !== 1) throw new \RuntimeException('SKU/nama produk harus sesuai dengan satu produk pada penjualan.');
                    $saleItems = $matches->first();
                    $productId = $saleItems->first()->product_id;
                    $quantity = (int) $saleItems->sum('quantity');
                    $sizeValue = $row['units_per_box'] ?? null;
                    $size = $sizeValue === null || $sizeValue === '' ? null : filter_var($sizeValue, FILTER_VALIDATE_INT);
                    $boxValue = $row['box_number'] ?? null;
                    $box = $boxValue === null || $boxValue === '' ? null : filter_var($boxValue, FILTER_VALIDATE_INT);
                    if (($size !== null && (!$size || $size < 1 || $size > 100000)) || ($box !== null && (!$box || $box < 1 || $box > 100000))) {
                        throw new \RuntimeException('box_number dan units_per_box harus bilangan bulat positif (maksimal 100000).');
                    }
                    $key = $productId.':'.strtolower($serial);
                    if (isset($seen[$key])) throw new \RuntimeException('Serial number duplikat di dalam file.');
                    $seen[$key] = true;
                    $items = DeliveryItem::where('delivery_id', $delivery->id)->where('product_id', $productId)->lockForUpdate()->get();
                    $existing = $items->first(fn ($item) => strtolower(trim((string) $item->serial_number)) === strtolower($serial));
                    $serialized = $items->filter(fn ($item) => trim((string) $item->serial_number) !== '');
                    $serialCount = $serialized->sum(fn ($item) => count(array_filter(preg_split('/[,\r\n]+/', $item->serial_number), fn ($value) => trim($value) !== '')));
                    if (!$existing && $serialCount >= $quantity) throw new \RuntimeException('Jumlah serial number melebihi jumlah produk pada penjualan.');
                    $knownSize = $items->first(fn ($item) => $item->units_per_box)?->units_per_box;
                    $size ??= $knownSize ?: $quantity;
                    if ($knownSize && $size !== $knownSize && $serialized->contains(fn ($item) => !$existing || $item->id !== $existing->id)) {
                        throw new \RuntimeException('units_per_box harus konsisten untuk produk yang sama.');
                    }
                    $otherUnits = $serialized->filter(fn ($item) => !$existing || $item->id !== $existing->id);
                    if (!$box) {
                        $box = $existing?->box_number ?: 1;
                        while ($otherUnits->where('box_number', $box)->count() >= $size) $box++;
                    }
                    if ($otherUnits->where('box_number', $box)->count() >= $size) {
                        throw new \RuntimeException("Box {$box} melebihi jumlah isi per box ({$size}).");
                    }
                    $attributes = ['serial_number' => $serial, 'product_number' => array_key_exists('product_number', $row) ? ($productNumber === '' ? null : $productNumber) : $existing?->product_number,
                        'box_number' => $box, 'units_per_box' => $size];
                    if ($existing) {
                        $existing->update($attributes);
                    } else {
                        $placeholder = $items->first(fn ($item) => trim((string) $item->serial_number) === '');
                        // New rows retain Excel order, including the final unit that
                        // consumes the original aggregate placeholder.
                        if ($placeholder && $placeholder->quantity <= 1) $placeholder->delete();
                        elseif ($placeholder) $placeholder->decrement('quantity');
                        DeliveryItem::create($attributes + ['delivery_id' => $delivery->id, 'product_id' => $productId, 'quantity' => 1]);
                    }
                    $this->importedCount++;
                } catch (\RuntimeException $error) {
                    $this->errors[] = "Baris {$line}: ".$error->getMessage();
                }
            }
            if ($resetPacking && $this->errors) {
                throw new \RuntimeException('Pembagian box tidak disimpan. '.implode(' ', $this->errors));
            }
            if ($this->importedCount > 0) {
                // A sale-created delivery may not have item rows yet. Retain all
                // remaining goods, including products absent from this partial file.
                foreach ($products as $productId => $saleItems) {
                    $recorded = DeliveryItem::where('delivery_id', $delivery->id)->where('product_id', $productId)->sum('quantity');
                    $missing = (int) $saleItems->sum('quantity') - (int) $recorded;
                    if ($missing > 0) DeliveryItem::create(['delivery_id' => $delivery->id, 'product_id' => $productId, 'quantity' => $missing]);
                }
                app(\App\Services\ProjectSaleSyncService::class)->syncSerialsFromDelivery($delivery);
            }
        });
    }

    public function getErrors(): array { return $this->errors; }
    public function getImportedCount(): int { return $this->importedCount; }
}
