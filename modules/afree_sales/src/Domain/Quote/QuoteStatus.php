<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use DateTimeImmutable;

enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Sent, self::Accepted, self::Rejected, self::Expired],
            self::Sent => [self::Accepted, self::Rejected, self::Expired],
            self::Accepted, self::Rejected, self::Expired => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** Convertible en commande : accepté seulement (et non périmé, voir isExpired). */
    public function isConvertible(): bool
    {
        return $this === self::Accepted;
    }

    /** Date de validité dépassée (le jour de validité inclus reste valable). */
    public static function isExpired(DateTimeImmutable $validUntil, DateTimeImmutable $now): bool
    {
        return $now->format('Y-m-d') > $validUntil->format('Y-m-d');
    }
}
