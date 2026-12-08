<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CurrentStock;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseInventoryCorrectionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseInventoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['inventory@example.test']]);
        DB::purge('sqlite');
        Storage::fake('local');
        foreach ([new User, new Product, new Warehouse, new Purchase, new PurchaseItem, new Payment, new Asset, new CurrentStock, new StockTransaction] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_unique([...$model->getFillable(), 'deleted_at']) as $column) {
                    if (! in_array($column, ['id', 'created_at', 'updated_at'])) {
                        $table->string($column)->nullable();
                    }
                }
                $table->timestamps();
            });
        }
        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asset_id');
        });
        $this->actingAs(User::create(['name' => 'Inventory', 'email' => 'inventory@example.test', 'role' => 'superadmin']), 'sanctum');
        Warehouse::create(['name' => 'Main warehouse', 'is_default' => true, 'is_active' => true]);
        Product::create(['title' => 'H660GM', 'stock' => 10]);
        CurrentStock::create(['product_id' => 1, 'warehouse_id' => 1, 'quantity' => 10]);
    }

    private function purchase(bool $asset, int $quantity, string $status = 'paid'): Purchase
    {
        $purchase = Purchase::create(['po_number' => 'PO-INVENTORY', 'transaction_type' => 'order', 'warehouse_id' => 1,
            'is_for_asset' => $asset, 'status' => $status, 'total_amount' => $quantity * 450000, 'order_date' => '2026-12-07']);
        $item = $purchase->items()->create(['product_id' => 1, 'quantity' => $quantity, 'unit_price' => 450000,
            'subtotal' => $quantity * 450000, 'is_for_asset' => $asset]);
        $purchase->payments()->create(['payment_type' => 'full', 'amount' => $quantity * 450000, 'status' => $status]);
        if ($asset) {
            for ($index = 0; $index < $quantity; $index++) {
                Asset::create(['asset_code' => 'AST-TEST-'.$index,
                    'purchase_item_id' => $item->id, 'product_id' => 1, 'name' => 'H660GM', 'status' => 'active',
                    'purchase_price' => 450000, 'current_value' => 450000, 'depreciation_method' => 'none']);
            }
        }

        return $purchase;
    }

    public function test_normal_paid_purchase_receives_1000_units_once_and_cancellation_and_repayment_restore_exact_quantities(): void
    {
        $purchase = $this->purchase(false, 1000, 'unpaid');
        $payment = $purchase->payments()->firstOrFail();
        foreach ([1, 2] as $attempt) {
            $this->putJson('/api/payments/'.$payment->id, ['status' => 'paid'])->assertOk();
            $this->assertEquals(1010, Product::find(1)->stock);
            $this->assertEquals(1010, CurrentStock::first()->quantity);
            $this->assertDatabaseCount('stock_transactions', 1);
        }
        $this->assertDatabaseHas('stock_transactions', ['transaction_type' => 'in', 'quantity' => 1000,
            'reference_type' => 'purchase', 'reference_id' => $purchase->id]);
        $this->putJson('/api/payments/'.$payment->id, ['status' => 'cancelled'])->assertOk();
        $this->assertEquals(10, Product::find(1)->stock);
        $this->assertEquals(10, CurrentStock::first()->quantity);
        $this->putJson('/api/payments/'.$payment->id, ['status' => 'paid'])->assertOk();
        $this->assertEquals(1010, Product::find(1)->stock);
        $this->assertDatabaseCount('stock_transactions', 3);
    }

    public function test_asset_correction_archives_assets_creates_incoming_history_and_is_repeatable_without_duplicate_stock(): void
    {
        $purchase = $this->purchase(true, 3);
        $service = app(PurchaseInventoryCorrectionService::class);
        $this->assertSame(3, $service->preview($purchase)['asset_count']);
        $this->assertEquals(10, Product::find(1)->stock);
        $result = $service->apply($purchase, 'Should have been resale inventory');
        Storage::disk('local')->assertExists($result['archive']);
        $backup = json_decode(Storage::disk('local')->get($result['archive']), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(3, $backup['assets']);
        $this->assertDatabaseCount('assets', 0);
        $this->assertEquals(13, Product::find(1)->stock);
        $this->assertEquals(13, CurrentStock::first()->quantity);
        $this->assertFalse((bool) $purchase->fresh()->is_for_asset);
        $this->assertSame('paid', $purchase->payments()->first()->status);
        $this->assertTrue($service->apply($purchase, 'Repeated run')['already_inventory']);
        $this->assertEquals(13, Product::find(1)->stock);
        $this->assertDatabaseCount('stock_transactions', 1);
    }

    public function test_depreciated_or_assigned_assets_cannot_be_reclassified_and_leave_all_data_intact(): void
    {
        $purchase = $this->purchase(true, 3);
        DB::table('asset_depreciations')->insert(['asset_id' => Asset::first()->id]);
        try {
            app(PurchaseInventoryCorrectionService::class)->apply($purchase, 'Must be refused');
            $this->fail('Expected used assets to be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('penyusutan', $error->getMessage());
        }
        DB::table('asset_depreciations')->delete();
        Asset::first()->update(['assigned_to' => 'Employee']);
        try {
            app(PurchaseInventoryCorrectionService::class)->apply($purchase, 'Must also be refused');
            $this->fail('Expected assigned assets to be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('identitas', $error->getMessage());
        }
        $this->assertDatabaseCount('assets', 3);
        $this->assertDatabaseCount('stock_transactions', 0);
        $this->assertEquals(10, Product::find(1)->stock);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_cli_correction_records_explicit_audit_user_without_a_logged_in_session(): void
    {
        $purchase = $this->purchase(true, 3);
        auth()->forgetGuards();
        $this->assertNull(auth()->id());
        $this->artisan('purchases:correct-inventory', ['purchase' => $purchase->id, '--apply' => true,
            '--reason' => 'Confirmed resale inventory', '--user' => 1])->assertSuccessful();
        $this->assertDatabaseHas('stock_transactions', ['user_id' => 1, 'quantity' => 3, 'reference_type' => 'purchase']);
        $this->assertEquals(13, Product::find(1)->stock);
    }
}
