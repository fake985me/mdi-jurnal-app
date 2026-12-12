<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use Illuminate\Support\Collection;

class PayrollCalculationService
{
    /**
     * PP No. 58 Tahun 2023 / PMK 168/2023 Monthly Effective Tax Rate (TER) Tables.
     * Each entry: [upper_limit_inclusive (null = infinity), rate_percent]
     */
    private const TER_A = [
        [5400000, 0.00], [5650000, 0.25], [5950000, 0.50], [6300000, 0.75],
        [6750000, 1.00], [7500000, 1.25], [8550000, 1.50], [9650000, 1.75],
        [10050000, 2.00], [10350000, 2.25], [10700000, 2.50], [11050000, 3.00],
        [11600000, 3.50], [12500000, 4.00], [13750000, 5.00], [15100000, 6.00],
        [16950000, 7.00], [19750000, 8.00], [24150000, 9.00], [26450000, 10.00],
        [28000000, 11.00], [30050000, 12.00], [32400000, 13.00], [35400000, 14.00],
        [39100000, 15.00], [43850000, 16.00], [47800000, 17.00], [51400000, 18.00],
        [56300000, 19.00], [62200000, 20.00], [68600000, 21.00], [77500000, 22.00],
        [89000000, 23.00], [103000000, 24.00], [125000000, 25.00], [157000000, 26.00],
        [206000000, 27.00], [337000000, 28.00], [454000000, 29.00], [550000000, 30.00],
        [695000000, 31.00], [910000000, 32.00], [1400000000, 33.00], [null, 34.00],
    ];

    private const TER_B = [
        [6200000, 0.00], [6500000, 0.25], [6850000, 0.50], [7300000, 0.75],
        [9200000, 1.00], [10750000, 1.50], [11250000, 2.00], [11600000, 2.50],
        [12600000, 3.00], [13600000, 4.00], [14950000, 5.00], [16400000, 6.00],
        [18450000, 7.00], [21850000, 8.00], [26000000, 9.00], [27700000, 10.00],
        [29350000, 11.00], [31450000, 12.00], [33950000, 13.00], [37100000, 14.00],
        [41100000, 15.00], [45800000, 16.00], [49500000, 17.00], [53800000, 18.00],
        [58500000, 19.00], [64000000, 20.00], [71000000, 21.00], [80000000, 22.00],
        [93000000, 23.00], [109000000, 24.00], [129000000, 25.00], [163000000, 26.00],
        [211000000, 27.00], [374000000, 28.00], [459000000, 29.00], [555000000, 30.00],
        [704000000, 31.00], [957000000, 32.00], [1405000000, 33.00], [null, 34.00],
    ];

    private const TER_C = [
        [6600000, 0.00], [6950000, 0.25], [7350000, 0.50], [7800000, 0.75],
        [8850000, 1.00], [9800000, 1.25], [10950000, 1.50], [11200000, 1.75],
        [12050000, 2.00], [12950000, 3.00], [14150000, 4.00], [15550000, 5.00],
        [17050000, 6.00], [19500000, 7.00], [22700000, 8.00], [26600000, 9.00],
        [28100000, 10.00], [30100000, 11.00], [32600000, 12.00], [35400000, 13.00],
        [38900000, 14.00], [43000000, 15.00], [47400000, 16.00], [51200000, 17.00],
        [55800000, 18.00], [60400000, 19.00], [66700000, 20.00], [74500000, 21.00],
        [83200000, 22.00], [95600000, 23.00], [110400000, 24.00], [134000000, 25.00],
        [169000000, 26.00], [221000000, 27.00], [390000000, 28.00], [463000000, 29.00],
        [561000000, 30.00], [709000000, 31.00], [965000000, 32.00], [1419000000, 33.00],
        [null, 34.00],
    ];

    public function getTerCategory(string $ptkp): string
    {
        $ptkp = strtoupper(trim($ptkp));
        if (in_array($ptkp, ['TK/2', 'TK/3', 'K/1', 'K/2'], true)) {
            return 'B';
        }
        if ($ptkp === 'K/3') {
            return 'C';
        }
        return 'A'; // TK/0, TK/1, K/0
    }

