<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Import;

use Afree\Partners\Application\Import\ImportFileStore;
use Afree\Partners\Console\PurgePartnerImports;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tâche D3 : purge des fichiers d'import après 24 h, par le service et par la commande.
 *
 * Concepts POO / PHP utilisés :
 * - Storage::fake('local') : disque temporaire, effacé après le test.
 * - touch() : vieillit un fichier en changeant sa date de modification.
 * - Artisan::registerCommand : enregistre la commande pour ce test, même si le fournisseur de services du module ne la déclare pas encore.
 */
final class ImportFileStoreTest extends TestCase
{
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
        Artisan::registerCommand($this->app->make(PurgePartnerImports::class));

        $this->artisan('partners:purge-imports')->expectsOutput('1 fichier(s) supprimé(s).')->assertSuccessful();

        Storage::disk('local')->assertMissing(self::OLD);
        Storage::disk('local')->assertExists(self::RECENT);
    }

    public function test_command_refuses_a_delay_below_one_hour(): void
    {
        Artisan::registerCommand($this->app->make(PurgePartnerImports::class));

        $this->artisan('partners:purge-imports', ['--hours' => 0])->assertFailed();

        Storage::disk('local')->assertExists(self::OLD);
    }
}
