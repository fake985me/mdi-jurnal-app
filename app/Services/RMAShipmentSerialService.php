<?php

namespace App\Services;

use App\Models\{Delivery, DeliveryItem, RMA, RMAShipment};
use Illuminate\Support\Facades\DB;

class RMAShipmentSerialService
{
    public function originalSerials(RMAShipment $shipment): array
    {
        $shipment->loadMissing('rma');
        return $this->split($shipment->rma?->returned_serial_number ?: $shipment->rma?->serial_number);
    }

    public function split(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $value ?? '')), fn ($serial) => $serial !== ''));
    }

    private function validateSerials(array $serials, int $quantity, string $label): array
    {
        $serials = array_map(fn ($serial) => trim((string) $serial), $serials);
        if (count($serials) !== $quantity || count(array_unique(array_map('strtolower', $serials))) !== $quantity ||
            collect($serials)->contains(fn ($serial) => $serial === '' || strlen($serial) > 255 || preg_match('/[,\r\n]/', $serial))) {
            throw new \RuntimeException("{$label}: isi satu SN unik per unit sesuai jumlah barang.");
        }
        return $serials;
    }

    private function sameSerials(array $left, array $right): bool
    {
        $left = array_map('strtolower', $left); $right = array_map('strtolower', $right);
        sort($left); sort($right);
        return $left === $right;
    }

    public function save(RMAShipment $shipment, array $damaged, string $notes, ?array $outgoing = null, ?array $productNumbers = null): RMAShipment
    {
        return DB::transaction(function () use ($shipment, $damaged, $notes, $outgoing, $productNumbers) {
            $locked = RMAShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $rma = RMA::whereKey($locked->rma_id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('rma', $rma);
            if ($locked->status !== 'pending' || $rma->status !== 'processed') {
                throw new \RuntimeException('Data serial dan kerusakan hanya dapat diisi sebelum pengiriman RMA dikirim.');
            }
            $damaged = $this->validateSerials($damaged, $locked->quantity, 'SN barang rusak');
            if (!$this->sameSerials($damaged, $this->originalSerials($locked))) {
                throw new \RuntimeException('SN barang rusak harus sesuai dengan SN asal pada klaim RMA.');
            }
            if (trim($notes) === '' || mb_strlen($notes) > 5000) throw new \RuntimeException('Keterangan kerusakan wajib diisi (maksimal 5000 karakter).');
            if ($productNumbers !== null) {
                $numberPairs = array_combine(array_map('strtolower', $damaged), ShipmentProductNumbers::normalize($productNumbers, $locked->quantity));
                $productNumbers = array_map(fn ($serial) => $numberPairs[strtolower($serial)], $this->originalSerials($locked));
            }
            $locked->update(['damaged_serial_numbers' => $this->originalSerials($locked), 'damage_notes' => trim($notes)]);
            if ($rma->resolution === 'replace') {
                $outgoing = $this->validateSerials($outgoing ?? [], $locked->quantity, 'SN barang pengganti');
                // Preserve original -> replacement pairs even when Excel rows are reordered.
                $pairs = array_combine(array_map('strtolower', $damaged), $outgoing);
                $outgoing = array_map(fn ($serial) => $pairs[strtolower($serial)], $this->originalSerials($locked));
                app(RMAReplacementSerialService::class)->replace($locked, $outgoing, $productNumbers);
            } elseif ($rma->resolution === 'repair') {
                if ($outgoing !== null && !$this->sameSerials($this->validateSerials($outgoing, $locked->quantity, 'SN barang perbaikan'), $damaged)) {
                    throw new \RuntimeException('SN barang perbaikan harus sama dengan SN barang rusak yang diklaim.');
                }
                $rma->update(['returned_serial_number' => $rma->returned_serial_number ?: implode(', ', $this->originalSerials($locked))]);
                $serials = $this->originalSerials($locked);
                $sourceItems = DeliveryItem::whereIn('delivery_id', Delivery::where('sale_id', $rma->sale_id)->pluck('id'))
                    ->where('product_id', $locked->product_id)->lockForUpdate()->get();
                $fallback = $sourceItems->mapWithKeys(fn ($item) => [strtolower(trim($item->serial_number ?? '')) => $item->product_number])->all();
                $numbers = $productNumbers ?? ShipmentProductNumbers::forSerials($locked->serial_numbers ?? [], $locked->product_numbers, $serials, $fallback);
                $locked->update(['serial_numbers' => $serials, 'product_numbers' => $numbers]);
                $numberMap = array_combine(array_map('strtolower', $serials), $numbers);
                foreach ($sourceItems as $item) {
                    $key = strtolower(trim($item->serial_number ?? ''));
                    if (array_key_exists($key, $numberMap)) $item->update(['product_number' => $numberMap[$key]]);
                }
            } else {
                throw new \RuntimeException('Hasil inspeksi harus berupa perbaikan atau penggantian.');
            }
            return $locked->fresh(['rma.sale', 'product']);
        });
    }

    public function assertReady(RMAShipment $shipment): void
    {
        $damaged = $this->validateSerials($shipment->damaged_serial_numbers ?? [], $shipment->quantity, 'SN barang rusak wajib diisi sebelum dikirim');
        if (!$this->sameSerials($damaged, $this->originalSerials($shipment))) throw new \RuntimeException('SN barang rusak tidak sesuai dengan klaim RMA.');
        if (trim($shipment->damage_notes ?? '') === '') throw new \RuntimeException('Keterangan kerusakan wajib diisi sebelum pengiriman RMA.');
        $outgoing = $this->validateSerials($shipment->serial_numbers ?? [], $shipment->quantity, 'SN barang yang dikirim');
        if ($shipment->rma?->resolution === 'repair' && !$this->sameSerials($damaged, $outgoing)) throw new \RuntimeException('SN perbaikan harus sesuai SN barang asal.');
        if ($shipment->rma?->resolution === 'replace' && array_intersect(array_map('strtolower', $damaged), array_map('strtolower', $outgoing))) {
            throw new \RuntimeException('SN barang pengganti harus berbeda dari SN barang rusak.');
        }
    }
}
