<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('installation_entry_id')->nullable()->unique()
                ->constrained('installation_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['installation_entry_id']);
            $table->dropUnique(['installation_entry_id']);
            $table->dropColumn('installation_entry_id');
        });
    }
};
