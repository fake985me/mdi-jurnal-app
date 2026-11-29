<?php

namespace App\Services;

use App\Models\{RMA, RMAShipment};
use Illuminate\Support\Facades\DB;

class RMAInspectionService
{
    public function inspect(int $id, array $data): array
    {
        return DB::transaction(function () use ($id, $data) {
            $rma = RMA::whereKey($id)->lockForUpdate()->firstOrFail();
            if (!in_array($rma->status, ['pending', 'approved', 'received'], true)) {
                throw new \RuntimeException('Hasil pengecekan sudah disimpan atau klaim tidak dapat diproses.');
            }
            $rma->load('sale');
            $originalSerials = app(RMAShipmentSerialService::class)->split($rma->returned_serial_number ?: $rma->serial_number);
            $replace = $data['result'] === 'replace';
            $rma->update([
                'status' => 'processed', 'received_date' => $rma->received_date ?? now(),
                'resolution' => $replace ? 'replace' : 'repair',
                'condition' => trim($data['condition']), 'condition_level' => $replace ? 'damaged_total' : 'working',
                'replacement_requested' => $replace, 'inspected_at' => now(),
            ]);
            $shipment = RMAShipment::firstOrCreate(['rma_id' => $rma->id], [
                'shipment_code' => 'SHIP-'.$rma->rma_code, 'product_id' => $rma->product_id,
                'quantity' => $rma->quantity, 'status' => 'pending',
                'damaged_serial_numbers' => $originalSerials,
                'damage_notes' => trim($data['condition']),
                'recipient_name' => $rma->customer_name,
                'recipient_address' => $rma->sale?->customer_address,
                'recipient_phone' => $rma->customer_contact,
                'notes' => $replace ? 'Pengiriman barang pengganti: '.$data['condition'] : 'Pengembalian barang normal: '.$data['condition'],
                'user_id' => auth()->id(),
            ]);
            if (!$shipment->damaged_serial_numbers || !trim($shipment->damage_notes ?? '')) {
                $shipment->update(['damaged_serial_numbers' => $shipment->damaged_serial_numbers ?: $originalSerials,
                    'damage_notes' => trim($shipment->damage_notes ?? '') !== '' ? $shipment->damage_notes : trim($data['condition'])]);
            }
            if ($replace && !empty($data['replacement_serial_numbers'])) {
                app(RMAReplacementSerialService::class)->replace($shipment, $data['replacement_serial_numbers']);
            } elseif (!$replace) {
                $shipment->update(['serial_numbers' => array_map('trim', explode(',', $rma->serial_number ?? ''))]);
            }
            return ['rma' => $rma->fresh(), 'shipment' => $shipment->fresh()];
        });
    }
}
