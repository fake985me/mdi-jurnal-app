<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_code',
        'user_id',
        'project_investment_id',
        'name',
        'department',
        'position',
        'employment_status',
        'join_date',
        'nik_ktp',
        'npwp',
        'ptkp_status',
        'bpjs_kesehatan_number',
        'bpjs_tk_number',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'basic_salary',
        'fixed_allowance',
        'transport_allowance',
        'meal_allowance',
        'onsite_allowance',
        'other_allowance',
        'bpjs_kesehatan_enrolled',
        'bpjs_tk_enrolled',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'join_date' => 'date:Y-m-d',
        'basic_salary' => 'decimal:2',
        'fixed_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'meal_allowance' => 'decimal:2',
        'onsite_allowance' => 'decimal:2',
        'other_allowance' => 'decimal:2',
        'bpjs_kesehatan_enrolled' => 'boolean',
        'bpjs_tk_enrolled' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(ProjectInvestment::class, 'project_investment_id');
    }

    public function payrollItems()
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
