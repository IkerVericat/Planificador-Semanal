<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Avisos de una tarea: "amount unit antes" del inicio de cada ocurrencia (máx. 5 por tarea, se valida en la API)
        Schema::create('task_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('amount');
            $table->string('unit');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['task_id', 'amount', 'unit']);
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE task_reminders ADD CONSTRAINT task_reminders_unit_check
            CHECK (unit IN ('minutes', 'hours', 'days', 'weeks', 'months'))");
        DB::statement('ALTER TABLE task_reminders ADD CONSTRAINT task_reminders_amount_check
            CHECK (amount BETWEEN 0 AND 999)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_reminders');
    }
};
