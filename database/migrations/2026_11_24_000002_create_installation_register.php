<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_investments', fn (Blueprint $table) => $table->json('installation_weights')->nullable());
        Schema::create('installation_budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_investment_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('unit', 30);
            $table->decimal('quantity', 15, 3);
            foreach (['material_cost', 'service_cost', 'material_price', 'service_price'] as $column) $table->decimal($column, 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('installation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_investment_id')->constrained()->restrictOnDelete();
            $table->foreignId('installation_budget_line_id')->constrained()->restrictOnDelete();
            $table->string('kind', 30);
            $table->string('category', 20)->nullable();
            $table->date('entry_date');
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_investment_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('installation_entries')->exists()) {
            throw new RuntimeException('Installation records exist. Preserve their audit history before rolling back.');
        }
        Schema::dropIfExists('installation_entries');
        Schema::dropIfExists('installation_budget_lines');
        Schema::table('project_investments', fn (Blueprint $table) => $table->dropColumn('installation_weights'));
    }
};
