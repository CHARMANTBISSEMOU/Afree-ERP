<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PaymentTermQuery;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Illuminate\Support\Str;

/**
 * Tâche E4 : adresses et conditions de paiement, jouées sur les faux et sur la vraie implémentation.
 *
 * Concepts POO / PHP utilisés :
 * - Trait : les tests sont écrits une fois et inclus dans deux classes de test.
 * - Méthodes abstraites : chaque classe prépare les données à sa façon.
 */
trait ReadDetailsScenarios
{
    abstract private function customers(): CustomerQuery;

    abstract private function suppliers(): SupplierQuery;

    abstract private function terms(): PaymentTermQuery;

    abstract private function addTerm(string $org, string $code, int $days, bool $active = true): string;

    /** Crée une fiche cliente et fournisseur avec ses adresses et sa condition. */
    abstract private function addPartner(string $org, ?string $termId, ?AddressSummary $billing, ?AddressSummary $shipping): string;

    private function address(string $line1): AddressSummary
    {
        return new AddressSummary($line1, null, 'Douala', null, null, 'CM');
    }

    public function test_summaries_carry_addresses_and_payment_term(): void
    {
        $org = (string) Str::uuid();
        $term = $this->addTerm($org, 'J30', 30);
        $id = $this->addPartner($org, $term, $this->address('Akwa'), $this->address('Bonaberi'));

        foreach ([$this->customers()->findById($org, $id), $this->suppliers()->findById($org, $id)] as $summary) {
            $this->assertSame($term, $summary->paymentTermId);
            $this->assertSame(30, $summary->paymentTermDays);
            $this->assertEquals($this->address('Akwa'), $summary->billingAddress);
            $this->assertEquals($this->address('Bonaberi'), $summary->shippingAddress);
        }
    }

    public function test_summaries_stay_empty_without_details(): void
    {
        $org = (string) Str::uuid();
        $summary = $this->customers()->requireActive($org, $this->addPartner($org, null, null, null));

        $this->assertNull($summary->paymentTermId);
        $this->assertNull($summary->paymentTermDays);
        $this->assertNull($summary->billingAddress);
        $this->assertNull($summary->shippingAddress);
    }

    public function test_payment_terms_are_listed_by_delay_for_one_organization(): void
    {
        $org = (string) Str::uuid();
        $late = $this->addTerm($org, 'J60', 60);
        $now = $this->addTerm($org, 'CPT', 0);
        $old = $this->addTerm($org, 'OLD', 15, false);

        $this->assertSame([$now, $late], array_column($this->terms()->listActive($org), 'id'));
        $this->assertSame(15, $this->terms()->findById($org, $old)?->days);
        $this->assertNull($this->terms()->findById((string) Str::uuid(), $late));
        $this->assertNull($this->terms()->findById($org, 'inconnu'));
    }
}
