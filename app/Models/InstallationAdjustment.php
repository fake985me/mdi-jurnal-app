<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstallationAdjustment extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['quantity' => 'decimal:3', 'details' => 'array', 'adjustment_date' => 'date:Y-m-d'];
    public function user() { return $this->belongsTo(User::class); }
    public function line() { return $this->belongsTo(InstallationBudgetLine::class, 'installation_budget_line_id'); }
}
