<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_connection_id')->constrained()->restrictOnDelete();
            $table->string('contact_name');
            $table->string('contact_email');
            $table->text('reason')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->enum('status', ['pending', 'confirmed', 'failed', 'unknown'])->default('pending');
            $table->string('idempotency_key');
            $table->timestamps();

            $table->unique(['calendar_connection_id', 'idempotency_key']);
            $table->index(['calendar_connection_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
