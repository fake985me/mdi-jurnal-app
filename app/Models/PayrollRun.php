<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_code',
        'title',
        'period_start',
        'period_end',
        'pay_date',
        'project_investment_id',
        'work_pattern',
        'standard_work_hours',
        'standard_check_in',
        'late_tolerance_minutes',
        'working_days_count',
        'pph21_borne_by',
        'status',
        'source_filename',
        'total_employees',
        'total_gross',
        'total_deductions',
        'total_employer_bpjs',
        'total_net',
        'bank_account_id',
        'expense_id',
        'created_by',
        'finalized_by',
        'finalized_at',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'pay_date' => 'date:Y-m-d',
        'standard_work_hours' => 'decimal:2',
        'late_tolerance_minutes' => 'integer',
        'working_days_count' => 'integer',
        'total_employees' => 'integer',
        'total_gross' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_employer_bpjs' => 'decimal:2',
        'total_net' => 'decimal:2',
        'finalized_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function project()
    {
        return $this->belongsTo(ProjectInvestment::class, 'project_investment_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function finalizer()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
