<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_groups', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->string('recipient');
            $table->string('contact')->nullable();
            $table->text('destination');
            $table->string('courier', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('status', 30)->default('preparing');
            $table->text('notes')->nullable();
            $table->json('events')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dissolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('delivery_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_group_id')->constrained()->restrictOnDelete();
            $table->string('request_key', 80);
            $table->string('active_key', 80)->nullable()->unique();
            $table->json('snapshot');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['delivery_group_id', 'request_key']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('delivery_groups')->exists()) throw new RuntimeException('Preserve shipment group history before rolling back.');
        Schema::dropIfExists('delivery_group_members');
        Schema::dropIfExists('delivery_groups');
    }
};
