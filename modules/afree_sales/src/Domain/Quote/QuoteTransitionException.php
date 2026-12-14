<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use DomainException;

final class QuoteTransitionException extends DomainException
{
    public static function notAllowed(QuoteStatus $from, QuoteStatus $to): self
    {
        return new self(sprintf('Transition de devis interdite : %s vers %s.', $from->value, $to->value));
    }

    public static function notEditable(QuoteStatus $status): self
    {
        return new self(sprintf('Un devis au statut %s ne peut plus être modifié.', $status->value));
    }

    public static function expired(): self
    {
        return new self('Ce devis a dépassé sa date de validité.');
    }
}
