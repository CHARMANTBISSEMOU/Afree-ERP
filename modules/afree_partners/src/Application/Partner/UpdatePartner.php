<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRules;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Tâche A4 : modifier une fiche. La référence ne change jamais, même si les rôles changent.
 * Rôle ajouté : *Created ; rôle retiré : *Archived ; rôle conservé : *Updated.
 *
 * Concepts POO / PHP utilisés :
 * - Opérations ensemblistes sur tableaux (array_diff, array_intersect) : calculent les rôles ajoutés, retirés ou conservés.
 * - Suivi des modifications Eloquent (getDirty(), getOriginal()) : le modèle sait quelles colonnes ont changé depuis la lecture.
 */
final class UpdatePartner
{
    public function __construct(
        private readonly PartnerWriter $writer,
        private readonly PartnerEvents $events,
    ) {}

    public function handle(Partner $partner, PartnerInput $input, Actor $actor): Partner
    {
        if ($partner->isArchived()) {
            throw PartnerRuleViolation::archived();
        }
        PartnerRules::assertHasRole($input->isCustomer, $input->isSupplier);

        return DB::transaction(function () use ($partner, $input, $actor): Partner {
            $before = $partner->roles();
            $this->writer->fill($partner, $input, $actor);
            $after = $partner->roles();
            // Rien n'a changé : on n'enregistre pas et on n'émet aucun événement.
            if (array_diff(array_keys($partner->getDirty()), ['updated_by']) === []) {
                $partner->updated_by = $partner->getOriginal('updated_by');

                return $partner;
            }
            $this->writer->save($partner);
            $this->events->emit('created', array_values(array_diff($after, $before)), $partner, $actor);
            $this->events->emit('updated', array_values(array_intersect($after, $before)), $partner, $actor);
            $this->events->emit('archived', array_values(array_diff($before, $after)), $partner, $actor);

            return $partner;
        });
    }
}
