<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstallationBudgetLine extends Model
{
    protected $fillable = ['project_investment_id', 'name', 'unit', 'quantity', 'material_cost', 'service_cost', 'material_price', 'service_price', 'notes', 'progress_source'];

    protected $casts = ['quantity' => 'decimal:3', 'material_cost' => 'decimal:2', 'service_cost' => 'decimal:2', 'material_price' => 'decimal:2', 'service_price' => 'decimal:2'];

    public function entries() { return $this->hasMany(InstallationEntry::class); }
    public function adjustments() { return $this->hasMany(InstallationAdjustment::class); }
}
