<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Import;

use Afree\Partners\Application\Import\ImportAlreadyConfirmed;
use Afree\Partners\Application\Import\ImportFileMissing;
use Afree\Partners\Application\Import\RunImport;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche D3 (ticket #108) : un aperçu ne peut être importé qu'une seule fois, même si deux confirmations arrivent en même temps.
 *
 * Deux requêtes simultanées lisent toutes les deux l'aperçu « previewed » avant que l'une d'elles ne l'ait importé.
 * Le test reproduit ce moment : il garde un objet PartnerImport « périmé » (lu avant la première confirmation)
 * et le confirme une seconde fois. Sans verrou ni relecture, les fiches seraient créées deux fois.
 * Le test tourne sur SQLite et sur PostgreSQL : DB_CONNECTION=pgsql php vendor/bin/phpunit ... pour la base réelle.
 *
 * Concepts POO / PHP utilisés :
 * - Objet périmé (stale) : l'état en mémoire diffère de la base ; seule la relecture sous verrou fait foi.
 * - DB::listen : observe les requêtes SQL envoyées, ici pour vérifier le verrou de ligne sur PostgreSQL.
 * - assertThrows via try / catch et expectException : le second appel doit lever ImportAlreadyConfirmed.
 */
final class ConfirmOnceTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = "name;kind;is_customer;is_supplier;tax_id;email;phone\nAlpha Services;company;oui;non;M001;;\nBoulangerie Du Port;company;oui;non;;;\n";

    private Actor $actor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actor = new Actor((string) Str::uuid(), 1, (string) Str::uuid());
    }

    private function preview(): PartnerImport
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, self::CSV);
        try {
            $result = $this->app->make(RunImport::class)->upload($this->actor, $path, 'clients.csv', ['customer', 'supplier'], true, false);
        } finally {
            @unlink($path);
        }

        return $result->import;
    }

    private function confirm(PartnerImport $import): int
    {
        return $this->app->make(RunImport::class)->confirm($import, $this->actor, ['customer', 'supplier'], false)->import->created_rows;
    }

    private function partnerCount(): int
    {
        return Partner::query()->forOrganization($this->actor->organizationId)->count();
    }

    public function test_second_confirmation_with_a_stale_preview_creates_nothing(): void
    {
        $preview = $this->preview();
        $stale = PartnerImport::query()->findOrFail($preview->id);
        $this->assertSame(PartnerImport::PREVIEWED, $stale->status);
        $this->assertSame(0, $this->partnerCount());

        $this->assertSame(2, $this->confirm($preview));
        $this->assertSame(2, $this->partnerCount());

        try {
            $this->confirm($stale);
            $this->fail('La seconde confirmation aurait dû être refusée.');
        } catch (ImportAlreadyConfirmed) {
            // attendu
        }

        $this->assertSame(2, $this->partnerCount(), 'Aucune fiche ne doit être créée en double.');
        $this->assertSame(1, PartnerImport::query()->count());
        $this->assertSame(PartnerImport::COMPLETED, PartnerImport::query()->findOrFail($preview->id)->status);
    }

    public function test_confirming_many_times_always_leaves_the_same_number_of_partners(): void
    {
        $preview = $this->preview();
        $stale = PartnerImport::query()->findOrFail($preview->id);

        $accepted = 0;
        foreach ([$preview, $stale, $stale, $preview] as $copy) {
            try {
                $this->confirm($copy);
                $accepted++;
            } catch (ImportAlreadyConfirmed) {
            }
        }

        $this->assertSame(1, $accepted);
        $this->assertSame(2, $this->partnerCount());
    }

    public function test_confirm_locks_the_journal_row_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou de ligne se vérifie sur PostgreSQL (DB_CONNECTION=pgsql).');
        }
        $preview = $this->preview();
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->confirm($preview);

        $locks = array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'partners_imports') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($locks, 'La ligne du journal doit être lue avec FOR UPDATE.');
    }

    public function test_a_purged_file_is_still_reported_as_missing_and_leaves_the_preview_open(): void
    {
        $preview = $this->preview();
        Storage::disk('local')->delete('partner-imports/'.$preview->organization_id.'/'.$preview->id.'.csv');

        $this->expectException(ImportFileMissing::class);
        try {
            $this->confirm($preview);
        } finally {
            $this->assertSame(PartnerImport::PREVIEWED, PartnerImport::query()->findOrFail($preview->id)->status);
            $this->assertSame(0, $this->partnerCount());
        }
    }
}
