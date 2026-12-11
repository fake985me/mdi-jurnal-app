<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_material_stocks', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->decimal('converted_quantity', 15, 3)->default(0);
            $table->timestamp('converted_at')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('project_material_stocks')->whereNotNull('product_id')->exists()) {
            throw new RuntimeException('Preserve product conversion history before rollback.');
        }
        Schema::table('project_material_stocks', fn (Blueprint $table) => $table->dropColumn(['product_id', 'converted_quantity', 'converted_at']));
    }
};
