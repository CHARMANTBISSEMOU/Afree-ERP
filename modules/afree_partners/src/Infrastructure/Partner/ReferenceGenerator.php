<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Partner;

use Afree\Partners\Domain\Partner\PartnerRules;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Attribue la prochaine référence lisible (CLI-2027-0001) d'une organisation.
 * À appeler dans une transaction : un retour arrière libère aussi le numéro.
 * Repli local en attendant le SequenceGenerator du socle (D8).
 *
 * Concepts POO / PHP utilisés :
 * - Couche Infrastructure : code qui parle à la base de données, séparé des règles métier (architecture en couches).
 * - Programmation défensive : la méthode refuse de tourner hors transaction (LogicException = erreur de programmation).
 * - DB::raw() : insère une expression SQL telle quelle (last_number + 1) pour que l'incrément soit fait par la base, de façon atomique.
 */
final class ReferenceGenerator
{
    public function next(string $organizationId, string $prefix, int $year): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ReferenceGenerator::next() doit être appelé dans une transaction.');
        }
        $key = ['organization_id' => $organizationId, 'prefix' => $prefix, 'year' => $year];
        DB::table('partners_sequences')->insertOrIgnore($key + ['last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        // L'UPDATE pose un verrou sur la ligne jusqu'à la fin de la transaction (PostgreSQL) :
        // deux créations simultanées ne peuvent pas lire le même numéro.
        DB::table('partners_sequences')->where($key)->update([
            'last_number' => DB::raw('last_number + 1'),
            'updated_at' => now(),
        ]);
        $number = (int) DB::table('partners_sequences')->where($key)->value('last_number');

        return PartnerRules::formatReference($prefix, $year, $number);
    }
}
