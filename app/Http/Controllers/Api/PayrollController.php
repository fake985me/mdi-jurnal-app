<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\BankAccount;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\ProjectInvestment;
use App\Services\PayrollCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    public function settings()
    {
        return response()->json(PayrollSetting::current());
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:255',
            'work_pattern' => 'required|in:5_day,6_day',
            'standard_work_hours' => 'required|numeric|min:1|max:24',
            'standard_check_in' => 'required|string|max:10',
            'late_tolerance_minutes' => 'required|integer|min:0|max:240',
            'late_deduction_per_occurrence' => 'required|numeric|min:0|max:99999999.99',
            'default_working_days' => 'required|integer|min:1|max:31',
            'overtime_divisor' => 'required|integer|min:1|max:300',
            'bpjs_kesehatan_employee_rate' => 'required|numeric|min:0|max:20',
            'bpjs_kesehatan_company_rate' => 'required|numeric|min:0|max:20',
            'bpjs_kesehatan_cap' => 'required|numeric|min:0|max:9999999999.99',
            'bpjs_jht_employee_rate' => 'required|numeric|min:0|max:20',
            'bpjs_jht_company_rate' => 'required|numeric|min:0|max:20',
            'bpjs_jp_employee_rate' => 'required|numeric|min:0|max:20',
            'bpjs_jp_company_rate' => 'required|numeric|min:0|max:20',
            'bpjs_jp_cap' => 'required|numeric|min:0|max:9999999999.99',
            'bpjs_jkk_rate' => 'required|numeric|min:0|max:20',
            'bpjs_jkm_rate' => 'required|numeric|min:0|max:20',
            'pph21_enabled' => 'required|boolean',
            'pph21_borne_by' => 'required|in:employee,company',
        ]);

        $setting = PayrollSetting::current();
        $setting->update($data);

        return response()->json($setting->fresh());
    }

    public function index(Request $request)
    {
        $runs = PayrollRun::with(['project:id,project_code,project_name', 'bankAccount:id,bank_name,account_number'])
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->get();

        $projects = Schema::hasTable('project_investments')
            ? ProjectInvestment::select('id', 'project_code', 'project_name', 'status')
                ->orderByDesc('id')
                ->limit(150)
                ->get()
            : collect();

        $bankAccounts = Schema::hasTable('bank_accounts')
            ? BankAccount::where('is_active', true)
                ->select('id', 'bank_name', 'account_name', 'account_number', 'is_default')
                ->orderByDesc('is_default')
                ->orderBy('bank_name')
                ->get()
            : collect();

        return response()->json([
            'runs' => $runs,
            'projects' => $projects,
            'bank_accounts' => $bankAccounts,
            'settings' => PayrollSetting::current(),
            'summary' => [
                'total_runs' => $runs->count(),
                'draft_runs' => $runs->where('status', 'draft')->count(),
                'paid_runs' => $runs->where('status', 'paid')->count(),
                'total_paid_net' => round((float) $runs->where('status', 'paid')->sum('total_net'), 2),
                'active_employees' => Employee::where('is_active', true)->count(),
            ],
        ]);
    }

    public function storeRun(Request $request, PayrollCalculationService $calculator)
    {
        $setting = PayrollSetting::current();

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'pay_date' => 'nullable|date',
            'project_investment_id' => 'nullable|exists:project_investments,id',
            'work_pattern' => 'nullable|in:5_day,6_day',
            'standard_work_hours' => 'nullable|numeric|min:1|max:24',
            'standard_check_in' => 'nullable|string|max:10',
            'late_tolerance_minutes' => 'nullable|integer|min:0|max:240',
            'working_days_count' => 'nullable|integer|min:1|max:31',
            'pph21_borne_by' => 'nullable|in:employee,company',
            'source_filename' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'attendance_rows' => 'nullable|array|max:25000',
            'attendance_rows.*.row_no' => 'nullable|integer',
            'attendance_rows.*.employee_name' => 'required_with:attendance_rows|string|max:255',
            'attendance_rows.*.work_date' => 'required_with:attendance_rows|date',
            'attendance_rows.*.day_name' => 'nullable|string|max:20',
            'attendance_rows.*.check_in' => 'nullable|string|max:10',
            'attendance_rows.*.check_out' => 'nullable|string|max:10',
            'attendance_rows.*.standard_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.actual_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.late_minutes' => 'nullable|integer|min:0|max:1440',
            'attendance_rows.*.status' => 'nullable|in:present,absent,sick,leave,permit,holiday,off',
            'attendance_rows.*.work_mode' => 'nullable|in:onsite,remote,office',
            'attendance_rows.*.notes' => 'nullable|string|max:255',
            'attendance_rows.*.job_description' => 'nullable|string|max:2000',
            'attendance_rows.*.confirmed' => 'nullable|string|max:50',
            'attendance_rows.*.is_weekend_or_holiday' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($data, $setting, $calculator) {
            $run = PayrollRun::create([
                'payroll_code' => 'PAY-' . now()->format('Ym') . '-' . strtoupper(Str::random(5)),
                'title' => trim($data['title']),
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'pay_date' => $data['pay_date'] ?? $data['period_end'],
                'project_investment_id' => $data['project_investment_id'] ?? null,
                'work_pattern' => $data['work_pattern'] ?? $setting->work_pattern,
                'standard_work_hours' => $data['standard_work_hours'] ?? $setting->standard_work_hours,
                'standard_check_in' => $data['standard_check_in'] ?? $setting->standard_check_in,
                'late_tolerance_minutes' => $data['late_tolerance_minutes'] ?? $setting->late_tolerance_minutes,
                'working_days_count' => $data['working_days_count'] ?? $setting->default_working_days,
                'pph21_borne_by' => $data['pph21_borne_by'] ?? $setting->pph21_borne_by,
                'status' => 'draft',
                'source_filename' => $data['source_filename'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            if (!empty($data['attendance_rows'])) {
                $this->persistAttendanceRows($run, $data['attendance_rows'], $calculator);
            } else {
                // Pre-populate active employees if no attendance sheet uploaded yet
                $employeesQuery = Employee::where('is_active', true);
                if ($run->project_investment_id) {
                    $employeesQuery->where(function ($q) use ($run) {
                        $q->where('project_investment_id', $run->project_investment_id)
                            ->orWhereNull('project_investment_id');
                    });
                }
                foreach ($employeesQuery->orderBy('name')->get() as $emp) {
                    $run->items()->create([
                        'employee_id' => $emp->id,
                        'employee_name' => $emp->name,
                        'employee_code' => $emp->employee_code,
                        'department' => $emp->department,
                        'position' => $emp->position,
                        'ptkp_status' => $emp->ptkp_status,
                        'present_days' => $run->working_days_count,
                    ]);
                }
            }

            return response()->json($this->buildRunDetailPayload($calculator->recalculateRun($run)), 201);
        });
    }

    public function showRun(PayrollRun $run)
    {
        return response()->json($this->buildRunDetailPayload($run));
    }

    public function importAttendance(Request $request, PayrollRun $run, PayrollCalculationService $calculator)
    {
        abort_unless($run->status === 'draft', 422, 'Hanya periode penggajian berstatus Draft yang dapat mengimpor absensi.');

        $data = $request->validate([
            'source_filename' => 'nullable|string|max:255',
            'replace_existing' => 'nullable|boolean',
            'attendance_rows' => 'required|array|min:1|max:25000',
            'attendance_rows.*.row_no' => 'nullable|integer',
            'attendance_rows.*.employee_name' => 'required|string|max:255',
            'attendance_rows.*.work_date' => 'required|date',
            'attendance_rows.*.day_name' => 'nullable|string|max:20',
            'attendance_rows.*.check_in' => 'nullable|string|max:10',
            'attendance_rows.*.check_out' => 'nullable|string|max:10',
            'attendance_rows.*.standard_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.actual_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'attendance_rows.*.late_minutes' => 'nullable|integer|min:0|max:1440',
            'attendance_rows.*.status' => 'nullable|in:present,absent,sick,leave,permit,holiday,off',
            'attendance_rows.*.work_mode' => 'nullable|in:onsite,remote,office',
            'attendance_rows.*.notes' => 'nullable|string|max:255',
            'attendance_rows.*.job_description' => 'nullable|string|max:2000',
            'attendance_rows.*.confirmed' => 'nullable|string|max:50',
            'attendance_rows.*.is_weekend_or_holiday' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($data, $run, $calculator) {
            $replaceExisting = (bool) ($data['replace_existing'] ?? true);
            if ($replaceExisting) {
                $run->attendanceRecords()->delete();
                $run->items()->delete();
            } else {
                // Merge mode: replace only overlapping (employee_name, work_date) records so additional files add cleanly
                foreach ($data['attendance_rows'] as $row) {
                    $nameLower = mb_strtolower(trim((string) $row['employee_name']));
                    $workDate = substr((string) $row['work_date'], 0, 10);
                    $run->attendanceRecords()
                        ->whereRaw('LOWER(TRIM(employee_name)) = ?', [$nameLower])
                        ->whereDate('work_date', $workDate)
                        ->delete();
                }
            }

            if (!empty($data['source_filename'])) {
                $newSource = trim((string) $data['source_filename']);
                if (!$replaceExisting && !empty($run->source_filename)) {
                    $combined = $run->source_filename . ', ' . $newSource;
                    $newSource = mb_strlen($combined) > 250 ? mb_substr($combined, 0, 247) . '...' : $combined;
                }
                $run->update(['source_filename' => mb_substr($newSource, 0, 255)]);
            }

            $this->persistAttendanceRows($run, $data['attendance_rows'], $calculator);
            $updated = $calculator->recalculateRun($run);

            return response()->json($this->buildRunDetailPayload($updated));
        });
    }

    public function recalculateRun(PayrollRun $run, PayrollCalculationService $calculator)
    {
        abort_unless($run->status === 'draft', 422, 'Hanya periode berstatus Draft yang dapat dihitung ulang.');
        $updated = $calculator->recalculateRun($run);
        return response()->json($this->buildRunDetailPayload($updated));
    }

    public function updateItem(Request $request, PayrollItem $item, PayrollCalculationService $calculator)
    {
        $run = PayrollRun::lockForUpdate()->findOrFail($item->payroll_run_id);
        abort_unless($run->status === 'draft', 422, 'Periode sudah dikunci. Buka kembali ke Draft untuk mengubah komponen gaji.');

        $data = $request->validate([
            'employee_id' => 'nullable|exists:employees,id',
            'basic_salary' => 'nullable|numeric|min:0|max:9999999999.99',
            'fixed_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'other_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'bonus_amount' => 'nullable|numeric|min:0|max:9999999999.99',
            'other_deduction' => 'nullable|numeric|min:0|max:9999999999.99',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($item, $run, $data, $calculator) {
            $update = [];
            foreach (['employee_id', 'basic_salary', 'fixed_allowance', 'other_allowance', 'bonus_amount', 'other_deduction', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $update[$field] = $data[$field];
                }
            }
            if (!empty($update['employee_id'])) {
                $emp = Employee::find($update['employee_id']);
                if ($emp) {
                    $run->attendanceRecords()
                        ->whereRaw('LOWER(TRIM(employee_name)) = ?', [mb_strtolower(trim($item->employee_name))])
                        ->update(['employee_id' => $emp->id]);
                }
            }

            $item->update($update);
            $updatedRun = $calculator->recalculateRun($run);

            return response()->json($this->buildRunDetailPayload($updatedRun));
        });
    }

    public function finalizeRun(PayrollRun $run, PayrollCalculationService $calculator)
    {
        abort_unless($run->status === 'draft', 422, 'Periode penggajian tidak berstatus Draft.');
        $run = $calculator->recalculateRun($run);

        abort_if($run->items()->count() === 0, 422, 'Belum ada data karyawan/absensi pada periode penggajian ini.');

        $run->update([
            'status' => 'finalized',
            'finalized_by' => auth()->id(),
            'finalized_at' => now(),
        ]);

        return response()->json($this->buildRunDetailPayload($run->fresh()));
    }

    public function reopenRun(PayrollRun $run)
    {
        abort_unless($run->status === 'finalized', 422, 'Hanya periode berstatus Final yang dapat dibuka kembali ke Draft.');
        $run->update([
            'status' => 'draft',
            'finalized_at' => null,
        ]);

        return response()->json($this->buildRunDetailPayload($run->fresh()));
    }

    public function payRun(Request $request, PayrollRun $run, PayrollCalculationService $calculator)
    {
        abort_unless(in_array($run->status, ['draft', 'finalized'], true), 422, 'Periode penggajian sudah dibayar.');

        $data = $request->validate([
            'pay_date' => 'required|date',
            'record_as_expense' => 'boolean',
            'bank_account_id' => [
                'nullable',
                Rule::requiredIf((bool) ($request->record_as_expense ?? false)),
                Rule::exists('bank_accounts', 'id')->where('is_active', true),
            ],
            'payment_method' => 'nullable|in:transfer,cash,debit,other',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($data, $run, $calculator) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status === 'draft') {
                $run = $calculator->recalculateRun($run);
            }

            abort_if($run->items()->count() === 0, 422, 'Belum ada item gaji untuk dibayarkan.');

            $expenseId = $run->expense_id;

            // Optional integration to Expense + BankAccount if user enables it (e.g., for project accounting)
            if (!empty($data['record_as_expense']) && !$expenseId) {
                $category = ExpenseCategory::firstOrCreate(['name' => 'Gaji & Tunjangan Karyawan']);
                $expenseAmount = round((float) $run->total_net, 2);

                if ($expenseAmount > 0) {
                    $expense = Expense::create([
                        'expense_number' => 'EXP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                        'expense_date' => $data['pay_date'],
                        'due_date' => $data['pay_date'],
                        'vendor_name' => 'Payroll (' . $run->total_employees . ' Karyawan)',
                        'reference' => $run->payroll_code . ($run->project ? ' / ' . $run->project->project_code : ''),
                        'status' => 'paid',
                        'subtotal' => $expenseAmount,
                        'tax_amount' => 0,
                        'total_amount' => $expenseAmount,
                        'notes' => $data['notes'] ?? ('Pembayaran penggajian ' . $run->title),
                        'user_id' => auth()->id(),
                    ]);

                    $expense->items()->create([
                        'expense_category_id' => $category->id,
                        'description' => 'Pembayaran Gaji Bersih ' . $run->title . ' (' . $run->total_employees . ' karyawan)',
                        'amount' => $expenseAmount,
                        'tax_rate' => 0,
                        'tax_amount' => 0,
                        'total' => $expenseAmount,
                    ]);

                    $expense->payment()->create([
                        'amount' => $expenseAmount,
                        'tax_amount' => 0,
                        'payment_type' => 'full',
                        'status' => 'paid',
                        'payment_date' => $data['pay_date'],
                        'bank_account_id' => $data['bank_account_id'] ?? null,
                        'method' => $data['payment_method'] ?? 'transfer',
                        'reference_number' => $run->payroll_code,
                        'notes' => 'Pembayaran penggajian ' . $run->title,
                        'user_id' => auth()->id(),
                    ]);

                    $expenseId = $expense->id;
                }
            }

            $run->update([
                'status' => 'paid',
                'pay_date' => $data['pay_date'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'expense_id' => $expenseId,
                'finalized_by' => $run->finalized_by ?: auth()->id(),
                'finalized_at' => $run->finalized_at ?: now(),
                'paid_at' => now(),
                'notes' => $data['notes'] ?? $run->notes,
            ]);

            return response()->json($this->buildRunDetailPayload($run->fresh()));
        });
    }

    public function destroyRun(PayrollRun $run)
    {
        abort_if($run->status === 'paid', 422, 'Periode penggajian yang sudah dibayar tidak dapat dihapus.');
        $run->delete();
        return response()->json(['message' => 'Periode penggajian berhasil dihapus.']);
    }

    private function persistAttendanceRows(PayrollRun $run, array $rows, PayrollCalculationService $calculator): void
    {
        $employeesByName = Employee::all()->keyBy(fn (Employee $e) => mb_strtolower(trim($e->name)));

        $standardHoursDefault = (float) ($run->standard_work_hours ?: 9.0);
        $standardCheckInMin = $this->timeToMinutes($run->standard_check_in ?: '09:00');
        $tolerance = (int) ($run->late_tolerance_minutes ?? 15);

        foreach ($rows as $idx => $row) {
            $name = trim((string) $row['employee_name']);
            $employee = $employeesByName->get(mb_strtolower($name));

            $workDate = substr((string) $row['work_date'], 0, 10);
            $dayOfWeek = (int) date('N', strtotime($workDate)); // 1=Mon .. 7=Sun
            $isWeekend = isset($row['is_weekend_or_holiday'])
                ? (bool) $row['is_weekend_or_holiday']
                : ($run->work_pattern === '6_day' ? $dayOfWeek === 7 : $dayOfWeek >= 6);

            $checkIn = isset($row['check_in']) && trim((string) $row['check_in']) !== '' ? trim((string) $row['check_in']) : null;
            $checkOut = isset($row['check_out']) && trim((string) $row['check_out']) !== '' ? trim((string) $row['check_out']) : null;

            $stdHours = isset($row['standard_hours']) && $row['standard_hours'] !== null
                ? (float) $row['standard_hours']
                : $standardHoursDefault;

            $actualHours = isset($row['actual_hours']) && $row['actual_hours'] !== null
                ? (float) $row['actual_hours']
                : $this->computeDurationHours($checkIn, $checkOut);

            $notesText = isset($row['notes']) ? trim((string) $row['notes']) : '';
            $hasLemburNote = str_contains(mb_strtolower($notesText), 'lembur');

            // Lembur hanya dihitung jika terdapat keterangan "lembur" pada form Excel
            $overtimeHours = 0.0;
            if ($hasLemburNote) {
                $rawOt = isset($row['overtime_hours']) && $row['overtime_hours'] !== null
                    ? (float) $row['overtime_hours']
                    : 0.0;
                $overtimeHours = $rawOt > 0
                    ? $rawOt
                    : $this->computeOvertimeHours($actualHours, $stdHours, $isWeekend);
            }

            $status = $row['status'] ?? $this->inferStatus($checkIn, $checkOut, $notesText, $isWeekend);

            $lateMinutes = isset($row['late_minutes']) && $row['late_minutes'] !== null
                ? (int) $row['late_minutes']
                : $this->computeLateMinutes($checkIn, $standardCheckInMin, $tolerance, $status, $isWeekend);

            $convertedOvertime = ($hasLemburNote && $overtimeHours > 0 && ($status === 'present' || $isWeekend))
                ? $calculator->convertDailyOvertimeHours($overtimeHours, $isWeekend, $run->work_pattern)
                : 0.0;

            AttendanceRecord::create([
                'payroll_run_id' => $run->id,
                'employee_id' => $employee?->id,
                'row_no' => $row['row_no'] ?? ($idx + 1),
                'employee_name' => $name,
                'work_date' => $workDate,
                'day_name' => $row['day_name'] ?? date('D', strtotime($workDate)),
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'standard_hours' => $stdHours,
                'actual_hours' => $actualHours,
                'overtime_hours' => $overtimeHours,
                'overtime_converted_hours' => $convertedOvertime,
                'late_minutes' => $lateMinutes,
                'status' => $status,
                'work_mode' => $row['work_mode'] ?? 'office',
                'notes' => $row['notes'] ?? null,
                'job_description' => $row['job_description'] ?? null,
                'confirmed' => $row['confirmed'] ?? null,
                'is_weekend_or_holiday' => $isWeekend,
            ]);
        }
    }

    private function buildRunDetailPayload(PayrollRun $run): array
    {
        $run->load([
            'items.employee',
            'attendanceRecords' => fn ($q) => $q->orderBy('employee_name')->orderBy('work_date'),
            'project:id,project_code,project_name',
            'bankAccount:id,bank_name,account_number,account_name',
            'expense:id,expense_number,total_amount,status',
        ]);

        $unmatchedNames = $run->items
            ->filter(fn (PayrollItem $item) => empty($item->employee_id))
            ->pluck('employee_name')
            ->unique()
            ->values();

        return [
            'run' => $run,
            'unmatched_names' => $unmatchedNames,
        ];
    }

    private function timeToMinutes(?string $hhmm): ?int
    {
        if (!$hhmm || !preg_match('/^(\d{1,2}):(\d{2})/', trim($hhmm), $m)) {
            return null;
        }
        return ((int) $m[1] * 60) + (int) $m[2];
    }

    private function computeDurationHours(?string $checkIn, ?string $checkOut): float
    {
        $inMin = $this->timeToMinutes($checkIn);
        $outMin = $this->timeToMinutes($checkOut);
        if ($inMin === null || $outMin === null) {
            return 0.0;
        }
        if ($outMin < $inMin) {
            $outMin += 24 * 60;
        }
        return round(($outMin - $inMin) / 60, 2);
    }

    private function computeOvertimeHours(float $actualHours, float $standardHours, bool $isWeekend): float
    {
        if ($actualHours <= 0) {
            return 0.0;
        }
        if ($isWeekend) {
            return round($actualHours, 2);
        }
        return $actualHours > $standardHours ? round($actualHours - $standardHours, 2) : 0.0;
    }

    private function inferStatus(?string $checkIn, ?string $checkOut, string $notes, bool $isWeekend): string
    {
        $lower = mb_strtolower(trim($notes));
        if ($checkIn || $checkOut) {
            return 'present';
        }
        if (str_contains($lower, 'sakit')) {
            return 'sick';
        }
        if (str_contains($lower, 'cuti')) {
            return 'leave';
        }
        if (str_contains($lower, 'izin')) {
            return 'permit';
        }
        if (str_contains($lower, 'libur') || str_contains($lower, 'merah')) {
            return 'holiday';
        }
        if ($isWeekend || str_contains($lower, 'off')) {
            return 'off';
        }
        if (str_contains($lower, 'alpa') || str_contains($lower, 'alpha') || str_contains($lower, 'mangkir')) {
            return 'absent';
        }
        return 'absent';
    }

    private function computeLateMinutes(?string $checkIn, ?int $standardInMin, int $tolerance, string $status, bool $isWeekend): int
    {
        if ($status !== 'present' || $isWeekend || !$checkIn || $standardInMin === null) {
            return 0;
        }
        $actualInMin = $this->timeToMinutes($checkIn);
        if ($actualInMin === null) {
            return 0;
        }
        $diff = $actualInMin - $standardInMin;
        return $diff > $tolerance ? $diff : 0;
    }
}
