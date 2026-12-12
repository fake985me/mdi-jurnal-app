<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'employee_name',
        'employee_code',
        'department',
        'position',
        'ptkp_status',
        'ter_category',
        'present_days',
        'onsite_days',
        'remote_days',
        'absent_days',
        'sick_days',
        'leave_days',
        'late_count',
        'late_minutes',
        'overtime_hours',
        'overtime_converted_hours',
        'basic_salary',
        'fixed_allowance',
        'meal_allowance_total',
        'transport_allowance_total',
        'onsite_allowance_total',
        'other_allowance',
        'overtime_pay',
        'bonus_amount',
        'gross_salary',
        'absence_deduction',
        'late_deduction',
        'bpjs_kesehatan_employee',
        'bpjs_jht_employee',
        'bpjs_jp_employee',
        'pph21_amount',
        'other_deduction',
        'total_deductions',
        'net_salary',
        'bpjs_kesehatan_company',
        'bpjs_jht_company',
        'bpjs_jp_company',
        'bpjs_jkk_company',
        'bpjs_jkm_company',
        'total_company_bpjs',
        'calculation_snapshot',
        'notes',
    ];

    protected $casts = [
        'present_days' => 'integer',
        'onsite_days' => 'integer',
        'remote_days' => 'integer',
        'absent_days' => 'integer',
        'sick_days' => 'integer',
        'leave_days' => 'integer',
        'late_count' => 'integer',
        'late_minutes' => 'integer',
        'overtime_hours' => 'decimal:2',
        'overtime_converted_hours' => 'decimal:2',
        'basic_salary' => 'decimal:2',
        'fixed_allowance' => 'decimal:2',
        'meal_allowance_total' => 'decimal:2',
        'transport_allowance_total' => 'decimal:2',
        'onsite_allowance_total' => 'decimal:2',
        'other_allowance' => 'decimal:2',
        'overtime_pay' => 'decimal:2',
        'bonus_amount' => 'decimal:2',
        'gross_salary' => 'decimal:2',
        'absence_deduction' => 'decimal:2',
        'late_deduction' => 'decimal:2',
        'bpjs_kesehatan_employee' => 'decimal:2',
        'bpjs_jht_employee' => 'decimal:2',
        'bpjs_jp_employee' => 'decimal:2',
        'pph21_amount' => 'decimal:2',
        'other_deduction' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'bpjs_kesehatan_company' => 'decimal:2',
        'bpjs_jht_company' => 'decimal:2',
        'bpjs_jp_company' => 'decimal:2',
        'bpjs_jkk_company' => 'decimal:2',
        'bpjs_jkm_company' => 'decimal:2',
        'total_company_bpjs' => 'decimal:2',
        'calculation_snapshot' => 'array',
    ];

    public function payrollRun()
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
