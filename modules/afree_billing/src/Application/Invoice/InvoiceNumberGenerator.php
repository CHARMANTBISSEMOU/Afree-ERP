<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

use Afree\Billing\Contracts\Exceptions\BillingException;
use Illuminate\Support\Facades\DB;

/**
 * Attribue le numéro définitif d'une facture : FAC-AAAA-NNNN, par entreprise et par année.
 *
 * Doit être appelé DANS la transaction d'émission : la ligne du compteur est verrouillée,
 * donc deux émissions simultanées ne reçoivent jamais le même numéro, et si l'émission
 * échoue (rollback) le compteur revient en arrière — aucun numéro perdu ni dupliqué.
 */
final class InvoiceNumberGenerator
{
    public function next(string $organizationId, ?int $year = null): string
    {
        if (DB::transactionLevel() === 0) {
            throw BillingException::invalid('La numérotation doit être appelée dans une transaction.');
        }

        $year ??= (int) now()->format('Y');
        $now = now();

        DB::table('billing_invoice_sequences')->insertOrIgnore([
            'organization_id' => $organizationId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $row = DB::table('billing_invoice_sequences')
            ->where('organization_id', $organizationId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        $next = (int) $row->last_number + 1;

        DB::table('billing_invoice_sequences')
            ->where('organization_id', $organizationId)
            ->where('year', $year)
            ->update(['last_number' => $next, 'updated_at' => $now]);

        return sprintf('FAC-%d-%04d', $year, $next);
    }
}
