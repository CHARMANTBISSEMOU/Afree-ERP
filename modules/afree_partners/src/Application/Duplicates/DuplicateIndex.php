<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

use Afree\Partners\Domain\Duplicates\DuplicateRules;

/**
 * Index en mémoire des fiches d'une organisation : on le construit une fois, puis on interroge autant de candidats que nécessaire
 * (une fiche à l'écran, ou 1 000 lignes d'un import). Aucune base de données ici.
 *
 * Concepts POO / PHP utilisés :
 * - Propriétés privées : l'état interne (trois tables de recherche) n'est modifiable que par add().
 * - Tableaux associatifs comme tables de hachage : retrouver tous les tiers d'un même e-mail se fait sans parcourir toute la liste.
 * - Regroupement par longueur : pour les noms proches, on ne compare qu'avec les noms de longueur voisine.
 * - usort avec fonction de comparaison : tri des résultats (plus de raisons d'abord, puis ordre alphabétique).
 */
final class DuplicateIndex
{
    /** @var array<string, list<DuplicateEntry>> */
    private array $byEmail = [];

    /** @var array<string, list<DuplicateEntry>> */
    private array $byPhone = [];

    /** @var array<int, list<DuplicateEntry>> */
    private array $byNameLength = [];

    private int $count = 0;

    public function add(DuplicateEntry $entry): void
    {
        if ($entry->email !== null) {
            $this->byEmail[$entry->email][] = $entry;
        }
        if ($entry->phoneKey !== null) {
            $this->byPhone[$entry->phoneKey][] = $entry;
        }
        if ($entry->normalizedName !== '') {
            $this->byNameLength[strlen($entry->normalizedName)][] = $entry;
        }
        $this->count++;
    }

    public function count(): int
    {
        return $this->count;
    }

    /**
     * @param  ?string  $exceptId  fiche à ignorer (la fiche elle-même)
     * @param  (callable(DuplicateEntry): bool)|null  $isReadable
     * @return list<DuplicateMatch>
     */
    public function find(DuplicateCandidate $candidate, ?string $exceptId = null, int $limit = 5, ?callable $isReadable = null): array
    {
        /** @var array<string, array{entry: DuplicateEntry, reasons: array<string, true>}> $found */
        $found = [];
        $keep = static function (DuplicateEntry $entry, string $reason) use (&$found, $exceptId, $isReadable): void {
            if ($entry->id === $exceptId || ($isReadable !== null && ! $isReadable($entry))) {
                return;
            }
            $found[$entry->id] ??= ['entry' => $entry, 'reasons' => []];
            $found[$entry->id]['reasons'][$reason] = true;
        };

        if ($candidate->email !== null) {
            foreach ($this->byEmail[$candidate->email] ?? [] as $entry) {
                $keep($entry, DuplicateMatch::EMAIL);
            }
        }
        if ($candidate->phoneKey !== null) {
            foreach ($this->byPhone[$candidate->phoneKey] ?? [] as $entry) {
                $keep($entry, DuplicateMatch::PHONE);
            }
        }
        if ($candidate->normalizedName !== '') {
            $length = strlen($candidate->normalizedName);
            for ($other = $length - DuplicateRules::MAX_DISTANCE; $other <= $length + DuplicateRules::MAX_DISTANCE; $other++) {
                foreach ($this->byNameLength[$other] ?? [] as $entry) {
                    if (DuplicateRules::namesAreClose($candidate->normalizedName, $entry->normalizedName)) {
                        $keep($entry, DuplicateMatch::NAME);
                    }
                }
            }
        }

        $matches = [];
        foreach ($found as $item) {
            $reasons = array_values(array_filter(
                [DuplicateMatch::EMAIL, DuplicateMatch::PHONE, DuplicateMatch::NAME],
                static fn (string $reason): bool => isset($item['reasons'][$reason]),
            ));
            $matches[] = new DuplicateMatch($item['entry'], $reasons);
        }
        usort($matches, static fn (DuplicateMatch $a, DuplicateMatch $b): int => [count($b->reasons), $a->entry->name, $a->entry->id] <=> [count($a->reasons), $b->entry->name, $b->entry->id]);

        return array_slice($matches, 0, max(0, $limit));
    }
}
