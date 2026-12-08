<?php

namespace Tests\Feature;

use App\Models\{Customer, CurrentStock, Delivery, DeliveryItem, DeliveryFulfillment, Lending, Payment, Product, ProjectContract, ProjectInvestment,
    ProjectInvestmentItem, ProjectItemChange, ProjectMaterial, ProjectProgressLog, ProjectTask, RMA, RMAShipment, Sale, SaleItem, SalesPerson, StockTransaction, StockTransfer, TaxRate, User, Warehouse, Warranty, Invoice};
use App\Services\{ProjectSaleStockService, ProjectStockTransferService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class ProjectCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['projects@example.test']]);
        DB::purge('sqlite');
        foreach ([User::class, Customer::class, SalesPerson::class, Warehouse::class, Product::class, CurrentStock::class,
            ProjectInvestment::class, ProjectInvestmentItem::class, Sale::class, SaleItem::class, Invoice::class, Payment::class, Delivery::class,
            DeliveryItem::class, DeliveryFulfillment::class, StockTransfer::class, StockTransaction::class, ProjectItemChange::class,
            ProjectProgressLog::class, ProjectMaterial::class, ProjectTask::class, ProjectContract::class, Lending::class, RMA::class, RMAShipment::class, TaxRate::class, Warranty::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                $columns = $model instanceof ProjectItemChange
                    ? ['project_investment_id', 'project_investment_item_id', 'type', 'quantity', 'user_id', 'notes', 'old_serial_numbers', 'new_serial_numbers', 'details']
                    : ($model instanceof DeliveryFulfillment ? ['request_key', 'status', 'courier', 'tracking_number', 'destination', 'notes', 'attachments', 'shipped_at', 'delivered_at'] : $model->getFillable());
                foreach (array_unique([...$columns, 'deleted_at']) as $column) {
                    if (!in_array($column, ['id', 'created_at', 'updated_at'], true)) $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
        $this->actingAs(User::create(['name' => 'Project operator', 'email' => 'projects@example.test', 'role' => 'superadmin']), 'sanctum');
        Warehouse::create(['name' => 'Main', 'code' => 'WH-MAIN', 'is_default' => true, 'is_active' => true]);
        Customer::create(['name' => 'Existing client', 'customer_code' => 'C-1', 'phone' => '08123456789',
            'email' => 'client@example.test', 'address' => 'Customer office', 'is_active' => true]);
        SalesPerson::create(['name' => 'Sales One', 'active' => true]);
        Product::create(['title' => 'Router', 'sku' => 'RTR-01', 'price' => 250, 'stock' => 10, 'is_asset' => false]);
    }

    private function payload(string $type = 'installation'): array
    {
        return ['type' => $type, 'project_name' => 'Test '.$type, 'customer_id' => 1, 'sales_person_id' => 1,
            'project_location' => 'Project site', 'start_date' => '2026-11-12',
            'service_name' => 'Network maintenance', 'service_fee' => 1250,
            'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 300]]];
    }

    public function test_installation_creates_sale_and_delivery_without_warehouse_or_stock_deduction(): void
    {
        $data = $this->payload();
        $data['client_name'] = 'Forged contact';
        $this->postJson('/api/project-investments', $data)->assertCreated()->assertJsonPath('client_name', 'Existing client')
            ->assertJsonPath('client_contact', '08123456789')->assertJsonPath('sales_person_id', 1);
        $this->assertDatabaseCount('warehouses', 1);
        $sale = Sale::first();
        $this->assertSame('600.00', $sale->grand_total);
        $this->assertSame('goods', $sale->sale_kind);
        $this->assertSame('Project site', $sale->delivery->destination);
        $this->assertEquals(10, Product::first()->stock);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_manual_items_create_materials_and_invoice_lines_without_inventory_products(): void
    {
        $data = $this->payload();
        $data['items'][] = ['manual_item' => ['name' => 'FO 24 Core', 'unit' => 'Meter'], 'quantity' => 600, 'unit_price' => 2400];
        $response = $this->postJson('/api/project-investments', $data)->assertCreated();
        $response->assertJsonCount(1, 'items')->assertJsonCount(1, 'materials')->assertJsonCount(2, 'item_register')
            ->assertJsonPath('item_register.1.description', 'FO 24 Core')->assertJsonPath('item_register.1.unit', 'Meter')
            ->assertJsonPath('item_register.1.source_type', 'material');
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertEquals(1440600, ProjectInvestment::first()->total_value);
        $sale = Sale::first();
        $this->assertEquals(1440600, $sale->grand_total);
        $this->assertEquals($sale->grand_total, $sale->items->sum('subtotal'));
        $manual = $sale->items->firstWhere('product_id', null);
        $this->assertSame('FO 24 Core', $manual->description);
        $this->assertSame('Meter', $manual->unit);
        $this->assertEquals(1440000, $manual->subtotal);

        $project = ProjectInvestment::first(); $project->update(['status' => 'approved']);
        DB::transaction(fn () => app(ProjectSaleStockService::class)->transition($sale, 'shipped', 1));
        $this->assertEquals(8, Product::first()->stock);
        $this->assertDatabaseCount('stock_transactions', 1);
        DB::transaction(fn () => app(ProjectSaleStockService::class)->transition($sale->fresh(), 'cancelled'));
        $this->assertEquals(10, Product::first()->stock);
        $requests = $this->getJson('/api/delivery-requests')->assertOk()->json('data');
        $goods = collect($requests)->firstWhere('id', 'sale-'.$sale->id);
        $this->assertCount(1, $goods['items']);
        $this->assertSame('Router', $goods['items'][0]['product']);
        $this->assertNotNull(collect($requests)->firstWhere('id', 'material-'.ProjectMaterial::first()->id));
    }

    public function test_identically_named_material_and_service_have_distinct_sale_item_types(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        foreach ([false, true] as $service) {
            $this->postJson('/api/project-investments/1/materials', ['name' => 'Rack 42U', 'unit' => 'Unit',
                'quantity_planned' => 1, 'unit_price' => $service ? 750000 : 11375000, 'is_service' => $service])->assertCreated();
        }
        $before = Sale::first()->grand_total;
        foreach (['/api/sales/1', '/api/sales'] as $url) {
            $response = $this->getJson($url)->assertOk()->json();
            $sale = $url === '/api/sales' ? $response['data'][0] : $response;
            $rack = collect($sale['items'])->where('description', 'Rack 42U')->values();
            $this->assertSame(['goods', 'service'], $rack->pluck('item_type')->all());
            $this->assertSame([1, 1], $rack->pluck('quantity')->all());
            $this->assertEquals($before, $sale['grand_total']);
        }
        $this->assertDatabaseCount('sale_items', 3);
    }

    public function test_materials_added_later_appear_in_items_and_updates_are_not_double_counted(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        $response = $this->postJson('/api/project-investments/1/materials', ['name' => 'Rack 42U', 'unit' => 'Unit', 'quantity_planned' => 1, 'unit_price' => 1200000])->assertCreated();
        $project = ProjectInvestment::with(['items.product', 'materials'])->first();
        $this->assertCount(2, $project->item_register);
        $this->assertSame('Rack 42U', $project->item_register[1]['description']);
        $this->assertEquals(1200600, $project->total_value);
        $this->assertEquals(1200600, Sale::first()->grand_total);
        $this->assertEquals(1200600, Payment::first()->amount);
        $this->assertDatabaseCount('project_investment_items', 1);
        $this->assertDatabaseCount('products', 1);
        $id = $response->json('id');
        $this->putJson('/api/project-materials/'.$id, ['unit_price' => 1300000])->assertOk();
        $project = $project->fresh(['items.product', 'materials']);
        $this->assertEquals(1300000, $project->item_register[1]['unit_price']);
        $this->assertEquals(1300600, $project->total_value);
        $this->assertEquals(1300600, Sale::first()->grand_total);
        $this->assertEquals(1300600, Payment::first()->amount);
        $this->deleteJson('/api/project-materials/'.$id)->assertOk();
        $project = $project->fresh(['items.product', 'materials']);
        $this->assertCount(1, $project->item_register);
        $this->assertEquals(600, $project->total_value);
        $this->assertEquals(600, Sale::first()->grand_total);
        $this->assertEquals(600, Payment::first()->amount);
    }

    public function test_manual_only_project_has_material_delivery_and_rejects_ambiguous_sources(): void
    {
        $data = $this->payload();
        $data['items'] = [['manual_item' => ['name' => 'ODP', 'unit' => 'Unit'], 'quantity' => 10, 'unit_price' => 500000]];
        $this->postJson('/api/project-investments', $data)->assertCreated()->assertJsonCount(1, 'item_register')->assertJsonCount(0, 'items');
        $this->assertDatabaseCount('deliveries', 0);
        $this->assertDatabaseCount('products', 1);
        ProjectInvestment::first()->update(['status' => 'approved']);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', 'material-1');
        $data['items'][0]['product_id'] = 1;
        $this->postJson('/api/project-investments', $data)->assertUnprocessable();
        unset($data['items'][0]['product_id']); $data['items'][0]['manual_item']['name'] = '';
        $this->postJson('/api/project-investments', $data)->assertUnprocessable();
        $this->assertDatabaseCount('project_investments', 1);
    }

    public function test_existing_material_sale_drift_is_repaired_once_without_duplicate_rows(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        $material = ProjectMaterial::create(['project_investment_id' => 1, 'name' => 'Legacy cable', 'unit' => 'Meter',
            'quantity_planned' => 2, 'unit_price' => 150, 'total_price' => 300, 'status' => 'pending']);
        ProjectInvestment::first()->calculateTotalValue();
        SaleItem::create(['sale_id' => 1, 'product_id' => null, 'description' => $material->name,
            'unit' => 'Meter', 'quantity' => 2, 'unit_price' => 150, 'subtotal' => 300]);
        $service = app(\App\Services\ProjectSaleSyncService::class);
        $service->sync(1);
        $service->sync(1);
        $this->assertEquals(900, Sale::first()->grand_total);
        $this->assertEquals(900, Payment::first()->amount);
        $this->assertDatabaseCount('sale_items', 2);
        $this->assertDatabaseCount('payments', 1);
        $this->assertEquals($material->id, SaleItem::whereNull('product_id')->first()->project_material_id);
        $log = ProjectProgressLog::where('field_name', 'sale_synchronized')->first();
        $this->assertEquals(1, $log->updated_by);
        $this->assertSame('project_reconciliation_command', $log->details['trigger']);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertEquals(10, Product::first()->stock);
    }

    public function test_material_increase_preserves_paid_records_and_reduction_below_paid_rolls_back(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        $paid = Payment::first(); $paid->update(['status' => 'paid']);
        $response = $this->postJson('/api/project-investments/1/materials', [
            'name' => 'Extra material', 'unit' => 'Unit', 'quantity_planned' => 1, 'unit_price' => 200,
        ])->assertCreated();
        $id = $response->json('id');
        $this->assertEquals(600, $paid->fresh()->amount);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertEquals(200, Payment::where('status', 'unpaid')->first()->amount);
        Payment::where('status', 'unpaid')->first()->update(['status' => 'paid']);
        $this->putJson('/api/project-materials/'.$id, ['unit_price' => 100])->assertUnprocessable();
        $this->deleteJson('/api/project-materials/'.$id)->assertUnprocessable();
        $this->assertEquals(200, ProjectMaterial::find($id)->unit_price);
        $this->assertEquals(800, ProjectInvestment::first()->total_value);
        $this->assertEquals(800, Sale::first()->grand_total);
        $this->assertEquals(800, Payment::where('status', 'paid')->sum('amount'));
        $this->assertDatabaseCount('sale_items', 2);
    }

    public function test_material_sync_preserves_invoice_tax_discount_and_distributes_unpaid_balance(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        Payment::first()->update(['status' => 'paid', 'amount' => 200]);
        foreach ([100, 100] as $amount) Payment::create(['payable_type' => Sale::class, 'payable_id' => 1,
            'payment_type' => 'termin', 'amount' => $amount, 'status' => 'unpaid', 'user_id' => 1]);
        Invoice::create(['sale_id' => 1, 'invoice_number' => 'INVOICE-TAX', 'invoice_date' => '2026-11-24',
            'subtotal' => 600, 'discount_amount' => 100, 'tax_type' => 'ppn', 'tax_rate' => 11, 'tax_amount' => 55, 'total' => 555, 'status' => 'sent']);
        $this->postJson('/api/project-investments/1/materials', ['name' => 'New cable', 'unit' => 'Meter', 'quantity_planned' => 5, 'unit_price' => 100])->assertCreated();
        $this->assertEquals(1100, ProjectInvestment::first()->total_value);
        $this->assertEquals(1110, Sale::first()->grand_total);
        $this->assertEquals(1110, Invoice::first()->total);
        $this->assertEquals(100, Invoice::first()->discount_amount);
        $this->assertEquals(110, Invoice::first()->tax_amount);
        $this->assertEquals(200, Payment::where('status', 'paid')->first()->amount);
        $this->assertEquals([455, 455], Payment::where('status', 'unpaid')->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all());
    }

    public function test_inventory_item_price_can_be_changed_from_the_project_and_syncs_the_sale(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        ProjectInvestment::first()->update(['status' => 'active']);
        $this->putJson('/api/project-investments/1/items/1/valuation', ['unit_price' => 1750000, 'notes' => 'Harga sesuai kesepakatan'])
            ->assertOk()->assertJsonPath('unit_price', '1750000.00')->assertJsonPath('total_price', '3500000.00');
        $this->assertEquals(3500000, ProjectInvestment::first()->total_value);
        $this->assertEquals(3500000, Sale::first()->grand_total);
        $this->assertEquals(1750000, SaleItem::first()->unit_price);
        $this->assertEquals(3500000, Payment::first()->amount);
        $this->assertEquals(250, Product::first()->price, 'The inventory price must remain unchanged.');
        $this->assertEquals(10, Product::first()->stock);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertSame('valuation', ProjectItemChange::first()->type);
    }

    public function test_price_edit_preserves_payments_and_rejects_a_total_below_the_paid_amount(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        ProjectInvestment::first()->update(['status' => 'active']);
        Payment::first()->update(['status' => 'paid', 'amount' => 500]);
        Payment::create(['payable_type' => Sale::class, 'payable_id' => 1, 'payment_type' => 'termin', 'amount' => 100, 'status' => 'unpaid', 'user_id' => 1]);
        $this->putJson('/api/project-investments/1/items/1/valuation', ['unit_price' => 200])->assertUnprocessable();
        $this->assertEquals(300, ProjectInvestmentItem::first()->unit_price);
        $this->assertEquals(600, Sale::first()->grand_total);
        $this->assertEquals(600, ProjectInvestment::first()->total_value);
        $this->assertDatabaseCount('project_item_changes', 0);
        $this->putJson('/api/project-investments/1/items/1/valuation', ['unit_price' => 350])->assertOk();
        $this->assertEquals(700, Sale::first()->grand_total);
        $this->assertEquals(500, Payment::where('status', 'paid')->first()->amount);
        $this->assertEquals(200, Payment::where('status', 'unpaid')->first()->amount);
    }

    public function test_repeated_product_rows_keep_their_individual_prices_during_sync(): void
    {
        $data = $this->payload();
        $data['items'] = [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100], ['product_id' => 1, 'quantity' => 1, 'unit_price' => 200]];
        $this->postJson('/api/project-investments', $data)->assertCreated();
        ProjectInvestment::first()->update(['status' => 'active']);
        $this->putJson('/api/project-investments/1/items/2/valuation', ['unit_price' => 300])->assertOk();
        $this->assertEquals([100, 300], SaleItem::orderBy('id')->pluck('unit_price')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(400, Sale::first()->grand_total);
        $this->assertDatabaseCount('sale_items', 2);
        ProjectInvestment::first()->update(['status' => 'completed']);
        $this->putJson('/api/project-investments/1/items/2/valuation', ['unit_price' => 400])->assertUnprocessable();
        $this->assertEquals(400, Sale::first()->grand_total);
    }

    private function mixedShipmentFixture(int $quantity = 2): array
    {
        (require database_path('migrations/2026_11_25_000002_create_delivery_groups.php'))->up();
        $data = $this->payload(); $data['items'][0]['quantity'] = $quantity;
        $this->postJson('/api/project-investments', $data)->assertCreated();
        $this->postJson('/api/project-investments/1/materials', ['name' => 'Cable', 'unit' => 'Meter', 'quantity_planned' => 600, 'unit_price' => 100])->assertCreated();
        ProjectInvestment::first()->update(['status' => 'active']);
        return ['request_keys' => ['sale-1', 'material-1'], 'recipient' => 'Existing client',
            'contact' => '08123456789', 'destination' => 'Project site', 'courier' => 'Test courier', 'tracking_number' => 'GROUP-TRACK'];
    }

    private function installationPurchaseFixture(): array
    {
        Schema::table('project_investments', fn (Blueprint $table) => $table->dropColumn('installation_weights'));
        (require database_path('migrations/2026_11_24_000002_create_installation_register.php'))->up();
        (require database_path('migrations/2026_11_25_000003_link_installation_progress_sources.php'))->up();
        (require database_path('migrations/2026_11_28_000002_add_attachments_to_installation_entries_table.php'))->up();
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        ProjectInvestment::first()->update(['status' => 'active']);
        $this->postJson('/api/project-investments/1/materials', ['name' => 'Cable', 'unit' => 'Meter', 'quantity_planned' => 9000, 'unit_price' => 100])->assertCreated();
        $line = \App\Models\InstallationBudgetLine::create(['project_investment_id' => 1, 'name' => 'Cable', 'unit' => 'Meter', 'quantity' => 9000,
            'material_cost' => 100, 'service_cost' => 0, 'material_price' => 150, 'service_price' => 0]);
        $request = \App\Models\InstallationEntry::create(['project_investment_id' => 1, 'installation_budget_line_id' => $line->id,
            'kind' => 'purchase', 'category' => 'material', 'quantity' => 5000, 'amount' => 500000,
            'reference' => 'ACTUAL-PO-1', 'entry_date' => '2026-12-03', 'user_id' => 1]);
        return [$line, $request];
    }

    public function test_project_shipment_uses_actual_purchase_quantity_instead_of_the_entire_material_plan(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', 'installation-'.$request->id)->assertJsonPath('data.0.items.0.quantity', 5000);
        $this->getJson('/api/delivery-requests/installation-'.$request->id.'/print-data')->assertOk()
            ->assertJsonPath('items.0.product', 'Cable')->assertJsonPath('totalQuantity', 5000);
        $this->putJson('/api/delivery-requests/material-1/status', ['status' => 'shipped'])->assertUnprocessable();
        $this->assertEquals(0, ProjectMaterial::first()->quantity_ordered);
        $request->update(['voided_at' => now()]);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_funding_request_does_not_create_shipments_and_saving_actual_purchase_creates_its_own_document(): void
    {
        [$line, $funding] = $this->installationPurchaseFixture();
        $funding->update(['kind' => 'request']);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/delivery-requests/installation-'.$funding->id.'/print-data')->assertUnprocessable();
        $this->putJson('/api/delivery-requests/installation-'.$funding->id.'/status', ['status' => 'shipped'])->assertUnprocessable();
        $this->assertDatabaseCount('delivery_fulfillments', 0);
        $purchase = $this->postJson('/api/project-investments/1/installation/entries', [
            'installation_budget_line_id' => $line->id, 'kind' => 'purchase', 'entry_date' => '2026-12-08',
            'quantity' => 2000.5, 'amount' => 200050, 'reference' => 'ACTUAL-INV-2000',
        ])->assertCreated()->json();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', 'installation-'.$purchase['id'])
            ->assertJsonPath('data.0.purchase_entry_id', $purchase['id'])
            ->assertJsonPath('data.0.items.0.quantity', 2000.5);
        $this->getJson('/api/delivery-requests/installation-'.$purchase['id'].'/print-data')->assertOk()
            ->assertJsonPath('totalQuantity', 2000.5)->assertJsonPath('reference', ProjectInvestment::first()->project_code.' / BUY-'.$purchase['id']);
        $this->postJson('/api/project-investments/1/installation/entries/'.$purchase['id'].'/void', ['reason' => 'Wrong purchase'])->assertOk();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_existing_shipped_request_documents_remain_receivable_as_legacy_history(): void
    {
        [$line, $legacy] = $this->installationPurchaseFixture();
        $legacy->update(['kind' => 'request']);
        DeliveryFulfillment::create(['request_key' => 'installation-'.$legacy->id, 'status' => 'shipped', 'shipped_at' => now()]);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', 'installation-'.$legacy->id)->assertJsonPath('data.0.status', 'shipped');
        $path = '/api/delivery-requests/installation-'.$legacy->id.'/status';
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->assertEquals(5000, $line->entries()->where('kind', 'delivery')->sum('quantity'));
        $this->assertSame(1, $line->entries()->where('kind', 'delivery')->count());
        $this->assertEquals(0, $line->entries()->where('kind', 'purchase')->count());
    }

    public function test_imported_actual_purchases_create_separate_fractional_shipment_quantities_once(): void
    {
        [$line, $funding] = $this->installationPurchaseFixture();
        $funding->update(['kind' => 'request']);
        $row = ['installation_budget_line_id' => $line->id, 'kind' => 'purchase', 'category' => 'material',
            'entry_date' => '2026-12-08', 'reference' => 'ACTUAL-IMPORT-1', 'quantity' => 1000.5, 'amount' => 100050];
        $this->postJson('/api/project-investments/1/installation/import-entries', ['entries' => [
            $row, array_replace($row, ['reference' => 'ACTUAL-IMPORT-2', 'quantity' => 500.25, 'amount' => 50025]),
        ]])->assertCreated();
        foreach ([1, 2] as $attempt) {
            $rows = $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 2)->json('data');
            $quantities = collect($rows)->map(fn ($row) => $row['items'][0]['quantity'])->sort()->values()->all();
            $this->assertSame([500.25, 1000.5], $quantities);
        }
        $this->assertDatabaseCount('delivery_fulfillments', 0);
    }

    public function test_purchase_shipment_receipt_updates_rab_exactly_once_and_does_not_receive_the_remaining_plan(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $path = '/api/delivery-requests/installation-'.$request->id.'/status';
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->postJson('/api/project-investments/1/installation/entries/'.$request->id.'/void', ['reason' => 'Cannot void dispatched request'])->assertUnprocessable();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->assertEquals(5000, (float) $line->entries()->where('kind', 'delivery')->sum('quantity'));
        $this->assertSame(1, $line->entries()->where('kind', 'delivery')->count());
        $this->getJson('/api/project-investments/1/installation')->assertOk()->assertJsonPath('lines.0.delivered_quantity', 5000);
        $this->assertEquals(0, ProjectMaterial::first()->quantity_received);
        $this->putJson($path, ['status' => 'cancelled'])->assertUnprocessable();
    }

    public function test_actual_purchase_shipment_receipt_preserves_costs_and_service_requests_are_not_shipped(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $service = \App\Models\InstallationBudgetLine::create(['project_investment_id' => 1, 'name' => 'Labor', 'unit' => 'Lot', 'quantity' => 1,
            'material_cost' => 0, 'service_cost' => 100, 'material_price' => 0, 'service_price' => 200]);
        \App\Models\InstallationEntry::create(['project_investment_id' => 1, 'installation_budget_line_id' => $service->id,
            'kind' => 'request', 'category' => 'service', 'quantity' => 1, 'amount' => 100, 'entry_date' => '2026-12-03', 'user_id' => 1]);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1);
        $path = '/api/delivery-requests/installation-'.$request->id.'/status';
        $this->postJson('/api/project-investments/1/installation/entries', ['installation_budget_line_id' => $line->id,
            'kind' => 'delivery', 'entry_date' => '2026-12-03', 'quantity' => 5001])->assertUnprocessable();
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->getJson('/api/project-investments/1/installation')->assertOk()->assertJsonPath('lines.0.delivered_quantity', 0);
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->assertEquals(1, $line->entries()->where('kind', 'delivery')->count());
        $this->assertEquals(5000, $line->entries()->where('kind', 'delivery')->sum('quantity'));
        $this->assertSame('delivered', DeliveryFulfillment::where('request_key', 'installation-'.$request->id)->value('status'));
        $this->getJson('/api/project-investments/1/installation')->assertOk()->assertJsonPath('summary.actual_cost', 500000)
            ->assertJsonPath('lines.0.delivered_quantity', 5000);
        $this->assertSame(0, StockTransaction::count());
    }

    public function test_separate_actual_purchases_can_share_a_shipment_and_keep_their_own_receipts(): void
    {
        [$line, $first] = $this->installationPurchaseFixture();
        (require database_path('migrations/2026_11_25_000002_create_delivery_groups.php'))->up();
        $second = $first->replicate(); $second->quantity = 4000; $second->save();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 2);
        $this->postJson('/api/delivery-groups', ['request_keys' => ['installation-'.$first->id, 'installation-'.$second->id],
            'recipient' => 'Existing client', 'destination' => 'Project site', 'courier' => 'Courier', 'tracking_number' => 'REQ-GROUP'])
            ->assertCreated()->assertJsonCount(2, 'members');
        $this->postJson('/api/project-investments/1/installation/entries/'.$first->id.'/void', ['reason' => 'Grouped purchase'])->assertUnprocessable();
        $this->getJson('/api/delivery-requests/shipment-1/print-data')->assertOk()->assertJsonPath('totalQuantity', 9000);
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertOk();
        $this->putJson('/api/delivery-groups/1', ['status' => 'delivered'])->assertOk();
        $this->putJson('/api/delivery-groups/1', ['status' => 'delivered'])->assertOk();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('data.0.status', 'delivered');
        $this->assertEquals(9000, (float) $line->entries()->where('kind', 'delivery')->sum('quantity'));
        $this->assertSame(2, $line->entries()->where('kind', 'delivery')->count());
        $this->assertSame(0, StockTransaction::count());
        $this->assertEquals(2, $line->entries()->where('kind', 'purchase')->count(), 'Receiving must not add another purchase cost.');
        $this->assertEquals(0, $line->entries()->whereIn('kind', ['stock', 'expense'])->count());
    }

    public function test_project_delivery_stays_partial_until_every_material_quantity_is_received(): void
    {
        [$line, $first] = $this->installationPurchaseFixture();
        (require database_path('migrations/2026_11_25_000002_create_delivery_groups.php'))->up();
        $second = $first->replicate(); $second->quantity = 1000; $second->save();
        $this->postJson('/api/delivery-groups', ['request_keys' => ['installation-'.$first->id, 'installation-'.$second->id],
            'recipient' => 'Existing client', 'destination' => 'Project site'])->assertCreated();
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertOk();
        $this->getJson('/api/sales/1')->assertOk()->assertJsonPath('project_delivery.status', 'shipped');
        $this->putJson('/api/delivery-groups/1', ['status' => 'delivered'])->assertOk();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonMissingPath('data.0.display_status');
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.project_delivery.status', 'partial')
            ->assertJsonPath('data.0.project_delivery.completed_lines', 0)->assertJsonPath('data.0.project_delivery.total_lines', 1);
        $last = $first->replicate(); $last->quantity = 3000; $last->save();
        $path = '/api/delivery-requests/installation-'.$last->id.'/status';
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->getJson('/api/sales/1')->assertOk()->assertJsonPath('project_delivery.status', 'partial');
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->getJson('/api/sales/1')->assertOk()->assertJsonPath('project_delivery.status', 'delivered')
            ->assertJsonPath('project_delivery.completed_lines', 1);
        $rows = collect($this->getJson('/api/delivery-requests')->assertOk()->json('data'));
        $this->assertSame('delivered', $rows->firstWhere('id', 'shipment-1')['status']);
        // Another material remains outstanding even if all previously shipped items are complete.
        \App\Models\InstallationBudgetLine::create(['project_investment_id' => 1, 'name' => 'Rack', 'unit' => 'Unit',
            'quantity' => 1, 'material_cost' => 100, 'service_cost' => 0]);
        $this->getJson('/api/sales/1')->assertOk()->assertJsonPath('project_delivery.status', 'partial')
            ->assertJsonPath('project_delivery.total_lines', 2);
    }

    public function test_material_register_reads_request_receipts_with_partial_and_complete_status(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $path = '/api/delivery-requests/installation-'.$request->id.'/status';
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->getJson('/api/project-investments/1/materials')->assertOk()
            ->assertJsonPath('materials.0.quantity_received', 5000)->assertJsonPath('materials.0.status', 'partial')
            ->assertJsonPath('stats.partial', 1);
        $this->getJson('/api/project-investments/1')->assertOk()->assertJsonPath('materials.0.quantity_received', 5000);
        $this->putJson('/api/project-materials/1', ['quantity_planned' => 4999])->assertUnprocessable();
        $this->deleteJson('/api/project-materials/1')->assertUnprocessable();
        $remaining = $request->replicate(); $remaining->quantity = 4000; $remaining->save();
        $path = '/api/delivery-requests/installation-'.$remaining->id.'/status';
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->putJson($path, ['status' => 'delivered'])->assertOk();
        $this->getJson('/api/project-investments/1/materials')->assertOk()
            ->assertJsonPath('materials.0.quantity_received', 9000)->assertJsonPath('materials.0.status', 'received');
        $this->assertEquals(0, ProjectMaterial::first()->quantity_received, 'Read projection must not create a second receipt source');
        $this->postJson('/api/project-materials/1/quantities', ['quantity_installed' => 1000])->assertOk()
            ->assertJsonPath('quantity_received', 9000)->assertJsonPath('quantity_installed', 1000);
    }

    public function test_linked_receipts_keep_repeated_materials_and_services_separate_and_respect_voids(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $line->update(['progress_source' => 'material-1']);
        $other = ProjectMaterial::create(['project_investment_id' => 1, 'name' => 'Cable', 'unit' => 'Meter',
            'quantity_planned' => 200, 'quantity_received' => 0, 'quantity_installed' => 0, 'unit_price' => 10, 'status' => 'pending']);
        $service = ProjectMaterial::create(['project_investment_id' => 1, 'name' => 'Cable', 'unit' => 'Meter',
            'is_service' => true, 'quantity_planned' => 9000, 'quantity_received' => 0, 'quantity_installed' => 0, 'status' => 'pending']);
        $otherLine = $line->replicate(); $otherLine->quantity = 200; $otherLine->progress_source = 'material-'.$other->id; $otherLine->save();
        $receipt = \App\Models\InstallationEntry::create(['project_investment_id' => 1, 'installation_budget_line_id' => $otherLine->id,
            'kind' => 'delivery', 'quantity' => 100, 'amount' => 0, 'entry_date' => '2026-12-04', 'user_id' => 1]);
        $rows = collect($this->getJson('/api/project-investments/1/materials')->assertOk()->json('materials'))->keyBy('id');
        $this->assertEquals(0, $rows[1]['quantity_received']);
        $this->assertEquals(100, $rows[$other->id]['quantity_received']);
        $this->assertEquals(0, $rows[$service->id]['quantity_received']);
        $this->postJson('/api/project-investments/1/installation/entries/'.$receipt->id.'/void', ['reason' => 'Incorrect receipt'])->assertOk();
        $rows = collect($this->getJson('/api/project-investments/1/materials')->assertOk()->json('materials'))->keyBy('id');
        $this->assertEquals(0, $rows[$other->id]['quantity_received']);
        $this->assertSame('pending', $rows[$other->id]['status']);
    }

    public function test_multiple_actual_purchases_cannot_dispatch_more_than_the_rab_volume(): void
    {
        [$line, $first] = $this->installationPurchaseFixture();
        $second = $first->replicate(); $second->quantity = 4001; $second->save();
        $this->putJson('/api/delivery-requests/installation-'.$first->id.'/status', ['status' => 'shipped'])->assertOk();
        $this->putJson('/api/delivery-requests/installation-'.$second->id.'/status', ['status' => 'shipped'])->assertUnprocessable();
        $this->assertFalse(DeliveryFulfillment::where('request_key', 'installation-'.$second->id)->exists());
    }

    public function test_dispatch_and_cancellation_do_not_double_count_or_remove_actual_purchase_availability(): void
    {
        [$line, $request] = $this->installationPurchaseFixture();
        $progress = app(\App\Services\InstallationProgressService::class);
        $path = '/api/delivery-requests/installation-'.$request->id.'/status';
        $this->assertEquals(5000, $progress->quantities($line)['available']);
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->assertEquals(5000, $progress->quantities($line)['available']);
        $this->postJson('/api/project-investments/1/installation/entries', ['installation_budget_line_id' => $line->id,
            'kind' => 'delivery', 'entry_date' => '2026-12-03', 'quantity' => 5001])->assertUnprocessable();
        $this->putJson($path, ['status' => 'cancelled'])->assertOk();
        $this->assertEquals(5000, $progress->quantities($line)['available']);
        $this->putJson($path, ['status' => 'preparing'])->assertOk();
        $this->putJson($path, ['status' => 'shipped'])->assertOk();
        $this->assertEquals(5000, $progress->quantities($line)['available']);
    }

    public function test_sale_and_materials_share_one_shipment_and_print_note_with_atomic_receipt(): void
    {
        $payload = $this->mixedShipmentFixture();
        $this->postJson('/api/delivery-groups', $payload)->assertCreated()->assertJsonCount(2, 'members');
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', 'shipment-1');
        $this->getJson('/api/delivery-requests/shipment-1/print-data')->assertOk()->assertJsonPath('totalQuantity', 602)->assertJsonCount(2, 'items');
        $this->putJson('/api/delivery-requests/material-1/status', ['status' => 'shipped'])->assertUnprocessable();
        $this->putJson('/api/deliveries/1', ['status' => 'shipped'])->assertUnprocessable();
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertOk()->assertJsonPath('status', 'shipped');
        $this->assertEquals(8, Product::first()->stock);
        $this->assertDatabaseCount('stock_transactions', 1);
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertOk();
        $this->assertDatabaseCount('stock_transactions', 1);
        $this->postJson('/api/delivery-groups/1/dissolve')->assertUnprocessable();
        $this->putJson('/api/delivery-requests/shipment-1/status', ['status' => 'delivered'])->assertOk();
        $this->assertEquals(600, ProjectMaterial::first()->quantity_received);
        $this->assertTrue(ProjectInvestmentItem::first()->stock_deducted);
        $this->getJson('/api/delivery-groups/1')->assertOk()->assertJsonPath('members.0.status', 'delivered')->assertJsonPath('members.1.status', 'delivered');
    }

    public function test_failed_combined_dispatch_rolls_back_stock_materials_and_group_status(): void
    {
        $this->postJson('/api/delivery-groups', $this->mixedShipmentFixture(11))->assertCreated();
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertUnprocessable();
        $this->assertEquals(10, Product::first()->stock);
        $this->assertEquals(0, ProjectMaterial::first()->quantity_ordered);
        $this->assertSame('preparing', Delivery::first()->status);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertDatabaseCount('delivery_fulfillments', 0);
        $this->getJson('/api/delivery-groups/1')->assertJsonPath('status', 'preparing');
    }

    public function test_combined_shipment_can_be_separated_before_dispatch_and_regrouped(): void
    {
        $payload = $this->mixedShipmentFixture();
        $this->postJson('/api/delivery-groups', $payload)->assertCreated();
        $this->postJson('/api/delivery-groups', $payload)->assertUnprocessable();
        $this->postJson('/api/delivery-groups/1/dissolve')->assertOk();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/delivery-requests')->assertJsonPath('data.0.previous_groups.0.id', 1);
        $this->getJson('/api/delivery-groups/1')->assertOk()->assertJsonPath('events.1.action', 'separated');
        $this->postJson('/api/delivery-groups', $payload)->assertCreated()->assertJsonPath('id', 2);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertSame(2, \App\Models\DeliveryGroupMember::whereNotNull('active_key')->count());
    }

    public function test_grouping_rejects_duplicate_members_different_addresses_and_viewer_writes(): void
    {
        $payload = $this->mixedShipmentFixture();
        $this->postJson('/api/delivery-groups', array_replace($payload, ['request_keys' => ['sale-1', 'sale-1']]))->assertUnprocessable();
        $this->postJson('/api/delivery-groups', array_replace($payload, ['destination' => 'Other city']))->assertUnprocessable();
        $this->assertDatabaseCount('delivery_groups', 0);
        $viewer = User::first(); $viewer->update(['role' => 'viewer']); $this->actingAs($viewer, 'sanctum');
        $this->postJson('/api/delivery-groups', $payload)->assertForbidden();
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 2);
    }

    public function test_all_source_types_and_an_existing_rma_group_can_share_one_delivery(): void
    {
        $payload = $this->mixedShipmentFixture();
        Lending::create(['lending_code' => 'LND-GROUP', 'product_id' => 1, 'quantity' => 1, 'borrower_name' => 'Existing client', 'status' => 'borrowed']);
        Warehouse::create(['name' => 'Destination', 'code' => 'WH-DEST', 'address' => 'Project site', 'is_default' => false, 'is_active' => true]);
        CurrentStock::create(['product_id' => 1, 'warehouse_id' => 1, 'quantity' => 10]);
        StockTransfer::create(['transfer_code' => 'TRANSFER-GROUP', 'product_id' => 1, 'quantity' => 1, 'from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'status' => 'pending']);
        StockTransaction::create(['product_id' => 1, 'quantity' => 1, 'transaction_type' => 'out', 'reference_type' => 'manual_issue', 'reference_id' => 99]);
        foreach ([1, 2, 3] as $id) {
            RMA::create(['rma_code' => 'RMA-GROUP-'.$id, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 1,
                'status' => 'processed', 'resolution' => 'repair', 'serial_number' => 'SN-GROUP-'.$id,
                'returned_serial_number' => 'SN-GROUP-'.$id, 'inspected_at' => now()]);
            RMAShipment::create(['shipment_code' => 'RMA-SHIP-'.$id, 'rma_id' => $id, 'product_id' => 1, 'quantity' => 1, 'status' => 'pending',
                'recipient_name' => 'Existing client', 'recipient_address' => 'Project site', 'courier' => 'Test courier',
                'serial_numbers' => ['SN-GROUP-'.$id], 'damaged_serial_numbers' => ['SN-GROUP-'.$id], 'damage_notes' => 'Repair completed']);
        }
        app(\App\Services\RMAShipmentGroupService::class)->create([2, 3]);
        $payload['request_keys'] = ['sale-1', 'material-1', 'lending-1', 'transfer-1', 'stock-1', 'rma-1', 'rmagroup-2'];
        $this->postJson('/api/delivery-groups', $payload)->assertCreated()->assertJsonCount(7, 'members');
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/delivery-requests/shipment-1/print-data')->assertOk()->assertJsonPath('totalQuantity', 608);
        $this->postJson('/api/rma-shipments/1/ship', ['tracking_number' => 'BYPASS', 'courier' => 'Test courier'])->assertUnprocessable();
        $this->putJson('/api/delivery-groups/1', ['status' => 'shipped'])->assertOk();
        $this->assertSame(3, RMAShipment::where('status', 'shipped')->count());
        $this->assertSame('borrowed', Lending::first()->status);
        $this->assertSame('in_transit', StockTransfer::first()->status);
        $this->putJson('/api/delivery-groups/1', ['status' => 'delivered'])->assertOk();
        $this->assertSame(3, RMAShipment::where('status', 'delivered')->count());
        $this->assertSame('completed', StockTransfer::first()->status);
        $this->assertSame('borrowed', Lending::first()->status);
        $this->assertEquals(600, ProjectMaterial::first()->quantity_received);
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.status', 'delivered');
    }

    public function test_group_attachments_and_history_remain_accessible_after_separation(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->postJson('/api/delivery-groups', $this->mixedShipmentFixture())->assertCreated();
        $file = \Illuminate\Http\UploadedFile::fake()->create('packing.pdf', 1, 'application/pdf');
        $response = $this->put('/api/delivery-groups/1', ['status' => 'preparing', 'attachments' => [$file]], ['Accept' => 'application/json'])->assertOk();
        $attachment = $response->json('attachments.0');
        $this->assertSame('packing.pdf', $attachment['original_name']);
        $this->assertArrayNotHasKey('path', $attachment);
        $this->get('/api/delivery-requests/shipment-1/attachments/'.$attachment['id'])->assertOk();
        $this->postJson('/api/delivery-groups/1/dissolve')->assertOk();
        $this->getJson('/api/delivery-groups/1')->assertOk()->assertJsonPath('attachments.0.original_name', 'packing.pdf');
        $this->getJson('/api/delivery-requests')->assertJsonPath('data.0.previous_groups.0.id', 1);
        $this->get('/api/delivery-requests/shipment-1/attachments/'.$attachment['id'])->assertOk();
        $this->assertDatabaseCount('stock_transactions', 0);
    }

    public function test_material_shipping_reopens_after_cancellation_and_metadata_saves_are_idempotent(): void
    {
        $this->mixedShipmentFixture();
        $url = '/api/delivery-requests/material-1';
        $this->putJson($url.'/status', ['status' => 'shipped', 'courier' => 'Courier A'])->assertOk();
        $first = DeliveryFulfillment::where('request_key', 'material-1')->first();
        $shippedAt = $first->shipped_at;
        $this->putJson($url.'/status', ['status' => 'shipped', 'courier' => 'Courier B', 'destination' => 'Updated shipment address', 'notes' => 'Updated metadata'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'shipped')->assertJsonPath('courier', 'Courier B')
            ->assertJsonPath('destination', 'Updated shipment address')->assertJsonPath('allowed_statuses', ['shipped', 'in_transit', 'delivered', 'cancelled']);
        $this->assertSame($shippedAt, $first->fresh()->shipped_at);
        $this->assertSame(1, ProjectProgressLog::where('field_name', 'shipment')->count());
        $this->putJson($url.'/status', ['status' => 'preparing'])->assertUnprocessable();
        $this->putJson($url.'/status', ['status' => 'cancelled'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('allowed_statuses', ['cancelled', 'preparing']);
        $this->putJson($url.'/status', ['status' => 'delivered'])->assertUnprocessable();
        $this->putJson($url.'/status', ['status' => 'preparing', 'notes' => 'Reopen cancelled shipment'])->assertOk();
        $this->assertNull($first->fresh()->shipped_at);
        $history = ProjectProgressLog::where('field_name', 'shipment')->latest('id')->first();
        $this->assertSame('cancelled', $history->old_value);
        $this->assertSame('preparing', $history->new_value);
        $this->assertSame($shippedAt, $history->details['previous_shipment']['shipped_at']);
        $this->putJson($url.'/status', ['status' => 'shipped'])->assertOk();
        $this->putJson($url.'/status', ['status' => 'delivered'])->assertOk();
        $receivedDate = ProjectMaterial::first()->actual_delivery_date->toDateString();
        $receivedAt = $first->fresh()->delivered_at;
        $count = ProjectProgressLog::where('field_name', 'shipment')->count();
        $this->travel(1)->days();
        $this->putJson($url.'/status', ['status' => 'delivered', 'notes' => 'Delivery receipt attachment update'])->assertOk();
        $this->assertSame($receivedDate, ProjectMaterial::first()->actual_delivery_date->toDateString());
        $this->assertSame($receivedAt, $first->fresh()->delivered_at);
        $this->assertEquals(600, ProjectMaterial::first()->quantity_received);
        $this->assertSame($count, ProjectProgressLog::where('field_name', 'shipment')->count());
        $this->getJson($url)->assertJsonPath('status', 'delivered')->assertJsonPath('allowed_statuses', ['delivered']);
        $this->putJson($url.'/status', ['status' => 'preparing'])->assertUnprocessable();
        $this->putJson($url.'/status', ['status' => 'cancelled'])->assertUnprocessable();
        $this->assertDatabaseCount('stock_transactions', 0);
    }

    public function test_investment_creates_only_warehouse_and_shipments_follow_approval(): void
    {
        $response = $this->postJson('/api/project-investments', $this->payload('invest'))->assertCreated();
        $this->assertDatabaseCount('warehouses', 2);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('deliveries', 0);
        $this->postJson('/api/project-investments/'.$response->json('id').'/approve')->assertOk();
        $transfer = StockTransfer::firstOrFail();
        $this->assertEquals(10, Product::first()->stock);
        $service = app(ProjectStockTransferService::class);
        $service->transition($transfer, 'in_transit');
        $this->assertEquals(8, Product::first()->stock);
        $service->transition($transfer->fresh(), 'completed');
        $this->assertEquals(2, CurrentStock::where('warehouse_id', $response->json('warehouse_id'))->value('quantity'));
    }

    public function test_msa_creates_only_service_sale_and_waits_for_client_ticket(): void
    {
        $response = $this->postJson('/api/project-investments', $this->payload('maintenance_service'))->assertCreated();
        $sale = Sale::firstOrFail();
        $this->assertSame('service', $sale->sale_kind);
        $this->assertSame('1250.00', $sale->grand_total);
        $this->assertNull($sale->items->first()->product_id);
        $this->assertSame('Network maintenance', $sale->items->first()->description);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.sale_kind', 'service');
        $this->getJson('/api/delivery-requests')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('deliveries', 0);
        $this->assertDatabaseCount('warehouses', 1);
        $this->postJson('/api/project-investments/'.$response->json('id').'/approve')->assertOk();
        $this->assertDatabaseCount('stock_transfers', 0);
        $project = ProjectInvestment::first();
        $ticket = ['ticket_reference' => 'CLIENT-TICKET-001', 'items' => [['item_id' => $project->items->first()->id, 'quantity' => 1]]];
        $this->postJson('/api/project-investments/'.$project->id.'/shipment-requests', $ticket)->assertCreated();
        $this->assertEquals(10, Product::first()->stock);
        $this->postJson('/api/project-investments/'.$project->id.'/shipment-requests', $ticket)->assertUnprocessable();
        $this->postJson('/api/project-investments/'.$project->id.'/shipment-requests', ['ticket_reference' => 'TICKET-OVER',
            'items' => [['item_id' => $project->items->first()->id, 'quantity' => 2]]])->assertUnprocessable();
        $transfer = StockTransfer::first();
        $this->assertNull($transfer->to_warehouse_id);
        $service = app(ProjectStockTransferService::class);
        $service->transition($transfer, 'in_transit');
        $service->transition($transfer->fresh(), 'completed');
        $this->assertEquals(9, Product::first()->stock);
        $this->assertDatabaseCount('current_stocks', 1);
    }

    public function test_new_customer_and_new_product_are_saved_atomically_with_zero_stock(): void
    {
        $data = $this->payload('invest');
        unset($data['customer_id']);
        $data += ['client_name' => 'New client', 'client_contact' => '08987654321', 'client_address' => 'New client office'];
        $data['items'] = [['new_product' => ['title' => 'New switch', 'sku' => 'SW-NEW'], 'quantity' => 3, 'unit_price' => 500]];
        $this->postJson('/api/project-investments', $data)->assertCreated();
        $this->assertDatabaseCount('customers', 2);
        $this->assertEquals(0, Product::where('sku', 'SW-NEW')->firstOrFail()->stock);
        $this->assertDatabaseCount('stock_transactions', 0);
    }

    public function test_failed_creation_rolls_back_new_customer_product_and_warehouse(): void
    {
        $data = $this->payload('invest');
        unset($data['customer_id']);
        $data += ['client_name' => 'Rollback client', 'client_contact' => '081234', 'client_address' => 'Rollback office'];
        $data['items'] = [['new_product' => ['title' => 'Rollback switch'], 'quantity' => 1000000, 'unit_price' => 9999999999.99]];
        $this->postJson('/api/project-investments', $data)->assertUnprocessable();
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('warehouses', 1);
        $this->assertDatabaseCount('project_investments', 0);
    }

    public function test_installation_stock_dispatch_is_idempotent_and_reversible_before_receipt(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        $project = ProjectInvestment::first(); $project->update(['status' => 'approved']);
        $sale = Sale::first();
        $service = app(ProjectSaleStockService::class);
        DB::transaction(fn () => $service->transition($sale, 'shipped'));
        DB::transaction(fn () => $service->transition($sale->fresh(), 'shipped'));
        $this->assertEquals(8, Product::first()->stock);
        $this->assertDatabaseCount('stock_transactions', 1);
        DB::transaction(fn () => $service->transition($sale->fresh(), 'cancelled'));
        $this->assertEquals(10, Product::first()->stock);
    }

    public function test_installation_delivery_endpoint_enforces_order_and_records_receipt(): void
    {
        $this->postJson('/api/project-investments', $this->payload())->assertCreated();
        $project = ProjectInvestment::first();
        $delivery = Delivery::first();
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'shipped'])->assertUnprocessable();
        $this->postJson('/api/project-investments/'.$project->id.'/approve')->assertOk();
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'delivered'])->assertUnprocessable();
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'shipped',
            'items' => [['product_id' => 1, 'quantity' => 3]]])->assertUnprocessable();
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'shipped'])->assertOk();
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'shipped'])->assertOk();
        $this->assertEquals(8, Product::first()->stock);
        $this->putJson('/api/deliveries/'.$delivery->id, ['status' => 'delivered'])->assertOk();
        $this->assertTrue((bool) $project->items->first()->fresh()->stock_deducted);
        $this->assertSame('completed', Sale::first()->status);
    }

    public function test_msa_without_planned_goods_is_valid_but_ambiguous_items_and_inactive_sales_are_rejected(): void
    {
        $data = $this->payload('maintenance_service'); $data['items'] = [];
        $this->postJson('/api/project-investments', $data)->assertCreated();
        $data = $this->payload(); $data['items'][0]['new_product'] = ['title' => 'Ambiguous'];
        $this->postJson('/api/project-investments', $data)->assertUnprocessable();
        SalesPerson::first()->update(['active' => false]);
        $this->postJson('/api/project-investments', $this->payload())->assertUnprocessable();
        $this->assertDatabaseCount('project_investments', 1);
    }

    public function test_service_items_create_invoice_lines_without_products_stock_or_delivery_requests(): void
    {
        $data = $this->payload();
        $data['items'] = [
            ['service_item' => ['name' => 'Jasa Instalasi & Setting OLT', 'unit' => 'Jasa'], 'quantity' => 1, 'unit_price' => 3500000],
        ];

        $response = $this->postJson('/api/project-investments', $data)->assertCreated();
        $response->assertJsonCount(0, 'items')
            ->assertJsonCount(1, 'materials')
            ->assertJsonCount(1, 'item_register')
            ->assertJsonPath('item_register.0.description', 'Jasa Instalasi & Setting OLT')
            ->assertJsonPath('item_register.0.unit', 'Jasa')
            ->assertJsonPath('item_register.0.source_type', 'service')
            ->assertJsonPath('item_register.0.is_service', true);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('deliveries', 0);
        $this->assertDatabaseCount('stock_transactions', 0);

        $sale = Sale::first();
        $this->assertEquals(3500000, $sale->grand_total);
        $this->assertCount(1, $sale->items);
        $this->assertSame('Jasa Instalasi & Setting OLT', $sale->items->first()->description);
        $this->assertSame('Jasa', $sale->items->first()->unit);

        ProjectInvestment::first()->update(['status' => 'approved']);
        $requests = $this->getJson('/api/delivery-requests')->assertOk()->json('data');
        $this->assertNull(collect($requests)->firstWhere('id', 'sale-'.$sale->id));
        $this->assertNull(collect($requests)->firstWhere('id', 'material-'.ProjectMaterial::first()->id));
    }

    public function test_project_sale_tax_can_be_selected_at_creation_and_updated_from_project_detail(): void
    {
        TaxRate::create(['name' => 'PPN', 'code' => 'ppn', 'rate' => 11, 'is_active' => true]);
        TaxRate::create(['name' => 'PPh 23', 'code' => 'pph23', 'rate' => 2, 'is_active' => true]);
        TaxRate::create(['name' => 'Legacy Inactive', 'code' => 'oldtax', 'rate' => 10, 'is_active' => false]);

        $bad = $this->payload();
        $bad['tax_type'] = 'oldtax';
        $this->postJson('/api/project-investments', $bad)->assertUnprocessable()->assertJsonValidationErrors('tax_type');

        $data = $this->payload(); // 2 * 300 = 600
        $data['tax_type'] = 'ppn';
        $projectId = $this->postJson('/api/project-investments', $data)->assertCreated()->json('id');

        $sale = Sale::first();
        $this->assertSame('ppn', $sale->tax_type);
        $this->assertEquals(11, $sale->tax_rate);
        $this->assertEquals(66, $sale->tax_amount);
        $this->assertEquals(666, $sale->grand_total);
        $this->assertEquals(666, Payment::first()->amount);

        // Adding a material recalculates tax and payment automatically
        $this->postJson("/api/project-investments/{$projectId}/materials", [
            'name' => 'Jasa Konfigurasi', 'unit' => 'Jasa', 'is_service' => true, 'quantity_planned' => 1, 'unit_price' => 400,
        ])->assertCreated();
        $sale->refresh();
        $this->assertEquals(1000, $sale->subtotal);
        $this->assertEquals(110, $sale->tax_amount);
        $this->assertEquals(1110, $sale->grand_total);
        $this->assertEquals(1110, Payment::first()->fresh()->amount);

        // Updating tax from Project Detail while still pending (e.g. switch to pph23, then remove tax)
        $this->putJson("/api/project-investments/{$projectId}/tax", ['tax_type' => 'pph23'])
            ->assertOk()
            ->assertJsonPath('sale.tax_type', 'pph23')
            ->assertJsonPath('sale.grand_total', '1020.00');
        $this->assertEquals(1020, Payment::first()->fresh()->amount);

        $this->putJson("/api/project-investments/{$projectId}/tax", ['tax_type' => null])
            ->assertOk()
            ->assertJsonPath('sale.tax_type', null)
            ->assertJsonPath('sale.grand_total', '1000.00');
        $this->assertEquals(1000, Payment::first()->fresh()->amount);
    }

    public function test_delivery_serial_import_and_project_serial_entry_stay_synchronized_both_ways(): void
    {
        $projectId = $this->postJson('/api/project-investments', $this->payload())->assertCreated()->json('id');
        $delivery = Delivery::firstOrFail();

        // 1) Importing serials on Delivery automatically updates ProjectInvestmentItem & logs change
        (new \App\Imports\DeliverySerialImport($delivery))->array([
            ['sku' => 'RTR-01', 'serial_number' => 'SN-RTR-001'],
            ['sku' => 'RTR-01', 'serial_number' => 'SN-RTR-002'],
        ]);
        $this->assertSame(['SN-RTR-001', 'SN-RTR-002'], ProjectInvestmentItem::first()->serial_numbers);
        $this->getJson("/api/project-investments/{$projectId}")
            ->assertOk()
            ->assertJsonPath('item_register.0.serial_numbers', ['SN-RTR-001', 'SN-RTR-002']);

        // 2) Legacy project whose delivery_items already had serials gets backfilled automatically on show()
        ProjectInvestmentItem::first()->update(['serial_numbers' => null]);
        $this->getJson("/api/project-investments/{$projectId}")
            ->assertOk()
            ->assertJsonPath('item_register.0.serial_numbers', ['SN-RTR-001', 'SN-RTR-002']);
        $this->assertSame(['SN-RTR-001', 'SN-RTR-002'], ProjectInvestmentItem::first()->serial_numbers);

        // 3) Recording initial serials directly from Project Items syncs to DeliveryItem & Warranty
        $project2Id = $this->postJson('/api/project-investments', $this->payload())->assertCreated()->json('id');
        ProjectInvestment::findOrFail($project2Id)->update(['status' => 'approved']);
        $item2 = ProjectInvestmentItem::where('project_investment_id', $project2Id)->firstOrFail();
        $this->postJson("/api/project-investments/{$project2Id}/items/{$item2->id}/serials", [
            'serial_numbers' => ['PRJ2-SN-1', 'PRJ2-SN-2'],
        ])->assertOk();
        $delivery2 = Sale::where('project_investment_id', $project2Id)->firstOrFail()->delivery;
        $this->assertSame(['PRJ2-SN-1', 'PRJ2-SN-2'], DeliveryItem::where('delivery_id', $delivery2->id)->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(2, Warranty::where('sale_id', $delivery2->sale_id)->count());
    }
}
