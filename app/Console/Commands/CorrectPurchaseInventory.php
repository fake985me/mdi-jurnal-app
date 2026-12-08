<?php

namespace App\Console\Commands;

use App\Models\Purchase;
use App\Services\PurchaseInventoryCorrectionService;
use Illuminate\Console\Command;

class CorrectPurchaseInventory extends Command
{
    protected $signature = 'purchases:correct-inventory {purchase : ID atau nomor PO} {--apply : Terapkan koreksi klasifikasi aset ke stok} {--reason= : Alasan koreksi} {--user= : ID pengguna penanggung jawab koreksi}';

    protected $description = 'Periksa/koreksi pembelian aset yang seharusnya menjadi stok barang dagang; catatan aset diarsipkan';

    public function handle(PurchaseInventoryCorrectionService $service): int
    {
        $key = (string) $this->argument('purchase');
        $purchase = Purchase::where('po_number', $key)->first() ?? Purchase::findOrFail($key);
        try {
            $result = $this->option('apply') ? $service->apply($purchase, (string) $this->option('reason'),
                $this->option('user') !== null ? (int) $this->option('user') : null) : $service->preview($purchase);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->info($this->option('apply') ? 'Koreksi selesai. Pembayaran tidak diubah.' : 'Pratinjau saja; belum ada data yang diubah.');

            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
