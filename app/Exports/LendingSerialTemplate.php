<?php

namespace App\Exports;

use App\Models\Lending;
use Maatwebsite\Excel\Concerns\{FromArray, WithHeadings, WithCustomValueBinder, WithColumnWidths};
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class LendingSerialTemplate extends StringValueBinder implements FromArray, WithHeadings, WithCustomValueBinder, WithColumnWidths
{
    public function __construct(private Lending $lending) {}
    public function headings(): array { return ['sku', 'product_name', 'quantity', 'serial_number', 'product_number']; }
    public function array(): array
    {
        $this->lending->loadMissing('product');
        $rows = [];
        for ($index = 0; $index < $this->lending->quantity; $index++) {
            $rows[] = [$this->lending->product?->sku ?? '', $this->lending->product?->title ?? '', 1,
                $this->lending->serial_numbers[$index] ?? '', $this->lending->product_numbers[$index] ?? ''];
        }
        return $rows;
    }
    public function columnWidths(): array { return ['A' => 20, 'B' => 38, 'C' => 12, 'D' => 30, 'E' => 30]; }
}
