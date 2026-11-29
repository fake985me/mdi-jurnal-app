<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            // Retain the source ID until the enclosing material transaction
            // removes or updates its invoice row, including material deletion.
            $table->unsignedBigInteger('project_material_id')->nullable()->index();
            $table->unique(['sale_id', 'project_material_id']);
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropUnique(['sale_id', 'project_material_id']);
            $table->dropIndex(['project_material_id']);
            $table->dropColumn('project_material_id');
        });
    }
};
