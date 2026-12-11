<?php

namespace App\Services;

use App\Models\{CurrentStock, DeliveryFulfillment, InstallationEntry, Product, ReturnedItem};
use Illuminate\Validation\ValidationException;

class InstallationStockService
{
    // Called within the entry transaction, after locking the project and entry.
    public function issue(InstallationEntry $entry, array $source): void
    {
        $regular = $source['current_stock_id'] ?? null;
        $returned = $source['returned_item_id'] ?? null;
        if (!$regular && !$returned) return;
        $this->check($entry->kind === 'stock' && !$entry->voided_at && !$entry->stock_issued_at,
            'Stok hanya dapat dipilih sekali untuk aktivitas pemakaian stok kantor yang aktif.');
        $this->check(!($regular && $returned), 'Pilih satu sumber stok.');
        $this->check(!DeliveryFulfillment::where('request_key', 'installation-'.$entry->id)
            ->whereIn('status', ['shipped', 'in_transit', 'delivered'])->exists(), 'Sumber stok tidak dapat diubah setelah dikirim.');
        $quantity = (float) $entry->quantity;
        $this->check($quantity > 0 && floor($quantity) === $quantity, 'Jumlah pemakaian stok harus berupa bilangan bulat.');
        if ($regular) {
            $candidate = CurrentStock::findOrFail($regular);
            $product = Product::lockForUpdate()->findOrFail($candidate->product_id);
            $stock = CurrentStock::lockForUpdate()->findOrFail($regular);
            $this->check(!$entry->serial_product_id || $entry->serial_product_id == $product->id, 'Produk sumber stok harus sesuai produk pada SN.');
            $this->check(!$product->is_asset && $stock->warehouse_id && $stock->quantity >= $quantity, 'Stok reguler tidak mencukupi atau bukan stok barang.');
            app(StockSyncService::class)->deductStock($stock->product_id, (int) $quantity, 'installation_stock', $entry->id,
                'Pemakaian stok kantor '.$entry->project->project_code, $stock->warehouse_id);
            $entry->current_stock_id = $stock->id;
        } else {
            $stock = ReturnedItem::lockForUpdate()->findOrFail($returned);
            $this->check(!$entry->serial_product_id || $entry->serial_product_id == $stock->product_id, 'Produk sumber stok harus sesuai produk pada SN.');
            $this->check(!$entry->serial_numbers || !$stock->serial_number || $entry->serial_numbers === [$stock->serial_number], 'SN stok RMA harus sesuai unit asal.');
            $this->check(in_array($stock->condition, ['working', 'limited'], true) && $stock->available_quantity >= $quantity
                && $stock->product && !$stock->product->is_asset, 'Stok RMA tidak layak pakai atau jumlah tidak mencukupi.');
            $entry->amount = 0;
            $stock->decrement('available_quantity', (int) $quantity);
            $entry->returned_item_id = $stock->id;
        }
        $entry->stock_issued_at = now();
        $entry->save();
    }

    public function restore(InstallationEntry $entry): void
    {
        if (!$entry->stock_issued_at) return;
        if ($entry->current_stock_id) {
            $stock = CurrentStock::findOrFail($entry->current_stock_id);
            app(StockSyncService::class)->addStock($stock->product_id, (int) $entry->quantity, 'installation_stock_void', $entry->id,
                'Pembatalan pemakaian stok kantor '.$entry->project->project_code, $stock->warehouse_id);
        } elseif ($entry->returned_item_id) {
            ReturnedItem::lockForUpdate()->findOrFail($entry->returned_item_id)->increment('available_quantity', (int) $entry->quantity);
        }
    }

    private function check(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['stock_source' => $message]);
    }
}
