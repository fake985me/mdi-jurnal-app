<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Purchase;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PurchaseInventoryCorrectionService
{
    public function preview(Purchase $purchase): array
    {
        $purchase->load('items.product');
        $assets = Asset::whereIn('purchase_item_id', $purchase->items->pluck('id'))->get();
        if ($purchase->status !== 'paid' || ! in_array($purchase->transaction_type, ['order', 'invoice'], true)) {
            throw new RuntimeException('Koreksi ini hanya untuk pembelian lunas.');
        }
        $paid = (float) $purchase->payments()->where('status', 'paid')->sum('amount');
        if ($paid < (float) $purchase->total_amount - 0.01) {
            throw new RuntimeException('Jumlah pembayaran belum mencukupi nilai pembelian.');
        }
        if (! $purchase->is_for_asset && $purchase->items->every(fn ($item) => ! $item->is_for_asset)) {
            return ['already_inventory' => true, 'purchase' => $purchase->po_number, 'items' => [], 'asset_count' => 0];
        }
        if ($purchase->items->isEmpty() || $purchase->items->contains(fn ($item) => ! $item->is_for_asset || ! $item->product_id
            || ! $item->product || $item->quantity <= 0 || floor($item->quantity) != $item->quantity)) {
            throw new RuntimeException('Koreksi otomatis memerlukan seluruh item berupa aset produk dengan quantity bulat.');
        }
        $productIds = $purchase->items->pluck('product_id');
        if (StockTransaction::where('reference_id', $purchase->id)->whereIn('product_id', $productIds)
            ->whereIn('reference_type', ['purchase', 'purchase_cancelled', 'purchase_deleted'])->exists()) {
            throw new RuntimeException('Pembelian sudah memiliki pergerakan stok; periksa rekonsiliasi sebelum koreksi.');
        }
        if ($assets->count() !== (int) $purchase->items->sum('quantity')) {
            throw new RuntimeException('Jumlah catatan aset berbeda dari quantity pembelian.');
        }
        foreach ($assets as $asset) {
            if ($asset->status !== 'active' || (float) $asset->accumulated_depreciation != 0
                || (float) $asset->current_value !== (float) $asset->purchase_price
                || ! in_array($asset->depreciation_method, [null, '', 'none'], true)) {
                throw new RuntimeException('Aset sudah digunakan/diubah nilainya dan tidak dapat dikoreksi otomatis.');
            }
            foreach (['assigned_to', 'serial_number', 'location', 'image', 'notes', 'disposal_date', 'warranty_end_date'] as $field) {
                if (filled($asset->$field)) {
                    throw new RuntimeException('Aset sudah memiliki data pemakaian atau identitas tambahan.');
                }
            }
        }
        if (DB::table('asset_depreciations')->whereIn('asset_id', $assets->pluck('id'))->exists()) {
            throw new RuntimeException('Aset sudah memiliki riwayat penyusutan.');
        }

        return ['already_inventory' => false, 'purchase' => $purchase->po_number, 'asset_count' => $assets->count(),
            'warehouse_id' => $purchase->warehouse_id ?? Warehouse::getDefault()?->id,
            'items' => $purchase->items->groupBy('product_id')->map(fn ($items) => [
                'product_id' => $items->first()->product_id, 'product' => $items->first()->product->title,
                'quantity' => (int) $items->sum('quantity'),
            ])->values()->all()];
    }

    public function apply(Purchase $purchase, string $reason, ?int $userId = null): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan koreksi wajib diisi.');
        }
        $userId = $userId ?? auth()->id();
        if (! $userId || ! User::whereKey($userId)->exists()) {
            throw new RuntimeException('Tentukan pengguna audit yang valid melalui --user.');
        }
        $archive = null;
        try {
            return DB::transaction(function () use ($purchase, $reason, $userId, &$archive) {
                $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
                $purchase->items()->lockForUpdate()->get();
                $assets = Asset::whereIn('purchase_item_id', $purchase->items->pluck('id'))->lockForUpdate()->get();
                $preview = $this->preview($purchase);
                if ($preview['already_inventory']) {
                    return $preview;
                }
                if (! $preview['warehouse_id']) {
                    throw new RuntimeException('Gudang penerimaan belum tersedia.');
                }
                $archive = 'inventory-reclassifications/purchase-'.$purchase->id.'-'.Str::uuid().'.json';
                $backup = ['reason' => $reason, 'recorded_at' => now()->toIso8601String(), 'user_id' => $userId,
                    'purchase' => $purchase->getAttributes(), 'items' => $purchase->items->map->getAttributes()->all(),
                    'assets' => $assets->map->getAttributes()->all(), 'plan' => $preview];
                if (! Storage::disk('local')->put($archive, json_encode($backup, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Arsip aset tidak dapat disimpan; koreksi dibatalkan.');
                }
                Asset::whereIn('id', $assets->pluck('id'))->delete();
                $purchase->items()->update(['is_for_asset' => false]);
                $purchase->update(['is_for_asset' => false]);
                foreach ($preview['items'] as $item) {
                    app(StockSyncService::class)->addStock($item['product_id'], $item['quantity'], 'purchase', $purchase->id,
                        'Koreksi klasifikasi aset ke stok barang dagang: '.$reason, $preview['warehouse_id'], $userId);
                }

                return $preview + ['archive' => $archive];
            });
        } catch (\Throwable $error) {
            if ($archive) {
                Storage::disk('local')->delete($archive);
            }
            throw $error;
        }
    }
}
