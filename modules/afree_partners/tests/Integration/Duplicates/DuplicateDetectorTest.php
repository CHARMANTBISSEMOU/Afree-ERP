<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Duplicates;

use Afree\Partners\Application\Duplicates\DuplicateCandidate;
use Afree\Partners\Application\Duplicates\DuplicateDetector;
use Afree\Partners\Application\Duplicates\DuplicateMatch;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche D2 : le détecteur lit les vraies fiches (base SQLite de test).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : hérite de Tests\TestCase (application Laravel démarrée) ; le trait RefreshDatabase repart d'une base vide à chaque test.
 * - Fabrique (Partner::factory()) : crée des fiches valides en une ligne, avec les attributs voulus.
 */
final class DuplicateDetectorTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    private DuplicateDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        $this->detector = $this->app->make(DuplicateDetector::class);
    }

    public function test_finds_same_email_phone_and_close_name_in_the_organization(): void
    {
        $existing = Partner::factory()->forOrganization($this->org)->create([
            'name' => 'École Les Acacias',
            'email' => 'contact@acacias.test',
            'phone' => '+237 600 00 00 01',
        ]);

        $matches = $this->detector->find($this->org, DuplicateCandidate::of('Ecole acacias SARL', 'Contact@Acacias.test', '600000001'));

        $this->assertCount(1, $matches);
        $this->assertSame($existing->id, $matches[0]->entry->id);
        $this->assertSame([DuplicateMatch::EMAIL, DuplicateMatch::PHONE, DuplicateMatch::NAME], $matches[0]->reasons);
    }

    public function test_other_organizations_are_never_compared(): void
    {
        Partner::factory()->create(['name' => 'École Les Acacias', 'email' => 'contact@acacias.test']);

        $this->assertSame([], $this->detector->find($this->org, DuplicateCandidate::of('École Les Acacias', 'contact@acacias.test', null)));
    }

    public function test_archived_partner_is_reported_as_archived(): void
    {
        Partner::factory()->forOrganization($this->org)->archived()->create(['name' => 'Garage Moderne', 'email' => 'g@moderne.test']);

        $matches = $this->detector->find($this->org, DuplicateCandidate::of('Garage Moderne', null, null));

        $this->assertCount(1, $matches);
        $this->assertTrue($matches[0]->entry->isArchived());
    }

    public function test_a_partner_is_not_its_own_duplicate(): void
    {
        $partner = Partner::factory()->forOrganization($this->org)->create(['name' => 'Seule Société', 'email' => 'seule@societe.test']);

        $this->assertSame([], $this->detector->findForPartner($partner));
    }

    public function test_find_for_partner_reports_the_other_record(): void
    {
        $first = Partner::factory()->forOrganization($this->org)->create(['name' => 'Papeterie Centrale', 'email' => 'a@pap.test']);
        $second = Partner::factory()->supplier()->forOrganization($this->org)->create(['name' => 'Papeterie Centrale SARL', 'email' => 'b@pap.test']);

        $matches = $this->detector->findForPartner($second);

        $this->assertCount(1, $matches);
        $this->assertSame($first->id, $matches[0]->entry->id);
        $this->assertSame([DuplicateMatch::NAME], $matches[0]->reasons);
    }

    public function test_tax_id_is_not_used_here(): void
    {
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Alpha Services', 'email' => 'x@alpha.test', 'tax_id' => 'M0123']);

        $this->assertSame([], $this->detector->find($this->org, DuplicateCandidate::of('Boulangerie Du Port', 'autre@mail.test', null)));
    }
}
