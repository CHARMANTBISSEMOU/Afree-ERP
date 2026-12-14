<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PaymentTermQuery;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Address\AddressType;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Afree\Partners\PartnersServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts POO / PHP utilisés :
 * - Fabriques Eloquent : créent des données fictives.
 * - forceFill : remplit des champs protégés, réservé ici aux tests.
 */
final class RealReadDetailsContractTest extends TestCase
{
    use ReadDetailsScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(PartnersServiceProvider::class);
        $this->artisan('migrate');
    }

    public function test_default_address_wins_and_removed_address_disappears(): void
    {
        $org = (string) Str::uuid();
        $id = $this->addPartner($org, null, null, null);
        $this->addAddress($org, $id, AddressType::Billing, $this->address('Ancienne'), false);
        $default = $this->addAddress($org, $id, AddressType::Billing, $this->address('Par défaut'), true);

        $this->assertSame('Par défaut', $this->customers()->findById($org, $id)?->billingAddress?->line1);
        $default->delete();
        $this->assertSame('Ancienne', $this->customers()->findById($org, $id)?->billingAddress?->line1);
    }

    private function customers(): CustomerQuery
    {
        return $this->app->make(CustomerQuery::class);
    }

    private function suppliers(): SupplierQuery
    {
        return $this->app->make(SupplierQuery::class);
    }

    private function terms(): PaymentTermQuery
    {
        return $this->app->make(PaymentTermQuery::class);
    }

    private function addTerm(string $org, string $code, int $days, bool $active = true): string
    {
        $term = (new PaymentTerm)->forceFill(['organization_id' => $org, 'code' => $code, 'label' => $code, 'days' => $days, 'is_active' => $active]);
        $term->save();

        return $term->id;
    }

    private function addPartner(string $org, ?string $termId, ?AddressSummary $billing, ?AddressSummary $shipping): string
    {
        $partner = Partner::factory()->create(['organization_id' => $org, 'is_customer' => true, 'is_supplier' => true]);
        $partner->forceFill(['payment_term_id' => $termId])->save();
        foreach ([[AddressType::Billing, $billing], [AddressType::Shipping, $shipping]] as [$type, $address]) {
            if ($address !== null) {
                $this->addAddress($org, $partner->id, $type, $address, true);
            }
        }

        return $partner->id;
    }

    private function addAddress(string $org, string $partnerId, AddressType $type, AddressSummary $a, bool $default): Address
    {
        $address = (new Address)->forceFill([
            'organization_id' => $org, 'partner_id' => $partnerId, 'type' => $type, 'is_default' => $default,
            'line1' => $a->line1, 'city' => $a->city, 'country' => $a->country,
        ]);
        $address->save();

        return $address;
    }
}
