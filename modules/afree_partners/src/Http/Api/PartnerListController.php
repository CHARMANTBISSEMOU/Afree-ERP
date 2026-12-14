<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Api;

use Afree\Partners\Application\Listing\PartnerListing;
use Afree\Partners\Http\Listing\PartnerListRequest;
use Afree\Partners\Http\Partner\PartnerResource;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Point d'entrée HTTP invocable pour les listes JSON de clients et fournisseurs.
 *
 * Concepts POO / PHP utilisés :
 * - Contrôleur mince : délègue le filtrage à `PartnerListing` et le contrôle d'accès à `PartnersGate`.
 * - Injection de dépendances par constructeur : Laravel fournit les collaborateurs nécessaires.
 * - Méthode magique de contrôleur invocable (`__invoke`) : une action correspond à cette classe.
 */
final class PartnerListController
{
    public function __construct(private readonly PartnersGate $gate, private readonly PartnerListing $listing) {}

    public function __invoke(PartnerListRequest $request, string $role): AnonymousResourceCollection
    {
        abort_unless(in_array($role, PartnersGate::ROLES, true), 404);
        abort_unless($this->gate->allows((int) $request->user()->id, (string) $request->attributes->get('organization_id'), PartnersGate::code($role, 'read')), 403);

        return PartnerResource::collection($this->listing->paginate(
            (string) $request->attributes->get('organization_id'), $role, $request->filters(),
        ));
    }
}
