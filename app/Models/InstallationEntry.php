<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstallationEntry extends Model
{
    protected $fillable = [
        'adjustment_id', 'adjustment_source_id',
        'project_investment_id', 'installation_budget_line_id', 'kind', 'category', 'funding_route',
        'entry_date', 'quantity', 'amount', 'reference', 'attachments', 'notes',
        'user_id', 'voided_at', 'void_reason', 'voided_by',
        'current_stock_id', 'returned_item_id', 'stock_issued_at',
        'serial_product_id', 'serial_numbers', 'product_numbers',
        'serial_packing',
    ];

    protected $hidden = ['attachments'];

    protected $appends = ['files'];

    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'quantity' => 'decimal:3',
        'amount' => 'decimal:2',
        'attachments' => 'array',
        'voided_at' => 'datetime',
        'stock_issued_at' => 'datetime',
        'serial_numbers' => 'array',
        'product_numbers' => 'array',
        'serial_packing' => 'array',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function voider() { return $this->belongsTo(User::class, 'voided_by'); }
    public function line() { return $this->belongsTo(InstallationBudgetLine::class, 'installation_budget_line_id'); }
    public function project() { return $this->belongsTo(ProjectInvestment::class, 'project_investment_id'); }
    public function expense() { return $this->hasOne(Expense::class, 'installation_entry_id'); }
    public function purchase() { return $this->hasOne(Purchase::class, 'installation_entry_id'); }
    public function currentStock() { return $this->belongsTo(CurrentStock::class); }
    public function returnedItem() { return $this->belongsTo(ReturnedItem::class); }
    public function serialProduct() { return $this->belongsTo(Product::class, 'serial_product_id'); }

    public function getFilesAttribute(): array
    {
        return collect($this->attachments ?? [])
            ->map(fn ($file) => collect($file)->except('path')->all())
            ->values()
            ->all();
    }
}
