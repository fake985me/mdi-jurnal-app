<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_entries', fn (Blueprint $table) => $table->string('funding_route', 20)->default('expense'));
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('installation_entry_id')->nullable()->unique()->constrained('installation_entries')->restrictOnDelete();
            $table->foreignId('project_investment_id')->nullable()->constrained('project_investments')->restrictOnDelete();
            $table->string('supplier_name')->nullable()->change();
        });
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->decimal('quantity', 15, 3)->change();
            $table->string('unit', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropForeign(['installation_entry_id']);
            $table->dropForeign(['project_investment_id']);
            $table->dropUnique(['installation_entry_id']);
            $table->dropColumn(['installation_entry_id', 'project_investment_id']);
        });
        // Preserve decimal quantities and optional suppliers on rollback.
        Schema::table('purchase_items', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::table('installation_entries', fn (Blueprint $table) => $table->dropColumn('funding_route'));
    }
};
