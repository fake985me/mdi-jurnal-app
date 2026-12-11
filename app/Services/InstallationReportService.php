<?php

namespace App\Services;

use App\Models\{InstallationBudgetLine, InstallationEntry, ProjectInvestment};

class InstallationReportService
{
    public const DEFAULT_WEIGHTS = ['delivery' => 30, 'installation' => 50, 'testing' => 20];

    public function projectData(ProjectInvestment $project): array
    {
        $data = $project->toArray();
        if (!in_array($project->type, ['installation', 'design_build'], true)
            || !\Illuminate\Support\Facades\Schema::hasTable('installation_budget_lines')
            || !InstallationBudgetLine::where('project_investment_id', $project->id)->exists()) return $data;

        $summary = $this->report($project)['summary'];
        if ($project->relationLoaded('materials')) {
            $data['materials'] = app(ProjectMaterialProgressService::class)->project($project->id, $project->materials)->toArray();
        }
        return array_merge($data, [
            'delivery_progress' => $summary['delivery_progress'],
            'installation_progress' => $summary['installation_progress'],
            'testing_progress' => $summary['testing_progress'],
            'overall_progress' => round(($summary['delivery_progress'] + $summary['installation_progress']) / 2, 2),
            'progress_management' => [
                'delivery' => 'installation_report',
                'installation' => $summary['has_detailed_installation'] ? 'installation_report' : 'manual',
            ],
        ]);
    }

