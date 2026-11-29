<?php

namespace App\Services;

class ShipmentProductNumbers
{
    public static function normalize(array $values, int $quantity): array
    {
        if (count($values) !== $quantity || !array_is_list($values)) throw new \RuntimeException('Isi satu posisi product_number per unit; nilainya boleh kosong.');
        return array_map(function ($value) {
            if ($value !== null && !is_string($value)) throw new \RuntimeException('product_number harus berupa teks atau kosong.');
            $value = trim($value ?? '');
            if (mb_strlen($value) > 255) throw new \RuntimeException('product_number maksimal 255 karakter.');
            return $value === '' ? null : $value;
        }, $values);
    }

    public static function forSerials(array $previousSerials, ?array $previousNumbers, array $serials, array $fallback = []): array
    {
        $lookup = $fallback;
        foreach ($previousSerials as $index => $serial) {
            if (array_key_exists($index, $previousNumbers ?? [])) $lookup[strtolower(trim($serial))] = $previousNumbers[$index];
        }
        return array_map(fn ($serial) => $lookup[strtolower(trim($serial))] ?? null, $serials);
    }
}
