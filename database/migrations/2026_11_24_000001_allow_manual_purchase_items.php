<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->string('description')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_items')->whereNull('product_id')->exists()) {
            throw new RuntimeException('Manual purchase items must be linked to products before rolling back.');
        }
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable(false)->change();
            $table->dropColumn('description');
        });
    }
};
