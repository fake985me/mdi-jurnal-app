<?php

namespace App\Imports;

use App\Services\RMAShipmentGroupService;
use Maatwebsite\Excel\Concerns\{ToArray, WithHeadingRow};

class RMAGroupSerialImport implements ToArray, WithHeadingRow
{
    public function __construct(private int $groupId) {}
    public function array(array $rows)
    {
        $service = app(RMAShipmentGroupService::class);
        $members = $service->members($this->groupId)->keyBy(fn ($member) => $member->rma->rma_code);
        $items = [];
        $withNumbers = collect($rows)->contains(fn ($row) => array_key_exists('product_number', $row));
        foreach ($rows as $row) {
            if (!array_filter($row, fn ($value) => trim((string) $value) !== '')) continue;
            $code = trim((string) ($row['rma_code'] ?? ''));
            $member = $members->get($code);
            if (!$member) throw new \RuntimeException('rma_code pada file harus termasuk pengiriman gabungan ini.');
            if (trim((string) ($row['sku'] ?? '')) !== (string) $member->product?->sku) throw new \RuntimeException($code.': SKU tidak sesuai klaim.');
            $original = trim((string) ($row['damaged_serial_number'] ?? ''));
            $notes = trim((string) ($row['damage_notes'] ?? ''));
            if ($original === '' || $notes === '') throw new \RuntimeException($code.': SN barang rusak dan keterangan kerusakan wajib diisi.');
            $items[$code] ??= ['id' => $member->id, 'damaged_serial_numbers' => [], 'damage_notes' => $notes];
            if ($items[$code]['damage_notes'] !== $notes) throw new \RuntimeException($code.': gunakan keterangan kerusakan yang sama pada seluruh unit klaim ini.');
            $items[$code]['damaged_serial_numbers'][] = $original;
            if ($withNumbers) {
                $number = trim((string) ($row['product_number'] ?? ''));
                $items[$code]['product_numbers'][] = $number === '' ? null : $number;
            }
            $serial = trim((string) ($row['serial_number'] ?? ''));
            if ($member->rma->resolution === 'replace' || $serial !== '') $items[$code]['serial_numbers'][] = $serial;
        }
        $service->saveSerials($this->groupId, array_values($items));
    }
}
