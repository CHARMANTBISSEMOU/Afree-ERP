<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerStatus;
use Illuminate\Support\Facades\DB;

/** Tâche A5 : réactiver une fiche archivée ; émet *Reactivated pour chaque rôle.
 *
 * Concepts POO / PHP utilisés :
 * - Symétrie avec ArchivePartner : même structure (garde d'idempotence, transaction, événements), ce qui rend le code prévisible.
 */
final class ReactivatePartner
{
    public function __construct(
        private readonly PartnerWriter $writer,
        private readonly PartnerEvents $events,
    ) {}

    public function handle(Partner $partner, Actor $actor): Partner
    {
        if (! $partner->isArchived()) {
            return $partner;
        }

        return DB::transaction(function () use ($partner, $actor): Partner {
            $partner->status = PartnerStatus::Active;
            $partner->archived_at = null;
            $partner->updated_by = $actor->userId;
            $this->writer->save($partner);
            $this->events->emit('reactivated', $partner->roles(), $partner, $actor);

            return $partner;
        });
    }
}
