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
        foreach ([
            '2026_02_12_000005_create_payments_table.php',
            '2026_04_15_000001_create_bank_accounts_table.php',
            '2026_04_15_000002_add_bank_account_to_payments.php',
            '2026_05_07_000002_add_tax_to_payments.php',
            '2026_10_20_000001_create_expenses_tables.php',
            '2026_12_02_000001_add_payment_destination_to_expenses.php',
            '2026_12_07_000001_link_project_funding_requests_to_expenses.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::create('delivery_fulfillments', function (Blueprint $table) {
            $table->id(); $table->string('request_key'); $table->string('status');
        });
        foreach ([new \App\Models\Purchase, new \App\Models\PurchaseItem, new \App\Models\Sale, new \App\Models\Warehouse] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_unique([...$model->getFillable(), ...($model instanceof \App\Models\Sale ? ['deleted_at'] : [])]) as $column) {
                    if (in_array($column, ['installation_entry_id', 'unit'], true)
                        || ($model instanceof \App\Models\Purchase && $column === 'project_investment_id')) continue;
                    if ($column === 'quantity') $table->integer($column)->nullable();
                    else $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
        (require database_path('migrations/2026_12_08_000001_link_project_purchase_requests.php'))->up();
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

    public function test_selected_project_expenses_can_be_routed_to_pr_without_double_counting_or_payment(): void
    {
        $this->line();
        $data = $this->entry('request', ['category' => 'material', 'quantity' => 2.5, 'amount' => 100])->assertCreated()->json();
        $entry = InstallationEntry::findOrFail($data['id']);
        $expense = $entry->expense;
        $this->postJson('/api/expenses/request-purchase', ['expense_ids' => [$expense->id]])->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('purchases.0.project_investment_id', 1);
        $this->assertSame('cancelled', $expense->fresh()->status);
        $this->assertSame('cancelled', $expense->payment->fresh()->status);
        $this->assertSame('purchase', $entry->fresh()->funding_route);
        $this->assertNull($entry->fresh()->voided_at);
        $this->assertSame('request', $entry->purchase->transaction_type);
        $this->assertSame(2.5, $entry->purchase->items->first()->quantity);
        $this->assertDatabaseCount('payments', 1);
        $this->getJson('/api/project-investments/1/financial-history')->assertOk()->assertJsonCount(2, 'rows')
            ->assertJsonPath('summary.spent', 0)->assertJsonPath('summary.pending', 100);
        $this->postJson('/api/expenses/request-purchase', ['expense_ids' => [$expense->id]])->assertUnprocessable();
        $this->assertDatabaseCount('purchases', 1);
    }

    public function test_routing_selected_expenses_to_pr_rolls_back_all_rows_if_one_is_paid_or_quantity_is_missing(): void
    {
        $this->line();
        $a = $this->entry('request', ['category' => 'material', 'quantity' => 2, 'amount' => 100])->assertCreated()->json();
        $b = $this->entry('request', ['category' => 'service', 'amount' => 50])->assertCreated()->json();
        $expenseA = InstallationEntry::findOrFail($a['id'])->expense;
        $expenseB = InstallationEntry::findOrFail($b['id'])->expense;
        $this->postJson('/api/expenses/request-purchase', ['expense_ids' => [$expenseA->id, $expenseB->id]])->assertUnprocessable();
        $this->assertSame('unpaid', $expenseA->fresh()->status);
        $this->assertSame('expense', InstallationEntry::findOrFail($a['id'])->funding_route);
        $this->assertDatabaseCount('purchases', 0);
        $expenseB->update(['status' => 'paid']);
        $this->postJson('/api/expenses/request-purchase', ['expense_ids' => [$expenseA->id, $expenseB->id]])->assertUnprocessable();
        $this->assertSame('unpaid', $expenseA->fresh()->status);
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_purchase_request_route_preserves_fractional_quantity_and_creates_no_expense_or_payment_until_ordered(): void
    {
        $this->line(['unit' => 'Meter']);
        $entry = $this->entry('request', ['funding_route' => 'purchase', 'category' => 'material',
            'quantity' => 2.5, 'amount' => 600.25])->assertCreated()->json();
        $purchase = \App\Models\Purchase::where('installation_entry_id', $entry['id'])->firstOrFail();
        $this->assertSame('request', $purchase->transaction_type);
        $this->assertSame(2.5, $purchase->items->first()->quantity);
        $this->assertSame('Meter', $purchase->items->first()->unit);
        $this->assertSame('600.25', $purchase->total_amount);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->artisan('projects:sync-request-expenses')->assertSuccessful();
        $this->assertDatabaseCount('purchases', 1);
        $this->postJson('/api/payments', ['payable_type' => 'purchase', 'payable_id' => $purchase->id,
            'payment_type' => 'full', 'amount' => 600.25, 'status' => 'paid'])->assertUnprocessable();
        $this->postJson('/api/purchases/'.$purchase->id.'/convert-request', ['supplier_name' => 'Supplier Cable'])
            ->assertOk()->assertJsonPath('transaction_type', 'order')->assertJsonPath('payments.0.status', 'unpaid');
        $this->postJson('/api/purchases/'.$purchase->id.'/convert-request', ['supplier_name' => 'Duplicate'])->assertUnprocessable();
        $this->deleteJson('/api/purchases/'.$purchase->id)->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $payment = $purchase->payments()->firstOrFail();
        $this->putJson('/api/payments/'.$payment->id, ['status' => 'paid'])->assertOk();
        $this->getJson('/api/project-investments/1/financial-history')->assertOk()
            ->assertJsonPath('summary.spent', 600.25)->assertJsonPath('summary.pending', 0)
            ->assertJsonPath('rows.0.items.0.quantity', 2.5);
        $this->postJson($this->base().'/entries/'.$entry['id'].'/void', ['reason' => 'Already paid'])->assertUnprocessable();
    }

    public function test_invoice_history_combines_receipts_expenses_and_purchase_payments_without_double_counting_tax(): void
    {
        $this->line();
        $expenseEntry = $this->entry('request', ['category' => 'service', 'amount' => 200, 'quantity' => 1])->assertCreated()->json();
        $pr = $this->entry('request', ['funding_route' => 'purchase', 'category' => 'material', 'quantity' => 2, 'amount' => 50])->assertCreated()->json();
        $this->getJson('/api/project-investments/1/financial-history')->assertOk()->assertJsonCount(2, 'rows')
            ->assertJsonPath('summary.spent', 0)->assertJsonPath('summary.pending', 250);
        $expense = \App\Models\Expense::where('installation_entry_id', $expenseEntry['id'])->firstOrFail();
        $bank = \App\Models\BankAccount::create(['bank_name' => 'Project Bank', 'account_name' => 'Company',
            'account_number' => 'LEDGER-1', 'currency' => 'IDR', 'initial_balance' => 1000, 'is_active' => true]);
        $this->postJson('/api/expenses/'.$expense->id.'/pay', ['bank_account_id' => $bank->id,
            'payment_date' => '2026-12-08', 'method' => 'cash', 'recipient_name' => 'Project Employee'])->assertOk();
        $purchase = \App\Models\Purchase::where('installation_entry_id', $pr['id'])->firstOrFail();
        $this->postJson('/api/purchases/'.$purchase->id.'/convert-request', ['supplier_name' => 'Vendor'])->assertOk();
        $purchase->payments()->first()->update(['payment_type' => 'dp', 'amount' => 25, 'tax_rate' => 11, 'tax_amount' => 2.75, 'status' => 'paid']);
        app(\App\Services\PaymentBalanceService::class)->reconcile($purchase->payments()->first());
        $sale = \App\Models\Sale::create(['project_investment_id' => 1, 'invoice_number' => 'INV-PROJECT-HISTORY',
            'customer_name' => 'Client', 'total_amount' => 900, 'grand_total' => 1000]);
        $sale->payments()->create(['amount' => 300, 'tax_amount' => 33, 'payment_type' => 'dp', 'status' => 'paid']);
        $expense->payment->update(['tax_amount' => 20]);
        $this->getJson('/api/project-investments/1/financial-history')->assertOk()->assertJsonCount(4, 'rows')
            ->assertJsonPath('invoice_number', 'INV-PROJECT-HISTORY')->assertJsonPath('invoice_total', 1000)
            ->assertJsonPath('summary.received', 300)->assertJsonPath('summary.spent', 227.75)
            ->assertJsonPath('summary.pending', 27.75)->assertJsonPath('summary.net', 72.25);
    }

    public function test_purchase_request_import_is_atomic_and_voiding_keeps_its_document_without_paying_it(): void
    {
        $this->line();
        $row = ['installation_budget_line_id' => 1, 'kind' => 'request', 'funding_route' => 'purchase',
            'category' => 'material', 'entry_date' => '2026-12-08', 'quantity' => 2, 'amount' => 100];
        $this->postJson($this->base().'/import-entries', ['entries' => [$row, array_replace($row, ['quantity' => null])]])->assertUnprocessable();
        $this->assertDatabaseCount('purchases', 0);
        $this->postJson($this->base().'/import-entries', ['entries' => [$row]])->assertCreated();
        $entry = InstallationEntry::firstOrFail();
        $purchase = $entry->purchase;
        $this->postJson($this->base().'/entries/'.$entry->id.'/void', ['reason' => 'Not needed'])->assertOk();
        $this->assertSame('cancelled', $purchase->fresh()->status);
        $this->postJson('/api/purchases/'.$purchase->id.'/convert-request', ['supplier_name' => 'Vendor'])->assertUnprocessable();
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_funding_request_creates_one_unpaid_expense_and_payment_without_recording_actual_cost(): void
    {
        $this->line();
        $entry = $this->entry('request', ['category' => 'material', 'amount' => 600.25])->assertCreated()->json();
        $expense = \App\Models\Expense::where('installation_entry_id', $entry['id'])->firstOrFail();
        $this->assertSame('unpaid', $expense->status);
        $this->assertSame('600.25', $expense->total_amount);
        $this->assertSame('unpaid', $expense->payment->status);
        $this->assertSame('600.25', $expense->payment->amount);
        $this->assertSame('Pengajuan Material Proyek', $expense->items->first()->category->name);
        $this->getJson('/api/expenses?search=INSTALL-1')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.installation_entry.project_investment_id', 1);
        $this->getJson($this->base())->assertOk()->assertJsonPath('summary.actual_cost', 0);

        app(\App\Services\ProjectFundingExpenseService::class)->createForRequest(InstallationEntry::findOrFail($entry['id']));
        $this->artisan('projects:sync-request-expenses')->assertSuccessful();
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->deleteJson('/api/expenses/'.$expense->id)->assertUnprocessable();
        $this->postJson('/api/expenses/'.$expense->id.'/cancel')->assertUnprocessable();
        $this->putJson('/api/expenses/'.$expense->id, ['expense_date' => '2026-12-07', 'status' => 'unpaid',
            'items' => [['expense_category_id' => $expense->items->first()->expense_category_id,
                'amount' => 999, 'tax_rate' => 0]]])->assertUnprocessable();
        $this->assertSame('600.25', $expense->fresh()->total_amount);

        $this->postJson($this->base().'/entries/'.$entry['id'].'/void', ['reason' => 'Pengajuan keliru'])->assertOk();
        $this->assertSame('cancelled', $expense->fresh()->status);
        $this->assertSame('cancelled', $expense->payment->fresh()->status);
    }

    public function test_funding_import_and_expenses_roll_back_together_on_invalid_progress(): void
    {
        $line = $this->line();
        $request = ['installation_budget_line_id' => $line['id'], 'kind' => 'request', 'category' => 'service',
            'entry_date' => '2026-12-07', 'amount' => 50];
        $this->postJson($this->base().'/import-entries', ['entries' => [$request,
            ['installation_budget_line_id' => $line['id'], 'kind' => 'installation', 'entry_date' => '2026-12-07', 'quantity' => 11],
        ]])->assertUnprocessable();
        $this->assertDatabaseCount('installation_entries', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('payments', 0);

        $this->postJson($this->base().'/import-entries', ['entries' => [$request, array_replace($request, ['amount' => 75])]])->assertCreated();
        $this->assertDatabaseCount('expenses', 2);
        $this->assertEquals(125, \App\Models\Expense::sum('total_amount'));
        $this->assertEquals(125, \App\Models\Payment::where('status', 'unpaid')->sum('amount'));
        $this->assertSame('Pengajuan Jasa Proyek', \App\Models\Expense::first()->items->first()->category->name);
    }

    public function test_funding_expense_is_payable_through_expenses_and_paid_request_cannot_be_voided(): void
    {
        $this->line();
        $entry = $this->entry('request', ['category' => 'service', 'amount' => 200])->assertCreated()->json();
        $expense = \App\Models\Expense::where('installation_entry_id', $entry['id'])->firstOrFail();
        $bank = \App\Models\BankAccount::create(['bank_name' => 'Test Bank', 'account_name' => 'Company',
            'account_number' => 'PROJECT-1', 'initial_balance' => 1000, 'currency' => 'IDR', 'is_active' => true]);
        $this->assertEquals(1000, $bank->current_balance);
        $this->postJson('/api/expenses/'.$expense->id.'/pay', ['bank_account_id' => $bank->id,
            'payment_date' => '2026-12-07', 'method' => 'cash', 'recipient_name' => 'Site Operator'])->assertOk()->assertJsonPath('status', 'paid');
        $this->assertEquals(800, $bank->fresh()->current_balance);
        $this->postJson($this->base().'/entries/'.$entry['id'].'/void', ['reason' => 'Sudah dibayar'])->assertUnprocessable();
        $this->assertNull(InstallationEntry::findOrFail($entry['id'])->voided_at);
        $this->assertSame('paid', $expense->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_backfill_creates_expenses_for_existing_active_requests_only_and_is_repeatable(): void
    {
        $this->line();
        $attributes = ['project_investment_id' => 1, 'installation_budget_line_id' => 1,
            'kind' => 'request', 'category' => 'material', 'entry_date' => '2026-12-07', 'amount' => 100];
        InstallationEntry::create($attributes);
        InstallationEntry::create(array_replace($attributes, ['voided_at' => now()]));
        InstallationEntry::create(array_replace($attributes, ['kind' => 'expense']));
        $this->artisan('projects:sync-request-expenses')->assertSuccessful();
        $this->artisan('projects:sync-request-expenses')->assertSuccessful();
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_project_expense_uses_pic_as_recipient_and_exposes_requested_item_quantity_and_unit(): void
    {
        ProjectInvestment::findOrFail(1)->update(['pic_name' => 'Budi Teknisi']);
        $this->line(['unit' => 'Meter']);
        $entry = $this->entry('request', ['category' => 'material', 'amount' => 600.25, 'quantity' => 2.5])->assertCreated()->json();
        $expense = \App\Models\Expense::where('installation_entry_id', $entry['id'])->firstOrFail();
        $this->getJson('/api/expenses/'.$expense->id)->assertOk()
            ->assertJsonPath('vendor_name', 'Budi Teknisi')
            ->assertJsonPath('items.0.description', 'Cable')
            ->assertJsonPath('installation_entry.quantity', '2.500')
            ->assertJsonPath('installation_entry.line.unit', 'Meter');
        $this->getJson('/api/expenses')->assertOk()->assertJsonPath('data.0.vendor_name', 'Budi Teknisi');

        $expense->update(['vendor_name' => 'Installation test']);
        $this->artisan('projects:sync-request-expenses', ['--refresh-recipients' => true])->assertSuccessful();
        $this->assertSame('Budi Teknisi', $expense->fresh()->vendor_name);
        $this->putJson('/api/expenses/'.$expense->id.'/recipient', ['recipient_name' => 'Andi Pelaksana'])->assertOk()
            ->assertJsonPath('vendor_name', 'Andi Pelaksana')->assertJsonPath('status', 'unpaid');
        $this->artisan('projects:sync-request-expenses', ['--refresh-recipients' => true])->assertSuccessful();
        $this->assertSame('Andi Pelaksana', $expense->fresh()->vendor_name);
        $this->assertSame('600.25', $expense->payment->amount);
        $this->assertSame('unpaid', $expense->payment->status);
    }

    public function test_project_without_pic_requires_a_person_before_payment_and_allows_recipient_correction(): void
    {
        $this->line();
        $entry = $this->entry('request', ['category' => 'service', 'amount' => 200])->assertCreated()->json();
        $expense = \App\Models\Expense::where('installation_entry_id', $entry['id'])->firstOrFail();
        $this->assertNull($expense->vendor_name);
        $bank = \App\Models\BankAccount::create(['bank_name' => 'Test Bank', 'account_name' => 'Company',
            'account_number' => 'RECIPIENT-1', 'initial_balance' => 1000, 'currency' => 'IDR', 'is_active' => true]);
        $data = ['bank_account_id' => $bank->id, 'payment_date' => '2026-12-07', 'method' => 'cash'];
        $this->postJson('/api/expenses/'.$expense->id.'/pay', $data)->assertUnprocessable();
        $this->postJson('/api/expenses/pay-selected', $data + ['expense_ids' => [$expense->id], 'expected_total' => 200])->assertUnprocessable();
        $this->assertEquals(1000, $bank->fresh()->current_balance);
        $this->postJson('/api/expenses/pay-selected', $data + ['expense_ids' => [$expense->id], 'expected_total' => 200,
            'recipient_name' => 'Rina PIC'])->assertOk();
        $this->assertSame('Rina PIC', $expense->fresh()->vendor_name);
        $this->assertSame('paid', $expense->fresh()->status);
        $this->putJson('/api/expenses/'.$expense->id.'/recipient', ['recipient_name' => 'Someone else'])->assertUnprocessable();
        $this->assertSame('Rina PIC', $expense->fresh()->vendor_name);
        $this->assertEquals(800, $bank->fresh()->current_balance);
    }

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