    public function getTerRate(float $grossTaxBase, string $terCategory): float
    {
        if ($grossTaxBase <= 0) {
            return 0.0;
        }
        $table = match (strtoupper($terCategory)) {
            'B' => self::TER_B,
            'C' => self::TER_C,
            default => self::TER_A,
        };
        foreach ($table as [$limit, $rate]) {
            if ($limit === null || $grossTaxBase <= $limit) {
                return (float) $rate;
            }
        }
        return 34.0;
    }

    /**
     * PP No. 35 Tahun 2021 Pasal 31–32 overtime hour multiplier conversion.
     */
    public function convertDailyOvertimeHours(
        float $overtimeHours,
        bool $isWeekendOrHoliday = false,
        string $workPattern = '5_day'
    ): float {
        if ($overtimeHours <= 0) {
            return 0.0;
        }

        if (!$isWeekendOrHoliday) {
            // Hari kerja biasa: jam ke-1 = 1.5x, jam ke-2 dst = 2x
            if ($overtimeHours <= 1.0) {
                return round($overtimeHours * 1.5, 2);
            }
            return round(1.5 + ($overtimeHours - 1.0) * 2.0, 2);
        }

        if ($workPattern === '6_day') {
            // 6 hari kerja: jam 1-7 = 2x, jam 8 = 3x, jam 9 dst = 4x
            if ($overtimeHours <= 7.0) {
                return round($overtimeHours * 2.0, 2);
            }
            if ($overtimeHours <= 8.0) {
                return round(14.0 + ($overtimeHours - 7.0) * 3.0, 2);
            }
            return round(17.0 + ($overtimeHours - 8.0) * 4.0, 2);
        }

        // Default 5 hari kerja: jam 1-8 = 2x, jam 9 = 3x, jam 10 dst = 4x
        if ($overtimeHours <= 8.0) {
            return round($overtimeHours * 2.0, 2);
        }
        if ($overtimeHours <= 9.0) {
            return round(16.0 + ($overtimeHours - 8.0) * 3.0, 2);
        }
        return round(19.0 + ($overtimeHours - 9.0) * 4.0, 2);
    }

    /**
     * Recalculate all payroll items for a PayrollRun using its attendance records & employee profiles.
     */
    public function recalculateRun(PayrollRun $run, ?PayrollSetting $setting = null): PayrollRun
    {
        $setting = $setting ?: PayrollSetting::current();

        $attendanceGroups = $run->attendanceRecords()
            ->orderBy('work_date')
            ->get()
            ->groupBy(function (AttendanceRecord $row) {
                return $row->employee_id ? 'emp:' . $row->employee_id : 'name:' . mb_strtolower(trim($row->employee_name));
            });

        $existingItems = $run->items()->get()->keyBy(function (PayrollItem $item) {
            return $item->employee_id ? 'emp:' . $item->employee_id : 'name:' . mb_strtolower(trim($item->employee_name));
        });

        $employeesById = Employee::all()->keyBy('id');
        $employeesByName = Employee::all()->keyBy(fn (Employee $e) => mb_strtolower(trim($e->name)));

        $keys = $attendanceGroups->keys()->merge($existingItems->keys())->unique()->values();

        // Keep track of processed item IDs
        $keptItemIds = [];

        foreach ($keys as $groupKey) {
            /** @var Collection<int, AttendanceRecord> $records */
            $records = $attendanceGroups->get($groupKey, collect());
            /** @var PayrollItem|null $existing */
            $existing = $existingItems->get($groupKey);

            $employee = null;
            if ($existing?->employee_id) {
                $employee = $employeesById->get($existing->employee_id);
            } elseif ($records->first()?->employee_id) {
                $employee = $employeesById->get($records->first()->employee_id);
            }

            $rawName = $records->first()?->employee_name ?: $existing?->employee_name ?: 'Karyawan';
            if (!$employee) {
                $employee = $employeesByName->get(mb_strtolower(trim($rawName)));
                if ($employee && $records->isNotEmpty()) {
                    AttendanceRecord::whereIn('id', $records->pluck('id'))->update(['employee_id' => $employee->id]);
                }
            }

            $calculated = $this->calculateEmployeeItem($run, $setting, $rawName, $records, $employee, $existing);

            if ($existing) {
                $existing->update($calculated);
                $keptItemIds[] = $existing->id;
            } else {
                $created = $run->items()->create($calculated);
                $keptItemIds[] = $created->id;
            }
        }

        if (!empty($keptItemIds)) {
            $run->items()->whereNotIn('id', $keptItemIds)->delete();
        }

        $items = $run->items()->get();
        $run->update([
            'total_employees' => $items->count(),
            'total_gross' => round((float) $items->sum('gross_salary'), 2),
            'total_deductions' => round((float) $items->sum('total_deductions'), 2),
            'total_employer_bpjs' => round((float) $items->sum('total_company_bpjs'), 2),
            'total_net' => round((float) $items->sum('net_salary'), 2),
        ]);

        return $run->fresh(['items.employee', 'project', 'bankAccount', 'expense']);
    }

