<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('serial_product_id')->nullable()->index();
            $table->json('serial_numbers')->nullable();
            $table->json('product_numbers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            $table->dropIndex(['serial_product_id']);
            $table->dropColumn(['serial_product_id', 'serial_numbers', 'product_numbers']);
        });
    }
};
