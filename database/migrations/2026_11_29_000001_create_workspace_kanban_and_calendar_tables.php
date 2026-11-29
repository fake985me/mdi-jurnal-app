<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('calendar_events')) {
            Schema::create('calendar_events', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->date('event_date');
                $table->string('event_time', 10)->default('09:00');
                $table->string('color', 20)->default('info'); // info, success, warning, destructive
                $table->text('notes')->nullable();
                $table->foreignId('project_investment_id')
                    ->nullable()
                    ->constrained('project_investments')
                    ->nullOnDelete();
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamps();

                $table->index('event_date');
            });
        }

        if (Schema::hasTable('project_tasks') && DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `project_tasks` MODIFY `project_investment_id` BIGINT UNSIGNED NULL');
            DB::statement("ALTER TABLE `project_tasks` MODIFY `status` VARCHAR(32) NOT NULL DEFAULT 'todo'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
