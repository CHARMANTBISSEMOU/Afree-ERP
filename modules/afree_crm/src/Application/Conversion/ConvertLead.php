<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

use Afree\Crm\Contracts\Events\LeadConverted;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Convertit un prospect accepté (statut « qualified ») en client, uniquement par le contrat public de Partenaires.
 *
 * - Un prospect déjà converti renvoie son client : aucun nouvel appel à Partenaires.
 * - La création utilise un requestId stable (crm:prospect:<id>:conversion) : un double clic ou un
 *   réessai retrouve la même fiche, Partenaires ne crée jamais un deuxième client pour ce prospect.
 * - La ligne du prospect est verrouillée le temps de la transaction : deux conversions simultanées
 *   ne peuvent pas rattacher deux clients différents.
 * - Rien n'est supprimé dans le CRM : la fiche, son besoin et son historique restent consultables.
 * - LeadConverted part après la validation de la transaction (ShouldDispatchAfterCommit).
 *
 * Les droits (crm.lead.convert) sont vérifiés par l'appelant, comme le demande le contrat de Partenaires.
 */
final class ConvertLead
{
    public function __construct(
        private readonly CustomerCommand $customers,
        private readonly CustomerQuery $customerQuery,
    ) {}

    public static function requestId(string $leadId): string
    {
        return 'crm:prospect:'.$leadId.':conversion';
    }

    public function handle(string $organizationId, string $leadId, int $actorUserId, ConversionDecision $decision): ConversionResult
    {
        return DB::transaction(function () use ($organizationId, $leadId, $actorUserId, $decision): ConversionResult {
            $lead = DB::table('crm_leads')
                ->where('organization_id', $organizationId)
                ->where('id', $leadId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lead->converted_partner_id !== null) {
                return ConversionResult::alreadyConverted((string) $lead->converted_partner_id);
            }
            // Seul un prospect accepté (« qualifié ») devient client.
            if ($lead->status !== 'qualified') {
                return ConversionResult::failed(ConversionOutcome::NotConvertible);
            }

            $correlationId = (string) Str::uuid7();
            try {
                $customer = $decision->mode === ConversionMode::UseExisting
                    ? $this->customerQuery->requireActive($organizationId, (string) $decision->partnerId)
                    : $this->customers->create($organizationId, $this->newCustomer($lead, $actorUserId, $decision, $correlationId));
            } catch (PartnerArchived $e) {
                return ConversionResult::archived($e->partnerId);
            } catch (DuplicatePartner $e) {
                return ConversionResult::duplicateTaxId($e->existingId);
            } catch (PartnerNotFound) {
                return ConversionResult::failed(ConversionOutcome::CustomerNotFound);
            } catch (InvalidArgumentException) {
                return ConversionResult::failed(ConversionOutcome::InvalidData);
            }

            $this->link($organizationId, $leadId, $customer, $actorUserId);
            $reused = $decision->mode === ConversionMode::UseExisting;
            event(new LeadConverted($organizationId, $leadId, $customer->id, $reused, $actorUserId, $correlationId));

            return ConversionResult::converted($customer->id, $customer->reference, $customer->name, $reused);
        });
    }

    private function newCustomer(object $lead, int $actorUserId, ConversionDecision $decision, string $correlationId): NewCustomerData
    {
        return new NewCustomerData(
            name: (string) $lead->name,
            actorUserId: $actorUserId,
            requestId: self::requestId((string) $lead->id),
            kind: $decision->kind,
            taxId: $decision->taxId,
            email: $lead->email,
            phone: $lead->phone,
            correlationId: $correlationId,
        );
    }

    private function link(string $organizationId, string $leadId, CustomerSummary $customer, int $actorUserId): void
    {
        $now = now();
        DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->where('id', $leadId)
            ->update([
                'converted_partner_id' => $customer->id,
                'status' => 'converted',
                'converted_at' => $now,
                'converted_by' => $actorUserId,
                'updated_by' => $actorUserId,
                'updated_at' => $now,
            ]);
    }
}
