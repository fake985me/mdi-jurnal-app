<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('lendings', function (Blueprint $table) {
            $table->json('serial_numbers')->nullable();
            $table->json('product_numbers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lendings', fn (Blueprint $table) => $table->dropColumn(['serial_numbers', 'product_numbers']));
    }
};
