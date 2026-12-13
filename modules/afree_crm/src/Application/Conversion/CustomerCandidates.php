<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

use Afree\Partners\Contracts\Dto\PartnerOption;
use Afree\Partners\Contracts\Services\PartnerSearch;

/**
 * Clients actifs qui ressemblent au prospect, à montrer AVANT une création.
 * Partenaires ne dédoublonne que sur le NIU : un nom proche n'est jamais fusionné automatiquement,
 * c'est le commercial qui choisit une fiche existante ou confirme la création.
 */
final class CustomerCandidates
{
    public const LIMIT = 5;

    public function __construct(private readonly PartnerSearch $search) {}

    /** @return list<PartnerOption> */
    public function forLead(string $organizationId, object $lead): array
    {
        $found = [];
        foreach ([$lead->name ?? null, $lead->contact_name ?? null] as $term) {
            $term = is_string($term) ? trim($term) : '';
            if (mb_strlen($term) < 3) {
                continue;
            }
            foreach ($this->search->search($organizationId, $term, 'customer', self::LIMIT) as $option) {
                $found[$option->id] ??= $option;
            }
        }

        return array_slice(array_values($found), 0, self::LIMIT);
    }
}
