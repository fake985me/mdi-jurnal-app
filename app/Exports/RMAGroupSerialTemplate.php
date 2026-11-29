<?php

namespace App\Exports;

use App\Services\RMAShipmentGroupService;
use Maatwebsite\Excel\Concerns\{FromArray, WithHeadings, WithCustomValueBinder, WithColumnWidths};
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class RMAGroupSerialTemplate extends StringValueBinder implements FromArray, WithHeadings, WithCustomValueBinder, WithColumnWidths
{
    public function __construct(private int $groupId) {}
    public function headings(): array { return ['rma_code', 'sku', 'product_name', 'quantity', 'damaged_serial_number', 'damage_notes', 'serial_number', 'product_number']; }
    public function array(): array
    {
        return app(RMAShipmentGroupService::class)->members($this->groupId)->flatMap(fn ($member) =>
            array_map(fn ($row) => [$member->rma->rma_code, ...$row], (new RMAReplacementSerialTemplate($member))->array()))->all();
    }
    public function columnWidths(): array { return ['A' => 30, 'B' => 20, 'C' => 35, 'D' => 10, 'E' => 30, 'F' => 50, 'G' => 30, 'H' => 30]; }
}
