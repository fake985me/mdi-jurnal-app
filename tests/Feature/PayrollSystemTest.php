<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['admin@example.test'],
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('project_investments', function (Blueprint $table) {
            $table->id();
            $table->string('project_code')->nullable();
            $table->string('project_name')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_name');
            $table->string('account_name');
            $table->string('account_number');
            $table->string('currency')->default('IDR');
            $table->decimal('initial_balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number')->unique();
            $table->date('expense_date');
            $table->date('due_date')->nullable();
            $table->string('vendor_name')->nullable();
            $table->string('reference')->nullable();
            $table->string('status')->default('paid');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->json('attachments')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id');
            $table->foreignId('expense_category_id');
            $table->text('description')->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payable_type');
            $table->unsignedBigInteger('payable_id');
            $table->string('payment_type')->default('full');
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->date('payment_date');
            $table->string('method')->nullable();
            $table->string('status')->default('paid');
            $table->string('reference_number')->nullable();
            $table->foreignId('bank_account_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_12_000001_create_payroll_system_tables.php');
        $migration->up();

        $this->actingAs(User::create([
            'name' => 'Admin Payroll',
            'email' => 'admin@example.test',
            'role' => 'superadmin',
        ]), 'sanctum');
    }

    public function test_indonesian_payroll_calculations_from_format_absen_upload_and_payment(): void
    {
        $bank = BankAccount::create([
            'bank_name' => 'BCA',
            'account_name' => 'PT MDI Operasional',
            'account_number' => '1234567890',
            'currency' => 'IDR',
            'initial_balance' => 100000000,
            'is_active' => true,
            'is_default' => true,
        ]);

        // 1. Register Employee matching Format Absen.xlsx name "Karyawan 1"
        $emp = $this->postJson('/api/employees', [
            'name' => 'Karyawan 1',
            'department' => 'Field Engineering',
            'position' => 'Teknisi FTTH',
            'employment_status' => 'pkwtt',
            'ptkp_status' => 'K/1', // TER Category B
            'basic_salary' => 6000000,
            'fixed_allowance' => 1000000, // Fixed base = 7,000,000 -> hourly OT = 7,000,000 / 173
            'meal_allowance' => 30000,
            'transport_allowance' => 20000,
            'onsite_allowance' => 50000,
            'other_allowance' => 150000,
            'bpjs_kesehatan_enrolled' => true,
            'bpjs_tk_enrolled' => true,
            'is_active' => true,
        ])->assertCreated()->json();

        $this->assertStringStartsWith('EMP-', $emp['employee_code']);

        // 2. Create Payroll Run uploading rows structured from Format Absen.xlsx
        // Day 1 (Fri): On-site 09:24 -> 18:30 (24m late > 15m tolerance; notes EMPTY -> 0h overtime!)
        // Day 2 (Sat): Off
        // Day 3 (Sun): Weekend overtime 2 hours with notes "Lembur" -> 4.0h converted
        // Day 4 (Mon): Absent -> prorate deduction (7,000,000 / 21)
        // Also include an unmatched employee "Teknisi Baru"
        $runRes = $this->postJson('/api/payroll/runs', [
            'title' => 'Penggajian Agustus 2026',
            'period_start' => '2026-08-21',
            'period_end' => '2026-08-24',
            'work_pattern' => '5_day',
            'working_days_count' => 21,
            'pph21_borne_by' => 'employee',
            'source_filename' => 'Format Absen.xlsx',
            'attendance_rows' => [
                [
                    'row_no' => 1,
                    'employee_name' => 'Karyawan 1',
                    'work_date' => '2026-08-21',
                    'check_in' => '09:24',
                    'check_out' => '18:30',
                    'standard_hours' => 9,
                    'actual_hours' => 9.1,
                    'overtime_hours' => 0.1,
                    'status' => 'present',
                    'work_mode' => 'onsite',
                    'notes' => null,
                ],
                [
                    'row_no' => 2,
                    'employee_name' => 'Karyawan 1',
                    'work_date' => '2026-08-22',
                    'status' => 'off',
                    'work_mode' => 'office',
                    'is_weekend_or_holiday' => true,
                ],
                [
                    'row_no' => 3,
                    'employee_name' => 'Karyawan 1',
                    'work_date' => '2026-08-23',
                    'check_in' => '09:00',
                    'check_out' => '11:00',
                    'standard_hours' => 9,
                    'actual_hours' => 2.0,
                    'overtime_hours' => 2.0,
                    'status' => 'present',
                    'work_mode' => 'onsite',
                    'notes' => 'Lembur instalasi OLT',
                    'is_weekend_or_holiday' => true,
                ],
                [
                    'row_no' => 4,
                    'employee_name' => 'Karyawan 1',
                    'work_date' => '2026-08-24',
                    'status' => 'absent',
                    'work_mode' => 'office',
                ],
                [
                    'row_no' => 5,
                    'employee_name' => 'Teknisi Baru',
                    'work_date' => '2026-08-21',
                    'check_in' => '08:55',
                    'check_out' => '18:00',
                    'standard_hours' => 9,
                    'actual_hours' => 9.08,
                    'overtime_hours' => 0,
                    'status' => 'present',
                    'work_mode' => 'remote',
                ],
            ],
        ])->assertCreated()->json();

        $run = $runRes['run'];
        $this->assertContains('Teknisi Baru', $runRes['unmatched_names']);

        $item1 = collect($run['items'])->firstWhere('employee_name', 'Karyawan 1');
        $this->assertSame(2, $item1['present_days']);
        $this->assertSame(2, $item1['onsite_days']);
        $this->assertSame(1, $item1['absent_days']);
        $this->assertSame(1, $item1['late_count']);
        $this->assertSame('B', $item1['ter_category']);

        // Overtime converted: Day 1 (no "lembur" note) = 0h; Day 3 ("Lembur instalasi OLT") = 2.0*2.0 = 4.00h
        $this->assertEqualsWithDelta(4.0, (float) $item1['overtime_converted_hours'], 0.02);
        // Meal (30k*2) = 60k; Transport (20k*2) = 40k; On-site (50k*2) = 100k
        $this->assertEquals(60000, (float) $item1['meal_allowance_total']);
        $this->assertEquals(40000, (float) $item1['transport_allowance_total']);
        $this->assertEquals(100000, (float) $item1['onsite_allowance_total']);
        // BPJS Kes (1% of 7M) = 70k; JHT (2% of 7M) = 140k; JP (1% of 7M) = 70k
        $this->assertEquals(70000, (float) $item1['bpjs_kesehatan_employee']);
        $this->assertEquals(140000, (float) $item1['bpjs_jht_employee']);
        $this->assertEquals(70000, (float) $item1['bpjs_jp_employee']);
        // Late deduction = 25,000; Absence deduction = 7,000,000 / 21 = 333,333.33
        $this->assertEquals(25000, (float) $item1['late_deduction']);
        $this->assertEqualsWithDelta(333333.33, (float) $item1['absence_deduction'], 0.05);
        // PPh 21 > 0 under TER B
        $this->assertGreaterThan(0, (float) $item1['pph21_amount']);

        // 3. Quick register unmatched employee
        $regRes = $this->postJson('/api/employees/quick-register/' . $run['id'], [
            'name' => 'Teknisi Baru',
            'ptkp_status' => 'TK/0',
            'basic_salary' => 5000000,
            'fixed_allowance' => 0,
            'meal_allowance' => 30000,
            'transport_allowance' => 30000,
        ])->assertCreated()->json();

        $item2 = collect($regRes['run']['items'])->firstWhere('employee_name', 'Teknisi Baru');
        $this->assertEquals(5060000, (float) $item2['gross_salary']);

        // 3b. Merge additional Excel attendance rows into existing Draft run (replace_existing = false)
        $mergedRun = $this->postJson('/api/payroll/runs/' . $run['id'] . '/import-attendance', [
            'source_filename' => 'Absen_Karyawan_3.xlsx',
            'replace_existing' => false,
            'attendance_rows' => [
                [
                    'row_no' => 1,
                    'employee_name' => 'Karyawan 3',
                    'work_date' => '2026-08-21',
                    'check_in' => '09:00',
                    'check_out' => '20:00',
                    'standard_hours' => 9,
                    'actual_hours' => 11,
                    'overtime_hours' => 2,
                    'status' => 'present',
                    'work_mode' => 'onsite',
                    'notes' => 'Lembur tarik kabel',
                ],
            ],
        ])->assertOk()->json('run');

        $this->assertSame(3, $mergedRun['total_employees']);
        $item3 = collect($mergedRun['items'])->firstWhere('employee_name', 'Karyawan 3');
        $this->assertNotNull($item3);
        $this->assertEquals(2.0, (float) $item3['overtime_hours']);

        // 4. Inline Bonus/Kasbon adjustment, Finalize & Pay (with optional Expense + BankAccount)
        $this->putJson('/api/payroll/items/' . $item1['id'], [
            'bonus_amount' => 500000,
            'other_deduction' => 100000,
            'notes' => 'Bonus target proyek + cicilan kasbon',
        ])->assertOk();

        $this->postJson('/api/payroll/runs/' . $run['id'] . '/finalize')
            ->assertOk()
            ->assertJsonPath('run.status', 'finalized');

        $paid = $this->postJson('/api/payroll/runs/' . $run['id'] . '/pay', [
            'pay_date' => '2026-08-31',
            'record_as_expense' => true,
            'bank_account_id' => $bank->id,
            'payment_method' => 'transfer',
        ])->assertOk()->json('run');

        $this->assertSame('paid', $paid['status']);
        $this->assertNotNull($paid['expense_id']);
        $this->assertDatabaseHas('expenses', ['id' => $paid['expense_id'], 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['bank_account_id' => $bank->id, 'status' => 'paid']);
    }
}
