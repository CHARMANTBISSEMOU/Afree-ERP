<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Dto\PaymentTermSummary;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Domain\Partner\PartnerRules;
use Illuminate\Support\Str;

/**
 * Remplace la base de données dans les tests des autres modules.
 * On crée un seul magasin, on le remplit, puis on le donne aux faux services :
 *
 *     $store = new InMemoryPartnerStore;
 *     $id = $store->addPartner($organisation, 'Ets Mbarga');
 *     $clients = new InMemoryCustomerQuery($store);
 *
 * Concepts POO / PHP utilisés :
 * - Faux objet (fake) : une vraie implémentation simplifiée, sans base de données.
 * - État partagé : les services reçoivent le même magasin et voient donc les mêmes fiches.
 */
final class InMemoryPartnerStore
{
    /** @var array<string, InMemoryPartner> */
    private array $partners = [];

    /** @var array<string, array{organizationId: string, active: bool, summary: PaymentTermSummary}> */
    private array $paymentTerms = [];

    /** @var array<string, int> dernier numéro de référence par organisation, préfixe et année */
    private array $sequences = [];

    /** @var array<string, array<string, string>> fiche obtenue, par organisation puis identifiant de demande */
    private array $requests = [];

    /**
     * Ajoute une fiche active et renvoie son identifiant.
     *
     * @throws DuplicatePartner NIU déjà utilisé dans l'organisation
     */
    public function addPartner(
        string $organizationId,
        string $name,
        bool $isCustomer = true,
        bool $isSupplier = false,
        ?string $taxId = null,
        ?string $email = null,
        ?string $phone = null,
        ?string $paymentTermId = null,
        ?AddressSummary $billingAddress = null,
        ?AddressSummary $shippingAddress = null,
        ?string $tradeName = null,
    ): string {
        PartnerRules::assertHasRole($isCustomer, $isSupplier);
        $taxId = PartnerRules::normalizeTaxId($taxId);
        $existing = $this->findByTaxId($organizationId, $taxId);
        if ($existing !== null) {
            throw new DuplicatePartner((string) $taxId, $existing->id);
        }

        $prefix = $isCustomer ? 'CLI' : 'FRN';
        $year = (int) now()->year;
        $key = $organizationId.'/'.$prefix.'/'.$year;
        $this->sequences[$key] = ($this->sequences[$key] ?? 0) + 1;

        $id = (string) Str::uuid7();
        $this->partners[$id] = new InMemoryPartner(
            $id,
            $organizationId,
            PartnerRules::formatReference($prefix, $year, $this->sequences[$key]),
            $name,
            $isCustomer,
            $isSupplier,
            $taxId,
            $email,
            $phone,
            $paymentTermId,
            $billingAddress,
            $shippingAddress,
            $tradeName,
        );

        return $id;
    }

    public function partnerIdForRequest(string $organizationId, string $requestId): ?string
    {
        return $this->requests[$organizationId][$requestId] ?? null;
    }

    public function rememberRequest(string $organizationId, string $requestId, string $partnerId): void
    {
        $this->requests[$organizationId][$requestId] = $partnerId;
    }

    /** @throws PartnerNotFound */
    public function archive(string $organizationId, string $id): void
    {
        $partner = $this->find($organizationId, $id) ?? throw new PartnerNotFound($id);
        $partner->status = PartnerStatus::Archived;
    }

    /** Une fiche d'une autre organisation est introuvable. */
    public function find(string $organizationId, string $id): ?InMemoryPartner
    {
        $partner = $this->partners[$id] ?? null;

        return $partner?->organizationId === $organizationId ? $partner : null;
    }

    /** $taxId doit déjà être normalisé. */
    public function findByTaxId(string $organizationId, ?string $taxId): ?InMemoryPartner
    {
        if ($taxId === null) {
            return null;
        }
        foreach ($this->all($organizationId) as $partner) {
            if ($partner->taxId === $taxId) {
                return $partner;
            }
        }

        return null;
    }

    /** @return list<InMemoryPartner> */
    public function all(string $organizationId): array
    {
        return array_values(array_filter(
            $this->partners,
            static fn (InMemoryPartner $p): bool => $p->organizationId === $organizationId,
        ));
    }

    public function addPaymentTerm(string $organizationId, string $code, string $label, int $days, bool $active = true): string
    {
        $id = (string) Str::uuid7();
        $this->paymentTerms[$id] = [
            'organizationId' => $organizationId,
            'active' => $active,
            'summary' => new PaymentTermSummary($id, $code, $label, $days),
        ];

        return $id;
    }

    public function findPaymentTerm(string $organizationId, string $id): ?PaymentTermSummary
    {
        $term = $this->paymentTerms[$id] ?? null;

        return ($term['organizationId'] ?? null) === $organizationId ? $term['summary'] : null;
    }

    /** @return list<PaymentTermSummary> */
    public function activePaymentTerms(string $organizationId): array
    {
        $terms = array_filter(
            $this->paymentTerms,
            static fn (array $t): bool => $t['organizationId'] === $organizationId && $t['active'],
        );

        $summaries = array_values(array_column($terms, 'summary'));
        usort($summaries, static fn (PaymentTermSummary $a, PaymentTermSummary $b): int => [$a->days, $a->code] <=> [$b->days, $b->code]);

        return $summaries;
    }
}
