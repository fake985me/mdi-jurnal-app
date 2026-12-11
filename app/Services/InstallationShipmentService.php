<?php

namespace App\Services;

use App\Http\Controllers\Api\InstallationController;
use App\Models\DeliveryFulfillment;
use App\Models\DeliveryGroupMember;
use App\Models\InstallationBudgetLine;
use App\Models\InstallationEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class InstallationShipmentService
{
    public function projectIds(): Collection
    {
        return Schema::hasTable('installation_budget_lines')
            ? InstallationBudgetLine::distinct()->pluck('project_investment_id') : collect();
    }

    public function historyKeys(): Collection
    {
        $keys = DeliveryFulfillment::where('status', '!=', 'preparing')->orWhereNotNull('shipped_at')->pluck('request_key');
        if (Schema::hasTable('delivery_group_members')) {
            $keys = $keys->merge(DeliveryGroupMember::whereNull('released_at')->pluck('request_key'));
        }

        return $keys->flip();
    }

    public function rows(): Collection
    {
        if (! Schema::hasTable('installation_entries')) {
            return collect();
        }
        $history = $this->historyKeys();

        return InstallationEntry::with(['line', 'project', 'currentStock.product', 'returnedItem.product', 'serialProduct'])->whereIn('kind', ['purchase', 'request', 'stock'])->where('category', 'material')
            ->whereNull('voided_at')->where('quantity', '>', 0)
            ->whereHas('project', fn ($query) => $query->whereIn('status', ['approved', 'active', 'completed']))->get()
            ->filter(fn ($entry) => $entry->line && ! ($entry->line->material_cost <= 0 && $entry->line->service_cost > 0))
            // New shipments come from actual purchases or office stock. Keep old request-backed
            // documents only if a durable shipment record already exists.
            ->filter(fn ($entry) => in_array($entry->kind, ['purchase', 'stock'], true) || $history->has('installation-'.$entry->id))
            ->map(fn ($entry) => [
                'id' => 'installation-'.$entry->id, 'type' => 'Material Proyek',
                'number' => $this->documentNumber($entry),
                'party' => $entry->project->client_name ?: $entry->project->project_name,
                'items' => [['product' => $entry->currentStock?->product?->title ?? $entry->returnedItem?->product?->title ?? $entry->serialProduct?->title ?? $entry->line->name,
                    'quantity' => (float) $entry->quantity, 'unit' => $entry->line->unit,
                    'serial_numbers' => $entry->serial_numbers ?? ($entry->returnedItem?->serial_number ? [$entry->returnedItem->serial_number] : [])]],
                'status' => 'preparing', 'date' => $entry->created_at,
                'route' => '/dashboard/projects/'.$entry->project_investment_id.'/installation',
                'destination' => $entry->project->project_location, 'contact' => $entry->project->client_contact,
                'project_id' => $entry->project_investment_id, 'source_entry_id' => $entry->id,
                'purchase_entry_id' => $entry->kind === 'purchase' ? $entry->id : null,
                'request_entry_id' => $entry->kind === 'request' ? $entry->id : null,
                'request_reference' => $entry->reference,
            ])->values();
    }

    public function validateRequest(InstallationEntry $entry): void
    {
        $eligible = in_array($entry->kind, ['purchase', 'stock'], true)
            || ($entry->kind === 'request' && $this->historyKeys()->has('installation-'.$entry->id));
        abort_unless($eligible && $entry->category === 'material' && ! $entry->voided_at && $entry->quantity > 0
            && $entry->line && ! ($entry->line->material_cost <= 0 && $entry->line->service_cost > 0), 422,
            'Simpan aktivitas pembelian material aktual atau pemakaian stok kantor sebelum membuat pengiriman.');
    }

    public function documentNumber(InstallationEntry $entry): string
    {
        return $entry->project->project_code.' / '.match ($entry->kind) { 'purchase' => 'BUY-', 'stock' => 'STOCK-', default => 'REQ-' }.$entry->id;
    }

    public function update(Request $request, InstallationEntry $entry, string $previousStatus): void
    {
        $this->validateRequest($entry);
        abort_if($entry->kind === 'stock' && !$entry->stock_issued_at && in_array($request->status, ['shipped', 'in_transit', 'delivered'], true),
            422, 'Pilih sumber stok reguler atau RMA pada aktivitas pemakaian stok kantor terlebih dahulu.');
        abort_if(!in_array($entry->kind, ['purchase', 'stock'], true) && in_array($previousStatus, ['preparing', 'cancelled'], true)
            && in_array($request->status, ['shipped', 'in_transit', 'delivered'], true), 422,
            'Pengiriman baru harus berasal dari aktivitas pembelian material aktual, bukan pengajuan dana.');
        abort_unless(in_array($entry->project->status, ['approved', 'active'], true), 422, 'Project is not open for shipment.');
        if (in_array($request->status, ['shipped', 'in_transit', 'delivered'], true)) {
            $otherKeys = DeliveryFulfillment::whereIn('status', ['shipped', 'in_transit', 'delivered'])
                ->where('request_key', 'like', 'installation-%')->pluck('request_key')
                ->map(fn ($key) => (int) substr($key, strlen('installation-')));
            $otherQuantity = (float) InstallationEntry::where('installation_budget_line_id', $entry->installation_budget_line_id)
                ->where('id', '!=', $entry->id)->whereIn('id', $otherKeys)->sum('quantity');
            abort_if(round($otherQuantity + (float) $entry->quantity, 3) > (float) $entry->line->quantity, 422, 'Jumlah pengiriman melebihi volume RAB.');
        }
        if ($request->status === 'delivered' && $previousStatus !== 'delivered') {
            $receipt = Request::create('/api/project-investments/'.$entry->project_investment_id.'/installation/entries', 'POST', [
                'installation_budget_line_id' => $entry->installation_budget_line_id, 'kind' => 'delivery',
                'entry_date' => now()->toDateString(), 'quantity' => (float) $entry->quantity,
                'reference' => 'DN-INSTALLATION-'.$entry->id,
                'notes' => 'Penerimaan barang dari '.match ($entry->kind) { 'purchase' => 'pembelian aktual', 'stock' => 'stok kantor', default => 'dokumen lama' }.' #'.$entry->id,
            ]);
            $receipt->setUserResolver(fn () => $request->user());
            app(InstallationController::class)->storeEntry($receipt, $entry->project_investment_id);
        }
    }
}
