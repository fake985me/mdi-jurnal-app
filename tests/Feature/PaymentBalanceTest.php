<?php

namespace Tests\Feature;

use App\Models\{User, Sale, SaleItem, Invoice, Payment, BankAccount, TaxRate, Purchase, PurchaseItem, Warehouse};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class PaymentBalanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['payments@example.test']]);
        DB::purge('sqlite');
        foreach ([User::class, Sale::class, SaleItem::class, Invoice::class, Payment::class, BankAccount::class,
            TaxRate::class, Purchase::class, PurchaseItem::class, Warehouse::class] as $class) {
            $model = new $class;
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_unique([...$model->getFillable(), 'deleted_at']) as $column) {
                    if (!in_array($column, ['id', 'created_at', 'updated_at'])) $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
        $this->actingAs(User::create(['name' => 'Payments', 'email' => 'payments@example.test', 'role' => 'superadmin']), 'sanctum');
        TaxRate::create(['name' => 'PPN', 'code' => 'ppn', 'rate' => 11, 'is_active' => true]);
    }

    private function invoice(): array
    {
        $sale = Sale::create(['invoice_number' => 'INV-DP', 'customer_name' => 'Client', 'status' => 'pending', 'total_amount' => 1000, 'grand_total' => 1000]);
        Invoice::create(['sale_id' => $sale->id, 'invoice_number' => 'INV-DP', 'total' => 1000, 'status' => 'sent']);
        $payment = $sale->payments()->create(['payment_type' => 'full', 'amount' => 1000, 'status' => 'unpaid', 'tax_type' => 'ppn', 'tax_rate' => 11, 'tax_amount' => 110]);
        return [$sale, $payment];
    }

    public function test_accounting_list_shows_purchase_invoice_total_for_full_and_partial_payments(): void
    {
        $purchase = Purchase::create(['po_number' => 'PO-TOTAL', 'supplier_name' => 'Supplier',
            'status' => 'paid', 'transaction_type' => 'purchase', 'total_amount' => 450000000]);
        $payment = $purchase->payments()->create(['payment_type' => 'full', 'amount' => 450000000,
            'tax_rate' => 11, 'tax_amount' => 49500000, 'status' => 'paid']);

        $this->getJson('/api/payments?payable_type=purchase')->assertOk()
            ->assertJsonPath('data.0.invoice_total', 499500000)
            ->assertJsonPath('data.0.amount', '450000000.00');
        $this->getJson('/api/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('invoice_total', 499500000)
            ->assertJsonPath('amount', '450000000.00');

        $payment->update(['payment_type' => 'dp', 'amount' => 150000000, 'tax_amount' => 16500000]);
        $this->getJson('/api/payments?payable_type=purchase')->assertOk()
            ->assertJsonPath('data.0.invoice_total', 499500000)
            ->assertJsonPath('data.0.amount', '150000000.00');
        $this->getJson('/api/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('invoice_total', 499500000)
            ->assertJsonPath('amount', '150000000.00');

        $payment->update(['tax_rate' => 0, 'tax_amount' => 0]);
        $this->getJson('/api/payments?payable_type=purchase')->assertOk()
            ->assertJsonPath('data.0.invoice_total', 450000000);
    }

    public function test_accounting_list_shows_sale_total_and_handles_missing_parent(): void
    {
        [$sale, $payment] = $this->invoice();
        $sale->update(['grand_total' => 1110, 'total_amount' => 1000]);
        $this->getJson('/api/payments?payable_type=sale')->assertOk()
            ->assertJsonPath('data.0.invoice_total', 1110);
        $this->getJson('/api/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('invoice_total', 1110);

        $payment->update(['payable_id' => 999999]);
        $this->getJson('/api/payments?payable_type=sale')->assertOk()
            ->assertJsonPath('data.0.invoice_total', null);
    }

    private function balance(Sale $sale, float $expected): Payment
    {
        $balances = $sale->payments()->where('status', 'unpaid')->where('payment_type', 'full')->get();
        $this->assertCount(1, $balances);
        $this->assertEquals($expected, (float) $balances[0]->amount);
        return $balances[0];
    }

    public function test_accounting_collapses_dp_and_scheduled_balance_before_pagination_without_losing_history(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'unpaid'])->assertOk();
        $balance = $this->balance($sale, 700);

        $this->getJson('/api/payments?invoice_view=1&per_page=1')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('last_page', 1)
            ->assertJsonPath('data.0.id', $dp->id)
            ->assertJsonPath('data.0.payment_balance.paid', 0)
            ->assertJsonPath('data.0.payment_balance.remaining', 1000);
        $this->getJson('/api/payments')->assertOk()->assertJsonPath('total', 2);

        $this->putJson('/api/payments/'.$dp->id, ['status' => 'paid'])->assertOk();
        $this->getJson('/api/payments?invoice_view=1&per_page=1')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $dp->id)
            ->assertJsonPath('data.0.payment_balance.paid', 300)
            ->assertJsonPath('data.0.payment_balance.remaining', 700);
        $this->getJson('/api/payments?invoice_view=1&status=unpaid')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $balance->id);
        $this->getJson('/api/payments?invoice_view=1&status=paid')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $dp->id);
        $billing = app(\App\Services\SalePaymentStatus::class)->append($sale->fresh());
        $this->assertEquals(300, $billing->amount_paid);
        $this->assertEquals(700, $billing->balance_due);

        $this->putJson('/api/payments/'.$dp->id, ['status' => 'cancelled'])->assertOk();
        $this->getJson('/api/payments?invoice_view=1&status=unpaid')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $balance->id)
            ->assertJsonPath('data.0.payment_balance.remaining', 1000);
    }

    public function test_paid_dp_creates_balance_and_adjustments_recalculate_without_marking_invoice_paid(): void
    {
        [$sale, $dp] = $this->invoice();
        foreach ([300, 400, 500, 375.25] as $amount) {
            $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => $amount, 'status' => 'paid'])->assertOk();
            $balance = $this->balance($sale, 1000 - $amount);
            $this->assertEquals(round((1000 - $amount) * .11, 2), (float) $balance->tax_amount);
            $this->assertSame('pending', $sale->fresh()->status);
            $this->assertSame('sent', $sale->invoice->fresh()->status);
        }
        $this->getJson('/api/payments/'.$dp->id)->assertOk()->assertJsonPath('payment_balance.total', 1000)
            ->assertJsonPath('payment_balance.remaining', 624.75);
        $balance = $this->balance($sale, 624.75);
        $this->putJson('/api/payments/'.$balance->id, ['status' => 'paid'])->assertOk();
        $this->assertSame('paid', $sale->invoice->fresh()->status);
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertEquals(1000, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
    }

    public function test_installments_cancellation_and_deletion_restore_only_the_unpaid_balance(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])->assertOk();
        $installment = $this->balance($sale, 700);
        $this->putJson('/api/payments/'.$installment->id, ['payment_type' => 'termin', 'amount' => 250, 'status' => 'paid'])->assertOk();
        $this->balance($sale, 450);
        $this->putJson('/api/payments/'.$dp->id, ['status' => 'cancelled'])->assertOk();
        $this->balance($sale, 750);
        $this->deleteJson('/api/payments/'.$installment->id)->assertOk();
        $this->balance($sale, 1000);
    }

    public function test_new_dp_can_replace_an_existing_full_unpaid_schedule_without_double_counting_it(): void
    {
        [$sale] = $this->invoice();
        $this->postJson('/api/payments', ['payable_type' => 'sale', 'payable_id' => $sale->id,
            'payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])->assertCreated();
        $this->balance($sale, 700);
        $this->postJson('/api/payments', ['payable_type' => 'sale', 'payable_id' => $sale->id,
            'payment_type' => 'termin', 'amount' => 701, 'status' => 'paid'])->assertUnprocessable();
        $this->balance($sale, 700);
    }

    public function test_unpaid_dp_is_reserved_but_does_not_reduce_the_paid_balance(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'unpaid'])->assertOk();
        $this->balance($sale, 700);
        $this->getJson('/api/payments/'.$dp->id)->assertJsonPath('payment_balance.paid', 0)->assertJsonPath('payment_balance.remaining', 1000);
        $this->putJson('/api/payments/'.$dp->id, ['status' => 'paid'])->assertOk();
        $this->balance($sale, 700);
    }

    public function test_partial_purchase_payment_does_not_trigger_stock_receipt(): void
    {
        $purchase = Purchase::create(['po_number' => 'PO-DP', 'status' => 'unpaid', 'transaction_type' => 'purchase', 'total_amount' => 1000]);
        $payment = $purchase->payments()->create(['payment_type' => 'full', 'amount' => 1000, 'status' => 'unpaid']);
        $this->putJson('/api/payments/'.$payment->id, ['payment_type' => 'dp', 'amount' => 400, 'status' => 'paid'])->assertOk();
        $this->assertSame('unpaid', $purchase->fresh()->status);
        $this->assertEquals(600, (float) $purchase->payments()->where('status', 'unpaid')->sum('amount'));
    }

    public function test_currency_rounding_and_reserved_manual_installments_are_preserved(): void
    {
        [$sale, $dp] = $this->invoice();
        $sale->update(['grand_total' => 100.01, 'total_amount' => 100.01]);
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 33.34, 'status' => 'paid'])->assertOk();
        $balance = $this->balance($sale, 66.67);
        $this->postJson('/api/payments', ['payable_type' => 'sale', 'payable_id' => $sale->id,
            'payment_type' => 'termin', 'amount' => 20, 'status' => 'unpaid'])->assertCreated();
        $this->balance($sale, 46.67);
        $this->putJson('/api/payments/'.$dp->id, ['amount' => 81])->assertUnprocessable();
        $this->balance($sale, 46.67);
        $this->putJson('/api/payments/'.$dp->id, ['amount' => 40])->assertOk();
        $this->balance($sale, 40.01);
        $this->assertEquals(20, (float) $sale->payments()->where('payment_type', 'termin')->first()->amount);
    }

    public function test_clearing_tax_on_dp_updates_tax_amounts_and_subsequent_balance(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 400, 'status' => 'paid', 'tax_type' => null])
            ->assertOk()->assertJsonPath('tax_type', null)->assertJsonPath('tax_amount', '0.00');
        $this->assertEquals(0, (float) $this->balance($sale, 600)->tax_amount);
    }

    public function test_settlement_preserves_paid_dp_and_pays_only_the_remaining_amount(): void
    {
        [$sale, $dp] = $this->invoice();
        $sale->update(['grand_total' => 10600500, 'total_amount' => 10600500]);
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 3180150, 'status' => 'paid'])->assertOk();
        $balance = $this->balance($sale, 7420350);
        $this->postJson('/api/payments/'.$dp->id.'/settle', ['amount' => 7420350, 'payment_date' => '2026-12-02', 'method' => 'Transfer'])
            ->assertOk()->assertJsonPath('id', $balance->id)->assertJsonPath('status', 'paid');
        $this->assertSame('dp', $dp->fresh()->payment_type);
        $this->assertEquals(3180150, (float) $dp->fresh()->amount);
        $this->assertSame('paid', $dp->fresh()->status);
        $this->assertEquals(10600500, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
        $this->assertSame('paid', $sale->invoice->fresh()->status);
        $this->postJson('/api/payments/'.$dp->id.'/settle', ['amount' => 7420350, 'payment_date' => '2026-12-02'])->assertUnprocessable();
        $this->assertEquals(10600500, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
    }

    public function test_paid_dp_cannot_be_overwritten_as_full_and_stale_settlement_is_rejected(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])->assertOk();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'full', 'amount' => 1000])->assertUnprocessable();
        $this->postJson('/api/payments/'.$dp->id.'/settle', ['amount' => 1000, 'payment_date' => '2026-12-02'])->assertUnprocessable();
        $this->balance($sale, 700);
        $this->assertEquals(300, (float) $dp->fresh()->amount);
    }

    public function test_final_settlement_replaces_future_unpaid_installments_but_preserves_paid_history(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])->assertOk();
        $planned = $sale->payments()->create(['payment_type' => 'termin', 'amount' => 200, 'status' => 'unpaid']);
        $this->postJson('/api/payments/'.$dp->id.'/settle', ['amount' => 700, 'payment_date' => '2026-12-02'])->assertOk();
        $this->assertSame('cancelled', $planned->fresh()->status);
        $this->assertEquals(200, (float) $planned->fresh()->amount);
        $this->assertEquals(1000, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
    }

    public function test_existing_unpaid_dp_cannot_be_duplicated_by_converting_the_balance_to_a_paid_dp(): void
    {
        [$sale, $dp] = $this->invoice();
        $this->putJson('/api/payments/'.$dp->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'unpaid'])->assertOk();
        $balance = $this->balance($sale, 700);
        $this->getJson('/api/payments/'.$balance->id)->assertOk()->assertJsonPath('payment_balance.existing_down_payment.id', $dp->id);
        $this->putJson('/api/payments/'.$balance->id, ['payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])
            ->assertUnprocessable()->assertJsonPath('existing_payment_id', $dp->id);
        $this->assertEquals(0, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
        $this->assertSame('full', $balance->fresh()->payment_type);
        $this->putJson('/api/payments/'.$dp->id, ['status' => 'paid'])->assertOk();
        $this->balance($sale, 700);
        $this->postJson('/api/payments', ['payable_type' => 'sale', 'payable_id' => $sale->id,
            'payment_type' => 'dp', 'amount' => 300, 'status' => 'paid'])->assertUnprocessable();
        $this->assertEquals(300, (float) $sale->payments()->where('status', 'paid')->sum('amount'));
    }
}
