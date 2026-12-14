<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Address;

use Afree\Partners\Domain\Address\AddressType;

/**
 * Données validées d'une adresse de facturation ou de livraison (tâche B3).
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (final readonly class) : garantit la normalisation du code pays ISO 2 lettres en majuscules.
 */
final readonly class AddressInput
{
    public function __construct(
        public AddressType $type,
        public string $line1,
        public string $city,
        public string $country,
        public ?string $line2 = null,
        public ?string $region = null,
        public ?string $postalCode = null,
        public bool $isDefault = false,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== ''
            ? trim((string) $data[$key])
            : null;

        return new self(
            type: AddressType::from((string) $data['type']),
            line1: trim((string) $data['line1']),
            city: trim((string) $data['city']),
            country: strtoupper(trim((string) $data['country'])),
            line2: $text('line2'),
            region: $text('region'),
            postalCode: $text('postal_code'),
            isDefault: filter_var($data['is_default'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }
}
