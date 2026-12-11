<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('installation_adjustments', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->unsignedBigInteger('project_investment_id')->index();
            $table->unsignedBigInteger('installation_budget_line_id')->index();
            $table->unsignedBigInteger('source_entry_id')->nullable()->index();
            $table->string('cause');
            $table->decimal('quantity', 15, 3);
            $table->date('adjustment_date');
            $table->text('reason');
            $table->json('details');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
        Schema::table('installation_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('adjustment_id')->nullable()->index();
            $table->unsignedBigInteger('adjustment_source_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('installation_adjustments')->exists()) {
            throw new RuntimeException('Preserve installation adjustment history before rolling back.');
        }
        Schema::table('installation_entries', fn (Blueprint $table) => $table->dropColumn(['adjustment_id', 'adjustment_source_id']));
        Schema::dropIfExists('installation_adjustments');
    }
};
