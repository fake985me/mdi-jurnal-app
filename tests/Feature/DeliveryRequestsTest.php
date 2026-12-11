<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\DeliveryRequestController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class DeliveryRequestsTest extends TestCase
{
    private function lendingSerialFixture(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router Pinjaman', 'sku' => 'LND-RTR', 'stock' => 10]);
        DB::table('lendings')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 2, 'status' => 'borrowed',
            'lending_code' => 'LND-SERIAL-1', 'borrower_name' => 'Peminjam', 'borrower_contact' => '081234']);
        $this->inspectionUser();
    }

    public function test_lending_serials_save_and_print_without_moving_stock_or_creating_warranties(): void
    {
        $this->lendingSerialFixture();
        $this->getJson('/api/lendings/1')->assertOk()->assertJsonPath('serials_editable', true)->assertJsonPath('shipping_status', 'preparing');
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => [' 000001 ', '000002'], 'product_numbers' => ['000-PN-1', null]])
            ->assertOk()->assertJsonPath('serial_numbers', ['000001', '000002'])->assertJsonPath('product_numbers', ['000-PN-1', null]);
        $this->getJson('/api/delivery-requests/lending-1/print-data')->assertOk()
            ->assertJsonPath('totalQuantity', 2)->assertJsonPath('items.0.serial', '000001')->assertJsonPath('items.0.product_number', '000-PN-1')
            ->assertJsonPath('items.1.serial', '000002')->assertJsonPath('items.1.product_number', null);
        $this->getJson('/api/delivery-requests?search=000002')->assertOk()->assertJsonPath('data.0.id', 'lending-1')->assertJsonPath('total', 1);
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['000002', '000001']])->assertOk()->assertJsonPath('product_numbers', [null, '000-PN-1']);
        $this->assertSame('borrowed', DB::table('lendings')->value('status'));
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertSame(0, DB::table('warranties')->count());
        $this->assertSame(0, DB::table('lending_returns')->count());
    }

    public function test_lending_serial_validation_rejects_wrong_quantity_duplicates_and_viewer_writes(): void
    {
        $this->lendingSerialFixture();
        foreach ([['ONE'], ['ONE', 'one'], ['ONE', ' ONE '], ['ONE', ''], ['ONE,TWO', 'THREE']] as $serials) {
            $this->postJson('/api/lendings/1/serials', ['serial_numbers' => $serials])->assertUnprocessable();
        }
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['ONE', 'TWO'], 'product_numbers' => ['PN']])->assertUnprocessable();
        $this->assertNull(\App\Models\Lending::find(1)->serial_numbers);
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['ONE', 'TWO']])->assertOk();
        $this->inspectionUser('viewer');
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['CHANGED', 'TWO']])->assertForbidden();
        $this->assertSame(['ONE', 'TWO'], \App\Models\Lending::find(1)->serial_numbers);
    }

    public function test_lending_serials_are_locked_after_dispatch_or_any_return(): void
    {
        $this->lendingSerialFixture();
        $payload = ['serial_numbers' => ['ONE', 'TWO']];
        $this->postJson('/api/lendings/1/serials', $payload)->assertOk();
        DB::table('delivery_fulfillments')->insert(['request_key' => 'lending-1', 'status' => 'shipped']);
        $this->getJson('/api/lendings/1')->assertOk()->assertJsonPath('serials_editable', false)->assertJsonPath('shipping_status', 'shipped');
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['NEW', 'TWO']])->assertUnprocessable();
        DB::table('delivery_fulfillments')->update(['status' => 'preparing']);
        DB::table('lending_returns')->insert(['lending_id' => 1, 'quantity_returned' => 1, 'condition' => 'good']);
        $this->getJson('/api/lendings/1')->assertOk()->assertJsonPath('serials_editable', false);
        $this->postJson('/api/lendings/1/serials', ['serial_numbers' => ['NEW', 'TWO']])->assertUnprocessable();
        $this->assertSame(['ONE', 'TWO'], \App\Models\Lending::find(1)->serial_numbers);
    }

    public function test_lending_excel_preserves_zeroes_optional_product_numbers_and_rejects_other_products(): void
    {
        $this->lendingSerialFixture();
        $lending = \App\Models\Lending::find(1);
        $template = new \App\Exports\LendingSerialTemplate($lending);
        $this->assertCount(2, $template->array());
        $this->assertSame(['sku', 'product_name', 'quantity', 'serial_number', 'product_number'], $template->headings());
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('lending.csv', "sku,product_name,quantity,serial_number,product_number\nLND-RTR,Router Pinjaman,1,000001,000-PN-1\nLND-RTR,Router Pinjaman,1,000002,\n");
        $this->post('/api/lendings/1/import-serials', ['file' => $file], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('lending.serial_numbers', ['000001', '000002'])->assertJsonPath('lending.product_numbers', ['000-PN-1', null]);
        $this->get('/api/lendings/1/serial-template')->assertOk();
        $bad = \Illuminate\Http\UploadedFile::fake()->createWithContent('other.csv', "sku,serial_number\nWRONG,OTHER-1\nWRONG,OTHER-2\n");
        $this->post('/api/lendings/1/import-serials', ['file' => $bad], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(['000001', '000002'], $lending->fresh()->serial_numbers);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_delivery_product_number_is_nullable_free_text_and_keeps_leading_zeroes(): void
    {
        $delivery = $this->serialDeliveryFixture(3);
        $export = new \App\Exports\DeliverySerialTemplate($delivery);
        $this->assertSame('product_number', $export->headings()[6]);
        $this->assertNotContains('mac_address', $export->headings());
        $import = new \App\Imports\DeliverySerialImport($delivery);
        $import->array([
            ['sku' => 'RTR', 'serial_number' => 'SN-1', 'product_number' => '0000123'],
            ['sku' => 'RTR', 'serial_number' => 'SN-2', 'product_number' => ''],
            ['sku' => 'RTR', 'serial_number' => 'SN-3', 'product_number' => 'Part No. 01/A'],
        ]);
        $this->assertSame([], $import->getErrors());
        $this->assertSame(['0000123', null, 'Part No. 01/A'], DB::table('delivery_items')->orderBy('serial_number')->pluck('product_number')->all());
        $this->assertSame(['0000123', null, 'Part No. 01/A'], array_column(app(\App\Services\DeliveryNoteService::class)->data('sale-1')['items'], 'product_number'));
        $reimport = new \App\Imports\DeliverySerialImport($delivery);
        $reimport->array([['sku' => 'RTR', 'serial_number' => 'SN-1'], ['sku' => 'RTR', 'serial_number' => 'SN-2', 'product_number' => '0']]);
        $this->assertSame([], $reimport->getErrors());
        $this->assertSame('0000123', DB::table('delivery_items')->where('serial_number', 'SN-1')->value('product_number'));
        $this->assertSame('0', DB::table('delivery_items')->where('serial_number', 'SN-2')->value('product_number'));
        (new \App\Imports\DeliverySerialImport($delivery))->array([['sku' => 'RTR', 'serial_number' => 'SN-1', 'product_number' => '   ']]);
        $this->assertNull(DB::table('delivery_items')->where('serial_number', 'SN-1')->value('product_number'));
        $this->assertEquals(3, DB::table('delivery_items')->sum('quantity'));
    }

    public function test_rma_product_numbers_follow_serial_pairs_and_blank_values_remain_null(): void
    {
        $this->bulkInspectionFixture(); $this->inspectionUser();
        $this->postJson('/api/rmas/2/inspect', ['result' => 'replace', 'condition' => 'Rusak total'])->assertOk();
        $shipment = \App\Models\RMAShipment::firstOrFail();
        $import = new \App\Imports\RMAReplacementSerialImport($shipment);
        $badRow = ['sku' => 'RTR', 'damaged_serial_number' => 'OLD-2', 'damage_notes' => 'Rusak', 'serial_number' => 'NEW-2', 'product_number' => str_repeat('A', 256)];
        try {
            $import->array([$badRow, [...$badRow, 'damaged_serial_number' => 'OLD-3', 'serial_number' => 'NEW-3', 'product_number' => null]]);
            $this->fail('Oversized product numbers must be rejected');
        } catch (\RuntimeException $error) {
            $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        }
        $rows = [
            ['sku' => 'RTR', 'product_name' => 'Router', 'damaged_serial_number' => 'OLD-3', 'damage_notes' => 'Rusak', 'serial_number' => 'NEW-3', 'product_number' => null],
            ['sku' => 'RTR', 'product_name' => 'Router', 'damaged_serial_number' => 'OLD-2', 'damage_notes' => 'Rusak', 'serial_number' => 'NEW-2', 'product_number' => '000099'],
        ];
        $headers = array_keys($rows[0]);
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet->getActiveSheet()->fromArray([$headers, ...array_map('array_values', $rows)]);
        $sheet->getActiveSheet()->setCellValueExplicit('G3', '000099', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $path = tempnam(sys_get_temp_dir(), 'rma-products-');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
            \Maatwebsite\Excel\Facades\Excel::import($import, $path, null, \Maatwebsite\Excel\Excel::XLSX);
        } finally { @unlink($path); }
        $this->assertSame(['NEW-2', 'NEW-3'], $shipment->fresh()->serial_numbers);
        $this->assertSame(['000099', null], $shipment->fresh()->product_numbers);
        $this->assertSame('000099', DB::table('delivery_items')->where('serial_number', 'NEW-2')->value('product_number'));
        $this->assertNull(DB::table('delivery_items')->where('serial_number', 'NEW-3')->value('product_number'));
        $template = new \App\Exports\RMAReplacementSerialTemplate($shipment->fresh());
        $this->assertSame('product_number', $template->headings()[6]);
        $this->assertSame('000099', $template->array()[0][6]);
        $this->assertSame('', $template->array()[1][6]);
        $this->assertSame(['000099', null], array_column(app(\App\Services\DeliveryNoteService::class)->data('rma-'.$shipment->id)['items'], 'product_number'));
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/serials', ['damaged_serial_numbers' => ['OLD-2', 'OLD-3'],
            'damage_notes' => 'Rusak', 'serial_numbers' => ['NEW-2', 'NEW-3'], 'product_numbers' => [null, '0']])
            ->assertOk()->assertJsonPath('shipment.product_numbers', [null, '0']);
    }

    public function test_group_excel_product_numbers_round_trip_by_claim_and_can_be_cleared(): void
    {
        $this->rmaGroupFixture();
        $template = new \App\Exports\RMAGroupSerialTemplate(1);
        $this->assertSame('product_number', $template->headings()[7]);
        $rows = array_map(fn ($row) => array_combine($template->headings(), $row), $template->array());
        foreach ($rows as &$row) {
            if ($row['rma_code'] === 'RMA-BULK-2') $row['serial_number'] = str_replace('OLD-', 'NEW-', $row['damaged_serial_number']);
            $row['product_number'] = $row['damaged_serial_number'] === 'OLD-3' ? '' : '000-PN-'.$row['damaged_serial_number'];
        }
        unset($row);
        $import = new \App\Imports\RMAGroupSerialImport(1);
        $import->array(array_reverse($rows));
        $this->assertSame(['000-PN-OLD-2', null], \App\Models\RMAShipment::find(2)->product_numbers);
        $this->assertSame(['000-PN-OLD-1', '000-PN-OLD-2', null, '000-PN-OLD-4'], array_column(app(\App\Services\DeliveryNoteService::class)->data('rmagroup-1')['items'], 'product_number'));
        $withoutNumberColumn = array_map(fn ($row) => collect($row)->except('product_number')->all(), $rows);
        $import->array($withoutNumberColumn);
        $this->assertSame(['000-PN-OLD-2', null], \App\Models\RMAShipment::find(2)->product_numbers);
        $import->array(array_map(fn ($row) => [...$row, 'product_number' => ''], $rows));
        $this->assertSame([null, null], \App\Models\RMAShipment::find(2)->product_numbers);
        $this->assertSame(0, DB::table('delivery_items')->whereNotNull('product_number')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    private function rmaGroupFixture(): array
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        DB::table('rmas')->update(['customer_name' => 'Customer', 'customer_contact' => '081234']);
        $this->postJson('/api/rmas/batch-inspection', ['items' => [
            ['id' => 1, 'result' => 'normal', 'condition' => 'Port sudah diperbaiki'],
            ['id' => 2, 'result' => 'replace', 'condition' => 'Rusak total'],
            ['id' => 3, 'result' => 'normal', 'condition' => 'Adaptor sudah diperbaiki'],
        ]])->assertOk();
        $response = $this->postJson('/api/rma-shipment-groups', ['shipment_ids' => [1, 2, 3]])->assertCreated();
        return $response->json();
    }

    private function rmaGroupSerialItems(): array
    {
        return [
            ['id' => 1, 'damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Port LAN rusak'],
            ['id' => 2, 'damaged_serial_numbers' => ['OLD-2', 'OLD-3'], 'damage_notes' => 'Tidak menyala', 'serial_numbers' => ['NEW-2', 'NEW-3']],
            ['id' => 3, 'damaged_serial_numbers' => ['OLD-4'], 'damage_notes' => 'Adaptor rusak'],
        ];
    }

    public function test_rma_group_is_one_delivery_record_and_one_note_with_all_claims(): void
    {
        $group = $this->rmaGroupFixture();
        $this->assertSame(4, $group['quantity']);
        $this->getJson('/api/rma-shipment-groups/1')->assertOk()->assertJsonCount(3, 'shipments');
        $list = $this->getJson('/api/delivery-requests')->assertOk();
        $this->assertEqualsCanonicalizing(['rmagroup-1', 'sale-1'], array_column($list->json('data'), 'id'));
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => $this->rmaGroupSerialItems(), 'courier' => 'JNE', 'tracking_number' => 'ONE-PARCEL', 'notes' => 'Satu paket untuk tiga klaim'])->assertOk();
        $note = $this->getJson('/api/delivery-requests/rmagroup-1/print-data')->assertOk()
            ->assertJsonPath('totalQuantity', 4)->assertJsonPath('number', 'DN-RMA-GRP-000001')
            ->assertJsonPath('tracking', 'ONE-PARCEL')->assertJsonPath('notes', 'Satu paket untuk tiga klaim');
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], $note->json('damagedSerials'));
        $this->assertStringContainsString('RMA-BULK-2', $note->json('damageNotes'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_group_dispatch_rolls_back_all_members_then_moves_replacement_stock_only_once(): void
    {
        $this->rmaGroupFixture();
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 2, 'rma_shipment', 2, \Mockery::type('string'))->andReturnUsing(function () {
            DB::table('stock_transactions')->insert(['transaction_type' => 'out', 'reference_type' => 'rma_shipment', 'reference_id' => 2, 'product_id' => 1, 'quantity' => 2]);
            return true;
        });
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $url = '/api/delivery-requests/rmagroup-1/status';
        $this->putJson($url, ['status' => 'shipped'])->assertUnprocessable();
        $this->assertSame(3, DB::table('rma_shipments')->where('status', 'pending')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => $this->rmaGroupSerialItems()])->assertOk();
        foreach (['shipped', 'shipped', 'in_transit', 'delivered'] as $status) {
            $this->putJson($url, ['status' => $status, 'tracking_number' => 'ONE-PARCEL', 'courier' => 'JNE'])->assertOk();
        }
        $this->assertSame(3, DB::table('rma_shipments')->where('status', 'delivered')->where('tracking_number', 'ONE-PARCEL')->count());
        $this->assertSame(3, DB::table('rmas')->where('status', 'completed')->count());
        $this->assertSame(1, DB::table('stock_transactions')->count());
        $list = $this->getJson('/api/delivery-requests')->assertOk();
        $this->assertEqualsCanonicalizing(['rmagroup-1', 'sale-1'], array_column($list->json('data'), 'id'));
    }

    public function test_group_serial_save_is_atomic_and_prevents_duplicate_replacement_serials(): void
    {
        $this->rmaGroupFixture();
        $items = $this->rmaGroupSerialItems();
        $items[2]['damaged_serial_numbers'] = ['WRONG'];
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => $items])->assertUnprocessable()->assertJsonValidationErrors('items.2');
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(0, DB::table('returned_items')->count());
        $items = $this->rmaGroupSerialItems(); $items[1]['serial_numbers'] = ['DUPLICATE', 'duplicate'];
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => $items])->assertUnprocessable();
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => array_slice($items, 0, 2)])->assertUnprocessable();
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_group_excel_keeps_rma_identity_and_supports_mixed_repairs_and_replacements(): void
    {
        $this->rmaGroupFixture();
        $export = new \App\Exports\RMAGroupSerialTemplate(1);
        $rows = $export->array();
        $this->assertCount(4, $rows);
        $this->assertSame('RMA-BULK-1', $rows[0][0]);
        foreach ($rows as &$row) {
            if ($row[0] === 'RMA-BULK-2') $row[6] = str_replace('OLD-', 'NEW-', $row[4]);
        }
        unset($row);
        $import = new \App\Imports\RMAGroupSerialImport(1);
        $import->array(array_reverse(array_map(fn ($row) => array_combine($export->headings(), $row), $rows)));
        $this->assertSame(['OLD-1', 'NEW-2', 'NEW-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $this->get('/api/rma-shipment-groups/1/serial-template')->assertOk();
        $this->inspectionUser('viewer');
        $this->postJson('/api/rma-shipment-groups/1/serials', ['items' => $this->rmaGroupSerialItems()])->assertForbidden();
    }

    public function test_grouping_rejects_different_recipients_and_blocks_individual_dispatch(): void
    {
        $this->rmaGroupFixture();
        $this->postJson('/api/rma-shipment-groups', ['shipment_ids' => [1, 2]])->assertUnprocessable();
        $this->postJson('/api/rma-shipments/1/ship', ['courier' => 'JNE', 'tracking_number' => 'BYPASS'])->assertUnprocessable();
        $this->putJson('/api/delivery-requests/rma-1/status', ['status' => 'shipped'])->assertUnprocessable();
        $this->postJson('/api/rma-shipments/1/mark-delivered')->assertUnprocessable();
        DB::table('rma_shipments')->update(['shipment_group_id' => null]);
        DB::table('rma_shipments')->where('id', 3)->update(['recipient_address' => 'Bandung']);
        $this->postJson('/api/rma-shipment-groups', ['shipment_ids' => [1, 2, 3]])->assertUnprocessable();
        $this->assertSame(0, DB::table('rma_shipments')->whereNotNull('shipment_group_id')->count());
        $this->inspectionUser('viewer');
        $this->postJson('/api/rma-shipment-groups', ['shipment_ids' => [1, 2]])->assertForbidden();
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_delivery_list_explains_pending_rmas_and_lists_shipments_after_inspection(): void
    {
        $items = $this->bulkInspectionFixture();
        $this->inspectionUser();
        $before = $this->getJson('/api/delivery-requests')->assertOk()
            ->assertJsonPath('pending_rma_inspections.total', 3)
            ->assertJsonPath('pending_rma_inspections.ids', [1, 2, 3]);
        $this->assertSame(['sale-1'], array_column($before->json('data'), 'id'));
        $this->assertSame(0, DB::table('rma_shipments')->count());
        $this->postJson('/api/rmas/batch-inspection', ['items' => array_map(fn ($item) => collect($item)->except('replacement_serial_numbers')->all(), $items)])->assertOk();
        $after = $this->getJson('/api/delivery-requests')->assertOk()
            ->assertJsonPath('pending_rma_inspections.total', 1)
            ->assertJsonPath('pending_rma_inspections.ids', [3]);
        $ids = array_column($after->json('data'), 'id');
        $this->assertContains('rma-1', $ids);
        $this->assertContains('rma-2', $ids);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_replacement_serials_can_be_deferred_until_shipping_but_dispatch_requires_them(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->postJson('/api/rmas/1/inspect', ['result' => 'replace', 'condition' => 'Tidak menyala'])->assertOk()
            ->assertJsonPath('shipment.damaged_serial_numbers', ['OLD-1'])->assertJsonPath('shipment.damage_notes', 'Tidak menyala');
        $shipment = \App\Models\RMAShipment::firstOrFail();
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->andReturn(true);
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/ship', ['tracking_number' => 'RMA-TRACK', 'courier' => 'JNE'])->assertUnprocessable();
        $this->assertSame('pending', $shipment->fresh()->status);
        $this->assertSame('OLD-1', DB::table('warranties')->orderBy('id')->value('serial_number'));
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/serials', [
            'damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Adaptor rusak, tidak menyala', 'serial_numbers' => ['NEW-1'],
        ])->assertOk()->assertJsonPath('shipment.serial_numbers', ['NEW-1'])->assertJsonPath('shipment.damaged_serial_numbers', ['OLD-1']);
        $this->assertSame('NEW-1', DB::table('warranties')->orderBy('id')->value('serial_number'));
        $this->getJson('/api/warranties?search=NEW-1')->assertOk()->assertJsonPath('data.0.serial_number', 'NEW-1');
        $this->getJson('/api/warranties?search=OLD-1')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/ship', ['tracking_number' => 'RMA-TRACK', 'courier' => 'JNE'])->assertOk();
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/serials', [
            'damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Edit sesudah dikirim', 'serial_numbers' => ['NEW-9'],
        ])->assertUnprocessable();
        $note = app(\App\Services\DeliveryNoteService::class)->data('rma-'.$shipment->id);
        $this->assertSame(['OLD-1'], $note['damagedSerials']);
        $this->assertSame('Adaptor rusak, tidak menyala', $note['damageNotes']);
        $this->assertSame('NEW-1', $note['items'][0]['serial']);
    }

    public function test_repair_requires_original_serial_and_damage_notes_and_never_deducts_replacement_stock(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->postJson('/api/rmas/1/inspect', ['result' => 'normal', 'condition' => 'Sudah diperbaiki'])->assertOk();
        $shipment = \App\Models\RMAShipment::firstOrFail();
        $url = '/api/rma-shipments/'.$shipment->id;
        $this->postJson($url.'/serials', ['damaged_serial_numbers' => [], 'damage_notes' => 'Rusak'])->assertUnprocessable();
        $this->postJson($url.'/serials', ['damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => ' '])->assertUnprocessable();
        $this->postJson($url.'/serials', ['damaged_serial_numbers' => ['WRONG'], 'damage_notes' => 'Rusak'])->assertUnprocessable();
        $this->postJson($url.'/serials', ['damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Rusak', 'serial_numbers' => ['NEW-1']])->assertUnprocessable();
        $shipment->update(['damaged_serial_numbers' => null, 'damage_notes' => null]);
        // The general delivery-status endpoint must enforce the same requirements.
        $this->putJson('/api/delivery-requests/rma-'.$shipment->id.'/status', ['status' => 'in_transit'])->assertUnprocessable();
        $this->assertSame('pending', $shipment->fresh()->status);
        $this->postJson($url.'/serials', ['damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Port LAN putus, sudah disolder'])
            ->assertOk()->assertJsonPath('shipment.serial_numbers', ['OLD-1']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldNotReceive('deductStock');
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $this->postJson($url.'/ship', ['tracking_number' => 'REPAIR-TRACK', 'courier' => 'JNE'])->assertOk();
        $this->assertSame('OLD-1', DB::table('warranties')->orderBy('id')->value('serial_number'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_rma_excel_preserves_original_replacement_pairs_when_rows_are_reordered(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->postJson('/api/rmas/2/inspect', ['result' => 'replace', 'condition' => 'Rusak total'])->assertOk();
        $shipment = \App\Models\RMAShipment::firstOrFail();
        $import = new \App\Imports\RMAReplacementSerialImport($shipment);
        $import->array([
            ['sku' => 'RTR', 'damaged_serial_number' => 'OLD-3', 'damage_notes' => 'Port rusak', 'serial_number' => 'NEW-3'],
            ['sku' => 'RTR', 'damaged_serial_number' => 'OLD-2', 'damage_notes' => 'Port rusak', 'serial_number' => 'NEW-2'],
        ]);
        $this->assertSame(['OLD-2', 'OLD-3'], $shipment->fresh()->damaged_serial_numbers);
        $this->assertSame(['NEW-2', 'NEW-3'], $shipment->fresh()->serial_numbers);
        $this->assertSame(['OLD-1', 'NEW-2', 'NEW-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $template = new \App\Exports\RMAReplacementSerialTemplate($shipment->fresh());
        $this->assertSame('OLD-2', $template->array()[0][3]);
        $this->assertSame('NEW-2', $template->array()[0][5]);
        $before = $shipment->fresh()->getAttributes();
        try {
            $import->array([['sku' => 'RTR', 'serial_number' => 'UNKNOWN']]);
            $this->fail('Old Excel format must not bypass damaged item requirements');
        } catch (\RuntimeException $error) {
            $this->assertSame($before, $shipment->fresh()->getAttributes());
        }
    }

    public function test_rma_repair_excel_returns_the_original_serial_and_requires_damage_description(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->postJson('/api/rmas/1/inspect', ['result' => 'normal', 'condition' => 'Sudah diperbaiki'])->assertOk();
        $shipment = \App\Models\RMAShipment::firstOrFail();
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('repair.csv', "sku,damaged_serial_number,damage_notes,serial_number\nRTR,OLD-1,Port LAN rusak,\n");
        $this->post('/api/rma-shipments/'.$shipment->id.'/import-serials', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('shipment.serial_numbers', ['OLD-1'])->assertJsonPath('shipment.damage_notes', 'Port LAN rusak');
        $this->inspectionUser('viewer');
        $this->postJson('/api/rma-shipments/'.$shipment->id.'/serials', ['damaged_serial_numbers' => ['OLD-1'], 'damage_notes' => 'Rusak'])->assertForbidden();
    }

    public function test_bulk_inspection_can_queue_replacement_serial_entry_in_shipping(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->postJson('/api/rmas/batch-inspection', ['items' => [
            ['id' => 1, 'result' => 'replace', 'condition' => 'Tidak menyala'],
            ['id' => 2, 'result' => 'normal', 'condition' => 'Port sudah diperbaiki'],
        ]])->assertOk()->assertJsonPath('processed_count', 2)->assertJsonPath('results.0.shipment.damaged_serial_numbers', ['OLD-1']);
        $this->assertSame(2, DB::table('rma_shipments')->count());
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    private function bulkInspectionFixture(): array
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'sku' => 'RTR']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'customer_name' => 'Customer', 'customer_address' => 'Jakarta']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 4]);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'delivered']);
        foreach (range(1, 4) as $index) {
            DB::table('delivery_items')->insert(['delivery_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => 'OLD-'.$index]);
            DB::table('warranties')->insert(['sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-'.$index, 'status' => 'active']);
        }
        foreach ([1 => ['OLD-1', 1], 2 => ['OLD-2, OLD-3', 2], 3 => ['OLD-4', 1]] as $id => [$serial, $quantity]) {
            DB::table('rmas')->insert(['id' => $id, 'rma_code' => 'RMA-BULK-'.$id, 'sale_id' => 1,
                'product_id' => 1, 'quantity' => $quantity, 'serial_number' => $serial, 'status' => 'pending']);
        }
        return [
            ['id' => 1, 'result' => 'normal', 'condition' => 'Sudah berfungsi normal'],
            ['id' => 2, 'result' => 'replace', 'condition' => 'Rusak total', 'replacement_serial_numbers' => ['NEW-2', 'NEW-3']],
        ];
    }

    private function inspectionUser(string $role = 'staff'): void
    {
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => $role]), 'sanctum');
    }

    public function test_bulk_inspection_saves_mixed_results_and_serials_without_moving_stock(): void
    {
        $items = $this->bulkInspectionFixture();
        $this->inspectionUser();
        $this->getJson('/api/rmas/batch-inspection?ids[]=2&ids[]=1')->assertOk()
            ->assertJsonPath('rmas.0.id', 2)->assertJsonPath('rmas.1.product.title', 'Router');
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertOk()
            ->assertJsonPath('processed_count', 2)->assertJsonPath('results.0.rma.resolution', 'repair')
            ->assertJsonPath('results.1.shipment.serial_numbers', ['NEW-2', 'NEW-3']);
        $this->assertSame(2, DB::table('rmas')->where('status', 'processed')->count());
        $this->assertSame(2, DB::table('rma_shipments')->count());
        $this->assertSame(['OLD-1', 'NEW-2', 'NEW-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(['OLD-1', 'NEW-2', 'NEW-3', 'OLD-4'], DB::table('delivery_items')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(2, DB::table('returned_items')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertUnprocessable();
        $this->assertSame(2, DB::table('rma_shipments')->count());
    }

    public function test_bulk_inspection_rolls_back_earlier_claims_when_a_later_claim_changed_status(): void
    {
        $items = $this->bulkInspectionFixture();
        $this->inspectionUser();
        DB::table('rmas')->where('id', 2)->update(['status' => 'processed']);
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertUnprocessable()->assertJsonValidationErrors('items.1');
        $this->assertSame('pending', DB::table('rmas')->where('id', 1)->value('status'));
        $this->assertSame(0, DB::table('rma_shipments')->count());
        $this->assertSame(0, DB::table('returned_items')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_bulk_inspection_rolls_back_replacement_warranties_and_history_after_later_failure(): void
    {
        $items = $this->bulkInspectionFixture();
        $this->inspectionUser();
        $items = [$items[1], ['id' => 1, 'result' => 'replace', 'condition' => 'Rusak', 'replacement_serial_numbers' => ['ONE', 'EXCESS']]];
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertUnprocessable()->assertJsonValidationErrors('items.1');
        $this->assertSame(3, DB::table('rmas')->where('status', 'pending')->count());
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], DB::table('warranties')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(['OLD-1', 'OLD-2', 'OLD-3', 'OLD-4'], DB::table('delivery_items')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame(0, DB::table('returned_items')->count());
        $this->assertSame(0, DB::table('rma_shipments')->count());
    }

    public function test_bulk_inspection_rejects_reused_serials_duplicate_ids_and_missing_notes(): void
    {
        $this->bulkInspectionFixture();
        $this->inspectionUser();
        $item = ['id' => 1, 'result' => 'replace', 'condition' => 'Rusak', 'replacement_serial_numbers' => ['SAME-SN']];
        $other = [...$item, 'id' => 3, 'replacement_serial_numbers' => ['same-sn']];
        $this->postJson('/api/rmas/batch-inspection', ['items' => [$item, $other]])->assertUnprocessable()->assertJsonValidationErrors('items.1.replacement_serial_numbers');
        $this->postJson('/api/rmas/batch-inspection', ['items' => [$item, $item]])->assertUnprocessable()->assertJsonValidationErrors('items.0.id');
        $this->postJson('/api/rmas/batch-inspection', ['items' => [[...$item, 'condition' => '   ']]])->assertUnprocessable()->assertJsonValidationErrors('items.0.condition');
        $this->postJson('/api/rmas/batch-inspection', ['items' => [['id' => 1, 'result' => 'replace', 'condition' => 'Rusak', 'replacement_serial_numbers' => []]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.replacement_serial_numbers');
        $this->postJson('/api/rmas/batch-inspection', ['items' => [[...$item, 'replacement_serial_numbers' => ['OLD-4']]]])->assertUnprocessable();
        // An original SN belonging to another selected claim cannot become its replacement.
        $this->postJson('/api/rmas/batch-inspection', ['items' => [[...$item, 'replacement_serial_numbers' => ['OLD-4']], [...$other, 'result' => 'normal']]])->assertUnprocessable();
        $this->getJson('/api/rmas/batch-inspection?ids[]=999')->assertUnprocessable();
        $this->postJson('/api/rmas/batch-inspection', ['items' => array_fill(0, 51, $item)])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(0, DB::table('rma_shipments')->count());
    }

    public function test_bulk_inspection_requires_login_and_rejects_viewer_writes(): void
    {
        $items = $this->bulkInspectionFixture();
        $this->getJson('/api/rmas/batch-inspection?ids[]=1')->assertUnauthorized();
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertUnauthorized();
        $this->inspectionUser('viewer');
        $this->getJson('/api/rmas/batch-inspection?ids[]=1')->assertOk();
        $this->postJson('/api/rmas/batch-inspection', ['items' => $items])->assertForbidden();
        $this->assertSame(0, DB::table('rma_shipments')->count());
    }

    private function serialDeliveryFixture(int $quantity = 5): \App\Models\Delivery
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'sku' => 'RTR']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'pending']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => $quantity]);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'preparing']);
        DB::table('delivery_items')->insert(['delivery_id' => 1, 'product_id' => 1, 'quantity' => $quantity]);
        return \App\Models\Delivery::findOrFail(1);
    }

    public function test_serial_excel_round_trip_preserves_zeroes_product_numbers_boxes_and_quantity(): void
    {
        $delivery = $this->serialDeliveryFixture();
        $export = new \App\Exports\DeliverySerialTemplate($delivery, [1 => 2]);
        $rows = $export->array();
        $this->assertSame([1, 1, 2, 2, 3], array_column($rows, 2));
        $this->assertSame([1, 2, 1, 2, 1], array_column($rows, 4));
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $active = $sheet->getActiveSheet();
        $active->fromArray([$export->headings(), ...$rows]);
        foreach (range(2, 6) as $index) {
            $active->setCellValueExplicit('F'.$index, '0000'.$index, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $active->setCellValueExplicit('G'.$index, '001122AABB'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $file = tempnam(sys_get_temp_dir(), 'serial-packing-').'.xlsx';
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($file);
            $import = new \App\Imports\DeliverySerialImport($delivery);
            \Maatwebsite\Excel\Facades\Excel::import($import, $file);
            $this->assertSame([], $import->getErrors());
            $this->assertSame(5, $import->getImportedCount());
            $this->assertEquals(5, DB::table('delivery_items')->sum('quantity'));
            $this->assertSame('00002', DB::table('delivery_items')->orderBy('serial_number')->value('serial_number'));
            $this->assertSame('001122AABB02', DB::table('delivery_items')->orderBy('serial_number')->value('product_number'));
            $note = app(\App\Services\DeliveryNoteService::class)->data('sale-1');
            $this->assertSame(5, $note['totalQuantity']);
            $this->assertSame(['00002', '00003', '00004', '00005', '00006'], array_column($note['items'], 'serial'));
            $this->assertSame([1, 1, 2, 2, 3], collect($note['items'])->sortBy('serial')->pluck('box_number')->values()->all());
            // Re-importing the same file updates metadata without duplicating physical units.
            \Maatwebsite\Excel\Facades\Excel::import(new \App\Imports\DeliverySerialImport($delivery), $file);
            $this->assertSame(5, DB::table('delivery_items')->count());
            $repacked = new \App\Exports\DeliverySerialTemplate($delivery->fresh(), [1 => 3]);
            $reimport = new \App\Imports\DeliverySerialImport($delivery);
            $reimport->array(array_map(fn ($row) => array_combine($repacked->headings(), $row), $repacked->array()));
            $this->assertSame([], $reimport->getErrors());
            $this->assertEquals([1 => 3, 2 => 2], DB::table('delivery_items')->selectRaw('box_number, COUNT(*) AS total')->groupBy('box_number')->pluck('total', 'box_number')->all());
        } finally {
            @unlink($file);
        }
    }

    public function test_serial_import_rejects_invalid_rows_and_excess_units_without_changing_totals(): void
    {
        $delivery = $this->serialDeliveryFixture(2);
        $import = new \App\Imports\DeliverySerialImport($delivery);
        $import->array([
            ['sku' => 'RTR', 'serial_number' => 'A', 'units_per_box' => 1, 'box_number' => 1],
            ['sku' => 'RTR', 'serial_number' => 'B', 'units_per_box' => 1, 'box_number' => 1],
            ['sku' => 'RTR', 'serial_number' => 'a'],
            ['sku' => 'RTR', 'serial_number' => 'B', 'product_number' => str_repeat('X', 256)],
            ['sku' => 'RTR', 'serial_number' => 'B', 'units_per_box' => -1],
            ['sku' => 'WRONG', 'serial_number' => 'B'],
        ]);
        $this->assertSame(1, $import->getImportedCount());
        $this->assertCount(5, $import->getErrors());
        $this->assertEquals(2, DB::table('delivery_items')->sum('quantity'));
        $next = new \App\Imports\DeliverySerialImport($delivery);
        $next->array([['sku' => 'RTR', 'serial_number' => 'B'], ['sku' => 'RTR', 'serial_number' => 'C']]);
        $this->assertSame(1, $next->getImportedCount());
        $this->assertCount(1, $next->getErrors());
        $this->assertSame([1, 2], DB::table('delivery_items')->orderBy('box_number')->pluck('box_number')->map(fn ($value) => (int) $value)->all());
        $this->assertEquals(2, DB::table('delivery_items')->sum('quantity'));
    }

    public function test_partial_serial_import_retains_all_goods_when_delivery_has_no_items_yet(): void
    {
        $delivery = $this->serialDeliveryFixture(5);
        DB::table('delivery_items')->delete();
        DB::table('products')->insert(['id' => 2, 'title' => 'Switch', 'sku' => 'SW']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 2, 'quantity' => 3]);
        $import = new \App\Imports\DeliverySerialImport($delivery);
        $import->array([['sku' => 'RTR', 'serial_number' => '000001', 'units_per_box' => 2, 'product_number' => '001122AABBCC']]);
        $this->assertSame([], $import->getErrors());
        $this->assertEquals(5, DB::table('delivery_items')->where('product_id', 1)->sum('quantity'));
        $this->assertEquals(3, DB::table('delivery_items')->where('product_id', 2)->sum('quantity'));
        $this->assertSame(8, app(\App\Services\DeliveryNoteService::class)->data('sale-1')['totalQuantity']);
        $export = new \App\Exports\DeliverySerialTemplate($delivery->fresh(), [1 => 2]);
        $binary = \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'serial-export-');
        try {
            file_put_contents($path, $binary);
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            $this->assertSame('000001', $sheet->getCell('F2')->getValue());
            $this->assertSame('001122AABBCC', $sheet->getCell('G2')->getValue());
            $this->assertSame('s', $sheet->getCell('F2')->getDataType());
        } finally {
            @unlink($path);
        }
    }

    public function test_serial_import_and_template_exclude_manual_sale_materials(): void
    {
        $delivery = $this->serialDeliveryFixture(100);
        DB::table('delivery_items')->delete();
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => null, 'quantity' => 611]);
        $template = new \App\Exports\DeliverySerialTemplate($delivery, [1 => 100]);
        $rows = $template->array();
        $this->assertCount(100, $rows, 'The template must include inventory units only, not the 611 manual material units.');
        $this->assertSame(['RTR'], array_values(array_unique(array_column($rows, 0))));
        $partial = new \App\Imports\DeliverySerialImport($delivery);
        $partial->array([['sku' => 'RTR', 'serial_number' => '000001', 'units_per_box' => 100]]);
        $this->assertSame([], $partial->getErrors());
        $this->assertSame(1, $partial->getImportedCount());
        $this->assertEquals(100, DB::table('delivery_items')->sum('quantity'));
        $this->assertSame(0, DB::table('delivery_items')->whereNull('product_id')->count());
        $import = new \App\Imports\DeliverySerialImport($delivery);
        $data = [];
        foreach ($rows as $index => $row) {
            $row[5] = str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT);
            $data[] = array_combine($template->headings(), $row);
        }
        $import->array($data);
        $this->assertSame([], $import->getErrors());
        $this->assertSame(100, $import->getImportedCount());
        $this->assertSame(100, DB::table('delivery_items')->count());
        $this->assertEquals(100, DB::table('delivery_items')->where('product_id', 1)->sum('quantity'));
        $this->assertSame('000001', DB::table('delivery_items')->orderBy('serial_number')->value('serial_number'));
        $this->assertSame(0, DB::table('delivery_items')->whereNull('product_id')->count());
        $reimport = new \App\Imports\DeliverySerialImport($delivery);
        $reimport->array($data);
        $this->assertSame(100, DB::table('delivery_items')->count(), 'Re-importing must not duplicate units.');
    }

    public function test_delivery_note_endpoint_requires_login_and_returns_vue_print_data(): void
    {
        $this->getJson('/api/delivery-requests/sale-1/print-data')->assertUnauthorized();
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-HTTP', 'status' => 'pending']);
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $this->getJson('/api/delivery-requests/sale-1/print-data')->assertOk()
            ->assertJsonPath('reference', 'INV-HTTP')->assertJsonPath('number', 'DN-SALE-000001');
        $this->getJson('/api/delivery-requests/invalid-1/print-data')->assertNotFound();
        $this->getJson('/api/delivery-requests/sale-999/print-data')->assertNotFound();
        $this->assertSame(0, DB::table('deliveries')->count());
    }

    public function test_delivery_note_returns_actual_shipment_serials_and_customer_text(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'sku' => 'RTR-1']);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-PRINT', 'po_number' => 'PO-PRINT', 'status' => 'completed',
            'customer_name' => '<script>alert(1)</script>', 'customer_address' => 'Alamat penerima', 'customer_phone' => '081234']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 2]);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'shipped', 'tracking_number' => 'RESI-1',
            'courier' => 'Kurir MDI', 'destination' => 'Alamat tujuan pengiriman', 'shipped_date' => '2026-10-19']);
        foreach (['SN-001', 'SN-002'] as $serial) {
            DB::table('delivery_items')->insert(['delivery_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => $serial]);
        }
        DB::table('delivery_fulfillments')->insert(['request_key' => 'sale-1', 'notes' => 'Jangan dibanting']);
        $note = app(\App\Services\DeliveryNoteService::class)->data('sale-1');
        $this->assertSame(2, $note['totalQuantity']);
        $this->assertSame(['SN-001', 'SN-002'], array_column($note['items'], 'serial'));
        $this->assertSame('Alamat tujuan pengiriman', $note['destination']);
        $this->assertSame('<script>alert(1)</script>', $note['recipient']);
        $this->assertSame('INV-PRINT', $note['invoice']);
        $this->assertSame('PO-PRINT', $note['po']);
        $this->assertSame('RESI-1', $note['tracking']);
        $this->assertSame('Kurir MDI', $note['courier']);
        $this->assertSame('Jangan dibanting', $note['notes']);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_delivery_note_keeps_unserialized_goods_and_supports_rma_serial_arrays(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-1', 'status' => 'pending']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 5]);
        $service = app(\App\Services\DeliveryNoteService::class);
        $note = $service->data('sale-1');
        $this->assertSame(5, $note['totalQuantity']);
        $this->assertNull($note['items'][0]['serial']);
        $this->assertSame(0, DB::table('deliveries')->count());
        DB::table('rma_shipments')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 3, 'shipment_code' => 'RMA-SJ',
            'serial_numbers' => json_encode(['RMA-SN-A', 'RMA-SN-B']), 'recipient_name' => 'Penerima RMA', 'recipient_address' => 'Bandung']);
        $note = $service->data('rma-1');
        $this->assertSame(3, $note['totalQuantity']);
        $this->assertSame(['RMA-SN-A', 'RMA-SN-B', null], array_column($note['items'], 'serial'));
        $this->assertSame('Penerima RMA', $note['recipient']);
        $this->assertSame('Bandung', $note['destination']);
    }

    public function test_delivery_note_supports_other_outgoing_sources_and_fulfillment_details(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('lendings')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 2, 'lending_code' => 'LND-PRINT', 'borrower_name' => 'Peminjam']);
        DB::table('warehouses')->insert([['id' => 1, 'name' => 'Gudang Asal'], ['id' => 2, 'name' => 'Gudang Tujuan']]);
        DB::table('stock_transfers')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 4, 'transfer_code' => 'TRF-PRINT', 'from_warehouse_id' => 1, 'to_warehouse_id' => 2]);
        DB::table('stock_transactions')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 1, 'transaction_type' => 'out', 'reference_type' => 'manual']);
        DB::table('delivery_fulfillments')->insert(['request_key' => 'lending-1', 'destination' => 'Surabaya', 'tracking_number' => 'RESI-LND']);
        $service = app(\App\Services\DeliveryNoteService::class);
        $this->assertSame('RESI-LND', $service->data('lending-1')['tracking']);
        $this->assertSame('Surabaya', $service->data('lending-1')['destination']);
        $this->assertSame('Gudang Tujuan', $service->data('transfer-1')['recipient']);
        $this->assertSame('Gudang Asal', $service->data('transfer-1')['warehouse']);
        $this->assertSame(1, $service->data('stock-1')['totalQuantity']);
    }

    public function test_delivery_note_rejects_stock_adjustments(): void
    {
        DB::table('stock_transactions')->insert(['id' => 1, 'transaction_type' => 'out', 'reference_type' => 'adjustment']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\DeliveryNoteService::class)->data('stock-1');
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.allowed_emails' => ['fixture@example.test']]);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'products' => ['title', 'sku', 'deleted_at', 'stock'],
            'current_stocks' => ['product_id', 'warehouse_id', 'quantity', 'last_updated'],
            'delivery_fulfillments' => ['request_key', 'status', 'courier', 'tracking_number', 'destination', 'notes', 'shipped_at', 'delivered_at', 'attachments'],
            'sales' => ['status', 'invoice_number', 'po_number', 'customer_id', 'customer_name', 'customer_email', 'customer_phone', 'customer_address', 'sales_person_id', 'sale_date', 'due_date', 'memo', 'total_amount', 'subtotal', 'tax_type', 'tax_rate', 'tax_amount', 'discount_amount', 'grand_total', 'deleted_at', 'warehouse_id', 'notes'],
            'invoices' => ['sale_id', 'invoice_date', 'due_date', 'subtotal', 'tax_type', 'tax_rate', 'tax_amount', 'discount_amount', 'total', 'deleted_at'],
            'sale_items' => ['sale_id', 'product_id', 'quantity', 'unit_price', 'subtotal', 'description', 'unit', 'discount', 'tax_code'],
            'payments' => ['payable_type', 'payable_id', 'status', 'amount'],
            'customers' => ['name'],
            'sales_people' => ['name'],
            'deliveries' => ['sale_id', 'status', 'shipped_date', 'delivered_date', 'courier', 'tracking_number', 'destination', 'notes'],
            'lendings' => ['product_id', 'quantity', 'status', 'lending_code', 'borrower_name', 'actual_return_date', 'borrower_contact', 'lending_date', 'expected_return_date', 'notes', 'user_id', 'serial_numbers', 'product_numbers'],
            'lending_returns' => ['lending_id', 'return_date', 'quantity_returned', 'condition', 'notes'],
            'rma_shipments' => ['rma_id', 'product_id', 'quantity', 'status', 'shipment_code', 'recipient_name', 'recipient_address', 'recipient_phone', 'user_id', 'serial_numbers', 'product_numbers', 'damaged_serial_numbers', 'damage_notes', 'courier', 'tracking_number', 'shipped_date', 'delivered_date', 'notes', 'shipment_group_id'],
            'rmas' => ['sale_id', 'sale_item_id', 'warranty_id', 'rma_code', 'user_id', 'customer_name', 'customer_contact', 'reason', 'issue_date', 'received_date', 'condition', 'condition_level', 'notes', 'evidence_files', 'product_id', 'quantity', 'serial_number', 'returned_serial_number', 'replacement_requested', 'resolution', 'warranty_claim_flow', 'inspected_at', 'status', 'deleted_at'],
            'warranties' => ['warranty_code', 'sale_id', 'product_id', 'user_id', 'serial_number', 'status', 'warranty_period_months', 'start_date', 'deleted_at', 'end_date', 'notes', 'installation_entry_id'],
            'installation_entries' => ['project_investment_id'],
            'delivery_items' => ['delivery_id', 'product_id', 'quantity', 'serial_number', 'product_number', 'mac_address', 'box_number', 'units_per_box'],
            'returned_items' => ['source_key', 'source_type', 'source_id', 'source_code', 'product_id', 'serial_number', 'quantity', 'available_quantity', 'condition', 'book_value', 'notes', 'inspected_by', 'inspected_at'],
            'project_investments' => ['project_code', 'project_name', 'client_name', 'warehouse_id', 'status', 'total_value', 'delivery_progress', 'installation_progress', 'expected_end_date', 'actual_end_date', 'approved_by', 'approved_at'],
            'project_investment_items' => ['project_investment_id', 'product_id', 'quantity', 'unit_price', 'total_price', 'stock_deducted', 'serial_numbers', 'returned_item_id', 'notes'],
            'project_materials' => ['project_investment_id', 'name', 'unit', 'is_service', 'specification', 'quantity_planned', 'quantity_ordered', 'quantity_received', 'quantity_installed', 'unit_price', 'total_price', 'status', 'expected_delivery_date', 'actual_delivery_date', 'notes', 'sort_order'],
            'project_progress_logs' => ['project_investment_id', 'type', 'field_name', 'old_value', 'new_value', 'notes', 'updated_by', 'details'],
            'project_item_changes' => ['project_investment_id', 'project_investment_item_id', 'type', 'quantity', 'old_serial_numbers', 'new_serial_numbers', 'notes', 'user_id', 'details'],
            'msa_projects' => ['msa_code', 'project_investment_id', 'product_id', 'quantity', 'serial_numbers', 'replacement_serial_numbers', 'issue_type', 'issue_description', 'status', 'reported_date', 'resolved_date', 'resolution', 'condition', 'user_id'],
            'users' => ['name', 'email'],
            'stock_transfers' => ['product_id', 'quantity', 'status', 'transfer_code', 'from_warehouse_id', 'to_warehouse_id', 'project_investment_item_id', 'returned_item_id', 'project_action', 'serial_numbers', 'product_numbers', 'serial_packing', 'notes', 'transferred_by', 'received_by', 'transferred_at', 'received_at'],
            'warehouses' => ['name', 'is_default'],
            'stock_transactions' => ['product_id', 'quantity', 'transaction_type', 'reference_type', 'reference_id', 'notes', 'user_id'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $schema) use ($columns) {
                $schema->id();
                foreach ($columns as $column) {
                    $schema->string($column)->nullable();
                }
                $schema->timestamps();
            });
        }
    }

    public function test_sources_are_automatically_listed_without_duplicate_stock_movements(): void
    {
        $date = '2026-10-11 10:00:00';
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-1', 'status' => 'pending', 'created_at' => $date]);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 2]);
        DB::table('deliveries')->insert(['sale_id' => 1, 'status' => 'shipped']);
        DB::table('lendings')->insert(['product_id' => 1, 'quantity' => 1, 'lending_code' => 'LND-1', 'status' => 'borrowed', 'created_at' => $date]);
        DB::table('rma_shipments')->insert(['product_id' => 1, 'quantity' => 1, 'shipment_code' => 'RMA-1', 'status' => 'pending', 'created_at' => $date]);
        DB::table('stock_transfers')->insert(['product_id' => 1, 'quantity' => 3, 'transfer_code' => 'TRF-1', 'status' => 'pending', 'created_at' => $date]);
        foreach (['sale', 'lending', 'rma_shipment', 'msa_replacement'] as $type) {
            DB::table('stock_transactions')->insert(['product_id' => 1, 'quantity' => 1, 'transaction_type' => 'out', 'reference_type' => $type, 'reference_id' => 1, 'created_at' => $date]);
        }
        DB::table('stock_transactions')->insert(['transaction_type' => 'in', 'reference_type' => 'purchase']);
        $controller = new DeliveryRequestController;
        $response = $controller->index(Request::create('/api/delivery-requests'))->getData(true);
        $this->assertSame(5, $response['total']);
        $sale = collect($response['data'])->firstWhere('id', 'sale-1');
        $this->assertSame('shipped', $sale['status']);
        $this->assertSame('Router', $sale['items'][0]['product']);
        $filtered = $controller->index(Request::create('/api/delivery-requests', 'GET', ['search' => 'TRF-1', 'per_page' => 1]))->getData(true);
        $this->assertSame(1, $filtered['total']);
        $this->assertSame('Transfer Gudang', $filtered['data'][0]['type']);
        // A newly saved outgoing transaction appears immediately without a backfill.
        DB::table('stock_transactions')->insert(['product_id' => 1, 'quantity' => 1, 'transaction_type' => 'out', 'reference_type' => 'msa_replacement']);
        $this->assertSame(6, $controller->index(Request::create('/api/delivery-requests'))->getData(true)['total']);
    }

    public function test_adjustments_remain_in_history_and_cannot_be_processed_as_deliveries(): void
    {
        $controller = new DeliveryRequestController;
        foreach (['adjustment', 'manual_adjustment', 'stock_adjustment'] as $index => $type) {
            $id = $index + 1;
            DB::table('stock_transactions')->insert(['id' => $id, 'transaction_type' => 'out', 'reference_type' => $type]);
            DB::table('delivery_fulfillments')->insert(['request_key' => 'stock-'.$id, 'status' => 'shipped']);
            $response = $controller->updateStatus(Request::create('/api/delivery-requests/stock-'.$id.'/status', 'PUT', ['status' => 'delivered']), 'stock-'.$id);
            $this->assertSame(422, $response->status());
        }
        $this->assertSame(0, $controller->index(Request::create('/api/delivery-requests'))->getData(true)['total']);
        $this->assertSame(3, DB::table('stock_transactions')->count());
        $this->assertSame(3, DB::table('delivery_fulfillments')->where('status', 'shipped')->count());
        DB::table('stock_transactions')->insert(['transaction_type' => 'out', 'reference_type' => 'msa_replacement']);
        $this->assertSame(1, $controller->index(Request::create('/api/delivery-requests'))->getData(true)['total']);
    }

    public function test_shipping_list_includes_requests_without_deliveries_and_existing_shipping_details(): void
    {
        DB::table('sales')->insert([
            ['id' => 1, 'invoice_number' => 'INV-1', 'status' => 'pending'],
            ['id' => 2, 'invoice_number' => 'INV-2', 'status' => 'completed'],
        ]);
        DB::table('deliveries')->insert([
            'id' => 10, 'sale_id' => 2, 'status' => 'shipped',
            'courier' => 'Internal', 'tracking_number' => 'SJ-010', 'destination' => 'Jakarta',
        ]);
        DB::table('lendings')->insert(['id' => 1, 'lending_code' => 'LND-1', 'status' => 'borrowed', 'quantity' => 1]);
        DB::table('delivery_fulfillments')->insert([
            'request_key' => 'lending-1', 'status' => 'shipped',
            'courier' => 'JNE', 'tracking_number' => 'SJ-011', 'destination' => 'Bandung',
        ]);

        $controller = new DeliveryRequestController;
        $response = $controller->index(Request::create('/api/delivery-requests'))->getData(true);
        $rows = collect($response['data'])->keyBy('id');
        $this->assertSame(3, $response['total']);
        $this->assertSame('preparing', $rows['sale-1']['status']);
        $this->assertNull($rows['sale-1']['delivery_id']);
        $this->assertSame(10, $rows['sale-2']['delivery_id']);
        $this->assertSame('SJ-010', $rows['sale-2']['tracking_number']);
        $this->assertSame('Jakarta', $rows['sale-2']['destination']);
        $this->assertSame('shipped', $rows['lending-1']['status']);
        $this->assertSame('SJ-011', $rows['lending-1']['tracking_number']);
        $filtered = $controller->index(Request::create('/api/delivery-requests', 'GET', ['search' => 'SJ-010']))->getData(true);
        $this->assertSame(1, $filtered['total']);
        $this->assertSame('sale-2', $filtered['data'][0]['id']);
        $this->assertSame(1, DB::table('deliveries')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_cancelled_and_deleted_sales_are_excluded_from_delivery_requests(): void
    {
        DB::table('sales')->insert([
            ['id' => 1, 'status' => 'cancelled', 'deleted_at' => null],
            ['id' => 2, 'status' => 'pending', 'deleted_at' => '2026-10-11 10:00:00'],
        ]);
        foreach ([1, 2] as $id) {
            DB::table('stock_transactions')->insert(['transaction_type' => 'out', 'reference_type' => 'sale', 'reference_id' => $id]);
        }
        $this->assertSame(0, (new DeliveryRequestController)->index(Request::create('/api/delivery-requests'))->getData(true)['total']);
    }

    public function test_reactivating_and_recancelling_a_sale_updates_stock_once_per_transition(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'cancelled', 'invoice_number' => 'INV-1']);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 2]);
        DB::table('deliveries')->insert(['sale_id' => 1, 'status' => 'cancelled']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 2, 'sale', 1, \Mockery::type('string'), null)->andReturn(true);
        $stock->shouldReceive('addStock')->once()->with(1, 2, 'sale_cancelled', 1, \Mockery::type('string'), null)->andReturn(true);
        $controller = new \App\Http\Controllers\Api\SaleController($stock);
        foreach (['pending', 'pending', 'cancelled', 'cancelled'] as $status) {
            $this->assertSame(200, $controller->update(Request::create('/api/sales/1', 'PUT', ['status' => $status]), 1)->status());
        }
        $this->assertSame('cancelled', DB::table('deliveries')->value('status'));
    }

    public function test_cancelled_sale_cannot_be_completed_by_delivery(): void
    {
        DB::table('sales')->insert(['id' => 1, 'status' => 'cancelled']);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'preparing']);
        $response = (new \App\Http\Controllers\Api\DeliveryController)->update(Request::create('/api/deliveries/1', 'PUT', ['status' => 'delivered']), 1);
        $this->assertSame(422, $response->status());
        $this->assertSame('cancelled', DB::table('sales')->value('status'));
        $this->assertSame('preparing', DB::table('deliveries')->value('status'));
    }

    public function test_partial_returns_keep_lending_open_and_reject_excess_returns(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('lendings')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 10, 'status' => 'borrowed', 'lending_code' => 'LND-1']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('addStock')->once()->with(1, 2, 'lending_return', 1, \Mockery::type('string'))->andReturn(true);
        $controller = new \App\Http\Controllers\Api\LendingController($stock);
        $request = fn ($qty, $condition) => Request::create('/api/lendings/1/return', 'POST', ['return_date' => '2026-10-11', 'quantity_returned' => $qty, 'condition' => $condition]);
        $response = $controller->processReturn($request(2, 'good'), 1);
        $this->assertSame(200, $response->status());
        $this->assertSame('borrowed', $response->getData()->status);
        $this->assertSame(8, $response->getData()->remaining_quantity);
        $this->assertSame(422, $controller->processReturn($request(9, 'good'), 1)->status());
        $this->assertSame(1, DB::table('lending_returns')->count());
        $response = $controller->processReturn($request(8, 'damaged'), 1);
        $this->assertSame('returned', $response->getData()->status);
        $this->assertSame(0, $response->getData()->remaining_quantity);
    }

    public function test_api_permissions_and_user_management_match_roles(): void
    {
        foreach (['guest', 'viewer'] as $role) {
            $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => $role]), 'sanctum');
            $this->postJson('/api/stock/transaction')->assertForbidden();
        }
        foreach (['sales', 'staff', 'admin'] as $role) {
            $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => $role]), 'sanctum');
            $this->postJson('/api/users')->assertForbidden();
        }
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'sales']), 'sanctum');
        $this->postJson('/api/pages')->assertForbidden();
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'superadmin']), 'sanctum');
        $this->postJson('/api/pages')->assertUnprocessable();
    }

    public function test_every_registered_controller_action_exists(): void
    {
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (str_contains($action, '@')) {
                [$class, $method] = explode('@', $action);
                $this->assertTrue(method_exists($class, $method), $action);
            }
        }
    }

    public function test_stock_transaction_accepts_omitted_notes(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 10]);
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Default', 'is_default' => 1]);
        $controller = new \App\Http\Controllers\Api\StockController;
        foreach (['out', 'in'] as $direction) {
            $response = $controller->store(Request::create('/api/stock/transaction', 'POST', [
                'product_id' => 1, 'quantity' => 2, 'transaction_type' => $direction,
            ]));
            $this->assertSame(201, $response->status(), $response->getContent());
        }
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertEquals(10, DB::table('current_stocks')->value('quantity'));
    }

    public function test_lending_stock_transaction_keeps_the_actual_document_id(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 10]);
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Default', 'is_default' => 1]);
        $controller = new \App\Http\Controllers\Api\LendingController(new \App\Services\StockSyncService);
        $response = $controller->store(Request::create('/api/lendings', 'POST', [
            'lending_code' => 'LND-1', 'product_id' => 1, 'quantity' => 2,
            'borrower_name' => 'Customer', 'lending_date' => '2026-10-11', 'expected_return_date' => '2026-10-12',
        ]));
        $this->assertSame(201, $response->status(), $response->getContent());
        $this->assertEquals($response->getData()->id, DB::table('stock_transactions')->value('reference_id'));
        $this->assertEquals(8, DB::table('current_stocks')->value('quantity'));
    }

    public function test_outgoing_request_can_be_shipped_and_received_without_deducting_stock_twice(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 8]);
        DB::table('stock_transactions')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 2, 'transaction_type' => 'out', 'reference_type' => 'msa_replacement']);
        $controller = new DeliveryRequestController;
        $request = fn ($status) => Request::create('/api/delivery-requests/stock-1', 'PUT', [
            'status' => $status, 'courier' => 'Internal', 'tracking_number' => 'SJ-001', 'destination' => 'Alamat penerima',
        ]);
        $this->assertSame(422, $controller->update($request('delivered'), 'stock-1')->status());
        $this->assertSame(0, DB::table('delivery_fulfillments')->count());
        $this->assertSame(200, $controller->update($request('shipped'), 'stock-1')->status());
        $this->assertSame(422, $controller->update($request('shipped'), 'stock-1')->status());
        $row = $controller->index(Request::create('/api/delivery-requests'))->getData(true)['data'][0];
        $this->assertSame('shipped', $row['status']);
        $this->assertSame('SJ-001', $row['tracking_number']);
        $this->assertSame(200, $controller->update($request('delivered'), 'stock-1')->status());
        $this->assertSame('delivered', DB::table('delivery_fulfillments')->value('status'));
        $this->assertEquals(8, DB::table('products')->value('stock'));
        $this->assertSame(1, DB::table('stock_transactions')->count());
    }

    public function test_original_status_modal_accepts_only_status_tracking_and_notes_for_rma(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('rmas')->insert(['id' => 1, 'product_id' => 1, 'quantity' => 1, 'status' => 'processed', 'resolution' => 'replace', 'serial_number' => 'NEW-1', 'returned_serial_number' => 'OLD-1']);
        DB::table('rma_shipments')->insert(['id' => 1, 'rma_id' => 1, 'product_id' => 1, 'quantity' => 1, 'status' => 'pending', 'shipment_code' => 'SHIP-1', 'damaged_serial_numbers' => json_encode(['OLD-1']), 'damage_notes' => 'Tidak menyala', 'serial_numbers' => json_encode(['NEW-1'])]);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'rma_shipment', 1, \Mockery::type('string'))->andReturn(true);
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $controller = new DeliveryRequestController;
        foreach (['shipped', 'shipped', 'in_transit', 'delivered'] as $status) {
            $response = $controller->updateStatus(Request::create('/api/delivery-requests/rma-1/status', 'PUT', [
                'status' => $status, 'tracking_number' => 'SJ-RMA-1', 'notes' => 'Penggantian',
            ]), 'rma-1');
            $this->assertSame(200, $response->status(), $response->getContent());
        }
        $this->assertSame('completed', DB::table('rmas')->value('status'));
        $this->assertSame('delivered', DB::table('rma_shipments')->value('status'));
        $response = $controller->updateStatus(Request::create('/api/delivery-requests/rma-1/status', 'PUT', ['status' => 'preparing']), 'rma-1');
        $this->assertSame(422, $response->status());
    }

    public function test_replacement_serial_import_updates_only_returned_units_and_preserves_rma_history(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'sku' => 'RTR']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed']);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'delivered']);
        DB::table('delivery_items')->insert([
            ['delivery_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => 'OLD-1'],
            ['delivery_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => 'OTHER-1'],
        ]);
        DB::table('warranties')->insert(['sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-1', 'end_date' => '2027-10-12']);
        DB::table('rmas')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => 'OLD-1', 'replacement_requested' => 1, 'status' => 'processed', 'resolution' => 'replace']);
        DB::table('rma_shipments')->insert(['id' => 1, 'rma_id' => 1, 'product_id' => 1, 'quantity' => 1, 'status' => 'pending']);
        $shipment = \App\Models\RMAShipment::find(1);
        $import = new \App\Imports\RMAReplacementSerialImport($shipment);
        $row = fn ($sn) => ['sku' => 'RTR', 'serial_number' => $sn, 'damaged_serial_number' => 'OLD-1', 'damage_notes' => 'Tidak menyala'];
        $import->array([$row('NEW-1')]);
        $this->assertSame(['NEW-1'], $shipment->fresh()->serial_numbers);
        $this->assertSame('NEW-1', DB::table('warranties')->value('serial_number'));
        $this->assertSame('2027-10-12', DB::table('warranties')->value('end_date'));
        $this->assertSame(['NEW-1', 'OTHER-1'], DB::table('delivery_items')->orderBy('id')->pluck('serial_number')->all());
        $this->assertSame('NEW-1', DB::table('rmas')->value('serial_number'));
        $this->assertSame('OLD-1', DB::table('rmas')->value('returned_serial_number'));
        // Re-importing does not add units; correcting an imported SN follows its previous value.
        $import->array([$row('NEW-1')]);
        $import->array([$row('NEW-2')]);
        $this->assertSame('NEW-2', DB::table('warranties')->value('serial_number'));
        $this->assertSame(2, DB::table('delivery_items')->count());
        $this->assertSame(1, DB::table('warranties')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
        try {
            $import->array([$row('NEW-3'), $row('NEW-4')]);
            $this->fail('Excess serials must be rejected');
        } catch (\RuntimeException $e) {
            $this->assertSame('NEW-2', DB::table('warranties')->value('serial_number'));
        }
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('replacement.csv', "sku,product_name,quantity,damaged_serial_number,damage_notes,serial_number\nRTR,Router,1,OLD-1,Tidak menyala,NEW-5\n");
        $request = Request::create('/api/rma-shipments/1/import-serials', 'POST', [], [], ['file' => $file]);
        $response = app(\App\Http\Controllers\Api\RMAShipmentController::class)->importSerialNumbers($request, 1);
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame(['NEW-5'], $response->getData(true)['shipment']['serial_numbers']);
        $this->assertSame('NEW-5', DB::table('warranties')->value('serial_number'));
        $this->assertSame('NEW-5', DB::table('rmas')->value('serial_number'));
        $this->assertSame('OLD-1', DB::table('rmas')->value('returned_serial_number'));
        $template = new \App\Exports\RMAReplacementSerialTemplate($shipment->fresh(['product']));
        $this->assertSame([['RTR', 'Router', 1, 'OLD-1', 'Tidak menyala', 'NEW-5', '']], $template->array());
    }

    public function test_status_attachments_are_saved_retained_listed_and_downloadable(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        DB::table('stock_transactions')->insert(['id' => 1, 'transaction_type' => 'out', 'reference_type' => 'msa_replacement']);
        $controller = new DeliveryRequestController;
        $request = Request::create('/api/delivery-requests/stock-1/status', 'POST', ['status' => 'preparing'], [], [
            'attachments' => [
                \Illuminate\Http\UploadedFile::fake()->image('photo.png'),
                \Illuminate\Http\UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create('document.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
                \Illuminate\Http\UploadedFile::fake()->create('sheet.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ],
        ]);
        $response = $controller->updateStatus($request, 'stock-1');
        $this->assertSame(200, $response->status(), $response->getContent());
        $files = $response->getData(true)['attachments'];
        $this->assertCount(4, $files);
        $this->assertArrayNotHasKey('path', $files[0]);
        $stored = \App\Models\DeliveryFulfillment::first()->attachments;
        foreach ($stored as $file) \Illuminate\Support\Facades\Storage::disk('local')->assertExists($file['path']);
        $this->assertSame(200, $controller->downloadAttachment('stock-1', $files[0]['id'])->getStatusCode());
        $controller->updateStatus(Request::create('/api/delivery-requests/stock-1/status', 'PUT', ['status' => 'shipped']), 'stock-1');
        $listed = $controller->index(Request::create('/api/delivery-requests'))->getData(true)['data'][0];
        $this->assertCount(4, $listed['attachments']);
        $this->assertSame('photo.png', $listed['attachments'][0]['original_name']);
        $this->assertSame(1, DB::table('stock_transactions')->count());
        $request = Request::create('/api/delivery-requests/stock-1/status', 'POST', ['status' => 'delivered'], [], [
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->image('extra1.png'), \Illuminate\Http\UploadedFile::fake()->image('extra2.png')],
        ]);
        $this->assertSame(422, $controller->updateStatus($request, 'stock-1')->status());
        $this->assertSame('shipped', \App\Models\DeliveryFulfillment::first()->status);
        $this->assertCount(4, \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
    }

    public function test_invalid_attachment_is_rejected_before_status_changes(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        DB::table('stock_transactions')->insert(['id' => 1, 'transaction_type' => 'out', 'reference_type' => 'msa_replacement']);
        foreach ([
            \Illuminate\Http\UploadedFile::fake()->create('program.exe', 1, 'application/x-msdownload'),
            \Illuminate\Http\UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf'),
        ] as $file) {
            try {
                (new DeliveryRequestController)->updateStatus(Request::create('/api/delivery-requests/stock-1/status', 'POST', ['status' => 'delivered'], [], ['attachments' => [$file]]), 'stock-1');
                $this->fail('Invalid attachment must be rejected');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('attachments.0', $e->errors());
            }
        }
        $this->assertSame(0, DB::table('delivery_fulfillments')->count());
        $this->assertCount(0, \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
    }

    public function test_sale_status_and_attachments_are_saved_together(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        DB::table('sales')->insert(['id' => 1, 'status' => 'pending']);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'preparing']);
        $request = Request::create('/api/delivery-requests/sale-1/status', 'POST', ['status' => 'delivered'], [], [
            'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')],
        ]);
        $response = (new DeliveryRequestController)->updateStatus($request, 'sale-1');
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame('delivered', DB::table('deliveries')->value('status'));
        $this->assertSame('completed', DB::table('sales')->value('status'));
        $this->assertSame('receipt.pdf', $response->getData(true)['attachments'][0]['original_name']);
    }

    private function claimRequest(array $data = [], ?array $files = null): Request
    {
        return Request::create('/api/warranties/1/claim', 'POST', array_merge([
            'issue_date' => now()->toDateString(), 'claim_reasons' => ['power'],
        ], $data), [], $files ?? ['evidence' => [\Illuminate\Http\UploadedFile::fake()->create('fault.jpg', 5, 'image/jpeg')]]);
    }

    public function test_claim_saves_multiple_reasons_optional_notes_and_evidence_using_warranty_identity(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'customer_name' => 'Original Customer', 'customer_phone' => '08123']);
        DB::table('warranties')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'ORIGINAL-SN', 'end_date' => now()->addYear()->toDateString()]);
        $request = $this->claimRequest([
            'claim_reasons' => ['hardware', 'other'], 'hardware_details' => 'Port rusak', 'other_details' => 'Restart sendiri',
            'customer_name' => 'Forged', 'serial_number' => 'FORGED',
        ], ['evidence' => [\Illuminate\Http\UploadedFile::fake()->create('fault.mp4', 10, 'video/mp4')]]);
        $rma = (new \App\Http\Controllers\Api\WarrantyClaimController)->store($request, 1)->getData(true);
        $this->assertSame('Original Customer', $rma['customer_name']);
        $this->assertSame('ORIGINAL-SN', $rma['serial_number']);
        $this->assertSame('08123', $rma['customer_contact']);
        $this->assertStringContainsString('Faulty (Hardware): Port rusak', $rma['notes']);
        $this->assertStringContainsString('Other: Restart sendiri', $rma['notes']);
        $this->assertSame('fault.mp4', $rma['evidence_files'][0]['original_name']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($rma['evidence_files'][0]['path']);
        $this->assertCount(1, \App\Models\RMA::find($rma['id'])->evidence_files);
    }

    public function test_claim_requires_reasons_conditional_details_and_supported_evidence(): void
    {
        $cases = [
            [$this->claimRequest(['claim_reasons' => []]), 'claim_reasons'],
            [$this->claimRequest(['claim_reasons' => ['unknown']]), 'claim_reasons.0'],
            [$this->claimRequest(['claim_reasons' => ['hardware']]), 'hardware_details'],
            [$this->claimRequest(['claim_reasons' => ['other']]), 'other_details'],
            [$this->claimRequest([], []), 'evidence'],
            [$this->claimRequest([], ['evidence' => [\Illuminate\Http\UploadedFile::fake()->create('bad.txt', 1, 'text/plain')]]), 'evidence.0'],
            [$this->claimRequest([], ['evidence' => [\Illuminate\Http\UploadedFile::fake()->create('large.mp4', 20481, 'video/mp4')]]), 'evidence.0'],
            [$this->claimRequest([], ['evidence' => array_map(fn () => \Illuminate\Http\UploadedFile::fake()->create('fault.jpg', 1, 'image/jpeg'), range(1, 6))]), 'evidence'],
        ];
        foreach ($cases as [$request, $field]) {
            try {
                (new \App\Http\Controllers\Api\WarrantyClaimController)->store($request, 1);
                $this->fail('Invalid claim must be rejected: '.$field);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $this->assertSame(0, DB::table('rmas')->count());
    }

    public function test_warranty_claim_summary_uses_invoice_coverage_and_delivery_tracking(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-CLAIM', 'sale_date' => '2026-01-01']);
        DB::table('invoices')->insert(['sale_id' => 1, 'invoice_date' => '2026-02-01']);
        DB::table('warranties')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'SN-1', 'warranty_period_months' => 12, 'end_date' => '2027-01-01']);
        DB::table('delivery_fulfillments')->insert(['request_key' => 'sale-1', 'tracking_number' => 'TRACK-FALLBACK']);
        $controller = new \App\Http\Controllers\Api\WarrantyController;
        $this->assertSame('2027-01-01', $controller->show(1)->getData(true)['coverage_end_date']);
        $this->assertSame('TRACK-FALLBACK', $controller->show(1)->getData(true)['tracking_number']);
        DB::table('deliveries')->insert(['sale_id' => 1, 'tracking_number' => 'TRACK-DELIVERY']);
        $this->assertSame('TRACK-DELIVERY', $controller->show(1)->getData(true)['tracking_number']);
    }

    public function test_rma_list_and_detail_expose_warranty_form_data_and_support_invoice_search(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-CLAIM-52', 'sale_date' => '2026-01-01']);
        DB::table('invoices')->insert(['sale_id' => 1, 'invoice_date' => '2026-02-01']);
        DB::table('warranties')->insert(['id' => 52, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'NEW-SN', 'warranty_period_months' => 12]);
        DB::table('delivery_fulfillments')->insert(['request_key' => 'sale-1', 'tracking_number' => 'TRACK-52']);
        DB::table('rmas')->insert([
            'id' => 1, 'rma_code' => 'RMA-52', 'sale_id' => 1, 'warranty_id' => 52, 'product_id' => 1,
            'customer_name' => 'Customer', 'serial_number' => 'NEW-SN', 'returned_serial_number' => 'ORIGINAL-SN',
            'warranty_claim_flow' => 1, 'notes' => "Claim Reason:\n- Faulty (Hardware): Port rusak\n- Overheating\n- Other: Restart sendiri\n\nNotes:\nTerjadi setiap hari\nSetelah satu jam",
            'evidence_files' => json_encode([['path' => 'rma-evidence/fault.mp4', 'original_name' => 'fault.mp4', 'mime_type' => 'video/mp4']]),
        ]);
        $controller = new \App\Http\Controllers\Api\RMAController;
        $list = $controller->index(Request::create('/api/rmas', 'GET', ['search' => 'INV-CLAIM-52']))->getData(true);
        $this->assertSame(1, $list['total']);
        $rma = $list['data'][0];
        $this->assertSame([
            'customer_name' => 'Customer', 'product_name' => 'Router', 'invoice_number' => 'INV-CLAIM-52',
            'serial_number' => 'ORIGINAL-SN', 'tracking_number' => 'TRACK-52', 'coverage_end_date' => '2027-02-01',
        ], $rma['claim_summary']);
        $this->assertSame(['hardware', 'overheating', 'other'], array_column($rma['claim_details']['reasons'], 'code'));
        $this->assertSame('Port rusak', $rma['claim_details']['reasons'][0]['details']);
        $this->assertSame("Terjadi setiap hari\nSetelah satu jam", $rma['claim_details']['notes']);
        $this->assertSame('fault.mp4', $rma['evidence_files'][0]['original_name']);
        $detail = $controller->show(1)->getData(true);
        $this->assertSame($rma['claim_summary'], $detail['claim_summary']);
        $this->assertSame($rma['claim_details'], $detail['claim_details']);
        DB::table('deliveries')->insert(['sale_id' => 1, 'tracking_number' => 'DELIVERY-52']);
        $this->assertSame('DELIVERY-52', $controller->show(1)->getData(true)['claim_summary']['tracking_number']);
    }

    public function test_rma_claim_details_preserve_legacy_notes_and_handle_missing_warranty(): void
    {
        DB::table('rmas')->insert(['id' => 1, 'rma_code' => 'RMA-LEGACY', 'serial_number' => 'LEGACY-SN', 'notes' => "Catatan lama\nBaris kedua"]);
        $rma = (new \App\Http\Controllers\Api\RMAController)->show(1)->getData(true);
        $this->assertSame([], $rma['claim_details']['reasons']);
        $this->assertSame("Catatan lama\nBaris kedua", $rma['claim_details']['notes']);
        $this->assertNull($rma['claim_summary']['coverage_end_date']);
        $this->assertSame('LEGACY-SN', $rma['claim_summary']['serial_number']);
        $claim = new \App\Models\RMA(['warranty_claim_flow' => true, 'notes' => "Claim Reason:\n- Power issues"]);
        $this->assertSame('power', $claim->claim_details['reasons'][0]['code']);
        $this->assertNull($claim->claim_details['notes']);
    }

    public function test_warranty_claim_and_normal_inspection_create_return_delivery_without_deducting_stock(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs(new \App\Models\User(['id' => 1, 'email' => 'fixture@example.test', 'role' => 'superadmin']));
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 0]);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'customer_name' => 'Customer', 'sale_date' => now()->toDateString()]);
        DB::table('sale_items')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 1]);
        DB::table('warranties')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-1', 'status' => 'active', 'warranty_period_months' => 12]);
        $controller = new \App\Http\Controllers\Api\WarrantyClaimController;
        $response = $controller->store($this->claimRequest(['notes' => 'Tidak menyala']), 1);
        $this->assertSame(201, $response->status());
        $id = $response->getData()->id;
        $this->assertSame('pending', $response->getData()->status);
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertSame(0, DB::table('rma_shipments')->count());
        $inspection = Request::create('/api/rmas/'.$id.'/inspect', 'POST', ['result' => 'normal', 'condition' => 'Sudah diuji, berfungsi normal']);
        $this->assertSame(200, $controller->inspect($inspection, $id)->status());
        $this->assertSame(422, $controller->inspect($inspection, $id)->status());
        $this->assertSame(1, DB::table('rma_shipments')->count());
        $shipment = \App\Models\RMAShipment::first();
        $this->assertSame(['OLD-1'], $shipment->serial_numbers);
        $this->assertSame(1, (new DeliveryRequestController)->index(Request::create('/api/delivery-requests', 'GET', ['search' => $shipment->shipment_code]))->getData(true)['total']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldNotReceive('deductStock');
        $shipping = new \App\Http\Controllers\Api\RMAShipmentController($stock);
        $this->assertSame(200, $shipping->updateStatus(Request::create('/api/status', 'PUT', ['status' => 'delivered']), $shipment->id)->status());
        $this->assertSame('completed', \App\Models\RMA::find($id)->status);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_claim_rejects_duplicate_active_claims_and_inactive_warranties(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'customer_name' => 'Customer', 'sale_date' => now()->toDateString()]);
        DB::table('sale_items')->insert(['sale_id' => 1, 'product_id' => 1, 'quantity' => 1]);
        DB::table('warranties')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'SN-1', 'status' => 'active', 'end_date' => now()->addYear()->toDateString()]);
        $controller = new \App\Http\Controllers\Api\WarrantyClaimController;
        $request = $this->claimRequest(['notes' => 'Keluhan']);
        $this->assertSame(201, $controller->store($request, 1)->status());
        foreach (['duplicate', 'void'] as $case) {
            if ($case === 'void') DB::table('warranties')->where('id', 1)->update(['status' => 'void']);
            try {
                $controller->store($request, 1);
                $this->fail('Claim must be rejected');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $this->assertSame(1, DB::table('rmas')->count());
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_replacement_inspection_requires_matching_serials_and_updates_rma_sale_and_warranty(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed']);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1, 'status' => 'delivered']);
        DB::table('delivery_items')->insert(['delivery_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-1', 'quantity' => 1]);
        DB::table('warranties')->insert(['sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-1']);
        DB::table('rmas')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-1', 'quantity' => 1, 'status' => 'pending', 'warranty_claim_flow' => 1, 'rma_code' => 'RMA-TEST']);
        $controller = new \App\Http\Controllers\Api\WarrantyClaimController;
        $request = fn ($sns) => Request::create('/api/rmas/1/inspect', 'POST', ['result' => 'replace', 'condition' => 'Rusak total', 'replacement_serial_numbers' => $sns]);
        $this->assertSame(422, $controller->inspect($request(['NEW-1', 'NEW-2']), 1)->status());
        $this->assertSame('pending', \App\Models\RMA::find(1)->status);
        $this->assertSame(0, DB::table('rma_shipments')->count());
        $this->assertSame(200, $controller->inspect($request(['NEW-1']), 1)->status());
        $this->assertSame('NEW-1', DB::table('rmas')->value('serial_number'));
        $this->assertSame('OLD-1', DB::table('rmas')->value('returned_serial_number'));
        $this->assertSame('NEW-1', DB::table('warranties')->value('serial_number'));
        $this->assertSame('NEW-1', DB::table('delivery_items')->value('serial_number'));
        $this->assertSame('pending', DB::table('rma_shipments')->value('status'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_returned_items_remain_defective_until_repaired_then_become_zero_value_rma_stock(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 10]);
        $service = new \App\Services\ReturnedInventoryService;
        $service->register('rma', 1, 'RMA-1', 1, 1, ['OLD-1']);
        $service->register('rma', 1, 'RMA-1', 1, 1, ['OLD-1']);
        $this->assertSame(1, DB::table('returned_items')->count());
        $stock = new \App\Http\Controllers\Api\StockController;
        $this->assertCount(1, $stock->defectiveStock()->getData(true));
        $this->assertCount(0, $stock->rmaStock()->getData(true));
        $item = \App\Models\ReturnedItem::first();
        $controller = new \App\Http\Controllers\Api\ReturnedItemController;
        $request = fn ($condition) => Request::create('/api/returned-items/1/inspect', 'POST', ['condition' => $condition, 'notes' => 'Hasil pengujian']);
        $controller->inspect($request('unrepairable'), $item->id);
        $this->assertCount(1, $stock->defectiveStock()->getData(true));
        $this->assertCount(0, $stock->rmaStock()->getData(true));
        $controller->inspect($request('limited'), $item->id);
        $this->assertCount(0, $stock->defectiveStock()->getData(true));
        $rows = $stock->rmaStock()->getData(true);
        $this->assertCount(1, $rows);
        $this->assertSame('0.00', $rows[0]['book_value']);
        $this->assertSame(1, $rows[0]['total_quantity']);
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    private function seedProjectShipment(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 10]);
        DB::table('warehouses')->insert([['id' => 1, 'name' => 'Office', 'is_default' => 1], ['id' => 2, 'name' => 'Project', 'is_default' => 0]]);
        DB::table('project_investments')->insert(['id' => 1, 'project_code' => 'PRJ-MANUAL', 'project_name' => 'Manual project', 'status' => 'active', 'warehouse_id' => 2]);
    }

    private function requestProjectGoods(): \App\Models\StockTransfer
    {
        $response = app(\App\Http\Controllers\Api\ProjectItemController::class)->store(Request::create('/', 'POST',
            ['product_id' => 1, 'quantity' => 2, 'unit_price' => 100, 'serial_numbers' => ['MAN-1', 'MAN-2']]), 1);
        $this->assertSame(201, $response->status(), $response->getContent());
        return \App\Models\StockTransfer::firstOrFail();
    }

    private function seedLegacyProjectAllocation(): \App\Models\StockTransfer
    {
        $this->seedProjectShipment();
        DB::table('users')->insert(['id' => 1, 'name' => 'Operator']);
        $this->actingAs(\App\Models\User::findOrFail(1));
        DB::table('products')->where('id', 1)->update(['stock' => 300]);
        DB::table('current_stocks')->insert([
            ['product_id' => 1, 'warehouse_id' => 1, 'quantity' => 300],
            ['product_id' => 1, 'warehouse_id' => 2, 'quantity' => 50],
        ]);
        \App\Models\ProjectInvestmentItem::create(['id' => 1, 'project_investment_id' => 1, 'product_id' => 1,
            'quantity' => 50, 'unit_price' => 500000, 'total_price' => 25000000, 'stock_deducted' => true]);
        return \App\Models\StockTransfer::create(['product_id' => 1, 'quantity' => 50, 'from_warehouse_id' => 1,
            'to_warehouse_id' => 2, 'status' => 'completed', 'transferred_by' => 1, 'received_by' => 1,
            'transferred_at' => now(), 'received_at' => now(), 'notes' => 'Project allocation: PRJ-MANUAL']);
    }

    public function test_verified_undispatched_legacy_transfer_is_corrected_once_and_resumes_manual_shipping(): void
    {
        $transfer = $this->seedLegacyProjectAllocation();
        DB::table('delivery_fulfillments')->insert(['request_key' => 'transfer-'.$transfer->id,
            'status' => 'delivered', 'shipped_at' => now(), 'delivered_at' => now(), 'notes' => 'Original record']);
        $service = app(\App\Services\LegacyProjectTransferCorrectionService::class);
        $corrected = $service->resetUndispatched($transfer->id, 1, 'Owner verified: goods not dispatched');
        $service->resetUndispatched($transfer->id, 1, 'Retry');
        $this->assertSame('pending', $corrected->status);
        $this->assertNull($corrected->received_at);
        $this->assertNull($corrected->transferred_at);
        $this->assertEquals(1, $corrected->project_investment_item_id);
        $this->assertEquals(350, DB::table('products')->value('stock'));
        $this->assertEquals(350, DB::table('current_stocks')->where('warehouse_id', 1)->value('quantity'));
        $this->assertEquals(0, DB::table('current_stocks')->where('warehouse_id', 2)->value('quantity'));
        $this->assertFalse(\App\Models\ProjectInvestmentItem::first()->stock_deducted);
        $this->assertSame(2, DB::table('stock_transactions')->count());
        $log = \App\Models\ProjectItemChange::where('type', 'shipment_correction')->firstOrFail();
        $this->assertSame('completed', $log->details['before']['transfer']['status']);
        $this->assertSame('pending', $log->details['after']['transfer']['status']);
        $this->assertEquals(25000000, \App\Models\ProjectInvestmentItem::first()->total_price);
        $rows = (new DeliveryRequestController)->index(Request::create('/'))->getData(true);
        $this->assertSame(1, $rows['total']);
        $this->assertSame('preparing', $rows['data'][0]['status']);
        $this->assertSame('Original record', DB::table('delivery_fulfillments')->value('notes'));
        $this->assertNull(DB::table('delivery_fulfillments')->value('delivered_at'));
        $shipping = app(\App\Services\ProjectStockTransferService::class);
        $shipping->transition($corrected, 'in_transit'); $shipping->transition($corrected, 'completed');
        $service->resetUndispatched($transfer->id, 1, 'Retry after real dispatch');
        $this->assertEquals(300, DB::table('products')->value('stock'));
        $this->assertEquals(50, DB::table('current_stocks')->where('warehouse_id', 2)->value('quantity'));
        $this->assertSame(1, \App\Models\ProjectItemChange::where('type', 'shipment_correction')->count());
    }

    public function test_legacy_correction_rejects_changed_inventory_without_partial_writes(): void
    {
        $transfer = $this->seedLegacyProjectAllocation();
        DB::table('current_stocks')->where('warehouse_id', 2)->update(['quantity' => 49]);
        try {
            app(\App\Services\LegacyProjectTransferCorrectionService::class)->resetUndispatched($transfer->id, 1, 'Verified not dispatched');
            $this->fail('Changed warehouse quantity must require reconciliation');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('balances', $e->getMessage());
        }
        $this->assertEquals(300, DB::table('products')->value('stock'));
        $this->assertSame('completed', $transfer->fresh()->status);
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertSame(0, DB::table('project_item_changes')->count());
    }

    public function test_transfer_serial_entry_syncs_project_and_delivery_note_without_moving_stock(): void
    {
        $this->seedProjectShipment(); $transfer = $this->requestProjectGoods();
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $url = '/api/stock-transfers/'.$transfer->id.'/serials';
        $this->postJson($url, ['serial_numbers' => ['  UNIT-001 ', 'UNIT-002']])->assertOk()
            ->assertJsonPath('serial_numbers', ['UNIT-001', 'UNIT-002']);
        $this->assertSame(['UNIT-001', 'UNIT-002'], \App\Models\ProjectInvestmentItem::first()->serial_numbers);
        $this->assertSame(['UNIT-001', 'UNIT-002'], array_column(app(\App\Services\DeliveryNoteService::class)->data('transfer-'.$transfer->id)['items'], 'serial'));
        $change = \App\Models\ProjectItemChange::where('type', 'serials')->firstOrFail();
        $this->assertSame(['MAN-1', 'MAN-2'], $change->old_serial_numbers);
        $this->assertSame(['UNIT-001', 'UNIT-002'], $change->new_serial_numbers);
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->postJson($url, ['serial_numbers' => ['UNIT-001']])->assertUnprocessable();
        $this->postJson($url, ['serial_numbers' => ['UNIT-001', ' unit-001 ']])->assertUnprocessable();
        $this->assertSame(['UNIT-001', 'UNIT-002'], $transfer->fresh()->serial_numbers);
        app(\App\Services\ProjectStockTransferService::class)->transition($transfer, 'in_transit');
        $this->postJson($url, ['serial_numbers' => ['NEW-001', 'NEW-002']])->assertUnprocessable();
        $this->assertSame(['UNIT-001', 'UNIT-002'], \App\Models\ProjectInvestmentItem::first()->serial_numbers);
    }

    public function test_transfer_serial_entry_rejects_other_project_item_serials_and_viewer_writes(): void
    {
        $this->seedProjectShipment(); $transfer = $this->requestProjectGoods();
        \App\Models\ProjectInvestmentItem::create(['project_investment_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_numbers' => ['OTHER-1']]);
        $url = '/api/stock-transfers/'.$transfer->id.'/serials';
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $this->postJson($url, ['serial_numbers' => ['other-1', 'NEW-2']])->assertUnprocessable();
        $this->assertSame(['MAN-1', 'MAN-2'], $transfer->fresh()->serial_numbers);
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'viewer']), 'sanctum');
        $this->postJson($url, ['serial_numbers' => ['NEW-1', 'NEW-2']])->assertForbidden();
    }

    public function test_maintenance_client_request_supports_serials_for_partial_shipments_without_reusing_units(): void
    {
        $this->seedProjectShipment();
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $item = \App\Models\ProjectInvestmentItem::create(['project_investment_id' => 1, 'product_id' => 1, 'quantity' => 3]);
        $a = \App\Models\StockTransfer::create(['project_investment_item_id' => $item->id, 'project_action' => 'client_request',
            'product_id' => 1, 'quantity' => 1, 'from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'status' => 'pending']);
        $b = \App\Models\StockTransfer::create(['project_investment_item_id' => $item->id, 'project_action' => 'client_request',
            'product_id' => 1, 'quantity' => 2, 'from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'status' => 'pending']);
        $this->postJson('/api/stock-transfers/'.$a->id.'/serials', ['serial_numbers' => ['MSA-001']])->assertOk();
        $this->postJson('/api/stock-transfers/'.$b->id.'/serials', ['serial_numbers' => ['msa-001', 'MSA-002']])->assertUnprocessable();
        $this->postJson('/api/stock-transfers/'.$b->id.'/serials', ['serial_numbers' => ['MSA-002', 'MSA-003']])->assertOk();
        $this->assertSame(['MSA-001', 'MSA-002', 'MSA-003'], $item->fresh()->serial_numbers);
        $this->assertSame(['MSA-002', 'MSA-003'], array_column(app(\App\Services\DeliveryNoteService::class)->data('transfer-'.$b->id)['items'], 'serial'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertEquals(10, DB::table('products')->value('stock'));
    }

    public function test_project_transfer_uses_sales_excel_workflow_and_keeps_serials_packing_and_stock_separate(): void
    {
        $this->seedProjectShipment();
        DB::table('products')->where('id', 1)->update(['sku' => 'RTR-TEST']);
        $transfer = $this->requestProjectGoods();
        $transfer->update(['serial_numbers' => []]);
        $transfer->projectItem->update(['serial_numbers' => []]);
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $path = '/api/stock-transfers/'.$transfer->id;
        $this->get($path.'/serial-template?box_sizes[1]=1')->assertOk();
        $csv = "sku,product_name,box_number,units_per_box,no,serial_number,product_number\nRTR-TEST,Router,1,1,1,00001,000-PN\nRTR-TEST,Router,2,1,1,00002,\n";
        $this->post($path.'/import-serials', ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('serials.csv', $csv)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('delivery.serial_numbers', ['00001', '00002'])->assertJsonPath('delivery.product_numbers', ['000-PN', null]);
        $note = app(\App\Services\DeliveryNoteService::class)->data('transfer-'.$transfer->id);
        $this->assertSame('000-PN', $note['items'][0]['product_number']);
        $this->assertSame(2, $note['items'][1]['box_number']);
        $this->assertSame(['00001', '00002'], $transfer->projectItem->fresh()->serial_numbers);
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_regular_warehouse_transfer_supports_serial_entry_without_a_project(): void
    {
        $this->seedProjectShipment();
        $transfer = \App\Models\StockTransfer::create(['product_id' => 1, 'quantity' => 1, 'from_warehouse_id' => 1, 'to_warehouse_id' => 2, 'status' => 'pending']);
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $this->postJson('/api/stock-transfers/'.$transfer->id.'/serials', ['serial_numbers' => ['GENERAL-1']])->assertOk()->assertJsonPath('serial_numbers', ['GENERAL-1']);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_project_stock_moves_only_on_manual_dispatch_and_receipt_once(): void
    {
        $this->seedProjectShipment();
        $transfer = $this->requestProjectGoods();
        $this->assertSame('pending', $transfer->status);
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $controller = new DeliveryRequestController;
        $key = 'transfer-'.$transfer->id;
        $this->assertSame(422, $controller->updateStatus(Request::create('/', 'PUT', ['status' => 'delivered']), $key)->status());
        $shipping = Request::create('/', 'PUT', ['status' => 'shipped', 'courier' => 'Internal', 'tracking_number' => 'SJ-1', 'destination' => 'Project']);
        $this->assertSame(200, $controller->update($shipping, $key)->status());
        $this->assertEquals(8, DB::table('products')->value('stock'));
        $this->assertEquals(0, DB::table('current_stocks')->where('warehouse_id', 2)->sum('quantity'));
        // Repeated status confirmation must not change stock twice.
        $this->assertSame(200, $controller->updateStatus($shipping, $key)->status());
        $this->assertSame(1, DB::table('stock_transactions')->count());
        $receive = Request::create('/', 'PUT', ['status' => 'delivered']);
        $this->assertSame(200, $controller->update($receive, $key)->status());
        $this->assertSame(200, $controller->updateStatus($receive, $key)->status());
        $this->assertEquals(2, DB::table('current_stocks')->where('warehouse_id', 2)->value('quantity'));
        $this->assertEquals(8, DB::table('products')->value('stock'));
        $this->assertSame(2, DB::table('stock_transactions')->count());
        $this->assertTrue(\App\Models\ProjectInvestmentItem::first()->stock_deducted);
        $note = app(\App\Services\DeliveryNoteService::class)->data($key);
        $this->assertSame(['MAN-1', 'MAN-2'], array_column($note['items'], 'serial'));
        $this->assertSame(1, $controller->index(Request::create('/'))->getData(true)['total']);
    }

    public function test_approval_only_queues_shipments_without_moving_stock(): void
    {
        $this->seedProjectShipment();
        DB::table('project_investments')->where('id', 1)->update(['status' => 'pending']);
        \App\Models\ProjectInvestmentItem::create(['project_investment_id' => 1, 'product_id' => 1, 'quantity' => 3, 'unit_price' => 50, 'total_price' => 150, 'stock_deducted' => false]);
        $controller = app(\App\Http\Controllers\Api\ProjectInvestmentController::class);
        $response = $controller->approve(1);
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame('pending', \App\Models\StockTransfer::first()->status);
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
        $this->assertSame(422, $controller->approve(1)->status());
        $this->assertSame(1, DB::table('stock_transfers')->count());
        $this->assertSame(422, $controller->complete(1)->status());
    }

    public function test_recovered_stock_leaves_pool_only_when_dispatched_and_can_be_returned_manually(): void
    {
        $this->seedProjectShipment();
        $returned = \App\Models\ReturnedItem::create(['source_key' => 'recovered-1', 'product_id' => 1, 'quantity' => 1, 'available_quantity' => 1, 'serial_number' => 'REC-1', 'condition' => 'working']);
        $controller = app(\App\Http\Controllers\Api\ProjectItemController::class);
        $response = $controller->store(Request::create('/', 'POST', ['product_id' => 1, 'quantity' => 1, 'unit_price' => 500, 'returned_item_id' => $returned->id]), 1);
        $this->assertSame(201, $response->status(), $response->getContent());
        $this->assertSame(1, $returned->fresh()->available_quantity);
        $transfer = \App\Models\StockTransfer::first();
        $service = app(\App\Services\ProjectStockTransferService::class);
        $service->transition($transfer, 'in_transit');
        $this->assertSame(0, $returned->fresh()->available_quantity);
        $service->transition($transfer, 'completed');
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertSame(0, DB::table('stock_transactions')->count());
        app(\App\Http\Controllers\Api\ProjectInvestmentController::class)->cancel(1);
        $return = \App\Models\StockTransfer::where('project_action', 'return')->firstOrFail();
        $this->assertSame(0, $returned->fresh()->available_quantity);
        $service->transition($return, 'in_transit'); $service->transition($return, 'completed');
        $this->assertSame(1, $returned->fresh()->available_quantity);
    }

    public function test_cancelled_project_dispatch_restores_source_only_once(): void
    {
        $this->seedProjectShipment(); $transfer = $this->requestProjectGoods();
        $service = app(\App\Services\ProjectStockTransferService::class);
        $service->transition($transfer, 'in_transit');
        $service->transition($transfer, 'cancelled');
        $service->transition($transfer, 'cancelled');
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertEquals(0, DB::table('current_stocks')->where('warehouse_id', 2)->sum('quantity'));
        $this->assertSame(2, DB::table('stock_transactions')->count());
        $this->assertFalse(\App\Models\ProjectInvestmentItem::first()->stock_deducted);
    }

    public function test_cancelling_received_project_requires_manual_return(): void
    {
        $this->seedProjectShipment(); $transfer = $this->requestProjectGoods();
        $service = app(\App\Services\ProjectStockTransferService::class);
        $service->transition($transfer, 'in_transit'); $service->transition($transfer, 'completed');
        $controller = app(\App\Http\Controllers\Api\ProjectInvestmentController::class);
        $response = $controller->cancel(1);
        $this->assertSame(200, $response->status(), $response->getContent());
        $return = \App\Models\StockTransfer::where('project_action', 'return')->firstOrFail();
        $this->assertSame('pending', $return->status);
        $this->assertEquals(8, DB::table('products')->value('stock'));
        $this->assertEquals(2, DB::table('current_stocks')->where('warehouse_id', 2)->value('quantity'));
        $service->transition($return, 'in_transit'); $service->transition($return, 'completed');
        $this->assertEquals(10, DB::table('products')->value('stock'));
        $this->assertEquals(0, DB::table('current_stocks')->where('warehouse_id', 2)->value('quantity'));
        $this->assertFalse(\App\Models\ProjectInvestmentItem::first()->stock_deducted);
    }

    public function test_project_material_prices_audit_and_manual_receipt(): void
    {
        $this->seedProjectShipment();
        $this->actingAs(new \App\Models\User(['email' => 'fixture@example.test', 'role' => 'staff']), 'sanctum');
        $base = '/api/project-investments/1/materials';
        $this->postJson($base, ['name' => 'Rack', 'quantity_planned' => 2])->assertUnprocessable()->assertJsonValidationErrors('unit_price');
        $response = $this->postJson($base, ['name' => 'Rack', 'quantity_planned' => 2, 'unit_price' => 150, 'unit' => 'pcs'])->assertCreated();
        $id = $response->json('id');
        $this->assertEquals(300, DB::table('project_investments')->value('total_value'));
        $this->putJson('/api/project-materials/'.$id, ['unit_price' => 175])->assertOk();
        $this->assertEquals(350, DB::table('project_investments')->value('total_value'));
        $details = json_decode(DB::table('project_progress_logs')->orderByDesc('id')->value('details'), true);
        $this->assertEquals(150, $details['before']['unit_price']);
        $this->assertEquals(175, $details['after']['unit_price']);
        $this->postJson('/api/project-materials/'.$id.'/quantities', ['quantity_received' => 2])->assertUnprocessable();
        $this->postJson('/api/project-materials/'.$id.'/quantities', ['quantity_installed' => 1])->assertUnprocessable();
        $controller = new DeliveryRequestController; $key = 'material-'.$id;
        $this->assertSame($key, $controller->index(Request::create('/'))->getData(true)['data'][0]['id']);
        $this->assertSame(422, $controller->updateStatus(Request::create('/', 'PUT', ['status' => 'delivered']), $key)->status());
        $ship = Request::create('/', 'PUT', ['status' => 'shipped', 'courier' => 'Internal', 'tracking_number' => 'SJ-MAT', 'destination' => 'Project']);
        $this->assertSame(200, $controller->update($ship, $key)->status());
        $receive = $controller->update(Request::create('/', 'PUT', ['status' => 'delivered']), $key);
        $this->assertSame(200, $receive->status(), $receive->getContent());
        $this->assertEquals(2, DB::table('project_materials')->value('quantity_received'));
        $this->assertNotNull(DB::table('project_materials')->value('actual_delivery_date'));
        $this->assertSame(422, $controller->updateStatus(Request::create('/', 'PUT', ['status' => 'preparing']), $key)->status());
        $this->postJson('/api/project-materials/'.$id.'/quantities', ['quantity_installed' => 2])->assertOk()->assertJsonPath('status', 'installed');
        $this->deleteJson('/api/project-materials/'.$id)->assertUnprocessable();
        $this->assertSame('Rack', app(\App\Services\DeliveryNoteService::class)->data($key)['items'][0]['product']);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_item_price_correction_records_previous_value_without_stock_movement(): void
    {
        $this->seedProjectShipment(); $this->requestProjectGoods();
        $controller = app(\App\Http\Controllers\Api\ProjectItemController::class);
        $item = \App\Models\ProjectInvestmentItem::firstOrFail();
        $response = $controller->valuation(Request::create('/', 'PUT', ['unit_price' => 250, 'notes' => 'Actual purchase cost']), 1, $item->id);
        $this->assertSame(200, $response->status());
        $this->assertEquals(500, DB::table('project_investments')->value('total_value'));
        $change = \App\Models\ProjectItemChange::where('type', 'valuation')->firstOrFail();
        $this->assertEquals(100, $change->details['before']['unit_price']);
        $this->assertEquals(500, $change->details['total_price']);
        $this->assertSame(0, DB::table('stock_transactions')->count());
    }

    public function test_project_addition_requests_manual_shipment_and_updates_total_and_history(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('warehouses')->insert(['id' => 1, 'is_default' => 1]);
        DB::table('project_investments')->insert(['id' => 1, 'status' => 'active', 'warehouse_id' => 2, 'project_code' => 'PRJ-1']);
        $controller = new \App\Http\Controllers\Api\ProjectItemController;
        $response = $controller->store(Request::create('/api/project-investments/1/items', 'POST', ['product_id' => 1, 'quantity' => 2, 'unit_price' => 100, 'serial_numbers' => ['SN-1', 'SN-2']]), 1);
        $this->assertSame(201, $response->status(), $response->getContent());
        $this->assertEquals(200, DB::table('project_investments')->value('total_value'));
        $this->assertSame(['SN-1', 'SN-2'], $response->getData(true)['serial_numbers']);
        $this->assertSame(1, DB::table('project_item_changes')->count());
        $detail = $controller->show(1)->getData(true);
        $this->assertCount(1, $detail['project']['items']);
        $this->assertCount(1, $detail['changes']);
    }

    public function test_recovered_project_allocation_has_no_value_and_cannot_be_used_twice(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router', 'stock' => 10]);
        DB::table('project_investments')->insert(['id' => 1, 'status' => 'active', 'warehouse_id' => 2, 'project_code' => 'PRJ-1']);
        DB::table('warehouses')->insert(['id' => 1, 'is_default' => 1]);
        $returned = \App\Models\ReturnedItem::create(['source_key' => 'rma-1-0', 'product_id' => 1, 'serial_number' => 'REC-1', 'condition' => 'working', 'quantity' => 1, 'available_quantity' => 1]);
        $controller = new \App\Http\Controllers\Api\ProjectItemController;
        $request = Request::create('/api/project-investments/1/items', 'POST', ['product_id' => 1, 'quantity' => 1, 'unit_price' => 999, 'returned_item_id' => $returned->id]);
        $response = $controller->store($request, 1);
        $this->assertSame(201, $response->status(), $response->getContent());
        $this->assertEquals(0, $response->getData()->total_price);
        $this->assertSame(['REC-1'], $response->getData(true)['serial_numbers']);
        $this->assertEquals(0, DB::table('project_investments')->value('total_value'));
        $this->assertSame(422, $controller->store($request, 1)->status());
        $this->assertSame(1, DB::table('project_investment_items')->count());
        $this->assertEquals(10, DB::table('products')->value('stock'));
    }

    public function test_project_replacement_tracks_old_unit_as_defective_and_updates_only_its_serial(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('warehouses')->insert(['id' => 1, 'is_default' => 1]);
        DB::table('project_investments')->insert(['id' => 1, 'status' => 'active', 'warehouse_id' => 2, 'project_code' => 'PRJ-1']);
        $item = \App\Models\ProjectInvestmentItem::create(['project_investment_id' => 1, 'product_id' => 1, 'quantity' => 2, 'stock_deducted' => true, 'serial_numbers' => ['OLD-1', 'KEEP-1']]);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'project_defective_return', 1, 'Rusak', '2')->andReturn(true);
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $controller = new \App\Http\Controllers\Api\ProjectItemController;
        $request = Request::create('/api/project-investments/1/items/1/replace', 'POST', ['old_serial_numbers' => ['OLD-1'], 'new_serial_numbers' => ['NEW-1'], 'notes' => 'Rusak']);
        $response = $controller->replace($request, 1, $item->id);
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame(['NEW-1', 'KEEP-1'], $item->fresh()->serial_numbers);
        $this->assertSame('OLD-1', DB::table('returned_items')->value('serial_number'));
        $this->assertSame(422, $controller->replace($request, 1, $item->id)->status());
        $this->assertSame(1, DB::table('returned_items')->count());
    }

    public function test_replacement_correction_updates_the_actual_warranty_and_deducts_stock_once(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed']);
        DB::table('deliveries')->insert(['id' => 1, 'sale_id' => 1]);
        DB::table('delivery_items')->insert(['delivery_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-5']);
        DB::table('warranties')->insert([
            ['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OTHER-1'],
            ['id' => 5, 'sale_id' => 1, 'product_id' => 1, 'serial_number' => 'OLD-5'],
        ]);
        DB::table('rmas')->insert(['id' => 1, 'sale_id' => 1, 'warranty_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_number' => 'OLD-5', 'status' => 'completed', 'resolution' => 'repair', 'inspected_at' => now()]);
        DB::table('rma_shipments')->insert(['rma_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_numbers' => '["OLD-5"]', 'status' => 'delivered']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'rma_shipment', 1, \Mockery::type('string'))->andReturn(true);
        $this->app->instance(\App\Services\StockSyncService::class, $stock);
        $service = new \App\Services\RMAReplacementCorrectionService;
        $service->correct(1, ['NEW-151']);
        $service->correct(1, ['NEW-151']);
        $this->assertSame('NEW-151', DB::table('warranties')->where('id', 5)->value('serial_number'));
        $this->assertSame('OTHER-1', DB::table('warranties')->where('id', 1)->value('serial_number'));
        $this->assertEquals(5, DB::table('rmas')->value('warranty_id'));
        $this->assertSame('OLD-5', DB::table('returned_items')->value('serial_number'));
        $this->assertSame('NEW-151', DB::table('delivery_items')->value('serial_number'));
        $this->assertSame(1, DB::table('returned_items')->count());
        try {
            $service->correct(1, ['OLD-5']);
            $this->fail('SN retur cannot be reused as a replacement');
        } catch (\RuntimeException $e) {
            $this->assertSame('NEW-151', DB::table('rmas')->value('serial_number'));
        }
    }

    public function test_msa_replacement_updates_project_serials_and_registers_old_units_without_duplicate_stock(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('project_investments')->insert(['id' => 1, 'status' => 'active', 'warehouse_id' => 2]);
        DB::table('warehouses')->insert(['id' => 1, 'is_default' => 1]);
        $item = \App\Models\ProjectInvestmentItem::create(['project_investment_id' => 1, 'product_id' => 1, 'quantity' => 1, 'serial_numbers' => ['MSA-OLD']]);
        DB::table('msa_projects')->insert(['id' => 1, 'project_investment_id' => 1, 'product_id' => 1, 'quantity' => 1, 'msa_code' => 'MSA-1', 'status' => 'in_repair']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'project_defective_return', '1', 'Rusak', '2')->andReturn(true);
        $controller = new \App\Http\Controllers\Api\MSAProjectController($stock);
        $request = Request::create('/api/msa-projects/1/replace', 'POST', ['condition' => 'Rusak', 'serial_numbers' => ['MSA-OLD'], 'replacement_serial_numbers' => ['MSA-NEW']]);
        $response = $controller->replaceItem($request, 1);
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame(['MSA-NEW'], $item->fresh()->serial_numbers);
        $this->assertSame('MSA-OLD', DB::table('returned_items')->value('serial_number'));
        $this->assertSame(422, $controller->replaceItem($request, 1)->status());
        $this->assertSame(1, DB::table('project_item_changes')->count());
    }

    public function test_sale_edit_saves_form_fields_items_totals_and_adjusts_only_stock_difference(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('warehouses')->insert(['id' => 1, 'is_default' => 1]);
        DB::table('sales')->insert(['id' => 1, 'invoice_number' => 'INV-EDIT', 'status' => 'pending', 'customer_name' => 'Lama', 'warehouse_id' => 1, 'grand_total' => 200]);
        DB::table('sale_items')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 2, 'unit_price' => 100, 'subtotal' => 200]);
        DB::table('payments')->insert([
            ['payable_type' => \App\Models\Sale::class, 'payable_id' => 1, 'status' => 'paid', 'amount' => 50],
            ['payable_type' => \App\Models\Sale::class, 'payable_id' => 1, 'status' => 'unpaid', 'amount' => 150],
        ]);
        DB::table('invoices')->insert(['sale_id' => 1]);
        DB::table('deliveries')->insert(['sale_id' => 1, 'status' => 'preparing']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldReceive('deductStock')->once()->with(1, 1, 'sale', 1, \Mockery::type('string'), '1')->andReturn(true);
        $stock->shouldNotReceive('addStock');
        $controller = new \App\Http\Controllers\Api\SaleController($stock);
        $request = Request::create('/api/sales/1', 'PUT', [
            'status' => 'completed', 'invoice_number' => 'INV-EDIT', 'customer_name' => 'Pelanggan Baru', 'customer_phone' => '0812345',
            'po_number' => 'PO-REF-15',
            'sale_date' => '2026-10-15', 'due_date' => '2026-11-15', 'memo' => 'Memo edit', 'notes' => 'Pesan edit', 'discount_amount' => 10,
            'delivery_info' => ['courier' => 'JNE', 'tracking_number' => 'SJ-EDIT'],
            'items' => [['id' => 1, 'product_id' => 1, 'quantity' => 3, 'unit_price' => 120, 'description' => 'Deskripsi baru', 'unit' => 'unit', 'discount' => 0]],
        ]);
        foreach ([1, 2] as $save) {
            $response = $controller->update($request, 1);
            $this->assertSame(200, $response->status(), $response->getContent());
        }
        $this->assertSame('Pelanggan Baru', DB::table('sales')->value('customer_name'));
        $this->assertSame('PO-REF-15', DB::table('sales')->value('po_number'));
        $printData = app(\App\Services\DeliveryNoteService::class)->data('sale-1');
        $this->assertSame('PO-REF-15', $printData['po']);
        $this->assertSame('2026-11-15', DB::table('sales')->value('due_date'));
        $this->assertSame('Memo edit', DB::table('sales')->value('memo'));
        $this->assertSame('SJ-EDIT', DB::table('deliveries')->value('tracking_number'));
        $this->assertSame('Deskripsi baru', DB::table('sale_items')->value('description'));
        $this->assertSame(1, DB::table('sale_items')->count());
        $this->assertEquals(350, DB::table('sales')->value('grand_total'));
        $this->assertEquals(300, DB::table('payments')->where('status', 'unpaid')->value('amount'));
        $this->assertEquals(50, DB::table('payments')->where('status', 'paid')->value('amount'));
        $this->assertEquals(350, DB::table('invoices')->value('total'));
    }

    public function test_sale_item_changes_preserve_issued_serials_but_allow_price_edits(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'grand_total' => 100]);
        DB::table('sale_items')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100]);
        DB::table('warranties')->insert(['sale_id' => 1, 'product_id' => 1, 'serial_number' => 'ISSUED-1']);
        $stock = \Mockery::mock(\App\Services\StockSyncService::class);
        $stock->shouldNotReceive('deductStock');
        $stock->shouldNotReceive('addStock');
        $controller = new \App\Http\Controllers\Api\SaleController($stock);
        $request = fn ($quantity) => Request::create('/api/sales/1', 'PUT', ['status' => 'completed', 'items' => [['id' => 1, 'product_id' => 1, 'quantity' => $quantity, 'unit_price' => 120]]]);
        $this->assertSame(422, $controller->update($request(2), 1)->status());
        $this->assertSame(200, $controller->update($request(1), 1)->status());
        $this->assertEquals(120, DB::table('sales')->value('grand_total'));
        $this->assertSame('ISSUED-1', DB::table('warranties')->value('serial_number'));
    }

    public function test_edit_below_paid_amount_rolls_back_all_sale_changes(): void
    {
        DB::table('products')->insert(['id' => 1, 'title' => 'Router']);
        DB::table('sales')->insert(['id' => 1, 'status' => 'completed', 'customer_name' => 'Lama', 'grand_total' => 200]);
        DB::table('sale_items')->insert(['id' => 1, 'sale_id' => 1, 'product_id' => 1, 'quantity' => 2, 'unit_price' => 100, 'subtotal' => 200]);
        DB::table('payments')->insert(['payable_type' => \App\Models\Sale::class, 'payable_id' => 1, 'status' => 'paid', 'amount' => 200]);
        $controller = new \App\Http\Controllers\Api\SaleController(\Mockery::mock(\App\Services\StockSyncService::class));
        $response = $controller->update(Request::create('/api/sales/1', 'PUT', ['status' => 'completed', 'customer_name' => 'Baru', 'items' => [['id' => 1, 'product_id' => 1, 'quantity' => 2, 'unit_price' => 50]]]), 1);
        $this->assertSame(422, $response->status());
        $this->assertSame('Lama', DB::table('sales')->value('customer_name'));
        $this->assertEquals(100, DB::table('sale_items')->value('unit_price'));
        $this->assertEquals(200, DB::table('sales')->value('grand_total'));
    }

    public function test_bulk_serial_import_generates_collision_free_warranty_codes_for_large_batches(): void
    {
        $this->inspectionUser('admin');
        Schema::table('warranties', fn (Blueprint $table) => $table->unique('warranty_code'));
        $delivery = $this->serialDeliveryFixture(150);
        $export = new \App\Exports\DeliverySerialTemplate($delivery, [1 => 125]);
        $rows = $export->array();
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $active = $sheet->getActiveSheet();
        $active->fromArray([$export->headings(), ...$rows]);
        foreach (range(2, 151) as $index) {
            $active->setCellValueExplicit('F'.$index, 'H660GM-A-SN-'.($index - 1), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $path = tempnam(sys_get_temp_dir(), 'bulk-serial-').'.xlsx';
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
            $uploaded = new \Illuminate\Http\UploadedFile($path, 'serials.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $response = $this->post('/api/deliveries/'.$delivery->id.'/import-serials', ['file' => $uploaded], ['Accept' => 'application/json']);
            $response->assertOk()->assertJsonPath('imported_count', 150)->assertJsonPath('warranties_created', 150);
            $this->assertSame(150, DB::table('warranties')->count());
            $this->assertSame(150, DB::table('warranties')->distinct()->count('warranty_code'));
        } finally {
            @unlink($path);
        }
    }

    public function test_warranty_sales_endpoint_and_delivery_note_exclude_non_database_items_from_warranty_and_sn_lists(): void
    {
        $this->inspectionUser('admin');
        DB::table('products')->insert(['id' => 1, 'title' => 'H660GM-A', 'sku' => 'H660']);
        DB::table('sales')->insert([
            ['id' => 1, 'invoice_number' => 'INV-MIXED', 'status' => 'pending', 'sale_date' => '2026-11-28'],
            ['id' => 2, 'invoice_number' => 'INV-MANUAL-ONLY', 'status' => 'pending', 'sale_date' => '2026-11-28'],
        ]);
        DB::table('sale_items')->insert([
            ['sale_id' => 1, 'product_id' => 1, 'quantity' => 125, 'description' => null],
            ['sale_id' => 1, 'product_id' => null, 'quantity' => 1, 'description' => 'Rack 42 u'],
            ['sale_id' => 1, 'product_id' => null, 'quantity' => 250, 'description' => 'Kabel FO 24 Core'],
            ['sale_id' => 2, 'product_id' => null, 'quantity' => 1, 'description' => 'Jasa Instalasi'],
        ]);
        DB::table('project_investments')->insert(['id' => 1, 'project_code' => 'PRJ-1', 'client_name' => 'Client']);
        DB::table('project_materials')->insert(['id' => 1, 'project_investment_id' => 1, 'name' => 'Kabel FO 24 Core', 'quantity_planned' => 250]);

        $warrantySales = $this->getJson('/api/sales?include_warranty_status=1')->assertOk()->json('data');
        $this->assertCount(1, $warrantySales, 'Sales with only non-database items must not appear in warranty list');
        $this->assertSame('INV-MIXED', $warrantySales[0]['invoice_number']);
        $this->assertCount(1, $warrantySales[0]['items'], 'Non-database items must be excluded from warranty sale items');
        $this->assertSame(1, (int) $warrantySales[0]['items'][0]['product_id']);

        $materialNote = $this->getJson('/api/delivery-requests/material-1/print-data')->assertOk()->json();
        $this->assertNull($materialNote['items'][0]['product_id']);
        $this->assertSame('Kabel FO 24 Core', $materialNote['items'][0]['product']);
    }

    public function test_lending_shipping_status_is_separate_from_borrowing_status(): void
    {
        DB::table('lendings')->insert(['id' => 1, 'quantity' => 2, 'status' => 'borrowed', 'lending_code' => 'LND-1']);
        $controller = new DeliveryRequestController;
        foreach (['shipped', 'delivered'] as $status) {
            $response = $controller->update(Request::create('/api/delivery-requests/lending-1', 'PUT', [
                'status' => $status, 'courier' => 'Internal', 'tracking_number' => 'SJ-002', 'destination' => 'Peminjam',
            ]), 'lending-1');
            $this->assertSame(200, $response->status());
        }
        $this->assertSame('borrowed', DB::table('lendings')->value('status'));
        $row = $controller->index(Request::create('/api/delivery-requests'))->getData(true)['data'][0];
        $this->assertSame('delivered', $row['status']);
    }
}
