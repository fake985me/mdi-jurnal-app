<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_name',
        'work_pattern',
        'standard_work_hours',
        'standard_check_in',
        'late_tolerance_minutes',
        'late_deduction_per_occurrence',
        'default_working_days',
        'overtime_divisor',
        'bpjs_kesehatan_employee_rate',
        'bpjs_kesehatan_company_rate',
        'bpjs_kesehatan_cap',
        'bpjs_jht_employee_rate',
        'bpjs_jht_company_rate',
        'bpjs_jp_employee_rate',
        'bpjs_jp_company_rate',
        'bpjs_jp_cap',
        'bpjs_jkk_rate',
        'bpjs_jkm_rate',
        'pph21_enabled',
        'pph21_borne_by',
    ];

    protected $casts = [
        'standard_work_hours' => 'decimal:2',
        'late_tolerance_minutes' => 'integer',
        'late_deduction_per_occurrence' => 'decimal:2',
        'default_working_days' => 'integer',
        'overtime_divisor' => 'integer',
        'bpjs_kesehatan_employee_rate' => 'decimal:2',
        'bpjs_kesehatan_company_rate' => 'decimal:2',
        'bpjs_kesehatan_cap' => 'decimal:2',
        'bpjs_jht_employee_rate' => 'decimal:2',
        'bpjs_jht_company_rate' => 'decimal:2',
        'bpjs_jp_employee_rate' => 'decimal:2',
        'bpjs_jp_company_rate' => 'decimal:2',
        'bpjs_jp_cap' => 'decimal:2',
        'bpjs_jkk_rate' => 'decimal:2',
        'bpjs_jkm_rate' => 'decimal:2',
        'pph21_enabled' => 'boolean',
    ];

    public static function current(): self
    {
        return static::first() ?? static::create([
            'company_name' => 'PT MDI Jurnal Indonesia',
        ]);
    }
}
