<?php

namespace App\Services;

use App\Models\{Payment, ProjectInvestment, ProjectProgressLog, TaxRate};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectSaleSyncService
{
    public function sync(int $projectId, ?int $userId = null): ?array
    {
        return DB::transaction(function () use ($projectId, $userId) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($projectId);
            if (!in_array($project->type, ['installation', 'design_build'], true) || !$project->customer_id) return null;
            $sale = $project->sale()->lockForUpdate()->first();
            if (!$sale) return null;
            $invoice = $sale->invoice()->lockForUpdate()->first();
            $this->check($sale->status !== 'cancelled' && $invoice?->status !== 'cancelled', 'Penjualan proyek sudah dibatalkan.');
            $before = ['subtotal' => $sale->subtotal, 'total' => $sale->grand_total];
            $materials = $project->materials()->orderBy('id')->get();
            $rows = $sale->items()->lockForUpdate()->orderBy('id')->get();
            // Quantity and product identity stay unchanged during price edits.
            // Both registers retain creation order for repeated product rows.
            $projectGroups = $project->items()->orderBy('id')->get()->groupBy('product_id');
            $saleGroups = $rows->whereNotNull('product_id')->groupBy('product_id');
            $this->check($projectGroups->keys()->sort()->values()->all() === $saleGroups->keys()->sort()->values()->all(), 'Produk pada penjualan tidak sesuai dengan item proyek.');
            foreach ($projectGroups as $productId => $items) {
                $saleRows = $saleGroups->get($productId)->values();
                $this->check($items->count() === $saleRows->count(), 'Jumlah baris barang pada penjualan tidak sesuai dengan proyek.');
                foreach ($items->values() as $index => $item) {
                    $row = $saleRows[$index];
                    $this->check((int) $row->quantity === (int) $item->quantity, 'Volume barang pada penjualan tidak sesuai dengan proyek.');
                    $row->update(['unit_price' => $item->unit_price, 'subtotal' => $item->total_price]);
                }
            }
            $unlinked = $rows->whereNull('product_id')->whereNull('project_material_id');
            foreach ($materials as $material) {
                $row = $rows->firstWhere('project_material_id', $material->id);
                if (!$row) {
                    // Adopt the manual rows created before source IDs existed.
                    $candidates = $unlinked->filter(fn ($item) => $item->description === $material->name && ($item->unit ?: 'pcs') === ($material->unit ?: 'pcs'));
                    $row = $candidates->first(fn ($item) => (int) $item->quantity === (int) $material->quantity_planned && $this->cents($item->unit_price) === $this->cents($material->unit_price));
                    if (!$row && $candidates->count() === 1) $row = $candidates->first();
                    if ($row) $unlinked = $unlinked->reject(fn ($item) => $item->id === $row->id);
                }
                $values = ['project_material_id' => $material->id, 'product_id' => null,
                    'description' => $material->name, 'unit' => $material->unit ?: 'pcs',
                    'quantity' => $material->quantity_planned, 'unit_price' => $material->unit_price, 'subtotal' => $material->total_price];
                if ($row) $row->update($values);
                else $sale->items()->create($values);
            }
            $sale->items()->whereNotNull('project_material_id')->whereNotIn('project_material_id', $materials->pluck('id'))->delete();
            $subtotal = round((float) $sale->items()->sum('subtotal'), 2);
            $projectTotal = round((float) $project->items()->sum('total_price') + (float) $materials->sum('total_price'), 2);
            $this->check($this->cents($subtotal) === $this->cents($projectTotal), 'Rincian penjualan tidak sesuai item proyek. Periksa baris manual yang belum terhubung sebelum sinkronisasi.');
            $discount = (float) ($invoice?->discount_amount ?? $sale->discount_amount);
            $rate = (float) ($invoice?->tax_rate ?? $sale->tax_rate);
            $taxType = $invoice?->tax_type ?? $sale->tax_type;
            $this->check($discount <= $subtotal, 'Diskon melebihi nilai proyek setelah perubahan.');
            $tax = round(($subtotal - $discount) * $rate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);
            $payments = $sale->payments()->lockForUpdate()->orderBy('id')->get();
            $paid = (int) $payments->where('status', 'paid')->sum(fn ($payment) => $this->cents($payment->amount));
            $remaining = $this->cents($total) - $paid;
            $this->check($remaining >= 0, 'Nilai penjualan tidak boleh lebih kecil dari pembayaran yang sudah lunas. Perubahan material dibatalkan.');
            $sale->update(['subtotal' => $subtotal, 'total_amount' => $subtotal, 'discount_amount' => $discount,
                'tax_type' => $taxType, 'tax_rate' => $rate, 'tax_amount' => $tax, 'grand_total' => $total]);
            $project->update(['total_value' => $projectTotal]);
            $unpaid = $payments->where('status', 'unpaid')->values();
            $weight = (int) $unpaid->sum(fn ($payment) => $this->cents($payment->amount));
            $balance = $remaining;
            foreach ($unpaid as $index => $payment) {
                $amount = $index === $unpaid->count() - 1 ? $balance : min($balance, (int) round($remaining * ($weight > 0 ? $this->cents($payment->amount) / $weight : 1 / $unpaid->count())));
                $payment->update(['amount' => $amount / 100, 'status' => $amount > 0 ? 'unpaid' : 'cancelled']);
                $balance -= $amount;
            }
            if ($unpaid->isEmpty() && $remaining > 0) {
                Payment::create(['payable_type' => $sale->getMorphClass(), 'payable_id' => $sale->id,
                    'payment_type' => $paid > 0 ? 'termin' : 'full', 'amount' => $remaining / 100,
                    'payment_date' => now()->toDateString(), 'status' => 'unpaid', 'reference_number' => $sale->invoice_number,
                    'notes' => 'Sinkronisasi material proyek '.$project->project_code, 'user_id' => $userId ?? $project->user_id]);
            }
            if ($invoice) $invoice->update([
                'subtotal' => $subtotal, 'tax_type' => $sale->tax_type, 'tax_rate' => $sale->tax_rate,
                'tax_amount' => $tax, 'discount_amount' => $discount, 'total' => $total,
                'status' => $remaining === 0 ? 'paid' : ($invoice->status === 'paid' ? 'sent' : $invoice->status),
            ]);
            $after = ['subtotal' => $subtotal, 'total' => $total];
            if ($this->cents($before['total']) !== $this->cents($total)) {
                ProjectProgressLog::create(['project_investment_id' => $project->id, 'type' => 'other',
                    'field_name' => 'sale_synchronized', 'old_value' => $before['total'], 'new_value' => $total,
                    'notes' => 'Sinkronisasi material ke penjualan '.$sale->invoice_number,
                    'updated_by' => $userId ?? $project->user_id,
                    'details' => ['sale_id' => $sale->id, 'before' => $before, 'after' => $after,
                        'trigger' => $userId ? 'material_change' : 'project_reconciliation_command']]);
            }
            return ['project' => $project->project_code, 'sale_id' => $sale->id, 'before' => $before, 'after' => $after, 'paid' => $paid / 100, 'balance' => $remaining / 100];
        }, 3);
    }

    public function updateTax(int $projectId, ?string $taxType, ?int $userId = null): array
    {
        return DB::transaction(function () use ($projectId, $taxType, $userId) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($projectId);
            if (in_array($project->status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['tax_type' => 'Pajak proyek yang sudah selesai atau dibatalkan tidak dapat diubah.']);
            }
            $sale = $project->sale()->lockForUpdate()->first();
            if (!$sale) {
                throw ValidationException::withMessages(['tax_type' => 'Proyek ini tidak memiliki dokumen penjualan.']);
            }
            $invoice = $sale->invoice()->lockForUpdate()->first();
            if ($sale->status === 'cancelled' || $invoice?->status === 'cancelled') {
                throw ValidationException::withMessages(['tax_type' => 'Penjualan proyek sudah dibatalkan.']);
            }

            $normalizedCode = trim((string) ($taxType ?? ''));
            $taxRate = $normalizedCode !== '' ? TaxRate::getByCode($normalizedCode) : null;
            if ($normalizedCode !== '' && !$taxRate) {
                throw ValidationException::withMessages(['tax_type' => 'Tarif pajak tidak aktif atau tidak ditemukan.']);
            }

            $resolvedCode = $taxRate ? $taxRate->code : null;
            $rate = $taxRate ? (float) $taxRate->rate : 0.0;
            $subtotal = round((float) ($sale->items()->sum('subtotal') ?: $sale->subtotal), 2);
            $discount = (float) ($invoice?->discount_amount ?? $sale->discount_amount ?? 0);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['tax_type' => 'Diskon melebihi subtotal penjualan proyek.']);
            }
            $tax = round(($subtotal - $discount) * $rate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);

            $payments = $sale->payments()->lockForUpdate()->orderBy('id')->get();
            $paid = (int) $payments->where('status', 'paid')->sum(fn ($payment) => $this->cents($payment->amount));
            $remaining = $this->cents($total) - $paid;
            if ($remaining < 0) {
                throw ValidationException::withMessages(['tax_type' => 'Total penjualan setelah perubahan pajak tidak boleh lebih kecil dari pembayaran yang sudah lunas.']);
            }

            $beforeTax = $sale->tax_type ?: 'none';
            $beforeTotal = (float) $sale->grand_total;

            $sale->update([
                'subtotal' => $subtotal,
                'total_amount' => $subtotal,
                'discount_amount' => $discount,
                'tax_type' => $resolvedCode,
                'tax_rate' => $rate,
                'tax_amount' => $tax,
                'grand_total' => $total,
            ]);

            $unpaid = $payments->where('status', 'unpaid')->values();
            $weight = (int) $unpaid->sum(fn ($payment) => $this->cents($payment->amount));
            $balance = $remaining;
            foreach ($unpaid as $index => $payment) {
                $amount = $index === $unpaid->count() - 1
                    ? $balance
                    : min($balance, (int) round($remaining * ($weight > 0 ? $this->cents($payment->amount) / $weight : 1 / $unpaid->count())));
                $extra = ($paid === 0 && $unpaid->count() === 1)
                    ? ['tax_type' => $resolvedCode, 'tax_rate' => $rate, 'tax_amount' => $tax]
                    : [];
                $payment->update($extra + ['amount' => $amount / 100, 'status' => $amount > 0 ? 'unpaid' : 'cancelled']);
                $balance -= $amount;
            }
            if ($unpaid->isEmpty() && $remaining > 0) {
                Payment::create([
                    'payable_type' => $sale->getMorphClass(),
                    'payable_id' => $sale->id,
                    'payment_type' => $paid > 0 ? 'termin' : 'full',
                    'amount' => $remaining / 100,
                    'tax_type' => $paid === 0 ? $resolvedCode : null,
                    'tax_rate' => $paid === 0 ? $rate : 0,
                    'tax_amount' => $paid === 0 ? $tax : 0,
                    'payment_date' => now()->toDateString(),
                    'status' => 'unpaid',
                    'reference_number' => $sale->invoice_number,
                    'notes' => 'Penyesuaian pajak proyek '.$project->project_code,
                    'user_id' => $userId ?? $project->user_id,
                ]);
            }

            if ($invoice) {
                $invoice->update([
                    'subtotal' => $subtotal,
                    'tax_type' => $resolvedCode,
                    'tax_rate' => $rate,
                    'tax_amount' => $tax,
                    'discount_amount' => $discount,
                    'total' => $total,
                    'status' => $remaining === 0 ? 'paid' : ($invoice->status === 'paid' ? 'sent' : $invoice->status),
                ]);
            }

            if ($beforeTax !== ($resolvedCode ?: 'none') || $this->cents($beforeTotal) !== $this->cents($total)) {
                ProjectProgressLog::create([
                    'project_investment_id' => $project->id,
                    'type' => 'other',
                    'field_name' => 'sale_tax_updated',
                    'old_value' => $beforeTax,
                    'new_value' => $resolvedCode ?: 'none',
                    'notes' => 'Perubahan pajak penjualan '.$sale->invoice_number,
                    'updated_by' => $userId ?? $project->user_id,
                    'details' => [
                        'sale_id' => $sale->id,
                        'tax_type' => $resolvedCode,
                        'tax_rate' => $rate,
                        'tax_amount' => $tax,
                        'before_total' => $beforeTotal,
                        'after_total' => $total,
                    ],
                ]);
            }

            return ['sale_id' => $sale->id, 'tax_type' => $resolvedCode, 'tax_rate' => $rate, 'tax_amount' => $tax, 'grand_total' => $total];
        }, 3);
    }

    public function syncSerialsFromDelivery(\App\Models\Delivery $delivery, ?int $userId = null): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('sales', 'project_investment_id') ||
            !\Illuminate\Support\Facades\Schema::hasTable('project_investment_items')) {
            return;
        }
        $sale = $delivery->relationLoaded('sale') ? $delivery->sale : $delivery->sale()->first();
        if (!$sale || !$sale->project_investment_id) {
            return;
        }
        $deliveryItems = \App\Models\DeliveryItem::where('delivery_id', $delivery->id)
            ->whereNotNull('product_id')
            ->orderBy('id')
            ->get();

        $serialsByProduct = [];
        foreach ($deliveryItems as $dItem) {
            $raw = trim((string) ($dItem->serial_number ?? ''));
            if ($raw === '') continue;
            foreach (preg_split('/[,\r\n]+/', $raw) as $sn) {
                $trimmed = trim($sn);
                if ($trimmed !== '') {
                    $serialsByProduct[(int) $dItem->product_id][] = $trimmed;
                }
            }
        }
        if (empty($serialsByProduct)) {
            return;
        }

        $projectItems = \App\Models\ProjectInvestmentItem::with('product')
            ->where('project_investment_id', $sale->project_investment_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->groupBy(fn ($item) => (int) $item->product_id);

        $canLog = \Illuminate\Support\Facades\Schema::hasTable('project_item_changes');
        foreach ($serialsByProduct as $productId => $serials) {
            $rows = $projectItems->get($productId);
            if (!$rows) continue;
            $offset = 0;
            foreach ($rows as $projectItem) {
                $qty = max(1, (int) $projectItem->quantity);
                $slice = array_values(array_slice($serials, $offset, $qty));
                $offset += $qty;
                if (empty($slice)) continue;
                $previous = array_values($projectItem->serial_numbers ?? []);
                if ($previous !== $slice) {
                    $projectItem->update(['serial_numbers' => $slice]);
                    if ($canLog) {
                        \App\Models\ProjectItemChange::create([
                            'project_investment_id' => $sale->project_investment_id,
                            'project_investment_item_id' => $projectItem->id,
                            'type' => 'serials',
                            'quantity' => count($slice),
                            'old_serial_numbers' => $previous,
                            'new_serial_numbers' => $slice,
                            'notes' => 'Sinkronisasi SN dari pengiriman ' . ($delivery->tracking_number ?: ('#' . $delivery->id)),
                            'user_id' => $userId ?? auth()->id(),
                            'details' => [
                                'product' => $projectItem->product?->title,
                                'unit_price' => $projectItem->unit_price,
                                'total_price' => $projectItem->total_price,
                            ],
                        ]);
                    }
                }
            }
        }
    }

    private function cents($amount): int { return (int) round((float) $amount * 100); }

    private function check(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['project_material' => $message]);
    }
}
