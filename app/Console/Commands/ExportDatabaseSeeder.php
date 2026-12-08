<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ExportDatabaseSeeder extends Command
{
    public const EXCLUDED_TABLES = [
        'migrations', 'sessions', 'password_reset_tokens', 'password_resets',
        'personal_access_tokens', 'two_factor_codes', 'failed_jobs', 'jobs',
        'job_batches', 'cache', 'cache_locks',
    ];

    protected $signature = 'db:export-seeder
        {--output=database/seeders/data/current-database.json : File snapshot relatif terhadap folder aplikasi}
        {--force : Timpa file snapshot yang sudah ada}';

    protected $description = 'Buat snapshot data database aktif untuk CurrentDatabaseSeeder (tanpa mengubah database)';

    public function handle(): int
    {
        $path = base_path($this->option('output'));
        if (File::exists($path) && ! $this->option('force')) {
            $this->error('Snapshot sudah ada. Gunakan --force untuk memperbaruinya.');

            return self::FAILURE;
        }

        $db = DB::connection();
        $schema = $db->getSchemaBuilder();
        // MySQL's default table listing can include other databases on the server.
        $tables = $schema->getTables($db->getDriverName() === 'mysql' ? $db->getDatabaseName() : null);
        usort($tables, fn ($a, $b) => strcmp($a['name'], $b['name']));
        $definitions = [];
        foreach ($tables as $table) {
            $name = $table['name'];
            if (in_array($name, self::EXCLUDED_TABLES, true)) {
                continue;
            }
            $primary = collect($schema->getIndexes($name))->firstWhere('primary', true);
            if (! $primary) {
                $this->error("Tabel {$name} tidak memiliki primary key; ekspor dibatalkan.");

                return self::FAILURE;
            }
            $definitions[$name] = [
                'columns' => collect($schema->getColumns($name))
                    ->filter(fn ($column) => empty($column['generation']))
                    ->pluck('name')->all(),
                'primary_key' => $primary['columns'],
            ];
        }

        $snapshot = $db->transaction(function () use ($db, $definitions) {
            $data = [];
            foreach ($definitions as $name => $definition) {
                $query = $db->table($name)->select($definition['columns']);
                foreach ($definition['primary_key'] as $column) {
                    $query->orderBy($column);
                }
                $rows = $query->get()->map(function ($row) use ($name) {
                    $row = (array) $row;
                    if ($name === 'users' && array_key_exists('remember_token', $row)) {
                        $row['remember_token'] = null;
                    }

                    return $row;
                })->all();
                $data[$name] = $definition + ['rows' => $rows];
            }

            return [
                'format_version' => 1,
                'exported_at' => now('UTC')->toIso8601String(),
                'excluded_tables' => self::EXCLUDED_TABLES,
                'tables' => $data,
            ];
        });

        $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $json.PHP_EOL, true);
        $this->table(['Tabel', 'Baris'], collect($snapshot['tables'])
            ->map(fn ($table, $name) => [$name, count($table['rows'])])->values()->all());
        $this->info('Snapshot dibuat: '.$path);
        $this->info('Total: '.count($snapshot['tables']).' tabel, '.collect($snapshot['tables'])->sum(fn ($table) => count($table['rows'])).' baris.');

        return self::SUCCESS;
    }
}
