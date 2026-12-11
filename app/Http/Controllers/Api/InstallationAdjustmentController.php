<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{InstallationAdjustment, InstallationBudgetLine, InstallationEntry, Product, ProjectInvestment, ReturnedItem, Warehouse};
use App\Services\{InstallationProgressService, StockSyncService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use App\Models\ProjectMaterialStock;

class InstallationAdjustmentController extends Controller
{
    public function store(Request $request, int $id)
    {
        $data = $request->validate([
            'request_key' => 'required|uuid',
            'installation_budget_line_id' => 'required|integer',
            'cause' => 'required|in:input_correction,material_return,scope_reduction,progress_correction',
            'source_entry_id' => 'required_unless:cause,scope_reduction|nullable|integer',
            'quantity' => 'required|numeric|min:0.001|max:1000000|decimal:0,3',
            'adjustment_date' => 'required|date', 'reason' => 'required|string|max:5000',
            'supply_entry_id' => 'nullable|integer', 'product_id' => 'nullable|integer|exists:products,id',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'return_destination' => 'nullable|in:office,supplier',
            'serial_numbers' => 'nullable|array', 'serial_numbers.*' => 'required|string|max:255|distinct:ignore_case',
        ]);
        return DB::transaction(function () use ($request, $id, $data) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($id);
            $this->check(in_array($project->type, ['installation', 'design_build'], true)
                && in_array($project->status, ['approved', 'active'], true), 'Proyek harus disetujui/aktif untuk penyesuaian.');
            $fingerprint = hash('sha256', json_encode($data));
            if ($existing = InstallationAdjustment::where('request_key', $data['request_key'])->first()) {
                $this->check($existing->project_investment_id == $id && ($existing->details['request_hash'] ?? null) === $fingerprint,
                    'Permintaan ini sudah dipakai untuk penyesuaian lain. Muat ulang sebelum membuat penyesuaian baru.');
                return response()->json($existing);
            }
            $line = InstallationBudgetLine::where('project_investment_id', $id)->lockForUpdate()->findOrFail($data['installation_budget_line_id']);
            $qty = (float) $data['quantity'];
            $this->check(trim($data['reason']) !== '', 'Alasan penyesuaian wajib diisi.');
            $before = app(InstallationProgressService::class)->quantities($line);
            $details = ['request_hash' => $fingerprint, 'before' => $before, 'budget_quantity_before' => $line->quantity];
            $source = null;
            if ($data['cause'] === 'scope_reduction') {
                $newQuantity = round((float) $line->quantity - $qty, 3);
                $this->check($newQuantity >= 0 && $newQuantity + 0.00001 >= max($before['delivered'], $before['installed'], $before['tested']),
                    'Revisi RAB tidak boleh di bawah realisasi aktif. Koreksi progres/retur material lebih dahulu.');
                $line->update(['quantity' => $newQuantity]);
                $details['budget_quantity_after'] = $newQuantity;
            } else {
                $source = InstallationEntry::where('project_investment_id', $id)->where('installation_budget_line_id', $line->id)
                    ->lockForUpdate()->findOrFail($data['source_entry_id']);
                $this->check(!$source->voided_at && !$source->adjustment_id && (float) $source->quantity > 0, 'Pilih aktivitas asal yang masih aktif.');
                $allowed = match ($data['cause']) {
                    'material_return' => ['delivery'], 'progress_correction' => ['installation', 'testing'],
                    default => ['delivery', 'installation', 'testing'],
                };
                $this->check(in_array($source->kind, $allowed, true), 'Jenis aktivitas tidak sesuai penyebab pengurangan. Untuk stok fisik gunakan retur material.');
                $this->check($qty <= $this->remaining($source) + 0.00001, 'Jumlah pengurangan melebihi sisa aktivitas asal.');
                $details['source'] = $source->only(['id', 'kind', 'quantity', 'amount', 'reference']);
            }
            $adjustment = InstallationAdjustment::create([
                'project_investment_id' => $id, 'installation_budget_line_id' => $line->id,
                'request_key' => $data['request_key'],
                'source_entry_id' => $source?->id, 'cause' => $data['cause'], 'quantity' => $qty,
                'adjustment_date' => $data['adjustment_date'], 'reason' => trim($data['reason']),
                'details' => $details, 'user_id' => $request->user()->id,
            ]);
            if ($source) $this->counterEntry($source, $adjustment, $qty);
            if ($data['cause'] === 'material_return') $details += $this->returnMaterial($source, $adjustment, $data);
            $after = app(InstallationProgressService::class)->quantities($line->fresh());
            $stage = $source ? ['delivery' => 'delivered', 'installation' => 'installed', 'testing' => 'tested'][$source->kind] ?? null : null;
            if ($stage) $this->check(abs(($before[$stage] - $after[$stage]) - $qty) < 0.00001,
                'Progres memakai sumber terhubung. Koreksi volume pada sumber progres tersebut terlebih dahulu.');
            $this->check(min($after) >= -0.00001 && $after['delivered'] <= (float) $line->quantity + 0.00001
                && $after['installed'] <= (float) $line->quantity + 0.00001 && $after['tested'] <= $after['installed'] + 0.00001
                && ($line->material_cost <= 0 || ($after['installed'] <= $after['delivered'] + 0.00001 && $after['delivered'] <= $after['available'] + 0.00001)),
                'Pengurangan melanggar urutan material tersedia → diterima → dipasang → diuji. Kurangi pengujian/pemasangan terkait terlebih dahulu.');
            $details['after'] = $after;
            $adjustment->update(['details' => $details]);
            return response()->json($adjustment, 201);
        }, 3);
    }

    private function remaining(InstallationEntry $entry): float
    {
        return (float) $entry->quantity + (float) InstallationEntry::where('adjustment_source_id', $entry->id)->whereNull('voided_at')->sum('quantity');
    }

    private function counterEntry(InstallationEntry $source, InstallationAdjustment $adjustment, float $quantity, float $amount = 0): void
    {
        InstallationEntry::create([
            'project_investment_id' => $source->project_investment_id, 'installation_budget_line_id' => $source->installation_budget_line_id,
            'kind' => $source->kind, 'category' => $source->category, 'quantity' => -$quantity, 'amount' => -$amount,
            'entry_date' => $adjustment->adjustment_date, 'reference' => 'ADJ-'.$adjustment->id,
            'notes' => $adjustment->reason, 'user_id' => $adjustment->user_id,
            'adjustment_id' => $adjustment->id, 'adjustment_source_id' => $source->id,
        ]);
    }

    private function returnMaterial(InstallationEntry $receipt, InstallationAdjustment $adjustment, array $data): array
    {
        $supplyId = $data['supply_entry_id'] ?? (preg_match('/^DN-INSTALLATION-(\d+)$/', $receipt->reference ?? '', $m) ? (int) $m[1] : null);
        if (preg_match('/^DN-INSTALLATION-(\d+)$/', $receipt->reference ?? '', $match)) {
            $this->check((int) $supplyId === (int) $match[1], 'Sumber retur harus sesuai dokumen penerimaan otomatis.');
        }
        $supply = InstallationEntry::where('project_investment_id', $receipt->project_investment_id)
            ->where('installation_budget_line_id', $receipt->installation_budget_line_id)->lockForUpdate()->find($supplyId);
        $this->check($supply && !$supply->voided_at && !$supply->adjustment_id && in_array($supply->kind, ['purchase', 'stock'], true), 'Pilih aktivitas pembelian/stok asal retur.');
        $qty = (float) $adjustment->quantity;
        $this->check($qty <= $this->remaining($supply) + 0.00001, 'Retur melebihi sisa material sumber.');
        $product = $supply->currentStock?->product ?? $supply->returnedItem?->product ?? $supply->serialProduct;
        if ($product && !empty($data['product_id'])) $this->check($product->id == $data['product_id'], 'Produk retur harus sesuai sumber material.');
        $product ??= !empty($data['product_id']) ? Product::find($data['product_id']) : null;
        $knownProductId = $supply->currentStock?->product_id ?? $supply->returnedItem?->product_id ?? $supply->serial_product_id ?? $data['product_id'] ?? null;
        $this->check(!$knownProductId || $product !== null, 'Produk sumber terdaftar tetapi tidak aktif/tersedia. Periksa produk sebelum retur.');
        $destination = $data['return_destination'] ?? 'office';
        if ($destination === 'office' && $product && $supply->kind === 'stock') $this->check((bool) $supply->stock_issued_at, 'Sumber stok belum pernah dikeluarkan. Jangan menambah stok retur untuk pemakaian yang belum diproses.');
        if ($destination === 'office' && $product) $this->check(!$product->is_asset && floor($qty) === $qty,
            'Retur produk terdaftar memerlukan jumlah unit bulat dan bukan produk aset.');
        $serials = array_map('trim', $data['serial_numbers'] ?? []);
        $sourceSerials = $supply->serial_numbers ?? ($supply->returnedItem?->serial_number ? [$supply->returnedItem->serial_number] : []);
        if ($sourceSerials) {
            $this->check(count($serials) === (int) $qty && count(array_unique(array_map('strtolower', $serials))) === count($serials), 'Pilih satu SN sumber untuk setiap unit retur.');
            $used = InstallationAdjustment::where('project_investment_id', $supply->project_investment_id)->where('cause', 'material_return')->where('id', '!=', $adjustment->id)
                ->get()->filter(fn ($a) => ($a->details['supply_entry_id'] ?? null) == $supply->id)->flatMap(fn ($a) => $a->details['serial_numbers'] ?? [])->map(fn ($serial) => strtolower($serial))->all();
            $this->check(!array_diff(array_map('strtolower', $serials), array_map('strtolower', $sourceSerials))
                && !array_intersect(array_map('strtolower', $serials), $used), 'SN tidak sesuai sumber atau sudah diretur.');
        } else $this->check(!$serials, 'Sumber belum memiliki SN. Jangan menambahkan SN baru melalui retur.');
        $materialStock = null;
        if ($destination === 'supplier') {
            $warehouseId = null;
        } elseif (!$product) {
            $project = $supply->project;
            $line = $supply->line;
            $this->check($line->material_cost > 0 || $line->service_cost <= 0, 'Retur ke gudang proyek hanya untuk material, bukan pekerjaan jasa.');
            $warehouse = $project->warehouse;
            if (!$warehouse || $warehouse->is_default || ProjectInvestment::where('warehouse_id', $warehouse->id)->where('id', '!=', $project->id)->exists()) {
                $warehouse = Warehouse::create(['code' => 'WH-PRJ-'.Str::upper(Str::random(10)),
                    'name' => Str::limit('Warehouse - '.$project->project_name, 255, ''), 'address' => $project->project_location,
                    'description' => $project->project_code, 'is_active' => true, 'is_default' => false]);
                $project->update(['warehouse_id' => $warehouse->id]);
            }
            $this->check((bool) $warehouse->is_active, 'Gudang proyek tidak aktif.');
            $warehouseId = $warehouse->id;
            $materialStock = ProjectMaterialStock::firstOrCreate([
                'project_investment_id' => $project->id, 'installation_budget_line_id' => $line->id, 'warehouse_id' => $warehouseId,
            ], ['name' => $line->name, 'unit' => $line->unit, 'quantity' => 0]);
            $materialStock->increment('quantity', $qty);
            $materialStock = app(\App\Services\ProjectMaterialCatalogueService::class)->convert($materialStock, $adjustment->user_id);
            $destination = 'project';
        } elseif ($supply->returned_item_id) {
            ReturnedItem::lockForUpdate()->findOrFail($supply->returned_item_id)->increment('available_quantity', (int) $qty);
            $warehouseId = null;
        } else {
            $warehouseId = $data['warehouse_id'] ?? $supply->currentStock?->warehouse_id ?? Warehouse::getDefault()?->id;
            $this->check($warehouseId && Warehouse::whereKey($warehouseId)->exists(), 'Pilih gudang penerima retur.');
            app(StockSyncService::class)->addStock($product->id, (int) $qty, 'installation_return', $adjustment->id, $adjustment->reason, $warehouseId);
        }
        $remainingValue = (float) $supply->amount + (float) InstallationEntry::where('adjustment_source_id', $supply->id)->whereNull('voided_at')->sum('amount');
        $bookValue = in_array($destination, ['office', 'project'], true) && $supply->kind === 'stock' && $supply->quantity > 0
            ? min($remainingValue, abs($this->remaining($supply) - $qty) < 0.00001 ? $remainingValue : round((float) $supply->amount * $qty / (float) $supply->quantity, 2)) : 0;
        $this->counterEntry($supply, $adjustment, $qty, $bookValue);
        return ['supply_entry_id' => $supply->id, 'return_destination' => $destination, 'product_id' => $product?->id,
            'warehouse_id' => $warehouseId, 'project_material_stock_id' => $materialStock?->id,
            'catalogue_product_id' => $materialStock?->product_id, 'serial_numbers' => $serials];
    }

    private function check(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['quantity' => $message]);
    }
}
