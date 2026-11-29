<?php

namespace Tests\Feature;

use App\Models\{ProjectInvestment, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class ProjectListingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['projects@example.test']]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email'); $table->string('role'); $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) { $table->id(); $table->string('title'); });
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id(); $table->string('code')->unique(); $table->string('name'); $table->string('address')->nullable();
            $table->text('description')->nullable(); $table->boolean('is_active'); $table->boolean('is_default'); $table->timestamps();
        });
        foreach (['2025_12_13_115933_create_project_investments_table',
            '2025_12_13_115934_create_project_investment_items_table',
            '2026_01_04_100001_add_po_and_progress_to_project_investments_table',
            '2026_01_04_100002_create_project_materials_table',
            '2026_01_11_000001_add_type_and_warehouse_to_project_investments',
            '2026_02_12_000003_create_project_contracts_table',
            '2026_11_12_000001_add_project_listing_types'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $user = User::create(['name' => 'Project tester', 'email' => 'projects@example.test', 'role' => 'superadmin']);
        $this->actingAs($user, 'sanctum');
    }

    private function project(string $type, string $name): ProjectInvestment
    {
        return ProjectInvestment::create(['type' => $type, 'project_code' => 'TEST-'.($this->countProjects() + 1),
            'project_name' => $name, 'client_name' => 'Client '.$name, 'start_date' => '2026-11-12', 'user_id' => 1]);
    }

    private function countProjects(): int { return ProjectInvestment::count(); }

    public function test_all_three_types_and_legacy_installation_are_listed_together(): void
    {
        foreach (['installation', 'maintenance_service', 'invest', 'design_build'] as $type) { $this->project($type, $type); }
        $this->getJson('/api/project-investments')->assertOk()->assertJsonPath('total', 4)
            ->assertJsonCount(4, 'data')->assertJsonPath('data.0.type', 'design_build');
        $this->getJson('/api/project-investments?type=installation')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/project-investments?type=maintenance_service')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'maintenance_service');
        $this->getJson('/api/project-investments?type=invest')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_type_search_status_and_pagination_work_together(): void
    {
        $this->project('installation', 'Office Alpha');
        $this->project('installation', 'Office Beta')->update(['status' => 'active']);
        $this->project('maintenance_service', 'Office Gamma');
        $this->getJson('/api/project-investments?type=installation&search=Office&status=active&per_page=1')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.project_name', 'Office Beta');
        $this->getJson('/api/project-investments?per_page=1&page=2')->assertOk()->assertJsonPath('current_page', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/project-investments?search=NotFound')->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'data');
    }

    public function test_creation_requires_customer_sales_address_and_items(): void
    {
        foreach (['installation', 'maintenance_service', 'invest'] as $type) {
            $this->postJson('/api/project-investments', ['type' => $type, 'project_name' => $type,
                'client_name' => 'Test client', 'start_date' => '2026-11-12', 'items' => []])
                ->assertUnprocessable()->assertJsonValidationErrors(['project_location', 'sales_person_id', 'client_contact', 'client_address']);
        }
        $this->assertDatabaseCount('project_investments', 0);
        $this->assertDatabaseCount('project_investment_items', 0);
    }

    public function test_invalid_types_and_pagination_are_rejected(): void
    {
        $this->getJson('/api/project-investments?type=invalid')->assertUnprocessable();
        $this->getJson('/api/project-investments?page=not-a-number')->assertUnprocessable();
        $this->getJson('/api/project-investments?per_page=1001')->assertUnprocessable();
        $this->postJson('/api/project-investments', ['type' => 'invalid', 'project_name' => 'Rejected',
            'client_name' => 'Test', 'start_date' => '2026-11-12'])->assertUnprocessable();
        $this->assertDatabaseCount('project_investments', 0);
    }

    public function test_rollback_refuses_to_discard_new_project_classifications(): void
    {
        $this->project('maintenance_service', 'Service');
        $this->expectException(\RuntimeException::class);
        (require database_path('migrations/2026_11_12_000001_add_project_listing_types.php'))->down();
    }
}
