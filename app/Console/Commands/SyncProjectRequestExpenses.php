<?php

namespace App\Console\Commands;

use App\Models\InstallationEntry;
use App\Services\ProjectFundingExpenseService;
use Illuminate\Console\Command;

class SyncProjectRequestExpenses extends Command
{
    protected $signature = 'projects:sync-request-expenses {--refresh-recipients : Perbaiki penerima biaya belum dibayar dari PIC proyek}';

    protected $description = 'Buat expenses belum dibayar untuk pengajuan dana proyek yang belum terhubung';

    public function handle(ProjectFundingExpenseService $service): int
    {
        $count = 0;
        $refresh = (bool) $this->option('refresh-recipients');
        InstallationEntry::where('kind', 'request')->whereNull('voided_at')
            ->when(! $refresh, fn ($query) => $query->where(function ($query) {
                $query->where(fn ($query) => $query->where('funding_route', 'expense')->whereDoesntHave('expense'))
                    ->orWhere(fn ($query) => $query->where('funding_route', 'purchase')->whereDoesntHave('purchase'));
            }))
            ->chunkById(100, function ($entries) use ($service, $refresh, &$count) {
                foreach ($entries as $entry) {
                    if ($service->createForRequest($entry, $refresh)) {
                        $count++;
                    }
                }
            });
        $this->info("{$count} pengajuan dana diperiksa/dihubungkan ke dokumen biaya/pembelian. Status pembayaran tidak diubah.");

        return self::SUCCESS;
    }
}
