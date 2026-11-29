<?php

namespace App\Imports;

use App\Models\RMAShipment;
use App\Services\RMAShipmentSerialService;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class RMAReplacementSerialImport implements ToArray, WithHeadingRow
{
    public function __construct(private RMAShipment $shipment) {}

    public function array(array $rows)
    {
        $serials = [];
        $damaged = [];
        $notes = [];
        $productNumbers = [];
        $withNumbers = false;
        $this->shipment->loadMissing('product');
        foreach ($rows as $row) {
            $serial = trim((string) ($row['serial_number'] ?? ''));
            $original = trim((string) ($row['damaged_serial_number'] ?? ''));
            $note = trim((string) ($row['damage_notes'] ?? ''));
            $number = trim((string) ($row['product_number'] ?? ''));
            if ($serial === '' && $original === '' && $note === '' && $number === '') continue;
            if ($original === '' || $note === '') throw new \RuntimeException('Setiap baris wajib memuat damaged_serial_number dan damage_notes. Unduh template RMA terbaru.');
            $sku = trim((string) ($row['sku'] ?? ''));
            $name = trim((string) ($row['product_name'] ?? ''));
            if (($sku !== '' && $sku !== $this->shipment->product?->sku) ||
                ($sku === '' && $name !== $this->shipment->product?->title)) {
                throw new \RuntimeException('Produk pada file tidak sesuai dengan barang pengganti RMA.');
            }
            $serials[] = $serial;
            $damaged[] = $original;
            $notes[] = $note;
            $productNumbers[] = $number === '' ? null : $number;
            $withNumbers = $withNumbers || array_key_exists('product_number', $row);
        }
        $notes = array_values(array_unique($notes));
        if (count($notes) !== 1) throw new \RuntimeException('Gunakan keterangan kerusakan yang sama untuk semua unit dalam satu pengiriman RMA.');
        $this->shipment->loadMissing('rma');
        $outgoing = $this->shipment->rma?->resolution === 'repair' && !array_filter($serials) ? null : $serials;
        $saved = app(RMAShipmentSerialService::class)->save($this->shipment, $damaged, $notes[0], $outgoing, $withNumbers ? $productNumbers : null);
        $this->shipment->setRawAttributes($saved->getAttributes(), true);
    }
}
