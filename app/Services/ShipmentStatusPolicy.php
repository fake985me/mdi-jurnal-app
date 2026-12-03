<?php

namespace App\Services;

class ShipmentStatusPolicy
{
    public static function allowed(string $key, string $status): array
    {
        return match ($status) {
            'preparing' => ['preparing', 'shipped', 'in_transit', 'cancelled'],
            'shipped' => ['shipped', 'in_transit', 'delivered', 'cancelled'],
            'in_transit' => ['in_transit', 'delivered', 'cancelled'],
            'delivered' => ['delivered'],
            'cancelled' => preg_match('/^(material|stock|lending|installation)-/', $key) ? ['cancelled', 'preparing'] : ['cancelled'],
            default => [$status],
        };
    }
}
