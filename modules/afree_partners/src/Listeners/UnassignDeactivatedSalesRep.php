<?php

declare(strict_types=1);

namespace Afree\Partners\Listeners;

use Afree\Base\Contracts\Events\UserDeactivated;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Support\Facades\DB;

/** Retire les affectations seulement dans l'organisation indiquée par le socle. */
final class UnassignDeactivatedSalesRep
{
    public function handle(UserDeactivated $event): int
    {
        return $this->unassign($event->organizationId, $event->userId);
    }

    public function unassign(string $organizationId, int $userId): int
    {
        return DB::transaction(static fn (): int => Partner::query()
            ->forOrganization($organizationId)
            ->where('sales_rep_user_id', $userId)
            ->update(['sales_rep_user_id' => null]));
    }
}
