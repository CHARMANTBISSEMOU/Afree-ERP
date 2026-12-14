<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Address;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Retire une adresse par suppression logique dans une transaction (tâche B3).
 */
final class RemoveAddress
{
    public function handle(Partner $partner, Address $address, Actor $actor): void
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }

        DB::transaction(function () use ($address, $actor): void {
            $address->is_default = false;
            $address->updated_by = $actor->userId;
            $address->save();
            $address->delete();
        });
    }
}
