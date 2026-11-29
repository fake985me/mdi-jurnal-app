<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rma_shipments', fn (Blueprint $table) => $table->unsignedBigInteger('shipment_group_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('rma_shipments', fn (Blueprint $table) => $table->dropColumn('shipment_group_id'));
    }
};
