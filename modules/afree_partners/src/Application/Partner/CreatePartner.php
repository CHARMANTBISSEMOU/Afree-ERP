<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRules;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Afree\Partners\Domain\Partner\PartnerStatus;
use Afree\Partners\Infrastructure\Partner\ReferenceGenerator;
use Illuminate\Support\Facades\DB;

/** Tâche A3 : créer un client, un fournisseur ou une fiche mixte.
 *
 * Concepts POO / PHP utilisés :
 * - Cas d'usage (couche Application) : orchestre domaine (règles), infrastructure (référence, écriture) et événements, sans rien savoir de HTTP.
 * - Composition plutôt qu'héritage : la classe reçoit ses collaborateurs (ReferenceGenerator, PartnerWriter, PartnerEvents) et leur délègue le travail.
 * - Closure avec use (...) : la fonction passée à DB::transaction capture $input et $actor de la méthode englobante.
 * - Tag @throws : documente les exceptions que l'appelant doit prévoir.
 */
final class CreatePartner
{
    public function __construct(
        private readonly ReferenceGenerator $references,
        private readonly PartnerWriter $writer,
        private readonly PartnerEvents $events,
    ) {}

    /**
     * @throws DuplicatePartner identifiant fiscal déjà utilisé
     * @throws PartnerRuleViolation aucun rôle coché
     */
    public function handle(PartnerInput $input, Actor $actor): Partner
    {
        PartnerRules::assertHasRole($input->isCustomer, $input->isSupplier);

        return DB::transaction(function () use ($input, $actor): Partner {
            $partner = new Partner;
            $this->writer->fill($partner, $input, $actor);
            $partner->organization_id = $actor->organizationId;
            $partner->status = PartnerStatus::Active;
            $partner->created_by = $actor->userId;
            $partner->reference = $this->references->next(
                $actor->organizationId,
                PartnerRules::referencePrefix($input->isCustomer, $input->isSupplier),
                (int) now()->year,
            );
            $this->writer->save($partner);
            $this->events->emit('created', $partner->roles(), $partner, $actor);

            return $partner;
        });
    }
}
