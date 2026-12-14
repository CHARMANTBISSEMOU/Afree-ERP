<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Duplicates;

use Afree\Partners\Application\Duplicates\DuplicateCandidate;
use Afree\Partners\Application\Duplicates\DuplicateEntry;
use Afree\Partners\Application\Duplicates\DuplicateIndex;
use Afree\Partners\Application\Duplicates\DuplicateMatch;
use PHPUnit\Framework\TestCase;

/** Tâche D2 : index de rapprochement en mémoire, sans base de données.
 *
 * Concepts POO / PHP utilisés :
 * - setUp() : redéfinition appelée avant chaque test pour repartir d'un index propre.
 * - Méthode d'aide privée (entry) : évite de répéter la construction d'une fiche de test.
 */
final class DuplicateIndexTest extends TestCase
{
    private DuplicateIndex $index;

    protected function setUp(): void
    {
        parent::setUp();
        $this->index = new DuplicateIndex;
        $this->index->add($this->entry('1', 'CLI-2026-0001', 'École Les Acacias', 'contact@acacias.test', '+237 600 00 00 01'));
        $this->index->add($this->entry('2', 'FRN-2026-0001', 'Grossiste Papeterie Centrale', 'ventes@papcentrale.test', '600 00 00 02', ['supplier']));
        $this->index->add($this->entry('3', 'CLI-2026-0002', 'Garage Moderne', null, null, ['customer'], 'archived'));
    }

    /** @param list<string> $roles */
    private function entry(string $id, string $reference, string $name, ?string $email, ?string $phone, array $roles = ['customer'], string $status = 'active'): DuplicateEntry
    {
        return DuplicateEntry::make($id, $reference, $name, $status, $roles, $email, $phone);
    }

    public function test_same_email_is_found_whatever_the_case(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('Autre nom', 'CONTACT@Acacias.test', null));

        $this->assertCount(1, $matches);
        $this->assertSame('1', $matches[0]->entry->id);
        $this->assertSame([DuplicateMatch::EMAIL], $matches[0]->reasons);
    }

    public function test_same_phone_is_found_despite_different_format(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('Autre nom', null, '00237600000001'));

        $this->assertSame('1', $matches[0]->entry->id);
        $this->assertSame([DuplicateMatch::PHONE], $matches[0]->reasons);
    }

    public function test_close_name_is_found(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('Ecole acacias SARL', null, null));

        $this->assertSame('1', $matches[0]->entry->id);
        $this->assertSame([DuplicateMatch::NAME], $matches[0]->reasons);
    }

    public function test_several_reasons_are_listed_and_ranked_first(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('Ecole acacias', 'contact@acacias.test', '600000001'));

        $this->assertCount(1, $matches);
        $this->assertSame([DuplicateMatch::EMAIL, DuplicateMatch::PHONE, DuplicateMatch::NAME], $matches[0]->reasons);
    }

    public function test_the_record_itself_is_ignored(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('École Les Acacias', 'contact@acacias.test', null), '1');

        $this->assertSame([], $matches);
    }

    public function test_archived_records_are_still_reported(): void
    {
        $matches = $this->index->find(DuplicateCandidate::of('Garage Moderne', null, null));

        $this->assertTrue($matches[0]->entry->isArchived());
    }

    public function test_nothing_in_common_gives_no_match(): void
    {
        $this->assertSame([], $this->index->find(DuplicateCandidate::of('Boulangerie Du Port', 'x@y.test', '699999999')));
    }

    public function test_empty_candidate_never_matches(): void
    {
        $this->assertSame([], $this->index->find(DuplicateCandidate::of(null, null, null)));
    }

    public function test_results_are_limited(): void
    {
        $index = new DuplicateIndex;
        foreach (range(1, 8) as $n) {
            $index->add($this->entry((string) $n, 'CLI-'.$n, 'Client '.$n, 'meme@mail.test', null));
        }

        $this->assertCount(3, $index->find(DuplicateCandidate::of(null, 'meme@mail.test', null), null, 3));
        $this->assertCount(8, $index->find(DuplicateCandidate::of(null, 'meme@mail.test', null), null, 50));
    }

    public function test_rows_added_during_an_import_are_compared_with_later_rows(): void
    {
        $this->index->add($this->entry('ligne:5', 'ligne 5', 'Nouvelle Société', 'nouvelle@societe.test', null));

        $matches = $this->index->find(DuplicateCandidate::of('Autre', 'nouvelle@societe.test', null));

        $this->assertSame('ligne:5', $matches[0]->entry->id);
        $this->assertSame(4, $this->index->count());
    }
}
