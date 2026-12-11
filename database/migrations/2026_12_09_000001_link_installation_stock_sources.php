<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('current_stock_id')->nullable()->index();
            $table->unsignedBigInteger('returned_item_id')->nullable()->index();
            $table->timestamp('stock_issued_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            $table->dropIndex(['current_stock_id']);
            $table->dropIndex(['returned_item_id']);
            $table->dropColumn(['current_stock_id', 'returned_item_id', 'stock_issued_at']);
        });
    }
};
