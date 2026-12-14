<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

use DateTimeImmutable;
use InvalidArgumentException;

/** Règle « facture en retard » : solde positif et échéance dépassée (après le délai de grâce éventuel). */
final class OverdueInvoiceRule
{
    public const CODE = 'overdue_invoice';

    public function evaluate(
        string $organizationId,
        string $invoiceId,
        string $invoiceNumber,
        DateTimeImmutable $dueOn,
        string $balance,
        DateTimeImmutable $today,
        int $graceDays = 0,
    ): ?AlertCandidate {
        if (! is_numeric($balance)) {
            throw new InvalidArgumentException('Le solde doit être un nombre.');
        }
        if ($graceDays < 0) {
            throw new InvalidArgumentException('Le délai de grâce ne peut pas être négatif.');
        }

        if (bccomp($balance, '0', 2) <= 0) {
            return null;
        }

        $limit = $dueOn->setTime(0, 0)->modify('+'.$graceDays.' days');
        if ($today->setTime(0, 0) <= $limit) {
            return null;
        }

        return new AlertCandidate(
            self::CODE,
            $organizationId,
            $invoiceId,
            sprintf('Facture en retard : %s (échéance %s, solde %s)', $invoiceNumber, $dueOn->format('Y-m-d'), $balance),
        );
    }
}
