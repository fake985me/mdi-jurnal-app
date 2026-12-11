<?php

namespace App\Console\Commands;

use App\Models\InstallationEntry;
use App\Services\InstallationWarrantyService;
use Illuminate\Console\Command;

class SyncInstallationWarranties extends Command
{
    protected $signature = 'projects:sync-installation-warranties';
    protected $description = 'Daftarkan garansi untuk SN pengiriman material proyek yang sudah tersimpan';

    public function handle(InstallationWarrantyService $service): int
    {
        $count = 0;
        InstallationEntry::whereNotNull('serial_numbers')->whereNull('voided_at')->chunkById(100, function ($entries) use ($service, &$count) {
            foreach ($entries as $entry) $count += $service->sync($entry);
        });
        $this->info("{$count} garansi pengiriman proyek dibuat.");
        return self::SUCCESS;
    }
}
