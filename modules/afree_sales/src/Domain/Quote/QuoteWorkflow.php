<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use DateTimeImmutable;

/**
 * Règles d'acceptation et de refus d'un devis, sans accès base ni contrat externe.
 * Retourne le nouveau statut ; la persistance et l'événement QuoteAccepted
 * restent à la charge du service applicatif.
 */
final class QuoteWorkflow
{
    public function accept(QuoteStatus $current, DateTimeImmutable $validUntil, DateTimeImmutable $now): QuoteStatus
    {
        $this->assertNotExpired($current, $validUntil, $now);

        return $this->move($current, QuoteStatus::Accepted);
    }

    public function reject(QuoteStatus $current, DateTimeImmutable $validUntil, DateTimeImmutable $now): QuoteStatus
    {
        $this->assertNotExpired($current, $validUntil, $now);

        return $this->move($current, QuoteStatus::Rejected);
    }

    /** Statut à enregistrer lors d'une lecture : bascule en expiré si la date est dépassée. */
    public function refresh(QuoteStatus $current, DateTimeImmutable $validUntil, DateTimeImmutable $now): QuoteStatus
    {
        if (in_array($current, [QuoteStatus::Draft, QuoteStatus::Sent], true)
            && QuoteStatus::isExpired($validUntil, $now)) {
            return QuoteStatus::Expired;
        }

        return $current;
    }

    private function assertNotExpired(QuoteStatus $current, DateTimeImmutable $validUntil, DateTimeImmutable $now): void
    {
        if ($current === QuoteStatus::Expired
            || ($current->canTransitionTo(QuoteStatus::Accepted) && QuoteStatus::isExpired($validUntil, $now))) {
            throw QuoteTransitionException::expired();
        }
    }

    private function move(QuoteStatus $from, QuoteStatus $to): QuoteStatus
    {
        if (! $from->canTransitionTo($to)) {
            throw QuoteTransitionException::notAllowed($from, $to);
        }

        return $to;
    }
}
