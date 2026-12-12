<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Services\PayrollCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $query = Employee::with(['project:id,project_code,project_name'])
            ->orderByDesc('is_active')
            ->orderBy('name');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%");
            });
        }

        if ($request->filled('active_only') && $request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($request->filled('project_investment_id')) {
            $query->where('project_investment_id', $request->project_investment_id);
        }

        return response()->json($query->get());
    }

    public function store(Request $request)
    {
        $data = $this->validateEmployee($request);

        if (empty($data['employee_code'])) {
            $nextNumber = (int) Employee::withTrashed()->max('id') + 1;
            $data['employee_code'] = 'EMP-' . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        }

        $employee = Employee::create($data);
        return response()->json($employee->load('project:id,project_code,project_name'), 201);
    }

    public function show(Employee $employee)
    {
        return response()->json($employee->load('project:id,project_code,project_name'));
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $this->validateEmployee($request, $employee);
        $employee->update($data);
        return response()->json($employee->fresh(['project:id,project_code,project_name']));
    }

    public function destroy(Employee $employee)
    {
        $employee->delete();
        return response()->json(['message' => 'Data karyawan berhasil dihapus.']);
    }

    public function quickRegisterFromRun(Request $request, PayrollRun $run, PayrollCalculationService $calculator)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'department' => 'nullable|string|max:100',
            'position' => 'nullable|string|max:100',
            'ptkp_status' => 'required|in:TK/0,TK/1,TK/2,TK/3,K/0,K/1,K/2,K/3',
            'basic_salary' => 'required|numeric|min:0|max:9999999999.99',
            'fixed_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'meal_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'transport_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'onsite_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
        ]);

        return DB::transaction(function () use ($data, $run, $calculator) {
            $nextNumber = (int) Employee::withTrashed()->max('id') + 1;
            $employee = Employee::create([
                'employee_code' => 'EMP-' . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT),
                'name' => trim($data['name']),
                'department' => $data['department'] ?? 'Operasional',
                'position' => $data['position'] ?? 'Teknisi / Staff',
                'employment_status' => 'pkwtt',
                'ptkp_status' => $data['ptkp_status'],
                'basic_salary' => $data['basic_salary'],
                'fixed_allowance' => $data['fixed_allowance'] ?? 0,
                'meal_allowance' => $data['meal_allowance'] ?? 0,
                'transport_allowance' => $data['transport_allowance'] ?? 0,
                'onsite_allowance' => $data['onsite_allowance'] ?? 0,
                'other_allowance' => 0,
                'project_investment_id' => $run->project_investment_id,
                'bpjs_kesehatan_enrolled' => true,
                'bpjs_tk_enrolled' => true,
                'is_active' => true,
            ]);

            $run->attendanceRecords()
                ->whereRaw('LOWER(TRIM(employee_name)) = ?', [mb_strtolower(trim($data['name']))])
                ->update(['employee_id' => $employee->id]);

            $run->items()
                ->whereRaw('LOWER(TRIM(employee_name)) = ?', [mb_strtolower(trim($data['name']))])
                ->update(['employee_id' => $employee->id]);

            return response()->json([
                'employee' => $employee,
                'run' => $calculator->recalculateRun($run),
            ], 201);
        });
    }

    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        return $request->validate([
            'employee_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('employees', 'employee_code')->ignore($employee?->id),
            ],
            'project_investment_id' => 'nullable|exists:project_investments,id',
            'name' => 'required|string|max:255',
            'department' => 'nullable|string|max:100',
            'position' => 'nullable|string|max:100',
            'employment_status' => 'required|in:pkwtt,pkwt,harian',
            'join_date' => 'nullable|date',
            'nik_ktp' => 'nullable|string|max:32',
            'npwp' => 'nullable|string|max:32',
            'ptkp_status' => 'required|in:TK/0,TK/1,TK/2,TK/3,K/0,K/1,K/2,K/3',
            'bpjs_kesehatan_number' => 'nullable|string|max:40',
            'bpjs_tk_number' => 'nullable|string|max:40',
            'bank_name' => 'nullable|string|max:80',
            'bank_account_number' => 'nullable|string|max:60',
            'bank_account_name' => 'nullable|string|max:150',
            'basic_salary' => 'required|numeric|min:0|max:9999999999.99',
            'fixed_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'transport_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'meal_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'onsite_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'other_allowance' => 'nullable|numeric|min:0|max:9999999999.99',
            'bpjs_kesehatan_enrolled' => 'boolean',
            'bpjs_tk_enrolled' => 'boolean',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
