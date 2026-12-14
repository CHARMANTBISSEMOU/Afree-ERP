<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_records', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            // Références sans clé étrangère (ADR 0001) : organisation du socle et dossier RH (bloc M1).
            $t->uuid('organization_id');
            $t->uuid('employee_id');
            $t->date('work_on');
            // Heures stockées en UTC ; l'affichage dépend du fuseau de config/hr.php.
            $t->timestamp('check_in_at');
            $t->timestamp('check_out_at')->nullable();
            $t->string('status', 12)->default('open');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();

            $t->index(['organization_id', 'employee_id', 'work_on'], 'hr_attendance_org_employee_day_index');
        });

        // Un seul pointage ouvert par employé et par organisation, garanti par la base
        // (même si deux requêtes arrivent en même temps). Index partiel : PostgreSQL et SQLite.
        DB::statement(
            'CREATE UNIQUE INDEX hr_attendance_one_open_unique '
            .'ON hr_attendance_records (organization_id, employee_id) WHERE check_out_at IS NULL'
        );

        // SQLite ne sait pas ajouter une contrainte après coup : ces règles sont aussi
        // vérifiées dans le domaine (AttendanceRecord) et testées.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hr_attendance_records ADD CONSTRAINT hr_attendance_status_check CHECK (status IN ('open', 'closed', 'corrected'))");
            DB::statement('ALTER TABLE hr_attendance_records ADD CONSTRAINT hr_attendance_order_check CHECK (check_out_at IS NULL OR check_out_at >= check_in_at)');
            DB::statement("ALTER TABLE hr_attendance_records ADD CONSTRAINT hr_attendance_open_check CHECK ((status = 'open') = (check_out_at IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_records');
    }
};
