<?php

namespace App\Services;

use App\Http\Controllers\Api\InstallationController;
use App\Models\{InstallationEntry, InstallationBudgetLine, DeliveryFulfillment, DeliveryGroupMember};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class InstallationShipmentService
{
    public function projectIds(): \Illuminate\Support\Collection
    {
        return Schema::hasTable('installation_budget_lines')
            ? InstallationBudgetLine::distinct()->pluck('project_investment_id') : collect();
    }

    public function historyKeys(): \Illuminate\Support\Collection
    {
        $keys = DeliveryFulfillment::where('status', '!=', 'preparing')->orWhereNotNull('shipped_at')->pluck('request_key');
        if (Schema::hasTable('delivery_group_members')) $keys = $keys->merge(DeliveryGroupMember::whereNull('released_at')->pluck('request_key'));
        return $keys->flip();
    }

    public function rows(): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('installation_entries')) return collect();
        return InstallationEntry::with(['line', 'project'])->where('kind', 'request')->where('category', 'material')
            ->whereNull('voided_at')->where('quantity', '>', 0)
            ->whereHas('project', fn ($query) => $query->whereIn('status', ['approved', 'active', 'completed']))->get()
            ->filter(fn ($entry) => $entry->line && !($entry->line->material_cost <= 0 && $entry->line->service_cost > 0))
            ->map(fn ($entry) => [
                'id' => 'installation-'.$entry->id, 'type' => 'Material Proyek',
                'number' => $entry->project->project_code.' / REQ-'.$entry->id,
                'party' => $entry->project->client_name ?: $entry->project->project_name,
                'items' => [['product' => $entry->line->name, 'quantity' => (float) $entry->quantity, 'unit' => $entry->line->unit]],
                'status' => 'preparing', 'date' => $entry->created_at,
                'route' => '/dashboard/projects/'.$entry->project_investment_id.'/installation',
                'destination' => $entry->project->project_location, 'contact' => $entry->project->client_contact,
                'project_id' => $entry->project_investment_id, 'request_entry_id' => $entry->id,
                'request_reference' => $entry->reference,
            ])->values();
    }

    public function validateRequest(InstallationEntry $entry): void
    {
        abort_unless($entry->kind === 'request' && $entry->category === 'material' && !$entry->voided_at && $entry->quantity > 0
            && $entry->line && !($entry->line->material_cost <= 0 && $entry->line->service_cost > 0), 422, 'Request material tidak valid atau sudah dibatalkan.');
    }

    public function update(Request $request, InstallationEntry $entry, string $previousStatus): void
    {
        $this->validateRequest($entry);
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
                'reference' => 'DN-INSTALLATION-'.$entry->id, 'notes' => 'Penerimaan barang dari request #'.$entry->id,
            ]);
            $receipt->setUserResolver(fn () => $request->user());
            app(InstallationController::class)->storeEntry($receipt, $entry->project_investment_id);
        }
    }
}