    public function calculateEmployeeItem(
        PayrollRun $run,
        PayrollSetting $setting,
        string $rawName,
        Collection $records,
        ?Employee $employee = null,
        ?PayrollItem $existing = null
    ): array {
        $presentRecords = $records->filter(fn (AttendanceRecord $r) => $r->status === 'present');
        $presentDays = $records->isNotEmpty() ? $presentRecords->count() : (int) ($existing?->present_days ?? $run->working_days_count);
        $onsiteDays = $records->isNotEmpty() ? $presentRecords->where('work_mode', 'onsite')->count() : (int) ($existing?->onsite_days ?? 0);
        $remoteDays = $records->isNotEmpty() ? $presentRecords->where('work_mode', 'remote')->count() : (int) ($existing?->remote_days ?? 0);
        $absentDays = $records->isNotEmpty() ? $records->where('status', 'absent')->count() : (int) ($existing?->absent_days ?? 0);
        $sickDays = $records->isNotEmpty() ? $records->where('status', 'sick')->count() : (int) ($existing?->sick_days ?? 0);
        $leaveDays = $records->isNotEmpty() ? $records->whereIn('status', ['leave', 'permit'])->count() : (int) ($existing?->leave_days ?? 0);
        $lateCount = $records->isNotEmpty() ? $presentRecords->where('late_minutes', '>', 0)->count() : (int) ($existing?->late_count ?? 0);
        $lateMinutes = $records->isNotEmpty() ? (int) $presentRecords->sum('late_minutes') : (int) ($existing?->late_minutes ?? 0);

        $overtimeRecords = $records->filter(fn (AttendanceRecord $r) => str_contains(mb_strtolower((string) $r->notes), 'lembur'));

        $overtimeHours = $records->isNotEmpty()
            ? round((float) $overtimeRecords->sum('overtime_hours'), 2)
            : round((float) ($existing?->overtime_hours ?? 0), 2);

        $overtimeConvertedHours = $records->isNotEmpty()
            ? round((float) $overtimeRecords->sum(function (AttendanceRecord $r) use ($run) {
                return $r->overtime_converted_hours > 0
                    ? (float) $r->overtime_converted_hours
                    : $this->convertDailyOvertimeHours((float) $r->overtime_hours, (bool) $r->is_weekend_or_holiday, $run->work_pattern);
            }), 2)
            : round((float) ($existing?->overtime_converted_hours ?? 0), 2);

        $basicSalary = $employee ? (float) $employee->basic_salary : (float) ($existing?->basic_salary ?? 0);
        $fixedAllowance = $employee ? (float) $employee->fixed_allowance : (float) ($existing?->fixed_allowance ?? 0);
        $otherAllowance = $employee ? (float) $employee->other_allowance : (float) ($existing?->other_allowance ?? 0);

        $mealAllowanceTotal = $employee
            ? round((float) $employee->meal_allowance * $presentDays, 2)
            : round((float) ($existing?->meal_allowance_total ?? 0), 2);
        $transportAllowanceTotal = $employee
            ? round((float) $employee->transport_allowance * $presentDays, 2)
            : round((float) ($existing?->transport_allowance_total ?? 0), 2);
        $onsiteAllowanceTotal = $employee
            ? round((float) $employee->onsite_allowance * $onsiteDays, 2)
            : round((float) ($existing?->onsite_allowance_total ?? 0), 2);

        $bonusAmount = round((float) ($existing?->bonus_amount ?? 0), 2);
        $otherDeduction = round((float) ($existing?->other_deduction ?? 0), 2);

        // PP 35/2021: Upah sejam = 1/173 * (Gaji Pokok + Tunjangan Tetap)
        $fixedWageBase = $basicSalary + $fixedAllowance;
        $divisor = max(1, (int) $setting->overtime_divisor);
        $hourlyOvertimeRate = $fixedWageBase / $divisor;
        $overtimePay = round($hourlyOvertimeRate * $overtimeConvertedHours, 2);

        $grossSalary = round(
            $basicSalary
            + $fixedAllowance
            + $mealAllowanceTotal
            + $transportAllowanceTotal
            + $onsiteAllowanceTotal
            + $otherAllowance
            + $overtimePay
            + $bonusAmount,
            2
        );

        // Prorate absence & late deductions
        $workingDays = max(1, (int) ($run->working_days_count ?: $setting->default_working_days));
        $dailyWage = $fixedWageBase / $workingDays;
        $absenceDeduction = round($dailyWage * $absentDays, 2);
        $lateDeduction = round((float) $setting->late_deduction_per_occurrence * $lateCount, 2);

        // BPJS Kesehatan & BPJS Ketenagakerjaan
        $kesEnrolled = $employee ? (bool) $employee->bpjs_kesehatan_enrolled : true;
        $tkEnrolled = $employee ? (bool) $employee->bpjs_tk_enrolled : true;

        $kesBase = min($fixedWageBase, (float) $setting->bpjs_kesehatan_cap);
        $bpjsKesEmployee = $kesEnrolled && $fixedWageBase > 0 ? round($kesBase * ((float) $setting->bpjs_kesehatan_employee_rate / 100), 2) : 0.0;
        $bpjsKesCompany = $kesEnrolled && $fixedWageBase > 0 ? round($kesBase * ((float) $setting->bpjs_kesehatan_company_rate / 100), 2) : 0.0;

        $jpBase = min($fixedWageBase, (float) $setting->bpjs_jp_cap);
        $bpjsJhtEmployee = $tkEnrolled && $fixedWageBase > 0 ? round($fixedWageBase * ((float) $setting->bpjs_jht_employee_rate / 100), 2) : 0.0;
        $bpjsJhtCompany = $tkEnrolled && $fixedWageBase > 0 ? round($fixedWageBase * ((float) $setting->bpjs_jht_company_rate / 100), 2) : 0.0;
        $bpjsJpEmployee = $tkEnrolled && $fixedWageBase > 0 ? round($jpBase * ((float) $setting->bpjs_jp_employee_rate / 100), 2) : 0.0;
        $bpjsJpCompany = $tkEnrolled && $fixedWageBase > 0 ? round($jpBase * ((float) $setting->bpjs_jp_company_rate / 100), 2) : 0.0;
        $bpjsJkkCompany = $tkEnrolled && $fixedWageBase > 0 ? round($fixedWageBase * ((float) $setting->bpjs_jkk_rate / 100), 2) : 0.0;
        $bpjsJkmCompany = $tkEnrolled && $fixedWageBase > 0 ? round($fixedWageBase * ((float) $setting->bpjs_jkm_rate / 100), 2) : 0.0;

        $totalCompanyBpjs = round(
            $bpjsKesCompany + $bpjsJhtCompany + $bpjsJpCompany + $bpjsJkkCompany + $bpjsJkmCompany,
            2
        );

        // PPh 21 TER (PP 58/2023 & PMK 168/2023)
        $ptkpStatus = $employee?->ptkp_status ?: ($existing?->ptkp_status ?: 'TK/0');
        $terCategory = $this->getTerCategory($ptkpStatus);
        // Gross tax base includes taxable employer-paid BPJS Kesehatan, JKK & JKM minus absence/late adjustments
        $taxableBruto = max(0.0, round(
            $grossSalary - $absenceDeduction - $lateDeduction + $bpjsKesCompany + $bpjsJkkCompany + $bpjsJkmCompany,
            2
        ));
        $terRate = $setting->pph21_enabled ? $this->getTerRate($taxableBruto, $terCategory) : 0.0;
        $pph21Amount = $setting->pph21_enabled ? round($taxableBruto * ($terRate / 100), 2) : 0.0;

        $pphEmployeeDeduction = ($run->pph21_borne_by === 'company') ? 0.0 : $pph21Amount;

        $totalDeductions = round(
            $absenceDeduction
            + $lateDeduction
            + $bpjsKesEmployee
            + $bpjsJhtEmployee
            + $bpjsJpEmployee
            + $pphEmployeeDeduction
            + $otherDeduction,
            2
        );

        $netSalary = max(0.0, round($grossSalary - $totalDeductions, 2));

        return [
            'employee_id' => $employee?->id,
            'employee_name' => $employee?->name ?: $rawName,
            'employee_code' => $employee?->employee_code ?: ($existing?->employee_code),
            'department' => $employee?->department ?: ($existing?->department),
            'position' => $employee?->position ?: ($existing?->position),
            'ptkp_status' => $ptkpStatus,
            'ter_category' => $terCategory,
            'present_days' => $presentDays,
            'onsite_days' => $onsiteDays,
            'remote_days' => $remoteDays,
            'absent_days' => $absentDays,
            'sick_days' => $sickDays,
            'leave_days' => $leaveDays,
            'late_count' => $lateCount,
            'late_minutes' => $lateMinutes,
            'overtime_hours' => $overtimeHours,
            'overtime_converted_hours' => $overtimeConvertedHours,
            'basic_salary' => $basicSalary,
            'fixed_allowance' => $fixedAllowance,
            'meal_allowance_total' => $mealAllowanceTotal,
            'transport_allowance_total' => $transportAllowanceTotal,
            'onsite_allowance_total' => $onsiteAllowanceTotal,
            'other_allowance' => $otherAllowance,
            'overtime_pay' => $overtimePay,
            'bonus_amount' => $bonusAmount,
            'gross_salary' => $grossSalary,
            'absence_deduction' => $absenceDeduction,
            'late_deduction' => $lateDeduction,
            'bpjs_kesehatan_employee' => $bpjsKesEmployee,
            'bpjs_jht_employee' => $bpjsJhtEmployee,
            'bpjs_jp_employee' => $bpjsJpEmployee,
            'pph21_amount' => $pph21Amount,
            'other_deduction' => $otherDeduction,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
            'bpjs_kesehatan_company' => $bpjsKesCompany,
            'bpjs_jht_company' => $bpjsJhtCompany,
            'bpjs_jp_company' => $bpjsJpCompany,
            'bpjs_jkk_company' => $bpjsJkkCompany,
            'bpjs_jkm_company' => $bpjsJkmCompany,
            'total_company_bpjs' => $totalCompanyBpjs,
            'calculation_snapshot' => [
                'hourly_overtime_rate' => round($hourlyOvertimeRate, 2),
                'daily_wage_prorate' => round($dailyWage, 2),
                'taxable_bruto' => $taxableBruto,
                'ter_category' => $terCategory,
                'ter_rate_percent' => $terRate,
                'pph21_borne_by' => $run->pph21_borne_by,
                'work_pattern' => $run->work_pattern,
            ],
            'notes' => $existing?->notes,
        ];
    }
}
