<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'row_no',
        'employee_name',
        'work_date',
        'day_name',
        'check_in',
        'check_out',
        'standard_hours',
        'actual_hours',
        'overtime_hours',
        'overtime_converted_hours',
        'late_minutes',
        'status',
        'work_mode',
        'notes',
        'job_description',
        'confirmed',
        'is_weekend_or_holiday',
    ];

    protected $casts = [
        'row_no' => 'integer',
        'work_date' => 'date:Y-m-d',
        'standard_hours' => 'decimal:2',
        'actual_hours' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
        'overtime_converted_hours' => 'decimal:2',
        'late_minutes' => 'integer',
        'is_weekend_or_holiday' => 'boolean',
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
