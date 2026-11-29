<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_investments', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('sales_people')->nullOnDelete();
            $table->string('client_email')->nullable();
            $table->text('client_address')->nullable();
            $table->string('service_name')->nullable();
            $table->decimal('service_fee', 15, 2)->default(0);
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('project_investment_id')->nullable()->unique()->constrained('project_investments')->restrictOnDelete();
            $table->string('sale_kind')->default('goods');
            $table->boolean('project_stock_dispatched')->default(false);
        });
        Schema::table('sale_items', fn (Blueprint $table) => $table->unsignedBigInteger('product_id')->nullable()->change());
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('to_warehouse_id')->nullable()->change();
            $table->string('client_request_reference')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This migration contains project accounting links. Restore a reviewed backup rather than discarding these records.');
    }
};
