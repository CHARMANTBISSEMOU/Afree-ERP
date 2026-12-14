<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une fiche et transforme la violation d'unicité de l'identifiant fiscal en DuplicatePartner.
 * Pas de vérification préalable : seule la contrainte de la base est fiable quand deux personnes
 * enregistrent en même temps.
 *
 * Concepts POO / PHP utilisés :
 * - Responsabilité unique : cette classe ne fait qu'une chose, remplir et enregistrer une fiche en traduisant l'erreur d'unicité.
 * - try / catch / throw : on attrape l'exception technique de la base et on relance une exception métier (traduction d'exception).
 * - Transaction imbriquée : Laravel crée un point de sauvegarde (SAVEPOINT) quand une transaction est déjà ouverte.
 */
final class PartnerWriter
{
    public function save(Partner $partner): void
    {
        try {
            // Transaction imbriquée = point de sauvegarde : sur PostgreSQL, une requête en échec
            // bloque la transaction englobante tant qu'on n'est pas revenu au point de sauvegarde.
            DB::transaction(fn () => $partner->save());
        } catch (UniqueConstraintViolationException $e) {
            // PostgreSQL cite l'index (…_org_tax_id_unique), SQLite les colonnes (…tax_id) : les deux contiennent « tax_id ».
            if ($partner->tax_id !== null && str_contains($e->getMessage(), 'tax_id')) {
                throw new DuplicatePartner($partner->tax_id);
            }
            throw $e;
        }
    }

    public function fill(Partner $partner, PartnerInput $input, Actor $actor): void
    {
        $partner->kind = $input->kind;
        $partner->name = $input->name;
        $partner->trade_name = $input->tradeName;
        $partner->is_customer = $input->isCustomer;
        $partner->is_supplier = $input->isSupplier;
        $partner->tax_id = $input->taxId;
        $partner->email = $input->email;
        $partner->phone = $input->phone;
        $partner->website = $input->website;
        $partner->notes = $input->notes;
        foreach (['customer_billing_email', 'supplier_order_email'] as $field) {
            if (array_key_exists($field, $input->roleContactEmails)) {
                $partner->{$field} = $input->roleContactEmails[$field];
            }
        }
        if ($input->salesRepProvided) {
            $partner->sales_rep_user_id = $input->salesRepUserId;
        }
        $partner->updated_by = $actor->userId;
    }
}
