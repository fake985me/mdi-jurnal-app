<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_entries', fn (Blueprint $table) => $table->json('serial_packing')->nullable());
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->json('serial_packing')->nullable();
            $table->json('product_numbers')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('installation_entries', fn (Blueprint $table) => $table->dropColumn('serial_packing'));
        Schema::table('stock_transfers', fn (Blueprint $table) => $table->dropColumn(['serial_packing', 'product_numbers']));
    }
};
