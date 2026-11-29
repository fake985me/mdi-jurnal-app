<?php

namespace App\Services;

use App\Models\{Sale, Warehouse};

class ProjectSaleStockService
{
    // Called inside the delivery transaction after locking the sale.
    public function transition(Sale $sale, string $target, ?int $warehouseId = null): void
    {
        if (!$sale->project_investment_id) return;
        if ($sale->sale_kind === 'service') throw new \RuntimeException('Penjualan jasa MSA tidak memiliki pengiriman barang. Gunakan tiket client.');
        $project = $sale->project()->lockForUpdate()->firstOrFail();
        if (in_array($target, ['shipped', 'in_transit', 'delivered'], true)) {
            if (!in_array($project->status, ['approved', 'active'], true)) throw new \RuntimeException('Setujui project sebelum mengirim barang.');
            if ($sale->project_stock_dispatched) {
                if ($warehouseId && $warehouseId != $sale->warehouse_id) throw new \RuntimeException('Gudang asal tidak dapat diubah setelah pengiriman.');
                if ($target === 'delivered') $project->items()->update(['stock_deducted' => true]);
                return;
            }
            if ($target === 'delivered') throw new \RuntimeException('Kirim barang sebelum menandainya diterima.');
            $warehouse = $warehouseId ?: $sale->warehouse_id ?: Warehouse::getDefault()?->id;
            if (!$warehouse) throw new \RuntimeException('Pilih gudang asal pengiriman.');
            foreach ($sale->items->whereNotNull('product_id') as $item) app(StockSyncService::class)->deductStock($item->product_id, $item->quantity,
                'sale', $sale->id, 'Pengiriman '.$project->project_code, $warehouse);
            $sale->update(['project_stock_dispatched' => true, 'warehouse_id' => $warehouse]);
        } elseif ($target === 'preparing' && $sale->project_stock_dispatched) {
            throw new \RuntimeException('Pengiriman yang sudah berjalan tidak dapat kembali ke disiapkan.');
        } elseif ($target === 'cancelled' && $sale->project_stock_dispatched) {
            if ($sale->delivery?->status === 'delivered') throw new \RuntimeException('Gunakan proses retur untuk barang yang sudah diterima.');
            foreach ($sale->items->whereNotNull('product_id') as $item) app(StockSyncService::class)->addStock($item->product_id, $item->quantity,
                'sale_cancelled', $sale->id, 'Pembatalan pengiriman '.$project->project_code, $sale->warehouse_id);
            $sale->update(['project_stock_dispatched' => false]);
        }
    }
}
