<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('delivery_items', fn (Blueprint $table) => $table->string('product_number')->nullable());
        Schema::table('rma_shipments', fn (Blueprint $table) => $table->json('product_numbers')->nullable());
    }

    public function down(): void
    {
        Schema::table('rma_shipments', fn (Blueprint $table) => $table->dropColumn('product_numbers'));
        Schema::table('delivery_items', fn (Blueprint $table) => $table->dropColumn('product_number'));
    }
};
