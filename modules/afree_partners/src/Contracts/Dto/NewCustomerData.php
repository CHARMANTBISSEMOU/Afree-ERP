<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

use InvalidArgumentException;

/**
 * Ce qu'un autre module fournit pour créer un client. kind : 'company' ou 'individual'.
 *
 * requestId identifie la demande : l'appelant le choisit et renvoie la même valeur à chaque nouvel essai.
 * Exemple pour le CRM : « crm:prospect:42:conversion ».
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (`final readonly`) : une seule valeur validée circule entre le CRM et le contrat public.
 * - Encapsulation : le constructeur valide les données et lève `InvalidArgumentException` si elles sont incohérentes.
 * - Types explicites et valeurs par défaut : rendent visibles les champs obligatoires et facultatifs du contrat.
 */
final readonly class NewCustomerData
{
    public function __construct(
        public string $name,
        public int $actorUserId,
        public string $requestId,
        public string $kind = 'company',
        public ?string $taxId = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $correlationId = null,
    ) {
        // Vérifié ici : le faux et la vraie commande refusent les mêmes données.
        $valid = trim($name) !== '' && mb_strlen(trim($name)) <= 190
            && trim($requestId) !== '' && mb_strlen($requestId) <= 100
            && in_array($kind, ['company', 'individual'], true)
            && mb_strlen(trim((string) $taxId)) <= 50
            && mb_strlen(trim((string) $phone)) <= 40
            && (trim((string) $email) === '' || (mb_strlen(trim($email)) <= 190 && filter_var(trim($email), FILTER_VALIDATE_EMAIL)));
        if (! $valid) {
            throw new InvalidArgumentException('partners.invalid_customer_data');
        }
    }
}
