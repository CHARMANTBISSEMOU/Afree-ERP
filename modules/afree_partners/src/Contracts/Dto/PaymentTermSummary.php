<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/**
 * Résumé d'une condition de paiement destiné aux modules consommateurs.
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (`final readonly`) : transporte les valeurs publiques sans exposer leur stockage.
 * - Types scalaires explicites : `days` est toujours un entier dans le contrat.
 */
final readonly class PaymentTermSummary
{
    public function __construct(
        public string $id,
        public string $code,
        public string $label,
        public int $days,
    ) {}
}
