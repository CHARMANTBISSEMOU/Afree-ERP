<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Import;

use Afree\Partners\Application\Import\ImportFileStore;
use Afree\Partners\Application\Import\ImportJournal;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche D3 : purge des fichiers d'import après 24 h, par le service et par la commande.
 *
 * Concepts POO / PHP utilisés :
 * - Storage::fake('local') : disque temporaire, effacé après le test.
 * - touch() : vieillit un fichier en changeant sa date de modification.
 * - La commande est déclarée par PartnersServiceProvider : aucun enregistrement manuel dans le test.
 */
final class ImportFileStoreTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'partner-imports/org/vieux.csv';

    private const RECENT = 'partner-imports/org/recent.csv';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put(self::OLD, 'x');
        Storage::disk('local')->put(self::RECENT, 'x');
        touch(Storage::disk('local')->path(self::OLD), time() - 25 * 3600);
    }

    public function test_purge_deletes_only_files_older_than_the_delay(): void
    {
        $deleted = $this->app->make(ImportFileStore::class)->purgeOlderThan(24);

        $this->assertSame(1, $deleted);
        Storage::disk('local')->assertMissing(self::OLD);
        Storage::disk('local')->assertExists(self::RECENT);
    }

    public function test_purge_with_nothing_to_delete_returns_zero(): void
    {
        $this->assertSame(0, $this->app->make(ImportFileStore::class)->purgeOlderThan(48));
        Storage::disk('local')->assertExists(self::OLD);
    }

    public function test_command_purges_and_reports_the_count(): void
    {
        $this->artisan('partners:purge-imports')->expectsOutput('1 fichier(s) supprimé(s).')->assertSuccessful();

        Storage::disk('local')->assertMissing(self::OLD);
        Storage::disk('local')->assertExists(self::RECENT);
    }

    public function test_command_refuses_a_delay_below_one_hour(): void
    {
        $this->artisan('partners:purge-imports', ['--hours' => 0])->assertFailed();

        Storage::disk('local')->assertExists(self::OLD);
    }

    public function test_command_is_registered_by_the_module(): void
    {
        $this->assertArrayHasKey('partners:purge-imports', Artisan::all());
    }

    public function test_command_is_scheduled_once_per_hour(): void
    {
        $events = array_values(array_filter(Schedule::events(), static fn ($event): bool =>
            str_contains($event->command ?? '', 'partners:purge-imports')
        ));

        $this->assertCount(1, $events);
        $this->assertSame('0 * * * *', $events[0]->expression);
    }

    public function test_purge_keeps_recent_files_error_reports_and_the_import_journal(): void
    {
        $import = $this->app->make(ImportJournal::class)->open(new Actor((string) Str::uuid(), 1, (string) Str::uuid()), 'clients.csv');
        $store = $this->app->make(ImportFileStore::class);
        $oldErrors = $store->errorsPath($import);
        Storage::disk('local')->put($oldErrors, 'x');
        touch(Storage::disk('local')->path($oldErrors), time() - 30 * 3600);
        $recentErrors = 'partner-imports/org/recent-errors.csv';
        Storage::disk('local')->put($recentErrors, 'x');

        $this->artisan('partners:purge-imports')->expectsOutput('2 fichier(s) supprimé(s).')->assertSuccessful();

        Storage::disk('local')->assertMissing(self::OLD);
        Storage::disk('local')->assertMissing($oldErrors);
        Storage::disk('local')->assertExists(self::RECENT);
        Storage::disk('local')->assertExists($recentErrors);
        $this->assertNotNull(PartnerImport::query()->find($import->id), 'Le journal d\'import doit rester après la purge.');
    }
}
