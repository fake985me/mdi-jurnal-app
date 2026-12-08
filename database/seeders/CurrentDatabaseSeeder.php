<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class CurrentDatabaseSeeder extends Seeder
{
    public ?string $snapshotPath = null;

    public function run(): void
    {
        $path = $this->snapshotPath ?? database_path('seeders/data/current-database.json');
        if (! File::exists($path)) {
            throw new RuntimeException('Snapshot tidak ditemukan. Jalankan php artisan db:export-seeder pada database sumber terlebih dahulu.');
        }
        $snapshot = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        if (($snapshot['format_version'] ?? null) !== 1 || empty($snapshot['tables'])) {
            throw new RuntimeException('Format snapshot database tidak valid.');
        }

        $db = DB::connection();
        $schema = $db->getSchemaBuilder();
        // Validate every table before writing any data; migrations must run first.
        foreach ($snapshot['tables'] as $name => $table) {
            if (! $schema->hasTable($name)) {
                throw new RuntimeException("Tabel {$name} belum tersedia. Jalankan migrasi terlebih dahulu.");
            }
            $missing = array_diff($table['columns'], $schema->getColumnListing($name));
            if ($missing) {
                throw new RuntimeException("Kolom pada {$name} belum tersedia: ".implode(', ', $missing));
            }
            $primary = collect($schema->getIndexes($name))->firstWhere('primary', true);
            if (! $primary || $primary['columns'] !== $table['primary_key']) {
                throw new RuntimeException("Primary key pada {$name} berbeda dari snapshot.");
            }
        }

        if ($db->transactionLevel() !== 0) {
            throw new RuntimeException('Jalankan CurrentDatabaseSeeder di luar transaksi aktif.');
        }

        // Required for circular references and tables sorted independently of FKs.
        $schema->disableForeignKeyConstraints();
        try {
            $db->transaction(function () use ($db, $snapshot) {
                foreach ($snapshot['tables'] as $name => $table) {
                    $chunkSize = max(1, min(100, intdiv(900, count($table['columns']))));
                    $updates = array_values(array_diff($table['columns'], $table['primary_key']));
                    foreach (array_chunk($table['rows'], $chunkSize) as $rows) {
                        // Query builder preserves hashes, timestamps, IDs and soft deletes,
                        // without invoking observers that could change stock or transactions.
                        $db->table($name)->upsert($rows, $table['primary_key'], $updates ?: $table['primary_key']);
                    }
                }
            });
        } finally {
            $schema->enableForeignKeyConstraints();
        }

        $this->command?->info('Snapshot database selesai dimuat.');
    }
}
