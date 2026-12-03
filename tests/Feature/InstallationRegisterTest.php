<?php

namespace Tests\Feature;

use App\Models\{InstallationBudgetLine, InstallationEntry, ProjectInvestment, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class InstallationRegisterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'access.allowed_emails' => ['installation@example.test']]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email'); $table->string('role'); $table->timestamps();
        });
        Schema::create('project_investments', function (Blueprint $table) {
            $table->id();
            foreach ((new ProjectInvestment)->getFillable() as $column) {
                if ($column !== 'installation_weights') $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_24_000002_create_installation_register.php'))->up();
        (require database_path('migrations/2026_11_25_000003_link_installation_progress_sources.php'))->up();
        (require database_path('migrations/2026_11_28_000002_add_attachments_to_installation_entries_table.php'))->up();
        foreach ([new \App\Models\ProjectMaterial, new \App\Models\ProjectInvestmentItem, new \App\Models\Product, new \App\Models\ProjectProgressLog] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_unique([...$model->getFillable(), 'deleted_at']) as $column) $table->string($column)->nullable();
                $table->timestamps();
            });
        }
        $this->actingAs(User::create(['name' => 'Operator', 'email' => 'installation@example.test', 'role' => 'admin']), 'sanctum');
        ProjectInvestment::create(['project_code' => 'INSTALL-1', 'project_name' => 'Installation test', 'type' => 'installation', 'status' => 'approved', 'po_value' => 0]);
    }

    private function base(int $id = 1): string { return '/api/project-investments/'.$id.'/installation'; }

    public function test_funding_and_expense_quantities_are_preserved_without_changing_physical_progress(): void
    {
        $line = $this->line(['quantity' => 100]);
        $this->postJson($this->base().'/import-entries', ['entries' => [
            ['installation_budget_line_id' => $line['id'], 'kind' => 'request', 'category' => 'material', 'entry_date' => '2026-12-03', 'quantity' => 6, 'amount' => 100],
            ['installation_budget_line_id' => $line['id'], 'kind' => 'expense', 'category' => 'service', 'entry_date' => '2026-12-03', 'quantity' => 2.5, 'amount' => 20],
            ['installation_budget_line_id' => $line['id'], 'kind' => 'request', 'category' => 'material', 'entry_date' => '2026-12-03', 'quantity' => null, 'amount' => 50],
        ]])->assertCreated();
        $this->assertDatabaseHas('installation_entries', ['kind' => 'request', 'quantity' => 6]);
        $this->assertDatabaseHas('installation_entries', ['kind' => 'expense', 'quantity' => 2.5]);
        $this->assertDatabaseHas('installation_entries', ['kind' => 'request', 'quantity' => 0]);
        $report = $this->getJson($this->base())->assertOk();
        $report->assertJsonPath('lines.0.delivered_quantity', 0)->assertJsonPath('lines.0.installed_quantity', 0)
            ->assertJsonPath('lines.0.tested_quantity', 0)->assertJsonPath('summary.requested', 150);
    }

    public function test_project_summary_and_progress_endpoint_follow_report_and_preserve_fractional_progress(): void
    {
        $this->line();
        $this->receivedCable();
        $this->entry('installation', ['quantity' => 4.567])->assertCreated();
        ProjectInvestment::findOrFail(1)->update(['installation_progress' => 45, 'delivery_progress' => 0]);
        $reports = app(\App\Services\InstallationReportService::class);
        $project = ProjectInvestment::findOrFail(1);
        $summary = $reports->report($project)['summary'];
        $data = $reports->projectData($project);
        $this->assertEquals(45.67, $data['installation_progress']);
        $this->assertEquals($summary['installation_progress'], $data['installation_progress']);
        $this->assertEquals($summary['delivery_progress'], $data['delivery_progress']);
        $this->assertSame('installation_report', $data['progress_management']['installation']);
        $this->postJson('/api/project-investments/1/update-progress', ['installation_progress' => 45])->assertUnprocessable()->assertJsonValidationErrors('installation_progress');
        $this->postJson('/api/project-investments/1/update-progress', ['delivery_progress' => 100, 'installation_progress' => 45.67])
            ->assertOk()->assertJsonPath('installation_progress', 45.67)->assertJsonPath('delivery_progress', 100);
        $this->assertSame(45, ProjectInvestment::findOrFail(1)->installation_progress, 'Read projections must not overwrite the manual fallback');
        \App\Models\ProjectMaterial::findOrFail(1)->update(['quantity_installed' => 10]);
        $this->assertEquals(100, $reports->projectData($project)['installation_progress']);
    }

    public function test_manual_summary_updates_stay_synchronized_until_detailed_work_exists(): void
    {
        $this->line();
        $this->receivedCable();
        $this->postJson('/api/project-investments/1/update-progress', ['installation_progress' => 65])
            ->assertOk()->assertJsonPath('installation_progress', 65)->assertJsonPath('progress_management.installation', 'manual');
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.installation_progress', 65);
        $this->entry('installation', ['quantity' => 10])->assertCreated();
        $this->getJson($this->base())->assertJsonPath('summary.installation_progress', 100);
        $this->postJson('/api/project-investments/1/update-progress', ['installation_progress' => 80])->assertUnprocessable();
        $this->postJson('/api/project-investments/1/update-progress', [])->assertOk()->assertJsonPath('installation_progress', 100);
    }

    private function line(array $extra = [], int $project = 1): array
    {
        return $this->postJson($this->base($project).'/lines', array_replace([
            'name' => 'Cable', 'unit' => 'Meter', 'quantity' => 10,
            'material_cost' => 100, 'service_cost' => 50, 'material_price' => 140, 'service_price' => 80,
        ], $extra))->assertCreated()->json();
    }

    private function entry(string $kind, array $extra = [], int $line = 1)
    {
        return $this->postJson($this->base().'/entries', array_replace([
            'installation_budget_line_id' => $line, 'kind' => $kind, 'entry_date' => '2026-11-24', 'reference' => 'DOC-001',
        ], $extra));
    }

    public function test_report_separates_requests_actual_spending_office_stock_and_weighted_progress(): void
    {
        $this->line();
        $this->line(['name' => 'Testing service', 'unit' => 'Point', 'quantity' => 2, 'material_cost' => 0, 'service_cost' => 200, 'material_price' => 0, 'service_price' => 300]);
        $this->entry('request', ['category' => 'material', 'amount' => 600])->assertCreated();
        $this->entry('purchase', ['quantity' => 6, 'amount' => 550])->assertCreated();
        $this->entry('stock', ['quantity' => 4, 'amount' => 350])->assertCreated();
        $this->entry('expense', ['category' => 'service', 'amount' => 100])->assertCreated();
        $this->entry('delivery', ['quantity' => 8])->assertCreated();
        $this->entry('installation', ['quantity' => 5])->assertCreated();
        $this->entry('testing', ['quantity' => 2])->assertCreated();
        $r = $this->getJson($this->base())->assertOk()->json();
        foreach (['budget' => 1900, 'quotation' => 2800, 'planned_profit' => 900, 'requested' => 600,
            'cash_spent' => 650, 'stock_value' => 350, 'actual_cost' => 1000, 'remaining_budget' => 900,
            'remaining_after_requests' => 1300, 'delivery_progress' => 80, 'installation_progress' => 39.47,
            'testing_progress' => 15.79, 'cost_progress' => 55.26, 'billing_progress' => 41.84, 'billing_estimate' => 1171.52] as $key => $expected) {
            $this->assertEquals($expected, $r['summary'][$key], $key);
        }
        $this->assertCount(7, $r['entries']);
        $this->assertEquals(6, $r['lines'][0]['purchased_quantity']);
        $this->assertSame('Operator', $r['entries'][0]['user']['name']);
        $this->assertEquals(0, ProjectInvestment::first()->total_value, 'Register must not alter the sales invoice value.');
    }

    public function test_invalid_stage_quantities_roll_back_and_dependencies_prevent_voiding(): void
    {
        $this->line();
        $this->entry('delivery', ['quantity' => 1])->assertUnprocessable();
        $purchase = $this->entry('purchase', ['quantity' => 10, 'amount' => 1000])->assertCreated()->json();
        $delivery = $this->entry('delivery', ['quantity' => 10])->assertCreated()->json();
        $this->entry('installation', ['quantity' => 5])->assertCreated();
        $this->entry('installation', ['quantity' => 6])->assertUnprocessable();
        $this->entry('testing', ['quantity' => 6])->assertUnprocessable();
        $this->entry('testing', ['quantity' => 2])->assertCreated();
        foreach ([$purchase, $delivery] as $entry) $this->postJson($this->base().'/entries/'.$entry['id'].'/void', ['reason' => 'Incorrect record'])->assertUnprocessable();
        $this->assertDatabaseCount('installation_entries', 4);
        $this->assertSame(0, InstallationEntry::whereNotNull('voided_at')->count());
    }

    public function test_service_only_rows_and_custom_billing_weights_use_po_value(): void
    {
        $this->line(['name' => 'Labor', 'quantity' => 2, 'material_cost' => 0, 'service_cost' => 200, 'material_price' => 0, 'service_price' => 300]);
        $this->entry('installation', ['quantity' => 1])->assertCreated();
        $this->entry('testing', ['quantity' => 1])->assertCreated();
        ProjectInvestment::first()->update(['po_value' => 1000]);
        $this->putJson($this->base().'/weights', ['delivery' => 20, 'installation' => 60, 'testing' => 20])->assertOk();
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.billing_progress', 50)->assertJsonPath('summary.billing_estimate', 500);
        $this->putJson($this->base().'/weights', ['delivery' => 30, 'installation' => 80, 'testing' => 20])->assertUnprocessable();
        $this->putJson($this->base().'/weights', ['delivery' => 100, 'installation' => 0, 'testing' => 0])->assertUnprocessable();
    }

    public function test_void_preserves_audit_and_removes_financial_effect_and_locks_budget_basis(): void
    {
        $line = $this->line();
        $expense = $this->entry('expense', ['category' => 'service', 'amount' => 2000])->assertCreated()->json();
        $this->getJson($this->base())->assertJsonPath('summary.remaining_budget', -500);
        $this->postJson($this->base().'/entries/'.$expense['id'].'/void', ['reason' => 'Duplicate payment'])->assertOk();
        $this->getJson($this->base())->assertJsonPath('summary.actual_cost', 0)->assertJsonPath('entries.0.void_reason', 'Duplicate payment')->assertJsonPath('entries.0.voider.name', 'Operator');
        $this->putJson($this->base().'/lines/'.$line['id'], $line)->assertUnprocessable();
        $this->deleteJson($this->base().'/lines/'.$line['id'])->assertUnprocessable();
        $this->postJson($this->base().'/entries/'.$expense['id'].'/void', ['reason' => 'Again'])->assertUnprocessable();
    }

    public function test_pending_closed_viewer_and_other_project_records_are_guarded(): void
    {
        $this->line();
        ProjectInvestment::create(['project_code' => 'INSTALL-2', 'type' => 'installation', 'status' => 'active']);
        $other = $this->line(['name' => 'Other cable'], 2);
        $this->entry('request', ['category' => 'material', 'amount' => 100], $other['id'])->assertNotFound();
        ProjectInvestment::first()->update(['status' => 'pending']);
        $this->entry('purchase', ['quantity' => 1, 'amount' => 100])->assertUnprocessable();
        $this->entry('request', ['category' => 'material', 'amount' => 100])->assertCreated();
        ProjectInvestment::first()->update(['status' => 'completed']);
        $this->entry('request', ['category' => 'material', 'amount' => 100])->assertUnprocessable();
        $this->getJson($this->base())->assertOk();
        ProjectInvestment::first()->update(['type' => 'invest']);
        $this->getJson($this->base())->assertUnprocessable();
        ProjectInvestment::first()->update(['type' => 'design_build', 'status' => 'active']);
        $this->getJson($this->base())->assertOk();
        $viewer = User::first(); $viewer->update(['role' => 'viewer']); $this->actingAs($viewer, 'sanctum');
        $this->getJson($this->base())->assertOk();
        $this->entry('request', ['category' => 'service', 'amount' => 100])->assertForbidden();
    }

    public function test_import_is_atomic_and_refuses_duplicate_imports_or_incomplete_costs(): void
    {
        $row = ['name' => 'Rack 42U', 'unit' => 'Unit', 'quantity' => 1, 'material_cost' => 7280000, 'service_cost' => 500000, 'material_price' => 11375000, 'service_price' => 750000];
        $this->postJson($this->base().'/import-budget', ['lines' => [$row, array_replace($row, ['name' => 'Invalid quantity', 'quantity' => 0])]])->assertUnprocessable();
        $this->assertDatabaseCount('installation_budget_lines', 0);
        $this->postJson($this->base().'/import-budget', ['lines' => [$row]])->assertCreated()->assertJsonPath('count', 1);
        $this->getJson($this->base())->assertJsonPath('summary.budget', 7780000)->assertJsonPath('summary.quotation', 12125000);
        $this->postJson($this->base().'/import-budget', ['lines' => [$row]])->assertUnprocessable();
        $this->assertDatabaseCount('installation_budget_lines', 1);

        // Append mode allows completing missing RAB rows without overwriting existing rows
        $missingRow = ['name' => 'Splitter 1:4', 'unit' => 'pcs', 'quantity' => 2, 'material_cost' => 150000, 'service_cost' => 25000, 'material_price' => 212500, 'service_price' => 0];
        $this->postJson($this->base().'/import-budget', ['mode' => 'append', 'lines' => [$missingRow]])
            ->assertCreated()
            ->assertJsonPath('count', 1);
        $this->assertDatabaseCount('installation_budget_lines', 2);
    }

    public function test_fractional_volumes_and_zero_stock_value_are_supported(): void
    {
        $this->line(['quantity' => 1.125]);
        $this->entry('stock', ['quantity' => 1.125, 'amount' => 0])->assertCreated();
        $this->entry('delivery', ['quantity' => 1.125])->assertCreated();
        $this->entry('installation', ['quantity' => 1.125])->assertCreated();
        $this->entry('testing', ['quantity' => 1.125])->assertCreated();
        $this->getJson($this->base())->assertJsonPath('summary.testing_progress', 100)->assertJsonPath('summary.billing_progress', 100)->assertJsonPath('summary.cash_spent', 0);
    }

    public function test_zero_budget_breakdown_rows_do_not_double_count_costs_or_progress(): void
    {
        $this->line();
        $this->line(['name' => 'Cable indoor breakdown', 'quantity' => 2, 'material_cost' => 0, 'service_cost' => 0, 'material_price' => 0, 'service_price' => 0]);
        $this->entry('installation', ['quantity' => 2], 2)->assertCreated();
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.budget', 1500)->assertJsonPath('summary.quotation', 2200)->assertJsonPath('summary.installation_progress', 0);
    }

    private function receivedCable(int $installed = 0): void
    {
        DB::table('project_materials')->insert(['id' => 1, 'project_investment_id' => 1, 'name' => 'Cable', 'unit' => 'Meter',
            'quantity_planned' => 10, 'quantity_received' => 10, 'quantity_installed' => $installed]);
    }

    public function test_delivery_receipts_and_material_installation_update_progress_without_adding_costs(): void
    {
        $this->line(); $this->receivedCable(4);
        $r = $this->getJson($this->base())->assertOk();
        $r->assertJsonPath('summary.delivery_progress', 100)->assertJsonPath('summary.installation_progress', 40)
            ->assertJsonPath('summary.cost_progress', 80)->assertJsonPath('summary.billing_progress', 50)
            ->assertJsonPath('summary.billing_estimate', 1100)->assertJsonPath('summary.cash_spent', 0)
            ->assertJsonPath('lines.0.resolved_source.key', 'material-1')->assertJsonPath('lines.0.delivered_quantity', 10);
        $this->assertDatabaseCount('installation_entries', 0);
        $this->entry('delivery', ['quantity' => 10])->assertCreated();
        $this->entry('installation', ['quantity' => 3])->assertCreated();
        $this->getJson($this->base())->assertJsonPath('lines.0.delivered_quantity', 10)->assertJsonPath('lines.0.installed_quantity', 4)
            ->assertJsonPath('summary.installation_progress', 40)->assertJsonPath('summary.actual_cost', 0);
    }

    public function test_project_installation_summary_is_used_only_until_detailed_quantities_are_recorded(): void
    {
        $this->line(); $this->receivedCable();
        ProjectInvestment::first()->update(['installation_progress' => 45]);
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.delivery_progress', 100)
            ->assertJsonPath('summary.installation_progress', 45)->assertJsonPath('summary.installation_progress_source', 'project_summary')
            ->assertJsonPath('summary.billing_progress', 52.5)->assertJsonPath('lines.0.installed_quantity', 0);
        $this->entry('installation', ['quantity' => 1])->assertCreated();
        $this->getJson($this->base())->assertJsonPath('summary.installation_progress', 10)
            ->assertJsonPath('summary.installation_progress_source', 'item_quantities');
    }

    public function test_inventory_receipt_matches_unit_aliases_and_does_not_imply_installation_or_testing(): void
    {
        $this->line(['name' => 'Router', 'unit' => 'Unit', 'quantity' => 2]);
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('project_investment_items')->insert(['id' => 1, 'project_investment_id' => 1, 'product_id' => 1, 'quantity' => 2, 'stock_deducted' => 1]);
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.delivery_progress', 100)
            ->assertJsonPath('summary.installation_progress', 0)->assertJsonPath('summary.testing_progress', 0)
            ->assertJsonPath('lines.0.resolved_source.key', 'item-1');
    }

    public function test_ambiguous_budget_rows_require_explicit_sources_and_cannot_double_count_one_source(): void
    {
        $this->line(); $this->line(); $this->receivedCable();
        $this->getJson($this->base())->assertJsonPath('summary.delivery_progress', 0);
        $this->putJson($this->base().'/lines/1/progress-source', ['progress_source' => 'material-1'])->assertOk();
        $this->getJson($this->base())->assertJsonPath('summary.delivery_progress', 50)->assertJsonPath('lines.1.resolved_source', null);
        $this->putJson($this->base().'/lines/2/progress-source', ['progress_source' => 'material-1'])->assertUnprocessable();
        DB::table('project_materials')->insert(['id' => 2, 'project_investment_id' => 2, 'name' => 'Cable', 'unit' => 'Meter', 'quantity_received' => 10]);
        $this->putJson($this->base().'/lines/2/progress-source', ['progress_source' => 'material-2'])->assertUnprocessable();
        $this->putJson($this->base().'/lines/1/progress-source', ['progress_source' => 'manual'])->assertOk();
        $this->getJson($this->base())->assertJsonPath('lines.0.resolved_source', null);
        $this->assertEquals(2, DB::table('project_progress_logs')->where('field_name', 'installation_progress_source')->count());
    }

    public function test_import_entries_saves_multiple_activities_atomically_and_rolls_back_invalid_stages(): void
    {
        $cable = $this->line(['name' => 'UTP Cable', 'unit' => 'Meter', 'quantity' => 10, 'material_cost' => 100, 'service_cost' => 50, 'material_price' => 150, 'service_price' => 80]);
        $service = $this->line(['name' => 'Commissioning Service', 'unit' => 'Lot', 'quantity' => 1, 'material_cost' => 0, 'service_cost' => 500, 'material_price' => 0, 'service_price' => 800]);

        // Exceeding installed > delivered rolls back the entire batch atomically
        $this->postJson($this->base().'/import-entries', [
            'entries' => [
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'purchase', 'category' => 'material', 'entry_date' => '2026-11-28', 'quantity' => 5, 'amount' => 500, 'reference' => 'PO-001', 'notes' => null],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'delivery', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 5, 'amount' => null, 'reference' => 'SJ-001', 'notes' => null],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'installation', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 8, 'amount' => null, 'reference' => null, 'notes' => null],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertDatabaseCount('installation_entries', 0);

        // Valid multi-row import (even if testing/installation rows appear before purchase/delivery in Excel)
        $this->postJson($this->base().'/import-entries', [
            'entries' => [
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'request', 'category' => 'material', 'entry_date' => '2026-11-28', 'quantity' => null, 'amount' => 1000, 'reference' => 'REQ-001', 'notes' => 'Initial request'],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'testing', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 4, 'amount' => null, 'reference' => 'BAST-001', 'notes' => null],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'installation', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 6, 'amount' => null, 'reference' => null, 'notes' => null],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'delivery', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 8, 'amount' => null, 'reference' => 'SJ-001', 'notes' => null],
                ['installation_budget_line_id' => $cable['id'], 'kind' => 'purchase', 'category' => 'material', 'entry_date' => '2026-11-28', 'quantity' => 10, 'amount' => 950, 'reference' => 'PO-001', 'notes' => null],
                ['installation_budget_line_id' => $service['id'], 'kind' => 'installation', 'category' => null, 'entry_date' => '2026-11-28', 'quantity' => 1, 'amount' => null, 'reference' => null, 'notes' => 'Service completed'],
                ['installation_budget_line_id' => $service['id'], 'kind' => 'expense', 'category' => 'service', 'entry_date' => '2026-11-28', 'quantity' => null, 'amount' => 500, 'reference' => 'EXP-001', 'notes' => 'Technician fee'],
            ],
        ])->assertCreated()->assertJsonPath('count', 7);

        $this->assertDatabaseCount('installation_entries', 7);
        $report = $this->getJson($this->base())->assertOk()->json();
        $this->assertEquals(1000, $report['summary']['requested']);
        $this->assertEquals(1450, $report['summary']['cash_spent']);
        $this->assertEquals(8, $report['lines'][0]['delivered_quantity']);
        $this->assertEquals(6, $report['lines'][0]['installed_quantity']);
        $this->assertEquals(4, $report['lines'][0]['tested_quantity']);
        $this->assertEquals(1, $report['lines'][1]['installed_quantity']);
    }

    public function test_entry_supports_jpg_png_pdf_receipt_uploads_and_authenticated_download(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $line = $this->line(['name' => 'Rack 42 u', 'unit' => 'Unit', 'quantity' => 2, 'material_cost' => 7280000, 'service_cost' => 500000, 'material_price' => 11375000, 'service_price' => 750000]);

        // Reject unsupported file format (.txt)
        $badFile = \Illuminate\Http\UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->post($this->base().'/entries', [
            'installation_budget_line_id' => $line['id'],
            'kind' => 'purchase',
            'entry_date' => '2026-11-28',
            'quantity' => 1,
            'amount' => 7280000,
            'attachments' => [$badFile],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // Upload PDF nota without manual reference -> auto-fills reference with filename & stores file privately
        $pdfNota = \Illuminate\Http\UploadedFile::fake()->create('nota-rack-42u.pdf', 120, 'application/pdf');
        $jpgNota = \Illuminate\Http\UploadedFile::fake()->image('foto-barang.jpg');
        $entry = $this->post($this->base().'/entries', [
            'installation_budget_line_id' => $line['id'],
            'kind' => 'purchase',
            'entry_date' => '2026-11-28',
            'quantity' => 1,
            'amount' => 7280000,
            'attachments' => [$pdfNota, $jpgNota],
        ], ['Accept' => 'application/json'])->assertCreated()->json();

        $this->assertSame('nota-rack-42u.pdf', $entry['reference']);
        $this->assertCount(2, $entry['files']);
        $this->assertArrayNotHasKey('path', $entry['files'][0]);

        // Download / view uploaded PDF
        $fileId = $entry['files'][0]['id'];
        $this->get($this->base().'/entries/'.$entry['id'].'/attachments/'.$fileId)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="nota-rack-42u.pdf"');

        // Attach an additional PNG file to an existing entry
        $pngNota = \Illuminate\Http\UploadedFile::fake()->image('bukti-transfer.png');
        $updated = $this->post($this->base().'/entries/'.$entry['id'].'/attachments', [
            'attachments' => [$pngNota],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertCount(3, $updated['files']);
    }
}
