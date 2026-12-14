<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Contact;

/**
 * Données validées pour créer ou modifier un contact (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (final readonly class) : sépare la validation HTTP de la logique métier.
 * - Normalisation à la construction : nettoie les espaces et passe l'adresse e-mail en minuscules.
 */
final readonly class ContactInput
{
    public function __construct(
        public string $fullName,
        public ?string $jobTitle = null,
        public ?string $email = null,
        public ?string $phone = null,
        public bool $isPrimary = false,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== ''
            ? trim((string) $data[$key])
            : null;

        $email = $text('email');

        return new self(
            fullName: trim((string) $data['full_name']),
            jobTitle: $text('job_title'),
            email: $email !== null ? mb_strtolower($email) : null,
            phone: $text('phone'),
            isPrimary: filter_var($data['is_primary'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }
}
