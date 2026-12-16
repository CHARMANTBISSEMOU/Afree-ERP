<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Infrastructure\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmployeeCsvTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'employee_number;first_name;last_name;hire_date;email;job_code';

    private function start(): string
    {
        $this->post('/premier-demarrage', [
            'workspace' => 'personnel-csv', 'name' => 'Administrateur RH', 'email' => 'admin@example.test',
            'password' => 'mot-de-passe-fictif', 'password_confirmation' => 'mot-de-passe-fictif',
        ])->assertRedirect('/accueil');
        $this->post('/modules/afree_hr/installer')->assertRedirect('/modules/afree_hr/prete');

        return DB::table('base_organizations')->where('key', 'personnel-csv')->value('id');
    }

    private function preview(string $rows)
    {
        return $this->post(route('hr.employees.csv.preview'), [
            'csv' => UploadedFile::fake()->createWithContent('personnel.csv', "\xEF\xBB\xBF".self::HEADER."\r\n".$rows),
        ]);
    }

    public function test_preview_confirms_once_and_exports_only_the_current_organization(): void
    {
        $org = $this->start();
        $outside = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $outside, 'key' => 'autre-rh']);
        Employee::factory()->create(['organization_id' => $outside, 'employee_number' => 'EXTERNE-01']);
        $this->get(route('hr.employees.index'))->assertOk()->assertSee('Importer le personnel CSV')->assertSee('Exporter le personnel CSV');
        $this->get(route('hr.employees.csv.template'))->assertOk()->assertDownload('modele-personnel.csv');

        $this->preview("CSV-RH-01;Élise;Kamga;2026-06-01;elise@example.test;\r\nCSV-RH-02;=Tresor;Meka;2026-05-04;;")
            ->assertOk()->assertSee('2 dossier(s) prêt(s) à créer.');
        $this->assertDatabaseMissing('hr_employees', ['employee_number' => 'CSV-RH-01']);
        $token = session('hr.employee_csv_preview.token');
        $this->post(route('hr.employees.csv.confirm'), ['token' => $token])->assertRedirect(route('hr.employees.index'));
        $this->assertDatabaseHas('hr_employees', [
            'organization_id' => $org, 'employee_number' => 'CSV-RH-01', 'user_id' => null, 'status' => 'active',
        ]);
        $this->post(route('hr.employees.csv.confirm'), ['token' => $token])->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('hr_employees', 3);
        self::assertSame(1, User::count());

        $export = $this->get(route('hr.employees.csv.export'))->assertOk()->assertDownload('export-personnel.csv')->streamedContent();
        self::assertStringContainsString('CSV-RH-01', $export);
        self::assertStringContainsString("'=Tresor", $export);
        self::assertStringNotContainsString('EXTERNE-01', $export);
        self::assertStringNotContainsString('birth_date', $export);
        $filtered = $this->get(route('hr.employees.csv.export', ['q' => 'CSV-RH-02']))->assertOk()->streamedContent();
        self::assertStringNotContainsString('CSV-RH-01', $filtered);
    }

    public function test_duplicate_or_stale_batch_never_creates_part_of_the_import(): void
    {
        $org = $this->start();
        $this->preview("RH-01;A;B;2026-01-01;;\nRH-01;C;D;2026-01-01;;")
            ->assertOk()->assertSee('Matricule ou e-mail en double')->assertDontSee('Confirmer l’import');
        $this->assertDatabaseCount('hr_employees', 0);
        $this->preview("RH-01;A;B;2026-01-01;;\nRH-02;C;D;2026-01-01;;")->assertOk();
        $token = session('hr.employee_csv_preview.token');
        Employee::factory()->create(['organization_id' => $org, 'employee_number' => 'RH-02']);
        $this->post(route('hr.employees.csv.confirm'), ['token' => $token])->assertSessionHasErrors('csv');
        $this->assertDatabaseMissing('hr_employees', ['employee_number' => 'RH-01']);
    }

    public function test_self_access_cannot_export_and_read_only_cannot_import(): void
    {
        $org = $this->start();
        foreach (['hr.employee.read_self', 'hr.employee.read'] as $code) {
            $user = User::factory()->create();
            $membership = DB::table('base_memberships')->insertGetId(['organization_id' => $org, 'user_id' => $user->id]);
            $role = DB::table('base_roles')->insertGetId(['code' => 'csv-'.$code]);
            DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
            foreach ([$code, 'afree.modules.afree_hr.read'] as $permission) {
                DB::table('base_role_permissions')->insert([
                    'role_id' => $role, 'permission_id' => DB::table('base_permissions')->where('code', $permission)->value('id'),
                ]);
            }
            $this->actingAs($user)->withSession(['organization_id' => $org]);
            $this->get(route('hr.employees.csv.index'))->assertForbidden();
            $this->get(route('hr.employees.csv.template'))->assertForbidden();
            $this->preview('RH-01;A;B;2026-01-01;;')->assertForbidden();
            $this->post(route('hr.employees.csv.confirm'), ['token' => str_repeat('a', 48)])->assertForbidden();
            $this->get(route('hr.employees.csv.export'))->assertStatus($code === 'hr.employee.read' ? 200 : 403);
        }
    }
}
