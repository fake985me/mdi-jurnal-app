<?php

namespace App\Exports;

use App\Models\Delivery;
use Maatwebsite\Excel\Concerns\{FromArray, WithHeadings, WithStyles, WithColumnWidths, WithCustomValueBinder};
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DeliverySerialTemplate extends StringValueBinder implements FromArray, WithHeadings, WithStyles, WithColumnWidths, WithCustomValueBinder
{
    public function __construct(protected Delivery $delivery, protected array $boxSizes = []) {}

    public function headings(): array
    {
        return ['sku', 'product_name', 'box_number', 'units_per_box', 'no', 'serial_number', 'product_number'];
    }

    public function array(): array
    {
        $this->delivery->loadMissing('sale.items.product', 'items');
        $rows = [];
        foreach ($this->delivery->sale->items->whereNotNull('product_id')->groupBy('product_id') as $productId => $items) {
            $product = $items->first()->product;
            $quantity = (int) $items->sum('quantity');
            $existing = $this->delivery->items->where('product_id', $productId);
            $size = max(1, (int) ($this->boxSizes[$productId] ?? $existing->first(fn ($item) => $item->units_per_box)?->units_per_box ?? $quantity));
            $serials = $existing->filter(fn ($item) => trim((string) $item->serial_number) !== '')
                ->sortBy([['box_number', 'asc'], ['id', 'asc']])->flatMap(fn ($item) => collect(preg_split('/[,\r\n]+/', $item->serial_number))
                    ->map(fn ($serial) => trim($serial))->filter()->values()
                    ->map(fn ($serial, $index) => ['serial' => $serial, 'product_number' => $index === 0 ? $item->product_number : null]))->values();
            for ($index = 0; $index < $quantity; $index++) {
                $unit = $serials->get($index);
                $rows[] = [$product?->sku ?? '', $product?->title ?? '', intdiv($index, $size) + 1,
                    $size, ($index % $size) + 1, $unit['serial'] ?? '', $unit['product_number'] ?? ''];
            }
        }
        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:G1')->applyFromArray(['font' => ['bold' => true],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'BFBFBF']]]);
        $last = $sheet->getHighestRow();
        if ($last > 1) {
            $sheet->getStyle("A2:G{$last}")->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle("F2:G{$last}")->applyFromArray(['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FEFCE8']]]);
        }
        $sheet->freezePane('A2');
        $sheet->getComment('D1')->getText()->createTextRun('Jumlah isi per box. Gunakan nilai yang sama untuk semua baris produk ini.');
        $sheet->getComment('C1')->getText()->createTextRun('Nomor box. Kosongkan untuk pembagian otomatis sesuai units_per_box.');
        $sheet->getComment('E1')->getText()->createTextRun('Nomor urut dimulai lagi dari 1 pada setiap box.');
        $sheet->getComment('F1')->getText()->createTextRun('Satu serial per unit. Pertahankan nol di depan.');
        $sheet->getComment('G1')->getText()->createTextRun('Product number opsional; boleh kosong. Teks bebas maksimal 255 karakter, termasuk nol di depan.');
        return [];
    }

    public function columnWidths(): array
    {
        return ['A' => 18, 'B' => 38, 'C' => 14, 'D' => 16, 'E' => 8, 'F' => 30, 'G' => 24];
    }
}
