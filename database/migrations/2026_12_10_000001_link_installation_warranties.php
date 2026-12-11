<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warranties', fn (Blueprint $table) => $table->unsignedBigInteger('installation_entry_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('warranties', fn (Blueprint $table) => $table->dropColumn('installation_entry_id'));
    }
};
