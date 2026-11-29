<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_investments', function (Blueprint $table) {
            $table->enum('type', ['invest', 'design_build', 'installation', 'maintenance_service'])->default('invest')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('project_investments')->whereIn('type', ['installation', 'maintenance_service'])->exists()) {
            throw new RuntimeException('Cannot remove project types while installation or maintenance service projects exist.');
        }
        Schema::table('project_investments', function (Blueprint $table) {
            $table->enum('type', ['invest', 'design_build'])->default('invest')->change();
        });
    }
};
