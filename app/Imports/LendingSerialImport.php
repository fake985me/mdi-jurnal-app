<?php

namespace App\Imports;

use App\Models\Lending;
use App\Services\LendingSerialService;
use Maatwebsite\Excel\Concerns\{ToArray, WithHeadingRow};

class LendingSerialImport implements ToArray, WithHeadingRow
{
    public function __construct(private Lending $lending) {}
    public function array(array $rows)
    {
        $this->lending->loadMissing('product');
        $serials = []; $numbers = []; $withNumbers = false;
        foreach ($rows as $row) {
            if (!array_filter($row, fn ($value) => trim((string) $value) !== '')) continue;
            $sku = trim((string) ($row['sku'] ?? '')); $name = trim((string) ($row['product_name'] ?? ''));
            if (($sku !== '' && $sku !== $this->lending->product?->sku) || ($sku === '' && ($name === '' || $name !== $this->lending->product?->title))) {
                throw new \RuntimeException('SKU/nama produk pada file harus sesuai barang pinjaman ini.');
            }
            $serials[] = trim((string) ($row['serial_number'] ?? ''));
            $number = trim((string) ($row['product_number'] ?? ''));
            $numbers[] = $number === '' ? null : $number;
            $withNumbers = $withNumbers || array_key_exists('product_number', $row);
        }
        app(LendingSerialService::class)->save($this->lending->id, $serials, $withNumbers ? $numbers : null);
    }
}