    public function report(ProjectInvestment $project): array
    {
        $entries = InstallationEntry::where('project_investment_id', $project->id)->with(['user:id,name', 'voider:id,name', 'line:id,name,unit', 'currentStock.product', 'currentStock.warehouse', 'returnedItem.product', 'serialProduct'])->orderByDesc('entry_date')->orderByDesc('id')->get();
        $active = $entries->whereNull('voided_at')->groupBy('installation_budget_line_id');
        $weights = $project->installation_weights ?? self::DEFAULT_WEIGHTS;
        $budgetLines = InstallationBudgetLine::where('project_investment_id', $project->id)->withCount('entries')
            ->when(\Illuminate\Support\Facades\Schema::hasTable('installation_adjustments'), fn ($query) => $query->withCount('adjustments'))->orderBy('id')->get();
        $progress = app(InstallationProgressService::class);
        $sources = $progress->sources($project->id);
        $links = $progress->resolve($budgetLines, $sources);
        $detailedInstallation = $budgetLines->contains(fn ($line) => $active->get($line->id, collect())->contains('kind', 'installation') || ($links->get($line->id)['installed'] ?? 0) > 0);
        $summaryInstallation = !$detailedInstallation && (float) $project->installation_progress > 0
            ? min(100, (float) $project->installation_progress) / 100 : null;
        $totals = array_fill_keys(['material_budget', 'service_budget', 'quotation', 'requested', 'actual_material', 'actual_service', 'stock_value', 'cash_spent', 'earned_value', 'delivery_value', 'installed_value', 'tested_value', 'billing_value'], 0.0);
        $lines = $budgetLines->map(function ($line) use ($active, $weights, $links, $summaryInstallation, &$totals) {
            $records = $active->get($line->id, collect());
            $sum = fn ($kind, $field) => (float) $records->where('kind', $kind)->sum($field);
            $q = (float) $line->quantity;
            $material = round($q * $line->material_cost, 2);
            $service = round($q * $line->service_cost, 2);
            $budget = $material + $service;
            $source = $links->get($line->id);
            $delivered = max($sum('delivery', 'quantity'), min($q, (float) ($source['received'] ?? 0)));
            $installed = max($sum('installation', 'quantity'), min($q, (float) ($source['installed'] ?? 0)));
            $tested = $sum('testing', 'quantity');
            $purchase = $sum('purchase', 'amount');
            $stock = $sum('stock', 'amount');
            $materialExpense = (float) $records->where('kind', 'expense')->where('category', 'material')->sum('amount');
            $serviceExpense = (float) $records->where('kind', 'expense')->where('category', 'service')->sum('amount');
            $ratios = ['delivery' => $q > 0 ? min(1, $delivered / $q) : 0, 'installation' => $q > 0 ? min(1, $installed / $q) : 0, 'testing' => $q > 0 ? min(1, $tested / $q) : 0];
            if ($summaryInstallation !== null) $ratios['installation'] = $summaryInstallation;
            // Pure service rows have no material delivery milestone.
            $applicable = $material > 0 ? $weights : ['installation' => $weights['installation'], 'testing' => $weights['testing']];
            $weightTotal = array_sum($applicable);
            $billing = $weightTotal > 0 ? array_sum(array_map(fn ($stage) => $ratios[$stage] * $applicable[$stage], array_keys($applicable))) / $weightTotal : 0;
            $values = [
                'material_budget' => $material, 'service_budget' => $service,
                'quotation' => round($q * ($line->material_price + $line->service_price), 2),
                'requested' => $sum('request', 'amount'), 'actual_material' => $purchase + $stock + $materialExpense,
                'actual_service' => $serviceExpense, 'stock_value' => $stock, 'cash_spent' => $purchase + $materialExpense + $serviceExpense,
                'earned_value' => $material * $ratios['delivery'] + $service * $ratios['installation'],
                'delivery_value' => $material * $ratios['delivery'], 'installed_value' => $budget * $ratios['installation'],
                'tested_value' => $budget * $ratios['testing'], 'billing_value' => $budget * $billing,
            ];
            foreach ($values as $key => $value) $totals[$key] += $value;
            return array_merge($line->toArray(), $values, [
                'budget' => $budget, 'purchased_quantity' => $sum('purchase', 'quantity'), 'stock_quantity' => $sum('stock', 'quantity'),
                'delivered_quantity' => $delivered, 'installed_quantity' => $installed, 'tested_quantity' => $tested,
                'entries_count' => $line->entries_count,
                'resolved_source' => $source, 'source_mode' => $line->progress_source ?: 'auto',
                'billing_progress' => round($billing * 100, 2),
            ]);
        });
        $totals = array_map(fn ($value) => round($value, 2), $totals);
        $budget = $totals['material_budget'] + $totals['service_budget'];
        $actual = $totals['actual_material'] + $totals['actual_service'];
        $pct = fn ($value, $base) => $base > 0 ? round(min(100, $value / $base * 100), 2) : 0;
        $billingProgress = $pct($totals['billing_value'], $budget);
        $billingBase = (float) $project->po_value > 0 ? (float) $project->po_value : $totals['quotation'];
        return [
            'project' => $project->only(['id', 'project_code', 'project_name', 'client_name', 'project_location', 'type', 'status', 'po_number', 'po_value']),
            'weights' => $weights, 'lines' => $lines, 'entries' => $entries, 'progress_sources' => $sources,
            'adjustments' => \Illuminate\Support\Facades\Schema::hasTable('installation_adjustments')
                ? \App\Models\InstallationAdjustment::with(['user:id,name', 'line:id,name,unit'])->where('project_investment_id', $project->id)->orderByDesc('id')->get() : [],
            'project_material_stocks' => \Illuminate\Support\Facades\Schema::hasTable('project_material_stocks')
                ? \App\Models\ProjectMaterialStock::with(['warehouse:id,name', 'product.currentStocks'])->where('project_investment_id', $project->id)->where(fn ($q) => $q->where('quantity', '>', 0)->orWhereNotNull('product_id'))->orderBy('name')->get() : [],
            'summary' => array_merge($totals, [
                'budget' => $budget, 'actual_cost' => $actual, 'remaining_budget' => round($budget - $actual, 2),
                'remaining_after_requests' => round($budget - $totals['requested'], 2),
                'planned_profit' => round($totals['quotation'] - $budget, 2),
                'cost_progress' => $pct($totals['earned_value'], $budget),
                'delivery_progress' => $pct($totals['delivery_value'], $totals['material_budget']),
                'installation_progress' => $pct($totals['installed_value'], $budget), 'testing_progress' => $pct($totals['tested_value'], $budget),
                'billing_progress' => $billingProgress, 'billing_base' => $billingBase,
                'installation_progress_source' => $summaryInstallation !== null ? 'project_summary' : 'item_quantities',
                'has_detailed_installation' => $detailedInstallation,
                'billing_estimate' => round($billingBase * $billingProgress / 100, 2),
            ]),
        ];
    }
}
