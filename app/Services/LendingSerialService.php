<?php

namespace App\Services;

use App\Models\{DeliveryFulfillment, Lending};
use Illuminate\Support\Facades\DB;

class LendingSerialService
{
    public function data(Lending $lending): array
    {
        $lending->loadMissing(['product', 'returns']);
        $fulfillment = DeliveryFulfillment::where('request_key', 'lending-'.$lending->id)->first();
        $status = $lending->status === 'returned' ? 'delivered' : ($fulfillment?->status ?? 'preparing');
        return $lending->toArray() + ['shipping_status' => $status,
            'serials_editable' => in_array($lending->status, ['borrowed', 'overdue'], true) && $status === 'preparing' && $lending->returns->isEmpty(),
            'tracking_number' => $fulfillment?->tracking_number, 'courier' => $fulfillment?->courier];
    }

    public function save(int $id, array $serials, ?array $productNumbers = null): array
    {
        return DB::transaction(function () use ($id, $serials, $productNumbers) {
            $lending = Lending::whereKey($id)->lockForUpdate()->firstOrFail();
            if (!$this->data($lending)['serials_editable']) throw new \RuntimeException('SN pinjaman hanya dapat diubah sebelum pengiriman dikirim dan sebelum ada pengembalian barang.');
            $serials = array_map(fn ($serial) => trim((string) $serial), $serials);
            if (count($serials) !== $lending->quantity || count(array_unique(array_map('strtolower', $serials))) !== $lending->quantity ||
                collect($serials)->contains(fn ($serial) => $serial === '' || strlen($serial) > 255 || preg_match('/[,\r\n]/', $serial))) {
                throw new \RuntimeException('Isi satu SN unik untuk setiap unit barang pinjaman, sesuai jumlah barang.');
            }
            $numbers = $productNumbers === null
                ? ShipmentProductNumbers::forSerials($lending->serial_numbers ?? [], $lending->product_numbers, $serials)
                : ShipmentProductNumbers::normalize($productNumbers, $lending->quantity);
            $lending->update(['serial_numbers' => array_values($serials), 'product_numbers' => $numbers]);
            return $this->data($lending);
        });
    }
}
