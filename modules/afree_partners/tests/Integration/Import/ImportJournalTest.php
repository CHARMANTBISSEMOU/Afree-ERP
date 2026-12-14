<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Import;

use Afree\Partners\Application\Import\ImportJournal;
use Afree\Partners\Application\Import\ImportReport;
use Afree\Partners\Application\Import\ImportRowOutcome;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche D3 : journal partners_imports.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage de Tests\TestCase et trait RefreshDatabase : application Laravel démarrée, base vide à chaque test.
 * - Objets construits à la main (ImportReport, ImportRowOutcome) : on teste le journal sans lancer d'import.
 */
final class ImportJournalTest extends TestCase
{
    use RefreshDatabase;

    private Actor $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = new Actor((string) Str::uuid(), 7, (string) Str::uuid());
    }

    private function report(bool $dryRun): ImportReport
    {
        return new ImportReport($dryRun, [
            new ImportRowOutcome(2, 'A', ImportRowOutcome::CREATED, [], 'CLI-2026-0001'),
            new ImportRowOutcome(3, 'B', ImportRowOutcome::SKIPPED),
            new ImportRowOutcome(4, 'C', ImportRowOutcome::FAILED),
            new ImportRowOutcome(5, 'D', ImportRowOutcome::FAILED),
        ]);
    }

    public function test_open_creates_a_previewed_entry_for_the_actor(): void
    {
        $import = (new ImportJournal)->open($this->actor, 'C:\\Users\\azra\\Documents\\clients.csv');

        $fresh = PartnerImport::query()->forOrganization($this->actor->organizationId)->findOrFail($import->id);
        $this->assertSame('clients.csv', $fresh->file_name);
        $this->assertSame(7, $fresh->user_id);
        $this->assertSame(PartnerImport::PREVIEWED, $fresh->status);
        $this->assertSame(0, $fresh->total_rows);
    }

    public function test_close_records_the_totals_of_a_real_import(): void
    {
        $journal = new ImportJournal;
        $import = $journal->open($this->actor, 'clients.csv');

        $journal->close($import, $this->report(false));

        $fresh = $import->fresh();
        $this->assertSame(PartnerImport::COMPLETED, $fresh->status);
        $this->assertSame([4, 1, 1, 2], [$fresh->total_rows, $fresh->created_rows, $fresh->skipped_rows, $fresh->failed_rows]);
    }

    public function test_a_preview_stays_previewed(): void
    {
        $journal = new ImportJournal;
        $import = $journal->open($this->actor, 'clients.csv');

        $journal->close($import, $this->report(true));

        $this->assertSame(PartnerImport::PREVIEWED, $import->fresh()->status);
    }

    public function test_long_file_names_are_cut_to_190_characters(): void
    {
        $import = (new ImportJournal)->open($this->actor, str_repeat('a', 300).'.csv');

        $this->assertSame(190, mb_strlen($import->fresh()->file_name));
    }
}
