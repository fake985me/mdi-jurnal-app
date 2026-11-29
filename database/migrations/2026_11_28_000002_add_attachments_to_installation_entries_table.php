<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            if (!Schema::hasColumn('installation_entries', 'attachments')) {
                $table->json('attachments')->nullable()->after('reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('installation_entries', function (Blueprint $table) {
            if (Schema::hasColumn('installation_entries', 'attachments')) {
                $table->dropColumn('attachments');
            }
        });
    }
};
