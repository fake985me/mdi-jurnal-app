<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{DeliveryFulfillment, InstallationEntry, Product};
use App\Services\InstallationShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallationShipmentSerialController extends Controller
{
    private function product(InstallationEntry $entry): ?Product
    {
        return $entry->currentStock?->product ?? $entry->returnedItem?->product ?? $entry->serialProduct;
    }

    private function editable(InstallationEntry $entry, string $status): bool
    {
        return !$entry->voided_at && in_array($entry->project->status, ['approved', 'active'], true)
            && ($status === 'preparing' || (in_array($status, ['shipped', 'in_transit'], true) && !$entry->serial_numbers));
    }

    public function show(int $id)
    {
        $entry = InstallationEntry::with(['project', 'line', 'currentStock.product', 'returnedItem.product', 'serialProduct'])->findOrFail($id);
        app(InstallationShipmentService::class)->validateRequest($entry);
        $fulfillment = DeliveryFulfillment::where('request_key', 'installation-'.$id)->first();
        $status = $fulfillment?->status ?? 'preparing';
        $serials = $entry->serial_numbers ?? ($entry->returnedItem?->serial_number ? [$entry->returnedItem->serial_number] : []);
        return response()->json([
            'id' => $id, 'quantity' => (float) $entry->quantity, 'product' => $this->product($entry),
            'serial_numbers' => $serials, 'product_numbers' => $entry->product_numbers ?? [],
            'serial_packing' => $entry->serial_packing ?? [],
            'status' => $status, 'serials_editable' => $this->editable($entry, $status),
            'product_selectable' => !$entry->current_stock_id && !$entry->returned_item_id,
            'tracking_number' => $fulfillment?->tracking_number,
            'sale' => ['invoice_number' => app(InstallationShipmentService::class)->documentNumber($entry), 'customer_name' => $entry->project->client_name],
            'item_name' => $entry->line->name,
        ]);
    }

    public function save(Request $request, int $id, bool $allowPartial = false)
    {
        $data = $request->validate([
            'product_id' => 'nullable|integer|exists:products,id',
            'serial_numbers' => 'required|array|min:1|max:100000',
            'serial_numbers.*' => 'required|string|max:255',
            'product_numbers' => 'sometimes|array|max:100000',
            'product_numbers.*' => 'nullable|string|max:255',
            'serial_packing' => 'sometimes|array',
            'serial_packing.*.box_number' => 'sometimes|integer|min:1|max:100000',
            'serial_packing.*.units_per_box' => 'sometimes|integer|min:1|max:100000',
        ]);
        DB::transaction(function () use ($id, $data, $allowPartial) {
            $candidate = InstallationEntry::findOrFail($id);
            $candidate->project()->lockForUpdate()->firstOrFail();
            $entry = InstallationEntry::lockForUpdate()->findOrFail($id);
            app(InstallationShipmentService::class)->validateRequest($entry);
            $status = DeliveryFulfillment::where('request_key', 'installation-'.$id)->value('status') ?? 'preparing';
            $this->check($this->editable($entry, $status), 'SN pengiriman yang sudah diproses tidak dapat diganti.');
            $product = $this->product($entry);
            if (!empty($data['product_id'])) {
                $this->check(!$entry->current_stock_id && !$entry->returned_item_id || $product?->id === (int) $data['product_id'], 'Produk harus sesuai sumber stok.');
                $product = Product::findOrFail($data['product_id']);
            }
            $this->check($product && !$product->is_asset, 'Pilih produk barang yang terdaftar di database.');
            $serials = array_map('trim', $data['serial_numbers']);
            $normalized = array_map('strtolower', $serials);
            $this->check(($allowPartial ? count($serials) <= (float) $entry->quantity : (float) count($serials) === (float) $entry->quantity) && !in_array('', $normalized, true)
                && count(array_unique($normalized)) === count($normalized), 'Isi satu SN unik untuk setiap unit barang.');
            $this->check(!collect($serials)->contains(fn ($serial) => preg_match('/[,\r\n]/', $serial)), 'Isi satu SN per baris.');
            if ($entry->returnedItem?->serial_number) $this->check($serials === [$entry->returnedItem->serial_number], 'SN stok RMA harus sesuai unit asal.');
            if (isset($data['product_numbers'])) $this->check(count($data['product_numbers']) === count($serials), 'Jumlah nomor produk harus sesuai jumlah SN.');
            foreach (InstallationEntry::where('project_investment_id', $entry->project_investment_id)->where('id', '!=', $id)
                ->whereNull('voided_at')->whereNotNull('serial_numbers')->get() as $other) {
                if ($this->product($other)?->id === $product->id) $this->check(!array_intersect($normalized, array_map('strtolower', $other->serial_numbers)), 'SN sudah digunakan pada pengiriman proyek lainnya.');
            }
            $entry->update(['serial_product_id' => $product->id, 'serial_numbers' => $serials,
                ...($allowPartial ? ['serial_packing' => $data['serial_packing'] ?? []] : []),
                'product_numbers' => isset($data['product_numbers']) ? array_map(fn ($number) => trim((string) $number) === '' ? null : trim($number), $data['product_numbers']) : $entry->product_numbers]);
            app(\App\Services\InstallationWarrantyService::class)->sync($entry);
        }, 3);
        return $this->show($id);
    }

    private function check(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['serial_numbers' => $message]);
    }
}
