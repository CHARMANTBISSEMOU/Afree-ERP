<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Commands;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Application\Partner\UpdatePartner;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Domain\Partner\DuplicatePartner as DomainDuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Infrastructure\Queries\SummaryMapper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tâche E3 : création d'un client demandée par un autre module (CRM).
 *
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface (implements CustomerCommand) : l'autre module ne connaît que le contrat.
 * - Réutilisation : CreatePartner et UpdatePartner gardent la même numérotation, unicité et les mêmes événements.
 * - Traduction d'exception : l'exception du domaine devient celle du contrat, avec l'identifiant de la fiche existante.
 * - Idempotence : la demande est réservée par insertOrIgnore ; un rejeu retrouve la fiche au lieu d'en créer une.
 * - Transaction imbriquée : dans la transaction de l'appelant, Laravel pose un point de sauvegarde.
 */
final class CreateCustomer implements CustomerCommand
{
    public function __construct(
        private readonly CreatePartner $createPartner,
        private readonly UpdatePartner $updatePartner,
    ) {}

    public function create(string $organizationId, NewCustomerData $data): CustomerSummary
    {
        $actor = new Actor($organizationId, $data->actorUserId, $data->correlationId ?? (string) Str::uuid7());
        $input = PartnerInput::fromArray([
            'kind' => $data->kind,
            'name' => $data->name,
            'is_customer' => true,
            'tax_id' => $data->taxId,
            'email' => $data->email,
            'phone' => $data->phone,
        ]);

        return DB::transaction(function () use ($input, $actor, $data): CustomerSummary {
            $request = DB::table('partners_customer_requests')
                ->where(['organization_id' => $actor->organizationId, 'request_id' => $data->requestId]);

            // Sur PostgreSQL, un second appel simultané attend ici la fin du premier.
            $isNew = DB::table('partners_customer_requests')->insertOrIgnore([
                'organization_id' => $actor->organizationId,
                'request_id' => $data->requestId,
                'created_at' => now(),
            ]) === 1;

            if (! $isNew) {
                return $this->replay((string) $request->value('partner_id'), $actor);
            }

            try {
                $partner = $this->createPartner->handle($input, $actor);
            } catch (DomainDuplicatePartner $e) {
                $partner = $this->addCustomerRole($e->taxId, $actor);
            }

            $request->update(['partner_id' => $partner->id]);

            return SummaryMapper::customer($partner);
        });
    }

    /** Demande déjà traitée : on renvoie la fiche dans son état actuel, sans rien écrire. */
    private function replay(string $partnerId, Actor $actor): CustomerSummary
    {
        $partner = Partner::query()->forOrganization($actor->organizationId)
            ->where('is_customer', true)->find($partnerId) ?? throw new PartnerNotFound($partnerId);

        if ($partner->isArchived()) {
            throw new PartnerArchived($partner->id);
        }

        return SummaryMapper::customer($partner);
    }

    /** Le NIU existe déjà : on ajoute le rôle client à un fournisseur actif, sinon on refuse. */
    private function addCustomerRole(string $taxId, Actor $actor): Partner
    {
        $partner = Partner::query()->forOrganization($actor->organizationId)
            ->where('tax_id', $taxId)->lockForUpdate()->firstOrFail();

        if ($partner->isArchived()) {
            throw new PartnerArchived($partner->id);
        }
        if ($partner->is_customer) {
            throw new DuplicatePartner($taxId, $partner->id);
        }

        // La fiche garde ses données : seul le rôle client change.
        return $this->updatePartner->handle($partner, new PartnerInput(
            kind: $partner->kind,
            name: $partner->name,
            isCustomer: true,
            isSupplier: $partner->is_supplier,
            tradeName: $partner->trade_name,
            taxId: $partner->tax_id,
            email: $partner->email,
            phone: $partner->phone,
            website: $partner->website,
            notes: $partner->notes,
        ), $actor);
    }
}
