<?php

namespace App\Services;

use App\Models\InstallationBudgetLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ProjectMaterialProgressService
{
    // Project the installation journal onto its linked material rows. Keeping
    // derived values out of storage lets voided entries disappear correctly.
    public function project(int $projectId, Collection $materials): Collection
    {
        if (!Schema::hasTable('installation_budget_lines')) return $materials;
        $lines = InstallationBudgetLine::with(['entries' => fn ($query) => $query->whereNull('voided_at')])
            ->where('project_investment_id', $projectId)->get();
        if ($lines->isEmpty()) return $materials;
        $progress = app(InstallationProgressService::class);
        $sources = $progress->resolve($lines, $progress->sources($projectId));
        $linked = $lines->mapWithKeys(fn ($line) => ($source = $sources->get($line->id))
            ? [$source['key'] => $line] : []);
        return $materials->map(function ($original) use ($linked) {
            $line = $linked->get('material-'.$original->id);
            if (!$line) return $original;
            $material = clone $original;
            if (!$material->is_service) {
                $material->quantity_received = max((float) $material->quantity_received, (float) $line->entries->where('kind', 'delivery')->sum('quantity'));
            }
            $material->quantity_installed = max((float) $material->quantity_installed, (float) $line->entries->where('kind', 'installation')->sum('quantity'));
            $material->status = $material->calculatedStatus();
            return $material;
        });
    }
}
