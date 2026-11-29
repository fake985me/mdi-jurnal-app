<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rma_shipments', function (Blueprint $table) {
            $table->json('damaged_serial_numbers')->nullable();
            $table->text('damage_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rma_shipments', fn (Blueprint $table) => $table->dropColumn(['damaged_serial_numbers', 'damage_notes']));
    }
};
