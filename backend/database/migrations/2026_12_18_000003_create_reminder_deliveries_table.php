<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Avisos ya enviados (aviso + ocurrencia + momento): evita repetirlos aunque reminders:send revise una ventana de varios minutos
        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_reminder_id')->constrained()->cascadeOnDelete();
            // Fecha original de la ocurrencia (una movida puede coincidir en día y hora con otra de la serie)
            $table->date('occurrence_date');
            $table->timestampTz('fire_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['task_reminder_id', 'occurrence_date', 'fire_at']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reminder_deliveries');
    }
};
