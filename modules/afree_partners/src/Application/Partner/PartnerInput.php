<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\PartnerKind;
use Afree\Partners\Domain\Partner\PartnerRules;

/** Données saisies d'une fiche, déjà validées par la FormRequest.
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (final readonly class) : transporte les données validées de la couche HTTP vers la couche Application.
 * - Arguments nommés (kind: …, name: …) : lisibles et indépendants de l'ordre des paramètres (PHP 8).
 * - Valeurs par défaut des paramètres (= null) : les champs facultatifs peuvent être omis.
 * - Fonction fléchée (static fn) : petite fonction anonyme qui capture automatiquement $data ; static évite de capturer $this.
 */
final readonly class PartnerInput
{
    public function __construct(
        public PartnerKind $kind,
        public string $name,
        public bool $isCustomer,
        public bool $isSupplier,
        public ?string $tradeName = null,
        public ?string $taxId = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $website = null,
        public ?string $notes = null,
        public array $roleContactEmails = [],
        public ?int $salesRepUserId = null,
        public bool $salesRepProvided = false,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $hasSalesRep = array_key_exists('sales_rep_user_id', $data);
        $rawSalesRep = $data['sales_rep_user_id'] ?? null;
        $salesRepId = $rawSalesRep !== null && $rawSalesRep !== '' ? (int) $rawSalesRep : null;

        return new self(
            kind: PartnerKind::from((string) $data['kind']),
            name: trim((string) $data['name']),
            isCustomer: filter_var($data['is_customer'] ?? false, FILTER_VALIDATE_BOOL),
            isSupplier: filter_var($data['is_supplier'] ?? false, FILTER_VALIDATE_BOOL),
            tradeName: $text('trade_name'),
            taxId: PartnerRules::normalizeTaxId(isset($data['tax_id']) ? (string) $data['tax_id'] : null),
            email: ($email = $text('email')) !== null ? mb_strtolower($email) : null,
            phone: $text('phone'),
            website: $text('website'),
            notes: $text('notes'),
            roleContactEmails: array_map(static fn ($email) => is_string($email) ? mb_strtolower(trim($email)) : null,
                array_intersect_key($data, array_flip(['customer_billing_email', 'supplier_order_email']))),
            salesRepUserId: $salesRepId,
            salesRepProvided: $hasSalesRep,
        );
    }

    /** @return list<string> */
    public function roles(): array
    {
        return PartnerRules::roles($this->isCustomer, $this->isSupplier);
    }
}
