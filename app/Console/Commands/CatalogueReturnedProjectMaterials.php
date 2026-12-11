<?php

namespace App\Console\Commands;

use App\Models\ProjectMaterialStock;
use App\Services\ProjectMaterialCatalogueService;
use Illuminate\Console\Command;

class CatalogueReturnedProjectMaterials extends Command
{
    protected $signature = 'projects:catalogue-returned-materials {--project= : ID proyek}';
    protected $description = 'Buat produk dan SKU untuk material retur proyek tanpa menggandakan stok';
    public function handle(ProjectMaterialCatalogueService $service): int
    {
        $count = 0;
        ProjectMaterialStock::where('quantity', '>', 0)->when($this->option('project'), fn ($q) => $q->where('project_investment_id', $this->option('project')))
            ->chunkById(100, function ($rows) use ($service, &$count) {
                foreach ($rows as $row) { $service->convert($row); $count++; }
            });
        $this->info("{$count} saldo material diperiksa/dihubungkan ke katalog produk.");
        return self::SUCCESS;
    }
}
