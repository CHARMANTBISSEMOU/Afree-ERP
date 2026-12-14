<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Partner
 *
 * Concepts POO / PHP utilisés :
 * - Patron adaptateur : transforme le modèle en tableau JSON stable ; changer une colonne ne casse pas le contrat de l'API.
 * - Opérateur nullsafe (?->) : $this->archived_at?->… renvoie null au lieu d'une erreur si la date est vide (PHP 8).
 * - @mixin : indique à l'éditeur que $this->id renvoie aux propriétés du modèle enveloppé (délégation par __get).
 */
final class PartnerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'trade_name' => $this->trade_name,
            'is_customer' => $this->is_customer,
            'is_supplier' => $this->is_supplier,
            'tax_id' => $this->tax_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'category_id' => $this->category_id,
            'payment_term_id' => $this->payment_term_id,
            'sales_rep_user_id' => $this->sales_rep_user_id,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'archived_at' => $this->archived_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
