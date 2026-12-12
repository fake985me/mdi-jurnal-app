<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payroll_settings')) {
            Schema::create('payroll_settings', function (Blueprint $table) {
                $table->id();
                $table->string('company_name')->default('PT MDI Jurnal Indonesia');
                $table->string('work_pattern', 16)->default('5_day'); // 5_day or 6_day
                $table->decimal('standard_work_hours', 5, 2)->default(9.00); // 09:00 per Format Absen.xlsx
                $table->string('standard_check_in', 10)->default('09:00');
                $table->unsignedInteger('late_tolerance_minutes')->default(15);
                $table->decimal('late_deduction_per_occurrence', 15, 2)->default(25000);
                $table->unsignedInteger('default_working_days')->default(21);
                $table->unsignedInteger('overtime_divisor')->default(173); // PP 35/2021 Pasal 32
                $table->decimal('bpjs_kesehatan_employee_rate', 5, 2)->default(1.00);
                $table->decimal('bpjs_kesehatan_company_rate', 5, 2)->default(4.00);
                $table->decimal('bpjs_kesehatan_cap', 15, 2)->default(12000000);
                $table->decimal('bpjs_jht_employee_rate', 5, 2)->default(2.00);
                $table->decimal('bpjs_jht_company_rate', 5, 2)->default(3.70);
                $table->decimal('bpjs_jp_employee_rate', 5, 2)->default(1.00);
                $table->decimal('bpjs_jp_company_rate', 5, 2)->default(2.00);
                $table->decimal('bpjs_jp_cap', 15, 2)->default(10547400);
                $table->decimal('bpjs_jkk_rate', 5, 2)->default(0.24);
                $table->decimal('bpjs_jkm_rate', 5, 2)->default(0.30);
                $table->boolean('pph21_enabled')->default(true);
                $table->string('pph21_borne_by', 16)->default('employee'); // employee or company
                $table->timestamps();
            });

            DB::table('payroll_settings')->insert([
                'company_name' => 'PT MDI Jurnal Indonesia',
                'work_pattern' => '5_day',
                'standard_work_hours' => 9.00,
                'standard_check_in' => '09:00',
                'late_tolerance_minutes' => 15,
                'late_deduction_per_occurrence' => 25000,
                'default_working_days' => 21,
                'overtime_divisor' => 173,
                'bpjs_kesehatan_employee_rate' => 1.00,
                'bpjs_kesehatan_company_rate' => 4.00,
                'bpjs_kesehatan_cap' => 12000000,
                'bpjs_jht_employee_rate' => 2.00,
                'bpjs_jht_company_rate' => 3.70,
                'bpjs_jp_employee_rate' => 1.00,
                'bpjs_jp_company_rate' => 2.00,
                'bpjs_jp_cap' => 10547400,
                'bpjs_jkk_rate' => 0.24,
                'bpjs_jkm_rate' => 0.30,
                'pph21_enabled' => true,
                'pph21_borne_by' => 'employee',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table) {
                $table->id();
                $table->string('employee_code', 50)->unique();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('project_investment_id')->nullable()->constrained('project_investments')->nullOnDelete();
                $table->string('name');
                $table->string('department', 100)->nullable();
                $table->string('position', 100)->nullable();
                $table->string('employment_status', 24)->default('pkwtt'); // pkwtt, pkwt, harian
                $table->date('join_date')->nullable();
                $table->string('nik_ktp', 32)->nullable();
                $table->string('npwp', 32)->nullable();
                $table->string('ptkp_status', 10)->default('TK/0'); // TK/0..3, K/0..3
                $table->string('bpjs_kesehatan_number', 40)->nullable();
                $table->string('bpjs_tk_number', 40)->nullable();
                $table->string('bank_name', 80)->nullable();
                $table->string('bank_account_number', 60)->nullable();
                $table->string('bank_account_name', 150)->nullable();
                $table->decimal('basic_salary', 15, 2)->default(0);
                $table->decimal('fixed_allowance', 15, 2)->default(0);
                $table->decimal('transport_allowance', 15, 2)->default(0); // per hari hadir
                $table->decimal('meal_allowance', 15, 2)->default(0); // per hari hadir
                $table->decimal('onsite_allowance', 15, 2)->default(0); // per hari on-site
                $table->decimal('other_allowance', 15, 2)->default(0); // bulanan tetap/komunikasi
                $table->boolean('bpjs_kesehatan_enrolled')->default(true);
                $table->boolean('bpjs_tk_enrolled')->default(true);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('name');
                $table->index('is_active');
            });
        }

        if (!Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $table) {
                $table->id();
                $table->string('payroll_code', 50)->unique();
                $table->string('title');
                $table->date('period_start');
                $table->date('period_end');
                $table->date('pay_date')->nullable();
                $table->foreignId('project_investment_id')->nullable()->constrained('project_investments')->nullOnDelete();
                $table->string('work_pattern', 16)->default('5_day');
                $table->decimal('standard_work_hours', 5, 2)->default(9.00);
                $table->string('standard_check_in', 10)->default('09:00');
                $table->unsignedInteger('late_tolerance_minutes')->default(15);
                $table->unsignedInteger('working_days_count')->default(21);
                $table->string('pph21_borne_by', 16)->default('employee');
                $table->string('status', 20)->default('draft'); // draft, finalized, paid
                $table->string('source_filename')->nullable();
                $table->unsignedInteger('total_employees')->default(0);
                $table->decimal('total_gross', 15, 2)->default(0);
                $table->decimal('total_deductions', 15, 2)->default(0);
                $table->decimal('total_employer_bpjs', 15, 2)->default(0);
                $table->decimal('total_net', 15, 2)->default(0);
                $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
                $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('finalized_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['period_start', 'period_end']);
                $table->index('status');
            });
        }

        if (!Schema::hasTable('payroll_items')) {
            Schema::create('payroll_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->string('employee_name');
                $table->string('employee_code', 50)->nullable();
                $table->string('department', 100)->nullable();
                $table->string('position', 100)->nullable();
                $table->string('ptkp_status', 10)->default('TK/0');
                $table->string('ter_category', 4)->default('A');

                // Attendance summary from Format Absen.xlsx
                $table->unsignedInteger('present_days')->default(0);
                $table->unsignedInteger('onsite_days')->default(0);
                $table->unsignedInteger('remote_days')->default(0);
                $table->unsignedInteger('absent_days')->default(0);
                $table->unsignedInteger('sick_days')->default(0);
                $table->unsignedInteger('leave_days')->default(0);
                $table->unsignedInteger('late_count')->default(0);
                $table->unsignedInteger('late_minutes')->default(0);
                $table->decimal('overtime_hours', 8, 2)->default(0);
                $table->decimal('overtime_converted_hours', 8, 2)->default(0);

                // Earnings
                $table->decimal('basic_salary', 15, 2)->default(0);
                $table->decimal('fixed_allowance', 15, 2)->default(0);
                $table->decimal('meal_allowance_total', 15, 2)->default(0);
                $table->decimal('transport_allowance_total', 15, 2)->default(0);
                $table->decimal('onsite_allowance_total', 15, 2)->default(0);
                $table->decimal('other_allowance', 15, 2)->default(0);
                $table->decimal('overtime_pay', 15, 2)->default(0);
                $table->decimal('bonus_amount', 15, 2)->default(0);
                $table->decimal('gross_salary', 15, 2)->default(0);

                // Employee Deductions
                $table->decimal('absence_deduction', 15, 2)->default(0);
                $table->decimal('late_deduction', 15, 2)->default(0);
                $table->decimal('bpjs_kesehatan_employee', 15, 2)->default(0);
                $table->decimal('bpjs_jht_employee', 15, 2)->default(0);
                $table->decimal('bpjs_jp_employee', 15, 2)->default(0);
                $table->decimal('pph21_amount', 15, 2)->default(0);
                $table->decimal('other_deduction', 15, 2)->default(0);
                $table->decimal('total_deductions', 15, 2)->default(0);
                $table->decimal('net_salary', 15, 2)->default(0);

                // Company Contributions (PP 64/2020 & UU SJSN)
                $table->decimal('bpjs_kesehatan_company', 15, 2)->default(0);
                $table->decimal('bpjs_jht_company', 15, 2)->default(0);
                $table->decimal('bpjs_jp_company', 15, 2)->default(0);
                $table->decimal('bpjs_jkk_company', 15, 2)->default(0);
                $table->decimal('bpjs_jkm_company', 15, 2)->default(0);
                $table->decimal('total_company_bpjs', 15, 2)->default(0);

                $table->json('calculation_snapshot')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index('payroll_run_id');
            });
        }

        if (!Schema::hasTable('attendance_records')) {
            Schema::create('attendance_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->unsignedInteger('row_no')->nullable();
                $table->string('employee_name');
                $table->date('work_date');
                $table->string('day_name', 20)->nullable();
                $table->string('check_in', 10)->nullable();
                $table->string('check_out', 10)->nullable();
                $table->decimal('standard_hours', 6, 2)->default(9.00);
                $table->decimal('actual_hours', 6, 2)->default(0);
                $table->decimal('overtime_hours', 6, 2)->default(0);
                $table->decimal('overtime_converted_hours', 6, 2)->default(0);
                $table->unsignedInteger('late_minutes')->default(0);
                $table->string('status', 20)->default('present'); // present, absent, sick, leave, permit, holiday, off
                $table->string('work_mode', 20)->default('office'); // onsite, remote, office
                $table->string('notes')->nullable(); // KETERANGAN
                $table->text('job_description')->nullable(); // URAIAN PEKERJAAN
                $table->string('confirmed', 50)->nullable(); // CEKLIS KONFIRMASI
                $table->boolean('is_weekend_or_holiday')->default(false);
                $table->timestamps();

                $table->index(['payroll_run_id', 'employee_name']);
                $table->index(['payroll_run_id', 'work_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('payroll_settings');
    }
};
