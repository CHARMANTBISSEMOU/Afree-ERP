<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

use Afree\Partners\Domain\Referential\PaymentTerm;
use Illuminate\Support\Facades\DB;

/**
 * Initialise les conditions de paiement par défaut d'une organisation (comptant, 30 j, 60 j)
 * de manière idempotente (tâche B4).
 *
 * Concepts POO / PHP utilisés :
 * - Idempotence : exécuter plusieurs fois ne crée jamais de doublon.
 * - Constante de classe DEFAULTS : centralise les valeurs métier standard sans valeur magique dispersée.
 */
final class EnsureDefaultPaymentTerms
{
    /** @var list<array{code: string, label: string, days: int}> */
    public const DEFAULTS = [
        ['code' => 'COMPTANT', 'label' => 'Comptant', 'days' => 0],
        ['code' => 'NET30', 'label' => '30 jours net', 'days' => 30],
        ['code' => 'NET60', 'label' => '60 jours net', 'days' => 60],
    ];

    public function handle(string $organizationId, ?int $userId = null): void
    {
        DB::transaction(function () use ($organizationId, $userId): void {
            foreach (self::DEFAULTS as $item) {
                $exists = PaymentTerm::query()
                    ->forOrganization($organizationId)
                    ->where('code', $item['code'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $term = new PaymentTerm;
                $term->organization_id = $organizationId;
                $term->code = $item['code'];
                $term->label = $item['label'];
                $term->days = $item['days'];
                $term->is_active = true;
                $term->created_by = $userId;
                $term->updated_by = $userId;
                $term->save();
            }
        });
    }
}
