<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerStatus;
use Illuminate\Support\Facades\DB;

/**
 * Tâche A5 : archiver une fiche (jamais de suppression). Une fiche mixte émet
 * CustomerArchived et SupplierArchived. Archiver une fiche déjà archivée ne fait rien.
 *
 * Concepts POO / PHP utilisés :
 * - Idempotence : appeler deux fois la méthode a le même effet qu'une fois (pas de second événement).
 * - Archivage logique : on change un état au lieu de supprimer la ligne ; l'historique et les documents liés restent cohérents.
 */
final class ArchivePartner
{
    public function __construct(
        private readonly PartnerWriter $writer,
        private readonly PartnerEvents $events,
    ) {}

    public function handle(Partner $partner, Actor $actor): Partner
    {
        if ($partner->isArchived()) {
            return $partner;
        }

        return DB::transaction(function () use ($partner, $actor): Partner {
            $partner->status = PartnerStatus::Archived;
            $partner->archived_at = now()->toImmutable();
            $partner->updated_by = $actor->userId;
            $this->writer->save($partner);
            $this->events->emit('archived', $partner->roles(), $partner, $actor);

            return $partner;
        });
    }
}
