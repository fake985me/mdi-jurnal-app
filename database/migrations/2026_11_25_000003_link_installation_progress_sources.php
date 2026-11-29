<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_budget_lines', fn (Blueprint $table) => $table->string('progress_source', 80)->nullable());
    }

    public function down(): void
    {
        Schema::table('installation_budget_lines', fn (Blueprint $table) => $table->dropColumn('progress_source'));
    }
};
