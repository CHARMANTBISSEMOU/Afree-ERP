<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Affecte ou retire le responsable commercial d'une fiche partenaire (tâche B5).
 */
final class AssignSalesRep
{
    public function __construct(private readonly UserDirectoryGateway $directory) {}

    public function handle(Partner $partner, ?int $salesRepUserId, Actor $actor): Partner
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        if ($salesRepUserId !== null) {
            if (! $this->directory->isAvailable()) {
                return $partner;
            }

            if (! $this->directory->existsInOrganization($actor->organizationId, $salesRepUserId)) {
                throw new DomainException('partners.invalid_sales_rep');
            }
        }

        return DB::transaction(function () use ($partner, $salesRepUserId, $actor): Partner {
            $partner->sales_rep_user_id = $salesRepUserId;
            $partner->updated_by = $actor->userId;
            $partner->save();

            return $partner;
        });
    }
}
