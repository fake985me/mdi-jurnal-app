<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\PaymentController;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class PurchaseTypesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'purchases' => ['po_number', 'transaction_type', 'supplier_id', 'supplier_name', 'supplier_address', 'supplier_phone', 'warehouse_id', 'order_date', 'received_date', 'status', 'is_for_asset', 'notes', 'user_id', 'total_amount'],
            'payments' => ['payable_type', 'payable_id', 'payment_type', 'amount', 'payment_date', 'method', 'status', 'reference_number', 'notes', 'user_id', 'bank_account_id'],
            'bank_accounts' => ['bank_name', 'account_number'],
            'products' => ['title', 'deleted_at'],
            'suppliers' => ['name', 'company'],
            'warehouses' => ['name', 'is_default'],
            'users' => ['name'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $schema) use ($columns) {
                $schema->id();
                foreach ($columns as $column) {
                    if (in_array($column, ['amount', 'total_amount', 'quantity', 'unit_price', 'subtotal'])) {
                        $schema->decimal($column, 15, 2)->nullable();
                    } else {
                        $schema->string($column)->nullable();
                    }
                }
                $schema->timestamps();
            });
        }
        (require database_path('migrations/2024_01_01_000008_create_purchase_items_table.php'))->up();
        (require database_path('migrations/2026_11_24_000001_allow_manual_purchase_items.php'))->up();
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        $user = new User;
        $user->id = 1;
        $this->actingAs($user);
    }

    private function createPurchase(?string $type, string $number): array
    {
        $data = ['po_number' => $number, 'supplier_name' => 'Supplier', 'order_date' => '2026-10-19',
            'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 500]]];
        if ($type !== null) $data['transaction_type'] = $type;
        $response = app(PurchaseController::class)->store(Request::create('/api/purchases', 'POST', $data));
        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        return $response->getData(true);
    }

    public function test_four_types_persist_and_only_orders_and_invoices_create_payments(): void
    {
        foreach (['request', 'quotation', 'order', 'invoice'] as $type) {
            $purchase = $this->createPurchase($type, $type.'-1');
            $this->assertSame($type, $purchase['transaction_type']);
            $this->assertEquals(1000, $purchase['total_amount']);
            $this->assertSame(in_array($type, ['order', 'invoice']) ? 1 : 0,
                DB::table('payments')->where('payable_id', $purchase['id'])->count());
        }
        $this->assertSame('order', $this->createPurchase(null, 'legacy')['transaction_type']);
    }

    public function test_type_filter_and_summary_cover_all_filtered_pages(): void
    {
        $this->createPurchase('request', 'PR-1');
        $this->createPurchase('request', 'PR-2');
        $this->createPurchase('order', 'PO-1');
        $data = app(PurchaseController::class)->index(Request::create('/api/purchases', 'GET', [
            'transaction_type' => 'request', 'per_page' => 1, 'end_date' => '2026-10-19',
        ]))->getData(true);
        $this->assertSame(2, $data['total']);
        $this->assertCount(1, $data['data']);
        $this->assertEquals(2, $data['summary']['count']);
        $this->assertEquals(2000, $data['summary']['total']);
    }

    public function test_status_filters_match_payment_summary_and_exclude_preliminary_documents(): void
    {
        foreach (['unpaid', 'partial', 'paid', 'cancelled'] as $status) {
            $p = $this->createPurchase('invoice', $status);
            if ($status === 'cancelled') Purchase::find($p['id'])->update(['status' => 'cancelled']);
            if (in_array($status, ['partial', 'paid'])) {
                DB::table('payments')->where('payable_id', $p['id'])->update(['status' => 'paid', 'amount' => $status === 'partial' ? 250 : 1000]);
            }
        }
        $this->createPurchase('request', 'PR-1');
        foreach (['unpaid', 'partial', 'paid', 'cancelled', 'recorded'] as $status) {
            $response = app(PurchaseController::class)->index(Request::create('/api/purchases', 'GET', ['status' => $status]));
            $this->assertSame(200, $response->getStatusCode(), $response->getContent());
            $data = $response->getData(true);
            $this->assertSame(1, $data['total'], $status);
            if (in_array($status, ['unpaid', 'partial', 'paid'])) $this->assertSame($status, $data['data'][0]['payment_status']);
        }
    }

    public function test_preliminary_documents_cannot_receive_payments(): void
    {
        foreach (['request', 'quotation'] as $type) {
            $purchase = $this->createPurchase($type, $type);
            $response = app(PaymentController::class)->store(Request::create('/api/payments', 'POST', [
                'payable_type' => 'purchase', 'payable_id' => $purchase['id'], 'payment_type' => 'full', 'amount' => 1000,
            ]));
            $this->assertSame(422, $response->getStatusCode());
        }
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_manual_and_catalog_items_share_a_purchase_without_creating_products(): void
    {
        $response = app(PurchaseController::class)->store(Request::create('/api/purchases', 'POST', [
            'po_number' => 'MANUAL-1', 'supplier_name' => 'Supplier', 'order_date' => '2026-11-24',
            'items' => [
                ['description' => 'Custom cable', 'quantity' => 2, 'unit_price' => 150],
                ['product_id' => 1, 'quantity' => 1, 'unit_price' => 500],
            ],
        ]));
        $this->assertSame(201, $response->getStatusCode(), $response->getContent());
        $data = $response->getData(true);
        $this->assertEquals(800, $data['total_amount']);
        $this->assertNull($data['items'][0]['product_id']);
        $this->assertSame('Custom cable', $data['items'][0]['description']);
        $this->assertNull($data['items'][0]['product']);
        $this->assertSame('Router', $data['items'][1]['product']['title']);
        $this->assertSame(1, DB::table('products')->count());
        $this->assertEquals(800, DB::table('payments')->where('payable_id', $data['id'])->value('amount'));
        $detail = app(PurchaseController::class)->show($data['id'])->getData(true);
        $this->assertSame('Custom cable', $detail['items'][0]['description']);

        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('addStock')->once()->with(1, 1, 'purchase', $data['id'], \Mockery::type('string'), null);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'purchase_cancelled', $data['id'], \Mockery::type('string'), null);
        $controller = new class($stock) extends PaymentController {
            public function sync(\App\Models\Payment $payment, string $old): void { $this->syncParentStatus($payment, $old); }
        };
        $payment = \App\Models\Payment::first();
        $payment->update(['status' => 'paid']);
        $controller->sync($payment, 'unpaid');
        $this->assertSame('paid', Purchase::find($data['id'])->status);
        $payment->update(['status' => 'cancelled']);
        $controller->sync($payment, 'paid');
        $this->assertSame('unpaid', Purchase::find($data['id'])->status);
        $this->assertSame(200, app(PurchaseController::class)->destroy($data['id'])->getStatusCode());
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_purchase_item_requires_a_product_or_manual_name(): void
    {
        foreach ([[], ['description' => ''], ['product_id' => 999]] as $item) {
            try {
                app(PurchaseController::class)->store(Request::create('/api/purchases', 'POST', [
                    'po_number' => 'INVALID', 'supplier_name' => 'Supplier', 'order_date' => '2026-11-24',
                    'items' => [$item + ['quantity' => 1, 'unit_price' => 100]],
                ]));
                $this->fail('Invalid item was accepted.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('items.0.product_id', $exception->errors());
            }
        }
        $this->assertSame(0, DB::table('purchases')->count());
    }

    public function test_deleting_a_paid_manual_purchase_does_not_touch_product_stock(): void
    {
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldNotReceive('addStock');
        $stock->shouldNotReceive('deductStock');
        $controller = new PurchaseController($stock);
        $response = $controller->store(Request::create('/api/purchases', 'POST', [
            'po_number' => 'MANUAL-DELETE', 'supplier_name' => 'Supplier', 'order_date' => '2026-11-24',
            'items' => [['description' => 'Office supplies', 'quantity' => 1, 'unit_price' => 100]],
        ]));
        $this->assertSame(201, $response->getStatusCode());
        $id = $response->getData(true)['id'];
        Purchase::find($id)->update(['status' => 'paid']);
        $this->assertSame(200, $controller->destroy($id)->getStatusCode());
        $this->assertSame(0, DB::table('purchase_items')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_manual_asset_purchase_keeps_its_name_without_creating_a_product(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            foreach (['asset_code', 'name', 'product_id', 'purchase_item_id', 'category', 'brand', 'model',
                'condition', 'status', 'purchase_date', 'purchase_price', 'current_value'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        $response = app(PurchaseController::class)->store(Request::create('/api/purchases', 'POST', [
            'po_number' => 'MANUAL-ASSET', 'supplier_name' => 'Supplier', 'order_date' => '2026-11-24', 'is_for_asset' => true,
            'items' => [['description' => 'Office chair', 'quantity' => 2, 'unit_price' => 100]],
        ]));
        $this->assertSame(201, $response->getStatusCode());
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldNotReceive('addStock');
        $controller = new class($stock) extends PaymentController {
            public function sync(\App\Models\Payment $payment): void { $this->syncParentStatus($payment, 'unpaid'); }
        };
        $payment = \App\Models\Payment::first();
        $payment->update(['status' => 'paid']);
        $controller->sync($payment);
        $this->assertSame(2, DB::table('assets')->where('name', 'Office chair')->whereNull('product_id')->count());
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_payment_detail_includes_purchased_items_and_payment_metadata(): void
    {
        $response = app(PurchaseController::class)->store(Request::create('/api/purchases', 'POST', [
            'po_number' => 'PO-DETAIL', 'supplier_name' => 'Supplier Detail', 'order_date' => '2026-11-24',
            'items' => [
                ['product_id' => 1, 'quantity' => 2, 'unit_price' => 500],
                ['description' => 'Custom cable', 'quantity' => 3, 'unit_price' => 150],
            ],
        ]));
        $this->assertSame(201, $response->getStatusCode());
        DB::table('bank_accounts')->insert(['id' => 1, 'bank_name' => 'Test Bank', 'account_number' => '123456']);
        DB::table('users')->insert(['id' => 1, 'name' => 'Administrator']);
        $payment = \App\Models\Payment::first();
        $payment->update(['bank_account_id' => 1, 'payment_type' => 'dp', 'amount' => 200]);
        $response = app(PaymentController::class)->show($payment);
        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true);
        $this->assertSame('purchase', $data['payable_type_label']);
        $this->assertSame('PO-DETAIL', $data['payable_reference']);
        $this->assertSame('Supplier Detail', $data['payable_party']);
        $this->assertSame('Test Bank', $data['bank_account']['bank_name']);
        $this->assertSame('Administrator', $data['user']['name']);
        $this->assertEquals(200, $data['amount']);
        $this->assertEquals(1450, $data['payable']['total_amount']);
        $this->assertCount(2, $data['payable']['items']);
        $this->assertSame('Router', $data['payable']['items'][0]['product']['title']);
        $this->assertSame(2, $data['payable']['items'][0]['quantity']);
        $this->assertSame('Custom cable', $data['payable']['items'][1]['description']);
        $this->assertNull($data['payable']['items'][1]['product']);
        $this->assertEquals(450, $data['payable']['items'][1]['subtotal']);
    }
}
