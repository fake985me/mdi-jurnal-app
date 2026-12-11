<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_material_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_investment_id')->index();
            $table->unsignedBigInteger('warehouse_id')->index();
            $table->unsignedBigInteger('installation_budget_line_id')->index();
            $table->string('name');
            $table->string('unit', 30);
            $table->decimal('quantity', 15, 3)->default(0);
            $table->timestamps();
            $table->unique(['project_investment_id', 'installation_budget_line_id', 'warehouse_id'], 'project_material_stock_source_unique');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('project_material_stocks')->exists()) {
            throw new RuntimeException('Preserve project material stock records before rolling back.');
        }
        Schema::dropIfExists('project_material_stocks');
    }
};
