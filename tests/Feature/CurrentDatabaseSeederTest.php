<?php

namespace Tests\Feature;

use Database\Seeders\CurrentDatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CurrentDatabaseSeederTest extends TestCase
{
    private string $snapshotPath;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->snapshotPath = 'storage/framework/testing/seeder-'.bin2hex(random_bytes(8)).'.json';
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
        });
        Schema::create('a_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->text('name');
            $table->json('metadata')->nullable();
            $table->softDeletes();
        });
        foreach (['sessions', 'two_factor_codes', 'personal_access_tokens', 'migrations'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
            DB::table($name)->insert(['id' => 1]);
        }
        DB::table('users')->insert([
            'id' => 9, 'email' => 'seed@example.test',
            'password' => '$2y$existing-hash', 'remember_token' => 'private-token',
        ]);
        DB::table('a_items')->insert([
            'id' => 27, 'user_id' => 9, 'name' => 'Kabel "A" — 日本語',
            'metadata' => '{"price":"123.45"}', 'deleted_at' => '2026-12-01 01:02:03',
        ]);
    }

    protected function tearDown(): void
    {
        File::delete(base_path($this->snapshotPath));
        parent::tearDown();
    }

    private function exportSnapshot(): array
    {
        $this->artisan('db:export-seeder', ['--output' => $this->snapshotPath])->assertSuccessful();

        return json_decode(File::get(base_path($this->snapshotPath)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function importSnapshot(): void
    {
        $seeder = new CurrentDatabaseSeeder;
        $seeder->snapshotPath = base_path($this->snapshotPath);
        $seeder->run();
    }

    public function test_export_and_repeated_import_preserve_ids_hashes_json_and_soft_deletes(): void
    {
        $snapshot = $this->exportSnapshot();
        $this->assertSame(['a_items', 'users'], array_keys($snapshot['tables']));
        $this->assertNull($snapshot['tables']['users']['rows'][0]['remember_token']);
        $this->assertSame('private-token', DB::table('users')->value('remember_token'));

        DB::table('a_items')->delete();
        DB::table('users')->delete();
        // Alphabetical import inserts the child before its parent.
        $this->importSnapshot();
        $this->importSnapshot();

        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(1, DB::table('a_items')->count());
        $this->assertDatabaseHas('users', ['id' => 9, 'password' => '$2y$existing-hash', 'remember_token' => null]);
        $this->assertDatabaseHas('a_items', $snapshot['tables']['a_items']['rows'][0]);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_existing_snapshot_requires_explicit_overwrite(): void
    {
        $this->exportSnapshot();
        $original = File::get(base_path($this->snapshotPath));
        DB::table('a_items')->update(['name' => 'Changed']);
        $this->artisan('db:export-seeder', ['--output' => $this->snapshotPath])->assertFailed();
        $this->assertSame($original, File::get(base_path($this->snapshotPath)));
        $this->artisan('db:export-seeder', ['--output' => $this->snapshotPath, '--force' => true])->assertSuccessful();
        $this->assertNotSame($original, File::get(base_path($this->snapshotPath)));
    }

    public function test_failed_import_rolls_back_previous_tables_and_restores_foreign_keys(): void
    {
        $snapshot = $this->exportSnapshot();
        $snapshot['tables']['a_items']['rows'][0]['name'] = 'Should roll back';
        $snapshot['tables']['users']['rows'][0]['password'] = null;
        File::put(base_path($this->snapshotPath), json_encode($snapshot, JSON_THROW_ON_ERROR));

        try {
            $this->importSnapshot();
            $this->fail('Expected a NOT NULL constraint failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('NOT NULL', $exception->getMessage());
        }
        $this->assertDatabaseHas('a_items', ['id' => 27, 'name' => 'Kabel "A" — 日本語']);
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->assertSame(0, DB::transactionLevel());
    }
}
