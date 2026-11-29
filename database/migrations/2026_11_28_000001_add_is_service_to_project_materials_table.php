<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('project_materials', 'is_service')) {
            Schema::table('project_materials', function (Blueprint $table) {
                $table->boolean('is_service')->default(false)->after('unit');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_materials', 'is_service')) {
            Schema::table('project_materials', function (Blueprint $table) {
                $table->dropColumn('is_service');
            });
        }
    }
};
