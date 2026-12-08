<?php

namespace App\Services;

use App\Models\{DeliveryFulfillment, InstallationBudgetLine, InstallationEntry, Sale};
use Illuminate\Support\Facades\Schema;

class ProjectDeliveryStatusService
{
    private array $summaries = [];

    public function summary(int $projectId): ?array
    {
        if (array_key_exists($projectId, $this->summaries)) return $this->summaries[$projectId];
        if (!Schema::hasTable('installation_budget_lines')) return $this->summaries[$projectId] = null;
        $lines = InstallationBudgetLine::where('project_investment_id', $projectId)->get()
            ->filter(fn ($line) => $line->quantity > 0 && !($line->material_cost <= 0 && $line->service_cost > 0));
        if ($lines->isEmpty()) return $this->summaries[$projectId] = null;
        $complete = 0; $hasReceipts = false;
        foreach ($lines as $line) {
            $received = app(InstallationProgressService::class)->quantities($line)['delivered'];
            $hasReceipts = $hasReceipts || $received > 0;
            if ($received + 0.00001 >= (float) $line->quantity) $complete++;
        }
        $status = $complete === $lines->count() ? 'delivered' : ($hasReceipts ? 'partial' : 'preparing');
        if (!$hasReceipts && Schema::hasTable('delivery_fulfillments')) {
            $keys = InstallationEntry::where('project_investment_id', $projectId)->whereIn('kind', ['purchase', 'request'])
                ->whereNull('voided_at')->whereIn('installation_budget_line_id', $lines->pluck('id'))->pluck('id')
                ->map(fn ($id) => 'installation-'.$id);
            if (DeliveryFulfillment::whereIn('request_key', $keys)->whereIn('status', ['shipped', 'in_transit'])->exists()) $status = 'shipped';
        }
        return $this->summaries[$projectId] = ['status' => $status, 'completed_lines' => $complete, 'total_lines' => $lines->count()];
    }

    public function appendSale(Sale $sale): Sale
    {
        $sale->setAttribute('project_delivery', $sale->project_investment_id ? $this->summary((int) $sale->project_investment_id) : null);
        return $sale;
    }

}
