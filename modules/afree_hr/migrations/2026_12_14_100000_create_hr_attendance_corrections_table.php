<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trace en ajout seulement : aucune ligne n'est jamais modifiée ni supprimée par le code.
        Schema::create('hr_attendance_corrections', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Référence au socle sans clé étrangère (ADR 0001).
            $t->uuid('organization_id');
            // Clé étrangère interne au module : on ne supprime pas un pointage qui a un historique.
            $t->foreignUuid('attendance_record_id')->constrained('hr_attendance_records')->restrictOnDelete();
            $t->uuid('employee_id');
            $t->timestamp('old_check_in_at');
            $t->timestamp('old_check_out_at')->nullable();
            $t->string('old_status', 12);
            $t->timestamp('new_check_in_at');
            $t->timestamp('new_check_out_at')->nullable();
            $t->string('new_status', 12);
            $t->text('reason');
            $t->unsignedBigInteger('corrected_by');
            $t->timestamp('created_at');

            $t->index(['organization_id', 'attendance_record_id'], 'hr_attendance_corrections_record_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_corrections');
    }
};
