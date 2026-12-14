<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

use Afree\Partners\Domain\Partner\Partner;

/**
 * Tâche D2 : détecte les doublons POSSIBLES (même e-mail, même téléphone, nom proche).
 * Simple alerte : rien n'est refusé ici. Le doublon d'identifiant fiscal est refusé ailleurs (CreatePartner, A3).
 *
 * Concepts POO / PHP utilisés :
 * - Cas d'usage (couche Application) : charge les fiches de l'organisation, puis délègue la comparaison à DuplicateIndex.
 * - Curseur Eloquent (cursor()) : lit les lignes une par une, sans tout charger en mémoire.
 * - Isolation par organisation : forOrganization() est appelé dans chaque requête, une autre entreprise n'est jamais comparée.
 */
final class DuplicateDetector
{
    /** Index de toutes les fiches de l'organisation, archivées comprises (une fiche archivée reste un doublon à signaler). */
    public function indexFor(string $organizationId): DuplicateIndex
    {
        $index = new DuplicateIndex;
        $partners = Partner::query()
            ->forOrganization($organizationId)
            ->select(['id', 'reference', 'name', 'email', 'phone', 'status', 'is_customer', 'is_supplier'])
            ->cursor();
        foreach ($partners as $partner) {
            $index->add($this->entryOf($partner));
        }

        return $index;
    }

    /** @return list<DuplicateMatch> */
    public function find(string $organizationId, DuplicateCandidate $candidate, ?string $exceptPartnerId = null, int $limit = 5, ?callable $isReadable = null): array
    {
        return $this->indexFor($organizationId)->find($candidate, $exceptPartnerId, $limit, $isReadable);
    }

    /** Fiches qui ressemblent à celle-ci (elle-même exclue), dans sa propre organisation. @return list<DuplicateMatch> */
    public function findForPartner(Partner $partner, int $limit = 5, ?callable $isReadable = null): array
    {
        return $this->find(
            $partner->organization_id,
            DuplicateCandidate::of($partner->name, $partner->email, $partner->phone),
            $partner->id,
            $limit,
            $isReadable,
        );
    }

    private function entryOf(Partner $partner): DuplicateEntry
    {
        return DuplicateEntry::make(
            $partner->id,
            $partner->reference,
            $partner->name,
            $partner->status->value,
            $partner->roles(),
            $partner->email,
            $partner->phone,
        );
    }
}
