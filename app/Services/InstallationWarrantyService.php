<?php

namespace App\Services;

use App\Models\{InstallationEntry, Warranty};
use Illuminate\Support\Facades\DB;

class InstallationWarrantyService
{
    /** One warranty per registered product/SN, including partial workbook imports. */
    public function sync(InstallationEntry $source): int
    {
        return DB::transaction(function () use ($source) {
            $source->project()->lockForUpdate()->firstOrFail();
            $entry = InstallationEntry::with(['project.sale.invoice', 'currentStock.product', 'returnedItem.product', 'serialProduct'])
                ->lockForUpdate()->findOrFail($source->id);
            $product = $entry->currentStock?->product ?? $entry->returnedItem?->product ?? $entry->serialProduct;
            $eligible = !$entry->voided_at && $entry->category === 'material'
                && in_array($entry->kind, ['purchase', 'stock', 'request'], true)
                && $entry->project->status !== 'cancelled' && $product && !$product->is_asset;
            $serials = $eligible ? collect($entry->serial_numbers ?? [])
                ->map(fn ($serial) => trim((string) $serial))->filter(fn ($serial) => $serial !== '')->unique(fn ($serial) => strtolower($serial))->values() : collect();
            $existing = Warranty::where('installation_entry_id', $entry->id)->lockForUpdate()->get();
            foreach ($existing as $warranty) {
                if ($warranty->product_id != $product?->id || !$serials->contains(fn ($serial) => strcasecmp($serial, $warranty->serial_number) === 0)) {
                    abort_if($warranty->status === 'claimed' || $warranty->rmas()->exists(), 422,
                        'SN sudah memiliki klaim garansi dan tidak dapat diganti atau dibatalkan.');
                    $warranty->update(['status' => 'void']);
                }
            }
            if ($serials->isEmpty()) return 0;

            $sale = $entry->project->sale;
            $created = 0;
            foreach ($serials as $serial) {
                $warranty = $existing->first(fn ($record) => $record->product_id == $product->id && strcasecmp($record->serial_number, $serial) === 0);
                // Adopt a pre-existing sale warranty instead of registering the same unit twice.
                $warranty ??= $sale ? Warranty::where('sale_id', $sale->id)->where('product_id', $product->id)
                    ->whereRaw('LOWER(serial_number) = ?', [strtolower($serial)])->lockForUpdate()->first() : null;
                if ($warranty) {
                    abort_if($warranty->installation_entry_id && $warranty->installation_entry_id != $entry->id, 422, 'SN sudah terdaftar pada pengiriman proyek lain.');
                    $warranty->update(['installation_entry_id' => $entry->id,
                        ...($sale && !$warranty->sale_id ? ['sale_id' => $sale->id] : []),
                        ...($warranty->status === 'void' ? ['status' => 'pending', 'start_date' => null, 'end_date' => null] : [])]);
                    continue;
                }
                Warranty::create([
                    'installation_entry_id' => $entry->id, 'sale_id' => $sale?->id,
                    'product_id' => $product->id, 'serial_number' => $serial,
                    'warranty_code' => Warranty::generateUniqueCode($product->id),
                    'user_id' => auth()->id() ?? $entry->user_id,
                    'warranty_period_months' => 12, 'start_date' => null, 'end_date' => null,
                    'status' => 'pending',
                    'notes' => 'Auto-created from installation-'.$entry->id.' / '.$entry->project->project_code,
                ]);
                $created++;
            }
            return $created;
        }, 3);
    }
}
