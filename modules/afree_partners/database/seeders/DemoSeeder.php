<?php

declare(strict_types=1);

namespace Afree\Partners\Database\Seeders;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerKind;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Jeu de données fictives de démonstration du module Partenaires (tâche B6, issue #92).
 *
 * Scénario « Papeterie » : 1 école cliente, 2 fournisseurs et 1 tiers mixte,
 * complétés par catégories, conditions de paiement, contacts et adresses lorsque leurs tables existent.
 *
 * Concepts POO / PHP utilisés :
 * - Idempotence : chaque enregistrement est vérifié par son identifiant fiscal ou code avant insertion.
 * - Découplage progressif : vérifie Schema::hasTable() pour fonctionner seul comme avec les migrations B2–B4.
 */
final class DemoSeeder extends Seeder
{
    public function run(?string $organizationId = null, ?int $userId = null): void
    {
        $orgId = $organizationId ?? (string) DB::table('base_organizations')->value('id');
        if ($orgId === '') {
            return;
        }

        $actor = new Actor($orgId, $userId ?? 0, 'demo-seed-partners');
        $categories = $this->seedCategories($orgId, $userId);
        $terms = $this->seedPaymentTerms($orgId, $userId);

        $school = $this->ensurePartner($orgId, [
            'kind' => PartnerKind::Company,
            'name' => 'École Les Acacias',
            'trade_name' => 'Groupe Scolaire Les Acacias',
            'is_customer' => true,
            'is_supplier' => false,
            'tax_id' => 'M012345678901A',
            'email' => 'compta@acacias.test',
            'phone' => '+237 6 99 10 20 30',
            'website' => 'https://acacias.test',
            'notes' => 'Établissement client régulier pour la rentrée scolaire.',
            'category_id' => $categories['Écoles'] ?? null,
            'payment_term_id' => $terms['NET30'] ?? null,
        ], $actor);

        $this->ensurePartner($orgId, [
            'kind' => PartnerKind::Company,
            'name' => 'Grossiste Papier Plus',
            'trade_name' => 'Papier Plus SARL',
            'is_customer' => false,
            'is_supplier' => true,
            'tax_id' => 'M098765432101B',
            'email' => 'commandes@papier-plus.test',
            'phone' => '+237 6 77 11 22 33',
            'website' => null,
            'notes' => 'Fournisseur principal de ramettes A4 et cahiers.',
            'category_id' => $categories['Grossistes'] ?? null,
            'payment_term_id' => $terms['NET60'] ?? null,
        ], $actor);

        $this->ensurePartner($orgId, [
            'kind' => PartnerKind::Company,
            'name' => 'Imprimerie du Littoral',
            'trade_name' => null,
            'is_customer' => false,
            'is_supplier' => true,
            'tax_id' => 'M098765432102C',
            'email' => 'atelier@imprimerie-littoral.test',
            'phone' => '+237 6 55 44 33 22',
            'website' => null,
            'notes' => 'Fournisseur de carnets, registres et enveloppes.',
            'category_id' => $categories['Grossistes'] ?? null,
            'payment_term_id' => $terms['NET30'] ?? null,
        ], $actor);

        $this->ensurePartner($orgId, [
            'kind' => PartnerKind::Company,
            'name' => 'Librairie-Grossiste du Centre',
            'trade_name' => 'Centre Papeterie',
            'is_customer' => true,
            'is_supplier' => true,
            'tax_id' => 'M055566677701D',
            'email' => 'direction@librairie-centre.test',
            'phone' => '+237 6 90 12 34 56',
            'website' => null,
            'notes' => 'Tiers mixte : achète des fournitures et livre des manuels.',
            'category_id' => $categories['Grossistes'] ?? null,
            'payment_term_id' => $terms['COMPTANT'] ?? null,
        ], $actor);

        $this->seedSchoolContacts($orgId, $school->id, $userId);
        $this->seedSchoolAddresses($orgId, $school->id, $userId);
    }

    /** @param array<string, mixed> $data */
    private function ensurePartner(string $organizationId, array $data, Actor $actor): Partner
    {
        $existing = Partner::query()
            ->forOrganization($organizationId)
            ->where('tax_id', $data['tax_id'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $partner = app(CreatePartner::class)->handle(
            new PartnerInput(
                kind: $data['kind'],
                name: $data['name'],
                isCustomer: $data['is_customer'],
                isSupplier: $data['is_supplier'],
                tradeName: $data['trade_name'],
                taxId: $data['tax_id'],
                email: $data['email'],
                phone: $data['phone'],
                website: $data['website'],
                notes: $data['notes'],
            ),
            $actor,
        );

        if ($data['category_id'] !== null || $data['payment_term_id'] !== null) {
            $partner->category_id = $data['category_id'];
            $partner->payment_term_id = $data['payment_term_id'];
            $partner->save();
        }

        return $partner;
    }

    /** @return array<string, string> */
    private function seedCategories(string $organizationId, ?int $userId): array
    {
        if (! Schema::hasTable('partners_categories')) {
            return [];
        }

        $ids = [];
        foreach (['Écoles', 'Grossistes', 'Entreprises'] as $name) {
            $id = DB::table('partners_categories')
                ->where('organization_id', $organizationId)
                ->where('name', $name)
                ->whereNull('deleted_at')
                ->value('id');

            if ($id === null) {
                $id = (string) Str::uuid7();
                DB::table('partners_categories')->insert([
                    'id' => $id,
                    'organization_id' => $organizationId,
                    'name' => $name,
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $ids[$name] = (string) $id;
        }

        return $ids;
    }

    /** @return array<string, string> */
    private function seedPaymentTerms(string $organizationId, ?int $userId): array
    {
        if (! Schema::hasTable('partners_payment_terms')) {
            return [];
        }

        $defaults = [
            ['code' => 'COMPTANT', 'label' => 'Comptant', 'days' => 0],
            ['code' => 'NET30', 'label' => '30 jours net', 'days' => 30],
            ['code' => 'NET60', 'label' => '60 jours net', 'days' => 60],
        ];

        $ids = [];
        foreach ($defaults as $term) {
            $id = DB::table('partners_payment_terms')
                ->where('organization_id', $organizationId)
                ->where('code', $term['code'])
                ->whereNull('deleted_at')
                ->value('id');

            if ($id === null) {
                $id = (string) Str::uuid7();
                DB::table('partners_payment_terms')->insert([
                    'id' => $id,
                    'organization_id' => $organizationId,
                    'code' => $term['code'],
                    'label' => $term['label'],
                    'days' => $term['days'],
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $ids[$term['code']] = (string) $id;
        }

        return $ids;
    }

    private function seedSchoolContacts(string $organizationId, string $partnerId, ?int $userId): void
    {
        if (! Schema::hasTable('partners_contacts')) {
            return;
        }

        if (DB::table('partners_contacts')->where('partner_id', $partnerId)->whereNull('deleted_at')->exists()) {
            return;
        }

        $contacts = [
            ['full_name' => 'Aminata Ndiaye', 'job_title' => 'Directrice', 'email' => 'direction@acacias.test', 'phone' => '+237 6 99 10 20 31', 'is_primary' => true],
            ['full_name' => 'Paul Mbarga', 'job_title' => 'Intendant comptable', 'email' => 'compta@acacias.test', 'phone' => '+237 6 99 10 20 32', 'is_primary' => false],
        ];

        foreach ($contacts as $contact) {
            DB::table('partners_contacts')->insert([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'partner_id' => $partnerId,
                'full_name' => $contact['full_name'],
                'job_title' => $contact['job_title'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'is_primary' => $contact['is_primary'],
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedSchoolAddresses(string $organizationId, string $partnerId, ?int $userId): void
    {
        if (! Schema::hasTable('partners_addresses')) {
            return;
        }

        if (DB::table('partners_addresses')->where('partner_id', $partnerId)->whereNull('deleted_at')->exists()) {
            return;
        }

        $addresses = [
            ['type' => 'billing', 'line1' => '12 rue des Écoles', 'line2' => 'Quartier Bonapriso', 'city' => 'Douala', 'region' => 'Littoral', 'postal_code' => 'BP 1201', 'country' => 'CM', 'is_default' => true],
            ['type' => 'shipping', 'line1' => 'Annexe Akwa, entrée Nord', 'line2' => null, 'city' => 'Douala', 'region' => 'Littoral', 'postal_code' => 'BP 1202', 'country' => 'CM', 'is_default' => true],
        ];

        foreach ($addresses as $address) {
            DB::table('partners_addresses')->insert([
                'id' => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'partner_id' => $partnerId,
                'type' => $address['type'],
                'line1' => $address['line1'],
                'line2' => $address['line2'],
                'city' => $address['city'],
                'region' => $address['region'],
                'postal_code' => $address['postal_code'],
                'country' => $address['country'],
                'is_default' => $address['is_default'],
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
