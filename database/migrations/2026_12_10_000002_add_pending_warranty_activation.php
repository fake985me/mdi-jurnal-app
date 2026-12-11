<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warranties', function (Blueprint $table) {
            $table->enum('status', ['pending', 'active', 'expired', 'claimed', 'void'])->default('pending')->change();
            $table->date('start_date')->nullable()->change();
            $table->date('end_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep pending registrations and nullable dates intact to avoid activating them on rollback.
    }
};
