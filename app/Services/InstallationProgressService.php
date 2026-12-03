<?php

namespace App\Services;

use App\Models\{DeliveryFulfillment, InstallationBudgetLine, ProjectInvestmentItem, ProjectMaterial};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InstallationProgressService
{
    public function sources(int $projectId): Collection
    {
        $materials = ProjectMaterial::where('project_investment_id', $projectId)->get()->map(fn ($material) => [
            'key' => 'material-'.$material->id, 'name' => $material->name, 'unit' => $material->unit,
            'quantity' => (float) $material->quantity_planned, 'received' => (float) $material->quantity_received,
            'installed' => (float) $material->quantity_installed,
            'unit_price' => (float) $material->unit_price, 'is_service' => (bool) $material->is_service,
        ]);
        $items = ProjectInvestmentItem::with('product')->where('project_investment_id', $projectId)->get()->map(fn ($item) => [
            'key' => 'item-'.$item->id, 'name' => $item->product?->title ?? '', 'unit' => 'pcs',
            'quantity' => (float) $item->quantity, 'received' => $item->stock_deducted ? (float) $item->quantity : 0,
            'installed' => 0.0,
            'unit_price' => (float) $item->unit_price, 'is_service' => false,
        ]);
        return $materials->concat($items)->filter(fn ($source) => $source['name'] !== '')->values();
    }

    public function resolve(Collection $lines, Collection $sources): Collection
    {
        $explicit = $lines->filter(fn ($line) => $line->progress_source && !in_array($line->progress_source, ['auto', 'manual'], true));
        $reserved = $explicit->pluck('progress_source')->all();
        $counts = $explicit->countBy('progress_source');
        $automatic = $lines->filter(fn ($line) => !$line->progress_source || $line->progress_source === 'auto')->countBy(fn ($line) => $this->identity($line->name, $line->unit));
        return $lines->mapWithKeys(function ($line) use ($sources, $reserved, $counts, $automatic) {
            if ($line->progress_source === 'manual') return [$line->id => null];
            if ($line->progress_source && $line->progress_source !== 'auto') {
                $source = $counts->get($line->progress_source) === 1 ? $sources->firstWhere('key', $line->progress_source) : null;
                return [$line->id => $source && $this->unit($line->unit) === $this->unit($source['unit']) ? $source : null];
            }
            $identity = $this->identity($line->name, $line->unit);
            $matches = $sources->filter(fn ($source) => !in_array($source['key'], $reserved, true) && $this->identity($source['name'], $source['unit']) === $identity);
            return [$line->id => $automatic->get($identity) === 1 && $matches->count() === 1 ? $matches->first() : null];
        });
    }

    public function validateSource(int $projectId, array $data, ?int $lineId = null): void
    {
        $key = $data['progress_source'] ?? 'auto';
        if (in_array($key, ['auto', 'manual', null, ''], true)) return;
        $source = $this->sources($projectId)->firstWhere('key', $key);
        if (!$source || $this->unit($source['unit']) !== $this->unit($data['unit'])) {
            throw ValidationException::withMessages(['progress_source' => 'Pilih sumber dari proyek ini dengan satuan yang sama dengan baris RAB.']);
        }
        if (InstallationBudgetLine::where('project_investment_id', $projectId)->where('progress_source', $key)->when($lineId, fn ($q) => $q->where('id', '!=', $lineId))->exists()) {
            throw ValidationException::withMessages(['progress_source' => 'Sumber ini sudah digunakan baris RAB lain. Hindari menghitung volume yang sama dua kali.']);
        }
    }

    public function quantities(InstallationBudgetLine $line): array
    {
        $lines = InstallationBudgetLine::where('project_investment_id', $line->project_investment_id)->get();
        $source = $this->resolve($lines, $this->sources($line->project_investment_id))->get($line->id);
        $records = $line->entries()->whereNull('voided_at')->get();
        $sum = fn ($kind) => (float) $records->where('kind', $kind)->sum('quantity');
        $received = min((float) $line->quantity, (float) ($source['received'] ?? 0));
        // A confirmed dispatch establishes physical availability, independently
        // of when purchasing costs are recorded. A funding request alone does not.
        // Use max below: purchases and dispatches can describe the same goods.
        $requests = $records->where('kind', 'request')->where('category', 'material');
        $dispatchedKeys = $requests->isNotEmpty() && Schema::hasTable('delivery_fulfillments')
            ? DeliveryFulfillment::whereIn('request_key', $requests->map(fn ($entry) => 'installation-'.$entry->id))
                ->whereIn('status', ['shipped', 'in_transit', 'delivered'])->pluck('request_key')->flip()
            : collect();
        $dispatched = (float) $requests->filter(fn ($entry) => $dispatchedKeys->has('installation-'.$entry->id))->sum('quantity');
        return ['delivered' => max($sum('delivery'), $received),
            'installed' => max($sum('installation'), min((float) $line->quantity, (float) ($source['installed'] ?? 0))),
            'tested' => $sum('testing'), 'available' => max($sum('purchase') + $sum('stock'), $received, $dispatched)];
    }

    private function identity(string $name, ?string $unit): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name))).'|'.$this->unit($unit);
    }

    private function unit(?string $value): string
    {
        $unit = mb_strtolower(trim($value ?? ''));
        return match ($unit) { 'pcs', 'pc', 'piece', 'pieces', 'unit', 'units', 'buah' => 'pcs', 'm', 'meter', 'metre' => 'meter', default => $unit };
    }
}
