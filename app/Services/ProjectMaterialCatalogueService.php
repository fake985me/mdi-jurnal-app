<?php

namespace App\Services;

use App\Models\{InstallationBudgetLine, Product, ProjectInvestment, ProjectMaterialStock, Warehouse};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectMaterialCatalogueService
{
    public function convert(ProjectMaterialStock $source, ?int $userId = null): ProjectMaterialStock
    {
        return DB::transaction(function () use ($source, $userId) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($source->project_investment_id);
            $userId ??= auth()->id() ?? $project->user_id;
            $stock = ProjectMaterialStock::lockForUpdate()->findOrFail($source->id);
            $warehouse = Warehouse::findOrFail($stock->warehouse_id);
            abort_unless($warehouse->is_active, 422, 'Gudang material tidak aktif.');
            $product = $stock->product_id ? Product::findOrFail($stock->product_id) : null;
            if (!$product) {
                $sku = 'RET-PRJ-'.$stock->project_investment_id.'-'.str_pad((string) $stock->id, 6, '0', STR_PAD_LEFT);
                $slug = Str::slug($sku);
                abort_if(Product::withTrashed()->where('sku', $sku)->orWhere('slug', $slug)->exists(), 422, 'Kode produk retur sudah digunakan. Periksa katalog sebelum konversi.');
                $line = InstallationBudgetLine::findOrFail($stock->installation_budget_line_id);
                $product = Product::create([
                    'sku' => $sku, 'slug' => $slug, 'title' => $stock->name, 'subtitle' => $stock->unit,
                    'category' => 'Material Retur Proyek', 'price' => $line->material_price ?? 0,
                    'stock' => 0, 'minimum_stock' => 0, 'is_asset' => false, 'warranty_period_months' => 12,
                    'descriptions' => 'Material retur '.$project->project_code.'. Satuan: '.$stock->unit.'.',
                ]);
                $stock->product_id = $product->id;
            }
            // Product and sales quantities currently use whole units. Keep any
            // fractional remainder in the material ledger instead of rounding it.
            $quantity = (int) floor(round((float) $stock->quantity, 3));
            if ($quantity > 0) {
                abort_unless($userId && \App\Models\User::whereKey($userId)->exists(), 422, 'Pengguna penanggung jawab konversi tidak tersedia.');
                app(StockSyncService::class)->addStock($product->id, $quantity, 'project_material_catalogue', $stock->id,
                    'Konversi material retur '.$project->project_code.' / '.$stock->name, $stock->warehouse_id, $userId);
                $stock->quantity = round((float) $stock->quantity - $quantity, 3);
                $stock->converted_quantity = (float) $stock->converted_quantity + $quantity;
                $stock->converted_at = now();
            }
            $stock->save();
            return $stock->fresh(['product.currentStocks', 'warehouse']);
        }, 3);
    }
}
