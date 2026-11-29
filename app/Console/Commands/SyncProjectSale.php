<?php

namespace App\Console\Commands;

use App\Models\ProjectInvestment;
use App\Services\ProjectSaleSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncProjectSale extends Command
{
    protected $signature = 'projects:sync-sale {project : Project code or ID} {--apply : Apply the synchronization}';
    protected $description = 'Review or repair material totals on one installation project and its linked sale';

    public function handle(ProjectSaleSyncService $service): int
    {
        if (!Schema::hasColumn('sales', 'project_investment_id') || !Schema::hasColumn('sale_items', 'project_material_id')) {
            $this->error('Run the project and material-sale-link migrations in the intended application environment first.');
            return self::FAILURE;
        }
        $key = $this->argument('project');
        $project = ProjectInvestment::where('project_code', $key)->when(ctype_digit($key), fn ($q) => $q->orWhere('id', $key))->firstOrFail();
        $sale = $project->sale;
        if (!$sale || !in_array($project->type, ['installation', 'design_build'], true)) {
            $this->error('This project has no installation sale to synchronize.');
            return self::FAILURE;
        }
        $this->table(['Project', 'Sale', 'Current project value', 'Sale subtotal', 'Item + material value', 'Paid'], [[
            $project->project_code, $sale->invoice_number, $project->total_value, $sale->subtotal,
            round((float) $project->items()->sum('total_price') + (float) $project->materials()->sum('total_price'), 2),
            $sale->payments()->where('status', 'paid')->sum('amount'),
        ]]);
        if (!$this->option('apply')) {
            $this->info('Review only. Use --apply to synchronize this project.');
            return self::SUCCESS;
        }
        $result = $service->sync($project->id);
        if (!$result) { $this->error('No supported project sale was synchronized.'); return self::FAILURE; }
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return self::SUCCESS;
    }
}
