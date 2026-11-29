<?php

namespace App\Exports;

use App\Models\RMAShipment;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class RMAReplacementSerialTemplate extends StringValueBinder implements FromArray, WithHeadings, WithCustomValueBinder
{
    public function __construct(private RMAShipment $shipment) {}

    public function headings(): array
    {
        return ['sku', 'product_name', 'quantity', 'damaged_serial_number', 'damage_notes', 'serial_number', 'product_number'];
    }

    public function array(): array
    {
        $this->shipment->loadMissing('rma', 'product');
        $originals = $this->shipment->damaged_serial_numbers ?: app(\App\Services\RMAShipmentSerialService::class)->originalSerials($this->shipment);
        $notes = $this->shipment->damage_notes ?: $this->shipment->rma?->condition;
        $rows = [];
        for ($index = 0; $index < $this->shipment->quantity; $index++) {
            $rows[] = [$this->shipment->product?->sku ?? '', $this->shipment->product?->title ?? '', 1,
                $originals[$index] ?? '', $notes ?? '', $this->shipment->serial_numbers[$index] ??
                    ($this->shipment->rma?->resolution === 'repair' ? ($originals[$index] ?? '') : ''), $this->shipment->product_numbers[$index] ?? ''];
        }
        return $rows;
    }
}
