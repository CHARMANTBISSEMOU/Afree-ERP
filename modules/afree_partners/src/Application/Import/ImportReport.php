<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Rapport d'un import ou d'un aperçu : une ligne de résultat par ligne du fichier.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : le rapport est figé une fois l'import terminé.
 * - Méthodes de calcul (created(), skipped()…) : les totaux se déduisent des lignes, ils ne peuvent donc jamais être incohérents.
 * - array_filter + count : compte les lignes d'un état donné.
 */
final readonly class ImportReport
{
    /**
     * @param  bool  $dryRun  vrai pour un aperçu : rien n'a été enregistré, « created » veut dire « serait créée »
     * @param  list<ImportRowOutcome>  $rows
     */
    public function __construct(
        public bool $dryRun,
        public array $rows,
    ) {}

    public function total(): int
    {
        return count($this->rows);
    }

    public function created(): int
    {
        return $this->count(ImportRowOutcome::CREATED);
    }

    public function skipped(): int
    {
        return $this->count(ImportRowOutcome::SKIPPED);
    }

    public function failed(): int
    {
        return $this->count(ImportRowOutcome::FAILED);
    }

    private function count(string $status): int
    {
        return count(array_filter($this->rows, static fn (ImportRowOutcome $row): bool => $row->status === $status));
    }
}
