<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Dto;

/**
 * Vue publique d'une opportunité, pour les autres modules (ventes, tableaux de bord).
 * Aucune coordonnée du prospect : seulement son identifiant et, s'il est converti, celui du client Partenaires.
 */
final readonly class OpportunitySummary
{
    public function __construct(
        public string $id,
        public string $leadId,
        public ?string $customerId,
        public string $title,
        public string $stage,
        public ?OpportunityResult $result,
        public ?int $ownerUserId,
        public ?string $nextActionOn,
        public ?string $closedAt,
    ) {}

    public function isOpen(): bool
    {
        return $this->result === null;
    }
}
