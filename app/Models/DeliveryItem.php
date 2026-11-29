<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeliveryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'delivery_id',
        'product_id',
        'quantity',
        'serial_number',
        'product_number',
        'mac_address',
        'box_number',
        'units_per_box',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'box_number' => 'integer',
        'units_per_box' => 'integer',
    ];

    /**
     * Get the delivery
     */
    public function delivery()
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * Get the product
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
