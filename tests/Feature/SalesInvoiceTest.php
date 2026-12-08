<?php

namespace Tests\Feature;

use App\Models\{Customer, CurrentStock, Delivery, Invoice, Payment, Product, Sale, SaleItem, SalesPerson, StockTransaction, User, Warehouse};
use App\Services\SalePaymentStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class SalesInvoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['billing@example.test']]);
        DB::purge('sqlite');
        $this->travelTo(now()->setDate(2026, 11, 12)->setTime(23, 0));
        foreach ([User::class, Customer::class, SalesPerson::class, Warehouse::class, Product::class, CurrentStock::class,
            Sale::class, SaleItem::class, Invoice::class, Payment::class, Delivery::class, StockTransaction::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_unique([...$model->getFillable(), 'deleted_at']) as $column) {
                    if (!in_array($column, ['id', 'created_at', 'updated_at'], true)) $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
        $this->actingAs(User::create(['name' => 'Billing test', 'email' => 'billing@example.test', 'role' => 'superadmin']), 'sanctum');
        SalesPerson::create(['name' => 'Sales Rina', 'active' => true]);
        Customer::create(['name' => 'Client One', 'customer_code' => 'C-1', 'phone' => '081234', 'email' => 'client@example.test',
            'address' => 'Client address', 'is_active' => true]);
    }

    private function payload(): array
    {
        return ['customer_id' => 1, 'sales_person_id' => 1, 'invoice_date' => '2026-11-12', 'due_date' => '2026-11-20',
            'items' => [['description' => 'Consulting', 'amount' => 100.10], ['description' => 'Administration', 'amount' => 50.20]]];
    }

    public function test_invoice_creates_bill_and_unpaid_payment_without_products_or_shipments(): void
    {
        $response = $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertCreated()
            ->assertJsonPath('sale_kind', 'service')->assertJsonPath('payment_status', 'open')
            ->assertJsonPath('customer_name', 'Client One')->assertJsonPath('sales_person.name', 'Sales Rina')
            ->assertJsonPath('balance_due', 150.3)->assertJsonCount(2, 'items');
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame('unpaid', Payment::first()->status);
        $this->assertSame('150.30', Invoice::first()->total);
        $this->assertNull(SaleItem::first()->product_id);
        foreach (['products', 'current_stocks', 'stock_transactions', 'deliveries', 'warehouses'] as $table) $this->assertDatabaseCount($table, 0);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'open')
            ->assertJsonPath('data.0.payment_due_date', '2026-11-20')->assertJsonPath('data.0.sales_person.name', 'Sales Rina');
        $this->assertSame($response->json('invoice_number'), Invoice::first()->invoice_number);
        $this->getJson('/api/sales?search=Sales%20Rina')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_due_today_remains_open_and_unpaid_past_due_becomes_overdue(): void
    {
        $data = $this->payload(); $data['due_date'] = '2026-11-12';
        $this->postJson('/api/sales/non-product-invoices', $data)->assertCreated()->assertJsonPath('payment_status', 'open');
        $this->assertFalse(Invoice::first()->isOverdue());
        $this->travel(1)->days();
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'overdue');
        $this->assertTrue(Invoice::first()->isOverdue());
    }

    public function test_partial_full_and_cancelled_payments_produce_correct_balance(): void
    {
        $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertCreated();
        $sale = Sale::first();
        $sale->update(['status' => 'completed']);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'open');
        Payment::first()->update(['status' => 'paid', 'amount' => 50]);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.balance_due', 100.3)->assertJsonPath('data.0.payment_status', 'open');
        $this->travelTo(now()->setDate(2026, 11, 21));
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'overdue');
        Payment::create(['payable_type' => Sale::class, 'payable_id' => $sale->id, 'amount' => 100.30, 'status' => 'paid']);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'paid')->assertJsonPath('data.0.balance_due', 0);
        Payment::where('amount', 100.30)->update(['status' => 'cancelled']);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'overdue')->assertJsonPath('data.0.balance_due', 100.3);
        $sale->update(['status' => 'cancelled']);
        $this->getJson('/api/sales')->assertOk()->assertJsonPath('data.0.payment_status', 'cancelled');
    }

    public function test_scheduled_dp_shows_projected_balance_without_recording_money_as_paid(): void
    {
        $sale = Sale::create(['invoice_number' => 'INV-PRJ-DP', 'customer_name' => 'Client One',
            'status' => 'pending', 'total_amount' => 535522500, 'grand_total' => 594429975]);
        $dp = $sale->payments()->create(['payment_type' => 'dp', 'amount' => 178328992.50, 'status' => 'unpaid']);
        $sale->payments()->create(['payment_type' => 'full', 'amount' => 416100982.50, 'status' => 'unpaid']);

        $this->getJson('/api/sales')->assertOk()
            ->assertJsonPath('data.0.scheduled_down_payment', 178328992.5)
            ->assertJsonPath('data.0.down_payment_percentage', 30)
            ->assertJsonPath('data.0.balance_after_down_payment', 416100982.5)
            ->assertJsonPath('data.0.amount_paid', 0)
            ->assertJsonPath('data.0.balance_due', 594429975)
            ->assertJsonPath('data.0.payment_status', 'open');
        $this->assertSame('unpaid', $dp->fresh()->status);

        $dp->update(['status' => 'paid']);
        $this->getJson('/api/sales')->assertOk()
            ->assertJsonPath('data.0.scheduled_down_payment', 0)
            ->assertJsonPath('data.0.balance_after_down_payment', null)
            ->assertJsonPath('data.0.amount_paid', 178328992.5)
            ->assertJsonPath('data.0.balance_due', 416100982.5);

        $dp->update(['status' => 'cancelled']);
        $this->getJson('/api/sales')->assertOk()
            ->assertJsonPath('data.0.scheduled_down_payment', 0)
            ->assertJsonPath('data.0.balance_due', 594429975);
    }

    public function test_invoice_accepts_other_recipient_and_uses_unique_numbers(): void
    {
        $data = $this->payload(); unset($data['customer_id']);
        $data['customer_name'] = 'Other recipient';
        $a = $this->postJson('/api/sales/non-product-invoices', $data)->assertCreated()->assertJsonPath('customer_name', 'Other recipient');
        $b = $this->postJson('/api/sales/non-product-invoices', $data)->assertCreated();
        $this->assertNotSame($a->json('invoice_number'), $b->json('invoice_number'));
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_invalid_dates_amounts_products_and_inactive_sales_are_rejected_without_writes(): void
    {
        $data = $this->payload(); $data['due_date'] = '2026-11-01';
        $this->postJson('/api/sales/non-product-invoices', $data)->assertUnprocessable();
        $data = $this->payload(); $data['items'][0]['amount'] = -1;
        $this->postJson('/api/sales/non-product-invoices', $data)->assertUnprocessable();
        $data = $this->payload(); $data['items'][0]['product_id'] = 10;
        $this->postJson('/api/sales/non-product-invoices', $data)->assertUnprocessable();
        SalesPerson::first()->update(['active' => false]);
        $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertUnprocessable();
        foreach (['sales', 'sale_items', 'invoices', 'payments'] as $table) $this->assertDatabaseCount($table, 0);
    }

    public function test_viewer_cannot_create_invoices_and_service_documents_cannot_mutate_stock_via_sales(): void
    {
        $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertCreated();
        $id = Sale::first()->id;
        $this->putJson('/api/sales/'.$id, ['status' => 'completed'])->assertUnprocessable();
        $this->deleteJson('/api/sales/'.$id)->assertUnprocessable();
        $this->actingAs(new User(['email' => 'billing@example.test', 'role' => 'viewer']), 'sanctum');
        $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertForbidden();
    }

    public function test_invoice_pdf_html_renders_service_description_without_a_product(): void
    {
        $this->postJson('/api/sales/non-product-invoices', $this->payload())->assertCreated();
        $invoice = Invoice::with('sale.items.product', 'sale.salesPerson', 'sale.user')->first();
        $html = view('invoices.pdf', ['invoice' => $invoice, 'sale' => $invoice->sale])->render();
        $this->assertStringContainsString('Consulting', $html);
        $this->assertStringContainsString('Sales Rina', $html);
    }
}
