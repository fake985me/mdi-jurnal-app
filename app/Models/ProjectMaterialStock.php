<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectMaterialStock extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['quantity' => 'decimal:3', 'converted_quantity' => 'decimal:3', 'converted_at' => 'datetime'];
    protected $appends = ['catalogue_quantity'];
    public function product() { return $this->belongsTo(Product::class); }
    public function getCatalogueQuantityAttribute(): int
    {
        if (!$this->product_id) return 0;
        return (int) ($this->product?->currentStocks->where('warehouse_id', $this->warehouse_id)->sum('quantity') ?? 0);
    }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function project() { return $this->belongsTo(ProjectInvestment::class, 'project_investment_id'); }
}
