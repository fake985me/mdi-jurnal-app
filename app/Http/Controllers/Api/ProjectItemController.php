<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ProjectInvestment, ProjectInvestmentItem, ProjectItemChange, ReturnedItem, Warehouse, StockTransfer};
use App\Services\{ProjectStockTransferService, StockSyncService, ReturnedInventoryService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectItemController extends Controller
{
    public function show($id)
    {
        $project = ProjectInvestment::with(['items.product', 'items.transfers', 'materials', 'warehouse'])->findOrFail($id);
        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'project_investment_id') &&
            \Illuminate\Support\Facades\Schema::hasTable('deliveries') &&
            \Illuminate\Support\Facades\Schema::hasTable('delivery_items')) {
            $project->load('sale.delivery.items');
            if ($project->sale?->delivery && $project->items->contains(fn ($item) => empty($item->serial_numbers))) {
                DB::transaction(fn () => app(\App\Services\ProjectSaleSyncService::class)->syncSerialsFromDelivery($project->sale->delivery));
                $project->load('items.product');
            }
        }
        return response()->json(['project' => $project, 'changes' => ProjectItemChange::where('project_investment_id', $id)->latest('id')->get()]);
    }

    public function store(Request $request, $id)
    {
        $this->guardProjectSale($id);
        $data = $request->validate([
            'product_id' => 'required|exists:products,id', 'quantity' => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0', 'notes' => 'nullable|string|max:5000',
            'serial_numbers' => 'nullable|array', 'serial_numbers.*' => 'required|string|max:255|distinct:ignore_case',
            'returned_item_id' => 'nullable|exists:returned_items,id',
        ]);
        try {
            return DB::transaction(function () use ($id, $data) {
                $project = $this->project($id);
                $serials = $data['serial_numbers'] ?? [];
                if ($serials && count($serials) !== (int) $data['quantity']) throw new \RuntimeException('Jumlah SN harus sesuai quantity.');
                $recovered = null;
                if (!empty($data['returned_item_id'])) {
                    $recovered = ReturnedItem::whereKey($data['returned_item_id'])->lockForUpdate()->firstOrFail();
                    if ($recovered->product_id != $data['product_id'] || !in_array($recovered->condition, ['working', 'limited'], true) || $recovered->available_quantity < $data['quantity']) throw new \RuntimeException('Stok RMA tidak sesuai atau tidak mencukupi.');
                    $serials = $recovered->serial_number ? [$recovered->serial_number] : [];
                    $reserved = StockTransfer::where('returned_item_id', $recovered->id)->where('status', 'pending')->where('project_action', '!=', 'return')->sum('quantity');
                    if ($recovered->available_quantity - $reserved < $data['quantity']) throw new \RuntimeException('Stok RMA sudah dialokasikan untuk pengiriman lain.');
                }
                $this->checkSerials($project, $data['product_id'], $serials);
                $price = $recovered ? 0 : $data['unit_price'];
                $item = $project->items()->create([
                    'product_id' => $data['product_id'], 'quantity' => $data['quantity'],
                    'unit_price' => $price, 'total_price' => $price * $data['quantity'],
                    'stock_deducted' => false, 'serial_numbers' => $serials,
                    'returned_item_id' => $recovered?->id, 'notes' => $data['notes'] ?? null,
                ]);
                app(ProjectStockTransferService::class)->request($item);
                $this->log($project, $item, 'add', $data['quantity'], [], $serials, $data['notes'] ?? null);
                $project->calculateTotalValue();
                return response()->json($item->load('product'), 201);
            });
        } catch (\Exception $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }

    public function serials(Request $request, $id, $itemId)
    {
        $data = $request->validate(['serial_numbers' => 'required|array|min:1', 'serial_numbers.*' => 'required|string|max:255|distinct:ignore_case']);
        try {
            return DB::transaction(function () use ($id, $itemId, $data) {
                $project = $this->project($id);
                $item = $project->items()->whereKey($itemId)->lockForUpdate()->firstOrFail();
                if ($item->serial_numbers) throw new \RuntimeException('SN sudah dicatat. Gunakan penggantian barang untuk mengganti unit.');
                if (count($data['serial_numbers']) !== $item->quantity) throw new \RuntimeException('Isi satu SN untuk setiap unit pada item ini.');
                $this->checkSerials($project, $item->product_id, $data['serial_numbers']);
                $cleanSerials = array_values(array_map('trim', $data['serial_numbers']));
                $item->update(['serial_numbers' => $cleanSerials]);
                foreach ($item->transfers()->where('project_action', 'allocation')->whereIn('status', ['pending', 'in_transit'])->get() as $transfer) $transfer->update(['serial_numbers' => $cleanSerials]);
                if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'project_investment_id') &&
                    \Illuminate\Support\Facades\Schema::hasTable('deliveries') &&
                    \Illuminate\Support\Facades\Schema::hasTable('delivery_items')) {
                    $sale = $project->sale()->with('delivery')->first();
                    if ($sale?->delivery) {
                        $delivery = $sale->delivery;
                        foreach ($cleanSerials as $sn) {
                            $exists = \App\Models\DeliveryItem::where('delivery_id', $delivery->id)
                                ->where('product_id', $item->product_id)
                                ->whereRaw('LOWER(TRIM(serial_number)) = ?', [strtolower($sn)])
                                ->exists();
                            if ($exists) continue;
                            $placeholder = \App\Models\DeliveryItem::where('delivery_id', $delivery->id)
                                ->where('product_id', $item->product_id)
                                ->where(fn ($q) => $q->whereNull('serial_number')->orWhere('serial_number', ''))
                                ->lockForUpdate()
                                ->first();
                            if ($placeholder && $placeholder->quantity <= 1) $placeholder->delete();
                            elseif ($placeholder) $placeholder->decrement('quantity');
                            \App\Models\DeliveryItem::create([
                                'delivery_id' => $delivery->id,
                                'product_id' => $item->product_id,
                                'quantity' => 1,
                                'serial_number' => $sn,
                            ]);
                        }
                        $totalPlanned = (int) $sale->items()->where('product_id', $item->product_id)->sum('quantity');
                        $recorded = (int) \App\Models\DeliveryItem::where('delivery_id', $delivery->id)->where('product_id', $item->product_id)->sum('quantity');
                        if ($totalPlanned > $recorded) {
                            \App\Models\DeliveryItem::create(['delivery_id' => $delivery->id, 'product_id' => $item->product_id, 'quantity' => $totalPlanned - $recorded]);
                        }
                        if (\Illuminate\Support\Facades\Schema::hasTable('warranties')) {
                            $product = \App\Models\Product::find($item->product_id);
                            $months = (int) ($product?->warranty_period_months ?? 12);
                            if ($product && $months > 0) {
                                $start = \Illuminate\Support\Carbon::parse($sale->sale_date ?? now());
                                $end = $start->copy()->addMonthsNoOverflow($months);
                                foreach ($cleanSerials as $sn) {
                                    $hasWarranty = \App\Models\Warranty::where('sale_id', $sale->id)->where('product_id', $item->product_id)->where('serial_number', $sn)->exists();
                                    if (!$hasWarranty) {
                                        \App\Models\Warranty::create([
                                            'warranty_code' => \App\Models\Warranty::generateUniqueCode($item->product_id),
                                            'serial_number' => $sn,
                                            'product_id' => $item->product_id,
                                            'sale_id' => $sale->id,
                                            'user_id' => auth()->id(),
                                            'warranty_period_months' => $months,
                                            'start_date' => $start,
                                            'end_date' => $end,
                                            'status' => 'active',
                                            'notes' => 'Auto-created from project ' . $project->project_code,
                                        ]);
                                    }
                                }
                            }
                        }
                    }
                }
                $this->log($project, $item, 'serials', $item->quantity, [], $cleanSerials, 'Pencatatan SN awal');
                return response()->json($item);
            });
        } catch (\Exception $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }

    public function replace(Request $request, $id, $itemId)
    {
        $data = $request->validate([
            'old_serial_numbers' => 'required|array|min:1', 'old_serial_numbers.*' => 'required|string|max:255|distinct:ignore_case',
            'new_serial_numbers' => 'required|array|min:1', 'new_serial_numbers.*' => 'required|string|max:255|distinct:ignore_case',
            'notes' => 'required|string|max:5000',
        ]);
        try {
            return DB::transaction(function () use ($id, $itemId, $data) {
                $project = $this->project($id);
                $item = $project->items()->whereKey($itemId)->lockForUpdate()->firstOrFail();
                if ($item->transfers()->whereIn('status', ['pending', 'in_transit'])->where('project_action', '!=', 'return')->exists()) throw new \RuntimeException('Selesaikan pengiriman sebelumnya sebelum mengganti barang.');
                $old = array_map('trim', $data['old_serial_numbers']);
                $new = array_map('trim', $data['new_serial_numbers']);
                $quantity = count($old);
                if (!$item->stock_deducted || $quantity !== count($new) || $quantity > $item->quantity || ($item->returned_item_id && $quantity !== $item->quantity)) throw new \RuntimeException('Jumlah unit pengganti tidak sesuai item proyek.');
                if (array_intersect(array_map('strtolower', $old), array_map('strtolower', $new))) throw new \RuntimeException('SN baru harus berbeda dari SN retur.');
                $current = $item->serial_numbers ?? [];
                if (!$current) throw new \RuntimeException('Catat SN awal item proyek sebelum melakukan penggantian.');
                foreach ($old as $sn) if (!in_array(strtolower($sn), array_map('strtolower', $current), true)) throw new \RuntimeException('SN retur tidak terdaftar pada item proyek ini.');
                $this->checkSerials($project, $item->product_id, $new);
                if (!$item->returned_item_id) app(StockSyncService::class)->deductStock($item->product_id, $quantity, 'project_defective_return', $project->id, $data['notes'], $project->warehouse_id);
                app(ProjectStockTransferService::class)->request($item, 'replacement', $quantity, $new);
                $mapping = array_combine(array_map('strtolower', $old), $new);
                $item->update(['serial_numbers' => array_map(fn ($sn) => $mapping[strtolower($sn)] ?? $sn, $current), 'returned_item_id' => null]);
                $change = $this->log($project, $item, 'replace', $quantity, $old, $new, $data['notes']);
                app(ReturnedInventoryService::class)->register('project', $change->id, $project->project_code, $item->product_id, $quantity, $old, $data['notes']);
                return response()->json($item->load('product'));
            });
        } catch (\Exception $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }

    public function valuation(Request $request, $id, $itemId)
    {
        $this->guardProjectSale($id, true);
        $data = $request->validate(['unit_price' => 'required|numeric|min:0|max:9999999999.99', 'notes' => 'nullable|string|max:5000']);
        return DB::transaction(function () use ($id, $itemId, $data) {
            $project = $this->project($id);
            $item = $project->items()->whereKey($itemId)->lockForUpdate()->firstOrFail();
            $before = ['unit_price' => $item->unit_price, 'total_price' => $item->total_price];
            $price = $item->returned_item_id ? 0 : $data['unit_price'];
            $item->update(['unit_price' => $price, 'total_price' => round($price * $item->quantity, 2)]);
            $log = $this->log($project, $item, 'valuation', $item->quantity, [], [], $data['notes'] ?? null);
            $log->update(['details' => ['product' => $item->product?->title, 'before' => $before, 'unit_price' => $item->unit_price, 'total_price' => $item->total_price]]);
            $project->calculateTotalValue();
            app(\App\Services\ProjectSaleSyncService::class)->sync($project->id, auth()->id());
            return response()->json($item->load(['product', 'transfers']));
        });
    }

    private function project($id): ProjectInvestment
    {
        $project = ProjectInvestment::whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless(in_array($project->status, ['approved', 'active'], true), 422, 'Pengelolaan barang tersedia untuk proyek approved atau active.');
        return $project;
    }
    private function guardProjectSale($id, bool $allowValuation = false): void
    {
        $project = ProjectInvestment::findOrFail($id);
        if ($allowValuation && in_array($project->type, ['installation', 'design_build'], true)) return;
        abort_if($project->customer_id && $project->type !== 'invest', 422,
            'Barang dan harga project yang memiliki penjualan harus diperbarui bersama dokumen penjualannya.');
    }
    private function checkSerials(ProjectInvestment $project, int $productId, array $serials): void
    {
        $normalized = array_map(fn ($sn) => strtolower(trim($sn)), $serials);
        if (in_array('', $normalized, true) || count(array_unique($normalized)) !== count($normalized)) throw new \RuntimeException('SN harus terisi dan unik.');
        foreach ($project->items()->where('product_id', $productId)->get() as $item) {
            if (array_intersect($normalized, array_map('strtolower', $item->serial_numbers ?? []))) throw new \RuntimeException('SN sudah digunakan pada proyek ini.');
        }
    }
    private function log($project, $item, $type, $quantity, $old, $new, $notes): ProjectItemChange
    {
        return ProjectItemChange::create(['project_investment_id' => $project->id, 'project_investment_item_id' => $item->id, 'type' => $type, 'quantity' => $quantity, 'old_serial_numbers' => $old, 'new_serial_numbers' => $new, 'notes' => $notes, 'user_id' => auth()->id(), 'details' => ['product' => $item->product?->title, 'unit_price' => $item->unit_price, 'total_price' => $item->total_price]]);
    }
}
