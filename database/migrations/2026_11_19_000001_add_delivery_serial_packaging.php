<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('delivery_items', function (Blueprint $table) {
            $table->string('mac_address', 32)->nullable();
            $table->unsignedInteger('box_number')->nullable();
            $table->unsignedInteger('units_per_box')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_items', fn (Blueprint $table) => $table->dropColumn(['mac_address', 'box_number', 'units_per_box']));
    }
};
